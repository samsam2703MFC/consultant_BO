<?php
// Faux TF Buddy pour smoke.php (php faux_tfbuddy.php <port>).
// Un seul processus sert toutes les connexions à la fois (stream_select) et répond à chacune
// 1,5 s après sa requête, quelle que soit la machine. Le serveur intégré de PHP (php -S), lui,
// n'en servait que quelques-unes à la fois sur la CI : le test du repli en parallèle échouait.
declare(strict_types=1);

$serveur = @stream_socket_server('tcp://127.0.0.1:' . (int) ($argv[1] ?? 0), $errno, $errstr);
if ($serveur === false) {
    fwrite(STDERR, "faux TF Buddy : $errstr\n");
    exit(1);
}
stream_set_blocking($serveur, false);

function fauxReponse(string $requete): array
{
    $lignes = explode("\r\n", $requete);
    $chemin = explode(' ', $lignes[0])[1] ?? '/';
    $auth = '';
    foreach ($lignes as $ligne) {
        if (stripos($ligne, 'authorization:') === 0) {
            $auth = trim(substr($ligne, 14));
        }
    }
    if ($auth !== 'Bearer jeton-ok') {
        return [401, '{}'];
    }
    if (str_contains($chemin, 'casse')) {
        return [500, 'x'];
    }
    return [200, (string) json_encode(['data' => [['uri' => $chemin]]])];
}

// S'arrête seul après 30 s sans requête, même si smoke.php s'est interrompu sans le fermer.
$clients = [];
$derniere = microtime(true);
while ($clients !== [] || microtime(true) - $derniere < 30) {
    $lecture = [$serveur];
    $prochain = INF;
    foreach ($clients as $c) {
        if ($c['pret'] === null) {
            $lecture[] = $c['s'];
        } else {
            $prochain = min($prochain, $c['pret']);
        }
    }
    $attente = $prochain === INF ? 1_000_000 : max(0, (int) (($prochain - microtime(true)) * 1e6));
    $ecriture = $erreur = null;
    if (@stream_select($lecture, $ecriture, $erreur, intdiv($attente, 1_000_000), $attente % 1_000_000) === false) {
        $lecture = [];
    }
    foreach ($lecture as $s) {
        if ($s === $serveur) {
            while (($nouveau = @stream_socket_accept($serveur, 0)) !== false) {
                stream_set_blocking($nouveau, false);
                $clients[(int) $nouveau] = ['s' => $nouveau, 'tampon' => '', 'pret' => null];
                $derniere = microtime(true);
            }
            continue;
        }
        $id = (int) $s;
        $morceau = fread($s, 65536);
        if ($morceau === false || ($morceau === '' && feof($s))) {
            fclose($s);
            unset($clients[$id]);
            continue;
        }
        $clients[$id]['tampon'] .= $morceau;
        if (str_contains($clients[$id]['tampon'], "\r\n\r\n")) {
            $clients[$id]['pret'] = microtime(true) + 1.5;
        }
    }
    $maintenant = microtime(true);
    foreach ($clients as $id => $c) {
        if ($c['pret'] !== null && $c['pret'] <= $maintenant) {
            [$code, $corps] = fauxReponse($c['tampon']);
            stream_set_blocking($c['s'], true);
            @fwrite($c['s'], "HTTP/1.1 $code R\r\nContent-Type: application/json\r\nContent-Length: " . strlen($corps)
                . "\r\nConnection: close\r\n\r\n" . $corps);
            fclose($c['s']);
            unset($clients[$id]);
        }
    }
}

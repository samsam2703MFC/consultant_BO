<?php
declare(strict_types=1);

/**
 * Sonde (LECTURE SEULE) : tous les posts publiés par les Pages Facebook du réseau sur une période, avec leur auteur.
 *
 * Demande de Sam (01/01/2027) : « toutes les statistiques de combien et qui a posté de posts depuis septembre,
 * du 1er septembre au 31 décembre, sur les Facebook des magasins ». Sœur de sonde_posts_jour.php, sur la période
 * entière et avec le champ `admin_creator` (qui a posté), quand Meta accepte de le rendre.
 *
 * Lancée sur le serveur par .github/workflows/sonde-posts-periode.yml, sur la copie déployée de l'API Social
 * (/var/www/social), qui a l'accès Meta. Rien n'est écrit : que des GET à Meta, aucune écriture en base, pas de
 * socInstall, aucune publication. Les journaux du dépôt sont publics : il n'en sort que des posts publiés et
 * visibles, jamais un brouillon, un post programmé ou masqué, ni un jeton.
 *
 *   php sonde_posts_periode.php <dossier de l'API Social> <depuis AAAA-MM-JJ> <jusque AAAA-MM-JJ> [filtre de nom]
 */
[, $dir, $depuis, $jusque, $nom] = $argv + [null, '/var/www/social', '2026-09-01', '2026-12-31', ''];
require rtrim($dir, '/') . '/src/api.php';

$sur = static fn (string $m): string => (string) preg_replace('/(access_token=|EAA)[^\s&"]+/', '$1***', $m);
$tz  = new DateTimeZone('Europe/Brussels');
$de  = DateTimeImmutable::createFromFormat('!Y-m-d', $depuis, $tz);
$a   = DateTimeImmutable::createFromFormat('!Y-m-d', $jusque, $tz);
if (!$de || !$a) { echo "Dates illisibles\n"; exit(2); }
$a = $a->modify('+1 day');                       // borne haute exclusive : le 31/12 est inclus
$propre = static fn (?string $t): string => trim((string) preg_replace('/\s+/u', ' ', (string) $t));

/** Le mois d'un post, pour le tableau : « 2026-09 ». */
$moisDe = static fn (DateTimeImmutable $t): string => $t->format('Y-m');
$mois = [];
for ($m = $de->modify('first day of this month'); $m < $a; $m = $m->modify('+1 month')) { $mois[] = $m->format('Y-m'); }

echo "Période : " . $de->format('d/m/Y') . ' → ' . $a->modify('-1 day')->format('d/m/Y') . " (heure de Bruxelles)\n";

try {
    $toutes = Meta::pageTokens();
    $pages = $nom !== '' ? array_filter($toutes, static fn ($p) => preg_match('~' . $nom . '~iu', $p['name']) === 1) : $toutes;
    echo count($toutes) . ' Page(s) accessibles, ' . count($pages) . " retenue(s)\n";
    if (!$pages) { exit(3); }
} catch (Throwable $e) { echo 'Meta : ' . $sur($e->getMessage()) . "\n"; exit(1); }

$base = 'id,created_time,message,permalink_url,status_type,is_published,is_hidden';
// `admin_creator` n'est pas rendu par toutes les Pages ni tous les jetons : on redescend au besoin, sans inventer.
$jeux = [$base . ',admin_creator{id,name},from{id,name}', $base . ',admin_creator', $base];

$parPage = [];      // page => [mois => n]
$parAuteur = [];    // page => [auteur => n]
$auteursTous = [];  // auteur => n
$auteurMois = [];   // auteur => [mois => n]
$pageAuteurMois = [];  // page => [auteur => [mois => n]]
$total = 0;
$champsUtilises = [];

foreach ($pages as $pid => $p) {
    $nomPage = $p['name'] !== '' ? $p['name'] : $pid;
    echo "\n======== {$nomPage} ({$pid}) ========\n";
    $posts = null; $jeu = '';
    foreach ($jeux as $f) {
        try {
            $acc = [];
            $path = $pid . '/published_posts';
            $params = ['fields' => $f, 'since' => $de->getTimestamp(), 'until' => $a->getTimestamp(), 'limit' => 100];
            for ($tour = 0; $tour < 40; $tour++) {
                $r = Meta::call('GET', $path, $params, $p['token']);
                foreach ((array) ($r['data'] ?? []) as $x) { $acc[] = $x; }
                $next = $r['paging']['next'] ?? null;
                if (!is_string($next) || $next === '') { break; }
                $path = $next; $params = [];
            }
            $posts = $acc; $jeu = $f;
            break;
        } catch (MetaError $e) { echo '  refus (' . substr($f, strlen($base)) . ') : ' . $sur($e->getMessage()) . "\n"; }
          catch (Throwable $e)  { echo '  erreur : ' . $sur($e->getMessage()) . "\n"; }
    }
    if ($posts === null) { echo "  aucune lecture possible pour cette Page\n"; continue; }
    $champsUtilises[$nomPage] = str_contains($jeu, 'admin_creator') ? 'avec admin_creator' : 'SANS admin_creator';

    $n = 0;
    usort($posts, static fn ($x, $y) => strcmp((string) ($x['created_time'] ?? ''), (string) ($y['created_time'] ?? '')));
    foreach ($posts as $x) {
        if (empty($x['created_time'])) { continue; }
        $t = (new DateTimeImmutable((string) $x['created_time']))->setTimezone($tz);
        if ($t < $de || $t >= $a) { continue; }
        if (array_key_exists('is_published', $x) && empty($x['is_published'])) { continue; }
        if (!empty($x['is_hidden'])) { continue; }
        $n++; $total++;
        $auteur = $propre($x['admin_creator']['name'] ?? '');
        if ($auteur === '') { $auteur = '(non communiqué par Meta)'; }
        $parPage[$nomPage][$moisDe($t)] = ($parPage[$nomPage][$moisDe($t)] ?? 0) + 1;
        $parAuteur[$nomPage][$auteur] = ($parAuteur[$nomPage][$auteur] ?? 0) + 1;
        $auteursTous[$auteur] = ($auteursTous[$auteur] ?? 0) + 1;
        $auteurMois[$auteur][$moisDe($t)] = ($auteurMois[$auteur][$moisDe($t)] ?? 0) + 1;
        $pageAuteurMois[$nomPage][$auteur][$moisDe($t)] = ($pageAuteurMois[$nomPage][$auteur][$moisDe($t)] ?? 0) + 1;
        echo "POST\t" . $nomPage . "\t" . $t->format('Y-m-d H:i') . "\t" . $auteur . "\t" . ($x['status_type'] ?? '?')
            . "\t" . $x['id'] . "\t" . ($x['permalink_url'] ?? '') . "\t" . mb_substr($propre($x['message'] ?? ''), 0, 140) . "\n";
    }
    echo "— {$n} post(s) publié(s) sur la période (" . $champsUtilises[$nomPage] . ")\n";
}

/* ---- les tableaux ---- */
$lig = static function (array $c, array $l): string {
    $o = '';
    foreach ($c as $i => $w) { $o .= str_pad(mb_substr((string) ($l[$i] ?? ''), 0, $w), $w + 2); }
    return rtrim($o);
};

echo "\n\n================ COMBIEN, PAR PAGE ET PAR MOIS ================\n";
$col = array_merge([30], array_fill(0, count($mois), 9), [7]);
echo $lig($col, array_merge(['Page Facebook'], array_map(static fn ($m) => substr($m, 5) . '/' . substr($m, 2, 2), $mois), ['Total'])) . "\n";
foreach ($parPage as $pg => $par) {
    $l = [$pg]; $s = 0;
    foreach ($mois as $m) { $l[] = (string) ($par[$m] ?? 0); $s += (int) ($par[$m] ?? 0); }
    $l[] = (string) $s;
    echo $lig($col, $l) . "\n";
}
$l = ['TOTAL']; $g = 0;
foreach ($mois as $m) { $s = 0; foreach ($parPage as $par) { $s += (int) ($par[$m] ?? 0); } $l[] = (string) $s; $g += $s; }
$l[] = (string) $g;
echo $lig($col, $l) . "\n";

echo "\n================ QUI A POSTÉ, PAR PAGE ================\n";
foreach ($parAuteur as $pg => $par) {
    arsort($par);
    echo "\n  {$pg}\n";
    foreach ($par as $auteur => $nb) { echo '    ' . str_pad((string) $nb, 5, ' ', STR_PAD_LEFT) . '  ' . $auteur . "\n"; }
}

echo "\n================ QUI A POSTÉ, TOUT LE RÉSEAU ================\n";
arsort($auteursTous);
foreach ($auteursTous as $auteur => $nb) {
    echo '  ' . str_pad((string) $nb, 5, ' ', STR_PAD_LEFT) . '  ' . str_pad((string) round($nb * 100 / max(1, $total)) . ' %', 6, ' ', STR_PAD_LEFT) . '  ' . $auteur . "\n";
}
echo "\n  {$total} post(s) au total.\n";

$grille = static function (array $par) use ($mois, $lig): void {
    $col = array_merge([30], array_fill(0, count($mois), 9), [7]);
    echo $lig($col, array_merge(['Qui'], array_map(static fn ($m) => substr($m, 5) . '/' . substr($m, 2, 2), $mois), ['Total'])) . "\n";
    $tri = [];
    foreach ($par as $auteur => $x) { $tri[$auteur] = array_sum($x); }
    arsort($tri);
    foreach (array_keys($tri) as $auteur) {
        $l = [$auteur]; $s = 0;
        foreach ($mois as $m) { $l[] = (string) ($par[$auteur][$m] ?? 0); $s += (int) ($par[$auteur][$m] ?? 0); }
        $l[] = (string) $s;
        echo $lig($col, $l) . "\n";
    }
};

echo "\n================ QUI A POSTÉ, MOIS PAR MOIS (TOUT LE RÉSEAU) ================\n";
$grille($auteurMois);

echo "\n================ QUI A POSTÉ, MOIS PAR MOIS, PAGE PAR PAGE ================\n";
foreach ($pageAuteurMois as $pg => $par) { echo "\n  — {$pg}\n"; $grille($par); }

echo "\n================ COMMENT LIRE « QUI » ================\n";
echo "  Meta rend le champ `admin_creator` : l'APPLICATION qui a publié le post.\n";
echo "  · « Metricool » — l'outil de programmation de Collectif Marketing.\n";
echo "  · un autre nom d'application — publié par cet outil ou ce portail.\n";
echo "  · « (non communiqué par Meta) » — aucune application : le post a été publié À LA MAIN\n";
echo "    par une personne ayant les droits sur la Page. Meta ne dit jamais laquelle.\n";
foreach ($champsUtilises as $pg => $etat) { if (!str_contains($etat, 'avec')) { echo "  ATTENTION : {$pg} — Meta n'a pas rendu l'auteur.\n"; } }

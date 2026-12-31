<?php
declare(strict_types=1);
/*
 * Garde de la livraison de l'ERP : le code présent sur le serveur a-t-il été modifié sur place ? rsync --delete l'écraserait.
 *
 *   php controle_serveur.php verifier <app du serveur> [--etat <fichier>] [--encours <fichier>] [--connus <empreintes.txt.gz>] [--repris <fichier>]
 *       code 0 : tout vient d'une livraison ; code 3 : écarts, un par ligne « modifie|ajoute<TAB>empreinte<TAB>chemin »
 *       (« efface » est affiché aussi, sans bloquer : rien à perdre)
 *   php controle_serveur.php ecrire <app du serveur> --etat <fichier>      après la copie : ce qui vient d'être livré
 *   php controle_serveur.php historique <dépôt git> <empreintes.txt.gz>    (sur un poste) toutes les versions déjà livrées
 *
 * Un fichier est « à nous » quand son contenu est celui de la dernière livraison (--etat), d'une version quelconque de
 * l'historique Git (--connus : premier passage, serveur jamais contrôlé), d'une livraison interrompue pendant la copie (--encours)
 * ou d'un écart déjà repris dans le dépôt (--repris).
 * Empreinte = celle de Git (sha1 du blob). Hors contrôle : .env, journaux (App/Log), vendor/ (composer.lock), DEPLOYED.
 */

const PREFIXES = ['pilotage-reseau/apps/production/app/', 'apps/production/app/'];

function empreinte(string $file): string
{
    return is_link($file) ? sha1('blob ' . strlen((string) readlink($file)) . "\0" . readlink($file)) : (function () use ($file) {
        $c = file_get_contents($file);
        if ($c === false) { fwrite(STDERR, "Illisible : {$file}\n"); exit(2); }
        return sha1('blob ' . strlen($c) . "\0" . $c);
    })();
}

/** @return array<string, string> chemin relatif => empreinte */
function fichiers(string $root): array
{
    $root = rtrim($root, '/') . '/';
    if (!is_dir($root)) return [];
    $out = [];
    $skip = fn(string $rel): bool => $rel === '.env' || $rel === 'DEPLOYED' || $rel === 'public/vendor' || $rel === 'App/Log' || str_ends_with($rel, '.log') || basename($rel) === 'cron_log.txt';
    $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        fn($f) => !$skip(substr($f->getPathname(), strlen($root)))));
    foreach ($it as $f) $out[substr($f->getPathname(), strlen($root))] = empreinte($f->getPathname());
    ksort($out);
    return $out;
}

/** Lignes « empreinte<TAB>chemin » (fichier texte ou .gz ; # = commentaire). @return array<string, true> clé « empreinte chemin » */
function connus(?string $file): array
{
    if ($file === null || !is_file($file)) return [];
    $out = [];
    foreach (explode("\n", (string) file_get_contents('compress.zlib://' . $file)) as $l) {
        if ($l === '' || $l[0] === '#') continue;
        [$h, $p] = array_pad(explode("\t", $l, 2), 2, '');
        $out[$h . ' ' . $p] = true;
    }
    return $out;
}

$args = array_slice($argv, 1);
$opt = [];
$pos = [];
for ($i = 0; $i < count($args); $i++) {
    if (str_starts_with($args[$i], '--')) $opt[substr($args[$i], 2)] = $args[++$i] ?? null;
    else $pos[] = $args[$i];
}
[$cmd, $root] = [$pos[0] ?? '', $pos[1] ?? ''];

if ($cmd === 'historique' && isset($pos[2])) {
    $seen = [];
    $p = popen('git -C ' . escapeshellarg($root) . ' -c core.quotepath=off log --all --format= --raw --no-abbrev --no-renames -m -- ' . implode(' ', array_map('escapeshellarg', PREFIXES)), 'r');
    while (($l = fgets($p)) !== false) {
        if (!preg_match('/^:\d+ \d+ [0-9a-f]{40} ([0-9a-f]{40}) [AMT]\t(.+)$/', rtrim($l, "\n"), $m)) continue;
        foreach (PREFIXES as $x) if (str_starts_with($m[2], $x)) { $seen[$m[1] . "\t" . substr($m[2], strlen($x))] = true; break; }
    }
    if (pclose($p) !== 0 || !$seen) { fwrite(STDERR, "Historique Git illisible.\n"); exit(2); }
    ksort($seen);
    file_put_contents($pos[2], gzencode(implode("\n", array_keys($seen)) . "\n", 9));
    echo count($seen) . " versions de fichiers\n";
    exit(0);
}
if ($cmd === 'ecrire' && !empty($opt['etat'])) {
    $lines = [];
    foreach (fichiers($root) as $path => $h) $lines[] = $h . "\t" . $path;
    if (!$lines || file_put_contents($opt['etat'] . '.tmp', implode("\n", $lines) . "\n") === false || !rename($opt['etat'] . '.tmp', $opt['etat'])) { fwrite(STDERR, "État de la livraison non écrit.\n"); exit(2); }
    echo count($lines) . " fichiers\n";
    exit(0);
}
if ($cmd === 'verifier' && $root !== '') {
    $etat = connus($opt['etat'] ?? null);
    $ok = $etat + connus($opt['repris'] ?? null) + connus($opt['encours'] ?? null);
    // L'historique ne sert qu'au premier passage : après, un retour à une vieille version faite à la main se voit.
    if (!$etat) $ok += connus($opt['connus'] ?? null);
    if (!$ok) { fwrite(STDERR, "Aucune empreinte connue : contrôle impossible.\n"); exit(2); }
    $paths = [];
    foreach ($ok as $k => $_) $paths[substr($k, 41)] = true;
    $n = 0;
    $here = fichiers($root);
    foreach ($here as $path => $h) {
        if (isset($ok[$h . ' ' . $path])) continue;
        echo (isset($paths[$path]) ? 'modifie' : 'ajoute') . "\t{$h}\t{$path}\n";
        $n++;
    }
    if ($etat) foreach ($etat as $k => $_) { $path = substr($k, 41); if (!isset($here[$path])) echo "efface\t-\t{$path}\n"; }
    exit($n ? 3 : 0);
}
fwrite(STDERR, "Usage : voir l'en-tête du fichier.\n");
exit(2);

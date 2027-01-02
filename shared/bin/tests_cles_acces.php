#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Les clés : `erp_cles`, la table commune, n'est lue et écrite que par les accesseurs (règle de la réorganisation du
 * 19/11/2026, étendue le 09/12/2026 à l'application Marketing entrée dans le dépôt). Aucun autre fichier de code
 * n'écrit de requête SQL sur cette table.
 *
 *   php shared/bin/tests_cles_acces.php        (0 : rien hors des accesseurs ; 1 : la liste des fichiers en faute)
 *
 * Un accesseur par exécution — ils ne se chargent jamais ensemble :
 *   - le cockpit et ses domaines            : shared/src/erp_cles.php ;
 *   - l'API de l'application Marketing      : marketing/app/api/src/Support/Keys.php ;
 *   - l'API Social de l'application         : marketing/app/api/social/src/cles.php ;
 *   - le Recrutement (CRM, dans le dépôt depuis le 12/12/2026) : lib/cles.php, COPIE IDENTIQUE par API
 *     (recrutement/app/crm/api/lib/cles.php, recrutement/app/api/cles.php, recrutement/app/franchise/api/cles.php ;
 *     recrutement/tools/check-traduction.sh). Ses outils de diagnostic passent par lui.
 * La migration qui crée la table (marketing/app/db/migrations/046_erp_cles.sql) en fait partie, comme la structure
 * de référence du CRM (recrutement/app/db/schema-reference.sql, générée par recrutement/tools/schema-reference.php).
 *
 * Ne comptent pas : les tests et leurs bancs (ils préparent la table pour vérifier les accesseurs), la documentation,
 * le hors-périmètre (pilotage-reseau/, reorg/). Les écarts connus avant ce test sont tolérés (DEJA) ; tout nouveau
 * fichier qui interroge erp_cles échoue.
 */

const ACCESSEURS = [
    'shared/src/erp_cles.php',
    'marketing/app/api/src/Support/Keys.php',
    'marketing/app/api/social/src/cles.php',
    'marketing/app/db/migrations/046_erp_cles.sql',
    'recrutement/app/crm/api/lib/cles.php',
    'recrutement/app/api/cles.php',
    'recrutement/app/franchise/api/cles.php',
    'recrutement/app/db/schema-reference.sql',
];
// Écart connu, relevé le 09/12/2026 et non corrigé ici : le cron des examens lit une clé par le client mysql.
const DEJA = ['formation/bin/examens_cron.sh'];
const DOMAINES = ['shared', 'marketing', 'formation', 'consultant', 'panel', 'commercial', 'trooper', 'invest', 'recrutement'];
const EXTENSIONS = ['php', 'js', 'mjs', 'ts', 'tsx', 'sh', 'py', 'sql'];
// Une requête sur la table : FROM / INTO / UPDATE / JOIN erp_cles, ou CREATE / ALTER / DROP / RENAME / TRUNCATE TABLE
// erp_cles (« la table erp_cles » d'un commentaire n'en est pas une).
const REQUETE = '/\b(FROM|INTO|UPDATE|JOIN|(CREATE|ALTER|DROP|RENAME|TRUNCATE)\s+TABLE(\s+IF\s+(NOT\s+)?EXISTS)?)\s+`?erp_cles\b/i';

/** Un test, un banc d'essai ou de la documentation : hors de la règle. */
function horsRegle(string $rel): bool
{
    return (bool) preg_match('#(^|/)(tests?|docs|node_modules|dist|vendor)/#', $rel)
        || (bool) preg_match('#(^|/)bin/tests?[_.-][^/]*$#', $rel)
        || str_ends_with($rel, 'bin/tests.php');
}

$racine = dirname(__DIR__, 2);
$fautes = []; $vus = 0; $accesseursVus = [];
foreach (DOMAINES as $d) {
    if (!is_dir("$racine/$d")) { continue; }
    $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator("$racine/$d", FilesystemIterator::SKIP_DOTS),
        static fn (SplFileInfo $f) => !($f->isDir() && in_array($f->getFilename(), ['node_modules', 'dist', 'vendor', '.git'], true))
    ));
    foreach ($it as $f) {
        if (!$f->isFile() || !in_array(strtolower($f->getExtension()), EXTENSIONS, true)) { continue; }
        $rel = substr($f->getPathname(), strlen($racine) + 1);
        if (horsRegle($rel)) { continue; }
        $vus++;
        $t = (string) file_get_contents($f->getPathname());
        if (!str_contains($t, 'erp_cles') || !preg_match_all(REQUETE, $t, $m, PREG_OFFSET_CAPTURE)) { continue; }
        if (in_array($rel, ACCESSEURS, true)) { $accesseursVus[$rel] = count($m[0]); continue; }
        if (in_array($rel, DEJA, true)) { continue; }
        $lignes = array_map(static fn ($x) => substr_count($t, "\n", 0, $x[1]) + 1, $m[0]);
        $fautes[$rel] = array_values(array_unique($lignes));
    }
}
ksort($fautes);
echo $vus . ' fichiers de code lus ; accesseurs : ' . (implode(', ', array_keys($accesseursVus)) ?: 'aucun') . "\n";
foreach (ACCESSEURS as $a) {
    if (!is_file("$racine/$a")) { echo "  KO  accesseur absent : $a\n"; $fautes[$a] = []; }
}
foreach ($fautes as $rel => $lignes) {
    if ($lignes) { echo "  KO  $rel (ligne " . implode(', ', $lignes) . ") : requête sur erp_cles hors d'un accesseur\n"; }
}
echo $fautes ? count($fautes) . " fichier(s) en faute\n" : "aucune requête sur erp_cles hors des accesseurs\n";
exit($fautes ? 1 : 0);

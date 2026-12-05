#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests des manuels à feuilleter (05/12/2026, dashboard › Formations et suivi › Manuels à feuilleter) — base SQLite en
 * mémoire, le banc de tests_formation_recherche.php.
 *
 *   php formation/bin/tests_manuels_magasin.php
 *
 * Quand la session est exigée (COCKPIT_ACCES=console), un magasin lit le catalogue des manuels, et rien de plus :
 *   - la garde (shared/src/acces.php) ouvre les quatre lectures du catalogue en GET seulement — les mêmes chemins
 *     portent les écritures du siège ;
 *   - la liste et un document rendent au magasin sa vue (formation/src/sop.php, foPourMagasin) : ni brouillon, ni
 *     formation continue pas publiée, ni versions, ni source, ni auteur, ni progression du réseau ;
 *   - le siège, un service et l'accès ouvert gardent la réponse entière.
 * Et le dashboard dessine les six manuels du catalogue, sous les mêmes clés.
 */
$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
final class Db {
  static ?PDO $p = null;
  static function config(): array { return []; }
  static function pdo(): PDO { if (!self::$p) { self::$p = new PDO('sqlite::memory:'); self::$p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); } return self::$p; }
  static function fx(string $q): string {
    $q = str_replace('INT AUTO_INCREMENT PRIMARY KEY', 'INTEGER PRIMARY KEY AUTOINCREMENT', $q);
    $q = (string) preg_replace('/,UNIQUE KEY \w+ \(([^)]*)\)/', ',UNIQUE ($1)', $q);
    $q = (string) preg_replace('/,KEY \w+ \([^)]*\)/', '', $q); return (string) preg_replace('/\) ENGINE=.*$/', ')', $q);
  }
  static function exec(string $q, array $a = []): int { $s = self::pdo()->prepare(self::fx($q)); $s->execute($a); return $s->rowCount(); }
  static function rows(string $q, array $a = []): array { $s = self::pdo()->prepare($q); $s->execute($a); return $s->fetchAll(PDO::FETCH_ASSOC); }
  static function row(string $q, array $a = []): ?array { $r = self::rows($q, $a); return $r[0] ?? null; }
}
$GLOBALS['journal'] = [];
function journalAdd(...$a) { $GLOBALS['journal'][] = $a; }
function setting(string $k, $d = null) { return $d; }
function body(): array { return $GLOBALS['corps'] ?? []; }
$GLOBALS['mode'] = 'ouvert'; $GLOBALS['identite'] = null;   // en ligne : accès ouvert (13/11/2026)
function accesMode(): string { return $GLOBALS['mode']; }
function accesIdentite(): ?array { return $GLOBALS['identite']; }
require __DIR__ . '/../src/sop.php';
Db::pdo()->exec("CREATE TABLE for_sop (id TEXT PRIMARY KEY, code TEXT, type TEXT, dossier TEXT, poste TEXT, partie TEXT, moment TEXT, acces TEXT, statut TEXT, version TEXT,
  version_revalider TEXT, langue_origine TEXT, trad_fr TEXT, trad_nl TEXT, competence_id TEXT, competence_nom TEXT, titre_fr TEXT, titre_nl TEXT, objectif_fr TEXT, objectif_nl TEXT,
  duree TEXT, nb_etapes INT, nb_photos INT, ordre INT, source TEXT, maj_le TEXT, maj_par TEXT, categorie TEXT)");
Db::pdo()->exec('CREATE TABLE for_sop_version (sop_id TEXT, version TEXT, contenu TEXT, note TEXT, revalider INT, publie_le TEXT, publie_par TEXT, PRIMARY KEY (sop_id, version))');
$t = static fn (string $fr, string $nl = '') => ['fr' => $fr, 'nl' => $nl];
$sop = static function (string $id, string $code, string $type, string $statut, string $titre, array $etapes, array $pc = [], string $poste = 'production', ?string $cat = null) use ($t): void {
    Db::exec('INSERT INTO for_sop (id, code, type, statut, version, titre_fr, poste, moment, acces, ordre, maj_le, categorie) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
        [$id, $code, $type, $statut, '1.0', $titre, $poste, 'journee', 'tous', 1, '2026-11-01', $cat]);
    $c = ['titre' => $t($titre), 'objectif' => $t('Objectif de ' . $titre), 'pour' => $t('Le poste'), 'duree' => '20 min',
        'sections' => [['titre' => $t('Préparer'), 'etapes' => array_map(static fn ($e, $i) => ['numero' => $i + 1, 'titre' => $t($e[0]), 'texte' => $t($e[1]), 'critique' => $e[2] ?? false, 'photo' => $e[3] ?? null], $etapes, array_keys($etapes))]],
        'points_critiques' => array_map($t, $pc), 'quiz' => []];
    Db::exec('INSERT INTO for_sop_version (sop_id, version, contenu, publie_le) VALUES (?,?,?,?)', [$id, '1.0', json_encode($c, JSON_UNESCAPED_UNICODE), '2026-11-01']);
};

$sop('baguettes', '0.2.05', 'SOP', 'publiee', 'Cuisson des baguettes et des pains', [['Vérifier le programme', 'Le programme du four selon la fiche.']]);
$sop('chk-ouv', '1.1.01', 'Checklist', 'a_valider', 'Ouverture de la boutique', [['Premières cuissons', 'Lancées avant l’ouverture.']], [], 'vente');
$sop('brouillon', '0.2.99', 'SOP', 'brouillon', 'Un brouillon de cuisson', [['x', 'y']]);
$sop('fc001', 'FC-001', 'FC', 'publiee', 'Un nouveau produit arrive', [['La fiche technique', 'Les programmes de cuisson.']], [], 'production', 'nouveau_produit');
$sop('fc002', 'FC-002', 'FC', 'a_valider', 'Une formation continue pas encore publiée', [['x', 'y']]);
Db::exec("UPDATE for_sop SET maj_par = 'Auteur du siège', source = ?", [json_encode(['fichier' => 'interne.docx'])]);
Db::exec("UPDATE for_sop_version SET publie_par = 'Auteur du siège'");
Db::pdo()->exec('CREATE TABLE for_sop_suivi (sop_id TEXT, personne TEXT, version TEXT, lu_le TEXT, quiz_le TEXT, vu_le TEXT, vu_version TEXT, vu_par_nom TEXT)');
Db::exec("INSERT INTO for_sop_suivi (sop_id, personne, version, lu_le) VALUES ('baguettes', 'p1', '1.0', '2026-11-02')");

echo "La garde : quatre lectures, en GET seulement\n";
// La garde déclare accesMode et accesIdentite, doublés ici : elle répond dans un autre processus.
$garde = static function (array $demandes): array {
    $code = 'require ' . var_export(realpath(__DIR__ . '/../../shared/src/acces.php'), true) . '; $o = [];'
        . ' foreach (json_decode(stream_get_contents(STDIN), true) as [$p, $m]) { $o[] = $m === null ? accesRouteFranchise($p) : accesRouteFranchise($p, $m); } echo json_encode($o);';
    $pr = proc_open([PHP_BINARY, '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $t);
    fwrite($t[0], (string) json_encode($demandes)); fclose($t[0]);
    $r = json_decode((string) stream_get_contents($t[1]), true); proc_close($pr);
    return is_array($r) ? $r : [];
};
$D = []; $N = [];
$dem = static function (string $nom, string $p, ?string $m, bool $attendu) use (&$D, &$N): void { $D[] = [$p, $m]; $N[] = [$nom, $attendu]; };
foreach (['/formation/sop/liste', '/formation/sop/fiche/baguettes', '/formation/sop/fiche/art-fo-01', '/formation/ref', '/formation/v25'] as $p) {
    $dem("GET $p : ouverte au magasin", $p, 'GET', true);
    foreach (['POST', 'PUT', 'PATCH', 'DELETE', 'get'] as $m) { $dem("$m $p : fermée", $p, $m, false); }
    $dem("$p sans méthode dite : fermée", $p, null, false);
}
foreach (['/formation/sop/fiche/baguettes.pdf', '/formation/sop/fiche/baguettes/versions/1.0', '/formation/sop/fiche', '/formation/sop/competences', '/formation/sop/equipe',
    '/formation/sop/fil', '/formation/sop/manuel', '/formation/sop/importer', '/formation/ref/correspondance', '/formation/ref/standards/baguettes', '/formation/referentiel',
    '/formation/sop/listes', '/formation/v25/x', '/formation/tablettes', '/formation/examens/banque', "/formation/ref\n"] as $p) {
    $dem('GET ' . trim($p) . (trim($p) !== $p ? ' suivi d’un saut de ligne' : '') . ' : reste au siège', $p, 'GET', false);
}
$dem('une route de magasin d’avant reste ouverte en POST', '/formation/continue/magasin/photo', 'POST', true);
$dem('une route de magasin d’avant reste ouverte sans méthode dite', '/formation/recherche', null, true);
$dem('les fiches techniques restent ouvertes', '/formation/ref/fiches', 'GET', true);
$R = $garde($D);
verifie('la garde a répondu à chaque demande', count($R) === count($D), count($R) . ' / ' . count($D));
foreach ($N as $i => [$nom, $attendu]) { verifie($nom, ($R[$i] ?? null) === $attendu); }

$ids = static fn (array $rep): array => array_column($rep['sops'], 'id');
echo "\nLe siège, un service, l’accès ouvert : la réponse entière\n";
foreach ([['ouvert', null, 'accès ouvert'], ['console', ['role' => 'siege', 'shops' => null], 'siège'], ['console', null, 'service (aucune session)']] as [$mode, $qui, $nom]) {
    $GLOBALS['mode'] = $mode; $GLOBALS['identite'] = $qui;
    verifie("$nom : pas la vue du magasin", !foPourMagasin());
    $L = ep_sop_sops();
    verifie("$nom : la liste rend aussi le brouillon", in_array('brouillon', $ids($L), true) && $L['totaux']['brouillons'] === 1);
    $f = ep_sop_sop('baguettes');
    verifie("$nom : le document avec ses versions, sa source, son auteur", count($f['versions']) === 1 && $f['versions'][0]['publiePar'] === 'Auteur du siège' && $f['source'] !== null && $f['majPar'] === 'Auteur du siège');
    verifie("$nom : le brouillon s’ouvre", (ep_sop_sop('brouillon')['id'] ?? null) === 'brouillon');
}
$GLOBALS['mode'] = 'ouvert'; $GLOBALS['identite'] = null;
$par = array_column(ep_sop_sops()['sops'], null, 'id');
verifie('accès ouvert : la progression du réseau', $par['baguettes']['progression']['lu'] === 1, json_encode($par['baguettes']['progression']));

echo "\nUn magasin : le contenu publié, rien d’autre\n";
foreach ([['role' => 'franchise', 'shops' => ['4']], ['role' => 'magasin', 'shops' => ['4']]] as $qui) {
    $GLOBALS['mode'] = 'console'; $GLOBALS['identite'] = $qui;
    verifie($qui['role'] . ' : la vue du magasin', foPourMagasin());
    $L = ep_sop_sops(); $I = $ids($L);
    sort($I);
    verifie($qui['role'] . ' : ni brouillon, ni formation continue pas publiée', $I === ['baguettes', 'chk-ouv', 'fc001'], implode(',', $I));
    verifie($qui['role'] . ' : les totaux sont ceux de sa liste', $L['totaux']['sops'] === 3 && $L['totaux']['brouillons'] === 0);
    $par = array_column($L['sops'], null, 'id');
    verifie($qui['role'] . ' : pas la progression du réseau, pas d’auteur', $par['baguettes']['progression'] === ['vu' => 0, 'quiz' => 0, 'lu' => 0, 'aRevoir' => 0] && $par['baguettes']['majPar'] === null);
    $f = ep_sop_sop('baguettes');
    verifie($qui['role'] . ' : le document, son contenu', $f['id'] === 'baguettes' && ($f['contenu']['sections'][0]['etapes'][0]['titre']['fr'] ?? '') === 'Vérifier le programme');
    verifie($qui['role'] . ' : ni versions, ni source, ni auteur', $f['versions'] === [] && $f['source'] === null && $f['majPar'] === null);
    verifie($qui['role'] . ' : un document à valider se lit (le catalogue le dit)', (ep_sop_sop('chk-ouv')['statut'] ?? '') === 'a_valider');
    foreach (['brouillon', 'fc002', 'inconnu'] as $id) {
        $r = @ep_sop_sop($id);   // foRefus pose le code 404 (sans effet en ligne de commande)
        verifie($qui['role'] . " : « $id » : refusé comme un document inconnu, sans contenu", $r === ['error' => 'SOP inconnue'], json_encode($r));
    }
}

echo "\nLe référentiel : la vue du magasin est demandée à la même règle\n";
$ref = (string) file_get_contents(__DIR__ . '/../src/referentiel.php');
verifie('ep_rf_ref : ni détail, ni brouillon, ni manques, ni adresse du CRM pour un magasin', str_contains($ref, '$magasin = function_exists(\'foPourMagasin\') && foPourMagasin();')
    && str_contains($ref, '$detail = !$magasin && !empty($_GET[\'detail\']);') && str_contains($ref, "statut <> 'brouillon'") && str_contains($ref, "'crmUrl' => \$magasin ? null : rfCrmUrl()"));

echo "\nLe dashboard : les six manuels du catalogue, sous les mêmes clés\n";
$cat = (string) file_get_contents(__DIR__ . '/../public/formation/catalogue/catalogue.js');
$dash = (string) file_get_contents(__DIR__ . '/../../panel/public/dashboard/formation.js');
$bloc = static function (string $js, string $debut): string { $a = strpos($js, $debut); $b = strpos($js, "\n  ];", (int) $a); return $a === false || $b === false ? '' : substr($js, $a, $b - $a); };
// Une couleur du dashboard peut être un jeton de global.css (décision 26 du 05/12/2026 : `var(--color-creme)`) : il est
// lu dans la feuille, et c'est sa valeur qui se compare à celle du catalogue.
$jetons = (string) file_get_contents(__DIR__ . '/../../shared/public/assets/ds/global.css');
$valeur = static function (string $c) use ($jetons): string {
    if (preg_match('/^var\((--[\w-]+)\)$/', $c, $j) === 1) { $c = preg_match('/\n\s*' . preg_quote($j[1], '/') . ':\s*(#[0-9A-Fa-f]{6})\s*;/', $jetons, $v) === 1 ? $v[1] : $c; }
    return strtoupper($c);
};
$lire = static function (string $bloc) use ($valeur): array {
    preg_match_all("/\\{ cle: '([\\w-]+)', couleur: '(#[0-9A-Fa-f]{6}|var\\(--[\\w-]+\\))', encre: '(#[0-9A-Fa-f]{6}|var\\(--[\\w-]+\\))'/", $bloc, $m, PREG_SET_ORDER);
    return array_map(static fn ($x) => [$x[1], $valeur($x[2]), $valeur($x[3])], $m);
};
$duCat = $lire($bloc($cat, 'var MANUELS = [')); $duDash = $lire($bloc($dash, 'const MANUELS = ['));
verifie('le catalogue a ses manuels', count($duCat) >= 7, (string) count($duCat));
verifie('le dashboard en dessine autant, mêmes clés, mêmes couleurs, même ordre', $duDash === $duCat, json_encode([$duCat, $duDash]));
foreach ($duCat as [$cle]) {
    preg_match("/cle: '$cle'[^\\n]*?titre: \\{ fr: '([^']+)'/s", $bloc($cat, 'var MANUELS = ['), $t) || preg_match("/cle: '$cle'.*?titre: \\{ fr: '([^']+)'/s", $bloc($cat, 'var MANUELS = ['), $t);
    verifie("« $cle » : le titre du catalogue", isset($t[1]) && str_contains($dash, "cle: '$cle'") && str_contains($bloc($dash, 'const MANUELS = ['), "titre: '" . $t[1] . "'"), $t[1] ?? '?');
    if (preg_match("/cle: '$cle'[^\\n]*\\bequipe: true/", $bloc($cat, 'var MANUELS = [')) === 1) {
        // Un manuel sans illustration de la marque (L'équipe IA) : quatre portraits d'agents, comme sa couverture au catalogue.
        preg_match("/cle: '$cle'.*?robots: \\[([^\\]]*)\\]/s", $bloc($dash, 'const MANUELS = ['), $r);
        preg_match_all("/'([\\w-]+)'/", $r[1] ?? '', $rob);
        $manque = array_values(array_filter($rob[1], static fn (string $f): bool => !is_file(__DIR__ . '/../../trooper/public/trooper/metiers/trooper_M04-direction_' . $f . '.svg')));
        verifie("« $cle » : quatre portraits d’agents, et les fichiers existent", count($rob[1]) === 4 && $manque === [] && str_contains($dash, "const ROBOTS = '/trooper/metiers/trooper_M04-direction_';"), json_encode($manque ?: $rob[1]));
        continue;
    }
    preg_match("/\\b$cle: '\\.\\.\\/\\.\\.\\/([^']+)'/", $cat, $i);
    verifie("« $cle » : l’illustration du catalogue, et le fichier existe", isset($i[1]) && str_contains($dash, "illu: '../" . $i[1] . "'")
        && (is_file(__DIR__ . '/../../panel/public/' . $i[1]) || is_file(__DIR__ . '/../../shared/public/' . $i[1]) || is_file(__DIR__ . '/../../consultant/public/' . $i[1]) || is_file(__DIR__ . '/../public/' . $i[1])), $i[1] ?? '?');
}
verifie('« Feuilleter » mène au feuilletage du catalogue, « PDF » à son impression', str_contains($dash, "const CATALOGUE = '../formation/catalogue/';") && str_contains($dash, "CATALOGUE + '#/m/' + m.cle") && str_contains($dash, '${lien}/imprimer'));
verifie('le catalogue sert ces adresses', str_contains($cat, '#/m/<cle>/imprimer'));
echo "\n$ok ok, $ko KO\n";
exit($ko ? 1 : 0);

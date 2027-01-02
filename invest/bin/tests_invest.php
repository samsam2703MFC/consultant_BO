#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests de l'espace investisseurs.
 *
 *   php invest/bin/tests_invest.php          les règles (invest_regles.php), sans base
 *   INVEST_TEST_DSN='mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=inv_test' INVEST_TEST_USER=… INVEST_TEST_PASS=… php …
 *                                            et le parcours complet : comptes, droits, présentation, prêts, documents
 *
 * La base de test doit s'appeler *test* : ses tables inv_* sont vidées.
 */

ob_start();   // http_response_code() et setcookie() ne se posent qu'avant toute sortie
require_once __DIR__ . '/../src/invest_regles.php';

$fautes = 0; $n = 0;
function verif(string $quoi, mixed $a, mixed $b = true): void
{
    global $fautes, $n; $n++;
    if ($a == $b && gettype($a) === gettype($b)) { return; }
    $fautes++; echo "  KO $quoi : " . json_encode($a, JSON_UNESCAPED_UNICODE) . ' au lieu de ' . json_encode($b, JSON_UNESCAPED_UNICODE) . "\n";
}

// --- les règles ----------------------------------------------------------------------------------------------------------
$R = investReglagesDefaut();
verif('75.000 € dont 25.000 € par la marque', investReuni($R, []), ['but' => 75000.0, 'marque' => 25000.0, 'investisseurs' => 0.0, 'reste' => 50000.0]);
verif('un intérêt ne compte pas', investReuni($R, [['statut' => 'interet', 'montant' => 9000], ['statut' => 'contrat', 'montant' => 20000], ['statut' => 'annule', 'montant' => 5000]])['reste'], 30000.0);

verif('aucun accord : tout est caché, le total se montre', investVisibles(['1', '2', '3'], [], []), ['montres' => [], 'caches' => ['1', '2', '3'], 'total' => true]);
verif('le prêteur voit son magasin', investVisibles(['1', '2', '3'], [], ['2'])['montres'], ['2']);
verif('un seul caché se déduirait : les accordés se cachent avec lui', investVisibles(['1', '2', '3'], ['1', '3'], []), ['montres' => [], 'caches' => ['1', '2', '3'], 'total' => true]);
verif('deux à couvrir : le sien et un accordé', investVisibles(['1', '2', '3', '4'], ['1'], ['4']), ['montres' => ['1', '4'], 'caches' => ['2', '3'], 'total' => true]);
verif('un seul caché, rien pour le couvrir : pas de total', investVisibles(['1', '2'], [], ['1']), ['montres' => ['1'], 'caches' => ['2'], 'total' => false]);
foreach ([2, 3, 4, 5] as $k) {
    $S = array_map('strval', range(1, $k));
    for ($a = 0; $a < 2 ** $k; $a++) { for ($p = 0; $p < 2 ** $k; $p++) {
        $f = static fn (int $m): array => array_values(array_filter($S, static fn (string $s): bool => (bool) ($m >> ((int) $s - 1) & 1)));
        $v = investVisibles($S, $f($a), $f($p));
        if ($v['total'] && count($v['caches']) === 1) { verif("jamais le total avec un seul caché ($k, $a, $p)", false); }
        if (array_diff($v['montres'], $f($a), $f($p)) !== []) { verif("jamais montré sans accord ni prêt ($k, $a, $p)", false); }
    } }
}

$pret = ['nature' => 'pret', 'statut' => 'en_cours', 'montant' => 10000, 'taux' => 10, 'duree' => 5, 'debut' => '2024-02-29', 'paiements' => [['genre' => 'interets', 'montant' => 1000]], 'libelle' => 'A'];
$e = investEcheancier($pret);
verif('cinq paiements', count($e), 5); verif('29 février → 28', $e[0]['le'], '2025-02-28'); verif('le capital à la fin', [$e[3]['capital'], $e[4]['capital'], $e[4]['interets']], [0.0, 10000.0, 1000.0]);
$act = ['nature' => 'actions', 'statut' => 'en_cours', 'montant' => 9000, 'nbActions' => 100, 'paiements' => [], 'libelle' => 'B'];
$s = investSituation([$pret, $act], 100.0, '2026-06-01');
verif('le gain payé et la hausse restent à part', [$s['place'], $s['valeur'], $s['gain'], $s['hausse']], [19000.0, 20000.0, 1000.0, 1000.0]);
verif('prochain paiement', $s['prochain']['le'], '2027-02-28');
verif('sans prix de l’action, pas de hausse', investSituation([$act], null, '2026-06-01')['hausse'], null);

$m = ['ca' => 100.0, 'matieres' => 37.0, 'personnel' => 26.0, 'frais' => 19.0]; $mois = investMois('2026-12', 12); $serie = array_fill_keys($mois, $m);
verif('douze mois', [$mois[0], $mois[11]], ['2026-01', '2026-12']);
verif('le résultat', investCompte($serie, $mois)['resultat'], 216.0);
verif('un coût absent : résultat inconnu, pas zéro', investCompte(['2026-12' => ['frais' => null] + $m] + $serie, $mois)['resultat'], null);
verif('valeur inconnue sans les douze mois', investValeur(array_slice($serie, 0, 11, true), '2026-12', 3.0), null);
verif('coût « indispo » inconnu', investMoisMagasin(100.0, ['indispo' => true, 'matiere' => 5])['matieres'], null);
verif('mois sans vente', investMoisMagasin(0.0, []), null);

verif('Asima garde plus de la moitié', investReglagesValider(['partAsima' => 50], $R)[0], null);
verif('la marque sous le but', investReglagesValider(['partMarque' => 75000], $R)[0], null);
verif('un réglage absent reste', investReglagesValider(['taux' => '9'], $R)[0]['duree'], 5);
verif('mot de passe court refusé', investMdpRefus('court') !== null);

$fin = static function () use (&$fautes, &$n): never { echo $fautes === 0 ? "$n vérifications, tout est juste.\n" : "$fautes faute(s) sur $n.\n"; exit($fautes === 0 ? 0 : 1); };
$dsn = (string) getenv('INVEST_TEST_DSN');
if ($dsn === '') { echo "  (INVEST_TEST_DSN absent : les règles seulement)\n"; $fin(); }
if (!preg_match('/dbname=\w*test/', $dsn)) { echo "La base doit s'appeler *test*.\n"; exit(1); }

// --- doublures du cockpit ------------------------------------------------------------------------------------------------
final class Db
{
    private static ?PDO $p = null;
    public static function pdo(): PDO { return self::$p ??= new PDO((string) getenv('INVEST_TEST_DSN'), (string) getenv('INVEST_TEST_USER'), (string) getenv('INVEST_TEST_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]); }
    public static function exec(string $q, array $p = []): int { $s = self::pdo()->prepare($q); $s->execute($p); return $s->rowCount(); }
    public static function rows(string $q, array $p = []): array { $s = self::pdo()->prepare($q); $s->execute($p); return $s->fetchAll(); }
    public static function row(string $q, array $p = []): ?array { return self::rows($q, $p)[0] ?? null; }
}
$GLOBALS['REGL'] = []; $GLOBALS['CLES'] = []; $GLOBALS['CORPS'] = []; $GLOBALS['QUI'] = null;
function setting(string $k, mixed $d = null): mixed { return $GLOBALS['REGL'][$k] ?? $d; }
function settingEcrire(string $k, mixed $v): void { $GLOBALS['REGL'][$k] = $v; }
function erpCle(string $k): string { return $GLOBALS['CLES'][$k] ?? ''; }
function erpCleEcrire(string $k, string $v, bool $secret, string $i, string $p = 'commun'): void { $GLOBALS['CLES'][$k] = $v; }
function journalAdd(mixed ...$x): void {}
function body(): array { return $GLOBALS['CORPS']; }
function accesIdentite(): ?array { return $GLOBALS['QUI']; }
function viMagasins(): array { $o = []; foreach (['91', '92', '93', '94'] as $i) { $o[$i] = ['id' => $i, 'nom' => "Essai - M$i", 'court' => "M$i"]; } return $o; }
function erpLireRecrutement(string $r): ?array
{
    $e = static fn (int $id, string $v, ?array $c): array => ['id' => $id, 'ville' => $v, 'lieu' => 'Rue secrète 1', 'cp' => '5000', 'province' => 'Namur', 'lat' => null, 'lng' => null, 'type' => 'prospect', 'surface' => 150, 'score' => 70,
        'menages' => 9000, 'concurrents' => 3, 'ca' => 812345.0, 'caSource' => 'dossier', 'loyer' => 3800.0, 'charges' => null, 'ouverture' => null, 'budget' => ['total' => null, 'apport' => null, 'credit' => null, 'leasing' => null, 'mensualite' => null], 'candidat' => $c];
    $c = ['id' => 10, 'nom' => 'Camille Secret', 'prenom' => 'Camille', 'email' => 'camille@exemple.test', 'langue' => 'fr', 'ferme' => false, 'retenu' => false, 'etape' => 2, 'rendezVous' => []];
    return ['etapes' => ['Un', 'Deux', 'Trois'], 'emplacements' => [$e(1, 'Ville-Un', $c), $e(2, 'Ville-Deux', null)], 'lu' => date('c')];
}
function rcServi(string $k, mixed ...$x): array
{
    $mag = []; foreach (viMagasins() as $i => $m) { $s = array_fill_keys(investMois('2026-12', 24), ['ca' => 50000.0 + (int) $i, 'matieres' => 18000.0, 'personnel' => 13000.0, 'frais' => 9000.0]);
        $mag[] = ['id' => (string) $i, 'nom' => $m['court'], 'serie' => $s, 'ttc' => array_map(static fn (array $x): float => $x['ca'], $s), 'budget' => [], 'mesures' => ['google' => 4.6, 'taches' => 96.0, 'visite' => null]]; }
    return ['fin' => '2026-12', 'magasins' => $mag, 'complet' => true];
}
require_once __DIR__ . '/../src/invest.php';
require_once __DIR__ . '/../src/invest_gestion.php';

foreach (array_column(Db::rows("SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'inv\\_%'"), 't') as $t) { Db::exec("TRUNCATE TABLE `$t`"); }

/** Un appel : [code, réponse]. $qui : 'siege', un numéro de compte, ou null. */
function appel(mixed $qui, string $methode, string $chemin, array $corps = []): array
{
    http_response_code(200); $GLOBALS['CORPS'] = $corps; $GLOBALS['QUI'] = $qui === 'siege' ? ['role' => 'siege', 'nom' => 'Test'] : ($qui === 'franchise' ? ['role' => 'franchise', 'nom' => 'F'] : null);
    unset($_COOKIE[INVEST_COOKIE]);
    if (is_int($qui)) { $c = Db::row('SELECT * FROM inv_compte WHERE id = ?', [$qui]); $f = time() + 60; $_COOKIE[INVEST_COOKIE] = "$qui.$f." . investSigne($qui, $f, (string) $c['mdp_hash']); }
    $r = investRoutePublique($methode, '/invest' . $chemin) ?? investRoute($methode, '/invest' . $chemin);
    return [http_response_code(), $r];
}
$code = static fn (mixed ...$x): int => appel(...$x)[0];

foreach (['/espace', '/candidat', '/documents/1', '/gestion'] as $c) { verif("fermé sans session : $c", $code(null, 'GET', $c), 401); }
verif('un franchisé n’ouvre pas la gestion', $code('franchise', 'GET', '/gestion'), 401);
verif('demande sans la phrase du risque', $code(null, 'POST', '/demandes', ['nom' => 'Ada', 'telephone' => '0470000000', 'email' => 'a@exemple.test']), 422);

$compte = static function (array $b): int { [, $r] = appel('siege', 'POST', '/gestion/comptes', $b); verif('compte créé', isset($r['invitation'])); [$c] = appel(null, 'POST', '/connexion/motdepasse', ['jeton' => $r['invitation'], 'motDePasse' => 'motdepasse-essai']); verif('mot de passe choisi', $c, 200);
    verif('le lien ne sert qu’une fois', appel(null, 'POST', '/connexion/motdepasse', ['jeton' => $r['invitation'], 'motDePasse' => 'motdepasse-essai'])[0], 403); return (int) $r['id']; };
$a = $compte(['nom' => 'Ada Prêteuse', 'email' => 'a@exemple.test']); $b = $compte(['nom' => 'Bob Prêteur', 'email' => 'b@exemple.test']); $cand = $compte(['role' => 'candidat', 'candidatId' => 10]);
verif('un candidat n’ouvre pas l’espace investisseurs', $code($cand, 'GET', '/espace'), 403); verif('ni l’inverse', $code($a, 'GET', '/candidat'), 403);

foreach ([1, 2] as $i) { verif('publié', $code('siege', 'PUT', "/gestion/projets/$i", ['publie' => true, 'ouverture' => '', 'parking' => '', 'pointFort' => 'Calme.', 'pointSuivre' => 'Caisse.', 'shopId' => '']), 200); }
$pub = json_encode(appel(null, 'GET', '/public')[1]);
foreach (['Camille', 'Rue secr', '812345', 'exemple.test'] as $x) { verif("la page publique tait « $x »", str_contains($pub, $x), false); }
verif('le candidat reste caché avant la relecture', str_contains((string) json_encode(appel($a, 'GET', '/espace')[1]), 'Camille'), false);
$pres = ['age' => '34 ans', 'metier' => 'Chef de rayon', 'formation' => '', 'langues' => 'Français', 'projet' => 'Un coin café.', 'video' => '', 'experience' => [], 'presentation' => 'Dix ans de commerce.', 'mot' => 'Bonjour.', 'accord' => true, 'envoyer' => true];
verif('un lien vidéo en http ou script est refusé', $code($cand, 'PUT', '/candidat/presentation', ['video' => 'javascript:alert(1)'] + $pres), 422);
verif('présentation envoyée', $code($cand, 'PUT', '/candidat/presentation', $pres), 200);
verif('pas encore visible', str_contains((string) json_encode(appel($a, 'GET', '/espace')[1]), 'Dix ans'), false);
verif('relue et publiée', $code('siege', 'PUT', '/gestion/presentations/10', ['action' => 'publier']), 200);
$esp = (string) json_encode(appel($a, 'GET', '/espace')[1]);
verif('visible', str_contains($esp, 'Dix ans')); verif('sans le nom de famille', str_contains($esp, 'Secret'), false);

verif('au-dessus du reste', $code($a, 'POST', '/espace/interets', ['oppId' => 1, 'montant' => 50001]), 422);
verif('sous le minimum', $code($a, 'POST', '/espace/interets', ['oppId' => 1, 'montant' => 4999]), 422);
verif('intérêt incognito', $code($a, 'POST', '/espace/interets', ['oppId' => 1, 'montant' => 20000, 'incognito' => true]), 200);
verif('un seul par magasin', $code($a, 'POST', '/espace/interets', ['oppId' => 1, 'montant' => 20000]), 409);
$p = (int) Db::row('SELECT id FROM inv_placement')['id'];
verif('un autre ne le retire pas', $code($b, 'DELETE', "/espace/interets/$p") !== 200);
verif('contrat', $code('siege', 'PUT', "/gestion/placements/$p", ['statut' => 'contrat']), 200);
verif('jamais plus que 50.000 €', $code('siege', 'POST', '/gestion/placements', ['compteId' => $b, 'nature' => 'pret', 'oppId' => 1, 'montant' => 30001, 'statut' => 'contrat']), 409);
verif('un investisseur ne voit pas le nom incognito', str_contains((string) json_encode(appel($b, 'GET', '/espace')[1]), 'Ada'), false);
verif('le candidat le voit', str_contains((string) json_encode(appel($cand, 'GET', '/candidat')[1]), 'Ada'));

verif('prix et nombre d’actions', $code('siege', 'PUT', '/gestion/reglages', ['prixAction' => 100, 'nbActions' => 1000]), 200);
verif('49 % au plus', $code('siege', 'POST', '/gestion/placements', ['compteId' => $b, 'nature' => 'actions', 'nbActions' => 491, 'statut' => 'contrat']), 409);
verif('490 actions passent', $code('siege', 'POST', '/gestion/placements', ['compteId' => $b, 'nature' => 'actions', 'nbActions' => 490, 'statut' => 'contrat']), 200);

verif('prêt à un magasin ouvert', $code('siege', 'POST', '/gestion/placements', ['compteId' => $a, 'nature' => 'pret', 'shopId' => '91', 'montant' => 10000, 'statut' => 'en_cours', 'debut' => '2026-01-01']), 200);
$vus = static fn (int $q): array => array_column(appel($q, 'GET', '/espace')[1]['magasins']['magasins'], 'rapports', 'id');
verif('elle voit son magasin seul', array_keys($vus($a)), [91]); verif('l’autre aucun', $vus($b), []);
verif('un accord exige sa date', $code('siege', 'PUT', '/gestion/magasins/92', ['accord' => true, 'accordLe' => '']), 422);
appel('siege', 'PUT', '/gestion/magasins/92', ['accord' => true, 'accordLe' => '2026-12-01']);
verif('accordé : les objectifs, pas le rapport', $vus($b), [92 => null]);

foreach ([['magasin', '91'], ['compte', (string) $a], ['type', '']] as [$c, $ref]) { investDocumentEcrire($c, $ref, 'x', '', 'x', 'application/pdf', 'test'); }
$D = array_column(Db::rows('SELECT * FROM inv_document'), null, 'cible'); $moi = static fn (int $q): array => (array) Db::row('SELECT * FROM inv_compte WHERE id = ?', [$q]);
foreach (['magasin' => [true, false], 'compte' => [true, false], 'type' => [true, true]] as $c => [$x, $y]) { verif("document $c", [investDocumentPermis($D[$c], $moi($a)), investDocumentPermis($D[$c], $moi($b))], [$x, $y]); }
verif('un candidat n’ouvre pas les documents des investisseurs', [investDocumentPermis($D['magasin'], $moi($cand)), investDocumentPermis($D['compte'], $moi($cand))], [false, false]);

for ($i = 0; $i < INVEST_ESSAIS; $i++) { appel(null, 'POST', '/connexion', ['email' => 'b@exemple.test', 'motDePasse' => 'faux']); }
verif('bloqué après huit essais, même avec le bon', $code(null, 'POST', '/connexion', ['email' => 'b@exemple.test', 'motDePasse' => 'motdepasse-essai']), 429);
appel('siege', 'PUT', "/gestion/comptes/$a", ['actif' => false]);
verif('un compte fermé perd sa session', $code($a, 'GET', '/espace'), 401);
$fin();

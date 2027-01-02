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

foreach (['0470 12 34 56', '+32 (0)470 12 34 56', '0032470123456', '32470123456', '+320470123456'] as $x) { verif("mobile $x", investMobile($x), '+32470123456'); }
verif('un fixe belge n’est pas un mobile', investMobile('010 12 34 56'), null); verif('ni un texte', investMobile('abc'), null); verif('un mobile polonais', investMobile('+48 600 700 800'), '+48600700800');
// Le CRM ne laisse partir que ce texte : les deux doivent se suivre.
preg_match('/\$formeInvest = "(.+)";/', (string) file_get_contents(__DIR__ . '/../../recrutement/app/crm/api/index.php'), $fi);
verif('le CRM accepte le texte du SMS', preg_match(str_replace('\\\\', '\\', $fi[1] ?? '//'), investTexteSms('048291')), 1);
verif('rien derrière', preg_match(str_replace('\\\\', '\\', $fi[1] ?? '//'), investTexteSms('048291') . ' http://x'), 0);
verif('un seul SMS', mb_strlen(investTexteSms('048291')) <= 160);

$rep = ['vie' => ['indep'], 'exp' => ['bourse', 'immo'], 'type' => ['batisseur'], 'perte' => ['ok'], 'temps' => ['apres'], 'gout' => ['marque'], 'appel' => ['soir'], 'mot' => ' Namur '];
verif('réponses lues', investReponses($rep)['mot'] ?? null, 'Namur');
foreach (['une absente' => ['vie' => []], 'une inconnue' => ['type' => ['roi']], 'deux types' => ['type' => ['deux', 'sais']], 'jamais et en bourse' => ['exp' => ['non', 'bourse']], 'pas une liste' => ['perte' => 'ok'], 'un tableau dans la liste' => ['perte' => [['ok']]]] as $x => $y) { verif("réponses refusées : $x", investReponses($y + $rep), null); }
$pp = static fn (array $y, bool $a = true): string => investProposition(investReponses($y + $rep), $a);
verif('bâtisseur : les actions', $pp([]), 'actions'); verif('sans actions à vendre : le prêt', $pp([], false), 'pret'); verif('un coup dur : jamais les actions', $pp(['perte' => ['dur']]), 'pret');
verif('ne peut pas perdre : attendre', $pp(['perte' => ['non']]), 'attendre'); verif('besoin avant : attendre', $pp(['temps' => ['avant']]), 'attendre'); verif('les deux', $pp(['type' => ['deux']]), 'deux');
verif('ne sait pas, aime la marque', $pp(['type' => ['sais']]), 'actions'); verif('ne sait pas, aime aider', $pp(['type' => ['sais'], 'gout' => ['marque', 'cand']]), 'pret');
verif('questionnaire fermé au départ', investReglagesDefaut()['questionnaire'], false);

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
$GLOBALS['SMS'] = []; $GLOBALS['SMSOK'] = true; $GLOBALS['LANDING'] = null;
function connexionSmsEnvoyer(string $t, string $x): bool { if ($GLOBALS['SMSOK']) { $GLOBALS['SMS'][] = [$t, $x]; } return $GLOBALS['SMSOK']; }
function codeSms(): string { return preg_match('/est (\d{3}) (\d{3})\./', (string) (end($GLOBALS['SMS'])[1] ?? ''), $m) ? $m[1] . $m[2] : ''; }
$GLOBALS['invest_landing_test'] = static fn (string $c): ?string => $GLOBALS['LANDING'];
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
    if (is_int($qui)) { $c = Db::row('SELECT * FROM inv_compte WHERE id = ?', [$qui]); $f = time() + 60; $_COOKIE[INVEST_COOKIE] = "$qui.$f." . investSigne($f, $c); }
    $r = investRoutePublique($methode, '/invest' . $chemin) ?? investRoute($methode, '/invest' . $chemin);
    return [http_response_code(), $r];
}
$code = static fn (mixed ...$x): int => appel(...$x)[0];

foreach (['/espace', '/candidat', '/documents/1', '/gestion'] as $c) { verif("fermé sans session : $c", $code(null, 'GET', $c), 401); }
verif('un franchisé n’ouvre pas la gestion', $code('franchise', 'GET', '/gestion'), 401);
verif('demande sans la phrase du risque', $code(null, 'POST', '/demandes', ['nom' => 'Ada', 'telephone' => '0470000000', 'email' => 'a@exemple.test']), 422);

/** Le temps passe : les codes de ce compte ont une minute, ou une heure, de plus. */
$vieillir = static function (int $id, int $s): void { Db::exec("UPDATE inv_code SET cree_le = cree_le - INTERVAL $s SECOND, fin = fin - INTERVAL $s SECOND WHERE compte_id = ?", [$id]); };
$compte = static function (array $b) use ($vieillir): int {
    [, $r] = appel('siege', 'POST', '/gestion/comptes', $b + ['telephone' => '0470 12 34 56']); verif('compte créé', isset($r['invitation'])); $id = (int) $r['id']; $mdp = ['jeton' => $r['invitation'], 'motDePasse' => 'motdepasse-essai'];
    [$c, $k] = appel(null, 'POST', '/connexion/motdepasse', $mdp); verif('mot de passe choisi : un code, pas de session', [$c, $k['etape'] ?? null, isset($k['vers']), $k['numero'] ?? null], [200, 'code', false, '56']);
    verif('sans le code, le mot de passe n’est pas posé', Db::row('SELECT mdp_hash FROM inv_compte WHERE id = ?', [$id])['mdp_hash'], null);
    [$c, $v] = appel(null, 'POST', '/connexion/code', ['jeton' => $k['jeton'], 'code' => substr(codeSms(), 0, 3) . ' ' . substr(codeSms(), 3)]); verif('le code ouvre', [$c, isset($v['vers'])], [200, true]);
    verif('le code ne sert qu’une fois', appel(null, 'POST', '/connexion/code', ['jeton' => $k['jeton'], 'code' => codeSms()])[0], 403);
    verif('le lien ne sert qu’une fois', appel(null, 'POST', '/connexion/motdepasse', $mdp)[0], 403); $vieillir($id, 7200); return $id; };
verif('pas de compte sans mobile', $code('siege', 'POST', '/gestion/comptes', ['nom' => 'Sans Mobile', 'email' => 'z@exemple.test', 'telephone' => '010 12 34 56']), 422);
$a = $compte(['nom' => 'Ada Prêteuse', 'email' => 'a@exemple.test']); $b = $compte(['nom' => 'Bob Prêteur', 'email' => 'b@exemple.test']); $cand = $compte(['role' => 'candidat', 'candidatId' => 10]);
verif('un candidat n’ouvre pas l’espace investisseurs', $code($cand, 'GET', '/espace'), 403); verif('ni l’inverse', $code($a, 'GET', '/candidat'), 403);

foreach ([1, 2] as $i) { verif('publié', $code('siege', 'PUT', "/gestion/projets/$i", ['publie' => true, 'ouverture' => '', 'parking' => '', 'pointFort' => 'Calme.', 'pointSuivre' => 'Caisse.', 'shopId' => '']), 200); }
$pub = json_encode(appel(null, 'GET', '/public')[1]);
foreach (['Camille', 'Rue secr', '812345', 'exemple.test', 'Ville-Un', '75000', '25000', '50000', 'taux', 'duree', 'reglages', 'reuni'] as $x) { verif("la page publique tait « $x »", str_contains($pub, $x), false); }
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

// --- les vues du magasin
foreach (INVEST_VUES as $v) { investDocumentEcrire('vue', $v, 'Vue', '', 'x', 'image/jpeg', 'test'); }
$vue = (array) Db::row("SELECT * FROM inv_document WHERE cible = 'vue' LIMIT 1");
verif('une vue : les investisseurs, jamais un candidat', [investDocumentPermis($vue, $moi($b)), investDocumentPermis($vue, $moi($cand))], [true, false]);
verif('une vue fermée sans session', $code(null, 'GET', '/documents/' . $vue['id']), 401);
verif('l’espace donne les cinq places', array_keys((array) appel($b, 'GET', '/espace')[1]['vues']), INVEST_VUES);
$_POST = ['cible' => 'vue', 'ref' => 'ailleurs']; verif('une place inconnue est refusée', $code('siege', 'POST', '/gestion/documents'), 422); $_POST = [];

// --- la connexion par SMS
$entrer = ['email' => 'b@exemple.test', 'motDePasse' => 'motdepasse-essai']; $nbSms = count($GLOBALS['SMS']);
[$c, $k] = appel(null, 'POST', '/connexion', $entrer); verif('mot de passe juste : un code, pas de session', [$c, $k['etape'] ?? null, isset($k['vers'])], [200, 'code', false]);
verif('un SMS au mobile du compte', [count($GLOBALS['SMS']) - $nbSms, end($GLOBALS['SMS'])[0]], [1, '+32470123456']);
verif('ni le code ni le jeton en clair', str_contains((string) json_encode(Db::rows('SELECT * FROM inv_code')), codeSms()) || str_contains((string) json_encode(Db::rows('SELECT * FROM inv_code')), $k['jeton']), false);
verif('pas deux codes dans la minute', $code(null, 'POST', '/connexion', $entrer), 429); verif('ni par « nouveau code »', $code(null, 'POST', '/connexion/renvoyer', ['jeton' => $k['jeton']]), 429);
$faux = codeSms() === '000000' ? '000001' : '000000';
for ($i = 4; $i >= 0; $i--) { [$c, $x] = appel(null, 'POST', '/connexion/code', ['jeton' => $k['jeton'], 'code' => $faux]); verif("faux code, reste $i", [$c, str_contains($x['error'], "Encore $i essai")], [401, $i > 0]); }
verif('cinq faux : le bon ne vaut plus', $code(null, 'POST', '/connexion/code', ['jeton' => $k['jeton'], 'code' => codeSms()]), 403);
$vieillir($b, 61); $vieux = codeSms();
[$c, $k2] = appel(null, 'POST', '/connexion/renvoyer', ['jeton' => $k['jeton']]); verif('nouveau code après une minute', [$c, isset($k2['jeton'])], [200, true]);
verif('l’ancienne étape est morte', $code(null, 'POST', '/connexion/code', ['jeton' => $k['jeton'], 'code' => $vieux]), 403);
$vieillir($b, 601); verif('dix minutes passées : refusé', $code(null, 'POST', '/connexion/code', ['jeton' => $k2['jeton'], 'code' => codeSms()]), 403);
[, $k] = appel(null, 'POST', '/connexion', $entrer); verif('le bon code ouvre son espace', appel(null, 'POST', '/connexion/code', ['jeton' => $k['jeton'], 'code' => codeSms()])[1]['vers'] ?? null, '../espace/');
verif('le jeton d’un autre ou inventé', $code(null, 'POST', '/connexion/code', ['jeton' => str_repeat('a', 48), 'code' => '123456']), 403);
$vieillir($b, 61); $GLOBALS['SMSOK'] = false; $nb = count(Db::rows('SELECT id FROM inv_code')); verif('SMS non parti : dit, et pas compté', [$code(null, 'POST', '/connexion', $entrer), count(Db::rows('SELECT id FROM inv_code'))], [502, $nb]); $GLOBALS['SMSOK'] = true;
$c = 200; for ($i = 0; $i < INVEST_CODES_HEURE && $c === 200; $i++) { $c = $code(null, 'POST', '/connexion', $entrer); $vieillir($b, 61); } verif('cinq codes par heure au plus', $c, 429);
$vieillir($b, 7200); Db::exec("UPDATE inv_compte SET telephone = '' WHERE id = ?", [$b]); verif('sans mobile, personne n’entre', $code(null, 'POST', '/connexion', $entrer), 403);
$f = time() + 60; $avant = investSigne($f, $moi($b)); verif('mobile changé par l’équipe', $code('siege', 'PUT', "/gestion/comptes/$b", ['telephone' => '0471 00 00 11']), 200);
verif('les sessions ouvertes tombent', hash_equals($avant, investSigne($f, $moi($b))), false); verif('le compte reste ouvert', (int) $moi($b)['actif'], 1); verif('un fixe est refusé', $code('siege', 'PUT', "/gestion/comptes/$b", ['telephone' => '010 12 34 56']), 422);

// --- le questionnaire
$dem = ['nom' => 'Zoé Essai', 'telephone' => '0470000000', 'email' => 'q@exemple.test', 'risque' => true];
verif('fermé : pas de suite', isset(appel(null, 'POST', '/demandes', $dem)[1]['suite']), false); verif('fermé : refusé', $code(null, 'POST', '/questionnaire', ['suite' => str_repeat('a', 48), 'reponses' => $rep]), 404);
verif('l’équipe l’essaie ; sans action à vendre, le prêt', appel('siege', 'POST', '/gestion/essai', ['reponses' => $rep])[1]['proposition'] ?? null, 'pret'); verif('l’essai reste au siège', $code(null, 'GET', '/gestion/essai'), 401);
verif('ouvert dans les conditions', $code('siege', 'PUT', '/gestion/reglages', ['questionnaire' => true]), 200);
$su = appel(null, 'POST', '/demandes', $dem)[1]['suite'] ?? ''; verif('une suite', strlen($su), 48);
verif('un jeton inventé', $code(null, 'POST', '/questionnaire', ['suite' => str_repeat('b', 48), 'reponses' => $rep]), 403); verif('incomplet', $code(null, 'POST', '/questionnaire', ['suite' => $su, 'reponses' => ['vie' => ['indep']]]), 422);
verif('répondu', appel(null, 'POST', '/questionnaire', ['suite' => $su, 'reponses' => $rep])[1]['proposition'] ?? null, 'pret'); appel(null, 'POST', '/questionnaire', ['suite' => $su, 'reponses' => $rep, 'rappel' => true]);
$vu = array_values(array_filter(appel('siege', 'GET', '/gestion')[1]['demandes'], static fn (array $d): bool => $d['reponses'] !== null)); verif('dans la gestion', [count($vu), $vu[0]['proposition'], (int) $vu[0]['rappel'], $vu[0]['montant'], isset($vu[0]['suite_hash'])], [1, 'pret', 1, '', false]);
appel('siege', 'DELETE', '/gestion/demandes/' . $vu[0]['id']); verif('refusée : ses réponses s’effacent', Db::row('SELECT reponses FROM inv_demande WHERE id = ?', [$vu[0]['id']])['reponses'], null); verif('et le jeton ne sert plus', $code(null, 'POST', '/questionnaire', ['suite' => $su, 'reponses' => $rep]), 403);

// --- les textes du CMS
$cms = static function (?string $r): array { unset($GLOBALS['REGL']['investCms']['le']); $GLOBALS['LANDING'] = $r; return appel(null, 'GET', '/public')[1]['cms']; };
verif('CMS muet : la page garde les siens', $cms(null), ['textes' => [], 'photos' => []]);
$bon = json_encode(['fr' => ['haut.titre' => 'Bonjour <b>', 'Mauvaise clé' => 'x'], 'photos' => [['id' => 1, 'slot' => 'haut', 'image_path' => 'img/uploads/a.webp', 'caption_fr' => 'A'], ['id' => 2, 'slot' => 'haut', 'image_path' => 'img/../config.png'], ['id' => 3, 'slot' => 'haut', 'image_path' => 'lp_api.php']]]);
$x = $cms($bon); verif('textes lus', $x['textes'], ['haut.titre' => 'Bonjour <b>']); verif('seulement les images du CMS', array_column($x['photos'], 'id'), [1]); verif('muet ensuite : la dernière lecture', $cms(null), $x);
verif('une photo hors de la page', $code(null, 'GET', '/photos/2'), 404); verif('une page HTML à la place d’une photo', (static function () use ($code) { $GLOBALS['LANDING'] = '<html>'; return $code(null, 'GET', '/photos/1'); })(), 404);

for ($i = 0; $i < INVEST_ESSAIS; $i++) { appel(null, 'POST', '/connexion', ['email' => 'b@exemple.test', 'motDePasse' => 'faux']); }
verif('bloqué après huit essais, même avec le bon', $code(null, 'POST', '/connexion', ['email' => 'b@exemple.test', 'motDePasse' => 'motdepasse-essai']), 429);
appel('siege', 'PUT', "/gestion/comptes/$a", ['actif' => false]);
verif('un compte fermé perd sa session', $code($a, 'GET', '/espace'), 401);
$fin();

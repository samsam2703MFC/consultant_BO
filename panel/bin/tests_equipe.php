#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests de Mon équipe (panel/src/equipe.php) — sans base, sans réseau : le panel est une doublure.
 *
 *   php panel/bin/tests_equipe.php
 *
 * La carte des responsabilités reprend les cas des tests du module du panel (paquet panel-team-files,
 * tests/Team/TeamManagementTest.php) : produits uniques, seuls les actifs du magasin, jamais un autre magasin ni un
 * secret, poste général distinct d'un secteur vide ; les postes d'une personne (identifiants validés, verrou 409,
 * personne d'un autre magasin, désactivée) ; puis le planning : les services, les chevauchements, les paliers du budget
 * (17 / 20 / 22 %), l'objectif du jour, les creux habituels des temps morts.
 */

// Les codes HTTP des routes se posent après nos lignes : la sortie attend la fin.
ob_start();

// --- doublures -----------------------------------------------------------------------------------------------------
final class Db
{
    public static array $rows = [];
    public static array $roul = [];          // panel_equipe_roulement : [['employe_id' => …, 'lettre' => …]]
    public static ?string $matrice = null;   // panel_equipe_matrice : le JSON gardé
    public static ?string $options = '{"assistant":true,"taches":true,"matrice":true,"recopie":true}';   // panel_equipe_options
    public static array $exec = [];
    public static array $absJour = [];        // panel_equipe_absence lue par l'Opérationnel (jour, payées)
    // Les périodes de maladie gardées ([employe_id, periode_du, periode_au, meme_maladie ?]) et les lignes d'absence de la semaine (eqaJours) ;
    // `$panne` : la base qui ne répond pas (05/12/2026, audit complet, part 2, B1, A5 et B14).
    public static array $maladies = [];
    public static array $lignesAbs = [];
    public static ?Throwable $panne = null;
    public static array $tableAbs = [];       // panel_equipe_absence, ses lignes entières (annuler une absence)
    public static function rows(string $sql, array $a = []): array
    {
        if (str_contains($sql, 'SELECT * FROM panel_equipe_absence WHERE shop_id = ? AND id IN')) { return array_values(array_filter(self::$tableAbs, static fn ($r) => in_array($r['id'], array_slice($a, 1), false))); }
        if (str_contains($sql, 'SELECT id FROM panel_equipe_absence')) { return array_values(array_filter(self::$tableAbs, static fn ($r) => [$r['employe_id'], $r['periode_du'], $r['periode_au'], $r['motif']] === array_slice($a, 1, 4) && $r['jour'] >= $a[5])); }
        if (str_contains($sql, 'FROM panel_equipe_absence WHERE jour = ? AND payee = 1')) { return self::$absJour; }
        if (str_contains($sql, 'SELECT DISTINCT employe_id, periode_du, periode_au, meme_maladie FROM panel_equipe_absence')) {
            [$depuis, $jusque] = array_slice($a, -2); $emps = array_map('intval', array_slice($a, 1, -2));
            return array_values(array_map(static fn ($m) => ['employe_id' => $m[0], 'periode_du' => $m[1], 'periode_au' => $m[2], 'meme_maladie' => $m[3] ?? null],
                array_filter(self::$maladies, static fn ($m) => in_array($m[0], $emps, true) && $m[2] >= $depuis && $m[1] <= $jusque)));
        }
        if (str_contains($sql, 'SELECT DISTINCT employe_id FROM panel_equipe_absence')) {
            return array_values(array_map(static fn ($e) => ['employe_id' => $e], array_unique(array_map(static fn ($m) => $m[0],
                array_filter(self::$maladies, static fn ($m) => $m[2] >= $a[1] && $m[1] < $a[2])))));
        }
        if (str_contains($sql, 'ORDER BY jour, de')) { return self::$lignesAbs; }
        return str_contains($sql, 'panel_equipe_roulement') ? self::$roul : [];
    }
    public static function row(string $sql, array $a = []): ?array
    {
        if (str_contains($sql, 'panel_equipe_matrice')) { return self::$matrice !== null ? ['matrice' => self::$matrice] : null; }
        if (str_contains($sql, 'panel_equipe_options')) { return self::$options !== null ? ['options' => self::$options] : null; }
        return self::$rows[($a[0] ?? '') . ':' . ($a[1] ?? '') . '-' . ($a[2] ?? '')] ?? null;
    }
    public static function exec(string $sql, array $a = []): void
    {
        if (self::$panne !== null) { throw self::$panne; }
        self::$exec[] = [$sql, $a];
        if (str_starts_with($sql, 'DELETE FROM panel_equipe_absence')) { self::$tableAbs = array_values(array_filter(self::$tableAbs, static fn ($r) => $r['id'] !== $a[1])); }
    }
}
$REGLAGES = [];
function setting(string $k, mixed $d = null): mixed { global $REGLAGES; return $REGLAGES[$k] ?? $d; }
function analyseListe($r): array { return is_array($r) && array_is_list($r) ? $r : (is_array($r['data'] ?? null) ? $r['data'] : []); }
$JOURNAL = [];
function journalAdd(string $a, string $k, ?string $p, string $m, ?string $ts = null): void { global $JOURNAL; $JOURNAL[] = $m; }
$CORPS = [];
function body(): array { global $CORPS; return $CORPS; }
function pjPoids(): ?array { return ['poids' => [1 => 1.0, 2 => 1.0, 3 => 1.0, 4 => 1.0, 5 => 1.5, 6 => 2.0, 7 => 0.0], 'adopteLe' => '', 'base' => '']; }
final class PanelApi
{
    public static ?string $lastError = null;
    public static ?string $jetonImpose = null;   // le jeton du magasin, posé par tfaParallele (lu avec : $lusMagasin)
    public static array $lusMagasin = [];
    public static array $reponses = [];
    public static array $lus = [];
    public static array $ecrits = [];
    public static int $code = 204;
    public static function configured(): bool { return true; }
    public static function get(string $p): mixed { self::$lus[] = $p; return self::$reponses[$p] ?? null; }
    public static function getParallele(array $paths, int $front = 4, int $timeout = 25, bool $texte = false, bool $reessai = true): array
    {
        $o = [];
        foreach ($paths as $k => $p) { self::$lus[] = $p; if (self::$jetonImpose !== null) { self::$lusMagasin[] = $p; } $o[$k] = self::$reponses[$p] ?? null; }
        return $o;
    }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array
    {
        self::$ecrits[] = [$m, $p, $b];
        return ['code' => self::$code, 'data' => self::$code === 201 ? ['inserted_id' => 77] : null, 'erreur' => self::$code >= 300 ? 'HTTP ' . self::$code : null];
    }
}

/** Le compte admin de l'ERP : éteint par défaut, allumé pour les tests de la reprise. */
final class ErpApi
{
    public static ?string $lastError = null;
    public static bool $actif = false;
    public static array $reponses = [];
    public static array $lus = [];
    public static array $ecrits = [];
    public static int $code = 204;
    public static function disponible(): bool { return self::$actif; }
    public static function getParallele(array $paths, int $front = 4): array
    {
        $o = [];
        foreach ($paths as $k => $p) { self::$lus[] = $p; $o[$k] = self::$reponses[$p] ?? null; }
        return $o;
    }
    public static function ecrire(string $m, string $p, ?array $b = null): array
    {
        self::$ecrits[] = [$m, $p, $b];
        return ['code' => self::$code, 'corps' => self::$code === 201 ? ['inserted_id' => 88] : null, 'erreur' => self::$code >= 300 ? 'HTTP ' . self::$code : null];
    }
}

require __DIR__ . '/../../shared/src/cibles_reseau.php';
require __DIR__ . '/../../shared/src/resultat.php';
require __DIR__ . '/../src/temps_morts.php';
require __DIR__ . '/../../shared/src/checklists_codes.php';
require __DIR__ . '/../src/equipe.php';
require __DIR__ . '/../src/equipe_fiche.php';
require __DIR__ . '/../src/equipe_absences.php';

// Le compte TF Buddy du magasin (04/12/2026 : supprimer une note s'écrit avec lui seul, `btqBonMagasin`, `tfaMagasin` ;
// puis toutes les écritures de Mon équipe, audit fonctionnel, 7, Différent 2). `rep` null : la réponse que règle
// PanelApi::$code (201 rend un numéro, 77), comme le panel en doublure des écritures d'avant.
$MAG = ['jeton' => null, 'charge' => ['sub' => 13, 'id_shop' => 1], 'rep' => [200, ['success' => true]], 'appels' => []];
function tfbmJeton(): ?string { return $GLOBALS['MAG']['jeton']; }
function tfbmCharge(string $j): ?array { return $GLOBALS['MAG']['charge']; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array
{
    if ($GLOBALS['MAG']['jeton'] === null) { return null; }
    $GLOBALS['MAG']['appels'][] = [$m, $p, $b];
    if ($GLOBALS['MAG']['rep'] === null) {
        $c = PanelApi::$code;
        return ['code' => $c, 'corps' => $c === 201 ? ['inserted_id' => 77] : null, 'erreur' => $c >= 300 ? 'HTTP ' . $c : ($c === 0 ? 'délai dépassé' : null), 'compte' => 'magasin'];
    }
    return ['code' => $GLOBALS['MAG']['rep'][0], 'corps' => $GLOBALS['MAG']['rep'][1], 'erreur' => null, 'compte' => 'magasin'];
}
require __DIR__ . '/../src/boutique_tfb.php';
require __DIR__ . '/../src/clients_panel.php';   // pclRefus : un refus de droits de TF Buddy (tfaEcrireMagasin)

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

// Les données du test du panel, traduites.
$postes = [['id' => 1, 'name' => 'Four', 'sector_id' => 7], ['id' => 2, 'name' => 'Pâte', 'sector_id' => 7], ['id' => 3, 'name' => 'Caisse', 'sector_id' => null], ['id' => 4, 'name' => 'Décor', 'sector_id' => 8]];
$employes = [
    ['id' => 10, 'id_shop' => 1, 'name' => 'Anna', 'surname' => 'Lambert', 'workstations' => [['id' => 1], ['id' => 2], ['id' => 1]], 'password' => 'secret', 'refresh_token' => 'private', 'money_per_hour' => 18.5],
    ['id' => 11, 'id_shop' => 1, 'name' => 'Inactive', 'soft_delete' => 1, 'workstations' => [['id' => 4]]],
    ['id' => 12, 'id_shop' => 2, 'name' => 'Ailleurs', 'workstations' => [['id' => 4]]],
    ['id' => 13, 'id_shop' => 1, 'name' => 'Caissière', 'workstations' => [['id' => 3]], 'money_per_hour' => 15.0],
    ['id' => 14, 'id_shop' => 1, 'name' => 'Nouveau', 'workstations' => []],
];
$produits = [['id' => 1, 'name' => 'Pain', 'sector_id' => 7, 'sector_name' => 'Boulangerie'], ['id' => 1, 'name' => 'Doublon', 'sector_id' => 7, 'sector_name' => 'Boulangerie'],
    ['id' => 2, 'name' => 'Tarte', 'sector_id' => 8, 'sector_name' => 'Pâtisserie'], ['id' => 3, 'name' => 'Sans secteur', 'sector_id' => null],
    ['id' => 4, 'name' => 'Inactif', 'sector_id' => 7, 'is_active' => 0], ['id' => 5, 'name' => 'Pas vendu ici', 'sector_id' => 7, 'sale_enabled' => 0]];

echo "La carte des responsabilités\n";
$c = eqpCarte(1, $employes, $postes, $produits);
verifie('le résumé : 3 actifs, 3 postes occupés, 3 produits, 1 couvert, 2 non couverts, 1 secteur vide',
    $c['resume']['employes'] === 3 && $c['resume']['postesOccupes'] === 3 && $c['resume']['produits'] === 3 && $c['resume']['couverts'] === 1
    && $c['resume']['nonCouverts'] === 2 && $c['resume']['secteursVides'] === 1, json_encode($c['resume']));
verifie('un inactif ne ferme pas un secteur vide (Pâtisserie, 8)', $c['secteursVides'] === [8], json_encode($c['secteursVides']));
verifie('un produit sans secteur n’est pas un secteur vide', count($c['produitsSansSecteur']) === 1);
verifie('un poste général (Caisse) n’est pas rangé dans un secteur', count($c['postesSansSecteur']) === 1 && $c['postesSansSecteur'][0]['nom'] === 'Caisse');
$anna = array_values(array_filter($c['employes'], static fn ($e) => $e['id'] === 10))[0];
verifie('deux postes du même secteur : un secteur, un produit, deux postes (doublon écarté)', $anna['secteurs'] === [7] && $anna['produits'] === 1 && count($anna['postes']) === 2, json_encode($anna));
$caisse = array_values(array_filter($c['employes'], static fn ($e) => $e['id'] === 13))[0];
verifie('ses « autres postes » : Caisse', $caisse['autres'] === ['Caisse'] && $caisse['secteurs'] === []);
$j = json_encode($c);
verifie('ni secret, ni personne d’un autre magasin', !str_contains($j, 'secret') && !str_contains($j, 'private') && !str_contains($j, 'Ailleurs'));
verifie('une source vide reste vide, pas couverte', eqpCarte(1, [], [], [])['resume']['produits'] === 0);
verifie('un sans-poste compté', $c['resume']['sansPoste'] === 1);

echo "Les postes d'une personne\n";
// Les écritures de Mon équipe partent avec le compte TF Buddy du magasin 1 (le jeton du magasin, `id_shop` 1).
$MAG['jeton'] = 'j'; $MAG['rep'] = null; $MAG['appels'] = [];
PanelApi::$reponses = ['/shops/1/employees?include=positions' => $employes, '/operational-framework/workstations' => $postes, '/shops/1/products/available' => $produits];
$CORPS = ['shop' => 1, 'employe' => 10, 'postes' => [4, 4], 'attendus' => [2, 1]];
$r = wr_equipe_postes();
verifie('l’écriture ne porte que des identifiants validés, sans doublon', $MAG['appels'] === [['PUT', '/employees/10/workstations', ['workstation_ids' => [4]]]], json_encode($MAG['appels']));
verifie('la carte relue revient avec ok', !empty($r['ok']) && isset($r['resume']));
verifie('le journal dit les postes', ($JOURNAL[0] ?? '') === 'Postes de Anna Lambert : Décor', json_encode($JOURNAL));
$CORPS = ['shop' => 1, 'employe' => 10, 'postes' => [], 'attendus' => [1, 2]];
wr_equipe_postes();
verifie('une liste vide retire les postes', $MAG['appels'][1][2]['workstation_ids'] === []);
$avant = count($MAG['appels']);
foreach ([true, '1', 0, -1, 1.5, [], null] as $x) {
    $CORPS = ['shop' => 1, 'employe' => 10, 'postes' => [$x], 'attendus' => [1, 2]];
    $r = wr_equipe_postes();
    verifie('refusé : ' . json_encode($x), ($r['motif'] ?? '') === 'postes_invalides', json_encode($r));
}
$cas = [
    'poste inconnu du panel' => [['shop' => 1, 'employe' => 10, 'postes' => [999], 'attendus' => [1, 2]], 'postes_invalides'],
    'personne d’un autre magasin' => [['shop' => 1, 'employe' => 12, 'postes' => [4], 'attendus' => [4]], 'employe_inconnu'],
    'personne désactivée' => [['shop' => 1, 'employe' => 11, 'postes' => [4], 'attendus' => [4]], 'employe_inactif'],
    'postes changés entre-temps (409)' => [['shop' => 1, 'employe' => 10, 'postes' => [4], 'attendus' => []], 'conflit'],
    'attendus manquants' => [['shop' => 1, 'employe' => 10, 'postes' => [4]], 'postes_invalides'],
];
foreach ($cas as $nom => [$b, $motif]) { $CORPS = $b; $r = wr_equipe_postes(); verifie($nom, ($r['motif'] ?? '') === $motif, json_encode($r)); }
verifie('rien n’est écrit quand c’est refusé', count($MAG['appels']) === $avant);
PanelApi::$reponses['/operational-framework/workstations'] = [['id' => 1, 'name' => 'Sans migration']];
$_GET = ['shop' => '1'];
$r = ep_equipe_carte();
verifie('des postes sans sector_id : la carte refuse plutôt que de mentir', isset($r['error']) && str_contains($r['error'], 'sector_id'), json_encode($r));
PanelApi::$reponses['/operational-framework/workstations'] = $postes;
unset(PanelApi::$reponses['/shops/1/products/available']);
$r = ep_equipe_carte();
verifie('l’assortiment muet : la carte est masquée', isset($r['error']) && str_contains($r['error'], 'assortiment'), json_encode($r));

echo "Les services du planning\n";
$sch = [['id_schedule' => 5, 'id_employee' => 10, 'work_date' => '2026-11-23', 'start_hour' => '04:00:00', 'end_hour' => '12:00:00', 'id_shop' => 1],
    ['id_schedule' => 6, 'id_employee' => 13, 'work_date' => '2026-11-23', 'start_hour' => '12:30', 'end_hour' => '18:30', 'id_shop' => 1],
    ['id_schedule' => 7, 'id_employee' => 12, 'work_date' => '2026-11-23', 'start_hour' => '08:00', 'end_hour' => '16:00', 'id_shop' => 2],
    ['id_schedule' => 8, 'id_employee' => 13, 'work_date' => '2026-11-24', 'start_hour' => '08:00', 'end_hour' => '16:00', 'id_shop' => 1],
    ['id_schedule' => 9, 'id_employee' => 14, 'work_date' => '2026-11-23', 'start_hour' => '22:00', 'end_hour' => '02:00', 'id_shop' => 1]];
$sv = eqpServices($sch, 1, '2026-11-23');
verifie('le jour, le magasin, sans le service qui passe minuit', array_column($sv, 'id') === [5, 6], json_encode($sv));
verifie('les heures en HH:MM', $sv[0]['de'] === '04:00' && $sv[0]['a'] === '12:00');
verifie('chevauchement repéré', eqpChevauche($sv, 10, 11 * 60, 13 * 60) !== null);
verifie('pas de chevauchement bord à bord', eqpChevauche($sv, 10, 12 * 60, 14 * 60) === null);
verifie('le service lui-même ne se chevauche pas', eqpChevauche($sv, 10, 5 * 60, 11 * 60, 5) === null);

echo "Modifier un service\n";
$d = date('Y-m-d');
PanelApi::$reponses['/shops/1/schedule?date=' . $d] = array_map(static fn ($x) => ['work_date' => $d] + $x, $sch);
PanelApi::$reponses['/shops/1/employees'] = $employes;
$MAG['appels'] = []; PanelApi::$code = 201;
$CORPS = ['shop' => 1, 'employe' => 14, 'date' => $d, 'de' => '07:00', 'a' => '11:00'];
$r = wr_equipe_service_creer();
verifie('ajout : POST /schedule avec les champs du panel', !empty($r['ok']) && ($MAG['appels'][0] ?? null) === ['POST', '/schedule', ['id_employee' => 14, 'work_date' => $d, 'start_hour' => '07:00:00', 'end_hour' => '11:00:00']], json_encode([$r, $MAG['appels']]));
verifie('ajout : le numéro rendu par le panel', ($r['id'] ?? null) === 77);
$CORPS = ['shop' => 1, 'employe' => 10, 'date' => $d, 'de' => '11:00', 'a' => '13:00'];
verifie('ajout refusé : chevauche', (wr_equipe_service_creer()['motif'] ?? '') === 'chevauchement');
$CORPS = ['shop' => 1, 'employe' => 12, 'date' => $d, 'de' => '07:00', 'a' => '11:00'];
verifie('ajout refusé : personne d’un autre magasin', isset(wr_equipe_service_creer()['error']));
$CORPS = ['shop' => 1, 'employe' => 14, 'date' => $d, 'de' => '11:00', 'a' => '07:00'];
verifie('ajout refusé : la fin avant le début', isset(wr_equipe_service_creer()['error']));
$CORPS = ['shop' => 1, 'employe' => 14, 'date' => $d, 'de' => '07:03', 'a' => '11:00'];
verifie('ajout refusé : hors du pas de 5 minutes', isset(wr_equipe_service_creer()['error']));
PanelApi::$code = 204; $MAG['appels'] = [];
$CORPS = ['shop' => 1, 'id' => 5, 'date' => $d, 'de' => '05:00', 'a' => '12:30'];
$r = wr_equipe_service_modifier();
verifie('modification : PATCH /schedule/5', !empty($r['ok']) && ($MAG['appels'][0] ?? null) === ['PATCH', '/schedule/5', ['start_hour' => '05:00:00', 'end_hour' => '12:30:00']], json_encode([$r, $MAG['appels']]));
$CORPS = ['shop' => 1, 'id' => 7, 'date' => $d, 'de' => '05:00', 'a' => '12:30'];
verifie('modification refusée : le service d’un autre magasin', (wr_equipe_service_modifier()['motif'] ?? '') === 'service_inconnu');
$CORPS = ['shop' => 1, 'id' => 6, 'date' => $d];
$r = wr_equipe_service_supprimer();
verifie('suppression : DELETE /schedule/6', !empty($r['ok']) && end($MAG['appels']) === ['DELETE', '/schedule/6', []]);
PanelApi::$code = 422;
$CORPS = ['shop' => 1, 'id' => 6, 'date' => $d];
$r = wr_equipe_service_supprimer();
verifie('un refus du panel est rendu tel quel', ($r['error'] ?? '') === 'le panel a refusé la suppression' && ($r['detail'] ?? '') === 'HTTP 422' && http_response_code() === 422, json_encode($r));
PanelApi::$code = 403;
$r = wr_equipe_service_supprimer();
verifie('un refus de droits : celui du compte du magasin (403), sans repli', !empty($r['refus']) && http_response_code() === 403 && PanelApi::$ecrits === [] && ErpApi::$ecrits === [], json_encode($r));
// Le compte du magasin, et le bon (04/12/2026, audit fonctionnel, 7, Différent 2) : avant toute écriture.
PanelApi::$code = 201; $MAG['appels'] = []; $MAG['jeton'] = null;
$CORPS = ['shop' => 1, 'employe' => 14, 'date' => $d, 'de' => '07:00', 'a' => '11:00'];
$r = wr_equipe_service_creer();
verifie('sans le compte du magasin : refus (403), rien ne part, ni au cockpit ni à l’admin', !empty($r['refus']) && http_response_code() === 403 && $MAG['appels'] === [] && PanelApi::$ecrits === [] && ErpApi::$ecrits === [], json_encode($r));
$MAG['jeton'] = 'j'; $MAG['charge'] = ['sub' => 13, 'id_shop' => 2];
$r = wr_equipe_service_creer();
verifie('le jeton d’un autre magasin : 403, rien ne part', !empty($r['refus']) && http_response_code() === 403 && $MAG['appels'] === [], json_encode($r));
$MAG['charge'] = ['sub' => 13, 'id_shop' => 1]; PanelApi::$code = 0;
$r = wr_equipe_service_creer();
verifie('sans réponse : « incertain » (504), un seul POST, rien de rejoué', http_response_code() === 504 && !empty($r['incertain']) && count($MAG['appels']) === 1 && PanelApi::$ecrits === [], json_encode($r));
$MAG['appels'] = [];
$CORPS = ['shop' => 1, 'id' => 6, 'date' => date('Y-m-d', strtotime('+200 days'))];
verifie('date trop loin refusée', isset(wr_equipe_service_supprimer()['error']));

echo "Le budget d'heures : 17 / 20 / 22 %\n";
$p = personnelPaliers();
verifie('les paliers de départ', $p['cible'] === 17.0 && $p['rouge'] === 20.0 && $p['noir'] === 22.0, json_encode($p));
verifie('17 % : dans la cible', personnelNiveau(17.0, $p) === 'ok');
verifie('17,1 % : orange', personnelNiveau(17.1, $p) === 'orange');
verifie('20 % : orange', personnelNiveau(20.0, $p) === 'orange');
verifie('20,6 % : rouge', personnelNiveau(20.6, $p) === 'rouge');
verifie('22,1 % : noir', personnelNiveau(22.1, $p) === 'noir');
$REGLAGES['personnelPaliers'] = ['rouge' => 19, 'noir' => 24];
verifie('les paliers se règlent', personnelPaliers()['rouge'] === 19.0 && personnelPaliers()['noir'] === 24.0);
$REGLAGES['personnelPaliers'] = ['rouge' => 16, 'noir' => 24];
verifie('un réglage incohérent (rouge sous la cible) est ignoré', personnelPaliers()['rouge'] === 20.0 && personnelPaliers()['source'] === 'départ');
unset($REGLAGES['personnelPaliers']);

echo "Le CA prévu de chaque jour\n";
Db::$rows = ['9:2026-11' => ['revenue_budget' => 31000, 'ca_theorique' => null]];
$REGLAGES['resWdOuv:9'] = ['le' => date('Y-m-d'), 'wd' => [1, 2, 3, 4, 5, 6]];
$o = resObjectifsJours(9, ['2026-11-23', '2026-11-28', '2026-11-29']);
// Novembre 2026 : 5 lundis, 4 mardis… dimanches fermés ; poids 1 du lundi au jeudi, 1,5 le vendredi, 2 le samedi.
$den = 5 * 1 + 4 * 1 + 4 * 1 + 4 * 1 + 4 * 1.5 + 4 * 2;
verifie('lundi : budget × poids ÷ somme des poids du mois', abs(($o['jours']['2026-11-23'] ?? 0) - round(31000 / $den, 2)) < 0.01, json_encode($o));
verifie('samedi : deux fois le lundi', abs(($o['jours']['2026-11-28'] ?? 0) - round(31000 * 2 / $den, 2)) < 0.01);
verifie('dimanche fermé : pas d’objectif', $o['jours']['2026-11-29'] === null && $o['source'] === 'budget');
verifie('sans budget du mois : le motif', resObjectifsJours(9, ['2027-03-01'])['motif'] === 'aucun budget pour ces mois');

echo "Les temps morts du linéaire\n";
$s = static fn (string $hm) => 3600 * (int) substr($hm, 0, 2) + 60 * (int) substr($hm, 3, 2);
// Trois lundis avec un trou de 14:10 à 15:00, un quatrième sans ; des tickets toutes les 5 minutes sinon.
$jourType = static function (bool $trou) use ($s): array {
    $t = [];
    for ($x = $s('07:00'); $x <= $s('18:30'); $x += 300) { if (!$trou || $x <= $s('14:10') || $x >= $s('15:00')) { $t[] = $x; } }
    return $t;
};
$mes = [tmMesure($jourType(true), 10, true), tmMesure($jourType(true), 10, true), tmMesure($jourType(true), 10, true), tmMesure($jourType(false), 10, true)];
$tm = eqpTempsMortsCalcul(['2026-11-16', '2026-11-09', '2026-11-02', '2026-10-26'], $mes, tmMesure($jourType(true), 10, true), true);
verifie('le creux habituel : 14:15 à 15:00 (les quarts d’heure morts trois lundis sur quatre)', $tm['habitude']['creux'] === [[14 * 60 + 15, 15 * 60]], json_encode($tm['habitude']['creux']));
verifie('les 4 jours mesurés', $tm['habitude']['jours'] === 4);
verifie('les tickets moyens de 10 h : 12', ((array) $tm['habitude']['ticketsHeure'])['h10'] === 12.0, json_encode($tm['habitude']['ticketsHeure']));
verifie('le jour lui-même : son trou de 14:10 à 15:00', ($tm['jour']['trous'] ?? null) === [[850, 900]] && $tm['jour']['etat'] === 'encours', json_encode($tm['jour'] ?? null));
$un = eqpTempsMortsCalcul(['2026-11-16'], [tmMesure($jourType(true), 10, true)], null, false);
verifie('un seul jour mesuré : pas de creux habituel', $un['habitude']['creux'] === [] && !isset($un['jour']));

echo "Les heures d'ouverture\n";
$o = eqpOuverturesCalcul([1 => [[7 * 60 + 2, 18 * 60 + 25], [6 * 60 + 58, 18 * 60 + 31], [7 * 60 + 5, 18 * 60 + 20]], 7 => [[8 * 60, 12 * 60 + 10]]]);
verifie('lundi : 07:00 à 18:30 (médiane 07:02 et 18:25, au quart d’heure)', ($o['1'] ?? null) === [7 * 60, 18 * 60 + 30], json_encode($o));
verifie('dimanche : 08:00 à 12:15', ($o['7'] ?? null) === [8 * 60, 12 * 60 + 15], json_encode($o));
verifie('un jour sans ticket : pas d’ouverture', !isset($o['2']));

echo "Recopier la semaine précédente\n";
$eqR = [10 => ['id' => 10, 'nom' => 'Anna', 'actif' => true], 13 => ['id' => 13, 'nom' => 'Caissière', 'actif' => true], 11 => ['id' => 11, 'nom' => 'Inactive', 'actif' => false]];
$sv = static fn (int $id, int $e, string $de, string $a) => ['id' => $id, 'employe' => $e, 'de' => $de, 'a' => $a, 'nom' => ''];
$src = ['2026-11-16' => [$sv(1, 10, '04:00', '12:00'), $sv(2, 13, '12:30', '18:30'), $sv(3, 11, '08:00', '16:00'), $sv(4, 99, '08:00', '12:00')],
    '2026-11-17' => [$sv(5, 10, '04:00', '12:00'), $sv(6, 13, '07:00', '11:00'), $sv(7, 13, '10:00', '14:00')]];
$cib = ['2026-11-23' => [$sv(50, 13, '12:30', '18:30')], '2026-11-24' => [$sv(51, 10, '06:00', '14:00')]];
$rc = eqpRecopieCalcul($src, $cib, $eqR);
verifie('reporté de sept jours : le lundi 16 va au lundi 23', ($rc['propositions'][0] ?? null) === ['source' => 1, 'employe' => 10, 'date' => '2026-11-23', 'de' => '04:00', 'a' => '12:00'], json_encode($rc['propositions'][0] ?? null));
$motifs = array_column($rc['ecartes'], 'motif', 'source');
verifie('déjà au planning à la même heure : écarté', ($motifs[2] ?? '') === 'déjà au planning', json_encode($motifs));
verifie('une personne désactivée : écartée', ($motifs[3] ?? '') === 'désactivé');
verifie('une personne qui n’est plus dans l’équipe : écartée', ($motifs[4] ?? '') === 'plus dans l’équipe');
verifie('chevauche un service déjà prévu : écarté', ($motifs[5] ?? '') === 'chevauche 06:00–14:00');
verifie('chevauche un service recopié juste avant : écarté', ($motifs[7] ?? '') === 'chevauche 07:00–11:00');
verifie('les autres sont proposés : 1 et 6', array_column($rc['propositions'], 'source') === [1, 6], json_encode(array_column($rc['propositions'], 'source')));

$lun = date('Y-m-d', strtotime('monday next week'));
$lunAvant = date('Y-m-d', strtotime($lun . ' -7 days'));
PanelApi::$reponses = ['/shops/1/employees' => $employes];
for ($i = 0; $i < 7; $i++) {
    $d0 = date('Y-m-d', strtotime($lunAvant . ' +' . $i . ' days')); $d1 = date('Y-m-d', strtotime($lun . ' +' . $i . ' days'));
    PanelApi::$reponses['/shops/1/schedule?date=' . $d0] = $i === 0 ? [['id_schedule' => 701, 'id_employee' => 10, 'work_date' => $d0, 'start_hour' => '04:00:00', 'end_hour' => '12:00:00', 'id_shop' => 1],
        ['id_schedule' => 702, 'id_employee' => 13, 'work_date' => $d0, 'start_hour' => '12:30:00', 'end_hour' => '18:30:00', 'id_shop' => 1],
        ['id_schedule' => 703, 'id_employee' => 12, 'work_date' => $d0, 'start_hour' => '08:00:00', 'end_hour' => '16:00:00', 'id_shop' => 2]] : [];
    PanelApi::$reponses['/shops/1/schedule?date=' . $d1] = [];
}
$_GET = ['shop' => '1', 'du' => $lun];
$ap = ep_equipe_recopie();
verifie('l’aperçu : deux services à recopier, celui d’un autre magasin ignoré', count($ap['propositions'] ?? []) === 2 && ($ap['source']['services'] ?? 0) === 2, json_encode($ap));
verifie('l’aperçu porte le nom', ($ap['propositions'][0]['nom'] ?? '') === 'Anna Lambert');
$MAG['appels'] = []; PanelApi::$code = 201;
$CORPS = ['shop' => 1, 'du' => $lun, 'sources' => [702]];
$r = wr_equipe_recopie();
verifie('seul le service coché est créé', ($r['crees'] ?? 0) === 1 && $MAG['appels'] === [['POST', '/schedule', ['id_employee' => 13, 'work_date' => $lun, 'start_hour' => '12:30:00', 'end_hour' => '18:30:00']]], json_encode([$r, $MAG['appels']]));
$MAG['appels'] = []; PanelApi::$code = 403;
$CORPS = ['shop' => 1, 'du' => $lun, 'sources' => [701, 702]];
$r = wr_equipe_recopie();
verifie('un refus de droits arrête tout au premier service', count($MAG['appels']) === 1 && !empty($r['refus']) && http_response_code() === 403, json_encode($r));
$MAG['appels'] = []; PanelApi::$code = 0;
$CORPS = ['shop' => 1, 'du' => $lun, 'sources' => [701, 702]];
$r = wr_equipe_recopie();
verifie('sans réponse : arrêt au premier service, « incertain », rien de rejoué ni poursuivi', count($MAG['appels']) === 1 && !empty($r['incertain']) && http_response_code() === 504, json_encode($r));
$MAG['jeton'] = null; $MAG['appels'] = []; PanelApi::$code = 201;
$r = wr_equipe_recopie();
verifie('sans le compte du magasin : rien n’est recopié', !empty($r['refus']) && $MAG['appels'] === [] && PanelApi::$ecrits === [], json_encode($r));
$MAG['jeton'] = 'j'; PanelApi::$code = 403;
$CORPS = ['shop' => 1, 'du' => $lun, 'sources' => [703]];
verifie('un service hors de l’aperçu (autre magasin) n’est jamais créé', isset(wr_equipe_recopie()['error']));
$CORPS = ['shop' => 1, 'du' => $lun, 'sources' => ['701']];
verifie('des numéros en texte : refusés', isset(wr_equipe_recopie()['error']));
PanelApi::$reponses['/shops/1/schedule?date=' . $lun] = null;
$_GET = ['shop' => '1', 'du' => $lun];
verifie('le planning cible muet : rien n’est recopié à l’aveugle', isset(ep_equipe_recopie()['error']));
PanelApi::$code = 204;


echo "La matrice A B C D\n";
$md = eqpMatriceDepart('2026-11-23');
verifie('la matrice de départ est valide', eqpMatriceValide($md) === $md, json_encode(eqpMatriceValide($md)));
// Chaque jour des deux semaines : au moins un matin et un après-midi, avec une personne par lettre.
$couvert = true;
for ($w = 0; $w < 2; $w++) { for ($d = 0; $d < 7; $d++) { $col = array_map(static fn ($l) => $md['lettres'][$l][$w][$d], EQP_LETTRES); if (!in_array('M', $col, true) || !in_array('P', $col, true)) { $couvert = false; } } }
verifie('de départ : chaque jour a un matin et un après-midi', $couvert);
$we = static fn ($l, $w) => $md['lettres'][$l][$w][5] !== 'R';
verifie('de départ : un week-end sur deux (A et C la semaine 1, B et D la semaine 2)', $we('A', 0) && $we('C', 0) && !$we('B', 0) && !$we('D', 0) && $we('B', 1) && $we('D', 1) && !$we('A', 1) && !$we('C', 1));
$jt = static fn ($l, $w) => count(array_filter($md['lettres'][$l][$w], static fn ($c) => $c !== 'R'));
verifie('de départ : cinq jours par semaine pour chacun', array_sum(array_map(static fn ($l) => $jt($l, 0) + $jt($l, 1), EQP_LETTRES)) === 40);
$mv = $md; $mv['reference'] = '2026-11-26';
verifie('la référence est ramenée à son lundi', eqpMatriceValide($mv)['reference'] === '2026-11-23');
$mk = $md; $mk['lettres']['B'][1][3] = 'X';
verifie('un code inconnu : refusée', eqpMatriceValide($mk) === null);
$mk = $md; $mk['creneaux']['M'] = ['de' => '14:00', 'a' => '07:00'];
verifie('un créneau à l’envers : refusée', eqpMatriceValide($mk) === null);
$mk = $md; unset($mk['lettres']['D']);
verifie('une lettre manquante : refusée', eqpMatriceValide($mk) === null);
verifie('la semaine de référence est la semaine 1', eqpCycle('2026-11-23', '2026-11-23') === 0);
verifie('la suivante, la semaine 2', eqpCycle('2026-11-23', '2026-11-30') === 1);
verifie('dans quinze jours, la semaine 1', eqpCycle('2026-11-23', '2026-12-07') === 0);
verifie('la semaine d’avant, la semaine 2', eqpCycle('2026-11-23', '2026-11-16') === 1);

echo "Le shift maker\n";
$eqS = [10 => ['id' => 10, 'nom' => 'Anna', 'actif' => true], 13 => ['id' => 13, 'nom' => 'Caissière', 'actif' => true], 14 => ['id' => 14, 'nom' => 'Nouveau', 'actif' => true], 11 => ['id' => 11, 'nom' => 'Inactive', 'actif' => false]];
$cibS = ['2026-11-25' => [['id' => 9, 'employe' => 10, 'de' => '10:00', 'a' => '12:00', 'nom' => '']], '2026-11-26' => [['id' => 8, 'employe' => 10, 'de' => '07:00', 'a' => '14:00', 'nom' => '']]];
$g = eqpShiftMaker($md, [10 => 'A', 13 => 'B', 11 => 'C'], $eqS, $cibS, '2026-11-23');
verifie('semaine 1 du roulement', $g['cycle'] === 1);
$deA = array_values(array_filter($g['propositions'], static fn ($p) => $p['employe'] === 10));
verifie('A en semaine 1 : matin du mercredi au dimanche, sauf ce qui est déjà là', array_column($deA, 'date') === ['2026-11-27', '2026-11-28', '2026-11-29'] && $deA[0]['de'] === '07:00' && $deA[0]['a'] === '14:00', json_encode($deA));
$motS = []; foreach ($g['ecartes'] as $x) { $motS[$x['employe'] . $x['date']] = $x['motif']; }
verifie('mercredi : chevauche son service de 10:00', ($motS['102026-11-25'] ?? '') === 'chevauche 10:00–12:00', json_encode($motS));
verifie('jeudi : déjà au planning', ($motS['102026-11-26'] ?? '') === 'déjà au planning');
verifie('une personne désactivée : écartée', ($motS['112026-11-25'] ?? '') === 'désactivé');
$deB = array_values(array_filter($g['propositions'], static fn ($p) => $p['employe'] === 13));
verifie('B en semaine 1 : après-midi du lundi au vendredi', array_column($deB, 'date') === ['2026-11-23', '2026-11-24', '2026-11-25', '2026-11-26', '2026-11-27'] && $deB[0]['de'] === '12:30', json_encode(array_column($deB, 'date')));
verifie('sans lettre : Nouveau', $g['sansLettre'] === [14], json_encode($g['sansLettre']));
verifie('la clé d’une proposition', $deB[0]['cle'] === 'e13-2026-11-23-12:30');
$g2 = eqpShiftMaker($md, [10 => 'A'], $eqS, [], '2026-11-30');
verifie('A en semaine 2 : après-midi du lundi au vendredi', $g2['cycle'] === 2 && count($g2['propositions']) === 5 && $g2['propositions'][0]['de'] === '12:30');

echo "Le shift maker, de bout en bout\n";
$lunG = date('Y-m-d', strtotime('monday next week'));
PanelApi::$reponses = ['/shops/1/employees' => $employes];
for ($i = 0; $i < 7; $i++) { PanelApi::$reponses['/shops/1/schedule?date=' . date('Y-m-d', strtotime($lunG . ' +' . $i . ' days'))] = []; }
Db::$roul = [['employe_id' => 10, 'lettre' => 'D'], ['employe_id' => 12, 'lettre' => 'A']];
Db::$matrice = json_encode(eqpMatriceDepart($lunG));
$_GET = ['shop' => '1', 'du' => $lunG];
$ap = ep_equipe_generer();
verifie('l’aperçu : D en semaine 1, matin du lundi au vendredi ; la personne d’un autre magasin est écartée', ($ap['cycle'] ?? 0) === 1 && count($ap['propositions'] ?? []) === 5 && count(array_filter($ap['ecartes'], static fn ($x) => $x['motif'] === 'plus dans l’équipe')) === 5, json_encode($ap));
verifie('les actifs sans lettre sont nommés', array_column($ap['sansLettre'], 'nom') === ['Caissière', 'Nouveau'], json_encode($ap['sansLettre']));
$MAG['appels'] = []; PanelApi::$code = 201;
$CORPS = ['shop' => 1, 'du' => $lunG, 'cles' => [$ap['propositions'][0]['cle'], $ap['propositions'][1]['cle']]];
$r = wr_equipe_generer();
verifie('seuls les services cochés sont créés', ($r['crees'] ?? 0) === 2 && count($MAG['appels']) === 2 && $MAG['appels'][0][2] === ['id_employee' => 10, 'work_date' => $lunG, 'start_hour' => '07:00:00', 'end_hour' => '14:00:00'], json_encode([$r, $MAG['appels']]));
$CORPS = ['shop' => 1, 'du' => $lunG, 'cles' => ['e12-' . $lunG . '-07:00']];
verifie('une clé hors de l’aperçu n’est jamais créée', isset(wr_equipe_generer()['error']));
$CORPS = ['shop' => 1, 'du' => $lunG, 'cles' => ['n’importe quoi']];
verifie('une clé mal formée : refusée', isset(wr_equipe_generer()['error']));
PanelApi::$code = 204;

echo "La lettre d'un employé\n";
Db::$exec = [];
$CORPS = ['shop' => 1, 'employe' => 13, 'lettre' => 'B'];
$r = wr_equipe_roulement();
verifie('enregistrée', !empty($r['ok']) && str_contains(Db::$exec[count(Db::$exec) - 1][0], 'INSERT INTO panel_equipe_roulement') && Db::$exec[count(Db::$exec) - 1][1][2] === 'B', json_encode([$r, Db::$exec]));
$CORPS = ['shop' => 1, 'employe' => 13, 'lettre' => null];
wr_equipe_roulement();
verifie('retirée', str_contains(Db::$exec[count(Db::$exec) - 1][0], 'DELETE FROM panel_equipe_roulement'));
$CORPS = ['shop' => 1, 'employe' => 12, 'lettre' => 'A'];
verifie('refusée pour la personne d’un autre magasin', isset(wr_equipe_roulement()['error']));
$CORPS = ['shop' => 1, 'employe' => 13, 'lettre' => 'E'];
verifie('refusée : une lettre hors de A B C D', isset(wr_equipe_roulement()['error']));
$CORPS = ['shop' => 1, 'matrice' => $mk];
verifie('une matrice invalide n’est pas enregistrée', isset(wr_equipe_matrice()['error']));
$CORPS = ['shop' => 1, 'matrice' => $md];
$r = wr_equipe_matrice();
verifie('une matrice valide est enregistrée', !empty($r['ok']) && str_contains(Db::$exec[count(Db::$exec) - 1][0], 'INSERT INTO panel_equipe_matrice'), json_encode($r));

echo "Le compte admin quand le compte du cockpit est refusé (les lectures seulement)\n";
PanelApi::$reponses = ['/a' => [['id' => 1]]]; PanelApi::$lus = [];
ErpApi::$actif = true; ErpApi::$reponses = ['/b' => [['id' => 2]]]; ErpApi::$lus = [];
$r = eqpGetParallele(['a' => '/a', 'b' => '/b', 'c' => '/c']);
verifie('ce que le cockpit obtient vient du cockpit, le reste de l’admin', $r['a'] === [['id' => 1]] && $r['b'] === [['id' => 2]] && $r['c'] === null, json_encode($r));
verifie('l’admin ne relit que ce qui manque', ErpApi::$lus === ['/b', '/c'], json_encode(ErpApi::$lus));
// Une écriture : le compte du magasin seul (04/12/2026, audit fonctionnel, 7, Différent 2) ; ni le cockpit ni l'admin en repli.
PanelApi::$ecrits = []; ErpApi::$ecrits = []; $MAG['appels'] = []; PanelApi::$code = 403; ErpApi::$code = 201;
$w = eqpEcrire('POST', '/schedule', ['id_employee' => 10]);
verifie('une écriture refusée au compte du magasin (403) ne repart ni avec le cockpit ni avec l’admin', count($MAG['appels']) === 1 && PanelApi::$ecrits === [] && ErpApi::$ecrits === [] && $w['code'] === 403 && $w['refus'] === true, json_encode([$w, ErpApi::$ecrits]));
PanelApi::$code = 0; $MAG['appels'] = [];
$w = eqpEcrire('POST', '/schedule', ['id_employee' => 10]);
verifie('une écriture sans réponse : « incertaine », envoyée une fois, jamais rejouée', count($MAG['appels']) === 1 && $w['incertain'] === true && PanelApi::$ecrits === [] && ErpApi::$ecrits === [], json_encode($w));
$MAG['jeton'] = null; $MAG['appels'] = [];
$w = eqpEcrire('POST', '/schedule', ['id_employee' => 10]);
verifie('sans le compte du magasin : rien ne part, refus', $MAG['appels'] === [] && PanelApi::$ecrits === [] && ErpApi::$ecrits === [] && $w['refus'] === true, json_encode($w));
$MAG['jeton'] = 'j';
ErpApi::$actif = false; ErpApi::$lus = [];
$r = eqpGetParallele(['b' => '/b']);
verifie('sans compte admin : pas de reprise', $r['b'] === null && ErpApi::$lus === []);
PanelApi::$code = 204;

// La carte de bout en bout : le compte du cockpit refusé sur les employés, l'admin les rend.
PanelApi::$reponses = ['/operational-framework/workstations' => $postes, '/shops/1/products/available' => $produits];
ErpApi::$actif = true; ErpApi::$reponses = ['/shops/1/employees?include=positions' => $employes];
$_GET = ['shop' => '1'];
$c = ep_equipe_carte();
verifie('la carte se lit quand seul l’admin rend les employés', ($c['resume']['employes'] ?? 0) === 3, json_encode($c['resume'] ?? $c));
ErpApi::$actif = false;

echo "Le planning imprimé\n";
$Ppdf = ['secteurs' => [['id' => 7, 'nom' => 'Boulangerie']], 'employes' => [
        ['id' => 10, 'nom' => 'Anna Lambert', 'actif' => true, 'postes' => [['id' => 1, 'nom' => 'Four', 'secteur' => 7]], 'secteurs' => [7]],
        ['id' => 13, 'nom' => 'Caissière <b>', 'actif' => true, 'postes' => [['id' => 3, 'nom' => 'Vente', 'secteur' => null]], 'secteurs' => []],
        ['id' => 14, 'nom' => 'Ancien', 'actif' => false, 'postes' => [], 'secteurs' => []]],
    'jours' => array_map(static fn ($i) => ['date' => date('Y-m-d', strtotime('2026-11-23 +' . $i . ' days')), 'services' => $i === 0 ? [['id' => 1, 'employe' => 10, 'de' => '04:00', 'a' => '12:00'], ['id' => 2, 'employe' => 13, 'de' => '07:00', 'a' => '11:00'], ['id' => 3, 'employe' => 13, 'de' => '14:30', 'a' => '18:30']] : []], range(0, 13))];
$h = eqpPlanningPdfHtml($Ppdf, 'magasin', 'Sombreffe');
verifie('deux semaines : deux pages', substr_count($h, 'class="pl-page"') === 2, (string) substr_count($h, 'class="pl-page"'));
verifie('les heures de chacun', str_contains($h, '04:00–12:00') && str_contains($h, '14:30–18:30') && str_contains($h, '8 h'));
verifie('la ligne par jour : 3 services, 16 h le lundi', str_contains($h, '3 serv. · 16 h'), $h);
verifie('un inactif sans service n’est pas imprimé', !str_contains($h, 'Ancien'));
verifie('les noms sont échappés', str_contains($h, 'Caissière &lt;b&gt;') && !str_contains($h, 'Caissière <b>'));
verifie('le titre de la semaine', str_contains($h, 'Semaine du 23 au 29 novembre 2026') && str_contains($h, 'Semaine du 30 novembre au 6 décembre 2026'), $h);
verifie('tout le magasin, groupé par section : Boulangerie puis Comptoir, un titre par section', substr_count($h, 'class="sec"') === 4 && strpos($h, 'Boulangerie') < strpos($h, 'Anna Lambert') && strpos($h, 'Anna Lambert') < strpos($h, '>Comptoir') && strpos($h, '>Comptoir') < strpos($h, 'Caissière'), $h);
verifie('le titre d’une section dit ses personnes et ses heures', str_contains($h, 'Boulangerie <span>· 1 personne · 8 h</span>') && str_contains($h, 'Comptoir <span>· 1 personne · 8 h</span>'));
$hd = eqpPlanningPdfHtml($Ppdf, 'departements', 'Sombreffe');
verifie('par département : une page par secteur ou poste et par semaine (Boulangerie, Comptoir)', substr_count($hd, 'class="pl-page"') === 4 && str_contains($hd, 'Boulangerie') && str_contains($hd, 'Comptoir'), (string) substr_count($hd, 'class="pl-page"'));

echo "La durée d'un service\n";
verifie('4 h et 8 h par défaut', eqpDurees() === ['min' => 4.0, 'max' => 8.0, 'source' => 'départ'], json_encode(eqpDurees()));
$REGLAGES['equipeDureesService'] = ['min' => 3, 'max' => 9];
verifie('le réglage', eqpDurees()['min'] === 3.0 && eqpDurees()['max'] === 9.0);
$REGLAGES['equipeDureesService'] = ['min' => 8, 'max' => 4];
verifie('un réglage incohérent est ignoré', eqpDurees()['source'] === 'départ');
unset($REGLAGES['equipeDureesService']);

echo "Les ETP et le CA par ETP\n";
verifie('168 h par mois, cible 13 000 €, critique 10 000 € par défaut', eqpEtp() === ['heuresMois' => 168.0, 'caCible' => 13000.0, 'caCritique' => 10000.0], json_encode(eqpEtp()));
$REGLAGES['heuresEtpMois'] = 164;
verifie('le réglage heuresEtpMois', eqpEtp()['heuresMois'] === 164.0);
$REGLAGES['heuresEtpMois'] = 0;
verifie('un réglage nul est ignoré', eqpEtp()['heuresMois'] === 168.0);
unset($REGLAGES['heuresEtpMois']);

echo "Le CA du jour pour les % (comptoir + B2B)\n";
$auj = date('Y-m-d'); $hier = date('Y-m-d', strtotime('-1 day')); $demain = date('Y-m-d', strtotime('+1 day'));
verifie('un jour passé : la caisse', eqpCaDuJour(1, $hier, $auj, 2247.5, 1510.68) === [2247.5, 'reel']);
verifie('un jour passé sans caisse : rien (l’objectif)', eqpCaDuJour(1, $hier, $auj, null, 1510.68) === [null, null]);
verifie('un jour à venir : rien (l’objectif)', eqpCaDuJour(1, $demain, $auj, null, 1663.38) === [null, null]);
verifie('aujourd’hui sans projection, sous l’objectif : rien', eqpCaDuJour(1, $auj, $auj, 900.0, 1510.68) === [null, null]);
verifie('aujourd’hui sans projection, au-delà de l’objectif : le fait', eqpCaDuJour(1, $auj, $auj, 2247.0, 1510.68) === [2247.0, 'encours']);
$REGLAGES['exJour:' . $auj] = ['le' => time() - 60, 'r' => ['magasins' => [['shopId' => 2, 'projection' => 4002.77], ['shopId' => 1, 'projection' => 2274.4]]]];
verifie('aujourd’hui : la projection de fin de journée du Résultat du jour', eqpCaDuJour(1, $auj, $auj, 2247.0, 1510.68) === [2274.4, 'projection'], json_encode(eqpCaDuJour(1, $auj, $auj, 2247.0, 1510.68)));
$REGLAGES['exJour:' . $auj]['le'] = time() - 7200;
verifie('une projection de plus d’une heure ne sert plus', eqpCaDuJour(1, $auj, $auj, 2247.0, 1510.68) === [2247.0, 'encours']);
unset($REGLAGES['exJour:' . $auj]);

echo "L'assistant de la semaine : créer ce qu'il a préparé\n";
$lunA = date('Y-m-d', strtotime('monday next week')); $marA = date('Y-m-d', strtotime($lunA . ' +1 day'));
PanelApi::$reponses = ['/shops/1/employees' => $employes];
for ($i = 0; $i < 7; $i++) { PanelApi::$reponses['/shops/1/schedule?date=' . date('Y-m-d', strtotime($lunA . ' +' . $i . ' days'))] = []; }
PanelApi::$reponses['/shops/1/schedule?date=' . $marA] = [['id_schedule' => 801, 'id_employee' => 13, 'work_date' => $marA, 'start_hour' => '07:00:00', 'end_hour' => '11:00:00', 'id_shop' => 1]];
$MAG['appels'] = []; PanelApi::$code = 201;
$CORPS = ['shop' => 1, 'du' => $lunA, 'services' => [['employe' => 10, 'date' => $lunA, 'de' => '04:00', 'a' => '12:00'], ['employe' => 13, 'date' => $marA, 'de' => '12:30', 'a' => '18:30']]];
$r = wr_equipe_semaine_creer();
verifie('les services préparés sont créés tels quels', ($r['crees'] ?? 0) === 2 && $MAG['appels'] === [['POST', '/schedule', ['id_employee' => 10, 'work_date' => $lunA, 'start_hour' => '04:00:00', 'end_hour' => '12:00:00']], ['POST', '/schedule', ['id_employee' => 13, 'work_date' => $marA, 'start_hour' => '12:30:00', 'end_hour' => '18:30:00']]], json_encode([$r, $MAG['appels']]));
$refus = static function (array $services) use ($lunA): array { global $CORPS, $MAG; $MAG['appels'] = []; $CORPS = ['shop' => 1, 'du' => $lunA, 'services' => $services]; $r = wr_equipe_semaine_creer(); return [isset($r['error']) && $MAG['appels'] === [], $r]; };
[$x, $r] = $refus([['employe' => 13, 'date' => $marA, 'de' => '10:00', 'a' => '14:00']]);
verifie('chevauche ce qui est déjà au planning : rien n’est créé', $x && str_contains($r['error'], 'déjà au planning'), json_encode($r));
[$x] = $refus([['employe' => 10, 'date' => $lunA, 'de' => '04:00', 'a' => '12:00'], ['employe' => 10, 'date' => $lunA, 'de' => '11:00', 'a' => '15:00']]);
verifie('deux services de la liste qui se chevauchent : rien n’est créé', $x);
[$x] = $refus([['employe' => 12, 'date' => $lunA, 'de' => '08:00', 'a' => '12:00']]);
verifie('une personne d’un autre magasin : refusée', $x);
[$x] = $refus([['employe' => 11, 'date' => $lunA, 'de' => '08:00', 'a' => '12:00']]);
verifie('une personne désactivée : refusée', $x);
[$x] = $refus([['employe' => 10, 'date' => date('Y-m-d', strtotime($lunA . ' +7 days')), 'de' => '08:00', 'a' => '12:00']]);
verifie('un jour hors de la semaine : refusé', $x);
[$x] = $refus([['employe' => 10, 'date' => $lunA, 'de' => '12:00', 'a' => '08:00']]);
verifie('la fin avant le début : refusée', $x);
[$x] = $refus([['employe' => 10, 'date' => $lunA, 'de' => '8:00', 'a' => '12:00']]);
verifie('une heure mal écrite : refusée', $x);
[$x] = $refus([['employe' => '10', 'date' => $lunA, 'de' => '08:00', 'a' => '12:00']]);
verifie('un numéro en texte : refusé', $x);
PanelApi::$reponses['/shops/1/schedule?date=' . $lunA] = null;
[$x, $r] = $refus([['employe' => 10, 'date' => $marA, 'de' => '13:00', 'a' => '17:00']]);
verifie('un jour de la semaine muet : rien n’est créé à l’aveugle', $x && str_contains($r['error'], 'rien n’est créé'), json_encode($r));
PanelApi::$code = 204;

echo "Les tâches dans les temps morts\n";
$cfgT = array_column(eqpTachesConfig(), null, 'code');
verifie('les tâches qui peuvent bouger : le facing chaque jour, 15 min', ($cfgT['1.2.01']['duree'] ?? 0) === 15 && ($cfgT['1.2.01']['jours'] ?? []) === [1, 2, 3, 4, 5, 6, 7] && ($cfgT['1.2.01']['zone'] ?? 0) === 1, json_encode($cfgT['1.2.01'] ?? null));
verifie('le planogramme le lundi, le nettoyage approfondi le mercredi', ($cfgT['1.5.01']['jours'] ?? []) === [1] && ($cfgT['4.5.01']['jours'] ?? []) === [3] && ($cfgT['4.5.01']['zone'] ?? 0) === 4);
$REGLAGES['equipeTachesMobiles'] = ['1.2.01' => ['duree' => 25, 'jours' => [5, 1, 1]], '1.2.02' => null, '9.9' => ['duree' => 5, 'jours' => [1]], '4.2.01' => ['duree' => 2, 'jours' => [1]]];
$cfgT = array_column(eqpTachesConfig(), null, 'code');
verifie('le réglage : une durée et des jours changés, une tâche retirée, un code faux ignoré, une durée absurde ignorée', ($cfgT['1.2.01']['duree'] ?? 0) === 25 && $cfgT['1.2.01']['jours'] === [1, 5] && !isset($cfgT['1.2.02']) && !isset($cfgT['9.9']) && ($cfgT['4.2.01']['duree'] ?? 0) === 20, json_encode($cfgT));
unset($REGLAGES['equipeTachesMobiles']);
$lunT = date('Y-m-d', strtotime('monday next week')); $merT = date('Y-m-d', strtotime($lunT . ' +2 days'));
Db::$exec = [];
$CORPS = ['shop' => 1, 'du' => $lunT, 'places' => [['date' => $lunT, 'code' => '1.2.01', 'de' => 580, 'a' => 595, 'employe' => 13], ['date' => $merT, 'code' => '4.5.01', 'de' => 855, 'a' => 900, 'employe' => null]]];
$r = wr_equipe_taches();
$ins = array_values(array_filter(Db::$exec, static fn ($x) => str_starts_with($x[0], 'INSERT INTO panel_equipe_taches')));
$del = array_values(array_filter(Db::$exec, static fn ($x) => str_starts_with($x[0], 'DELETE FROM panel_equipe_taches')));
verifie('la semaine est remplacée : les tâches d’avant retirées, les deux gardées', ($r['places'] ?? 0) === 2 && count($del) === 1 && $del[0][1] === ['1', $lunT, date('Y-m-d', strtotime($lunT . ' +6 days'))] && count($ins) === 2 && $ins[0][1] === ['1', $lunT, '1.2.01', 580, 595, 13], json_encode([$r, Db::$exec]));
$refusT = static function (array $places) use ($lunT): bool { global $CORPS; Db::$exec = []; $CORPS = ['shop' => 1, 'du' => $lunT, 'places' => $places]; $r = wr_equipe_taches(); return isset($r['error']) && !array_filter(Db::$exec, static fn ($x) => str_starts_with($x[0], 'INSERT') || str_starts_with($x[0], 'DELETE')); };
verifie('une checklist à heure fixe : refusée', $refusT([['date' => $lunT, 'code' => '1.1.01', 'de' => 600, 'a' => 615, 'employe' => null]]));
verifie('un jour hors de la semaine : refusé', $refusT([['date' => date('Y-m-d', strtotime($lunT . ' +7 days')), 'code' => '1.2.01', 'de' => 600, 'a' => 615, 'employe' => null]]));
verifie('plus de 3 h : refusé', $refusT([['date' => $lunT, 'code' => '1.2.01', 'de' => 600, 'a' => 800, 'employe' => null]]));
verifie('la même checklist deux fois le même jour : refusée', $refusT([['date' => $lunT, 'code' => '1.2.01', 'de' => 600, 'a' => 615, 'employe' => null], ['date' => $lunT, 'code' => '1.2.01', 'de' => 900, 'a' => 915, 'employe' => null]]));
verifie('des minutes en texte : refusées', $refusT([['date' => $lunT, 'code' => '1.2.01', 'de' => '600', 'a' => 615, 'employe' => null]]));
$CORPS = ['shop' => 1, 'du' => $lunT, 'places' => []]; Db::$exec = [];
verifie('une liste vide retire les tâches de la semaine', (wr_equipe_taches()['places'] ?? -1) === 0 && count(array_filter(Db::$exec, static fn ($x) => str_starts_with($x[0], 'DELETE'))) === 1);
verifie('les tâches à heure fixe, pour la ligne du jour', array_column(eqpTachesFixes(), 'code') === ['1.1.01', '1.1.02', '1.3.01', '1.4.01'] && eqpTachesFixes()[3]['heure'] === '18:00', json_encode(eqpTachesFixes()));

echo "Les options (éteintes par défaut)\n";
Db::$options = null;
verifie('sans réglage, toutes éteintes', eqpOptions(1) === ['assistant' => false, 'taches' => false, 'matrice' => false, 'recopie' => false, 'proposition' => false, 'coupes' => false], json_encode(eqpOptions(1)));
$_GET = ['shop' => '1', 'du' => date('Y-m-d', strtotime('monday next week'))];
$r = eqpRoute('GET', '/dashboard/equipe/semaine/recopie');
verifie('éteinte, la recopie est refusée (403, motif option)', ($r['motif'] ?? '') === 'option' && ($r['option'] ?? '') === 'recopie', json_encode($r));
verifie('éteinte, la matrice est refusée', (eqpRoute('GET', '/dashboard/equipe/matrice')['motif'] ?? '') === 'option');
verifie('éteintes, les tâches des creux sont refusées', (eqpRoute('GET', '/dashboard/equipe/semaine/taches')['motif'] ?? '') === 'option');
$CORPS = ['shop' => 1, 'du' => $_GET['du'], 'services' => [['employe' => 10, 'date' => $_GET['du'], 'de' => '08:00', 'a' => '12:00']]]; $_GET = [];
verifie('éteint, l’assistant ne crée rien', (eqpRoute('POST', '/dashboard/equipe/semaine/creer')['option'] ?? '') === 'assistant');
Db::$options = '{"assistant":true}';
$_GET = ['shop' => '1', 'du' => date('Y-m-d', strtotime('monday next week'))];
verifie('l’assistant allumé ouvre l’aperçu de la recopie (il en a besoin), pas la recopie elle-même', !isset(eqpRoute('GET', '/dashboard/equipe/semaine/recopie')['motif']) && (eqpRoute('POST', '/dashboard/equipe/semaine/recopie')['option'] ?? '') === 'recopie');
Db::$options = null; Db::$exec = [];
$CORPS = ['shop' => 1, 'options' => ['taches' => true, 'assistant' => true]];
$r = wr_equipe_options();
$up = array_values(array_filter(Db::$exec, static fn ($x) => str_starts_with($x[0], 'INSERT INTO panel_equipe_options')));
verifie('allumer deux options : gardé, les autres restent éteintes', ($r['options'] ?? null) === ['assistant' => true, 'taches' => true, 'matrice' => false, 'recopie' => false, 'proposition' => false, 'coupes' => false] && count($up) === 1 && json_decode($up[0][1][1], true)['taches'] === true, json_encode([$r, Db::$exec]));
$CORPS = ['shop' => 1, 'options' => ['inconnue' => true]];
verifie('une option inconnue : refusée', isset(wr_equipe_options()['error']));
$CORPS = ['shop' => 1, 'options' => ['taches' => 'oui']];
verifie('une valeur qui n’est pas vrai ou faux : refusée', isset(wr_equipe_options()['error']));
$_GET = ['shop' => '1'];
verifie('la liste des options pour l’écran : six, avec leur nom ; les horaires coupés en dernier', count(ep_equipe_options()['liste'] ?? []) === 6 && ep_equipe_options()['liste'][0]['nom'] === 'Assistant de la semaine' && ep_equipe_options()['liste'][4]['nom'] === 'Proposer un horaire' && ep_equipe_options()['liste'][5]['nom'] === 'Horaires coupés');

echo "Les horaires coupés (29/11/2026, « libre pour les franchisés »)\n";
verifie('les réglages de départ : partie 3 h, coupure 1 h, amplitude 12 h', ep_equipe_options()['coupes'] === ['partie' => 3.0, 'coupure' => 1.0, 'amplitude' => 12.0], json_encode(ep_equipe_options()['coupes'] ?? null));
$REGLAGES['equipeCoupes:1'] = ['partie' => 4, 'coupure' => 1.5, 'amplitude' => 11];
verifie('les réglages du magasin', eqpCoupes(1) === ['partie' => 4.0, 'coupure' => 1.5, 'amplitude' => 11.0] && eqpCoupes(2) === ['partie' => 3.0, 'coupure' => 1.0, 'amplitude' => 12.0]);
$REGLAGES['equipeCoupes:1'] = ['partie' => 'x', 'coupure' => 9, 'amplitude' => 11];
verifie('un réglage gardé hors bornes retombe sur la valeur de départ', eqpCoupes(1) === ['partie' => 3.0, 'coupure' => 1.0, 'amplitude' => 11.0], json_encode(eqpCoupes(1)));
unset($REGLAGES['equipeCoupes:1']);
Db::$options = '{"assistant":true}';
$CORPS = ['shop' => 1, 'partie' => 3.5, 'coupure' => 1, 'amplitude' => 12];
verifie('l’option éteinte : les réglages sont refusés (403, motif option)', (eqpRoute('POST', '/dashboard/equipe/coupes')['option'] ?? '') === 'coupes');
Db::$options = '{"assistant":true,"coupes":true}'; Db::$exec = []; $JOURNAL = [];
$r = eqpRoute('POST', '/dashboard/equipe/coupes');
$up = array_values(array_filter(Db::$exec, static fn ($x) => str_contains($x[0], 'ceo_app_setting')));
verifie('l’option allumée : les réglages se gardent pour ce magasin', ($r['coupes'] ?? null) === ['partie' => 3.5, 'coupure' => 1.0, 'amplitude' => 12.0] && count($up) === 1 && $up[0][1][0] === 'equipeCoupes:1' && json_decode($up[0][1][1], true)['partie'] === 3.5 && count($JOURNAL) === 1, json_encode([$r, Db::$exec]));
foreach ([['partie' => 1, 'coupure' => 1, 'amplitude' => 12], ['partie' => 3.25, 'coupure' => 1, 'amplitude' => 12], ['partie' => 3, 'coupure' => 5, 'amplitude' => 12], ['partie' => 3, 'coupure' => 1, 'amplitude' => 15], ['partie' => 3, 'coupure' => 1]] as $x) {
    $CORPS = ['shop' => 1] + $x;
    verifie('réglage refusé (422) : ' . json_encode($x), isset(wr_equipe_coupes()['error']) && http_response_code() === 422);
}
http_response_code(200);
Db::$options = '{"assistant":true,"taches":true,"matrice":true,"recopie":true}';

echo "Retirer quelqu'un de l'horaire de la semaine\n";
$lunR = date('Y-m-d', strtotime('monday next week')); $jeuR = date('Y-m-d', strtotime($lunR . ' +3 days'));
PanelApi::$reponses = [];
for ($i = 0; $i < 7; $i++) { PanelApi::$reponses['/shops/1/schedule?date=' . date('Y-m-d', strtotime($lunR . ' +' . $i . ' days'))] = []; }
PanelApi::$reponses['/shops/1/schedule?date=' . $lunR] = [['id_schedule' => 901, 'id_employee' => 10, 'work_date' => $lunR, 'start_hour' => '04:00:00', 'end_hour' => '12:00:00', 'id_shop' => 1],
    ['id_schedule' => 902, 'id_employee' => 13, 'work_date' => $lunR, 'start_hour' => '07:00:00', 'end_hour' => '11:00:00', 'id_shop' => 1]];
PanelApi::$reponses['/shops/1/schedule?date=' . $jeuR] = [['id_schedule' => 903, 'id_employee' => 10, 'work_date' => $jeuR, 'start_hour' => '06:00:00', 'end_hour' => '14:00:00', 'id_shop' => 1],
    ['id_schedule' => 904, 'id_employee' => 10, 'work_date' => $jeuR, 'start_hour' => '15:00:00', 'end_hour' => '18:00:00', 'id_shop' => 2]];
$MAG['appels'] = []; PanelApi::$code = 204;
$CORPS = ['shop' => 1, 'du' => $lunR, 'employe' => 10];
$r = wr_equipe_semaine_retirer();
verifie('ses services de la semaine, dans ce magasin, sont retirés ; ceux des autres et d’un autre magasin restent', ($r['retires'] ?? 0) === 2 && array_column($MAG['appels'], 1) === ['/schedule/901', '/schedule/903'], json_encode([$r, $MAG['appels']]));
$MAG['appels'] = []; $CORPS = ['shop' => 1, 'du' => $lunR, 'employe' => 77];
verifie('personne au planning de la semaine : rien n’est retiré', (wr_equipe_semaine_retirer()['retires'] ?? -1) === 0 && $MAG['appels'] === []);
$CORPS = ['shop' => 1, 'du' => $lunR, 'employe' => '10'];
verifie('un identifiant en texte : refusé', isset(wr_equipe_semaine_retirer()['error']));
$MAG['appels'] = []; PanelApi::$code = 403; $CORPS = ['shop' => 1, 'du' => $lunR, 'employe' => 10];
$r = wr_equipe_semaine_retirer();
verifie('un refus de droits arrête au premier service', count($MAG['appels']) === 1 && isset($r['error']), json_encode($r));
$MAG['jeton'] = null; $MAG['appels'] = []; PanelApi::$code = 204;
verifie('sans le compte du magasin : rien n’est retiré', !empty(wr_equipe_semaine_retirer()['refus']) && $MAG['appels'] === [] && PanelApi::$ecrits === []);
$MAG['jeton'] = 'j';
PanelApi::$reponses['/shops/1/schedule?date=' . $jeuR] = null; $MAG['appels'] = []; PanelApi::$code = 204;
verifie('un jour muet : rien n’est retiré à l’aveugle', isset(wr_equipe_semaine_retirer()['error']) && $MAG['appels'] === []);

echo "La fiche d'une personne\n";
ErpApi::$actif = false; ErpApi::$reponses = [];
$fiche = ['id' => 10, 'id_shop' => 1, 'name' => 'Anna', 'surname' => 'Lambert', 'display_name' => 'Anna L.', 'lang_code' => 'fr', 'money_per_hour' => 18.5,
    'employment_type' => 'employment_contract', 'franchise_role' => 'employee', 'phone_e164' => '+32470123456', 'pin_set' => true, 'login_ready' => true,
    'password' => 'secret', 'competencies' => [['name' => 'Encaissement']], 'positions' => [['name' => 'Vendeuse', 'level' => ['name' => 'Niveau 2']]]];
PanelApi::$reponses = ['/shops/1/employees?include=positions' => $employes, '/employees/10?include=competencies,positions' => $fiche];
$f = ep_equipe_personne(1, 10);
verifie('la fiche : relue dans l’équipe du magasin, avec son détail', ($f['personne']['id'] ?? 0) === 10 && $f['detailLu'] === true && $f['personne']['taux'] === 18.5 && $f['personne']['contrat'] === 'employment_contract', json_encode($f));
verifie('ni secret ni téléphone en clair : deux chiffres seulement', !str_contains(json_encode($f), 'secret') && !str_contains(json_encode($f), '470123456') && $f['personne']['telephone'] === '+32 ·· ·· 56', json_encode($f['personne']['telephone']));
verifie('compétences et poste avec son niveau', $f['personne']['competences'] === ['Encaissement'] && $f['personne']['positions'] === [['nom' => 'Vendeuse', 'niveau' => 'Niveau 2']], json_encode($f['personne']));
verifie('une personne d’un autre magasin : 404', isset(ep_equipe_personne(1, 12)['error']));
unset(PanelApi::$reponses['/employees/10?include=competencies,positions']);
verifie('sans le détail : la fiche de la liste', ep_equipe_personne(1, 10)['detailLu'] === false);
$act = eqfFiche($employes[0]);
verifie('le corps : seulement les champs changés, aux noms du panel', eqfCorpsPatch(['taux' => '19,0' === '19,0' ? 19 : 0, 'prenom' => ' Anna ', 'contrat' => 'b2b'], $act + ['contrat' => 'employment_contract'], [])[0] === ['money_per_hour' => 19.0, 'employment_type' => 'b2b'], json_encode(eqfCorpsPatch(['taux' => 19, 'prenom' => ' Anna ', 'contrat' => 'b2b'], $act, [])));
verifie('un taux à 0 : accepté, comme le panel (04/12/2026, audit E)', eqfCorpsPatch(['taux' => 0], $act, [])[0] === ['money_per_hour' => 0.0], json_encode(eqfCorpsPatch(['taux' => 0], $act, [])));
verifie('un taux hors bornes, un contrat inconnu, un prénom vide : refusés', eqfCorpsPatch(['taux' => -1], $act, [])[1] !== null && eqfCorpsPatch(['taux' => 101], $act, [])[1] !== null && eqfCorpsPatch(['contrat' => 'cdi'], $act, [])[1] !== null && eqfCorpsPatch(['prenom' => '  '], $act, [])[1] !== null);
verifie('un champ inconnu (le PIN) : refusé', eqfCorpsPatch(['pin' => '1234'], $act, [])[1] !== null);
verifie('changé au panel entre-temps : conflit', eqfCorpsPatch(['taux' => 20], $act, ['taux' => 17])[1] === 'conflit');
verifie('le même taux, écrit autrement : pas de conflit', eqfCorpsPatch(['taux' => 20], $act, ['taux' => '18.50'])[1] === null);
PanelApi::$reponses = ['/shops/1/employees?include=positions' => $employes]; $MAG['appels'] = []; PanelApi::$code = 204;
$CORPS = ['shop' => 1, 'id' => 10, 'champs' => ['taux' => 19.25, 'affiche' => 'Anna'], 'avant' => ['taux' => 18.5]];
$r = wr_equipe_personne();
verifie('PATCH /employees/10 : le taux et le nom affiché, rien d’autre', ($r['ok'] ?? false) && $MAG['appels'] === [['PATCH', '/employees/10', ['money_per_hour' => 19.25, 'display_name' => 'Anna']]], json_encode([$r, $MAG['appels']]));
verifie('le journal dit « taux horaire modifié », jamais le montant (audit fonctionnel du 04/12/2026, 7, confort 1)', end($JOURNAL) === 'Fiche de Anna Lambert : taux horaire modifié, nom affiché' && !str_contains(implode(' ', $JOURNAL), '19,25'), json_encode(end($JOURNAL)));
$MAG['appels'] = []; $CORPS = ['shop' => 1, 'id' => 12, 'champs' => ['taux' => 20]];
verifie('une personne d’un autre magasin : rien n’est écrit', isset(wr_equipe_personne()['error']) && $MAG['appels'] === []);
$CORPS = ['shop' => 1, 'id' => 11, 'champs' => ['taux' => 20]];
verifie('une personne désactivée : rien n’est écrit', isset(wr_equipe_personne()['error']) && $MAG['appels'] === []);
PanelApi::$code = 403; ErpApi::$actif = true; ErpApi::$ecrits = []; ErpApi::$code = 204; $MAG['appels'] = []; $CORPS = ['shop' => 1, 'id' => 10, 'champs' => ['taux' => 19.25]];
$r = wr_equipe_personne();
verifie('refusé au compte du magasin : ni le cockpit ni l’admin ne l’écrivent', !empty($r['refus']) && count($MAG['appels']) === 1 && ErpApi::$ecrits === [] && PanelApi::$ecrits === [], json_encode([$r, ErpApi::$ecrits]));
$MAG['jeton'] = null; $MAG['appels'] = []; PanelApi::$code = 204;
$r = wr_equipe_personne();
verifie('la fiche sans le compte du magasin : refus, rien ne part', !empty($r['refus']) && $MAG['appels'] === [] && ErpApi::$ecrits === [] && PanelApi::$ecrits === [], json_encode($r));
$MAG['jeton'] = 'j'; ErpApi::$actif = false;

echo "Les évaluations\n";
$hier = date('Y-m-d', strtotime('-1 day')); $auj = date('Y-m-d');
PanelApi::$reponses = ['/shops/1/employees?include=positions' => $employes, '/shops/1/employees' => $employes,
    '/employees/10/evaluations' => [['id' => 5, 'id_schedule' => 701, 'id_employee' => 10, 'evaluated_date' => $hier, 'start_hour' => '06:00:00', 'end_hour' => '12:00:00', 'rating' => 4, 'note' => 'Bien', 'evaluated_by' => 13]]];
for ($i = 0; $i < EQF_A_NOTER_JOURS; $i++) { PanelApi::$reponses['/shops/1/schedule?date=' . date('Y-m-d', strtotime('-' . $i . ' days'))] = []; }
PanelApi::$reponses['/shops/1/schedule?date=' . $hier] = [['id_schedule' => 701, 'id_employee' => 10, 'work_date' => $hier, 'start_hour' => '06:00:00', 'end_hour' => '12:00:00', 'id_shop' => 1],
    ['id_schedule' => 702, 'id_employee' => 10, 'work_date' => $hier, 'start_hour' => '13:00:00', 'end_hour' => '17:00:00', 'id_shop' => 1],
    ['id_schedule' => 703, 'id_employee' => 13, 'work_date' => $hier, 'start_hour' => '07:00:00', 'end_hour' => '11:00:00', 'id_shop' => 1]];
PanelApi::$reponses['/shops/1/schedule?date=' . $auj] = [['id_schedule' => 704, 'id_employee' => 10, 'work_date' => $auj, 'start_hour' => '23:00:00', 'end_hour' => '23:59:00', 'id_shop' => 1]];
$E = ep_equipe_personne_evaluations(1, 10);
verifie('ses notes, avec qui a noté', count($E['evaluations']) === 1 && $E['evaluations'][0]['note'] === 4 && $E['evaluations'][0]['par'] === 'Caissière' && $E['moyenne'] === 4.0, json_encode($E['evaluations']));
verifie('à noter : son service non noté, fini ; ni celui d’un autre, ni un service pas fini', array_column($E['aNoter'], 'service') === [702], json_encode($E['aNoter']));
$MAG['appels'] = []; $CORPS = ['shop' => 1, 'id' => 10, 'service' => 702, 'date' => $hier, 'note' => 5, 'mot' => 'Top'];
$r = wr_equipe_personne_evaluation();
verifie('POST /schedule/702/evaluation {rating, note}', ($r['ok'] ?? false) && $MAG['appels'] === [['POST', '/schedule/702/evaluation', ['rating' => 5, 'note' => 'Top']]], json_encode([$r, $MAG['appels']]));
$MAG['appels'] = []; $CORPS = ['shop' => 1, 'id' => 10, 'service' => 703, 'date' => $hier, 'note' => 5];
verifie('le service d’une autre personne : refusé, rien n’est écrit', isset(wr_equipe_personne_evaluation()['error']) && $MAG['appels'] === []);
$CORPS = ['shop' => 1, 'id' => 10, 'service' => 704, 'date' => $auj, 'note' => 5];
verifie('un service pas encore fini : refusé', isset(wr_equipe_personne_evaluation()['error']) && $MAG['appels'] === []);
$CORPS = ['shop' => 1, 'id' => 10, 'service' => 702, 'date' => $hier, 'note' => 6];
verifie('une note hors de 1 à 5 : refusée', isset(wr_equipe_personne_evaluation()['error']) && $MAG['appels'] === []);
$MAG['jeton'] = null; $CORPS = ['shop' => 1, 'id' => 10, 'service' => 702, 'date' => $hier, 'note' => 5];
verifie('noter sans le compte du magasin : refus, rien ne part', !empty(wr_equipe_personne_evaluation()['refus']) && $MAG['appels'] === [] && PanelApi::$ecrits === []);
$MAG['jeton'] = 'j';

echo "Les notes : modifier, supprimer, au-delà de 14 jours (04/12/2026, audit E, gênant 4)\n";
$vieux = date('Y-m-d', strtotime('-90 days'));
PanelApi::$reponses['/employees/10/evaluations'][] = ['id' => 6, 'id_schedule' => 650, 'id_employee' => 10, 'evaluated_date' => $vieux, 'start_hour' => '06:00:00', 'end_hour' => '12:00:00', 'rating' => 2, 'note' => 'Retard', 'evaluated_by' => 13];
PanelApi::$reponses['/shops/1/schedule?date=' . $vieux] = [['id_schedule' => 650, 'id_employee' => 10, 'work_date' => $vieux, 'start_hour' => '06:00:00', 'end_hour' => '12:00:00', 'id_shop' => 1],
    ['id_schedule' => 651, 'id_employee' => 10, 'work_date' => $vieux, 'start_hour' => '13:00:00', 'end_hour' => '17:00:00', 'id_shop' => 1]];
$MAG['appels'] = []; $CORPS = ['shop' => 1, 'id' => 10, 'service' => 650, 'date' => $vieux, 'note' => 3, 'mot' => ''];
$r = wr_equipe_personne_evaluation();
verifie('modifier une note de 90 jours : le même upsert, le mot vide part à null (comme le panel)', ($r['ok'] ?? false) && $MAG['appels'] === [['POST', '/schedule/650/evaluation', ['rating' => 3, 'note' => null]]], json_encode([$r, $MAG['appels']]));
$MAG['appels'] = []; $CORPS = ['shop' => 1, 'id' => 10, 'service' => 651, 'date' => $vieux, 'note' => 4];
verifie('une NOUVELLE note à 90 jours : refusée (60 jours au plus), rien n’est écrit', isset(wr_equipe_personne_evaluation()['error']) && $MAG['appels'] === []);
$MAG['appels'] = []; $CORPS = ['shop' => 1, 'id' => 10, 'service' => 650, 'date' => date('Y-m-d', strtotime('-400 days')), 'note' => 4];
verifie('au-delà d’un an : refusée', isset(wr_equipe_personne_evaluation()['error']) && $MAG['appels'] === []);
// Supprimer : le compte du magasin seul, et le bon.
$MAG['rep'] = [200, ['success' => true]];
PanelApi::$ecrits = []; ErpApi::$ecrits = []; $MAG['appels'] = []; $MAG['jeton'] = null; $CORPS = ['shop' => 1, 'id' => 10, 'evaluation' => 5];
$r = wr_equipe_personne_evaluation_supprimer();
verifie('supprimer sans le compte du magasin : refus, rien ne part (ni cockpit ni admin)', !empty($r['refus']) && $MAG['appels'] === [] && PanelApi::$ecrits === [] && ErpApi::$ecrits === [] , json_encode($r));
$MAG['jeton'] = 'j'; $MAG['charge'] = ['sub' => 13, 'id_shop' => 2];
$r = wr_equipe_personne_evaluation_supprimer();
verifie('le jeton d’un autre magasin : 403, rien ne part', http_response_code() === 403 && !empty($r['refus']) && $MAG['appels'] === []);
$MAG['charge'] = ['sub' => 13, 'id_shop' => 1];
$CORPS = ['shop' => 1, 'id' => 10, 'evaluation' => 99];
$r = wr_equipe_personne_evaluation_supprimer();
verifie('une note qui n’est pas celle de la personne : 404, rien ne part', http_response_code() === 404 && $MAG['appels'] === []);
$CORPS = ['shop' => 1, 'id' => 12, 'evaluation' => 5];
verifie('une personne d’un autre magasin : refusée, rien ne part', isset(wr_equipe_personne_evaluation_supprimer()['error']) && $MAG['appels'] === []);
$JOURNAL = []; $CORPS = ['shop' => 1, 'id' => 10, 'evaluation' => 5];
$r = wr_equipe_personne_evaluation_supprimer();
verifie('DELETE /evaluations/5 avec le compte du magasin, les notes relues', ($r['ok'] ?? false) && $MAG['appels'] === [['DELETE', '/evaluations/5', null]] && PanelApi::$ecrits === [] && isset($r['evaluations']) && count($JOURNAL) === 1, json_encode([$r, $MAG['appels']]));
$MAG['appels'] = []; $MAG['rep'] = [0, null];
$r = wr_equipe_personne_evaluation_supprimer();
verifie('sans réponse : « incertain » (504), un seul DELETE, rien de rejoué', http_response_code() === 504 && !empty($r['incertain']) && count($MAG['appels']) === 1);
$MAG['appels'] = []; $MAG['rep'] = [403, ['error' => 'FORBIDDEN']];
$r = wr_equipe_personne_evaluation_supprimer();
verifie('refusé par TF Buddy au compte : « connectez le compte du magasin », jamais l’admin', !empty($r['refus']) && ErpApi::$ecrits === [] && count($MAG['appels']) === 1);
$MAG['rep'] = [200, ['success' => true]]; $MAG['jeton'] = null;
verifie('la route DELETE /dashboard/equipe/personne/evaluation', function_exists('eqfRoute') && str_contains((string) file_get_contents(__DIR__ . '/../src/equipe_fiche.php'), "\$method === 'DELETE' && \$path === '/dashboard/equipe/personne/evaluation'"));

echo "Le poste et le niveau, les compétences et les exigences (04/12/2026, lot 4, confort 8 et 9)\n";
// Les formes du panel TF Buddy : OpsPosition {id, name, levels[]}, OpsPositionLevel {id, position_id, level_order, name,
// competencies[{id, name, section_name}], requirements[{name, description}]}, EmployeePosition {id, name, level_id, level_name, level_order}.
$postesTf = [['id' => 1, 'name' => 'Boulanger·ère', 'app_type' => 'EMPLOYEE', 'levels' => [['id' => 102, 'position_id' => 1, 'level_order' => 2, 'name' => 'Confirmé'], ['id' => 101, 'position_id' => 1, 'level_order' => 1, 'name' => 'Débutant']]],
    ['id' => 3, 'name' => 'Vendeur·se', 'app_type' => 'EMPLOYEE', 'levels' => [['id' => 301, 'position_id' => 3, 'level_order' => 1, 'name' => 'Débutant'], ['id' => 302, 'position_id' => 3, 'level_order' => 2, 'name' => 'Confirmé']]]];
$niveauxTf = [['id' => 301, 'position_id' => 3, 'level_order' => 1, 'name' => 'Débutant', 'competencies' => [['id' => 320, 'name' => 'Encaisser', 'section_name' => 'Vente'], ['id' => 321, 'name' => 'Accueillir', 'section_name' => 'Vente']],
        'requirements' => [['name' => 'Formation hygiène', 'description' => 'AFSCA, la base']]],
    ['id' => 302, 'position_id' => 3, 'level_order' => 2, 'name' => 'Confirmé', 'competencies' => [['id' => 322, 'name' => 'Ouvrir la caisse', 'section_name' => 'Vente']], 'requirements' => []]];
$detailTf = ['data' => ['id' => 10, 'id_shop' => 1, 'name' => 'Anna', 'competencies' => [['id' => 320, 'name' => 'Encaisser', 'section_id' => 3, 'category_name' => 'Vente']],
    'positions' => [['id' => 3, 'name' => 'Vendeur·se', 'level_id' => 301, 'level_name' => 'Débutant', 'level_order' => 1], ['id' => 9, 'name' => 'Ancien poste', 'level_id' => null]]]];
$niv = static function () use ($employes, $postesTf, $niveauxTf, $detailTf): void {
    PanelApi::$reponses = ['/shops/1/employees?include=positions' => $employes, '/positions?app_type=EMPLOYEE&include=levels' => $postesTf,
        '/position-levels?include=competencies,requirements' => $niveauxTf, '/employees/10?include=competencies,positions' => $detailTf];
};
$niv(); ErpApi::$actif = false;
$N = ep_equipe_personne_niveaux(1, 10);
$P = array_column($N['postes'] ?? [], null, 'id');
verifie('les postes de l’app employés, ceux attribués d’abord ; un poste hors liste gardé', ($N['ok'] ?? false) && array_column($N['postes'], 'id') === [9, 3, 1] && !empty($P[9]['horsListe']) && $P[9]['niveau'] === null, json_encode($N));
verifie('le niveau de chaque poste (false : pas ce poste)', $P[3]['niveau'] === 301 && $P[1]['niveau'] === false);
verifie('les niveaux dans l’ordre, avec leurs compétences (acquise ou non) et exigences', array_column($P[1]['niveaux'], 'id') === [101, 102] && $P[3]['niveaux'][0]['competences'] === [
    ['id' => 320, 'nom' => 'Encaisser', 'section' => 'Vente', 'acquise' => true], ['id' => 321, 'nom' => 'Accueillir', 'section' => 'Vente', 'acquise' => false]]
    && $P[3]['niveaux'][0]['exigences'] === [['nom' => 'Formation hygiène', 'detail' => 'AFSCA, la base']] && $N['acquises'] === 1, json_encode($P[3]));
verifie('une personne d’un autre magasin : 404, rien lu de sa fiche', isset(ep_equipe_personne_niveaux(1, 12)['error']));
$f = eqfFiche(['id' => 10, 'id_shop' => 1, 'name' => 'Anna', 'positions' => [['id' => 3, 'name' => 'Vendeur·se', 'level_id' => 301, 'level_name' => 'Débutant']]]);
verifie('la fiche lit le niveau dans level_name (la forme EmployeePosition)', ($f['positions'] ?? null) === [['nom' => 'Vendeur·se', 'niveau' => 'Débutant']], json_encode($f['positions'] ?? null));
// Écrire : le compte du magasin seul, et le bon.
$MAG['jeton'] = null; $MAG['appels'] = []; PanelApi::$ecrits = []; ErpApi::$ecrits = [];
$CORPS = ['shop' => 1, 'id' => 10, 'poste' => 3, 'niveau' => 302];
$r = wr_equipe_personne_niveau();
verifie('sans le compte du magasin : refus, rien ne part (ni cockpit ni admin)', !empty($r['refus']) && $MAG['appels'] === [] && PanelApi::$ecrits === [] && ErpApi::$ecrits === [], json_encode($r));
$MAG['jeton'] = 'j'; $MAG['charge'] = ['sub' => 13, 'id_shop' => 2];
$r = wr_equipe_personne_niveau();
verifie('le jeton d’un autre magasin : 403, rien ne part', http_response_code() === 403 && $MAG['appels'] === []);
$MAG['charge'] = ['sub' => 13, 'id_shop' => 1]; $MAG['rep'] = [204, null]; $JOURNAL = []; $niv();
$r = wr_equipe_personne_niveau();
verifie('la fiche de la personne relue avec le compte du magasin (TF Buddy ne l’ouvre qu’au magasin ou à l’admin)', in_array('/employees/10?include=competencies,positions', PanelApi::$lusMagasin, true));
verifie('PUT /employees/10/positions {position_id, level_id}, au compte du magasin',($r['ok'] ?? false) && $MAG['appels'] === [['PUT', '/employees/10/positions', ['position_id' => 3, 'level_id' => 302]]] && PanelApi::$ecrits === [] && count($JOURNAL) === 1 && isset($r['postes']), json_encode([$r, $MAG['appels']]));
$MAG['appels'] = []; $CORPS = ['shop' => 1, 'id' => 10, 'poste' => 3, 'niveau' => null];
$r = wr_equipe_personne_niveau();
verifie('retirer le poste : DELETE /employees/10/positions/3', ($r['ok'] ?? false) && $MAG['appels'] === [['DELETE', '/employees/10/positions/3', null]]);
$MAG['appels'] = []; $CORPS = ['shop' => 1, 'id' => 10, 'poste' => 3, 'niveau' => 301];
$r = wr_equipe_personne_niveau();
verifie('le même niveau : rien ne part', ($r['inchange'] ?? false) && $MAG['appels'] === []);
$CORPS = ['shop' => 1, 'id' => 10, 'poste' => 1, 'niveau' => null];
$r = wr_equipe_personne_niveau();
verifie('retirer un poste qu’elle n’a pas : rien ne part', ($r['inchange'] ?? false) && $MAG['appels'] === []);
$CORPS = ['shop' => 1, 'id' => 10, 'poste' => 3, 'niveau' => 102];
verifie('le niveau d’un autre poste : 422, rien ne part', isset(wr_equipe_personne_niveau()['error']) && http_response_code() === 422 && $MAG['appels'] === []);
$CORPS = ['shop' => 1, 'id' => 10, 'poste' => 7, 'niveau' => 701];
verifie('un poste hors de l’app employés : 404, rien ne part', isset(wr_equipe_personne_niveau()['error']) && http_response_code() === 404 && $MAG['appels'] === []);
$CORPS = ['shop' => 1, 'id' => 10, 'poste' => 9, 'niveau' => 5];
verifie('un poste hors liste ne prend pas de niveau ; il peut être retiré', isset(wr_equipe_personne_niveau()['error']) && $MAG['appels'] === []);
$CORPS = ['shop' => 1, 'id' => 12, 'poste' => 3, 'niveau' => 302];
verifie('une personne d’un autre magasin : refusée, rien ne part', isset(wr_equipe_personne_niveau()['error']) && $MAG['appels'] === []);
$CORPS = ['shop' => 1, 'id' => 11, 'poste' => 3, 'niveau' => 302];
verifie('une personne désactivée : refusée, rien ne part', isset(wr_equipe_personne_niveau()['error']) && $MAG['appels'] === []);
$CORPS = ['shop' => 1, 'id' => 10, 'poste' => '3', 'niveau' => 302];
verifie('un poste qui n’est pas un nombre entier : 400', isset(wr_equipe_personne_niveau()['error']) && http_response_code() === 400 && $MAG['appels'] === []);
$MAG['rep'] = [0, null]; $CORPS = ['shop' => 1, 'id' => 10, 'poste' => 3, 'niveau' => 302];
$r = wr_equipe_personne_niveau();
verifie('sans réponse : « incertain » (504), un seul PUT, rien de rejoué', http_response_code() === 504 && !empty($r['incertain']) && count($MAG['appels']) === 1);
$MAG['appels'] = []; $MAG['rep'] = [403, ['error' => 'FORBIDDEN']];
$r = wr_equipe_personne_niveau();
verifie('refusé par TF Buddy : « connectez le compte du magasin », jamais l’admin', !empty($r['refus']) && ErpApi::$ecrits === [] && PanelApi::$ecrits === [] && count($MAG['appels']) === 1);
$MAG['appels'] = []; $MAG['rep'] = [422, ['description' => 'VALIDATION_ERROR']];
verifie('refusé pour une autre raison : 422, dit', isset(wr_equipe_personne_niveau()['error']) && http_response_code() === 422);
$MAG['rep'] = [200, ['success' => true]]; $MAG['jeton'] = null; $MAG['appels'] = [];
$src = (string) file_get_contents(__DIR__ . '/../src/equipe_fiche.php');
verifie('les routes GET et POST /dashboard/equipe/personne/niveaux', str_contains($src, "'/dashboard/equipe/personne/niveaux'") && str_contains($src, 'ep_equipe_personne_niveaux()') && str_contains($src, 'wr_equipe_personne_niveau()'));

echo "Minuit, comme le panel (04/12/2026, audit E)\n";
verifie('une fin à 24:00 part en 23:59:59 ; les autres heures en HH:MM:00', eqpHeurePanel(1440) === '23:59:59' && eqpHeurePanel('24:00') === '23:59:59' && eqpHeurePanel(375) === '06:15:00' && eqpHeurePanel('07:30') === '07:30:00');
verifie('23:59:59 du panel se relit 24:00 ; 23:59 reste 23:59', eqpMinutes('23:59:59') === 1440 && eqpMinutes('23:59:00') === 1439 && eqpMinutes('24:00') === 1440);
$src = (string) file_get_contents(__DIR__ . '/../src/equipe.php') . (string) file_get_contents(__DIR__ . '/../src/equipe_absences.php');
verifie('aucune heure n’est plus envoyée en « HH:MM » + « :00 » (toutes par eqpHeurePanel)', !preg_match("/'(start|end)_hour' => \\\$[a-z]+\\['(de|a)'\\] \\. ':00'/", $src) && substr_count($src, 'eqpHeurePanel(') >= 7);

echo "Le téléphone valable dans la fiche (04/12/2026, audit E)\n";
verifie('telValide : phone_e164 rempli → true, vide → false, absent → null ; jamais le numéro', eqfFiche($fiche)['telValide'] === true && eqfFiche(['phone_e164' => ''] + $fiche)['telValide'] === false && eqfFiche($employes[0])['telValide'] === null && !str_contains(json_encode(eqfFiche($fiche)), '470123456'));
verifie('le pays du téléphone, en deux lettres', eqfFiche(['phone_country' => 'be'] + $fiche)['pays'] === 'BE');

echo "Les ventes des 12 dernières semaines\n";
$sem = eqfSemaines('2026-11-24');
verifie('12 semaines complètes, du lundi 31 août au lundi 16 novembre', count($sem) === 12 && $sem[0] === '2026-08-31' && $sem[11] === '2026-11-16', json_encode($sem));
$V = []; $Lg = [];
foreach ($sem as $du) { for ($k = 0; $k < 7; $k++) { $j = date('Y-m-d', strtotime($du . ' +' . $k . ' days'));
    $V[$j] = [10 => ['t' => 20, 'ca' => 300.0], 13 => ['t' => 10, 'ca' => 120.0]] + ($j === '2026-08-31' ? [14 => ['t' => 2, 'ca' => 100.0]] : []); $Lg[$j] = [10 => ['l' => 50, 't' => 20], 13 => ['l' => 20, 't' => 10]]; } }
$V['2026-11-22'] = null; $Lg['2026-11-22'] = null;
$A = eqfVentesAgreger(10, $sem, $V, $Lg);
verifie('ses totaux : vendu, tickets, panier, pièces par ticket', $A['total']['ca'] === 83 * 300.0 && $A['total']['tickets'] === 83 * 20 && $A['total']['panier'] === 15.0 && $A['total']['pieces'] === 2.5, json_encode($A['total']));
verifie('l’équipe : panier et pièces de tout le magasin', $A['equipe']['panier'] === round((83 * 420 + 100) / (83 * 30 + 2), 2) && $A['equipe']['pieces'] === round(70 / 30, 2), json_encode($A['equipe']));
verifie('le rang au panier : 30 tickets au moins pour compter', $A['rang'] === ['position' => 1, 'sur' => 2], json_encode($A['rang']));
verifie('un jour pas lu : compté dans la couverture, pas inventé', $A['couverture'] === ['jours' => 84, 'ventes' => 83, 'lignes' => 83] && $A['semaines'][11]['jours'] === 6, json_encode($A['couverture']));
verifie('une semaine sans ticket : panier nul, pas zéro', eqfVentesAgreger(99, $sem, $V, $Lg)['semaines'][0]['panier'] === null);

echo "Les absences, les congés et les remplacements\n";
verifie('maladie sous contrat de travail : payée (le coût reste)', eqaPayee('maladie', 'employment_contract'));
verifie('congé payé, contrat à préciser : payé', eqaPayee('cp', null));
verifie('intérim, stage, B2B : une absence ne coûte rien', !eqaPayee('maladie', 'temporary_work') && !eqaPayee('cp', 'internship') && !eqaPayee('circ', 'b2b'));
verifie('absence non payée : le coût sort, même sous contrat', !eqaPayee('nonpaye', 'employment_contract'));
$EQ = [201 => ['id' => 201, 'nom' => 'Camille R', 'actif' => true], 203 => ['id' => 203, 'nom' => 'Chloé V', 'actif' => true],
    208 => ['id' => 208, 'nom' => 'Inès F', 'actif' => true], 210 => ['id' => 210, 'nom' => 'Lucie B', 'actif' => false]];
$PJ = ['2026-11-18' => [['id' => 11, 'employe' => 201, 'de' => '12:45', 'a' => '19:15'], ['id' => 12, 'employe' => 203, 'de' => '05:30', 'a' => '11:00']],
    '2026-11-19' => [],
    '2026-11-20' => [['id' => 13, 'employe' => 201, 'de' => '13:00', 'a' => '19:15'], ['id' => 14, 'employe' => 208, 'de' => '14:45', 'a' => '19:15']]];
$Pl = eqaPlan($PJ, 201, true, [], ['2026-11-18' => ['employe' => 208]], $EQ);
verifie('payée : ses deux services marqués, rien retiré du panel', count($Pl['lignes']) === 2 && $Pl['retirer'] === [] && $Pl['erreurs'] === [], json_encode($Pl));
verifie('le remplaçant aux mêmes heures, lié au service absent', $Pl['creer'] === [['date' => '2026-11-18', 'employe' => 208, 'de' => '12:45', 'a' => '19:15', 'pour' => 11]], json_encode($Pl['creer']));
$Pl = eqaPlan($PJ, 201, true, [], ['2026-11-20' => ['employe' => 208]], $EQ);
verifie('un remplaçant qui travaille déjà à ces heures : refusé', $Pl['erreurs'] !== [] && str_contains($Pl['erreurs'][0], 'travaille déjà'), json_encode($Pl['erreurs']));
verifie('un remplaçant désactivé, ou la personne elle-même : refusés',
    eqaPlan($PJ, 201, true, [], ['2026-11-18' => ['employe' => 210]], $EQ)['erreurs'] !== [] && eqaPlan($PJ, 201, true, [], ['2026-11-18' => ['employe' => 201]], $EQ)['erreurs'] !== []);
verifie('un jour sans service absent : pas de remplacement', eqaPlan($PJ, 201, true, [], ['2026-11-19' => ['employe' => 203]], $EQ)['erreurs'] !== []);
$Pl = eqaPlan($PJ, 201, false, [], ['2026-11-20' => ['externe' => ['nom' => 'Intérim', 'taux' => 24.5]]], $EQ);
verifie('non payée : ses services quittent le panel ; un extérieur noté au cockpit', $Pl['retirer'] === [11, 13] && $Pl['externes'] === [['date' => '2026-11-20', 'service' => 13, 'nom' => 'Intérim', 'taux' => 24.5]], json_encode($Pl));
$EX = [13 => ['id' => 5, 'service' => 13, 'date' => '2026-11-20', 'de' => '13:00', 'a' => '19:15', 'payee' => true, 'remplacantService' => 14, 'externe' => null]];
verifie('un service déjà remplacé (le service du remplaçant est au planning) : refusé', eqaPlan($PJ, 201, true, $EX, ['2026-11-20' => ['employe' => 203]], $EQ)['erreurs'] !== []);
$EX = [13 => ['id' => 5, 'service' => 13, 'date' => '2026-11-20', 'de' => '13:00', 'a' => '19:15', 'payee' => true, 'remplacantService' => 99, 'externe' => null]];
verifie('son remplaçant retiré du planning depuis : on peut en mettre un autre', eqaPlan($PJ, 201, true, $EX, ['2026-11-20' => ['employe' => 203]], $EQ)['erreurs'] === []);
$EX = [77 => ['id' => 6, 'service' => 77, 'date' => '2026-11-19', 'de' => '07:00', 'a' => '12:00', 'payee' => false, 'remplacantService' => null, 'externe' => null]];
verifie('une absence non payée déjà posée, puis une payée : annuler d’abord', eqaPlan($PJ, 201, true, $EX, [], $EQ)['erreurs'] !== []);
verifie('personne au planning : rien à marquer', eqaPlan(['2026-11-19' => []], 201, true, [], [], $EQ)['erreurs'] !== []);

// La route, le panel en doublure : la personne malade demain et après-demain, un remplaçant demain.
$j1 = date('Y-m-d', strtotime('+1 day')); $j2 = date('Y-m-d', strtotime('+2 days'));
PanelApi::$reponses = [
    '/shops/1/employees' => [['id' => 201, 'id_shop' => 1, 'name' => 'Camille', 'surname' => 'R', 'employment_type' => 'employment_contract', 'money_per_hour' => 15.8],
        ['id' => 208, 'id_shop' => 1, 'name' => 'Inès', 'surname' => 'F', 'employment_type' => 'internship', 'money_per_hour' => 12.4],
        ['id' => 300, 'id_shop' => 2, 'name' => 'Autre', 'surname' => 'Magasin']],
    '/shops/1/schedule?date=' . $j1 => [['id_schedule' => 21, 'id_employee' => 201, 'work_date' => $j1, 'start_hour' => '12:45:00', 'end_hour' => '19:15:00', 'id_shop' => 1]],
    '/shops/1/schedule?date=' . $j2 => [['id_schedule' => 22, 'id_employee' => 201, 'work_date' => $j2, 'start_hour' => '13:00:00', 'end_hour' => '19:15:00', 'id_shop' => 1]],
];
// Un service retiré ou un remplaçant ajouté : le compte du magasin seul (04/12/2026, audit fonctionnel, 7, Différent 2).
$MAG['jeton'] = null; $MAG['rep'] = null; $MAG['appels'] = []; PanelApi::$ecrits = []; PanelApi::$code = 201; Db::$exec = [];
$CORPS = ['shop' => 1, 'employe' => 201, 'du' => $j1, 'au' => $j2, 'motif' => 'maladie', 'certificat' => true, 'remplacements' => [['date' => $j1, 'employe' => 208]]];
$r = wr_equipe_absence();
verifie('un remplaçant sans le compte du magasin : refus avant tout, rien n’est écrit (ni au panel ni au cockpit)', !empty($r['refus']) && $MAG['appels'] === [] && PanelApi::$ecrits === [] && Db::$exec === [], json_encode($r));
$CORPS = ['shop' => 1, 'employe' => 201, 'du' => $j1, 'au' => $j2, 'motif' => 'maladie', 'certificat' => true];
$r = wr_equipe_absence();
verifie('une maladie payée sans remplaçant : gardée au cockpit, sans compte du magasin', ($r['ok'] ?? false) && $MAG['appels'] === [] && PanelApi::$ecrits === [], json_encode($r));
$MAG['jeton'] = 'j'; Db::$exec = [];
$CORPS = ['shop' => 1, 'employe' => 201, 'du' => $j1, 'au' => $j2, 'motif' => 'maladie', 'certificat' => true, 'remplacements' => [['date' => $j1, 'employe' => 208]]];
$r = wr_equipe_absence();
$ins = array_values(array_filter(Db::$exec, static fn ($x) => str_starts_with($x[0], 'INSERT INTO panel_equipe_absence')));
$upd = array_values(array_filter(Db::$exec, static fn ($x) => str_starts_with($x[0], 'UPDATE panel_equipe_absence SET remplacant_id')));
verifie('malade sous contrat : deux absences payées, le service reste au panel', ($r['ok'] ?? false) && $r['absences'] === 2 && $r['payee'] === true && count($ins) === 2 && !array_filter($MAG['appels'], static fn ($e) => $e[0] === 'DELETE'), json_encode($r));
verifie('le remplaçant : un service au panel aux mêmes heures, noté sur l’absence',
    $MAG['appels'] === [['POST', '/schedule', ['id_employee' => 208, 'work_date' => $j1, 'start_hour' => '12:45:00', 'end_hour' => '19:15:00']]] && count($upd) === 1 && $upd[0][1][0] === 208 && $upd[0][1][1] === 77 && $upd[0][1][4] === 21, json_encode([$MAG['appels'], $upd]));
$MAG['appels'] = []; PanelApi::$code = 204; Db::$exec = [];
$CORPS = ['shop' => 1, 'employe' => 201, 'du' => $j1, 'au' => $j1, 'motif' => 'nonpaye'];
$r = wr_equipe_absence();
verifie('non payée : le service quitte le panel, l’absence garde ses heures', ($r['ok'] ?? false) && $r['payee'] === false && $MAG['appels'] === [['DELETE', '/schedule/21', []]]
    && count(array_filter(Db::$exec, static fn ($x) => str_starts_with($x[0], 'INSERT INTO panel_equipe_absence') && $x[1][4] === '12:45' && $x[1][7] === 0)) === 1, json_encode([$r, $MAG['appels']]));
$MAG['appels'] = []; Db::$exec = [];
$CORPS = ['shop' => 1, 'employe' => 208, 'du' => $j1, 'au' => $j1, 'motif' => 'maladie'];
verifie('quelqu’un sans service ces jours-là : rien n’est écrit', isset(wr_equipe_absence()['error']) && $MAG['appels'] === [] && Db::$exec === []);
$CORPS = ['shop' => 1, 'employe' => 300, 'du' => $j1, 'au' => $j1, 'motif' => 'maladie'];
verifie('une personne d’un autre magasin : 404', isset(wr_equipe_absence()['error']) && http_response_code() === 404);
foreach ([['motif' => 'vacances'], ['au' => date('Y-m-d', strtotime('+200 days'))], ['du' => $j2, 'au' => $j1], ['remplacements' => [['date' => $j1, 'externe' => ['nom' => 'Intérim', 'taux' => 0]]]],
    ['remplacements' => [['date' => date('Y-m-d', strtotime('+9 days')), 'employe' => 208]]]] as $k => $x) {
    $CORPS = array_merge(['shop' => 1, 'employe' => 201, 'du' => $j1, 'au' => $j2, 'motif' => 'maladie'], $x);
    verifie('refusé avant toute écriture : ' . ['un motif inconnu', 'trop loin', 'une période à l’envers', 'un extérieur sans taux', 'un remplacement hors période'][$k], isset(wr_equipe_absence()['error']) && $MAG['appels'] === []);
}

// Annuler une partie d'une absence (29/12/2026) : rentrée plus tôt, la période de ce qui reste finit la veille.
$abs = static fn (int $id, string $j) => ['id' => $id, 'employe_id' => 201, 'jour' => $j, 'service_id' => 900 + $id, 'de' => '07:00', 'a' => '13:00', 'motif' => 'cp', 'payee' => 1, 'certificat' => 0, 'periode_du' => '2027-01-04', 'periode_au' => '2027-01-17', 'remplacant_id' => null, 'remplacant_service' => null, 'externe_nom' => null, 'externe_taux' => null];
$annuler = static function (array $ids) use ($abs): array {
    global $CORPS; Db::$tableAbs = [$abs(1, '2027-01-05'), $abs(2, '2027-01-07'), $abs(3, '2027-01-12'), $abs(4, '2027-01-14')]; Db::$exec = [];
    $CORPS = ['shop' => 1, 'ids' => $ids]; $r = wr_equipe_absence_annuler();
    return [$r['annulees'] ?? null, array_column(array_values(array_filter(Db::$exec, static fn ($x) => str_starts_with($x[0], 'UPDATE panel_equipe_absence SET periode_au'))), 1)];
};
verifie('la fin annulée : ce qui reste finit la veille', $annuler([3, 4]) === [2, [['2027-01-11', '1', 201, '2027-01-04', '2027-01-17', 'cp']]], json_encode($annuler([3, 4])));
verifie('un jour annulé au milieu ou au début : la période reste', $annuler([2]) === [1, []] && $annuler([1]) === [1, []]);
verifie('toute l’absence annulée : plus rien à écourter que le vide', $annuler([1, 2, 3, 4])[0] === 4 && Db::$tableAbs === []);

// Le planning imprimé : l'absente porte son motif (pas ses heures), le remplaçant « remplace … ».
$jrs = [];
foreach (range(0, 6) as $i) { $jrs[] = ['date' => date('Y-m-d', strtotime('2026-11-16 +' . $i . ' days')), 'services' => [], 'absences' => []]; }
$jrs[2]['services'] = [['id' => 11, 'employe' => 201, 'de' => '12:45', 'a' => '19:15'], ['id' => 31, 'employe' => 208, 'de' => '12:45', 'a' => '19:15']];
$jrs[2]['absences'] = [['id' => 1, 'employe' => 201, 'service' => 11, 'motif' => 'maladie', 'payee' => true, 'remplacant' => 208, 'remplacantService' => 31]];
$html = eqpPlanningPdfHtml(['jours' => $jrs, 'employes' => [['id' => 201, 'nom' => 'Camille Roussel', 'actif' => true, 'postes' => [], 'secteurs' => []], ['id' => 208, 'nom' => 'Inès Fontaine', 'actif' => true, 'postes' => [], 'secteurs' => []]], 'secteurs' => []], 'magasin', 'Magasin démo');
verifie('le planning imprimé : « Maladie » à la place de ses heures, son remplaçant le dit', str_contains($html, '<span class="sv abs">Maladie</span>') && str_contains($html, 'remplace Camille') && substr_count($html, '6,5 h') >= 1 && !str_contains($html, '13 h'), '');

// Le salaire garanti (27/11/2026) : une maladie, 30 jours depuis le début de la période, puis la mutuelle.
verifie('le jour d’une absence dans sa période', eqaJourDe('2026-11-01', '2026-11-01') === 1 && eqaJourDe('2026-12-01', '2026-11-01') === 31);
verifie('la mutuelle : une maladie au 31e jour, pas au 30e ; jamais un congé', !eqaMutuelle('maladie', '2026-11-30', '2026-11-01') && eqaMutuelle('maladie', '2026-12-01', '2026-11-01') && !eqaMutuelle('cp', '2026-12-15', '2026-11-01'));
$PJm = ['2026-11-30' => [['id' => 61, 'employe' => 201, 'de' => '07:00', 'a' => '13:00']], '2026-12-01' => [['id' => 62, 'employe' => 201, 'de' => '07:00', 'a' => '13:00']]];
$Pl = eqaPlan($PJm, 201, true, [], [], $EQ, 'maladie', '2026-11-01');
verifie('une maladie du 1er novembre : le 30, payée (le service reste) ; le 1er décembre, la mutuelle (le service quitte le panel)',
    $Pl['lignes'][0]['payee'] === true && $Pl['lignes'][1]['payee'] === false && $Pl['retirer'] === [62] && $Pl['erreurs'] === [], json_encode($Pl));
$EX = [62 => ['id' => 9, 'service' => 62, 'date' => '2026-12-01', 'de' => '07:00', 'a' => '13:00', 'payee' => false, 'remplacantService' => null, 'externe' => null]];
verifie('la même maladie reposée : le jour à la mutuelle déjà posé n’est pas une erreur', eqaPlan(['2026-12-01' => []], 201, true, $EX, [], $EQ, 'maladie', '2026-11-01')['erreurs'] === []);
PanelApi::$reponses['/shops/1/employees?include=positions'] = PanelApi::$reponses['/shops/1/employees'];
$CORPS = ['shop' => 1, 'employe' => 201, 'statut' => 'ouvrier']; Db::$exec = [];
$r = wr_equipe_statut();
verifie('le statut d’une personne du magasin : gardé au cockpit', ($r['ok'] ?? false) && $r['statut'] === 'ouvrier' && count(array_filter(Db::$exec, static fn ($x) => str_starts_with($x[0], 'INSERT INTO panel_equipe_statut') && $x[1][2] === 'ouvrier')) === 1, json_encode($r));
$CORPS = ['shop' => 1, 'employe' => 201, 'statut' => 'cadre'];
verifie('un statut inconnu : refusé', isset(wr_equipe_statut()['error']));
$CORPS = ['shop' => 1, 'employe' => 300, 'statut' => 'employe'];
verifie('une personne d’un autre magasin : refusée', isset(wr_equipe_statut()['error']));

// L'Opérationnel et les primes (27/11/2026, Sam : « fais aussi l'Opérationnel et les primes »).
Db::$absJour = [['shop_id' => '4', 'employe_id' => 201, 'service_id' => 31, 'de' => '12:45', 'motif' => 'maladie'],
    ['shop_id' => '5', 'employe_id' => 206, 'service_id' => 32, 'de' => '06:45', 'motif' => 'cp']];
$AJ = eqaAbsencesDuJour(['4', 5], '2026-11-18');
verifie('l’Opérationnel : les absences payées du jour, par service et par personne + heure', $AJ['id'] === [31 => 'maladie', 32 => 'cp'] && $AJ['cle']['4']['201|12:45'] === 'maladie' && $AJ['cle']['5']['206|06:45'] === 'cp', json_encode($AJ));
verifie('l’Opérationnel : aucun magasin, aucune lecture', eqaAbsencesDuJour([], '2026-11-18') === ['id' => [], 'cle' => []]);
$sql = eqaSansAbsencesSql('s');
verifie('les primes : les heures d’un service d’absence payée sont écartées (la personne, le jour, l’heure de début)',
    str_contains($sql, 'NOT EXISTS') && str_contains($sql, 'eqa.employe_id = s.id_employee') && str_contains($sql, 'eqa.jour = s.work_date') && str_contains($sql, 'eqa.de = LEFT(s.start_hour, 5)') && str_contains($sql, 'eqa.payee = 1'), $sql);
$src = (string) file_get_contents(__DIR__ . '/../src/primes.php');
verifie('les primes : les trois lectures des heures passent par la clause', substr_count($src, "' . \$sansAbs . '") === 3);
$srcV = (string) file_get_contents(__DIR__ . '/../../consultant/src/ventes.php');
verifie('le consultant : les heures du CA par heure passent par la clause', substr_count($srcV, "' . \$sansAbs . '") === 1 && str_contains($srcV, "eqaSansAbsencesSql('franchisee_employee_schedule')"));
$ep = (string) file_get_contents(__DIR__ . '/../../shared/src/endpoints.php');
verifie('l’Opérationnel : une absence ne compte ni en poste ni dans le partage des ventes ni dans les heures, son coût reste',
    str_contains($ep, "if (empty(\$q9['absence']) && \$q9['hD']") && str_contains($ep, "!empty(\$p9['absence']) || \$p9['hD']") && str_contains($ep, "if (empty(\$p9['absence'])) { \$hPlan += \$p9['h']; }") && str_contains($ep, '$labPlan += $cout;'));

echo "L'audit complet du 05/12/2026, part 2 : le salaire garanti d'une maladie prolongée (B1, A5)\n";
// Cas fictif : un certificat du lundi 7 au dimanche 13 décembre, puis un second du 14 au 20 (la prolongation).
verifie('B1 : la prolongation collée commence l’incapacité au 7, pas au 14', eqaDebutChaine([['2026-12-07', '2026-12-13']], '2026-12-14') === '2026-12-07');
verifie('B1 : le 14 est alors son 8e jour (avant : son 1er)', eqaJourDe('2026-12-14', eqaDebutChaine([['2026-12-07', '2026-12-13']], '2026-12-14')) === 8 && eqaJourDe('2026-12-14', '2026-12-14') === 1);
verifie('B1 : trois certificats collés : le premier jour du premier', eqaDebutChaine([['2026-11-20', '2026-11-30'], ['2026-12-07', '2026-12-13'], ['2026-12-01', '2026-12-06']], '2026-12-14') === '2026-11-20');
verifie('B1 : un certificat qui chevauche le nouveau en est aussi le début', eqaDebutChaine([['2026-12-07', '2026-12-20']], '2026-12-14') === '2026-12-07');
verifie('B1 : deux jours de reprise entre les deux (fini le 11) : une nouvelle incapacité (la rechute : à décider)', eqaDebutChaine([['2026-12-07', '2026-12-11']], '2026-12-14') === '2026-12-14');
verifie('B1 : la même période reposée n’est pas sa propre suite', eqaDebutChaine([['2026-12-14', '2026-12-20']], '2026-12-14') === '2026-12-14');
$debM = eqaDebutChaine([['2026-11-01', '2026-11-30']], '2026-12-01');
verifie('B1 : une maladie du 1er au 30 novembre prolongée le 1er décembre : la mutuelle dès le 1er (31e jour), plus le magasin',
    $debM === '2026-11-01' && eqaMutuelle('maladie', '2026-12-01', $debM) && !eqaMutuelle('maladie', '2026-12-01', '2026-12-01'));
$PJs = ['2026-12-01' => [['id' => 81, 'employe' => 201, 'de' => '07:00', 'a' => '15:00']], '2026-12-14' => [['id' => 82, 'employe' => 201, 'de' => '07:00', 'a' => '15:00']]];
$Pl = eqaPlan($PJs, 201, true, [], [], $EQ, 'maladie', $debM);
verifie('B1 : le plan de la prolongation, depuis le début de l’incapacité : les deux jours à la mutuelle, leurs services quittent le panel',
    $Pl['lignes'][0]['payee'] === false && $Pl['lignes'][1]['payee'] === false && $Pl['retirer'] === [81, 82], json_encode($Pl));
Db::$maladies = [[201, '2026-12-07', '2026-12-13'], [201, '2026-12-14', '2026-12-20'], [203, '2026-12-01', '2026-12-10'], [208, '2026-11-20', '2026-11-30'], [208, '2026-12-01', '2026-12-16']];
verifie('B1 : la base relue : le début de l’incapacité de la prolongation du 14', eqaDebutIncapacite(1, 201, '2026-12-14') === '2026-12-07' && eqaDebutIncapacite(1, 203, '2026-12-14') === '2026-12-14');
$S = eqaSuites(1, '2026-12-14');
verifie('A5 : les maladies en cours la veille du 14 (la fenêtre y lit la suite) ; une maladie finie le 10 n’en est pas',
    $S === [201 => ['debut' => '2026-12-07', 'du' => '2026-12-07', 'au' => '2026-12-13', 'rang' => 8], 208 => ['debut' => '2026-11-20', 'du' => '2026-12-01', 'au' => '2026-12-16', 'rang' => 25]], json_encode($S));
$ligneAbs = static fn (int $id, string $jour, string $motif, string $du, string $au) => ['id' => $id, 'employe_id' => 201, 'jour' => $jour, 'service_id' => 90 + $id, 'de' => '07:00', 'a' => '15:00',
    'motif' => $motif, 'payee' => 1, 'certificat' => 1, 'periode_du' => $du, 'periode_au' => $au, 'remplacant_id' => null, 'remplacant_service' => null, 'externe_nom' => null, 'externe_taux' => null];
Db::$lignesAbs = [$ligneAbs(1, '2026-12-14', 'maladie', '2026-12-14', '2026-12-20'), $ligneAbs(2, '2026-12-15', 'cp', '2026-12-15', '2026-12-18')];
$AJ = eqaJours(1, ['2026-12-14', '2026-12-15']);
verifie('B1 : le planning rend le jour de la maladie depuis le début de l’incapacité (8e) ; un congé, depuis sa période',
    $AJ['2026-12-14'][0]['jour'] === 8 && $AJ['2026-12-14'][0]['debut'] === '2026-12-07' && $AJ['2026-12-15'][0]['jour'] === 1, json_encode($AJ));
Db::$lignesAbs = [];
// La route : une maladie déjà en cours (fichier fictif), son certificat suivant posé demain.
$jD = date('Y-m-d'); $MAG['jeton'] = 'j'; $MAG['rep'] = null; $MAG['appels'] = []; PanelApi::$code = 204; Db::$exec = [];
Db::$maladies = [[201, date('Y-m-d', strtotime('-7 days')), $jD]];
$CORPS = ['shop' => 1, 'employe' => 201, 'du' => $j1, 'au' => $j2, 'motif' => 'maladie', 'certificat' => true];
$r = wr_equipe_absence();
verifie('B1 : la prolongation posée : comptée depuis le début de l’incapacité (rendu), encore payée par le magasin',
    ($r['ok'] ?? false) && $r['debut'] === date('Y-m-d', strtotime('-7 days')) && $r['mutuelle'] === 0 && $MAG['appels'] === [], json_encode($r));
Db::$maladies = [[201, date('Y-m-d', strtotime('-29 days')), $jD]]; $MAG['appels'] = []; Db::$exec = [];
$r = wr_equipe_absence();
verifie('B1 : une maladie de 30 jours prolongée : demain est le 31e jour, la mutuelle ; ses services quittent le panel (avant : jour 1, payés)',
    ($r['ok'] ?? false) && $r['mutuelle'] === 2 && array_column($MAG['appels'], 1) === ['/schedule/21', '/schedule/22'], json_encode([$r, $MAG['appels']]));
Db::$maladies = []; $MAG['appels'] = []; Db::$exec = [];
$srcEq = (string) file_get_contents(__DIR__ . '/../src/equipe.php');
verifie('A5 : le planning rend les maladies en cours (`suites`)', str_contains($srcEq, "'suites' => (object) (function_exists('eqaSuites') ? eqaSuites(\$shop, \$jours[0]) : [])"));

echo "Décision 05 de l'audit complet (05/12/2026) : la rechute d'une maladie, « même maladie ? », réponse obligatoire\n";
// Camille (fictive), ouvrière, 8 h à 15,80 €/h. Cas 1 : malade du 07 au 09/12, de nouveau du 16 au 20/12.
$P1 = [['2026-12-07', '2026-12-09', null]];
verifie('05 : fin la veille (collée) : la suite, sans question ; le 10 est son 4e jour', eqaRechute($P1, '2026-12-10') === null && eqaRang($P1, '2026-12-10') === 4);
verifie('05 : 2 jours après la fin (le 11) et 14 jours (le 23) : la question', eqaRechute($P1, '2026-12-11') !== null && eqaRechute($P1, '2026-12-23') !== null);
verifie('05 : 15 jours après la fin (le 24) : rien, une nouvelle maladie', eqaRechute($P1, '2026-12-24') === null && eqaRang($P1, '2026-12-24', true) === 1);
verifie('05 : cas 1, la question : « même maladie que du 07/12 au 09/12 ? », 3 jours déjà comptés', eqaRechute($P1, '2026-12-16') === ['du' => '2026-12-07', 'au' => '2026-12-09', 'deja' => 3], json_encode(eqaRechute($P1, '2026-12-16')));
verifie('05 : cas 1, « Oui » : le 16 est son 4e jour ; « Non » ou sans réponse : son 1er', eqaRang($P1, '2026-12-16', true) === 4 && eqaRang($P1, '2026-12-16', false) === 1 && eqaRang($P1, '2026-12-16') === 1);
$P2 = [['2026-12-07', '2026-12-20', null]];
verifie('05 : cas 2 (07 au 20/12, rechute le 28) : « Oui », le 28 est son 15e jour', eqaRechute($P2, '2026-12-28')['deja'] === 14 && eqaRang($P2, '2026-12-28', true) === 15);
verifie('05 : la maladie d’avant et ses certificats collés : comptés ensemble (07–09 puis 10–12, rechute le 20 : 7e jour, « du 07/12 au 12/12 »)',
    eqaRang([['2026-12-07', '2026-12-09', null], ['2026-12-10', '2026-12-12', null]], '2026-12-20', true) === 7 && eqaRechute([['2026-12-07', '2026-12-09', null], ['2026-12-10', '2026-12-12', null]], '2026-12-20')['du'] === '2026-12-07');
$PO = [['2026-12-01', '2026-12-03', null], ['2026-12-10', '2026-12-12', true]];
verifie('05 : un « Oui » après un « Oui » : 3 + 3 jours déjà comptés, le 20 est son 7e jour', eqaRechute($PO, '2026-12-20')['deja'] === 6 && eqaRang($PO, '2026-12-20', true) === 7);
verifie('05 : un « Oui » après un « Non » : seuls les jours de la seconde comptent (4e jour)', eqaRang([['2026-12-01', '2026-12-03', null], ['2026-12-10', '2026-12-12', false]], '2026-12-20', true) === 4);
verifie('05 : un certificat collé à une rechute « Oui » : la suite (07–09, 16–20 « Oui », puis le 21 : 9e jour)', eqaRang([['2026-12-07', '2026-12-09', null], ['2026-12-16', '2026-12-20', true]], '2026-12-21') === 9);
// La mutuelle au 31e jour compté : 28 jours de maladie en novembre, une rechute « Oui » le 05/12 (29e jour).
$PM = [['2026-11-01', '2026-11-28', null]];
$rM = eqaRang($PM, '2026-12-05', true);
$PJr = ['2026-12-06' => [['id' => 71, 'employe' => 201, 'de' => '07:00', 'a' => '15:00']], '2026-12-07' => [['id' => 72, 'employe' => 201, 'de' => '07:00', 'a' => '15:00']]];
$Pl = eqaPlan($PJr, 201, true, [], [], $EQ, 'maladie', '2026-12-05', $rM);
verifie('05 : la mutuelle au 31e jour compté : le 06/12 (30e) payé, le 07/12 (31e) à la mutuelle, son service quitte le panel',
    $rM === 29 && !eqaMutuelle('maladie', '2026-12-06', '2026-12-05', $rM) && eqaMutuelle('maladie', '2026-12-07', '2026-12-05', $rM)
    && $Pl['lignes'][0]['payee'] === true && $Pl['lignes'][1]['payee'] === false && $Pl['retirer'] === [72], json_encode($Pl));
// Le planning relu : le rang se recalcule à chaque lecture ; la première maladie annulée, la rechute redevient un 1er jour.
$ligneR = ['id' => 7, 'employe_id' => 201, 'jour' => '2026-12-16', 'service_id' => 97, 'de' => '06:30', 'a' => '14:30', 'motif' => 'maladie', 'payee' => 1, 'certificat' => 1,
    'periode_du' => '2026-12-16', 'periode_au' => '2026-12-20', 'meme_maladie' => 1, 'remplacant_id' => null, 'remplacant_service' => null, 'externe_nom' => null, 'externe_taux' => null];
Db::$lignesAbs = [$ligneR];
Db::$maladies = [[201, '2026-12-07', '2026-12-09'], [201, '2026-12-16', '2026-12-20', 1]];
$AJ = eqaJours(1, ['2026-12-16']);
verifie('05 : le planning : la rechute « Oui » du 16 est son 4e jour, la réponse rendue', ($AJ['2026-12-16'][0]['jour'] ?? 0) === 4 && $AJ['2026-12-16'][0]['memeMaladie'] === true, json_encode($AJ));
Db::$maladies = [[201, '2026-12-16', '2026-12-20', 1]];
$AJ = eqaJours(1, ['2026-12-16']);
verifie('05 : la première maladie annulée : la rechute redevient un 1er jour', ($AJ['2026-12-16'][0]['jour'] ?? 0) === 1, json_encode($AJ));
Db::$maladies = [[201, '2026-12-07', '2026-12-09'], [203, '2026-12-01', '2026-12-15'], [208, '2026-11-20', '2026-11-30']];
$RC = eqaRechutes(1, '2026-12-16');
verifie('05 : le planning rend les rechutes possibles (`rechutes`) : la maladie finie le 09 ; pas celle collée du 15, ni celle finie il y a 16 jours',
    $RC === [201 => ['du' => '2026-12-07', 'au' => '2026-12-09', 'deja' => 3]], json_encode($RC));
Db::$lignesAbs = [];
// La route : une maladie finie il y a 6 jours (4 jours de calendrier), la rechute posée demain et après-demain.
$MAG['jeton'] = 'j'; $MAG['rep'] = null; $MAG['appels'] = []; PanelApi::$code = 204; Db::$exec = [];
Db::$maladies = [[201, date('Y-m-d', strtotime('-9 days')), date('Y-m-d', strtotime('-6 days'))]];
$insAbs = static fn () => array_values(array_filter(Db::$exec, static fn ($x) => str_starts_with($x[0], 'INSERT INTO panel_equipe_absence')));
$CORPS = ['shop' => 1, 'employe' => 201, 'du' => $j1, 'au' => $j2, 'motif' => 'maladie', 'certificat' => true];
$r = wr_equipe_absence();
verifie('05 : une rechute possible sans réponse : 422, rien n’est écrit (ni au panel ni au cockpit)',
    isset($r['error']) && http_response_code() === 422 && str_starts_with($r['error'], 'Répondez : même maladie') && $MAG['appels'] === [] && $insAbs() === [], json_encode($r));
$CORPS['memeMaladie'] = 'oui';
verifie('05 : une réponse qui n’est ni true ni false : 422', isset(wr_equipe_absence()['error']) && http_response_code() === 422 && $insAbs() === []);
$CORPS['memeMaladie'] = true;
$r = wr_equipe_absence();
verifie('05 : « Oui » : gardé (meme_maladie = 1), demain est son 5e jour', ($r['ok'] ?? false) && $r['rang'] === 5 && count($insAbs()) === 2 && $insAbs()[0][1][11] === 1 && str_contains($insAbs()[0][0], 'meme_maladie = VALUES(meme_maladie)'), json_encode([$r, $insAbs()]));
Db::$exec = []; $CORPS['memeMaladie'] = false;
$r = wr_equipe_absence();
verifie('05 : « Non » : gardé (meme_maladie = 0), un nouveau salaire garanti (1er jour)', ($r['ok'] ?? false) && $r['rang'] === 1 && $insAbs()[0][1][11] === 0, json_encode($r));
Db::$exec = []; Db::$maladies = [];
$r = wr_equipe_absence();
verifie('05 : pas de rechute possible : la réponse n’est pas gardée (NULL : pas demandé)', ($r['ok'] ?? false) && $r['rang'] === 1 && $insAbs()[0][1][11] === null, json_encode($r));
Db::$maladies = [[201, date('Y-m-d', strtotime('-9 days')), date('Y-m-d', strtotime('-6 days'))]]; Db::$exec = []; unset($CORPS['memeMaladie']); $CORPS['motif'] = 'cp';
verifie('05 : un congé payé après une maladie : aucune question', (wr_equipe_absence()['ok'] ?? false) && $insAbs()[0][1][11] === null);
Db::$maladies = []; Db::$exec = []; $MAG['appels'] = [];
$srcEq = (string) file_get_contents(__DIR__ . '/../src/equipe.php');
verifie('05 : le planning rend `rechutes`', str_contains($srcEq, "'rechutes' => (object) (function_exists('eqaRechutes') ? eqaRechutes(\$shop, \$jours[0]) : [])"));
// L'écran : les deux cas au centime, le rang de la fenêtre (absRechute, absRang, absJr d'equipe.js) et la part du magasin
// (absPart), la rechute rendue par le serveur (eqaRechute).
$js5 = (string) file_get_contents(__DIR__ . '/../public/dashboard/equipe.js');
$ok5 = preg_match('/const ABS_GARANTI = \d+;\n\s*const absPart = [^\n]+;/', $js5, $g1) === 1 && preg_match('/const jourDe = [^\n]+;/', $js5, $g2) === 1
    && preg_match('/const absSuite = [^\n]+;/', $js5, $g3) === 1 && preg_match('/const absRechute = [^\n]+;/', $js5, $g4) === 1
    && preg_match('/const absRang = [^\n]+;/', $js5, $g5) === 1 && preg_match('/const absJr = [^\n]+;/', $js5, $g6) === 1;
$nodeE = trim((string) shell_exec('command -v node 2>/dev/null'));
verifie('05 : absRechute, absRang, absJr, absPart et node trouvés', $ok5 && $nodeE !== '');
if ($ok5 && $nodeE !== '') {
    $cas = [['du' => '2026-12-16', 'jours' => ['2026-12-16', '2026-12-17', '2026-12-18', '2026-12-19', '2026-12-20'], 'r' => eqaRechute($P1, '2026-12-16')],
        ['du' => '2026-12-28', 'jours' => ['2026-12-28', '2026-12-30', '2026-12-31', '2027-01-01', '2027-01-02', '2027-01-03'], 'r' => eqaRechute($P2, '2026-12-28')]];
    $fj = tempnam(sys_get_temp_dir(), 'eqpjs') . '.cjs';
    file_put_contents($fj, "const dt = s => new Date(s + 'T12:00:00');\n" . implode("\n", [$g1[0], $g2[0], $g3[0], $g4[0], $g5[0], $g6[0]]) . "\nconst CAS = " . json_encode($cas) . ";\n" . <<<'JS'
const cout = (c, meme) => { const A = { emp: 61, du: c.du, motif: 'maladie', meme, P: { suites: {}, rechutes: { 61: c.r } } };
  return Math.round(c.jours.reduce((t, d) => t + 8 * 15.8 * absPart('ouvrier', 'maladie', absJr(A, d)), 0) * 100) / 100; };
console.log(JSON.stringify(CAS.map(c => ({ oui: cout(c, true), non: cout(c, false), sans: cout(c, null), question: !!absRechute({ emp: 61, motif: 'maladie', P: { suites: {}, rechutes: { 61: c.r } } }) }))));
JS);
    $o5 = json_decode((string) shell_exec(escapeshellarg($nodeE) . ' ' . escapeshellarg($fj) . ' 2>&1'), true);
    @unlink($fj);
    verifie('05 : cas 1 au centime : « Oui » 614,15 € (jours 4 à 8, le dim 20 à 85,88 %), « Non » 632,00 €, sans réponse les chiffres d’aujourd’hui',
        ($o5[0]['oui'] ?? null) === 614.15 && ($o5[0]['non'] ?? null) === 632 && ($o5[0]['sans'] ?? null) === 632 && ($o5[0]['question'] ?? false), json_encode($o5));
    verifie('05 : cas 2 au centime : « Oui » 196,27 € (jours 15 à 21, à 25,88 %), « Non » 758,40 €',
        ($o5[1]['oui'] ?? null) === 196.27 && ($o5[1]['non'] ?? null) === 758.4, json_encode($o5));
}
verifie('05 : la fenêtre : la question (deux .choice-pill, rien coché d’avance), « Poser l’absence » grisé sans réponse, `memeMaladie` envoyé',
    str_contains($js5, "meme: typeof o.meme === 'boolean' ? o.meme : null") && str_contains($js5, "erreurs.push('Répondez : même maladie ?')") && str_contains($js5, 'class="choice-pill${A.meme === v ?')
    && str_contains($js5, '{ memeMaladie: A.meme }') && str_contains($js5, 'A.remps = {}; A.meme = null; chargerAbsence()') && str_contains($js5, 'st.ab.remps = {}; st.ab.meme = null;')
    && str_contains($js5, 'A.certificat, A.meme, A.remps') && str_contains((string) file_get_contents(__DIR__ . '/../public/dashboard/equipe.css'), '.eqp-ab-mm{'));

echo "L'audit complet, part 2 : retirer de l'horaire de la semaine garde le passé (B5)\n";
verifie('B5 : un service d’hier, ou commencé ce matin : passé ; plus tard aujourd’hui ou demain : à venir',
    !eqpAVenir('2026-12-04', '18:00', '2026-12-05 13:03') && !eqpAVenir('2026-12-05', '06:30', '2026-12-05 13:03')
    && eqpAVenir('2026-12-05', '14:00', '2026-12-05 13:03') && eqpAVenir('2026-12-06', '06:30', '2026-12-05 13:03'));
$bx = new DateTimeZone('Europe/Brussels');
$hierB = (new DateTimeImmutable('yesterday', $bx))->format('Y-m-d'); $demainB = (new DateTimeImmutable('tomorrow', $bx))->format('Y-m-d');
verifie('B5 : maintenant à l’heure de Bruxelles', eqpMaintenantBxl() === (new DateTimeImmutable('now', $bx))->format('Y-m-d H:i'));
PanelApi::$reponses = [];
for ($i = 0; $i < 7; $i++) { PanelApi::$reponses['/shops/1/schedule?date=' . date('Y-m-d', strtotime($hierB . ' +' . $i . ' days'))] = []; }
PanelApi::$reponses['/shops/1/schedule?date=' . $hierB] = [['id_schedule' => 911, 'id_employee' => 10, 'work_date' => $hierB, 'start_hour' => '06:00:00', 'end_hour' => '14:00:00', 'id_shop' => 1]];
PanelApi::$reponses['/shops/1/schedule?date=' . $demainB] = [['id_schedule' => 913, 'id_employee' => 10, 'work_date' => $demainB, 'start_hour' => '06:00:00', 'end_hour' => '14:00:00', 'id_shop' => 1]];
$MAG['appels'] = []; $CORPS = ['shop' => 1, 'du' => $hierB, 'employe' => 10];
$r = wr_equipe_semaine_retirer();
verifie('B5 : seul le service à venir est supprimé ; celui d’hier reste (rendu : 1 passé)', ($r['retires'] ?? 0) === 1 && ($r['passes'] ?? -1) === 1 && array_column($MAG['appels'], 1) === ['/schedule/913'], json_encode([$r, $MAG['appels']]));
PanelApi::$reponses['/shops/1/schedule?date=' . $demainB] = []; $MAG['appels'] = [];
$r = wr_equipe_semaine_retirer();
verifie('B5 : plus rien à venir : rien ne part', ($r['retires'] ?? -1) === 0 && ($r['passes'] ?? -1) === 1 && $MAG['appels'] === [], json_encode($r));

echo "L'audit complet, part 2 : les bornes des dates (B15)\n";
verifie('B15 : à un an au plus d’aujourd’hui', eqpDansLAn(date('Y-m-d')) && eqpDansLAn(date('Y-m-d', strtotime('-11 months'))) && !eqpDansLAn(date('Y-m-d', strtotime('+3 years'))) && !eqpDansLAn('0001-01-01'));
$_GET = ['shop' => '1', 'du' => date('Y-m-d', strtotime('+3 years'))];
verifie('B15 : le planning d’une date lointaine : 422, rien n’est lu', isset(ep_equipe_planning()['error']) && http_response_code() === 422);
verifie('B15 : les tâches d’une date lointaine : 422', isset(ep_equipe_taches()['error']) && http_response_code() === 422);
$_GET = ['shop' => '1']; $MAG['appels'] = []; Db::$exec = [];
$CORPS = ['shop' => 1, 'du' => date('Y-m-d', strtotime('+200 days')), 'employe' => 10];
verifie('B15 : retirer de l’horaire d’une semaine lointaine : 422, rien ne part', isset(wr_equipe_semaine_retirer()['error']) && http_response_code() === 422 && $MAG['appels'] === []);
$CORPS = ['shop' => 1, 'du' => date('Y-m-d', strtotime('-60 days')), 'places' => []];
verifie('B15 : les tâches d’une semaine d’il y a deux mois : 422, rien n’est écrit', isset(wr_equipe_taches()['error']) && http_response_code() === 422 && Db::$exec === []);

echo "L'audit complet, part 2 : la matrice (B7, B10) et la base qui ne répond pas (B14)\n";
$md = eqpMatriceDepart('2026-11-23'); $e = 'x';
verifie('B10 : une matrice valide : pas de message', eqpMatriceValide($md, $e) !== null && $e === null);
$casM = [
    ['le matin finit à 05:00, avant son début (06:00)', static function (array $m): array { $m['creneaux']['M'] = ['de' => '06:00', 'a' => '05:00']; return $m; }],
    ['l’après-midi finit à 14:00, à son début', static function (array $m): array { $m['creneaux']['P'] = ['de' => '14:00', 'a' => '14:00']; return $m; }],
    ['le matin : des heures par pas de 5 minutes', static function (array $m): array { $m['creneaux']['M']['de'] = '06:03'; return $m; }],
    ['la lettre C : deux semaines', static function (array $m): array { unset($m['lettres']['C']); return $m; }],
    ['la lettre A, semaine 1 : sept jours', static function (array $m): array { $m['lettres']['A'][0] = ['M', 'M']; return $m; }],
    ['la lettre B, semaine 2 : M, P ou R chaque jour', static function (array $m): array { $m['lettres']['B'][1][3] = 'X'; return $m; }],
];
foreach ($casM as [$msg, $f]) { $e = null; verifie('B10 : « ' . $msg . ' »', eqpMatriceValide($f($md), $e) === null && $e === $msg, (string) $e); }
$CORPS = ['shop' => 1, 'matrice' => $casM[0][1]($md)]; Db::$exec = [];
$r = wr_equipe_matrice();
verifie('B10 : la route dit ce qui ne tient pas (422), rien n’est enregistré', ($r['error'] ?? '') === 'le matin finit à 05:00, avant son début (06:00)' && ($r['motif'] ?? '') === 'matrice_invalide' && http_response_code() === 422 && Db::$exec === [], json_encode($r));
$_GET = ['shop' => '1'];
$r = ep_equipe_matrice();
verifie('B7 : la matrice de départ est rendue avec la matrice (la fenêtre la propose, rien n’est écrit)', ($r['matriceDepart'] ?? null) === eqpMatriceDepart() && array_key_exists('matrice', $r), json_encode(array_keys($r)));
$CORPS = ['shop' => 1, 'matrice' => $md]; Db::$exec = [];
$r = wr_equipe_matrice();
verifie('B7 : la réponse d’« Enregistrer » la rend aussi', !empty($r['ok']) && ($r['matriceDepart'] ?? null) === eqpMatriceDepart());
$jrn = (string) tempnam(sys_get_temp_dir(), 'eqp-journal'); $avantLog = ini_set('error_log', $jrn);
Db::$panne = new RuntimeException('SQLSTATE[HY000] [2002] Connection refused (fictif)');
$CORPS = ['shop' => 1, 'matrice' => $md];
$r = wr_equipe_matrice();
verifie('B14 : la base muette à l’enregistrement de la matrice : un message clair (503), aucun texte SQL', ($r['error'] ?? '') === 'la base du cockpit ne répond pas, réessayez dans un instant' && http_response_code() === 503 && !str_contains(json_encode($r), 'SQLSTATE'), json_encode($r));
$CORPS = ['shop' => 1, 'employe' => 201, 'lettre' => 'A']; PanelApi::$reponses['/shops/1/employees'] = [['id' => 201, 'id_shop' => 1, 'name' => 'Camille', 'surname' => 'R']];
$r = wr_equipe_roulement();
verifie('B14 : de même pour la lettre d’une personne', ($r['error'] ?? '') === 'la base du cockpit ne répond pas, réessayez dans un instant' && !str_contains(json_encode($r), 'SQLSTATE'), json_encode($r));
Db::$panne = null; ini_set('error_log', (string) $avantLog);
verifie('B14 : le détail est au journal du serveur', substr_count((string) file_get_contents($jrn), 'SQLSTATE[HY000]') === 2);
@unlink($jrn);
$srcTout = $srcEq . file_get_contents(__DIR__ . '/../src/equipe_absences.php') . file_get_contents(__DIR__ . '/../src/equipe_fiche.php') . file_get_contents(__DIR__ . '/../src/planning_sync.php');
preg_match_all('/^.*getMessage\(\).*$/m', $srcTout, $mm);
verifie('B14 : un message d’exception ne va qu’au journal (error_log), jamais dans une réponse', $mm[0] !== [] && !array_filter($mm[0], static fn ($l) => !str_contains($l, 'error_log(')), json_encode($mm[0]));

echo "L'audit complet, part 2 : la fiche (B8, A4)\n";
$act = eqfFiche($employes[0]);
verifie('B8 : un nom vide : refusé', eqfCorpsPatch(['nomFamille' => '  '], $act, [])[1] === 'le nom ne peut pas être vide');
verifie('B8 : un nom affiché vide : refusé', eqfCorpsPatch(['affiche' => ''], $act, [])[1] === 'le nom affiché ne peut pas être vide');
verifie('B8 : le prénom vide reste refusé ; un nom de 61 caractères aussi', eqfCorpsPatch(['prenom' => ' '], $act, [])[1] === 'le prénom ne peut pas être vide' && eqfCorpsPatch(['nomFamille' => str_repeat('a', 61)], $act, [])[1] !== null);
$MAG['jeton'] = null; PanelApi::$reponses = ['/shops/1/employees?include=positions' => $employes];
$N = ep_equipe_personne_niveaux(1, 10);
verifie('A4 : sans le compte du magasin, les niveaux le disent (`sansMagasin`) : l’écran propose de le connecter', ($N['sansMagasin'] ?? null) === true && str_contains($N['error'] ?? '', 'sans le compte du magasin') && http_response_code() === 502, json_encode($N));
$MAG['jeton'] = 'j';
$N = ep_equipe_personne_niveaux(1, 10);
verifie('A4 : avec le compte, un silence de TF Buddy reste un silence', ($N['sansMagasin'] ?? null) === false && !str_contains($N['error'] ?? '', 'sans le compte'), json_encode($N));
$MAG['jeton'] = null;

echo "L'audit complet, part 2 : l'écran (lecture du code de equipe.js et equipe.css)\n";
$js = (string) file_get_contents(__DIR__ . '/../public/dashboard/equipe.js');
$css = (string) file_get_contents(__DIR__ . '/../public/dashboard/equipe.css');
verifie('B6 : le levier du budget au coût moyen des heures payées (les heures à 0 €/h n’y entrent plus)',
    str_contains($js, 'const heuresBudget = (P, ca, cAbs, cout, h, hP) => ca && hP > 0') && substr_count($js, 'heuresBudget(') >= 4 && str_contains($js, 'au coût moyen des heures payées'));
// Les chiffres de l'écran rejoués avec le code de equipe.js (05/12/2026, audit complet, part 2, B1 et B6), cas fictifs.
$okP = preg_match('/const ABS_GARANTI = \d+;\n\s*const absPart = [^\n]+;/', $js, $gp) === 1;
$okB = preg_match('/const heuresBudget = [^\n]+;/', $js, $gb) === 1;
$nodeE = trim((string) shell_exec('command -v node 2>/dev/null'));
verifie('B1 et B6 : absPart, heuresBudget et node trouvés', $okP && $okB && $nodeE !== '');
if ($okP && $okB && $nodeE !== '') {
    $fj = tempnam(sys_get_temp_dir(), 'eqpjs') . '.cjs';
    file_put_contents($fj, $gp[0] . "\n" . $gb[0] . "\n" . <<<'JS'
// Une semaine d'absence d'un·e ouvrier·ère, 8 h par jour à 15 €/h, comptée depuis `debut`.
const semaine = (debut, du) => { let s = 0; for (let i = 0; i < 7; i++) { s += absPart('ouvrier', 'maladie', (Date.parse(du) - Date.parse(debut)) / 864e5 + 1 + i) * 8 * 15; } return Math.round(s * 100) / 100; };
const P = { budget: { cible: 17 } }, r1 = x => x == null ? null : Math.round(x * 10) / 10;
console.log(JSON.stringify({
  prolongation: semaine('2026-12-07', '2026-12-14'), recompte: semaine('2026-12-14', '2026-12-14'),
  mutuelle: semaine('2026-11-01', '2026-12-01'),
  // 10 000 € de CA, 120 h dont 40 h à 0 €/h, 1 200 € : le budget à 17 % (1 700 €).
  budget: r1(heuresBudget(P, 10000, 0, 1200, 120, 80)), ancien: r1(17 / 100 * 10000 / (1200 / 120)),
  // 1 500 € dont 300 € d'absences payées, 100 h travaillées dont 20 h à 0 €/h.
  avecAbs: r1(heuresBudget(P, 10000, 300, 1500, 100, 80)), sansPayees: heuresBudget(P, 10000, 0, 0, 40, 0),
}));
JS);
    $oj = json_decode((string) shell_exec(escapeshellarg($nodeE) . ' ' . escapeshellarg($fj) . ' 2>&1'), true);
    @unlink($fj);
    verifie('B1 : la prolongation du 14 au 20 d’une maladie du 7 (ouvrier·ère, 8 h à 15 €/h) : 721,39 € (85,88 %), plus 840 € (recomptée à 100 %)',
        ($oj['prolongation'] ?? null) === 721.39 && ($oj['recompte'] ?? null) === 840, json_encode($oj));
    verifie('B1 : prolongée au 31e jour (du 1er novembre au 1er décembre) : 0 €, la mutuelle', ($oj['mutuelle'] ?? null) === 0);
    verifie('B6 : 40 h à 0 €/h n’abaissent plus le coût moyen : 153,3 h de budget au lieu de 170 h', ($oj['budget'] ?? null) === 153.3 && ($oj['ancien'] ?? null) === 170);
    verifie('B6 : les absences payées sortent du coût des heures travaillées : 113,3 h ; sans heure payée, pas de levier', ($oj['avecAbs'] ?? null) === 113.3 && array_key_exists('sansPayees', (array) $oj) && $oj['sansPayees'] === null, json_encode($oj));
}
verifie('B2 : l’assistant compte les absents payés (leurs services gardent leur coût) et pose leur absence',
    str_contains($js, 'function asPlanningAbs(A, P)') && substr_count($js, 'asPlanningAbs(') >= 4 && str_contains($js, "'/dashboard/equipe/absence'") && str_contains($js, 'const asPayes = '));
preg_match('/on\(\'\[data-eqp-as-motif\]\', \'change\'[^\n]*\n[^\n]*/', $js, $hm);
verifie('A6 : le motif d’un absent : choisi dans l’assistant, le pied se met à jour sans tout redessiner', ($hm[0] ?? '') !== '' && !str_contains($hm[0], 'rendre(') && str_contains($js, 'data-eqp-as-motif="${e.id}"'));
verifie('B1 : la fenêtre d’absence compte le salaire garanti depuis le début de l’incapacité (`suites`)', substr_count($js, 'absJr(A') >= 3 && str_contains($js, 'A.P.suites[A.emp]'));
verifie('B3 : « Heures et coût » compte les absences payées (heures pondérées par la part du magasin)', str_contains($js, 'cout: hEq * (e.taux || 0)') && str_contains($js, 'w.hEq * p.taux') && str_contains($js, 'd’absence payée'));
verifie('B5 : l’écran ne propose que les services à venir et dit ceux qui restent', str_contains($js, 'const svAVenir = ') && str_contains($js, 'r.passes'));
preg_match('/function departMatrice\(\) \{(.*?)\n  \}/s', $js, $dm);
verifie('B7 : « Revenir à la matrice de départ » ne fait que remplir la fenêtre (rien n’est envoyé)', ($dm[1] ?? '') !== '' && str_contains($dm[1], 'st.M.matriceDepart') && !preg_match('/envoyer|lire\(/', $dm[1]));
verifie('B9 : « pas de CA prévu cette semaine » ou « la semaine n’est pas lue ici »', str_contains($js, 'pas de CA prévu cette semaine') && str_contains($js, 'la semaine n’est pas lue ici'));
verifie('B12 : le statut gardé se dit dans la fiche', str_contains($js, 'Statut gardé au cockpit'));
verifie('B13 et D6 : une absence saisie ne se ferme pas sans question ; Échap ferme la fenêtre du dessus', str_contains($js, 'const absSig = ') && str_contains($js, "e.key !== 'Escape'"));
verifie('B17 et D3 : « d’Emma » ; plus de boîte native (window.confirm) : la question du design system', str_contains($js, 'const deNom = ') && substr_count($js, 'deNom(') >= 10
    && !preg_match('/(?<![\w.])confirm\(|window\.confirm\(/', $js) && substr_count($js, 'confirmer(') >= 7);
verifie('A2 : le filtre du secteur filtre aussi les lignes', str_contains($js, 'R.employes.filter(e => visible(e) && duSecteur(e))'));
verifie('A4 : la fiche lit `sansMagasin` et propose de connecter le compte', str_contains($js, 'e.j.sansMagasin'));
verifie('D4 : pas de badge (tag-warn) ; « à compléter », « (test) », « à remplacer » en couleur de texte', !str_contains($js, 'tag-warn') && str_contains($js, 'eqp-kpi-ko') && str_contains($js, '<span class="eqp-essai">(test)</span>')
    && str_contains($css, '.eqp-kpi-ko{color:') && str_contains($css, '.eqp-sv .eqp-abs-ar{display:block;margin-top:4px;font-size:10.5px;color:var(--stop)}'));
verifie('D5 : « Fiche complète », « Assistant de la semaine », « Lancer l’assistant » ne sont plus des boutons primaires',
    str_contains($js, 'class="btn btn--sm" data-eqp-fiche="${e.id}">Fiche complète') && substr_count($js, 'class="btn btn--sm" data-eqp-assistant="1"') === 2);
verifie('D1 et D2 : les paliers et la bulle sur fond teinté, plus d’aplat plein sous du blanc', str_contains($css, '.eqp-m-rouge{background:var(--stop-soft);color:var(--stop)}') && str_contains($css, '.eqp-fo-bul.rouge{background:var(--stop-soft);color:var(--stop)}') && !str_contains($css, 'background:var(--stop);color:#fff'));
verifie('D7 : le poids 700 reste aux KPI (plus dans le tableau de l’assistant)', !preg_match('/\.eqp-as-t[^{]*\{[^}]*font-weight:700/', $css));
verifie('B16 : le téléphone (480 px) : l’assistant et la fenêtre d’absence tiennent', str_contains($css, '@media (max-width:480px){') && str_contains($css, '.eqp-as-t{grid-column:1/-1;grid-template-columns:96px repeat(7,54px) 70px;overflow-x:auto}'));

echo "Plusieurs lignes dans la fenêtre d'un service : l'horaire coupé (09/12/2026, les règles d'equipe.js rejouées)\n";
// La durée jugée au total du jour, l'espace d'une ligne entre ses voisines, et l'ordre des écritures (cas fictifs).
$okL = preg_match('/const horsLignes = [^\n]+;/', $js, $l1) === 1 && preg_match('/const lignesChev = [^\n]+;/', $js, $l2) === 1
    && preg_match('/const lignesBornes = [^\n]+;/', $js, $l3) === 1 && preg_match('/const edOps = [^\n]+;/', $js, $l4) === 1
    && preg_match('/const MAX_LIGNES = (\d+);/', $js, $l5) === 1;
verifie('horsLignes, lignesChev, lignesBornes, edOps, MAX_LIGNES et node trouvés', $okL && $nodeE !== '');
if ($okL && $nodeE !== '') {
    $fj = tempnam(sys_get_temp_dir(), 'eqpjs') . '.cjs';
    file_put_contents($fj, implode("\n", [$l1[0], $l2[0], $l3[0], $l4[0]]) . "\n" . <<<'JS'
const h = (x, m) => x * 60 + (m || 0), L = (...a) => a.map(([de, f, id]) => ({ id: id || 0, de, a: f }));
// Le panel refuse un service qui en recoupe un autre de la personne : on rejoue les écritures comme lui.
const rejoue = (sv, ops) => { const P = new Map(sv.map(s => [s.id, [s.de, s.a]])); let n = 900;
  for (const o of ops) { if (o.m === 'DELETE') { P.delete(o.id); continue; }
    if ([...P].some(([id, [d, f]]) => id !== o.id && o.de < f && o.a > d)) { return 'refus ' + o.m + ' ' + o.de; }
    P.set(o.m === 'POST' ? ++n : o.id, [o.de, o.a]); }
  return [...P.values()].sort((x, y) => x[0] - y[0]).map(x => x.join('-')).join(' ') };
const sv = [{ id: 1, de: h(7), a: h(11) }, { id: 2, de: h(15), a: h(18, 30) }];
const cas = {
  // 4 h à 8 h : une ligne seule est jugée seule ; deux lignes, sur le total.
  seule3h: horsLignes(L([h(7), h(10)]), 4, 8), coupe75: horsLignes(L([h(7), h(11)], [h(15), h(18, 30)]), 4, 8),
  coupe3h: horsLignes(L([h(7), h(9)], [h(15), h(16)]), 4, 8), coupe9h: horsLignes(L([h(7), h(12)], [h(14), h(18)]), 4, 8), rien: horsLignes([], 4, 8),
  chev: !!lignesChev(L([h(7), h(11)], [h(10), h(12)])), touche: !!lignesChev(L([h(7), h(11)], [h(11), h(12)])),
  // Un quart d'heure reste entre deux lignes ; un point entre deux lignes : l'espace libre.
  bornes: (() => { const X = L([h(7), h(11)], [h(15), h(18)]); return [lignesBornes(X, X[0], null, h(4), h(20)), lignesBornes(X, X[1], null, h(4), h(20)), lignesBornes(X, null, h(13), h(4), h(20)), lignesBornes(X, null, h(5), h(4), h(20))]; })(),
  // Une ligne déjà collée à sa voisine au planning garde sa place.
  collee: (() => { const X = L([h(7), h(11)], [h(11), h(15)]); return lignesBornes(X, X[0], null, h(4), h(20)); })(),
  // La seconde s'éloigne, la première s'allonge sur son ancienne place : la seconde d'abord.
  ordre1: (o => [o.map(x => x.m + x.id).join(' '), rejoue(sv, o)])(edOps(L([h(7), h(15, 30), 1], [h(16), h(19, 30), 2]), [], sv)),
  // Les deux glissent vers le matin : la première d'abord.
  ordre2: (o => [o.map(x => x.m + x.id).join(' '), rejoue(sv, o)])(edOps(L([h(5), h(9), 1], [h(9, 15), h(12), 2]), [], sv)),
  // Un service retiré, un bloc ajouté à sa place, l'autre inchangé : le retrait, puis l'ajout ; rien pour l'inchangé.
  retire: (o => [o.map(x => x.m + (x.id || '')).join(' '), rejoue(sv, o)])(edOps(L([h(7), h(11), 1], [h(14), h(17)]), [2], sv)),
  // Deux blocs neufs : dans l'ordre des heures.
  neufs: edOps(L([h(15), h(18)], [h(7), h(11)]), [], []).map(x => x.m + ' ' + x.de).join(' '),
  inchange: edOps(L([h(7), h(11), 1], [h(15), h(18, 30), 2]), [], sv).length,
};
console.log(JSON.stringify(cas));
JS);
    $oj = json_decode((string) shell_exec(escapeshellarg($nodeE) . ' ' . escapeshellarg($fj) . ' 2>&1'), true);
    @unlink($fj);
    verifie('une ligne seule de 3 h est « courte » ; 4 h + 3,5 h : le total (7,5 h) est dans la fourchette, la partie de 3,5 h n’est pas « trop courte »',
        ($oj['seule3h'] ?? null) === 'court' && ($oj['coupe75'] ?? null) === '', json_encode($oj));
    verifie('deux lignes : 3 h au total « court », 9 h au total « long » ; sans ligne, rien', ($oj['coupe3h'] ?? null) === 'court' && ($oj['coupe9h'] ?? null) === 'long' && ($oj['rien'] ?? null) === '');
    verifie('deux lignes qui se recoupent sont vues ; deux lignes qui se touchent ne se recoupent pas', ($oj['chev'] ?? null) === true && ($oj['touche'] ?? null) === false);
    verifie('une ligne reste entre ses voisines, un quart d’heure avant ; un point entre deux lignes : l’espace libre',
        ($oj['bornes'] ?? null) === [[240, 885], [675, 1200], [675, 885], [240, 405]], json_encode($oj['bornes'] ?? null));
    verifie('une ligne collée à sa voisine au planning garde sa place', ($oj['collee'] ?? null) === [240, 660], json_encode($oj['collee'] ?? null));
    verifie('l’ordre des écritures : celui qui s’éloigne avant celui qui prend sa place (le panel accepte tout)',
        ($oj['ordre1'] ?? null) === ['PATCH2 PATCH1', '420-930 960-1170'] && ($oj['ordre2'] ?? null) === ['PATCH1 PATCH2', '300-540 555-720'], json_encode([$oj['ordre1'] ?? null, $oj['ordre2'] ?? null]));
    verifie('un retrait, puis l’ajout ; rien pour le service inchangé ; deux blocs neufs dans l’ordre des heures',
        ($oj['retire'] ?? null) === ['DELETE2 POST', '420-660 840-1020'] && ($oj['neufs'] ?? null) === 'POST 420 POST 900' && ($oj['inchange'] ?? null) === 0, json_encode($oj));
}
verifie('trois lignes au plus par jour', ($l5[1] ?? '') === '3' && str_contains($js, 'if (L.length >= MAX_LIGNES) { ed.err = MAX_LIGNES_DIT; rendre(); return; }'));
verifie('la fenêtre porte toutes les lignes de la personne ; le calcul du jour les compte (servicesDe)', str_contains($js, 'edit.date === J.date && edit.lignes') && str_contains($js, 'const lignesDe = (J, emp) =>') && str_contains($js, 'function traceLignes(P, lignes, H0, H1)'));
verifie('la couleur de la fenêtre juge le total du jour (horsEd) ; l’assistant garde sa règle', substr_count($js, 'horsEd(P, ') >= 3 && str_contains($js, 'return h && !(p.coupe && h === \'court\')'));
verifie('la route d’un service ne change pas : les écritures partent l’une après l’autre, un refus arrête la suite et se dit', str_contains($js, 'function ecrireShifts(ops, msg, suite)')
    && str_contains($js, "envoyerMagasin(ops[fait].m, '/dashboard/equipe/service', ops[fait].corps)") && str_contains($js, 'enregistrée${fait > 1 ? \'s\' : \'\'} ; pas '));
verifie('« retirer » sous chaque ligne, la coupure entre deux : du texte, pas de badge', str_contains($js, 'data-eqp-ligne-retirer="${i}"') && str_contains($css, '.eqp-fo-ret{') && str_contains($css, '.eqp-fo-coup{') && str_contains($css, '.eqp-fo-trace.pl{height:74px}'));

echo "\n" . $ok . ' ok, ' . $ko . " KO\n";
exit($ko > 0 ? 1 : 0);

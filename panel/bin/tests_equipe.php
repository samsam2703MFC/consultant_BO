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
    public static function rows(string $sql, array $a = []): array
    {
        if (str_contains($sql, 'FROM panel_equipe_absence WHERE jour = ? AND payee = 1')) { return self::$absJour; }
        return str_contains($sql, 'panel_equipe_roulement') ? self::$roul : [];
    }
    public static function row(string $sql, array $a = []): ?array
    {
        if (str_contains($sql, 'panel_equipe_matrice')) { return self::$matrice !== null ? ['matrice' => self::$matrice] : null; }
        if (str_contains($sql, 'panel_equipe_options')) { return self::$options !== null ? ['options' => self::$options] : null; }
        return self::$rows[($a[0] ?? '') . ':' . ($a[1] ?? '') . '-' . ($a[2] ?? '')] ?? null;
    }
    public static function exec(string $sql, array $a = []): void { self::$exec[] = [$sql, $a]; }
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
verifie('sans réglage, toutes éteintes', eqpOptions(1) === ['assistant' => false, 'taches' => false, 'matrice' => false, 'recopie' => false, 'coupes' => false], json_encode(eqpOptions(1)));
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
verifie('allumer deux options : gardé, les autres restent éteintes', ($r['options'] ?? null) === ['assistant' => true, 'taches' => true, 'matrice' => false, 'recopie' => false, 'coupes' => false] && count($up) === 1 && json_decode($up[0][1][1], true)['taches'] === true, json_encode([$r, Db::$exec]));
$CORPS = ['shop' => 1, 'options' => ['inconnue' => true]];
verifie('une option inconnue : refusée', isset(wr_equipe_options()['error']));
$CORPS = ['shop' => 1, 'options' => ['taches' => 'oui']];
verifie('une valeur qui n’est pas vrai ou faux : refusée', isset(wr_equipe_options()['error']));
$_GET = ['shop' => '1'];
verifie('la liste des options pour l’écran : cinq, avec leur nom ; les horaires coupés en dernier', count(ep_equipe_options()['liste'] ?? []) === 5 && ep_equipe_options()['liste'][0]['nom'] === 'Assistant de la semaine' && ep_equipe_options()['liste'][4]['nom'] === 'Horaires coupés');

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

echo "\n" . $ok . ' ok, ' . $ko . " KO\n";
exit($ko > 0 ? 1 : 0);

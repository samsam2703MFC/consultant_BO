#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des écritures, sans en-têtes déjà partis

/**
 * Tests de Livraison (panel/src/livraison.php, 03/12/2026) — sans base, sans réseau.
 *
 *   php panel/bin/tests_livraison.php
 *
 * Les jours d'une tournée, les quatre pages assemblées depuis `delivery-routes?date=` et `delivery-hub` (champs du panel
 * TF Buddy), un site qui change de tournée (`wizard`, `move_from_route_id`), les horaires à garder, enregistrer, effacer,
 * « Modifier » posé sur la tournée de TF Buddy, l'itinéraire, le site d'une commande, les tournées vues par la page
 * Commandes ; puis les écritures, avec un TF Buddy en doublure (ce qui est envoyé, et à quel chemin).
 */

// --- doublures -----------------------------------------------------------------------
final class Db
{
    public static function rows(string $sql, array $a = []): array { return []; }
    public static function row(string $sql, array $a = []): ?array { return null; }
    public static function exec(string $sql, array $a = []): int { return 1; }
}
/** TF Buddy (le compte consultant) : des réponses toutes faites, par « méthode chemin » ; les corps envoyés, dans l'ordre. */
final class PanelApi
{
    public static ?string $jetonImpose = null;
    public static array $rep = [];
    public static array $envois = [];
    /** Les écritures parties avec un compte du cockpit (le consultant) : une écriture du magasin n'en fait jamais. */
    public static array $cockpit = [];
    public static function config(): array { return ['base' => 'https://tfb.test/api/v1']; }
    public static function configured(): bool { return true; }
    public static function sondeGet(string $p, int $t = 12): array { $r = self::$rep['GET ' . $p] ?? [404, ['description' => 'ORDER_NOT_FOUND']]; return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null]; }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array
    {
        self::$envois[] = [$m . ' ' . $p, $b];
        self::$cockpit[] = $m . ' ' . $p;
        $r = self::$rep[$m . ' ' . $p] ?? [200, ['ok' => true]];
        return ['code' => $r[0], 'data' => $r[1], 'erreur' => null];
    }
}
$GLOBALS['corpsTest'] = [];
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return $GLOBALS['corpsTest']; }
function journalAdd(string $a, string $k, ?string $p, string $m): void {}
// Le compte TF Buddy du magasin (tfb_magasin.php) : absent par défaut ; posé, son jeton dit son magasin, et il répond comme
// la doublure du consultant (mêmes réponses ; ses envois vont dans la même liste, sans passer par `cockpit`).
$GLOBALS['jetonTest'] = null; $GLOBALS['shopJeton'] = 3;
function tfbmJeton(): ?string { return $GLOBALS['jetonTest']; }
function tfbmCharge(string $j): ?array { return ['sub' => 57, 'id_shop' => $GLOBALS['shopJeton']]; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array
{
    if ($GLOBALS['jetonTest'] === null) { return null; }
    if ($m !== 'GET') { PanelApi::$envois[] = [$m . ' ' . $p, $b]; }
    $r = PanelApi::$rep[$m . ' ' . $p] ?? ($m === 'GET' ? [404, ['description' => 'ORDER_NOT_FOUND']] : [200, ['ok' => true]]);
    return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null, 'compte' => 'magasin'];
}

require __DIR__ . '/../src/clients_panel.php';
require __DIR__ . '/../src/livraison.php';
require __DIR__ . '/../src/boutique_tfb.php';   // btqBonMagasin : le compte du magasin, et le bon (écritures nouvelles du 04/12/2026)
require __DIR__ . '/../src/commandes_tournees.php';   // wr_commandes_affecter : placer une commande depuis Commandes passe par livAffecter

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

/* Un magasin 3 comme le rend TF Buddy (champs du panel), un jeudi. */
const JOUR = '2026-12-03';   // un jeudi
function ov(): array
{
    return ['date' => JOUR, 'depot_address' => 'Chaussée de Bruxelles 120, 6041 Gosselies',
        'routes' => [
            ['id' => 1, 'version' => 3, 'id_shop' => 3, 'name' => 'Midi', 'color' => '#2F6690', 'vehicle' => 'Camionnette 1', 'driver' => 'Kevin', 'start_time' => '11:15:00', 'weekdays' => [1, 2, 3, 4, 5],
                'active' => 1, 'site_ids' => [5, 6], 'return_to_depot' => 1, 'postcodes' => '6000, 6041', 'max_orders' => 40, 'max_offices' => 12, 'base_cost' => '5.00', 'cost_per_km' => '0.50'],
            ['id' => 2, 'version' => 7, 'id_shop' => 3, 'name' => 'Matin', 'color' => 'rouge', 'start_time' => '08:30', 'weekdays' => '1,2,4', 'active' => 1, 'site_ids' => [9]],
            ['id' => 3, 'version' => 1, 'id_shop' => 3, 'name' => 'Vendredi', 'start_time' => '11:00', 'weekdays' => '5', 'active' => 0, 'site_ids' => []],
            ['id' => 8, 'version' => 1, 'id_shop' => 4, 'name' => 'Autre magasin', 'start_time' => '10:00', 'weekdays' => [4], 'active' => 1, 'site_ids' => [5]],
        ],
        'sites' => [
            ['id' => 5, 'version' => 2, 'id_shop' => 3, 'name' => 'Lunchroom', 'address' => 'bd Tirou 45', 'postal_code' => '6000', 'city' => 'Charleroi', 'access_minutes' => 5, 'office_id' => 40],
            ['id' => 6, 'version' => 2, 'id_shop' => 3, 'name' => 'Zoning, salle 2', 'address' => 'rue de la Station 14', 'postal_code' => '6040', 'city' => 'Jumet', 'access_minutes' => '5', 'latitude' => 50.44, 'longitude' => 4.43],
            ['id' => 9, 'version' => 4, 'id_shop' => 3, 'name' => 'Techni-Sol', 'address' => 'rue de l’Industrie 22', 'access_minutes' => null, 'id_client' => 803],
            ['id' => 10, 'version' => 1, 'id_shop' => 3, 'name' => 'Atelier numérique', 'address' => 'rue de Marcinelle 30', 'postal_code' => '6000', 'city' => 'Charleroi'],
        ],
        'assignments' => [
            ['id' => 501, 'id_shop' => 3, 'id_order' => 7001, 'route_id' => 1, 'site_id' => 5, 'pick_up_datetime' => JOUR . ' 12:00:00'],
            ['id' => 502, 'id_shop' => 3, 'id_order' => 7002, 'route_id' => 1, 'site_id' => 6, 'pick_up_datetime' => JOUR . ' 12:00:00', 'stale' => true],
            ['id' => 503, 'id_shop' => 4, 'id_order' => 7999, 'route_id' => 8, 'site_id' => 5],
        ],
        'orders' => [
            ['id' => 7003, 'id_client' => 1001, 'client_name' => 'Marie Dupont', 'pick_up_datetime' => JOUR . ' 12:00:00', 'office_id' => 40, 'eligible_site_ids' => [5],
                'office_candidates' => [['id' => 40, 'name' => 'Lunchroom', 'site_ids' => [5]]]],
            ['id_order' => 7004, 'id_client' => 1004, 'company_name' => 'Horizon', 'client_first_name' => 'Thomas', 'client_surname' => 'Peeters', 'eligible_site_ids' => [6, 9]],
        ],
        'offices' => [['id' => 40, 'id_shop' => 3, 'name' => 'Lunchroom HA', 'id_company_client' => 800], ['id' => 43, 'id_shop' => 3, 'name' => 'Techni-Sol · atelier', 'id_company_client' => 803, 'delivery_site_id' => 9, 'office_site_id' => 91]],
        'clients' => [['id' => 800, 'company_name' => 'Hainaut Assurances'], ['id' => 803, 'company_name' => 'Techni-Sol SRL']],
    ];
}
function hub(): array
{
    return ['schedules' => [
            ['id' => 101, 'version' => 1, 'id_shop' => 3, 'route_id' => 1, 'weekday' => 4, 'start_time' => '12:00:00', 'end_time' => '13:30:00', 'cutoff_time' => '16:00:00', 'cutoff_days_before' => 1, 'capacity' => 30],
            ['id' => 102, 'version' => 2, 'id_shop' => 3, 'route_id' => 1, 'weekday' => 1, 'start_time' => '12:00', 'end_time' => '13:30', 'cutoff_time' => '16:00', 'cutoff_days_before' => 1, 'capacity' => null],
            ['id' => 103, 'version' => 1, 'id_shop' => 3, 'route_id' => 1, 'weekday' => 9, 'start_time' => '12:00', 'end_time' => '13:00'],
            ['id' => 111, 'version' => 1, 'id_shop' => 3, 'route_id' => 2, 'weekday' => 4, 'start_time' => '09:00', 'end_time' => '10:00', 'cutoff_time' => '16:00', 'cutoff_days_before' => 1, 'capacity' => 20],
        ],
        'closures' => [
            ['id' => 120, 'version' => 1, 'id_shop' => 3, 'route_id' => 2, 'date' => JOUR, 'kind' => 'driver', 'reason' => ''],
            ['id' => 121, 'version' => 1, 'id_shop' => 3, 'route_id' => null, 'date' => '2026-12-25', 'kind' => 'holiday', 'reason' => 'Noël'],
            ['id' => 122, 'version' => 1, 'id_shop' => 3, 'route_id' => null, 'date' => '2026-12-24', 'kind' => 'surprise', 'reason' => ''],
        ],
        'offices' => [
            ['id' => 40, 'id_shop' => 3, 'name' => 'Lunchroom Hainaut Assurances', 'id_company_client' => 800, 'status' => 'active', 'primary_city' => 'Charleroi', 'primary_postal_code' => '6000'],
            ['id' => 41, 'id_shop' => 3, 'name' => 'Horizon · Jumet', 'company_name' => 'Centre Horizon', 'status' => 'active', 'city' => 'Jumet'],
            ['id' => 45, 'id_shop' => 3, 'name' => 'Bureau Lambot', 'status' => 'pending'],
        ],
        'office_sites' => [
            ['id' => 70, 'id_shop' => 3, 'office_id' => 40, 'delivery_site_id' => 5, 'active' => 1],
            ['id' => 71, 'id_shop' => 3, 'office_id' => 41, 'delivery_site_id' => 6, 'active' => 1],
            ['id' => 72, 'id_shop' => 3, 'office_id' => 41, 'delivery_site_id' => 10, 'active' => 0],
        ],
        'members' => [
            ['client_id' => 1001, 'name' => 'Marie', 'surname' => 'Dupont', 'email' => 'marie@ha.be', 'memberships' => [['office_id' => 40, 'department_id' => 1]], 'office_delivery' => 1, 'is_b2b' => 1, 'orders_count' => 15, 'orders_total' => '171.004'],
            ['client_id' => 1004, 'name' => 'Thomas', 'surname' => 'Peeters', 'office_ids' => [41, 40], 'blocked' => 1],
            ['id' => 0, 'name' => 'Sans numéro'],
        ],
        'clients' => [['id' => 1001, 'name' => 'Marie', 'surname' => 'Dupont', 'email' => 'marie@ha.be'], ['id' => 800, 'company_name' => 'Hainaut Assurances'], ['id' => 0, 'name' => 'X']],
        'departments' => [['id' => 1, 'id_shop' => 3, 'name' => 'Direction', 'office_id' => 40]],
    ];
}

echo "Les jours d'une tournée\n";
verifie('une liste, triée, sans doublon ni jour hors semaine', livJours([5, 1, '2', 1, 9, 0]) === [1, 2, 5]);
verifie('« 1,2,4 », « 135 », « 1 3 »', livJours('1,2,4') === [1, 2, 4] && livJours('135') === [1, 3, 5] && livJours('1 3') === [1, 3]);
verifie('rien : aucun jour', livJours(null) === [] && livJours('') === [] && livJours('8,9') === []);
verifie('une date : jour réel seulement', livDate('2026-12-03') === '2026-12-03' && livDate('2026-02-30') === null && livDate('03/12/2026') === null);

echo "Les quatre pages, assemblées\n";
$A = livAssembler(ov(), hub(), 3, JOUR);
$T = []; foreach ($A['tournees'] as $t) { $T[$t['id']] = $t; }
verifie('les tournées du magasin seulement (pas celle du magasin 4)', array_keys($T) == [2, 1, 3] || count($T) === 3 && !isset($T[8]), json_encode(array_column($A['tournees'], 'id')));
verifie('triées : les actives d’abord, par heure de départ', array_column($A['tournees'], 'id') === [2, 1, 3], json_encode(array_column($A['tournees'], 'id')));
verifie('une tournée : nom, couleur en minuscules, départ, jours, véhicule, livreur, limites, coûts', $T[1]['nom'] === 'Midi' && $T[1]['couleur'] === '#2f6690' && $T[1]['depart'] === '11:15'
    && $T[1]['jours'] === [1, 2, 3, 4, 5] && $T[1]['vehicule'] === 'Camionnette 1' && $T[1]['livreur'] === 'Kevin' && $T[1]['maxCommandes'] === 40 && $T[1]['coutKm'] === 0.5 && $T[1]['sites'] === [5, 6], json_encode($T[1]));
verifie('une couleur illisible : la couleur de la marque', $T[2]['couleur'] === '#8d1d2c');
verifie('ses horaires, sans le jour 9', array_column($T[1]['horaires'], 'jour') === [1, 4], json_encode($T[1]['horaires']));
verifie('jeudi : la tournée du midi roule, 2 commandes, son maximum du jour (30, pas 40)', $T[1]['roule'] && $T[1]['commandes'] === 2 && $T[1]['max'] === 30, json_encode([$T[1]['roule'], $T[1]['commandes'], $T[1]['max']]));
verifie('jeudi : la tournée du matin est fermée (livreur absent), elle ne roule pas', $T[2]['ferme'] && !$T[2]['roule']);
verifie('une tournée inactive ne roule pas', !$T[3]['actif'] && !$T[3]['roule'] && $T[3]['max'] === null);
$S = []; foreach ($A['sites'] as $s) { $S[$s['id']] = $s; }
verifie('un site : ses bureaux, de la ligne et des liens actifs (pas du lien inactif)', $S[5]['bureaux'] === [40] && $S[6]['bureaux'] === [41] && $S[10]['bureaux'] === [], json_encode([$S[5]['bureaux'], $S[6]['bureaux'], $S[10]['bureaux']]));
verifie('un site : adresse, code postal, temps sur place, coordonnées', $S[6]['adresse'] === 'rue de la Station 14' && $S[6]['cp'] === '6040' && $S[6]['acces'] === 5 && $S[6]['lat'] === 50.44 && $S[9]['acces'] === null);
$B = []; foreach ($A['bureaux'] as $b) { $B[$b['id']] = $b; }
verifie('les bureaux : ceux du hub et ceux des tournées, triés par nom', array_column($A['bureaux'], 'id') === [45, 41, 40, 43], json_encode(array_column($A['bureaux'], 'nom')));
verifie('un bureau : sa société (des clients des tournées, sinon du hub), son statut, sa ville', $B[40]['societe'] === 'Hainaut Assurances' && $B[41]['societe'] === 'Centre Horizon'
    && $B[45]['statut'] === 'pending' && $B[40]['ville'] === 'Charleroi' && $B[41]['ville'] === 'Jumet', json_encode([$B[40]['societe'], $B[41]['societe']]));
verifie('un bureau : son site et son lien actifs', $B[40]['site'] === 5 && $B[40]['lien'] === 70 && $B[41]['site'] === 6 && $B[45]['site'] === null, json_encode($B[41]['liens']));
verifie('un bureau connu des seules tournées : son site vient de la tournée', $B[43]['site'] === 9 && $B[43]['lien'] === 91);
verifie('le nombre de personnes d’un bureau', $B[40]['personnes'] === 2 && $B[41]['personnes'] === 1 && $B[45]['personnes'] === 0);
$M = []; foreach ($A['membres'] as $m) { $M[$m['id']] = $m; }
verifie('les personnes : sans celle qui n’a pas de numéro', array_keys($M) === [1001, 1004]);
verifie('une personne : ses bureaux (memberships ou office_ids), livrée, bloquée, B2B, commandes', $M[1001]['bureaux'] === [['bureau' => 40, 'dep' => 1]] && $M[1004]['bureaux'] === [['bureau' => 41, 'dep' => null], ['bureau' => 40, 'dep' => null]]
    && $M[1001]['livre'] && !$M[1004]['livre'] && $M[1004]['bloque'] && $M[1001]['b2b'] && $M[1001]['commandes'] === 15 && $M[1001]['total'] === 171.0, json_encode($M[1004]));
verifie('les fermetures, par date ; un type inconnu devient « other »', array_column($A['fermetures'], 'date') === [JOUR, '2026-12-24', '2026-12-25'] && $A['fermetures'][1]['type'] === 'other' && $A['fermetures'][2]['tournee'] === null);
verifie('les affectations du magasin (une périmée le dit)', count($A['affectations']) === 2 && $A['affectations'][1]['perime'] === true && $A['affectations'][0]['site'] === 5);
verifie('les commandes à livrer : le nom du client, ou la société, le prénom et le nom', $A['commandes'][0]['client'] === 'Marie Dupont' && $A['commandes'][1]['client'] === 'Horizon Thomas Peeters' && $A['commandes'][1]['id'] === 7004);
verifie('une commande : son bureau, ses sites possibles, ses bureaux candidats', $A['commandes'][0]['bureau'] === 40 && $A['commandes'][0]['sites'] === [5] && $A['commandes'][0]['candidats'][0]['sites'] === [5] && $A['commandes'][1]['bureau'] === null);
verifie('les clients à ajouter : nom ou société, sans numéro 0', array_column($A['clients'], 'nom') === ['Marie Dupont', 'Hainaut Assurances']);
verifie('le dépôt et les départements', $A['depot'] === 'Chaussée de Bruxelles 120, 6041 Gosselies' && $A['departements'] === [['id' => 1, 'nom' => 'Direction', 'bureau' => 40]]);
$A0 = livAssembler(ov(), null, 3, JOUR);
verifie('sans le hub : les tournées et les sites restent, sans horaires, fermetures ni personnes', count($A0['tournees']) === 3 && count($A0['sites']) === 4 && $A0['membres'] === [] && $A0['fermetures'] === []
    && array_column($A0['tournees'], 'horaires') === [[], [], []] && array_values(array_filter($A0['tournees'], static fn ($t) => $t['id'] === 2))[0]['roule'] === true);
$S0 = []; foreach ($A0['sites'] as $s) { $S0[$s['id']] = $s; }
verifie('sans le hub : un bureau que les tournées livrent est sur son site', $S0[9]['bureaux'] === [43] && $S0[5]['bureaux'] === [40], json_encode([$S0[9]['bureaux'], $S0[5]['bureaux']]));
verifie('sans le hub : les bureaux des tournées restent', array_column($A0['bureaux'], 'id') === [40, 43] || array_column($A0['bureaux'], 'id') === [43, 40], json_encode(array_column($A0['bureaux'], 'id')));

echo "Un site change de tournée\n";
$R = ov()['routes']; $SS = ov()['sites'];
[$p, $e] = livDeplacer($R, $SS, 9, 1);
verifie('vers la tournée du midi : ses arrêts gardés, le site en dernier', $e === null && count($p) === 1 && $p[0]['route']['id'] === 1 && array_column($p[0]['sites'], 'id') === [5, 6, 9], json_encode($p));
verifie('il quitte sa tournée dans le même geste (move_from_route_id et sa version)', $p[0]['sites'][2]['move_from_route_id'] === 2 && $p[0]['sites'][2]['move_from_route_version'] === 7 && $p[0]['depuis'] === 'Matin');
verifie('la tournée envoyée garde sa version, ses jours, sa couleur', $p[0]['route']['version'] === 3 && $p[0]['route']['weekdays'] === [1, 2, 3, 4, 5] && $p[0]['route']['color'] === '#2F6690' && $p[0]['route']['start_time'] === '11:15');
verifie('les arrêts envoyés : champs du panel (copySite)', $p[0]['sites'][0] === ['id' => 5, 'version' => 2, 'name' => 'Lunchroom', 'address' => 'bd Tirou 45', 'postal_code' => '6000', 'city' => 'Charleroi', 'place_id' => '',
    'access_minutes' => 5, 'latitude' => null, 'longitude' => null, 'id_client' => null, 'office_id' => 40], json_encode($p[0]['sites'][0]));
[$p, $e] = livDeplacer($R, $SS, 10, 2);
verifie('un site sans tournée : pas de move_from', $e === null && !isset($p[0]['sites'][1]['move_from_route_id']) && array_column($p[0]['sites'], 'id') === [9, 10]);
[$p, $e] = livDeplacer($R, $SS, 5, 0);
verifie('« aucune tournée » : chaque tournée du magasin qui l’a le perd (pas celle d’un autre magasin)', $e === null && count($p) === 2 && array_column($p[0]['sites'], 'id') === [6], json_encode(array_map(static fn ($x) => [$x['route']['id'], array_column($x['sites'], 'id')], $p)));
[$p, $e] = livDeplacer($R, $SS, 5, 1);
verifie('déjà dans la tournée : rien à envoyer', $e === null && $p === []);
verifie('un site ou une tournée qui n’existe plus : la page se relit', livDeplacer($R, $SS, 77, 1)[1] !== null && livDeplacer($R, $SS, 9, 77)[1] !== null);
$SS6 = array_values(array_filter($SS, static fn ($x) => $x['id'] !== 6));   // l'arrêt 6 de la tournée du midi ne se lit pas
verifie('un arrêt de la tournée qui ne se lit pas : rien n’est envoyé (wizard remplacerait tous ses arrêts)', livDeplacer($R, $SS6, 9, 1)[0] === null && livDeplacer($R, $SS6, 5, 0)[0] === null
    && str_contains((string) livDeplacer($R, $SS6, 9, 1)[1], '« Midi »'));

echo "Un nouveau site, dans sa tournée\n";
$neuf = ['name' => 'Lunchroom Biopark', 'address' => 'Rue Adrienne Bolland 8', 'postal_code' => '6041', 'city' => 'Gosselies', 'access_minutes' => 5, 'office_id' => 45];
[$p, $e] = livNouveauSite($R, $SS, 1, $neuf + ['id' => 99, 'version' => 2]);
verifie('la tournée garde ses arrêts dans l’ordre, le nouveau site en dernier', $e === null && array_column($p['sites'], 'id') === [5, 6] && count($p['sites']) === 3 && $p['rang'] === 3, json_encode($p));
verifie('le nouveau site part sans id ni version : TF Buddy le crée', $p['sites'][2] === $neuf, json_encode($p['sites'][2]));
verifie('la tournée envoyée garde sa version et ses réglages', $p['route']['id'] === 1 && $p['route']['version'] === 3 && $p['route']['weekdays'] === [1, 2, 3, 4, 5] && $p['nom'] === 'Midi');
[$p, $e] = livNouveauSite($R, $SS, 3, $neuf);
verifie('une tournée inactive : refusée (l’assistant ne la propose pas)', $p === null && str_contains($e, 'plus active'));
verifie('une tournée qui n’existe plus, ou un arrêt illisible : refusé', livNouveauSite($R, $SS, 77, $neuf)[0] === null && livNouveauSite($R, $SS6, 1, $neuf)[0] === null);

echo "Les horaires d'une tournée\n";
[$save, $del] = livHorairesPlan(hub()['schedules'], [
    ['weekday' => 1, 'start_time' => '12:00', 'end_time' => '13:00', 'cutoff_time' => '16:00', 'cutoff_days_before' => 1, 'capacity' => null],
    ['weekday' => 3, 'start_time' => '12:00', 'end_time' => '13:00', 'cutoff_time' => '16:00', 'cutoff_days_before' => 1, 'capacity' => 25],
], 1);
verifie('un jour qui a son horaire le garde (son numéro, sa version)', $save[0]['id'] === 102 && $save[0]['version'] === 2 && $save[0]['route_id'] === 1 && $save[0]['end_time'] === '13:00');
verifie('un jour nouveau : un horaire sans numéro', !isset($save[1]['id']) && $save[1]['weekday'] === 3 && $save[1]['capacity'] === 25);
verifie('un maximum vidé part à null (plus de maximum)', array_key_exists('capacity', $save[0]) && $save[0]['capacity'] === null);
verifie('les jours qui n’en ont plus s’effacent (ceux de cette tournée seulement)', array_column($del, 'id') === [101, 103] && $del[0]['version'] === 1, json_encode($del));

echo "« Modifier », posé sur la tournée de TF Buddy\n";
[$c, $e] = livTourneeModifiee(ov()['routes'][0], ['driver' => 'Nadia', 'weekdays' => [1, 4], 'postcodes' => '6000 6041, 6000 x', 'max_orders' => '', 'base_cost' => '', 'id' => 99, 'site_ids' => [1]]);
verifie('les champs changés, le reste gardé', $e === null && $c['driver'] === 'Nadia' && $c['weekdays'] === [1, 4] && $c['vehicle'] === 'Camionnette 1' && $c['start_time'] === '11:15', json_encode($c));
verifie('son numéro et sa version, jamais ceux envoyés ; pas d’arrêts', $c['id'] === 1 && $c['version'] === 3 && !isset($c['site_ids']));
verifie('les codes postaux nettoyés', $c['postcodes'] === '6000, 6041');
verifie('un champ vidé se vide dans TF Buddy', $c['max_orders'] === null && $c['base_cost'] === 0 && $c['short_name'] === '');
verifie('un nom vidé : refusé', livTourneeModifiee(ov()['routes'][0], ['name' => ' '])[1] !== null);

echo "L'itinéraire, le site d'une commande\n";
$I = livItineraire(['data' => ['km' => '28.04', 'minutes' => 52, 'total_minutes' => 67, 'wait_minutes' => 0, 'cost' => 19, 'start_time' => '11:15:00', 'schedule_complete' => false,
    'stops' => [['id' => 5, 'name' => 'Lunchroom', 'arrival' => '11:27:00', 'travel_minutes' => 12, 'late' => false], ['id' => 6, 'name' => 'Zoning', 'arrival' => '12:46', 'late' => true], 'x']]]);
verifie('distance, trajet, total, coût, départ, horaires incomplets', $I['km'] === 28.04 && $I['total'] === 67.0 && $I['cout'] === 19.0 && $I['depart'] === '11:15' && $I['complet'] === false, json_encode($I));
verifie('les arrêts : heure d’arrivée, retard', count($I['arrets']) === 2 && $I['arrets'][0]['arrivee'] === '11:27' && $I['arrets'][1]['retard'] === true && $I['arrets'][0]['trajet'] === 12.0);
$cmd = ov()['orders'];
verifie('le site d’une commande : celui de son bureau sur la tournée', livSiteCommande($cmd[0], ov()['routes'][0]) === 5);
verifie('sinon le seul site possible de la tournée', livSiteCommande($cmd[1], ov()['routes'][1]) === 9 && livSiteCommande($cmd[1], ov()['routes'][0]) === 6);
verifie('aucun : 0', livSiteCommande($cmd[0], ov()['routes'][1]) === 0 && livSiteCommande(['eligible_site_ids' => [5, 6]], ov()['routes'][0]) === 0);

echo "Les tournées vues par la page Commandes\n";
$P = livTourneesPourCommandes(ov(), hub(), 3, JOUR);
verifie('les tournées qui roulent ou peuvent rouler ce jour-là (ni fermée, ni inactive)', array_column($P['tournees'], 'id') === [1], json_encode(array_column($P['tournees'], 'id')));
$t1 = $P['tournees'][0];
verifie('au format de la page : départ, retour (fin du créneau + 30 min), jours « 12345 »', $t1['depart'] === '11:15' && $t1['retour'] === '14:00' && $t1['jours'] === '12345' && $t1['couleur'] === '#2f6690', json_encode($t1));
verifie('ses arrêts : les bureaux de chaque site, dans l’ordre, avec le client pro', $t1['bureaux'][0]['bureau'] === 40 && $t1['bureaux'][0]['client'] === 800 && $t1['bureaux'][0]['ordre'] === 1 && $t1['bureaux'][1]['bureau'] === 41 && $t1['bureaux'][1]['ordre'] === 2, json_encode($t1['bureaux']));
verifie('les affectations de TF Buddy : commande → tournée, commande → site', $P['manuels'] === [7001 => 1, 7002 => 1] && $P['siteDe'] === [7001 => 5, 7002 => 6]);
verifie('les commandes à livrer et leur bureau (le seul candidat compte)', $P['aLivrer'] === [7003 => true, 7004 => true] && $P['bureauDe'] === [7003 => 40]);
verifie('lot 4 : un seul bureau possible, pas de choix à faire', $P['candidatsDe'] === []);
// La seconde fenêtre de l'assistant « Nouvelle tournée » (lot 4) : ce que clients.js envoie, deux créneaux le même jour.
[$hh, $he] = pclTourneeHoraires([['weekday' => 2, 'start_time' => '11:30', 'end_time' => '12:00', 'cutoff_time' => '10:00', 'cutoff_days_before' => '0', 'capacity' => ''],
    ['weekday' => 2, 'start_time' => '12:30', 'end_time' => '13:00', 'cutoff_time' => '10:00', 'cutoff_days_before' => '0', 'capacity' => '']], [2]);
verifie('lot 4 : deux créneaux le même jour partent tous les deux', $he === null && count($hh) === 2 && $hh[1]['start_time'] === '12:30', json_encode([$hh, $he]));
verifie('lot 4 : deux créneaux qui se chevauchent : refusés', str_contains((string) pclTourneeHoraires([['weekday' => 2, 'start_time' => '11:30', 'end_time' => '12:30', 'cutoff_time' => '10:00'],
    ['weekday' => 2, 'start_time' => '12:00', 'end_time' => '13:00', 'cutoff_time' => '10:00']], [2])[1], 'chevauchent'));
$ovK = ov(); $ovK['orders'][1]['office_candidates'] = [['id' => 40, 'name' => 'Lunchroom', 'site_ids' => [5]], ['id' => 43, 'name' => 'Techni-Sol', 'site_ids' => [9]], ['id' => 0, 'name' => 'x']];
$PK = livTourneesPourCommandes($ovK, hub(), 3, JOUR);
verifie('lot 4 : plusieurs bureaux possibles, proposés au magasin (sans bureau imposé)', array_column($PK['candidatsDe'][7004] ?? [], 'id') === [40, 43] && $PK['candidatsDe'][7004][1]['sites'] === [9] && !isset($PK['bureauDe'][7004]), json_encode($PK['candidatsDe']));
$ovB = ov(); $ovB['routes'][0]['weekdays'] = [1];
$P2 = livTourneesPourCommandes($ovB, null, 3, JOUR);
verifie('sans horaire du jour : retour au départ + 2 h (la page Commandes lit les jours elle-même)', array_map(static fn ($t) => [$t['id'], $t['retour'], $t['jours']], $P2['tournees']) === [[2, '10:30', '124'], [1, '13:15', '1']], json_encode(array_map(static fn ($t) => [$t['id'], $t['retour']], $P2['tournees'])));
$t2 = array_values(array_filter($P2['tournees'], static fn ($t) => $t['id'] === 2))[0] ?? null;
verifie('… la tournée du matin, sans le hub : retour 10:30, son arrêt est le bureau Techni-Sol (le lien des tournées)', $t2 !== null && $t2['retour'] === '10:30' && $t2['bureaux'][0]['bureau'] === 43 && $t2['bureaux'][0]['client'] === 803, json_encode($t2));
$ovC = ov(); $ovC['offices'] = []; $ovC['routes'][0]['weekdays'] = [1];
$t3 = array_values(array_filter(livTourneesPourCommandes($ovC, null, 3, JOUR)['tournees'], static fn ($t) => $t['id'] === 2))[0] ?? null;
verifie('un site sans bureau est un arrêt à son nom, son adresse en consigne', $t3 !== null && $t3['bureaux'][0]['bureau'] === null && $t3['bureaux'][0]['nom'] === 'Techni-Sol' && $t3['bureaux'][0]['consigne'] === 'rue de l’Industrie 22', json_encode($t3));

/* ── Les écritures, avec un TF Buddy en doublure ── */
function tf(): void
{
    PanelApi::$envois = []; PanelApi::$cockpit = [];
    http_response_code(200);
    PanelApi::$rep = [
        'GET /panel/shops/3/franchise/delivery-routes?date=' . JOUR => [200, ov()],
        'GET /panel/shops/3/franchise/delivery-hub' => [200, hub()],
    ];
}
function ecrit(string $quoi): array { return array_values(array_filter(PanelApi::$envois, static fn ($e) => $e[0] === 'POST /panel/shops/3/franchise/' . $quoi)); }

echo "Les écritures\n";
$GLOBALS['jetonTest'] = 'j';   // le compte du magasin : toute écriture l'exige (04/12/2026)
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'date' => JOUR, 'site' => 9, 'tournee' => 1];
$r = wr_livraison('site-tournee');
$w = ecrit('delivery-routes/wizard');
verifie('un site change de tournée : un wizard, la tournée et tous ses arrêts', ($r['ok'] ?? false) && count($w) === 1 && $w[0][1]['route']['id'] === 1 && array_column($w[0][1]['sites'], 'id') === [5, 6, 9], json_encode($r));

tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'bureau' => 45, 'site' => 10];
$r = wr_livraison('bureau-site');
verifie('un bureau sans site en reçoit un (office-site, sans lien)', ($r['ok'] ?? false) && ecrit('delivery-hub/office-site')[0][1] === ['office_id' => 45, 'site_id' => 10]);
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'bureau' => 41, 'site' => 0];
$r = wr_livraison('bureau-site');
verifie('un bureau détaché : son lien actif, site null', ($r['ok'] ?? false) && ecrit('delivery-hub/office-site')[0][1] === ['office_id' => 41, 'site_id' => null, 'office_site_id' => 71]);
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'bureau' => 45, 'site' => 0];
verifie('détacher un bureau qui n’a pas de site : rien à envoyer', (wr_livraison('bureau-site')['changements'] ?? null) === 0 && PanelApi::$envois === []);

tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'date' => JOUR, 'id' => 1, 'tournee' => ['name' => 'Midi', 'start_time' => '11:15', 'weekdays' => [1, 3], 'driver' => 'Nadia'],
    'horaires' => [['weekday' => 1, 'start_time' => '12:00', 'end_time' => '13:00', 'cutoff_time' => '16:00', 'cutoff_days_before' => 1, 'capacity' => ''],
        ['weekday' => 3, 'start_time' => '12:00', 'end_time' => '13:00', 'cutoff_time' => '16:00', 'cutoff_days_before' => 1, 'capacity' => '25']]];
$r = wr_livraison('tournee');
$w = ecrit('delivery-routes/wizard');
verifie('« Modifier » : la tournée et ses arrêts gardés', ($r['ok'] ?? false) && $w[0][1]['route']['driver'] === 'Nadia' && $w[0][1]['route']['version'] === 3 && array_column($w[0][1]['sites'], 'id') === [5, 6], json_encode($r));
verifie('« Modifier » : les horaires enregistrés (lundi gardé, mercredi nouveau) et effacés (jeudi, le jour 9)', array_map(static fn ($x) => [$x[1]['weekday'], $x[1]['id'] ?? null], ecrit('delivery-hub/schedule-save')) === [[1, 102], [3, null]]
    && array_column(array_column(ecrit('delivery-hub/schedule-delete'), 1), 'id') === [101, 103], json_encode(PanelApi::$envois));
verifie('« Modifier » : l’ordre — la tournée, puis ses horaires', PanelApi::$envois[0][0] === 'POST /panel/shops/3/franchise/delivery-routes/wizard');
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'date' => JOUR, 'id' => 1, 'tournee' => ['name' => 'Midi', 'start_time' => '11:15', 'weekdays' => [1]]];
wr_livraison('tournee');
verifie('sans horaires envoyés (le hub ne se lisait pas) : aucun horaire touché', ecrit('delivery-hub/schedule-save') === [] && ecrit('delivery-hub/schedule-delete') === [] && count(ecrit('delivery-routes/wizard')) === 1);
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'date' => JOUR, 'id' => 77, 'tournee' => ['name' => 'X', 'start_time' => '11:15', 'weekdays' => [1]]];
$r = wr_livraison('tournee');
verifie('une tournée qui n’existe plus : la page se relit, rien n’est envoyé', ($r['relire'] ?? false) && PanelApi::$envois === []);
tf(); PanelApi::$rep['POST /panel/shops/3/franchise/delivery-routes/wizard'] = [409, ['status' => 'error', 'description' => 'VERSION_CONFLICT']];
$GLOBALS['corpsTest'] = ['shop' => 3, 'date' => JOUR, 'site' => 9, 'tournee' => 1];
$r = wr_livraison('site-tournee');
verifie('TF Buddy refuse une version dépassée : dit, et la page se relit', ($r['relire'] ?? false) && str_contains((string) ($r['error'] ?? ''), 'modifié entre-temps'), json_encode($r));

tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'id' => 1, 'date' => JOUR];
wr_livraison('tournee-effacer');
verifie('retirer une tournée : son numéro et sa version', ecrit('delivery-routes/delete')[0][1] === ['id' => 1, 'version' => 3]);

tf(); PanelApi::$rep['POST /panel/shops/3/franchise/delivery-routes/preview'] = [200, ['km' => 12, 'stops' => [['id' => 5, 'arrival' => '11:27']]]];
$GLOBALS['corpsTest'] = ['shop' => 3, 'tournee' => 1, 'date' => JOUR];
$r = wr_livraison('itineraire');
$pv = ecrit('delivery-routes/preview')[0][1] ?? [];
verifie('l’itinéraire : preview avec ses horaires, la tournée et ses arrêts, sans réordonner', ($r['ok'] ?? false) && $r['itineraire']['km'] === 12.0 && $pv['use_schedule'] === true && $pv['optimize'] === 0 && $pv['date'] === JOUR && array_column($pv['sites'], 'id') === [5, 6], json_encode($pv));
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'tournee' => 3, 'date' => JOUR];
verifie('une tournée sans arrêt : pas d’itinéraire, rien n’est envoyé', (wr_livraison('itineraire')['ok'] ?? true) === false && PanelApi::$envois === []);

tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'date' => '2026-12-24', 'tournee' => 1, 'type' => 'holiday', 'raison' => 'Réveillon'];
wr_livraison('fermeture');
verifie('une fermeture nouvelle', ecrit('delivery-hub/closure-save')[0][1] === ['date' => '2026-12-24', 'kind' => 'holiday', 'reason' => 'Réveillon', 'route_id' => 1]);
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'id' => 121, 'date' => '2026-12-25', 'type' => 'piège', 'raison' => 'Noël'];
wr_livraison('fermeture');
verifie('une fermeture modifiée : son numéro, sa version ; un type inconnu devient « other » ; toutes les tournées', ecrit('delivery-hub/closure-save')[0][1] === ['id' => 121, 'version' => 1, 'date' => '2026-12-25', 'kind' => 'other', 'reason' => 'Noël', 'route_id' => null]);
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'date' => '24/12/2026'];
verifie('une date illisible : refusée, rien n’est envoyé', isset(wr_livraison('fermeture')['error']) && PanelApi::$envois === []);
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'id' => 120];
wr_livraison('fermeture-effacer');
verifie('retirer une fermeture : son numéro, sa version, sa tournée', ecrit('delivery-hub/closure-delete')[0][1] === ['id' => 120, 'version' => 1, 'route_id' => 2]);

tf(); PanelApi::$rep['POST /panel/shops/3/franchise/delivery-sites/save'] = [200, ['data' => ['id' => 11]]];
$GLOBALS['corpsTest'] = ['shop' => 3, 'nom' => 'Accueil', 'adresse' => 'rue du Prince 3', 'cp' => '6041', 'ville' => 'Gosselies', 'acces' => '4', 'lat' => '50.47', 'lng' => 'x', 'bureau' => 45];
$r = wr_livraison('site');
$sv = ecrit('delivery-sites/save')[0][1] ?? [];
verifie('un site nouveau : ses champs, son bureau ; le numéro rendu', ($r['id'] ?? 0) === 11 && $sv['name'] === 'Accueil' && $sv['access_minutes'] === 4 && $sv['latitude'] === 50.47 && $sv['longitude'] === null && $sv['office_id'] === 45 && !isset($sv['id']), json_encode($sv));
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'date' => JOUR, 'id' => 9, 'nom' => 'Techni-Sol', 'adresse' => 'rue de l’Industrie 24', 'acces' => ''];
wr_livraison('site');
$sv = ecrit('delivery-sites/save')[0][1] ?? [];
verifie('un site modifié : son numéro, sa version, son client', $sv['id'] === 9 && $sv['version'] === 4 && $sv['id_client'] === 803 && $sv['address'] === 'rue de l’Industrie 24' && !isset($sv['access_minutes']), json_encode($sv));
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'date' => JOUR, 'nom' => 'Lunchroom Biopark', 'adresse' => 'Rue Adrienne Bolland 8', 'cp' => '6041', 'ville' => 'Gosselies', 'acces' => '5', 'bureau' => 45, 'tournee' => 1];
$r = wr_livraison('site');
$wz = ecrit('delivery-routes/wizard')[0][1] ?? [];
verifie('un nouveau site avec sa tournée : un seul envoi, à wizard (pas delivery-sites/save)', ($r['ok'] ?? false) && ($r['tournee'] ?? '') === 'Midi' && ($r['rang'] ?? 0) === 3
    && count(ecrit('delivery-routes/wizard')) === 1 && ecrit('delivery-sites/save') === [], json_encode([$r, PanelApi::$envois]));
$dernier = end($wz['sites']);
verifie('wizard reçoit la tournée et ses arrêts, puis le site avec son bureau, sans id', $wz['route']['id'] === 1 && array_column(array_slice($wz['sites'], 0, 2), 'id') === [5, 6]
    && !isset($dernier['id']) && $dernier['name'] === 'Lunchroom Biopark' && $dernier['office_id'] === 45 && $dernier['access_minutes'] === 5, json_encode($wz));
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'date' => JOUR, 'nom' => 'X', 'adresse' => 'Y', 'tournee' => 3];
$r = wr_livraison('site');
verifie('un nouveau site dans une tournée inactive : refusé, la page se relit, rien n’est envoyé', ($r['relire'] ?? false) && ecrit('delivery-routes/wizard') === [] && ecrit('delivery-sites/save') === []);
tf(); PanelApi::$rep['POST /panel/shops/3/franchise/delivery-routes/wizard'] = [409, ['status' => 'error', 'description' => 'VERSION_CONFLICT']];
$GLOBALS['corpsTest'] = ['shop' => 3, 'date' => JOUR, 'nom' => 'X', 'adresse' => 'Y', 'tournee' => 1];
$r = wr_livraison('site');
verifie('TF Buddy refuse (la tournée a changé) : le refus est dit, aucun site créé à part', isset($r['error']) && ecrit('delivery-sites/save') === [], json_encode($r));
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'nom' => 'X', 'adresse' => 'Y', 'acces' => '2 h'];
verifie('un temps sur place illisible : refusé', isset(wr_livraison('site')['error']) && PanelApi::$envois === []);
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'date' => JOUR, 'id' => 10];
wr_livraison('site-effacer');
verifie('retirer un site : son numéro et sa version', ecrit('delivery-sites/delete')[0][1] === ['id' => 10, 'version' => 1]);

tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'client' => 1004, 'champs' => ['phone' => '+32 471 00 00 01', 'name' => 'Thomas', 'password' => 'x']];
wr_livraison('membre');
verifie('une personne : les champs connus seulement', ecrit('delivery-hub/member-save')[0][1] === ['client_id' => 1004, 'name' => 'Thomas', 'phone' => '+32 471 00 00 01']);
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'client' => 1004, 'champs' => ['email' => 'pas-un-email']];
verifie('un e-mail illisible : refusé', isset(wr_livraison('membre')['error']) && PanelApi::$envois === []);
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'client' => 1004, 'bloque' => false, 'b2b' => true];
wr_livraison('membre-statut');
verifie('bloquée, B2B : 0 ou 1', ecrit('delivery-hub/member-status')[0][1] === ['client_id' => 1004, 'blocked' => 0, 'is_b2b' => 1]);
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'client' => 1004, 'bureau' => 45, 'departement' => 0];
wr_livraison('membre-bureau');
verifie('ajouter à un bureau', ecrit('delivery-hub/membership')[0][1] === ['office_id' => 45, 'client_id' => 1004, 'department_id' => null, 'action' => 'add']);
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'client' => 1004, 'bureau' => 41, 'retirer' => true];
wr_livraison('membre-bureau');
verifie('retirer d’un bureau', ecrit('delivery-hub/membership')[0][1]['action'] === 'remove');
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'client' => 1004, 'actif' => true, 'lien' => 71];
wr_livraison('membre-livraison');
verifie('livrée au bureau : sur un lien bureau ↔ site', ecrit('delivery-hub/office-delivery')[0][1] === ['client_id' => 1004, 'enabled' => 1, 'office_site_id' => 71]);
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'client' => 1004, 'actif' => true];
verifie('livrée au bureau sans site choisi : refusé', isset(wr_livraison('membre-livraison')['error']) && PanelApi::$envois === []);

tf();
$r = livAffecter(3, 7003, 1, JOUR);
verifie('une commande dans une tournée : le site de son bureau', ($r['site'] ?? 0) === 5 && ecrit('delivery-assignments')[0][1] === ['id_order' => 7003, 'route_id' => 1, 'site_id' => 5, 'date' => JOUR]);
tf();
$r = livAffecter(3, 7003, 0, JOUR);
verifie('retirée de sa tournée : route 0, site 0, sans relire', ecrit('delivery-assignments')[0][1] === ['id_order' => 7003, 'route_id' => 0, 'site_id' => 0, 'date' => JOUR]);

echo "La reprise du 04/12/2026 (audit A)\n";
// Bloquant 3 / erreur 3 : plusieurs créneaux par jour.
[$h, $e] = pclTourneeHoraires([
    ['weekday' => 1, 'start_time' => '17:00', 'end_time' => '18:00', 'cutoff_time' => '14:00'],
    ['id' => 102, 'weekday' => 1, 'start_time' => '11:30', 'end_time' => '12:30', 'cutoff_time' => '10:00'],
    ['weekday' => 4, 'start_time' => '12:00', 'end_time' => '13:00', 'cutoff_time' => '16:00']], [1, 4]);
verifie('deux créneaux le lundi : gardés tous deux, triés par début, le numéro du créneau passe', $e === null && count($h) === 3 && $h[0]['start_time'] === '11:30' && $h[0]['id'] === 102 && $h[1]['start_time'] === '17:00' && !isset($h[1]['id']) && $h[2]['weekday'] === 4, json_encode([$h, $e]));
verifie('deux créneaux qui se chevauchent : refusés', str_contains((string) pclTourneeHoraires([['weekday' => 2, 'start_time' => '12:00', 'end_time' => '13:00', 'cutoff_time' => '10:00'], ['weekday' => 2, 'start_time' => '12:30', 'end_time' => '14:00', 'cutoff_time' => '10:00']], [2])[1], 'chevauchent'));
verifie('le même numéro deux fois : le second part sans numéro', !isset(pclTourneeHoraires([['id' => 7, 'weekday' => 2, 'start_time' => '08:00', 'end_time' => '09:00', 'cutoff_time' => '07:00'], ['id' => 7, 'weekday' => 2, 'start_time' => '10:00', 'end_time' => '11:00', 'cutoff_time' => '07:00']], [2])[0][1]['id']));
$hubH = hub()['schedules']; $hubH[] = ['id' => 104, 'version' => 5, 'id_shop' => 3, 'route_id' => 1, 'weekday' => 1, 'start_time' => '17:00', 'end_time' => '18:00', 'cutoff_time' => '14:00'];
[$save, $del] = livHorairesPlan($hubH, $h, 1);
verifie('les créneaux du lundi : chacun le sien par son numéro, l’autre reprend le créneau libre du même jour', array_map(static fn ($x) => [$x['weekday'], $x['start_time'], $x['id'] ?? null], $save) === [[1, '11:30', 102], [1, '17:00', 104], [4, '12:00', 101]], json_encode($save));
verifie('aucun numéro envoyé à TF Buddy en double ; le reste s’efface', array_column($del, 'id') === [103] && count(array_unique(array_filter(array_column($save, 'id')))) === 3);
[$save, $del] = livHorairesPlan($hubH, [['weekday' => 1, 'start_time' => '11:00', 'end_time' => '12:00', 'cutoff_time' => '10:00', 'cutoff_days_before' => 0, 'capacity' => null]], 1);
verifie('un seul créneau le lundi au lieu de deux : le premier gardé, le second effacé', array_column($save, 'id') === [102] && array_column($del, 'id') === [101, 103, 104], json_encode([$save, $del]));
// Erreur 2 : le coût au km à 4 décimales.
verifie('le coût au km garde 4 décimales (0,345 reste 0,345 ; 0,12345 → 0,1235)', pclTourneeRoute(['name' => 'T', 'start_time' => '11:15', 'weekdays' => [1], 'cost_per_km' => '0,345'])[0]['cost_per_km'] === 0.345
    && pclTourneeRoute(['name' => 'T', 'start_time' => '11:15', 'weekdays' => [1], 'cost_per_km' => '0.12345'])[0]['cost_per_km'] === 0.1235 && pclMontant('5,555') === 5.56);
$ovK = ov(); $ovK['routes'][0]['cost_per_km'] = '0.345';
verifie('« Modifier » ne change pas un coût au km à 3 décimales', livTourneeModifiee($ovK['routes'][0], ['driver' => 'Nadia'])[0]['cost_per_km'] === 0.345);
// Erreur 4 : les codes postaux.
verifie('les codes postaux : découpés comme au panel, un code d’un autre format gardé', pclCodesPostaux('6000;6041  L-1234,B-6000 x 6000') === '6000, 6041, L-1234, B-6000', pclCodesPostaux('6000;6041  L-1234,B-6000 x 6000'));
$ovP = ov(); $ovP['routes'][0]['postcodes'] = '6000 ; L-1234';
verifie('« Modifier » sans toucher aux codes : gardés tels quels ; changés, découpés', livTourneeModifiee($ovP['routes'][0], ['postcodes' => '6000 ; L-1234'])[0]['postcodes'] === '6000 ; L-1234'
    && livTourneeModifiee($ovP['routes'][0], ['postcodes' => '6000 ; L-1234 ; 6041'])[0]['postcodes'] === '6000, L-1234, 6041');
// Erreur 5 : l'ordre optimisé.
verifie('l’ordre optimisé : une permutation complète, sinon rien', pclTourneeOrdre([['client_index' => 2], ['client_index' => '0'], ['client_index' => 1]], 3) === [2, 0, 1]
    && pclTourneeOrdre([['client_index' => 0], ['client_index' => 0]], 2) === null && pclTourneeOrdre([['client_index' => 0]], 2) === null && pclTourneeOrdre([['client_index' => 3], ['client_index' => 0]], 2) === null && pclTourneeOrdre(null, 1) === null);
// Gênant 10 : la raison d'une fermeture (l'assistant : le nom du genre si elle est vide).
verifie('l’assistant : une fermeture sans raison prend le nom de son genre', pclTourneeFermetures([['date' => '2026-12-25', 'kind' => 'holiday']])[0][0]['reason'] === 'Jour férié');
// Gênant 4 : les arrêts.
$R1 = ov()['routes'][0];
[$p, $e] = livArretsOrdonnes($R1, ov()['sites'], [5, 6], [6, 5]);
verifie('réordonner : les mêmes arrêts dans le nouvel ordre, la tournée avec sa version', $e === null && array_column($p['sites'], 'id') === [6, 5] && $p['route']['version'] === 3 && $p['retires'] === [] && $p['ajoutes'] === [], json_encode([$p, $e]));
[$p, $e] = livArretsOrdonnes($R1, ov()['sites'], [5, 6], [5, 10, 6]);
verifie('ajouter un site existant à une position', $e === null && array_column($p['sites'], 'id') === [5, 10, 6] && $p['ajoutes'] === [10] && !isset($p['sites'][1]['move_from_route_id']));
[$p, $e] = livArretsOrdonnes($R1, ov()['sites'], [5, 6], [6]);
verifie('retirer un arrêt de cette tournée seulement', $e === null && array_column($p['sites'], 'id') === [6] && $p['retires'] === [5]);
verifie('les arrêts ont changé dans TF Buddy : rien, la page se relit', str_contains((string) livArretsOrdonnes($R1, ov()['sites'], [6, 5], [5, 6])[1], 'relit'));
verifie('un site inconnu, un doublon, rien de changé : refusés', livArretsOrdonnes($R1, ov()['sites'], [5, 6], [5, 6, 77])[0] === null && livArretsOrdonnes($R1, ov()['sites'], [5, 6], [5, 6, 6])[0] === null
    && livArretsOrdonnes($R1, ov()['sites'], [5, 6], [5, 6])[0] === null);
verifie('une tournée inactive : pas d’ajout', livArretsOrdonnes(ov()['routes'][2], ov()['sites'], [], [10])[0] === null);
// Gênant 9 : le client et le bureau d'un site existant.
$S9 = ov()['sites'][2]; $S5 = ov()['sites'][0];
[$c, $e, $ch] = livSiteModifie($S9, ['name' => 'Techni-Sol', 'address' => 'x'], ['client' => 800, 'bureau' => 45], [800, 803], [40, 45]);
verifie('un site sans bureau : son bureau se pose, son client change', $e === null && $c['id_client'] === 800 && $c['office_id'] === 45 && $ch === ['client' => true, 'bureau' => true], json_encode([$c, $e]));
[$c, $e, $ch] = livSiteModifie($S5, ['name' => 'L', 'address' => 'x'], ['bureau' => 0]);
verifie('un site qui a son bureau : il le garde (jamais effacé), rien d’autre ne change', $e === null && $c['office_id'] === 40 && $c['id_client'] === null && $ch === ['client' => false, 'bureau' => false]);
verifie('changer le bureau d’un site : refusé', str_contains((string) livSiteModifie($S5, [], ['bureau' => 45])[1], 'ne se change pas'));
verifie('un client d’ailleurs, un bureau d’ailleurs : refusés', livSiteModifie($S9, [], ['client' => 999], [800, 803])[1] !== null && livSiteModifie($S9, [], ['bureau' => 99], null, [40, 45])[1] !== null);
verifie('enlever le client : null', livSiteModifie($S9, [], ['client' => 0])[0]['id_client'] === null);
$Sx = []; foreach (livAssembler(ov(), hub(), 3, JOUR)['sites'] as $s) { $Sx[$s['id']] = $s; }
verifie('un site : son client, son bureau propre', $Sx[9]['client'] === 803 && $Sx[5]['bureauPropre'] === 40 && $Sx[6]['bureauPropre'] === null);

echo "La reprise du 04/12/2026 : les écritures\n";
tf(); $GLOBALS['jetonTest'] = 'j'; $GLOBALS['corpsTest'] = ['shop' => 3, 'date' => JOUR, 'tournee' => 1, 'avant' => [5, 6], 'ordre' => [6, 10, 5]];
$r = wr_livraison('arrets');
$w = ecrit('delivery-routes/wizard');
verifie('les arrêts : un seul wizard, la tournée et ses arrêts dans le nouvel ordre', ($r['ok'] ?? false) && count($w) === 1 && array_column($w[0][1]['sites'], 'id') === [6, 10, 5] && $w[0][1]['route']['id'] === 1, json_encode([$r, PanelApi::$envois]));
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'date' => JOUR, 'tournee' => 1, 'avant' => [6, 5], 'ordre' => [5, 6]];
$r = wr_livraison('arrets');
verifie('les arrêts lus ne sont plus ceux de TF Buddy : 409, relire, rien envoyé', http_response_code() === 409 && ($r['relire'] ?? false) && ecrit('delivery-routes/wizard') === []);
tf(); PanelApi::$rep['POST /panel/shops/3/franchise/delivery-routes/wizard'] = [0, null];
$GLOBALS['corpsTest'] = ['shop' => 3, 'date' => JOUR, 'tournee' => 1, 'avant' => [5, 6], 'ordre' => [6, 5]];
$r = wr_livraison('arrets');
verifie('sans réponse : issue incertaine, dite, jamais rejouée', ($r['incertain'] ?? false) && str_contains((string) ($r['error'] ?? ''), 'incertaine') && count(ecrit('delivery-routes/wizard')) === 1, json_encode($r));
$GLOBALS['jetonTest'] = null;
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'date' => JOUR, 'tournee' => 1, 'avant' => [5, 6], 'ordre' => [6, 5]];
$r = wr_livraison('arrets');
verifie('sans le compte du magasin : refusé avant tout appel', ($r['refus'] ?? false) && PanelApi::$envois === []);
$GLOBALS['jetonTest'] = 'j'; $GLOBALS['shopJeton'] = 4;
tf(); $r = wr_livraison('arrets');
verifie('le compte d’un autre magasin : refusé avant tout appel', ($r['refus'] ?? false) && str_contains($r['texte'], 'autre magasin') && PanelApi::$envois === []);
$GLOBALS['shopJeton'] = 3;

$ovI = ov(); $ovI['sites'] = array_values(array_filter($ovI['sites'], static fn ($x) => $x['id'] !== 6));
tf(); PanelApi::$rep['GET /panel/shops/3/franchise/delivery-routes?date=' . JOUR] = [200, $ovI];
$GLOBALS['corpsTest'] = ['shop' => 3, 'date' => JOUR, 'id' => 1, 'tournee' => ['name' => 'Midi', 'start_time' => '11:15', 'weekdays' => [1]]];
$r = wr_livraison('tournee');
verifie('« Modifier » avec un arrêt illisible : rien n’est envoyé (wizard effacerait l’arrêt), la page se relit', ($r['relire'] ?? false) && ecrit('delivery-routes/wizard') === [] && str_contains((string) $r['error'], '« Midi »'), json_encode($r));
tf(); PanelApi::$rep['GET /panel/shops/3/franchise/delivery-routes?date=' . JOUR] = [200, $ovI];
$GLOBALS['corpsTest'] = ['shop' => 3, 'tournee' => 1, 'date' => JOUR];
$r = wr_livraison('itineraire');
verifie('l’itinéraire avec un arrêt illisible : pas calculé, dit', ($r['ok'] ?? true) === false && ecrit('delivery-routes/preview') === [] && str_contains((string) $r['motif'], 'ne se lit pas'));

$ovO = ov(); $ovO['routes'][0]['site_ids'] = [5, 6, 10];
tf(); PanelApi::$rep['GET /panel/shops/3/franchise/delivery-routes?date=' . JOUR] = [200, $ovO];
PanelApi::$rep['POST /panel/shops/3/franchise/delivery-routes/preview'] = [200, ['data' => ['km' => 9.5, 'optimized' => true, 'stops' => [['id' => 10, 'client_index' => 2], ['id' => 5, 'client_index' => 0], ['id' => 6, 'client_index' => 1]]]]];
$GLOBALS['corpsTest'] = ['shop' => 3, 'tournee' => 1, 'date' => JOUR, 'optimiser' => true];
$r = wr_livraison('itineraire');
verifie('« Optimiser l’ordre » : preview optimize=1, l’ordre proposé en sites, rien d’enregistré', ($r['ok'] ?? false) && ecrit('delivery-routes/preview')[0][1]['optimize'] === 1 && $r['ordre'] === [10, 5, 6] && $r['avant'] === [5, 6, 10]
    && $r['itineraire']['optimise'] === true && $r['itineraire']['arrets'][0]['index'] === 2 && ecrit('delivery-routes/wizard') === [], json_encode($r));

tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'date' => '2026-12-24', 'tournee' => 1, 'type' => 'holiday', 'raison' => ' '];
$r = wr_livraison('fermeture');
verifie('une fermeture sans raison : refusée, rien envoyé', str_contains((string) ($r['error'] ?? ''), 'raison') && PanelApi::$envois === []);

tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'date' => JOUR, 'id' => 9, 'nom' => 'Techni-Sol', 'adresse' => 'rue de l’Industrie 22', 'client' => 800, 'bureau' => 45];
$r = wr_livraison('site');
$sv = ecrit('delivery-sites/save')[0][1] ?? [];
verifie('un site existant : son client et son bureau, vérifiés dans TF Buddy', ($r['ok'] ?? false) && $sv['id_client'] === 800 && $sv['office_id'] === 45 && $sv['version'] === 4, json_encode([$r, $sv]));
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'date' => JOUR, 'id' => 9, 'nom' => 'Techni-Sol', 'adresse' => 'rue de l’Industrie 22', 'client' => 4242];
$r = wr_livraison('site');
verifie('un client qui n’est pas du magasin : refusé, rien envoyé', isset($r['error']) && ecrit('delivery-sites/save') === []);
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'date' => JOUR, 'id' => 5, 'nom' => 'Lunchroom', 'adresse' => 'bd Tirou 45', 'bureau' => 41];
$r = wr_livraison('site');
verifie('changer le bureau d’un site : refusé, rien envoyé', str_contains((string) ($r['error'] ?? ''), 'ne se change pas') && ecrit('delivery-sites/save') === []);
$GLOBALS['jetonTest'] = null;
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'date' => JOUR, 'id' => 9, 'nom' => 'Techni-Sol', 'adresse' => 'rue de l’Industrie 22', 'client' => 800];
$r = wr_livraison('site');
verifie('changer le client sans le compte du magasin : refusé', ($r['refus'] ?? false) && ecrit('delivery-sites/save') === []);
verifie('la route des arrêts existe', livRoute('POST', '/dashboard/livraison/arrets') !== null);

echo "Le compte du magasin seul, et le bon (04/12/2026, audit fonctionnel, bloquant 1.2)\n";
/** Une écriture de Livraison, TF Buddy en doublure (avec `$rep` en plus) : [réponse, code HTTP]. */
function livEssai(string $action, array $corps, array $rep = []): array
{
    tf();
    foreach ($rep as $k => $v) { PanelApi::$rep[$k] = $v; }
    $GLOBALS['corpsTest'] = $corps + ['shop' => 3];
    $r = wr_livraison($action);
    return [$r, http_response_code()];
}
$ecritures = [
    ['site-tournee', ['date' => JOUR, 'site' => 9, 'tournee' => 1], 'delivery-routes/wizard'],
    ['bureau-site', ['bureau' => 45, 'site' => 10], 'delivery-hub/office-site'],
    ['tournee', ['date' => JOUR, 'id' => 1, 'tournee' => ['name' => 'Midi', 'start_time' => '11:15', 'weekdays' => [1]]], 'delivery-routes/wizard'],
    ['tournee-effacer', ['date' => JOUR, 'id' => 1], 'delivery-routes/delete'],
    ['fermeture', ['date' => '2026-12-24', 'tournee' => 1, 'type' => 'holiday', 'raison' => 'Réveillon'], 'delivery-hub/closure-save'],
    ['fermeture-effacer', ['id' => 120], 'delivery-hub/closure-delete'],
    ['site', ['nom' => 'Accueil', 'adresse' => 'rue du Prince 3'], 'delivery-sites/save'],
    ['site', ['date' => JOUR, 'nom' => 'Lunchroom', 'adresse' => 'rue Bolland 8', 'tournee' => 1], 'delivery-routes/wizard'],
    ['site-effacer', ['date' => JOUR, 'id' => 10], 'delivery-sites/delete'],
    ['membre', ['client' => 1004, 'champs' => ['name' => 'Thomas']], 'delivery-hub/member-save'],
    ['membre-statut', ['client' => 1004, 'bloque' => true], 'delivery-hub/member-status'],
    ['membre-bureau', ['client' => 1004, 'bureau' => 45], 'delivery-hub/membership'],
    ['membre-livraison', ['client' => 1004, 'actif' => true, 'lien' => 71], 'delivery-hub/office-delivery'],
    ['arrets', ['date' => JOUR, 'tournee' => 1, 'avant' => [5, 6], 'ordre' => [6, 5]], 'delivery-routes/wizard'],
    ['affecter', ['commande' => 7003, 'tournee' => 1, 'date' => JOUR], 'delivery-assignments'],
];
$GLOBALS['jetonTest'] = null;
foreach ($ecritures as [$act, $corps, $chemin]) {
    [$r, $code] = livEssai($act, $corps);
    verifie($act . ' sans le compte du magasin : 403, rien n’est envoyé', $code === 403 && !empty($r['refus']) && PanelApi::$envois === [], json_encode([$code, $r, PanelApi::$envois], JSON_UNESCAPED_UNICODE));
}
$GLOBALS['jetonTest'] = 'j'; $GLOBALS['shopJeton'] = 4;
foreach ($ecritures as [$act, $corps, $chemin]) {
    [$r, $code] = livEssai($act, $corps);
    verifie($act . ' avec le jeton d’un autre magasin : 403, son texte, rien n’est envoyé', $code === 403 && str_contains((string) ($r['error'] ?? ''), 'autre magasin') && PanelApi::$envois === [], json_encode([$code, $r, PanelApi::$envois], JSON_UNESCAPED_UNICODE));
}
$GLOBALS['shopJeton'] = 3;
foreach ($ecritures as [$act, $corps, $chemin]) {
    [$r, $code] = livEssai($act, $corps, ['POST /panel/shops/3/franchise/' . $chemin => [401, ['description' => 'INVALID_TOKEN']]]);
    verifie($act . ' refusé au magasin (401) : 403, le cockpit n’est jamais essayé', $code === 403 && !empty($r['magasinExpire']) && count(PanelApi::$envois) === 1 && PanelApi::$cockpit === [], json_encode([$code, $r, PanelApi::$envois], JSON_UNESCAPED_UNICODE));
}
foreach ($ecritures as [$act, $corps, $chemin]) {
    [$r, $code] = livEssai($act, $corps, ['POST /panel/shops/3/franchise/' . $chemin => [0, null]]);
    verifie($act . ' sans réponse : 504, issue incertaine, jamais rejouée', $code === 504 && !empty($r['incertain']) && str_contains(mb_strtolower((string) ($r['error'] ?? '')), 'issue incertaine') && count(PanelApi::$envois) === 1 && PanelApi::$cockpit === [], json_encode([$code, $r, PanelApi::$envois], JSON_UNESCAPED_UNICODE));
}
foreach ($ecritures as [$act, $corps, $chemin]) {
    [$r, $code] = livEssai($act, $corps);
    verifie($act . ' avec le bon compte : envoyé par le magasin seul', !empty($r['ok']) && count(array_filter(PanelApi::$envois, static fn ($e) => $e[0] === 'POST /panel/shops/3/franchise/' . $chemin)) >= 1 && PanelApi::$cockpit === [], json_encode([$code, $r, PanelApi::$envois], JSON_UNESCAPED_UNICODE));
}
// Placer une commande depuis la page Commandes (wr_commandes_affecter → livAffecter → livEcrire).
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'commande' => 7003, 'tournee' => 1, 'date' => JOUR];
$r = wr_commandes_affecter();
verifie('Commandes › placer une commande : affectée par le compte du magasin', ($r['ok'] ?? false) && ($r['site'] ?? 0) === 5 && ecrit('delivery-assignments')[0][1] === ['id_order' => 7003, 'route_id' => 1, 'site_id' => 5, 'date' => JOUR] && PanelApi::$cockpit === [], json_encode([$r, PanelApi::$envois]));
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'commande' => 7003, 'tournee' => 0, 'date' => JOUR];
$r = wr_commandes_affecter();
verifie('Commandes › retirer une commande de sa tournée', ($r['ok'] ?? false) && ecrit('delivery-assignments')[0][1]['route_id'] === 0);
$GLOBALS['shopJeton'] = 4;
tf(); $GLOBALS['corpsTest'] = ['shop' => 3, 'commande' => 7003, 'tournee' => 1, 'date' => JOUR];
$r = wr_commandes_affecter();
verifie('Commandes › le jeton d’un autre magasin : 403, son texte, rien n’est envoyé', http_response_code() === 403 && str_contains((string) ($r['error'] ?? ''), 'autre magasin') && PanelApi::$envois === [], json_encode($r, JSON_UNESCAPED_UNICODE));
$GLOBALS['shopJeton'] = 3; $GLOBALS['jetonTest'] = null;
tf(); $r = wr_commandes_affecter();
verifie('Commandes › sans le compte du magasin : 403, rien n’est envoyé', http_response_code() === 403 && !empty($r['refus']) && PanelApi::$envois === []);

echo "La lecture des quatre pages\n";
tf(); $_GET = ['shop' => '3', 'date' => JOUR];
$r = ep_livraison();
verifie('tout, et le hub lu', ($r['ok'] ?? false) && ($r['hub']['ok'] ?? false) && count($r['tournees']) === 3 && $r['compte'] === 'consultant', json_encode(array_keys($r)));
tf(); unset(PanelApi::$rep['GET /panel/shops/3/franchise/delivery-hub']); PanelApi::$rep['GET /panel/shops/3/franchise/delivery-hub'] = [409, ['status' => 'error', 'description' => 'DELIVERY_HUB_MIGRATION_REQUIRED']];
$r = ep_livraison();
verifie('le hub fermé : les tournées restent, le motif dit en clair', ($r['ok'] ?? false) && !$r['hub']['ok'] && str_contains($r['hub']['motif'], 'pas encore ouvert'), json_encode($r['hub'] ?? null));
tf(); PanelApi::$rep['GET /panel/shops/3/franchise/delivery-routes?date=' . JOUR] = [500, ['error' => 'x']];
$r = ep_livraison();
verifie('les tournées ne se lisent pas : ok false, un motif', ($r['ok'] ?? true) === false && ($r['motif'] ?? '') !== '');
$_GET = ['date' => JOUR];
verifie('sans magasin : 400', isset(ep_livraison()['error']));
$_GET = [];
verifie('une route inconnue : 404 ; une autre adresse : pas la nôtre', isset(livRoute('POST', '/dashboard/livraison/rien')['error']) && livRoute('GET', '/dashboard/livraisons') === null);

echo "L'écran Livraison (lecture du code, 05/12/2026, audit complet, part 6)\n";
$lj = (string) file_get_contents(__DIR__ . '/../public/dashboard/livraison.js');
verifie('B3 : la recherche des clients des bureaux redessine sur la frappe seulement', str_contains($lj, "if (t.id === 'lv-q') { if (ev.type === 'input') {"));
verifie('B4 : le bloc VIES suit la frappe du numéro de TVA, pas sa sortie', str_contains($lj, "((k === 'tax_number' && ev.type === 'input') || k === 'b2b')"));
verifie('B12 : Échap laisse l’aperçu d’un document se fermer seul', str_contains($lj, "if (document.getElementById('db-doc')) { return; }"));
verifie('A6 : ouvrir une fenêtre efface le message de la page', (bool) preg_match('/const ouvrir = \(type, f, plus\) => \{[^\n]*st\.msg = null;/', $lj));
verifie('D5 : les résumés sans <b>', !preg_match('/class="ml-res"><b>/', $lj));

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);

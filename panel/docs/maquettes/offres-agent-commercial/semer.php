<?php
declare(strict_types=1);
/* Le Spécialiste vente de Troop dans Vendre › Offres (04/12/2026) : les offres du banc pour la maquette, données FICTIVES.
 * Pose l'état des offres simulées (sys_get_temp_dir()/banc-offres.json) : les deux offres du banc et cinq de plus, pour que
 * l'agent ait de quoi suivre. Rien d'autre n'est écrit. `php panel/docs/maquettes/offres-agent-commercial/semer.php` ;
 * `GET /banc/offres-raz` remet le banc d'origine. */
require __DIR__ . '/../clients-panel/banc/offres_sim.php';

$l = static function (int $id, string $nom, float $q, float $pu, ?int $t = null, ?float $v = null): array {
    $piece = $t === 1 ? round($pu * $v / 100, 2) : ($t === 2 ? round($v, 2) : 0.0);
    return ['id_product' => $id, 'product_name' => $nom, 'quantity' => $q, 'unit_price' => $pu, 'tax_val_perc' => 6,
        'id_discount_type' => $t, 'discount_value' => $v, 'discount_amount' => round($piece * $q, 2), 'final_total_price' => round(($pu - $piece) * $q, 2)];
};
$E = bancOffDepart();
$E['n'] = 417;
$E['offres']['416'] = ['id' => 416, 'id_shop' => 3, 'name' => 'Lunch Cabinet Delvaux 10/12', 'description' => '24 personnes, réunion d’associés', 'id_client' => 805,
    'client' => ['id' => 805, 'is_b2b' => 1, 'company_name' => 'Cabinet Delvaux & associés', 'name' => 'Marc', 'surname' => 'Delvaux', 'tax_number' => 'BE0456112378',
        'street' => 'chaussée de Charleroi', 'street_number' => '112', 'zip' => '6041', 'city' => 'Gosselies', 'email' => 'secretariat@exemple.be', 'phone' => '+32 71 00 00 05'],
    'in_store_pickup' => 0, 'delivery_street' => 'chaussée de Charleroi 112', 'delivery_zip' => '6041', 'delivery_city' => 'Gosselies', 'delivery_cost' => 10,
    'conditions' => 'acompte de 30 % à la commande', 'event_day' => '2026-12-10T12:00', 'create_timestamp' => '2026-12-03 09:40:00', 'status' => 0, 'active' => 1,
    'products' => [$l(2300016, 'Club', 12, 5.20), $l(2300007, 'Boulette Liégoise', 8, 5.20), $l(2130002, 'Salade Italienne', 4, 10.90)]];
$E['offres']['415'] = ['id' => 415, 'id_shop' => 3, 'name' => 'Communion Dupont 13/12', 'description' => '', 'id_client' => 1007,
    'client' => ['id' => 1007, 'is_b2b' => 0, 'name' => 'Sophie', 'surname' => 'Dupont', 'city' => 'Gosselies', 'email' => 'sophie.d@exemple.be', 'phone' => '+32 470 00 00 07'],
    'in_store_pickup' => 1, 'conditions' => '', 'event_day' => '2026-12-13', 'create_timestamp' => '2026-12-04 08:55:00', 'status' => 0, 'active' => 1,
    'products' => [$l(1410004, 'Quiche Jambon & Chicons', 3, 24.90), $l(1610006, 'Croissant', 30, 1.70)]];
$E['offres']['414'] = ['id' => 414, 'id_shop' => 3, 'name' => 'Petit-déjeuner Brico 17/12', 'description' => 'accueil des fournisseurs', 'id_client' => 806,
    'client' => ['id' => 806, 'is_b2b' => 1, 'company_name' => 'Brico Gosselies', 'name' => 'Nadia', 'surname' => 'Renard', 'tax_number' => 'BE0612334455',
        'street' => 'rue de Namur', 'street_number' => '9', 'zip' => '6041', 'city' => 'Gosselies', 'email' => 'direction@exemple.be', 'phone' => '+32 71 00 00 06'],
    'in_store_pickup' => 0, 'delivery_street' => 'rue de Namur 9', 'delivery_zip' => '6041', 'delivery_city' => 'Gosselies', 'delivery_cost' => 10,
    'conditions' => '', 'event_day' => '2026-12-17T08:30', 'create_timestamp' => '2026-12-03 15:20:00', 'status' => 0, 'active' => 1,
    'products' => [$l(1610006, 'Croissant', 20, 1.70), $l(1610001, 'Croissant Amandes', 10, 2.60), $l(1600001, 'Croissant Sucré', 10, 1.80)]];
$E['offres']['409'] = ['id' => 409, 'id_shop' => 3, 'name' => 'Fin d’année Garage Lemaire', 'description' => '', 'id_client' => 807,
    'client' => ['id' => 807, 'is_b2b' => 1, 'company_name' => 'Garage Lemaire', 'name' => 'Paul', 'surname' => 'Lemaire', 'city' => 'Jumet', 'email' => 'garage@exemple.be'],
    'in_store_pickup' => 1, 'conditions' => '', 'event_day' => '2026-12-05', 'create_timestamp' => '2026-11-20 11:05:00', 'status' => 1, 'active' => 1,
    'products' => [$l(1410013, 'Quiche boeufs & curry de légumes', 4, 24.90)]];
$E['offres']['408'] = ['id' => 408, 'id_shop' => 3, 'name' => 'Réception école du Centre', 'description' => '', 'id_client' => 808,
    'client' => ['id' => 808, 'is_b2b' => 1, 'company_name' => 'École du Centre', 'name' => 'Luc', 'surname' => 'Martin', 'city' => 'Gosselies'],
    'in_store_pickup' => 1, 'conditions' => '', 'event_day' => '2026-11-28', 'create_timestamp' => '2026-11-12 14:30:00', 'status' => 0, 'active' => 0,
    'products' => [$l(1610006, 'Croissant', 60, 1.70)]];
uksort($E['offres'], static fn ($a, $b) => (int) $b <=> (int) $a);
bancOffEtat($E);
echo count($E['offres']), " offres posées au banc\n";

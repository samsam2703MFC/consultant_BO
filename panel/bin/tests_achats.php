#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des écritures, sans en-têtes déjà partis

/**
 * Tests d'Achats (panel/src/achats.php, 03/12/2026) — sans base, sans réseau.
 *
 *   php panel/bin/tests_achats.php
 *
 * La frappe (un chiffre tapé puis un clic, une TVA lettre à lettre) se joue à l'écran, à la main, au banc :
 * `node panel/bin/frappe_banc.cjs http://127.0.0.1:<port>` (décision 21 de l'audit complet) ; à relancer quand achats.js change.
 *
 * Le stock et ses états (dont le minimum de remplissage, 999/jour : « à corriger »), les jours et dates de livraison, les
 * conditions d'un fournisseur, les tarifs (en vigueur, à venir, précédent), les demandes de plus d'un mois, le besoin
 * arrondi au colis, les lignes d'une commande, d'une conversion, d'une demande, la réception, l'inventaire, les codes-barres,
 * la livraison libre ; puis les écritures, avec un TF Buddy en doublure (le compte du magasin : ce qui est envoyé, et à quel
 * chemin) et sans ce compte (refus, rien n'est envoyé).
 * Reprise de l'audit D (04/12/2026), sur les formes de réponse du Swagger de test : les frais de port par tranches
 * (`fee_amount`, `max_order_value`), le minimum qui bloque, l'inventaire comme le panel (non compté : 0 ; au scanner une
 * ligne par code), le prix du colis à la réception et la réponse de TF Buddy, la livraison libre ligne par ligne, le suivi
 * chez le fournisseur sans téléphone, l'adresse d'une pièce jointe, l'issue incertaine jamais renvoyée, le compte du
 * magasin seul et le bon pour toute écriture.
 * Lot 4, le confort (04/12/2026) : les allergènes, le stock limité du fournisseur et le produit qu'il ne propose plus, 90 jours
 * et 300 %, le changement de prix d'une notification (relu, du magasin seulement, « pris connaissance »), les contacts d'un
 * fournisseur (relus avant d'être changés, jamais leur magasin ni leur fournisseur), les colis de l'inventaire.
 */

// --- doublures -----------------------------------------------------------------------
final class Db
{
    public static function rows(string $sql, array $a = []): array { return []; }
    public static function row(string $sql, array $a = []): ?array { return null; }
    public static function exec(string $sql, array $a = []): int { return 1; }
}
/** Le compte consultant : il ne lit rien ici (tout passe par le compte du magasin), il refuse. */
final class PanelApi
{
    public static ?string $jetonImpose = null;
    public static function config(): array { return ['base' => 'https://tfb.test/api/v1']; }
    public static function configured(): bool { return true; }
    public static function sondeGet(string $p, int $t = 12): array { return ['code' => 403, 'corps' => ['description' => 'SHOP_TOKEN_REQUIRED'], 'erreur' => null]; }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { return ['code' => 403, 'data' => ['description' => 'SHOP_TOKEN_REQUIRED'], 'erreur' => null]; }
    public static function getParallele(array $c, int $n = 4, int $t = 25): array { $o = []; foreach ($c as $k => $p) { $r = tfbmAppel('GET', $p); $o[$k] = $r !== null && $r['code'] === 200 ? $r['corps'] : null; } return $o; }
    public static function binaire(string $p): array { return [404, '', 'text/plain']; }
}
/** Le compte du magasin (tfb_magasin.php) : des réponses toutes faites par « méthode chemin » ; les envois, dans l'ordre. */
$GLOBALS['jeton'] = 'j'; $GLOBALS['rep'] = []; $GLOBALS['envois'] = []; $GLOBALS['corpsTest'] = [];
function tfbmJeton(): ?string { return $GLOBALS['jeton']; }
/* La forme du vrai jeton du panel TF Buddy : l'employé dans `sub`, le magasin dans `id_shop` (core/JwtService.php). */
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3, 'panel_session_id' => 'x', 'exp' => 2000000000, 'owner_name' => 'Test', 'owner_role' => 'OWNER', 'owner_lang_code' => 'fr', 'permissions' => []];
function tfbmCharge(string $j): ?array { return $GLOBALS['charge']; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array
{
    if ($GLOBALS['jeton'] === null) { return null; }
    if ($m !== 'GET') { $GLOBALS['envois'][] = [$m . ' ' . $p, $b]; } else { $GLOBALS['lus'][] = $p; }
    $r = $GLOBALS['rep'][$m . ' ' . $p] ?? ($m === 'GET' ? [404, ['description' => 'NOT_FOUND_TEST']] : [200, ['success' => true]]);
    return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null, 'compte' => 'magasin'];
}
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return $GLOBALS['corpsTest']; }
function journalAdd(string $a, string $k, ?string $p, string $m): void {}

require __DIR__ . '/../src/clients_panel.php';
require __DIR__ . '/../src/achats.php';
require __DIR__ . '/../src/boutique_tfb.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function ecrit(string $action, array $corps): array
{
    $GLOBALS['corpsTest'] = $corps + ['shop' => 3]; $GLOBALS['envois'] = [];
    http_response_code(200);
    $r = achRoute('POST', '/dashboard/achats/' . $action);
    return [$r, http_response_code(), $GLOBALS['envois']];
}

echo "Stock\n";
$inv = [
    ['id_material' => 1, 'material_name' => 'Beurre', 'category_name' => 'Laitier', 'current_quantity' => 2, 'minimum_quantity_per_day' => 5, 'unit_name' => 'kg', 'exist_in_inventory' => 1],
    ['id_material' => 2, 'material_name' => 'Crème', 'category_name' => 'Laitier', 'current_quantity' => 0, 'minimum_quantity_per_day' => 3, 'unit_name' => 'l'],
    ['id_material' => 3, 'material_name' => 'Sucre', 'category_name' => 'Sucres', 'current_quantity' => -1.5, 'minimum_quantity_per_day' => 2, 'unit_name' => 'kg'],
    ['id_material' => 4, 'material_name' => 'Farine', 'category_name' => 'Farines', 'current_quantity' => 40, 'minimum_quantity_per_day' => 999, 'unit_name' => 'kg'],
    ['id_material' => 5, 'material_name' => 'Sel', 'category_name' => 'Sucres', 'current_quantity' => 3, 'minimum_quantity_per_day' => 0, 'unit_name' => 'kg'],
    ['id_material' => 6, 'material_name' => 'Hors stock', 'current_quantity' => 9, 'exist_in_inventory' => 0],
];
$S = achStock($inv);
$etats = array_column($S['lignes'], 'etat', 'id');
verifie('sous le minimum', $etats[1] === 'sous');
verifie('à zéro avec un minimum', $etats[2] === 'zero');
verifie('négatif', $etats[3] === 'negatif');
verifie('minimum de remplissage (999/jour) : à corriger', $etats[4] === 'faux');
verifie('sans minimum : ok', $etats[5] === 'ok');
verifie('une matière hors stock (exist_in_inventory = 0) est laissée', !isset($etats[6]));
verifie('négatif en tête, ok en dernier', $S['lignes'][0]['id'] === 3 && end($S['lignes'])['id'] === 5);
verifie('les comptes', $S['compte'] === ['tout' => 5, 'sous' => 3, 'zero' => 2, 'faux' => 1], json_encode($S['compte']));
verifie('sans catégorie', achStockLigne(['id_material' => 9])['cat'] === 'Sans catégorie');

echo "Jours et dates de livraison\n";
verifie('jours en texte', achJours('2, 4,5') === [2, 4, 5]);
verifie('jours en {id}, 0 = dimanche, doublons et hors plage', achJours([['id' => 1], 0, 4, 4, 9]) === [1, 4, 7]);
$jeudi = new DateTimeImmutable('2026-12-03 15:00');
verifie('délai de 24 h, livraisons lundi et jeudi', achDatesLivraison([1, 4], 24, $jeudi, 3) === ['2026-12-07', '2026-12-10', '2026-12-14']);
verifie('sans jours connus : tous les jours', achDatesLivraison([], 0, $jeudi, 2) === ['2026-12-03', '2026-12-04']);
// La forme d'order-config (Swagger de test) : `tiers` {tier_order, min_order_value, max_order_value, fee_amount} ; son
// `delivery_terms` est celui d'un autre magasin : les jours et le délai viennent de delivery-terms du magasin.
$c = achConditions(['min_order_value' => '150', 'currency_code' => 'EUR', 'delivery_terms' => ['delivery_days' => '1', 'lead_time_hours' => 2], 'tiers' => [
    ['tier_order' => 2, 'min_order_value' => 150, 'max_order_value' => 300, 'fee_amount' => '8.00'],
    ['tier_order' => 1, 'min_order_value' => 0, 'max_order_value' => 150, 'fee_amount' => '15.00']]], ['delivery_days' => '2,5', 'lead_time_hours' => 48]);
verifie('conditions : jours et délai du magasin, pas ceux d’order-config', $c['jours'] === [2, 5] && $c['delai'] === 48 && $c['minimum'] === 150.0);
verifie('E1 : les tranches lues sous fee_amount et max_order_value, rangées', $c['paliers'] === [['des' => 0.0, 'jusque' => 150.0, 'frais' => 15.0], ['des' => 150.0, 'jusque' => 300.0, 'frais' => 8.0]], json_encode($c['paliers']));
verifie('freight_cost (new_by_supplier) lu aussi', achConditions(['tiers' => [['min_order_value' => 0, 'freight_cost' => '12.5']]], null)['paliers'][0]['frais'] === 12.5);
verifie('frais de port : la tranche du sous-total', achFraisPort($c, 100) === 15.0 && achFraisPort($c, 150) === 8.0 && achFraisPort($c, 299.99) === 8.0);
verifie('frais de port : au-delà des tranches offerts ; rien commandé ou rien dit : null', achFraisPort($c, 300) === 0.0 && achFraisPort($c, 0) === null && achFraisPort(achConditions(null, null), 50) === null);
verifie('sous le minimum : ce qui manque', achManqueMinimum($c, 120) === 30.0 && achManqueMinimum($c, 150) === 0.0 && achManqueMinimum(achConditions(null, null), 5) === 0.0);
verifie('conditions vides : le fournisseur', achConditions(null, null, ['delivery_day_numbers' => [3], 'lead_time_hours' => 12])['jours'] === [3]);

echo "Tarifs\n";
$T = achTarifs([
    ['product_id' => 7, 'name' => 'Beurre AOP', 'sku' => 'B1', 'valid_from' => '2026-01-01', 'price_net' => '10'],
    ['product_id' => 7, 'name' => 'Beurre AOP', 'sku' => 'B1', 'valid_from' => '2026-09-01', 'price_net' => '11.5'],
    ['product_id' => 7, 'name' => 'Beurre AOP', 'sku' => 'B1', 'valid_from' => '2027-01-01', 'price_net' => '12'],
    ['product_id' => 8, 'name' => 'Amandes', 'valid_from' => '2027-02-01', 'price_net' => '20'],
    ['name' => 'sans clé'],
], '2026-12-03');
verifie('triés par nom, sans la ligne sans clé', array_column($T, 'nom') === ['Amandes', 'Beurre AOP']);
verifie('le prix en vigueur', $T[1]['actuel']['prix'] === 11.5 && $T[1]['actuel']['le'] === '2026-09-01');
verifie('le prix précédent', $T[1]['precedent']['prix'] === 10.0);
verifie('à venir', count($T[1]['avenir']) === 1 && $T[1]['avenir'][0]['prix'] === 12.0);
verifie('rien en vigueur encore', $T[0]['actuel'] === null && $T[0]['precedent'] === null && count($T[0]['avenir']) === 1);

// Le colis qui change (audit fonctionnel du 04/12/2026, 6, bloquant 3 ; le cas réel du fournisseur 700 : 16 pièces à
// 44,13 €, puis 8 à 22,06 € — même prix à la pièce) : la variation se compte au prix à l'unité, pas au prix du colis.
$T = achTarifs([
    ['product_id' => 9, 'name' => 'Casarecce', 'sku' => 'C1', 'valid_from' => '2026-07-29', 'price_net' => '44.13', 'package_size' => 16, 'package_unit' => 'pcs', 'vat_rate' => 6],
    ['product_id' => 9, 'name' => 'Casarecce', 'sku' => 'C1', 'valid_from' => '2026-08-22', 'price_net' => '22.06', 'package_size' => 8, 'package_unit' => 'pcs', 'vat_rate' => 6],
    ['product_id' => 10, 'name' => 'Lait', 'sku' => 'L1', 'valid_from' => '2026-09-01', 'price_net' => '12.60', 'package_size' => 12, 'package_unit' => 'l', 'vat_rate' => 6],
    ['product_id' => 10, 'name' => 'Lait', 'sku' => 'L1', 'valid_from' => '2027-01-01', 'price_net' => '6.68', 'package_size' => 6, 'package_unit' => 'l', 'vat_rate' => 6],
    ['product_id' => 11, 'name' => 'Sucre', 'sku' => 'S1', 'valid_from' => '2026-01-01', 'price_net' => '20', 'vat_rate' => 6],
    ['product_id' => 11, 'name' => 'Sucre', 'sku' => 'S1', 'valid_from' => '2026-06-01', 'price_net' => '22', 'vat_rate' => 6],
], '2026-12-03');
$P = array_column($T, null, 'nom');
verifie('colis changé : le colis et le prix à l’unité sont ceux du prix en vigueur, pas de la 1re ligne', $P['Casarecce']['colis'] === 8.0 && $P['Casarecce']['actuel']['unitaire'] === 2.7575, json_encode($P['Casarecce']));
verifie('colis changé (16 → 8 pièces, même prix à la pièce) : −0,02 %, pas −50 %', abs($P['Casarecce']['variation']) < 0.05 && $P['Casarecce']['histoire'][1]['variation'] === $P['Casarecce']['variation'], json_encode($P['Casarecce']['variation']));
verifie('colis à venir plus petit (12 → 6 l), 6 % plus cher au litre : +6 %, pas −47 %', abs($P['Lait']['variationAvenir'] - 6.03) < 0.01 && $P['Lait']['colis'] === 12.0, json_encode($P['Lait']['variationAvenir']));
verifie('sans taille de colis : le prix du colis (+10 %)', $P['Sucre']['variation'] === 10.0 && $P['Sucre']['colis'] === null && $P['Sucre']['actuel']['unitaire'] === null);
verifie('variation : une taille d’un côté seulement → rien ; prix nul → rien', achVariation(['prix' => 10.0, 'colis' => 5.0], ['prix' => 12.0, 'colis' => null]) === null
    && achVariation(['prix' => 0.0, 'colis' => null], ['prix' => 12.0, 'colis' => null]) === null && achVariation(null, ['prix' => 1.0, 'colis' => null]) === null);
// La matière de la franchise (audit fonctionnel du 04/12/2026, 6, « Différent » 2) : `franchisee_material_name` du tarif ; la
// jointure de TF Buddy rend le même prix une fois par matière reliée, il n'entre qu'une fois.
$T = achTarifs([
    ['product_id' => 12, 'name' => 'SPAGHETTI', 'sku' => 'P1', 'valid_from' => '2026-07-29', 'price_net' => '44.13', 'package_size' => 16, 'franchisee_material_name' => 'Casarecce'],
    ['product_id' => 12, 'name' => 'SPAGHETTI', 'sku' => 'P1', 'valid_from' => '2026-07-29', 'price_net' => '44.13', 'package_size' => 16, 'franchisee_material_name' => 'Spaghetti'],
    ['product_id' => 12, 'name' => 'SPAGHETTI', 'sku' => 'P1', 'valid_from' => '2026-08-22', 'price_net' => '45', 'package_size' => 16, 'franchisee_material_name' => 'Casarecce'],
], '2026-12-03');
verifie('« Différent » 2 : les matières de la franchise du produit, chacune une fois', $T[0]['matieres'] === ['Casarecce', 'Spaghetti'], json_encode($T[0]['matieres']));
verifie('« Différent » 2 : un prix rendu deux fois (deux matières reliées) n’entre qu’une fois', count($T[0]['histoire']) === 2 && $T[0]['precedent']['prix'] === 44.13 && abs($T[0]['variation'] - 1.97) < 0.01, json_encode($T[0]['histoire']));
// Le PDF du tarif lit la même variation (achDocTarif).
$GLOBALS['rep']['GET /material-suppliers/700/price-lists/global/schedule?include_history=1'] = [200, ['data' => [
    ['product_id' => 9, 'name' => 'Casarecce', 'sku' => 'C1', 'valid_from' => '2026-07-29', 'price_net' => '44.13', 'package_size' => 16, 'package_unit' => 'pcs', 'vat_rate' => 6],
    ['product_id' => 9, 'name' => 'Casarecce', 'sku' => 'C1', 'valid_from' => '2026-08-22', 'price_net' => '22.06', 'package_size' => 8, 'package_unit' => 'pcs', 'vat_rate' => 6],
    ['product_id' => 10, 'name' => 'Lait', 'sku' => 'L1', 'valid_from' => '2026-01-01', 'price_net' => '12.00', 'package_size' => 12, 'package_unit' => 'l', 'vat_rate' => 6],
    ['product_id' => 10, 'name' => 'Lait', 'sku' => 'L1', 'valid_from' => '2026-09-01', 'price_net' => '6.60', 'package_size' => 6, 'package_unit' => 'l', 'vat_rate' => 6],
    ['product_id' => 10, 'name' => 'Lait', 'sku' => 'L1', 'valid_from' => '2099-01-01', 'price_net' => '7.00', 'package_size' => 4, 'package_unit' => 'l', 'vat_rate' => 6]]]];
$doc = achDocTarif(3, 700, ['nom' => 'Centrale', 'adresse' => '', 'email' => '', 'tel' => ''], ['nom' => 'Magasin']);
$h = html_entity_decode(strip_tags((string) ($doc['html'] ?? '')), ENT_QUOTES, 'UTF-8');
verifie('PDF du tarif : pas de −50 % pour un colis qui change, +10 % au litre pour le lait', $doc !== null && !str_contains($h, '50,0') && str_contains($h, "+10,0\u{00A0}%") && str_contains($h, "colis de 4\u{00A0}l"), mb_substr(preg_replace('/\s+/', ' ', $h), 0, 600));

echo "Les saisies de l'écran (achats.js)\n";
// Audit fonctionnel du 04/12/2026, 6, bloquants 1, 2 et 4 : une photo du code comptait deux colis, une photo hors produit
// deux vignettes (le même fichier lu sur « input » puis « change ») ; la recherche ne gardait que la 1re lettre (son
// « change », au remplacement du champ, relançait le rendu). Les écouteurs et la garde de la recherche sont pris tels
// quels dans achats.js et joués par node sur des champs simulés.
$js = (string) file_get_contents(__DIR__ . '/../public/dashboard/achats.js');
$okG = preg_match('/const unGeste = [^\n]+;/', $js, $g) === 1;
$okL = preg_match("/st\.el\.addEventListener\('input'[^\n]+/", $js, $l) === 1;
$okQ = preg_match("/if \(t\.id === 'ach-q'\)[^\n]+/", $js, $q) === 1;
$node = trim((string) shell_exec('command -v node 2>/dev/null'));
verifie('achats.js : les écouteurs, la garde de la recherche et node trouvés', $okG && $okL && $okQ && $node !== '');
if ($okG && $okL && $okQ && $node !== '') {
    $f = tempnam(sys_get_temp_dir(), 'achjs') . '.cjs';
    file_put_contents($f, $g[0] . "\n" . <<<'JS'
const L = {}, appels = [];
let rendus = 0; const rendre = () => { rendus++; };
const st = { el: { addEventListener: (t, fn) => { (L[t] = L[t] || []).push(fn); } }, q: '' };
function saisie(ev) { const t = ev.target; QGARDE appels.push(ev.type + ':' + (t.dataset.champ || t.id)); }
LIGNE
const geste = (t) => { appels.length = 0; rendus = 0; for (const ty of ['input', 'change']) { (L[ty] || []).forEach(fn => fn({ type: ty, target: t })); } return { appels: appels.slice(), rendus }; };
const champ = (o) => Object.assign({ dataset: {}, id: '', value: '' }, o);
console.log(JSON.stringify({
  photoCode: geste(champ({ type: 'file', dataset: { champ: 'photoCode' } })),
  hpPhoto: geste(champ({ type: 'file', dataset: { champ: 'hpPhoto' } })),
  liste: geste(champ({ tagName: 'SELECT', type: 'select-one', dataset: { champ: 'four' } })),
  caseACocher: geste(champ({ type: 'checkbox', dataset: { champ: 'x' } })),
  date: geste(champ({ type: 'date', dataset: { champ: 'nvDebut' } })),
  nombre: geste(champ({ type: 'number', dataset: { champ: 'compte' } })),
  recherche: geste(champ({ type: 'search', id: 'ach-q', value: 'sucre' })), q: st.q,
}));
JS);
    $src = str_replace(['QGARDE', 'LIGNE'], [$q[0], $l[0]], (string) file_get_contents($f));
    file_put_contents($f, $src);
    $out = json_decode((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($f) . ' 2>&1'), true);
    @unlink($f);
    verifie('photo du code : un seul passage (« change »), un seul code', ($out['photoCode']['appels'] ?? null) === ['change:photoCode'], json_encode($out));
    verifie('photo hors produit : un seul passage, une seule vignette', ($out['hpPhoto']['appels'] ?? null) === ['change:hpPhoto']);
    verifie('liste et case à cocher : lues une fois, au « change »', ($out['liste']['appels'] ?? null) === ['change:four'] && ($out['caseACocher']['appels'] ?? null) === ['change:x']);
    verifie('date et nombre : la frappe et la validation, comme avant', ($out['date']['appels'] ?? null) === ['input:nvDebut', 'change:nvDebut'] && ($out['nombre']['appels'] ?? null) === ['input:compte', 'change:compte']);
    verifie('recherche : rendue une fois, à la frappe ; son « change » ne relance rien', ($out['recherche']['rendus'] ?? null) === 1 && ($out['q'] ?? null) === 'sucre' && ($out['recherche']['appels'] ?? null) === []);
}

echo "Demandes d'achat\n";
$dem = [['id' => 1, 'created_at' => '2026-10-01 08:00', 'status' => 'PENDING'], ['id' => 2, 'created_at' => '2026-11-20', 'status' => 'PENDING'],
    ['id' => 3, 'created_at' => '2026-09-01', 'status' => 'REALISED'], ['id' => 4, 'le' => '2026-10-15', 'statut' => 'pending']];
verifie('plus d’un mois, en attente', achVieilles($dem, $jeudi) === [1, 4]);
verifie('une demande lue', achDemande(['id' => 5, 'employee' => ['name' => 'Ana', 'surname' => 'B'], 'status' => 'pending', 'materials' => [1, 2]])['par'] === 'Ana B');

echo "Besoin et commande\n";
$B = achBesoin([
    ['id_material' => 1, 'material_name' => 'Beurre', 'category_name' => 'Laitier', 'qty_to_order' => 11, 'default_pack' => ['package_size_in_base_unit' => 5, 'pack_price_net' => 40], 'supplier_sku' => 'B1', 'catalog_position_id' => 77, 'id_unit' => 2, 'vat_rate' => 6, 'base_unit_price_net' => 8, 'minimum_quantity' => 7, 'in_stock_quantity' => 2],
    ['id_material' => 2, 'material_name' => 'Farine', 'category_name' => 'Farines', 'qty_to_order' => 900, 'minimum_quantity' => 6993],
    ['id_material' => 3, 'material_name' => 'Œufs', 'qty_to_order' => 0, 'pack' => ['pack_size' => 30]],
    ['id_material' => 4, 'material_name' => 'Sel', 'category_name' => 'Laitier', 'qty_to_order' => 2.5, 'base_unit_price_net' => 1.2],
    ['material_name' => 'sans id'],
], [], 7);
$par = array_column($B, null, 'id');
verifie('arrondi au colis (11 kg en colis de 5 → 3)', $par[1]['propose'] === 3 && $par[1]['prixColis'] === 40.0);
verifie('minimum de remplissage écarté (6 993 / 7 jours ≥ 500)', $par[2]['faux'] && $par[2]['propose'] === 0);
verifie('le minimum par jour fourni prime', !achBesoin([['id_material' => 2, 'qty_to_order' => 5, 'minimum_quantity' => 6993]], [2 => 3])[0]['faux']);
verifie('sans colis : à l’unité, prix du colis = prix unitaire', $par[4]['sansColis'] && $par[4]['propose'] === 3 && $par[4]['prixColis'] === 1.2);
verifie('sans catégorie en dernier, la ligne sans id laissée', count($B) === 4 && end($B)['id'] === 3);
[$items, $inc] = achCommandeItems($B, [1 => 2, 4 => 0, 99 => 1]);
verifie('commande : une ligne, l’inconnue signalée', count($items) === 1 && $inc === [99]);
verifie('commande : colis, prix, SKU, position, unité relus', $items[0] === ['id_material' => 1, 'supplier_sku' => 'B1', 'catalog_product_id' => 77, 'material_name' => 'Beurre',
    'pack_quantity' => 2, 'pack_size_in_base_unit' => 5.0, 'id_unit' => 2, 'pack_price_net' => 40.0], json_encode($items[0]));
[$conv] = achConversionItems($B, [1 => 2]);
verifie('conversion : position du catalogue et TVA', $conv[0]['catalog_position_id'] === 77 && $conv[0]['vat_rate'] === 6.0);
$D = achDemandeItems($B, [1 => 2, 99 => 4]);
verifie('demande : quantité en unité de base, TTC', count($D) === 1 && $D[0]['qty_to_order'] === 10.0 && $D[0]['base_unit_price_gross'] === 8.48 && $D[0]['total_value_gross'] === 84.8, json_encode($D));
// Les commandes des clients (décision du 04/12/2026, audit part 6, D11) : lues dans `stock-minimum-items`, rendues sous le
// besoin, reprises dans la demande (comme le panel) ; `markup_qty` reste à 0 ; absentes ou négatives : 0.
$Bc = achBesoin([['id_material' => 5, 'material_name' => 'Œufs', 'qty_to_order' => 90, 'order_by_client' => 60, 'pack' => ['pack_size' => 30]],
    ['id_material' => 6, 'material_name' => 'Lait', 'qty_to_order' => 4, 'order_by_client' => -2], ['id_material' => 7, 'material_name' => 'Sel', 'qty_to_order' => 1]], [], 7);
$pc = array_column($Bc, null, 'id');
verifie('besoin : les commandes clients lues (60), absentes ou négatives : 0', $pc[5]['clients'] === 60.0 && $pc[6]['clients'] === 0.0 && $pc[7]['clients'] === 0.0 && $par[1]['clients'] === 0.0, json_encode($pc));
$Dc = achDemandeItems($Bc, [5 => 3, 7 => 1]);
verifie('demande : order_by_client de TF Buddy, markup_qty à 0', $Dc[0]['order_by_client'] === 60.0 && $Dc[0]['markup_qty'] === 0 && $Dc[1]['order_by_client'] === 0.0 && $D[0]['order_by_client'] === 0.0, json_encode($Dc));

echo "Réception\n";
$L = [achLigneEnRoute(['line_key' => 'L1', 'id_material' => 1, 'material_name' => 'Beurre', 'ordered_qty' => 4, 'in_transit_qty' => 4, 'pack_size_in_base_unit' => 5, 'pack_price_net' => 40]),
    achLigneEnRoute(['id_material' => 2, 'material_name' => 'Crème', 'pack_quantity' => 3, 'in_transit_qty' => 2])];
$R = achReceptionCorps(['id' => 501, 'shipment_revision' => 2], $L, ['L1' => 3], '2026-12-03T09:30', false);
verifie('livré saisi, écart compté', $R['materials'][0]['delivered_pack_qty'] === 3 && $R['materials'][0]['pack_diff_qty'] === -1);
verifie('non saisi : ce qui est en route', $R['materials'][1]['delivered_pack_qty'] === 2 && $R['materials'][1]['line_key'] === null && $R['materials'][1]['pack_diff_qty'] === -1);
verifie('révision de l’envoi et date', $R['shipment_revision'] === 2 && $R['delivered_on'] === '2026-12-03T09:30' && $R['confirm_exclude_unmapped_products'] === false);
verifie('clé m{id} sans clé de ligne', achReceptionCorps(['id' => 1], [$L[1]], ['m2' => 3], 'x', true)['materials'][0]['delivered_pack_qty'] === 3);
$Mx = [1 => ['source' => 'libre', 'prixConseille' => 0.0085], 2 => ['source' => 'centrale', 'prixConseille' => 1.0]];
verifie('prix géré : prix conseillé × colis, × 1000 en kg', achPrixGere($Mx[1], 5, 'kg') === 42.5 && achPrixGere($Mx[1], 500, 'g') === 4.25 && achPrixGere($Mx[2], 5, 'kg') === null && achPrixGere(null, 5, 'kg') === null);
$LP = achLignesPrix(['shipment_revision' => 0], [array_merge($L[0], ['unite' => 'kg']), $L[1]], $Mx);
verifie('§7 : prix géré imposé, sinon modifiable avant révision', $LP[0]['prixGere'] === 42.5 && $LP[0]['prixColis'] === 42.5 && !$LP[0]['prixModifiable'] && $LP[1]['prixModifiable'], json_encode($LP));
verifie('§7 : envoi révisé, rien ne se modifie', !achLignesPrix(['shipment_revision' => 2], [$L[1]], [])[0]['prixModifiable']);
$RP = achReceptionCorps(['id' => 501, 'shipment_revision' => 0], $LP, [], 'x', false, ['L1' => 1, 'm2' => 7.5]);
verifie('§7 : le prix saisi part seulement sur une ligne modifiable', $RP['materials'][0]['pack_price'] === 42.5 && $RP['materials'][1]['pack_price'] === 7.5, json_encode($RP['materials']));
$rep = achReceptionReponse(['data' => ['success_insert_delivery' => true, 'success_recalculate_costs' => false, 'excluded_unmapped_products' => [['supplier_sku' => 'S1', 'name' => 'Vanille']]]]);
verifie('§8 : la réponse de TF Buddy (recalcul, produits laissés de côté)', $rep === ['recalcul' => false, 'exclus' => ['Vanille']], json_encode($rep));
verifie('§8 : une réponse muette ne dit rien', achReceptionReponse(null) === ['recalcul' => null, 'exclus' => []]);

echo "Inventaire\n";
$E = achInventaireElements($S['lignes'], [1 => 4, 2 => 0, 6 => 2, 7 => 0]);
$q = array_column($E, 'counted_quantity_in_base_unit', 'id_material');
verifie('compté : la quantité saisie ; un 0 compté met à zéro', $q[1] === 4.0 && $q[2] === 0.0);
verifie('E4 : pas compté, mis à 0 comme le panel', $q[3] === 0.0 && $q[4] === 0.0 && $q[5] === 0.0 && count($E) === 5, json_encode($q));
$E2 = array_column(achInventaireElements($S['lignes'], [1 => 4, 6 => 2, 7 => 0, 8 => 1], [6, 7]), 'counted_quantity_in_base_unit', 'id_material');
verifie('§12 : hors stock compté au-dessus de 0 s’ajoute ; à 0 ou inconnu, non', ($E2[6] ?? null) === 2.0 && !isset($E2[7]) && !isset($E2[8]), json_encode($E2));
verifie('les non comptées se comptent', achNonComptees($S['lignes'], [1 => 4, 2 => 0]) === 3);
verifie('les comptés : nombres seulement, formes liste ou objet', achComptes(['1' => '2.5', '2' => 'x', '3' => -1, ['id' => 4, 'qte' => 0]]) === [1 => 2.5, 4 => 0.0]);
// La forme de verify-codes (Swagger de test) : un code une fois, `quantity` le nombre de colis lus.
$VC = [['id_package' => 8211, 'id_material' => 1, 'package_size_in_base_unit' => 5, 'id_unit' => 2, 'quantity' => 2, 'code' => '541', 'group_key' => '1|5', 'material_name' => 'Beurre'],
    ['id_package' => 8212, 'id_material' => 1, 'package_size_in_base_unit' => 1, 'id_unit' => 2, 'quantity' => 1, 'code' => '542', 'group_key' => '1|1', 'material_name' => 'Beurre'],
    ['id_material' => 0, 'code' => 'x']];
$C = achCodes($VC);
verifie('codes-barres réunis par matière (nom, colis × taille)', count($C) === 1 && $C[0]['nom'] === 'Beurre' && $C[0]['colis'] === 3.0 && $C[0]['quantite'] === 11.0 && $C[0]['codes'] === ['541', '542'], json_encode($C));
$SE = achScannerElements($VC);
verifie('E3 : au scanner, une ligne par code, au format du panel', count($SE) === 2 && $SE[0] === ['code' => '541', 'id_package' => 8211, 'id_material' => 1, 'name' => 'Beurre', 'package_size_in_base_unit' => 5.0,
    'id_unit' => 2, 'quantity' => 2.0, 'total_quantity_in_base_unit' => 10.0], json_encode($SE));
// « Différent » 5 : `total_quantity` de verify-codes, quand TF Buddy le rend (tfb-panel scanner.twig le reprend : un poids
// variable n'est pas colis × taille) ; sinon colis × taille.
$VP = [['id_package' => 8213, 'id_material' => 9, 'package_size_in_base_unit' => 5, 'id_unit' => 2, 'quantity' => 2, 'total_quantity' => 9.4, 'code' => '543', 'material_name' => 'Fromage à la coupe'],
    ['id_package' => 8214, 'id_material' => 9, 'package_size_in_base_unit' => 5, 'id_unit' => 2, 'quantity' => 1, 'total_quantity' => null, 'code' => '544', 'material_name' => 'Fromage à la coupe']];
$SP = achScannerElements($VP); $CP = achCodes($VP);
verifie('« Différent » 5 : le total de verify-codes repris (9,4, pas 10) ; sans lui, colis × taille', $SP[0]['total_quantity_in_base_unit'] === 9.4 && $SP[1]['total_quantity_in_base_unit'] === 5.0
    && $CP[0]['quantite'] === 14.4 && $CP[0]['colis'] === 3.0, json_encode([$SP, $CP]));

echo "Livraison libre\n";
$M = [['id' => 1, 'nom' => 'Beurre', 'source' => 'libre', 'idUnite' => 2, 'unite' => 'kg', 'prixConseille' => null], ['id' => 2, 'nom' => 'Farine', 'source' => 'centrale', 'idUnite' => 2, 'unite' => 'kg'],
    ['id' => 3, 'nom' => 'Lait', 'source' => 'libre', 'idUnite' => 4, 'unite' => 'l', 'prixConseille' => 0.001]];
$FL = [13 => 'Métro', 14 => 'Primeurs']; $UN = [2 => 'kg', 3 => 'g', 4 => 'l', 5 => 'pcs'];
[$LL, $refus] = achLivraisonLibreItems([
    ['matiere' => 1, 'colis' => 2, 'taille' => 5, 'prix' => 3.2, 'commentaire' => ' ok ', 'unite' => 3, 'date' => '2026-12-01'],
    ['matiere' => 2, 'colis' => 1, 'taille' => 1, 'prix' => 1],
    ['matiere' => 1, 'colis' => 0, 'taille' => 1, 'prix' => 1],
    ['matiere' => 3, 'colis' => 1, 'taille' => 2, 'prix' => 99, 'fournisseur' => 14],
    ['matiere' => 1, 'colis' => 1, 'taille' => 1, 'prix' => 1, 'unite' => 5],
    ['matiere' => 1, 'colis' => 1, 'taille' => 1, 'prix' => 1, 'fournisseur' => 99],
    ['matiere' => 1, 'colis' => 1, 'taille' => 1, 'prix' => 1, 'date' => '2099-01-01']], $M, $FL, $UN, '2026-12-03', 13);
verifie('E5 : commentaire, fournisseur, date et unité par ligne', count($LL) === 2 && $LL[0]['comment'] === 'ok' && $LL[0]['id_supplier'] === 13 && $LL[0]['supplier_name'] === 'Métro'
    && $LL[0]['delivery_date'] === '2026-12-01' && $LL[0]['id_unit'] === 3 && $LL[0]['unit_name'] === 'g' && $LL[0]['material_name'] === 'Beurre' && $LL[0]['source_price'] === 3.2, json_encode($LL));
verifie('§9 : le prix géré est imposé (le prix saisi est ignoré)', $LL[1]['id_supplier'] === 14 && $LL[1]['source_price'] === 2.0 && $LL[1]['delivery_date'] === '2026-12-03', json_encode($LL[1]));
verifie('refusées : centrale, unité d’une autre famille, fournisseur pas libre, date à venir', count($refus) === 4 && str_contains($refus[0], 'ligne 2') && str_contains($refus[1], 'unité')
    && str_contains($refus[2], 'fournisseur') && str_contains($refus[3], 'à venir'), json_encode($refus));
verifie('§10 : la TVA lue comme VIES l’attend', achTva('be 0123.456.789') === 'BE0123456789' && achTva('123456789') === 'BE0123456789' && achTva('xx') === null);

echo "Suivi chez le fournisseur, pièces jointes
";
$X = achExecution(['supplier_fulfillment_status' => 'REJECTED', 'reason' => 'Rupture', 'dates' => ['rejected_at' => '2026-12-02 10:00:00'],
    'comparison' => ['items' => [['material_name' => 'Beurre', 'supplier_sku' => 'B1', 'final_pack_quantity' => 2, 'difference' => -1, 'reason' => 'stock']], 'totals' => ['ordered_net' => 120, 'final_net' => 80, 'difference_net' => -40]],
    'transport' => ['carrier_name' => 'Trans', 'carrier_driver_name' => 'Luc', 'carrier_driver_phone' => '+32 470 00 00 00', 'contact_phone' => '+32 2', 'contact_name' => 'Ana', 'vehicle_registration_number' => '1-ABC-123', 'planned_delivery_date' => '2026-12-05']],
    ['data' => [['id' => 7, 'type' => 'invoice', 'number' => 'F-1', 'created_at' => '2026-12-02', 'url' => 'https://x.example/f.pdf']]], ['status' => 'missing', 'missing' => ['signature']]);
$xj = json_encode($X);
verifie('§5 : l’état, le motif, la comparaison, les totaux', $X['statut'] === 'REJECTED' && $X['motif'] === 'Rupture' && $X['refusee'] === '2026-12-02 10:00' && $X['changements'][0]['ecart'] === -1.0 && $X['totaux']['ecart'] === -40.0, $xj);
verifie('§5 : le transport sans téléphone ni contact', $X['transport']['chauffeur'] === 'Luc' && !str_contains($xj, '+32') && !str_contains($xj, 'Ana'), $xj);
verifie('§6 : les documents sans leur adresse, le CMR et ce qui manque', $X['documents'] === [['id' => 7, 'type' => 'invoice', 'numero' => 'F-1', 'nom' => 'Facture', 'le' => '2026-12-02']] && $X['cmr'] === ['statut' => 'MISSING', 'manque' => ['signature']], $xj);
verifie('§16 : une adresse de pièce jointe : https et un hôte nommé seulement', achUrlSure('https://s3.example.com/a?sig=1') !== null && achUrlSure('http://s3.example.com/a') === null
    && achUrlSure('https://127.0.0.1/a') === null && achUrlSure('https://localhost/a') === null && achUrlSure('https://u:p@s3.example.com/a') === null && achUrlSure('javascript:alert(1)') === null);
$K = achComplement(['id' => 31, 'reference' => 'SUP-1', 'supplier_name' => 'SLFood', 'status' => 'new', 'id_shop' => 3, 'products' => [['name' => 'Gobelets', 'sku' => 'G1', 'quantity' => 2, 'pack_quantity' => 2, 'pack_price_net' => 4.5]]]);
verifie('§4 : une commande complémentaire lue', $K['id'] === 31 && $K['cle'] === 'SUP-1' && $K['statut'] === 'NEW' && $K['valeur'] === 9.0 && $K['lignes'][0]['nom'] === 'Gobelets', json_encode($K));

echo "Écritures sans le compte du magasin\n";
$GLOBALS['jeton'] = null;
foreach (['commander' => ['fournisseur' => 11, 'lignes' => [1 => 2], 'livraison' => '2099-01-01'], 'receptionner' => ['id' => 501], 'inventaire' => ['comptes' => [1 => 2]],
    'livraison-libre' => ['fournisseur' => 13], 'inventaire-annuler' => [], 'archiver' => ['id' => 501], 'complement-archiver' => ['id' => 31], 'fournisseur-libre' => ['nom' => 'X', 'tva' => 'BE0123456789'],
    'fournisseur-tva' => ['tva' => 'BE0123456789'], 'minimum' => ['matiere' => 4, 'minimum' => 3], 'codes' => ['codes' => ['541']], 'inventaire-modifier' => ['id' => 3, 'type' => 'SCANNER', 'codes' => ['541']],
    'hors-produit' => ['fournisseur' => 11, 'motif' => 'late_delivery'], 'demande-cloturer' => ['id' => 1]] as $a => $corps) {
    [$r, $code, $env] = ecrit($a, $corps);
    verifie($a . ' : refusé (403), rien n’est envoyé', $code === 403 && ($r['magasin'] ?? null) === false && $env === [], json_encode([$code, $r]));
}
$GLOBALS['jeton'] = 'j';
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 4];
[$r, $code, $env] = ecrit('minimum', ['matiere' => 4, 'minimum' => 3]);
verifie('le compte d’un autre magasin : refusé avant l’appel', $code === 403 && $env === [] && str_contains((string) ($r['error'] ?? $r['texte'] ?? ''), 'autre magasin'), json_encode([$code, $r]));
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3];

echo "Écritures avec le compte du magasin\n";
$GLOBALS['rep'] = [
    'GET /shops/3/material-inventory' => [200, ['data' => $inv]],
    'GET /shops/3/suppliers/11/stock-minimum-items?period_days=7&beginning_of_period=2026-12-03&sales_forecast=0' => [200, ['data' => []]],
    'GET /shops/3/material-requisitions?status=PENDING' => [200, ['data' => array_merge($dem, [['id' => 9, 'created_at' => '2026-01-01', 'status' => 'PENDING', 'id_shop' => 4]])]],
    'GET /orders/77' => [200, ['data' => ['id' => 77, 'id_shop' => 4]]],
    'POST /shops/3/material-requisitions' => [200, ['success' => false, 'code' => 422]],
];
$GLOBALS['rep']['GET /shops/3/materials'] = [200, ['data' => [['id' => 1, 'name' => 'Beurre', 'unit_name' => 'kg'], ['id' => 6, 'name' => 'Pistaches', 'unit_name' => 'kg', 'id_unit' => 2]]]];
$GLOBALS['rep']['POST /shops/3/materials/stocktakings'] = [201, ['status' => 'success', 'message' => 'ok', 'inserted_id' => 88]];
[$r, $code, $env] = ecrit('inventaire', ['comptes' => [1 => 4, 2 => 0, 6 => 1.5]]);
$el = array_column($env[0][1]['elements'] ?? [], 'counted_quantity_in_base_unit', 'id_material');
verifie('inventaire : avec l’employé, toutes les matières du stock, les non comptées à 0, la hors stock comptée', $code === 200 && $r['ok'] && $env[0][0] === 'POST /shops/3/materials/stocktakings'
    && $env[0][1]['id_employee'] === 57 && $env[0][1]['type'] === 'MANUAL' && count($el) === 6 && $el[3] === 0.0 && $el[6] === 1.5 && $r['id'] === 88 && $r['aZero'] === 3, json_encode([$code, $r, $el]));
$GLOBALS['rep']['POST /shops/3/materials/stocktakings/verify-codes'] = [200, ['data' => $VC]];
[$r, $code, $env] = ecrit('inventaire', ['type' => 'SCANNER', 'codes' => ['541', '541', '542'], 'comptes' => [1 => 999]]);
verifie('E3 : au scanner, les codes relus par TF Buddy, une ligne par code, rien de l’écran que les codes', $code === 200 && array_column($env, 0) === ['POST /shops/3/materials/stocktakings/verify-codes', 'POST /shops/3/materials/stocktakings']
    && $env[0][1] === ['541', '541', '542'] && $env[1][1]['type'] === 'SCANNER' && $env[1][1]['elements'] === $SE, json_encode($env));
[$r, $code, $env] = ecrit('codes', ['codes' => ['541', '999']]);
verifie('codes : les matières, les lignes, les inconnus', $r['ok'] && count($r['lignes']) === 2 && $r['inconnus'] === ['999'] && $r['matieres'][0]['quantite'] === 11.0, json_encode($r));
$GLOBALS['rep']['GET /shops/3/materials/stocktakings'] = [200, ['data' => [['id' => 90, 'created_at' => '2026-12-04 08:00:00', 'id_shop' => 3, 'type' => 'SCANNER'], ['id' => 88, 'created_at' => '2026-12-01 08:00:00', 'id_shop' => 3]]]];
[$r, $code, $env] = ecrit('inventaire-modifier', ['id' => 90, 'type' => 'MANUAL', 'comptes' => [1 => 2]]);
verifie('§13 : modifier un inventaire saisi : refusé (TF Buddy ne le garde pas)', $code === 422 && $env === []);
[$r, $code, $env] = ecrit('inventaire-modifier', ['id' => 88, 'type' => 'SCANNER', 'codes' => ['541']]);
verifie('§13 : seul le dernier se modifie', $code === 409 && $env === []);
[$r, $code, $env] = ecrit('inventaire-modifier', ['id' => 90, 'type' => 'SCANNER', 'codes' => ['541']]);
verifie('§13 : le dernier, au scanner : PATCH avec override_inventory', $code === 200 && ($env[1][0] ?? '') === 'PATCH /stocktakings/90' && $env[1][1]['override_inventory'] === true && $env[1][1]['type'] === 'SCANNER', json_encode($env));
[$r, $code] = ecrit('inventaire', ['comptes' => []]);
verifie('inventaire vide : refusé', $code === 400);
[$r, $code, $env] = ecrit('demandes-cloturer', []);
verifie('clôturer celles de plus d’un mois : REALISED, pas celle d’un autre magasin', $r['cloturees'] === 2 && array_column($env, 0) === ['PATCH /material-requisitions/1', 'PATCH /material-requisitions/4']
    && $env[0][1] === ['status' => 'REALISED'], json_encode($env));
[$r, $code, $env] = ecrit('archiver', ['id' => 77]);
verifie('archiver la commande d’un autre magasin : refusé, rien n’est envoyé', $code === 400 && $env === []);
$GLOBALS['rep']['GET /orders/503'] = [200, ['data' => ['id' => 503, 'id_shop' => 3, 'integrated_supplier' => 0, 'status' => 'NEW']]];
$GLOBALS['rep']['GET /orders/501'] = [200, ['data' => ['id' => 501, 'id_shop' => 3, 'integrated_supplier' => 1, 'status' => 'IN_TRANSIT']]];
[$r, $code, $env] = ecrit('archiver', ['id' => 503]);
verifie('E6 : une commande à un fournisseur libre ne s’archive pas', $code === 422 && $env === []);
[$r, $code, $env] = ecrit('archiver', ['id' => 501]);
verifie('E6 : une commande intégrée s’archive', $r['ok'] && $env[0] === ['PATCH /orders/501', ['status' => 'ARCHIVED']]);
[$r, $code, $env] = ecrit('minimum', ['matiere' => 4, 'minimum' => 3]);
verifie('E7 : le minimum porte la matière', $r['ok'] && $env[0] === ['PATCH /shops/3/material-inventory/4', ['id_material' => 4, 'minimum_quantity_per_day' => 3.0]], json_encode($env));
$GLOBALS['rep']['GET /shops/3/supplement-orders'] = [200, ['data' => [['id' => 31, 'status' => 'NEW', 'id_shop' => 3], ['id' => 32, 'status' => 'NEW', 'id_shop' => 4]]]];
[$r, $code, $env] = ecrit('complement-archiver', ['id' => 32]);
verifie('§4 : la complémentaire d’un autre magasin : refusée', $code === 404 && $env === []);
[$r, $code, $env] = ecrit('complement-archiver', ['id' => 31]);
verifie('§4 : archiver une complémentaire du magasin', $r['ok'] && $env[0][0] === 'PATCH /supplement-orders/31/archive?id_shop=3', json_encode($env));
$GLOBALS['rep']['GET /shops/3/material-suppliers/11/stock-minimum-items?requisition_period_days=7&beginning_of_period=2026-12-03&sales_forecast=100'] = [200, ['data' => [
    ['id_material' => 1, 'material_name' => 'Beurre', 'qty_to_order' => 11, 'default_pack' => ['package_size_in_base_unit' => 5, 'pack_price_net' => 40], 'supplier_sku' => 'B1', 'catalog_position_id' => 77, 'id_unit' => 2]]]];
$GLOBALS['rep']['GET /material-suppliers/11/order-config'] = [200, ['data' => ['min_order_value' => 150, 'tiers' => [['tier_order' => 1, 'min_order_value' => 0, 'max_order_value' => 200, 'fee_amount' => 12]]]]];
$GLOBALS['rep']['GET /shops/3/material-suppliers/11/delivery-terms'] = [200, ['data' => ['delivery_days' => '1,2,3,4,5', 'lead_time_hours' => 24]]];
$cmd = ['fournisseur' => 11, 'jours' => 7, 'debut' => '2026-12-03', 'ventes' => 100, 'livraison' => '2099-01-01'];
[$r, $code, $env] = ecrit('commander', $cmd + ['lignes' => [['matiere' => 1, 'colis' => 2]]]);
verifie('§15 : sous le minimum (80 € pour 150 €), la commande ne part pas', $code === 422 && $env === [] && $r['manque'] === 70.0, json_encode([$code, $r]));
[$r, $code, $env] = ecrit('commander', $cmd + ['lignes' => [['matiere' => 1, 'colis' => 4]]]);
verifie('§15 : au-dessus, elle part, avec ses frais de port', $code === 200 && $env[0][0] === 'POST /shops/3/suppliers/11/order' && $r['valeur'] === 160.0 && $r['port'] === 12.0, json_encode([$code, $r]));
[$r, $code, $env] = ecrit('demande', $cmd + ['lignes' => [['matiere' => 1, 'colis' => 1]]]);
verifie('§15 : sous le minimum, la demande d’achat se garde', $env[0][0] === 'POST /shops/3/material-requisitions', json_encode($env));
[$r, $code] = ecrit('minimum', ['matiere' => 4, 'minimum' => -1]);
verifie('minimum négatif : refusé', $code === 400);
[$r, $code] = ecrit('commander', ['fournisseur' => 11, 'lignes' => []]);
verifie('commande sans ligne : refusée', $code === 400);
[$r, $code, $env] = ecrit('codes', ['codes' => ['ab', "x\ny", 'ok-123']]);
verifie('codes-barres : seuls les lisibles partent', $env[0][1] === ['ok-123']);
$GLOBALS['rep']['POST /material-complaints/non-product'] = [201, ['data' => ['inserted_id' => 71]]];
[$r, $code, $env] = ecrit('hors-produit', ['fournisseur' => 11, 'motif' => 'late_delivery']);
verifie('§18 : hors produit sans texte ni photo : part, sans pièce jointe', $code === 200 && $r['id'] === 71 && $env[0][1]['contains_attachments'] === 0 && $env[0][1]['description'] === '' && $env[0][1]['id_employee'] === 57, json_encode([$code, $r, $env]));
$GLOBALS['rep']['GET /orders/486'] = [200, ['data' => ['id' => 486, 'id_shop' => 3, 'status' => 'DELIVERED', 'id_supplier' => 12]]];
[$r, $code, $env] = ecrit('hors-produit', ['fournisseur' => 11, 'motif' => 'late_delivery', 'commande' => 486]);
verifie('§18 : la commande liée doit être livrée et de ce fournisseur', $code === 422 && $env === []);
$GLOBALS['rep']['GET /shops/3/material-complaints'] = [200, ['data' => [['id' => 72, 'id_shop' => 3, 'complaint_key' => 'C-72', 'complaint_type' => 'PRODUCT']]]];
[$r, $code, $env] = ecrit('hors-produit', ['relance' => 72, 'photos' => ['data:image/jpeg;base64,AAAA']]);
verifie('§18 : renvoyer les photos d’une réclamation qui n’est pas hors produit : refusé', $code === 404 && $env === []);
[$r, $code, $env] = ecrit('livraison-libre', ['fournisseur' => 11, 'lignes' => [['matiere' => 1, 'colis' => 1, 'taille' => 1, 'prix' => 1]]]);
verifie('livraison libre : un fournisseur qui n’est pas libre, refusé', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('fournisseur-libre', ['nom' => 'Primeurs', 'tva' => 'pas une tva']);
verifie('§10 : un fournisseur sans TVA lisible : refusé, rien n’est envoyé', $code === 422 && $env === []);
$GLOBALS['rep']['POST /shops/3/manual-open-suppliers'] = [409, ['description' => 'SUPPLIER_VAT_ALREADY_EXISTS']];
[$r, $code, $env] = ecrit('fournisseur-libre', ['nom' => 'Primeurs', 'tva' => 'BE0123456789', 'email' => 'a@b.example']);
verifie('§10 : TVA déjà connue : le dit (409)', $code === 409 && str_contains($r['error'], 'existe déjà') && $env[0][1]['tax_number'] === 'BE0123456789' && $env[0][1]['country_code'] === 'BE', json_encode([$code, $r, $env]));
$GLOBALS['rep']['POST /shops/3/manual-open-suppliers'] = [201, ['data' => ['id' => 15]]];
[$r, $code] = ecrit('fournisseur-libre', ['nom' => 'Primeurs', 'tva' => 'BE0123456789']);
verifie('§10 : fournisseur libre créé', $r['fournisseur'] === ['id' => 15, 'nom' => 'Primeurs', 'source' => 'libre'], json_encode($r));
$GLOBALS['rep']['POST /vies/lookup'] = [200, ['valid' => true, 'name' => 'PRIMEURS SRL', 'street' => 'rue X', 'zip' => '6041', 'city' => 'Gosselies', 'iban' => 'BE00']];
[$r, $code] = ecrit('fournisseur-tva', ['tva' => 'BE0123456789']);
verifie('§10 : VIES : le nom et l’adresse seulement', $r['valide'] && $r['societe']['nom'] === 'PRIMEURS SRL' && !str_contains(json_encode($r), 'BE00'), json_encode($r));
[$r, $code] = ecrit('n-importe', []);
verifie('route inconnue', $code === 404);

echo "Une écriture n'est jamais rejouée (audit des envois, 03/12/2026)\n";
$GLOBALS['jeton'] = 'j';
$GLOBALS['rep']['POST /invoices/77/send/peppol'] = [0, null]; $GLOBALS['envois'] = [];
$r = achTf('POST', '/invoices/77/send/peppol', []);
verifie('délai du compte du magasin : envoyé une fois, issue incertaine', count($GLOBALS['envois']) === 1 && ($r['incertain'] ?? false) && $r['code'] === 0, json_encode([$r, $GLOBALS['envois']]));
$GLOBALS['rep']['POST /invoices/77/send/peppol'] = [403, ['description' => 'FORBIDDEN']]; $GLOBALS['envois'] = [];
$r = achTf('POST', '/invoices/77/send/peppol', []);
verifie('refus du magasin : les comptes du cockpit, sans repasser par le magasin', count($GLOBALS['envois']) === 1 && $r['code'] === 403 && empty($r['incertain']), json_encode([$r, $GLOBALS['envois']]));
$GLOBALS['rep']['GET /invoices/77'] = [0, null]; $GLOBALS['envois'] = [];
$r = achTf('GET', '/invoices/77');
verifie('une lecture sans réponse : reprise ailleurs (rien d’envoyé)', $GLOBALS['envois'] === [] && empty($r['incertain']));
unset($GLOBALS['rep']['POST /invoices/77/send/peppol'], $GLOBALS['rep']['GET /invoices/77']);
$GLOBALS['rep']['PATCH /shops/3/material-inventory/4'] = [0, null];
[$r, $code, $env] = ecrit('minimum', ['matiere' => 4, 'minimum' => 3]);
verifie('une écriture sans réponse : envoyée une fois, « issue incertaine, relisez » (504)', count($env) === 1 && $code === 504 && !empty($r['incertain']) && str_contains($r['error'], 'issue incertaine'), json_encode([$code, $r, $env]));
$GLOBALS['rep']['PATCH /shops/3/material-inventory/4'] = [403, ['description' => 'FORBIDDEN']];
[$r, $code, $env] = ecrit('minimum', ['matiere' => 4, 'minimum' => 3]);
verifie('refusée par le compte du magasin : jamais reprise par le cockpit', count($env) === 1 && $code === 403, json_encode([$code, $r, $env]));
unset($GLOBALS['rep']['PATCH /shops/3/material-inventory/4']);

echo "Lot 4 : Matières, Nouvelle commande (04/12/2026)\n";
$m = achMatiere(['id' => 201, 'name' => 'Farine', 'allergens' => [['id' => '7', 'code' => 'gluten', 'name' => 'gluten'], ['id' => 8, 'code' => 'sésame', 'name' => 'sésame']]], null, null);
verifie('§24 : les allergènes de la matière, en texte', $m['allergenes'] === ['gluten', 'sésame'], json_encode($m['allergenes']));
verifie('§24 : sans allergènes : une liste vide', achMatiere(['id' => 1, 'name' => 'Sel'], null, null)['allergenes'] === []);
$B = achBesoin([
    ['id_material' => 212, 'material_name' => 'Crème', 'qty_to_order' => 30, 'default_pack' => ['package_size_in_base_unit' => 6, 'pack_price_net' => 25.2], 'supplier_product_active' => 1, 'supplier_stock_mode' => 'LIMITED', 'supplier_available_packs' => 2],
    ['id_material' => 214, 'material_name' => 'Mascarpone', 'qty_to_order' => 3, 'default_pack' => ['package_size_in_base_unit' => 2], 'supplier_product_active' => 0, 'supplier_stock_mode' => 'UNLIMITED', 'supplier_available_packs' => null],
    ['id_material' => 213, 'material_name' => 'Lait', 'qty_to_order' => 24, 'default_pack' => ['package_size_in_base_unit' => 12]],
    ['id_material' => 215, 'material_name' => 'Fromage blanc', 'qty_to_order' => 5, 'default_pack' => ['package_size_in_base_unit' => 5], 'supplier_stock_mode' => 'limited', 'supplier_available_packs' => null],
]);
$par = array_column($B, null, 'id');
verifie('§22 : stock limité chez le fournisseur : le plafond, la proposition ramenée à 2 colis', $par[212]['plafond'] === 2 && $par[212]['propose'] === 2, json_encode($par[212]));
verifie('§22 : un produit que le fournisseur ne propose plus : inactif (averti), sans plafond', $par[214]['actif'] === false && $par[214]['plafond'] === null && $par[214]['propose'] === 2);
verifie('§22 : sans champ du fournisseur : actif, sans plafond', $par[213]['actif'] === true && $par[213]['plafond'] === null && $par[213]['propose'] === 2);
verifie('§22 : LIMITED sans nombre : 0 colis disponible', $par[215]['plafond'] === 0 && $par[215]['propose'] === 0);
verifie('§22 : au-delà du plafond : dit ligne par ligne', achAuDela($B, [212 => 3, 213 => 9, 214 => 1]) === ['Crème : 2 colis disponibles'] && achAuDela($B, [212 => 2]) === []);
$p = achParametres(['jours' => 120, 'ventes' => 350]);
verifie('§28 : 90 jours et 300 % au plus', $p['jours'] === 90 && $p['ventes'] === 300, json_encode($p));
$p = achParametres(['jours' => 75, 'ventes' => 40]);
verifie('§28 : 75 jours passent, 50 % au moins', $p['jours'] === 75 && $p['ventes'] === 50, json_encode($p));
$e = achEchec(['code' => 422, 'corps' => ['status' => 'error', 'description' => 'MANUAL_DELIVERY_UNIT_NOT_SUPPORTED']], 'la livraison libre');
verifie('§30 : l’unité refusée de la livraison libre, dite en français', str_contains($e['error'], 'famille de l’unité de la matière'), $e['error']);
http_response_code(200);
$o = achColisOptions(['201' => ['material_id' => 201, 'package_size' => '25', 'package_name' => 'sac', 'source' => 'catalog'], '5' => ['material_id' => 5, 'package_size' => 0]]);
verifie('§29 : les colis des matières (pack-options, objet par matière) ; un colis nul écarté', $o === [201 => ['taille' => 25.0, 'nom' => 'sac']], json_encode($o));
verifie('§29 : pack-options en liste aussi', array_keys(achColisOptions([['material_id' => 7, 'package_size' => 2.5]])) === [7]);

echo "Lot 4 : le changement de prix d'une notification (§19)\n";
$notifs = [['id' => 72, 'source_type' => 'price_change_batch', 'source_id' => 12], ['id' => 80, 'batch_id' => 31], ['id' => 81, 'source_type' => 'royalty_invoice', 'source_id' => 41]];
verifie('les lots annoncés : source_id d’un price_change_batch, batch_id ; pas les autres sources', achLotsAnnonces($notifs) === [12, 31] && achLotsAnnonces(['notifications' => $notifs]) === [12, 31], json_encode(achLotsAnnonces($notifs)));
$lot12 = ['id' => 12, 'shop_id' => 3, 'supplier_id' => 12, 'notification_id' => 72, 'status' => 'locked', 'first_price_change_at' => '2026-12-02 09:10:00', 'last_price_change_at' => '2026-12-02 09:25:00', 'locked_at' => '2026-12-04 08:00:00', 'read_at' => null,
    'items' => [['id' => 1, 'batch_id' => 12, 'product_id' => 9201, 'valid_from' => '2027-01-01', 'new_price_net' => 16.43, 'old_price_net' => 15.5, 'supplier_product_name' => 'Farine T55 · sac', 'sku' => 'S12-201', 'vat_rate' => 6, 'package_size' => 25, 'package_unit' => 'kg', 'material_name' => 'Farine de froment T55', 'material_id' => 201],
        ['id' => 2, 'batch_id' => 12, 'product_id' => 9233, 'valid_from' => '2027-01-01', 'new_price_net' => 23.75, 'old_price_net' => 24.5, 'supplier_product_name' => 'Sucre · sac', 'sku' => null, 'vat_rate' => null, 'package_size' => null, 'package_unit' => null, 'material_name' => null, 'material_id' => null],
        ['id' => 3, 'batch_id' => 12, 'product_id' => 9300, 'valid_from' => '2026-12-20', 'new_price_net' => 4.1, 'old_price_net' => null, 'supplier_product_name' => '<b>Nouveau</b>']]];
$L = achLot($lot12, 3);
verifie('le lot du magasin : hausses, baisses, variation ; un produit nouveau sans variation', $L !== null && $L['hausses'] === 1 && $L['baisses'] === 1 && $L['lignes'][0]['variation'] === null && $L['lignes'][1]['variation'] === 6.0 && $L['lignes'][2]['variation'] === -3.1, json_encode($L));
verifie('le lot : rangé par date, la matière liée, le texte seul', $L['lignes'][0]['des'] === '2026-12-20' && $L['lignes'][1]['idMatiere'] === 201 && $L['idFournisseur'] === 12 && $L['statut'] === 'locked');
verifie('le lot d’un autre magasin : rien', achLot(['shop_id' => 5] + $lot12, 3) === null && achLot(['data' => $lot12], 3) !== null);
function litAch(string $route, array $q): array { $_GET = $q + ['shop' => 3]; $GLOBALS['lus'] = []; $GLOBALS['envois'] = []; http_response_code(200); $r = achRoute('GET', '/dashboard/achats/' . $route); return [$r, http_response_code(), $GLOBALS['lus']]; }
$GLOBALS['rep']['GET /shops/3/notifications?status=published'] = [200, [['id' => 72, 'source_type' => 'price_change_batch', 'source_id' => 12]]];
$GLOBALS['rep']['GET /shops/3/notifications/read?limit=100&offset=0'] = [200, [['id' => 60, 'source_type' => 'price_change_batch', 'source_id' => 13]]];
$GLOBALS['rep']['GET /price-change-batches/12/details'] = [200, $lot12];
$GLOBALS['rep']['GET /price-change-batches/13/details'] = [200, ['id' => 13, 'shop_id' => 5, 'supplier_id' => 12, 'status' => 'open', 'items' => []]];
[$r, $code, $lus] = litAch('lot', ['id' => 12]);
verifie('GET lot : relu, le lot du magasin', $code === 200 && ($r['lot']['id'] ?? 0) === 12 && in_array('/price-change-batches/12/details', $lus, true), json_encode([$code, $r]));
[$r, $code, $lus] = litAch('lot', ['id' => 99]);
verifie('GET lot : pas annoncé au magasin → 404, et le lot n’est pas lu (sa lecture le verrouille)', $code === 404 && !in_array('/price-change-batches/99/details', $lus, true), json_encode([$code, $r, $lus]));
[$r, $code] = litAch('lot', ['id' => 13]);
verifie('GET lot : annoncé mais d’un autre magasin → 404', $code === 404 && !isset($r['lot']), json_encode([$code, $r]));
$GLOBALS['rep']['POST /price-change-batches/12/read'] = [204, null];
[$r, $code, $env] = ecrit('lot-lu', ['id' => 12]);
verifie('« J’ai pris connaissance » : le lot relu, puis /read au nom de l’employé du jeton', $code === 200 && ($r['ok'] ?? false) && $env === [['POST /price-change-batches/12/read', ['id_shop' => 3, 'id_employee' => 57]]], json_encode([$code, $r, $env]));
[$r, $code, $env] = ecrit('lot-lu', ['id' => 13]);
verifie('« pris connaissance » d’un lot d’un autre magasin : rien n’est envoyé', $code === 404 && $env === [], json_encode([$code, $env]));
$GLOBALS['rep']['GET /price-change-batches/12/details'] = [200, ['status' => 'read', 'read_at' => '2026-12-04 09:00:00'] + $lot12];
[$r, $code, $env] = ecrit('lot-lu', ['id' => 12]);
verifie('déjà lu : rien n’est renvoyé', ($r['deja'] ?? false) && $env === []);
$GLOBALS['rep']['GET /price-change-batches/12/details'] = [200, $lot12];
$GLOBALS['rep']['POST /price-change-batches/12/read'] = [0, null];
[$r, $code, $env] = ecrit('lot-lu', ['id' => 12]);
verifie('sans réponse : envoyé une fois, issue incertaine', $code === 504 && count($env) === 1 && !empty($r['incertain']));
$GLOBALS['jeton'] = null;
[$r, $code, $env] = ecrit('lot-lu', ['id' => 12]);
verifie('sans le compte du magasin : refusé, rien n’est envoyé', $code === 403 && $env === [], json_encode([$code, $r]));
$GLOBALS['jeton'] = 'j';

echo "Lot 4 : les contacts d'un fournisseur (§20)\n";
[$c, $err] = achContactCorps(['nom' => 'Sophie', 'tel' => '+32 470 00 00 00', 'email' => 'sophie@primeurs.example', 'langue' => 'de', 'note' => 'livraisons', 'id' => 9, 'id_shop' => 5, 'id_supplier' => 99]);
verifie('le corps : nom, téléphone, e-mail, langue de TF Buddy (sinon fr), note ; jamais id, id_shop, id_supplier', $err === null && $c === ['name' => 'Sophie', 'phone' => '+32 470 00 00 00', 'email' => 'sophie@primeurs.example', 'locale' => 'fr', 'note' => 'livraisons'], json_encode($c));
verifie('le corps : sans téléphone, ou e-mail illisible : refusé', achContactCorps(['nom' => 'A', 'email' => 'a@b.be'])[0] === null && achContactCorps(['nom' => 'A', 'tel' => '0470000000', 'email' => 'pas-un-email'])[0] === null);
verifie('un contact lu : en liste blanche', achContact(['id' => '74', 'id_shop' => 3, 'id_supplier' => 14, 'name' => 'Didier', 'email' => 'd@p.be', 'phone' => '1', 'locale' => 'nl', 'note' => '', 'created_at' => 'x']) === ['id' => 74, 'nom' => 'Didier', 'email' => 'd@p.be', 'tel' => '1', 'langue' => 'nl', 'note' => '']);
$GLOBALS['rep']['GET /shops/3/material-suppliers'] = [200, [['id' => 11, 'name' => 'SLFood'], ['id' => 14, 'name' => 'Primeurs Hennuyers']]];
$GLOBALS['rep']['GET /shops/3/material-suppliers/14/contacts'] = [200, [['id' => 74, 'id_shop' => 3, 'id_supplier' => 14, 'name' => 'Didier', 'email' => 'didier@primeurs.example', 'phone' => '+32 475 00 12 34', 'locale' => 'fr', 'note' => '', 'created_at' => '2026-01-01']]];
$GLOBALS['rep']['GET /material-supplier-contacts/74'] = [200, ['id' => 74, 'id_shop' => 3, 'id_supplier' => 14, 'name' => 'Didier']];
$GLOBALS['rep']['GET /material-supplier-contacts/75'] = [200, ['id' => 75, 'id_shop' => 5, 'id_supplier' => 14, 'name' => 'Autre magasin']];
$GLOBALS['rep']['GET /material-supplier-contacts/76'] = [200, []];
$GLOBALS['rep']['POST /shops/3/material-suppliers/14/contacts'] = [200, ['status' => 'success', 'inserted_id' => 77]];
$nv = ['fournisseur' => 14, 'nom' => 'Sophie', 'tel' => '+32 470 00 00 00', 'email' => 'sophie@primeurs.example', 'langue' => 'nl'];
[$r, $code, $env] = ecrit('contact', $nv);
verifie('ajouter : POST au fournisseur du magasin, la liste relue en liste blanche', $code === 200 && $env === [['POST /shops/3/material-suppliers/14/contacts', ['name' => 'Sophie', 'phone' => '+32 470 00 00 00', 'email' => 'sophie@primeurs.example', 'locale' => 'nl', 'note' => '']]]
    && ($r['contacts'][0]['id'] ?? 0) === 74 && !str_contains(json_encode($r), 'created_at'), json_encode([$code, $r, $env]));
[$r, $code, $env] = ecrit('contact', ['fournisseur' => 99] + $nv);
verifie('ajouter chez un fournisseur qui n’est pas du magasin : refusé, rien n’est envoyé', $code === 404 && $env === []);
$GLOBALS['rep']['PATCH /material-supplier-contacts/74'] = [204, null];
[$r, $code, $env] = ecrit('contact', ['id' => 74] + $nv);
verifie('modifier : relu (magasin et fournisseur), PATCH sans id, id_shop ni id_supplier', $code === 200 && count($env) === 1 && $env[0][0] === 'PATCH /material-supplier-contacts/74' && !array_intersect_key($env[0][1], ['id' => 1, 'id_shop' => 1, 'id_supplier' => 1]), json_encode([$code, $env]));
[$r, $code, $env] = ecrit('contact', ['id' => 75] + $nv);
verifie('modifier le contact d’un autre magasin (TF Buddy ne le contrôle pas) : refusé, rien n’est envoyé', $code === 404 && $env === [], json_encode([$code, $env]));
[$r, $code, $env] = ecrit('contact', ['id' => 74, 'fournisseur' => 11] + $nv);
verifie('modifier un contact par un autre fournisseur du magasin : refusé', $code === 404 && $env === []);
[$r, $code, $env] = ecrit('contact', ['id' => 76, 'fournisseur' => 14, 'supprimer' => true]);
verifie('retirer un contact qui n’existe pas ([] de TF Buddy) : refusé', $code === 404 && $env === []);
$GLOBALS['rep']['DELETE /material-supplier-contacts/74'] = [200, ['status' => 'success', 'message' => '1']];
[$r, $code, $env] = ecrit('contact', ['id' => 74, 'fournisseur' => 14, 'supprimer' => true]);
verifie('retirer : relu, puis DELETE', $code === 200 && $env === [['DELETE /material-supplier-contacts/74', null]], json_encode([$code, $env]));
[$r, $code, $env] = ecrit('contact', ['fournisseur' => 14, 'nom' => 'Sans téléphone', 'email' => 'x@y.be']);
verifie('ajouter sans téléphone : refusé avant TF Buddy', $code === 422 && $env === []);
$GLOBALS['jeton'] = null;
[$r, $code, $env] = ecrit('contact', $nv);
verifie('sans le compte du magasin : refusé, rien n’est envoyé', $code === 403 && $env === []);
$GLOBALS['jeton'] = 'j';

echo "Lot 4 : commander sans dépasser le stock du fournisseur (§22)\n";
$GLOBALS['rep']['GET /shops/3/material-suppliers/11/stock-minimum-items?requisition_period_days=7&beginning_of_period=' . date('Y-m-d') . '&sales_forecast=100'] = [200, ['data' => [
    ['id_material' => 212, 'material_name' => 'Crème', 'qty_to_order' => 30, 'unit_name' => 'l', 'id_unit' => 2, 'default_pack' => ['package_size_in_base_unit' => 6, 'pack_price_net' => 25.2], 'supplier_stock_mode' => 'LIMITED', 'supplier_available_packs' => 2]]]];
[$r, $code, $env] = ecrit('commander', ['fournisseur' => 11, 'lignes' => [['matiere' => 212, 'colis' => 3]], 'livraison' => date('Y-m-d', strtotime('+2 days'))]);
verifie('3 colis quand le fournisseur en a 2 : refusé, rien n’est envoyé', $code === 422 && $env === [] && str_contains($r['error'] ?? '', '2 colis disponibles'), json_encode([$code, $r]));
[$r, $code, $env] = ecrit('demande', ['fournisseur' => 11, 'lignes' => [['matiere' => 212, 'colis' => 3]]]);
verifie('pareil pour une demande d’achat', $code === 422 && $env === []);

echo "L'employé du jeton (04/12/2026 : TF Buddy le porte dans sub)\n";
verifie('le vrai jeton (sub) : l’employé est reconnu', achEmploye() === 57);
$GLOBALS['charge'] = ['id_owner' => 58, 'shop' => 3];
verifie('un ancien jeton (id_owner) : reconnu aussi', achEmploye() === 58);
$GLOBALS['charge'] = ['id_shop' => 3];
verifie('un jeton sans employé : aucun', achEmploye() === null);
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3];

echo "Audit fonctionnel du 04/12/2026, part 6 : « différent » et confort\n";
$GLOBALS['jeton'] = 'j'; $GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3];
// Confort 2 : un seul compte « à zéro », celui du résumé (les matières du stock pas comptées dont le stock n'était pas 0).
$GLOBALS['rep']['GET /shops/3/material-inventory'] = [200, ['data' => $inv]];
$GLOBALS['rep']['GET /shops/3/materials'] = [200, ['data' => [['id' => 1, 'name' => 'Beurre', 'unit_name' => 'kg'], ['id' => 6, 'name' => 'Pistaches', 'unit_name' => 'kg', 'id_unit' => 2]]]];
[$r, $code, $env] = ecrit('inventaire', ['comptes' => [1 => 4, 6 => 1.5]]);
verifie('confort 2 : saisi, la Crème déjà à 0 ne compte pas (3 à zéro, pas 4)', $code === 200 && $r['aZero'] === 3 && $r['stock'] === true, json_encode($r));
[$r, $code, $env] = ecrit('inventaire', ['type' => 'SCANNER', 'codes' => ['541', '542']]);
verifie('confort 2 : au scanner, le même compte (3 ; c’était 0)', $code === 200 && $r['aZero'] === 3 && count(array_filter($env, static fn ($e) => $e[0] !== 'POST /shops/3/materials/stocktakings/verify-codes')) === 1, json_encode([$r, array_column($env, 0)]));
// « Différent » 6 : modifier le dernier, « mettre aussi le stock à jour » (override_inventory), coché par défaut.
[$r, $code, $env] = ecrit('inventaire-modifier', ['id' => 90, 'type' => 'SCANNER', 'codes' => ['541'], 'stock' => false]);
verifie('« Différent » 6 : la case décochée : override_inventory false, rien ne passe à 0', $code === 200 && ($env[1][0] ?? '') === 'PATCH /stocktakings/90' && $env[1][1]['override_inventory'] === false
    && $r['aZero'] === 0 && $r['stock'] === false, json_encode([$r, $env[1] ?? null]));
[$r, $code, $env] = ecrit('inventaire-modifier', ['id' => 90, 'type' => 'SCANNER', 'codes' => ['541'], 'stock' => true]);
verifie('« Différent » 6 : cochée : override_inventory true', $code === 200 && $env[1][1]['override_inventory'] === true && $r['aZero'] === 3, json_encode($r));
[$r, $code, $env] = ecrit('inventaire', ['type' => 'SCANNER', 'codes' => ['541'], 'stock' => false]);
verifie('« Différent » 6 : un nouvel inventaire n’a pas la case (pas d’override_inventory)', $code === 200 && !array_key_exists('override_inventory', $env[1][1]), json_encode($env[1][1] ?? null));
// « Différent » 10 : le téléphone d'un contact, au motif du panel (5 à 20 caractères : chiffres, espaces, + - ( )).
$GLOBALS['rep']['POST /shops/3/material-suppliers/14/contacts'] = [200, ['status' => 'success', 'inserted_id' => 77]];
$ct = ['fournisseur' => 14, 'nom' => 'Livraisons', 'email' => 'livraisons@primeurs.example'];
[$r, $code, $env] = ecrit('contact', $ct + ['tel' => '+32 71 00 12 34 / 071 00 12 35']);
verifie('« Différent » 10 : deux numéros (29 caractères) : refusé avant TF Buddy', $code === 422 && $env === [] && str_contains($r['error'] ?? '', '5 à 20'), json_encode([$code, $r]));
[$r, $code, $env] = ecrit('contact', $ct + ['tel' => '071/00.11.22']);
verifie('« Différent » 10 : la barre et les points du panel refusés', $code === 422 && $env === []);
[$r, $code, $env] = ecrit('contact', $ct + ['tel' => '+32 (0)71 001234']);
verifie('« Différent » 10 : +32 (0)71 001234 : accepté', $code === 200 && ($env[0][1]['phone'] ?? '') === '+32 (0)71 001234', json_encode([$code, $r]));
// « Différent » 12 : le fournisseur libre, avec les champs facultatifs du panel ; l'IBAN part à TF Buddy, jamais au navigateur.
$GLOBALS['rep']['POST /shops/3/manual-open-suppliers'] = [201, ['data' => ['id' => 16]]];
[$r, $code, $env] = ecrit('fournisseur-libre', ['nom' => 'Primeurs', 'tva' => 'BE0123456789', 'iban' => 'be68 5390 0754 7034', 'site' => 'primeurs.example', 'moTemps' => '1.5', 'moTaux' => '42', 'note' => 'le matin']);
verifie('« Différent » 12 : IBAN, site, main-d’œuvre et note envoyés', $code === 200 && ($env[0][1]['iban'] ?? '') === 'BE68539007547034' && $env[0][1]['website_url'] === 'https://primeurs.example'
    && $env[0][1]['labor_time_default'] === 1.5 && $env[0][1]['labor_rate_default'] === 42.0 && $env[0][1]['notes'] === 'le matin', json_encode($env));
verifie('« Différent 12 » : l’IBAN ne revient pas au navigateur', !str_contains(json_encode($r), '7034'), json_encode($r));
[$r, $code, $env] = ecrit('fournisseur-libre', ['nom' => 'Primeurs', 'tva' => 'BE0123456789', 'iban' => 'BE68 5390 0754 7035']);
verifie('« Différent » 12 : un IBAN à la clé fausse : refusé, rien n’est envoyé', $code === 422 && $env === [] && str_contains($r['error'] ?? '', 'IBAN'));
[$r, $code, $env] = ecrit('fournisseur-libre', ['nom' => 'Primeurs', 'tva' => 'BE0123456789', 'moTaux' => '-3']);
verifie('« Différent » 12 : une main-d’œuvre négative : refusée', $code === 422 && $env === []);
[$r, $code, $env] = ecrit('fournisseur-libre', ['nom' => 'Primeurs', 'tva' => 'BE0123456789']);
verifie('« Différent » 12 : sans les champs facultatifs, le corps d’avant', $code === 200 && array_keys($env[0][1]) === ['name', 'tax_number', 'country_code'], json_encode($env));
// « Différent » 1 : le PDF de l'inventaire : les emballages (au scanner), la valeur par ligne si elle retombe sur le total.
$st = static fn (int $id, string $type, float $valeur, array $items, array $somme) => [200, ['data' => ['id' => $id, 'id_shop' => 3, 'type' => $type, 'created_at' => '2026-12-01 06:30:00',
    'employee' => ['display_name' => 'Test'], 'estimated_value_net' => $valeur, 'estimated_value_gross' => round($valeur * 1.06, 2), 'items' => $items, 'summary_items' => $somme]]];
$GLOBALS['rep']['GET /shops/3/materials'] = [200, ['data' => [['id' => 1, 'name' => 'Beurre', 'base_unit_price_net' => 8.9], ['id' => 5, 'name' => 'Sel', 'base_unit_price_net' => 0.5]]]];
$somme = [['id_material' => 1, 'material_name' => 'Beurre', 'counted_quantity_in_base_unit' => 20], ['id_material' => 5, 'material_name' => 'Sel', 'counted_quantity_in_base_unit' => 3]];
$GLOBALS['rep']['GET /stocktakings/701?include=items,summary'] = $st(701, 'SCANNER', 186.0, [['id_material' => 1, 'raw_code' => '541', 'pack_quantity' => 2, 'total_quantity_in_base_unit' => 10],
    ['id_material' => 1, 'raw_code' => '542', 'pack_quantity' => 2, 'total_quantity_in_base_unit' => 10], ['id_material' => 5, 'raw_code' => '545', 'pack_quantity' => 3, 'total_quantity_in_base_unit' => 3]], $somme);
$GLOBALS['rep']['GET /stocktakings/702?include=items,summary'] = $st(702, 'MANUAL', 179.5, [], $somme);
$h1 = achDocInventaire(3, 701, ['nom' => 'Magasin test'])['html'] ?? '';
$h2 = achDocInventaire(3, 702, ['nom' => 'Magasin test'])['html'] ?? '';
$txt = static fn (string $h) => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode((string) preg_replace('/<[^>]+>/', ' ', (string) preg_replace('#<style.*?</style>#s', '', $h)))));
verifie('« Différent » 1 : au scanner, la colonne et la tuile « Emballages » (2 + 2 colis de beurre, 3 de sel : 7)', str_contains($h1, '>Emballages</th>') && str_contains($txt($h1), 'Emballages 7') && str_contains($txt($h1), 'Beurre kg 4 20'), $txt($h1));
verifie('« Différent » 1 : la valeur au prix du jour retombe sur le total (20 × 8,90 + 3 × 0,50 = 179,50) : la colonne', !str_contains($h1, 'Valeur HT</th>') && str_contains($h2, 'Valeur HT</th>') && str_contains($txt($h2), '178,00'), $txt($h2));
verifie('« Différent » 1 : elle ne retombe pas (186 ≠ 179,50) : pas de colonne, l’original le dit', str_contains($txt($h1), 'dans l’original TF Buddy') && !str_contains($h2, '>Emballages</th>'), $txt($h1));
// « Différent » 2 : le PDF du tarif : la matière de la franchise, par les liaisons du catalogue (par produit ou par SKU).
$GLOBALS['rep']['GET /material-suppliers/11/price-lists/global/schedule?include_history=1'] = [200, ['data' => [
    ['product_id' => 9221, 'name' => 'Œufs M', 'sku' => 'S11-221', 'valid_from' => '2026-09-01', 'price_net' => 37.8, 'package_size' => 180],
    ['product_id' => 9300, 'name' => 'Œufs L', 'sku' => 'S11-300', 'valid_from' => '2026-09-01', 'price_net' => 46.8, 'package_size' => 180],
    ['product_id' => 9400, 'name' => 'Sans liaison', 'sku' => 'S11-400', 'valid_from' => '2026-09-01', 'price_net' => 5]]]];
$GLOBALS['rep']['GET /material-suppliers/11/catalog-mappings'] = [200, ['data' => [['catalog_product_id' => 9221, 'material_id' => 221, 'material_name' => 'Œufs frais', 'catalog_product_sku' => 'S11-221'],
    ['catalog_product_id' => 0, 'material_id' => 221, 'material_name' => 'Œufs frais', 'catalog_product_sku' => 'S11-300']]]];
$h3 = achDocTarif(3, 11, ['nom' => 'SLFood', 'adresse' => '', 'email' => '', 'tel' => ''], ['nom' => 'Magasin test'])['html'] ?? '';
verifie('« Différent » 2 : la colonne « Matière (franchise) », par produit et par SKU, « — » sans liaison', str_contains($h3, 'Matière (franchise)</th>') && str_contains($txt($h3), 'Œufs M Œufs frais')
    && str_contains($txt($h3), 'Œufs L Œufs frais') && str_contains($txt($h3), 'Sans liaison —'), $txt($h3));
$GLOBALS['rep']['GET /material-suppliers/11/catalog-mappings'] = [200, ['data' => []]];
$h3 = achDocTarif(3, 11, ['nom' => 'SLFood', 'adresse' => '', 'email' => '', 'tel' => ''], ['nom' => 'Magasin test'])['html'] ?? '';
verifie('« Différent » 2 : sans liaison du tout, pas de colonne', $h3 !== '' && !str_contains($h3, 'Matière (franchise)'));

echo "Audit complet du 05/12/2026, part 7\n";
// B6 : aucun appel à `flatten` (`/recipes/flatten`, `/recipes/{id}/flatten` : des écritures dans TF Buddy) dans le code qui
// parle à TF Buddy : les chaînes du PHP (src, public) et les littéraux du JS, commentaires exclus, de chaque domaine.
$racine = dirname(__DIR__, 2); $plats = []; $vus = 0;
foreach (['panel', 'consultant', 'shared', 'marketing', 'formation', 'trooper', 'commercial'] as $dom) {
    foreach (['src', 'public'] as $sous) {
        $d = $racine . '/' . $dom . '/' . $sous;
        if (!is_dir($d)) { continue; }
        $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS),
            static fn ($f) => !in_array($f->getFilename(), ['vendor', 'node_modules', 'uploads'], true)));
        foreach ($it as $f) {
            $p = $f->getPathname(); $ext = strtolower($f->getExtension());
            if ($ext === 'php') {
                $vus++;
                foreach (token_get_all((string) file_get_contents($p)) as $t) {
                    if (is_array($t) && in_array($t[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true) && preg_match('/flatten(?!ed_)/i', $t[1])) { $plats[] = substr($p, strlen($racine) + 1) . ':' . $t[2]; }
                }
            } elseif ($ext === 'js' && !str_ends_with($p, '.min.js')) {
                $vus++;
                $s = (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents($p));
                foreach (explode("\n", $s) as $i => $l) {
                    $l = (string) preg_replace('#(^|\s)//.*$#', '', $l);
                    if (preg_match('/([\'"`])[^\'"`]*flatten(?!ed_)[^\'"`]*\1/i', $l)) { $plats[] = substr($p, strlen($racine) + 1) . ':' . ($i + 1); }
                }
            }
        }
    }
}
verifie('B6 : plus aucun appel à flatten (' . $vus . ' fichiers PHP et JS lus)', $vus > 100 && $plats === [], implode(', ', $plats));
verifie('B6 : la sonde `sondeRecette` est retirée de la fiche matière', !str_contains((string) file_get_contents($racine . '/panel/src/matiere_fiche.php'), "\$_GET['sondeRecette']")
    && !function_exists('mfSondeRecette'));

// B9 : la commande (ou la demande, l'inventaire) qui n'existe pas : 404 « introuvable », plus un 403 de droits.
$refus = ['code' => 403, 'refus' => true, 'corps' => ['description' => 'SHOP_TOKEN_REQUIRED'], 'erreur' => null];
$GLOBALS['rep']['GET /orders/999?include=products'] = [404, ['description' => 'ORDER_NOT_FOUND']];
verifie('B9 : la commande inconnue du magasin : 404, « commande introuvable pour ce magasin »', achRefusDocument(null, $refus, '/orders/999?include=products', 'commande') === [404, 'commande introuvable pour ce magasin']);
$GLOBALS['rep']['GET /stocktakings/998?include=items,summary'] = [403, ['description' => 'FORBIDDEN']];
verifie('B9 : un vrai refus du compte du magasin reste un 403', achRefusDocument(null, $refus, '/stocktakings/998?include=items,summary', 'inventaire')[0] === 403);
$GLOBALS['jeton'] = null;
verifie('B9 : sans compte du magasin : 403 et le motif de TF Buddy', achRefusDocument(null, $refus, '/orders/999?include=products', 'commande') === [403, 'HTTP 403 : SHOP_TOKEN_REQUIRED'], json_encode(achRefusDocument(null, $refus, '/orders/999?include=products', 'commande')));
$GLOBALS['jeton'] = 'j';
verifie('B9 : la commande d’un autre magasin : 404 sans relire', achRefusDocument(['id' => 5], ['code' => 200], '/orders/5', 'commande') === [404, 'ce document n’est pas celui du magasin']);

// A5 : le nom du fichier d'un document du fournisseur : son type et son numéro, comme le CMR.
verifie('A5 : le bon de livraison : Bon-de-livraison_BL-2026-1203.pdf', achNomDocFournisseur(['type' => 'DELIVERY_NOTE', 'number' => 'BL-2026-1203'], 'SLF-2026-1203', '9001') === dmFichier('Bon de livraison', 'BL-2026-1203'),
    achNomDocFournisseur(['type' => 'DELIVERY_NOTE', 'number' => 'BL-2026-1203'], 'SLF-2026-1203', '9001'));
verifie('A5 : les champs document_type / document_number aussi', achNomDocFournisseur(['document_type' => 'invoice_proforma', 'document_number' => 'PF-1'], 'SLF-1', '9002') === dmFichier('Facture pro forma', 'PF-1'));
verifie('A5 : le CMR garde son nom, un document sans type ni numéro : la commande et son id', achNomDocFournisseur(null, 'SLF-1', 'cmr') === dmFichier('CMR', 'SLF-1')
    && achNomDocFournisseur(['type' => 'AUTRE'], 'SLF-1', '9') === dmFichier('Document-fournisseur', 'SLF-1', '9'));

// B13 : les documents nommés en français, quel que soit le nom des champs.
$X = achExecution([], ['data' => [['id' => 9001, 'document_type' => 'DELIVERY_NOTE', 'document_number' => 'BL-2026-1203', 'created_at' => '2026-12-03']]], null);
verifie('B13 : document_type / document_number : « Bon de livraison BL-2026-1203 »', ($X['documents'][0]['nom'] ?? '') === 'Bon de livraison' && $X['documents'][0]['numero'] === 'BL-2026-1203' && $X['documents'][0]['type'] === 'DELIVERY_NOTE', json_encode($X['documents']));

// B12 : la réception datée dans le futur : refusée avant TF Buddy.
[$r, $code, $env] = ecrit('receptionner', ['id' => 501, 'quand' => '2099-01-01T10:00']);
verifie('B12 : livrée le 01/01/2099 : 422, rien n’est envoyé', $code === 422 && $env === [] && str_contains($r['error'] ?? '', 'futur'), json_encode([$code, $r]));
[$r, $code, $env] = ecrit('receptionner', ['id' => 501, 'quand' => (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->modify('-1 day')->format('Y-m-d\TH:i')]);
verifie('B12 : livrée hier : la date passe (la suite de la réception décide)', !str_contains($r['error'] ?? '', 'futur'), json_encode([$code, $r]));

// B14 : les ventes prévues de la demande d'achat : « 120 % », pas « 120 ».
$hd = achDocDemande(['id' => 366, 'created_at' => '2026-12-04 08:00:00', 'beginning_of_period' => '2026-12-04', 'requisition_period_days' => 14, 'sales_forecast' => 120, 'status' => 'PENDING',
    'materials' => [['id_material' => 1, 'material_name' => 'Beurre', 'qty_to_order' => 3]]], [], ['nom' => 'Magasin test'])['html'] ?? '';
verifie('B14 : la tuile « Ventes prévues » : 120 %', str_contains($txt($hd), 'Ventes prévues 120 %') || str_contains($txt($hd), "Ventes prévues 120\u{00A0}%"), $txt($hd));

// Le code du dashboard (achats.js, dashboard.js), lu comme source.
$js = (string) file_get_contents($racine . '/panel/public/dashboard/achats.js');
$dj = (string) file_get_contents($racine . '/panel/public/dashboard/dashboard.js');
$css = (string) file_get_contents($racine . '/panel/public/dashboard/achats.css');
$dcss = (string) file_get_contents($racine . '/panel/public/dashboard/dashboard.css');
verifie('B2 : Reçues ne titre plus « Valeur reçue HT » ; reçue ou estimée, c’est dit', !str_contains($js, 'Valeur reçue HT') && str_contains($js, "'reçue' : 'estimée'"));
verifie('B4 : livré, colis et compté se mettent à jour sans redessiner la vue', preg_match('/case \'livre\':[^\n]*rendreEnPlace\(\)/', $js) === 1 && preg_match('/case \'colis\':[^\n]*rendreEnPlace\(\)/', $js) === 1
    && preg_match('/case \'compte\':[^\n]*rendreEnPlace\(\)/', $js) === 1);
verifie('B5 : la TVA et le nom du fournisseur libre ne redessinent plus la vue à la première lettre', preg_match('/k === \'tva\' \|\| k === \'nom\'\)\) \{ rendre\(\)/', $js) === 0 && str_contains($js, 'nfBoutons('));
verifie('B7 : « Remettre à zéro » de l’inventaire prend les lignes affichées (invLignes)', preg_match('/st\.D\.stock\.lignes\.filter\(l => l\.cat === st\.inv\.cat\)/', $js) === 0);
verifie('B10 : jours et ventes ramenés dans leurs bornes à chaque changement', !str_contains($js, "change && +val >= 1") && !str_contains($js, "change && +val > 0"));
verifie('B11 : « Enregistrer » le minimum vide : refusé', str_contains($js, "case 'minimum-ok': if (String(m.v).trim() === '')"));
verifie('B13 : les états du fournisseur en français (NEW, FINALIZED, CANCELLED)', preg_match('/const PREP = \{[^}]*FINALIZED: \'Finalisée\'[^}]*CANCELLED: \'Annulée\'/', $js) === 1 && preg_match('/const PREP = \{[^}]*NEW: \'Nouvelle\'/', $js) === 1);
verifie('B15 : « Commander » depuis une demande reprend sa période, son début et ses ventes', preg_match('/case \'dem-commander\':[^\n]*jours:[^\n]*ventes:/', $js) === 1);
verifie('A1 : Échap ferme la fenêtre', str_contains($js, "ev.key === 'Escape' && st.mo"));
verifie('D2 : plus de bleu (#1f5f8b) pour « en trop »', !str_contains($css, '#1f5f8b'));
verifie('D3 : plus de ✓ en texte dans Achats', !str_contains($js, '✓'));
verifie('B8 : la recherche par SKU : contient, pas « commence par »', str_contains($dj, 'rcNorm(m.sku).includes(q)') && !str_contains($dj, 'String(m.sku).startsWith(q)'));
verifie('B16 : la valeur de la ligne au centime', preg_match('/<b>\$\{fU\(q \* m\.prix\)\}<\/b>/', $dj) === 1);
$i = strpos($dj, 'const rcNorm = '); $j = $i === false ? false : strpos($dj, 'Démarrage de la caméra', $i);
$bloc = $i !== false && $j !== false ? (string) preg_replace('#^\s*//.*$#m', '', substr($dj, $i, $j - $i)) : '';
verifie('D3 : les glyphes des réclamations (✓ ✕ ＋ ⌨) remplacés par des icônes', $bloc !== '' && preg_match('/[✓✕＋⌨]/u', $bloc) === 0);
verifie('D4 à D7 : les réclamations aux couleurs du design system (plus de bleu ni de marron en dur)', !preg_match('/\.rc-[a-z-]+[^{]*\{[^}]*(#0b4a7a|#e3eef8|#7a4a12|#24502f|#eef4fa|#fbe6d4|#8a3d0b)/', $dcss));

// --- Le test d'écran de la frappe (05/12/2026, décision 21 de l'audit complet) : panel/bin/frappe_banc.cjs, lancé à la
// main au banc. Ici, sans navigateur : il reste hors du déploiement, ne tape que dans un banc local, et ses sélecteurs
// existent encore dans achats.js (sinon il dirait « geste impossible » au lieu de ✓).
$frappe = __DIR__ . '/frappe_banc.cjs';
$srcFrappe = (string) @file_get_contents($frappe);
$deploiement = (string) @file_get_contents(__DIR__ . '/../../.github/workflows/deploy.yml');
verifie('21 : le test de frappe existe, hors des tests du déploiement (ni tests_*.php, ni sous public/)', $srcFrappe !== '' && !fnmatch('tests_*.php', basename($frappe))
    && !str_contains($deploiement, 'frappe_banc') && ($deploiement === '' || str_contains($deploiement, 'for t in */bin/tests_*.php')) && !is_file(__DIR__ . '/../public/dashboard/frappe_banc.cjs'));
preg_match_all('/data-champ="(\w+)"|suite\(p, \'(\w+)\'/', $srcFrappe, $mc);
preg_match_all('/data-act="(\w+)"/', $srcFrappe, $ma);
preg_match_all('/\.(ach-[a-z]+)\b/', $srcFrappe, $mk);
$champsF = array_values(array_unique(array_filter(array_merge($mc[1], $mc[2]))));
$actesF = array_values(array_unique($ma[1]));
$classesF = array_values(array_unique($mk[1]));
$achatsJs = (string) file_get_contents(__DIR__ . '/../public/dashboard/achats.js');
$manque = [];
// Un champ est écrit tel quel ou par stepper('nom', …) ; un geste est écrit tel quel ou choisi dans le gabarit, et a toujours son `case`.
foreach ($champsF as $c) { if (!str_contains($achatsJs, 'data-champ="' . $c . '"') && !str_contains($achatsJs, "stepper('" . $c . "'")) { $manque[] = 'champ ' . $c; } }
foreach ($actesF as $a) { if (!str_contains($achatsJs, 'data-act="' . $a . '"') && !(str_contains($achatsJs, "'" . $a . "'}\"") && str_contains($achatsJs, "case '" . $a . "':"))) { $manque[] = 'geste ' . $a; } }
foreach ($classesF as $k) { if (!preg_match('/\b' . preg_quote($k, '/') . '\b/', $achatsJs)) { $manque[] = 'classe ' . $k; } }
sort($champsF);
verifie('21 : les champs, les gestes et les classes que le test de frappe touche existent dans achats.js', $manque === [] && $champsF === ['colis', 'compte', 'livre', 'nfNom', 'nfTva']
    && count($actesF) >= 4 && count($classesF) >= 4, json_encode([$manque, $champsF, $actesF, $classesF]));
if ($node !== '') {
    $sortieF = []; $codeF = -1;
    exec(escapeshellarg($node) . ' ' . escapeshellarg($frappe) . ' http://banc.exemple.test 2>&1', $sortieF, $codeF);
    verifie('21 : hors de 127.0.0.1, le test de frappe refuse de se lancer (code 2), avant de charger un navigateur', $codeF === 2 && implode("\n", $sortieF) === 'le banc est sur 127.0.0.1', json_encode([$codeF, $sortieF]));
}

ob_end_flush();
echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);

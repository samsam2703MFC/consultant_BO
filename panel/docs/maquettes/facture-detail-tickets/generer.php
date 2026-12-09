<?php
declare(strict_types=1);
/**
 * Maquette « Facture : la page du détail des tickets » (09/12/2026). Compose, avec le vrai code de la pièce
 * (facDocFacture), une facture d'exemple FICTIVE de trois tickets : avant.html (la pièce d'aujourd'hui) et apres.html (la
 * même, plus une page « Détail des tickets » : chaque ticket, ses articles, son total). Rien n'est lu ni écrit ailleurs.
 *   php panel/docs/maquettes/facture-detail-tickets/generer.php
 *   node panel/docs/maquettes/facture-detail-tickets/capturer.cjs
 */
final class Db { public static function rows(string $s, array $a = []): array { return []; } public static function row(string $s, array $a = []): ?array { return null; } public static function exec(string $s, array $a = []): int { return 1; } }
final class PanelApi { public static function configured(): bool { return false; } }
function setting(string $k, mixed $d = null): mixed { return $d; }
function journalAdd(string $a, string $k, ?string $p, string $m): void {}
$R = __DIR__ . '/../../../src/';
require $R . 'clients_panel.php'; require $R . 'achats.php'; require $R . 'caisse.php'; require $R . 'factures.php';

// Trois tickets fictifs, une ligne par article et par ticket (la forme de `products` avec include=products).
$tk = [
    ['id' => 900101, 'ticket_key' => '1020092611100101', 'insert_timestamp' => '2026-11-10 17:42:00', 'id_payment_type' => 2],
    ['id' => 900102, 'ticket_key' => '1020092611140102', 'insert_timestamp' => '2026-11-14 17:46:00', 'id_payment_type' => 2],
    ['id' => 900103, 'ticket_key' => '1020092611200103', 'insert_timestamp' => '2026-11-20 09:36:00', 'id_payment_type' => 2],
];
$l = static fn (int $t, string $d, int $idp, string $nom, float $q, float $pu, float $rem) => ['id_transaction' => $t, 'sell_date' => $d, 'id_product' => $idp,
    'product_name' => $nom, 'quantity' => $q, 'unit_gross_price' => $pu, 'item_tax_perc' => 6, 'item_discount_value' => $rem, 'total_gross_value_after_discount' => round($q * $pu - $rem, 2)];
$P = [
    $l(900101, '2026-11-10 17:42:00', 11, 'Plateau mini sandwiches - 30 pièces', 10, 78.0, 39.0),
    $l(900101, '2026-11-10 17:42:00', 12, 'Mini - Croissant', 30, 1.0, 1.5),
    $l(900101, '2026-11-10 17:42:00', 13, 'Mini - Chocolat', 30, 1.0, 1.5),
    $l(900102, '2026-11-14 17:46:00', 11, 'Plateau mini sandwiches - 30 pièces', 10, 78.0, 39.0),
    $l(900102, '2026-11-14 17:46:00', 14, 'Cougnou - Sucre', 20, 2.9, 2.9),
    $l(900103, '2026-11-20 09:36:00', 12, 'Mini - Croissant', 15, 1.0, 0.75),
    $l(900103, '2026-11-20 09:36:00', 13, 'Mini - Chocolat', 15, 1.0, 0.75),
    $l(900103, '2026-11-20 09:36:00', 15, 'Mini - Frangipane', 30, 1.0, 1.5),
];
// Les lignes regroupées (ce que la page 1 imprime) : par produit et prix.
$G = [];
foreach ($P as $p) {
    $k = $p['id_product'];
    $G[$k] ??= ['id_product' => $k, 'product_name' => $p['product_name'], 'unit_gross_price' => $p['unit_gross_price'], 'item_tax_perc' => 6, 'quantity' => 0, 'total_gross_value_after_discount' => 0.0];
    $G[$k]['quantity'] += $p['quantity']; $G[$k]['total_gross_value_after_discount'] = round($G[$k]['total_gross_value_after_discount'] + $p['total_gross_value_after_discount'], 2);
}
$val = round(array_sum(array_column($P, 'total_gross_value_after_discount')), 2);
$o = ['id' => 7001, 'id_shop' => 2, 'invoice_number' => '260999', 'invoiced_date' => '2026-11-30', 'due_date' => '2026-11-30', 'deferral_invoice' => 0, 'date_of_payment' => null,
    'consignor_name' => 'Atelier by Exemple - Corbais', 'consignor_address_1' => 'Grand Route 1', 'consignor_address_2' => '1435 Corbais', 'consignor_tax_number' => 'BE0000000097',
    'consignor_phone' => '010.00.00.00', 'consignor_bank' => 'BE00000000000000',
    'consignee_name' => 'SOCIÉTÉ EXEMPLE (SRL)', 'consignee_address_1' => 'Rue Fictive 1', 'consignee_address_2' => '1450 Chastre', 'consignee_tax_number' => 'BE0000000196',
    'invoice_value' => $val, 'total_gross' => $val, 'grouped_products' => array_values($G), 'products' => $P];
$m = dmMagasinDe(['representative_name' => 'Atelier by Exemple - Corbais', 'billing_name' => 'SRL Exemple', 'street' => 'Grand Route', 'street_num' => '1', 'zip' => '1435',
    'city' => 'Corbais', 'full_tax_number' => 'BE0000000097', 'bank_iban' => 'BE00000000000000', 'bank_swift' => 'GEBABEBB']);

$doc = facDocFacture($o, $m, 'fr', $tk);
if ($doc === null) { fwrite(STDERR, "la pièce ne se compose pas\n"); exit(1); }
file_put_contents(__DIR__ . '/avant.html', str_replace(strstr($doc['html'], '<div class="saut">') ?: '</body></html>', '</body></html>', $doc['html']));

/** La page proposée : un tableau, un groupe par ticket (n°, date et heure ; son total à droite), ses articles dessous. */
function maqDetailTickets(array $o, array $tickets, string $lang): string
{
    $T = dmT($lang);
    $parTicket = [];
    foreach ((array) $o['products'] as $p) { $parTicket[(int) $p['id_transaction']][] = $p; }
    $cle = array_column($tickets, null, 'id');
    $R = []; $n = 0;
    foreach ($parTicket as $id => $L) {
        $t = $cle[$id] ?? [];
        $tot = array_sum(array_column($L, 'total_gross_value_after_discount'));
        $quand = date('d/m/Y H:i', strtotime((string) ($t['insert_timestamp'] ?? $L[0]['sell_date'])));
        $R[] = ['groupe' => 'Ticket ' . ($t['ticket_key'] ?? $id) . ' · ' . $quand, 'droite' => [['t' => dmEur($tot), 'b' => true]]];
        foreach ($L as $p) {
            $rem = (float) $p['item_discount_value'];
            $R[] = [$p['product_name'], dmQ((float) $p['quantity']), dmEur((float) $p['unit_gross_price']), $rem > 0.004 ? dmEur($rem) : '—', dmEur((float) $p['total_gross_value_after_discount'])];
        }
        $n++;
    }
    $R[] = ['total' => [$n . ' tickets', '', '', '', dmEur((float) $o['invoice_value'])]];
    return '<div class="saut"></div><h2>Détail des tickets</h2>'
        . dmTable([[$T['designation'], '', null], [$T['qte'], 'num', 14], [$T['pu'], 'num', 22], [$T['remise'], 'num', 22], [$T['total'], 'num', 26]], $R);
}
file_put_contents(__DIR__ . '/apres.html', str_replace('</body>', maqDetailTickets($o, $tk, 'fr') . '</body>', file_get_contents(__DIR__ . '/avant.html')));
// Le code mis en ligne (09/12/2026) : la pièce telle que facDocFacture la compose désormais, page du détail comprise.
file_put_contents(__DIR__ . '/code.html', $doc['html']);
echo "avant.html, apres.html, code.html\n";

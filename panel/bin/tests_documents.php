#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start();

/**
 * Tests des documents du dashboard magasin au design system (panel/src/doc_magasin.php et les pièces des Factures, de la
 * Caisse et des Achats, 03/12/2026) — sans base, sans réseau, sans moteur PDF : la page HTML que le moteur imprime.
 *
 *   php panel/bin/tests_documents.php
 *
 * La fiche du magasin lue par liste blanche (jamais le mot de passe de sa boîte mail), les formats (montants, quantités,
 * dates, mois, noms de fichier), le tableau, le gabarit (paysage, pied « Page n / N ») ; la facture (composée, ou null
 * quand une mention manque ou que les lignes ne retombent pas sur le total : l'original TF Buddy est alors servi), la note
 * de crédit (une seule par facture, ses lignes retirées), le récapitulatif du mois ; la correction de vente ; le bon de
 * commande, la demande d'achat.
 */

final class Db
{
    public static function rows(string $sql, array $a = []): array { return []; }
    public static function row(string $sql, array $a = []): ?array { return null; }
    public static function exec(string $sql, array $a = []): int { return 1; }
}
final class PanelApi
{
    public static function config(): array { return ['base' => 'https://tfb.test/api/v1']; }
    public static function configured(): bool { return true; }
    public static function sondeGet(string $p, int $t = 12): array { return ['code' => 404, 'corps' => null, 'erreur' => null]; }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { return ['code' => 404, 'data' => null, 'erreur' => null]; }
    public static function getParallele(array $c, int $n = 4, int $t = 25): array { return array_map(static fn () => null, $c); }
    public static function binaire(string $p): array { return [404, '', 'text/plain']; }
}
function tfbmJeton(): ?string { return null; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array { return null; }
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return []; }
function journalAdd(string $a, string $k, ?string $p, string $m): void {}

require __DIR__ . '/../src/clients_panel.php';
require __DIR__ . '/../src/achats.php';
require __DIR__ . '/../src/caisse.php';
require __DIR__ . '/../src/factures.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$texte = static fn (string $h) => html_entity_decode(strip_tags(str_replace('<br>', "\n", $h)), ENT_QUOTES, 'UTF-8');

echo "La fiche du magasin, par liste blanche\n";
$fiche = ['name' => 'Atelier By Exemple - Gosselies', 'billing_name' => 'SRL Boulangerie Exemple', 'street' => 'rue de l’Exemple', 'street_num' => '12', 'zip' => '6041',
    'city' => 'Gosselies', 'tax_number_prefixe' => 'BE', 'tax_number' => '0000000097', 'bank_iban' => 'BE00 0000 0000 0000', 'bank_swift' => 'gebabebb',
    'phone' => '+32 71 00 00 00', 'email_password' => 'LEURRE-NE-DOIT-PAS-SORTIR', 'email_login' => 'x@y.test', 'peppol_id' => ''];
$m = dmMagasinDe($fiche);
verifie('raison sociale, nom, adresse, CP ville', $m['raison'] === 'SRL Boulangerie Exemple' && $m['nom'] === 'Atelier By Exemple - Gosselies' && $m['adresse'] === 'rue de l’Exemple 12' && $m['cpVille'] === '6041 Gosselies');
verifie('TVA reconstituée, IBAN par 4, BIC en capitales', $m['tva'] === 'BE0000000097' && $m['iban'] === 'BE00 0000 0000 0000' && $m['bic'] === 'GEBABEBB');
verifie('ni mot de passe, ni identifiant, ni champ vide', !str_contains(json_encode($m), 'LEURRE') && !str_contains(json_encode($m), 'x@y.test') && !isset($m['peppol']));
verifie('seules les clés de la liste blanche', array_diff(array_keys($m), ['nom', 'raison', 'adresse', 'cpVille', 'lieu', 'lieuCp', 'tva', 'iban', 'bic', 'tel', 'peppol']) === []);
verifie('sans adresse de facturation : pas de lieu à part (l’adresse est la rue)', !isset($m['lieu']) && !isset($m['lieuCp']));
verifie('une fiche vide : rien', dmMagasinDe([]) === []);
verifie('nom court', dmCourt($m) === 'Gosselies');

echo "L'en-tête des documents, sur la forme réelle de la fiche (audit fonctionnel du 04/12/2026 : part 1, 8 ; part 2, 3 et 9 ; part 6, 3 et 4)\n";
// La forme vue en ligne (GET, clés seules) : `representative_name` le libellé, `name` le titulaire (des personnes ou une
// société), `billing_address` « rue n°, CP Commune » (parfois une autre commune que la fiche). Valeurs FICTIVES.
$reel = ['id' => 3, 'representative_name' => 'Atelier by Max & Sandra - Gosselies', 'name' => 'Prénom Exemple et Prénom Fictif', 'billing_name' => 'SRL Boulangerie Exemple',
    'billing_address' => 'rue de l’Exemple 12, 6041 Charleroi', 'billing_email' => 'compta@exemple.test', 'billing_contact' => 'Prénom Exemple', 'street' => 'rue de l’Exemple',
    'street_num' => '12', 'zip' => '6041', 'city' => 'Gosselies', 'full_tax_number' => 'BE0000000097', 'bank_iban' => 'BE00000000000000', 'bank_swift' => 'GEBABEBB',
    'bank_account_number' => 'LEURRE-BANQUE', 'bank_name' => 'LEURRE-BANQUE-NOM', 'phone' => '+32 71 00 00 00', 'email' => 'magasin@exemple.test',
    'email_password' => 'LEURRE-NE-DOIT-PAS-SORTIR', 'royalties_percentage' => 6];
$mr = dmMagasinDe($reel);
verifie('nom : le libellé du magasin, pas le titulaire', $mr['nom'] === 'Atelier by Max & Sandra - Gosselies' && !str_contains(json_encode($mr, JSON_UNESCAPED_UNICODE), 'Prénom'), json_encode($mr, JSON_UNESCAPED_UNICODE));
verifie('nom court : la ville (Objectifs, Analyse, noms de fichier)', dmCourt($mr) === 'Gosselies');
verifie('adresse avec un code postal : pas de « CP ville » en plus (une seule commune)', $mr['adresse'] === 'rue de l’Exemple 12, 6041 Charleroi' && !isset($mr['cpVille']));
verifie('ni le mot de passe, ni la banque hors IBAN/BIC, ni le reste', !preg_match('/LEURRE|compta@|magasin@|royalt/', json_encode($mr)) && array_diff(array_keys($mr), ['nom', 'raison', 'adresse', 'cpVille', 'lieu', 'lieuCp', 'tva', 'iban', 'bic', 'tel', 'peppol']) === []);
verifie('adresse de facturation distincte : le lieu du magasin à part (rue, n°, CP ville)', $mr['lieu'] === 'rue de l’Exemple 12' && $mr['lieuCp'] === '6041 Gosselies', json_encode($mr, JSON_UNESCAPED_UNICODE));
verifie('un autre code postal dans l’adresse : pas de « CP ville » non plus', !isset(dmMagasinDe(['billing_address' => 'Grote Markt 1, 1500 Halle', 'zip' => '1501', 'city' => 'Buizingen'])['cpVille']));
verifie('sans libellé : le titulaire (comme avant)', dmMagasinDe(['name' => 'Atelier Exemple'])['nom'] === 'Atelier Exemple');
$em = $texte(dmEmetteur($mr, 'fr'));
verifie('émetteur : le libellé en tête, puis la raison sociale, une commune', str_starts_with(trim(str_replace('Émetteur', '', $em)), 'Atelier by Max & Sandra - Gosselies') && str_contains($em, 'SRL Boulangerie Exemple')
    && substr_count($em, '6041') === 1 && !str_contains($em, 'Prénom'), $em);
verifie('pied légal : la raison sociale', str_starts_with(dmPied($mr, 'Inventaire', 'fr'), 'SRL Boulangerie Exemple · Inventaire'));
$Rr = facDocRecap([], $mr, '2026-11');
verifie('récapitulatif : « Novembre 2026 · <libellé> »', str_contains($Rr['html'], 'Novembre 2026 · Atelier by Max &amp; Sandra - Gosselies'));
$Br = achDocCommande(['id' => 501, 'id_shop' => 3, 'order_key' => 'K', 'id_supplier' => 11, 'supplier_name' => 'F', 'order_date' => '2026-12-01 09:12:00', 'status' => 'IN_TRANSIT',
    'products' => [['line_key' => 'L1', 'id_material' => 211, 'material_name' => 'Beurre', 'unit_name' => 'kg', 'pack_size_in_base_unit' => 10, 'pack_price_net' => 89.0, 'ordered_qty' => 1]]], null, $mr);
$tBr = $Br ? $texte($Br['html']) : '';
// « Livrer à » : le lieu du magasin ; l'adresse de facturation dans l'encadré Facturation (décision du 04/12/2026, audit :
// le bon imprimait l'adresse de facturation comme lieu de livraison). Une commune par bloc.
$livrerBr = preg_match('#<table class="parties"[^>]*><tr><td>(.*?)</td>#s', $Br['html'] ?? '', $x) ? $texte($x[1]) : '';
$factBr = preg_match('#<div class="box"><div class="lab">Facturation</div>(.*?)</div>#s', $Br['html'] ?? '', $y) ? $texte($y[1]) : '';
verifie('Achats (bon de commande) : le libellé, rien de la fiche hors liste', str_contains($tBr, 'Atelier by Max & Sandra - Gosselies')
    && !str_contains($tBr, 'Prénom') && !str_contains($Br['html'] ?? '', 'LEURRE'), $tBr);
verifie('bon de commande : « Livrer à » le lieu du magasin, pas l’adresse de facturation', str_contains($livrerBr, 'rue de l’Exemple 12') && str_contains($livrerBr, '6041 Gosselies')
    && !str_contains($livrerBr, 'Charleroi') && str_contains($livrerBr, 'Tél. +32 71 00 00 00'), $livrerBr);
verifie('bon de commande : l’adresse de facturation dans l’encadré Facturation', str_contains($factBr, 'rue de l’Exemple 12, 6041 Charleroi') && str_contains($factBr, 'SRL Boulangerie Exemple'), $factBr);

echo "Formats\n";
verifie('montant « 1 234,50 € »', preg_replace('/\s/u', ' ', dmEur(1234.5)) === '1 234,50 €', dmEur(1234.5));
verifie('quantités : 3, 1,5, 0,25', dmQ(3.0) === '3' && dmQ(1.5) === '1,5' && dmQ(0.25) === '0,25' && dmQ(null) === '—');
verifie('pourcentage « 5,5 % »', dmPct(5.5) === "5,5\u{00A0}%");
verifie('date « 06/11/2026 », illisible : vide', dmDate('2026-11-06 10:00:00') === '06/11/2026' && dmDate('') === '' && dmDate(null) === '');
verifie('mois « novembre 2026 »', dmMois('2026-11') === 'novembre 2026' && dmMois('xx') === 'xx');
verifie('nom de fichier sûr', dmFichier('Note-de-crédit', 'NC/3 2026', 'été') === 'Note-de-credit_NC-3-2026_ete', dmFichier('Note-de-crédit', 'NC/3 2026', 'été'));
verifie('nom de fichier vide : « document »', dmFichier('', '/') === 'document');

echo "Tableau et gabarit\n";
$t = dmTable([['Produit', '', null], ['Qté', 'num', 16]], [['<b>x</b>', '2'], ['groupe' => 'Catégorie'], ['total' => ['Total', '3']], [['t' => 'Rouge', 'c' => 'ko', 's' => 'dessous'], '1']]);
verifie('texte échappé', str_contains($t, '&lt;b&gt;x&lt;/b&gt;') && !str_contains($t, '<b>x</b>'));
verifie('colonne numérique à droite', substr_count($t, 'class="num"') >= 3);
verifie('ligne de groupe sur toute la largeur', str_contains($t, '<tr class="grp"><td colspan="2">Catégorie</td>'));
verifie('ligne de total, cellule colorée, précision', str_contains($t, '<tr class="tot">') && str_contains($t, 'class="c-ko"') && str_contains($t, '<span class="sub">dessous</span>'));
verifie('tableau vide : le texte dit', str_contains(dmTable([['A', '', null]], [], 'Rien.'), 'Rien.'));
$d = dmDoc(['type' => 'Facture', 'refs' => 'F-1', 'corps' => '<p>x</p>', 'pied' => 'SRL "X" · facture', 'paysage' => true]);
verifie('paysage déclaré', str_contains($d, 'size:A4 landscape'));
verifie('pied : texte échappé pour CSS, « Page n / N »', str_contains($d, 'SRL \\"X\\" · facture') && str_contains($d, 'counter(page) " / " counter(pages)'));
verifie('Gotham intégrée, ni flexbox ni grid ni variables', str_contains($d, "font-family:'GothamDoc'") && !preg_match('/display:\s*(flex|grid)|var\(--|calc\(/', dmCss()));
// La graisse (04/12/2026, docs/maquettes/documents-graisse, A) : wkhtmltopdf range les fichiers Gotham sous leur nom interne
// et ne distingue que 100-200 (le Light) et 300-500 (« normal », le Medium ; le Regular du moteur s'il est chargé) ; un 700
// devient un faux gras. Les documents ont donc leur famille, Light en 200 et Medium en 500, au-dessus de celle du moteur.
$css = dmCss();
preg_match_all('/@font-face\{font-family:\'([^\']+)\';src:url\([^)]*\) format\(\'opentype\'\);font-weight:(\d+)/', dmPolices(), $ff, PREG_SET_ORDER);
verifie('deux faces seulement : GothamDoc Light (200) et Medium (500)', array_map(static fn ($x) => $x[1] . ' ' . $x[2], $ff) === ['GothamDoc 200', 'GothamDoc 500'],
    json_encode(array_map(static fn ($x) => $x[1] . ' ' . $x[2], $ff)));
verifie('la famille des documents passe au-dessus de celle du moteur des PDF (!important, plus précise)',
    str_contains($css, "html body,html body *:not(code):not(pre){font-family:'GothamDoc',Helvetica,Arial,sans-serif !important}"));
$sansFaces = (string) preg_replace('/@font-face\{[^}]*\}/', '', $css);
preg_match_all('/font(?:-weight)?:\s*(\d00)\b/', $sansFaces . dmPiedHtml('X', 'fr') . $d, $pw);
verifie('aucune autre graisse que 200 (texte) et 500 (accents) : ni 400 ni 700', $pw[1] !== [] && array_diff(array_unique($pw[1]), ['200', '500']) === [],
    implode(',', array_unique($pw[1])));
verifie('le texte en 200, les accents en 500', str_contains($css, "body{margin:0;font:200 11px/1.5 'GothamDoc'") && str_contains($css, 'b,strong{font-weight:500}')
    && str_contains($css, '.tu .v{font-size:15px;font-weight:500') && str_contains($css, '.t .tot td{border-top:1px solid ' . DOC_LINE . ';border-bottom:0;font-weight:500'));
verifie('le pied wkhtmltopdf aussi : GothamDoc en 200, police par fichier', str_contains(dmPiedHtml('X', 'fr'), "font:200 8.5px/1.6 'GothamDoc'") && str_contains(dmPiedHtml('X', 'fr'), "url('file://"));
verifie('langue par défaut fr', str_contains($d, '<html lang="fr">'));
verifie('pied wkhtmltopdf : page / topage', str_contains(dmPiedHtml('X', 'nl'), 'Pagina') && str_contains(dmPiedHtml('X', 'fr'), 'v.topage'));

echo "Facture\n";
$facture = ['id' => 6002, 'id_shop' => 3, 'invoice_number' => 'F-3-2026-0102', 'invoiced_date' => '2026-10-09', 'due_date' => '2026-10-23', 'was_paid' => 0,
    'consignee_name' => 'Fiduciaire Exemple', 'consignee_address_1' => 'rue Circulaire 2', 'consignee_address_2' => 'Gosselies', 'consignee_tax_number' => 'BE0000000196',
    'invoice_value' => 96.0, 'invoice_value_after_corrections' => 89.2, 'total_gross' => 96.0, 'corrections' => [['id' => 7001, 'correction_number' => 'NC-3-2026-0004', 'invoiced_date' => '2026-10-14', 'total_gross' => -6.80]],
    'after_corrections' => ['grouped_products' => [
        ['product_name' => 'Club', 'unit_gross_price' => 6.2, 'item_tax_perc' => 6, 'quantity_original' => 10, 'quantity_after_corrections' => 10, 'total_gross_value_after_discount' => 62.0],
        ['product_name' => 'Jus d’orange', 'product_portion_label' => '33 cl', 'unit_gross_price' => 3.4, 'item_tax_perc' => 6, 'quantity_original' => 10, 'quantity_after_corrections' => 8, 'total_gross_value_after_discount' => 27.2],
    ]]];
$L = facDocLignesEmises($facture);
verifie('lignes émises : la quantité d’origine, son total', $L[1]['q'] == 10.0 && $L[1]['total'] === 34.0 && $L[1]['qa'] == 8.0 && $L[1]['portion'] === '33 cl');
$tx = facDocTvaParTaux($L);
verifie('TVA par taux depuis le TTC', isset($tx['6']) && abs($tx['6'][0] + $tx['6'][1] - 96.0) < 0.001 && $tx['6'][1] === 5.43, json_encode($tx));
$F = facDocFacture($facture, $m, 'fr');
$tF = $F ? $texte($F['html']) : '';
verifie('composée', $F !== null);
verifie('émetteur, client, numéro, échéance', str_contains($tF, 'SRL Boulangerie Exemple') && str_contains($tF, 'TVA BE0000000097') && str_contains($tF, 'Fiduciaire Exemple')
    && str_contains($tF, 'F-3-2026-0102') && str_contains($tF, '23/10/2026'));
// Audit fonctionnel du 04/12/2026, part 2, « Différent » 4 : TF Buddy ne donne pas de communication, rien ne s'invente.
verifie('à payer, IBAN, pas de « Communication » inventée', str_contains($tF, 'À payer') && str_contains($tF, 'BE00 0000 0000 0000') && !str_contains($tF, 'Communication'), $tF);
verifie('la communication que TF Buddy donne : imprimée', preg_match('/Communication\s*\+\+\+090\/9337\/55493\+\+\+/u', $texte(facDocFacture(['payment_reference' => '+++090/9337/55493+++'] + $facture, $m, 'fr')['html'] ?? '')) === 1);
verifie('la note de crédit est citée', str_contains($tF, 'NC-3-2026-0004'));
verifie('rien de la fiche hors liste', !str_contains($F['html'] ?? '', 'LEURRE'));
$FN = facDocFacture($facture, $m, 'nl');
verifie('en néerlandais', $FN !== null && str_contains($FN['html'], 'Factuur') && str_contains($FN['html'], 'Te betalen') && str_contains($FN['html'], 'lang="nl"'));
verifie('payée : « Payée le », ni IBAN', ($P = facDocFacture(['was_paid' => 1, 'date_of_payment' => '2026-10-10'] + $facture, $m, 'fr')) !== null
    && str_contains($P['html'], 'Payée le') && !str_contains($P['html'], 'BE00 0000'));
verifie('sans TVA du magasin : null (l’original)', facDocFacture($facture, array_diff_key($m, ['tva' => 1]), 'fr') === null);
verifie('sans client : null', facDocFacture(['consignee_name' => ''] + $facture, $m, 'fr') === null);
verifie('lignes qui ne retombent pas sur le total : null', facDocFacture(['invoice_value' => 99.0] + $facture, $m, 'fr') === null);
verifie('à 2 cents près : composée', facDocFacture(['invoice_value' => 96.02] + $facture, $m, 'fr') !== null);
verifie('sans ligne : null', facDocFacture(['after_corrections' => ['grouped_products' => []], 'grouped_products' => []] + $facture, $m, 'fr') === null);

echo "Note de crédit\n";
$N = facDocAvoir($facture, 7001, $m, 'fr');
$tN = $N ? $texte($N['html']) : '';
verifie('composée : la ligne retirée, 2 × 3,40', $N !== null && str_contains($tN, 'Jus d’orange') && !str_contains($tN, 'Club') && str_contains($tN, 'Total à déduire'));
verifie('montant 6,80 €, sur la facture', preg_match('/6,80\s€/u', $tN) === 1 && str_contains($tN, 'sur la facture F-3-2026-0102'));
$deux = $facture; $deux['corrections'][] = ['id' => 7002, 'correction_number' => 'NC-2', 'total_gross' => -6.2];
verifie('deux notes sur la facture : null (l’original)', facDocAvoir($deux, 7001, $m, 'fr') === null);
verifie('montant qui ne retombe pas : null', facDocAvoir(['corrections' => [['total_gross' => -9.99] + $facture['corrections'][0]]] + $facture, 7001, $m, 'fr') === null);
verifie('une autre note : null', facDocAvoir($facture, 7999, $m, 'fr') === null);

echo "Factures du mois\n";
$R = facDocRecap([facFacture($facture, [], '2026-12-03'), facFacture(['id' => 6003, 'invoice_number' => 'F-3-2026-0103', 'invoiced_date' => '2026-10-20', 'was_paid' => 1,
    'date_of_payment' => '2026-10-21', 'consignee_name' => 'Client B', 'invoice_value' => 10.0, 'total_net' => 9.43, 'total_tax' => 0.57], [], '2026-12-03')], $m, '2026-10');
$tR = $texte($R['html']);
verifie('paysage, mois écrit', str_contains($R['html'], 'size:A4 landscape') && str_contains($tR, 'Octobre 2026'));
verifie('état écrit, pas de badge', str_contains($tR, 'payée') && str_contains($tR, 'en retard') && !str_contains($R['html'], 'badge'));
verifie('notes de crédit dessous, total après NC', str_contains($tR, 'Notes de crédit') && str_contains($tR, 'NC-3-2026-0004') && str_contains($tR, 'après NC'));
verifie('2 factures', str_contains($tR, '2 factures'));

echo "Correction de vente\n";
$c = caiCorrectionDetail(['header' => ['id' => 92, 'correction_number' => 'COR-3-2026-0014', 'created_at' => '2026-12-03 13:51:00', 'status' => 'SETTLED'],
    'original_sale_snapshot' => ['id_original_transaction' => 5, 'ticket_key' => '3202612030000005', 'insert_timestamp' => '2026-12-03 06:50:00'],
    'payment_snapshot' => ['original' => ['name' => 'Espèces'], 'refund' => ['name' => 'Espèces']], 'totals' => ['gross_delta' => -2.9, 'tax_delta' => -0.16],
    'items' => [['product_name_snapshot' => 'Baguette', 'unit_gross_price_snapshot' => 2.9, 'original_quantity' => 2, 'quantity_corrected' => 1, 'gross_delta' => -2.9]],
    'events' => [['created_at' => '2026-12-03 13:51:00', 'event_type' => 'CREATED', 'reason' => 'Tombé au comptoir.', 'gross_effect' => -2.9]]]);
$C = caiDocCorrection($c, $m);
$tC = $texte($C['html']);
verifie('numéro, ticket, rendu en espèces, réglée', str_contains($tC, 'COR-3-2026-0014') && str_contains($tC, '3202612030000005') && str_contains($tC, 'espèces') && str_contains($tC, 'réglée'));
verifie('HT + TVA = total rendu', str_contains($tC, '2,74') && str_contains($tC, '0,16') && str_contains($tC, 'Total rendu'));
verifie('motif dans l’historique', str_contains($tC, 'Historique') && str_contains($tC, 'Tombé au comptoir.'));
$c['statut'] = 'annulee';
verifie('annulée : dite, et le montant n’est pas « rendu »', str_contains($texte(caiDocCorrection($c, $m)['html']), 'Montant (annulé)'));

echo "Achats\n";
$cmd = ['id' => 501, 'id_shop' => 3, 'order_key' => 'SLF-2026-1203', 'id_supplier' => 11, 'supplier_name' => 'Fournisseur Exemple', 'order_date' => '2026-12-01 09:12:00',
    'planned_delivery_date' => '2026-12-03', 'status' => 'IN_TRANSIT', 'products' => [
        ['line_key' => 'L1', 'id_material' => 211, 'material_name' => 'Beurre 82 %', 'supplier_sku' => 'S11-211', 'unit_name' => 'kg', 'pack_size_in_base_unit' => 10, 'pack_price_net' => 89.0, 'ordered_qty' => 4],
        ['line_key' => 'L2', 'id_material' => 212, 'material_name' => 'Crème', 'supplier_sku' => 'S11-212', 'unit_name' => 'l', 'pack_size_in_base_unit' => 6, 'pack_price_net' => 25.2, 'ordered_qty' => 3]]];
$B = achDocCommande($cmd, ['id' => 11, 'nom' => 'Fournisseur Exemple', 'adresse' => 'Zoning 4 6220 Fleurus', 'email' => 'c@f.test', 'tel' => ''], $m);
$tB = $texte($B['html']);
verifie('bon de commande : livrer à, fournisseur, lignes', str_contains($tB, 'Livrer à') && str_contains($tB, 'Fournisseur Exemple') && str_contains($tB, 'S11-211') && str_contains($tB, 'en route'));
verifie('total HT 431,60', preg_match('/431,60\s€/u', $tB) === 1, $tB);
verifie('facturation au magasin', str_contains($tB, 'SRL Boulangerie Exemple') && str_contains($tB, 'BE0000000097'));
verifie('sans ligne : null', achDocCommande(['products' => []] + $cmd, null, $m) === null);
$D = achDocDemande(['id' => 366, 'id_shop' => 3, 'created_at' => '2026-12-01 14:26:00', 'employee' => ['name' => 'Max', 'surname' => 'D.'], 'beginning_of_period' => '2026-12-02',
    'requisition_period_days' => 7, 'status' => 'PENDING', 'estimated_value' => 387, 'materials' => [['id_material' => 211, 'qty_to_order' => 20], ['id_material' => 999, 'qty_to_order' => 2]]],
    [['id_material' => 211, 'material_name' => 'Beurre 82 %', 'category_name' => 'Produits laitiers', 'current_quantity' => 6, 'unit_name' => 'kg']], $m);
$tD = $texte($D['html']);
verifie('demande : période, matières par catégorie, stock', str_contains($tD, '02/12/2026 → 08/12/2026') && str_contains($tD, 'Produits laitiers') && str_contains($tD, 'Beurre 82 %') && str_contains($tD, 'en attente'));
verifie('matière inconnue du stock : nommée par son numéro', str_contains($tD, 'matière n° 999'));

ob_end_flush();
echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);

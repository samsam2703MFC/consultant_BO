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

echo "Reçu d'un ticket non facturé (05/12/2026, demande de Sam « refaire l'ux du fichier »)\n";
// Six lignes à 6 %, 30,70 € en espèces ; la TVA de TF Buddy telle qu'il l'écrit (TTC × taux), qui ne doit pas servir.
$lig = static fn (int $id, string $n, float $q, float $pu, float $rem = 0.0, ?float $t = 6.0) => ['id' => $id, 'product_name' => $n, 'quantity' => $q, 'unit_gross_price' => $pu,
    'item_discount_value' => $rem, 'total_gross_value_after_discount' => round($q * $pu - $rem, 2), 'total_tax_value_after_discount' => round(($q * $pu - $rem) * 0.06, 2)] + ($t !== null ? ['item_tax_perc' => $t] : []);
$tk = ['id' => 9, 'ticket_key' => '3202612050000009', 'insert_time' => '2026-12-05 12:12:39', 'id_payment_type' => 1, 'deferral_payment' => 0, 'id_client' => null,
    'total_gross_amount_after_discount' => 30.7, 'discount_total_value' => 0,
    'products' => [$lig(1, 'Quiche Grecque', 1, 13.9), $lig(2, 'Focaccia - Olives', 1, 3.7), $lig(3, 'Cougnou - Sucre & Raisin', 1, 2.9), $lig(4, 'Cougnou - Sucre & Chocolat', 1, 2.9),
        $lig(5, 'Melocake Lait', 1, 4.2), $lig(6, 'Pain 10 Céréales', 1, 3.1)]];
$rc = caiRecu($tk);
verifie('six lignes, 6 % : base 28,96 €, TVA 1,74 € (TTC × 6 ÷ 106, pas TTC × 6 %)', $rc !== null && count($rc['lignes']) === 6 && $rc['tva'] === [['taux' => 6.0, 'base' => 28.96, 'tva' => 1.74, 'ttc' => 30.7]], json_encode($rc['tva'] ?? null));
$Rc = caiDocRecu($rc, $m); $tRc = $texte($Rc['html']);
verifie('« Reçu », le numéro du ticket, la date à l’heure, le paiement', str_contains($tRc, 'Reçu') && str_contains($tRc, 'Ticket 3202612050000009') && str_contains($tRc, '05/12/2026 à 12:12') && str_contains($tRc, 'espèces'));
verifie('virgules et « € », Total HT, TVA 6 %, Total payé', str_contains($tRc, "13,90\u{00A0}€") && str_contains($tRc, 'Total HT') && str_contains($tRc, "TVA 6\u{00A0}%") && str_contains($tRc, "1,74\u{00A0}€")
    && str_contains($tRc, 'Total payé') && str_contains($tRc, "30,70\u{00A0}€") && !preg_match('/\d\.\d{2}/', $texte(explode('<body>', $Rc['html'])[1] ?? '')));
verifie('sans remise : pas de colonne Remise ; un seul taux : pas de colonne TVA', !str_contains($Rc['html'], '>Remise<') && !preg_match('#<th[^>]*>TVA</th>#', $Rc['html']));
verifie('pas de mot de passe de la fiche, pas de badge', !str_contains($Rc['html'], 'LEURRE') && !str_contains($Rc['html'], 'badge'));
$tk2 = $tk; $tk2['products'][2] = $lig(3, 'Cougnou - Sucre & Raisin', 1, 2.9, 2.9); $tk2['total_gross_amount_after_discount'] = 27.8;
$tR2 = $texte(caiDocRecu(caiRecu($tk2), $m)['html']);
verifie('une remise : la colonne Remise, sa ligne seule « −2,90 € »', str_contains(caiDocRecu(caiRecu($tk2), $m)['html'], '>Remise<') && substr_count($tR2, '−') === 1 && str_contains($tR2, "−2,90\u{00A0}€"));
$tk3 = $tk; $tk3['products'][0] = $lig(1, 'Café', 1, 13.9, 0, 21.0);
$rc3 = caiRecu($tk3); $H3 = caiDocRecu($rc3, $m)['html'];
verifie('deux taux : une ligne de TVA par taux, et le taux sur chaque ligne', count($rc3['tva']) === 2 && $rc3['tva'][0]['taux'] === 6.0 && $rc3['tva'][1]['base'] === 11.49 && $rc3['tva'][1]['tva'] === 2.41
    && str_contains($texte($H3), "TVA 21\u{00A0}%") && preg_match('#<th[^>]*>TVA</th>#', $H3) === 1, json_encode($rc3['tva']));
$tk4 = $tk; $tk4['products'][1] = $lig(2, 'Focaccia - Olives', 1, 3.7, 0, null);
verifie('une ligne sans taux : null (l’original est servi)… sauf si correction-state le donne', caiRecu($tk4) === null && caiRecu($tk4, [2 => 6.0]) !== null);
$tk5 = $tk; $tk5['total_gross_amount_after_discount'] = 31.7;
verifie('des lignes qui ne retombent pas sur le total : null ; sans ligne : null', caiRecu($tk5) === null && caiRecu(['products' => []] + $tk) === null);
$tk6 = $tk + ['correction_flags' => ['is_fully_corrected' => false], 'active_corrections_count' => 1]; $tk6['id_client'] = 801; $tk6['client_name'] = 'Client Fictif';
$t6 = $texte(caiDocRecu(caiRecu($tk6), $m)['html']);
verifie('un client rattaché : nommé ; un ticket corrigé depuis : une ligne le dit', str_contains($t6, 'Client Fictif') && str_contains($t6, 'corrigé depuis'));
$srcC = (string) file_get_contents(__DIR__ . '/../src/caisse.php');
verifie('la route : un ticket non facturé se compose, l’original à côté (original=1) et en repli, sous le même nom', preg_match("#if \(\\\$original\) \{ dmOriginal\('/transactions/' \. \\\$id \. '/receipt', \\\$nom\); \}#", $srcC) === 1
    && str_contains($srcC, '$rc = caiRecu($o, caiTauxDesLignes($o, $id));') && str_contains($srcC, '$doc = caiDocRecu($rc, dmMagasin($shop));'));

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
verifie('demande : période, matières par catégorie, stock', str_contains($tD, 'du 02/12/2026 au 08/12/2026') && str_contains($tD, 'Produits laitiers') && str_contains($tD, 'Beurre 82 %') && str_contains($tD, 'en attente'));
verifie('matière inconnue du stock : nommée par son numéro', str_contains($tD, 'matière n° 999'));

echo "Audit complet du 05/12/2026, part 4 : documents et visionneuse\n";
// D1 : un état « à traiter » en encre Medium ; le Ruby au filet, au total dû et à l'encadré seulement.
$css = dmCss();
verifie('D1 : .c-ko en encre Medium, plus en Ruby', str_contains($css, '.c-ko{color:' . DOC_INK . ';font-weight:500}') && !str_contains($css, '.c-ko{color:' . DOC_RUBY));
// D2 : des caractères de Gotham (le PDF prenait U+202F, « → », « ☐ » dans une police de secours).
verifie('D2 : les montants et les quantités : espace insécable U+00A0, plus d’espace fine U+202F', docMontant(1234567.5) === "1\u{00A0}234\u{00A0}567,50\u{00A0}€"
    && dmQ(1234.0) === "1\u{00A0}234" && !str_contains(dmEur(98765.4) . dmQ(12345.5), "\u{202F}"), json_encode([docMontant(1234567.5), dmQ(1234.0)]));
verifie('D2 : la case à cocher dessinée en CSS (.c-case)', str_contains($css, ".c-case:before{content:'';display:inline-block;width:8px;height:8px;border:1px solid " . DOC_INK)
    && str_contains(dmTable([['A', '', null]], [[['t' => '', 'c' => 'case']]]), 'class="c-case"'));
$srcPrp = (string) file_get_contents(__DIR__ . '/../src/preparation_tfb.php');
verifie('D2 : les fiches de préparation sans « ☐ » ni U+202F', !str_contains($srcPrp, "['t' => '☐']") && !str_contains($srcPrp, '"\u{202F}"') && str_contains($srcPrp, "['t' => '', 'c' => 'case']"));
verifie('D2 : la Caisse, les Factures, les Achats : plus de « → » dans un document composé', !preg_match("/' → '/u", (string) file_get_contents(__DIR__ . '/../src/caisse.php'))
    && !preg_match("/'Période', [^\n]*' → '/u", (string) file_get_contents(__DIR__ . '/../src/achats.php')));
// D4, D5 : la visionneuse et la Caisse, aux jetons du design system.
$dcss = (string) file_get_contents(__DIR__ . '/../public/dashboard/doc.css');
// Le voile de .confirm, rgba(24, 18, 20, 0.42), a son jeton --veil depuis la décision 24 (écrit au jeton en 24b, 09/12/2026).
verifie('D4 : le voile de .confirm (--veil), le titre en 400, l’erreur en --danger, le fond --paper', str_contains($dcss, 'background:var(--veil)') && str_contains($dcss, '.doc-t b{display:block;font-weight:400;')
    && str_contains($dcss, '.doc-ko{color:var(--danger)}') && !str_contains($dcss, '#f2efea') && !str_contains($dcss, 'font-weight:700'));
$ccss = (string) file_get_contents(__DIR__ . '/../public/dashboard/caisse.css');
verifie('D5 : le montant corrigé en encre, plus en bleu hors jeton', str_contains($ccss, '.cai-bleu { color: var(--ink); }') && !str_contains($ccss, '#1f5f8b'));
// La visionneuse (doc.js), jouée par node avec un DOM simulé : B8 (l'original servi à la place du composé), A8 (le focus), D4 (le X).
$node = trim((string) shell_exec('command -v node 2>/dev/null'));
verifie('node est là', $node !== '');
if ($node !== '') {
    $h0 = tempnam(sys_get_temp_dir(), 'docp4'); $h = $h0 . '.cjs';
    file_put_contents($h, <<<'JS'
const fs = require('fs'), vm = require('vm');
const docL = {};
function noeud(parent, nom, tag) { return { tag, nom, parent, isConnected: true, focus() { if (tag === 'button' || tag === 'iframe') { D.activeElement = this; } }, getAttribute(k) { return k === 'data-doc' ? nom : null; } }; }
function modale() {
  const m = { id: '', h: '', cache: {}, isConnected: false, listeners: {},
    set innerHTML(v) { this.h = v; this.cache = {}; if (D.activeElement && D.activeElement.parent === this) { D.activeElement = D.body; } },
    get innerHTML() { return this.h; },
    elements() { const L = [], re = /<(button|div|iframe)\b([^>]*)>/g; let x; while ((x = re.exec(this.h))) { const a = x[2], dd = /data-doc="(\w+)"/.exec(a), cl = /class="([^"]*)"/.exec(a); L.push({ tag: x[1], doc: dd ? dd[1] : null, cls: cl ? cl[1] : '', dis: /\sdisabled/.test(a) }); } return L; },
    n(e, i) { return this.cache[i] || (this.cache[i] = noeud(this, e.doc || e.cls, e.tag)); },
    querySelector(sel) {
      const E = this.elements(), q = /^(button)?\[data-doc="(\w+)"\](:not\(\[disabled\]\))?$/.exec(sel);
      const i = q ? E.findIndex(e => e.doc === q[2] && (!q[1] || e.tag === q[1]) && (!q[3] || !e.dis)) : sel === '.doc-x' ? E.findIndex(e => /\bdoc-x\b/.test(e.cls)) : sel === '.doc-cadre' ? E.findIndex(e => /doc-cadre/.test(e.cls)) : -2;
      if (i === -2) { throw new Error('sélecteur ' + sel); }
      return i >= 0 ? this.n(E[i], i) : null;
    },
    querySelectorAll(sel) {
      if (sel !== '.doc-modale button:not([disabled]), .doc-modale iframe') { throw new Error('sélecteur ' + sel); }
      return this.elements().map((e, i) => [e, i]).filter(([e]) => (e.tag === 'button' && !e.dis) || e.tag === 'iframe').map(([e, i]) => this.n(e, i));
    },
    contains(x) { return !!x && x.parent === this; }, addEventListener(t, f) { this.listeners[t] = f; }, remove() { this.isConnected = false; } };
  return m;
}
const ouvreur = { nom: 'ouvreur', isConnected: true, focus() { D.activeElement = this; }, getAttribute() { return null; } };
const D = { body: { nom: 'body', appendChild(x) { x.isConnected = true; D.dernier = x; } }, activeElement: ouvreur, createElement: () => modale(),
  addEventListener(t, f) { docL[t] = f; }, removeEventListener(t, f) { if (docL[t] === f) { delete docL[t]; } } };
let xdoc = null;
const fetch = () => Promise.resolve({ ok: true, headers: { get: k => k === 'X-Document' ? xdoc : k === 'Content-Disposition' ? 'inline; filename="Facture_F-1.pdf"' : null }, blob: () => Promise.resolve({ type: 'application/pdf' }) });
const window = { matchMedia: () => ({ matches: false }), open() {} };
// Les minuteries longues (la libération de l'URL après 60 s) ne retiennent pas node.
const minuterie = (f, ms) => (ms > 1000 ? 0 : setTimeout(f, ms));
vm.runInNewContext(fs.readFileSync(process.argv[2], 'utf8'), { window, document: D, fetch, URL: { createObjectURL: () => 'blob:x', revokeObjectURL() {} }, setTimeout: minuterie, Promise, console });
const attendre = () => new Promise(r => setTimeout(r, 20));
const ouvrir = async x => { xdoc = x; window.DashDoc.ouvrir({ url: '/api/cockpit/dashboard/factures/document?type=facture&id=1', titre: 'Facture F-1', original: true }); await attendre(); return D.dernier.innerHTML; };
(async () => {
  const o = {};
  o.sans = await ouvrir(null);
  o.focusCharge = D.activeElement && D.activeElement.nom;
  const F = D.dernier.querySelectorAll('.doc-modale button:not([disabled]), .doc-modale iframe');
  o.ordre = F.map(f => f.nom);
  let pd = 0; const touche = (key, shiftKey) => docL.keydown({ key, shiftKey, preventDefault() { pd++; } });
  F[F.length - 1].focus(); touche('Tab', false); o.tabFin = D.activeElement.nom;
  F[0].focus(); touche('Tab', true); o.tabDebut = D.activeElement.nom;
  F[1].focus(); touche('Tab', false); o.tabMilieu = D.activeElement.nom; o.pd = pd;
  touche('Escape', false); o.retour = D.activeElement.nom; o.ecoute = !!docL.keydown;
  D.activeElement = ouvreur; o.compose = await ouvrir('compose'); touche('Escape', false);
  D.activeElement = ouvreur; o.refait = await ouvrir('refait'); touche('Escape', false);
  D.activeElement = ouvreur; o.telQuel = await ouvrir('tel-quel'); touche('Escape', false);
  D.activeElement = ouvreur; o.apres = await ouvrir(null); touche('Escape', false);
  process.stdout.write(JSON.stringify(o));
})().catch(e => process.stdout.write(JSON.stringify({ erreur: String(e && e.stack || e) })));
JS);
    $r = json_decode((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($h) . ' ' . escapeshellarg(__DIR__ . '/../public/dashboard/doc.js') . ' 2>&1'), true);
    @unlink($h0); @unlink($h);
    verifie('le harnais de la visionneuse a tourné', is_array($r) && !isset($r['erreur']), is_array($r) ? (string) ($r['erreur'] ?? '') : 'node n’a pas rendu de JSON');
    $r = is_array($r) ? $r + ['sans' => '', 'compose' => '', 'refait' => '', 'telQuel' => '', 'apres' => ''] : ['sans' => '', 'compose' => '', 'refait' => '', 'telQuel' => '', 'apres' => ''];
    verifie('B8 : l’original servi à la place du composé (sans X-Document) : dit sous le titre, sans bascule', str_contains($r['sans'], 'Facture_F-1.pdf · original TF Buddy')
        && !str_contains($r['sans'], 'data-doc="original"') && !str_contains($r['sans'], 'data-doc="compose"'), $r['sans']);
    verifie('B8 : le composé (X-Document: compose) ou la page refaite : la bascule « Original TF Buddy »', str_contains($r['compose'], 'data-doc="original"') && str_contains($r['compose'], 'Original TF Buddy')
        && !str_contains($r['compose'], '· original TF Buddy') && str_contains($r['refait'], 'data-doc="original"'));
    // Décision 10 (05/12/2026, variante B) : des pages de transfert laissées telles quelles (X-Document: tel-quel).
    verifie('10 : X-Document: tel-quel : « original TF Buddy, pages de transfert telles quelles » sous le titre, sans bascule',
        str_contains($r['telQuel'], 'Facture_F-1.pdf · original TF Buddy, pages de transfert telles quelles</span>') && !str_contains($r['telQuel'], 'data-doc="original"')
        && !str_contains($r['telQuel'], 'data-doc="compose"'), $r['telQuel']);
    verifie('10 : sans X-Document (ni avant ni après un « tel-quel ») : « original TF Buddy » seul', !str_contains($r['sans'], 'pages de transfert')
        && str_contains($r['apres'], 'Facture_F-1.pdf · original TF Buddy</span>'), $r['apres']);
    verifie('D4 : le X est un bouton icône (SVG), plus un « × »', str_contains($r['compose'], 'class="btn btn--sm btn--icon doc-x" data-doc="fermer" aria-label="Fermer"><svg') && !str_contains($r['compose'], '>×<'));
    verifie('A8 : le focus sur Fermer à l’ouverture, gardé après le chargement (pas sur le voile)', ($r['focusCharge'] ?? null) === 'fermer', json_encode($r['focusCharge'] ?? null));
    verifie('A8 : Tab reste dans la fenêtre (du dernier au premier, Maj+Tab du premier au dernier), sinon libre', ($r['ordre'] ?? null) === ['imprimer', 'telecharger', 'fermer', 'doc-cadre']
        && ($r['tabFin'] ?? null) === 'imprimer' && ($r['tabDebut'] ?? null) === 'doc-cadre' && ($r['tabMilieu'] ?? null) === 'telecharger' && ($r['pd'] ?? null) === 2, json_encode($r));
    verifie('A8 : Échap ferme et rend le focus au bouton qui avait ouvert ; l’écoute du clavier s’arrête', ($r['retour'] ?? null) === 'ouvreur' && ($r['ecoute'] ?? null) === false, json_encode([$r['retour'] ?? null, $r['ecoute'] ?? null]));
}

echo "Décision 12 de l'audit complet (05/12/2026, Sam : « retire TF Buddy des noms de fichier »)\n";
// Aucun « TF-Buddy » dans le code servi (le PHP de src et public, le JS de public, commentaires compris) de chaque domaine :
// un original de TF Buddy part sous le nom de son composé, sans suffixe, ou sous son nom à lui s'il n'en a pas.
$racine = dirname(__DIR__, 2); $suffixes = []; $vus = 0;
foreach (['panel', 'consultant', 'shared', 'marketing', 'formation', 'trooper', 'commercial'] as $dom) {
    foreach (['src', 'public'] as $sous) {
        $d = $racine . '/' . $dom . '/' . $sous;
        if (!is_dir($d)) { continue; }
        $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS),
            static fn ($f) => !in_array($f->getFilename(), ['vendor', 'node_modules', 'uploads'], true)));
        foreach ($it as $f) {
            $ext = strtolower($f->getExtension());
            if (!in_array($ext, ['php', 'js'], true)) { continue; }
            $vus++;
            foreach (explode("\n", (string) file_get_contents($f->getPathname())) as $i => $l) {
                if (preg_match('/TF[-_]Buddy/', $l)) { $suffixes[] = substr($f->getPathname(), strlen($racine) + 1) . ':' . ($i + 1); }
            }
        }
    }
}
verifie('12 : plus aucun « TF-Buddy » dans le PHP et le JS servis (' . $vus . ' fichiers lus)', $vus > 100 && $suffixes === [], implode(', ', $suffixes));
$srcR = (string) file_get_contents(__DIR__ . '/../src/rapports_tfb.php');
verifie('12 : Ventes et marge : l’original sous le nom du composé (Ventes-et-marge_<magasin>_<du>_<au>)', str_contains($srcR, "\$nom = dmFichier('Ventes-et-marge', dmCourt(\$m), \$du, \$au);")
    && !str_contains($srcR, "\$nom .= '_"));

echo "Décision 13 de l'audit complet (05/12/2026, Sam : « laisser seulement Ø ») : les émojis retirés, « ⌀ » écrit « Ø »\n";
$t13 = [
    ["\u{1F956} Gamme Standard", 'Gamme Standard', 'un émoji en tête'],
    ["\u{2744}\u{FE0F} Gamme Hivernale (Décembre à Février)", 'Gamme Hivernale (Décembre à Février)', 'un émoji et son sélecteur de variante (U+FE0F)'],
    ["180\u{2300}", '180Ø', '« 180⌀ » : « 180Ø », collé, pas de « diam. »'],
    ["\u{2300}28 cm", 'Ø28 cm', '« ⌀28 cm » : « Ø28 cm »'],
    ["Tarte (\u{2300} 28)", 'Tarte (Ø 28)', '« Tarte (⌀ 28) » : l’espace d’origine gardée'],
    ["A  B 180\u{2300}", 'A  B 180Ø', '« ⌀ » seul : le reste du texte à l’octet près (double espace gardée)'],
    ["Promo \u{1F389}", 'Promo', 'un émoji en fin de ligne'],
    ["Ligne 1 \u{1F384}\r\nLigne 2", "Ligne 1\r\nLigne 2", 'un émoji en fin de première ligne'],
    ["1\u{FE0F}\u{20E3} Premier", '1 Premier', 'une touche « 1️⃣ » : le chiffre reste'],
    ["Famille \u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467} ici", 'Famille ici', 'une famille liée par U+200D'],
    ["Belgique \u{1F1E7}\u{1F1EA}", 'Belgique', 'un drapeau'],
    ["\u{1F44D}\u{1F3FD} ok", 'ok', 'une teinte de peau'],
    ["Tarte (\u{1F353} fraise)", 'Tarte (fraise)', 'après « ( »'],
    ["Tarte (fraise \u{1F353}), x \u{1F956}, y", 'Tarte (fraise), x, y', 'avant « ) » et « , »'],
    ["la crêpe maison \u{1F60D} À l’occasion", 'la crêpe maison À l’occasion', 'entre deux mots : une seule espace'],
    ["a \u{1F956} \u{1F956} b", 'a b', 'deux émojis séparés d’une espace'],
    ["\u{1F956}", '', 'un émoji seul : rien'],
];
foreach ($t13 as [$avant13, $attendu13, $nom13]) { verifie('13 : ' . $nom13, dmTexte($avant13) === $attendu13, json_encode(dmTexte($avant13), JSON_UNESCAPED_UNICODE)); }
foreach (['© ® ™ → ≥ ½', 'ENTREMETS - 190Ø', 'Éclair café  (x2) , 12 €', '', "a\xC3\x28b"] as $tel13) {
    verifie('13 : tel quel, à l’octet près : ' . json_encode($tel13, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), dmTexte($tel13) === $tel13);
}
verifie('13 : nulle part « diam. »', !str_contains(dmTexte("180\u{2300} \u{2300}28"), 'diam') && !str_contains((string) file_get_contents(__DIR__ . '/../src/doc_magasin.php'), "' diam. '"));
verifie('13 : dmE passe par dmTexte, puis échappe', dmE("\u{1F956} <b>Tarte</b> 180\u{2300}") === '&lt;b&gt;Tarte&lt;/b&gt; 180Ø');
verifie('13 : le pied @page de la page format=html (dmCssTexte)', dmCssTexte("\u{1F95E} Chandeleur \"x\" 180\u{2300}") === 'Chandeleur \\"x\\" 180Ø');
$h13 = dmDoc(['type' => "\u{1F95E} Période de vente", 'refs' => "Chandeleur \u{1F95E}", 'titre' => "\u{1F95E} Chandeleur",
    'corps' => dmTitre("\u{1F956} Gamme Standard") . dmNote("ENTREMETS - 180\u{2300}") . dmTable([["Produit \u{2B50}"]], [[['t' => "Tarte \u{2300}28", 's' => "\u{2744}\u{FE0F} hiver"]]]),
    'pied' => "Atelier by Exemple · \u{1F95E} Chandeleur"]);
verifie('13 : un document entier : ni émoji ni « ⌀ » dans la page', preg_match('/[\x{2300}' . DM_EMOJIS . ']/u', $h13) === 0
    && str_contains($h13, 'ENTREMETS - 180Ø') && str_contains($h13, 'Tarte Ø28') && str_contains($h13, '<h2>Gamme Standard</h2>') && str_contains($h13, '<span class="sub">hiver</span>'),
    preg_match('/.{0,30}[\x{2300}' . DM_EMOJIS . '].{0,10}/u', $h13, $m13) ? $m13[0] : '');
verifie('13 : le pied du PDF (dmPiedHtml) aussi', preg_match('/[\x{2300}' . DM_EMOJIS . ']/u', dmPiedHtml("Atelier by Exemple · \u{1F95E} Chandeleur 180\u{2300}", 'fr')) === 0
    && str_contains(dmPiedHtml("Atelier by Exemple · \u{1F95E} Chandeleur 180\u{2300}", 'fr'), 'Atelier by Exemple · Chandeleur 180Ø'));
// Aucun document composé n'écrit lui-même un caractère que dmTexte retire (« ✓ », « ★ », « ☎ », « ☐ »…) : il disparaîtrait
// en silence. Lu dans le code (hors commentaires) de chaque module de panel/src qui compose au gabarit.
$fautifs13 = []; $lus13 = 0;
foreach (glob(__DIR__ . '/../src/*.php') ?: [] as $f13) {
    $src13 = (string) file_get_contents($f13);
    if (!preg_match('/\bdm(E|Doc|Table|Note|Titre|Tuiles|Encadre|PiedHtml|CssTexte|Sortie)\(/', $src13)) { continue; }
    $lus13++;
    foreach (token_get_all($src13) as $tk13) {
        if (!is_array($tk13) || in_array($tk13[0], [T_COMMENT, T_DOC_COMMENT], true)) { continue; }
        if (preg_match('/[\x{2300}' . DM_EMOJIS . ']/u', $tk13[1], $m13)) { $fautifs13[] = basename($f13) . ':' . $tk13[2] . ' « ' . $m13[0] . ' »'; }
    }
}
verifie('13 : aucun module qui compose au gabarit n’écrit lui-même un caractère retiré (' . $lus13 . ' fichiers lus)', $lus13 >= 10 && $fautifs13 === [], implode(', ', $fautifs13));

ob_end_flush();
echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);

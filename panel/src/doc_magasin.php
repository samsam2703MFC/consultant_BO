<?php
declare(strict_types=1);

require_once __DIR__ . '/../../shared/src/doc.php';

/**
 * Les documents du dashboard magasin, au design system (03/12/2026 ; Sam : « bien retravailler aussi les pdf et leur
 * output (niveau design system) »). Les PDF que le dashboard tendait tels que TF Buddy les rend (Achats, Caisse,
 * Factures, Produits) sont composés ici, depuis les données que TF Buddy donne : le gabarit A4 des documents de gestion,
 * version A (docs/DESIGN_SYSTEM.md §13.4, retenue le 06/11/2026) — papier blanc, Gotham (400 = Light, le texte ; 700 =
 * Medium, les seuls accents, comme les PDF de la Formation depuis le 19/11/2026 : « tout est trop en gras »), palette du
 * back-office, le Ruby à trois endroits au plus (filet d'en-tête, total dû, filet de l'encadré), ni aplat, ni pilule,
 * ni badge. Nombres à droite, « 1 234,50 € », dates « 06/11/2026 », « Page n / N » au pied.
 *
 * Écrit pour wkhtmltopdf 0.12.6 « patched qt », le moteur de production (rapPdfRendu, consultant/src/rapports.php) : ni
 * flexbox, ni grid, ni variables, ni calc ; des tableaux, des valeurs opaques (le filet rgba(34,34,34,.06) devient
 * #f2f2f2). Chromium (repli) et le navigateur posent le pied par les marges de @page.
 *
 * Rien n'est inventé : l'émetteur est la fiche du magasin dans TF Buddy, lue par liste blanche (jamais le mot de passe
 * de la boîte mail que la fiche porte aussi), et, sur une facture ou une note de crédit, ce que TF Buddy y a figé
 * (`consignor_*`, factures.php) ; une mention absente n'est pas écrite. Une pièce légale (facture, note de
 * crédit) dont une donnée obligatoire manque n'est pas recomposée : son original TF Buddy est servi. `original=1` sert
 * toujours l'original TF Buddy ; `format=html` sert la page (aperçu, tests).
 */

const DM_TEXTES = [
    'fr' => ['page' => 'Page', 'emetteur' => 'Émetteur', 'client' => 'Client', 'date' => 'Date', 'echeance' => 'Échéance', 'periode' => 'Période',
        'total' => 'Total', 'totalHt' => 'Total HT', 'tva' => 'TVA', 'totalTtc' => 'Total TTC', 'aPayer' => 'À payer', 'paiement' => 'Paiement',
        'iban' => 'IBAN', 'bic' => 'BIC', 'communication' => 'Communication', 'designation' => 'Désignation', 'qte' => 'Qté', 'pu' => 'PU TTC', 'puHt' => 'PU HT',
        'prix' => 'Prix TTC', 'produit' => 'Produit', 'portion' => 'Portion', 'genere' => 'édité le', 'magasin' => 'Magasin', 'reference' => 'Référence',
        'conditions' => 'Conditions', 'tvaNo' => 'TVA', 'tel' => 'Tél.', 'remise' => 'Remise', 'aDeduire' => 'à déduire', 'facture' => 'Facture',
        'note' => 'Note de crédit', 'surFacture' => 'sur la facture', 'payee' => 'Payée le', 'listePrix' => 'Liste des prix', 'valable' => 'Prix au',
        'b2b' => 'Prix entreprises', 'nProduits' => 'Produits', 'categorie' => 'Catégorie', 'aucun' => 'Aucune ligne.', 'tvaComprise' => 'Prix TVA comprise.',
        'po' => 'Bon de commande', 'tickets' => 'Tickets', 'typePaiement' => 'Type de paiement', 'sur' => 'sur',
        'motif' => 'Motif', 'dateFacture' => 'Date facture', 'dp' => "\u{00A0}: ", 'deA' => 'de %s à %s',
        'detailTickets' => 'Détail des tickets', 'ticket' => 'Ticket', 'ticketUn' => 'ticket', 'ticketPl' => 'tickets'],
    'nl' => ['page' => 'Pagina', 'emetteur' => 'Uitgever', 'client' => 'Klant', 'date' => 'Datum', 'echeance' => 'Vervaldatum', 'periode' => 'Periode',
        'total' => 'Totaal', 'totalHt' => 'Totaal excl. btw', 'tva' => 'Btw', 'totalTtc' => 'Totaal incl. btw', 'aPayer' => 'Te betalen', 'paiement' => 'Betaling',
        'iban' => 'IBAN', 'bic' => 'BIC', 'communication' => 'Mededeling', 'designation' => 'Omschrijving', 'qte' => 'Aantal', 'pu' => 'EP incl.', 'puHt' => 'EP excl.',
        'prix' => 'Prijs incl.', 'produit' => 'Product', 'portion' => 'Portie', 'genere' => 'opgemaakt op', 'magasin' => 'Winkel', 'reference' => 'Referentie',
        'conditions' => 'Voorwaarden', 'tvaNo' => 'Btw', 'tel' => 'Tel.', 'remise' => 'Korting', 'aDeduire' => 'in mindering', 'facture' => 'Factuur',
        'note' => 'Creditnota', 'surFacture' => 'op factuur', 'payee' => 'Betaald op', 'listePrix' => 'Prijslijst', 'valable' => 'Prijzen op',
        'b2b' => 'Bedrijfsprijzen', 'nProduits' => 'Producten', 'categorie' => 'Categorie', 'aucun' => 'Geen regels.', 'tvaComprise' => 'Prijzen incl. btw.',
        'po' => 'Bestelbon', 'tickets' => 'Kassatickets', 'typePaiement' => 'Betaalwijze', 'sur' => 'op',
        'motif' => 'Reden', 'dateFacture' => 'Factuurdatum', 'dp' => ': ', 'deA' => 'van %s naar %s',
        'detailTickets' => 'Detail van de kassatickets', 'ticket' => 'Kassaticket', 'ticketUn' => 'kassaticket', 'ticketPl' => 'kassatickets'],
    'en' => ['page' => 'Page', 'emetteur' => 'Issuer', 'client' => 'Customer', 'date' => 'Date', 'echeance' => 'Due date', 'periode' => 'Period',
        'total' => 'Total', 'totalHt' => 'Total excl. VAT', 'tva' => 'VAT', 'totalTtc' => 'Total incl. VAT', 'aPayer' => 'Amount due', 'paiement' => 'Payment',
        'iban' => 'IBAN', 'bic' => 'BIC', 'communication' => 'Reference', 'designation' => 'Description', 'qte' => 'Qty', 'pu' => 'Unit incl.', 'puHt' => 'Unit excl.',
        'prix' => 'Price incl.', 'produit' => 'Product', 'portion' => 'Portion', 'genere' => 'issued on', 'magasin' => 'Shop', 'reference' => 'Reference',
        'conditions' => 'Terms', 'tvaNo' => 'VAT', 'tel' => 'Tel.', 'remise' => 'Discount', 'aDeduire' => 'to deduct', 'facture' => 'Invoice',
        'note' => 'Credit note', 'surFacture' => 'on invoice', 'payee' => 'Paid on', 'listePrix' => 'Price list', 'valable' => 'Prices on',
        'b2b' => 'Business prices', 'nProduits' => 'Products', 'categorie' => 'Category', 'aucun' => 'No lines.', 'tvaComprise' => 'Prices include VAT.',
        'po' => 'Purchase order', 'tickets' => 'Receipts', 'typePaiement' => 'Payment type', 'sur' => 'on',
        'motif' => 'Reason', 'dateFacture' => 'Invoice date', 'dp' => ': ', 'deA' => 'from %s to %s',
        'detailTickets' => 'Receipt details', 'ticket' => 'Receipt', 'ticketUn' => 'receipt', 'ticketPl' => 'receipts'],
];
// 05/12/2026 (audit complet, part 4) : `motif` (B9, le motif d'une note de crédit), `dateFacture` et `dp` (D3 : « Invoice
// date », la ponctuation de chaque langue : « : » insécable en français, « : » collé en anglais et en néerlandais).
// `deA` (décision 11, 05/12/2026) : ce qui change sur une ligne d'une note de crédit, « Qté : de 12 à 10 ».
// `detailTickets`, `ticket`, `ticketUn`, `ticketPl` (09/12/2026) : la page « Détail des tickets » d'une facture (facDocDetailTickets).

function dmT(string $lang): array { return DM_TEXTES[$lang] ?? DM_TEXTES['fr']; }
/**
 * Les caractères des libellés de TF Buddy que Gotham n'a pas (décision 13 de l'audit complet, 05/12/2026 ; Sam devant la
 * planche : « laisser seulement Ø ») : le PDF les prenait dans une police de repli (Unifont, DejaVu Sans). À la
 * composition seulement — l'écran du dashboard et l'original de TF Buddy gardent les libellés tels quels :
 *   - « ⌀ » (U+2300) devient la lettre « Ø » (U+00D8, que Gotham a), à la même place, sans espace ajoutée : « 180⌀ »
 *     donne « 180Ø », « ⌀28 cm » donne « Ø28 cm » ; un « Ø » déjà là ne change pas ;
 *   - les émojis et pictogrammes sont retirés (DM_EMOJIS : U+2301–23FF, U+2600–27BF, U+2B00–2BFF, U+1F000–1FAFF), avec
 *     ce qui les accompagne (sélecteurs de variante U+FE00–FE0F, liant U+200D, touche U+20E3, étiquettes U+E0020–E007F) ;
 *   - les espaces que le retrait laisse sont retirées : en début ou en fin de ligne, après « ( » ou « [ », avant « ) »,
 *     « ] » ou « , » ; entre deux mots, il en reste une.
 * Un texte sans aucun de ces caractères sort tel quel, à l'octet près. Fonction pure.
 */
const DM_EMOJIS = '\\x{2301}-\\x{23FF}\\x{2600}-\\x{27BF}\\x{2B00}-\\x{2BFF}\\x{FE00}-\\x{FE0F}\\x{200D}\\x{20E3}\\x{1F000}-\\x{1FAFF}\\x{E0020}-\\x{E007F}';
function dmTexte(string $s): string
{
    if ($s === '' || preg_match('/[\\x{2300}' . DM_EMOJIS . ']/u', $s) !== 1) { return $s; }
    $s = str_replace("\u{2300}", "\u{00D8}", $s);
    // Une suite d'émojis, les espaces entre eux comprises.
    $e = '[' . DM_EMOJIS . ']+(?:[ \\t]*[' . DM_EMOJIS . ']+)*';
    return (string) preg_replace([
        '/(^|[(\\[])[ \\t]*' . $e . '[ \\t]*/mu',            // en début de ligne, après « ( » ou « [ »
        '/[ \\t]*' . $e . '[ \\t]*(?=\\r?$|[)\\],])/mu',     // en fin de ligne, avant « ) », « ] » ou « , »
        '/[ \\t]+' . $e . '[ \\t]*|' . $e . '[ \\t]+/u',     // entre deux mots : une espace
        '/' . $e . '/u',                                    // collé des deux côtés
    ], ['$1', '', ' ', ''], $s);
}
function dmE($v): string { return htmlspecialchars(dmTexte((string) $v), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/** « 1 234,50 € » (§13.1). */
function dmEur(?float $v, int $dec = 2): string { return docMontant($v === null ? null : round($v, $dec), $dec); }
/** « 1 234 » ou « 1 234,5 » : une quantité. */
function dmQ(?float $v): string
{
    if ($v === null) { return '—'; }
    $d = abs($v - round($v)) < 1e-9 ? 0 : (abs($v * 10 - round($v * 10)) < 1e-9 ? 1 : 2);
    // D2 (05/12/2026, audit complet, part 4) : l'espace insécable (U+00A0) ; Gotham n'a pas l'espace fine (U+202F).
    return str_replace(' ', "\u{00A0}", number_format($v, $d, ',', ' '));
}
/** « 5,5 % ». */
function dmPct(?float $v, int $dec = 1): string { return $v === null ? '—' : number_format($v, $dec, ',', ' ') . "\u{00A0}%"; }
/** « décembre 2026 » pour « 2026-12 ». */
function dmMois(string $mois): string
{
    $M = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    return preg_match('/^(\d{4})-(\d{2})$/', $mois, $x) && (int) $x[2] >= 1 && (int) $x[2] <= 12 ? $M[(int) $x[2] - 1] . ' ' . $x[1] : $mois;
}
/** « 06/11/2026 » ; vide si la date est illisible. */
function dmDate(?string $iso): string { $t = $iso ? strtotime($iso) : false; return $t === false ? '' : date('d/m/Y', $t); }

/**
 * Le magasin émetteur, tel que TF Buddy le connaît (`/shops/{s}`), par liste blanche : nom (son libellé), raison sociale,
 * adresse, TVA, IBAN, BIC, téléphone, Peppol (l'identifiant actif de `peppol_identifiers`). Le reste de la fiche (le mot
 * de passe de sa boîte mail, ses autres données bancaires, entre autres) n'est jamais lu.
 *
 * @return array{nom?:string,raison?:string,adresse?:string,cpVille?:string,lieu?:string,lieuCp?:string,tva?:string,iban?:string,bic?:string,tel?:string,peppol?:string}
 */
function dmMagasin(int $shop): array
{
    static $memo = [];
    if (isset($memo[$shop])) { return $memo[$shop]; }
    // Les identifiants Peppol du magasin viennent avec la fiche (`include=peppol_identifiers`, comme le panel TF Buddy :
    // views/shop/current_information.twig ; 04/12/2026, E19 : `peppol_id`, lu jusque-là, n'existe pas).
    [$d] = function_exists('achLire') ? achLire('/shops/' . $shop . '?include=peppol_identifiers', 15) : [null];
    $s = is_array($d) ? (achObjet($d) ?? []) : [];
    return $memo[$shop] = dmMagasinDe($s);
}
/** La liste blanche, sur une fiche déjà lue. */
function dmMagasinDe(array $s): array
{
    $t = static fn ($k) => is_scalar($s[$k] ?? null) ? trim((string) $s[$k]) : '';
    $o = [];
    // Le nom du magasin : son libellé dans TF Buddy (`representative_name`, « Atelier by … - Ville » : celui des rapports,
    // le `consignor_name` des factures). `name` est le titulaire, des personnes ou une société : il nommait les documents
    // (audit fonctionnel du 04/12/2026 : part 1, 8 ; part 2, « Différent » 9 ; part 6, « Différent » 3). Sans libellé, `name`.
    $nom = $t('representative_name') !== '' ? $t('representative_name') : $t('name');
    if ($nom !== '') { $o['nom'] = $nom; }
    $raison = $t('billing_name') !== '' ? $t('billing_name') : $t('name');
    if ($raison !== '') { $o['raison'] = $raison; }
    $rue = trim($t('street') . ' ' . $t('street_num'));
    if ($t('billing_address') !== '') { $o['adresse'] = $t('billing_address'); } elseif ($rue !== '') { $o['adresse'] = $rue; }
    // « CP ville » sous l'adresse, sauf si elle a déjà un code postal : l'adresse de facturation (« rue n°, 6041 Charleroi »)
    // en porte un, parfois d'une autre commune que la fiche, et deux villes s'imprimaient (part 6, « Différent » 4).
    $cp = trim($t('zip') . ' ' . $t('city'));
    $dejaCp = isset($o['adresse']) && (preg_match('/\b\d{4,5}\b/', $o['adresse']) === 1 || ($t('city') !== '' && str_contains($o['adresse'], $t('city'))));
    if ($cp !== '' && !$dejaCp) { $o['cpVille'] = $cp; }
    // Le lieu du magasin (rue, n°, CP ville), quand l'adresse ci-dessus est celle de facturation et qu'elle en diffère : le
    // « Livrer à » d'un bon de commande (décision du 04/12/2026, audit : aux magasins 2, 4 et 5, `billing_address` n'est pas
    // la rue du magasin).
    if ($rue !== '' && isset($o['adresse']) && $o['adresse'] !== $rue) {
        $o['lieu'] = $rue;
        if ($cp !== '') { $o['lieuCp'] = $cp; }
    }
    $tva = $t('full_tax_number') !== '' ? $t('full_tax_number') : ($t('tax_number') !== '' ? $t('tax_number_prefixe') . $t('tax_number') : '');
    if ($tva !== '') { $o['tva'] = strtoupper(preg_replace('/\s+/', '', $tva)); }
    if ($t('bank_iban') !== '') { $o['iban'] = strtoupper(trim(chunk_split(preg_replace('/\s+/', '', $t('bank_iban')), 4, ' '))); }
    if ($t('bank_swift') !== '') { $o['bic'] = strtoupper($t('bank_swift')); }
    if ($t('phone') !== '') { $o['tel'] = $t('phone'); }
    if (($p = dmPeppolMagasin($s['peppol_identifiers'] ?? null)) !== null) { $o['peppol'] = $p; }
    return $o;
}
/**
 * L'identifiant Peppol du magasin (E19, 04/12/2026) : le premier actif de `peppol_identifiers` (`{identifier, is_active}`,
 * PeppolParticipantModel du panel TF Buddy), sinon null. Un participant sans `is_active` compte pour actif.
 */
function dmPeppolMagasin(mixed $L): ?string
{
    if (!is_array($L)) { return null; }
    foreach ($L as $x) {
        if (!is_array($x) || (array_key_exists('is_active', $x) && !(int) $x['is_active'])) { continue; }
        $id = is_scalar($x['identifier'] ?? null) ? trim((string) $x['identifier']) : '';
        if ($id !== '') { return $id; }
    }
    return null;
}
/** Le bloc d'une partie (émetteur, client) : nom en 700, puis les lignes présentes. */
function dmPartie(string $label, string $nom, array $lignes): string
{
    $h = '<div class="lab">' . dmE($label) . '</div>' . ($nom !== '' ? '<b>' . dmE($nom) . '</b>' : '');
    foreach ($lignes as $l) { if (is_string($l) && trim($l) !== '') { $h .= '<br>' . dmE($l); } }
    return $h;
}
/** L'émetteur : le magasin, son nom (le libellé) en tête, puis sa raison sociale si elle en diffère. */
function dmEmetteur(array $m, string $lang): string
{
    $T = dmT($lang);
    $nom = $m['nom'] ?? ($m['raison'] ?? '');
    return dmPartie($T['emetteur'], $nom, [($m['raison'] ?? '') !== $nom ? ($m['raison'] ?? '') : '',
        $m['adresse'] ?? '', $m['cpVille'] ?? '', isset($m['tva']) ? $T['tvaNo'] . ' ' . $m['tva'] : '', isset($m['tel']) ? $T['tel'] . ' ' . $m['tel'] : '']);
}

/** Deux colonnes : émetteur | destinataire (ou ce que le document met en face). */
function dmParties(string $gauche, string $droite): string
{
    return '<table class="parties" cellpadding="0" cellspacing="0"><tr><td>' . $gauche . '</td><td>' . $droite . '</td></tr></table>';
}
/** Les références : 2 à 5 colonnes entre deux filets. [[libellé, valeur], …] ; une valeur vide n'est pas écrite. */
function dmRefs(array $refs): string
{
    $refs = array_values(array_filter($refs, static fn ($r) => (string) ($r[1] ?? '') !== ''));
    if ($refs === []) { return ''; }
    $h = '<table class="refs" cellpadding="0" cellspacing="0"><tr>';
    foreach ($refs as [$l, $v]) { $h .= '<td><div class="lab">' . dmE($l) . '</div><div class="v">' . dmE($v) . '</div></td>'; }
    return $h . '</tr></table>';
}
/**
 * Un tableau : $cols = [[libellé, 'num'|'', largeur mm|null], …] ; $lignes = des listes de cellules (texte, échappé ici)
 * ou ['groupe' => libellé, 'droite' => [cellules de droite]] pour une ligne de catégorie, ou ['total' => cellules].
 * Une cellule peut être ['t' => texte, 's' => précision dessous, 'c' => 'ok'|'att'|'ko'|'mut', 'b' => gras].
 */
function dmTable(array $cols, array $lignes, string $vide = ''): string
{
    $n = count($cols);
    $h = '<table class="t" cellpadding="0" cellspacing="0"><thead><tr>';
    foreach ($cols as $c) { $h .= '<th class="' . (($c[1] ?? '') === 'num' ? 'num' : '') . '"' . (!empty($c[2]) ? ' style="width:' . (float) $c[2] . 'mm"' : '') . '>' . dmE($c[0]) . '</th>'; }
    $h .= '</tr></thead><tbody>';
    $cell = static function ($v, bool $num): string {
        if (is_array($v)) {
            $t = dmE($v['t'] ?? ''); if (!empty($v['b'])) { $t = '<b>' . $t . '</b>'; }
            $cl = trim(($num ? 'num ' : '') . (isset($v['c']) ? 'c-' . $v['c'] : ''));
            return '<td' . ($cl !== '' ? ' class="' . $cl . '"' : '') . '>' . $t . (isset($v['s']) && $v['s'] !== '' ? '<span class="sub">' . dmE($v['s']) . '</span>' : '') . '</td>';
        }
        return '<td' . ($num ? ' class="num"' : '') . '>' . dmE($v) . '</td>';
    };
    foreach ($lignes as $l) {
        if (isset($l['groupe'])) {
            $d = (array) ($l['droite'] ?? []);
            $h .= '<tr class="grp"><td colspan="' . ($n - count($d)) . '">' . dmE($l['groupe']) . '</td>';
            foreach ($d as $i => $v) { $h .= $cell($v, ($cols[$n - count($d) + $i][1] ?? '') === 'num'); }
            $h .= '</tr>';
            continue;
        }
        $tot = isset($l['total']);
        $L = $tot ? $l['total'] : $l;
        $h .= '<tr' . ($tot ? ' class="tot"' : '') . '>';
        foreach (array_values($L) as $i => $v) { $h .= $cell($v, ($cols[$i][1] ?? '') === 'num'); }
        $h .= '</tr>';
    }
    if ($lignes === []) { $h .= '<tr><td colspan="' . $n . '" class="c-mut">' . dmE($vide) . '</td></tr>'; }
    return $h . '</tbody></table>';
}
/** Les totaux, à droite (46 %) : [[libellé, valeur, dû?], …] ; la ligne due en Ruby gras. */
function dmTotaux(array $L): string
{
    $h = '<table class="tx" cellpadding="0" cellspacing="0">';
    foreach ($L as $l) {
        $du = !empty($l[2]);
        $h .= '<tr' . ($du ? ' class="du"' : '') . '><td>' . dmE($l[0]) . '</td><td class="num">' . dmE($l[1]) . '</td></tr>';
    }
    return $h . '</table>';
}
/** L'encadré à filet Ruby : [[clé, valeur], …] (paiement, conditions). */
function dmEncadre(string $titre, array $L): string
{
    $L = array_values(array_filter($L, static fn ($r) => (string) ($r[1] ?? '') !== ''));
    if ($L === []) { return ''; }
    $h = '<div class="box"><div class="lab">' . dmE($titre) . '</div><table cellpadding="0" cellspacing="0">';
    foreach ($L as [$k, $v]) { $h .= '<tr><td class="k">' . dmE($k) . '</td><td>' . dmE($v) . '</td></tr>'; }
    return $h . '</table></div>';
}
/** Un résumé en tuiles (chiffre clé, libellé) — une rangée, filets fins, pas d'aplat. */
function dmTuiles(array $T): string
{
    $T = array_values(array_filter($T, static fn ($t) => (string) ($t[1] ?? '') !== ''));
    if ($T === []) { return ''; }
    $h = '<table class="tu" cellpadding="0" cellspacing="0"><tr>';
    foreach ($T as $t) { $h .= '<td><div class="lab">' . dmE($t[0]) . '</div><div class="v' . (isset($t[2]) ? ' c-' . $t[2] : '') . '">' . dmE($t[1]) . '</div>' . (isset($t[3]) && $t[3] !== '' ? '<span class="sub">' . dmE($t[3]) . '</span>' : '') . '</td>'; }
    return $h . '</tr></table>';
}
function dmTitre(string $t): string { return '<h2>' . dmE($t) . '</h2>'; }
function dmNote(string $t): string { return '<p class="note">' . dmE($t) . '</p>'; }

/** Le logo, sur fond blanc (data:). */
function dmLogo(): string
{
    if (function_exists('rapLogoDataUri')) { return rapLogoDataUri(); }
    $c = __DIR__ . '/../../shared/public/assets/img/logo.png';
    return is_file($c) ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($c)) : '';
}
/**
 * Les polices du document, intégrées (ou par fichier, pour la page de pied) : Gotham Light en 200 (le texte) et Medium en
 * 500 (les accents), sous une famille à part, `GothamDoc` (04/12/2026, docs/maquettes/documents-graisse, variante A).
 * wkhtmltopdf range les fichiers Gotham sous leur nom interne et ne distingue que 100-200 (le Light) et 300-500
 * (« normal ») ; un 700 devient un faux gras. Le moteur des PDF ajoute aussi sa « Gotham », dont le fichier Regular (dessin
 * Black), qui prenait le texte : dmCss pose `GothamDoc` au-dessus. Pas d'autre graisse que 200 et 500 dans le gabarit.
 */
function dmPolices(bool $parFichier = false): string
{
    $css = '';
    foreach (['Gotham_Light.otf' => 200, 'Gotham_Medium.otf' => 500] as $f => $poids) {
        $c = realpath(__DIR__ . '/../../shared/public/assets/ds/fonts/' . $f);
        if ($c === false) { continue; }
        $url = $parFichier ? "'file://" . str_replace(["'", '\\'], ['%27', '/'], $c) . "'" : 'data:font/opentype;base64,' . base64_encode((string) file_get_contents($c));
        $css .= "@font-face{font-family:'GothamDoc';src:url(" . $url . ") format('opentype');font-weight:" . $poids . ';font-style:normal}';
    }
    return $css;
}
function dmCssTexte(string $s): string { return str_replace(['\\', '"', "\n", "\r"], ['\\\\', '\\"', ' ', ' '], dmTexte($s)); }

/** La feuille du gabarit (version A), en valeurs résolues pour wkhtmltopdf. */
function dmCss(): string
{
    $mut = DOC_MUTED; $ink = DOC_INK; $ruby = DOC_RUBY; $ligne = DOC_LINE;
    return dmPolices()
        . 'html,body{background:#ffffff}'
        . "body{margin:0;font:200 11px/1.5 'GothamDoc',Helvetica,Arial,sans-serif;color:$ink;-webkit-print-color-adjust:exact;print-color-adjust:exact}"
        . "html body,html body *:not(code):not(pre){font-family:'GothamDoc',Helvetica,Arial,sans-serif !important}"
        . 'b,strong{font-weight:500}h1,h2,th{font-weight:200}p{margin:0}table{border-collapse:collapse;border-spacing:0}img{background:#ffffff}'
        . ".hd{width:100%;border-bottom:2px solid $ruby;margin:0 0 18px}.hd td{padding:0 0 12px;vertical-align:bottom}.hd img{height:34px;width:auto;display:block}"
        . ".hd-r{text-align:right;font-size:10px;line-height:1.5;color:$mut}.hd-r b{display:block;font-size:15px;letter-spacing:.06em;text-transform:uppercase;color:$ink}"
        . ".lab{font-size:8.5px;letter-spacing:.07em;text-transform:uppercase;color:$mut;margin:0 0 5px}"
        . '.parties{width:100%;table-layout:fixed;margin:0 0 16px}.parties td{vertical-align:top;padding:0 24px 0 0}'
        . ".refs{width:100%;table-layout:fixed;border-top:1px solid $ligne;border-bottom:1px solid $ligne;margin:0 0 16px}.refs td{vertical-align:top;padding:9px 12px 9px 0}.refs .v{font-size:11px;font-weight:500}"
        . ".tu{width:100%;table-layout:fixed;border-top:1px solid $ligne;border-bottom:1px solid $ligne;margin:0 0 16px}.tu td{vertical-align:top;padding:9px 14px 9px 0}.tu .v{font-size:15px;font-weight:500;color:$ink;white-space:nowrap}"
        . "h2{font-size:13px;line-height:1.35;color:$ink;margin:16px 0 6px}"
        . '.t{width:100%;margin:0 0 4px}'
        . ".t th{padding:6px 8px;border-bottom:1px solid $ligne;font-size:8.5px;letter-spacing:.06em;text-transform:uppercase;color:$mut;text-align:left;vertical-align:bottom}"
        . '.t td{padding:6px 8px;border-bottom:1px solid #f2f2f2;vertical-align:top}'
        . '.t th:first-child,.t td:first-child{padding-left:0}.t th:last-child,.t td:last-child{padding-right:0}'
        . ".t .num{text-align:right;white-space:nowrap}.t .grp td{padding-top:12px;font-size:8.5px;letter-spacing:.07em;text-transform:uppercase;color:$mut;border-bottom:1px solid $ligne}"
        . ".t .grp td.num{font-size:11px;letter-spacing:0;text-transform:none;color:$ink}"
        . ".t .tot td{border-top:1px solid $ligne;border-bottom:0;font-weight:500;padding-top:8px}"
        . ".sub{display:block;font-size:9.5px;color:$mut;margin-top:1px}"
        // D1 (05/12/2026, audit complet, part 4) : un état « à traiter » en encre Medium, plus en Ruby (§13.1, §13.7 : le Ruby au
        // filet d'en-tête, au total dû et à l'encadré seulement, jamais pour une erreur). D2 : `.c-case`, une case à cocher
        // dessinée (le « ☐ » n'est pas dans Gotham).
        . ".c-mut{color:$mut}.c-ok{color:" . DOC_GREEN . "}.c-att{color:#7A5207}.c-ko{color:$ink;font-weight:500}"
        . ".c-case:before{content:'';display:inline-block;width:8px;height:8px;border:1px solid $ink;vertical-align:-1px}"
        . ".tx{width:46%;margin:14px 0 0 auto}.tx td{padding:4px 0 4px 8px}.tx td.num{text-align:right;white-space:nowrap}"
        . ".tx .du td{padding-top:9px;border-top:1px solid $ligne;font-size:13px;font-weight:500;color:$ruby}"
        . ".box{border-left:3px solid $ruby;padding:2px 0 2px 12px;margin:22px 0 0;page-break-inside:avoid}.box td{padding:2px 16px 2px 0;vertical-align:top}.box .k{color:$mut;width:110px}"
        . ".note{font-size:9.5px;color:$mut;margin:10px 0 0}"
        . 'thead{display:table-header-group}tr{page-break-inside:avoid}.saut{page-break-before:always}';
}

/**
 * Le document complet : en-tête (logo, type de pièce, références), corps, pied « texte · Page n / N ».
 * $o : lang, type (titre de la pièce), refs (ligne sous le titre), corps (HTML déjà composé), pied (texte du pied),
 * titre (balise <title>), paysage, css (une feuille de plus, après celle du gabarit : l'A4 en grand de Ventes et marge).
 */
function dmDoc(array $o): string
{
    $lang = in_array($o['lang'] ?? 'fr', ['fr', 'nl', 'en'], true) ? ($o['lang'] ?? 'fr') : 'fr';
    $T = dmT($lang);
    $logo = dmLogo();
    $pied = (string) ($o['pied'] ?? '');
    $marge = "font:200 8.5px 'GothamDoc',Helvetica,Arial,sans-serif;color:" . DOC_MUTED . ';border-top:1px solid ' . DOC_LINE . ';vertical-align:top;padding-top:2.4mm';
    $page = '@page{size:A4' . (!empty($o['paysage']) ? ' landscape' : '') . ';margin:14mm 14mm 18mm;'
        . '@bottom-left{content:"' . dmCssTexte($pied) . '";' . $marge . '}'
        . '@bottom-right{content:"' . dmCssTexte($T['page']) . ' " counter(page) " / " counter(pages);' . $marge . ';text-align:right}}';
    return '<!doctype html><html lang="' . $lang . '"><head><meta charset="utf-8"><title>' . dmE($o['titre'] ?? $o['type'] ?? '') . '</title>'
        . '<style>' . dmCss() . '</style>' . (!empty($o['css']) ? '<style>' . $o['css'] . '</style>' : '') . '<style>' . $page . '</style></head><body>'
        . '<table class="hd" cellpadding="0" cellspacing="0"><tr><td>' . ($logo !== '' ? '<img src="' . $logo . '" alt="L’Atelier By">' : '') . '</td>'
        . '<td class="hd-r"><b>' . dmE($o['type'] ?? '') . '</b>' . dmE($o['refs'] ?? '') . '</td></tr></table>'
        . ($o['corps'] ?? '') . '</body></html>';
}

/** La page de pied que wkhtmltopdf répète : le texte à gauche, « Page n / N » à droite. */
function dmPiedHtml(string $gauche, string $lang): string
{
    return '<!doctype html><html><head><meta charset="utf-8"><style>' . dmPolices(true)
        . 'html,body{margin:0;padding:0;background:#fff}table{width:100%;border-collapse:collapse;border-top:1px solid ' . DOC_LINE . '}'
        . "td{font:200 8.5px/1.6 'GothamDoc',Helvetica,Arial,sans-serif;color:" . DOC_MUTED . ';padding-top:2.4mm;vertical-align:top}'
        . '</style><script>function pied(){var v={},q=document.location.search.substring(1).split("&");for(var i=0;i<q.length;i++){var kv=q[i].split("=");v[kv[0]]=decodeURIComponent(kv[1]||"");}'
        . 'var el=document.getElementById("pg");if(el){el.textContent=(v.page||"")+" / "+(v.topage||"");}}</script></head><body onload="pied()"><table><tr><td>' . dmE($gauche) . '</td>'
        . '<td style="text-align:right;white-space:nowrap;padding-left:6mm">' . dmE(dmT($lang)['page']) . ' <span id="pg"></span></td></tr></table></body></html>';
}

/** Le texte du pied : « Raison sociale · document · édité le 03/12/2026 » (le pied légal ; le libellé sans elle). */
function dmPied(array $m, string $doc, string $lang): string
{
    return implode(' · ', array_filter([$m['raison'] ?? ($m['nom'] ?? ''), $doc, dmT($lang)['genere'] . ' ' . date('d/m/Y')]));
}

/** Un nom de fichier sûr : « Liste-des-prix_Gosselies_2026-12-03.pdf ». */
function dmFichier(string ...$parts): string
{
    $s = implode('_', array_filter(array_map(static function ($p) {
        $p = strtr((string) $p, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'â' => 'a', 'ô' => 'o', 'û' => 'u', 'ù' => 'u', 'ç' => 'c', 'ï' => 'i', 'î' => 'i', 'É' => 'E', '’' => '', "'" => '']);
        return trim((string) preg_replace('/[^A-Za-z0-9.-]+/', '-', $p), '-');
    }, $parts)));
    return $s !== '' ? $s : 'document';
}
/** Le nom court d'un magasin : « Gosselies » pour « Atelier by Max & Sandra - Gosselies » (son libellé). */
function dmCourt(array $m): string { $n = (string) ($m['nom'] ?? ''); $p = explode(' - ', $n); return trim((string) end($p)); }

/**
 * Sort le document : `format=html` la page ; sinon le PDF (rapPdfRendu, pied « Page n / N ») ; sans moteur PDF, la page
 * imprimable (le navigateur en fait le même PDF). Puis exit.
 */
function dmSortie(string $html, string $fichier, string $pied, string $lang, bool $paysage = false): void
{
    if (($_GET['format'] ?? '') === 'html' || !function_exists('rapPdfRendu')) {
        header('Content-Type: text/html; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        echo ($_GET['format'] ?? '') === 'html' ? $html
            : str_replace('</body>', '<script>window.addEventListener("load",function(){setTimeout(function(){window.print()},300)})</script></body>', $html);
        exit;
    }
    $pdf = rapPdfRendu($html, ['magasin' => '', 'rapport' => $fichier, 'genere' => date('d/m/Y'), 'envoye' => '', 'piedHtml' => dmPiedHtml($pied, $lang)] + ($paysage ? ['paysage' => true] : []));
    if ($pdf === null) {
        header('Content-Type: text/html; charset=utf-8');
        echo str_replace('</body>', '<script>window.addEventListener("load",function(){setTimeout(function(){window.print()},300)})</script></body>', $html);
        exit;
    }
    header('Content-Type: application/pdf');
    header('X-Document: compose');   // l'aperçu et les tests distinguent la pièce composée de l'original TF Buddy
    header('Content-Length: ' . strlen($pdf));
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: ' . (empty($_GET['telecharger']) ? 'inline' : 'attachment') . '; filename="' . $fichier . '.pdf"');
    echo $pdf;
    exit;
}

/** Un CSV pour Excel en Belgique : UTF-8 avec BOM, « ; », virgule décimale, fins de ligne CRLF. Puis exit. */
function dmCsv(string $fichier, array $entete, array $lignes): void
{
    $f = fopen('php://temp', 'w+');
    fwrite($f, "\xEF\xBB\xBF");
    $ecrire = static function (array $l) use ($f): void {
        fputcsv($f, array_map(static fn ($v) => is_float($v) ? str_replace('.', ',', (string) round($v, 3)) : (string) ($v ?? ''), $l), ';', '"', '\\', "\r\n");
    };
    $ecrire($entete);
    foreach ($lignes as $l) { $ecrire($l); }
    rewind($f);
    dmCsvSortie((string) stream_get_contents($f), $fichier);
}

/**
 * Sert un CSV tel quel, en téléchargement sous `$fichier`.csv, puis exit : la sortie commune des CSV du dashboard (le
 * CSV composé par dmCsv, ceux de TF Buddy des Rapports et des mouvements de stock ; 03/12/2026, audit des doublons, B).
 */
function dmCsvSortie(string $csv, string $fichier): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Length: ' . strlen($csv));
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: attachment; filename="' . $fichier . '.csv"');
    echo $csv;
    exit;
}

/** Une enveloppe JSON avec le PDF en base64, comme TF Buddy la rend parfois : les octets du PDF, ou null. */
function dmPdfDe($code, $raw): ?string
{
    if ($code !== 200 || !is_string($raw)) { return null; }
    if (str_starts_with($raw, '%PDF')) { return $raw; }
    $j = json_decode($raw, true);
    $b = is_array($j) ? base64_decode((string) ($j['data'] ?? $j['file'] ?? ''), true) : false;
    return is_string($b) && str_starts_with($b, '%PDF') ? $b : null;
}
/**
 * Sert l'original TF Buddy (le chemin de son PDF), tel quel. Puis exit. `$refaire` (04/12/2026, rapport_transferts.php) :
 * rend le PDF avec des pages refaites au gabarit, ou null pour le servir tel quel.
 */
function dmOriginal(string $chemin, string $fichier, ?callable $refaire = null): void
{
    [$code, $raw] = achBinaire($chemin);
    $pdf = dmPdfDe($code, $raw);
    if ($pdf === null) {
        http_response_code($code === 404 ? 404 : 502); header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'TF Buddy ne rend pas ce PDF (HTTP ' . $code . ').'], JSON_UNESCAPED_UNICODE); exit;
    }
    if ($refaire !== null) {
        $neuf = $refaire($pdf);
        if (is_string($neuf) && str_starts_with($neuf, '%PDF')) { $pdf = $neuf; header('X-Document: refait'); }
        // Des pages à refaire, laissées telles quelles (garde-fou, outil manquant) : l'aperçu le dit (doc.js).
        elseif ($neuf === false) { header('X-Document: tel-quel'); }
    }
    header('Content-Type: application/pdf');
    header('Content-Length: ' . strlen($pdf));
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: ' . (empty($_GET['telecharger']) ? 'inline' : 'attachment') . '; filename="' . $fichier . '.pdf"');
    echo $pdf;
    exit;
}

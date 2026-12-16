#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start();

/**
 * Tests de l'export des ventes du jour (panel/src/export_ventes.php, panel/src/xlsx.php ; 16/12/2026) — sans base, sans
 * réseau. Les tickets ci-dessous ont la forme de ceux de TF Buddy (`/shops/{s}/transactions?date=`,
 * `/transactions/{id}?include=products`) ; ce sont des données inventées.
 *
 *   php panel/bin/tests_export_ventes.php
 *
 * Le classeur (un vrai .xlsx : zip, feuilles nommées, nombres en nombres, texte échappé, format euro) ; le calcul (les
 * totaux sont la somme des tickets, un ticket sans détail compté, le client par son nom et son numéro seulement, une
 * vendeuse inconnue, l'écart au Z et le Z illisible) ; le CSV ; l'e-mail ; le réglage ; l'horloge (avant l'heure, après
 * midi, déjà parti, TF Buddy muet avant et après 11:30, un jour sans vente) ; la lecture dans TF Buddy en doublure.
 */

// --- doublures -----------------------------------------------------------------------------------------------------
final class Db
{
    public static array $exec = [];
    public static ?array $row = null;
    public static function rows(string $sql, array $a = []): array { return []; }
    public static function row(string $sql, array $a = []): ?array { return self::$row; }
    public static function exec(string $sql, array $a = []): int { self::$exec[] = [$sql, $a]; return 1; }
}
final class PanelApi
{
    public static ?string $jetonImpose = null;
    public static function configured(): bool { return true; }
    public static function getParallele(array $c, int $n = 4, int $t = 25): array { $o = []; foreach ($c as $k => $p) { $r = tfbmAppel('GET', $p); $o[$k] = $r !== null && $r['code'] === 200 ? $r['corps'] : null; } return $o; }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { return ['code' => 0, 'data' => null, 'erreur' => 'hors ligne']; }
}
$GLOBALS['rep'] = []; $GLOBALS['lus'] = []; $GLOBALS['envois'] = [];
function tfbmJeton(): ?string { return 'j'; }
function tfbmCharge(string $j): ?array { return ['sub' => 1, 'id_shop' => 3]; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array
{
    $GLOBALS['lus'][] = $p;
    $r = $GLOBALS['rep'][$p] ?? [404, ['description' => 'NOT_FOUND_TEST']];
    return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null, 'compte' => 'magasin'];
}
function setting(string $k, mixed $d = null): mixed { return $d; }
function journalAdd(string $a, string $k, ?string $p, string $m): void {}
function amTables(): void {}
function bmErreur(int $code, string $m, array $plus = []): array { return ['error' => $m, 'code' => $code] + $plus; }
function bmJeton(): string { return str_repeat('j', 32); }
function bmEnvoyer(string $shop, array $c, array $a, array $cc, string $objet, string $texte, array $opts = []): array
{
    $GLOBALS['envois'][] = compact('a', 'objet', 'texte') + ['pieces' => $opts['pieces'] ?? []];
    return ['<mid@test>', null];
}
function amJourLong(string $j): string
{
    $t = strtotime($j . ' 12:00:00');
    return ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'][(int) date('w', $t)] . ' ' . (int) date('j', $t) . ' '
        . ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'][(int) date('n', $t) - 1];
}

require __DIR__ . '/../src/clients_panel.php';
require __DIR__ . '/../src/achats.php';
require __DIR__ . '/../src/caisse.php';
require __DIR__ . '/../src/dashboard_analyse.php';
require __DIR__ . '/../../shared/src/resultat.php';
require __DIR__ . '/../src/export_ventes.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
/** Les fichiers d'un .xlsx : nom → contenu. */
function dezip(string $octets): array
{
    $f = tempnam(sys_get_temp_dir(), 'tx');
    file_put_contents($f, $octets);
    $z = new ZipArchive();
    $out = [];
    if ($z->open($f) === true) { for ($i = 0; $i < $z->numFiles; $i++) { $n = $z->getNameIndex($i); $out[$n] = (string) $z->getFromIndex($i); } $z->close(); }
    unlink($f);
    return $out;
}

echo "Le classeur\n";
$x = xlsxClasseur([
    ['nom' => 'Résumé', 'titre' => 'Boulangerie & <Pain> é', 'note' => 'n', 'entetes' => ['Mesure', 'Valeur'], 'lignes' => [['CA', ['v' => 12.5, 'f' => 'eur']], ['Tickets', 3]], 'largeurs' => [20, 20], 'filtre' => false],
    ['nom' => 'Tic[ke]ts:', 'titre' => 't', 'entetes' => ['N', 'Total'], 'lignes' => [[1, 2.345]], 'formats' => ['int', 'eur'], 'total' => ['Total', 2.345],
        'apres' => [['t' => 'vide'], ['t' => 'note', 'v' => ['une note'], 'fus' => 2]]],
]);
$Z = dezip($x);
verifie('un zip qui s’ouvre, avec ses parties', isset($Z['[Content_Types].xml'], $Z['xl/workbook.xml'], $Z['xl/styles.xml'], $Z['xl/worksheets/sheet1.xml'], $Z['xl/worksheets/sheet2.xml']));
foreach ($Z as $n => $c) { if (str_ends_with($n, '.xml') || str_ends_with($n, '.rels')) { $d = new DOMDocument(); verifie('XML bien formé : ' . $n, @$d->loadXML($c) === true); } }
verifie('le classeur nomme ses feuilles (les signes interdits ôtés)', str_contains($Z['xl/workbook.xml'], 'name="Résumé"') && str_contains($Z['xl/workbook.xml'], 'name="Tic ke ts"'));
verifie('un nombre est un nombre', str_contains($Z['xl/worksheets/sheet2.xml'], '<v>2.345</v>') && !str_contains($Z['xl/worksheets/sheet2.xml'], 't="s"'));
verifie('le texte est échappé', str_contains($Z['xl/worksheets/sheet1.xml'], 'Boulangerie &amp; &lt;Pain&gt; é'));
verifie('le format euro est déclaré', str_contains($Z['xl/styles.xml'], '#,##0.00\ &quot;€&quot;'));
verifie('volet figé sous l’en-tête et filtre sur la deuxième feuille', str_contains($Z['xl/worksheets/sheet2.xml'], 'ySplit="3"') && str_contains($Z['xl/worksheets/sheet2.xml'], '<autoFilter ref="A3:B4"/>'));
verifie('la note fusionnée', str_contains($Z['xl/worksheets/sheet2.xml'], '<mergeCell ref="A7:B7"/>'));
verifie('pas de filtre là où il est retiré', !str_contains($Z['xl/worksheets/sheet1.xml'], 'autoFilter'));
verifie('xlsxCol : A, Z, AA, AZ', xlsxCol(1) === 'A' && xlsxCol(26) === 'Z' && xlsxCol(27) === 'AA' && xlsxCol(52) === 'AZ');
verifie('un caractère de contrôle ne casse pas le XML', !str_contains(xlsxTexte("a\x01b"), "\x01"));

echo "Le calcul\n";
$J = '2026-12-15';
$tickets = [
    ['id' => 501, 'ticket_key' => 'T501', 'insert_time' => $J . ' 11:40:00', 'total_gross_amount_after_discount' => 12.70, 'id_payment_type' => 2, 'id_employee' => 7, 'id_device' => 1,
        'id_client' => 900, 'client_name' => 'Bureau Delta SRL', 'is_client_b2b' => 1, 'discount_total_value' => 0.5, 'client_email' => 'compta@delta.test', 'client_phone' => '+32470000000'],
    ['id' => 500, 'ticket_key' => 'T500', 'insert_time' => $J . ' 07:05:00', 'total_gross_amount_after_discount' => 5.30, 'id_payment_type' => 1, 'id_employee' => 7, 'id_device' => 1],
    ['id' => 502, 'ticket_key' => 'T502', 'insert_time' => $J . ' 11:55:00', 'total_gross_amount_after_discount' => 8.00, 'id_payment_type' => 1, 'id_employee' => 145, 'id_device' => 2,
        'id_client' => 31, 'client_name' => 'Camille Exemple', 'is_client_b2b' => 0],
];
$details = [
    500 => ['id' => 500, 'products' => [
        ['id' => 1, 'id_product' => 10, 'product_name' => 'Croissant', 'quantity' => 2, 'unit_gross_price' => 1.4, 'item_discount_value' => 0, 'total_gross_value_after_discount' => 2.8, 'item_tax_perc' => 6],
        ['id' => 2, 'id_product' => 11, 'product_name' => 'Cappuccino', 'quantity' => 1, 'unit_gross_price' => 2.5, 'item_discount_value' => 0, 'total_gross_value_after_discount' => 2.5, 'item_tax_perc' => 12]]],
    501 => ['id' => 501, 'products' => [
        ['id' => 3, 'id_product' => 20, 'product_name' => '=Tarte; "maison"', 'quantity' => 1, 'unit_gross_price' => 13.2, 'item_discount_value' => 0.5, 'total_gross_value_after_discount' => 12.7]]],
    // 502 : ses lignes ne se lisent pas.
];
$in = ['jour' => $J, 'tickets' => $tickets, 'details' => $details, 'employes' => [7 => 'Lina K.'],
    'catalogue' => [10 => ['ttc' => 1.4, 'ht' => 1.32, 'cout' => 0.40, 'tva' => 6.0], 11 => ['ttc' => 2.5, 'ht' => 2.23, 'cout' => 0.6, 'tva' => 12.0], 20 => ['ttc' => 13.2, 'ht' => 12.45, 'cout' => null, 'tva' => 6.0]],
    'categories' => [10 => 'Viennoiseries', 11 => 'Boissons chaudes', 20 => 'Tartes'], 'groupes' => ['Viennoiseries' => 'Boulangerie · viennoiserie', 'Tartes' => 'Pâtisserie'],
    'corrections' => [
        ['id' => 1, 'created_at' => $J . ' 15:10:00', 'original_ticket_key' => 'T500', 'gross_delta' => -1.4, 'id_refund_payment_type' => 1, 'status' => 'SETTLED', 'reason' => 'croissant tombé'],
        ['id' => 2, 'created_at' => $J . ' 16:00:00', 'original_ticket_key' => 'T501', 'gross_delta' => -3, 'id_refund_payment_type' => 2, 'status' => 'CANCELLED'],
        ['id' => 3, 'created_at' => '2026-12-14 16:00:00', 'original_ticket_key' => 'T400', 'gross_delta' => -2, 'id_refund_payment_type' => 1, 'status' => 'SETTLED']],
    'z' => 26.00, 'caJ7' => 20.0, 'ticketsJ7' => 2];
$d = evjDonnees($in);
$r = $d['resume'];
verifie('le CA est la somme des tickets', abs($r['ca'] - 26.0) < 0.001, (string) $r['ca']);
verifie('les tickets rangés par heure', array_column($d['tickets'], 'cle') === ['T500', 'T501', 'T502']);
verifie('un ticket sans détail est compté, son montant gardé', $r['sansDetail'] === 1 && $d['tickets'][2]['ttc'] === 8.0 && $d['tickets'][2]['articles'] === null);
verifie('sans tous les détails, le CA HT n’est pas dit complet', $r['ht'] === null && $r['htConnu'] > 0);
verifie('une vendeuse inconnue : « Vendeur n° 145 »', $d['tickets'][2]['vend'] === 'Vendeur n° 145');
verifie('le type du client', array_column($d['tickets'], 'type') === ['Comptoir', 'Entreprise', 'Particulier']);
verifie('les lignes : trois articles lus', count($d['lignes']) === 3 && $r['articles'] === 4.0);
verifie('le taux d’une ligne : le sien, sinon celui du catalogue', $d['lignes'][0]['tva'] === 6.0 && $d['lignes'][2]['tva'] === 6.0);
verifie('le HT d’une ligne : TTC ÷ (1 + taux)', abs($d['lignes'][1]['ht'] - 2.5 / 1.12) < 1e-9);
verifie('la famille : la première partie du groupe ; sans groupe, Autres', $d['lignes'][0]['famille'] === 'Boulangerie' && $d['lignes'][1]['famille'] === 'Autres');
verifie('l’évolution face à J−7', abs($r['evolution'] - 0.3) < 1e-9);
verifie('l’écart au Z', $r['ecart'] === 0.0 && $r['rapproche'] === true);
verifie('l’heure la plus forte', $r['heureForte'] === '11:00 – 12:00');
verifie('par client : l’entreprise, puis le particulier, puis le comptoir', array_column($d['parClient'], 'type') === ['Entreprise', 'Particulier', 'Comptoir']);
verifie('par vendeuse : la plus forte d’abord', $d['parVendeuse'][0]['nom'] === 'Lina K.' && $d['parVendeuse'][0]['tickets'] === 2);
verifie('les corrections : réglées et du jour seulement', count($d['corrections']) === 1 && $d['corrections'][0]['motif'] === 'croissant tombé' && $r['corrections'] === 1.4);
verifie('par produit : un coût manquant reste vide', ($p = array_values(array_filter($d['parProduit'], static fn ($x) => $x['nom'] === '=Tarte; "maison"'))[0] ?? null) !== null && $p['cout'] === null && $p['fc'] === null);
verifie('par produit : le coût de la recette', ($c = array_values(array_filter($d['parProduit'], static fn ($x) => $x['nom'] === 'Croissant'))[0] ?? null) !== null && abs($c['cout'] - 0.8) < 0.01, json_encode($c));
verifie('les paiements : espèces puis carte', array_column($d['paiements'], 'nom') === ['Espèces', 'Carte'] && $d['paiements'][0]['tickets'] === 2);

$tout = json_encode($d, JSON_UNESCAPED_UNICODE) . implode('', dezip(xlsxClasseur(evjFeuilles($d, 'L’Atelier By Test')))) . evjCsvLignes($d);
verifie('ni l’e-mail ni le téléphone d’un client ne sortent', !str_contains($tout, 'delta.test') && !str_contains($tout, '470000000'));

$F = evjFeuilles($d, 'L’Atelier By Test');
verifie('huit feuilles, dans l’ordre de la maquette', array_column($F, 'nom') === EVJ_ONGLETS);
verifie('le titre : magasin · jour · onglet', $F[1]['titre'] === 'L’Atelier By Test · mardi 15 décembre 2026 · Tickets');
verifie('Résumé : le ticket sans détail est dit', in_array('Tickets sans détail', array_column($F[0]['lignes'], 0), true));
verifie('Mouvements de caisse : les retraits d’espèces sont dits absents', str_contains(json_encode($F[7]['apres'], JSON_UNESCAPED_UNICODE), 'Retraits et versements'));
$Z = dezip(xlsxClasseur($F));
verifie('le classeur de l’export a ses huit feuilles', isset($Z['xl/worksheets/sheet8.xml']) && !isset($Z['xl/worksheets/sheet9.xml']));
$ok8 = true; foreach ($Z as $n => $c) { if (str_ends_with($n, '.xml')) { $dd = new DOMDocument(); $ok8 = $ok8 && @$dd->loadXML($c) === true; } }
verifie('tout son XML est bien formé', $ok8);

$csv = evjCsvLignes($d);
verifie('le CSV : BOM, « ; », virgule décimale', str_starts_with($csv, "\u{FEFF}N° ticket;Heure;") && str_contains($csv, ';2,8;') && str_contains($csv, 'Lina K.'));
verifie('le CSV : un texte avec « ; » entre guillemets, jamais une formule', str_contains($csv, '"\'=Tarte; ""maison"""'));
verifie('le nom du fichier', evjNomFichier('L’Atelier By Gosselies', $J, 'xlsx') === 'Ventes-Gosselies-2026-12-15.xlsx' && evjNomFichier('L\'Atelier By Liège Centre', $J, 'csv') === 'Ventes-Liege-Centre-2026-12-15.csv');

echo "L'e-mail\n";
[$objet, $texte] = evjMail($d, 'L’Atelier By Test');
verifie('l’objet', $objet === 'Vos ventes du mardi 15 décembre · L’Atelier By Test');
verifie('les quatre chiffres et le rapprochement', str_contains($texte, 'Voici les ventes d’hier, mardi 15 décembre.') && str_contains($texte, 'Chiffre d’affaires : 26,00 € TTC (+30,0 % face au mardi 8 décembre)')
    && str_contains($texte, 'Tickets : 3') && str_contains($texte, 'Rapproché du rapport de caisse du jour.') && str_contains($texte, '1 ticket sans le détail'));
$d2 = evjDonnees(['z' => 25.5] + $in);
verifie('un écart au Z est dit', str_contains(evjMail($d2, 'M')[1], 'Écart avec le rapport de caisse du jour : 0,50 €'));
$d3 = evjDonnees(['z' => null] + $in);
verifie('un Z illisible est dit, le fichier part quand même', str_contains(evjMail($d3, 'M')[1], 'Le rapport de caisse du jour ne se lit pas') && count(evjFichiers($d3, 'M', 'xlsx')) === 1);
verifie('un autre jour que la veille est nommé', str_contains(evjMail($d, 'M', false)[1], 'Voici les ventes du mardi 15 décembre.'));
verifie('Excel + CSV : deux pièces', array_column(evjFichiers($d, 'L’Atelier By Test', 'xlsx_csv'), 'nom') === ['Ventes-Test-2026-12-15.xlsx', 'Lignes-Test-2026-12-15.csv']);

echo "Le réglage\n";
[$g, $e] = evjValider(EVJ_DEFAUT, []);
verifie('le réglage de départ : éteint, 06:00, Excel', $e === null && !$g['actif'] && $g['heure'] === '06:00' && $g['format'] === 'xlsx');
[, $e] = evjValider(EVJ_DEFAUT, ['heure' => '09:00']);
verifie('une heure hors des choix est refusée', $e !== null);
[, $e] = evjValider(EVJ_DEFAUT, ['format' => 'pdf']);
verifie('un format inconnu est refusé', $e !== null);
[, $e] = evjValider(EVJ_DEFAUT, ['actif' => true]);
verifie('allumer sans adresse est refusé', $e !== null);
[, $e] = evjValider(EVJ_DEFAUT, ['action' => 'ajouter', 'nom' => 'Moi', 'adresse' => 'pas-une-adresse']);
verifie('une adresse invalide est refusée', $e !== null);
[$g, $e] = evjValider(EVJ_DEFAUT, ['action' => 'ajouter', 'nom' => 'Moi', 'adresse' => 'Moi@Exemple.be']);
verifie('ajouter une adresse (en minuscules)', $e === null && $g['destinataires'] === [['nom' => 'Moi', 'adresse' => 'moi@exemple.be']]);
[$g, $e] = evjValider($g, ['action' => 'ajouter', 'nom' => 'Moi-même', 'adresse' => 'moi@exemple.be']);
verifie('la même adresse ne s’ajoute pas deux fois', $e === null && count($g['destinataires']) === 1 && $g['destinataires'][0]['nom'] === 'Moi-même');
[$g2, $e] = evjValider($g, ['actif' => true, 'heure' => '07:00', 'format' => 'xlsx_csv']);
verifie('allumé, 07:00, Excel + CSV', $e === null && $g2['actif'] && $g2['heure'] === '07:00' && $g2['format'] === 'xlsx_csv');
$dix = EVJ_DEFAUT; for ($i = 0; $i < EVJ_DEST_MAX; $i++) { $dix['destinataires'][] = ['nom' => 'P' . $i, 'adresse' => 'p' . $i . '@ex.be']; }
[, $e] = evjValider($dix, ['action' => 'ajouter', 'nom' => 'Un de trop', 'adresse' => 'trop@ex.be']);
verifie('dix adresses au plus', $e !== null);
[$g3, $e] = evjValider($g, ['action' => 'retirer', 'adresse' => 'MOI@exemple.be']);
verifie('retirer une adresse', $e === null && $g3['destinataires'] === []);
[, $e] = evjValider($g2, ['action' => 'retirer', 'adresse' => 'moi@exemple.be']);
verifie('retirer la dernière adresse d’un export allumé est refusé', $e !== null);
verifie('le jour demandé : la veille, un jour à la française', evjJourDemande('15/12/2026', '2026-12-16') === '2026-12-15' && evjJourDemande('2026-12-15', '2026-12-16') === '2026-12-15');
verifie('le jour demandé : ni aujourd’hui, ni demain, ni trop vieux, ni faux', evjJourDemande('2026-12-16', '2026-12-16') === null && evjJourDemande('2026-12-20', '2026-12-16') === null
    && evjJourDemande('2024-01-01', '2026-12-16') === null && evjJourDemande('2026-02-30', '2026-12-16') === null && evjJourDemande('hier', '2026-12-16') === null);

echo "L'horloge\n";
$g = ['actif' => true, 'heure' => '06:00', 'format' => 'xlsx', 'destinataires' => [['nom' => 'Moi', 'adresse' => 'moi@ex.be'], ['nom' => 'Mon associé', 'adresse' => 'a@ex.be']]];
verifie('avant l’heure : attente', evjDecision($g, '05:50', false) === 'attente');
verifie('à l’heure : envoyer', evjDecision($g, '06:00', false) === 'envoyer');
verifie('déjà au journal : rien', evjDecision($g, '06:10', true) === 'deja');
verifie('après midi : plus rien', evjDecision($g, '12:00', false) === 'fini');
verifie('sans adresse : personne', evjDecision(['destinataires' => []] + $g, '06:10', false) === 'personne');

$c = ['nom' => 'L’Atelier By Test', 'adresse' => 'test@atelierby.test'];
$t0610 = strtotime('2026-12-16 06:10:00');
$S = 3;
$GLOBALS['rep'] = [
    '/shops/3/transactions?date=2026-12-15' => [200, ['data' => $tickets]],
    '/shops/3/transactions?date=2026-12-08' => [200, ['data' => [['id' => 1, 'total_gross_amount_after_discount' => 20.0]]]],
    '/shops/3/statistics/daily-summary?date=2026-12-15' => [200, ['data' => ['correction_financials' => ['gross' => ['sales_before_corrections' => 26.0]]]]],
    '/shops/3/employees' => [200, ['data' => [['id' => 7, 'display_name' => 'Lina K.', 'email' => 'lina@ex.be']]]],
    '/transactions/500?include=products' => [200, ['data' => $details[500] + ['id_shop' => 3]]],
    '/transactions/501?include=products' => [200, ['data' => $details[501] + ['id_shop' => 3]]],
    '/transactions/502?include=products' => [200, ['data' => ['id' => 502, 'id_shop' => 9, 'products' => []]]],   // un autre magasin : pas lu
];
$GLOBALS['rep']['/shops/3/sales-corrections?' . http_build_query(['created_from' => $J, 'created_to' => $J, 'per_page' => 100, 'page' => 1])] = [200, ['data' => ['items' => $in['corrections']]]];
$L = evjLire($S, $J);
verifie('la lecture : tickets, lignes, personnel, Z, J−7', $L['ok'] && $L['d']['resume']['tickets'] === 3 && $L['d']['resume']['z'] === 26.0 && $L['d']['resume']['caJ7'] === 20.0
    && $L['d']['tickets'][1]['vend'] === 'Lina K.', json_encode($L['d']['resume'] ?? $L));
verifie('le ticket d’un autre magasin n’est pas lu', $L['d']['resume']['sansDetail'] === 1);
$La = evjLire($S, $J, false);
verifie('l’aperçu : trois lectures, sans les lignes', $La['ok'] && $La['d']['resume']['sansDetail'] === 3 && !in_array('/transactions/500?include=products', array_slice($GLOBALS['lus'], -3), true));

Db::$exec = []; Db::$row = null; $GLOBALS['envois'] = [];
$res = evjTourner('3', $c, $g, $t0610);
verifie('à 06:10, l’export part à toutes les adresses, en un e-mail', $res === 'envoyé' && count($GLOBALS['envois']) === 1 && count($GLOBALS['envois'][0]['a']) === 2, $res);
verifie('il porte le fichier Excel', ($GLOBALS['envois'][0]['pieces'][0]['nom'] ?? '') === 'Ventes-Test-2026-12-15.xlsx' && str_starts_with($GLOBALS['envois'][0]['pieces'][0]['contenu'], 'PK'));
verifie('le journal d’abord, sous la clé du jour', str_contains(Db::$exec[0][0], 'INSERT IGNORE INTO panel_boite_journal') && Db::$exec[0][1][2] === 'export_ventes:2026-12-15' && Db::$exec[0][1][3] === '2 adresses');
Db::$row = ['id' => 1]; $GLOBALS['envois'] = [];
verifie('déjà parti : rien ne repart', evjTourner('3', $c, $g, $t0610) === 'deja' && $GLOBALS['envois'] === []);
Db::$row = null; Db::$exec = []; $GLOBALS['envois'] = [];
verifie('avant l’heure : rien n’est lu', evjTourner('3', $c, $g, strtotime('2026-12-16 05:40:00')) === 'attente' && $GLOBALS['envois'] === []);

$garde = $GLOBALS['rep']['/shops/3/transactions?date=2026-12-15'];
unset($GLOBALS['rep']['/shops/3/transactions?date=2026-12-15']);
Db::$exec = [];
verifie('TF Buddy muet avant 11:30 : rien au journal, réessai', str_starts_with(evjTourner('3', $c, $g, $t0610), 'réessai') && Db::$exec === []);
$res = evjTourner('3', $c, $g, strtotime('2026-12-16 11:40:00'));
verifie('TF Buddy muet à 11:40 : l’échec est écrit au journal', str_starts_with($res, 'erreur') && count(Db::$exec) === 1 && str_contains(Db::$exec[0][0], 'erreur'));
$GLOBALS['rep']['/shops/3/transactions?date=2026-12-15'] = [200, ['data' => []]];
Db::$exec = []; $GLOBALS['envois'] = [];
verifie('un jour sans vente : rien ne part, le journal le dit', evjTourner('3', $c, $g, $t0610) === 'aucune vente' && $GLOBALS['envois'] === [] && str_contains(Db::$exec[0][1][4] ?? '', 'aucune vente'));
$GLOBALS['rep']['/shops/3/transactions?date=2026-12-15'] = $garde;

// --- Rapports › Jour : l'export complet, sans la boîte (16/12/2026, docs/maquettes/rapports-jour-export) ----------------
function accesNomMagasin(string $shop): string { return 'Atelier by Max & Sandra - Gosselies'; }
verifie('le nom sans boîte : celui du cockpit, écrit comme la boîte', evjNomMagasin('3') === 'L’Atelier By Max & Sandra - Gosselies', evjNomMagasin('3'));
unset($GLOBALS['rep']['/shops/3/transactions?date=2026-12-15']);
$r = evjTelecharger(3, '2026-12-15', 'L’Atelier By Test', false);
verifie('TF Buddy muet : 502 et le motif, rien n’est envoyé', $r[0] === 502 && str_contains($r[1], 'ne se lisent pas'), json_encode($r, JSON_UNESCAPED_UNICODE));
$GLOBALS['rep']['/shops/3/transactions?date=2026-12-15'] = [200, ['data' => []]];
$r = evjTelecharger(3, '2026-12-15', 'L’Atelier By Test', false);
verifie('un jour sans vente : 404 « Aucune vente le … »', $r[0] === 404 && str_starts_with($r[1], 'Aucune vente le mardi 15 décembre'), json_encode($r, JSON_UNESCAPED_UNICODE));
$GLOBALS['rep']['/shops/3/transactions?date=2026-12-15'] = $garde;
$rpt = (string) file_get_contents(__DIR__ . '/../src/rapports_tfb.php');
verifie('Rapports : le type jour-export, un jour passé (evjJourDemande, aujourd’hui de Bruxelles), sans la boîte',
    (bool) preg_match('/\$type === \'jour-export\'.*?evjJourDemande\(\$_GET\[\'date\'\] \?\? \'\', rptAujourdhui\(\)\).*?evjTelecharger\(\$shop, \$jour, evjNomMagasin\(/s', $rpt)
    && !preg_match('/jour-export.{0,600}bmCompte\(\$shop\)\s*===\s*null/s', $rpt));
$js = (string) file_get_contents(__DIR__ . '/../public/dashboard/rapports.js');
verifie('l’écran : jour-export se télécharge comme un CSV (pas l’aperçu des PDF)', (bool) preg_match("/const CSV = \[[^\]]*'jour-export'/", $js));
verifie('l’écran : « Export complet (Excel) » après le rapport du jour, éteint aujourd’hui',
    str_contains($js, "btnF('jour-pdf', P, 'Rapport du jour (PDF)', 'Rapport du jour', true) + exp +") && str_contains($js, 'const auj = d >= AUJ();')
    && str_contains($js, "\${auj || st.tele['jour-export'] ? ' disabled' : ''}>Export complet (Excel)</button>"));

echo "\n$ok ok, $ko KO\n";
exit($ko ? 1 : 0);

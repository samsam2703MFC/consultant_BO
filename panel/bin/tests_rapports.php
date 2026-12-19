#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des lectures, sans en-têtes déjà partis

/**
 * Tests des Rapports et des Objectifs repris de TF Buddy (panel/src/rapports_tfb.php, 03/12/2026, module 7 du transfert)
 * — sans base, sans réseau.
 *
 *   php panel/bin/tests_rapports.php
 *
 * Les dates (jour, mois, période : jamais dans le futur, du ≤ au, au plus 366 jours), le résumé des corrections (brut,
 * TVA, net ; par mode de remboursement), une mesure des objectifs (niveau, seuils, source, tendance), les fichiers
 * (chaque type → son chemin dans TF Buddy, les dates refusées), le CSV d'un fichier de TF Buddy, les valeurs lisibles, le
 * CSV et le document des objectifs (sans la fiche du magasin) ; puis les lectures avec un TF Buddy en doublure : le jour,
 * le mois (corrections faites plus tard, factures reportées), les objectifs (toujours avec le mois ; sans le compte du
 * magasin : refus). L'audit du 04/12/2026 : la TVA et le net du rapport (le bloc SUMMARY du CSV), pas ceux du résumé
 * (bloquant 3) ; le délai des CSV et « TF Buddy met trop de temps » au lieu de « HTTP 0 » (bloquant 2). Puis ses points
 * Différent et Confort : le mode de remboursement en français (11), les factures reportées comptées comme TF Buddy (7),
 * une lecture du mois refusée dite comme telle (9), le réseau (libellé, décimales, écart arrondi à zéro : 5, 6, 13), les
 * pertes inconnues de l'efficacité (12). Les données manquantes de l'Efficacité (05/12/2026) : la matière et les pertes
 * calculées quand TF Buddy ne les donne pas, le résultat de TF Buddy seul, un mois sans vente, l'an dernier sans ventes,
 * rien de gardé au cockpit.
 */

// --- doublures -----------------------------------------------------------------------
final class Db
{
    public static function rows(string $sql, array $a = []): array { return []; }
    public static function row(string $sql, array $a = []): ?array { return null; }
    public static function exec(string $sql, array $a = []): int { return 1; }
}
/** Le compte consultant : il n'ouvre pas les routes `/panel/…` ; il lit les rapports de ventes comme le magasin. */
final class PanelApi
{
    public static ?string $jetonImpose = null;
    public static function config(): array { return ['base' => 'https://tfb.test/api/v1']; }
    public static function configured(): bool { return true; }
    public static function sondeGet(string $p, int $t = 12): array
    {
        if (str_starts_with($p, '/panel/')) { return ['code' => 401, 'corps' => ['status' => 401, 'error' => 'INVALID_TOKEN'], 'erreur' => null]; }
        $r = $GLOBALS['rep']['GET ' . $p] ?? [404, ['description' => 'NOT_FOUND_TEST']];
        return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null];
    }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { $r = self::sondeGet($p); return ['code' => $r['code'], 'data' => $r['corps'], 'erreur' => null]; }
    public static function getParallele(array $c, int $n = 4, int $t = 25): array
    {
        $o = [];
        foreach ($c as $k => $p) { $GLOBALS['lus'][] = $p; $r = $GLOBALS['rep']['GET ' . $p] ?? null; $o[$k] = $r !== null && $r[0] === 200 ? $r[1] : null; }
        return $o;
    }
    /** Un fichier : la réponse posée dans $GLOBALS['fic'], et le délai demandé (audit du 04/12/2026, bloquant 2). */
    public static function binaire(string $p, int $t = 30): array { $GLOBALS['fichiers'][] = [$p, $t]; return $GLOBALS['fic'][$p] ?? [404, '', 'text/plain']; }
}
/** Le compte du magasin (tfb_magasin.php) : des réponses toutes faites par « méthode chemin » ; les chemins lus. */
$GLOBALS['jeton'] = 'j'; $GLOBALS['reglages'] = []; $GLOBALS['ecrits'] = []; $GLOBALS['rep'] = []; $GLOBALS['lus'] = []; $GLOBALS['fic'] = []; $GLOBALS['fichiers'] = [];
function tfbmJeton(): ?string { return $GLOBALS['jeton']; }
function tfbmCharge(string $j): ?array { return ['sub' => 57, 'id_shop' => 3]; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array
{
    if ($GLOBALS['jeton'] === null) { return null; }
    $GLOBALS['lus'][] = $p;
    $r = $GLOBALS['rep'][$m . ' ' . $p] ?? [404, ['description' => 'NOT_FOUND_TEST']];
    return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null, 'compte' => 'magasin'];
}
function setting(string $k, mixed $d = null): mixed { return $GLOBALS['reglages'][$k] ?? $d; }
/** Ce que le cockpit garderait : l'Efficacité n'y écrit rien (Sam, 05/12/2026). */
function settingEcrire(string $k, mixed $v): void { $GLOBALS['reglages'][$k] = $v; $GLOBALS['ecrits'][$k] = $v; }
function body(): array { return []; }
function journalAdd(string $a, string $k, ?string $p, string $m): void {}
/** Le taux de TVA des produits au catalogue (shared/src/pnl_ht.php, phTvaProduits) : celui que le test pose, rien par défaut. */
function phTvaProduits(int $sid): array { $GLOBALS['tvaLus'][] = $sid; return $GLOBALS['tva'] ?? []; }

require __DIR__ . '/../src/clients_panel.php';
require __DIR__ . '/../src/achats.php';
require __DIR__ . '/../src/rapports_tfb.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
/** Les lectures, sans celles des commandes du webshop (testées à part). */
function sansWeb(array $l): array { return array_values(array_filter($l, static fn ($p) => !str_contains($p, '/client-orders'))); }
function lit(string $quoi, array $get): array
{
    $_GET = $get + ['shop' => '3']; http_response_code(200); $GLOBALS['lus'] = [];
    return rptRoute('GET', '/dashboard/rapports/' . $quoi);
}
/** Un résumé de corrections FICTIF au format de `statistics/daily-summary`. */
function resume(float $avant, float $cree, float $annul): array
{
    $effet = round($cree + $annul, 2); $apres = round($avant + $effet, 2);
    $f = ['gross' => [], 'tax' => [], 'net' => []];
    foreach (['sales_before_corrections' => $avant, 'corrections_created' => $cree, 'corrections_cancelled_reversals' => $annul, 'corrections_net_effect' => $effet, 'sales_after_corrections' => $apres] as $k => $v) {
        $f['gross'][$k] = $v; $f['tax'][$k] = round($v - $v / 1.06, 2); $f['net'][$k] = round($v / 1.06, 2);
    }
    return ['sales_before_corrections' => $avant, 'corrections_created' => $cree, 'corrections_cancelled_reversals' => $annul, 'corrections_net_effect' => $effet,
        'sales_after_corrections' => $apres, 'corrections_count_created' => 2, 'corrections_count_cancelled' => 1, 'correction_financials' => $f,
        'corrections_by_refund_payment_type' => [['id_refund_payment_type' => 1, 'name' => 'Espèces', 'code' => 'CASH', 'corrections_created' => $cree, 'corrections_cancelled_reversals' => $annul, 'corrections_net_effect' => $effet],
            ['id_refund_payment_type' => 9, 'name' => '', 'code' => '', 'corrections_created' => 0, 'corrections_cancelled_reversals' => 0, 'corrections_net_effect' => 0]]];
}
$auj = rptAujourdhui(); $demain = (new DateTimeImmutable($auj))->modify('+1 day')->format('Y-m-d');
$moisProchain = (new DateTimeImmutable(substr($auj, 0, 7) . '-15'))->modify('+1 month')->format('Y-m');

echo "Les dates\n";
verifie('jour : aujourd’hui oui, demain non', rptJour($auj) === $auj && rptJour($demain) === null && rptJour('2026-02-30') === null);
verifie('mois : ce mois-ci oui, le prochain non, illisible non', rptMois(substr($auj, 0, 7)) === substr($auj, 0, 7) && rptMois($moisProchain) === null && rptMois('2026-13') === null && rptMois('2026-1') === null);
verifie('période : du ≤ au', rptPeriode('2026-11-01', '2026-11-30') === ['2026-11-01', '2026-11-30', null] && rptPeriode('2026-11-30', '2026-11-01')[2] !== null);
verifie('période : pas dans le futur', rptPeriode('2026-11-01', $demain)[2] !== null);
verifie('période : 366 jours, pas 367', rptPeriode('2025-01-01', '2026-01-01')[2] === null && rptPeriode('2024-12-31', '2026-01-01')[2] !== null);
verifie('période : deux dates', rptPeriode('', '2026-11-01')[2] !== null);

echo "Le résumé des corrections\n";
$C = rptCorrections(resume(2169.2, -13.15, 0.8));
verifie('avant, créées, annulées, effet, après', $C['avant']['brut'] === 2169.2 && $C['creees']['brut'] === -13.15 && $C['annulees']['brut'] === 0.8 && $C['effet']['brut'] === -12.35 && $C['apres']['brut'] === 2156.85);
verifie('TVA et net du résumé (TTC × taux chez TF Buddy) : pas repris sans le rapport', $C['avant']['tva'] === null && $C['avant']['net'] === null && $C['apres']['tva'] === null
    && $C['tvaDe'] === null && $C['tvaSans'] === 'rapport', json_encode($C['avant']));
verifie('les nombres', $C['nCreees'] === 2 && $C['nAnnulees'] === 1);
verifie('par mode : le nom, sinon le numéro', $C['modes'][0]['mode'] === 'Espèces' && $C['modes'][1]['mode'] === 'mode n° 9' && $C['modes'][0]['effet'] === -12.35);
// TF Buddy rend le code, le nom vide (vraies données : « CASH », « CARD » à l'écran ; audit du 04/12/2026, 11).
$md = static fn (array $r): string => rptRemboursement($r);
verifie('par mode : le code de TF Buddy en français (CASH, CARD, WEBSHOP)', $md(['id_refund_payment_type' => 1, 'name' => '', 'code' => 'CASH']) === 'Espèces'
    && $md(['id_refund_payment_type' => 2, 'name' => '', 'code' => 'card']) === 'Carte' && $md(['id_refund_payment_type' => 15, 'name' => 'Webshop', 'code' => 'WEBSHOP']) === 'Webshop');
verifie('par mode : le numéro seul suffit ; le nom en polonais de TF Buddy ne passe pas', $md(['id_refund_payment_type' => 2, 'name' => '', 'code' => '']) === 'Carte'
    && $md(['id_refund_payment_type' => 1, 'name' => 'Gotówka', 'code' => 'CASH']) === 'Espèces');
verifie('par mode : un mode inconnu, son nom ou son code', $md(['id_refund_payment_type' => 7, 'name' => 'Bon cadeau', 'code' => 'VOUCHER']) === 'Bon cadeau'
    && $md(['id_refund_payment_type' => 7, 'name' => '', 'code' => 'VOUCHER']) === 'VOUCHER');
$P = rptCorrections(['sales_before_corrections' => 100, 'sales_after_corrections' => 95, 'correction_financials' => ['tax_before_corrections' => 5.66, 'net_after_corrections' => 89.62]]);
verifie('ancienne forme : les champs à plat, le brut seul', $P['avant']['brut'] === 100.0 && $P['apres']['brut'] === 95.0 && $P['avant']['tva'] === null && $P['apres']['net'] === null && $P['creees']['brut'] === null && $P['modes'] === []);

echo "La TVA et le net du rapport (audit du 04/12/2026, bloquant 3)\n";
/** Un CSV de rapport à la forme de TF Buddy (lignes de ventes, puis le bloc SUMMARY), montants FICTIFS. */
function csvRapport(array $taux, ?float $total = null, string $bloc = 'DAILY SUMMARY', string $fin = "\n"): string
{
    $v = static fn (float $x): string => number_format($x, 2, ',', '');
    $L = ['id;product_name;total_gross_value_after_discount;quantity;total_tax_value_after_discount;item_tax_perc', '9001,00;Croissant;1,80;1,00;0,11;6,00', '9002,00;"Coca SUMMARY";2,95;1,00;0,62;21,00', '',
        '"' . $bloc . '"', 'total_direct_vat_6_perc_gross;' . $v(1.8), 'total_gross;' . $v($total ?? array_sum($taux))];
    foreach ($taux as $t => $g) { $L[] = 'total_vat_' . $t . '_perc_gross;' . $v($g); $L[] = 'total_vat_' . $t . '_perc_net;' . $v(round($g * 100 / (100 + $t), 2)); $L[] = 'total_vat_' . $t . '_perc_value;' . $v(round($g * $t / (100 + $t), 2)); }
    $L[] = 'sales_quantity;70,00';
    return "\u{FEFF}" . implode($fin, $L) . $fin;
}
// 1 000,00 € à 6 % et 10,04 € à 21 % : les TVA déjà arrondies par taux font 56,60 + 1,74 = 58,34 € ; le rapport PDF, qui
// arrondit la somme, dit 58,35 € (et 951,69 € de base, pas 951,70 €). Le même écart d'un centime vu sur les vraies données.
$R = rptTvaDuCsv(csvRapport([6 => 1000.0, 21 => 10.04]));
verifie('le bloc SUMMARY : TVA et base comme le rapport PDF (somme arrondie à la fin)', $R === ['brut' => 1010.04, 'tva' => 58.35, 'net' => 951.69], json_encode($R));
verifie('BOM, fins de ligne CRLF, bloc du mois : pareil', rptTvaDuCsv(csvRapport([6 => 1000.0, 21 => 10.04], null, 'MONTHLY SUMMARY', "\r\n")) === $R);
verifie('sans bloc SUMMARY : rien', rptTvaDuCsv("a;b\n1;2\n") === null && rptTvaDuCsv('') === null);
verifie('des taux qui ne retombent pas sur le brut total (un taux manquerait) : rien', rptTvaDuCsv(csvRapport([6 => 1000.0, 21 => 10.04], 1060.04)) === null);
verifie('un seul taux', rptTvaDuCsv(csvRapport([6 => 2938.16]))['tva'] === round(2938.16 * 6 / 106, 2));
$C = rptCorrections(resume(1010.04, 0, 0), $R);
verifie('sans correction : TVA et net du rapport, avant comme après', $C['tvaDe'] === 'rapport' && $C['tvaSans'] === null && $C['avant']['tva'] === 58.35 && $C['avant']['net'] === 951.69
    && $C['apres']['tva'] === 58.35 && $C['apres']['net'] === 951.69 && $C['creees']['tva'] === 0.0 && $C['effet']['net'] === 0.0, json_encode($C));
$C = rptCorrections(resume(1010.04, -10, 0), $R);
verifie('avec des corrections : TVA et net avant ; ceux des corrections et d’après, non (TF Buddy les calcule sur le TTC)', $C['avant']['tva'] === 58.35
    && $C['creees']['tva'] === null && $C['effet']['net'] === null && $C['apres']['tva'] === null && $C['annulees']['tva'] === 0.0 && $C['apres']['brut'] === 1000.04, json_encode($C));
$C = rptCorrections(resume(1015.0, 0, 0), $R);
verifie('un rapport d’un autre brut (une vente passée entre les deux lectures) : rien, « écart »', $C['tvaDe'] === null && $C['tvaSans'] === 'ecart' && $C['avant']['tva'] === null);
verifie('le mois : le brut seul, « mois »', rptCorrections(resume(1010.04, 0, 0), null, 'mois')['tvaSans'] === 'mois');

echo "Une mesure des objectifs\n";
$m = rptMesure(['metric' => 'employee_cost_pct', 'label' => 'Employee cost', 'unit' => 'pct', 'lower_is_better' => true, 'realized' => 17.7, 'prev_realized' => 18.2,
    'target' => ['t1' => 17, 't2' => 19, 't3' => 21], 'source' => 'admin', 'trend' => 'better', 'level' => 'medium']);
verifie('le nom en français, le groupe', $m['nom'] === 'Personnel' && $m['groupe'] === 'reseau' && $m['unite'] === 'pct' && $m['bas'] === true);
verifie('réalisé, avant, seuils', $m['realise'] === 17.7 && $m['avant'] === 18.2 && $m['seuils'] === [17.0, 19.0, 21.0]);
verifie('niveau, tendance, source', $m['niveau'] === 'medium' && $m['niveauTexte'] === 'moyen' && $m['tendance'] === 'better' && $m['source'] === 'le réseau');
$s = rptMesure(['metric' => 'shop_cost_pct', 'unit' => 'pct', 'realized' => 14.2, 'target' => null, 'source' => 'default']);
verifie('sans objectif', $s['seuils'] === null && $s['niveau'] === 'no_target' && $s['source'] === 'par défaut');
$x = rptMesure(['metric' => 'net_margin_pct', 'unit' => 'pct', 'realized' => null, 'target' => ['t1' => 10, 't2' => 7, 't3' => 4], 'level' => 'bizarre', 'trend' => 'up', 'source' => 'quelqu’un']);
verifie('niveau inconnu → pas de donnée ; tendance et source inconnues → rien', $x['niveau'] === 'no_data' && $x['tendance'] === null && $x['source'] === null);
$i = rptMesure(['metric' => 'new_metric', 'label' => 'Nouvelle mesure', 'unit' => 'count', 'realized' => 3]);
verifie('mesure inconnue : son libellé, au réseau', $i['nom'] === 'Nouvelle mesure' && $i['groupe'] === 'reseau');
verifie('sans clé : ignorée', rptMesure(['label' => 'x']) === null);
verifie('seuils tous vides → sans objectif', rptMesure(['metric' => 'revenue', 'target' => ['t1' => null, 't2' => null, 't3' => null]])['niveau'] === 'no_target');

echo "Les fichiers\n";
$f = static function (string $t, array $q): ?array { $e = null; $r = rptFichierDe(3, $t, $q, $e); return $r ?? ['err' => $e]; };
verifie('jour : nouveau format, ancien, CSV, flux de caisse', $f('jour-pdf', ['date' => '2026-12-01'])[0] === '/shops/3/reports/sales/daily/new?date=2026-12-01'
    && $f('jour-pdf-ancien', ['date' => '2026-12-01'])[0] === '/shops/3/reports/sales/daily?date=2026-12-01' && $f('jour-csv', ['date' => '2026-12-01'])[2] === 'csv'
    && $f('jour-caisse', ['date' => '2026-12-01'])[0] === '/shops/3/reports/sales/daily/cash-flow/csv?date=2026-12-01');
verifie('mois : PDF, CSV, flux de caisse du mois (year_month)', $f('mois-pdf', ['mois' => '2026-11'])[0] === '/shops/3/reports/sales/monthly/new?month_year=2026-11'
    && $f('mois-caisse', ['mois' => '2026-11'])[0] === '/shops/3/reports/sales/monthly/cash-flow/csv?year_month=2026-11');
verifie('factures reportées : sortantes et entrantes', $f('reports-sortantes', ['mois' => '2026-11'])[0] === '/shops/3/reports/sales/monthly/invoice-period-transfers/document?month_year=2026-11&direction=out'
    && str_ends_with($f('reports-entrantes', ['mois' => '2026-11'])[0], '&direction=in'));
verifie('période : flux de caisse et répartition', $f('periode-caisse', ['du' => '2026-11-01', 'au' => '2026-11-30'])[0] === '/shops/3/reports/sales/cash-flow/csv?date_from=2026-11-01&date_to=2026-11-30'
    && str_starts_with($f('periode-eclate', ['du' => '2026-11-01', 'au' => '2026-11-30'])[0], '/shops/3/reports/sales/cash-flow/splitted/csv?'));
verifie('ventes et marge : PDF et CSV', str_starts_with($f('marge-pdf', ['du' => '2026-11-01', 'au' => '2026-11-30'])[0], '/shops/3/reports/sales/marge?') && $f('marge-csv', ['du' => '2026-11-01', 'au' => '2026-11-30'])[2] === 'csv');
verifie('un jour à venir : refusé', isset($f('jour-pdf', ['date' => $demain])['err']));
verifie('un mois à venir : refusé', isset($f('mois-csv', ['mois' => $moisProchain])['err']));
verifie('une période à l’envers : refusée', isset($f('marge-pdf', ['du' => '2026-11-30', 'au' => '2026-11-01'])['err']));
verifie('type inconnu : refusé', ($f('tout', [])['err'] ?? '') === 'document inconnu' && isset($f('jour-zip', ['date' => '2026-12-01'])['err']));
verifie('les noms de fichiers', str_contains($f('jour-pdf', ['date' => '2026-12-01'])[1], '2026-12-01') && $f('jour-csv', ['date' => '2026-12-01'])[1] === 'Ventes-2026-12-01');

echo "Le CSV d'un fichier de TF Buddy\n";
verifie('tel quel', rptCsvDe(200, "a;b\r\n1;2\r\n", 'text/csv') === "a;b\r\n1;2\r\n");
verifie('en base64 dans du JSON', rptCsvDe(200, json_encode(['data' => base64_encode("x;y\r\n")]), 'application/json') === "x;y\r\n");
verifie('un PDF n’est pas un CSV', rptCsvDe(200, '%PDF-1.4 ...', 'application/pdf') === null && rptCsvDe(200, json_encode(['data' => base64_encode('%PDF-1.4')]), 'application/json') === null);
verifie('une page HTML ou une erreur : non', rptCsvDe(200, '<html>login</html>', 'text/html') === null && rptCsvDe(404, 'a;b', 'text/csv') === null && rptCsvDe(200, '', 'text/csv') === null);

echo "Le CSV des ventes du mois : le signe des différés (16/12/2026)\n";
// Montants FICTIFS, les colonnes du fichier de TF Buddy. Le 02 : carte 300 + espèces 50 + différés 120 = 470.
$tete = "\u{FEFF}ticket_date;total_vat_6_perc_gross;total_vat_21_perc_gross;total_invoice_gross;total_gross;total_deferral_gross;total_card_gross;total_webshop_gross;total_sodexo_gross;total_monizze_gross;total_payonic_gross;total_sumup_gross;total_cash_gross;total_bank_transfer_gross";
$bloc = "\r\n\r\n\"MONTHLY SUMMARY\"\r\ntotal_gross;1020,50\r\ntotal_deferral_gross;-5,00\r\n";
$mc = $tete . "\r\n2026-11-01;400,00;0,00;0,00;400,00;0,00;350,00;0,00;0,00;0,00;0,00;0,00;50,00;0,00"
    . "\r\n2026-11-02;465,00;5,00;120,00;470,00;-120,00;300,00;0,00;0,00;0,00;0,00;0,00;50,00;0,00"
    . "\r\n2026-11-03;150,50;0,00;0,00;150,50;-30,25;100,00;0,00;0,00;0,00;0,00;0,00;10,25;0,00" . $bloc;
$mcs = rptCsvMoisSigne($mc);
$lg = explode("\r\n", $mcs);
verifie('le jour qui retombe sur son total : différés en positif', $lg[2] === '2026-11-02;465,00;5,00;120,00;470,00;120,00;300,00;0,00;0,00;0,00;0,00;0,00;50,00;0,00');
verifie('un jour sans différés : inchangé', $lg[1] === '2026-11-01;400,00;0,00;0,00;400,00;0,00;350,00;0,00;0,00;0,00;0,00;0,00;50,00;0,00');
verifie('un jour qui ne retomberait pas sur son total : tel quel', $lg[3] === '2026-11-03;150,50;0,00;0,00;150,50;-30,25;100,00;0,00;0,00;0,00;0,00;0,00;10,25;0,00');
verifie('l’en-tête (BOM compris), les fins de ligne et le bloc du mois : identiques', str_starts_with($mcs, $tete . "\r\n") && str_ends_with($mcs, $bloc) && strlen($mcs) === strlen($mc) - 1);
verifie('TF Buddy corrigé : rien ne change', rptCsvMoisSigne($mcs) === $mcs);
verifie('un autre fichier (pas de colonne des différés) : tel quel', rptCsvMoisSigne("a;b\r\n1;-2\r\n") === "a;b\r\n1;-2\r\n");
verifie('les fins de ligne \\n seules aussi', rptCsvMoisSigne(str_replace("\r\n", "\n", $mc)) === str_replace("\r\n", "\n", $mcs));
verifie('un montant illisible : la ligne telle quelle', rptCsvMoisSigne($tete . "\n2026-11-02;465,00;5,00;120,00;470,00;-120,00;x;0,00;0,00;0,00;0,00;0,00;50,00;0,00\n") === $tete . "\n2026-11-02;465,00;5,00;120,00;470,00;-120,00;x;0,00;0,00;0,00;0,00;0,00;50,00;0,00\n");
$srcRap = (string) file_get_contents(__DIR__ . '/../src/rapports_tfb.php');
verifie('le document mois-csv passe par la correction, et lui seul', substr_count($srcRap, 'rptCsvMoisSigne($csv)') === 1 && str_contains($srcRap, "if (\$type === 'mois-csv') { \$csv = rptCsvMoisSigne(\$csv); }"));
$jsRap = (string) file_get_contents(__DIR__ . '/../public/dashboard/rapports.js');
verifie('l’onglet Mois n’a plus d’« ancien format » (le Jour le garde)', !str_contains($jsRap, "'mois-pdf-ancien'") && str_contains($jsRap, "'jour-pdf-ancien'"));
verifie('mois-pdf-ancien reste servi (un onglet pas rechargé)', str_starts_with($f('mois-pdf-ancien', ['mois' => '2026-11'])[0], '/shops/3/reports/sales/monthly?month_year='));

echo "Les valeurs, le CSV et le document des objectifs\n";
$nb = "\u{00A0}";   // l'espace insécable des documents (05/12/2026, audit complet, part 4, D2)
verifie('montant : 2 décimales sous 1000 €', rptVal(11.5, 'amount') === '11,50 €' && rptVal(61213.0, 'amount') === '61' . $nb . '213 €');
verifie('pourcentage, nombre, rien', rptVal(17.7, 'pct') === '17,7 %' && rptVal(4694.0, 'count') === '4' . $nb . '694' && rptVal(null, 'pct') === '—');
$M = [$m, $s, rptMesure(['metric' => 'avg_ticket', 'unit' => 'amount', 'realized' => 12.4, 'prev_realized' => 12.1, 'target' => ['t1' => 13, 't2' => 12, 't3' => 11], 'level' => 'medium', 'source' => 'consultant', 'trend' => 'flat'])];
$csv = rptObjectifsCsv($M);
$L = array_map(static fn ($l) => explode(';', $l), explode("\r\n", trim(substr($csv, 3))));
verifie('CSV : BOM, en-tête, une ligne par mesure', str_starts_with($csv, "\u{FEFF}Mesure;") && count($L) === 4);
verifie('CSV : nombres à la virgule, seuils, niveau, fixé par', $L[1][4] === '17,7' && $L[1][7] === '17' && $L[1][10] === 'moyen' && $L[1][11] === 'le réseau' && $L[1][3] === 'oui' && $L[1][6] === 'mieux');
verifie('CSV : sans objectif, seuils vides', $L[2][7] === '' && $L[2][10] === 'sans objectif');
verifie('CSV : le magasin et le réseau', $L[3][1] === 'dépend du magasin' && $L[1][1] === 'du réseau');
$fiche = dmMagasinDe(['name' => 'Atelier By Test - Testville', 'billing_name' => 'Test SRL', 'email_password' => 'MOTDEPASSE-SECRET-42', 'iban' => 'BE00 0000 0000 0000']);
$doc = rptDocObjectifs($M, $fiche, '2026-11');
verifie('document : les deux groupes, le mois', str_contains($doc, 'Ce qui dépend du magasin') && str_contains($doc, 'Ce que le réseau fixe') && str_contains($doc, 'novembre 2026'));
verifie('document : le panier moyen à 2 décimales', str_contains($doc, '12,40 €') && !str_contains($doc, '12 €'));
verifie('document : jamais le mot de passe de la boîte mail', !str_contains($doc, 'MOTDEPASSE-SECRET-42') && !str_contains($doc, 'email_password'));
verifie('document : sans objectif → la note', str_contains(rptDocObjectifs([], $fiche, '2026-11'), 'pas d’objectif pour ce mois'));

echo "Les lectures\n";
$GLOBALS['rep']['GET /shops/3/statistics/daily-summary?date=2026-12-01'] = [200, ['success' => true, 'data' => resume(2000, -10, 0)]];
$GLOBALS['fic']['/shops/3/reports/sales/daily/csv?date=2026-12-01'] = [200, csvRapport([6 => 1980.0, 21 => 20.0]), 'text/csv;charset=UTF-8'];
$GLOBALS['fichiers'] = [];
$r = lit('jour', ['date' => '2026-12-01']);
verifie('jour : le résumé', ($r['ok'] ?? false) && $r['date'] === '2026-12-01' && $r['corrections']['apres']['brut'] === 1990.0, json_encode($r));
verifie('jour : la TVA et le net du rapport du jour (son CSV), pas ceux du résumé', $r['corrections']['avant']['tva'] === round((1980 * 6 / 106 + 20 * 21 / 121), 2)
    && $r['corrections']['avant']['net'] === round((1980 * 100 / 106 + 20 * 100 / 121), 2) && $r['corrections']['tvaDe'] === 'rapport', json_encode($r['corrections']['avant']));
verifie('jour : le CSV du jour lu avec un délai court (RPT_DELAI_TVA_JOUR)', $GLOBALS['fichiers'] === [['/shops/3/reports/sales/daily/csv?date=2026-12-01', RPT_DELAI_TVA_JOUR]], json_encode($GLOBALS['fichiers']));
unset($GLOBALS['fic']['/shops/3/reports/sales/daily/csv?date=2026-12-01']);
$r = lit('jour', ['date' => '2026-12-01']);
verifie('jour : sans le rapport, le brut seul et pourquoi', ($r['ok'] ?? false) && $r['corrections']['avant']['tva'] === null && $r['corrections']['tvaSans'] === 'rapport');
lit('jour', []);
verifie('jour : sans date, aujourd’hui', $GLOBALS['lus'] !== [] && str_ends_with($GLOBALS['lus'][0], '?date=' . $auj) && http_response_code() !== 400);
$r = lit('jour', ['date' => $demain]);
verifie('jour : à venir → 400, rien n’est lu', http_response_code() === 400 && $GLOBALS['lus'] === []);
$GLOBALS['rep']['GET /shops/3/statistics/daily-summary?date=2026-11-29'] = [200, ['success' => true, 'data' => []]];
$r = lit('jour', ['date' => '2026-11-29']);
verifie('jour : TF Buddy sans résumé → ok, rien', ($r['ok'] ?? false) && $r['corrections'] === null);
$r = lit('jour', ['date' => '2026-11-28']);
verifie('jour : TF Buddy ne répond pas → pas ok', !($r['ok'] ?? false) && isset($r['error']));

$GLOBALS['rep']['GET /shops/3/statistics/monthly-summary?date_from=2026-11&date_to=2026-11'] = [200, ['success' => true, 'data' => [['month' => '2026-11'] + resume(77480.87, -299.4, 0)]]];
$GLOBALS['rep']['GET /shops/3/reports/sales/original-period-later-corrections?date_from=2026-11-01&date_to=2026-11-30'] = [200, ['success' => true, 'data' => [
    'items' => [['id' => 880, 'number' => 'KOR/2026/880', 'ticket_key' => 'T-3-1', 'sale_date' => '2026-11-04', 'correction_date' => '2026-11-09 10:12:00', 'cancellation_date' => null,
        'created_effect' => ['gross' => -6.9], 'cancelled_reversal' => ['gross' => 0], 'current_analytic_effect' => ['gross' => -6.9]]],
    'summary' => ['corrections_count' => 1, 'created_effect' => ['gross' => -6.9], 'cancelled_reversals' => ['gross' => 0], 'current_analytic_effect' => ['gross' => -6.9]]]]];
$GLOBALS['rep']['GET /shops/3/reports/sales/monthly/invoice-period-transfers?month_year=2026-11'] = [200, ['success' => true, 'data' => [
    'outgoing' => ['items' => [['id_invoice' => 1, 'invoice_number' => 'FV/2026/11/031', 'client_name' => 'Société Fictive Alpha', 'source_month' => '2026-11', 'target_month' => '2026-12', 'gross_value' => 184.5]]],
    'incoming' => ['items' => []]]]];
$r = lit('mois', ['mois' => '2026-11']);
verifie('mois : le résumé, du et au', ($r['ok'] ?? false) && $r['du'] === '2026-11-01' && $r['au'] === '2026-11-30' && $r['corrections']['apres']['brut'] === 77181.47, json_encode($r));
verifie('mois : trois lectures de front', count($GLOBALS['lus']) === 3);
verifie('mois : le brut seul (le rapport du mois est trop long à lire), et pourquoi', $r['corrections']['avant']['tva'] === null && $r['corrections']['apres']['net'] === null
    && $r['corrections']['tvaSans'] === 'mois' && $r['corrections']['avant']['brut'] === 77480.87);
verifie('mois : les corrections faites plus tard', $r['tard']['n'] === 1 && $r['tard']['effet'] === -6.9 && $r['tard']['lignes'][0]['correction'] === '2026-11-09' && $r['tard']['lignes'][0]['annulation'] === null);
verifie('mois : les factures reportées', $r['reports']['sortantes'][0]['vers'] === '2026-12' && $r['reports']['sortantes'][0]['brut'] === 184.5 && $r['reports']['entrantes'] === []);
$r = lit('mois', ['mois' => $moisProchain]);
verifie('mois : à venir → 400', http_response_code() === 400 && $GLOBALS['lus'] === []);
$r = lit('mois', ['mois' => '2026-11']);
verifie('mois : sans `summary`, les factures distinctes des lignes, les tickets inconnus', $r['reports']['compte']['sortantes'] === ['factures' => 1, 'tickets' => null, 'brut' => 184.5]
    && $r['reports']['compte']['entrantes'] === ['factures' => 0, 'tickets' => null, 'brut' => 0.0], json_encode($r['reports']['compte']));
verifie('mois : rien ne manque, pas de « pourquoi »', !isset($r['pourquoi']));
// Une facture qui couvre deux mois de ventes : deux lignes, une facture (magasin 3, octobre 2026 : 25 lignes, 19 factures,
// 40 tickets ; audit du 04/12/2026, 7). Le résumé de TF Buddy fait foi.
$GLOBALS['rep']['GET /shops/3/reports/sales/monthly/invoice-period-transfers?month_year=2026-11'] = [200, ['success' => true, 'data' => [
    'outgoing' => ['items' => [], 'summary' => ['invoices_count' => 0, 'transactions_count' => 0, 'gross_value' => 0]],
    'incoming' => ['items' => [['id_invoice' => 7, 'invoice_number' => 'FV/2026/11/007', 'client_name' => 'Société Fictive Alpha', 'source_month' => '2026-10', 'target_month' => '2026-11', 'gross_value' => 100.0],
        ['id_invoice' => 7, 'invoice_number' => 'FV/2026/11/007', 'client_name' => 'Société Fictive Alpha', 'source_month' => '2026-09', 'target_month' => '2026-11', 'gross_value' => 40.0],
        ['id_invoice' => 8, 'invoice_number' => 'FV/2026/11/008', 'client_name' => 'Bureau Fictif Bêta', 'source_month' => '2026-10', 'target_month' => '2026-11', 'gross_value' => 60.5]],
        'summary' => ['invoices_count' => 2, 'transactions_count' => 5, 'gross_value' => 200.5]]]]];
$r = lit('mois', ['mois' => '2026-11']);
verifie('factures reportées : trois lignes, deux factures et cinq tickets (le résumé de TF Buddy)', count($r['reports']['entrantes']) === 3
    && $r['reports']['compte']['entrantes'] === ['factures' => 2, 'tickets' => 5, 'brut' => 200.5], json_encode($r['reports']['compte']));
$P = $GLOBALS['rep']['GET /shops/3/reports/sales/monthly/invoice-period-transfers?month_year=2026-11'];
unset($P[1]['data']['incoming']['summary']);
verifie('factures reportées : sans résumé, les factures distinctes (deux, pas trois)', rptReportsCompte($P[1]['data']['incoming'], $r['reports']['entrantes']) === ['factures' => 2, 'tickets' => null, 'brut' => 200.5]);
unset($GLOBALS['rep']['GET /shops/3/reports/sales/monthly/invoice-period-transfers?month_year=2026-11']);
$r = lit('mois', ['mois' => '2026-11']);
verifie('mois : une lecture manque, le reste est là', ($r['ok'] ?? false) && $r['reports'] === null && $r['tard'] !== null);
verifie('…relue seule, pour dire pourquoi', in_array('/shops/3/reports/sales/monthly/invoice-period-transfers?month_year=2026-11', array_slice($GLOBALS['lus'], 3), true)
    && isset($r['pourquoi']['reports']) && !isset($r['pourquoi']['tard']), json_encode([$GLOBALS['lus'], $r['pourquoi'] ?? null]));
// Les corrections faites plus tard, refusées aux comptes (401, vraies données avec le compte du cockpit ; audit, 9).
$tardCle = 'GET /shops/3/reports/sales/original-period-later-corrections?date_from=2026-11-01&date_to=2026-11-30';
$tardRep = $GLOBALS['rep'][$tardCle];
$GLOBALS['rep'][$tardCle] = [401, ['status' => 'error', 'description' => 'Token nieprawidłowy', 'code' => 'INVALID_TOKEN']];
$r = lit('mois', ['mois' => '2026-11']);
verifie('plus tard refusées (401) : dit comme un refus, le compte du magasin connecté', ($r['ok'] ?? false) && $r['tard'] === null
    && $r['pourquoi']['tard']['refus'] === true && $r['pourquoi']['tard']['magasin'] === true && $r['pourquoi']['tard']['motif'] === null, json_encode($r['pourquoi'] ?? null));
$GLOBALS['jeton'] = null;
$r = lit('mois', ['mois' => '2026-11']);
verifie('…sans le compte du magasin : refus, à connecter', $r['pourquoi']['tard']['refus'] === true && $r['pourquoi']['tard']['magasin'] === false);
$GLOBALS['jeton'] = 'j';
$GLOBALS['rep'][$tardCle] = [500, ['status' => 'error', 'description' => 'Internal error']];
$r = lit('mois', ['mois' => '2026-11']);
verifie('plus tard en panne (500) : pas un refus, sa réponse', $r['pourquoi']['tard']['refus'] === false && str_starts_with((string) $r['pourquoi']['tard']['motif'], 'HTTP 500'), json_encode($r['pourquoi'] ?? null));
$GLOBALS['rep'][$tardCle] = $tardRep;

$ev = [['metric' => 'avg_ticket', 'unit' => 'amount', 'realized' => 12.4, 'target' => ['t1' => 13, 't2' => 12, 't3' => 11], 'level' => 'medium', 'source' => 'admin'],
    ['metric' => 'b2b_clients_count', 'unit' => 'count', 'realized' => 14, 'target' => ['t1' => 25, 't2' => 20, 't3' => 15], 'level' => 'bad', 'source' => 'consultant'],
    ['metric' => 'shop_cost_pct', 'unit' => 'pct', 'realized' => 14.2, 'target' => null, 'level' => 'no_target', 'source' => 'default']];
$GLOBALS['rep']['GET /panel/shops/3/targets/evaluation?year=2026&month=11'] = [200, ['success' => true, 'data' => $ev]];
$r = lit('objectifs', ['mois' => '2026-11']);
verifie('objectifs : toujours avec l’année et le mois', $GLOBALS['lus'] === ['/panel/shops/3/targets/evaluation?year=2026&month=11'], json_encode($GLOBALS['lus']));
verifie('objectifs : dans l’ordre des mesures', ($r['ok'] ?? false) && array_column($r['mesures'], 'cle') === ['b2b_clients_count', 'avg_ticket', 'shop_cost_pct']);
verifie('objectifs : le résumé par niveau', $r['resume']['bad'] === 1 && $r['resume']['medium'] === 1 && $r['resume']['no_target'] === 1 && $r['resume']['good'] === 0);
$GLOBALS['jeton'] = null;
$r = lit('objectifs', ['mois' => '2026-11']);
verifie('objectifs sans le compte du magasin : refus, à connecter', !($r['ok'] ?? false) && !empty($r['refus']) && http_response_code() === 403, json_encode([http_response_code(), $r]));
$GLOBALS['rep']['GET /shops/3/statistics/daily-summary?date=2026-12-01'] = [200, ['success' => true, 'data' => resume(2000, -10, 0)]];
$r = lit('jour', ['date' => '2026-12-01']);
verifie('rapports de ventes sans le compte du magasin : lus', ($r['ok'] ?? false) && $r['corrections'] !== null);
$GLOBALS['jeton'] = 'j';

echo "Le réseau et l’efficacité des ventes (lot 4 de la reprise, confort 13 et 14)\n";
// La forme de `/panel/shops/{s}/insights` (TFB-Panel views/analysis/insight.twig) : le classement nomme les autres magasins.
$ins = ['period' => '2026-11', 'shop_count' => 8, 'metrics' => [
    'material_cost_pct' => ['label' => 'Material cost', 'unit' => 'pct', 'your_value' => 39.2, 'network_avg' => 36.4, 'leader_value' => 31.4, 'your_rank' => 7, 'total_count' => 8, 'delta' => 2.8, 'delta_pct' => 7.7,
        'ranking' => [['label' => 'Magasin Fictif Nord', 'value' => 31.4, 'is_current' => false], ['label' => 'Gosselies', 'value' => 39.2, 'is_current' => true]]],
    'revenue' => ['label' => 'Revenue', 'unit' => 'currency', 'your_value' => 68043.1, 'network_avg' => 69233.85, 'leader_value' => 81651.72, 'your_rank' => 5, 'total_count' => 8, 'delta' => -1190.75, 'delta_pct' => -1.7,
        'ranking' => [['label' => 'Magasin Fictif Sud', 'value' => 81651.72, 'is_current' => false]]],
    'avg_ticket' => ['label' => 'Average ticket', 'unit' => 'currency', 'your_value' => 13.1, 'network_avg' => 12.85, 'leader_value' => 15, 'your_rank' => 3, 'total_count' => 8, 'delta' => 0.25, 'delta_pct' => 1.9, 'ranking' => []],
    'shop_cost_pct' => ['label' => 'Shop cost', 'unit' => 'pct', 'your_value' => 14.2, 'network_avg' => 14.78, 'leader_value' => 12.9, 'your_rank' => 3, 'total_count' => 8, 'delta' => -0.58, 'delta_pct' => -3.9, 'ranking' => []]]];
// Vu sur les vraies données (magasin 3, novembre 2026) : les articles par ticket, libellé en polonais, 4,46 contre 4,35 ;
// et deux écarts que l'écran arrondit à zéro (« Clients pro − 0 », « Pertes + 0,0 pt » : audit du 04/12/2026, 5, 6, 13).
$ins['metrics']['avg_products_per_transaction'] = ['label' => 'Śr. produktów na paragon', 'unit' => 'count', 'your_value' => 4.46, 'network_avg' => 4.35, 'leader_value' => 4.46, 'your_rank' => 1, 'total_count' => 4, 'delta' => 0.11, 'delta_pct' => 2.6];
$ins['metrics']['b2b_clients_count'] = ['label' => 'B2B clients', 'unit' => 'count', 'your_value' => 12, 'network_avg' => 12.25, 'leader_value' => 18, 'your_rank' => 5, 'total_count' => 8, 'delta' => -0.25, 'delta_pct' => -2.0];
$ins['metrics']['waste_pct'] = ['label' => 'Waste', 'unit' => 'pct', 'your_value' => 2.4, 'network_avg' => 2.37, 'leader_value' => 1.2, 'your_rank' => 3, 'total_count' => 8, 'delta' => 0.03, 'delta_pct' => 1.3];
$ins['metrics']['employee_cost_pct'] = ['label' => 'Employee cost', 'unit' => 'pct', 'your_value' => 18.66, 'network_avg' => 18.6, 'leader_value' => 16.8, 'your_rank' => 6, 'total_count' => 8, 'delta' => 0.06, 'delta_pct' => 0.3];
$GLOBALS['rep']['GET /panel/shops/3/insights?year=2026&month=11'] = [200, ['success' => true, 'data' => $ins]];
$r = lit('reseau', ['mois' => '2026-11']);
verifie('réseau : l’année et le mois demandés', $GLOBALS['lus'] === ['/panel/shops/3/insights?year=2026&month=11'], json_encode($GLOBALS['lus']));
verifie('réseau : les mesures dans l’ordre, en français', ($r['ok'] ?? false) && array_column($r['mesures'], 'cle') === ['revenue', 'avg_ticket', 'avg_products_per_transaction', 'b2b_clients_count', 'material_cost_pct', 'employee_cost_pct', 'shop_cost_pct', 'waste_pct']
    && $r['mesures'][0]['nom'] === 'Chiffre d’affaires' && $r['magasins'] === 8, json_encode($r));
$j = json_encode($r, JSON_UNESCAPED_UNICODE);
verifie('réseau : ni le classement ni le nom d’un autre magasin', !str_contains($j, 'Fictif') && !str_contains($j, 'ranking') && !str_contains($j, 'is_current'));
$x = array_column($r['mesures'], null, 'cle');
verifie('réseau : un coût au-dessus de la moyenne est moins bien', $x['material_cost_pct']['bas'] && $x['material_cost_pct']['moinsBien'] && !$x['shop_cost_pct']['moinsBien']);
verifie('réseau : un chiffre sous la moyenne est moins bien', $x['revenue']['moinsBien'] && !$x['avg_ticket']['moinsBien'] && $x['revenue']['unite'] === 'amount');
verifie('réseau : le rang et l’écart', $x['revenue']['rang'] === 5 && $x['revenue']['sur'] === 8 && $x['revenue']['ecart'] === -1190.75 && $x['revenue']['ecartPct'] === -1.7 && $x['revenue']['leader'] === 81651.72);
$a = $x['avg_products_per_transaction'];
verifie('réseau : les articles par ticket en français, à une décimale (pas le libellé polonais de TF Buddy)', $a['nom'] === 'Articles par ticket' && $a['dec'] === 1 && $a['moi'] === 4.46
    && $a['ecart'] === 0.11 && $a['ecartNul'] === false && $a['moinsBien'] === false && !str_contains($j, 'produktów'), json_encode($a, JSON_UNESCAPED_UNICODE));
verifie('réseau : les autres nombres, sans décimale', $x['b2b_clients_count']['dec'] === 0 && $x['revenue']['dec'] === 0);
verifie('réseau : un écart que l’écran arrondit à zéro n’est pas « moins bien » (− 0,25 client, + 0,03 pt de pertes)', $x['b2b_clients_count']['ecartNul'] && !$x['b2b_clients_count']['moinsBien']
    && $x['waste_pct']['ecartNul'] && !$x['waste_pct']['moinsBien'], json_encode([$x['b2b_clients_count'], $x['waste_pct']]));
verifie('réseau : + 0,06 pt s’écrit « + 0,1 pt » : un écart, moins bien pour un coût', !$x['employee_cost_pct']['ecartNul'] && $x['employee_cost_pct']['moinsBien']);
verifie('réseau : l’arrondi de l’écran par unité', rptEcartNul(0.004, 'amount') && !rptEcartNul(0.005, 'amount') && rptEcartNul(0.049, 'pct') && !rptEcartNul(0.05, 'pct')
    && rptEcartNul(0.49, 'count') && !rptEcartNul(0.5, 'count') && rptEcartNul(0.04, 'count', 1) && !rptEcartNul(0.05, 'count', 1));
$GLOBALS['rep']['GET /panel/shops/3/insights?year=2026&month=10'] = [422, ['success' => false, 'error' => 'INSUFFICIENT_DATA']];
$r = lit('reseau', ['mois' => '2026-10']);
verifie('réseau : 422 → pas assez de données, sans erreur', ($r['ok'] ?? false) && $r['insuffisant'] === true && $r['mesures'] === [] && http_response_code() === 200, json_encode($r));
// Le graphique d'une colonne d'Efficacité (Sam, 05/12/2026, « B, ok, a, oui ») : la moyenne du réseau mois par mois.
$r = lit('reseau/mois', ['du' => '2026-10', 'au' => '2026-11']);
// (tfaParallele : le compte du magasin d'abord, puis le cockpit pour un mois resté sans réponse, ici le 422.)
verifie('réseau par mois : un insights par mois, lus de front', array_slice($GLOBALS['lus'], 0, 2) === ['/panel/shops/3/insights?year=2026&month=10', '/panel/shops/3/insights?year=2026&month=11']
    && array_unique($GLOBALS['lus']) === array_slice($GLOBALS['lus'], 0, 2), json_encode($GLOBALS['lus']));
verifie('réseau par mois : la moyenne seule, le nombre de magasins ; 422 → un trou (null)', ($r['ok'] ?? false) && $r['mois']['2026-10'] === null
    && $r['mois']['2026-11']['magasins'] === 8 && $r['mois']['2026-11']['moyennes']['revenue'] === 69233.85 && $r['mois']['2026-11']['moyennes']['avg_ticket'] === 12.85, json_encode($r));
$j = json_encode($r, JSON_UNESCAPED_UNICODE);
verifie('réseau par mois : ni la valeur du magasin, ni le meilleur, ni le classement, ni un nom', !str_contains($j, 'Fictif') && !str_contains($j, 'ranking') && !str_contains($j, '68043') && !str_contains($j, '81651') && !str_contains($j, 'your_'));
$r = lit('reseau/mois', ['du' => '2025-11', 'au' => '2026-11']);
verifie('réseau par mois : treize mois → 400, rien lu', http_response_code() === 400 && $GLOBALS['lus'] === []);
$r = lit('reseau/mois', ['du' => '2026-11', 'au' => '2026-10']);
verifie('réseau par mois : du après au → 400', http_response_code() === 400 && $GLOBALS['lus'] === []);
$r = lit('reseau/mois', ['du' => '2026-11', 'au' => $moisProchain]);
verifie('réseau par mois : un mois à venir → 400', http_response_code() === 400 && $GLOBALS['lus'] === []);
verifie('réseau par mois : rien gardé au cockpit', $GLOBALS['ecrits'] === []);
$r = lit('reseau', ['mois' => $moisProchain]);
verifie('réseau : mois à venir → 400, rien lu', http_response_code() === 400 && $GLOBALS['lus'] === []);
$GLOBALS['jeton'] = null;
$r = lit('reseau', ['mois' => '2026-11']);
verifie('réseau sans le compte du magasin (le cockpit refusé) : à connecter', !($r['ok'] ?? false) && !empty($r['refus']) && http_response_code() === 403);
$GLOBALS['jeton'] = 'j';

/** Un mois de `monthly-summary` à la forme du panel (revenue_dashboard.twig), montants FICTIFS ; sa TVA « TTC × taux », comme TF Buddy (B9). */
function mv(string $p, float $ca, ?float $net = 0.0, float $b2b = 0.0): array
{
    return ['period' => $p, 'total_sales' => $ca, 'total_tax' => round($ca * 0.06, 2), 'net_income' => $net, 'profit_margin' => $net === null ? null : round($net / ($ca / 1.06) * 100, 1),
        'transactions_count' => (int) round($ca / 12.5), 'avg_transactions_count' => 130.0, 'avg_ticket_value' => 12.5, 'avg_products_per_transaction' => 2.1,
        'material_cost' => $net === null ? null : $ca * 0.35, 'material_cost_share' => $net === null ? null : 37.1, 'employee_cost' => $ca * 0.18, 'employee_cost_share' => 18.0,
        'shop_cost' => $ca * 0.14, 'shop_cost_share' => 14.0, 'waste_cost' => $ca * 0.03, 'waste_cost_share' => 3.0,
        'b2b_total_sales' => $b2b, 'b2b_transactions_count' => 40, 'b2b_unique_clients_count' => 11, 'webshop_pickup_count' => 50, 'webshop_pickup_sales' => 700.0, 'webshop_delivery_count' => 10, 'webshop_delivery_sales' => 300.0];
}
$GLOBALS['rep']['GET /shops/3/statistics/monthly-summary?date_from=2026-01&date_to=2026-05'] = [200, ['success' => true, 'data' => [
    mv('2026-01', 50000, 5000, 4000), mv('2026-02', 40000, null), mv('2026-03', 55000, 6000), mv('2026-05', 60000, 6600)]]];
$GLOBALS['rep']['GET /shops/3/statistics/monthly-summary?date_from=2025-01&date_to=2025-05'] = [200, ['success' => true, 'data' => [mv('2025-01', 45000), mv('2025-03', 55000), mv('2025-04', 52000)]]];
// Les commandes du webshop (05/12/2026) : celles que TF Buddy marque `is_webshop`, en retrait ou livrées, sans les annulées ;
// les commandes du comptoir ne comptent pas, ni les tickets « paiement webshop » du résumé mensuel.
$cmd = static fn (bool $web, float $v, string $mode = 'collect', string $st = 'picked_up') => ['id' => random_int(1, 99999), 'is_webshop' => $web, 'fulfilment_mode' => $mode, 'total_value' => (string) $v, 'order_status' => $st, 'client' => ['name' => 'Client Fictif']];
$GLOBALS['rep']['GET /shops/3/client-orders?date_from=2026-01-01&date_to=2026-01-31'] = [200, ['success' => true, 'data' => [
    $cmd(true, 20.5), $cmd(true, 14.5), $cmd(true, 30, 'delivery'), $cmd(false, 300), $cmd(true, 99, 'collect', 'cancelled')]]];
$r = lit('efficacite', ['du' => '2026-01', 'au' => '2026-05']);
verifie('efficacité : la période et N-1, de front', ($r['ok'] ?? false) && array_slice($GLOBALS['lus'], 0, 2) === ['/shops/3/statistics/monthly-summary?date_from=2026-01&date_to=2026-05', '/shops/3/statistics/monthly-summary?date_from=2025-01&date_to=2025-05'], json_encode($GLOBALS['lus']));
// Février sans coût matière chez TF Buddy : le cockpit lit ses ventes par produit (05/12/2026), ici sans réponse.
verifie('efficacité : la matière manquante de février lue par produit, elle seule', array_values(array_unique(array_slice(sansWeb($GLOBALS['lus']), 2))) === ['/shops/3/statistics/sales/product-category-groups?date_from=2026-02-01&date_to=2026-02-28'], json_encode($GLOBALS['lus']));
$M = array_column($r['mois'], null, 'mois');
verifie('efficacité : chaque mois de la période, un mois sans ventes compris', array_keys($M) === ['2026-01', '2026-02', '2026-03', '2026-04', '2026-05'] && !empty($M['2026-04']['vide']) && $M['2026-04']['n1'] === 52000.0, json_encode($r['mois']));
verifie('efficacité : N-1 et Δ', $M['2026-01']['n1'] === 45000.0 && $M['2026-01']['n1Pct'] === 11.1 && $M['2026-03']['n1Pct'] === 0.0 && $M['2026-02']['n1'] === null && $M['2026-02']['n1Pct'] === null);
verifie('efficacité : Δ sur le mois d’avant (pas après un mois vide)', $M['2026-02']['mmPct'] === -20.0 && $M['2026-01']['mmPct'] === null && $M['2026-05']['mmPct'] === null);
verifie('efficacité : détail et B2B, webshop', $M['2026-01']['b2b'] === 4000.0 && $M['2026-01']['detail'] === 46000.0 && $M['2026-01']['webRetrait'] === ['n' => 2, 'ca' => 35.0] && $M['2026-01']['webLivraison'] === ['n' => 1, 'ca' => 30.0], json_encode([$M['2026-01']['webRetrait'] ?? null, $M['2026-01']['webLivraison'] ?? null]));
verifie('efficacité : le webshop, un mois par lecture, les mois vendus seulement (pas avril sans vente)', array_values(array_unique(array_filter($GLOBALS['lus'], static fn ($p) => str_contains($p, '/client-orders'))))
    === ['/shops/3/client-orders?date_from=2026-01-01&date_to=2026-01-31', '/shops/3/client-orders?date_from=2026-02-01&date_to=2026-02-28', '/shops/3/client-orders?date_from=2026-03-01&date_to=2026-03-31', '/shops/3/client-orders?date_from=2026-05-01&date_to=2026-05-31']);
verifie('efficacité : un mois de commandes pas lu → null (« pas lu »), et pas de total du webshop', $M['2026-02']['webRetrait'] === null && $r['total']['webRetrait'] === null && $r['total']['webCa'] === null);
$jw = json_encode($r, JSON_UNESCAPED_UNICODE);
verifie('efficacité : ni nom de client ni commande ne sortent', !str_contains($jw, 'Client Fictif') && !str_contains($jw, 'is_webshop'));
verifie('efficacité : rptWebshopDe, sans réponse → null ; vide → zéro', rptWebshopDe(null) === null && rptWebshopDe([]) === ['retrait' => ['n' => 0, 'ca' => 0.0], 'livraison' => ['n' => 0, 'ca' => 0.0]]);
verifie('efficacité : coût matière inconnu → ni matière ni résultat', $M['2026-02']['matiere'] === null && $M['2026-02']['net'] === null && $M['2026-01']['matiere'] === 37.1 && $M['2026-01']['pertes'] === 3.0);
verifie('efficacité : le total, N-1 sur les mois comparables', $r['total']['ca'] === 205000.0 && $r['total']['n1Pct'] === 5.0 && $r['total']['n1Mois'] === 2 && $r['total']['net'] === null && $r['total']['pertes'] === 3.0, json_encode($r['total']));
$V = $r['valorisation'];
// Les mois complets au résultat connu : janvier, mars, mai (février laissé de côté) : 165 000 € TTC. La TVA « TTC × taux »
// du résumé (9 900 €) est ramenée à 165 000 × 6 ÷ 106 = 9 339,62 € (B9, 05/12/2026) : 155 660,38 € hors TVA, 622 641,51 €
// par an ; marge 17 600 ÷ 155 660,38 = 11,3 % ; valeur = 17 600 × 4 × 4,5 = 316 800 € (avant : 660 000 € TTC × 17 600 ÷
// (165 000 − 9 900) × 4,5 = 337 006 €, gonflée de 6 %).
$htV = 50000 - round(50000 * 0.06 * 50000 / 53000, 2) + 55000 - round(55000 * 0.06 * 55000 / 58300, 2) + 60000 - round(60000 * 0.06 * 60000 / 63600, 2);
verifie('efficacité : la TVA du résumé ramenée à « TTC × taux ÷ (100 + taux) »', $M['2026-01']['tva'] === round(50000 * 6 / 106, 2), (string) $M['2026-01']['tva']);
verifie('efficacité : la valorisation (× 4,5 ; à 15 %), CA annuel et marge hors TVA (B9)', $V['ok'] && $V['mois'] === 3 && $V['base'] === 'ht' && abs($V['caAnnuel'] - 165000 / 1.06 * 4) < 0.05
    && $V['marge'] === 11.3 && $V['valeur'] === round(17600 * 4 * 4.5, 0) && $V['cible'] === round($htV * 4 * 0.15 * 4.5, 0), json_encode($V));
$GLOBALS['rep']['GET /shops/3/statistics/monthly-summary?date_from=2026-01&date_to=2026-02'] = [200, ['success' => true, 'data' => [mv('2026-01', 50000, 5000), mv('2026-02', 40000, 3000)]]];
$r = lit('efficacite', ['du' => '2026-01', 'au' => '2026-02']);
verifie('efficacité : moins de trois mois → pas de valorisation ; N-1 illisible → sans', ($r['ok'] ?? false) && !$r['valorisation']['ok'] && $r['valorisation']['mois'] === 2 && $r['n1Lu'] === false && $r['mois'][0]['n1'] === null);
// Les pertes : le résumé mensuel ne les donne pas toujours (vraies données : « — » chaque mois, « pertes 0,0 % » au total ;
// audit du 04/12/2026, 12).
$sansPertes = static fn (array $m): array => ['waste_cost' => null, 'waste_cost_share' => null] + $m;
$GLOBALS['rep']['GET /shops/3/statistics/monthly-summary?date_from=2026-06&date_to=2026-08'] = [200, ['success' => true, 'data' => [
    $sansPertes(mv('2026-06', 50000, 5000)), $sansPertes(mv('2026-07', 40000, 3000)), mv('2026-08', 60000, 6000)]]];
unset($GLOBALS['rep']['GET /shops/3/statistics/monthly-summary?date_from=2025-06&date_to=2025-08']);
$GLOBALS['rep']['GET /shops/3/statistics/monthly-summary?date_from=2026-06&date_to=2026-07'] = [200, ['success' => true, 'data' => [$sansPertes(mv('2026-06', 50000, 5000)), $sansPertes(mv('2026-07', 40000, 3000))]]];
$r = lit('efficacite', ['du' => '2026-06', 'au' => '2026-07']);
verifie('efficacité : aucun mois avec ses pertes → le total « — »', ($r['ok'] ?? false) && $r['total']['pertes'] === null && $r['mois'][0]['pertes'] === null, json_encode($r['total']));
$r = lit('efficacite', ['du' => '2026-06', 'au' => '2026-08']);
verifie('efficacité : les pertes sur les seuls mois qui les donnent (août : 3 %)', ($r['ok'] ?? false) && $r['total']['pertes'] === 3.0, json_encode($r['total']));
$r = lit('efficacite', ['du' => '2026-05', 'au' => '2026-01']);
verifie('efficacité : du après au → 400, rien lu', http_response_code() === 400 && $GLOBALS['lus'] === []);
$r = lit('efficacite', ['du' => '2024-01', 'au' => '2026-01']);
verifie('efficacité : plus de 24 mois → 400', http_response_code() === 400 && $GLOBALS['lus'] === []);
$r = lit('efficacite', ['du' => '2026-01', 'au' => $moisProchain]);
verifie('efficacité : un mois à venir → 400', http_response_code() === 400 && $GLOBALS['lus'] === []);
$r = lit('efficacite', []);
verifie('efficacité : par défaut, cette année jusqu’à ce mois', ($GLOBALS['lus'][0] ?? '') === '/shops/3/statistics/monthly-summary?date_from=' . substr(rptAujourdhui(), 0, 4) . '-01&date_to=' . substr(rptAujourdhui(), 0, 7), json_encode($GLOBALS['lus']));
$_GET = ['shop' => '3', 'du' => '2026-03', 'au' => '2026-03']; $GLOBALS['lus'] = [];
$GLOBALS['rep']['GET /shops/3/statistics/monthly-summary?date_from=2026-03&date_to=2026-03'] = [200, ['success' => true, 'data' => [['month' => '2026-03'] + mv('2026-03', 55000, 6000)]]];
$r = rptRoute('GET', '/dashboard/rapports/efficacite');
verifie('efficacité : la période sous « month » (forme du banc) aussi', ($r['ok'] ?? false) && $r['mois'][0]['ca'] === 55000.0);

echo "Le CA au rapport de caisse (Z), comme Les chiffres › Mois (décisions de l'audit complet, 08)\n";
/** Un mois FICTIF avec ses corrections : `total_sales` après corrections, le Z dans `correction_financials`. */
function mvZ(string $p, float $apres, ?float $z, float $net): array
{
    $m = mv($p, $apres, $net);
    if ($z !== null) { $m['correction_financials'] = ['gross' => ['sales_before_corrections' => $z, 'sales_after_corrections' => $apres], 'tax' => [], 'net' => []]; }
    return $m;
}
$GLOBALS['rep']['GET /shops/3/statistics/monthly-summary?date_from=2026-09&date_to=2026-11'] = [200, ['success' => true, 'data' => [
    mvZ('2026-09', 40000, 40300, 4000), mvZ('2026-10', 40000, null, 4200), mvZ('2026-11', 68043.10, 68342.50, 7000)]]];
$GLOBALS['rep']['GET /shops/3/statistics/monthly-summary?date_from=2025-09&date_to=2025-11'] = [200, ['success' => true, 'data' => [
    mvZ('2025-09', 38000, 0.0, 3000), mvZ('2025-10', 39000, null, 3000), mvZ('2025-11', 60000, 61000, 6000)]]];
$r = lit('efficacite', ['du' => '2026-09', 'au' => '2026-11']);
$M = array_column($r['mois'] ?? [], null, 'mois');
verifie('Z : le CA du mois est le Z ; sans le champ, le CA après corrections', ($r['ok'] ?? false) && $M['2026-11']['ca'] === 68342.5 && $M['2026-09']['ca'] === 40300.0 && $M['2026-10']['ca'] === 40000.0, json_encode(array_column($r['mois'] ?? [], 'ca')));
verifie('Z : l’an dernier aussi au Z ; un Z à zéro → le CA après corrections', $M['2026-11']['n1'] === 61000.0 && $M['2026-09']['n1'] === 38000.0);
verifie('Z : les écarts sur le Z (an dernier, mois d’avant)', $M['2026-11']['n1Pct'] === round((68342.5 - 61000) / 61000 * 100, 1) && $M['2026-11']['mmPct'] === round((68342.5 - 40000) / 40000 * 100, 1), json_encode([$M['2026-11']['n1Pct'], $M['2026-11']['mmPct']]));
verifie('Z : la correction ôtée au Z, les frais en euros, les tickets de N-1 (l’Année, 17/12/2026)', $M['2026-11']['corrections'] === round(68043.10 - 68342.5, 2) && $M['2026-10']['corrections'] === 0.0
    && $M['2026-11']['fraisMontant'] === round(68043.10 * 0.14, 2) && $M['2026-11']['n1Tickets'] === 4800 && $M['2026-09']['n1Tickets'] === 3040, json_encode([$M['2026-11']['corrections'] ?? null, $M['2026-11']['fraisMontant'] ?? null, $M['2026-11']['n1Tickets'] ?? null, $M['2026-09']['n1Tickets'] ?? null]));
verifie('Z : le détail = Z − B2B', $M['2026-11']['detail'] === round(68342.5 - $M['2026-11']['b2b'], 2));
$tva = round(round(68043.10 * 0.06, 2) * 68342.5 / (68043.10 + round(68043.10 * 0.06, 2)), 2);
verifie('Z : la TVA de TF Buddy ramenée au vrai taux, puis au Z (prorata)', $M['2026-11']['tva'] === $tva && $M['2026-10']['tva'] === round(round(40000 * 0.06, 2) * 40000 / 42400, 2), json_encode([$M['2026-11']['tva'], $tva]));
verifie('Z : le panier du mois = Z ÷ tickets (pas avg_ticket_value)', $M['2026-11']['panier'] === round(68342.5 / 5443, 2) && $M['2026-11']['tickets'] === 5443, json_encode([$M['2026-11']['panier'], $M['2026-11']['tickets']]));
verifie('Z : les tickets et le résultat restent ceux de TF Buddy', $M['2026-11']['net'] === 7000.0 && $M['2026-10']['tickets'] === 3200);
verifie('Z : le total sur le Z', $r['total']['ca'] === 148642.5 && $r['total']['panier'] === round(148642.5 / (3200 + 3200 + 5443), 2)
    && $r['total']['n1Pct'] === round((148642.5 - (38000 + 39000 + 61000)) / (38000 + 39000 + 61000) * 100, 1), json_encode($r['total']));
$V = $r['valorisation'];
$htZ = 40300 - $M['2026-09']['tva'] + 40000 - $M['2026-10']['tva'] + 68342.5 - $tva;
verifie('Z : la valorisation, CA annuel hors TVA sur le Z', $V['ok'] && abs($V['caAnnuel'] - $htZ / 3 * 12) < 0.05, json_encode($V));
$GLOBALS['rep']['GET /shops/3/statistics/monthly-summary?date_from=2026-09&date_to=2026-11'] = [200, ['success' => true, 'data' => [
    mvZ('2026-09', 40000, null, 4000), mvZ('2026-10', 40000, null, 4200), mvZ('2026-11', 68043.10, null, 7000)]]];
$sansZ = lit('efficacite', ['du' => '2026-09', 'au' => '2026-11']);
verifie('Z : la valeur estimée du magasin ne bouge pas (le CA s’y simplifie)', $sansZ['total']['ca'] === 148043.1 && $sansZ['valorisation']['valeur'] === $V['valeur'] && $sansZ['valorisation']['caAnnuel'] < $V['caAnnuel'],
    json_encode([$sansZ['valorisation'], $V]));
verifie('Z : sans le champ, le panier reste CA ÷ tickets', $sansZ['mois'][2]['panier'] === round(68043.10 / 5443, 2));

echo "Les données manquantes de l’Efficacité (05/12/2026, Sam : « fix all the missing datas »)\n";
/** Un mois de `monthly-summary` comme Halle en 2026 (vraies données lues le 05/12/2026, montants FICTIFS) : ni matière, ni pertes, ni résultat. */
function mvHalle(string $p, float $ca, float $emp, float $frais): array
{
    $m = mv($p, $ca, null);
    unset($m['waste_cost'], $m['waste_cost_share']);
    return ['employee_cost' => $emp, 'employee_cost_share' => round($emp / $ca * 100, 2), 'shop_cost' => $frais, 'shop_cost_share' => round($frais / $ca * 100, 2),
        'webshop_delivery_count' => 0, 'webshop_delivery_sales' => 0, 'webshop_pickup_count' => 16, 'webshop_pickup_sales' => 198.14] + $m;
}
$vide = ['period' => '2026-01', 'total_sales' => 0, 'total_tax' => 0, 'transactions_count' => 0, 'material_cost' => '0.00000000000000000', 'shop_cost' => 20000, 'employee_cost' => 0,
    'net_income' => -20000, 'profit_margin' => null, 'webshop_pickup_count' => 0, 'webshop_pickup_sales' => 0, 'webshop_delivery_count' => 0, 'webshop_delivery_sales' => 0];
$GLOBALS['rep']['GET /shops/3/statistics/monthly-summary?date_from=2026-01&date_to=2026-04'] = [200, ['success' => true, 'data' => [
    $vide, mvHalle('2026-02', 10600, 1000, 3000), mvHalle('2026-03', 21200, 2500, 4000), mv('2026-04', 50000, 5000)]]];
$GLOBALS['rep']['GET /shops/3/statistics/monthly-summary?date_from=2025-01&date_to=2025-04'] = [200, ['success' => true, 'data' => array_map(
    static fn ($m) => ['period' => $m, 'total_sales' => 0, 'total_tax' => 0, 'transactions_count' => 0, 'net_income' => 0], ['2025-01', '2025-02', '2025-03', '2025-04'])]];
// Février : 10 000 € HT, dont 9 000 € au coût connu (3 150 € de coût : 35 %) ; un produit sans coût (1 000 € HT).
$ligne = static fn (float $net, $cout, int $inconnu = 0, string $statut = 'OK') => ['product_name' => 'Produit fictif', 'sales_net' => (string) $net, 'sales_value' => (string) round($net * 1.06, 2),
    'total_cost' => $cout === null ? null : (string) $cout, 'cost_unknown' => $inconnu, 'margin_status' => $statut];
$GLOBALS['rep']['GET /shops/3/statistics/sales/product-category-groups?date_from=2026-02-01&date_to=2026-02-28'] = [200, ['success' => true, 'data' => [
    $ligne(6000, 2100), $ligne(3000, 1050), $ligne(1000, '0', 1, 'COST_INCOMPLETE')]]];
// Mars : 20 000 € HT, dont 15 000 € au coût connu (75 %).
$GLOBALS['rep']['GET /shops/3/statistics/sales/product-category-groups?date_from=2026-03-01&date_to=2026-03-31'] = [200, ['success' => true, 'data' => [
    $ligne(15000, 4800), $ligne(4000, null), $ligne(1000, '120', 0, 'COST_INCOMPLETE')]]];
// Les pertes : la fiche du magasin jointe par TF Buddy (leurres), qui ne doit pas sortir.
$fiche = ['id' => 3, 'email_password' => 'LEURRE-BOITE', 'bank_iban' => 'BE00LEURRE'];
$GLOBALS['rep']['GET /shops/3/products/waste?date_from=2026-02-01&date_to=2026-02-28'] = [200, ['success' => true, 'data' => ['shop' => $fiche,
    'period_summary' => ['net_turnover' => 10000.0, 'total_recipe_waste_gross' => 212.0, 'total_ca_waste_net' => 640.0, 'total_waste_qty' => 120], 'products' => [], 'grouped_products' => []]]];
$GLOBALS['rep']['GET /shops/3/products/waste?date_from=2026-03-01&date_to=2026-03-31'] = [200, ['success' => true, 'data' => ['shop' => $fiche,
    'period_summary' => ['net_turnover' => 20000.0, 'total_recipe_waste_gross' => '0.00', 'total_waste_qty' => 0], 'products' => [], 'grouped_products' => []]]];
foreach (['2026-02-01&date_to=2026-02-28', '2026-03-01&date_to=2026-03-31', '2026-04-01&date_to=2026-04-30'] as $q) {
    $GLOBALS['rep']['GET /shops/3/client-orders?date_from=' . $q] = [200, ['success' => true, 'data' => [$cmd(true, 10), $cmd(true, 12, 'delivery'), $cmd(false, 50)]]];
}
$GLOBALS['ecrits'] = [];
$r = lit('efficacite', ['du' => '2026-01', 'au' => '2026-04']);
$M = array_column($r['mois'], null, 'mois');
$lus = array_values(array_unique($GLOBALS['lus']));
verifie('manquantes : matière et pertes lues pour février et mars seulement (pas janvier sans vente, pas avril complet)', ($r['ok'] ?? false)
    && array_slice(sansWeb($lus), 2) === ['/shops/3/statistics/sales/product-category-groups?date_from=2026-02-01&date_to=2026-02-28', '/shops/3/products/waste?date_from=2026-02-01&date_to=2026-02-28',
        '/shops/3/statistics/sales/product-category-groups?date_from=2026-03-01&date_to=2026-03-31', '/shops/3/products/waste?date_from=2026-03-01&date_to=2026-03-31'], json_encode($lus));
verifie('manquantes : un mois sans vente est « pas de ventes », pas « −20 000 € »', !empty($M['2026-01']['vide']) && !isset($M['2026-01']['net']), json_encode($M['2026-01']));
verifie('manquantes : la matière sur les lignes au coût connu (35 %), 10 % du CA sans coût', $M['2026-02']['matiere'] === 35.0 && $M['2026-02']['matiereSans'] === 10.0
    && $M['2026-02']['matiereSource'] === 'cockpit', json_encode($M['2026-02']));
verifie('manquantes : mars, 32 % sur les 75 % du CA au coût connu', $M['2026-03']['matiere'] === 32.0 && $M['2026-03']['matiereSans'] === 25.0, json_encode($M['2026-03']));
verifie('manquantes : les pertes au coût de recette jeté, en part du CA TTC (212 € : 2 %)', $M['2026-02']['pertesMontant'] === 212.0 && $M['2026-02']['pertes'] === 2.0 && !$M['2026-02']['pertesRien']);
verifie('manquantes : rien de déclaré à la poubelle → 0 €, « rien déclaré »', $M['2026-03']['pertesMontant'] === 0.0 && $M['2026-03']['pertesRien']);
verifie('manquantes : pas de résultat estimé par le cockpit (Sam) : null tant que TF Buddy ne le donne pas', $M['2026-02']['net'] === null && $M['2026-02']['marge'] === null
    && $M['2026-03']['net'] === null && !array_key_exists('netSource', $M['2026-02']) && !array_key_exists('netRaison', $M['2026-02']));
verifie('manquantes : un mois complet chez TF Buddy reste le sien', $M['2026-04']['matiere'] === 37.1 && $M['2026-04']['matiereSource'] === 'tfb' && $M['2026-04']['net'] === 5000.0);
verifie('manquantes : l’an dernier sans aucune vente → n1Ventes faux', $r['n1Lu'] === true && $r['n1Ventes'] === false);
verifie('manquantes : le total : matière, personnel, webshop, pertes ; le résultat « — »', $r['total']['net'] === null && $r['total']['matiere'] !== null && $r['total']['personnel'] !== null
    && $r['total']['webRetrait'] === 3 && $r['total']['webLivraison'] === 3 && $r['total']['webCa'] === 66.0 && $r['total']['pertesMontant'] === 1712.0, json_encode($r['total']));
$j = json_encode($r);
verifie('manquantes : rien de la fiche du magasin ne sort', !str_contains($j, 'LEURRE') && !str_contains($j, 'email_password') && !str_contains($j, 'iban'));
verifie('manquantes : rien n’est gardé au cockpit (Sam)', $GLOBALS['ecrits'] === [] && !str_contains((string) file_get_contents(__DIR__ . '/../src/rapports_tfb.php'), "settingEcrire('rptEff"), json_encode($GLOBALS['ecrits']));
$r2 = lit('efficacite', ['du' => '2026-01', 'au' => '2026-04']);
verifie('manquantes : relu à chaque ouverture', count(array_unique(sansWeb($GLOBALS['lus']))) === 6 && count(array_unique($GLOBALS['lus'])) === 9, json_encode($GLOBALS['lus']));
// Les pertes ne se lisent que dans `period_summary` : sans lui, des produits ne suffisent pas.
verifie('manquantes : les pertes sans period_summary → pas lues', rptPertesDe(['shop' => $fiche, 'products' => [['recipe_waste_gross' => 5.0]]]) === null
    && rptPertesDe(['period_summary' => ['total_recipe_waste_gross' => 12.345]]) === ['brut' => 12.35] && rptPertesDe(null) === null);
unset($GLOBALS['rep']['GET /shops/3/products/waste?date_from=2026-02-01&date_to=2026-02-28'], $GLOBALS['rep']['GET /shops/3/statistics/sales/product-category-groups?date_from=2026-02-01&date_to=2026-02-28']);
$GLOBALS['rep']['GET /shops/3/statistics/monthly-summary?date_from=2026-02&date_to=2026-02'] = [200, ['success' => true, 'data' => [mvHalle('2026-02', 10600, 1000, 3000)]]];
$r2 = lit('efficacite', ['du' => '2026-02', 'au' => '2026-02']);
verifie('manquantes : TF Buddy muet → matière et pertes « — »', $r2['mois'][0]['matiere'] === null && $r2['mois'][0]['pertes'] === null && $r2['mois'][0]['matiereSource'] === null, json_encode($r2['mois'][0]));
$GLOBALS['ecrits'] = [];

echo "Les CSV des rapports : le délai (audit du 04/12/2026, bloquant 2)\n";
$mc = '/shops/3/reports/sales/monthly/csv?month_year=2026-11';
$GLOBALS['fic'][$mc] = [200, csvRapport([6 => 1000.0]), 'text/csv']; $GLOBALS['fichiers'] = [];
[$csv, $e] = rptCsvLu($mc);
verifie('CSV du mois : lu avec 120 s (RPT_DELAI_FICHIER), pas 30', $csv !== null && $e === null && RPT_DELAI_FICHIER === 120 && $GLOBALS['fichiers'] === [[$mc, 120]], json_encode($GLOBALS['fichiers']));
$GLOBALS['fic'][$mc] = [0, null, null]; $GLOBALS['fichiers'] = [];
[$csv, $e] = rptCsvLu($mc);
verifie('pas de réponse dans le délai (code 0) : « met trop de temps, réessayez », 504, pas « HTTP 0 »', $csv === null && $e === [504, 'TF Buddy met trop de temps à rendre ce fichier, réessayez.'], json_encode($e));
verifie('…le compte du magasin, puis le cockpit, chacun avec 120 s', $GLOBALS['fichiers'] === [[$mc, 120], [$mc, 120]], json_encode($GLOBALS['fichiers']));
$GLOBALS['fic'][$mc] = [404, '', 'text/plain'];
verifie('introuvable : 404, son code', rptCsvLu($mc)[1] === [404, 'TF Buddy ne rend pas ce fichier (HTTP 404).']);
$GLOBALS['fic'][$mc] = [500, 'x', 'text/html'];
verifie('une panne de TF Buddy : 502, son code', rptCsvLu($mc)[1] === [502, 'TF Buddy ne rend pas ce fichier (HTTP 500).']);
$GLOBALS['fichiers'] = [];
tfaBinaire('/shops/3/reports/sales/daily?date=2026-12-01');
verifie('les autres fichiers (tfaBinaire sans délai) : 30 s, comme avant', $GLOBALS['fichiers'][0][1] === 30);

echo "Le routeur\n";
$_GET = ['shop' => '0'];
verifie('magasin manquant : refusé', !(rptRoute('GET', '/dashboard/rapports/jour')['ok'] ?? false));
http_response_code(200);
verifie('route inconnue : 404', isset(rptRoute('GET', '/dashboard/rapports/annee')['error']) && http_response_code() === 404);
verifie('rien ne s’écrit', isset(rptRoute('POST', '/dashboard/rapports/objectifs')['error']) && http_response_code() === 404);
verifie('hors des rapports : rien', rptRoute('GET', '/dashboard/factures/compte') === null);

// Décision 04 de l'audit du 04/12/2026 (`docs/maquettes/decisions-audit/04-…`) : le jour et le mois choisis gardés dans
// l'adresse (?rj=, ?rm=, dashboard.js). Le vrai rapports.js, joué par node (window, document et le client de
// tfb-magasin.js simulés ; une lecture ne répond jamais, l'écran reste « en lecture ») : le jour ou le mois donné au montage
// est celui lu ; un jour ou un mois à venir est ignoré ; `onChoix` reçoit le choix de l'onglet ouvert, rien pour aujourd'hui.
echo "Le jour et le mois dans l'adresse (décision 04)\n";
$node = trim((string) shell_exec('command -v node 2>/dev/null'));
verifie('node est là', $node !== '');
if ($node !== '') {
    $h = tempnam(sys_get_temp_dir(), 'rpt04') . '.cjs';
    file_put_contents($h, <<<'JS'
const fs = require('fs'), vm = require('vm'), SRC = fs.readFileSync(process.argv[2], 'utf8');
/** Un montage dans un contexte neuf (l'état du module est le sien) : [lectures, choix reçus, l'écouteur « change »]. */
function monte(o) {
  const lus = [], choix = [], ec = {};
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const el = () => ({ className: '', innerHTML: '', addEventListener(t, f) { ec[t] = f; }, contains() { return false; }, querySelector() { return null; }, querySelectorAll() { return []; } });
  const window = { DashTfb: { esc, client: () => ({ entetes: () => Promise.resolve({}), LIEN: '', BOUTON: '', maj() {}, connecter() {},
    attente: t => `<div class="cai-vide card">${esc(t)}</div>`, refus: t => `<p>${esc(t)}</p>`,
    get: (p, prm) => { lus.push([p, Object.assign({}, prm)]); return new Promise(() => {}); } }) } };
  const ctx = { window, document: { createElement: el, activeElement: null, body: el() }, URLSearchParams, setTimeout, clearTimeout, Promise, Date, Intl, console };
  vm.runInNewContext(SRC, ctx);
  window.DashRapports.racine('3', Object.assign({ apiBase: '/api', onChoix: c => choix.push(c) }, o));
  return { lus, choix, ec, dernier: () => choix[choix.length - 1] };
}
const aujourdhui = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Brussels', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
const out = { auj: aujourdhui };
let m = monte({ onglet: 'jour', intention: { date: '2026-11-28' } });
out.jour = { lus: m.lus, choix: m.dernier() };
m.ec.change({ type: 'change', target: { dataset: { champ: 'date' }, value: '2026-11-20' } });
out.change = m.dernier();
m.ec.change({ type: 'change', target: { dataset: { champ: 'date' }, value: aujourdhui } });
out.retour = m.dernier();
m = monte({ onglet: 'jour', intention: { date: '2099-01-01' } });
out.avenir = { lus: m.lus, choix: m.dernier() };
m = monte({ onglet: 'mois', intention: { mois: '2026-10' } });
out.mois = { lus: m.lus, choix: m.dernier() };
m = monte({ onglet: 'mois', intention: { mois: '2099-01' } });
out.moisAvenir = { lus: m.lus, choix: m.dernier() };
m = monte({ onglet: 'periode', intention: { mois: '2026-10' } });
out.periode = m.dernier();
process.stdout.write(JSON.stringify(out));
JS);
    $r = json_decode((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($h) . ' ' . escapeshellarg(__DIR__ . '/../public/dashboard/rapports.js') . ' 2>&1'), true);
    @unlink($h);
    verifie('le harnais a tourné', is_array($r), 'node n’a pas rendu de JSON');
    $r = is_array($r) ? $r : [];
    $lu = fn (array $x) => $x['lus'][0] ?? null;
    verifie('rj=2026-11-28 : le Jour lit le 28/11', $lu($r['jour'] ?? []) === ['/dashboard/rapports/jour', ['date' => '2026-11-28']], json_encode($r['jour'] ?? null));
    verifie('… et le redit à l’adresse (rj, pas de rm)', ($r['jour']['choix'] ?? null) === ['rj' => '2026-11-28', 'rm' => null]);
    verifie('un autre jour choisi : rj suit', ($r['change'] ?? null) === ['rj' => '2026-11-20', 'rm' => null], json_encode($r['change'] ?? null));
    verifie('aujourd’hui choisi : plus de rj', ($r['retour'] ?? null) === ['rj' => null, 'rm' => null], json_encode($r['retour'] ?? null));
    verifie('un jour à venir : ignoré, aujourd’hui lu, rien à l’adresse', $lu($r['avenir'] ?? []) === ['/dashboard/rapports/jour', ['date' => $r['auj'] ?? '']]
        && ($r['avenir']['choix'] ?? null) === ['rj' => null, 'rm' => null], json_encode($r['avenir'] ?? null));
    verifie('rm=2026-10 : le Mois lit octobre et le redit (rm)', $lu($r['mois'] ?? []) === ['/dashboard/rapports/mois', ['mois' => '2026-10']]
        && ($r['mois']['choix'] ?? null) === ['rj' => null, 'rm' => '2026-10'], json_encode($r['mois'] ?? null));
    verifie('un mois à venir : ignoré, le mois en cours lu', $lu($r['moisAvenir'] ?? []) === ['/dashboard/rapports/mois', ['mois' => substr((string) ($r['auj'] ?? ''), 0, 7)]]
        && ($r['moisAvenir']['choix'] ?? null) === ['rj' => null, 'rm' => null], json_encode($r['moisAvenir'] ?? null));
    verifie('Période : ni rj ni rm', ($r['periode'] ?? null) === ['rj' => null, 'rm' => null], json_encode($r['periode'] ?? null));
}

echo "\nVentes et marge composé (05/12/2026, Sam : « refaire l'ux et fix les datas »)\n";
// Des lignes FICTIVES à la forme de product-category-groups (nombres en chaînes, coût à 17 décimales).
$lg = static fn (string $g, string $c, int $id, string $nom, string $q, string $ht, string $cout, int $inc, string $st = 'COMPLETE') => ['group_name' => $g, 'category_name' => $c, 'product_id' => $id,
    'product_name' => $nom, 'product_portion_label' => null, 'sold_qty' => $q, 'sales_value' => (string) round((float) $ht * 1.06, 2), 'sales_net' => $ht, 'total_cost' => $cout,
    'cost_unknown' => $inc, 'margin_status' => $st, 'margin_percent' => $inc ? null : '67.40834298'];
$LM = [$lg('Pains', 'Tradition', 1, 'Baguette', '10.000', '15.09', '3.80000000000000000', 0), $lg('Pains', 'Tradition', 2, 'Pain gris', '4.000', '12.83', '3.28000000000000000', 0),
    $lg('Boissons chaudes', 'Cafés', 3, 'Espresso', '8.000', '16.60', '0.00000000000000000', 1, 'COST_INCOMPLETE'),
    $lg('Pains', 'Spéciaux', 4, 'Fougasse', '2.000', '7.17', '1.28000000000000000', 1, 'COST_INCOMPLETE'), $lg('Épicerie', 'Emballages', 5, 'Sac', '3.000', '1.42', '0.00000000000000000', 0)];
$V = rptMargeDe($LM); $R = $V['resume'];
verifie('marge : CA de tout, coût et marge des seuls produits au coût connu', $R['ca'] === 53.11 && $R['caConnu'] === 27.92 && $R['cout'] === 7.08 && $R['marge'] === 20.84 && $R['pct'] === 74.6, json_encode($R));
verifie('marge : coût inconnu = cost_unknown, COST_INCOMPLETE ou un coût de 0 ; sa part du CA', $R['nInconnu'] === 3 && $R['caInconnu'] === 25.19 && $R['partInconnu'] === 47.4, json_encode($R));
verifie('marge : groupes, catégories et produits du plus gros CA au plus petit', array_column($V['groupes'], 'nom') === ['Pains', 'Boissons chaudes', 'Épicerie']
    && array_column($V['groupes'][0]['categories'], 'nom') === ['Tradition', 'Spéciaux'] && $V['groupes'][0]['categories'][0]['produits'][0]['nom'] === 'Baguette');
$cafe = $V['groupes'][1]['tot'];
verifie('marge : un groupe tout au coût inconnu n’a ni coût, ni marge, ni %', $cafe['cout'] === null && $cafe['marge'] === null && $cafe['pct'] === null && $cafe['ca'] === 16.6);
verifie('marge : une ligne, marge et % arrondis (2 et 1 décimales)', $V['groupes'][0]['categories'][0]['produits'][0]['marge'] === 11.29 && $V['groupes'][0]['categories'][0]['produits'][0]['pct'] === 74.8);
verifie('marge : une réponse qui n’est pas une liste → null', rptMargeDe(['erreur' => 1]) === null && rptMargeDe(null) === null && rptMargeDe(['data' => $LM]) !== null);
$doc = rptDocMarge($V, $fiche, '2026-12-01', '2026-12-05');
verifie('marge, document : ni « 262145 », ni « financial_summary », ni « LEGACY », ni % à 8 décimales', !str_contains($doc, '262145') && !str_contains($doc, 'financial_summary') && !str_contains($doc, 'LEGACY') && !str_contains($doc, '67.408'));
verifie('marge, document : le résumé, « coût inconnu », la période, les montants au format', str_contains($doc, 'Coût inconnu') && str_contains($doc, 'coût inconnu') && str_contains($doc, 'du 01/12/2026 au 05/12/2026')
    && str_contains($doc, "20,84\u{00A0}€") && str_contains($doc, "74,6\u{00A0}%") && !str_contains($doc, 'MOTDEPASSE'));
$GLOBALS['rep'] = ['GET /shops/3/statistics/sales/product-category-groups?date_from=2026-12-01&date_to=2026-12-05' => [200, $LM]];
$E = lit('marge', ['du' => '2026-12-01', 'au' => '2026-12-05']);
verifie('marge, écran : lu avec le compte du magasin, le résumé et les catégories sans les produits', ($E['ok'] ?? false) && $E['resume']['marge'] === 20.84 && $GLOBALS['lus'] === ['/shops/3/statistics/sales/product-category-groups?date_from=2026-12-01&date_to=2026-12-05']
    && !isset($E['groupes'][0]['categories'][0]['produits']), json_encode($E));
verifie('marge, écran : une période à l’envers refusée sans lecture', isset(lit('marge', ['du' => '2026-12-05', 'au' => '2026-12-01'])['error']) && $GLOBALS['lus'] === [] && http_response_code() === 400);
$GLOBALS['rep'] = [];
verifie('marge, écran : TF Buddy muet → 502, le dire', !(lit('marge', ['du' => '2026-12-01', 'au' => '2026-12-05'])['ok'] ?? true) && http_response_code() === 502);
$rjs0 = (string) file_get_contents(__DIR__ . '/../public/dashboard/rapports.js');
verifie('marge, écran : l’original de TF Buddy à côté du composé, la lecture de l’onglet', str_contains($rjs0, "original: type === 'marge-pdf'") && str_contains($rjs0, "'/dashboard/rapports/marge'") && str_contains($rjs0, "st.onglet === 'marge'"));

echo "\nDécision 15, variante B (05/12/2026) : le CA HT = TTC encaissé ÷ (1 + TVA du produit), jamais sales_net\n";
// Lu en réel le 05/12/2026 : 115 lignes sur 137 ont sales_net = sales_value × 0,94. Ici des lignes FICTIVES à cette forme.
$l15 = static fn (string $g, int $id, string $nom, float $ttc, float $net, string $cout, int $inc = 0) => ['group_name' => $g, 'category_name' => 'Cat', 'product_id' => $id, 'product_name' => $nom,
    'sold_qty' => '10.000', 'sales_value' => number_format($ttc, 2, '.', ''), 'sales_net' => number_format($net, 2, '.', ''), 'total_cost' => $cout, 'cost_unknown' => $inc, 'margin_status' => $inc ? 'COST_INCOMPLETE' : 'COMPLETE'];
$L15 = [$l15('Pains', 11, 'Baguette', 106.00, 99.64, '30.00000000000000000'),          // 6 %, « TTC × taux » : 99,64 au lieu de 100,00
    $l15('Pains', 12, 'Pain gris', 53.00, 50.00, '15.00000000000000000'),               // 6 %, juste
    $l15('Boissons', 13, 'Eau plate', 121.00, 95.59, '40.00000000000000000'),           // 21 %, « TTC × taux » : 95,59 au lieu de 100,00
    $l15('Boissons', 14, 'Jus', 60.50, 47.80, '0.00000000000000000', 1),                // 21 %, coût inconnu
    $l15('Divers', 15, 'Divers', 100.00, 95.00, '10.00000000000000000')];               // aucun taux ne se lit
$eq = static fn (float $a, float $b): bool => abs($a - $b) < 0.005;
verifie('15 : une ligne « TTC × taux » à 6 % : 106,00 € TTC = 100,00 € HT (pas 99,64 €)', $eq(rptCaHtLigne($L15[0]), 100.0) && $eq(rptCaHtLigne($L15[1]), 50.0));
verifie('15 : à 21 % : 121,00 € TTC = 100,00 € HT (pas 95,59 €)', $eq(rptCaHtLigne($L15[2]), 100.0));
verifie('15 : le taux du catalogue d’abord, même si la ligne en laisse lire un autre', $eq(rptCaHtLigne($L15[2], [13 => 6.0]), 121 / 1.06) && $eq(rptCaHtLigne($L15[4], [15 => 21]), 100 / 1.21));
verifie('15 : aucun taux connu ni lu : le sales_net de TF Buddy, faute de mieux ; de même sans sales_value', $eq(rptCaHtLigne($L15[4]), 95.0) && $eq(rptCaHtLigne(['product_id' => 9, 'sales_net' => '12.50']), 12.5));
$V15 = rptMargeDe($L15); $R15 = $V15['resume'];
$net15 = round(array_sum(array_map(static fn ($l) => (float) $l['sales_net'], $L15)), 2);
verifie('15 : Ventes et marge : CA HT 395,00 € (100 + 50 + 100 + 50 + 95), pas les 388,03 € de sales_net : le total ne retombe plus sur celui de TF Buddy, c’est voulu',
    $R15['ca'] === 395.0 && $net15 === 388.03 && $R15['ca'] !== $net15, json_encode([$R15['ca'], $net15]));
verifie('15 : le coût ne change pas (total_cost, déjà hors TVA) ; la marge et son % suivent le CA HT', $R15['cout'] === 95.0 && $R15['caConnu'] === 345.0 && $R15['marge'] === 250.0 && $R15['pct'] === 72.5 && $R15['caInconnu'] === 50.0, json_encode($R15));
$tous15 = array_merge(...array_map(static fn ($g) => array_merge(...array_column($g['categories'], 'produits')), $V15['groupes']));
verifie('15 : le document s’additionne : le total est la somme des lignes', $eq((float) array_sum(array_column($tous15, 'ca')), $R15['ca']) && $eq((float) array_sum(array_map(static fn ($g) => $g['tot']['ca'], $V15['groupes'])), $R15['ca']));
$V15c = rptMargeDe($L15, [11 => 6.0, 12 => 6.0, 13 => 21.0, 14 => 21.0, 15 => 6.0]);
verifie('15 : avec les taux du catalogue, le dernier produit aussi : 100 ÷ 1,06 = 94,34 €', $V15c['resume']['ca'] === 394.34, json_encode($V15c['resume']['ca']));
// Le même CA HT que Vendre › Analyse (daMarge) : produit par produit, au centime.
require_once __DIR__ . '/../src/dashboard_analyse.php';
$tx15 = [11 => 6.0, 12 => 6.0, 13 => 21.0, 14 => 21.0, 15 => 6.0]; $meme = true;
foreach ($L15 as $l) { $meme = $meme && $eq(round((float) daMarge(10.0, (float) $l['sales_value'], null, $tx15[$l['product_id']])[0], 2), round(rptCaHtLigne($l, $tx15), 2)); }
verifie('15 : le même CA HT que l’Analyse (daMarge avec le taux du produit), ligne par ligne', $meme);
$M15 = rptMatiereDe(['data' => $L15]);
verifie('15 : Efficacité, la matière : Σ coût ÷ Σ CA HT des lignes au coût connu (95 ÷ 345, pas ÷ 340,23)', $M15 === ['net' => 395.0, 'netConnu' => 345.0, 'cout' => 95.0, 'ecartes' => []], json_encode($M15));
// Un coût à vérifier (17/12/2026, Gosselies, avril : 19 lasagnes vendues 199,50 € « coûtent » 14 330,75 €, COMPLETE pour TF Buddy).
$Lx = [['product_id' => 1, 'product_name' => 'Pain Doré', 'sales_value' => '106.00', 'sales_net' => '99.64', 'total_cost' => '40.00', 'margin_status' => 'COMPLETE'],
    ['product_id' => 2, 'product_name' => 'Lasagne Jambon & Bolognaise ', 'sales_value' => '199.50', 'sales_net' => '187.53', 'total_cost' => '14330.75', 'margin_status' => 'COMPLETE'],
    ['product_id' => 3, 'product_name' => 'Cannelloni - ricotta', 'sales_value' => '94.50', 'sales_net' => '88.83', 'total_cost' => '6785.84', 'margin_status' => 'COMPLETE'],
    ['product_id' => 4, 'product_name' => 'Galette offerte', 'sales_value' => '0.00', 'sales_net' => '0.00', 'total_cost' => '3.00', 'margin_status' => 'COMPLETE'],
    ['product_id' => 5, 'product_name' => 'Tarte', 'sales_value' => '21.20', 'sales_net' => '20.00', 'total_cost' => '39.00', 'margin_status' => 'COMPLETE']];
$Mx = rptMatiereDe(['data' => $Lx], [1 => 6.0, 2 => 6.0, 3 => 6.0, 4 => 6.0, 5 => 6.0]);
verifie('coût à vérifier : une recette au coût de plus du double de son CA HT sort de la matière et se nomme, la plus chère d’abord ; l’offert (CA 0) et une perte de moins du double restent',
    $Mx['ecartes'] === ['Lasagne Jambon & Bolognaise', 'Cannelloni - ricotta'] && $Mx['netConnu'] === 120.0 && $Mx['cout'] === 82.0 && $Mx['net'] === 397.36, json_encode($Mx));
$xx = rptCompleter(['ca' => 421.9, 'tva' => 23.9, 'matiere' => null, 'matiereMontant' => null, 'pertesMontant' => null, 'pertes' => null], ['mat' => $Mx, 'per' => null]);
verifie('coût à vérifier : 68,3 % sur 30 % du CA, les deux recettes dites au mois', $xx['matiere'] === 68.3 && $xx['matiereCouvert'] === 30.2 && $xx['matiereEcartes'] === ['Lasagne Jambon & Bolognaise', 'Cannelloni - ricotta'], json_encode($xx));
$x15 = rptCompleter(['ca' => 440.5, 'tva' => 45.5, 'matiere' => null, 'matiereMontant' => null, 'pertesMontant' => null, 'pertes' => null], ['mat' => $M15, 'per' => null]);
verifie('15 : Efficacité : 27,5 % de matière (27,9 % avec sales_net), 12,7 % du CA sans coût', $x15['matiere'] === 27.5 && round(95 / 340.23 * 100, 1) === 27.9 && $x15['matiereSans'] === 12.7 && $x15['matiereSource'] === 'cockpit', json_encode($x15));
verifie('15 : la matière avec les taux du catalogue', rptMatiereDe($L15, [15 => 6.0])['netConnu'] === 344.34 && rptMatiereDe(null) === null);
$doc15 = rptDocMarge($V15, $fiche, '2026-12-01', '2026-12-03');
verifie('15 : le document dit la règle, et porte 395,00 € de CA HT', str_contains($doc15, 'CA hors TVA : le TTC encaissé ÷ (1 + la TVA du produit).') && str_contains($doc15, "395,00\u{00A0}€") && !str_contains($doc15, '388,03'));
// L'écran et le document lisent le taux du catalogue (phTvaProduits), une fois par lecture.
$GLOBALS['rep'] = ['GET /shops/3/statistics/sales/product-category-groups?date_from=2026-12-01&date_to=2026-12-03' => [200, $L15]];
$GLOBALS['tva'] = [15 => 6.0]; $GLOBALS['tvaLus'] = [];
$E15 = lit('marge', ['du' => '2026-12-01', 'au' => '2026-12-03']);
verifie('15 : l’écran Ventes et marge : le catalogue lu pour ce magasin, CA HT 394,34 €', ($E15['ok'] ?? false) && $E15['resume']['ca'] === 394.34 && $GLOBALS['tvaLus'] === [3], json_encode([$E15['resume'] ?? null, $GLOBALS['tvaLus']]));
$GLOBALS['tva'] = []; $GLOBALS['tvaLus'] = [];
$E15 = lit('marge', ['du' => '2026-12-01', 'au' => '2026-12-03']);
verifie('15 : sans catalogue lisible, le taux lu sur chaque ligne : 395,00 €', ($E15['ok'] ?? false) && $E15['resume']['ca'] === 395.0);
$GLOBALS['rep'] = []; $GLOBALS['lus'] = [];
$srcR15 = (string) file_get_contents(__DIR__ . '/../src/rapports_tfb.php');
verifie('15 : sales_net n’est plus lu qu’en un endroit (rptCaHtLigne : le taux, et le dernier recours)', substr_count($srcR15, "\$l['sales_net']") === 3 && !str_contains($srcR15, "(float) (\$l['sales_net'] ?? 0)")
    && str_contains($srcR15, 'rptMatiereDe($d, $taux)') && str_contains($srcR15, 'rptMargeDe($d, rptTauxTva($shop), $choix)'));

echo "\nVentes et marge : les choix, jour par jour, les jetés, l’Excel et l’A4 (18/12/2026, Sam : « Coder avec les recos »)\n";
$c = rvfChoix('{"s":[" Traiteur ","Traiteur",3,""],"c":["' . str_repeat('x', 121) . '","Sandwichs"],"p":["12",7,0,-2,"x",7]}');
verifie('choix : les noms nettoyés, une fois ; trop longs, vides et nombres écartés ; les n° > 0 seulement', $c === ['s' => ['Traiteur'], 'c' => ['Sandwichs'], 'p' => [12, 7]], json_encode($c));
verifie('choix : illisible ou absent → tout (listes vides)', rvfChoix('{pas du json') === ['s' => [], 'c' => [], 'p' => []] && rvfChoix(null) === ['s' => [], 'c' => [], 'p' => []] && rvfChoixVide(rvfChoix('')));
$lv = static fn (int $id, string $nom, string $g, string $cat, ?string $sec, float $q, float $ttc, string $cout, int $inc = 0) => ['group_name' => $g, 'category_name' => $cat, 'product_id' => $id,
    'product_name' => $nom, 'product_portion_label' => null, 'sector_name' => $sec, 'sold_qty' => number_format($q, 3, '.', ''), 'sales_value' => number_format($ttc, 2, '.', ''),
    'sales_net' => number_format($ttc / 1.06, 2, '.', ''), 'total_cost' => $cout, 'cost_unknown' => $inc, 'margin_status' => $inc ? 'COST_INCOMPLETE' : 'COMPLETE'];
$J1 = [$lv(1, 'Baguette', 'Pains', 'Tradition', 'Boulangerie', 10, 10.6, '3.00'), $lv(2, 'Croissant', 'Viennoiseries', 'Pur beurre', 'Boulangerie', 5, 5.3, '1.50'),
    $lv(3, 'Espresso', 'Boissons', 'Cafés', null, 4, 8.48, '0', 1)];
$J2 = [$lv(1, 'Baguette', 'Pains', 'Tradition', 'Boulangerie', 8, 8.48, '2.40'), $lv(3, 'Espresso', 'Boissons', 'Cafés', null, 2, 4.24, '0', 1)];
$Vc = rptMargeDe($J1, [], rvfChoix(['s' => ['Boulangerie'], 'c' => [], 'p' => []]));
verifie('choix : le PDF et l’écran filtrés par secteur ; un secteur vide de TF Buddy est « Sans secteur »', $Vc['resume']['n'] === 2 && $Vc['resume']['ca'] === 15.0
    && rptMargeDe($J1, [], rvfChoix(['s' => ['Sans secteur']]))['resume']['n'] === 1 && rptMargeDe($J1, [], rvfChoix(['p' => [2]]))['resume']['ca'] === 5.0, json_encode($Vc['resume']));
$GLOBALS['rep'] = ['GET /shops/3/statistics/sales/product-category-groups?date_from=2026-12-14&date_to=2026-12-15' => [200, array_merge($J1, $J2)]];
$E = lit('marge', ['du' => '2026-12-14', 'au' => '2026-12-15']);
verifie('écran : `produits` à plat (n°, secteur, groupe, catégorie), `joursMax`, et le contrat d’avant (resume, groupes sans produits)', ($E['ok'] ?? false) && $E['joursMax'] === 62
    && count($E['produits']) === 5 && array_keys($E['produits'][0]) === ['id', 'secteur', 'groupe', 'cat', 'nom', 'qte', 'ca', 'cout'] && in_array('Sans secteur', array_column($E['produits'], 'secteur'), true)
    && isset($E['resume'], $E['groupes'][0]['tot']) && !isset($E['groupes'][0]['categories'][0]['produits']), json_encode($E['produits'][0] ?? null));
// Jour par jour : une lecture des ventes et une des pertes par jour. Le 14 : 2 baguettes et 3 pains d’épices (jamais vendus) jetés ;
// le 15 : rien d’encodé. La réponse des pertes porte la fiche du magasin : rien n’en sort.
$fichePerte = ['shop' => ['id' => 3, 'email_password' => 'LEURRE-MDP', 'bank_iban' => 'BE00LEURRE']];
$q = static fn (string $d): string => 'date_from=' . $d . '&date_to=' . $d;
$GLOBALS['rep'] = ['GET /shops/3/statistics/sales/product-category-groups?' . $q('2026-12-14') => [200, ['data' => $J1]],
    'GET /shops/3/statistics/sales/product-category-groups?' . $q('2026-12-15') => [200, $J2],
    'GET /shops/3/products/waste?' . $q('2026-12-14') => [200, ['data' => $fichePerte + ['period_summary' => ['total_waste_qty' => 5], 'grouped_products' => [
        ['category_name' => 'Tradition', 'products' => [['id_product' => 1, 'product_name' => 'Baguette', 'waste_qty' => '2.000', 'sold_qty' => 10], ['id_product' => 2, 'product_name' => 'Croissant', 'waste_qty' => 0]]],
        ['category_name' => 'Biscuits', 'products' => [['id_product' => 9, 'product_name' => 'Pain d’épices', 'waste_qty' => 3]]]]]]],
    'GET /shops/3/products/waste?' . $q('2026-12-15') => [200, ['data' => $fichePerte + ['period_summary' => ['total_waste_qty' => 0], 'grouped_products' => []]]]];
$GLOBALS['lus'] = [];
$D = rvfDonnees(3, '2026-12-14', '2026-12-15', true);
verifie('jour par jour : quatre lectures (ventes et pertes de chaque jour), de front', count($GLOBALS['lus']) === 4 && !isset($D['erreur']), json_encode($GLOBALS['lus']));
$par = []; foreach ($D['lignes'] ?? [] as $l) { $par[$l['date'] . '|' . $l['id']] = $l; }
verifie('jour par jour : les jetés au produit du jour, 0 pour un vendu pas jeté, son coût = coût ÷ vendus × jetés', ($par['2026-12-14|1']['jetes'] ?? null) === 2.0 && ($par['2026-12-14|2']['jetes'] ?? null) === 0.0
    && ($par['2026-12-14|1']['coutJ'] ?? null) === 0.6, json_encode($par['2026-12-14|1'] ?? null));
verifie('jour par jour : un produit jeté sans être vendu a sa ligne, 0 vendu, nom et catégorie des pertes', ($par['2026-12-14|9']['qte'] ?? null) === 0.0 && $par['2026-12-14|9']['jetes'] === 3.0
    && $par['2026-12-14|9']['cat'] === 'Biscuits' && $par['2026-12-14|9']['secteur'] === 'Sans secteur' && $par['2026-12-14|9']['seulJete'] === true);
verifie('jour par jour : un jour sans perte encodée → jetés « pas encodé » (null), pas 0', array_key_exists('2026-12-15|1', $par) && $par['2026-12-15|1']['jetes'] === null && ($D['pertes'] ?? null) === ['2026-12-14' => 'oui', '2026-12-15' => 'non'], json_encode([$D['pertes'] ?? null, array_keys($par)]));
verifie('pertes : la fiche du magasin ne sort pas (ni mot de passe ni banque)', !str_contains(json_encode($D), 'LEURRE'));
verifie('pertes : la phrase dit les jours sans perte encodée', rvfPertesPhrase($D['pertes']) === 'Pertes : rien d’encodé le 15/12.' && rvfPertesPhrase(['periode' => 'illisible']) === 'Les pertes n’ont pas pu être lues dans TF Buddy.');
$GLOBALS['lus'] = [];
verifie('jour par jour : 63 jours refusés, sans lecture', (rvfDonnees(3, '2026-10-01', '2026-12-02', true)['erreur'][0] ?? 0) === 400 && $GLOBALS['lus'] === []);
$Q2 = ['GET /shops/3/statistics/sales/product-category-groups?date_from=2026-12-14&date_to=2026-12-15' => [200, [$lv(1, 'Baguette', 'Pains', 'Tradition', 'Boulangerie', 18, 19.08, '5.40'), $J1[1],
    $lv(3, 'Espresso', 'Boissons', 'Cafés', null, 6, 12.72, '0', 1)]]];
$GLOBALS['rep'] = $Q2 + $GLOBALS['rep']; $GLOBALS['lus'] = [];
$S = rvfDonnees(3, '2026-12-14', '2026-12-15', false);
$s1 = array_values(array_filter($S['lignes'], static fn ($l) => $l['id'] === 1));
verifie('la somme : une lecture des ventes de la période, les pertes jour par jour (62 jours au plus), additionnées', count($GLOBALS['lus']) === 3 && count($s1) === 1 && $s1[0]['jetes'] === 2.0 && $s1[0]['date'] === null, json_encode($s1));
$o = ['choix' => rvfChoix(null), 'jour' => true, 'prix' => true, 'du' => '2026-12-14', 'au' => '2026-12-15', 'magasin' => 'Gosselies'];
$F = rvfFeuilles($D, $o);
verifie('Excel : jour par jour, deux feuilles ; les colonnes de la maquette', count($F) === 2 && $F[0]['entetes'] === ['Date', 'Jour', 'Secteur', 'Groupe', 'Catégorie', 'Produit', 'Vendus', 'Jetés', 'CA HT', 'Coût matière', 'Marge', 'Marge %', 'Coût des jetés', 'Coût connu']
    && $F[0]['formats'][0] === 'date' && $F[1]['nom'] === 'Total par jour', json_encode($F[0]['entetes']));
verifie('Excel : triées par date, secteur (« Sans secteur » en dernier), groupe, catégorie, produit', array_map(static fn ($r) => $r[0] . ' ' . $r[5], $F[0]['lignes']) === ['2026-12-14 Baguette', '2026-12-14 Croissant', '2026-12-14 Espresso', '2026-12-14 Pain d’épices', '2026-12-15 Baguette', '2026-12-15 Espresso'], json_encode(array_column($F[0]['lignes'], 5)));
verifie('Excel : « Total par jour » dit « pas encodé » le 15', $F[1]['lignes'][1][3] === 'pas encodé' && $F[1]['lignes'][0][3] === 5.0, json_encode($F[1]['lignes']));
$Fs = rvfFeuilles($D, ['prix' => false, 'jour' => false, 'choix' => rvfChoix(['s' => ['Boulangerie']])] + $o);
verifie('Excel sans prix, la somme, un secteur : six colonnes, les choix dans la note, pas de « hors TVA »', $Fs[0]['entetes'] === ['Secteur', 'Groupe', 'Catégorie', 'Produit', 'Vendus', 'Jetés'] && count($F) === 2 && count($Fs) === 1
    && count($Fs[0]['lignes']) === 2 && str_contains($Fs[0]['note'], 'Secteurs : Boulangerie') && !str_contains($Fs[0]['note'], 'hors TVA'), json_encode($Fs[0]['lignes']));
if (class_exists('ZipArchive')) {
    $x = xlsxClasseur($F); $tmp = tempnam(sys_get_temp_dir(), 'rvf'); file_put_contents($tmp, $x);
    $z = new ZipArchive(); $z->open($tmp); $f1 = (string) $z->getFromName('xl/worksheets/sheet1.xml'); $st = (string) $z->getFromName('xl/styles.xml'); $z->close(); @unlink($tmp);
    verifie('Excel : la date en date d’Excel (n° 46370 = 14/12/2026, jj/mm/aaaa), rien de la fiche du magasin', str_contains($f1, '<v>46370</v>') && str_contains($st, 'dd/mm/yyyy') && !str_contains($x, 'LEURRE'));
}
$A4 = rvfA4Html($D, ['prix' => false] + $o);
verifie('A4 : un jour par page, l’en-tête répété, « — » et la note pour un jour sans perte encodée, 20 % plus grand', substr_count($A4, '<div class="saut"></div>') === 1 && substr_count($A4, 'class="hd"') === 2
    && str_contains($A4, 'Pas de perte encodée ce jour') && str_contains($A4, 'body{font-size:13.2px}') && str_contains($A4, 'Lundi <span>14 décembre 2026') && !str_contains($A4, 'CA HT') && !str_contains($A4, 'LEURRE'));
verifie('A4 avec prix : la colonne CA HT', str_contains(rvfA4Html($D, $o), 'CA HT'));
verifie('options : un onglet pas rechargé (sans paramètre) → tout, la somme, avec les prix', rvfOptions([]) === ['choix' => ['s' => [], 'c' => [], 'p' => []], 'jour' => false, 'prix' => true]
    && rvfOptions(['jour' => '1', 'prix' => '0'])['jour'] === true && rvfOptions(['prix' => '0'])['prix'] === false);
$err = null;
verifie('fichiers : marge-xlsx et marge-a4 connus, sans original de TF Buddy ; leurs dates contrôlées', rptFichierDe(3, 'marge-xlsx', ['du' => '2026-12-14', 'au' => '2026-12-15'])[2] === 'xlsx'
    && rptFichierDe(3, 'marge-a4', ['du' => '2026-12-14', 'au' => '2026-12-15'])[0] === '' && rptFichierDe(3, 'marge-a4', ['du' => '2026-12-15', 'au' => '2026-12-14'], $err) === null);
$GLOBALS['rep'] = []; $GLOBALS['lus'] = [];
$srcD = (string) file_get_contents(__DIR__ . '/../src/rapport_ventes_fichiers.php');
verifie('les pertes se lisent par l’API (products/waste), jamais en SQL ; jamais flatten', str_contains($srcD, "/products/waste?") && !preg_match('/\bDb::|SELECT\s/i', $srcD) && !str_contains($srcD, 'flatten'));
// L'écran : les choix filtrent et recomptent sans relire TF Buddy (node, rapports.js tel quel).
if ($node !== '') {
    $h = tempnam(sys_get_temp_dir(), 'rvf') . '.cjs';
    file_put_contents($h, <<<'JS'
const fs = require('fs'), vm = require('vm'), SRC = fs.readFileSync(process.argv[2], 'utf8');
const ec = {}, lus = []; let rendu = null;
const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const D = { ok: true, du: '2026-12-14', au: '2026-12-15', joursMax: 62, resume: { n: 3 }, groupes: [], produits: [
  { id: 1, secteur: 'Boulangerie', groupe: 'Pains', cat: 'Tradition', nom: 'Baguette', qte: 18, ca: 17, cout: 5.4 },
  { id: 2, secteur: 'Boulangerie', groupe: 'Viennoiseries', cat: 'Pur beurre', nom: 'Croissant', qte: 5, ca: 5, cout: 1.5 },
  { id: 3, secteur: 'Sans secteur', groupe: 'Boissons', cat: 'Cafés', nom: 'Espresso', qte: 6, ca: 12, cout: null }] };
const el = () => ({ className: '', set innerHTML(v) { rendu = v; }, get innerHTML() { return rendu; }, addEventListener(t, f) { ec[t] = f; }, contains() { return true; }, querySelector() { return null; }, querySelectorAll() { return []; } });
const window = { DashTfb: { esc, client: () => ({ entetes: () => Promise.resolve({}), LIEN: '', maj: t => t, connecter() {}, attente: t => t, refus: t => t,
  get: (p, prm) => { lus.push(p); return Promise.resolve(D); } }) } };
const ctx = { window, document: { createElement: el, activeElement: null, body: el(), addEventListener() {} }, URLSearchParams, setTimeout, clearTimeout, Promise, Date, Intl, console };
vm.runInNewContext(SRC, ctx);
window.DashRapports.racine('3', { apiBase: '/api', onglet: 'marge' });
setTimeout(() => {
  const ca = () => (/kpi__value">([^<]*)</.exec(rendu) || [])[1];
  const out = { avant: ca(), lus: lus.length };
  ec.change({ type: 'change', target: { dataset: { ch: 's' }, value: 'Boulangerie', checked: true } });
  out.secteur = ca(); out.lignes = (rendu.match(/rpt-grp/g) || []).length;
  out.prm = (/data-type="marge-xlsx" data-prm="([^"]*)"/.exec(rendu) || [])[1];
  out.lus2 = lus.length;
  process.stdout.write(JSON.stringify(out));
}, 20);
JS);
    $r = json_decode((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($h) . ' ' . escapeshellarg(__DIR__ . '/../public/dashboard/rapports.js') . ' 2>&1'), true);
    @unlink($h);
    $prm = is_array($r) ? json_decode(html_entity_decode((string) ($r['prm'] ?? ''), ENT_QUOTES), true) : null;
    verifie('écran : un secteur coché recompte le CA (34 → 22) et le tableau, sans relire TF Buddy', is_array($r) && preg_match('/^34,00/u', (string) $r['avant']) === 1 && preg_match('/^22,00/u', (string) $r['secteur']) === 1
        && $r['lignes'] === 2 && $r['lus'] === $r['lus2'], json_encode($r, JSON_UNESCAPED_UNICODE));
    verifie('écran : l’Excel part avec les choix, jour=0, prix=1', is_array($prm) && json_decode((string) ($prm['choix'] ?? ''), true) === ['s' => ['Boulangerie'], 'c' => [], 'p' => []] && ($prm['jour'] ?? '') === '0' && ($prm['prix'] ?? '') === '1', json_encode($prm));
}

echo "\nL'écran des rapports, « aujourd'hui » du dashboard, le téléphone (05/12/2026, audit complet, part 3 : B6, B7, D1, D4)\n";
$rjs = (string) file_get_contents(__DIR__ . '/../public/dashboard/rapports.js');
$mjs = (string) file_get_contents(__DIR__ . '/../public/resultat-mobile/mobile.js');
$djs = (string) file_get_contents(__DIR__ . '/../public/dashboard/dashboard.js');
$node = trim((string) shell_exec('command -v node 2>/dev/null'));
$okR = preg_match('/  const nf = (\(n, d\) => [^\n]+);\n/', $rjs, $nR) === 1;
$okMo = preg_match('/  const nf = (\(n, d\) => [^\n]+);\n/', $mjs, $nM) === 1;
$okA = preg_match('/  const AUJ_BXL = (\(\(\) => \{[\s\S]*?\n  \}\)\(\));\n/', $djs, $aB) === 1;
verifie('les formats et « aujourd’hui » trouvés, node aussi', $okR && $okMo && $okA && $node !== '');
if ($okR && $okMo && $okA && $node !== '') {
    $f = tempnam(sys_get_temp_dir(), 'rpt') . '.cjs';
    // 30/11/2026 à 23 h 30 UTC : 1er décembre 0 h 30 à Bruxelles ; 31/05/2026 à 22 h 30 UTC : 1er juin 0 h 30 (heure d'été).
    file_put_contents($f, "const r = " . $nR[1] . ";\nconst m = " . $nM[1] . ";\nconst RD = Date;\nconst auj = t => { global.Date = class extends RD { constructor(...a) { super(...(a.length ? a : [t])); } }; const v = " . $aB[1] . "; global.Date = RD; return v; };\n"
        . "console.log(JSON.stringify([r(-10.15, 2), r(1234.5, 2), m(-5125, 0), m(745, 0), auj('2026-11-30T23:30:00Z'), auj('2026-05-31T22:30:00Z'), auj('2026-12-05T10:00:00Z')]));\n");
    $o = json_decode((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($f) . ' 2>&1'), true);
    @unlink($f);
    verifie('rapports : « −10,15 » (le moins typographique), « 1 234,50 » (D4)', is_array($o) && $o[0] === "\u{2212}10,15" && preg_match('/^1\D234,50$/u', (string) $o[1]) === 1, json_encode($o, JSON_UNESCAPED_UNICODE));
    verifie('téléphone : « −5 125 » comme « −745 » (D4)', is_array($o) && preg_match('/^\x{2212}5\D125$/u', (string) $o[2]) === 1 && $o[3] === '745', json_encode($o, JSON_UNESCAPED_UNICODE));
    verifie('dashboard : à 0 h 30 à Bruxelles, aujourd’hui est déjà le 1er (hiver et été, B6)', is_array($o) && $o[4] === '2026-12-01' && $o[5] === '2026-06-01' && $o[6] === '2026-12-05', json_encode($o));
}
verifie('dashboard : plus de date UTC pour aujourd’hui (B6)', !str_contains($djs, 'const AUJ = new Date().toISOString()') && str_contains($djs, 'const AUJ = AUJ_BXL;') && !str_contains($djs, "q.get('date') : new Date().toISOString()"));
verifie('rapports : « + 0,80 € » devient « +0,80 € » (D4)', !str_contains($rjs, "'+ '") && !str_contains($rjs, "'− '"));
verifie('rapports : pas de gras dans les phrases (synthèse, valorisation, D1)', preg_match('/resume\(`[^`]*<b>/', $rjs) === 0 && !str_contains($rjs, 'Valeur estimée du magasin : <b>'));
verifie('rapports : un jour ou un mois futur remet le champ et le dit, sans redessiner (B7)', str_contains($rjs, "refuse(st.date, val > AUJ() ? 'pas de rapport pour un jour futur") && str_contains($rjs, "'pas de rapport pour un mois futur'")
    && preg_match('/const refuse = [\s\S]*?\n    \};/', $rjs, $rf) === 1 && !str_contains($rf[0], 'rendre()'));
verifie('rapports : « CA annuel hors TVA » dans la valorisation (B9)', str_contains($rjs, '(CA annuel hors TVA ${eur0(V.caAnnuel)}'));
verifie('efficacité : le webshop en mots (« retraits », les livraisons s’il y en a), plus « 3 · 0 » (05/12/2026)', str_contains($rjs, "pl(r, 'retrait', 'retraits')") && !str_contains($rjs, '${x.webRetrait.n} · ${x.webLivraison.n}'));
verifie('efficacité : l’an dernier sans ventes masqué et dit ; « rien déclaré » ; « 1 client » (05/12/2026)', str_contains($rjs, 'à comparer.') && str_contains($rjs, "faible('rien déclaré')")
    && str_contains($rjs, "pl(x.b2bClients, 'client', 'clients')") && str_contains($rjs, '${n1 ? \'<th class="num">L’an dernier</th>\' : \'\'}'));

$rjs = (string) file_get_contents(__DIR__ . '/../public/dashboard/rapports.js');
verifie('efficacité : un en-tête ouvre le graphique de sa colonne, dans une fenêtre (variante B)', str_contains($rjs, 'data-act="graphe" data-v="${k}"') && str_contains($rjs, 'rpt-g-voile') && !str_contains($rjs, 'G_PAGE'));
verifie('efficacité : les 12 mois complets, sans le mois en cours', str_contains($rjs, 'return [moisDecale(m0, -12), moisDecale(m0, -1)]'));
verifie('efficacité : la moyenne du réseau en une lecture, un trou plutôt qu’un zéro', str_contains($rjs, "'/dashboard/rapports/reseau/mois'") && str_contains($rjs, 'if (v == null) { fin(); }'));
verifie('efficacité : sans moyenne de TF Buddy, la courbe du magasin seule, et c’est dit', str_contains($rjs, 'TF Buddy ne donne pas de moyenne du réseau pour'));
verifie('efficacité : le webshop, le montant d’abord, puis « retraits · livraisons » (Sam, 05/12/2026)', str_contains($rjs, 'const webDe = (r, l, ca) => r || l ? `${eur0(ca)}<span class="sub">'));

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);

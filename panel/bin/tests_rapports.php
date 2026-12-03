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
 * magasin : refus).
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
    public static function binaire(string $p): array { return [404, '', 'text/plain']; }
}
/** Le compte du magasin (tfb_magasin.php) : des réponses toutes faites par « méthode chemin » ; les chemins lus. */
$GLOBALS['jeton'] = 'j'; $GLOBALS['rep'] = []; $GLOBALS['lus'] = [];
function tfbmJeton(): ?string { return $GLOBALS['jeton']; }
function tfbmCharge(string $j): ?array { return ['id_owner' => 57, 'shop' => 3]; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array
{
    if ($GLOBALS['jeton'] === null) { return null; }
    $GLOBALS['lus'][] = $p;
    $r = $GLOBALS['rep'][$m . ' ' . $p] ?? [404, ['description' => 'NOT_FOUND_TEST']];
    return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null, 'compte' => 'magasin'];
}
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return []; }
function journalAdd(string $a, string $k, ?string $p, string $m): void {}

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
verifie('TVA et net', $C['avant']['tva'] === round(2169.2 - 2169.2 / 1.06, 2) && $C['avant']['net'] === round(2169.2 / 1.06, 2));
verifie('les nombres', $C['nCreees'] === 2 && $C['nAnnulees'] === 1);
verifie('par mode : le nom, sinon le numéro', $C['modes'][0]['mode'] === 'Espèces' && $C['modes'][1]['mode'] === 'mode n° 9' && $C['modes'][0]['effet'] === -12.35);
$P = rptCorrections(['sales_before_corrections' => 100, 'sales_after_corrections' => 95, 'correction_financials' => ['tax_before_corrections' => 5.66, 'net_after_corrections' => 89.62]]);
verifie('ancienne forme : les champs à plat', $P['avant']['brut'] === 100.0 && $P['avant']['tva'] === 5.66 && $P['apres']['net'] === 89.62 && $P['creees']['brut'] === null && $P['modes'] === []);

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

echo "Les valeurs, le CSV et le document des objectifs\n";
$nb = "\u{202F}";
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
$r = lit('jour', ['date' => '2026-12-01']);
verifie('jour : le résumé', ($r['ok'] ?? false) && $r['date'] === '2026-12-01' && $r['corrections']['apres']['brut'] === 1990.0, json_encode($r));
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
verifie('mois : les corrections faites plus tard', $r['tard']['n'] === 1 && $r['tard']['effet'] === -6.9 && $r['tard']['lignes'][0]['correction'] === '2026-11-09' && $r['tard']['lignes'][0]['annulation'] === null);
verifie('mois : les factures reportées', $r['reports']['sortantes'][0]['vers'] === '2026-12' && $r['reports']['sortantes'][0]['brut'] === 184.5 && $r['reports']['entrantes'] === []);
$r = lit('mois', ['mois' => $moisProchain]);
verifie('mois : à venir → 400', http_response_code() === 400 && $GLOBALS['lus'] === []);
unset($GLOBALS['rep']['GET /shops/3/reports/sales/monthly/invoice-period-transfers?month_year=2026-11']);
$r = lit('mois', ['mois' => '2026-11']);
verifie('mois : une lecture manque, le reste est là', ($r['ok'] ?? false) && $r['reports'] === null && $r['tard'] !== null);

$ev = [['metric' => 'avg_ticket', 'unit' => 'amount', 'realized' => 12.4, 'target' => ['t1' => 13, 't2' => 12, 't3' => 11], 'level' => 'medium', 'source' => 'admin'],
    ['metric' => 'b2b_clients_count', 'unit' => 'count', 'realized' => 14, 'target' => ['t1' => 25, 't2' => 20, 't3' => 15], 'level' => 'bad', 'source' => 'consultant'],
    ['metric' => 'shop_cost_pct', 'unit' => 'pct', 'realized' => 14.2, 'target' => null, 'level' => 'no_target', 'source' => 'default']];
$GLOBALS['rep']['GET /panel/shops/3/targets/evaluation?year=2026&month=11'] = [200, ['success' => true, 'data' => $ev]];
$r = lit('objectifs', ['mois' => '2026-11']);
verifie('objectifs : toujours avec l’année et le mois', $GLOBALS['lus'] === ['/panel/shops/3/targets/evaluation?year=2026&month=11'], json_encode($GLOBALS['lus']));
verifie('objectifs : dans l’ordre des mesures', ($r['ok'] ?? false) && array_column($r['mesures'], 'cle') === ['b2b_clients_count', 'avg_ticket', 'shop_cost_pct']);
verifie('objectifs : le résumé par niveau', $r['resume']['bad'] === 1 && $r['resume']['medium'] === 1 && $r['resume']['no_target'] === 1 && $r['resume']['good'] === 0);
verifie('objectifs : sans mesure de chiffre d’affaires, pas d’objectif du mois (le budget du cockpit)', array_key_exists('ca', $r) && $r['ca'] === null);
// Un seul chiffre d'objectif du mois (03/12/2026, audit des doublons, 6) : le seuil « atteint » du chiffre d'affaires.
$GLOBALS['rep']['GET /panel/shops/3/targets/evaluation?year=2026&month=10'] = [200, ['success' => true, 'data' => array_merge($ev, [
    ['metric' => 'revenue', 'unit' => 'amount', 'realized' => 61213, 'target' => ['t1' => 66000, 't2' => 60000, 't3' => 54000], 'level' => 'medium', 'source' => 'consultant']])]];
$r = lit('objectifs', ['mois' => '2026-10']);
verifie('objectifs : l’objectif du mois est le seuil « atteint » du chiffre d’affaires, et qui l’a fixé', ($r['ca'] ?? null) === ['montant' => 66000.0, 'fixePar' => 'le consultant'], json_encode($r['ca'] ?? null));
verifie('objectif du mois : une mesure sans seuil → aucun', rptObjectifCa([rptMesure(['metric' => 'revenue', 'target' => null])]) === null);
verifie('objectif du mois : un seuil nul → aucun', rptObjectifCa([rptMesure(['metric' => 'revenue', 'target' => ['t1' => 0, 't2' => 0, 't3' => 0]])]) === null);
verifie('objectif du mois : une autre mesure n’en tient pas lieu', rptObjectifCa([rptMesure(['metric' => 'avg_ticket', 'target' => ['t1' => 13, 't2' => 12, 't3' => 11]])]) === null);
verifie('objectif du mois : arrondi au cent', rptObjectifCa([rptMesure(['metric' => 'revenue', 'target' => ['t1' => '70000.456', 't2' => 1, 't3' => 1], 'source' => 'admin'])]) === ['montant' => 70000.46, 'fixePar' => 'le réseau']);
$r = lit('objectifs', ['mois' => '2026-1']);
verifie('objectifs : un mois illisible → 400, rien n’est demandé à TF Buddy (sans mois, il rend 500)', http_response_code() === 400 && $GLOBALS['lus'] === []);
$GLOBALS['jeton'] = null;
$r = lit('objectifs', ['mois' => '2026-11']);
verifie('objectifs sans le compte du magasin : refus, à connecter', !($r['ok'] ?? false) && !empty($r['refus']) && http_response_code() === 403, json_encode([http_response_code(), $r]));
$GLOBALS['rep']['GET /shops/3/statistics/daily-summary?date=2026-12-01'] = [200, ['success' => true, 'data' => resume(2000, -10, 0)]];
$r = lit('jour', ['date' => '2026-12-01']);
verifie('rapports de ventes sans le compte du magasin : lus', ($r['ok'] ?? false) && $r['corrections'] !== null);
$GLOBALS['jeton'] = 'j';

echo "Le routeur\n";
$_GET = ['shop' => '0'];
verifie('magasin manquant : refusé', !(rptRoute('GET', '/dashboard/rapports/jour')['ok'] ?? false));
http_response_code(200);
verifie('route inconnue : 404', isset(rptRoute('GET', '/dashboard/rapports/annee')['error']) && http_response_code() === 404);
verifie('rien ne s’écrit', isset(rptRoute('POST', '/dashboard/rapports/objectifs')['error']) && http_response_code() === 404);
verifie('hors des rapports : rien', rptRoute('GET', '/dashboard/factures/compte') === null);

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);

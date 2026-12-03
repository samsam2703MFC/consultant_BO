<?php
declare(strict_types=1);

require_once __DIR__ . '/doc_magasin.php';

/**
 * Dashboard magasin › Les chiffres › Rapports (03/12/2026, module 7 du transfert de TF Buddy ; Sam : « fais tout »).
 *
 * Le menu « Analyses et rapports » du panel TF Buddy (dépôt ThaiZu/tfb-panel : controllers/Document/SalesReportController,
 * Analysis/EvaluationController ; repositories/ReportRepository, SalesStatisticsRepository, ShopMetricTargetRepository,
 * InvoicePeriodTransferReportRepository) : les rapports de ventes du jour, du mois, d'une période, ventes et marge, et
 * les objectifs du mois. Tout est lu dans TF Buddy, par son API ; rien n'est gardé au cockpit ; rien ne s'écrit.
 *
 * Tranché (03/12/2026, « fais tout » : les réponses recommandées) :
 *   1. Une entrée « Rapports » dans Les chiffres, après Année ; cinq onglets : Jour · Mois · Période · Ventes et marge ·
 *      Objectifs. Pas de nombre au rail ; rien au téléphone (les fichiers s'y ouvrent depuis le bureau).
 *   2. Les fichiers sont ceux de TF Buddy, tels quels : ce sont les rapports officiels (le rapport du jour est le Z) ; le
 *      cockpit ne les recompose pas. Le PDF du jour et du mois au nouveau format d'abord, l'ancien format à côté ; les CSV
 *      (ventes, flux de caisse, flux de caisse éclaté), le PDF et le CSV ventes et marge, le PDF des factures reportées.
 *      Le flux de caisse du mois, que le panel ne propose pas, est ajouté.
 *   3. À l'écran, le résumé des corrections (avant, créées, annulées, effet net, après ; brut, TVA, net) et le détail par
 *      mode de remboursement ; au mois, les corrections faites plus tard sur ce mois et les factures reportées sur un
 *      autre mois (sortantes, entrantes).
 *   4. Les dates sont contrôlées ici : jamais dans le futur, du ≤ au, une période d'au plus 366 jours (plusieurs routes de
 *      rapports de TF Buddy ne contrôlent rien).
 *   5. Les objectifs se lisent (`targets/evaluation`, toujours avec le mois : sans lui, TF Buddy rend 500) : chaque
 *      mesure, son réalisé, ses trois seuils, son niveau, sa tendance face au mois d'avant ; le PDF (composé au gabarit des
 *      documents, `doc_magasin.php`) et le CSV.
 *   6. Le magasin n'écrit pas ses objectifs : TF Buddy ne le permet qu'au consultant et à l'administrateur
 *      (`PUT /consultant/shops/{s}/targets`, sans version : la dernière écriture gagne). L'écran le dit.
 *   7. Un seul chiffre d'objectif du mois (03/12/2026, audit des doublons, 6 ; `docs/maquettes/objectif-un-chiffre`) :
 *      le chiffre d'affaires du mois de TF Buddy (son seuil « atteint », `ca` de la réponse, rptObjectifCa) fait foi quand
 *      il existe ; l'« Objectif du jour » du dashboard en est la part du jour (le profil de jour du budget) ; sans lui, le
 *      budget du cockpit. L'onglet Objectifs le dit en une phrase.
 *
 * Routes (relayées par shared/public/api/index.php) : GET /dashboard/rapports/{jour, mois, objectifs} et
 * GET /dashboard/rapports/document?type=… (fichier, puis exit).
 */

const RPT_MESURES = [
    'b2b_clients_count' => ['Clients pro', 'count', 'magasin'], 'avg_ticket' => ['Panier moyen', 'amount', 'magasin'],
    'transactions_count' => ['Tickets', 'count', 'magasin'], 'employee_cost_pct' => ['Personnel', 'pct', 'reseau'],
    'material_cost_pct' => ['Matière', 'pct', 'reseau'], 'shop_cost_pct' => ['Frais du magasin', 'pct', 'reseau'],
    'revenue' => ['Chiffre d’affaires', 'amount', 'reseau'], 'net_margin_pct' => ['Marge nette', 'pct', 'reseau'],
    'waste_pct' => ['Pertes', 'pct', 'reseau'],
];
const RPT_NIVEAUX = ['good' => 'atteint', 'medium' => 'moyen', 'medium_bad' => 'faible', 'bad' => 'manqué', 'no_target' => 'sans objectif', 'no_data' => 'pas de donnée'];
const RPT_SOURCES = ['admin' => 'le réseau', 'consultant' => 'le consultant', 'default' => 'par défaut'];
const RPT_JOURS_MAX = 366;

/* ── Les formes ─────────────────────────────────────────────────────────────────────────────────────────────────── */

function rptM($v): ?float { return is_numeric($v) ? round((float) $v, 2) : null; }
function rptAujourdhui(): string { return (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('Y-m-d'); }

/** Un mois « YYYY-MM » lisible et pas à venir ; null sinon. */
function rptMois($v): ?string
{
    $v = trim((string) $v);
    if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $v)) { return null; }
    return $v <= substr(rptAujourdhui(), 0, 7) ? $v : null;
}
/** Un jour lisible et pas à venir ; null sinon. */
function rptJour($v): ?string { $d = achDate($v); return $d !== null && $d <= rptAujourdhui() ? $d : null; }
/** Une période : [du, au, erreur | null] (pas à venir, du ≤ au, au plus RPT_JOURS_MAX jours). */
function rptPeriode($du, $au): array
{
    $a = achDate($du); $b = achDate($au);
    if ($a === null || $b === null) { return [null, null, 'deux dates, du… au…']; }
    if ($a > $b) { return [null, null, 'la date de début vient après celle de fin']; }
    if ($b > rptAujourdhui()) { return [null, null, 'la période ne peut pas finir dans le futur']; }
    if ((new DateTimeImmutable($a))->diff(new DateTimeImmutable($b))->days + 1 > RPT_JOURS_MAX) { return [null, null, 'une période d’au plus ' . RPT_JOURS_MAX . ' jours']; }
    return [$a, $b, null];
}

/** Le résumé des corrections (daily-summary, monthly-summary) : chaque ligne en brut, TVA, net ; par mode de remboursement. */
function rptCorrections(array $s): array
{
    $f = is_array($s['correction_financials'] ?? null) ? $s['correction_financials'] : [];
    $de = static function (string $k, ?string $tvaPlat = null, ?string $netPlat = null) use ($s, $f): array {
        return ['brut' => rptM($f['gross'][$k] ?? $s[$k] ?? null), 'tva' => rptM($f['tax'][$k] ?? ($tvaPlat !== null ? $f[$tvaPlat] ?? null : null)),
            'net' => rptM($f['net'][$k] ?? ($netPlat !== null ? $f[$netPlat] ?? null : null))];
    };
    $modes = [];
    foreach ((array) ($s['corrections_by_refund_payment_type'] ?? []) as $r) {
        if (!is_array($r)) { continue; }
        $modes[] = ['mode' => pclTexte($r['name'] ?? '') ?: (pclTexte($r['code'] ?? '') ?: 'mode n° ' . (int) ($r['id_refund_payment_type'] ?? 0)),
            'creees' => rptM($r['corrections_created'] ?? null) ?? 0.0, 'annulees' => rptM($r['corrections_cancelled_reversals'] ?? null) ?? 0.0, 'effet' => rptM($r['corrections_net_effect'] ?? null) ?? 0.0];
    }
    return ['avant' => $de('sales_before_corrections', 'tax_before_corrections', 'net_before_corrections'), 'creees' => $de('corrections_created'),
        'annulees' => $de('corrections_cancelled_reversals'), 'effet' => $de('corrections_net_effect'),
        'apres' => $de('sales_after_corrections', 'tax_after_corrections', 'net_after_corrections'),
        'nCreees' => (int) ($s['corrections_count_created'] ?? 0), 'nAnnulees' => (int) ($s['corrections_count_cancelled'] ?? 0), 'modes' => $modes];
}

/** Le résumé d'un jour ou d'un mois tel que TF Buddy le rend ; null s'il n'y en a pas (`data` vide, ou sans ventes). */
function rptResumeDe($d): ?array
{
    $s = achObjet($d);
    if ($s === null) { return null; }
    foreach (['sales_before_corrections', 'sales_after_corrections', 'correction_financials', 'corrections_created'] as $k) { if (array_key_exists($k, $s)) { return $s; } }
    return null;
}

/** Une mesure des objectifs (`targets/evaluation`) : réalisé, seuils, niveau, tendance, source. */
function rptMesure(array $m): ?array
{
    $k = pclTexte($m['metric'] ?? $m['metric_key'] ?? '');
    if ($k === '') { return null; }
    $def = RPT_MESURES[$k] ?? [pclTexte($m['label'] ?? '') ?: $k, pclTexte($m['unit'] ?? '') ?: 'count', 'reseau'];
    $t = is_array($m['target'] ?? null) ? $m['target'] : null;
    $seuils = $t !== null ? [rptM($t['t1'] ?? $t['threshold_1'] ?? null), rptM($t['t2'] ?? $t['threshold_2'] ?? null), rptM($t['t3'] ?? $t['threshold_3'] ?? null)] : null;
    if ($seuils !== null && $seuils === [null, null, null]) { $seuils = null; }
    $niv = pclTexte($m['level'] ?? '');
    $niv = isset(RPT_NIVEAUX[$niv]) ? $niv : ($seuils === null ? 'no_target' : 'no_data');
    $tr = pclTexte($m['trend'] ?? '');
    return ['cle' => $k, 'nom' => $def[0], 'unite' => in_array(pclTexte($m['unit'] ?? ''), ['pct', 'amount', 'count'], true) ? pclTexte($m['unit']) : $def[1],
        'groupe' => $def[2], 'bas' => !empty($m['lower_is_better']), 'realise' => rptM($m['realized'] ?? null), 'avant' => rptM($m['prev_realized'] ?? null),
        'tendance' => in_array($tr, ['better', 'worse', 'flat'], true) ? $tr : null, 'niveau' => $niv, 'niveauTexte' => RPT_NIVEAUX[$niv],
        'seuils' => $seuils, 'source' => RPT_SOURCES[pclTexte($m['source'] ?? '')] ?? null];
}

/* ── Les lectures ───────────────────────────────────────────────────────────────────────────────────────────────── */

/** Un refus lisible, ou la panne de TF Buddy. */
function rptRefus(array $r, string $quoi): array
{
    if (!empty($r['refus'])) { http_response_code(403); $x = pclRefusDit($r, $quoi); return ['ok' => false] + $x + ['error' => $x['texte']]; }
    http_response_code(502);
    return ['ok' => false, 'error' => 'TF Buddy ne rend pas ' . $quoi . ' (' . pclMotif($r) . ').'];
}

/** GET /dashboard/rapports/jour?date= : le résumé des corrections du jour. */
function ep_rapports_jour(int $shop): array
{
    $date = rptJour($_GET['date'] ?? '') ?? (isset($_GET['date']) ? null : rptAujourdhui());
    if ($date === null) { http_response_code(400); return ['error' => 'un jour passé ou aujourd’hui']; }
    [$d, $r] = achLire('/shops/' . $shop . '/statistics/daily-summary?date=' . $date, 30);
    $s = rptResumeDe($d);
    if ($s === null) {
        if ($d !== null) { return ['ok' => true, 'date' => $date, 'corrections' => null]; }
        return rptRefus($r, 'le résumé du jour');
    }
    return ['ok' => true, 'date' => $date, 'corrections' => rptCorrections($s)];
}

/** GET /dashboard/rapports/mois?mois=YYYY-MM : le résumé du mois, les corrections faites plus tard, les factures reportées. */
function ep_rapports_mois(int $shop): array
{
    $mois = rptMois($_GET['mois'] ?? '') ?? (isset($_GET['mois']) ? null : substr(rptAujourdhui(), 0, 7));
    if ($mois === null) { http_response_code(400); return ['error' => 'un mois passé ou ce mois-ci, AAAA-MM']; }
    $du = $mois . '-01'; $au = (new DateTimeImmutable($du))->format('Y-m-t');
    $R = achParallele([
        'resume' => '/shops/' . $shop . '/statistics/monthly-summary?' . http_build_query(['date_from' => $mois, 'date_to' => $mois]),
        'tard' => '/shops/' . $shop . '/reports/sales/original-period-later-corrections?' . http_build_query(['date_from' => $du, 'date_to' => $au]),
        'reports' => '/shops/' . $shop . '/reports/sales/monthly/invoice-period-transfers?month_year=' . $mois,
    ], 30);
    if ($R['resume'] === null && $R['tard'] === null && $R['reports'] === null) {
        [, $r] = achLire('/shops/' . $shop . '/statistics/monthly-summary?' . http_build_query(['date_from' => $mois, 'date_to' => $mois]), 30);
        return rptRefus($r, 'le résumé du mois');
    }
    $L = achListe($R['resume']);
    $s = rptResumeDe($L[0] ?? $R['resume']);
    // Les corrections faites plus tard sur les ventes de ce mois.
    $T = achObjet($R['tard']);
    $tard = null;
    if ($T !== null) {
        $S = is_array($T['summary'] ?? null) ? $T['summary'] : [];
        $tard = ['n' => (int) ($S['corrections_count'] ?? 0), 'creees' => rptM($S['created_effect']['gross'] ?? null) ?? 0.0,
            'annulees' => rptM($S['cancelled_reversals']['gross'] ?? null) ?? 0.0, 'effet' => rptM($S['current_analytic_effect']['gross'] ?? null) ?? 0.0, 'lignes' => []];
        foreach (achListe($T['items'] ?? []) as $x) {
            $tard['lignes'][] = ['id' => (int) ($x['id'] ?? 0), 'numero' => pclTexte($x['number'] ?? '') ?: 'n° ' . (int) ($x['id'] ?? 0), 'ticket' => pclTexte($x['ticket_key'] ?? '') ?: null,
                'vente' => achDate(substr((string) ($x['sale_date'] ?? ''), 0, 10)), 'correction' => achDate(substr((string) ($x['correction_date'] ?? ''), 0, 10)),
                'annulation' => achDate(substr((string) ($x['cancellation_date'] ?? ''), 0, 10)), 'creee' => rptM($x['created_effect']['gross'] ?? null) ?? 0.0,
                'annulee' => rptM($x['cancelled_reversal']['gross'] ?? null) ?? 0.0, 'effet' => rptM($x['current_analytic_effect']['gross'] ?? null) ?? 0.0];
        }
    }
    // Les factures reportées sur un autre mois (sortantes : de ce mois vers un autre ; entrantes : d'un autre vers celui-ci).
    $P = achObjet($R['reports']);
    $sens = static function ($bloc): array {
        $out = [];
        foreach (achListe(is_array($bloc) ? ($bloc['items'] ?? []) : []) as $x) {
            $out[] = ['facture' => pclTexte($x['invoice_number'] ?? $x['document_number'] ?? '') ?: 'n° ' . (int) ($x['id_invoice'] ?? 0), 'client' => pclTexte($x['client_name'] ?? '') ?: null,
                'de' => pclTexte($x['source_month'] ?? '') ?: null, 'vers' => pclTexte($x['target_month'] ?? '') ?: null, 'brut' => rptM($x['gross_value'] ?? null) ?? 0.0];
        }
        return $out;
    };
    $reports = $P === null ? null : ['sortantes' => $sens($P['outgoing'] ?? null), 'entrantes' => $sens($P['incoming'] ?? null)];
    return ['ok' => true, 'mois' => $mois, 'du' => $du, 'au' => $au, 'corrections' => is_array($s) ? rptCorrections($s) : null, 'tard' => $tard, 'reports' => $reports];
}

/** Les objectifs d'un mois : [mesures | null, réponse]. */
function rptObjectifsLus(int $shop, string $mois): array
{
    [$d, $r] = achLire('/panel/shops/' . $shop . '/targets/evaluation?' . http_build_query(['year' => (int) substr($mois, 0, 4), 'month' => (int) substr($mois, 5, 2)]), 30);
    if ($d === null) { return [null, $r]; }
    $out = [];
    foreach (achListe($d) as $m) { if (($x = rptMesure($m)) !== null) { $out[] = $x; } }
    $ordre = array_flip(array_keys(RPT_MESURES));
    usort($out, static fn ($a, $b) => ($ordre[$a['cle']] ?? 99) <=> ($ordre[$b['cle']] ?? 99));
    return [$out, $r];
}

/**
 * L'objectif de chiffre d'affaires du mois dans TF Buddy : le seuil « atteint » (t1) de la mesure `revenue`, et qui l'a
 * fixé ; null quand TF Buddy n'en a pas (pas de mesure, pas de seuil, un montant nul). Le dashboard le prend comme objectif
 * du mois (l'Objectif du jour en est la part du jour) ; sans lui, le budget du cockpit.
 */
function rptObjectifCa(array $M): ?array
{
    foreach ($M as $m) {
        if (($m['cle'] ?? '') !== 'revenue' || !is_array($m['seuils'] ?? null)) { continue; }
        $v = $m['seuils'][0] ?? null;
        return $v !== null && $v > 0 ? ['montant' => round((float) $v, 2), 'fixePar' => $m['source'] ?? null] : null;
    }
    return null;
}

/** GET /dashboard/rapports/objectifs?mois=YYYY-MM. */
function ep_rapports_objectifs(int $shop): array
{
    $mois = rptMois($_GET['mois'] ?? '') ?? (isset($_GET['mois']) ? null : substr(rptAujourdhui(), 0, 7));
    if ($mois === null) { http_response_code(400); return ['error' => 'un mois passé ou ce mois-ci, AAAA-MM']; }
    [$M, $r] = rptObjectifsLus($shop, $mois);
    if ($M === null) { return rptRefus($r, 'les objectifs du mois'); }
    $n = ['good' => 0, 'medium' => 0, 'medium_bad' => 0, 'bad' => 0, 'no_target' => 0, 'no_data' => 0];
    foreach ($M as $m) { $n[$m['niveau']]++; }
    return ['ok' => true, 'mois' => $mois, 'mesures' => $M, 'resume' => $n, 'ca' => rptObjectifCa($M)];
}

/* ── Les fichiers ───────────────────────────────────────────────────────────────────────────────────────────────── */

/** Les fichiers de TF Buddy : type → [chemin, nom, format]. Null : type inconnu ou dates refusées (l'erreur dans $err). */
function rptFichierDe(int $shop, string $type, array $Q, ?string &$err = null): ?array
{
    $err = 'document inconnu';
    $base = '/shops/' . $shop . '/reports/sales/';
    if (str_starts_with($type, 'jour-')) {
        $d = rptJour($Q['date'] ?? '');
        if ($d === null) { $err = 'un jour passé ou aujourd’hui'; return null; }
        return match ($type) {
            'jour-pdf' => [$base . 'daily/new?date=' . $d, dmFichier('Rapport-du-jour', $d), 'pdf'],
            'jour-pdf-ancien' => [$base . 'daily?date=' . $d, dmFichier('Rapport-du-jour-ancien-format', $d), 'pdf'],
            'jour-csv' => [$base . 'daily/csv?date=' . $d, 'Ventes-' . $d, 'csv'],
            'jour-caisse' => [$base . 'daily/cash-flow/csv?date=' . $d, 'Flux-de-caisse-' . $d, 'csv'],
            default => null,
        };
    }
    if (str_starts_with($type, 'mois-') || str_starts_with($type, 'reports-')) {
        $m = rptMois($Q['mois'] ?? '');
        if ($m === null) { $err = 'un mois passé ou ce mois-ci, AAAA-MM'; return null; }
        return match ($type) {
            'mois-pdf' => [$base . 'monthly/new?month_year=' . $m, dmFichier('Rapport-du-mois', $m), 'pdf'],
            'mois-pdf-ancien' => [$base . 'monthly?month_year=' . $m, dmFichier('Rapport-du-mois-ancien-format', $m), 'pdf'],
            'mois-csv' => [$base . 'monthly/csv?month_year=' . $m, 'Ventes-' . $m, 'csv'],
            'mois-caisse' => [$base . 'monthly/cash-flow/csv?year_month=' . $m, 'Flux-de-caisse-' . $m, 'csv'],
            'reports-sortantes' => [$base . 'monthly/invoice-period-transfers/document?month_year=' . $m . '&direction=out', dmFichier('Factures-reportees-sortantes', $m), 'pdf'],
            'reports-entrantes' => [$base . 'monthly/invoice-period-transfers/document?month_year=' . $m . '&direction=in', dmFichier('Factures-reportees-entrantes', $m), 'pdf'],
            default => null,
        };
    }
    if (in_array($type, ['periode-caisse', 'periode-eclate', 'marge-pdf', 'marge-csv'], true)) {
        [$du, $au, $e] = rptPeriode($Q['du'] ?? '', $Q['au'] ?? '');
        if ($e !== null) { $err = $e; return null; }
        $q = http_build_query(['date_from' => $du, 'date_to' => $au]);
        return match ($type) {
            'periode-caisse' => [$base . 'cash-flow/csv?' . $q, 'Flux-de-caisse-' . $du . '-' . $au, 'csv'],
            'periode-eclate' => [$base . 'cash-flow/splitted/csv?' . $q, 'Flux-de-caisse-eclate-' . $du . '-' . $au, 'csv'],
            'marge-pdf' => [$base . 'marge?' . $q, dmFichier('Ventes-et-marge', $du, $au), 'pdf'],
            'marge-csv' => [$base . 'marge/csv?' . $q, 'Ventes-et-marge-' . $du . '-' . $au, 'csv'],
        };
    }
    $err = 'document inconnu';
    return null;
}

/** Un CSV de TF Buddy, tel quel (ou décodé s'il vient en base64 dans du JSON) ; null s'il n'en est pas un. */
function rptCsvDe(int $code, $raw, string $type = ''): ?string
{
    if ($code !== 200 || !is_string($raw) || $raw === '') { return null; }
    $j = json_decode($raw, true);
    if (is_array($j)) {
        $b = base64_decode((string) ($j['data'] ?? $j['file'] ?? ''), true);
        return is_string($b) && $b !== '' && !str_starts_with($b, '%PDF') ? $b : null;
    }
    return str_starts_with($raw, '%PDF') || stripos($type, 'html') !== false ? null : $raw;
}

/** GET /dashboard/rapports/document?type=…&date= | mois= | du=&au= : un fichier de TF Buddy, ou les objectifs composés. */
function ep_rapports_document(): void
{
    $json = static function (int $code, string $msg): void {
        http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE); exit;
    };
    $shop = achShop();
    $type = (string) ($_GET['type'] ?? '');
    if ($shop <= 0 || !preg_match('/^[a-z-]{3,24}$/', $type)) { $json(400, 'document inconnu'); }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { $json(503, 'TF Buddy n’est pas configuré au cockpit'); }
    @set_time_limit(120);
    if ($type === 'objectifs' || $type === 'objectifs-csv') {
        $mois = rptMois($_GET['mois'] ?? '');
        if ($mois === null) { $json(400, 'un mois passé ou ce mois-ci, AAAA-MM'); }
        [$M, $r] = rptObjectifsLus($shop, $mois);
        if ($M === null) { $json(!empty($r['refus']) ? 403 : 502, 'TF Buddy ne rend pas les objectifs du mois (' . pclMotif($r) . ').'); }
        $m = dmMagasin($shop);
        if ($type === 'objectifs-csv') { rptSortieCsv(rptObjectifsCsv($M), 'Objectifs-' . dmCourt($m) . '-' . $mois); }
        dmSortie(rptDocObjectifs($M, $m, $mois), dmFichier('Objectifs', dmCourt($m), $mois), dmPied($m, 'Objectifs du mois', 'fr'), 'fr');
    }
    $err = null;
    $F = rptFichierDe($shop, $type, $_GET, $err);
    if ($F === null) { $json(400, (string) $err); }
    [$chemin, $nom, $format] = $F;
    if ($format === 'pdf') { dmOriginal($chemin, $nom); }
    $r = achBinaire($chemin);
    $csv = rptCsvDe((int) $r[0], $r[1] ?? null, (string) ($r[2] ?? ''));
    if ($csv === null) { $json((int) $r[0] === 404 ? 404 : 502, 'TF Buddy ne rend pas ce fichier (HTTP ' . (int) $r[0] . ').'); }
    rptSortieCsv($csv, $nom);
}

/** Sert un CSV, puis exit. */
function rptSortieCsv(string $csv, string $nom): void
{
    $nom = preg_replace('/[^A-Za-z0-9._-]+/', '-', $nom) ?: 'rapport';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Length: ' . strlen($csv));
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: attachment; filename="' . $nom . '.csv"');
    echo $csv;
    exit;
}

/** Une valeur d'objectif lisible. */
function rptVal(?float $v, string $u): string
{
    if ($v === null) { return '—'; }
    return match ($u) { 'pct' => number_format($v, 1, ',', "\u{202F}") . ' %', 'amount' => number_format($v, abs($v) < 1000 ? 2 : 0, ',', "\u{202F}") . ' €', default => number_format($v, 0, ',', "\u{202F}") };
}
function rptTendance(?string $t, bool $bas): string { return ['better' => 'mieux', 'worse' => 'moins bien', 'flat' => 'stable'][$t] ?? ''; }

/** Le CSV des objectifs (séparateur « ; », nombres à la virgule, comme les autres exports du dashboard). */
function rptObjectifsCsv(array $M): string
{
    $n = static fn (?float $v): string => $v === null ? '' : str_replace('.', ',', (string) $v);
    $L = [['Mesure', 'Groupe', 'Unité', 'Plus bas = mieux', 'Réalisé', 'Mois d’avant', 'Tendance', 'Seuil 1', 'Seuil 2', 'Seuil 3', 'Niveau', 'Fixé par']];
    foreach ($M as $m) {
        $s = $m['seuils'] ?? [null, null, null];
        $L[] = [$m['nom'], $m['groupe'] === 'magasin' ? 'dépend du magasin' : 'du réseau', ['pct' => '%', 'amount' => '€', 'count' => 'nombre'][$m['unite']] ?? $m['unite'],
            $m['bas'] ? 'oui' : 'non', $n($m['realise']), $n($m['avant']), rptTendance($m['tendance'], $m['bas']), $n($s[0]), $n($s[1]), $n($s[2]), $m['niveauTexte'], (string) $m['source']];
    }
    $q = static fn (string $c): string => preg_match('/[";\n\r]/', $c) ? '"' . str_replace('"', '""', $c) . '"' : $c;
    return "\u{FEFF}" . implode("\r\n", array_map(static fn ($l) => implode(';', array_map($q, $l)), $L)) . "\r\n";
}

/** Le PDF des objectifs du mois, au gabarit des documents. */
function rptDocObjectifs(array $M, array $m, string $mois): string
{
    $libMois = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'][(int) substr($mois, 5, 2) - 1] . ' ' . substr($mois, 0, 4);
    $n = ['good' => 0, 'bad' => 0, 'mid' => 0, 'sans' => 0];
    $corps = '';
    foreach (['magasin' => 'Ce qui dépend du magasin', 'reseau' => 'Ce que le réseau fixe'] as $g => $titre) {
        $L = [];
        foreach ($M as $x) {
            if ($x['groupe'] !== $g) { continue; }
            $s = $x['seuils'];
            $n[$x['niveau'] === 'good' ? 'good' : ($x['niveau'] === 'bad' ? 'bad' : (in_array($x['niveau'], ['medium', 'medium_bad'], true) ? 'mid' : 'sans'))]++;
            $L[] = [['t' => $x['nom'], 's' => $x['bas'] ? 'plus bas, c’est mieux' : ''], ['t' => rptVal($x['realise'], $x['unite']), 'b' => true],
                ['t' => $s !== null ? rptVal($s[0], $x['unite']) . ' / ' . rptVal($s[1], $x['unite']) . ' / ' . rptVal($s[2], $x['unite']) : '—'],
                ['t' => $x['niveauTexte'], 'b' => $x['niveau'] === 'good' || $x['niveau'] === 'bad'],
                ['t' => rptTendance($x['tendance'], $x['bas']), 's' => $x['avant'] !== null ? 'avant : ' . rptVal($x['avant'], $x['unite']) : '']];
        }
        if ($L === []) { continue; }
        $corps .= dmTitre($titre) . dmTable([['Mesure', ''], ['Réalisé', 'num', 26], ['Seuils', 'num', 44], ['Niveau', '', 26], ['Mois d’avant', '', 30]], $L);
    }
    $tuiles = dmTuiles([['Mois', $libMois], ['Atteints', (string) $n['good']], ['Moyens ou faibles', (string) $n['mid']], ['Manqués', (string) $n['bad']]]);
    $corps = $tuiles . ($corps !== '' ? $corps : dmNote('TF Buddy n’a pas d’objectif pour ce mois.'))
        . dmNote('Les objectifs de TF Buddy, fixés par le réseau ou le consultant ; les seuils vont du meilleur au moins bon. Le chiffre d’affaires « atteint » est l’objectif du mois du dashboard : l’Objectif du jour en est la part du jour ; sans lui, le budget du cockpit. Lus le ' . date('d/m/Y à H:i') . '.');
    return dmDoc(['type' => 'Objectifs du mois', 'refs' => dmCourt($m) . ' · ' . $libMois, 'corps' => $corps,
        'pied' => dmPied($m, 'Objectifs · ' . $libMois, 'fr'), 'titre' => 'Objectifs ' . dmCourt($m) . ' ' . $mois]);
}

/* ── Le routeur ─────────────────────────────────────────────────────────────────────────────────────────────────── */

function rptRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/dashboard/rapports/')) { return null; }
    if ($method === 'GET' && preg_match('#^/dashboard/rapports/(jour|mois|objectifs)$#', $path, $m)) {
        $shop = achShop();
        if ($shop <= 0) { return achMauvaisShop(); }
        return match ($m[1]) { 'jour' => ep_rapports_jour($shop), 'mois' => ep_rapports_mois($shop), 'objectifs' => ep_rapports_objectifs($shop) };
    }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}

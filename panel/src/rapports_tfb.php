<?php
declare(strict_types=1);

require_once __DIR__ . '/doc_magasin.php';
require_once __DIR__ . '/tfb_appel.php';   // tfaBinaire, avec son délai (04/12/2026)
require_once __DIR__ . '/rapport_ventes_fichiers.php';   // Ventes et marge : les choix, l'Excel, l'A4 en grand, jour par jour (18/12/2026)
require_once __DIR__ . '/rapport_transferts.php';   // les pages « Document de transfert » refaites au gabarit (04/12/2026)
require_once __DIR__ . '/../../shared/src/tva_ligne.php';   // le CA HT d'une ligne de ventes : TTC ÷ (1 + TVA du produit) (05/12/2026, décision 15, B)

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
 *      cockpit ne les recompose pas. Le PDF du jour au nouveau format d'abord, l'ancien format à côté (au mois, plus de
 *      lien vers l'ancien depuis le 16/12/2026 : TF Buddy y rend le même document ; `mois-pdf-ancien` reste servi) ; les CSV
 *      (ventes, flux de caisse, flux de caisse éclaté), le PDF et le CSV ventes et marge, le PDF des factures reportées.
 *      Le flux de caisse du mois, que le panel ne propose pas, est ajouté. Exception (16/12/2026) : le CSV des ventes du
 *      mois sort avec le signe de ses différés remis (rptCsvMoisSigne). Exception (04/12/2026) : les pages
 *      « Document de transfert » du PDF du mois et des factures reportées, informatives, refaites au gabarit
 *      (rapport_transferts.php), à chiffres identiques ; sinon le PDF part tel quel. Exception (05/12/2026, Sam : « refaire
 *      l'ux et fix les datas ») : « Ventes et marge » est composé au gabarit depuis les ventes par produit
 *      (`statistics/sales/product-category-groups`), PDF et CSV ; l'original de TF Buddy reste à côté (`original=1`).
 *   3. À l'écran, le résumé des corrections (avant, créées, annulées, effet net, après ; brut, TVA, net) et le détail par
 *      mode de remboursement ; au mois, les corrections faites plus tard sur ce mois et les factures reportées sur un
 *      autre mois (sortantes, entrantes). La TVA et le net sont ceux du rapport du jour, pas du résumé (rptCorrections,
 *      audit du 04/12/2026) ; au mois, le brut seul.
 *   4. Les dates sont contrôlées ici : jamais dans le futur, du ≤ au, une période d'au plus 366 jours (plusieurs routes de
 *      rapports de TF Buddy ne contrôlent rien).
 *   5. Les objectifs se lisent (`targets/evaluation`, toujours avec le mois : sans lui, TF Buddy rend 500) : chaque
 *      mesure, son réalisé, ses trois seuils, son niveau, sa tendance face au mois d'avant ; le PDF (composé au gabarit des
 *      documents, `doc_magasin.php`) et le CSV.
 *   6. Le magasin n'écrit pas ses objectifs : TF Buddy ne le permet qu'au consultant et à l'administrateur
 *      (`PUT /consultant/shops/{s}/targets`, sans version : la dernière écriture gagne). L'écran le dit.
 *   7. L'« Objectif du jour » du dashboard reste le budget du cockpit ; l'onglet Objectifs montre la cible de CA de TF
 *      Buddy, et dit d'où vient chacun.
 *
 * Le lot 4 de la reprise (04/12/2026, audit E, confort 13 et 14) : deux onglets de plus, en lecture seule.
 *   8. Réseau : le magasin face au réseau, mesure par mesure, au mois choisi (`/panel/shops/{s}/insights`) — le mien, la
 *      moyenne, le leader, le rang, l'écart ; 422 de TF Buddy = moins de trois magasins, « pas assez de données ». Le
 *      classement (`ranking`, les autres magasins par leur nom) ne sort pas du cockpit.
 *   9. Efficacité : mois par mois sur une période (cette année, ce trimestre, 12 mois, une plage de 24 mois au plus),
 *      `monthly-summary` de la période et de la même un an plus tôt (comme le panel) : tickets, CA, N-1, Δ d'un mois à
 *      l'autre, détail et B2B, webshop retrait et livraison, matière, personnel, pertes, résultat ; la valorisation du
 *      panel (CA annuel × marge nette × 4,5, et à 15 %). La position face aux objectifs n'est pas reprise : c'est
 *      l'onglet Objectifs.
 *
 * L'audit fonctionnel du 04/12/2026 (part 1, Différent et Confort ; les numéros sont ceux du rapport) :
 *   - 5, 6, 13. Réseau : les articles par ticket nommés en français, à une décimale ; un écart que l'écran arrondit à zéro
 *     n'est ni signé ni compté « moins bien » (`dec`, `ecartNul`).
 *   - 7. Les factures reportées comptées comme TF Buddy les compte (`summary` : factures, tickets, brut), pas en lignes.
 *   - 9. Une lecture du mois qui manque (corrections faites plus tard, factures reportées) dit pourquoi : refusée au compte
 *     (connecter celui du magasin) ou TF Buddy muet (rptPourquoi).
 *   - 11. Le mode de remboursement en français (RPT_REMBOURSEMENTS), pas le code brut (« CASH »).
 *   - 12. Efficacité : les pertes du total inconnues (null) quand TF Buddy ne les donne pour aucun mois, pas 0 %.
 *
 * Les données manquantes de l'Efficacité (05/12/2026, Sam : « fix all the missing datas », puis ses choix du même jour ;
 * maquette `docs/maquettes/demandes-2026-12-05/efficacite`) : quand le résumé mensuel de TF Buddy rend null (coût de
 * recette incomplet : Halle, toute l'année 2026), le cockpit lit, pour ces mois seulement, en parallèle, à chaque ouverture
 * (rien n'est gardé au cockpit) :
 *   - la matière : Σ `total_cost` ÷ Σ CA HT des lignes au coût connu de `statistics/sales/product-category-groups`
 *     (ni `cost_unknown`, ni COST_INCOMPLETE), et la part du CA hors TVA sans coût (`matiereSans`). Le CA HT d'une ligne
 *     est son TTC encaissé ÷ (1 + TVA du produit), pas son `sales_net` (rptCaHtLigne ; décision 15, variante B) ; une
 *     recette au coût de plus du double de son CA HT est à vérifier : écartée, et nommée (`matiereEcartes`, 17/12/2026) ;
 *   - les pertes : le coût de recette jeté de `products/waste` (`period_summary.total_recipe_waste_gross`, TTC, et rien
 *     d'autre : la réponse porte la fiche du magasin et ses secrets), en part du CA TTC comme le personnel ; « rien
 *     déclaré » à 0.
 * Le résultat reste celui de TF Buddy : « — » tant qu'il ne le donne pas (Sam : pas de résultat estimé par le cockpit).
 * Un mois sans vente est « pas de ventes » (ses frais fixes ne font pas un « −20 000 € ») ; `n1Ventes` dit si la période
 * d'un an plus tôt a des ventes.
 *
 * Routes (relayées par shared/public/api/index.php) : GET /dashboard/rapports/{jour, mois, objectifs, reseau,
 * efficacite, marge} et GET /dashboard/rapports/document?type=… (fichier, puis exit).
 */

/**
 * Les mesures de TF Buddy : clé → [nom, unité, groupe des objectifs, décimales d'un nombre]. Le libellé de TF Buddy suit la
 * langue de la requête, que le cockpit n'envoie pas : sans nom ici, il vient en polonais (« Śr. produktów na paragon »,
 * Réseau, novembre 2026 ; audit du 04/12/2026). Les articles par ticket : une décimale (4,46 n'est pas « 4 »).
 */
const RPT_MESURES = [
    'b2b_clients_count' => ['Clients pro', 'count', 'magasin'], 'avg_ticket' => ['Panier moyen', 'amount', 'magasin'],
    'transactions_count' => ['Tickets', 'count', 'magasin'], 'employee_cost_pct' => ['Personnel', 'pct', 'reseau'],
    'material_cost_pct' => ['Matière', 'pct', 'reseau'], 'shop_cost_pct' => ['Frais du magasin', 'pct', 'reseau'],
    'revenue' => ['Chiffre d’affaires', 'amount', 'reseau'], 'net_margin_pct' => ['Marge nette', 'pct', 'reseau'],
    'waste_pct' => ['Pertes', 'pct', 'reseau'], 'avg_products_per_transaction' => ['Articles par ticket', 'count', 'reseau', 1],
];
/**
 * Les modes de remboursement d'une correction, par code puis par numéro (ceux de TF Buddy : TFB-Panel
 * services/Sale/SalesCorrectionService.php ; les mots de Caisse › Corrections). TF Buddy rend le code, le nom vide.
 */
const RPT_REMBOURSEMENTS = ['CASH' => 'Espèces', 'CARD' => 'Carte', 'WEBSHOP' => 'Webshop'];
const RPT_REMBOURSEMENTS_N = [1 => 'Espèces', 2 => 'Carte', 15 => 'Webshop'];
const RPT_NIVEAUX = ['good' => 'atteint', 'medium' => 'moyen', 'medium_bad' => 'faible', 'bad' => 'manqué', 'no_target' => 'sans objectif', 'no_data' => 'pas de donnée'];
const RPT_SOURCES = ['admin' => 'le réseau', 'consultant' => 'le consultant', 'default' => 'par défaut'];
const RPT_JOURS_MAX = 366;
/**
 * Les délais accordés à TF Buddy (audit du 04/12/2026, bloquant 2) : un CSV de rapport (Corbais, le mois : 15 à 21 s chez
 * TF Buddy, rendu en 502 après les 30 s d'avant) ; le CSV du jour lu pour sa TVA (0,5 à 3 s), sans tenir l'écran.
 */
const RPT_DELAI_FICHIER = 120;
const RPT_DELAI_TVA_JOUR = 20;
/** Les ventes par produit d'une période (product-category-groups) : une longue période prend du temps à TF Buddy. */
const RPT_DELAI_MARGE = 60;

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

/**
 * Le résumé des corrections (daily-summary, monthly-summary) : chaque ligne en brut ; par mode de remboursement.
 *
 * La TVA et le net du résumé ne sont pas repris (audit du 04/12/2026, bloquant 3) : TF Buddy les calcule sur le TTC
 * (TTC × taux au lieu de TTC × taux / (100 + taux)), de 3,65 à 16 € de trop par jour, de 151 à 479 € par mois face au
 * rapport officiel ; le panel affiche les mêmes. Ceux des ventes avant corrections viennent du rapport du jour
 * (`$rapport`, rptTvaDuCsv) s'il porte le même brut ; après corrections, les mêmes quand les corrections ne changent pas
 * le brut ; une ligne de correction nulle vaut 0. Le reste : null, et `tvaSans` dit pourquoi — `mois` (le rapport du mois
 * met 10 à 20 s à se lire : le brut seul), `ecart` (une vente passée entre les deux lectures), `rapport` (pas rendu).
 */
function rptCorrections(array $s, ?array $rapport = null, string $sans = 'rapport'): array
{
    $f = is_array($s['correction_financials'] ?? null) ? $s['correction_financials'] : [];
    $de = static fn (string $k): array => ['brut' => rptM($f['gross'][$k] ?? $s[$k] ?? $f[$k] ?? null), 'tva' => null, 'net' => null];
    $modes = [];
    foreach ((array) ($s['corrections_by_refund_payment_type'] ?? []) as $r) {
        if (!is_array($r)) { continue; }
        $modes[] = ['mode' => rptRemboursement($r),
            'creees' => rptM($r['corrections_created'] ?? null) ?? 0.0, 'annulees' => rptM($r['corrections_cancelled_reversals'] ?? null) ?? 0.0, 'effet' => rptM($r['corrections_net_effect'] ?? null) ?? 0.0];
    }
    $L = ['avant' => $de('sales_before_corrections'), 'creees' => $de('corrections_created'), 'annulees' => $de('corrections_cancelled_reversals'),
        'effet' => $de('corrections_net_effect'), 'apres' => $de('sales_after_corrections')];
    $avant = $L['avant']['brut'];
    $tvaDe = null;
    if ($rapport !== null && $avant !== null && abs((float) $rapport['brut'] - $avant) < 0.005) {
        $tvaDe = 'rapport';
        $L['avant']['tva'] = $rapport['tva']; $L['avant']['net'] = $rapport['net'];
        if ($L['apres']['brut'] !== null && abs($L['apres']['brut'] - $avant) < 0.005) { $L['apres']['tva'] = $rapport['tva']; $L['apres']['net'] = $rapport['net']; }
        foreach (['creees', 'annulees', 'effet'] as $k) {
            if ($L[$k]['brut'] !== null && abs($L[$k]['brut']) < 0.005) { $L[$k]['tva'] = 0.0; $L[$k]['net'] = 0.0; }
        }
    } elseif ($rapport !== null) {
        $sans = 'ecart';
    }
    return $L + ['nCreees' => (int) ($s['corrections_count_created'] ?? 0), 'nAnnulees' => (int) ($s['corrections_count_cancelled'] ?? 0), 'modes' => $modes,
        'tvaDe' => $tvaDe, 'tvaSans' => $tvaDe === null ? $sans : null];
}

/**
 * La TVA et le net d'un rapport de ventes de TF Buddy, lus dans le bloc « DAILY SUMMARY » (« MONTHLY SUMMARY ») de son
 * CSV : le brut de chaque taux (`total_vat_{t}_perc_gross`), la base et la TVA comme le rapport PDF les calcule, sur la
 * somme non arrondie des taux (brut × 100 / (100 + t), brut × t / (100 + t)), arrondie à la fin. Vérifié le 04/12/2026
 * sur les vraies données, 9 jours et 6 mois des magasins 2, 3 et 4 : le « Total TVA » et le « Total HTVA » du PDF au
 * centime ; la somme des TVA déjà arrondies du CSV (`total_vat_{t}_perc_value`) s'en écarte d'un centime une fois.
 * → ['brut', 'tva', 'net'] ; null sans le bloc, ou si les taux ne retombent pas sur le brut total (un taux manquerait).
 */
function rptTvaDuCsv(string $csv): ?array
{
    $v = []; $dans = false;
    if (str_starts_with($csv, "\u{FEFF}")) { $csv = substr($csv, 3); }
    foreach (preg_split('/\r\n|\n|\r/', $csv) ?: [] as $l) {
        $l = trim($l);
        if (!$dans) { $dans = (bool) preg_match('/^"?[A-Z ]*SUMMARY"?;*$/', $l); continue; }
        $p = explode(';', $l);
        if (count($p) < 2) { continue; }
        $n = str_replace([' ', "\u{00A0}", "\u{202F}", ','], ['', '', '', '.'], trim($p[1]));
        if (is_numeric($n)) { $v[trim($p[0], ' "')] = (float) $n; }
    }
    if (!isset($v['total_gross'])) { return null; }
    $total = (int) round($v['total_gross'] * 100); $somme = 0; $tva = 0.0; $net = 0.0; $taux = 0;
    foreach ($v as $k => $x) {
        if (!preg_match('/^total_vat_(\d{1,2})_perc_gross$/', (string) $k, $m)) { continue; }
        $t = (int) $m[1]; $g = (int) round($x * 100);
        $somme += $g; $tva += $g * $t / (100 + $t); $net += $g * 100 / (100 + $t); $taux++;
    }
    if ($taux === 0 || $somme !== $total) { return null; }
    return ['brut' => $total / 100, 'tva' => round($tva) / 100, 'net' => round($net) / 100];
}

/** Le mode de remboursement en français : par code, par numéro, sinon le nom ou le code de TF Buddy. */
function rptRemboursement(array $r): string
{
    $code = strtoupper(pclTexte($r['code'] ?? ''));
    $n = (int) ($r['id_refund_payment_type'] ?? 0);
    return RPT_REMBOURSEMENTS[$code] ?? RPT_REMBOURSEMENTS_N[$n] ?? (pclTexte($r['name'] ?? '') ?: ($code !== '' ? $code : 'mode n° ' . $n));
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
    // La TVA et le net : ceux du rapport du jour, lus dans son CSV (un appel léger), pas ceux du résumé (rptCorrections).
    $f = tfaBinaire('/shops/' . $shop . '/reports/sales/daily/csv?date=' . $date, RPT_DELAI_TVA_JOUR);
    $csv = rptCsvDe((int) $f[0], $f[1] ?? null, (string) ($f[2] ?? ''));
    return ['ok' => true, 'date' => $date, 'corrections' => rptCorrections($s, $csv !== null ? rptTvaDuCsv($csv) : null)];
}

/** GET /dashboard/rapports/mois?mois=YYYY-MM : le résumé du mois, les corrections faites plus tard, les factures reportées. */
function ep_rapports_mois(int $shop): array
{
    $mois = rptMois($_GET['mois'] ?? '') ?? (isset($_GET['mois']) ? null : substr(rptAujourdhui(), 0, 7));
    if ($mois === null) { http_response_code(400); return ['error' => 'un mois passé ou ce mois-ci, AAAA-MM']; }
    $du = $mois . '-01'; $au = (new DateTimeImmutable($du))->format('Y-m-t');
    $chemins = [
        'resume' => '/shops/' . $shop . '/statistics/monthly-summary?' . http_build_query(['date_from' => $mois, 'date_to' => $mois]),
        'tard' => '/shops/' . $shop . '/reports/sales/original-period-later-corrections?' . http_build_query(['date_from' => $du, 'date_to' => $au]),
        'reports' => '/shops/' . $shop . '/reports/sales/monthly/invoice-period-transfers?month_year=' . $mois,
    ];
    $R = achParallele($chemins, 30);
    if ($R['resume'] === null && $R['tard'] === null && $R['reports'] === null) {
        [, $r] = achLire('/shops/' . $shop . '/statistics/monthly-summary?' . http_build_query(['date_from' => $mois, 'date_to' => $mois]), 30);
        return rptRefus($r, 'le résumé du mois');
    }
    // Une lecture qui manque est relue seule, pour sa réponse : refusée au compte, ou TF Buddy muet (audit du 04/12/2026, 9).
    $pourquoi = [];
    foreach (['tard', 'reports'] as $k) {
        if ($R[$k] !== null) { continue; }
        [$d, $r] = achLire($chemins[$k], 10);
        if ($d !== null) { $R[$k] = $d; } else { $pourquoi[$k] = rptPourquoi($r); }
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
    if ($reports !== null) {
        $reports['compte'] = ['sortantes' => rptReportsCompte($P['outgoing'] ?? null, $reports['sortantes']), 'entrantes' => rptReportsCompte($P['incoming'] ?? null, $reports['entrantes'])];
    }
    return ['ok' => true, 'mois' => $mois, 'du' => $du, 'au' => $au, 'corrections' => is_array($s) ? rptCorrections($s, null, 'mois') : null, 'tard' => $tard, 'reports' => $reports]
        + ($pourquoi !== [] ? ['pourquoi' => $pourquoi] : []);
}

/**
 * Les factures reportées d'un sens comptées comme TF Buddy les compte (`summary` : `invoices_count`, `transactions_count`,
 * `gross_value`, comme le panel, monthly.twig) : une facture qui couvre les ventes de plusieurs mois fait une ligne par
 * mois (magasin 3, octobre 2026 : 25 lignes, 19 factures, 40 tickets ; audit du 04/12/2026, 7). Sans `summary`, les
 * factures distinctes des lignes, les tickets inconnus.
 */
function rptReportsCompte($bloc, array $lignes): array
{
    $S = is_array($bloc) && is_array($bloc['summary'] ?? null) ? $bloc['summary'] : [];
    return ['factures' => is_numeric($S['invoices_count'] ?? null) ? (int) $S['invoices_count'] : count(array_unique(array_column($lignes, 'facture'))),
        'tickets' => is_numeric($S['transactions_count'] ?? null) ? (int) $S['transactions_count'] : null,
        'brut' => rptM($S['gross_value'] ?? null) ?? round(array_sum(array_column($lignes, 'brut')), 2)];
}

/**
 * Pourquoi TF Buddy ne rend pas une lecture (sa réponse, relue seule avec un délai court : un refus revient vite) :
 * l'accès refusé (401, 403 : `refus`, le compte du magasin connecté ou non, sa session expirée) ou TF Buddy muet (`motif`).
 */
function rptPourquoi(array $r): array
{
    $refus = !empty($r['refus']);
    return ['refus' => $refus, 'magasin' => function_exists('tfbmJeton') && tfbmJeton() !== null, 'expire' => !empty($r['magasinExpire']),
        'motif' => $refus ? null : pclMotif($r)];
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

/** GET /dashboard/rapports/objectifs?mois=YYYY-MM. */
function ep_rapports_objectifs(int $shop): array
{
    $mois = rptMois($_GET['mois'] ?? '') ?? (isset($_GET['mois']) ? null : substr(rptAujourdhui(), 0, 7));
    if ($mois === null) { http_response_code(400); return ['error' => 'un mois passé ou ce mois-ci, AAAA-MM']; }
    [$M, $r] = rptObjectifsLus($shop, $mois);
    if ($M === null) { return rptRefus($r, 'les objectifs du mois'); }
    $n = ['good' => 0, 'medium' => 0, 'medium_bad' => 0, 'bad' => 0, 'no_target' => 0, 'no_data' => 0];
    foreach ($M as $m) { $n[$m['niveau']]++; }
    return ['ok' => true, 'mois' => $mois, 'mesures' => $M, 'resume' => $n];
}

/* ── La comparaison des magasins, l'efficacité des ventes (04/12/2026, lot 4 de la reprise, confort 13 et 14) ─────── */

/** Les mesures où « plus bas, c'est mieux » (les coûts, les pertes). */
const RPT_BAS = ['employee_cost_pct', 'material_cost_pct', 'shop_cost_pct', 'waste_pct', 'waste_cost_pct'];
/** Le multiplicateur de la valorisation et la marge cible, ceux du panel (`revenue_dashboard.twig` : 4,5 et 15 %). */
const RPT_VALO_X = 4.5;
const RPT_VALO_MARGE = 0.15;
const RPT_MOIS_MAX = 24;

/**
 * L'écart à la moyenne tel que l'écran l'écrit (rapports.js, `val`) s'arrondit-il à zéro ? Un montant : au centime sous
 * 1 000 € ; un pourcentage : au dixième de point ; un nombre : à ses décimales (`$dec`, 0 par défaut).
 */
function rptEcartNul(float $ecart, string $unite, int $dec = 0): bool
{
    $d = $unite === 'pct' ? 1 : ($unite === 'amount' ? 2 : $dec);
    return round(abs($ecart), $d) == 0.0;
}

/** Une mesure de `insights`, sans le classement (les autres magasins n'en sortent pas, ni leur nom ni leur chiffre). */
function rptReseauMesure(string $k, array $m): ?array
{
    $k = pclTexte($k);
    if ($k === '' || !is_array($m)) { return null; }
    $u = pclTexte($m['unit'] ?? '');
    $unite = $u === 'currency' || $u === 'amount' ? 'amount' : ($u === 'pct' ? 'pct' : 'count');
    $bas = in_array($k, RPT_BAS, true) || !empty($m['lower_is_better']);
    $dec = (int) (RPT_MESURES[$k][3] ?? 0);
    $moi = rptM($m['your_value'] ?? null); $moy = rptM($m['network_avg'] ?? null);
    $ecart = rptM($m['delta'] ?? null) ?? ($moi !== null && $moy !== null ? round($moi - $moy, 2) : null);
    $ecartPct = is_numeric($m['delta_pct'] ?? null) ? round((float) $m['delta_pct'], 1) : ($ecart !== null && $moy ? round($ecart / abs($moy) * 100, 1) : null);
    // Un écart que l'écran arrondit à zéro (« + 0 », « + 0,0 pt ») n'est pas un écart (audit du 04/12/2026, 13).
    $nul = $ecart === null || rptEcartNul($ecart, $unite, $dec);
    return ['cle' => $k, 'nom' => (RPT_MESURES[$k][0] ?? null) ?: (pclTexte($m['label'] ?? '') ?: $k), 'unite' => $unite, 'dec' => $dec, 'bas' => $bas,
        'moi' => $moi, 'moyenne' => $moy, 'leader' => rptM($m['leader_value'] ?? null),
        'rang' => is_numeric($m['your_rank'] ?? null) ? (int) $m['your_rank'] : null, 'sur' => is_numeric($m['total_count'] ?? null) ? (int) $m['total_count'] : null,
        'ecart' => $ecart, 'ecartPct' => $ecartPct, 'ecartNul' => $ecart !== null && $nul,
        // Moins bien que la moyenne : au-dessus pour un coût, en dessous pour le reste.
        'moinsBien' => !$nul && ($bas ? $ecart > 0 : $ecart < 0)];
}

/** GET /dashboard/rapports/reseau?mois=YYYY-MM : le magasin face au réseau (`/panel/shops/{s}/insights`). */
function ep_rapports_reseau(int $shop): array
{
    $mois = rptMois($_GET['mois'] ?? '') ?? (isset($_GET['mois']) ? null : substr(rptAujourdhui(), 0, 7));
    if ($mois === null) { http_response_code(400); return ['error' => 'un mois passé ou ce mois-ci, AAAA-MM']; }
    [$d, $r] = achLire('/panel/shops/' . $shop . '/insights?' . http_build_query(['year' => (int) substr($mois, 0, 4), 'month' => (int) substr($mois, 5, 2)]), 30);
    // 422 : moins de trois magasins ont des chiffres ce mois-là ; TF Buddy ne compare pas.
    if ($d === null && (int) ($r['code'] ?? 0) === 422) { return ['ok' => true, 'mois' => $mois, 'insuffisant' => true, 'magasins' => null, 'mesures' => []]; }
    if ($d === null) { return rptRefus($r, 'la comparaison des magasins'); }
    $D = achObjet($d) ?? [];
    $M = [];
    foreach ((array) ($D['metrics'] ?? []) as $k => $m) { if (is_array($m) && ($x = rptReseauMesure((string) $k, $m)) !== null) { $M[] = $x; } }
    $ordre = array_flip(['revenue', 'transactions_count', 'avg_ticket', 'avg_products_per_transaction', 'b2b_clients_count', 'net_margin_pct', 'material_cost_pct', 'employee_cost_pct', 'shop_cost_pct', 'waste_pct']);
    usort($M, static fn ($a, $b) => ($ordre[$a['cle']] ?? 99) <=> ($ordre[$b['cle']] ?? 99));
    return ['ok' => true, 'mois' => $mois, 'insuffisant' => $M === [], 'magasins' => is_numeric($D['shop_count'] ?? null) ? (int) $D['shop_count'] : null, 'mesures' => $M];
}

/**
 * GET /dashboard/rapports/reseau/mois?du=YYYY-MM&au=YYYY-MM : la moyenne du réseau, mois par mois (12 au plus), pour le
 * graphique d'une colonne d'Efficacité (Sam, 05/12/2026 : « B, ok, a, oui »). Les `insights` de chaque mois sont lus de
 * front ; il n'en sort que `network_avg` de chaque mesure et le nombre de magasins : ni la valeur des autres, ni le
 * classement, ni un nom. Un mois que TF Buddy ne compare pas (422, moins de trois magasins) ou qui ne répond pas est
 * null : un trou dans la courbe, jamais un zéro. Rien n'est gardé au cockpit. En ligne le 05/12/2026, TF Buddy ne donne
 * la moyenne que du CA, des tickets, du panier et des articles par ticket.
 */
function ep_rapports_reseau_mois(int $shop): array
{
    $du = rptMois($_GET['du'] ?? ''); $au = rptMois($_GET['au'] ?? '');
    if ($du === null || $au === null || $du > $au) { http_response_code(400); return ['error' => 'deux mois passés ou ce mois-ci, AAAA-MM, du ≤ au']; }
    $C = [];
    for ($m = $du; $m <= $au; $m = date('Y-m', strtotime($m . '-01 +1 month'))) {
        if (count($C) >= 12) { http_response_code(400); return ['error' => 'douze mois au plus']; }
        $C[$m] = '/panel/shops/' . $shop . '/insights?' . http_build_query(['year' => (int) substr($m, 0, 4), 'month' => (int) substr($m, 5, 2)]);
    }
    $R = achParallele($C, 30);
    $out = [];
    foreach ($C as $m => $_) {
        $D = achObjet($R[$m] ?? null);
        $moy = [];
        foreach ((array) ($D['metrics'] ?? []) as $k => $x) {
            $k = pclTexte((string) $k);
            if ($k !== '' && is_array($x) && ($v = rptM($x['network_avg'] ?? null)) !== null) { $moy[$k] = $v; }
        }
        $out[$m] = $moy === [] ? null : ['magasins' => is_numeric($D['shop_count'] ?? null) ? (int) $D['shop_count'] : null, 'moyennes' => $moy];
    }
    return ['ok' => true, 'du' => $du, 'au' => $au, 'mois' => $out];
}

/** Un mois de `monthly-summary` : les chiffres de l'efficacité des ventes ; null sans période. */
function rptMoisVentes(array $r): ?array
{
    $p = substr(pclTexte($r['period'] ?? $r['month'] ?? $r['year_month'] ?? ''), 0, 7);
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $p)) { return null; }
    $apres = rptM($r['total_sales'] ?? null) ?? 0.0; $b2b = rptM($r['b2b_total_sales'] ?? null) ?? 0.0;
    // Le CA du mois est celui du rapport de caisse (le Z, avant corrections), comme Les chiffres › Mois ; sans lui, le CA
    // après corrections de TF Buddy (décisions de l'audit complet du 05/12/2026, 08).
    $f = is_array($r['correction_financials'] ?? null) ? $r['correction_financials'] : [];
    $z = rptM($f['gross']['sales_before_corrections'] ?? $r['sales_before_corrections'] ?? null);
    $ca = $z !== null && $z > 0 ? $z : $apres; $tk = (int) ($r['transactions_count'] ?? 0);
    // La TVA du résumé est « TTC × taux » (audit du 04/12/2026, bloquant 3) : ramenée à « TTC × taux ÷ (100 + taux) » sur
    // la somme du mois, TVA ÷ (1 + TVA ÷ TTC) (05/12/2026, audit complet, part 3, B9) — le hors TVA de la valorisation.
    $tvaTfb = rptM($r['total_tax'] ?? null) ?? 0.0;
    return ['mois' => $p, 'ca' => $ca, 'tva' => $apres > 0 && $tvaTfb > 0 ? round($tvaTfb * $ca / ($apres + $tvaTfb), 2) : $tvaTfb, 'tickets' => (int) ($r['transactions_count'] ?? 0),
        'ticketsJour' => rptM($r['avg_transactions_count'] ?? null), 'panier' => $tk > 0 ? round($ca / $tk, 2) : rptM($r['avg_ticket_value'] ?? null), 'produitsTicket' => rptM($r['avg_products_per_transaction'] ?? null),
        'b2b' => $b2b, 'detail' => round($ca - $b2b, 2), 'b2bTickets' => (int) ($r['b2b_transactions_count'] ?? 0), 'b2bClients' => (int) ($r['b2b_unique_clients_count'] ?? 0),
        'webRetrait' => ['n' => (int) ($r['webshop_pickup_count'] ?? 0), 'ca' => rptM($r['webshop_pickup_sales'] ?? null) ?? 0.0],
        'webLivraison' => ['n' => (int) ($r['webshop_delivery_count'] ?? 0), 'ca' => rptM($r['webshop_delivery_sales'] ?? null) ?? 0.0],
        // Le coût matière inconnu (une recette sans coût) : null, comme au panel (« — »), et la marge avec lui.
        'matiere' => ($r['material_cost'] ?? null) === null ? null : rptM($r['material_cost_share'] ?? null),
        'matiereMontant' => ($r['material_cost'] ?? null) === null ? null : rptM($r['material_cost']),
        'personnel' => rptM($r['employee_cost_share'] ?? null), 'frais' => rptM($r['shop_cost_share'] ?? null),
        'personnelMontant' => rptM($r['employee_cost'] ?? null),
        // Les frais du magasin en euros (17/12/2026, l'Année les rapporte au CA hors TVA) ; ce que les corrections ont ôté
        // au Z (négatif, 0 sans correction ou sans Z) : « 65 824,46 € » et « −61,10 € corrigés ensuite » (Gosselies, novembre 2026).
        'fraisMontant' => rptM($r['shop_cost'] ?? null), 'corrections' => $z !== null && $z > 0 ? round($apres - $z, 2) : 0.0,
        'pertes' => rptM($r['waste_cost_share'] ?? null), 'pertesMontant' => rptM($r['waste_cost'] ?? null),
        'net' => rptM($r['net_income'] ?? null), 'marge' => rptM($r['profit_margin'] ?? null)];
}

/**
 * Le taux de TVA de chaque produit au catalogue du magasin, pid → % (phTvaProduits : `tax_value_percent` de
 * products/available, la lecture déjà gardée six heures pour les Ventes par catégorie) ; [] s'il ne se lit pas.
 */
function rptTauxTva(int $shop): array
{
    if (!function_exists('phTvaProduits')) { return []; }
    try { return phTvaProduits($shop); } catch (Throwable $e) { return []; }
}

/**
 * Le CA hors TVA d'une ligne de `statistics/sales/product-category-groups` (05/12/2026, décision 15 de l'audit complet,
 * variante B) : son TTC encaissé (`sales_value`) ÷ (1 + le taux de TVA du produit) — le taux du catalogue ($taux, pid → %),
 * à défaut celui que la ligne laisse lire (tvaCaHtLigne). TF Buddy écrit la TVA « TTC × taux » : son `sales_net` est trop
 * bas (0,36 % à 6 %, 4,4 % à 21 %) et n'est repris que si aucun taux ne se lit (ou sans `sales_value`). Non arrondi.
 * C'est la règle de Vendre › Analyse (daMarge) : les deux pages disent le même CA HT.
 */
function rptCaHtLigne(array $l, array $taux = []): float
{
    $net = is_numeric($l['sales_net'] ?? null) ? (float) $l['sales_net'] : 0.0;
    $ttc = $l['sales_value'] ?? ($l['total_earning'] ?? null);
    if (!is_numeric($ttc)) { return $net; }
    $t = $taux[(int) ($l['product_id'] ?? 0)] ?? null;
    [$ht] = tvaCaHtLigne((float) $ttc, $l['sales_net'] ?? null, is_numeric($t) ? (float) $t : null);
    return $ht ?? $net;
}

/**
 * Une réponse de `statistics/sales/product-category-groups` (une ligne par produit) → {net, netConnu, cout, ecartes} : le CA
 * hors TVA de toutes les lignes (rptCaHtLigne, $taux : rptTauxTva), celui des lignes au coût connu et leur coût matière ;
 * null si ce n'est pas une réponse.
 * Un coût à vérifier (17/12/2026, Gosselies : 19 lasagnes vendues 199,50 € « coûtent » 14 330 € en avril, COMPLETE pour TF
 * Buddy) : une ligne vendue dont le coût dépasse RPT_MATIERE_DOUTEUX × son CA hors TVA sort du calcul comme une recette sans
 * coût, et son nom va dans `ecartes` (les plus gros coûts d'abord). Un produit offert (CA nul) reste compté.
 */
const RPT_MATIERE_DOUTEUX = 2.0;

function rptMatiereDe($d, array $taux = []): ?array
{
    if (!is_array($d)) { return null; }
    $net = 0.0; $netConnu = 0.0; $cout = 0.0; $ecartes = [];
    foreach (achListe($d) as $l) {
        if (!is_array($l)) { continue; }
        $n = rptCaHtLigne($l, $taux);
        $net += $n;
        $incomplet = !empty($l['cost_unknown']) || strtoupper(pclTexte($l['margin_status'] ?? '')) === 'COST_INCOMPLETE' || !is_numeric($l['total_cost'] ?? null);
        if ($incomplet) { continue; }
        $c = (float) $l['total_cost'];
        if ($n > 0 && $c > RPT_MATIERE_DOUTEUX * $n) {
            $nom = trim(pclTexte($l['product_name'] ?? '')) ?: ('produit ' . (int) ($l['product_id'] ?? 0));
            $ecartes[$nom] = ($ecartes[$nom] ?? 0.0) + $c;
            continue;
        }
        $netConnu += $n; $cout += $c;
    }
    arsort($ecartes);
    return ['net' => round($net, 2), 'netConnu' => round($netConnu, 2), 'cout' => round($cout, 2), 'ecartes' => array_keys($ecartes)];
}

/**
 * Une réponse de `products/waste` → {brut} : le coût de recette jeté (TTC) de la période, `period_summary.total_recipe_waste_gross`
 * et lui seul ; null s'il n'y est pas. TF Buddy y joint la fiche du magasin (mot de passe de la boîte, IBAN) : rien d'autre
 * n'en sort.
 */
function rptPertesDe($d): ?array
{
    $o = achObjet($d);
    $S = is_array($o['period_summary'] ?? null) ? $o['period_summary'] : null;
    return $S !== null && is_numeric($S['total_recipe_waste_gross'] ?? null) ? ['brut' => round((float) $S['total_recipe_waste_gross'], 2)] : null;
}

/** Le premier et le dernier jour lus d'un mois (aujourd'hui pour le mois en cours). */
function rptBornesMois(string $m): array
{
    $fin = (new DateTimeImmutable($m . '-01'))->format('Y-m-t');
    return [$m . '-01', min($fin, rptAujourdhui())];
}

/**
 * Ce que le résumé mensuel ne donne pas, lu dans TF Buddy en parallèle à chaque ouverture (rien n'est gardé au cockpit) :
 * $besoins mois → [matière ?, pertes ?] ; rend mois → {mat: rptMatiereDe|null, per: rptPertesDe|null}.
 */
function rptComplements(int $shop, array $besoins): array
{
    $out = []; $chemins = [];
    foreach ($besoins as $m => [$mat, $per]) {
        $out[$m] = ['mat' => null, 'per' => null];
        $q = http_build_query(array_combine(['date_from', 'date_to'], rptBornesMois($m)));
        if ($mat) { $chemins['m|' . $m] = '/shops/' . $shop . '/statistics/sales/product-category-groups?' . $q; }
        if ($per) { $chemins['p|' . $m] = '/shops/' . $shop . '/products/waste?' . $q; }
    }
    if ($chemins === []) { return $out; }
    $taux = array_filter(array_column($besoins, 0)) !== [] ? rptTauxTva($shop) : [];   // le CA HT de la matière : TTC ÷ (1 + TVA du produit)
    foreach (achParallele($chemins, 40) as $k => $d) {
        [$t, $m] = explode('|', (string) $k, 2);
        $out[$m][$t === 'm' ? 'mat' : 'per'] = $t === 'm' ? rptMatiereDe($d, $taux) : rptPertesDe($d);
        unset($d);   // la réponse brute (la fiche du magasin, avec les pertes) ne va pas plus loin
    }
    return $out;
}

/**
 * Un mois de ventes complété par le cockpit quand TF Buddy ne donne ni la matière ni les pertes : `matiereSource`,
 * `pertesSource` (« tfb » ou « cockpit ») ; `matiereSans` (la part du CA hors TVA sans coût, en %) ; `pertesRien` (rien
 * déclaré). Le résultat n'est jamais calculé ici : celui de TF Buddy, ou rien (Sam, 05/12/2026).
 */
function rptCompleter(array $x, ?array $c): array
{
    $ht = $x['ca'] - $x['tva'];
    $x['matiereSource'] = $x['matiere'] !== null ? 'tfb' : null; $x['matiereSans'] = null; $x['matiereCouvert'] = $x['matiere'] !== null ? 100.0 : null;
    $x['matiereEcartes'] = [];
    $x['pertesSource'] = $x['pertesMontant'] !== null ? 'tfb' : null; $x['pertesRien'] = false;
    $mat = $c['mat'] ?? null;
    if ($x['matiere'] === null && $mat !== null && $mat['netConnu'] > 0 && $mat['net'] > 0) {
        $x['matiere'] = round($mat['cout'] / $mat['netConnu'] * 100, 1);
        $x['matiereCouvert'] = round(min(100.0, $mat['netConnu'] / $mat['net'] * 100), 1);
        $x['matiereSans'] = round(100 - $x['matiereCouvert'], 1);
        $x['matiereMontant'] = round($mat['cout'] / $mat['netConnu'] * $ht, 2);   // pour la matière du total
        $x['matiereSource'] = 'cockpit';
        $x['matiereEcartes'] = array_slice($mat['ecartes'] ?? [], 0, 8);   // les recettes au coût à vérifier, écartées
    }
    $per = $c['per'] ?? null;
    if ($x['pertesMontant'] === null && $per !== null) {
        $x['pertesMontant'] = $per['brut']; $x['pertes'] = round($per['brut'] / $x['ca'] * 100, 1);
        $x['pertesRien'] = $per['brut'] <= 0; $x['pertesSource'] = 'cockpit';
    }
    return $x;
}

/**
 * Les commandes du webshop d'un mois, d'une réponse de `/shops/{s}/client-orders?date_from&date_to` : celles que TF Buddy
 * marque `is_webshop`, en retrait ou en livraison (`fulfilment_mode`), leur nombre et leur montant (`total_value`), sans
 * les annulées ; null si ce n'est pas une réponse. Le résumé mensuel de TF Buddy compte, lui, les tickets payés « webshop »
 * (paiement de type 15, revenue_dashboard.twig) : à Halle, 92 tickets du comptoir de mars à août 2026, avant le webshop, et
 * aucune des vraies commandes depuis septembre (Sam, 05/12/2026 : « oui », les commandes du webshop).
 *
 * @return array{retrait: array{n: int, ca: float}, livraison: array{n: int, ca: float}}|null
 */
function rptWebshopDe($d): ?array
{
    if (!is_array($d)) { return null; }
    $o = ['retrait' => ['n' => 0, 'ca' => 0.0], 'livraison' => ['n' => 0, 'ca' => 0.0]];
    foreach (achListe($d) as $c) {
        if (empty($c['is_webshop']) || preg_match('/cancel|annul|reject|refus|delete/i', (string) ($c['order_status'] ?? ''))) { continue; }
        $k = strtolower((string) ($c['fulfilment_mode'] ?? '')) === 'delivery' ? 'livraison' : 'retrait';
        $o[$k]['n']++; $o[$k]['ca'] += (float) (is_numeric($c['total_value'] ?? null) ? $c['total_value'] : 0);
    }
    foreach ($o as $k => $v) { $o[$k]['ca'] = round($v['ca'], 2); }
    return $o;
}

/** Les commandes du webshop des mois demandés, lues de front : mois → rptWebshopDe (null : pas lu). */
function rptWebshop(int $shop, array $mois): array
{
    $C = [];
    foreach ($mois as $m) { $C[$m] = '/shops/' . $shop . '/client-orders?' . http_build_query(['date_from' => $m . '-01', 'date_to' => date('Y-m-t', strtotime($m . '-01'))]); }
    $R = $C === [] ? [] : achParallele($C, 30);
    $o = [];
    foreach ($C as $m => $_) { $o[$m] = rptWebshopDe($R[$m] ?? null); }
    return $o;
}

/** Un mois décalé de n mois. */
function rptMoisPlus(string $m, int $n): string { return (new DateTimeImmutable($m . '-01'))->modify(($n >= 0 ? '+' : '') . $n . ' months')->format('Y-m'); }

/**
 * La valorisation du panel : CA annuel (moyenne des mois complets × 12) × marge nette (résultat net ÷ CA hors TVA) × 4,5 ;
 * à côté, la même à 15 % de marge. Le CA annuel est hors TVA, comme la marge (05/12/2026, audit complet, part 3, B9) : le
 * panel prend le TTC, et sa TVA « TTC × taux », la valeur en sortait gonflée d'environ 6 %. Il faut trois mois complets (le mois en cours n'en est pas un) ; un mois dont TF Buddy
 * ne connaît pas le résultat (coût matière incomplet) est laissé de côté, là où le panel renonce à toute la valorisation.
 */
function rptValorisation(array $L, string $moisEnCours): array
{
    $P = array_values(array_filter($L, static fn ($x) => $x['ca'] > 0 && $x['mois'] < $moisEnCours && ($x['net'] ?? null) !== null));
    $n = count($P);
    if ($n < 3) { return ['ok' => false, 'mois' => $n, 'raison' => 'trois mois complets au moins, au résultat connu de TF Buddy']; }
    $ca = array_sum(array_column($P, 'ca')); $ht = $ca - array_sum(array_column($P, 'tva'));
    if ($ht <= 0) { return ['ok' => false, 'mois' => $n, 'raison' => 'pas de chiffre d’affaires']; }
    $annuel = $ht / $n * 12; $marge = array_sum(array_column($P, 'net')) / $ht;
    return ['ok' => true, 'mois' => $n, 'base' => 'ht', 'caAnnuel' => round($annuel, 2), 'marge' => round($marge * 100, 1), 'valeur' => round($annuel * $marge * RPT_VALO_X, 0),
        'cible' => round($annuel * RPT_VALO_MARGE * RPT_VALO_X, 0), 'margeCible' => RPT_VALO_MARGE * 100, 'multiple' => RPT_VALO_X];
}

/**
 * GET /dashboard/rapports/efficacite?du=YYYY-MM&au=YYYY-MM : l'efficacité des ventes mois par mois (`monthly-summary` de
 * la période et de la même période un an plus tôt, comme le panel) ; la valorisation. Au plus 24 mois.
 */
function ep_rapports_efficacite(int $shop): array
{
    $ce = substr(rptAujourdhui(), 0, 7);
    $du = isset($_GET['du']) ? rptMois($_GET['du']) : substr($ce, 0, 4) . '-01';
    $au = isset($_GET['au']) ? rptMois($_GET['au']) : $ce;
    if ($du === null || $au === null) { http_response_code(400); return ['error' => 'deux mois passés ou ce mois-ci, AAAA-MM']; }
    if ($du > $au) { http_response_code(400); return ['error' => 'le mois de début vient après celui de fin']; }
    $n = ((int) substr($au, 0, 4) - (int) substr($du, 0, 4)) * 12 + (int) substr($au, 5, 2) - (int) substr($du, 5, 2) + 1;
    if ($n > RPT_MOIS_MAX) { http_response_code(400); return ['error' => 'une période d’au plus ' . RPT_MOIS_MAX . ' mois']; }
    $q = static fn (string $a, string $b): string => '/shops/' . $shop . '/statistics/monthly-summary?' . http_build_query(['date_from' => $a, 'date_to' => $b]);
    $R = achParallele(['n' => $q($du, $au), 'n1' => $q(rptMoisPlus($du, -12), rptMoisPlus($au, -12))], 40);
    if ($R['n'] === null) { [, $r] = achLire($q($du, $au), 40); return rptRefus($r, 'les ventes mois par mois'); }
    $lire = static function ($d): array { $o = []; foreach (achListe($d) as $x) { if (($m = rptMoisVentes($x)) !== null) { $o[$m['mois']] = $m; } } return $o; };
    $N = $lire($R['n']); $N1 = $R['n1'] === null ? null : $lire($R['n1']);
    // Un mois sans vente est « pas de ventes » : TF Buddy y met ses frais fixes en résultat (Halle, janvier 2026 : −20 000 €).
    $N = array_filter($N, static fn ($x) => $x['ca'] > 0 || $x['tickets'] > 0);
    // Ce que TF Buddy ne donne pas (matière, pertes), lu mois par mois, de front (05/12/2026).
    $besoins = [];
    foreach ($N as $m => $x) {
        if ($m < $du || $m > $au || $x['ca'] <= 0) { continue; }
        $b = [$x['matiere'] === null, $x['pertesMontant'] === null];
        if ($b[0] || $b[1]) { $besoins[$m] = $b; }
    }
    $C = $besoins === [] ? [] : rptComplements($shop, $besoins);
    foreach ($N as $m => $x) { if ($x['ca'] > 0) { $N[$m] = rptCompleter($x, $C[$m] ?? null); } }
    // Le webshop : ses vraies commandes, pas les tickets « paiement webshop » du résumé (05/12/2026) ; un mois pas lu : null.
    $W = rptWebshop($shop, array_values(array_filter(array_keys($N), static fn ($m) => $m >= $du && $m <= $au)));
    foreach ($W as $m => $w) { $N[$m]['webRetrait'] = $w['retrait'] ?? null; $N[$m]['webLivraison'] = $w['livraison'] ?? null; }
    $L = []; $avant = null;
    for ($m = $du; $m <= $au; $m = rptMoisPlus($m, 1)) {
        $x = $N[$m] ?? null;
        $p = $N1 === null ? null : ($N1[rptMoisPlus($m, -12)] ?? null);
        $ligne = ($x ?? ['mois' => $m, 'ca' => 0.0, 'vide' => true]) + [
            'n1' => $p !== null && $p['ca'] > 0 ? $p['ca'] : null,
            // Les tickets du même mois un an plus tôt (17/12/2026, l'Année : tickets et panier face à N-1).
            'n1Tickets' => $p !== null && $p['ca'] > 0 ? $p['tickets'] : null,
            // Le mois en cours n'est pas comparé (une partie du mois face au mois entier) : ni à N-1, ni au mois d'avant.
            'n1Pct' => $m !== $ce && $x !== null && $p !== null && $p['ca'] > 0 && $x['ca'] > 0 ? round(($x['ca'] - $p['ca']) / $p['ca'] * 100, 1) : null,
            'mmPct' => $m !== $ce && $x !== null && $avant !== null && $avant > 0 && $x['ca'] > 0 ? round(($x['ca'] - $avant) / $avant * 100, 1) : null,
            'enCours' => $m === $ce];
        $L[] = $ligne;
        $avant = $x['ca'] ?? null;
    }
    $P = array_values(array_filter($L, static fn ($x) => empty($x['vide']) && $x['ca'] > 0));
    $ca = array_sum(array_column($P, 'ca')); $tk = array_sum(array_column($P, 'tickets'));
    $caN1 = 0.0; $n1Compare = 0;
    foreach ($P as $x) { if ($x['n1Pct'] !== null) { $caN1 += $x['n1']; $n1Compare++; } }
    $caComp = array_sum(array_map(static fn ($x) => $x['n1Pct'] !== null ? $x['ca'] : 0.0, $P));
    $net = array_sum(array_map(static fn ($x) => (float) ($x['net'] ?? 0), $P)); $ht = $ca - array_sum(array_column($P, 'tva'));
    $netConnu = $P !== [] && !in_array(null, array_column($P, 'net'), true);
    // Les pertes : sur les mois où TF Buddy les donne, rapportées à leur CA ; inconnues (null) si aucun ne les donne — le
    // résumé mensuel ne les porte pas toujours, et « 0,0 % » le cachait (audit du 04/12/2026, 12).
    $PP = array_values(array_filter($P, static fn ($x) => ($x['pertesMontant'] ?? null) !== null));
    $caPP = array_sum(array_column($PP, 'ca'));
    // La matière et le personnel du total : quand chaque mois les a (la matière sur le CA hors TVA, le personnel sur le TTC).
    $matConnue = $P !== [] && !in_array(null, array_column($P, 'matiereMontant'), true);
    $empConnu = $P !== [] && !in_array(null, array_column($P, 'personnelMontant'), true);
    $webLu = $P !== [] && !in_array(null, array_column($P, 'webRetrait'), true);
    return ['ok' => true, 'du' => $du, 'au' => $au, 'mois' => $L, 'n1Lu' => $N1 !== null,
        // Une période d'un an plus tôt sans aucune vente : l'écran masque « L'an dernier » et le dit (05/12/2026).
        'n1Ventes' => $N1 !== null && array_filter($N1, static fn ($x) => $x['ca'] > 0) !== [],
        'total' => ['ca' => round($ca, 2), 'tickets' => $tk, 'panier' => $tk > 0 ? round($ca / $tk, 2) : null, 'b2b' => round(array_sum(array_column($P, 'b2b')), 2),
            'net' => $netConnu ? round($net, 2) : null, 'marge' => $netConnu && $ht > 0 ? round($net / $ht * 100, 1) : null,
            'matiere' => $matConnue && $ht > 0 ? round(array_sum(array_column($P, 'matiereMontant')) / $ht * 100, 1) : null,
            'personnel' => $empConnu && $ca > 0 ? round(array_sum(array_column($P, 'personnelMontant')) / $ca * 100, 1) : null,
            // Le total du webshop : seulement si chaque mois a été lu.
            'webRetrait' => $webLu ? array_sum(array_map(static fn ($x) => $x['webRetrait']['n'], $P)) : null, 'webLivraison' => $webLu ? array_sum(array_map(static fn ($x) => $x['webLivraison']['n'], $P)) : null,
            'webCa' => $webLu ? round(array_sum(array_map(static fn ($x) => $x['webRetrait']['ca'] + $x['webLivraison']['ca'], $P)), 2) : null,
            'pertes' => $caPP > 0 ? round(array_sum(array_column($PP, 'pertesMontant')) / $caPP * 100, 1) : null,
            'pertesMontant' => $PP !== [] ? round(array_sum(array_column($PP, 'pertesMontant')), 2) : null,
            // Face à N-1 : sur les mois que les deux années ont.
            'n1Pct' => $n1Compare > 0 && $caN1 > 0 ? round(($caComp - $caN1) / $caN1 * 100, 1) : null, 'n1Mois' => $n1Compare],
        'valorisation' => rptValorisation($L, $ce)];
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
    if (in_array($type, ['periode-caisse', 'periode-eclate', 'marge-pdf', 'marge-csv', 'marge-xlsx', 'marge-a4'], true)) {
        [$du, $au, $e] = rptPeriode($Q['du'] ?? '', $Q['au'] ?? '');
        if ($e !== null) { $err = $e; return null; }
        $q = http_build_query(['date_from' => $du, 'date_to' => $au]);
        return match ($type) {
            'periode-caisse' => [$base . 'cash-flow/csv?' . $q, 'Flux-de-caisse-' . $du . '-' . $au, 'csv'],
            'periode-eclate' => [$base . 'cash-flow/splitted/csv?' . $q, 'Flux-de-caisse-eclate-' . $du . '-' . $au, 'csv'],
            'marge-pdf' => [$base . 'marge?' . $q, dmFichier('Ventes-et-marge', $du, $au), 'pdf'],
            'marge-csv' => [$base . 'marge/csv?' . $q, 'Ventes-et-marge-' . $du . '-' . $au, 'csv'],
            // composés au cockpit seulement (18/12/2026, rapport_ventes_fichiers.php) : pas d'original de TF Buddy
            'marge-xlsx' => ['', 'Ventes-et-marge-' . $du . '-' . $au, 'xlsx'],
            'marge-a4' => ['', 'Ventes-et-marge-' . $du . '-' . $au . '-A4', 'pdf'],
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

/**
 * Le CSV des ventes du mois, le signe des différés remis (16/12/2026, Sam : « corriger au dashboard » ;
 * `panel/docs/maquettes/rapport-mois-csv`). TF Buddy écrit `total_deferral_gross` en négatif sur les lignes des jours,
 * alors que son PDF et le bloc « MONTHLY SUMMARY » du même fichier le disent positif. Une ligne de jour dont les différés
 * sont négatifs les reprend en positif SEULEMENT si les paiements + les différés retombent alors sur `total_gross` au
 * centime ; sinon elle part telle quelle. Rien d'autre ne change : l'en-tête, les autres colonnes, le format des nombres,
 * les fins de ligne, le bloc du mois. Le jour où TF Buddy corrige son fichier, plus rien n'est touché.
 */
function rptCsvMoisSigne(string $csv): string
{
    $L = explode("\n", $csv);
    $tete = explode(';', rtrim(preg_replace('/^\xEF\xBB\xBF/', '', $L[0]), "\r"));
    $col = array_flip($tete);
    if (!isset($col['ticket_date'], $col['total_gross'], $col['total_deferral_gross'])) { return $csv; }
    $horsPaiement = ['ticket_date', 'total_vat_6_perc_gross', 'total_vat_21_perc_gross', 'total_invoice_gross', 'total_gross', 'total_deferral_gross'];
    $paiements = array_values(array_filter($tete, static fn($c) => str_ends_with($c, '_gross') && !in_array($c, $horsPaiement, true)));
    if ($paiements === []) { return $csv; }
    $nb = static function (string $s): ?int {   // en centimes ; null si ce n'est pas un montant
        $s = str_replace([' ', "\u{00A0}", "\u{202F}"], '', $s);
        return preg_match('/^-?\d+(?:,\d{1,2})?$/', $s) ? (int) round((float) str_replace(',', '.', $s) * 100) : null;
    };
    for ($i = 1, $n = count($L); $i < $n; $i++) {
        $cr = str_ends_with($L[$i], "\r") ? "\r" : '';
        $c = explode(';', rtrim($L[$i], "\r"));
        if (count($c) !== count($tete) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $c[$col['ticket_date']])) { continue; }
        $dif = $nb($c[$col['total_deferral_gross']]);
        $tot = $nb($c[$col['total_gross']]);
        if ($dif === null || $tot === null || $dif >= 0) { continue; }
        $pay = 0;
        foreach ($paiements as $p) { $v = $nb($c[$col[$p]]); if ($v === null) { continue 2; } $pay += $v; }
        if ($pay - $dif !== $tot) { continue; }   // le signe inversé ne retombe pas sur le total : on ne touche pas
        $c[$col['total_deferral_gross']] = ltrim(trim($c[$col['total_deferral_gross']]), '-');
        $L[$i] = implode(';', $c) . $cr;
    }
    return implode("\n", $L);
}

/** GET /dashboard/rapports/document?type=…&date= | mois= | du=&au= : un fichier de TF Buddy, ou les objectifs composés. */
function ep_rapports_document(): void
{
    $json = static function (int $code, string $msg): void {
        http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE); exit;
    };
    $shop = achShop();
    $type = (string) ($_GET['type'] ?? '');
    if ($shop <= 0 || !preg_match('/^[a-z0-9-]{3,24}$/', $type)) { $json(400, 'document inconnu'); }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { $json(503, 'TF Buddy n’est pas configuré au cockpit'); }
    @set_time_limit(300);   // un CSV : deux essais de RPT_DELAI_FICHIER au plus (le compte du magasin, puis le cockpit)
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
    // Ventes et marge (05/12/2026) : composé depuis les ventes par produit ; `original=1`, ou TF Buddy sans ventes lisibles,
    // sert son fichier tel quel, sous le nom du composé, sans suffixe (A2 et décision 12 de l'audit complet).
    // 18/12/2026 (Sam : « Coder avec les recos ») : le CSV, l'Excel et l'A4 en grand suivent les choix (`choix`, `jour`,
    // `prix`) et portent les jetés (rvfServir) ; le PDF reste la somme de la période, filtrée par les choix. Un CSV sans
    // ventes lisibles, demandé par un onglet pas rechargé (sans option), garde le repli sur l'original de TF Buddy.
    if (str_starts_with($type, 'marge-')) {
        [$du, $au] = rptPeriode($_GET['du'] ?? '', $_GET['au'] ?? '');
        $m = dmMagasin($shop);
        $nom = dmFichier('Ventes-et-marge', dmCourt($m), $du, $au);
        if ($type === 'marge-xlsx' || $type === 'marge-a4' || ($type === 'marge-csv' && empty($_GET['original']))) {
            $e = rvfServir($shop, $type, $du, $au, $_GET);
            $ancien = $type === 'marge-csv' && !isset($_GET['choix']) && !isset($_GET['jour']) && !isset($_GET['prix']);
            if (!$ancien) { $json($e[0], $e[1]); }
        }
        if ($type === 'marge-pdf' && empty($_GET['original'])) {
            $choix = rvfChoix($_GET['choix'] ?? null);
            [$V] = rptMargeLue($shop, $du, $au, rvfChoixVide($choix) ? null : $choix);
            if ($V !== null) {
                $texte = rvfChoixVide($choix) ? null : rvfChoixTexte($choix, rptMargeNoms($V));
                dmSortie(rptDocMarge($V, $m, $du, $au, $texte), $nom, dmPied($m, 'Ventes et marge', 'fr'), 'fr');
            }
        }
    }
    // Le rapport du mois et les factures reportées : les pages « Document de transfert » de TF Buddy refaites au gabarit
    // (04/12/2026, Sam : « B, code-le et mets en ligne » ; rapport_transferts.php). Le reste part tel quel.
    if ($format === 'pdf') { dmOriginal($chemin, $nom, in_array($type, ['mois-pdf', 'reports-sortantes', 'reports-entrantes'], true) ? 'rtrRefaire' : null); }
    [$csv, $echec] = rptCsvLu($chemin);
    if ($csv === null) { $json($echec[0], $echec[1]); }
    if ($type === 'mois-csv') { $csv = rptCsvMoisSigne($csv); }   // le signe des différés (16/12/2026)
    rptSortieCsv($csv, $nom);
}

/**
 * Un CSV de rapport de TF Buddy : [csv, null], ou [null, [code HTTP, message]]. Il peut demander 15 à 21 s à TF Buddy
 * (Corbais, le mois ; audit du 04/12/2026, bloquant 2) : RPT_DELAI_FICHIER. Sans réponse dans ce délai (code 0), le dire
 * en clair plutôt que « HTTP 0 ».
 */
function rptCsvLu(string $chemin): array
{
    $r = tfaBinaire($chemin, RPT_DELAI_FICHIER);
    $csv = rptCsvDe((int) $r[0], $r[1] ?? null, (string) ($r[2] ?? ''));
    if ($csv !== null) { return [$csv, null]; }
    if ((int) $r[0] === 0) { return [null, [504, 'TF Buddy met trop de temps à rendre ce fichier, réessayez.']]; }
    return [null, [(int) $r[0] === 404 ? 404 : 502, 'TF Buddy ne rend pas ce fichier (HTTP ' . (int) $r[0] . ').']];
}

/** Sert un CSV sous un nom nettoyé, puis exit (dmCsvSortie). */
function rptSortieCsv(string $csv, string $nom): void
{
    dmCsvSortie($csv, preg_replace('/[^A-Za-z0-9._-]+/', '-', $nom) ?: 'rapport');
}

/** Une valeur d'objectif lisible. */
function rptVal(?float $v, string $u): string
{
    if ($v === null) { return '—'; }
    // U+00A0 : Gotham n'a pas l'espace fine U+202F, le PDF la prenait dans Inter (05/12/2026, audit complet, part 4, D2).
    return match ($u) { 'pct' => number_format($v, 1, ',', "\u{00A0}") . ' %', 'amount' => number_format($v, abs($v) < 1000 ? 2 : 0, ',', "\u{00A0}") . ' €', default => number_format($v, 0, ',', "\u{00A0}") };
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
        . dmNote('Les objectifs de TF Buddy, fixés par le réseau ou le consultant ; les seuils vont du meilleur au moins bon. L’« Objectif du jour » du dashboard est le budget du cockpit, pas cette cible. Lus le ' . date('d/m/Y à H:i') . '.');
    return dmDoc(['type' => 'Objectifs du mois', 'refs' => dmCourt($m) . ' · ' . $libMois, 'corps' => $corps,
        'pied' => dmPied($m, 'Objectifs · ' . $libMois, 'fr'), 'titre' => 'Objectifs ' . dmCourt($m) . ' ' . $mois]);
}

/* ── Ventes et marge (05/12/2026) ───────────────────────────────────────────────────────────────────────────────── */

/*
 * Sam, 05/12/2026 : « refaire l'ux et fix les datas » (Rapports › Ventes et marge). Le PDF de TF Buddy colle « 262145 » à
 * chaque nombre, laisse « financial_summary » et la ligne « NET · LEGACY_RECIPE_COST… », vide le coût et la marge de son
 * résumé, écrit les % à 8 décimales et garde dans la marge d'un groupe les produits sans coût (lectures réelles du
 * 05/12/2026, Halle). La même matière se lit en JSON : `GET /shops/{s}/statistics/sales/product-category-groups`, une
 * ligne par produit (le CA HT de l'original est son `sales_net`). Ici :
 *   - CA HT = le TTC encaissé (`sales_value`) ÷ (1 + TVA du produit), jamais `sales_net` (rptCaHtLigne ; 05/12/2026,
 *     décision 15, variante B : TF Buddy écrit la TVA « TTC × taux », son hors TVA est trop bas). Le total HT ne retombe
 *     donc plus sur celui de l'original de TF Buddy : c'est voulu, et c'est le CA HT de Vendre › Analyse ;
 *   - coût matière HT = `total_cost` (déjà hors TVA) ; marge = CA − coût ; marge % = marge ÷ CA ; chaque ligne
 *     arrondie au cent, les totaux sont la somme des lignes (le document s'additionne), les % à une décimale ;
 *   - un produit au coût inconnu (`cost_unknown` = 1, `margin_status` COST_INCOMPLETE, ou un coût de 0) compte dans le CA
 *     et dans les quantités, pas dans le coût ni la marge : coût, marge et marge % d'un total portent sur les seuls produits
 *     au coût connu ; la part du CA au coût inconnu est dite à côté (la règle de l'Analyse, apCondense) ;
 *   - lu avec le compte du magasin, sinon celui du cockpit (achLire), comme les autres lectures de cette page.
 */

/** Un total : quantités et CA de tout ; coût, marge et marge % des seuls produits au coût connu ; le CA au coût inconnu. */
function rptMargeTotal(array $P): array
{
    $t = ['qte' => 0.0, 'ca' => 0.0, 'caConnu' => 0.0, 'cout' => 0.0, 'caInconnu' => 0.0, 'n' => 0, 'nInconnu' => 0];
    foreach ($P as $p) {
        $t['qte'] += $p['qte']; $t['ca'] += $p['ca']; $t['n']++;
        if ($p['cout'] === null) { $t['caInconnu'] += $p['ca']; $t['nInconnu']++; continue; }
        $t['caConnu'] += $p['ca']; $t['cout'] += $p['cout'];
    }
    foreach (['qte' => 3, 'ca' => 2, 'caConnu' => 2, 'cout' => 2, 'caInconnu' => 2] as $k => $d) { $t[$k] = round($t[$k], $d); }
    $connu = $t['n'] > $t['nInconnu'];
    $t['marge'] = $connu ? round($t['caConnu'] - $t['cout'], 2) : null;
    $t['pct'] = $connu && $t['caConnu'] > 0 ? round(($t['caConnu'] - $t['cout']) / $t['caConnu'] * 100, 1) : null;
    $t['partInconnu'] = $t['ca'] > 0 ? round($t['caInconnu'] / $t['ca'] * 100, 1) : null;
    if (!$connu) { $t['cout'] = null; }
    return $t;
}

/**
 * Une ligne de product-category-groups → [id, secteur, groupe, cat, nom, qte, ca, cout, marge, pct] (18/12/2026 : le
 * secteur et le n° du produit en plus, pour les choix et les fichiers de rapport_ventes_fichiers.php) ; null hors d'une
 * ligne de produit. CA HT = rptCaHtLigne ; coût inconnu = `cost_unknown`, COST_INCOMPLETE ou un coût de 0.
 */
function rptMargeLigne($l, array $taux = []): ?array
{
    if (!is_array($l) || !isset($l['product_id'])) { return null; }
    $ca = round(rptCaHtLigne($l, $taux), 2); $cout = round((float) ($l['total_cost'] ?? 0), 2);
    $statut = strtoupper(trim((string) ($l['margin_status'] ?? '')));
    $inconnu = !empty($l['cost_unknown']) || $statut === 'COST_INCOMPLETE' || $cout <= 0;
    $nom = trim((string) ($l['product_name'] ?? '')) ?: 'Produit ' . (int) $l['product_id'];
    $portion = trim((string) ($l['product_portion_label'] ?? ''));
    return ['id' => (int) $l['product_id'], 'secteur' => trim((string) ($l['sector_name'] ?? '')) ?: RVF_SANS_SECTEUR,
        'groupe' => trim((string) ($l['group_name'] ?? '')) ?: 'Sans groupe', 'cat' => trim((string) ($l['category_name'] ?? '')) ?: 'Sans catégorie',
        'nom' => $portion !== '' ? $nom . ' · ' . $portion : $nom, 'qte' => round((float) ($l['sold_qty'] ?? 0), 3), 'ca' => $ca,
        'cout' => $inconnu ? null : $cout, 'marge' => $inconnu ? null : round($ca - $cout, 2), 'pct' => $inconnu || $ca <= 0 ? null : round(($ca - $cout) / $ca * 100, 1)];
}

/** Les lignes d'une réponse product-category-groups (rptMargeLigne) ; null si ce n'est pas une liste de ventes. */
function rptMargeLignes($d, array $taux = []): ?array
{
    if (!is_array($d)) { return null; }
    $L = array_is_list($d) ? $d : (is_array($d['data'] ?? null) && array_is_list($d['data']) ? $d['data'] : null);
    if ($L === null) { return null; }
    return array_values(array_filter(array_map(static fn ($l) => rptMargeLigne($l, $taux), $L)));
}

/**
 * Une réponse product-category-groups → ['resume' => total, 'groupes' => [[nom, tot, categories => [[nom, tot, produits]]]]],
 * groupes, catégories et produits du plus gros CA au plus petit ; null si ce n'est pas une liste de ventes.
 * $taux : le taux de TVA de chaque produit au catalogue (rptTauxTva), pour le CA HT (rptCaHtLigne).
 */
function rptMargeDe($d, array $taux = [], ?array $choix = null): ?array
{
    $L = rptMargeLignes($d, $taux);
    if ($L === null) { return null; }
    $G = [];
    foreach ($L as $p) {
        if ($choix !== null && !rvfGarde($p, $choix)) { continue; }   // les choix de l'écran (18/12/2026, rapport_ventes_fichiers.php)
        $G[$p['groupe']][$p['cat']][] = $p;
    }
    $parCa = static fn (array $a, array $b): int => $b['tot']['ca'] <=> $a['tot']['ca'] ?: strcmp($a['nom'], $b['nom']);
    $groupes = []; $tous = [];
    foreach ($G as $g => $C) {
        $cats = [];
        foreach ($C as $c => $P) {
            usort($P, static fn ($a, $b) => $b['ca'] <=> $a['ca'] ?: strcmp($a['nom'], $b['nom']));
            $cats[] = ['nom' => $c, 'tot' => rptMargeTotal($P), 'produits' => $P];
            array_push($tous, ...$P);
        }
        usort($cats, $parCa);
        $groupes[] = ['nom' => $g, 'tot' => rptMargeTotal(array_merge(...array_column($cats, 'produits'))), 'categories' => $cats];
    }
    usort($groupes, $parCa);
    return ['resume' => rptMargeTotal($tous), 'groupes' => $groupes];
}

/** Les ventes par produit d'une période, lues dans TF Buddy : [ventes | null, réponse] ; $choix : rvfChoix (null : tout). */
function rptMargeLue(int $shop, string $du, string $au, ?array $choix = null): array
{
    [$d, $r] = achLire('/shops/' . $shop . '/statistics/sales/product-category-groups?' . http_build_query(['date_from' => $du, 'date_to' => $au]), RPT_DELAI_MARGE);
    return [$d === null ? null : rptMargeDe($d, rptTauxTva($shop), $choix), $r];
}

/** Les produits de rptMargeDe, à plat : [{id, secteur, groupe, cat, nom, qte, ca, cout}] (l'écran en fait ses choix). */
function rptMargeProduits(array $V): array
{
    $P = [];
    foreach ($V['groupes'] as $g) {
        foreach ($g['categories'] as $c) {
            foreach ($c['produits'] as $p) {
                $P[] = ['id' => $p['id'], 'secteur' => $p['secteur'], 'groupe' => $p['groupe'], 'cat' => $p['cat'], 'nom' => $p['nom'], 'qte' => $p['qte'], 'ca' => $p['ca'], 'cout' => $p['cout']];
            }
        }
    }
    return $P;
}

/** n° → nom des produits de rptMargeDe (pour dire les choix). */
function rptMargeNoms(array $V): array
{
    $N = [];
    foreach (rptMargeProduits($V) as $p) { $N[$p['id']] ??= $p['nom']; }
    return $N;
}

/** GET /dashboard/rapports/marge?du=&au= : le résumé et les catégories (les produits sont dans le PDF). */
function ep_rapports_marge(int $shop): array
{
    [$du, $au, $e] = rptPeriode($_GET['du'] ?? '', $_GET['au'] ?? '');
    if ($e !== null) { http_response_code(400); return ['error' => $e]; }
    [$V, $r] = rptMargeLue($shop, $du, $au);
    if ($V === null) {
        if ((int) ($r['code'] ?? 0) >= 200 && (int) ($r['code'] ?? 0) < 300) { http_response_code(502); return ['ok' => false, 'error' => 'TF Buddy rend les ventes sous une forme inattendue.']; }
        return rptRefus($r, 'les ventes de la période');
    }
    // `produits` et `joursMax` (18/12/2026) : l'écran filtre et recompte lui-même (secteurs, catégories, produits), sans
    // relire TF Buddy ; `resume` et `groupes` (tout) restent pour un onglet pas rechargé.
    return ['ok' => true, 'du' => $du, 'au' => $au, 'resume' => $V['resume'],
        'groupes' => array_map(static fn ($g) => ['nom' => $g['nom'], 'tot' => $g['tot'],
            'categories' => array_map(static fn ($c) => ['nom' => $c['nom'], 'tot' => $c['tot']], $g['categories'])], $V['groupes']),
        'produits' => rptMargeProduits($V), 'joursMax' => RVF_JOURS_MAX, 'sansSecteur' => RVF_SANS_SECTEUR];
}

/** « du 01/12/2026 au 05/12/2026 », ou « le 05/12/2026 ». */
function rptMargePeriode(string $du, string $au): string { return $du === $au ? 'le ' . dmDate($du) : 'du ' . dmDate($du) . ' au ' . dmDate($au); }

/** Le PDF « Ventes et marge » au gabarit des documents : le résumé, puis par groupe, catégorie et produit. */
function rptDocMarge(array $V, array $m, string $du, string $au, ?string $choix = null): string
{
    $R = $V['resume'];
    $eur = static fn (?float $v): string => $v === null ? '—' : dmEur($v);
    $tuiles = dmTuiles([['CA HT', dmEur($R['ca'])],
        ['Coût matière', $eur($R['cout']), null, $R['caInconnu'] > 0 && $R['cout'] !== null ? 'sur ' . dmEur($R['caConnu']) . ' de CA' : ''],
        ['Marge', $eur($R['marge'])], ['Marge %', dmPct($R['pct'])],
        ['Coût inconnu', dmEur($R['caInconnu']), $R['caInconnu'] > 0 ? 'att' : null,
            $R['nInconnu'] > 0 ? dmPct($R['partInconnu']) . ' du CA · ' . $R['nInconnu'] . ' ' . ($R['nInconnu'] > 1 ? 'produits' : 'produit') : '']]);
    $cols = [['Produit', ''], ['Qté', 'num', 16], ['CA HT', 'num', 26], ['Coût', 'num', 26], ['Marge', 'num', 26], ['Marge %', 'num', 18]];
    $chiffres = static function (array $t) use ($eur): array {
        return [dmQ($t['qte']), dmEur($t['ca']), $t['cout'] === null ? ['t' => 'coût inconnu', 'c' => 'att'] : $eur($t['cout']),
            $t['marge'] === null ? ['t' => '—', 'c' => 'mut'] : $eur($t['marge']), $t['pct'] === null ? ['t' => '—', 'c' => 'mut'] : dmPct($t['pct'])];
    };
    $corps = '';
    foreach ($V['groupes'] as $g) {
        $L = [];
        foreach ($g['categories'] as $c) {
            if (count($g['categories']) > 1) { $L[] = ['groupe' => $c['nom'], 'droite' => $chiffres($c['tot'])]; }
            foreach ($c['produits'] as $p) {
                $L[] = [$p['nom'], dmQ($p['qte']), dmEur($p['ca']), $p['cout'] === null ? ['t' => 'coût inconnu', 'c' => 'att'] : dmEur($p['cout']),
                    $p['marge'] === null ? ['t' => '—', 'c' => 'mut'] : dmEur($p['marge']), $p['pct'] === null ? ['t' => '—', 'c' => 'mut'] : dmPct($p['pct'])];
            }
        }
        $t = $chiffres($g['tot']);
        $L[] = ['total' => array_merge(['Total ' . $g['nom']], $t)];
        $corps .= dmTitre(count($g['categories']) > 1 ? $g['nom'] : $g['nom'] . ' · ' . $g['categories'][0]['nom']) . dmTable($cols, $L);
    }
    $lu = (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('d/m/Y à H:i');
    $corps = ($choix !== null ? dmNote($choix) : '') . $tuiles . ($corps !== '' ? $corps : dmNote($choix !== null ? 'Aucune vente sur la période pour ces choix.' : 'Aucune vente sur la période.'))
        . dmNote('Coût, marge et marge % sur les seuls produits au coût connu ; un produit au coût inconnu compte dans le CA, pas dans la marge. CA hors TVA : le TTC encaissé ÷ (1 + la TVA du produit). Ventes de TF Buddy lues le ' . $lu . '.');
    return dmDoc(['type' => 'Ventes et marge', 'refs' => dmCourt($m) . ' · ' . rptMargePeriode($du, $au), 'corps' => $corps,
        'pied' => dmPied($m, 'Ventes et marge · ' . rptMargePeriode($du, $au), 'fr'), 'titre' => 'Ventes et marge ' . dmCourt($m) . ' ' . $du . ' ' . $au]);
}

/** Le CSV « Ventes et marge » (dmCsv : « ; », virgule décimale), une ligne par produit ; puis exit. */
function rptMargeCsv(array $V, string $nom): void
{
    $L = [];
    foreach ($V['groupes'] as $g) {
        foreach ($g['categories'] as $c) {
            foreach ($c['produits'] as $p) {
                $L[] = [$g['nom'], $c['nom'], $p['nom'], $p['qte'], $p['ca'], $p['cout'], $p['marge'], $p['pct'], $p['cout'] === null ? 'non' : 'oui'];
            }
        }
    }
    dmCsv($nom, ['Groupe', 'Catégorie', 'Produit', 'Quantité', 'CA HT', 'Coût matière', 'Marge', 'Marge %', 'Coût connu'], $L);
}

/* ── Le routeur ─────────────────────────────────────────────────────────────────────────────────────────────────── */

function rptRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/dashboard/rapports/')) { return null; }
    if ($method === 'GET' && preg_match('#^/dashboard/rapports/(jour|mois|objectifs|reseau|reseau/mois|efficacite|marge)$#', $path, $m)) {
        $shop = achShop();
        if ($shop <= 0) { return achMauvaisShop(); }
        return match ($m[1]) { 'jour' => ep_rapports_jour($shop), 'mois' => ep_rapports_mois($shop), 'objectifs' => ep_rapports_objectifs($shop),
            'reseau' => ep_rapports_reseau($shop), 'reseau/mois' => ep_rapports_reseau_mois($shop), 'efficacite' => ep_rapports_efficacite($shop), 'marge' => ep_rapports_marge($shop) };
    }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}

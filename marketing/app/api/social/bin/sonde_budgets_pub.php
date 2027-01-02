<?php
declare(strict_types=1);

/**
 * Sonde (LECTURE SEULE) : les budgets et les dépenses publicitaires sur une période, chez Meta et chez Google Ads.
 *
 * Demande de Sam (01/01/2027), en complément de sonde_posts_periode.php : « récupère aussi les budgets des pubs ».
 * Lancée sur le serveur par .github/workflows/sonde-budgets-pub.yml, sur la copie déployée de l'API Social
 * (/var/www/social). Rien n'est écrit : que des lectures (GET chez Meta, googleAds:search chez Google, qui est une
 * requête de lecture malgré son POST). Aucun jeton n'est affiché.
 *
 * Les montants sortent dans la DEVISE DU COMPTE, telle que la plateforme la rend — aucune conversion n'est faite
 * ici : le compte Meta du réseau est facturé en zlotys, et inventer un taux fausserait le total.
 *
 *   php sonde_budgets_pub.php <dossier de l'API Social> <depuis AAAA-MM-JJ> <jusque AAAA-MM-JJ>
 */
[, $dir, $depuis, $jusque] = $argv + [null, '/var/www/social', '2026-09-01', '2026-12-31'];
require rtrim($dir, '/') . '/src/api.php';

$sur = static fn (string $m): string => (string) preg_replace('/(access_token=|EAA|ya29\.)[^\s&"]+/', '$1***', $m);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $depuis) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $jusque)) { echo "Dates illisibles\n"; exit(2); }
$plage = json_encode(['since' => $depuis, 'until' => $jusque]);
$mt = static fn ($v, int $d = 2): string => number_format((float) $v, $d, ',', ' ');
$lig = static function (array $c, array $l): string {
    $o = '';
    foreach ($c as $i => $w) { $o .= str_pad(mb_substr((string) ($l[$i] ?? ''), 0, $w), $w + 2); }
    return rtrim($o);
};

echo "Période : {$depuis} → {$jusque}\n";

/* ═══════════════════════════ META ═══════════════════════════ */
echo "\n================ META — LES COMPTES PUBLICITAIRES ================\n";
$comptes = [];
try {
    $comptes = socGraphTout('me/adaccounts', ['fields' => 'id,account_id,name,account_status,currency,business{id,name}', 'limit' => 100]);
} catch (Throwable $e) { echo '  Meta : ' . $sur($e->getMessage()) . "\n"; }
if (!$comptes) { echo "  aucun compte publicitaire accessible\n"; }
foreach ($comptes as $c) {
    echo '  ' . ($c['id'] ?? '?') . ' · ' . ($c['name'] ?? '(sans nom)') . ' · ' . ($c['currency'] ?? '?')
        . ' · statut ' . ($c['account_status'] ?? '?') . ' · business ' . ($c['business']['name'] ?? '—') . "\n";
}

$parMois = [];   // mois => [devise => montant]
foreach ($comptes as $c) {
    $act = (string) ($c['id'] ?? '');
    if ($act === '') { continue; }
    $nom = (string) ($c['name'] ?? $act);
    echo "\n================ META — {$nom} · DÉPENSE PAR MOIS ================\n";
    try {
        $r = Meta::call('GET', $act . '/insights', ['fields' => 'spend,impressions,reach,clicks,account_currency',
            'time_range' => $plage, 'time_increment' => 'monthly', 'level' => 'account', 'limit' => 100]);
        $rows = (array) ($r['data'] ?? []);
        if (!$rows) { echo "  aucune dépense sur la période\n"; }
        $col = [12, 14, 14, 12, 10];
        if ($rows) { echo '  ' . $lig($col, ['Mois', 'Dépense', 'Impressions', 'Portée', 'Clics']) . "\n"; }
        $s = 0.0; $dev = '';
        foreach ($rows as $x) {
            $dev = (string) ($x['account_currency'] ?? $c['currency'] ?? '');
            $s += (float) ($x['spend'] ?? 0);
            $parMois[substr((string) $x['date_start'], 0, 7)][$dev] = ($parMois[substr((string) $x['date_start'], 0, 7)][$dev] ?? 0) + (float) ($x['spend'] ?? 0);
            echo '  ' . $lig($col, [substr((string) $x['date_start'], 0, 7), $mt($x['spend'] ?? 0) . ' ' . $dev,
                $mt($x['impressions'] ?? 0, 0), $mt($x['reach'] ?? 0, 0), $mt($x['clicks'] ?? 0, 0)]) . "\n";
            echo "PUBMOIS\t{$nom}\t" . substr((string) $x['date_start'], 0, 7) . "\t" . ($x['spend'] ?? 0) . "\t{$dev}\t"
                . ($x['impressions'] ?? 0) . "\t" . ($x['reach'] ?? 0) . "\t" . ($x['clicks'] ?? 0) . "\n";
        }
        if ($rows) { echo '  ' . $lig($col, ['TOTAL', $mt($s) . ' ' . $dev, '', '', '']) . "\n"; }
    } catch (Throwable $e) { echo '  refus : ' . $sur($e->getMessage()) . "\n"; }

    echo "\n---- {$nom} · par campagne ----\n";
    try {
        $rows = socGraphTout($act . '/insights', ['fields' => 'campaign_name,spend,impressions,clicks,account_currency',
            'time_range' => $plage, 'level' => 'campaign', 'limit' => 200]);
        usort($rows, static fn ($x, $y) => (float) ($y['spend'] ?? 0) <=> (float) ($x['spend'] ?? 0));
        if (!$rows) { echo "  aucune campagne avec dépense\n"; }
        foreach ($rows as $x) {
            echo '  ' . str_pad($mt($x['spend'] ?? 0) . ' ' . ($x['account_currency'] ?? ''), 16, ' ', STR_PAD_LEFT)
                . '  ' . mb_substr((string) ($x['campaign_name'] ?? '?'), 0, 60) . "\n";
        }
    } catch (Throwable $e) { echo '  refus : ' . $sur($e->getMessage()) . "\n"; }

    echo "\n---- {$nom} · budgets réglés sur les campagnes ----\n";
    try {
        $cps = socGraphTout($act . '/campaigns', ['fields' => 'name,status,effective_status,objective,daily_budget,lifetime_budget,start_time,stop_time', 'limit' => 200]);
        $vus = 0;
        foreach ($cps as $x) {
            $dj = isset($x['daily_budget']) ? (float) $x['daily_budget'] / 100 : null;
            $dv = isset($x['lifetime_budget']) ? (float) $x['lifetime_budget'] / 100 : null;
            if ($dj === null && $dv === null) { continue; }
            $vus++;
            echo '  ' . str_pad((string) ($x['status'] ?? '?'), 10) . ' '
                . ($dj !== null ? $mt($dj) . '/jour' : $mt((float) $dv) . ' au total') . '  ·  '
                . mb_substr((string) ($x['name'] ?? '?'), 0, 55)
                . '  (' . substr((string) ($x['start_time'] ?? ''), 0, 10) . ' → ' . (substr((string) ($x['stop_time'] ?? ''), 0, 10) ?: 'sans fin') . ")\n";
        }
        if (!$vus) { echo "  aucune campagne ne porte de budget (budget réglé au niveau des ensembles)\n"; }
    } catch (Throwable $e) { echo '  refus : ' . $sur($e->getMessage()) . "\n"; }
}

if ($parMois) {
    echo "\n================ META — TOTAL DU RÉSEAU, PAR MOIS ================\n";
    ksort($parMois);
    foreach ($parMois as $m => $par) {
        foreach ($par as $dev => $v) { echo '  ' . $m . '   ' . str_pad($mt($v) . ' ' . $dev, 18, ' ', STR_PAD_LEFT) . "\n"; }
    }
}

/* ═══════════════════════════ GOOGLE ADS ═══════════════════════════ */
echo "\n================ GOOGLE ADS — DÉPENSE PAR MOIS ================\n";
try {
    if (!class_exists('GoogleApi')) { throw new RuntimeException('le module Google n’est pas chargé ici'); }
    $v = GoogleApi::config()['adsVersion'] ?? 'v18';
    $l = GoogleApi::call('GET', 'https://googleads.googleapis.com/' . $v . '/customers:listAccessibleCustomers');
    $clients = (array) ($l['resourceNames'] ?? []);
    if (!$clients) { echo "  aucun compte Google Ads accessible\n"; }
    foreach ($clients as $rn) {
        $id = preg_replace('/\D/', '', (string) $rn);
        echo "\n  ---- compte {$id} ----\n";
        $gaql = "SELECT segments.month, metrics.cost_micros, metrics.impressions, metrics.clicks "
              . "FROM customer WHERE segments.date BETWEEN '{$depuis}' AND '{$jusque}'";
        $rows = GoogleApi::ads($id, $gaql);
        $agg = [];
        foreach ($rows as $x) {
            $m = substr((string) ($x['segments']['month'] ?? ''), 0, 7);
            $agg[$m]['c'] = ($agg[$m]['c'] ?? 0) + (float) ($x['metrics']['costMicros'] ?? $x['metrics']['cost_micros'] ?? 0) / 1e6;
            $agg[$m]['i'] = ($agg[$m]['i'] ?? 0) + (int) ($x['metrics']['impressions'] ?? 0);
            $agg[$m]['k'] = ($agg[$m]['k'] ?? 0) + (int) ($x['metrics']['clicks'] ?? 0);
        }
        ksort($agg);
        if (!$agg) { echo "    aucune dépense sur la période\n"; }
        $t = 0.0;
        foreach ($agg as $m => $x) {
            $t += $x['c'];
            echo '    ' . $m . '   ' . str_pad($mt($x['c']), 12, ' ', STR_PAD_LEFT)
                . '   ' . str_pad($mt($x['i'], 0), 12, ' ', STR_PAD_LEFT) . ' impressions   '
                . str_pad($mt($x['k'], 0), 8, ' ', STR_PAD_LEFT) . " clics\n";
            echo "GOOGMOIS\t{$id}\t{$m}\t" . round($x['c'], 2) . "\t" . $x['i'] . "\t" . $x['k'] . "\n";
        }
        if ($agg) { echo '    TOTAL ' . $mt($t) . " (devise du compte)\n"; }
    }
} catch (Throwable $e) {
    echo '  non lisible : ' . $sur($e->getMessage()) . "\n";
    echo "  (Google Ads demande un jeton développeur ; le module note qu'il n'en a plus depuis le 09/09/2026.)\n";
}

echo "\n================ COMMENT LIRE CES MONTANTS ================\n";
echo "  Les montants sont dans la DEVISE DU COMPTE, telle que la plateforme la rend. Aucune conversion\n";
echo "  n'est faite ici : le compte Meta du réseau est facturé en zlotys, et appliquer un taux inventé\n";
echo "  fausserait le total. La devise est écrite à côté de chaque montant.\n";

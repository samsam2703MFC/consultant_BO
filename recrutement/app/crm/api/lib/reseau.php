<?php
declare(strict_types=1);

/*
 * Développement → Réseau (client, 1er nov. 2026 : « un sous-menu Réseau : au-dessus une carte avec
 * les codes postaux des magasins ouverts, en ouverture, en recherche ; en dessous un tableau en trois
 * sections — magasin, code postal, CA potentiel, CA N-3, N-2, N-1, cette année, franchisé depuis ;
 * cette section servira aussi d'annexe pour le DIP » — maquette A pour l'écran, C pour l'annexe 6).
 *
 * TOUT est déduit, rien ne se saisit ici :
 *  · Ouverts      = les boutiques « Ouvert » du Cockpit (`/stores`), leur CA mensuel (`/stores/perf`)
 *                   additionné par année civile ; « cette année » = les mois CLOS de l'année ; la date
 *                   d'ouverture (`opened`) donne « depuis » ; franchise lue dans `shops.is_franchise`.
 *  · En ouverture = les emplacements attribués (candidat retenu) ou qui ont un countdown, pas encore
 *                   ouverts au Cockpit ; la date d'ouverture vient du countdown.
 *  · En recherche = les emplacements actifs restants, avec leurs candidats en cours.
 *  · CA potentiel = le CA plan du dossier d'implantation, sinon le CA saisi sur l'emplacement.
 * Une boutique ouverte est reliée à son emplacement par la ville (« Hannut » = « Hannut — Place … »).
 */

/** Ville comparable : minuscules, sans accents, avant « — » / « - » / « , ». */
function reseau_ville(string $v): string
{
    $v = preg_split('/\s+[—–-]\s+|,/u', trim($v))[0] ?? '';
    $v = mb_strtolower(trim($v));
    $t = @iconv('UTF-8', 'ASCII//TRANSLIT', $v);
    return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $t !== false ? $t : $v));
}

/** « 640 k€ », « 1,2 M€ », « 640 000 € » → euros (la lecture de Générer). */
function reseau_montant(?string $txt): float
{
    $t = mb_strtolower(trim((string) $txt));
    if ($t === '' || !preg_match('/\d[\d\s.,]*/u', $t, $m)) return 0.0;
    $n = preg_replace('/\s/u', '', $m[0]);
    if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $n)) $n = str_replace(['.', ','], ['', '.'], $n);
    else $n = str_replace(',', '.', $n);
    $v = (float) $n;
    if (preg_match('/\d\s*k/u', $t)) $v *= 1000;
    elseif (preg_match('/\d\s*(m€|m\b|million)/u', $t)) $v *= 1e6;
    return $v;
}

function reseau_annexe_reglage(): array
{
    $r = json_decode((string) (setting('reseau_annexe') ?? ''), true);
    return ['ouverture' => !is_array($r) || !array_key_exists('ouverture', $r) || !empty($r['ouverture']),
            'recherche' => is_array($r) && !empty($r['recherche'])];
}

function reseau_vue(bool $frais = false): array
{
    $e1 = $e2 = null;
    $stores = nl_cockpit_get('/stores', $e1, $frais, 8);
    $perf = nl_cockpit_get('/stores/perf', $e2, $frais, 30);
    $pdo = db();

    // Table `shops` du Cockpit (même serveur) : franchise et, si elle en a un, le code postal.
    $shops = [];
    try {
        $cols = array_map(fn ($c) => (string) $c['Field'], $pdo->query('SHOW COLUMNS FROM shops')->fetchAll());
        $colCp = null;
        foreach (['postal_code', 'postcode', 'zip', 'zipcode', 'zip_code', 'cp', 'code_postal'] as $c) if (in_array($c, $cols, true)) { $colCp = $c; break; }
        $sel = 'id' . (in_array('is_franchise', $cols, true) ? ', is_franchise' : '') . ($colCp ? ", $colCp AS cp" : '');
        foreach ($pdo->query("SELECT $sel FROM shops") as $r) {
            $shops[(string) $r['id']] = ['fr' => isset($r['is_franchise']) ? (int) $r['is_franchise'] === 1 : null, 'cp' => trim((string) ($r['cp'] ?? ''))];
        }
    } catch (Throwable $e) { /* pas de table shops ici : franchise inconnue, CP par l'emplacement ou la ville */ }

    opp_ensure_market_columns();
    $opps = $pdo->query('SELECT id, city, spot, postal_code, revenue, archived, assigned_candidate_id FROM crm_cd_opportunities ORDER BY position, id')->fetchAll();
    $caPlan = [];
    try {
        foreach ($pdo->query('SELECT crm_loc_opp_id AS o, MAX(crm_loc_ca_annuel_plan) AS ca FROM crm_loc WHERE crm_loc_opp_id IS NOT NULL GROUP BY crm_loc_opp_id') as $r) {
            if ((float) $r['ca'] > 0) $caPlan[(int) $r['o']] = (float) $r['ca'];
        }
    } catch (Throwable $e) {}
    $cdn = [];
    try {
        foreach ($pdo->query('SELECT id, opp_id, prospect, ouverture FROM crm_cdn_projets WHERE archive = 0 AND opp_id IS NOT NULL') as $r) $cdn[(int) $r['opp_id']] = $r;
    } catch (Throwable $e) {}
    $cands = [];
    try {
        foreach ($pdo->query('SELECT opp_id, COUNT(*) AS n, MAX(stage_idx) AS etape FROM crm_candidates WHERE closed = 0 AND opp_id IS NOT NULL GROUP BY opp_id') as $r) $cands[(int) $r['opp_id']] = ['n' => (int) $r['n'], 'etape' => (int) $r['etape']];
    } catch (Throwable $e) {}
    $nomsRetenus = [];
    $ids = array_values(array_filter(array_map(fn ($o) => (int) ($o['assigned_candidate_id'] ?? 0), $opps)));
    if ($ids) {
        try {
            $q = $pdo->query('SELECT id, name FROM crm_candidates WHERE id IN (' . implode(',', $ids) . ')');
            foreach ($q as $r) $nomsRetenus[(int) $r['id']] = (string) $r['name'];
        } catch (Throwable $e) {}
    }
    $nbEtapes = 0;
    try { $nbEtapes = (int) $pdo->query('SELECT COUNT(*) FROM crm_stages')->fetchColumn(); } catch (Throwable $e) {}
    $potentiel = fn (array $o): ?float => $caPlan[(int) $o['id']] ?? (reseau_montant($o['revenue'] ?? '') ?: null);
    $libelle = fn (array $o): string => trim((string) $o['city']) . (trim((string) ($o['spot'] ?? '')) !== '' ? ' — ' . trim((string) $o['spot']) : '');

    // CA par boutique et par année civile ; le mois en cours n'est pas clos (il ferait croire à une chute).
    $an = (int) date('Y');
    $moisClos = (int) date('n') - 1;               // mois clos de l'année en cours
    $annees = [$an - 3, $an - 2, $an - 1];
    $ca = [];                                       // storeId => [annee => ca] ; ytd ; ytdRef
    foreach (is_array($perf) ? $perf : [] as $r) {
        if (!is_array($r) || !isset($r['storeId'], $r['annee'], $r['mois'])) continue;
        $v = (float) ($r['ca'] ?? 0);
        if ($v <= 0) continue;
        $id = (string) $r['storeId']; $a = (int) $r['annee']; $m = (int) $r['mois'];
        if ($a === $an && $m > $moisClos) continue;
        if (in_array($a, $annees, true)) $ca[$id]['ans'][$a] = ($ca[$id]['ans'][$a] ?? 0) + $v;
        if ($a === $an) $ca[$id]['ytd'] = ($ca[$id]['ytd'] ?? 0) + $v;
        if ($a === $an - 1 && $m <= $moisClos) $ca[$id]['ytdRef'] = ($ca[$id]['ytdRef'] ?? 0) + $v;
    }

    $oppParVille = [];
    foreach ($opps as $o) { $k = reseau_ville((string) $o['city']); if ($k !== '') $oppParVille[$k][] = $o; }
    $oppsOuverts = [];
    $ouverts = [];
    foreach (is_array($stores) ? $stores : [] as $s) {
        if (!is_array($s) || ($s['status'] ?? '') !== 'Ouvert') continue;
        $id = (string) ($s['id'] ?? '');
        $ville = (string) ($s['zone'] ?? '');
        $o = null;
        foreach ($oppParVille[reseau_ville($ville)] ?? [] as $c) { if ($o === null || !empty($c['assigned_candidate_id'])) $o = $c; }
        if ($o) $oppsOuverts[(int) $o['id']] = true;
        $sh = $shops[$id] ?? ['fr' => null, 'cp' => ''];
        $ouvert = trim((string) ($s['opened'] ?? ''));
        $ouverts[] = [
            'id' => $id, 'nom' => (string) ($s['nom'] ?? $ville), 'ville' => $ville,
            'cp' => $sh['cp'] !== '' ? $sh['cp'] : trim((string) ($o['postal_code'] ?? '')),
            'oppId' => $o ? (int) $o['id'] : null, 'potentiel' => $o ? $potentiel($o) : null,
            'ans' => array_map(fn ($a) => isset($ca[$id]['ans'][$a]) ? round($ca[$id]['ans'][$a]) : null, array_combine($annees, $annees)),
            'ytd' => isset($ca[$id]['ytd']) ? round($ca[$id]['ytd']) : null,
            'ytdRef' => isset($ca[$id]['ytdRef']) ? round($ca[$id]['ytdRef']) : null,
            'depuis' => preg_match('/^(\d{4})/', $ouvert, $m) ? (int) $m[1] : null, 'ouvertLe' => $ouvert,
            'franchise' => $sh['fr'], 'exploitant' => (string) ($s['fr'] ?? ''),
        ];
    }
    usort($ouverts, fn ($a, $b) => [$a['depuis'] ?? 9999, $a['nom']] <=> [$b['depuis'] ?? 9999, $b['nom']]);

    $ouverture = $recherche = [];
    foreach ($opps as $o) {
        $id = (int) $o['id'];
        if (isset($oppsOuverts[$id])) continue;
        $c = $cdn[$id] ?? null;
        $retenu = (int) ($o['assigned_candidate_id'] ?? 0);
        $base = ['oppId' => $id, 'nom' => $libelle($o), 'ville' => trim((string) $o['city']), 'cp' => trim((string) ($o['postal_code'] ?? '')), 'potentiel' => $potentiel($o)];
        if ($retenu || $c) {
            $ouverture[] = $base + ['candidat' => $retenu ? ($nomsRetenus[$retenu] ?? '') : (string) ($c['prospect'] ?? ''),
                'ouverture' => $c && !empty($c['ouverture']) ? (string) $c['ouverture'] : null, 'countdownId' => $c ? (int) $c['id'] : null];
        } elseif ((int) $o['archived'] === 0) {
            $recherche[] = $base + ['candidats' => $cands[$id]['n'] ?? 0, 'etape' => isset($cands[$id]) ? $cands[$id]['etape'] + 1 : null];
        }
    }
    usort($ouverture, fn ($a, $b) => [$a['ouverture'] ?? '9999', $a['nom']] <=> [$b['ouverture'] ?? '9999', $b['nom']]);
    usort($recherche, fn ($a, $b) => [-($a['etape'] ?? 0), $a['nom']] <=> [-($b['etape'] ?? 0), $b['nom']]);

    return ['ok' => true, 'cockpit' => is_array($stores), 'erreur' => $e1 ?: $e2, 'annees' => $annees, 'annee' => $an, 'moisClos' => $moisClos,
        'nbEtapes' => $nbEtapes, 'franchiseLue' => (bool) $shops, 'ouverts' => $ouverts, 'ouverture' => $ouverture, 'recherche' => $recherche,
        'annexe' => reseau_annexe_reglage(), 'lu' => date('Y-m-d H:i:s')];
}

function reseau_route(string $method, string $path): ?array
{
    if ($method === 'GET' && $path === '/reseau') return reseau_vue(!empty($_GET['frais']));
    if ($method === 'PUT' && $path === '/reseau/annexe') {
        $b = body();
        $r = reseau_annexe_reglage();
        foreach (['ouverture', 'recherche'] as $k) if (array_key_exists($k, $b)) $r[$k] = !empty($b[$k]);
        setting_put('reseau_annexe', (string) json_encode($r));
        audit_log('reseau_annexe', 'reseau', 'annexe 6', $r);
        return ['ok' => true, 'annexe' => $r];
    }
    return null;
}

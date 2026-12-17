<?php
declare(strict_types=1);

/*
 * Le message d'une campagne pour le community manager des magasins (voie 4), lu ou écrit au Marketing en ligne
 * (16/12/2026, Sam : « Remplis le message de la campagne galette dans le Marketing »).
 *
 * Tourne sur le serveur du cockpit, par son client du Marketing (marketingAppel, jeton de service : niveau du réseau).
 *   php -- /var/www/consulant_bo <ordre en base64 JSON> < marketing/tools/campagne_message.php
 * L'ordre (marketing/tools/campagne_message.json) :
 *   {"mode": "lire", "cherche": "galette|rois"}            — les campagnes dont le nom correspond, et leur message ;
 *   {"mode": "ecrire", "id": 24, "dire": "…", "eviter": "…"} — PATCH /campaigns/{id} des seuls champs donnés
 *                                                             (cm_say, cm_avoid), relu avant et après ; "type": "fetes"
 *                                                             change le type (code de campaignTypes, 17/12/2026).
 *   {"mode": "creer", "campagne": {…}, "produits": ["Galette Frangipane"], "depuis": 24, "effacer": [24, …]}
 *     — crée la campagne (POST /campaigns, toutes les boutiques du Marketing reliées ; les produits de l'offre repris,
 *     par leur libellé exact, de l'offre de la campagne « depuis », avec leur référence du catalogue), la relit, puis
 *     SEULEMENT si elle est relue comme demandée, efface les campagnes listées (DELETE /campaigns/{id}, définitif).
 *     Une campagne du même nom déjà là n'est pas recréée (elle est reprise).
 *   {"mode": "promotions"} — les promotions de TF Buddy telles que le Marketing les lit (GET /erp-promotions, lecture
 *     seule), en JSON entre « ==JSON== » et « ==FIN== ».
 *   {"mode": "brut", "chemins": ["/campaigns/26/draft", …]} — des lectures (GET seulement, chemins du module), la
 *     réponse de chacune entre « ==BRUT <chemin>== » et « ==FIN== » (pour les maquettes).
 *   {"mode": "relier", "id": 26, "essai": false} — relie à la campagne les promotions de TF Buddy que propose l'étape
 *     Offre (17/12/2026, Sam : « Relie les promotions à la campagne galette ») : la règle de l'écran
 *     (OfferErpPromotions.tsx) — actives, sur un produit de l'offre (sku_ref « erp-N »), pas finies avant la campagne ni
 *     commencées après —, ajoutées à celles déjà reliées. PATCH /campaigns/{id} {erp_promotions} seul, puis relu.
 *     `essai` : dit ce qui serait relié, n'écrit rien. `ajouter` [{family, erpId}] : reliées aussi, même hors de la règle
 *     de l'écran (17/12/2026, Sam : « Relie aussi la précommande à la campagne galette » ; elle finit avant la campagne) ;
 *     elles doivent exister chez TF Buddy.
 * Rien d'autre n'est écrit. Sortie 0 : fait ; 1 : refusé ou relu différent ; 2 : rien n'a pu être lu.
 */

$dir = rtrim((string) ($argv[1] ?? '/var/www/consulant_bo'), '/');
$ordre = json_decode((string) base64_decode((string) ($argv[2] ?? ''), true), true);
if (!is_array($ordre) || !in_array($ordre['mode'] ?? '', ['lire', 'ecrire', 'creer', 'promotions', 'brut', 'relier'], true)) { echo "ARRÊT : ordre illisible.\n"; exit(2); }

$index = "$dir/shared/public/api/index.php";
if (!is_file($index)) { echo "ARRÊT : $index introuvable.\n"; exit(2); }
$_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['REQUEST_URI'] = '/outil';
preg_match_all("#^\s*require(?:_once)?\s+__DIR__\s*\.\s*'([^']+)'\s*;#m", (string) file_get_contents($index), $m);
foreach ($m[1] as $rel) { require_once dirname($index) . $rel; }
if (!function_exists('marketingAppel')) { echo "ARRÊT : marketingAppel absent.\n"; exit(2); }

$court = static fn ($v, int $n = 400): string => mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $v)), 0, $n);
$fiche = static function (int $id) use ($court): ?array {
    $r = marketingAppel('GET', '/campaigns/' . $id);
    if ($r['code'] !== 200 || !is_array($r['corps'])) { echo "  fiche $id : HTTP {$r['code']} " . ($r['erreur'] ?? '') . "\n"; return null; }
    $c = $r['corps'];
    echo "  n° $id « " . $court($c['name'] ?? '', 120) . " » · " . ($c['scope'] ?? '?') . ' · ' . ($c['status_label'] ?? $c['status_code'] ?? '?')
        . ' · du ' . ($c['starts_on'] ?? '?') . ' au ' . ($c['ends_on'] ?? '?') . "\n";
    echo '    dire   : ' . (array_key_exists('cm_say', $c) ? ($c['cm_say'] === null || $c['cm_say'] === '' ? '(vide)' : '« ' . $c['cm_say'] . ' »') : '(champ absent)') . "\n";
    echo '    éviter : ' . (array_key_exists('cm_avoid', $c) ? ($c['cm_avoid'] === null || $c['cm_avoid'] === '' ? '(vide)' : '« ' . $c['cm_avoid'] . ' »') : '(champ absent)') . "\n";
    foreach (['tone' => 'ton', 'agency_note' => 'note', 'client_target' => 'cible'] as $k => $l) {
        if (($c[$k] ?? '') !== '' && !is_array($c[$k])) { echo "    $l : " . $court($c[$k], 300) . "\n"; }
    }
    $items = is_array($c['offer']['items'] ?? null) ? $c['offer']['items'] : [];
    $noms = array_map(static fn ($i) => is_array($i) ? $court($i['label'] ?? $i['catalog_name'] ?? '', 60) : '', $items);
    echo '    offre : ' . ($noms !== [] ? implode(', ', array_slice(array_filter($noms), 0, 15)) : '(aucun produit)') . "\n";
    echo '    boutiques : ' . (is_array($c['shops'] ?? null) ? count($c['shops']) : '?') . "\n";
    echo '    type : ' . ($c['type_label'] ?? '?') . ' (n° ' . ($c['type_id'] ?? '?') . ")\n";
    return $c;
};

if ($ordre['mode'] === 'lire') {
    $r = marketingAppel('GET', '/campaigns');
    if ($r['code'] !== 200 || !is_array($r['corps'])) { echo "ARRÊT : liste HTTP {$r['code']} " . ($r['erreur'] ?? '') . "\n"; exit(2); }
    $motif = '/' . str_replace('/', '\/', (string) ($ordre['cherche'] ?? 'galette|rois|driekoning|frangipane')) . '/iu';
    $liste = array_values(array_filter($r['corps'], static fn ($c) => is_array($c) && preg_match($motif, (string) ($c['name'] ?? ''))));
    echo '== Campagnes : ' . count($r['corps']) . ' au Marketing, ' . count($liste) . " dont le nom correspond ==\n";
    foreach ($liste as $c) { $fiche((int) $c['id']); }
    if ($liste === []) {
        echo "  Aucune. Toutes les campagnes :\n";
        foreach ($r['corps'] as $c) { if (is_array($c)) { echo '    n° ' . ($c['id'] ?? '?') . ' « ' . $court($c['name'] ?? '', 100) . ' » · ' . ($c['status_code'] ?? '?') . ' · ' . ($c['starts_on'] ?? '') . ' → ' . ($c['ends_on'] ?? '') . "\n"; } }
    }
    exit(0);
}

if ($ordre['mode'] === 'brut') {
    foreach ((array) ($ordre['chemins'] ?? []) as $chemin) {
        if (!is_string($chemin) || !preg_match('#^/[a-z0-9/_\-?=&]+$#i', $chemin)) { echo "chemin refusé\n"; continue; }
        $r = marketingAppel('GET', $chemin);
        echo "==BRUT $chemin {$r['code']}==\n" . json_encode($r['brut'] ?? null, JSON_UNESCAPED_UNICODE) . "\n==FIN==\n";
    }
    exit(0);
}

// Un appel direct au Marketing (même adresse, même jeton que marketingAppel), au délai de 110 s : la lecture des
// promotions et leur résolution au lien demandent plus que les 15 s de marketingAppel.
$direct = static function (string $methode, string $chemin, ?array $corps = null): array {
    $base = (string) (setting('marketingApi') ?: '/marketing/api/v1/marketing');
    $url = preg_match('#^https?://#', $base) ? $base : 'http://127.0.0.1' . $base;
    $jeton = trim((string) @file_get_contents((string) (setting('marketingServiceTokenFile') ?: '/var/www/private/marketing/service-token')));
    $ch = curl_init($url . $chemin);
    $h = ['Accept: application/json', 'X-Marketing-Service: ' . $jeton];
    $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 110, CURLOPT_CUSTOMREQUEST => $methode];
    if ($corps !== null) { $h[] = 'Content-Type: application/json'; $o[CURLOPT_POSTFIELDS] = json_encode($corps, JSON_UNESCAPED_UNICODE); }
    curl_setopt_array($ch, $o + [CURLOPT_HTTPHEADER => $h]);
    $brut = curl_exec($ch);
    $j = json_decode((string) $brut, true);
    return ['code' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE), 'erreur' => curl_error($ch) ?: null, 'brut' => $j, 'texte' => is_string($brut) ? $brut : ''];
};

if ($ordre['mode'] === 'relier') {
    $id = (int) ($ordre['id'] ?? 0);
    $essai = !empty($ordre['essai']);
    if ($id <= 0) { echo "ARRÊT : id manquant.\n"; exit(2); }
    echo "== Avant ==\n";
    $c = $fiche($id);
    if ($c === null) { exit(2); }
    $deja = array_values(array_filter((array) ($c['erp_promotions'] ?? []), 'is_array'));
    echo '    déjà reliées : ' . ($deja === [] ? 'aucune' : implode(', ', array_map(static fn ($p) => $p['family'] . '-' . $p['erpId'] . ' « ' . $p['name'] . ' »', $deja))) . "\n";
    $items = array_map(static fn ($i) => (int) ($i['offer_item_id'] ?? 0), (array) ($c['offer']['items'] ?? []));
    $cat = marketingAppel('GET', '/offer-items');
    if ($cat['code'] !== 200 || !is_array($cat['corps'])) { echo "ARRÊT : catalogue HTTP {$cat['code']}\n"; exit(2); }
    $erpOffre = [];
    foreach ($cat['corps'] as $x) {
        if (is_array($x) && in_array((int) ($x['id'] ?? 0), $items, true) && preg_match('/^erp-(\d+)$/', (string) ($x['sku_ref'] ?? ''), $mm)) {
            $erpOffre[(int) $mm[1]] = (string) ($x['name'] ?? '');
        }
    }
    echo '    produits ERP de l\'offre : ' . ($erpOffre === [] ? 'aucun' : implode(', ', array_map(static fn ($k, $v) => "$v ($k)", array_keys($erpOffre), $erpOffre))) . "\n";
    $t0 = microtime(true);
    $pr = $direct('GET', '/erp-promotions?perPage=100');
    echo sprintf("== Promotions de TF Buddy : HTTP %d, %.1f s, %s lues ==\n", $pr['code'], microtime(true) - $t0, $pr['brut']['meta']['pagination']['total'] ?? '?');
    if ($pr['code'] !== 200 || !is_array($pr['brut']['data'] ?? null)) { echo "ARRÊT : promotions illisibles " . ($pr['erreur'] ?? '') . "\n"; exit(2); }
    $toutes = $pr['brut']['data'];
    if (($pr['brut']['meta']['pagination']['total'] ?? 0) > count($toutes)) {
        for ($page = 2; $page <= 20 && count($toutes) < (int) $pr['brut']['meta']['pagination']['total']; $page++) {
            $suite = $direct('GET', '/erp-promotions?perPage=100&page=' . $page);
            if ($suite['code'] !== 200 || !is_array($suite['brut']['data'] ?? null)) { echo "ARRÊT : page $page illisible\n"; exit(2); }
            $toutes = array_merge($toutes, $suite['brut']['data']);
        }
    }
    $debut = (string) ($c['starts_on'] ?? ''); $fin = (string) ($c['ends_on'] ?? '');
    $cle = static fn ($p) => $p['family'] . '-' . $p['erpId'];
    $liens = array_map(static fn ($p) => ['family' => (string) $p['family'], 'erpId' => (int) $p['erpId'], 'name' => (string) $p['name']], $deja);
    $connues = array_flip(array_map($cle, $liens));
    foreach ($toutes as $p) {
        if (!is_array($p) || ($p['status'] ?? '') !== 'ACTIVE') { continue; }
        $sur = array_values(array_filter((array) ($p['products'] ?? []), static fn ($x) => isset($erpOffre[(int) ($x['erpProductId'] ?? 0)])));
        if ($sur === []) { continue; }
        $raison = null;
        if ($debut !== '' && ($p['validTo'] ?? null) && $p['validTo'] < $debut) { $raison = 'finit le ' . $p['validTo'] . ', avant la campagne'; }
        if ($fin !== '' && ($p['validFrom'] ?? null) && $p['validFrom'] > $fin) { $raison = 'commence le ' . $p['validFrom'] . ', après la campagne'; }
        $ou = ($p['shopScope'] ?? '') === 'all' || ($p['family'] ?? '') === 'voucher' ? 'tout le réseau' : implode(', ', array_map(static fn ($s) => (string) ($s['name'] ?? $s['erpShopId'] ?? ''), (array) ($p['shops'] ?? [])));
        echo '  ' . $cle($p) . ' « ' . $p['name'] . ' » · ' . ($p['validFrom'] ?? '—') . ' → ' . ($p['validTo'] ?? '—') . " · $ou · "
            . ($raison !== null ? "ÉCARTÉE ($raison)" : (isset($connues[$cle($p)]) ? 'déjà reliée' : 'À RELIER')) . "\n";
        if ($raison === null && !isset($connues[$cle($p)])) {
            $liens[] = ['family' => (string) $p['family'], 'erpId' => (int) $p['erpId'], 'name' => (string) $p['name']];
            $connues[$cle($p)] = true;
        }
    }
    foreach ((array) ($ordre['ajouter'] ?? []) as $a) {
        $k = (string) ($a['family'] ?? '') . '-' . (int) ($a['erpId'] ?? 0);
        $p = array_values(array_filter($toutes, static fn ($x) => is_array($x) && $cle($x) === $k))[0] ?? null;
        if ($p === null) { echo "ARRÊT : $k inconnue de TF Buddy.\n"; exit(1); }
        echo "  $k « {$p['name']} » · " . ($p['validFrom'] ?? '—') . ' → ' . ($p['validTo'] ?? '—') . ' · ' . (isset($connues[$k]) ? 'déjà reliée' : 'À RELIER (demandé)') . "\n";
        if (!isset($connues[$k])) { $liens[] = ['family' => (string) $p['family'], 'erpId' => (int) $p['erpId'], 'name' => (string) $p['name']]; $connues[$k] = true; }
    }
    if (count($liens) === count($deja)) { echo "Rien de nouveau à relier.\n"; exit(0); }
    if ($essai) { echo "ESSAI : rien n'est écrit.\n"; exit(0); }
    $w = $direct('PATCH', '/campaigns/' . $id, ['erp_promotions' => $liens]);
    echo "== PATCH /campaigns/$id : HTTP {$w['code']} " . ($w['erreur'] ?? '') . ' ' . $court($w['texte'], 300) . " ==\n";
    echo "== Après ==\n";
    $apres = $fiche($id);
    $relues = array_values(array_filter((array) ($apres['erp_promotions'] ?? []), 'is_array'));
    foreach ($relues as $p) { echo '    reliée : ' . $p['family'] . '-' . $p['erpId'] . ' « ' . $p['name'] . ' » — ' . ($p['summary'] ?? '(sans résumé)') . "\n"; }
    $ok = array_map($cle, $relues) === array_map($cle, $liens);
    echo $ok ? "FAIT : relu comme demandé.\n" : "ÉCART : relu différent de la demande.\n";
    exit($ok ? 0 : 1);
}

if ($ordre['mode'] === 'promotions') {
    // Lecture directe (même adresse, même jeton que marketingAppel) : son délai de 15 s ne suffit pas à tout lire.
    $base = (string) (setting('marketingApi') ?: '/marketing/api/v1/marketing');
    $url = preg_match('#^https?://#', $base) ? $base : 'http://127.0.0.1' . $base;
    $jeton = trim((string) @file_get_contents((string) (setting('marketingServiceTokenFile') ?: '/var/www/private/marketing/service-token')));
    $t0 = microtime(true);
    $ch = curl_init($url . '/erp-promotions?perPage=100');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 110,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'X-Marketing-Service: ' . $jeton]]);
    $brut = curl_exec($ch);
    $j = json_decode((string) $brut, true);
    $r = ['code' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE), 'erreur' => curl_error($ch) ?: null,
        'corps' => is_array($j) ? ($j['data'] ?? null) : null, 'brut' => $j];
    echo sprintf("  durée : %.1f s\n", microtime(true) - $t0);
    echo "== GET /erp-promotions : HTTP {$r['code']} " . ($r['erreur'] ?? '') . " ==\n";
    $meta = is_array($r['brut']['meta'] ?? null) ? $r['brut']['meta'] : [];
    echo '  configurée : ' . var_export($meta['configured'] ?? null, true) . ' · total ' . ($meta['pagination']['total'] ?? '?') . "\n";
    foreach ((array) ($meta['sources'] ?? []) as $fam => $src) {
        echo "  source $fam : " . (!empty($src['ok']) ? 'ok' : 'refusée') . ' · ' . ($src['count'] ?? 0) . ' lues' . (($src['error'] ?? null) ? ' · ' . $court($src['error'], 300) : '') . "\n";
    }
    $l = is_array($r['corps']) ? $r['corps'] : [];
    foreach ($l as $p) {
        if (!is_array($p)) { continue; }
        $prods = array_map(static fn ($x) => ($x['name'] ?? '?') . ' [' . ($x['role'] ?? '') . ']', (array) ($p['products'] ?? []));
        echo '  ' . ($p['family'] ?? '?') . ' ' . ($p['id'] ?? '?') . ' « ' . ($p['name'] ?? '') . ' » · ' . ($p['status'] ?? '') . ' · ' . ($p['validFrom'] ?? '—') . ' → ' . ($p['validTo'] ?? '—')
            . ' · boutiques ' . ($p['shopScope'] ?? '?') . ' ' . implode(',', array_map(static fn ($x) => (string) ($x['name'] ?? $x['erpShopId'] ?? ''), (array) ($p['shops'] ?? [])))
            . ' · ' . $court(implode(', ', $prods), 300) . "\n";
    }
    echo "==JSON==\n" . json_encode($l, JSON_UNESCAPED_UNICODE) . "\n==FIN==\n";
    exit($r['code'] === 200 ? 0 : 2);
}

if ($ordre['mode'] === 'creer') {
    $cp = is_array($ordre['campagne'] ?? null) ? $ordre['campagne'] : [];
    $nom = trim((string) ($cp['name'] ?? ''));
    if ($nom === '') { echo "ARRÊT : la campagne n'a pas de nom.\n"; exit(2); }
    $r = marketingAppel('GET', '/campaigns');
    if ($r['code'] !== 200 || !is_array($r['corps'])) { echo "ARRÊT : liste HTTP {$r['code']}\n"; exit(2); }
    $deja = null;
    foreach ($r['corps'] as $c) { if (is_array($c) && mb_strtolower(trim((string) ($c['name'] ?? ''))) === mb_strtolower($nom)) { $deja = (int) $c['id']; } }

    if ($deja === null) {
        // L'offre : les produits demandés, pris dans l'offre d'une campagne qui les a, avec leur référence du catalogue.
        $src = marketingAppel('GET', '/campaigns/' . (int) ($ordre['depuis'] ?? 0));
        $items = [];
        $dispo = is_array($src['corps']['offer']['items'] ?? null) ? $src['corps']['offer']['items'] : [];
        foreach ((array) ($ordre['produits'] ?? []) as $p) {
            $trouve = null;
            foreach ($dispo as $i) { if (is_array($i) && mb_strtolower(trim((string) ($i['label'] ?? ''))) === mb_strtolower(trim((string) $p))) { $trouve = $i; break; } }
            if ($trouve === null) { echo "ARRÊT : « $p » n'est pas dans l'offre de la campagne n° " . (int) ($ordre['depuis'] ?? 0) . ".\n"; exit(2); }
            $items[] = ['label' => (string) $trouve['label'], 'offer_item_id' => (int) ($trouve['offer_item_id'] ?? 0) ?: null];
            echo '  produit : « ' . $trouve['label'] . ' » · référence ' . ($trouve['offer_item_id'] ?? '—') . "\n";
        }
        $d = marketingAppel('GET', '/campaigns/' . (int) ($ordre['depuis'] ?? 0) . '/draft');
        foreach (['type_id', 'tone'] as $k) { if (!array_key_exists($k, $cp) && is_array($d['corps']) && ($d['corps'][$k] ?? null) !== null) { $cp[$k] = $d['corps'][$k]; } }
        // Toutes les boutiques du Marketing qui sont des magasins de l'ERP.
        $sh = marketingAppel('GET', '/shops');
        $ids = [];
        foreach ((array) ($sh['corps'] ?? []) as $s) { if (is_array($s) && preg_match('/^erp-\d+$/', (string) ($s['code'] ?? ''))) { $ids[] = (int) $s['id']; echo '  boutique : ' . ($s['name'] ?? '?') . ' (' . $s['code'] . ")\n"; } }
        if ($ids === []) { echo "ARRÊT : aucune boutique lue au Marketing (HTTP {$sh['code']}).\n"; exit(2); }
        $cp['shop_ids'] = $ids;
        if ($items !== []) { $cp['offer'] = ['title' => $nom, 'items' => $items]; }
        $c = marketingAppel('POST', '/campaigns', $cp);
        echo "\n== POST /campaigns : HTTP {$c['code']} " . ($c['erreur'] ?? '') . ' ' . json_encode($c['corps'], JSON_UNESCAPED_UNICODE) . " ==\n";
        $deja = (int) ($c['corps']['inserted_id'] ?? 0);
        if ($deja <= 0) { echo "ARRÊT : la campagne n'est pas créée ; rien n'est effacé.\n"; exit(1); }
    } else {
        echo "La campagne « $nom » existe déjà : n° $deja (reprise, pas recréée).\n";
    }
    echo "\n== La campagne ==\n";
    $f = $fiche($deja);
    $bon = $f !== null && ($f['starts_on'] ?? '') === ($cp['starts_on'] ?? '') && ($f['ends_on'] ?? '') === ($cp['ends_on'] ?? '')
        && $court($f['cm_say'] ?? '') === $court($cp['cm_say'] ?? '') && ($f['status_code'] ?? '') === ($cp['status_code'] ?? '');
    if (!$bon) { echo "\n✗ La campagne n'est pas relue comme demandée : rien n'est effacé.\n"; exit(1); }
    echo "\n== Effacer ==\n";
    $ok = true;
    foreach ((array) ($ordre['effacer'] ?? []) as $x) {
        $x = (int) $x;
        if ($x <= 0 || $x === $deja) { continue; }
        $e = marketingAppel('DELETE', '/campaigns/' . $x);
        echo "  n° $x : HTTP {$e['code']} " . ($e['erreur'] ?? '') . ' ' . json_encode($e['corps'], JSON_UNESCAPED_UNICODE) . "\n";
        if ($e['code'] < 200 || $e['code'] >= 300) { $ok = false; }
    }
    $r = marketingAppel('GET', '/campaigns');
    echo "\n== Reste au Marketing ==\n";
    foreach ((array) $r['corps'] as $c) { if (is_array($c)) { echo '  n° ' . $c['id'] . ' « ' . $c['name'] . ' » · ' . $c['status_code'] . ' · ' . $c['starts_on'] . ' → ' . $c['ends_on'] . "\n"; } }
    exit($ok ? 0 : 1);
}

$id = (int) ($ordre['id'] ?? 0);
$corps = [];
if (array_key_exists('dire', $ordre)) { $corps['cm_say'] = (string) $ordre['dire']; }
if (array_key_exists('eviter', $ordre)) { $corps['cm_avoid'] = (string) $ordre['eviter']; }
if (array_key_exists('type', $ordre)) {
    $ref = marketingAppel('GET', '/references');
    $types = is_array($ref['corps']['campaignTypes'] ?? null) ? $ref['corps']['campaignTypes'] : [];
    $t = array_values(array_filter($types, static fn ($x) => is_array($x) && ($x['code'] ?? '') === (string) $ordre['type']))[0] ?? null;
    if ($t === null) { echo "ARRÊT : type « {$ordre['type']} » inconnu (" . implode(', ', array_map(static fn ($x) => (string) ($x['code'] ?? ''), $types)) . ").\n"; exit(2); }
    $corps['type_id'] = (int) $t['id'];
    echo "  type demandé : {$t['code']} « {$t['label']} » (n° {$t['id']})\n";
}
if ($id <= 0 || $corps === []) { echo "ARRÊT : il faut un id et dire, eviter ou type.\n"; exit(2); }
echo "== Avant ==\n";
if ($fiche($id) === null) { exit(2); }
$r = marketingAppel('PATCH', '/campaigns/' . $id, $corps);
echo "\n== PATCH /campaigns/$id : HTTP {$r['code']} " . ($r['erreur'] ?? '') . " ==\n";
echo "\n== Après ==\n";
$c = $fiche($id);
$bon = $c !== null && $r['code'] >= 200 && $r['code'] < 300;
foreach ($corps as $k => $v) { if ($bon && $court($c[$k] ?? '') !== $court($v)) { $bon = false; echo "  ✗ $k relu différent\n"; } }
echo $bon ? "\nC'est écrit et relu comme demandé.\n" : "\nCe n'est pas écrit comme demandé.\n";
exit($bon ? 0 : 1);

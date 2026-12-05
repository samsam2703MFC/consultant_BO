<?php
declare(strict_types=1);

/*
 * ESSAI — « En vente ici » : un magasin qui retire un produit ne le retire-t-il qu'à lui ? (05/12/2026, Sam, avant la
 * mise en ligne de Boutique en ligne › Produits : « fais tous les tests pour être sûr que si un magasin retire son
 * produit tous les magasins ne retirent pas leur produit ».)
 *
 * L'essai fait, sur UN produit et UN magasin, exactement ce que fera l'interrupteur du dashboard :
 *     PATCH /shops/{magasin}/products/{produit}   {"sale_enabled": 0}     puis     {"sale_enabled": 1}
 * et relit, avant, entre les deux et après, l'état du produit dans TOUS les magasins :
 *   - `GET /products/{produit}/sale-availability` (chaque magasin et son `sale_enabled`) ;
 *   - `GET /shops/{s}/products/available` (le produit est-il dans la liste que lisent la caisse et le webshop ?) ;
 *   - `GET /shops/{s}/products/{produit}` (le prix, le maximum, le stock : rien d'autre ne doit bouger).
 * Verdict : ISOLATION (pendant la coupure, seul le magasin de l'essai a changé) et RETOUR (après, tout est comme avant).
 *
 * Le corps envoyé n'a qu'un champ. Le contrat de TF Buddy (test.tfbuddy.com/docs/openapi.json) dit de cette route :
 * « any non-null max_portion_price selects updateMaxPriceForAll and ignores the path shop, forwarding the full body to
 * EVERY shop » : un `max_portion_price` envoyé avec `sale_enabled` couperait la vente partout. Il n'est jamais envoyé.
 * `PATCH /products/{id}/sale-availability` (la liste des magasins, « disables every unselected shop ») n'est jamais
 * appelée non plus.
 *
 * Modes :
 *     essai    lecture seule : l'état du produit dans les magasins, la forme des réponses ; rien n'est écrit
 *     ECRIRE   coupe, relit, rouvre, relit. Le produit sort de la caisse et du webshop du magasin de l'essai quelques
 *              secondes : prendre un produit qui ne se vend pas ces jours-ci (une portion de la Chandeleur en décembre).
 *
 * Lancé sur le serveur du cockpit par `.github/workflows/essai-vente-magasin.yml` (compte admin du cockpit, ErpApi) :
 *     php -- /var/www/consulant_bo essai 3 6700159 < tools/essai_vente_magasin.php
 * Sortie 0 : les deux verdicts sont bons (ou essai lu) ; 1 : un verdict est mauvais ; 2 : rien n'a pu être lu ;
 * 3 : LE PRODUIT N'A PAS PU ÊTRE ROUVERT (à rouvrir à la main, dit en clair).
 */

$dir = rtrim((string) ($argv[1] ?? '/var/www/consulant_bo'), '/');
$mode = (string) ($argv[2] ?? 'essai');
$shop = (int) ($argv[3] ?? 0);
$pid = (int) ($argv[4] ?? 0);
if (!in_array($mode, ['essai', 'ECRIRE'], true) || $shop <= 0 || $pid <= 0) { fwrite(STDERR, "usage : php -- <dossier> essai|ECRIRE <magasin> <produit>\n"); exit(2); }
$src = static fn (string $f): string => (string) (current(glob("$dir/{shared,marketing,formation,consultant,panel}/src/$f", GLOB_BRACE) ?: []) ?: "$dir/shared/src/$f");
foreach (['Db.php', 'erp_cles.php', 'endpoints.php', 'erp_api.php'] as $f) {
    if (!is_file($src($f))) { fwrite(STDERR, 'fichier absent : ' . $src($f) . "\n"); exit(2); }
    require_once $src($f);
}
if (!ErpApi::disponible()) { fwrite(STDERR, "compte admin de l'ERP non configuré : rien n'est lu ni écrit.\n"); exit(2); }

$dire = static function (string $t): void { echo $t, "\n"; };
/** Une liste de TF Buddy, déballée (`[…]`, `{data: […]}`, `{data: {data: […]}}`, `{shops: […]}`). */
$liste = static function ($c): array {
    for ($i = 0; $i < 3 && is_array($c) && !array_is_list($c); $i++) {
        $n = null;
        foreach (['data', 'shops', 'items', 'results'] as $k) { if (is_array($c[$k] ?? null)) { $n = $c[$k]; break; } }
        if ($n === null) { return []; }
        $c = $n;
    }
    return is_array($c) ? array_values(array_filter($c, 'is_array')) : [];
};
$num = static fn ($v): ?string => is_numeric($v) ? rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.') : null;

/** Les magasins du réseau. */
$r = ErpApi::sondeGet('/shops');
$magasins = [];
foreach ($liste($r['corps']) as $s) { if (is_numeric($s['id'] ?? null)) { $magasins[(int) $s['id']] = trim((string) ($s['name'] ?? $s['short_name'] ?? '')) ?: 'magasin ' . (int) $s['id']; } }
ksort($magasins);
if (count($magasins) < 2 || !isset($magasins[$shop])) { fwrite(STDERR, 'magasins illisibles ou magasin ' . $shop . ' inconnu (HTTP ' . $r['code'] . ").\n"); exit(2); }

/**
 * L'état du produit dans tous les magasins : [magasin => ['ouvert' => sale_enabled lu | null, 'liste' => dans la liste en
 * vente ?, 'prix', 'max', 'stock']], et ce qui n'a pas pu se lire.
 */
$lire = static function () use ($magasins, $pid, $liste, $num): array {
    $E = [];
    $rates = [];
    foreach ($magasins as $s => $_) { $E[$s] = ['ouvert' => null, 'liste' => null, 'prix' => null, 'max' => null, 'stock' => null]; }
    $r = ErpApi::sondeGet('/products/' . $pid . '/sale-availability');
    if ($r['code'] === 200) {
        foreach ($liste($r['corps']) as $x) {
            $s = (int) ($x['shop_id'] ?? $x['id_shop'] ?? $x['id'] ?? 0);
            if (isset($E[$s])) { $E[$s]['ouvert'] = (int) !empty($x['sale_enabled'] ?? $x['enabled'] ?? null); }
        }
    } else { $rates[] = 'sale-availability HTTP ' . $r['code']; }
    foreach ($magasins as $s => $_) {
        $r = ErpApi::sondeGet('/shops/' . $s . '/products/available');
        if ($r['code'] === 200) {
            $E[$s]['liste'] = false;
            foreach ($liste($r['corps']) as $p) { if ((int) ($p['id'] ?? 0) === $pid) { $E[$s]['liste'] = true; break; } }
        } else { $rates[] = 'available ' . $s . ' HTTP ' . $r['code']; }
        $r = ErpApi::sondeGet('/shops/' . $s . '/products/' . $pid);
        $p = is_array($r['corps']) ? (isset($r['corps']['id']) ? $r['corps'] : (is_array($r['corps']['data'] ?? null) ? $r['corps']['data'] : ($r['corps'][0] ?? []))) : [];
        if ($r['code'] === 200 && is_array($p) && $p !== []) {
            $E[$s]['prix'] = $num($p['portion_price'] ?? null);
            $E[$s]['max'] = $num($p['max_portion_price'] ?? null);
            $E[$s]['stock'] = $num($p['in_stock'] ?? null);
            if ($E[$s]['ouvert'] === null && array_key_exists('sale_enabled', $p)) { $E[$s]['ouvert'] = (int) !empty($p['sale_enabled']); }
        } else { $rates[] = 'produit ' . $s . ' HTTP ' . $r['code']; }
    }
    return [$E, $rates];
};
$montrer = static function (string $titre, array $E) use ($magasins, $dire): void {
    $dire("\n-- $titre");
    foreach ($E as $s => $e) {
        $dire(sprintf('   %-3d %-28s sale_enabled %-5s · dans la liste en vente %-4s · prix %-7s · max %-7s · stock %s', $s, mb_substr($magasins[$s], 0, 28),
            $e['ouvert'] === null ? '?' : (string) $e['ouvert'], $e['liste'] === null ? '?' : ($e['liste'] ? 'oui' : 'non'), $e['prix'] ?? '—', $e['max'] ?? '—', $e['stock'] ?? '—'));
    }
};
/** Ce qui diffère entre deux états, magasin par magasin : [magasin => [champ => [avant, après]]]. */
$ecarts = static function (array $a, array $b, array $champs): array {
    $D = [];
    foreach ($a as $s => $e) { foreach ($champs as $k) { if (($e[$k] ?? null) !== ($b[$s][$k] ?? null)) { $D[$s][$k] = [$e[$k] ?? null, $b[$s][$k] ?? null]; } } }
    return $D;
};
$dit = static fn ($v): string => $v === null ? '?' : (is_bool($v) ? ($v ? 'oui' : 'non') : (string) $v);

$dire('ESSAI « En vente ici » — produit n° ' . $pid . ', magasin ' . $shop . ' (' . $magasins[$shop] . '), mode ' . $mode . ', ' . date('d/m/Y H:i:s'));
$dire('magasins : ' . implode(', ', array_map(static fn ($s, $n) => $s . ' ' . $n, array_keys($magasins), $magasins)));

// La forme de la lecture « tous les magasins », telle que TF Buddy la rend en production (le contrat ne la détaille pas).
$r = ErpApi::sondeGet('/products/' . $pid . '/sale-availability');
$dire("\n-- GET /products/$pid/sale-availability → HTTP " . $r['code']);
$dire('   ' . mb_substr((string) json_encode($r['corps'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 900));

[$avant, $rates] = $lire();
$montrer('AVANT', $avant);
if ($rates !== []) { $dire('   non lu : ' . implode(' ; ', $rates)); }
$autres = array_diff(array_keys($magasins), [$shop]);
$vendeurs = array_filter($autres, static fn ($s) => $avant[$s]['liste'] === true);
if ($avant[$shop]['liste'] !== true) { fwrite(STDERR, "le produit n'est pas en vente dans le magasin de l'essai : prendre un produit en vente partout.\n"); exit(2); }
if (count($vendeurs) < 1) { fwrite(STDERR, "aucun autre magasin ne vend ce produit : l'essai ne prouverait rien.\n"); exit(2); }
foreach ($avant as $s => $e) { if ($e['liste'] === null) { fwrite(STDERR, "la liste en vente du magasin $s n'a pas pu se lire : pas d'essai sans elle.\n"); exit(2); } }
$dire("\nautres magasins qui vendent le produit : " . implode(', ', $vendeurs));
if ($mode !== 'ECRIRE') { $dire("\nESSAI À BLANC : rien n'est écrit."); exit(0); }

$chemin = '/shops/' . $shop . '/products/' . $pid;
$sortie = 0;
$coupe = false;
try {
    // 1. Couper : le seul champ `sale_enabled`.
    $w = ErpApi::ecrire('PATCH', $chemin, ['sale_enabled' => 0]);
    $coupe = true;   // même sans réponse : on rouvrira
    $dire("\n-- PATCH $chemin {\"sale_enabled\":0} → HTTP " . $w['code'] . ($w['erreur'] ? ' · ' . $w['erreur'] : ''));
    if ($w['code'] < 200 || $w['code'] >= 300) { $dire('   la coupure est refusée : pas de verdict.'); $sortie = 1; }
    else {
        sleep(2);
        [$pendant, $rates] = $lire();
        $montrer('PENDANT (le magasin ' . $shop . ' a coupé)', $pendant);
        if ($rates !== []) { $dire('   non lu : ' . implode(' ; ', $rates)); }
        $bouge = $ecarts(array_intersect_key($avant, array_flip($autres)), $pendant, ['ouvert', 'liste', 'prix', 'max', 'stock']);
        $ici = $pendant[$shop]['liste'] === false && ($pendant[$shop]['ouvert'] === null || $pendant[$shop]['ouvert'] === 0);
        foreach ($bouge as $s => $d) { foreach ($d as $k => [$x, $y]) { $dire("   ! magasin $s : $k " . $dit($x) . ' → ' . $dit($y)); } }
        $dire("\nISOLATION : " . ($bouge === [] && $ici
            ? 'OK — le produit est sorti de la liste du magasin ' . $shop . ' et de lui seul ; les magasins ' . implode(', ', $autres) . ' n’ont pas bougé (vente, prix, maximum, stock).'
            : 'ÉCHEC — ' . ($ici ? '' : 'le produit est encore en vente dans le magasin de l’essai ; ') . ($bouge === [] ? '' : 'un autre magasin a changé (ci-dessus).')));
        if ($bouge !== [] || !$ici) { $sortie = 1; }
        $ici2 = $ecarts([$shop => $avant[$shop]], $pendant, ['prix', 'max', 'stock']);
        $dire('   dans le magasin ' . $shop . ', le prix, le maximum et le stock ' . ($ici2 === [] ? 'n’ont pas bougé.' : 'ont changé : ' . json_encode($ici2)));
    }
} finally {
    if ($coupe) {
        // 2. Rouvrir, quoi qu'il soit arrivé ; trois essais.
        $ok = false;
        for ($i = 1; $i <= 3 && !$ok; $i++) {
            $w = ErpApi::ecrire('PATCH', $chemin, ['sale_enabled' => 1]);
            $dire("\n-- PATCH $chemin {\"sale_enabled\":1} → HTTP " . $w['code'] . ($w['erreur'] ? ' · ' . $w['erreur'] : '') . ($i > 1 ? " (essai $i)" : ''));
            $ok = $w['code'] >= 200 && $w['code'] < 300;
            if (!$ok) { sleep(3); }
        }
        sleep(2);
        [$apres, $rates] = $lire();
        $montrer('APRÈS (rouvert)', $apres);
        if ($rates !== []) { $dire('   non lu : ' . implode(' ; ', $rates)); }
        $reste = $ecarts($avant, $apres, ['ouvert', 'liste', 'prix', 'max', 'stock']);
        foreach ($reste as $s => $d) { foreach ($d as $k => [$x, $y]) { $dire("   ! magasin $s : $k " . $dit($x) . ' → ' . $dit($y)); } }
        $dire("\nRETOUR : " . ($reste === [] ? 'OK — les ' . count($magasins) . ' magasins sont comme avant l’essai.' : 'ÉCHEC — un état diffère de l’état d’avant (ci-dessus).'));
        if ($reste !== []) { $sortie = max($sortie, 1); }
        if ($apres[$shop]['liste'] !== true) {
            $dire("\n!!! LE PRODUIT N° $pid N'EST PAS ROUVERT DANS LE MAGASIN $shop : le rouvrir à la main (panel TF Buddy, vente par magasin).");
            $sortie = 3;
        }
    }
}
exit($sortie);

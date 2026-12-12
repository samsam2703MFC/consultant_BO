<?php
declare(strict_types=1);
/* Banc : le menu Produits de TF Buddy simulé (03/12/2026), pour Vendre › Produits (panel/src/produits_tfb.php). Magasin 3.
 * RÉEL (produits-gosselies.json, lu en production le 03/12/2026) : une sélection de 45 produits en vente à Gosselies
 * (nom, catégorie, prix, prix maximum, coût, marge, portions, périodes), les périodes de vente du réseau et les pertes de
 * novembre 2026 (sans la fiche du magasin que TF Buddy y joint). FICTIF : ce que la caisse peut vendre (calculé ici :
 * un prix, une période en cours, du stock), le stock des produits, ses mouvements, le détail des coûts. L'état (prix
 * changés, stock compté) vit dans un fichier temporaire ; GET /banc/produits-raz le remet à zéro. Comme TF Buddy : En
 * caisse et le stock (/panel/…) ne répondent qu'au compte du magasin ; les écritures aussi. Lot 4 (04/12/2026) : la fiche
 * d'un produit, sa recette, son coût, le recalcul, la fiche technique d'une sous-recette, la photo des périodes : FICTIFS. */

function bancPdtFichier(): string { return sys_get_temp_dir() . '/banc-produits.json'; }

function bancPdtSource(): array
{
    static $S = null;
    return $S ??= json_decode((string) file_get_contents(__DIR__ . '/produits-gosselies.json'), true);
}

/** L'état de départ : les prix réels, un stock fictif (les produits à la pièce), quelques mouvements fictifs. */
function bancPdtDepart(): array
{
    $prix = []; $portions = []; $stock = [];
    $i = 0;
    foreach (bancPdtSource()['produits'] as $p) {
        $prix[$p['id']] = (string) $p['portion_price'];
        foreach ($p['portions'] as $o) { $portions[$o['id']] = (string) $o['shop_price_gross']; }
        $i++;
        if ((int) $p['is_divisible'] === 1) { continue; }
        // Fictif : une partie jamais comptée, une partie vide, le reste avec quelques pièces ; une réservation de temps en temps.
        $stock[$p['id']] = ['in_stock' => $i % 9 === 0 ? null : (string) ($i % 7 === 0 ? 0 : ($i * 7) % 23 + 1), 'reserved_quantity' => $i % 5 === 0 ? '2' : '0',
            'inventory_initialized_at' => $i % 9 === 0 ? null : date('Y-m-d', strtotime('-' . ($i % 30 + 1) . ' days')) . ' 06:1' . ($i % 10) . ':00', 'last_movement_id' => (string) (5000 + $i)];
    }
    return ['prix' => $prix, 'portions' => $portions, 'stock' => $stock, 'n' => 6000];
}

function bancPdtEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancPdtFichier(), json_encode($E, JSON_UNESCAPED_UNICODE)); return $E; }
    $E = json_decode((string) @file_get_contents(bancPdtFichier()), true);
    return is_array($E) && isset($E['prix']) ? $E : bancPdtEtat(bancPdtDepart());
}

function bancPdtNote(string $m, string $chem, $b): void
{
    $f = sys_get_temp_dir() . '/banc-produits-ecrit.json';
    $J = json_decode((string) @file_get_contents($f), true) ?: [];
    $J[] = [$m, $chem, $b];
    file_put_contents($f, json_encode($J, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

/** Un produit avec l'état du banc (prix changés, marge recalculée sur le coût réel). */
function bancPdtProduit(array $p, array $E): array
{
    $p['portion_price'] = $p['portion_price_gross'] = $E['prix'][$p['id']] ?? $p['portion_price'];
    $c = (float) ($p['manufacturing']['manufacturing_cost']['gross'] ?? 0);
    $px = (float) $p['portion_price'];
    if ($c > 0 && $px > 0 && ($p['economics']['margin_status'] ?? '') === 'COMPLETE') {
        $net = $px / (1 + (float) $p['tax_val_perc'] / 100);
        $p['economics']['margin_percent'] = (string) round(($net - $c / (1 + (float) $p['tax_val_perc'] / 100)) / $net * 100, 4);
    }
    foreach ($p['portions'] as &$o) { $o['shop_price_gross'] = $E['portions'][$o['id']] ?? $o['shop_price_gross']; $o['shop_price'] = $o['shop_price_gross']; }
    unset($o);
    if (isset($E['stock'][$p['id']])) { $p['in_stock'] = $E['stock'][$p['id']]['in_stock']; }
    // Un produit vendu au poids ou à la découpe : TF Buddy ne donne ni `manufacturing` ni `economics.margin_percent`, mais
    // `recipe_cost_gross` (forme lue le 04/12/2026, magasin 3 : trois produits divisibles). Le coût est FICTIF ici.
    if ((int) $p['is_divisible'] === 1 && ($p['recipe_cost_gross'] ?? null) === null) { $p['recipe_cost_gross'] = '4.62000000'; }
    return $p;
}

/** Une période couvre-t-elle aujourd'hui (from_md / to_md, MMJJ) ? */
function bancPdtPeriodeAuj(array $x): bool
{
    if (!(int) ($x['is_active'] ?? 1)) { return false; }
    $md = (int) date('md'); $a = (int) ($x['from_md'] ?? 101); $b = (int) ($x['to_md'] ?? 1231);
    return $a <= $b ? ($md >= $a && $md <= $b) : ($md >= $a || $md <= $b);
}

/**
 * Lot 4 (04/12/2026) : la fiche d'un produit, FICTIVE, à la forme de TF Buddy (`/shops/{s}/products/{id}?include=
 * manufacturing_cost`) : ses attributs, ses compétences, sa recette (`id_recipe`), son coût HT et TTC (`display_cost`).
 */
function bancPdtFiche(array $p): array
{
    $c = (float) ($p['manufacturing']['manufacturing_cost']['gross'] ?? 0);
    $t = 1 + (float) $p['tax_val_perc'] / 100;
    $nb = static fn (float $g) => ['net' => round($g / $t, 4), 'gross' => round($g, 4)];
    $i = (int) $p['id'];
    $p['id_recipe'] = $i + 10000000;
    $p += ['single_weight' => (int) $p['is_divisible'] ? null : '0.085', 'storage_name' => $i % 2 ? 'Température ambiante' : 'Réfrigéré (0 à 4 °C)',
        'shelf_life_minutes' => $i % 3 ? 1440 : 2880, 'positioning_name' => 'Vitrine', 'is_active' => 1, 'is_vegetarian' => $i % 4 ? 1 : 0,
        'is_prepared_before_sales' => 1, 'suggested_sale_price' => $p['portion_price'], 'quantity_per_label' => 1,
        'required_competences' => [['id' => 1, 'name' => 'Façonnage'], ['id' => 2, 'name' => 'Cuisson au four']]];
    if ($c > 0) {
        $p['manufacturing']['display_cost'] = ['recipe_cost' => $nb($c * 0.85), 'packaging_cost' => $nb($c * 0.15), 'manufacturing_cost' => $nb($c)];
        $p['manufacturing']['cost_context'] = 'SHOP';
    }
    return $p;
}

/**
 * Lot 4 : le coût d'une recette pour le magasin, FICTIF (`/shops/{s}/recipes/{id}/cost`), avec ses allergènes et une
 * sous-recette. Les allergènes ont la forme réelle (lue le 04/12/2026, magasin 3, recette 90) : des codes en texte
 * (`cereals_gluten`, `milk`, `eggs`), pas des noms.
 */
function bancPdtRecetteCout(int $rid, float $c): array
{
    return ['recipe_id' => $rid, 'cost_net' => round($c / 1.06, 4), 'cost_gross' => round($c, 4), 'elements' => [
        ['type' => 'material', 'name' => 'Farine T65', 'quantity' => 0.12, 'unit' => 'kg', 'allergens' => ['cereals_gluten']],
        ['type' => 'material', 'name' => 'Beurre doux', 'quantity' => 0.03, 'unit' => 'kg', 'allergens' => ['milk']],
        ['type' => 'sub-recipe', 'recipe_id' => 900 + $rid % 7, 'name' => 'Crème pâtissière maison', 'quantity' => 0.04, 'unit' => 'kg', 'elements' => [
            ['type' => 'material', 'name' => 'Œufs entiers', 'quantity' => 0.01, 'unit' => 'kg', 'allergens' => ['eggs']],
            ['type' => 'material', 'name' => 'Lait entier', 'quantity' => 0.03, 'unit' => 'l', 'allergens' => ['milk']]]]]];
}

/** Les contrôles d'un produit, calculés comme TF Buddy les décrit : un prix, une période en cours, du stock. */
function bancPdtControles(array $p, array $E): array
{
    $prix = (float) $p['portion_price'] > 0 || array_filter($p['portions'], static fn ($o) => (float) ($E['portions'][$o['id']] ?? $o['shop_price_gross']) > 0);
    $per = (bool) array_filter($p['availability_periods'], 'bancPdtPeriodeAuj');
    $s = $E['stock'][$p['id']] ?? null;
    $init = (int) $p['is_divisible'] === 1 || ($s !== null && $s['inventory_initialized_at'] !== null);
    $pos = (int) $p['is_divisible'] === 1 || ($s !== null && (float) $s['in_stock'] > 0);
    $C = [['code' => 'PRODUCT_ACTIVE', 'passed' => true, 'owner' => 'central'], ['code' => 'SHOP_SALE_ENABLED', 'passed' => true, 'owner' => 'central'],
        ['code' => 'ACTIVE_PERIOD', 'passed' => $per, 'owner' => 'central'], ['code' => 'PRICE_CONFIGURED', 'passed' => (bool) $prix, 'owner' => 'shop'],
        ['code' => 'INVENTORY_INITIALIZED', 'passed' => $init, 'owner' => 'shop'], ['code' => 'STOCK_POSITIVE', 'passed' => $pos, 'owner' => 'shop']];
    return [$C, array_values(array_map(static fn ($c) => $c['code'], array_filter($C, static fn ($c) => !$c['passed'])))];
}

/** La requête d'un fichier demandé : banc.php ne passe que le chemin, elle se lit dans l'appel de PanelApi::binaire. */
function bancPdtRequete(): array
{
    foreach (debug_backtrace(0, 8) as $f) {
        if (($f['function'] ?? '') === 'binaire' && is_string($f['args'][0] ?? null)) { parse_str((string) parse_url($f['args'][0], PHP_URL_QUERY), $Q); return $Q; }
    }
    return [];
}

function bancPdtBinaire(string $chem, bool $magasin): ?array
{
    if (preg_match('#^/panel/shops/3/inventory/movements/export$#', $chem)) {
        if (!$magasin) { return [401, '', 'text/plain']; }
        return [200, "date;produit;type;quantite\n" . date('Y-m-d') . ";Croissant;PRODUCTION;24\n", 'text/csv'];
    }
    // Lot 4 : la fiche technique d'une sous-recette (FICTIVE).
    if (preg_match('#^/subrecipes/\d+/technical-sheet$#', $chem)) { return [200, bancAchPdf('Banc TF Buddy : fiche technique ' . $chem), 'application/pdf']; }
    // La liste des prix : TF Buddy rend 404 sans catégorie (`category_ids=` vide ; vu en ligne le 04/12/2026, magasins 2, 3
    // et 4, FR, NL, IT, PL, sans date). Le PDF du banc dit combien de catégories sont arrivées.
    if ($chem === '/shops/3/products/price-list/document') {
        $Q = bancPdtRequete();
        $n = count(array_filter(explode(',', (string) ($Q['category_ids'] ?? '')), static fn ($x) => (int) $x > 0));
        if ($n === 0) { return [404, '{"status":"error","description":"NOT_FOUND"}', 'application/json']; }
        return [200, bancAchPdf('Banc TF Buddy : liste des prix ' . ($Q['lang_code'] ?? '?') . ' ' . ($Q['type'] ?? '?') . ' ' . ($Q['date'] ?? 'sans date') . ' - ' . $n . ' categories'), 'application/pdf'];
    }
    if (!preg_match('#^/shops/3/(product-availability-periods/\d+/products/document|products/waste-evidence/(general|full)/pdf)$#', $chem)) { return null; }
    return [200, bancAchPdf('Banc TF Buddy : ' . $chem), 'application/pdf'];
}

/**
 * La fiche technique de l'application cuisine (12/12/2026, l'onglet « Fiche technique » de la modale produit),
 * FICTIVE : `/products/{id}/technical-sheet/raw` (la même recette pour tout produit du banc, à son nom) et
 * `/subrecipes/{901|902}/technical-sheet/raw`. La forme est celle que lit l'application cuisine.
 */
function bancPdtSousRecette(int $id): ?array
{
    $S = [
        901 => ['name' => 'Sauce cocktail maison', 'yield_quantity' => '1000', 'unit_name' => 'g', 'allergens' => 'eggs,mustard',
            'elements' => [['type' => 'ingredient', 'name' => 'Mayonnaise', 'recipe_quantity' => '700', 'unit_name' => 'g', 'allergens' => ['eggs', 'mustard']],
                ['type' => 'ingredient', 'name' => 'Ketchup', 'recipe_quantity' => '250', 'unit_name' => 'g', 'allergens' => []],
                ['type' => 'ingredient', 'name' => 'Cognac', 'recipe_quantity' => '30', 'unit_name' => 'g', 'allergens' => []],
                ['type' => 'ingredient', 'name' => 'Paprika fumé', 'recipe_quantity' => '20', 'unit_name' => 'g', 'allergens' => []]],
            'types' => [['name' => 'Préparation', 'duration_second' => 600]],
            'steps' => ['Peser la mayonnaise et le ketchup dans un bac.', 'Ajouter le cognac et le paprika ; fouetter 1 min.', 'Filmer au contact, étiqueter, ranger entre 0 et 4 °C : 72 h au plus.'],
            'shelf' => 4320, 'storage' => 'Frigo de préparation'],
        902 => ['name' => 'Poulet rôti effiloché', 'yield_quantity' => '2', 'unit_name' => 'kg', 'allergens' => '',
            'elements' => [['type' => 'ingredient', 'name' => 'Cuisses de poulet', 'recipe_quantity' => '3', 'unit_name' => 'kg', 'allergens' => []],
                ['type' => 'ingredient', 'name' => 'Huile d’olive', 'recipe_quantity' => '0.05', 'unit_name' => 'kg', 'allergens' => []],
                ['type' => 'ingredient', 'name' => 'Sel, poivre, thym', 'recipe_quantity' => '0.03', 'unit_name' => 'kg', 'allergens' => []]],
            'types' => [['name' => 'Cuisson', 'duration_second' => 3000], ['name' => 'Refroidissement', 'duration_second' => 1800]],
            'steps' => ['Assaisonner les cuisses, les huiler.', 'Rôtir 50 min à 180 °C, jusqu’à 75 °C à cœur.', 'Refroidir en cellule, désosser, effilocher à la main.', 'Bac filmé, étiqueté : 48 h entre 0 et 4 °C.'],
            'shelf' => 2880, 'storage' => 'Cellule puis frigo'],
    ];
    return $S[$id] ?? null;
}

function bancPdtFicheTechnique(string $chem, array $parId): ?array
{
    $steps = static fn (array $L) => array_map(static fn ($t, $i) => ['step_number' => $i + 1, 'step_description' => $t], $L, array_keys($L));
    if (preg_match('#^/subrecipes/(\d+)/technical-sheet/raw$#', $chem, $mm)) {
        $x = bancPdtSousRecette((int) $mm[1]);
        if ($x === null) { return [404, ['success' => false, 'description' => 'RECIPE_NOT_FOUND']]; }
        return [200, ['success' => true, 'data' => ['object' => ['name' => $x['name'], 'shelf_life_minutes' => $x['shelf'], 'storage_name' => $x['storage'], 'storage_temperature' => 4,
                'positioning_name' => 'Frigo de préparation', 'positioning_description' => 'étagère du haut', 'allergene' => $x['allergens']],
            'recipe' => ['name' => $x['name'], 'yield_quantity' => $x['yield_quantity'], 'unit_name' => $x['unit_name'], 'elements' => $x['elements']],
            'preparation' => ['types' => $x['types'], 'steps' => $steps($x['steps'])],
            'competences' => [['name' => 'Préparation froide'], ['name' => 'Hygiène HACCP']], 'photos' => []]]];
    }
    if (!preg_match('#^/products/(\d+)/technical-sheet/raw$#', $chem, $mm)) { return null; }
    $p = $parId[(int) $mm[1]] ?? null;
    if ($p === null) { return [404, ['success' => false, 'description' => 'PRODUCT_NOT_FOUND']]; }
    $sous = static function (int $id, string $q, string $u): array { $x = bancPdtSousRecette($id); return ['type' => 'sub-recipe', 'recipe_id' => $id, 'name' => $x['name'], 'recipe_quantity' => $q, 'unit_name' => $u, 'yield_quantity' => $x['yield_quantity'], 'elements' => $x['elements']]; };
    return [200, ['success' => true, 'data' => [
        'object' => ['id' => (int) $p['id'], 'name' => $p['name'], 'category_name' => $p['category_name'] ?? '', 'shelf_life_minutes' => 1440, 'shelf_life_category' => 'à partir du montage',
            'single_weight' => 210, 'storage_name' => 'Vitrine réfrigérée', 'storage_temperature' => 4, 'positioning_name' => 'Vitrine froide', 'positioning_description' => 'étage du milieu',
            'label_size' => '58x40', 'quantity_per_label' => 1, 'allergene' => 'cereals_gluten,sesame', 'reheating_time_minutes' => null],
        'recipe' => ['name' => $p['name'], 'elements' => [
            ['type' => 'ingredient', 'name' => 'Pain de mie complet', 'recipe_quantity' => '3', 'unit_name' => 'tranches', 'allergens' => ['cereals_gluten', 'sesame']],
            $sous(902, '0.06', 'kg'), $sous(901, '25', 'g'),
            ['type' => 'ingredient', 'name' => 'Tomate en tranches', 'recipe_quantity' => '30', 'unit_name' => 'g', 'allergens' => []],
            ['type' => 'ingredient', 'name' => 'Salade iceberg', 'recipe_quantity' => '15', 'unit_name' => 'g', 'allergens' => []],
            ['type' => 'ingredient', 'name' => 'Bacon grillé', 'recipe_quantity' => '20', 'unit_name' => 'g', 'allergens' => []]]],
        'preparation' => ['types' => [['name' => 'Montage', 'duration_second' => 150]], 'steps' => $steps(['Toaster les trois tranches de pain.', 'Tartiner deux tranches de sauce cocktail (25 g en tout).',
            'Monter : pain, poulet, tomate, pain, bacon, salade, pain.', 'Couper en deux triangles, piquer, glisser dans la boîte, coller l’étiquette.'])],
        'package' => ['name' => 'Boîte club', 'materials' => [['name' => 'Boîte carton club', 'quantity' => 1, 'unit_name' => 'pce'], ['name' => 'Pique bois', 'quantity' => 2, 'unit_name' => 'pce']]],
        'competences' => [['name' => 'Montage froid'], ['name' => 'Hygiène HACCP'], ['name' => 'Étiquetage et traçabilité']], 'photos' => []]]];
}

/** Le TF Buddy simulé du menu Produits : [code, corps] ou null si la route n'est pas la sienne. */
function bancProduits(string $m, string $chem, array $Q, $b, bool $magasin): ?array
{
    if (!preg_match('#^/(shops/3/products(/|$)|shops/3/product-portions/|product-categories/used$|product-availability-periods$|panel/shops/3/inventory|recipes/\d+$|shops/3/recipes/|products/\d+/technical-sheet/raw$|subrecipes/\d+/technical-sheet/raw$)#', $chem)) { return null; }
    $S = bancPdtSource(); $E = bancPdtEtat();
    $parId = [];
    foreach ($S['produits'] as $p) { $parId[$p['id']] = bancPdtProduit($p, $E); }
    if ($m !== 'GET') {
        if (!$magasin) { return [403, ['status' => 'error', 'description' => 'FORBIDDEN', 'errors' => []]]; }
        bancPdtNote($m, $chem, $b);
    }
    if ($m === 'GET' && ($x = bancPdtFicheTechnique($chem, $parId)) !== null) { return $x; }
    if ($m === 'GET' && $chem === '/shops/3/products/available') { return [200, array_values($parId)]; }
    if ($m === 'GET' && $chem === '/product-categories/used') { return [200, ['data' => $S['categories']]]; }
    if ($m === 'GET' && $chem === '/product-availability-periods') {
        // Lot 4 : une photo pour le webshop (FICTIVE) sur une période sur deux.
        return [200, ['data' => array_map(static fn ($x) => $x + ['photo' => $x['id'] % 2 ? ['periodes/' . $x['id'] . '.jpg'] : []], $S['periodes'])]];
    }
    // Lot 4 : la recette d'un produit, son coût, le recalcul des coûts (FICTIFS).
    if ($m === 'GET' && preg_match('#^/recipes/(\d+)$#', $chem, $mm)) {
        $rid = (int) $mm[1];
        if (!isset($parId[$rid - 10000000])) { return [404, ['description' => 'RECIPE_NOT_FOUND']]; }
        return [200, ['data' => ['id' => $rid, 'name' => $parId[$rid - 10000000]['name'], 'main_photo_path' => 'recettes/' . $rid . '/principale.jpg',
            'photo_1_path' => 'recettes/' . $rid . '/coupe.jpg', 'photo_2_path' => null]]];
    }
    if ($m === 'GET' && preg_match('#^/shops/3/recipes/(\d+)/cost$#', $chem, $mm)) {
        $rid = (int) $mm[1]; $p = $parId[$rid - 10000000] ?? null;
        if ($p === null) { return [404, ['description' => 'RECIPE_NOT_FOUND']]; }
        return [200, ['data' => bancPdtRecetteCout($rid, (float) ($p['manufacturing']['manufacturing_cost']['gross'] ?? 0))]];
    }
    if ($m === 'POST' && $chem === '/shops/3/recipes/recalculate') { return [200, ['success' => true, 'data' => ['recalculated' => count($parId)]]]; }
    if ($m === 'GET' && $chem === '/shops/3/products/waste') {
        // Le cas de Halle des Rapports › Efficacité (rapports_sim.php, 05/12/2026) : des pertes par mois.
        if (function_exists('bancRptPertes') && ($x = bancRptPertes($Q)) !== null) { return $x; }
        // TF Buddy y joint la fiche du magasin ; le banc met une fiche fictive pour vérifier que le cockpit ne la rend pas.
        return [200, ['shop' => ['id' => 3, 'email_password' => 'secret-du-banc', 'bank_iban' => 'BE00 0000 0000 0000'], 'products' => []] + $S['pertes']];
    }
    if ($m === 'GET' && $chem === '/shops/3/products/sale-diagnostics') {
        if (!$magasin) { return [401, ['status' => 401, 'error' => 'INVALID_TOKEN']]; }
        $L = [];
        foreach ($parId as $p) { [, $R] = bancPdtControles($p, $E); $L[] = ['id' => $p['id'], 'name' => $p['name'], 'category_name' => $p['category_name'], 'available' => $R === [], 'reasons' => $R]; }
        return [200, ['data' => ['shop' => ['name' => 'Gosselies'], 'date' => date('Y-m-d'), 'timezone' => 'Europe/Brussels', 'products' => $L]]];
    }
    if ($m === 'GET' && preg_match('#^/shops/3/products/(\d+)/sale-diagnostics$#', $chem, $mm)) {
        if (!$magasin) { return [401, ['status' => 401, 'error' => 'INVALID_TOKEN']]; }
        $p = $parId[(int) $mm[1]] ?? null;
        if ($p === null) { return [404, ['description' => 'PRODUCT_NOT_FOUND']]; }
        [$C, $R] = bancPdtControles($p, $E);
        $s = $E['stock'][$p['id']] ?? null;
        $V = $p['portions'] === [] ? [['portion_type' => (int) $p['is_divisible'] ? 'WEIGHT' : 'WHOLE', 'price' => $p['portion_price'], 'ready' => (float) $p['portion_price'] > 0]]
            : array_map(static fn ($o) => ['portion_type' => $o['portion_type'], 'price' => $o['shop_price_gross'], 'ready' => (float) $o['shop_price_gross'] > 0], $p['portions']);
        // La forme réelle (SaleDiagnosticController::detail, product-sale-diagnostics.js ; corrigée le 04/12/2026, E2) : le
        // produit est products[0], et ses contrôles, son stock, ses portions et ses périodes sont EN LUI, pas à la racine.
        return [200, ['success' => true, 'data' => ['shop' => ['name' => 'Gosselies'], 'date' => date('Y-m-d'), 'timezone' => 'Europe/Brussels', 'generated_at' => date('Y-m-d H:i:s'),
            'products' => [['id' => $p['id'], 'name' => $p['name'], 'available' => $R === [], 'reasons' => $R, 'checks' => $C,
                'inventory' => ['initialized' => $s !== null && $s['inventory_initialized_at'] !== null, 'in_stock' => $s['in_stock'] ?? null], 'variants' => $V,
                'periods' => array_map(static fn ($x) => ['name' => $x['name'], 'is_recurring' => (bool) ($x['is_recurring'] ?? false), 'from_md' => $x['from_md'] ?? null, 'to_md' => $x['to_md'] ?? null,
                    'start_date' => $x['start_date'] ?? null, 'end_date' => $x['end_date'] ?? null, 'matches_today' => bancPdtPeriodeAuj($x)], $p['availability_periods'])]]]]];
    }
    if ($m === 'GET' && preg_match('#^/shops/3/products/(\d+)/cost-breakdown$#', $chem, $mm)) {
        $p = $parId[(int) $mm[1]] ?? null;
        if ($p === null) { return [404, ['description' => 'PRODUCT_NOT_FOUND']]; }
        $c = (float) ($p['manufacturing']['manufacturing_cost']['gross'] ?? 0);
        // Fictif : trois matières et un emballage qui font le coût réel du produit.
        return [200, ['data' => ['recipe' => ['elements' => [
            ['type' => 'material', 'name' => 'Farine T65', 'quantity_cost' => 0.12, 'unit_name' => 'kg', 'price_source' => 'LOCAL', 'calculated_req_price_gross' => round($c * 0.3, 4)],
            ['type' => 'recipe', 'name' => 'Garniture maison', 'quantity_cost' => 1, 'unit_name' => 'pièce', 'price_source' => 'LOCAL', 'calculated_req_price_gross' => round($c * 0.55, 4), 'elements' => [
                ['type' => 'material', 'name' => 'Beurre doux', 'quantity_cost' => 0.02, 'unit_name' => 'kg', 'price_source' => 'REFERENCE', 'calculated_req_price_gross' => round($c * 0.2, 4)]]]]],
            'packaging' => ['materials' => [['name' => 'Sachet kraft', 'quantity' => 1, 'unit_name' => 'pièce', 'price_source' => 'MISSING', 'cost_gross' => round($c * 0.15, 4)]]]]]];
    }
    if ($m === 'GET' && preg_match('#^/shops/3/products/(\d+)$#', $chem, $mm)) {
        $p = $parId[(int) $mm[1]] ?? null;
        return $p === null ? [404, ['description' => 'PRODUCT_NOT_FOUND']] : [200, ['data' => bancPdtFiche($p)]];
    }
    if ($m === 'PATCH' && preg_match('#^/shops/3/products/(\d+)/price$#', $chem, $mm)) {
        $id = (int) $mm[1];
        if (!isset($parId[$id])) { return [404, ['description' => 'FAILED_UPDATE_PRODUCT']]; }
        if ($id === 2300016) { return [422, ['description' => 'PRODUCT_PRICE_CONFLICTS_WITH_PROMOTION']]; }
        $E['prix'][$id] = (string) $b['portion_price']; bancPdtEtat($E);
        return [204, null];
    }
    if ($m === 'PATCH' && preg_match('#^/shops/3/product-portions/(\d+)/price$#', $chem, $mm)) {
        if (!isset($E['portions'][(int) $mm[1]])) { return [404, ['description' => 'PORTION_NOT_FOUND']]; }
        $E['portions'][(int) $mm[1]] = (string) $b['price']; bancPdtEtat($E);
        return [200, ['data' => ['id' => (int) $mm[1], 'shop_price_gross' => (string) $b['price']]]];
    }
    // Le stock des produits : le compte du magasin seulement (comme TF Buddy).
    if (str_starts_with($chem, '/panel/shops/3/inventory')) {
        if (!$magasin) { return [401, ['status' => 401, 'error' => 'INVALID_TOKEN']]; }
        if ($m === 'GET' && $chem === '/panel/shops/3/inventory') {
            $L = [];
            foreach ($parId as $p) {
                $s = $E['stock'][$p['id']] ?? null;
                $L[] = ['id_product' => $p['id'], 'name' => $p['name'], 'is_piece_based' => 1, 'is_divisible' => (int) $p['is_divisible'], 'inventory_tracking_enabled' => (int) $p['is_divisible'] ? 0 : 1,
                    'in_stock' => $s['in_stock'] ?? null, 'reserved_quantity' => $s['reserved_quantity'] ?? '0', 'inventory_initialized_at' => $s['inventory_initialized_at'] ?? null, 'last_movement_id' => $s['last_movement_id'] ?? '0'];
            }
            return [200, ['data' => $L]];
        }
        if ($m === 'GET' && $chem === '/panel/shops/3/inventory/movements') {
            // La forme réelle (product-stock/movements.twig, corrigée le 04/12/2026, E15) : `source` est l'origine (caisse,
            // production, appareil), jamais le type ; le sens est `direction` ; la raison dit le mouvement ; un delta absent est
            // une entrée historique. Les filtres q, type, reason, product_id ; 20 par page, `next_cursor`.
            $T = [['standard_production', 'in', 'production', 'Four 1'], ['order_sale', 'out', 'pos', 'Caisse 1'], ['order_sale', 'out', 'pos', 'Caisse 2'], ['expiration', 'out', 'production', null],
                ['inventory_gain', 'in', 'inventory', null], ['order_sale', 'out', 'webshop', null], ['carryover', 'in', 'closing', null]];
            $I = []; $k = 0;
            foreach (array_slice(array_values($parId), 0, 14) as $p) {
                foreach ([0, 1] as $j) {
                    [$raison, $sens, $src, $app] = $T[($k + $j) % 7];
                    $q = $raison === 'standard_production' ? 12 : ($raison === 'order_sale' ? 3 : ($raison === 'expiration' ? 1 : 2));
                    $hist = ($k * 2 + $j) === 5;
                    $I[] = ['id' => (string) (9000 + $k * 2 + $j), 'product_name' => $p['name'], 'product_code' => (string) $p['id'], 'quantity' => (string) $q,
                        'stock_quantity_delta' => $hist ? null : (string) ($sens === 'in' ? $q : -$q), 'stock_state_recorded' => !$hist, 'stock_before' => '10', 'stock_after' => (string) (10 + ($sens === 'in' ? $q : -$q)),
                        'direction' => $sens, 'reason' => $raison, 'source' => $src, 'source_reference' => $src === 'pos' ? 'T-' . (40210 + $k) : ($src === 'production' ? 'CUI-' . (300 + $k) : null),
                        'employee_name' => $app === null ? ['Julie', 'Marc', 'Inès'][$k % 3] : null, 'device_name' => $app, 'comment' => $raison === 'expiration' ? 'vitrine du soir' : null,
                        'created_at_local' => date('Y-m-d', strtotime('-' . ($k % 6) . ' days')) . ' ' . sprintf('%02d:%02d', 7 + $k % 9, ($k * 13 + $j * 23) % 60) . ':00'];
                }
                $k++;
            }
            $sens = $Q['direction'] ?? 'all';
            $typeDe = ['standard_production' => 'PRODUCTION', 'carryover' => 'PRODUCTION', 'order_sale' => 'SALE', 'expiration' => 'WASTE', 'inventory_gain' => 'ADJUSTMENT'];
            if ($sens !== 'all') { $I = array_values(array_filter($I, static fn ($x) => $x['direction'] === $sens)); }
            if (!empty($Q['type'])) { $I = array_values(array_filter($I, static fn ($x) => ($typeDe[$x['reason']] ?? '') === $Q['type'])); }
            if (!empty($Q['reason'])) { $I = array_values(array_filter($I, static fn ($x) => $x['reason'] === $Q['reason'])); }
            if (!empty($Q['product_id'])) { $I = array_values(array_filter($I, static fn ($x) => $x['product_code'] === (string) $Q['product_id'])); }
            if (($Q['q'] ?? '') !== '') { $I = array_values(array_filter($I, static fn ($x) => str_contains(mb_strtolower($x['product_name']), mb_strtolower((string) $Q['q'])) || $x['product_code'] === ltrim((string) $Q['q'], '#'))); }
            usort($I, static fn ($a, $b) => strcmp($b['created_at_local'], $a['created_at_local']));
            $de = (int) ($Q['cursor'] ?? 0);
            $page = array_slice($I, $de, 20);
            return [200, ['data' => ['filters' => $Q, 'reasons' => ['carryover', 'expiration', 'inventory_gain', 'order_sale', 'standard_production'], 'items' => $page,
                'summary' => ['received_quantity' => '168', 'sold_quantity' => '42', 'waste_quantity' => '3', 'adjustment_count' => 4, 'incomplete_count' => 1],
                'next_cursor' => $de + 20 < count($I) ? (string) ($de + 20) : null]]];
        }
        if ($m === 'POST' && preg_match('#^/panel/shops/3/inventory/(\d+)$#', $chem, $mm)) {
            $id = (int) $mm[1]; $s = $E['stock'][$id] ?? null;
            if ($s === null) { return [404, ['description' => 'PRODUCT_NOT_FOUND']]; }
            // Le contrôle de TF Buddy : ce que l'écran a lu doit être encore vrai.
            if ((string) ($b['expected_movement_id'] ?? '') !== (string) $s['last_movement_id'] || ($b['expected_initialized_at'] ?? null) !== $s['inventory_initialized_at']
                || abs((float) ($b['expected_in_stock'] ?? 0) - (float) ($s['in_stock'] ?? 0)) > 1e-9) {
                return [409, ['description' => 'INVENTORY_CONFLICT']];
            }
            $E['n']++;
            $E['stock'][$id] = ['in_stock' => (string) $b['in_stock'], 'reserved_quantity' => $s['reserved_quantity'], 'inventory_initialized_at' => $s['inventory_initialized_at'] ?? date('Y-m-d H:i:s'),
                'last_movement_id' => (string) (7000 + $E['n'])];
            bancPdtEtat($E);
            return [200, ['data' => ['id_shop' => 3, 'id_product' => $id, 'in_stock' => (string) $b['in_stock'], 'movement_id' => (string) (7000 + $E['n']), 'idempotent' => false]]];
        }
    }
    return [404, ['description' => 'NOT_FOUND_BANC']];
}

<?php
/**
 * [456] Audit UX, lot 5 — domaine Produkt (recettes, nouveaux produits, fiche produit, matières et achats) : pages fusionnées
 * (redirections, onglets), une seule édition par donnée, infos répétées retirées, accessibilité. Contrôles statiques et
 * appels purs (sans base « erp »).
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Controllers\Web\Recipe\RecipeController;
use App\Core\Web\{PageAccess, PageTabs, Rail};

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$src = fn(string $f) => (string) file_get_contents(__DIR__ . '/../' . $f);
$active = function (string $path, array $query = []): ?string {
    $g = PageTabs::forPath($path, $query);
    if ($g === null) return null;
    foreach ($g['tabs'] as $t) if ($t['active']) return $g['key'] . ' ' . $t['url'];
    return $g['key'] . ' -';
};

// --- n° 4 : une liste Receptury filtrée par type -----------------------------------------------------------------------
$check(array_column(PageTabs::GROUPS['recipes']['tabs'], 0) === ['/recipes', '/recipes?type=semi', '/recipes?type=composition', '/recipes/month'],
    'Receptury : tabs /recipes, ?type=semi, ?type=composition, month');
$check($active('/recipes') === 'recipes /recipes' && $active('/recipes', ['type' => 'semi']) === 'recipes /recipes?type=semi'
    && $active('/recipes', ['type' => 'composition']) === 'recipes /recipes?type=composition' && $active('/recipes/month') === 'recipes /recipes/month',
    'the tab follows ?type= on /recipes');
$check($active('/semi-products/4/edit') === 'recipes /recipes?type=semi' && $active('/compositions/9/calculation') === 'recipes /recipes?type=composition'
    && $active('/recipes/7/calculation') === 'recipes /recipes' && $active('/semi-products/new') === 'recipes /recipes?type=semi',
    'forms and calculations kept under /semi-products and /compositions highlight their type tab');
$check($active('/workshop/products') === 'products /workshop/products' && $active('/purchasing') === 'materials /purchasing' && $active('/logistics') === 'shipping_day /logistics',
    'other groups : matching unchanged');
$check(Rail::itemFor('/recipes?type=semi') === 'recipes' && PageAccess::keyFor('/recipes?type=semi') === 'products', 'rail entry and right of the typed list unchanged');
$check(RecipeController::listType('semi') === 'semi' && RecipeController::listType('composition') === 'composition' && RecipeController::listType('x') === 'product'
    && RecipeController::listType(['semi']) === 'product' && RecipeController::listType(null) === 'product', 'RecipeController::overview reads ?type= (unknown = finished products)');
$check(str_contains($src('App/Core/Routes/Recipe/SemiProductRoutes.php'), "\$r->addRoute('GET', '/semi-products', ['redirect' => '/recipes?type=semi']);")
    && str_contains($src('App/Core/Routes/Recipe/CompositionRoutes.php'), "\$r->addRoute('GET', '/compositions', ['redirect' => '/recipes?type=composition']);")
    && str_contains($src('App/Core/Routes/Recipe/SemiProductRoutes.php'), "'/semi-products/{id:\\d+}/calculation'"),
    '/semi-products and /compositions redirect to the list ; new / edit / calculation routes per type kept');
$check(!is_file(__DIR__ . '/../App/Views/recipe/semi_product/overview.view.php') && !is_file(__DIR__ . '/../App/Views/recipe/composition/overview.view.php')
    && !is_file(__DIR__ . '/../App/Views/recipe/_tabs.view.php'), 'old list views and the local tab bar removed (one copy)');
$ov = $src('App/Views/recipe/recipe/overview.view.php');
$check(substr_count($ov, 'btn btn-primary') === 1 && str_contains($ov, '<thead>' . "\n" . '                    <tr>') && str_contains($ov, 'visually-hidden">Akcje')
    && str_contains($ov, 'Brak receptur tego typu') && !str_contains($ov, 'competencyModal') && str_contains($ov, "downloadCSV('/ajax/recipes/final-recipes/costs/csv', {}, "),
    'recipe list : one primary action outside the title, <thead><tr>, hidden « Akcje », empty state, no competency window, CSV call fixed');
$form = $src('App/Views/recipe/_form.view.php');
$check(str_contains($form, "'list' => '/recipes?type=semi'") && str_contains($form, 'kompetencje dodaje administrator') && str_contains($form, 'data-form-back')
    && str_contains($form, 'Robi grupa <span class="fw-normal text-muted small">(zapis od razu)</span>') && str_contains($form, '<?php if ($isNew || empty($recipe_id)): ?>'),
    'recipe form : list by type, competency empty state says who adds them, auto-saved column marked, back warns, instruction edited on one page');

// --- n° 7 : « Robi grupa » en lecture seule sur la kalkulacja ------------------------------------------------------------
$calc = $src('App/Views/recipe/calculation.twig');
$check(!str_contains($calc, 'data-producer') && substr_count($calc, 'zmień w recepturze') === 2 && str_contains($calc, 'data-group-id') && !str_contains($calc, 'Rentowności'),
    'calculation : producing group read-only with « zmień w recepturze » (header and components) ; lead time still saved with the current group');
$check(str_contains($calc, 'role="tab"') && str_contains($calc, 'aria-selected') && str_contains($calc, 'rc-caret-btn') && str_contains($calc, 'aria-expanded'),
    'calculation : real ARIA tabs, tree rows open with a button (keyboard)');

// --- C-15, C-16, C-17, C-41 : un seul état pour un nouveau produit ; fiche = données + dziennik --------------------------
$tp = $src('App/Core/Routes/Product/TestProductRoutes.php');
$check(str_contains($tp, "\$r->addRoute('GET', '/test-products/{id:\\d+}/edit', ['redirect' => '/test-products/{id}/tablet']);")
    && str_contains($tp, "\$r->addRoute('GET', '/test-products/{idProduct:\\d+}/changelogs', ['redirect' => '/test-products/{idProduct}/tablet']);")
    && str_contains($tp, "\$r->addRoute('GET', '/test-product-stages', ['redirect' => '/test-products/pipeline']);")
    && !str_contains($tp, 'TestProductChangelogController') && !str_contains($tp, "'/ajax/test-products/{id:\\d+}', ["),
    'edit and changelog pages redirect to the card ; journal stages page to the board ; status PATCH removed');
$list = $src('App/Views/product/test_product/overview.view.php');
$check(!str_contains($list, 'id_status') && !str_contains($list, 'closest_deadline') && str_contains($list, 'DevProductService::STAGES') && str_contains($list, 'Data docelowa')
    && !str_contains($list, 'btn-group') && str_contains($list, '<thead>' . "\n" . '                    <tr>') && str_contains($list, 'Brak produktów w rozwoju'),
    'list : stage (same as the board) instead of status, target date instead of the last journal deadline, no Etapy/Lista toggle, empty state');
$card = $src('App/Views/product/test_product/tablet.twig');
$check(str_contains($card, 'id="dane"') && str_contains($card, 'action="{{ root }}/test-products/{{ product.id }}/edit"') && !str_contains($card, 'name="id_status"')
    && str_contains($card, 'id="dziennik"') && !str_contains($card, '/changelogs') && !str_contains($card, 'product.status'),
    'card : « Dane » section (without status) and read-only journal archive ; no status shown');
$check(!str_contains($src('App/Views/product/test_product/pipeline.twig'), 'aria-label="Widok"'), 'board : Etapy / Lista toggle left to the group tabs');
$repo = $src('App/Repositories/Product/Test/TestProductRepository.php');
$check(str_contains($repo, "COALESCE(d.stage, CASE tp.id_status WHEN 2 THEN 'launch' WHEN 3 THEN 'launched' ELSE 'idea' END) AS stage")
    && str_contains($src('App/Repositories/Workshop/DevProductRepository.php'), "COALESCE(d.stage, CASE tp.id_status WHEN 2 THEN 'launch' WHEN 3 THEN 'launched' ELSE 'idea' END) AS stage"),
    'list and board compute the stage the same way (stored stage, else old status)');
$check(\App\Controllers\Web\Product\TestProductController::DATA_FIELDS === ['id_type', 'name', 'id_category', 'id_section', 'label_type'], 'card data form never writes the status');

// Requête de la liste sur une base jetable : l'étape affichée suit l'étape enregistrée, sinon l'ancien statut.
try {
    $pdo = new PDO(getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('DROP DATABASE IF EXISTS erp_ux5_produkt_test'); $pdo->exec('CREATE DATABASE erp_ux5_produkt_test'); $pdo->exec('USE erp_ux5_produkt_test');
    $pdo->exec('CREATE TABLE test_product (id INT PRIMARY KEY, name VARCHAR(80), label_type INT, id_category INT NULL, id_status INT NULL, id_type INT)');
    $pdo->exec('CREATE TABLE category_product (id INT PRIMARY KEY, name VARCHAR(80))');
    $pdo->exec('CREATE TABLE test_product_type (id INT PRIMARY KEY, name VARCHAR(80))');
    $pdo->exec('CREATE TABLE n_dev_product (id_test_product INT PRIMARY KEY, stage VARCHAR(20) NULL, target_date DATE NULL, id_group INT NULL)');
    $pdo->exec('CREATE TABLE n_prod_group (id INT PRIMARY KEY, name_pl VARCHAR(80))');
    $pdo->exec("INSERT INTO test_product VALUES (1, 'A', 0, NULL, 3, 1), (2, 'B', 0, NULL, 1, 1), (3, 'C', 0, NULL, 3, 1)");
    $pdo->exec("INSERT INTO test_product_type VALUES (1, 'Produkt')");
    $pdo->exec("INSERT INTO n_dev_product VALUES (3, 'test2', '2026-12-20', 5)");
    $pdo->exec("INSERT INTO n_prod_group VALUES (5, 'Piekarnia')");
    preg_match('/\$sql = "(SELECT.*?)";/s', $repo, $m);
    $rows = $pdo->query(str_replace('$this->table', 'test_product', $m[1]))->fetchAll(PDO::FETCH_ASSOC);
    $by = array_column($rows, null, 'id');
    $check($by[1]['stage'] === 'launched' && $by[2]['stage'] === 'idea' && $by[3]['stage'] === 'test2' && $by[3]['group_name'] === 'Piekarnia' && $by[3]['target_date'] === '2026-12-20',
        'list query on a throwaway base : stored stage wins over the old status (no data rewritten)');
    $pdo->exec('DROP DATABASE erp_ux5_produkt_test');
} catch (PDOException $e) {
    $check(false, 'throwaway base : ' . $e->getMessage());
}
$check(str_contains($src('App/Views/product/launches_review.twig'), 'Wprowadzenia — przegląd miesiąca') && str_contains($src('public/assets/js/product/launches-review.js'), "title: 'Wprowadzenia — przegląd miesiąca'"),
    'n° 19 : launches review renamed « Wprowadzenia — przegląd miesiąca »');

// --- n° 6 / C-11, C-26, C-35, C-39, C-50, C-51 : Karty produktów ---------------------------------------------------------
$pjs = $src('public/assets/js/workshop/products.js');
$check(!str_contains($pjs, "href=\"#/new\"") && str_contains($pjs, "function newProductBtn()") && substr_count($pjs, 'header(newProductBtn()') === 3
    && str_contains($pjs, '/products/new-with-recipe"><i class="bi bi-plus"></i> ${esc(t(\'new_product\'))}'),
    'product cards : one « Nowy produkt » (the wizard) on the list and the categories ; « Nowa karta » removed');
$check(str_contains($src('App/Views/product/product/wizard.twig'), '/products/new">Tylko produkt, bez receptury'), '/products/new kept as the secondary « bez receptury » link of the wizard');
$check(!str_contains($pjs, '/workshop/stock"><i') && !str_contains($pjs, '/workshop/stock/mts"><i') && str_contains($pjs, "aria-current=\"page\"' : ''"),
    'product cards : two views only (list, categories) ; warehouse links left to the Magazyn entry');
$check(!str_contains($pjs, 'class="btn btn-sm btn-primary" data-recalc-all') && str_contains($pjs, 'name="search" placeholder="${esc(t(\'search\'))}" aria-label=')
    && str_contains($pjs, 'name="erp" aria-label='), 'product cards : recalculation not a second primary ; search and filters labelled');
$tw = $src('App/Views/workshop/products.twig');
$check(!str_contains($tw, 'aria-live') && !str_contains($tw, 'Fiches produits') && !str_contains($tw, 'Chargement'), 'product cards page : no aria-live on the whole app, title and loading in Polish');
$pl = json_decode($src('public/resources/lang/ui/pl/workshop.json'), true);
$fr = json_decode($src('public/resources/lang/ui/fr/workshop.json'), true);
$check(($pl['new_product'] ?? '') === 'Nowy produkt' && ($fr['new_product'] ?? '') !== '' && !str_contains($pl['st.params'], 'tydz.') && !str_contains($pl['new.title'], 'produkcyjna'),
    'labels : « Nowy produkt », « tyg. » everywhere, no « karta produkcyjna »');
$check(str_contains($src('App/Views/layouts/base.twig'), '<div id="snackbar" role="status" aria-live="polite">') && str_contains($src('App/Views/page_components/footer.view.php'), '<div id="snackbar" role="status" aria-live="polite">'),
    'messages announced by the snackbar (status region) instead');

// --- C-14 : prix standard — une page d'édition (fiche, étape 9), Cennik ogólny en lecture avec lien ---------------------
$gpl = $src('App/Views/product/price/general_price_list.view.php');
$check(str_contains($gpl, "\$editInCard = \\App\\Core\\Web\\PageAccess::visible('/workshop/products');") && str_contains($gpl, '/workshop/products#/product/<?= (int) $row[\'id\'] ?>?step=9')
    && str_contains($gpl, '<?php if ($editInCard): ?>') && !str_contains($gpl, 'href="#"') && str_contains($pjs, "call(base + '/standard-price', 'PATCH'"),
    'general price list : read-only with « Zmień w karcie » (step 9, same API) ; inline edit only for users without product cards (rights unchanged)');

// --- Matières, achats, fournisseurs, SOP (n° 10, n° 11, C-20, C-21, C-23, C-24, C-28, C-29, C-33, C-35, C-44, C-46, C-49, C-50)
$ml = $src('App/Views/material/list.twig');
$check(!str_contains($ml, 'badge-package') && !str_contains($ml, 'icon-package') && !str_contains($ml, 'translations.filter_by_type') && substr_count($ml, 'package-toggle') >= 2
    && str_contains($ml, 'id="searchMaterials"' . "\n" . '                               aria-label=') && str_contains($ml, '/purchasing/materials/{{ material.id }}') && str_contains($ml, "get('allergens')"),
    'materials : « Część opakowania » once (the switch), labelled filters, price links to the cost card, ?allergens= opens the window');
$mp = $src('App/Views/material/price/edit.view.php');
$check(str_contains($mp, '<thead>' . "\n" . '                            <tr>') && str_contains($mp, '>Surowiec</th>') && str_contains($mp, '/purchasing/materials/<?= (int) $row[\'id\'] ?>') && str_contains($mp, 'aria-label="Wyszukaj surowiec'),
    'material prices : <thead><tr>, « Surowiec », name opens the cost card, search labelled');
$me = $src('App/Views/material/material/edit.view.php');
$check(str_contains($me, 'Edytuj surowiec') && !str_contains($me, 'nie istnieje nie istnieje') && str_contains($me, '&amp;allergens=') && str_contains($me, 'Cena, historia i oferty'),
    'material card : right titles, direct access to price and allergens');
$po = $src('App/Views/purchasing/overview.twig');
$check(str_contains($po, '/workshop/supply#tab=prices') && str_contains($po, '/purchasing/cost-review') && !str_contains($po, 'Zapytaj dostawców') && !str_contains($po, 'href="?filter=offer">' . "\n")
    && str_contains($po, 'class="at-seg"') && str_contains($po, 'aria-label="Szukaj surowca"') && !preg_match('/<a class="at-tile/', $po),
    'material costs : cross-links to « Ceny i dostawcy » and the month review, no tender tile, tiles not links, filters as a segmented control');
$check(str_contains($src('App/Views/purchasing/cost_review.twig'), 'Koszty surowców — przegląd miesiąca') && str_contains($src('public/assets/js/purchasing/cost-review.js'), "title: 'Koszty surowców — przegląd miesiąca'"),
    'n° 11 / C-20 : the monthly assistant is « Koszty surowców — przegląd miesiąca »');
$check(str_contains($src('App/Views/purchasing/nc.twig'), 'id="nc-{{ nc.id }}"') && str_contains($src('public/assets/js/purchasing/nc-review.js'), '/purchasing/nc#nc-${r.id}')
    && str_contains($src('App/Views/purchasing/receiving.twig'), '/purchasing/nc#nc-{{ n.id }}'), 'C-24 : assistants open the NC in the register');
$check(!str_contains($src('App/Views/purchasing/offers.twig'), "'btn-primary' : 'btn-outline-primary'") && !str_contains($src('App/Views/purchasing/nc.twig'), "'btn-primary' : 'btn-outline-primary'"),
    'offers and NC : filters no longer look like primary buttons');
$so = $src('App/Views/supplier/material/overview.view.php');
$check(str_contains($so, 'E-mail zamówień') && str_contains($so, 'Dni dostaw') && str_contains($so, '?show=all') && str_contains($so, 'Brak dostawców') && !str_contains($so, 'TODO')
    && str_contains($src('App/Repositories/Supplier/MaterialSupplierRepository.php'), 'function getForList(bool $all = false)'),
    'suppliers : active state, order e-mail, delivery days, active / all filter, empty state');
$sop = $src('App/Views/sop/index.twig');
$check(!str_contains($sop, 'onclick="location.href') && str_contains($sop, '/sop/{{ s.id }}/edit">{{ s.title }}</a>') && !str_contains($sop, '#eef3ff'), 'SOP : row reachable by keyboard (link), token colours');
$check(str_contains($src('App/Views/settings/ksef_purchase_invoices.view.php'), '<a class="btn btn-outline-primary" href="<?= ROOT ?>/workshop/supply#tab=invoices">'), 'n° 10 : KSeF viewer links to Zaopatrzenie › Faktury, one primary action');

// --- C-38, C-40 : formulaire « bez receptury » adaptatif, mêmes mots pour la même notion -------------------------------------
$pn = $src('App/Views/product/product/new.view.php');
$check(!preg_match('/class="col-[0-9]+"><\/div>/', $pn) && str_contains($pn, 'col-12 col-md-6') && str_contains($pn, '/products/new-with-recipe'), '/products/new : responsive grid, link back to the wizard');
$check(str_contains($src('public/resources/lang/page/pl/material.json'), '"price_per_1000": "Cena / 1000 jedn."') && str_contains($src('App/Views/product/price/general_price_list.view.php'), '>Dział</th>'),
    'glossary : « Cena / 1000 jedn. » like the prices page ; « Dział » instead of « Sekcja » in the price list');

echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);

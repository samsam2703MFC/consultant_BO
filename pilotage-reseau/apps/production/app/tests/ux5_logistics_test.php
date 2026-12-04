<?php
/**
 * [458] Audit UX du 04.12.2026, lot 5, domaine E (logistique, finances, transporteurs, documents, expéditions) :
 * pages en double, informations répétées, UX et accessibilité. Contrôles statiques (routes, vues) et base jetable
 * (tables minimales créées ici) pour ce qui écrit en base.
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/../App/Core/functions.php';

use App\Core\Web\PageAccess;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$app = dirname(__DIR__);
$view = fn(string $name) => (string) file_get_contents($app . '/App/Views/' . $name);
$asset = fn(string $name) => (string) file_get_contents($app . '/public/assets/' . $name);
$all = FastRoute\simpleDispatcher(require $app . '/App/Core/Routes/routes.php');
$route = function (string $method, string $path) use ($all) {
    $r = $all->dispatch($method, $path);
    return $r[0] === FastRoute\Dispatcher::FOUND ? $r[1] : null;
};

// Twig : chaque vue touchée compile.
define('ROOT', '');
$loader = new \Twig\Loader\FilesystemLoader($app . '/App/Views');
$twig = new \Twig\Environment($loader, ['cache' => false]);
$twig->addExtension(new \App\Core\Twig\AppExtension([]));
$compiles = function (string $name) use ($twig, $loader): bool {
    try { $twig->compileSource($loader->getSourceContext($name)); return true; } catch (\Throwable $e) { echo "     {$name} : {$e->getMessage()}\n"; return false; }
};

// ---------------------------------------------------------------------------------------------------------------
// Lot F n° 12 / E-23 / E-44 : une seule liste de véhicules (Logistyka › Pojazdy i kierowcy).
$check(($route('GET', '/product-carriers/7/vehicles')['redirect'] ?? null) === '/logistics/vehicles?carrier={idCarrier}', 'F12 : liste du transporteur → /logistics/vehicles?carrier=');
$check(($route('GET', '/product-carrier-vehicles/9/edit')['redirect'] ?? null) === '/logistics/vehicles?vehicle={id}', 'F12 : édition du véhicule → /logistics/vehicles?vehicle=');
$check($route('POST', '/product-carrier-vehicles/9/edit') === null, 'F12 : ancien POST d\'édition retiré');
$check(($route('GET', '/product-carrier-vehicles/9/delete')['method'] ?? null) === 'deleteVehicle' && ($route('POST', '/product-carrier-vehicles/9/delete')['method'] ?? null) === 'deleteVehicle', 'F12 : suppression gardée (page de confirmation)');
$check(PageAccess::keyFor('/logistics/vehicles') === 'logistics' && PageAccess::keyFor('/product-carriers/7/vehicles') === 'shipping', 'F12 : changement de droit validé (shipping → logistics)');
$check(!is_file($app . '/App/Views/carrier/product/vehicle/overview.view.php') && !is_file($app . '/App/Views/carrier/product/vehicle/edit.view.php'), 'F12 : anciennes vues supprimées');
$vehicles = $view('logistics/vehicles.twig');
$check(str_contains($vehicles, 'name="driver_email"') && str_contains($vehicles, '/product-carrier-vehicles/{{ v.id }}/delete') && str_contains($vehicles, 'carrier_filter'), 'F12 : données chauffeur, suppression et filtre transporteur sur /logistics/vehicles');
$check(substr_count($vehicles, 'btn-primary') === 1, 'E-39 : une seule action principale sur /logistics/vehicles');
$check(str_contains($vehicles, '{{ root }}/logistics/deliveries">QR trasy'), 'E-42 : QR de tournée → /logistics/deliveries');
$carriers = $view('carrier/product/overview.view.php');
$check(str_contains($carriers, '/logistics/vehicles?carrier=') && !str_contains($carriers, 'table-striped') && str_contains($carriers, '<thead><tr>') && str_contains($carriers, 'Brak przewoźników'), 'E-43 / E-56 : liste des transporteurs');
$check(!str_contains($view('carrier/product/delete.view.php'), 'dostawcę') && !str_contains($view('carrier/product/vehicle/delete.view.php'), '$id?>/vehicles'), 'E-44 : libellés et lien de retour');
$check($compiles('logistics/vehicles.twig'), 'vehicles.twig compile');

// ---------------------------------------------------------------------------------------------------------------
// E-18 / E-19 / E-20 / E-53 / E-54 : Plan dnia sans remorque ni cartes camion ; véhicule et ordre dans « Załadunek ciężarówki ».
$day = $view('logistics/day.twig');
$check(!str_contains($day, 'lt61-truck') && !str_contains($day, 'at-logi-trucks') && !str_contains($day, 'data-lt-drop') && !str_contains($day, "'/ajax/logistics/stops', 'PUT', {date, customers: now}"), 'E-18 / E-20 : remorque et cartes camion retirées de /logistics');
$check(str_contains($day, '/logistics/loading?date={{ date }}&amp;vehicle={{ v.id }}') && str_contains($day, 'Przypisz pojazd w Załadunku ciężarówki'), 'E-18 / E-19 : lien « Otwórz załadunek » par véhicule et « Bez pojazdu »');
$card = $view('logistics/_customer_card.twig');
$check(!preg_match('/<select[^>]*data-field="vehicle_id"/', $card) && str_contains($card, '<input type="hidden" data-field="vehicle_id"') && str_contains($card, 'zmień w Załadunku ciężarówki'), 'E-19 : véhicule en lecture seule sur la fiche client du jour');
$contrast = function (string $hex): float {
    $c = array_map(fn($i) => hexdec(substr(ltrim($hex, '#'), $i, 2)) / 255, [0, 2, 4]);
    $c = array_map(fn($x) => $x <= 0.03928 ? $x / 12.92 : (($x + 0.055) / 1.055) ** 2.4, $c);
    return 1.05 / (0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2] + 0.05);
};
$board = $asset('js/logistics/board.js');
foreach (['day.twig ltColors' => [$day, "/ltColors = \\[([^\\]]+)\\]/"], '_customer_card layerColors' => [$card, "/layerColors = \\[([^\\]]+)\\]/"], 'board.js COLORS' => [$board, "/const COLORS = \\[([^\\]]+)\\]/"]] as $label => [$src, $re]) {
    preg_match($re, $src, $m);
    preg_match_all('/#[0-9a-fA-F]{6}/', $m[1] ?? '', $hex);
    $min = $hex[0] ? min(array_map($contrast, $hex[0])) : 0;
    $check(count($hex[0]) === 8 && $min >= 4.5, sprintf('E-53 : %s, blanc ≥ 4,5:1 (min %.2f)', $label, $min));
}
$check(str_contains($board, 'data-move="-1"') && str_contains($board, 'aria-label="Wyżej : ${esc(c.name)}"'), 'E-54 : ordre de déchargement au clavier (↑ / ↓)');
$check(!preg_match('/[⚠✓📲↺✕]/u', $board), 'E-50 : plus d\'emoji dans board.js');
// E-21 / E-22 / E-40 : une seule navigation (bande d'étapes), même libellé étape = onglet = titre.
$check(PageAccess::keyFor('/logistics') === 'logistics' && \App\Core\Web\PageTabs::html('', '/logistics', '2026-12-04') === '' && \App\Core\Web\PageTabs::html('', '/logistics/week') !== '', 'E-21 : barre d\'onglets « Dzień wysyłki » non dessinée (les autres groupes oui)');
$steps = (string) file_get_contents($app . '/App/Services/Logistics/ShippingDayService.php');
preg_match_all("/\\['label' => '([^']+)'/", $steps, $labels);
$tabs = array_map(fn($t) => $t[1], \App\Core\Web\PageTabs::GROUPS['shipping_day']['tabs']);
$check(array_values(array_diff($labels[1], ['KSeF i sklepy'])) === $tabs, 'E-21 / E-40 : étapes = onglets, même ordre et mêmes libellés');
$check(!str_contains($view('logistics/_board.twig'), 'lg-tabs') && !str_contains($view('logistics/_board.twig'), 'name="date"') && str_contains((string) file_get_contents($app . '/App/Core/Twig/AppExtension.php'), 'class="at-day-pick"'), 'E-21 / E-22 : 3e barre retirée, jour choisi dans la bande');
foreach (['logistics/day.twig' => 'Plan dnia', 'logistics/notices.twig' => 'Powiadomienia klientów', 'logistics/documents.twig' => 'Dokumenty dla kierowców', 'logistics/deliveries.twig' => 'Potwierdzenia dostaw'] as $file => $title) {
    $src = $view($file);
    $check(str_contains($src, "<h3>{$title}</h3>") && !preg_match('/name="date"[^>]*onchange|type="date" name="date"|type="date" class="form-control" name="date"/', $src), "E-22 / E-40 : {$file} — titre « {$title} », pas de 2e choix du jour");
}
$check(!str_contains($view('logistics/documents.twig'), 'background:#8D1D2C') && substr_count($view('logistics/documents.twig'), 'btn-primary') === 1, 'E-48 : bandeau bordeaux retiré, une action principale');
$check(!str_contains($view('logistics/deliveries.twig'), 'Livraisons confirmées'), 'E-36 : sous-titre en polonais seul');
$wizard = $view('shipping/wizard.twig');
$check(str_contains($wizard, 'if (state.date) toClients();') && !str_contains($wizard, "toggle('btn-success'"), 'E-58 : assistant au 2e pas quand le jour est connu ; E-39 : action principale gardée');
foreach (['logistics/day.twig', 'logistics/_customer_card.twig', 'logistics/_board.twig', 'logistics/notices.twig', 'logistics/documents.twig', 'logistics/deliveries.twig', 'logistics/plan.twig', 'logistics/tours.twig', 'shipping/wizard.twig', 'logistics/loading.twig', 'logistics/live.twig'] as $file) {
    $check($compiles($file), "{$file} compile");
}

// ---------------------------------------------------------------------------------------------------------------
// E-27 : le prix de vente ne s'écrit plus par la fenêtre « Akcja produktu » ; elle prépare la proposition dans l'Asystent cen.
$cat = $view('finances/product-margin/categories.twig');
$cmc = (string) file_get_contents($app . '/App/Controllers/Web/Finances/Product/CategoryMarginController.php');
$check(!str_contains($cat, "paRequest('set_price'") && str_contains($cat, "/finances/price-wizard?product=") && !str_contains($cat, 'border-primary') && !str_contains($cat, 'card border-danger'), 'E-27 / E-10 : fenêtre → Asystent cen, sections neutres');
$check(!str_contains($cmc, 'standardPriceService->change(') && preg_match("/case 'set_price':\\s*return \\\$this->json\\(\\[\\s*'ok'\\s*=> false/", $cmc) === 1 && str_contains($cmc, '], 410);'), 'E-27 : set_price refusé côté serveur (410, renvoi vers l\'assistant)');
$pw = $asset('js/finances/price-wizard.js');
$check(str_contains($pw, 'function applyPrefill()') && str_contains($pw, "q.get('product')") && substr_count($pw, 'SELECTABLE.includes(p.status)') === 1, 'E-27 : l\'assistant reprend ?product=&price= (seul ce produit coché)');
$check(str_contains($view('finances/product-margin/_clients.twig'), '/finances/price-wizard'), 'E-27 : « Ceny klientów » dit ce qui la distingue de l\'assistant');
$check($compiles('finances/product-margin/categories.twig') && $compiles('finances/product-margin/_clients.twig'), 'vues marges compilent');

// ---------------------------------------------------------------------------------------------------------------
// Lot F n° 17 / E-31 / E-49 : trois vues du stock de produits finis reliées, titres clairs, onglets du design system.
$sp = $view('logistics/stock_pallets.twig');
$check(str_contains($sp, 'href="{{ root }}/workshop/stock"') && str_contains($sp, 'href="{{ root }}/workshop/stock/mts"') && str_contains($sp, 'class="at-page-tabs"') && !str_contains($sp, '.sp-tab.on'), 'F17 / E-49 : /logistics/stock → deux vues Magazyn, onglets §7.7');
$prod = $asset('js/workshop/products.js');
$check(str_contains($prod, '/logistics/stock">') && str_contains($prod, "'view.levels_subtitle'") && str_contains($prod, "'view.stock_subtitle'"), 'F17 : /workshop/stock et /mts → sous-titre propre et liens croisés');
foreach (['pl', 'fr'] as $lang) {
    $json = json_decode((string) file_get_contents($app . "/public/resources/lang/ui/{$lang}/workshop.json"), true);
    $check(is_array($json) && isset($json['view.levels_subtitle'], $json['view.stock_subtitle'], $json['view.same_stock'], $json['view.pallets_link']), "F17 : libellés {$lang}");
}
$check(!str_contains($asset('css/logistics-plan.css'), 'button.on { background: var(--at-primary)'), 'E-49 : onglets du plan sans fond bordeaux');
$check($compiles('logistics/stock_pallets.twig'), 'stock_pallets.twig compile');

// ---------------------------------------------------------------------------------------------------------------
// Documents : E-29 / E-45 / E-46 / E-47 / E-56 / E-57.
$wdt = $view('document/wdt/edit_products.view.php');
$check(!str_contains($wdt, "<td><?= \$row['id_product'] ?></td>") && !str_contains($wdt, 'enableUpdate') && str_contains($wdt, '<thead><tr>') && str_contains($wdt, 'aria-label="Cena / karton'), 'E-45 / E-56 / E-57 : WDT — sans identifiant interne, prix modifiable tout de suite');
$diff = $view('document/difference/edit_comment.view.php');
$check(str_contains($diff, "\$e(\$reason['name'])") && !str_contains($diff, 'getJSON(') && str_contains($diff, '/ajax/difference-documents/${row.dataset.doc}/products/') && !str_contains($diff, 'bg-light-danger'), 'E-45 / E-55 : différences — raisons nommées, enregistrement sur la vraie route, état en mot');
$ship = $view('document/shipping/overview.view.php');
$check(str_contains($ship, "'accepted' => ['Przyjęta'") && str_contains($ship, 'id="shipmentsEmpty"') && !str_contains($ship, 'btn btn-sm btn-primary') && str_contains($ship, 'row.dataset.date === date'), 'E-46 / E-39 : /shipments — statut KSeF traduit, dates, état vide, plus de primaire par ligne');
$inv = $view('document/invoice/overview.view.php');
$check(str_contains($inv, '<h3>Faktury</h3>') && str_contains($inv, 'Utwórz fakturę') && str_contains($inv, 'aria-label="Zamknij"') && str_contains($inv, '<thead><tr>'), 'E-47 / E-56 / E-57 : liste des factures');
$new = $view('document/invoice/new.view.php');
$check(str_contains($new, 'Wszystkie faktury') && !str_contains($new, 'Archiwum faktur') && str_contains($new, 'aria-label="Usuń produkt'), 'E-47 / E-57 : formulaire de facture');
$pro = $view('document/proforma/overview.view.php');
$check(str_contains($pro, '<h3>Proformy</h3>') && str_contains($pro, "/finances/payments-day?proforma=") && str_contains($pro, "PageAccess::visible('/finances/payments-day')"), 'E-29 / E-47 : proforma — « Zapisz wpłatę » vers Płatności dnia (bouton gardé sans ce droit)');
$check(str_contains($asset('js/finances/payments-day.js'), "get('proforma')") && !str_contains($view('finances/payments_day.twig'), 'Finanse › Należności'), 'E-29 / E-40 : Płatności dnia reprend ?proforma=, fil d\'Ariane faux retiré');
foreach (['document/wdt/edit_products.view.php', 'document/difference/edit_comment.view.php', 'document/shipping/overview.view.php', 'document/invoice/overview.view.php', 'document/invoice/new.view.php', 'document/proforma/overview.view.php', 'carrier/product/overview.view.php', 'carrier/product/vehicle/delete.view.php'] as $file) {
    $out = []; exec('php -l ' . escapeshellarg($app . '/App/Views/' . $file) . ' 2>&1', $out, $code);
    $check($code === 0, "php -l {$file}");
}

// ---------------------------------------------------------------------------------------------------------------
// Info répétée et UX : E-26 / E-28 / E-30 / E-32 à E-35 / E-37 / E-38 / E-39 / E-40 / E-41 / E-50 / E-51 / E-52 / E-55.
$week = $view('logistics/week.twig');
$check(!preg_match('/at-tile-(ok|warn|danger)/', $week) && !str_contains($week, 'speedometer2"></i> Średnie') && str_contains($week, '<span class="tag-stop">przeładowany</span>'), 'E-32 / E-41 / E-55 : semaine — tuiles en double retirées, surcharge dite en mot');
$iss = $view('shipping/issues.twig');
$check(!str_contains($iss, 'at-tile-label"><i class="bi bi-hourglass-split"></i> Do decyzji') && str_contains($iss, '.si-pos,.si-neg{color:var(--ink') && str_contains($iss, 'dopłata od klienta'), 'E-35 / E-55 : différences — compteurs une fois, montants sans rouge trompeur');
$cv = $view('finances/client_volume.twig');
$check(str_contains($cv, "can_see('/finances/sales-analytics')") && str_contains($cv, "nv >= pv ? '↑' : '↓'"), 'E-30 / E-55 : volume clients — tableau entreprise en lien (gardé sans le droit), flèche avec la couleur');
$pm = $view('finances/product-margin/overview.twig');
$ca = $view('finances/cost-analysis/overview.twig');
$check(!str_contains($pm, 'BANER PODSTAWY') && !str_contains($pm, 'product_margin_locked_basis') && str_contains($pm, '/finances/cost-analysis') && str_contains($ca, '/finances/product-margin') && substr_count($ca, 'fs-4 fw-bold') === 5, 'E-28 / E-33 / E-34 : marges — base dite une fois, KPI non répétés, liens croisés');
$check(str_contains($view('finances/price-wizard.twig'), '<h3>Asystent cen</h3>') && !str_contains($asset('js/finances/price-wizard.js'), '✓'), 'E-40 / E-50 / E-52 : Asystent cen — titre = onglet, sans emoji');
$check(substr_count($cat, 'btn-primary') === 2 && str_contains($cat, 'class="btn btn-outline-secondary" id="recalcAllBtn"'), 'E-39 : Marża kategorii — une action principale (plus celle de la fenêtre)');
$check(str_contains($steps, "'/shipments?type=ksef-pending'") && !str_contains($view('shipping/wizard.twig'), 'client-orders/queue?rule=ksef'), 'E-26 : étape KSeF → Wysyłki i dokumenty filtrée');
$check(!str_contains($asset('js/logistics/delivery-notices-check.js'), 'n_delivery_notice') && !str_contains($asset('js/shipping/invoices-ksef-day.js'), 'ksef_day.') && !str_contains($asset('js/logistics/delivery-notices-check.js'), 'jak pasek'), 'E-37 / E-51 : assistants sans clé technique ni phrase répétée');
$atelier = $asset('css/atelier.css');
$check(!str_contains($atelier, '.lg-bar i.is-info { background: #1f4f7a; }') && !str_contains($atelier, '.tw-alert.info > .bi { color: #2a78d6; }') && !str_contains($view('logistics/vehicles.twig'), 'at-pill-info') && !str_contains($atelier, 'rgba(43,95,158,.07)') && !str_contains($atelier, '.tw-tile.warn b { color: #b3261e; }'), 'E-38 : bleus hors design system retirés, « à vérifier » en or');
foreach (['logistics/week.twig', 'shipping/issues.twig', 'finances/client_volume.twig', 'finances/product-margin/overview.twig', 'finances/cost-analysis/overview.twig', 'finances/price-wizard.twig', 'finances/payments_day.twig'] as $file) {
    $check($compiles($file), "{$file} compile");
}

// Base jetable : données du véhicule et du chauffeur enregistrées par la ligne du véhicule.
$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
$pdo = null;
try {
    $pdo = new PDO($dsn . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) {
    echo "skip DB : {$e->getMessage()}\n";
}
if ($pdo) {
    $db = 'erp_ux5_logistics_test';
    $pdo->exec("DROP DATABASE IF EXISTS {$db}");
    $pdo->exec("CREATE DATABASE {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
    $pdo->exec("USE {$db}");
    try {
        $pdo->exec('CREATE TABLE n_prod_param (code VARCHAR(80) PRIMARY KEY, value TEXT NULL, default_value TEXT NULL, value_type VARCHAR(20) NULL)');
        $pdo->exec('CREATE TABLE carrier (id INT PRIMARY KEY, name VARCHAR(100), active TINYINT(1) DEFAULT 1)');
        $pdo->exec('CREATE TABLE carrier_vehicle (id INT AUTO_INCREMENT PRIMARY KEY, id_carrier INT, regis_num VARCHAR(60), driver_name VARCHAR(100), driver_surname VARCHAR(100), driver_phone VARCHAR(40), driver_email VARCHAR(120))');
        $pdo->exec('CREATE TABLE n_vehicle (id_carrier_vehicle INT PRIMARY KEY, pallet_places INT NOT NULL, max_load_kg INT NULL, departure_time TIME NULL, trips_per_week TINYINT UNSIGNED NOT NULL DEFAULT 1,
            active TINYINT(1) NOT NULL DEFAULT 1, notes VARCHAR(255) NULL, id_driver INT NULL, updated_by INT NULL)');
        $pdo->exec("INSERT INTO carrier VALUES (1, 'Trans', 1)");
        $pdo->exec("INSERT INTO carrier_vehicle VALUES (1, 1, 'DX 1', 'Jan', 'K', '600', ''), (2, 1, NULL, '', '', '', '')");
        $pdo->exec("INSERT INTO n_vehicle (id_carrier_vehicle, pallet_places) VALUES (1, 10), (2, 33)");
        $service = new \App\Services\Logistics\LogisticsService(new \App\Repositories\Logistics\LogisticsRepository($pdo), new \App\Repositories\Workshop\ParamRepository($pdo), null);
        $row = fn(int $id) => $pdo->query("SELECT cv.*, v.pallet_places FROM carrier_vehicle cv JOIN n_vehicle v ON v.id_carrier_vehicle = cv.id WHERE cv.id = {$id}")->fetch();
        $refused = function (callable $fn): bool { try { $fn(); return false; } catch (\App\Exceptions\CustomException) { return true; } };
        // Sans les champs d'identité : seule la capacité change (rejet impossible d'une immatriculation vide).
        $service->saveVehicle(2, ['pallet_places' => 20], 1);
        $check($row(2)['pallet_places'] == 20 && $row(2)['regis_num'] === null, 'F12 : capacité seule, identité intacte');
        $service->saveVehicle(1, ['pallet_places' => 12, 'regis_num' => ' DX 9 ', 'driver_name' => 'Anna', 'driver_surname' => 'Nowak', 'driver_phone' => '601', 'driver_email' => 'a@b.pl'], 1);
        $r = $row(1);
        $check($r['regis_num'] === 'DX 9' && $r['driver_name'] === 'Anna' && $r['driver_surname'] === 'Nowak' && $r['driver_phone'] === '601' && $r['driver_email'] === 'a@b.pl' && $r['pallet_places'] == 12, 'F12 : identité et chauffeur enregistrés');
        $check($refused(fn() => $service->saveVehicle(1, ['pallet_places' => 12, 'regis_num' => ' '], 1)) && $refused(fn() => $service->saveVehicle(1, ['pallet_places' => 12, 'regis_num' => 'X', 'driver_email' => 'zz'], 1)), 'F12 : immatriculation vide ou e-mail faux refusés');
        $check(count(array_filter((new \App\Repositories\Logistics\LogisticsRepository($pdo))->vehicles(), fn($v) => array_key_exists('driver_email', $v))) === 2, 'F12 : la liste lit les données du chauffeur');
        // E-45 : enregistrement du motif de différence (l'ancien appel update() avec de mauvais arguments échouait toujours).
        $pdo->exec('CREATE TABLE document_order_shipping_difference_products (id INT AUTO_INCREMENT PRIMARY KEY, id_document_order_shipping_difference INT, id_product INT, product_name VARCHAR(100), difference_reason VARCHAR(255) NULL)');
        $pdo->exec("INSERT INTO document_order_shipping_difference_products (id_document_order_shipping_difference, id_product, product_name) VALUES (5, 10, 'A'), (5, 11, 'B'), (6, 10, 'A')");
        $diffService = (new ReflectionClass(\App\Services\Document\OrderShippingDifferenceService::class))->newInstanceWithoutConstructor();
        $prop = new ReflectionProperty($diffService, 'orderShippingDifferenceProductRepository');
        $prop->setValue($diffService, new \App\Repositories\Shipping\Difference\OrderShippingDifferenceProductRepository($pdo));
        $ok = $diffService->updateProduct(5, 10, ['difference_reason' => '  Brak na stanie ']);
        $reasons = $pdo->query('SELECT CONCAT(id_document_order_shipping_difference, ":", id_product, "=", COALESCE(difference_reason, "-")) FROM document_order_shipping_difference_products ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        $check($ok === true && $reasons === ['5:10=Brak na stanie', '5:11=-', '6:10=-'], 'E-45 : motif enregistré pour ce document et ce produit seulement');
        $check(($diffService->updateProduct(5, 10, ['value' => 'x'])['code'] ?? null) === 422, 'E-45 : sans motif → 422');
    } finally {
        $pdo->exec("DROP DATABASE IF EXISTS {$db}");
    }
}

echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);

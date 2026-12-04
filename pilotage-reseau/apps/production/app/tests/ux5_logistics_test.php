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
    } finally {
        $pdo->exec("DROP DATABASE IF EXISTS {$db}");
    }
}

echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);

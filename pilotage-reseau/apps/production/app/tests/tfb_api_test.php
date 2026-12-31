<?php
declare(strict_types=1);
/*
 * Module atelier — test d'intégration de bout en bout sur une base jetable :
 * migrations (application, rejeu, empreinte modifiée), contrôles en base, connexion JWT,
 * rotation des jetons, limitation des essais, droits, référentiels, messages PL/FR.
 *
 *   php tests/tfb_api_test.php
 *
 * Base : TFB_TEST_DSN (défaut mysql:unix_socket=/run/mysqld/mysqld.sock), TFB_TEST_USER (root),
 * TFB_TEST_PASS (vide). Les tables existantes de l'ERP utilisées par le module sont recopiées
 * (structure seule) depuis TFB_TEST_SOURCE_DB (défaut erp). La base erp_tfb_test est recréée.
 */
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Core\Api\Workshop\Jwt;
use App\Core\Api\Workshop\WorkshopApiKernel;
use App\Core\Api\Workshop\WorkshopConfig;
use App\Services\Workshop\Execution\KioskAuthService;
use App\Services\Workshop\Migration\MigrationRunner;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Cookie;

function check(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException('FAILED: ' . $message);
}

$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
$source = getenv('TFB_TEST_SOURCE_DB') ?: 'erp';
$testDb = 'erp_tfb_test';
try {
    $pdo = new PDO($dsn . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    echo "tfb_api_test: SKIPPED (no database: {$e->getMessage()})\n";
    exit(0);
}

// --- Base jetable avec la structure des tables ERP dont dépend le module
$pdo->exec("DROP DATABASE IF EXISTS {$testDb}");
$pdo->exec("CREATE DATABASE {$testDb} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
foreach (['user', 'production_sections', 'production_employee', 'final_product', 'product_recipe', 'product_recipe_connection', 'raw_material', 'unit', 'customer_order', 'customer_order_product', 'carton_stock', 'document_wdt', 'document_wdt_product', 'communication_template', 'recipe_competency', 'customer', 'document_order_shipping_difference', 'carrier', 'carrier_vehicle', 'category_product', 'flattened_recipe_ingredient', 'category_material', 'erp_company_other_settings', 'supplier', 'raw_material_price_changelog', 'cost_month', 'cost_month_employee', 'cost_month_fixed_cost', 'cost_month_logistics', 'cost_media_month', 'cost_media_section_allocation', 'cost_media_type', 'cost_logistics_type', 'communication_message', 'communication_message_attachment', 'communication_email_account', 'erp_company_data', 'flattened_recipe_recipe', 'product_preparation_type', 'product_recipe_preparation_connection', 'product_recipe_type', 'product_recipe_preparation_step', 'product_recipe_prepare_instruction_connection', 'test_product', 'test_product_status', 'test_product_type', 'test_product_stage', 'test_product_changelog'] as $table) {
    $pdo->exec("CREATE TABLE {$testDb}.{$table} LIKE {$source}.{$table}");
}
$pdo->exec("USE {$testDb}");
$pdo->exec("INSERT INTO user (id, name, surname, displayed_name, email, phone, permission, login, password) VALUES
    (1, 'Anna', 'K', 'Anna K.', 'a@x.test', '1', 0, 'manager', '" . password_hash('Secret-123', PASSWORD_BCRYPT) . "'),
    (2, 'Bob', 'L', 'Bob L.', 'b@x.test', '2', 0, 'legacy', 'plain-pass'),
    (3, 'Cleo', 'M', 'Cleo M.', 'c@x.test', '3', 0, 'norole', 'pass-norole'),
    (4, 'Dan', 'N', 'Dan N.', 'd@x.test', '4', 0, 'direction', 'pass-direction')");
$pdo->exec("INSERT INTO production_sections (id, name, depreciation, water_cost, power_supply_cost, fuel_cost, other_cost) VALUES (1, 'Piekarnia', 0, 0, 0, 0, 0)");
$pdo->exec("INSERT INTO production_employee (id, name, surname, cost, id_section) VALUES (10, 'Jan', 'Kowalski', 5000, 1), (11, 'Ewa', 'Nowak', 5200, 1)");

// --- Migrations : application, rejeu sans effet, fichier modifié bloqué
$runner = new MigrationRunner($pdo, __DIR__ . '/../migrations/tfb');
$applied = $runner->apply();
check(count($applied) === count(glob(__DIR__ . '/../migrations/tfb/*.sql')), 'all migrations apply on an empty schema');
check($runner->apply() === [], 'a second run applies nothing');
$tmp = sys_get_temp_dir() . '/tfb_migrations_' . bin2hex(random_bytes(4));
mkdir($tmp);
foreach (glob(__DIR__ . '/../migrations/tfb/*.sql') as $file) copy($file, $tmp . '/' . basename($file));
file_put_contents($tmp . '/001_core.sql', "\n-- edited", FILE_APPEND);
$drift = false;
try { (new MigrationRunner($pdo, $tmp))->apply(); } catch (RuntimeException $e) { $drift = str_contains($e->getMessage(), '001_core.sql (drift)'); }
array_map('unlink', glob($tmp . '/*.sql'));
rmdir($tmp);
check($drift, 'an applied migration edited afterwards blocks the run');
check((int) $pdo->query("SELECT COUNT(*) FROM n_prod_group")->fetchColumn() === 6, '6 default groups');
check((int) $pdo->query("SELECT COUNT(*) FROM n_prod_shift_template")->fetchColumn() === 3, '3 default shift templates');
// Grupy = działy produkcji ERP : dwie grupy piekarni (zakwas, formowanie) w jednej grupie « Piekarnia »,
// zespół dzienny = pracownicy działu. Dalej test buduje własne zespoły.
$bakery = $pdo->query("SELECT code, name_pl, active, id_section FROM n_prod_group WHERE id = 1")->fetch();
check($bakery['code'] === 'PIEKARNIA' && $bakery['name_pl'] === 'Piekarnia' && (int) $bakery['active'] === 1 && (int) $bakery['id_section'] === 1
    && (int) $pdo->query("SELECT active FROM n_prod_group WHERE code = 'FACONNAGE'")->fetchColumn() === 0, 'groups = ERP production sections (bakery groups merged into « Piekarnia »)');
check((int) $pdo->query("SELECT planned_headcount FROM n_prod_team WHERE code = 'PIEKARNIA_DZIEN' AND active = 1")->fetchColumn() === 2, 'day team of the section = its 2 employees');
$pdo->exec("DELETE FROM n_prod_team");

// --- Contrôles en base (tests d'acceptation 1 : jamais congelé ⇒ jamais MTS)
$pdo->exec("INSERT INTO final_product (id, name, id_category, weight, ppc, ppb, bpc, cpl, lpp, cpp, id_section, active) VALUES (500, 'Baguette test', 1, 350, 18, 1, 18, 8, 6, 48, 1, 1)");
$pdo->exec("INSERT INTO n_prod_item (id, item_type, id_final_product) VALUES (1, 'product', 500)");
$refused = function (string $sql) use ($pdo): bool {
    try { $pdo->exec($sql); return false; } catch (PDOException) { return true; }
};
check($refused("INSERT INTO n_prod_product_settings (id_item, mode, never_frozen) VALUES (1, 'MTS', 1)"), 'DB refuses never_frozen + MTS');
$pdo->exec("INSERT INTO n_prod_product_settings (id_item, mode, never_frozen) VALUES (1, 'MTO', 1)");
check($refused("UPDATE n_prod_product_settings SET mode = 'MTS' WHERE id_item = 1"), 'DB refuses switching a never_frozen product to MTS');
check($refused("UPDATE n_prod_product_settings SET stock_min = 10, stock_max = 5 WHERE id_item = 1"), 'DB refuses stock_max < stock_min');
check($refused("INSERT INTO n_prod_workstation (code, id_group, name_pl, name_fr, type) VALUES ('R', 1, 'r', 'r', 'robot')"), 'DB refuses a robot without mode');
check($refused("INSERT INTO n_prod_workstation (code, id_group, name_pl, name_fr, type, robot_mode) VALUES ('M', 1, 'm', 'm', 'four', 'autonome')"), 'DB refuses a robot mode on an oven');

// --- Rôles
$pdo->exec("INSERT INTO n_prod_user_role (id_user, role_code) VALUES (1, 'prod_manager'), (2, 'team_lead'), (4, 'direction')");
$pdo->exec("UPDATE n_prod_param SET value = '3' WHERE code = 'auth.max_failed_logins'");

// --- Noyau de l'API, branché sur la base de test
$builder = new DI\ContainerBuilder();
$builder->addDefinitions([
    PDO::class => $pdo,
    WorkshopConfig::class => new WorkshopConfig(['PRODUCTION_JWT_SECRET' => str_repeat('s', 48), 'API_BASE_URL' => 'https://erp.test', 'R2_PUBLIC_BASE_URL' => 'https://photos.r2.test']),
    // KSeF jamais appelé pendant les tests : source de factures d'achat simulée (une facture, XML FA).
    App\Services\Finances\Fx\NbpHttpClient::class => new class implements App\Services\Finances\Fx\NbpHttpClient {
        public function get(string $url): array { throw new RuntimeException('no NBP in tests'); }
    },
    App\Services\Workshop\Supply\KsefInvoiceSource::class => new class implements App\Services\Workshop\Supply\KsefInvoiceSource {
        public function search(string $from, string $to): array
        {
            if ($from === '2000-01-01') throw new RuntimeException('Brak tokenu KSeF');
            return [['ksef_number' => '5260250274-20261020-0A1B2C3D4E5F-01', 'number' => 'FV/1024/10/2026', 'issue_date' => '2026-10-20', 'seller_nip' => '5260250274',
                'seller_name' => 'Młyn test Sp. z o.o.', 'net' => 220.0, 'gross' => 231.0, 'currency' => 'PLN']];
        }
        public function xml(string $ksefNumber): string
        {
            return '<?xml version="1.0" encoding="UTF-8"?><Faktura xmlns="http://crd.gov.pl/wzor/2025/06/25/13775/">'
                . '<Podmiot1><DaneIdentyfikacyjne><NIP>5260250274</NIP><Nazwa>Młyn test Sp. z o.o.</Nazwa></DaneIdentyfikacyjne></Podmiot1>'
                . '<Podmiot2><DaneIdentyfikacyjne><NIP>8971902620</NIP><Nazwa>ATELIER</Nazwa></DaneIdentyfikacyjne></Podmiot2>'
                . '<Fa><KodWaluty>PLN</KodWaluty><P_1>2026-10-20</P_1><P_2>FV/1024/10/2026</P_2><P_13_3>220.00</P_13_3><P_15>231.00</P_15>'
                . '<FaWiersz><NrWierszaFa>1</NrWierszaFa><P_7>MĄKA PSZENNA T-65 WOREK 25KG</P_7><P_8A>szt</P_8A><P_8B>2</P_8B><P_9A>110.00</P_9A><P_11>220.00</P_11><P_12>5</P_12></FaWiersz>'
                . '</Fa></Faktura>';
        }
    },
    // Aucun e-mail ne part pendant les tests : la file est remplie, le transport refuse tout envoi.
    App\Services\Communication\SmtpTransport::class => new class implements App\Services\Communication\SmtpTransport {
        public function send(array $account, string $to, string $subject, string $body, string $messageId, array $attachments = [], ?string $footer = null): string { throw new RuntimeException('no e-mail in tests'); }
    },
]);
$container = $builder->build();
$kernel = $container->get(WorkshopApiKernel::class);

$call = function (string $method, string $path, ?array $body = null, ?string $token = null, string $lang = 'pl', string $ip = '10.0.0.1') use ($kernel): array {
    $server = ['HTTP_ACCEPT_LANGUAGE' => $lang, 'CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => $ip];
    if ($token !== null) $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
    $request = Request::create('/api/v1/production' . $path, $method, [], [], [], $server, $body === null ? null : json_encode($body));
    $response = $kernel->handle($request, parse_url('/api/v1/production' . $path, PHP_URL_PATH));
    return [$response->getStatusCode(), json_decode((string) $response->getContent(), true)];
};
$codes = fn(array $body) => array_map(fn($e) => $e['field'] . ':' . $e['code'], $body['errors'] ?? []);

// Authentification
[$s, $b] = $call('GET', '/referentiels/groups');
check($s === 401 && $b['description'] === 'UNAUTHENTICATED', 'no token → 401');
[$s, $b] = $call('POST', '/auth/login', ['login' => 'manager', 'password' => 'bad'], null, 'fr');
check($s === 401 && $b['message'] === 'Identifiant ou mot de passe incorrect.', 'wrong password → 401 in French');
[$s, $b] = $call('POST', '/auth/login', ['login' => 'norole', 'password' => 'pass-norole']);
check($s === 403 && $b['description'] === 'NO_PRODUCTION_ROLE', 'account without production role → 403');
[$s, $b] = $call('POST', '/auth/login', ['login' => 'legacy', 'password' => 'plain-pass']);
check($s === 200, 'legacy plain-text ERP password still works');
$stored = (string) $pdo->query("SELECT password FROM user WHERE login = 'legacy'")->fetchColumn();
[$s2] = $call('POST', '/auth/login', ['login' => 'legacy', 'password' => 'plain-pass']);
[$s3] = $call('POST', '/auth/login', ['login' => 'legacy', 'password' => 'plain-pas']);
check(str_starts_with($stored, '$2y$') && password_verify('plain-pass', $stored) && $s2 === 200 && $s3 === 401, 'plain-text password re-hashed (bcrypt) at the first login, same password still works');
[$s, $login] = $call('POST', '/auth/login', ['login' => 'manager', 'password' => 'Secret-123']);
check($s === 200 && $login['data']['token_type'] === 'Bearer' && !isset($login['data']['_refresh_id']), 'login → tokens');
$access = $login['data']['access_token'];
[$s, $b] = $call('GET', '/auth/me', null, $access);
check($s === 200 && in_array('prod.referentiels.write', $b['data']['permissions'], true), '/auth/me lists permissions');

// Rotation du jeton de renouvellement et détection de réutilisation
$refresh1 = $login['data']['refresh_token'];
[$s, $r2] = $call('POST', '/auth/refresh', ['refresh_token' => $refresh1]);
check($s === 200 && $r2['data']['refresh_token'] !== $refresh1, 'refresh rotates the token');
[$s, $b] = $call('POST', '/auth/refresh', ['refresh_token' => $refresh1]);
check($s === 401 && $b['description'] === 'REFRESH_INVALID', 'a used refresh token is refused');
[$s, $b] = $call('POST', '/auth/refresh', ['refresh_token' => $r2['data']['refresh_token']]);
check($s === 401, 'reuse of an old token revokes the whole family');

// Limitation des essais (paramètre ramené à 3 pour le test)
for ($i = 0; $i < 3; $i++) $call('POST', '/auth/login', ['login' => 'direction', 'password' => 'x'], null, 'pl', '10.9.9.9');
[$s, $b] = $call('POST', '/auth/login', ['login' => 'direction', 'password' => 'pass-direction'], null, 'pl', '10.9.9.9');
check($s === 429 && $b['description'] === 'TOO_MANY_ATTEMPTS', 'too many failures → 429, even with the right password');
[$s] = $call('POST', '/auth/login', ['login' => 'direction', 'password' => 'pass-direction'], null, 'pl', '10.0.0.2');
check($s === 429, 'the account stays locked from another address (no distributed guessing)');
$pdo->exec("UPDATE n_prod_login_attempt SET created_at = NOW() - INTERVAL 16 MINUTE");
[$s, $direction] = $call('POST', '/auth/login', ['login' => 'direction', 'password' => 'pass-direction'], null, 'pl', '10.0.0.2');
check($s === 200, 'login works again once the window has passed');

// Droits : la direction lit mais n'écrit pas
[$s] = $call('GET', '/referentiels/groups', null, $direction['data']['access_token']);
check($s === 200, 'direction can read');
[$s, $b] = $call('POST', '/referentiels/groups', ['code' => 'X1', 'name_pl' => 'x', 'name_fr' => 'x'], $direction['data']['access_token']);
check($s === 403 && $b['description'] === 'FORBIDDEN', 'direction cannot write');

// Groupes
[$s, $b] = $call('POST', '/referentiels/groups', ['code' => 'test_grp', 'name_pl' => 'Grupa testowa', 'name_fr' => 'Groupe test', 'section_id' => 1], $access);
check($s === 201 && $b['data']['code'] === 'TEST_GRP' && $b['data']['section_id'] === 1, 'create group (code upper-cased)');
$groupId = $b['data']['id'];
[$s, $b] = $call('POST', '/referentiels/groups', ['code' => 'TEST_GRP', 'name_pl' => 'a', 'name_fr' => 'b'], $access, 'fr');
check($s === 409 && $b['message'] === 'Le code TEST_GRP existe déjà.', 'duplicate code → 409');
[$s, $b] = $call('POST', '/referentiels/groups', ['code' => 'G2', 'name_pl' => 'a', 'name_fr' => 'b', 'section_id' => 999, 'colour' => '#fff'], $access);
check($s === 422 && $codes($b) === ['colour:UNKNOWN_FIELD', 'section_id:REFERENCE_NOT_FOUND'], 'unknown field and unknown section');
[$s, $b] = $call('PATCH', "/referentiels/groups/{$groupId}", ['active' => false], $access, 'fr');
check($s === 200 && $b['data']['active'] === false && $b['data']['name'] === 'Groupe test', 'partial update, name in French');
[$s, $b] = $call('GET', '/referentiels/groups/9999', null, $access, 'fr');
check($s === 404 && $b['message'] === 'Introuvable : groupe 9999.', '404 names the entity in French');

// Postes
[$s, $b] = $call('POST', '/referentiels/workstations', ['code' => 'ROBOT_1', 'group_id' => 1, 'name_pl' => 'Robot', 'name_fr' => 'Robot', 'type' => 'robot', 'capacity_per_pass' => 0], $access);
check($s === 422 && $codes($b) === ['capacity_per_pass:GREATER_THAN', 'robot_mode:ROBOT_MODE_REQUIRED'], 'robot needs a mode and a capacity > 0');
check(str_contains($b['errors'][1]['message'], 'tryb robota'), 'Polish field label in the message');
[$s, $b] = $call('POST', '/referentiels/workstations', ['code' => 'ROBOT_1', 'group_id' => 1, 'name_pl' => 'Robot', 'name_fr' => 'Robot', 'type' => 'robot',
    'robot_mode' => 'autonome', 'capacity_per_pass' => 12, 'capacity_unit' => 'plaque', 'photo_url' => 'https://photos.r2.test/ws/robot1.jpg',
    'shift_availability' => [['shift_template_id' => 1, 'available' => false]]], $access);
check($s === 201 && $b['data']['night_compatible'] === true && $b['data']['shift_availability'][0]['available'] === false, 'create autonomous robot');
$wsId = $b['data']['id'];
// Cobot : robot współpracujący, część osoby obowiązkowa (0 < udział ≤ 1), inne tryby bez udziału
[$s, $b] = $call('POST', '/referentiels/workstations', ['code' => 'COBOT_T', 'group_id' => 1, 'name_pl' => 'Cobot test', 'name_fr' => 'Cobot test', 'type' => 'robot', 'robot_mode' => 'collaboratif'], $access);
check($s === 422 && $codes($b) === ['operator_share:OPERATOR_SHARE_REQUIRED'], 'a cobot needs the share of a person');
[$s, $b] = $call('POST', '/referentiels/workstations', ['code' => 'COBOT_T', 'group_id' => 1, 'name_pl' => 'Cobot test', 'name_fr' => 'Cobot test', 'type' => 'robot', 'robot_mode' => 'collaboratif', 'operator_share' => 1.5], $access);
check($s === 422 && $codes($b) === ['operator_share:OUT_OF_RANGE'], 'share of a person at most 1');
[$s, $b] = $call('POST', '/referentiels/workstations', ['code' => 'COBOT_T', 'group_id' => 1, 'name_pl' => 'Cobot test', 'name_fr' => 'Cobot test', 'type' => 'robot', 'robot_mode' => 'collaboratif', 'operator_share' => 0.25, 'capacity_per_pass' => 1], $access);
check($s === 201 && $b['data']['collaborative'] === true && $b['data']['operator_share'] === 0.25 && $b['data']['night_compatible'] === false, 'cobot created (1 person for 4 cobots)');
$cobotId = $b['data']['id'];
[$s, $b] = $call('PATCH', "/referentiels/workstations/{$cobotId}", ['robot_mode' => 'avec_operateur'], $access);
check($s === 200 && $b['data']['operator_share'] === null && !$b['data']['collaborative'], 'robot with its own operator: no share');
[$s, $b] = $call('PATCH', "/referentiels/workstations/{$cobotId}", ['robot_mode' => 'collaboratif'], $access);
check($s === 422 && $codes($b) === ['operator_share:OPERATOR_SHARE_REQUIRED'], 'back to cobot needs the share again');
[$s, $b] = $call('PATCH', "/referentiels/workstations/{$cobotId}", ['robot_mode' => 'collaboratif', 'operator_share' => 0.5], $access);
check($s === 200 && $b['data']['operator_share'] === 0.5 && $b['data']['collaborative'], 'cobot again (1 person for 2 cobots)');
[$s, $b] = $call('PATCH', "/referentiels/workstations/{$cobotId}", ['oee_tracked' => true], $access);
check($s === 200 && $b['data']['oee_tracked'] === true, 'cobot followed in TRS on the group tablet');
[$s, $b] = $call('PATCH', "/referentiels/workstations/{$wsId}", ['photo_url' => 'https://elsewhere.test/a.jpg'], $access);
check($s === 422 && $codes($b) === ['photo_url:URL_NOT_R2'], 'photo must be a direct R2 link');
[$s, $b] = $call('PATCH', "/referentiels/workstations/{$wsId}", ['type' => 'four'], $access);
check($s === 200 && $b['data']['robot_mode'] === null && $b['data']['night_compatible'] === false, 'robot → oven clears the robot mode');
[$s, $b] = $call('PATCH', "/referentiels/workstations/{$wsId}", ['robot_mode' => 'autonome'], $access);
check($s === 422 && $codes($b) === ['robot_mode:ROBOT_MODE_FORBIDDEN'], 'robot mode refused on an oven');
[$s, $b] = $call('GET', '/referentiels/workstations?type=lazer', null, $access);
check($s === 422 && $codes($b) === ['type:INVALID_CHOICE'], 'bad filter is reported');

// Shifts
[$s, $b] = $call('POST', '/referentiels/shift-templates', ['code' => 'N2', 'name_pl' => 'Noc 2', 'name_fr' => 'Nuit 2', 'start_time' => '23:00', 'end_time' => '23:00'], $access);
check($s === 422 && $codes($b) === ['end_time:SAME_START_END'], 'start = end refused');
[$s, $b] = $call('GET', '/referentiels/shift-templates', null, $access);
$night = array_values(array_filter($b['data'], fn($t) => $t['code'] === 'NUIT'))[0];
check($night['crosses_midnight'] === true && $night['duration_minutes'] === 480 && $night['premium_pct'] === 20.0 && $night['active'] === false, 'default night shift 22–06, +20 %, inactive (migration 154)');
// Bez zmiany nocnej [235] : zmiana nocna nie może być aktywna (utworzenie ani włączenie).
[$s, $b] = $call('POST', '/referentiels/shift-templates', ['code' => 'N3', 'name_pl' => 'Noc 3', 'name_fr' => 'Nuit 3', 'start_time' => '22:00', 'end_time' => '06:00', 'is_night' => true], $access);
check($s === 422 && $codes($b) === ['active:NIGHT_SHIFT_DISABLED'], 'active night shift refused');
[$s, $b] = $call('PATCH', '/referentiels/shift-templates/' . $night['id'], ['active' => true], $access);
check($s === 422 && $codes($b) === ['active:NIGHT_SHIFT_DISABLED'], 'night shift cannot be switched back on');

// Équipes et membres
[$s, $b] = $call('POST', '/referentiels/teams', ['code' => 'T1', 'group_id' => 1, 'shift_template_id' => 1, 'name' => 'Équipe 1', 'planned_headcount' => 2], $access);
check($s === 201, 'create team');
$teamId = $b['data']['id'];
[$s, $b] = $call('PUT', "/referentiels/teams/{$teamId}/members", ['members' => [['production_employee_id' => 10, 'is_lead' => true], ['production_employee_id' => 10], ['production_employee_id' => 77]]], $access);
check($s === 422 && $codes($b) === ['members[1].production_employee_id:DUPLICATE_IN_LIST', 'members[2].production_employee_id:REFERENCE_NOT_FOUND'], 'member list is checked');
[$s, $b] = $call('PUT', "/referentiels/teams/{$teamId}/members", ['members' => [['production_employee_id' => 10, 'is_lead' => true], ['production_employee_id' => 11, 'valid_from' => '2027-04-01']]], $access);
check($s === 200 && count($b['data']) === 2 && $b['data'][0]['is_lead'] === true, 'replace members');
[$s, $b] = $call('GET', "/referentiels/teams/{$teamId}", null, $access);
check($b['data']['member_count'] === 2, 'member count');

// Employés : profil, sans jamais exposer le salaire
[$s, $b] = $call('PATCH', '/referentiels/employees/10', ['panel_employee_id' => 501, 'level_order' => 3, 'night_supervisor' => true], $access);
check($s === 200 && $b['data']['panel_employee_id'] === 501 && $b['data']['level_order'] === 3 && !array_key_exists('cost', $b['data']), 'employee profile, no salary');
[$s, $b] = $call('PATCH', '/referentiels/employees/11', ['panel_employee_id' => 501], $access);
check($s === 422, 'a panel employee is linked once');

// Paramètres
[$s, $b] = $call('PATCH', '/referentiels/params/load.target_pct', ['value' => 250], $access);
check($s === 422 && $codes($b) === ['value:OUT_OF_RANGE'], 'percentage above 200 refused');
[$s, $b] = $call('PATCH', '/referentiels/params/load.target_pct', ['value' => 94.5], $access);
check($s === 200 && $b['data']['value'] === 94.5 && $b['data']['is_default'] === false, 'parameter updated');
[$s, $b] = $call('PATCH', '/referentiels/params/workstation.capacity_units', ['value' => ['plaque', 'Bad Unit']], $access);
check($s === 422, 'capacity unit list is checked');

// --- P2 : fiche produit, gamme, temps standards, chronométrage
$pdo->exec("INSERT INTO unit (id, name) VALUES (1, 'g') ON DUPLICATE KEY UPDATE name = name");
$pdo->exec("SET SESSION sql_mode = REPLACE(@@sql_mode, 'STRICT_TRANS_TABLES', '')");
$pdo->exec("INSERT INTO raw_material (id, name, id_unit, price_per_unit) VALUES (900, 'Mąka T65', 1, 0.004), (901, 'Masło', 1, 0.03)");
$pdo->exec("INSERT INTO product_recipe (id, name, id_type, is_subrecipe, id_unit) VALUES (700, 'Croissant — receptura', 3, 0, 1), (701, 'Ciasto francuskie', 2, 1, 1)");
$pdo->exec("INSERT INTO product_recipe_connection (parent_recipe_id, child_recipe_id, child_ingredient_id, quantity) VALUES (700, 701, NULL, 2000), (700, NULL, 901, 300)");
$pdo->exec("INSERT INTO final_product (id, name, id_category, weight, ppc, ppb, bpc, cpl, lpp, cpp, id_section, id_recipe, active) VALUES (501, 'Croissant test', 1, 70, 60, 1, 60, 8, 6, 48, 1, 700, 1)");
$pdo->exec("INSERT INTO n_prod_workstation (id, code, id_group, name_pl, name_fr, type, capacity_per_pass) VALUES
    (90, 'STOL_P2', 1, 'Stół', 'Table', 'manuel', 200), (91, 'PIEC_P2', 1, 'Piec', 'Four', 'four', 60),
    (92, 'PIEC_P2B', 1, 'Piec 2', 'Four 2', 'four', 40), (93, 'KOMORA_P2', 1, 'Komora', 'Chambre de pousse', 'fermentation', 400)");
[$s, $teamLead] = $call('POST', '/auth/login', ['login' => 'legacy', 'password' => 'plain-pass']);
$lead = $teamLead['data']['access_token'];
$dir = $direction['data']['access_token'];

[$s, $b] = $call('GET', '/produits/candidates?item_type=product&search=test', null, $access);
check($s === 200 && array_column($b['data'], 'id') === [501], 'candidates: ERP products without a sheet (500 already has one)');
[$s, $b] = $call('POST', '/produits/items', ['item_type' => 'product', 'recipe_id' => 701], $access);
check($s === 422 && $codes($b) === ['final_product_id:REQUIRED', 'recipe_id:NOT_ALLOWED_FOR_TYPE'], 'product sheet needs a final product, not a recipe');
[$s, $b] = $call('POST', '/produits/items', ['item_type' => 'product', 'final_product_id' => 501], $dir);
check($s === 403, 'direction cannot create sheets');
[$s, $item] = $call('POST', '/produits/items', ['item_type' => 'product', 'final_product_id' => 501], $access);
check($s === 201 && $item['data']['name'] === 'Croissant test' && $item['data']['settings']['status'] === 'draft'
    && $item['data']['settings']['primary_group_id'] === 1 && $item['data']['recipe_id'] === 700, 'sheet created from the ERP product, group from its section');
$itemId = $item['data']['id'];
check(count($item['data']['bom']) === 2 && $item['data']['bom'][0]['child_kind'] === 'recipe', 'BOM read from the ERP recipe');
[$s, $b] = $call('POST', '/produits/items', ['item_type' => 'product', 'final_product_id' => 501], $access);
check($s === 409 && $b['description'] === 'ITEM_EXISTS', 'one sheet per ERP product');

// Jeden kreator : krok « Produkt » (dane ERP z dawnego formularza edycji), karta produktu ERP, podsumowanie produkcji.
$pdo->exec("INSERT INTO category_product (id, name) VALUES (1, 'Wiennoiserie'), (2, 'Pieczywo')");
[$s, $o] = $call('GET', '/produits/erp-options', null, $dir);
check($s === 200 && array_column($o['data']['categories'], 'name') === ['Pieczywo', 'Wiennoiserie'] && array_column($o['data']['sections'], 'id') === [1] && $o['data']['label_types'] === [0, 1], 'ERP options of the product step');
[$s, $b] = $call('GET', '/produits/items?final_product_id=501', null, $dir);
check($s === 200 && array_column($b['data'], 'id') === [$itemId], 'the sheet of an ERP product is found by final_product_id (product edit opens it)');
[$s, $b] = $call('PUT', "/produits/items/{$itemId}/product", ['name' => '  ', 'category_id' => 99, 'section_id' => 77, 'label_type' => 2], $access);
check($s === 422 && $codes($b) === ['name:REQUIRED', 'label_type:OUT_OF_RANGE', 'category_id:REFERENCE_NOT_FOUND', 'section_id:REFERENCE_NOT_FOUND'], 'product step checks (name, category, section, label)');
[$s, $b] = $call('PUT', "/produits/items/{$itemId}/product", ['name' => 'Croissant test 75', 'category_id' => 1, 'label_type' => 1, 'shelf_life' => 180, 'stock_minimum' => 12], $dir);
check($s === 403, 'direction does not edit products');
[$s, $b] = $call('PUT', "/produits/items/{$itemId}/product", ['name' => 'Croissant test 75', 'category_id' => 1, 'label_type' => 1, 'shelf_life' => 180, 'stock_minimum' => 12], $access);
$fp = $pdo->query("SELECT name, id_category, label_type, shelf_life, stock_minimum FROM final_product WHERE id = 501")->fetch();
check($s === 200 && $b['data']['name'] === 'Croissant test 75' && $b['data']['erp']['label_type'] === 1 && $b['data']['erp']['category_id'] === 1
    && $fp['name'] === 'Croissant test 75' && (int) $fp['shelf_life'] === 180 && (int) $fp['stock_minimum'] === 12, 'product step writes the ERP product');

[$s, $b] = $call('PATCH', "/produits/items/{$itemId}/settings", ['never_frozen' => true, 'mode' => 'MTS'], $access);
check($s === 422 && $codes($b) === ['mode:NEVER_FROZEN_MTS', 'stock_max:REQUIRED_FOR_MTS'], 'never frozen ⇒ never MTS, MTS needs a max stock');
[$s, $b] = $call('PATCH', "/produits/items/{$itemId}/settings", ['mode' => 'MTS', 'stock_min' => 100, 'stock_max' => 50], $access);
check($s === 422 && $codes($b) === ['stock_max:STOCK_MAX_BELOW_MIN'], 'max stock below min refused');
[$s, $b] = $call('PATCH', "/produits/items/{$itemId}/settings", ['mode' => 'MTS', 'stock_min' => 60, 'stock_max' => 600, 'shelf_life_shop_days' => 2, 'wizard_step' => 4], $access);
check($s === 200 && $b['data']['settings']['mode'] === 'MTS' && $b['data']['settings']['stock_max'] === 600.0, 'MTS with stocks saved');
$erpMin = fn() => (int) $pdo->query('SELECT stock_minimum FROM final_product WHERE id = 501')->fetchColumn();
check($erpMin() === 1, 'card min 60 pcs (60 / carton) copied to the ERP minimum: 1 carton');
$call('PATCH', "/produits/items/{$itemId}/settings", ['stock_min' => 130], $access);
check($erpMin() === 3, 'ERP minimum rounded up to whole cartons (130 pcs → 3)');
$call('PATCH', "/produits/items/{$itemId}/settings", ['mode' => 'MTO'], $access);
check($erpMin() === 0, 'switching to MTO clears the ERP minimum');
[$s, $b] = $call('PATCH', "/produits/items/{$itemId}/settings", ['mode' => 'MTS', 'stock_min' => 60, 'stock_max' => 600], $access);
check($s === 200 && $erpMin() === 1, 'back to MTS: ERP minimum from the card again');
[$s, $b] = $call('PATCH', "/produits/items/{$itemId}/settings", ['never_frozen' => true], $access);
check($s === 422 && $codes($b) === ['mode:NEVER_FROZEN_MTS'], 'an MTS item cannot become never frozen');

[$s, $b] = $call('POST', "/produits/items/{$itemId}/validate", null, $access);
check($s === 422 && $codes($b) === ['routing:ROUTING_EMPTY', 'bake_state:REQUIRED'], 'no validation without a routing nor a baking state');

// Logistique (étape 1) : champs de l'ERP + carton, palette, conservation ; valeurs calculées
[$s, $b] = $call('PUT', "/produits/items/{$itemId}/logistics", ['cpp' => 100, 'carton_ean' => 'abc', 'carton_type' => 'x', 'ppc' => 0], $access);
check($s === 422 && $codes($b) === ['ppc:OUT_OF_RANGE', 'carton_type:INVALID_CHOICE', 'carton_ean:INVALID_EAN', 'cpp:PALLET_OVER_LAYERS'], 'logistics checks (pallet ≤ layers × cartons per layer)');
[$s, $b] = $call('PUT', "/produits/items/{$itemId}/logistics", ['weight' => 72, 'carton_length_mm' => 400, 'carton_width_mm' => 300, 'carton_height_mm' => 200,
    'carton_tare_g' => 350, 'carton_type' => 'klapowy', 'carton_ean' => '5901234123457', 'pallet_type' => 'eur', 'storage' => 'frozen'], $access);
$lg = $b['data']['logistics'] ?? [];
check($s === 200 && $b['data']['erp']['weight'] === 72.0 && $lg['carton_type'] === 'klapowy' && $lg['carton_ean'] === '5901234123457'
    && $lg['computed']['carton_net_kg'] === 4.32 && $lg['computed']['carton_gross_kg'] === 4.67 && $lg['computed']['pallet_units'] === 2880
    && $lg['computed']['pallet_net_kg'] === 207.4 && $lg['computed']['pallet_gross_kg'] === 249.2 && $lg['computed']['pallet_height_mm'] === 1344, 'logistics saved, ERP weight updated, carton and pallet computed');
check((float) $pdo->query('SELECT weight FROM final_product WHERE id = 501')->fetchColumn() === 72.0, 'ERP product weight written');
[$s, $b] = $call('PUT', "/produits/items/{$itemId}/logistics", ['carton_tare_g' => 1], $dir);
check($s === 403, 'direction cannot change logistics');
[$s, $b] = $call('PUT', "/produits/items/{$itemId}/routing", ['steps' => [
    ['name_pl' => 'Formowanie', 'workstation_id' => 90, 'delay_after_s' => 0, 'delay_workstation_id' => 91],
    ['name_pl' => 'Pieczenie', 'workstation_id' => 91, 'fixed_time_s' => 1080, 'cleaning_time_s' => 300, 'alternatives' => [['workstation_id' => 91]]],
]], $access);
check($s === 422 && $codes($b) === ['steps.0.delay_workstation_id:DELAY_WORKSTATION_TYPE', 'steps.0.delay_after_s:REQUIRED_WITH_DELAY_WORKSTATION',
    'steps.0.variable_time_s:NO_TIME', 'steps.1.cleaning_time_s:CLEANING_NOT_REQUIRED', 'steps.1.alternatives.0.workstation_id:SAME_AS_MAIN_WORKSTATION'], 'routing errors located step by step');
check(str_contains($b['errors'][0]['message'], 'komorą fermentacyjną'), 'step errors are translated');
$routing = ['steps' => [
    ['name_pl' => 'Formowanie', 'name_fr' => 'Façonnage', 'workstation_id' => 90, 'fixed_time_s' => 300, 'variable_time_s' => 4.5, 'operators_required' => 2,
        'delay_after_s' => 3600, 'delay_workstation_id' => 93],
    ['name_pl' => 'Pieczenie', 'workstation_id' => 91, 'fixed_time_s' => 1080, 'cleaning_required' => true, 'cleaning_time_s' => 300,
        'alternatives' => [['workstation_id' => 92, 'capacity_per_pass' => 40]]],
]];
[$s, $b] = $call('PUT', "/produits/items/{$itemId}/routing", $routing, $access);
check($s === 200 && count($b['data']['routing']) === 2 && $b['data']['routing'][1]['capacity_per_pass'] === 60.0
    && $b['data']['routing'][1]['alternatives'][0]['fixed_time_s'] === 1080 && $b['data']['routing'][0]['name_fr'] === 'Façonnage', 'routing saved, oven capacity and times inherited');
$step1 = $b['data']['routing'][0]['id'];
$step2 = $b['data']['routing'][1]['id'];
$withTemp = $routing;
$withTemp['steps'][0]['temperature_c'] = 30;
[$s, $b] = $call('PUT', "/produits/items/{$itemId}/routing", $withTemp, $access);
check($s === 422 && $codes($b) === ['steps.0.temperature_c:TEMPERATURE_NOT_FOR_WORKSTATION'], 'temperature only on an oven, proofing or cold step');
$withTemp = $routing;
$withTemp['steps'][0]['id'] = $step1;
$withTemp['steps'][1]['id'] = $step2;
$withTemp['steps'][1]['temperature_c'] = 220;
[$s, $b] = $call('PUT', "/produits/items/{$itemId}/routing", $withTemp, $access);
check($s === 200 && $b['data']['routing'][1]['temperature_c'] === 220.0 && $b['data']['routing'][1]['id'] === $step2
    && array_column($b['data']['equipment'], 'type') === ['manuel', 'four'] && $b['data']['equipment'][1]['temperatures_c'] === [220.0]
    && $b['data']['logistics']['computed']['labour_s_per_carton'] > 0, 'oven temperature kept; equipment of the routing listed; labour per carton');

// Test d'acceptation : même temps fixe pour 10 et 60 pièces dans un passage
[$s, $d10] = $call('GET', "/produits/items/{$itemId}/duration?quantity=10", null, $dir);
[$s, $d60] = $call('GET', "/produits/items/{$itemId}/duration?quantity=60", null, $dir);
check($d10['data']['steps'][1]['work_s'] === $d60['data']['steps'][1]['work_s'] && $d60['data']['steps'][1]['passes'] === 1, 'oven: same time for 10 and 60 pieces in one pass');
[$s, $d61] = $call('GET', "/produits/items/{$itemId}/duration?quantity=61", null, $dir);
check($d61['data']['steps'][1]['passes'] === 2 && $d61['data']['steps'][1]['work_s'] === 2160.0, '61 pieces need a second pass');
check($d60['data']['elapsed_s'] === (300 + 4.5 * 60 + 3600) + (1080 + 300) && $d60['data']['labour_s'] === (300 + 270) * 2 + 1380.0, 'elapsed and labour time');
[$s, $b] = $call('GET', "/produits/items/{$itemId}/duration?quantity=abc", null, $dir);
check($s === 422, 'quantity must be a number');

[$s, $b] = $call('PUT', "/produits/items/{$itemId}/bom-losses", ['losses' => [['child_kind' => 'material', 'child_id' => 900, 'loss_pct' => 2]]], $access);
check($s === 422 && $codes($b) === ['losses.0.child_id:NOT_IN_BOM'], 'loss only on a BOM line');
[$s, $b] = $call('PUT', "/produits/items/{$itemId}/bom-losses", ['losses' => [['child_kind' => 'material', 'child_id' => 901, 'loss_pct' => 3.5], ['child_kind' => 'recipe', 'child_id' => 701, 'loss_pct' => 1]]], $access);
check($s === 200 && array_column($b['data']['bom'], 'loss_pct') === [1.0, 3.5], 'BOM losses saved');
// Kompozycja : grupa robiąca i wyprzedzenie w karcie (krok Receptura) — to samo ustawienie co receptura, kalkulacja i tablet
$g2 = (int) $pdo->query('SELECT id FROM n_prod_group WHERE active = 1 AND id <> 1 ORDER BY id LIMIT 1')->fetchColumn();
$bomLine = fn(array $b) => array_column($b['data']['bom'] ?? [], null, 'child_id')[701] ?? null;
[$s, $b] = $call('PUT', "/produits/items/{$itemId}/bom-losses", ['losses' => [['child_kind' => 'material', 'child_id' => 901, 'loss_pct' => 3.5, 'producer_group_id' => $g2]]], $access);
check($s === 422 && $codes($b) === ['losses.0.producer_group_id:NOT_COMPOSITION'], 'producing group only for a composition of the recipe');
[$s, $b] = $call('PUT', "/produits/items/{$itemId}/bom-losses", ['losses' => [['child_kind' => 'recipe', 'child_id' => 701, 'loss_pct' => 1, 'lead_days' => 20]]], $access);
check($s === 422 && $codes($b) === ['losses.0.lead_days:OUT_OF_RANGE'], 'order lead time from 0 to 14 days');
[$s, $b] = $call('PUT', "/produits/items/{$itemId}/bom-losses", ['losses' => [['child_kind' => 'recipe', 'child_id' => 701, 'loss_pct' => 1, 'producer_group_id' => $g2, 'lead_days' => 1]]], $access);
$semiCard = $pdo->query('SELECT i.item_type, s.id_primary_group FROM n_prod_item i JOIN n_prod_product_settings s ON s.id_item = i.id WHERE i.id_recipe = 701')->fetch();
check($s === 200 && $bomLine($b)['producer_group_id'] === $g2 && $bomLine($b)['lead_days'] === 1 && $bomLine($b)['loss_pct'] == 1.0
    && $semiCard && $semiCard['item_type'] === 'semi' && (int) $semiCard['id_primary_group'] === $g2, 'composition made by another group: semi-finished card of that group');
[$s, $b] = $call('PUT', "/produits/items/{$itemId}/bom-losses", ['losses' => [['child_kind' => 'recipe', 'child_id' => 701, 'loss_pct' => 1, 'lead_days' => 2]]], $access);
check($s === 200 && $bomLine($b)['producer_group_id'] === $g2 && $bomLine($b)['lead_days'] === 2, 'lead time alone: producing group unchanged');
[$s, $b] = $call('PUT', "/produits/items/{$itemId}/bom-losses", ['losses' => [['child_kind' => 'recipe', 'child_id' => 701, 'loss_pct' => 1, 'producer_group_id' => null]]], $access);
check($s === 200 && $bomLine($b)['producer_group_id'] === null && (int) $pdo->query('SELECT COUNT(*) FROM n_prod_item WHERE id_recipe = 701')->fetchColumn() === 0
    && (int) $pdo->query('SELECT COUNT(*) FROM n_recipe_producer WHERE id_recipe = 701')->fetchColumn() === 0, 'group removed: the unused semi-finished card goes away');

[$s, $b] = $call('PATCH', "/produits/items/{$itemId}/settings", ['bake_state' => 'roasted'], $access);
check($s === 422 && $codes($b) === ['bake_state:INVALID_CHOICE'], 'baking state is none, par_baked or baked');
[$s, $b] = $call('PATCH', "/produits/items/{$itemId}/settings", ['bake_state' => 'baked'], $access);
check($s === 200 && $b['data']['settings']['bake_state'] === 'baked', 'baking state saved');
[$s, $b] = $call('POST', "/produits/items/{$itemId}/validate", null, $access);
check($s === 200 && $b['data']['settings']['status'] === 'validated' && $b['data']['settings']['wizard_step'] === 9, 'sheet validated (baked, oven in the routing)');
[$s, $ps] = $call('GET', "/produits/items/{$itemId}/production-summary", null, $dir);
check($s === 200 && $ps['data']['reference']['kind'] === 'pallet' && $ps['data']['reference']['quantity'] == 60 * 48 && $ps['data']['per_hour'] > 0
    && count($ps['data']['steps']) === count($b['data']['routing']) && $ps['data']['steps'][0]['start_s'] == 0, 'production summary: pieces per hour for one pallet, steps from the start');
[$s, $b] = $call('GET', '/produits/items?status=validated&mode=MTS', null, $dir);
check($s === 200 && array_column($b['data'], 'id') === [$itemId], 'list filters');

// Chronométrage : moyenne glissante, alerte d'écart, application de la norme
foreach ([[100, 850], [100, 900], [100, 800]] as [$qty, $dur]) {
    [$s, $b] = $call('POST', "/produits/routing-steps/{$step1}/time-studies", ['quantity' => $qty, 'duration_s' => $dur, 'production_employee_id' => 10], $lead);
    check($s === 201, 'team lead records a measurement');
}
$variable = $b['data']['proposals'][0];
check($variable['count'] === 3 && $variable['ready'] && abs($variable['proposed_s'] - 5.5) < 1e-9 && $variable['alert'] && $variable['deviation_pct'] === 22.2, 'per-piece time = (duration − fixed) / quantity, averaged, deviation flagged');
check($b['data']['measurements'][0]['employee'] === 'Jan Kowalski', 'measured operator kept');
[$s, $b] = $call('POST', "/produits/routing-steps/{$step1}/time-studies", ['quantity' => 0, 'duration_s' => 10, 'workstation_id' => 91, 'measured_at' => '2099-01-01 08:00'], $lead);
check($s === 422 && $codes($b) === ['quantity:OUT_OF_RANGE', 'workstation_id:NOT_STEP_WORKSTATION', 'measured_at:IN_FUTURE'], 'measurement checks');
[$s, $b] = $call('POST', "/produits/routing-steps/{$step1}/apply-standard", ['component' => 'variable'], $lead);
check($s === 403, 'a team lead measures but does not change standards');
[$s, $b] = $call('POST', "/produits/routing-steps/{$step2}/apply-standard", ['component' => 'fixed'], $access);
check($s === 409 && $b['description'] === 'NOT_ENOUGH_MEASUREMENTS', 'no standard without enough measurements');
$firstId = $b === null ? 0 : (int) $pdo->query("SELECT MIN(id) FROM n_prod_time_study")->fetchColumn();
[$s, $b] = $call('PATCH', "/produits/time-studies/{$firstId}", ['excluded' => true, 'note' => 'awaria'], $lead);
check($s === 200 && $b['data']['proposals'][0]['count'] === 2 && !$b['data']['proposals'][0]['ready'], 'an excluded measurement leaves the average');
$call('PATCH', "/produits/time-studies/{$firstId}", ['excluded' => false], $lead);
[$s, $b] = $call('POST', "/produits/routing-steps/{$step1}/apply-standard", ['component' => 'variable'], $access);
check($s === 200 && $b['data']['step']['variable_time_s'] === 5.5 && $b['data']['proposals'][0]['deviation_pct'] === 0.0, 'proposed standard applied to the routing');
check((int) $pdo->query("SELECT COUNT(*) FROM n_prod_time_study WHERE applied_at IS NOT NULL")->fetchColumn() === 3, 'measurements marked as used');
check((int) $pdo->query("SELECT COUNT(*) FROM n_prod_audit_log WHERE entity = 'routing_step' AND action = 'apply_standard'")->fetchColumn() === 1, 'standard change audited');
[$s, $b] = $call('POST', "/produits/routing-steps/{$step2}/time-studies", ['quantity' => 120, 'duration_s' => 2400], $lead, 'fr');
check($s === 201 && $b['data']['measurements'][0]['component'] === 'fixed' && $b['data']['measurements'][0]['passes'] === 2
    && $b['data']['measurements'][0]['unit_time_s'] === 1200.0 && $b['data']['step']['name'] === 'Pieczenie', 'oven measured per pass (2 passes for 120 pieces)');

// Gamme remplacée : l'étape retirée part avec ses mesures
[$s, $b] = $call('PUT', "/produits/items/{$itemId}/routing", ['steps' => [['id' => $step2, 'name_pl' => 'Pieczenie', 'workstation_id' => 91, 'fixed_time_s' => 1100]]], $access);
check($s === 200 && count($b['data']['routing']) === 1 && $b['data']['routing'][0]['id'] === $step2 && $b['data']['routing'][0]['step_no'] === 1
    && $b['data']['routing'][0]['alternatives'] === [], 'kept step renumbered, removed step deleted');
check((int) $pdo->query("SELECT COUNT(*) FROM n_prod_time_study WHERE id_routing_step = {$step1}")->fetchColumn() === 0
    && (int) $pdo->query("SELECT COUNT(*) FROM n_prod_time_study WHERE id_routing_step = {$step2}")->fetchColumn() === 1, 'measurements follow their step');
[$s, $b] = $call('PUT', "/produits/items/{$itemId}/routing", ['steps' => [['id' => 99999, 'name_pl' => 'X', 'workstation_id' => 91, 'fixed_time_s' => 1]]], $access);
check($s === 422 && $codes($b) === ['steps.0.id:REFERENCE_NOT_FOUND'], 'a step of another item cannot be reused');

// --- P3 : besoins MTO / MTS / semi-finis, plan proposé, ajusté, validé
$pdo->exec("UPDATE unit SET name = 'g' WHERE id = 1");
$pdo->exec("INSERT IGNORE INTO unit (id, name) VALUES (3, 'g'), (5, 'szt')");
$pdo->exec("UPDATE product_recipe SET id_unit = 5, yield_quantity = 1 WHERE id = 700");
$pdo->exec("UPDATE product_recipe SET id_unit = 3, yield_quantity = 1000 WHERE id = 701");
[$s, $semi] = $call('POST', '/produits/items', ['item_type' => 'semi', 'recipe_id' => 701], $access);
check($s === 201, 'semi-finished sheet');
$semiId = $semi['data']['id'];
$call('PATCH', "/produits/items/{$semiId}/settings", ['primary_group_id' => 1, 'batch_multiple' => 5], $access);
$call('PUT', "/produits/items/{$semiId}/routing", ['steps' => [['name_pl' => 'Laminowanie', 'workstation_id' => 90, 'fixed_time_s' => 600, 'variable_time_s' => 30]]], $access);
[$s, $b] = $call('PUT', "/produits/items/{$semiId}/logistics", ['ppc' => 10], $access);
check($s === 409 && $b['description'] === 'NOT_ALLOWED_FOR_TYPE', 'a semi-finished item has no carton logistics');
$pdo->exec("UPDATE n_prod_product_settings SET stock_min = 60, stock_max = 300, batch_min = NULL, batch_multiple = 160, coverage_days = NULL WHERE id_item = {$itemId}");
$d1 = date('Y-m-d', strtotime('+2 days'));
$cutoff = date('Y-m-d', strtotime('+0 days')) . ' 13:00:00';
$pdo->exec("INSERT INTO customer_order (id, id_customer, status, expected_shipping_date, create_order_date, id_wdt) VALUES
    (901, 1, 1, '{$d1}', NOW() - INTERVAL 3 DAY, NULL), (902, 2, 1, '{$d1}', '" . date('Y-m-d', strtotime('+1 day')) . " 09:00:00', NULL),
    (903, 1, 1, '{$d1}', NOW() - INTERVAL 3 DAY, NULL), (904, 1, 5, '{$d1}', NOW(), NULL)");
$pdo->exec("INSERT INTO customer_order_product (id_order, id_product, quantity_carton, purchase_price) VALUES
    (901, 500, 10, 30), (902, 500, 5, 30), (903, 501, 3, 40), (904, 500, 99, 30)");
$pdo->exec("INSERT INTO carton_stock (id_carton, batch_number, id_product, status, date_add) VALUES (1, 1, 501, 1, CURDATE() - INTERVAL 30 DAY), (2, 1, 501, 1, CURDATE() - INTERVAL 30 DAY),
    (3, 1, 501, 1, CURDATE() - INTERVAL 30 DAY), (4, 1, 501, 3, CURDATE() - INTERVAL 30 DAY)");
$pdo->exec("INSERT INTO document_wdt (id, doc_num, id_customer, established_date, currency) VALUES (1, 'W/1', 1, CURDATE() - INTERVAL 10 DAY, 'eur')");
$pdo->exec("INSERT INTO document_wdt_product (id_document_wdt, id_product, name, quantity, price_carton) VALUES (1, 501, 'Croissant test', 42, 40)");
// Stany z ostatnich 6 tygodni (krok « Tryb i zapasy ») : 42 kartony / 6 tyg. = 7 kart./tydz. → min 1 tydz., maks 3 tyg.
[$s, $st] = $call('GET', "/produits/items/{$itemId}/stock-suggestion", null, $dir);
check($s === 200 && $st['data']['weeks'] === 6 && $st['data']['shipped_cartons'] == 42 && $st['data']['weekly_cartons'] == 7
    && $st['data']['stock_min_cartons'] === 7 && $st['data']['stock_max_cartons'] === 21 && $st['data']['stock_min'] === 7 * 60 && $st['data']['stock_max'] === 21 * 60, 'stock suggestion: min 1 week, max 3 weeks of sales, whole cartons');
// Zapasy wg kategorii : 7 kart./tydz. od 1 sklepu, zapas optymalny 21 kart. = 21 / 48 palety.
[$s, $ov] = $call('GET', '/produits/stock-overview', null, $dir);
$row = null;
foreach ($ov['data']['categories'] ?? [] as $c) foreach ($c['items'] as $i) if ($i['id'] === $itemId) $row = $i;
check($s === 200 && $ov['data']['params']['max_weeks'] == 3 && $row && $row['weekly_cartons'] == 7 && $row['shops'] === 1 && $row['per_shop_weekly_cartons'] == 7
    && $row['per_shop_weekly_quantity'] == 420 && $row['optimal_cartons'] === 21 && $row['optimal_pallets'] == round(21 / 48, 2) && $row['suggested_min_cartons'] === 7, 'stock overview: weekly sales, per shop per week, optimal cartons and pallets');
// Zapas docelowy MTS = stan maks. 300 szt. / 60 = 5 kart. ; cena kartonu z WDT 40 € → wartość 200 € ; sumy grupy i całość.
$grp = null;
foreach ($ov['data']['groups'] ?? [] as $g) if ($g['id'] === $row['group_id']) $grp = $g['totals'];
check($row['mode'] === 'MTS' && $row['target_cartons'] === 5 && $row['price_eur'] == 40 && $row['target_value_eur'] == 200 && $row['target_pallets'] == round(5 / 48, 2)
    && $grp && $grp['target_cartons'] >= 5 && $grp['target_value_eur'] >= 200 && $ov['data']['totals']['mts'] >= 1 && $ov['data']['totals']['target_value_eur'] >= 200,
    'stock overview: MTS target stock in cartons, pallets and value, totals by group and overall');
// Stan magazynu : 3 kartony wolne (1 paletyzowany się nie liczy), zamówienie 903 « Nowe » na 3 kartony ;
// do produkcji poza zamówieniami = stan min. − dostępne.
check($row['free_cartons'] == 3 && $row['ordered_cartons'] == 3 && $row['available_cartons'] == round(3 - 3 + $row['in_production_cartons'], 1)
    && ($row['stock_min_cartons'] === null ? $row['to_min_cartons'] === null : $row['to_min_cartons'] === (int) ceil(round(max(0, $row['stock_min_cartons'] - max(0, $row['available_cartons'])), 6))),
    'stock level: free cartons, open orders, available and to produce back to the minimum');
$period = '?from=' . date('Y-m-d') . '&to=' . date('Y-m-d', strtotime('+6 days'));

[$s, $b] = $call('GET', '/planning/demand' . $period, null, $lead);
check($s === 200, 'team lead reads the demand');
$byItem = [];
foreach ($b['data']['lines'] as $l) $byItem[$l['item_id']] = $l;
check($byItem[1]['mode'] === 'MTO' && $byItem[1]['qty_mto'] == 270.0 && $byItem[1]['qty_mts'] == 0.0 && $byItem[1]['customer_orders'] === 2,
    'MTO: 15 cartons × 18 pieces from 2 open orders (archived order ignored); never-frozen product never MTS');
check($byItem[1]['late_orders'] === 1, 'order placed after the cut-off is flagged');
check($byItem[1]['due_at'] === $d1 . ' 19:00:00', 'due before the truck leaves (20:00 − 60 min loading)');
// Klient 2 na trasie z wyjazdem 16:00 : linia MTO (klienci 1 i 2) na 15:00 ; trasa nie w ten dzień tygodnia : bez zmian
$pdo->exec("INSERT IGNORE INTO customer (id, company) VALUES (1, 'Klient A'), (2, 'Klient B')");
$pdo->exec("INSERT INTO n_tour (id, name, weekdays, departure_time) VALUES (1, 'Rano', 127, '16:00:00')");
$pdo->exec("INSERT INTO n_tour_customer (id_tour, id_customer, stop_order) VALUES (1, 2, 1)");
[, $b] = $call('GET', '/planning/demand' . $period, null, $lead);
$toured = array_column($b['data']['lines'], 'due_at', 'item_id');
$pdo->exec("UPDATE n_tour SET weekdays = 127 & ~(1 << (" . date('N', strtotime($d1)) . " - 1)) WHERE id = 1");
[, $b] = $call('GET', '/planning/demand' . $period, null, $lead);
check($toured[1] === $d1 . ' 15:00:00' && array_column($b['data']['lines'], 'due_at', 'item_id')[1] === $d1 . ' 19:00:00', 'MTO due before the earliest tour departure of its customers');
$pdo->exec('DELETE FROM n_tour');
$m = $byItem[$itemId]['mts'];
check($m['free_stock'] == 180.0 && $m['available'] == 0.0 && $m['min'] == 60.0 && $m['max'] == 300.0 && $m['reason'] === 'below_min' && $byItem[$itemId]['qty_mts'] == 60.0,
    'MTS (simple rule): free stock 3 cartons − 3 ordered = 0 available, below min 60 → refill up to the min [399] (max 300 = never more)');
check($byItem[$itemId]['qty_batch'] == 100.0 && $byItem[$itemId]['qty_proposed'] == 160.0 && $byItem[$itemId]['batches'] === 1,
    'week rounded to whole batches: 60 → 1 batch of 160 (100 more for stock)');
// [389] Liczy się prawdziwy stan, także kartony zrobione w tym okresie : 5 kartonów − 3 zamówione = 120 szt. ≥ min 60, nic do zrobienia.
$pdo->exec("INSERT INTO carton_stock (id_carton, batch_number, id_product, status, date_add) VALUES (5, 2, 501, 1, CURDATE()), (6, 2, 501, 1, CURDATE())");
[, $made] = $call('GET', '/planning/demand' . $period, null, $lead);
check(isset($made['data']['lines']) && !in_array($itemId, array_column($made['data']['lines'], 'item_id'), true),
    'cartons made this week count in the stock [389]: 2 more cartons, available 120 above the min 60, nothing left to produce');
$pdo->exec('DELETE FROM carton_stock WHERE id_carton IN (5, 6)');
check(abs($byItem[$semiId]['qty_semi'] - 160 / 60 * 2.0 * 1.01) < 0.001 && $byItem[$semiId]['qty_proposed'] == 10.0 && $byItem[$semiId]['parents'][0]['item_id'] === $itemId,
    'semi-finished from the BOM: 2.67 cartons × 2 kg + 1 % loss (P2) = 5.39 kg, rounded to a 5 kg batch multiple');
check(in_array('FREEZER_CAPACITY_NOT_SET', array_column($b['data']['warnings'], 'code'), true), 'freezer capacity not set is reported');

// Surgélateur : 1 carton libre au-delà des 3 cartons présents
[$s] = $call('PATCH', '/referentiels/params/cold.freezer_capacity_cartons', ['value' => 4], $access);
check($s === 200, 'freezer capacity set');
[$s, $b] = $call('GET', '/planning/demand' . $period, null, $access);
$capped = array_values(array_filter($b['data']['lines'], fn($l) => $l['item_id'] === $itemId))[0] ?? null;
check($capped === null && in_array('FREEZER_CAPACITY_LIMITED', array_column($b['data']['warnings'], 'code'), true), 'acceptance: MTS reduced to the freezer capacity (no full batch fits)');
$call('PATCH', '/referentiels/params/cold.freezer_capacity_cartons', ['value' => 0], $access);

[$s] = $call('POST', '/planning/plans', ['from' => date('Y-m-d'), 'to' => date('Y-m-d', strtotime('+6 days'))], $lead);
check($s === 403, 'a team lead cannot create a plan');
[$s, $b] = $call('POST', '/planning/plans', ['from' => date('Y-m-d'), 'to' => date('Y-m-d', strtotime('+40 days'))], $access);
check($s === 422 && $codes($b) === ['to:PERIOD_TOO_LONG'], 'plan period limited');
[$s, $plan] = $call('POST', '/planning/plans', ['from' => date('Y-m-d'), 'to' => date('Y-m-d', strtotime('+6 days')), 'notes' => 'Tydzień testowy'], $access);
check($s === 201 && $plan['data']['status'] === 'proposed' && count($plan['data']['lines']) === 3 && $plan['data']['orders'] === [], 'plan proposed with its lines');
$planId = $plan['data']['id'];
$lines = [];
foreach ($plan['data']['lines'] as $l) $lines[$l['item_id']] = $l;
check($lines[$itemId]['batch_size'] == 160 && $lines[$itemId]['batches'] === 1 && $lines[$semiId]['batch_size'] == 5 && $lines[$semiId]['batches'] === 2
    && $byItem[$itemId]['batch_size'] == 160 && $byItem[$itemId]['ppc'] === 60, 'plan and proposal show the production batch (number and size)');
[$s, $b] = $call('PATCH', "/planning/plans/{$planId}/lines/{$lines[1]['id']}", ['qty_final' => 200, 'adjust_reason' => 'x'], $access);
check($s === 422 && $codes($b) === ['qty_final:BELOW_ORDERS'], 'never below the customer orders');
[$s, $b] = $call('PATCH', "/planning/plans/{$planId}/lines/{$lines[1]['id']}", ['qty_final' => 288], $access);
check($s === 422 && $codes($b) === ['adjust_reason:REQUIRED'], 'a change needs a reason');
[$s, $b] = $call('PATCH', "/planning/plans/{$planId}/lines/{$lines[$itemId]['id']}", ['qty_final' => 480, 'adjust_reason' => 'więcej'], $access);
check($s === 422 && $codes($b) === ['qty_final:MTS_ABOVE_STOCK_MAX'], 'acceptance: an MTS adjustment cannot exceed the max stock (in whole batches: 300 → 320)');
[$s, $b] = $call('PATCH', "/planning/plans/{$planId}/lines/{$lines[1]['id']}", ['qty_final' => 288, 'adjust_reason' => 'pełna blacha'], $access);
check($s === 200 && array_values(array_filter($b['data']['lines'], fn($l) => $l['item_id'] === 1))[0]['qty_final'] == 288.0, 'MTO line adjusted with a reason');

[$s, $b] = $call('POST', "/planning/plans/{$planId}/validate", null, $access);
check($s === 200 && $b['data']['status'] === 'validated' && count($b['data']['orders']) === 3, 'plan validated, 3 production orders');
$orders = [];
foreach ($b['data']['orders'] as $o) $orders[$o['origin']] = $o;
check($orders['MTO']['quantity'] == 288.0 && $orders['MTO']['customer_orders'] === 2 && $orders['MTO']['due_at'] === $d1 . ' 19:00:00', 'MTO order linked to its 2 customer orders, due before departure');
check($orders['MTS']['quantity'] == 160.0 && $orders['MTS']['priority'] > $orders['MTO']['priority'], 'MTS order after MTO in priority');
check($orders['SEMI']['parent_order_id'] === $orders['MTS']['id'] && $orders['SEMI']['due_at'] < $orders['MTS']['due_at'], 'semi-finished order tied to its parent and due before it starts');
check(preg_match('/^OF-\d{8}-\d{3}$/', $orders['MTO']['code']) === 1, 'order codes');
[$s, $b] = $call('POST', "/planning/plans/{$planId}/validate", null, $access);
check($s === 409 && $b['description'] === 'PLAN_NOT_EDITABLE', 'a validated plan is not validated twice');
[$s, $plan2] = $call('POST', '/planning/plans', ['from' => date('Y-m-d', strtotime('+3 days')), 'to' => date('Y-m-d', strtotime('+9 days'))], $access);
check($plan2['data']['version'] === 1, 'another period starts at version 1');
[$s, $b] = $call('POST', "/planning/plans/{$plan2['data']['id']}/validate", null, $access);
check($s === 409 && $b['description'] === 'PLAN_OVERLAP', 'one validated plan per day');
[$s, $b] = $call('GET', '/planning/demand' . $period, null, $access);
$mtsAgain = array_values(array_filter($b['data']['lines'], fn($l) => $l['item_id'] === $itemId))[0]['mts'] ?? null;
check($mtsAgain === null || $mtsAgain['available'] >= 160, 'released MTS orders count in the available stock');
[$s, $b] = $call('GET', '/planning/plans?status=validated', null, $dir);
check($s === 200 && array_column($b['data'], 'id') === [$planId], 'direction reads validated plans');

// --- P4 : ordonnancement du plan validé, opérations, charge
[$s, $b] = $call('POST', "/planning/plans/{$plan2['data']['id']}/schedule", null, $access);
check($s === 409 && $b['description'] === 'PLAN_NOT_VALIDATED', 'only a validated plan is scheduled');
// Échéances décalées jusqu'au prochain jour ouvré : le test ne dépend ni de l'heure ni du jour où il tourne
// (shift de jour 06:00–14:00, du lundi au samedi : pas d'équipe le dimanche).
$shiftDays = 1;
while ((int) date('N', strtotime("+{$shiftDays} days")) === 7) $shiftDays++;
$pdo->exec("UPDATE n_prod_order SET due_at = due_at + INTERVAL {$shiftDays} DAY WHERE id_plan = {$planId}");
[$s, $b] = $call('POST', "/planning/plans/{$planId}/schedule", null, $access);
check($s === 200 && $b['data']['operations'] > 0, 'plan scheduled');
$conflicts = array_column($b['data']['conflicts'], 'reason', 'code');
check(($conflicts[$orders['MTO']['code']] ?? '') === 'NO_ROUTING', 'an order without routing is reported, not placed');
$late = (int) $pdo->query("SELECT COUNT(*) FROM n_prod_operation op JOIN n_prod_order o ON o.id = op.id_order WHERE op.planned_end > o.due_at")->fetchColumn();
check($late === 0, 'acceptance: no operation ends after its order is due (truck departure)');
$outsideShift = (int) $pdo->query("SELECT COUNT(*) FROM n_prod_operation WHERE kind <> 'delay' AND (TIME(planned_start) < '06:00' OR TIME(planned_end) > '14:00' OR DATE(planned_end) <> DATE(planned_start))")->fetchColumn();
check($outsideShift === 0, 'work only on the staffed day shift (no afternoon or night team in this group)');
$semiEnd = $pdo->query("SELECT MAX(planned_end) FROM n_prod_operation WHERE id_order = {$orders['SEMI']['id']}")->fetchColumn();
$parentStart = $pdo->query("SELECT MIN(planned_start) FROM n_prod_operation WHERE id_order = {$orders['MTS']['id']}")->fetchColumn();
check($semiEnd !== null && $parentStart !== null && $semiEnd <= $parentStart, 'semi-finished ends before its parent starts');
check((int) $pdo->query("SELECT COUNT(*) FROM n_prod_operation WHERE kind <> 'delay' AND id_team IS NULL")->fetchColumn() === 0, 'each operation has its team');
$from = date('Y-m-d', strtotime('-1 day'));
$to = date('Y-m-d', strtotime('+6 days'));
[$s, $ops] = $call('GET', "/planning/operations?from={$from}&to={$to}&group_id=1", null, $lead);
check($s === 200 && count($ops['data']) === $b['data']['operations'] && $ops['data'][0]['team'] === 'T1', 'operations listed for the Gantt');
[$s, $load] = $call('GET', "/planning/load?from={$from}&to={$to}", null, $dir);
$busy = array_values(array_filter($load['data'], fn($l) => $l['required_h'] > 0));
check($s === 200 && $busy && $busy[0]['shift'] === 'JOUR' && $busy[0]['available_h'] == 16 && in_array($busy[0]['status'], ['under', 'ok', 'over'], true), 'load = planned hours ÷ (team T1: 2 people × 8 h)');
$pdo->exec("UPDATE n_prod_operation SET locked = 1 WHERE id = (SELECT id FROM (SELECT MIN(id) AS id FROM n_prod_operation) x)");
$lockedBefore = $pdo->query("SELECT planned_start FROM n_prod_operation WHERE locked = 1")->fetchColumn();
[$s, $b2] = $call('POST', "/planning/plans/{$planId}/schedule", null, $access);
check($s === 200 && $pdo->query("SELECT planned_start FROM n_prod_operation WHERE locked = 1")->fetchColumn() === $lockedBefore, 'a locked operation stays where it is when rescheduling');

// --- P5 : déplacer / verrouiller une opération sur le Gantt
$pdo->exec("UPDATE n_prod_operation SET locked = 0");
$semiOp = $pdo->query("SELECT * FROM n_prod_operation WHERE id_order = {$orders['SEMI']['id']} ORDER BY planned_start DESC LIMIT 1")->fetch();
$mtsFirst = $pdo->query("SELECT * FROM n_prod_operation WHERE id_order = {$orders['MTS']['id']} ORDER BY planned_start LIMIT 1")->fetch();
$at = fn(string $dt, int $minutes) => date('Y-m-d H:i', strtotime($dt) + $minutes * 60);
[$s, $b] = $call('PATCH', "/planning/operations/{$semiOp['id']}", ['start' => $at($semiOp['planned_start'], -60)], $dir);
check($s === 403, 'direction reads the Gantt but does not move operations');
[$s, $b] = $call('PATCH', "/planning/operations/{$semiOp['id']}", ['start' => 'demain'], $lead);
check($s === 422 && $codes($b) === ['start:INVALID_DATETIME'], 'start must be a date and time');
[$s, $b] = $call('PATCH', "/planning/operations/{$semiOp['id']}", ['start' => date('Y-m-d', strtotime($semiOp['planned_start'])) . ' 02:00'], $lead);
check($s === 422 && in_array('start:OUTSIDE_STAFFED_SHIFT', $codes($b), true), 'no move to the night: the group has no night team');
[$s, $b] = $call('PATCH', "/planning/operations/{$semiOp['id']}", ['start' => $at($mtsFirst['planned_start'], 0)], $lead);
check($s === 422 && in_array('start:AFTER_PARENT_START', $codes($b), true), 'a semi-finished product must be ready before its parent order starts');
[$s, $b] = $call('PATCH', "/planning/operations/{$mtsFirst['id']}", ['start' => $at($semiOp['planned_start'], -15)], $lead);
check($s === 422 && in_array('start:CHILD_NOT_READY', $codes($b), true), 'a parent order cannot start before its semi-finished products are ready');
$mtsLast = $pdo->query("SELECT o.*, ord.due_at FROM n_prod_operation o JOIN n_prod_order ord ON ord.id = o.id_order WHERE o.id_order = {$orders['MTS']['id']} ORDER BY o.planned_start DESC LIMIT 1")->fetch();
[$s, $b] = $call('PATCH', "/planning/operations/{$mtsLast['id']}", ['start' => $at($mtsLast['due_at'], 0)], $lead);
check($s === 422 && in_array('start:AFTER_DUE', $codes($b), true), 'acceptance: never moved after the order is due (truck departure)');
[$s, $b] = $call('PATCH', "/planning/operations/{$semiOp['id']}", ['start' => date('Y-m-d H:i', strtotime('-2 days'))], $lead);
check($s === 422 && in_array('start:IN_PAST', $codes($b), true), 'no move into the past');
[$s, $b] = $call('PATCH', "/planning/operations/{$semiOp['id']}", ['workstation_id' => 9999], $lead);
check($s === 422 && $codes($b) === ['workstation_id:REFERENCE_NOT_FOUND'], 'unknown workstation');
$semiFirst = $pdo->query("SELECT * FROM n_prod_operation WHERE id_order = {$orders['SEMI']['id']} ORDER BY planned_start LIMIT 1")->fetch();
// Une heure plus tôt, ou le créneau libre le plus proche : planifiée tôt dans la journée, -60 min tomberait dans le passé.
$moved = null;
foreach ([-60, 60, -30, 30, -15, 15] as $offset) {
    [$s, $b] = $call('PATCH', "/planning/operations/{$semiFirst['id']}", ['start' => $at($semiFirst['planned_start'], $offset)], $lead);
    if ($s === 200) { $moved = $offset; break; }
}
check($moved !== null && $b['data']['start'] === $at($semiFirst['planned_start'], $moved) . ':00' && $b['data']['locked'] === true
    && strtotime($b['data']['end']) - strtotime($b['data']['start']) === strtotime($semiFirst['planned_end']) - strtotime($semiFirst['planned_start']), 'moved (an hour earlier or the nearest free slot), duration kept, locked');
check($pdo->query("SELECT COUNT(*) FROM n_prod_audit_log WHERE entity = 'operation' AND action = 'move'")->fetchColumn() == 1, 'move recorded in the audit log');
[$s, $b] = $call('PATCH', "/planning/operations/{$semiFirst['id']}", ['locked' => false], $lead);
check($s === 200 && $b['data']['locked'] === false && $b['data']['start'] === $at($semiFirst['planned_start'], (int) $moved) . ':00', 'unlock without moving');
[$s, $b] = $call('PATCH', "/planning/operations/{$semiFirst['id']}", [], $lead);
check($s === 422, 'nothing to change');
[$s, $b] = $call('PATCH', '/planning/operations/999999', ['locked' => true], $lead);
check($s === 404, 'unknown operation');
$pdo->exec("UPDATE n_prod_operation SET status = 'done' WHERE id = {$semiFirst['id']}");
[$s, $b] = $call('PATCH', "/planning/operations/{$semiFirst['id']}", ['start' => $at($semiFirst['planned_start'], -30)], $lead);
check($s === 409 && $b['description'] === 'OPERATION_NOT_MOVABLE', 'a finished operation does not move');
$pdo->exec("UPDATE n_prod_operation SET status = 'planned' WHERE id = {$semiFirst['id']}");

// --- P6 : optimiseur de shifts (95 %), application, simulation
// Deuxième produit MTS (pain façonné à 2, 30 s/pièce sur sa table) : de quoi remplir les shifts.
$pdo->exec("UPDATE n_prod_product_settings SET stock_max = 5000 WHERE id_item = {$itemId}");
$pdo->exec("INSERT INTO n_prod_workstation (id, code, id_group, name_pl, name_fr, type, capacity_per_pass) VALUES (94, 'STOL_P6', 1, 'Stół 2', 'Table 2', 'manuel', 1000)");
$pdo->exec("INSERT INTO final_product (id, name, id_category, weight, ppc, ppb, bpc, cpl, lpp, cpp, id_section, active) VALUES (502, 'Pain test', 1, 300, 10, 1, 10, 8, 6, 48, 1, 1)");
$pdo->exec("INSERT INTO n_prod_item (id, item_type, id_final_product) VALUES (50, 'product', 502)");
$pdo->exec("INSERT INTO n_prod_product_settings (id_item, mode, stock_max, batch_multiple, id_primary_group, status) VALUES (50, 'MTS', 100000, 10, 1, 'validated')");
$pdo->exec("INSERT INTO n_prod_routing_step (id_item, step_no, name_pl, name_fr, id_workstation, variable_time_s, capacity_per_pass, operators_required) VALUES (50, 1, 'Formowanie', 'Façonnage', 94, 30, 1000, 2)");
// Premier jour ouvré à partir de demain, puis exactement 5 jours ouvrés (shifts du lundi au samedi : le samedi,
// demain est un dimanche sans équipe ; le dimanche, du lundi au samedi il y en aurait 6).
$wFrom = date('Y-m-d', strtotime('+1 day'));
while ((int) date('N', strtotime($wFrom)) === 7) $wFrom = date('Y-m-d', strtotime($wFrom . ' +1 day'));
for ($wTo = $wFrom, $workdays = 1; $workdays < 5; ) {
    $wTo = date('Y-m-d', strtotime($wTo . ' +1 day'));
    if ((int) date('N', strtotime($wTo)) !== 7) $workdays++;
}
$before = $pdo->query("SELECT id, planned_start, planned_end, id_workstation FROM n_prod_operation ORDER BY id")->fetchAll();
[$s, $opt] = $call('GET', "/planning/optimizer?from={$wFrom}&to={$wTo}", null, $lead);
check($s === 200 && $opt['data']['summary']['before']['green'] < $opt['data']['summary']['after']['green'], 'optimizer proposes more shifts in the green band');
$worked = array_values(array_filter($opt['data']['rows'], fn($r) => $r['after']['required_h'] > 0));
check($worked && !array_filter($worked, fn($r) => $r['after']['status'] !== 'ok'), 'acceptance: every worked shift of the week proposed at 90–100 %');
check(count(array_filter($opt['data']['rows'], fn($r) => $r['actions'] && $r['actions'][0]['lever'] === 'advance_mts')) >= 1, 'underloaded shifts filled by advancing MTS');
[$s, $b] = $call('POST', '/planning/optimizer/apply', ['from' => $wFrom, 'to' => $wTo], $lead);
check($s === 403, 'a team lead does not apply the optimizer');
$staffingRows = (int) $pdo->query('SELECT COUNT(*) FROM n_prod_staffing')->fetchColumn();
[$s, $sim] = $call('POST', '/planning/simulate', ['from' => $wFrom, 'to' => $wFrom, 'staffing' => [['date' => $wFrom, 'group_id' => 1, 'shift_id' => $jourId = (int) $pdo->query("SELECT id FROM n_prod_shift_template WHERE code = 'JOUR'")->fetchColumn(), 'headcount' => 4, 'overtime_h' => 1]]], $lead);
$simRow = array_values(array_filter($sim['data']['rows'], fn($r) => $r['group_id'] === 1 && $r['shift_id'] === $jourId))[0] ?? null;
check($s === 200 && $simRow && $simRow['headcount'] === 4 && $simRow['before']['available_h'] == 33.0 && $simRow['staffing'] === 'simulation', 'simulation: 4 people × 8 h + 1 h overtime');
check((int) $pdo->query('SELECT COUNT(*) FROM n_prod_staffing')->fetchColumn() === $staffingRows, 'simulation saves nothing');
[$s, $b] = $call('POST', '/planning/simulate', ['from' => $wFrom, 'to' => $wFrom, 'staffing' => [['date' => $wFrom, 'group_id' => 1, 'shift_id' => $jourId, 'headcount' => 99]]], $lead);
check($s === 422 && $codes($b) === ['staffing.0.headcount:OUT_OF_RANGE'], 'simulated headcount checked');
[$s, $res] = $call('POST', '/planning/optimizer/apply', ['from' => $wFrom, 'to' => $wTo], $access);
check($s === 200 && $res['data']['mts_orders'] === 5 && $res['data']['operations'] >= 5 && $res['data']['conflicts'] === [] && $res['data']['staffing_rows'] === 0,
    'proposal applied: 5 MTS orders scheduled without conflict, no staffing change needed');
$after = $pdo->query("SELECT id, planned_start, planned_end, id_workstation FROM n_prod_operation WHERE id <= " . (int) max(array_column($before, 'id')) . " ORDER BY id")->fetchAll();
check($after == $before, 'acceptance: existing operations (MTO) untouched — never delayed');
$newOps = $pdo->query("SELECT op.planned_end, o.due_at FROM n_prod_operation op JOIN n_prod_order o ON o.id = op.id_order WHERE o.origin = 'MTS' AND op.id > " . (int) max(array_column($before, 'id')))->fetchAll();
check($newOps && !array_filter($newOps, fn($o) => $o['planned_end'] > $o['due_at']), 'advanced MTS placed before the end of its shift');
check($res['data']['summary_after']['green'] === 5 && $res['data']['summary_after']['load_pct'] >= 90 && $res['data']['summary_after']['load_pct'] <= 100, 'acceptance: the week brought to 90–100 % (5 shifts of 5)');
[$s, $load] = $call('GET', "/planning/load?from={$wFrom}&to={$wTo}", null, $dir);
$worked = array_filter($load['data'], fn($l) => $l['required_h'] > 0);
check(count($worked) === 5 && !array_filter($worked, fn($l) => $l['status'] !== 'ok'), 'stored load of every shift in the green band');
// Réduction d'effectif écrite comme obsada du jour quand il n'y a rien à avancer
$pdo->exec("UPDATE n_prod_product_settings SET status = 'draft' WHERE id_item IN ({$itemId}, 50)");
$pdo->exec("UPDATE n_prod_team SET planned_headcount = 3 WHERE code = 'T1'");
[$s, $res2] = $call('POST', '/planning/optimizer/apply', ['from' => $wFrom, 'to' => $wTo], $access);
$row = $pdo->query("SELECT headcount, source FROM n_prod_staffing WHERE work_date = '{$wFrom}'")->fetch();
check($s === 200 && $res2['data']['mts_orders'] === 0 && $res2['data']['staffing_rows'] === 5 && (int) $row['headcount'] === 2 && $row['source'] === 'optimizer',
    'surplus person removed from each shift (3 → 2), written as staffing of the day');
[$s, $load] = $call('GET', "/planning/load?from={$wFrom}&to={$wFrom}", null, $dir);
check($load['data'][0]['headcount'] === 2 && $load['data'][0]['base_headcount'] === 3 && $load['data'][0]['staffing'] === 'optimizer', 'load uses the staffing of the day');
$pdo->exec("UPDATE n_prod_team SET planned_headcount = 2 WHERE code = 'T1'");
$day = array_values($worked)[1]['date'];
[$s, $b] = $call('PUT', '/planning/staffing', ['date' => $day, 'group_id' => 1, 'shift_id' => $jourId, 'headcount' => 3, 'overtime_h' => 2, 'note' => 'urlop'], $access);
check($s === 200 && $b['data']['headcount'] === 3 && $b['data']['available_h'] == 26.0 && $b['data']['staffing'] === 'manual', 'manual staffing for a day');
[$s, $b] = $call('PUT', '/planning/staffing', ['date' => $day, 'group_id' => 1, 'shift_id' => $jourId, 'headcount' => null], $access);
check($s === 200 && $pdo->query("SELECT COUNT(*) FROM n_prod_staffing WHERE work_date = '{$day}'")->fetchColumn() == 0 && $b['data']['headcount'] === 2, 'back to the teams');
[$s, $b] = $call('PUT', '/planning/staffing', ['date' => $day, 'group_id' => 999, 'shift_id' => $jourId, 'headcount' => 1], $access);
check($s === 422 && $codes($b) === ['group_id:REFERENCE_NOT_FOUND'], 'unknown group');

// --- P7 : tablettes, identification, pointage, opérations, signature, heures, KPIs
$kiosk = function (string $method, string $path, ?array $body, string $device, ?string $employee = null) use ($kernel): array {
    $server = ['HTTP_ACCEPT_LANGUAGE' => 'pl', 'CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '10.0.0.7', 'HTTP_X_DEVICE_TOKEN' => $device];
    if ($employee !== null) $server['HTTP_X_EMPLOYEE_TOKEN'] = $employee;
    $request = Request::create('/api/v1/production' . $path, $method, [], [], [], $server, $body === null ? null : json_encode($body));
    $response = $kernel->handle($request, parse_url('/api/v1/production' . $path, PHP_URL_PATH));
    return [$response->getStatusCode(), json_decode((string) $response->getContent(), true)];
};
$jan = (int) $pdo->query('SELECT id FROM n_prod_employee WHERE id_production_employee = 10')->fetchColumn();
$ewa = (int) $pdo->query('SELECT id FROM n_prod_employee WHERE id_production_employee = 11')->fetchColumn();
[$s] = $call('POST', '/kiosk/devices', ['name' => 'Tablet Piekarnia', 'group_id' => 1], $dir);
check($s === 403, 'direction does not register tablets');
[$s, $dev] = $call('POST', '/kiosk/devices', ['name' => 'Tablet Piekarnia', 'group_id' => 1], $access);
check($s === 201 && preg_match('/^[A-Z2-9]{8}$/', $dev['data']['pairing_code']) === 1, 'tablet registered, one-time pairing code');
check($pdo->query("SELECT pairing_code_hash FROM n_prod_device WHERE id = {$dev['data']['id']}")->fetchColumn() === hash('sha256', $dev['data']['pairing_code']), 'only the hash of the code is stored');
[$s, $b] = $call('POST', '/kiosk/pair', ['code' => 'WRONGCOD']);
check($s === 422 && $codes($b) === ['code:PAIRING_CODE_INVALID'], 'wrong pairing code');
// Appel brut (cookies, en-têtes de réponse) : l'appairage est aussi gardé dans un cookie HttpOnly du serveur.
$raw = function (string $method, string $path, ?array $body, array $cookies = [], string $device = '') use ($kernel): Response {
    $server = ['HTTP_ACCEPT_LANGUAGE' => 'pl', 'CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '10.0.0.7'];
    if ($device !== '') $server['HTTP_X_DEVICE_TOKEN'] = $device;
    $request = Request::create('/api/v1/production' . $path, $method, [], $cookies, [], $server, $body === null ? null : json_encode($body));
    return $kernel->handle($request, parse_url('/api/v1/production' . $path, PHP_URL_PATH));
};
$deviceCookie = function (Response $r): ?Cookie {
    foreach ($r->headers->getCookies() as $c) if ($c->getName() === WorkshopApiKernel::DEVICE_COOKIE) return $c;
    return null;
};
$res = $raw('POST', '/kiosk/pair', ['code' => strtolower(substr($dev['data']['pairing_code'], 0, 4)) . '-' . substr($dev['data']['pairing_code'], 4)]);
[$s, $pair] = [$res->getStatusCode(), json_decode((string) $res->getContent(), true)];
check($s === 200 && strlen($pair['data']['device_token']) === 64 && $pair['data']['device']['group_id'] === 1, 'tablet paired (code case and dash tolerated)');
$device = $pair['data']['device_token'];
$c = $deviceCookie($res);
check($c !== null && $c->getValue() === $device && $c->isHttpOnly() && $c->getSameSite() === Cookie::SAMESITE_STRICT && $c->getExpiresTime() > time() + 300 * 86400,
    'pairing kept in an HttpOnly SameSite=Strict cookie (~400 days)');
$res = $raw('GET', '/kiosk/device', null, [WorkshopApiKernel::DEVICE_COOKIE => $device]);
$b = json_decode((string) $res->getContent(), true);
check($res->getStatusCode() === 200 && $b['data']['id'] === $dev['data']['id'] && $b['data']['name'] === 'Tablet Piekarnia' && $deviceCookie($res)?->getValue() === $device,
    'tablet still paired with the cookie only (local storage cleared), cookie renewed');
$res = $raw('GET', '/kiosk/people', null, [WorkshopApiKernel::DEVICE_COOKIE => $device], 'stale-token');
check($res->getStatusCode() === 200, 'stale local token : the pairing cookie is used');
$res = $raw('GET', '/kiosk/device', null);
check($res->getStatusCode() === 401 && $deviceCookie($res) === null, 'no token, no cookie : not paired');
[$s] = $call('POST', '/kiosk/pair', ['code' => $dev['data']['pairing_code']]);
check($s === 422, 'pairing code used once');
[$s, $b] = $kiosk('GET', '/kiosk/people', null, 'bad-token');
check($s === 401 && $b['description'] === 'DEVICE_UNAUTHENTICATED', 'unknown tablet refused');
[$s, $people] = $kiosk('GET', '/kiosk/people', null, $device);
check($s === 200 && in_array($jan, array_column($people['data'], 'id'), true) && !$people['data'][array_search($jan, array_column($people['data'], 'id'))]['has_pin'], 'people of the tablet group listed');

[$s, $b] = $call('PUT', "/kiosk/employees/{$jan}/credentials", ['badge' => '04:A3:7F:11', 'pin' => '12'], $access);
check($s === 422 && $codes($b) === ['pin:INVALID_PIN'], 'PIN of 4 to 6 digits');
[$s, $b] = $call('PUT', "/kiosk/employees/{$jan}/credentials", ['badge' => '04:A3:7F:11', 'pin' => '2468'], $access);
check($s === 200 && $b['data']['has_badge'] && $b['data']['has_pin'] && !$b['data']['biometric_consent'], 'badge and PIN set');
$stored = $pdo->query("SELECT badge_hash, pin_hash FROM n_prod_employee_credential WHERE id_employee = {$jan}")->fetch();
check(!str_contains($stored['badge_hash'], '04A37F11') && strlen($stored['badge_hash']) === 64 && str_starts_with($stored['pin_hash'], '$2y$'), 'badge and PIN never stored in clear');
[$s, $b] = $call('PUT', "/kiosk/employees/{$ewa}/credentials", ['badge' => '04a37f11'], $access);
check($s === 422 && $codes($b) === ['badge:BADGE_TAKEN'], 'one badge per person');
[$s, $b] = $kiosk('POST', '/kiosk/identify', ['badge' => 'FFFF', 'pin' => '2468'], $device);
check($s === 401 && $b['description'] === 'BADGE_UNKNOWN', 'unknown badge');
[$s, $b] = $kiosk('POST', '/kiosk/identify', ['employee_id' => $ewa, 'pin' => '1111'], $device);
check($s === 409 && $b['description'] === 'PIN_NOT_SET', 'no PIN yet');
[$s, $b] = $kiosk('POST', '/kiosk/identify', ['badge' => '04a37f11', 'pin' => '0000'], $device);
check($s === 401 && $b['description'] === 'PIN_INVALID' && str_contains($b['message'], '4'), 'wrong PIN, attempts left');
for ($i = 0; $i < 3; $i++) $kiosk('POST', '/kiosk/identify', ['badge' => '04a37f11', 'pin' => '0000'], $device);
[$s, $b] = $kiosk('POST', '/kiosk/identify', ['badge' => '04a37f11', 'pin' => '0000'], $device);
check($s === 423 && $b['description'] === 'EMPLOYEE_LOCKED', '5 wrong PINs: locked');
[$s, $b] = $kiosk('POST', '/kiosk/identify', ['badge' => '04a37f11', 'pin' => '2468'], $device);
check($s === 423, 'locked even with the right PIN');
$call('PUT', "/kiosk/employees/{$jan}/credentials", ['unlock' => true], $access);
[$s, $id] = $kiosk('POST', '/kiosk/identify', ['badge' => '04 a3 7f 11', 'pin' => '2468'], $device);
check($s === 200 && $id['data']['employee']['id'] === $jan && $id['data']['expires_in'] === 120, 'identified by badge + PIN after unlock');
$emp = $id['data']['employee_token'];
[$s, $b] = $kiosk('GET', '/kiosk/me', null, $device);
check($s === 401 && $b['description'] === 'EMPLOYEE_UNAUTHENTICATED', 'personal actions need the person token');

// Opérations du jour : la tablette montre de maintenant − 6 h à + 24 h ; on place deux opérations du groupe de la
// tablette dans cette fenêtre (le plan de test est daté, l'heure d'exécution du test ne doit pas compter).
$pdo->exec("UPDATE n_prod_operation op JOIN n_prod_workstation w ON w.id = op.id_workstation SET op.planned_start = NOW() + INTERVAL 1 HOUR, op.planned_end = NOW() + INTERVAL 2 HOUR
            WHERE w.id_group = 1 AND op.status = 'planned' ORDER BY op.id LIMIT 2");
[$s, $me] = $kiosk('GET', '/kiosk/me', null, $device, $emp);
check($s === 200 && !$me['data']['clocked_in'] && count($me['data']['operations']) > 0, 'my day: not clocked in, operations of my group');
$opId = $me['data']['operations'][0]['id'];
[$s, $b] = $kiosk('POST', "/kiosk/operations/{$opId}/start", [], $device, $emp);
check($s === 409 && $b['description'] === 'NOT_CLOCKED_IN', 'clock in before starting work');
// Pytania przy wejściu / wyjściu : kierownik je ustawia, osoba potwierdza przed « OK, zatwierdzam ».
[$s, $ql] = $call('GET', '/kiosk/clock-questions', null, $access);
check($s === 200 && count(array_filter($ql['data'], fn($q) => $q['active'] && $q['required'] && $q['direction'] === 'in')) >= 1, 'clock questions: seeded (work clothes, hands, symptoms)');
[$s] = $call('POST', '/kiosk/clock-questions', ['text_pl' => 'x'], $dir);
check($s === 403, 'direction cannot change the clock questions');
[$s, $b] = $call('POST', '/kiosk/clock-questions', ['direction' => 'in'], $access);
check($s === 422 && $codes($b) === ['text_pl:REQUIRED'], 'a question needs its Polish text');
[$s, $b] = $call('POST', '/kiosk/clock-questions', ['text_pl' => 'Pytanie testowe', 'direction' => 'sometimes'], $access);
check($s === 422 && $codes($b) === ['direction:INVALID_CHOICE'], 'direction in / out / both');
[$s, $oq] = $call('POST', '/kiosk/clock-questions', ['text_pl' => 'Pytanie testowe', 'direction' => 'both', 'required' => false], $access);
check($s === 201 && $oq['data']['direction'] === 'both' && !$oq['data']['required'] && $oq['data']['active'] && $oq['data']['text_fr'] === null, 'optional question at both clock in and clock out');
$optId = $oq['data']['id'];
[$s, $oq] = $call('PATCH', "/kiosk/clock-questions/{$optId}", ['text_fr' => 'Question de test', 'sort_order' => 1], $access);
check($s === 200 && $oq['data']['text_fr'] === 'Question de test' && $oq['data']['sort_order'] === 1, 'question translated and moved first');
[$s, $me] = $kiosk('GET', '/kiosk/me', null, $device, $emp);
$qIn = $me['data']['questions']['in'];
check($qIn[0]['id'] === $optId && !$qIn[0]['required'] && count($me['data']['questions']['out']) >= 2 && !isset($qIn[0]['text_fr']), 'tablet: questions of clock in and out, in the screen language');
// Points à confirmer : « oui » ; question Tak / Nie (marchandise à la sortie [263]) : « Nie », réponse valable sans précision.
$yes = fn(array $qs, ?int $no = null) => array_map(fn($q) => ['question_id' => $q['id'], 'yes' => $q['id'] !== $no && ($q['kind'] ?? 'confirm') !== 'yes_no'], $qs);
$img = imagecreatetruecolor(300, 120);
imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
imageline($img, 10, 100, 290, 20, imagecolorallocate($img, 0, 0, 0));
ob_start();
imagepng($img);
$png = ob_get_clean();
$signature = 'data:image/png;base64,' . base64_encode($png);
check($me['data']['signature'] === ['in' => true, 'out' => true], 'tablet: signature required at clock in and clock out');
$uuid = '7d9f0c2e-1a2b-4c3d-8e9f-0a1b2c3d4e5f';
[$s, $b] = $kiosk('POST', '/kiosk/clock', ['client_uuid' => $uuid], $device, $emp);
check($s === 422 && $b['description'] === 'CLOCK_QUESTIONS_REQUIRED' && str_contains($b['errors'][0]['message'] ?? $b['message'] ?? '', 'odzież'), 'no clock in without confirming the required questions');
$partial = $yes($qIn);
$partial[1]['yes'] = false;
[$s, $b] = $kiosk('POST', '/kiosk/clock', ['client_uuid' => $uuid, 'answers' => $partial], $device, $emp);
check($s === 422 && $b['description'] === 'CLOCK_QUESTIONS_REQUIRED', 'every required question must be confirmed');
[$s, $b] = $kiosk('POST', '/kiosk/clock', ['client_uuid' => $uuid, 'answers' => $yes($qIn, $optId)], $device, $emp);
check($s === 422 && $codes($b) === ['signature:SIGNATURE_REQUIRED'] && !$pdo->query("SELECT COUNT(*) FROM n_prod_clock WHERE id_employee = {$jan}")->fetchColumn(), 'no clock in without the signature');
[$s, $b] = $kiosk('POST', '/kiosk/clock', ['client_uuid' => $uuid, 'answers' => $yes($qIn, $optId), 'signature' => 'data:image/png;base64,AAAA'], $device, $emp);
check($s === 422 && $codes($b) === ['signature:INVALID_IMAGE'], 'signature must be a PNG');
[$s, $in] = $kiosk('POST', '/kiosk/clock', ['client_uuid' => $uuid, 'answers' => $yes($qIn, $optId), 'signature' => $signature], $device, $emp);
check($s === 200 && $in['data']['clock']['clock_out'] === null && !$in['data']['replayed'] && $in['data']['signed'], 'questions confirmed, signed, OK: clock in');
$sigIn = $pdo->query("SELECT purpose, sha256, id_device FROM n_prod_signature WHERE ref = '{$in['data']['clock']['id']}' AND id_employee = {$jan}")->fetch();
check($sigIn['purpose'] === 'clock_in' && $sigIn['sha256'] === hash('sha256', $png) && (int) $sigIn['id_device'] === $dev['data']['id'], 'clock in signature stored with the clock (attendance list)');
$saved = $pdo->query("SELECT id_question, answer FROM n_clock_answer WHERE id_clock = {$in['data']['clock']['id']} AND direction = 'in'")->fetchAll(PDO::FETCH_KEY_PAIR);
check(count($saved) === count($qIn) && (int) $saved[$optId] === 0 && array_sum(array_map('intval', $saved)) === count($qIn) - 1, 'answers kept with the clock (optional one answered no)');
[$s, $b] = $kiosk('POST', '/kiosk/clock', ['client_uuid' => $uuid], $device, $emp);
check($s === 200 && $b['data']['replayed'] && $b['data']['clock']['id'] === $in['data']['clock']['id'], 'replayed tap (offline tablet) creates nothing twice');
[$s, $b] = $kiosk('POST', '/kiosk/clock', ['direction' => 'in'], $device, $emp);
check($s === 409 && $b['description'] === 'CLOCK_ALREADY_IN', 'already in');
[$s, $op] = $kiosk('POST', "/kiosk/operations/{$opId}/start", [], $device, $emp);
check($s === 200 && $op['data']['status'] === 'in_progress' && $op['data']['working'] === [$jan] && $op['data']['actual_start'] !== null, 'operation started by the person');
[$s, $op] = $kiosk('POST', "/kiosk/operations/{$opId}/pause", null, $device, $emp);
check($s === 200 && $op['data']['status'] === 'paused' && $op['data']['working'] === [], 'paused');
$kiosk('POST', "/kiosk/operations/{$opId}/start", [], $device, $emp);
$pdo->exec("UPDATE n_prod_time_log SET started_at = NOW() - INTERVAL 20 MINUTE WHERE id_operation = {$opId} AND ended_at IS NULL");
[$s, $b] = $kiosk('POST', "/kiosk/operations/{$opId}/finish", ['qty_good' => 90, 'qty_scrap' => 2], $device, $emp);
check($s === 422 && $codes($b) === ['scrap_reason:REQUIRED'], 'scrap needs a reason');
$studies = (int) $pdo->query('SELECT COUNT(*) FROM n_prod_time_study')->fetchColumn();
[$s, $op] = $kiosk('POST', "/kiosk/operations/{$opId}/finish", ['qty_good' => 90, 'qty_scrap' => 2, 'scrap_reason' => 'przypalone'], $device, $emp);
check($s === 200 && $op['data']['status'] === 'done' && $op['data']['qty_good'] == 90.0 && $op['data']['qty_scrap'] == 2.0, 'operation finished with quantities');
$opKind = $pdo->query("SELECT kind FROM n_prod_operation WHERE id = {$opId}")->fetchColumn();
check($opKind !== 'work' || (int) $pdo->query('SELECT COUNT(*) FROM n_prod_time_study')->fetchColumn() === $studies + 1, 'real time of a work operation becomes a time study (P2)');
[$s, $b] = $kiosk('POST', "/kiosk/operations/{$opId}/start", [], $device, $emp);
check($s === 409 && $b['description'] === 'OPERATION_NOT_STARTABLE', 'a finished operation does not restart');
$other = (int) $pdo->query("SELECT op.id FROM n_prod_operation op WHERE op.status = 'planned' ORDER BY op.id LIMIT 1")->fetchColumn();
$kiosk('POST', "/kiosk/operations/{$other}/start", [], $device, $emp);
[$s, $b] = $kiosk('POST', '/kiosk/clock', ['answers' => $yes($me['data']['questions']['out'])], $device, $emp);
check($s === 422 && $codes($b) === ['signature:SIGNATURE_REQUIRED'], 'no clock out without the signature');
[$s, $out] = $kiosk('POST', '/kiosk/clock', ['answers' => $yes($me['data']['questions']['out']), 'signature' => $signature], $device, $emp);
check($s === 200 && $out['data']['clock']['clock_out'] !== null && $out['data']['signed'] && !$out['data']['signature_required'], 'second tap: signed clock out');
check($pdo->query("SELECT purpose FROM n_prod_signature WHERE ref = '{$out['data']['clock']['id']}' AND purpose = 'clock_out'")->fetchColumn() === 'clock_out', 'clock out signature stored with the clock');
check((int) $pdo->query("SELECT COUNT(*) FROM n_prod_time_log WHERE id_employee = {$jan} AND ended_at IS NULL")->fetchColumn() === 0
    && $pdo->query("SELECT status FROM n_prod_operation WHERE id = {$other}")->fetchColumn() === 'paused', 'clocking out closes my running work');
[$s, $b] = $kiosk('POST', '/kiosk/signatures', ['purpose' => 'clock_out', 'ref' => (string) $out['data']['clock']['id'], 'image' => 'data:image/png;base64,AAAA'], $device, $emp);
check($s === 422 && $codes($b) === ['image:INVALID_IMAGE'], 'signature must be a PNG');
[$s, $sig] = $kiosk('POST', '/kiosk/signatures', ['purpose' => 'clock_out', 'ref' => (string) $out['data']['clock']['id'], 'image' => 'data:image/png;base64,' . base64_encode($png)], $device, $emp);
check($s === 201 && $sig['data']['sha256'] === hash('sha256', $png), 'handwritten signature stored with its SHA-256');
[$s, $b] = $kiosk('POST', '/kiosk/signatures', ['purpose' => 'clock_out', 'ref' => '999999', 'image' => 'data:image/png;base64,' . base64_encode($png)], $device, $emp);
check($s === 422 && $codes($b) === ['ref:SIGNATURE_REF_INVALID'], 'signature only on my own entries');
$month = date('Y-m');
$kiosk('POST', '/kiosk/signatures', ['purpose' => 'timesheet_month', 'ref' => $month, 'image' => 'data:image/png;base64,' . base64_encode($png)], $device, $emp);

// Tablet grupy : produkcja dnia, partie wyrobu, partie surowców (zdjęcie etykiety + OCR) — identyfikowalność.
$pdo->exec("INSERT INTO category_material (id, id_group, name) VALUES (105, 0, 'Mąka'), (200, 1, 'Kartony')");
$pdo->exec("INSERT INTO raw_material (id, name, id_unit, id_category, price_per_unit) VALUES (902, 'Karton 60', 1, 200, 3.7)");
$pdo->exec("UPDATE raw_material SET id_category = 105 WHERE id IN (900, 901)");
$pdo->exec("INSERT INTO flattened_recipe_ingredient (recipe_id, material_id, quantity) VALUES (700, 900, 1500), (700, 901, 300), (700, 902, 1)");
$croissant = (int) $pdo->query('SELECT id FROM n_prod_item WHERE id_final_product = 501')->fetchColumn();
$pdo->exec("UPDATE n_prod_product_settings SET id_primary_group = 1 WHERE id_item = {$croissant}");
$pdo->exec("INSERT INTO n_prod_week_slot (week_start, id_item, work_date, quantity) VALUES ('" . date('Y-m-d', strtotime('monday this week')) . "', {$croissant}, CURDATE(), 120)");
[$s, $b] = $kiosk('GET', '/kiosk/production', null, $device);
check($s === 401 && $b['description'] === 'EMPLOYEE_UNAUTHENTICATED', 'production of the day needs the person');
[$s, $b] = $kiosk('POST', '/kiosk/refresh', null, $device, $emp);
check($s === 200 && $b['data']['employee']['id'] === $jan && $b['data']['employee_token'] !== $emp && $b['data']['expires_in'] === 120, 'person session prolonged while working');
$emp = $b['data']['employee_token'];
[$s, $pd] = $kiosk('GET', '/kiosk/production', null, $device, $emp);
check($s === 200 && abs($pd['data']['recipe_loss_pct'] - 2.0) < 1e-9, 'day payload: default production loss for the order recipe (kiosk.recipe_loss_pct = 2)');
$row = array_values(array_filter($pd['data']['items'] ?? [], fn($i) => $i['item_id'] === $croissant))[0] ?? null;
check($s === 200 && $pd['data']['group']['id'] === 1 && $row && $row['planned'] == 120.0 && $row['produced'] == 0.0 && $row['ppc'] === 60
    && in_array($croissant, array_column($pd['data']['catalog'], 'item_id'), true), 'production of the day: planned from the week Gantt, group catalog');
$batchOf = (float) $pdo->query("SELECT COALESCE(batch_multiple, 0) FROM n_prod_product_settings WHERE id_item = {$croissant}")->fetchColumn();
check(($row['batch'] ?? null) == ($batchOf > 0 ? $batchOf : null), 'tablet: production batch of the card (one tile per planned batch)');
[$s, $b] = $kiosk('POST', '/kiosk/production', ['item_id' => $croissant, 'quantity' => 0], $device, $emp);
check($s === 422 && $codes($b) === ['quantity:OUT_OF_RANGE'], 'quantity above zero');
$outUuid = '5b1c2d3e-4f50-4a6b-8c7d-9e0f1a2b3c4d';
[$s, $batch] = $kiosk('POST', '/kiosk/production', ['item_id' => $croissant, 'quantity' => 120, 'client_uuid' => $outUuid], $device, $emp);
$prefix = date('ymd') . '-' . strtoupper(substr(preg_replace('/[^A-Z0-9]/i', '', (string) $pdo->query('SELECT code FROM n_prod_group WHERE id = 1')->fetchColumn()), 0, 4)) . '-';
$ing = array_column($batch['data']['ingredients'] ?? [], null, 'material_id');
check($s === 201 && $batch['data']['lot_code'] === $prefix . '01' && $batch['data']['basis'] === 'batch' && count($ing) === 3
    && $ing[900]['quantity'] == 3000.0 && $ing[902]['packaging'] && !$ing[900]['packaging'] && $ing[900]['lot_number'] === null, 'batch recorded: own lot number, recipe scaled to 2 cartons');
[$s, $b] = $kiosk('POST', '/kiosk/production', ['item_id' => $croissant, 'quantity' => 120, 'client_uuid' => $outUuid], $device, $emp);
check($s === 201 && $b['data']['replayed'] && $b['data']['id'] === $batch['data']['id'], 'replayed batch (offline tablet) recorded once');
$batchId = $batch['data']['id'];
// --- Kompozycja innej grupy (makiety 1–4) : tablet grupy 1 zamawia ciasto francuskie u grupy, która je robi ;
//     partia produktu : jedna linia kompozycji z numerem partii tej grupy. Stan przywrócony na końcu.
$producerBefore = $pdo->query('SELECT id_group, lead_days FROM n_recipe_producer WHERE id_recipe = 701')->fetch() ?: null;
$pdo->exec('INSERT INTO flattened_recipe_recipe (recipe_id, subrecipe_id) VALUES (700, 701)');
$pdo->exec("INSERT INTO n_recipe_producer (id_recipe, id_group, lead_days) VALUES (701, {$g2}, 1) ON DUPLICATE KEY UPDATE id_group = {$g2}, lead_days = 1");
[$s, $go] = $kiosk('GET', '/kiosk/group-orders', null, $device, $emp);
$orderable = array_column($go['data']['orderables'] ?? [], null, 'recipe_id')[701] ?? null;
check($s === 200 && $orderable && $orderable['producer']['id'] === $g2 && $orderable['lead_days'] === 1 && $orderable['unit'] === 'kg'
    && $orderable['earliest'] === date('Y-m-d', strtotime('+1 day')) && count($go['data']['days']) === 6, 'tablet: composition of another group can be ordered (kg, lead time, 5 days ahead)');
$tomorrow = date('Y-m-d', strtotime('+1 day'));
[$s, $b] = $kiosk('POST', '/kiosk/group-orders', ['recipe_id' => 701, 'quantity' => 30, 'date' => date('Y-m-d', strtotime('+30 days')), 'time' => '08:00'], $device, $emp);
check($s === 422 && $codes($b) === ['date:DUE_OUT_OF_RANGE'], 'order day within group_orders.days_ahead');
[$s, $b] = $kiosk('POST', '/kiosk/group-orders', ['recipe_id' => 700, 'quantity' => 30, 'date' => $tomorrow, 'time' => '08:00'], $device, $emp);
check($s === 422 && $codes($b) === ['recipe_id:NOT_ORDERABLE'], 'only compositions made by another group');
$goUuid = '7c1d2e3f-4a5b-4c6d-8e7f-901a2b3c4d5e';
[$s, $go] = $kiosk('POST', '/kiosk/group-orders', ['recipe_id' => 701, 'quantity' => 30, 'date' => $tomorrow, 'time' => '08:00', 'client_uuid' => $goUuid], $device, $emp);
$mine = $go['data']['mine'][0] ?? null;
check($s === 201 && $mine && $mine['id'] === $go['data']['created_id'] && $mine['status'] === 'ordered' && $mine['quantity'] == 30.0 && $mine['unit'] === 'kg'
    && $mine['to']['id'] === $g2 && $mine['from']['id'] === 1 && $mine['due_at'] === $tomorrow . ' 08:00:00', 'tablet: order placed with the producing group (day and hour)');
[$s, $b] = $kiosk('POST', '/kiosk/group-orders', ['recipe_id' => 701, 'quantity' => 30, 'date' => $tomorrow, 'time' => '08:00', 'client_uuid' => $goUuid], $device, $emp);
check($s === 201 && !empty($b['data']['replayed']) && (int) $pdo->query('SELECT COUNT(*) FROM n_group_order')->fetchColumn() === 1, 'replayed order (offline tablet) recorded once');
[$s, $erpOrders] = $call('GET', '/execution/group-orders?from=' . date('Y-m-d') . '&to=' . $tomorrow, null, $access);
check($s === 200 && count($erpOrders['data']) === 1 && $erpOrders['data'][0]['recipe']['id'] === 701, 'ERP: orders between groups of the period');
[$s, $b] = $kiosk('PATCH', '/kiosk/group-orders/' . $mine['id'], ['action' => 'accept'], $device, $emp);
check($s === 409 && $b['description'] === 'ORDER_STATUS', 'only the producing group accepts an order');
[$s, $pb] = $kiosk('GET', "/kiosk/production/{$batchId}", null, $device, $emp);
$comp = array_column($pb['data']['components'] ?? [], null, 'recipe_id')[701] ?? null;
check($s === 200 && $comp && $comp['producer']['id'] === $g2, 'batch: composition of another group = one line (lot of that group)');
[$s, $b] = $kiosk('PUT', "/kiosk/production/{$batchId}/components/701", ['source_output_id' => $batchId], $device, $emp);
check($s === 422, 'composition lot must be a batch of the producing group');
[$s, $go] = $kiosk('PATCH', '/kiosk/group-orders/' . $mine['id'], ['action' => 'cancel', 'note' => 'test'], $device, $emp);
check($s === 200 && $go['data']['mine'][0]['status'] === 'cancelled', 'tablet: order cancelled before production');
$pdo->exec('DELETE FROM n_group_order');
$pdo->exec('DELETE FROM flattened_recipe_recipe WHERE recipe_id = 700 AND subrecipe_id = 701');
$pdo->exec($producerBefore ? "UPDATE n_recipe_producer SET id_group = {$producerBefore['id_group']}, lead_days = " . ($producerBefore['lead_days'] ?? 'NULL') . ' WHERE id_recipe = 701'
    : 'DELETE FROM n_recipe_producer WHERE id_recipe = 701');
$jpg = imagecreatetruecolor(200, 80);
imagefill($jpg, 0, 0, imagecolorallocate($jpg, 255, 255, 255));
imagestring($jpg, 5, 10, 30, 'LOT L2310-A', imagecolorallocate($jpg, 0, 0, 0));
ob_start();
imagejpeg($jpg, null, 80);
$jpeg = ob_get_clean();
[$s, $b] = $kiosk('PUT', "/kiosk/production/{$batchId}/lots/900", ['lot_number' => 'x', 'photo' => 'data:image/jpeg;base64,AAAA'], $device, $emp);
check($s === 422 && $codes($b) === ['photo:INVALID_PHOTO'], 'label photo must be an image');
[$s, $b] = $kiosk('PUT', "/kiosk/production/{$batchId}/lots/999", ['lot_number' => 'x'], $device, $emp);
check($s === 422 && $codes($b) === ['material_id:MATERIAL_NOT_IN_RECIPE'], 'only materials of the recipe');
[$s, $b] = $kiosk('PUT', "/kiosk/production/{$batchId}/lots/900", ['lot_number' => '  l2310-a ', 'best_before' => '2026-12-01',
    'photo' => 'data:image/jpeg;base64,' . base64_encode($jpeg), 'ocr_text' => "MĄKA T65\nLOT L2310-A"], $device, $emp);
$ing = array_column($b['data']['ingredients'] ?? [], null, 'material_id');
$photo = $pdo->query("SELECT p.sha256, p.mime FROM n_prod_output_lot l JOIN n_prod_lot_photo p ON p.id = l.id_photo WHERE l.id_output = {$batchId} AND l.id_material = 900")->fetch();
check($s === 200 && $ing[900]['lot_number'] === 'L2310-A' && $ing[900]['best_before'] === '2026-12-01' && $ing[900]['photo'] && $b['data']['lots_done'] === 1 && $b['data']['lots_total'] === 3
    && $photo && $photo['sha256'] === hash('sha256', $jpeg) && $photo['mime'] === 'image/jpeg', 'material lot saved with best-before date and label photo');
[$s, $b2] = $kiosk('POST', '/kiosk/production', ['item_id' => $croissant, 'quantity' => 60], $device, $emp);
$ing = array_column($b2['data']['ingredients'] ?? [], null, 'material_id');
check($s === 201 && $b2['data']['lot_code'] === $prefix . '02' && $ing[900]['quantity'] == 1500.0 && ($ing[900]['last']['lot_number'] ?? null) === 'L2310-A', 'next batch: « same as last time » lot suggested');
[$s, $pd] = $kiosk('GET', '/kiosk/production', null, $device, $emp);
$row = array_values(array_filter($pd['data']['items'], fn($i) => $i['item_id'] === $croissant))[0];
check($row['produced'] == 180.0 && count($row['batches']) === 2 && $row['batches'][0]['lots_done'] === 1 && $row['batches'][0]['lots_total'] === 3, 'day: 180 pieces in 2 batches, lots entered counted');
[$s, $b] = $kiosk('PATCH', "/kiosk/production/{$b2['data']['id']}", ['cancelled' => true], $device, $emp);
check($s === 200 && $b['data']['cancelled'] && !$b['data']['editable'], 'batch cancelled');
[$s, $b] = $kiosk('PATCH', "/kiosk/production/{$b2['data']['id']}", ['quantity' => 50], $device, $emp);
check($s === 409 && $b['description'] === 'OUTPUT_CANCELLED', 'a cancelled batch is not edited');
[$s, $pd] = $kiosk('GET', '/kiosk/production', null, $device, $emp);
$row = array_values(array_filter($pd['data']['items'], fn($i) => $i['item_id'] === $croissant))[0];
check($row['produced'] == 120.0, 'cancelled batch not counted');
[$s, $b] = $kiosk('POST', '/kiosk/production', ['item_id' => $croissant, 'quantity' => 10, 'date' => date('Y-m-d', strtotime('-5 days'))], $device, $emp);
check($s === 409 && $b['description'] === 'OUTPUT_LOCKED', 'old days locked on the tablet');
$pdo->exec("INSERT INTO n_prod_output (work_date, id_group, id_item, quantity, lot_code) VALUES (CURDATE(), 2, {$croissant}, 5, 'X-OTHER-01')");
$foreign = (int) $pdo->lastInsertId();
[$s, $b] = $kiosk('GET', "/kiosk/production/{$foreign}", null, $device, $emp);
check($s === 403 && $b['description'] === 'OUTPUT_NOT_IN_YOUR_GROUPS', 'batches of another group hidden');
// --- Straty dnia (dobre = zrobione − straty) i zatwierdzenie dnia przez zespół
$wasteOf = fn($pd) => array_values(array_filter($pd['data']['items'] ?? [], fn($i) => $i['item_id'] === $croissant))[0] ?? null;
[$s, $b] = $kiosk('POST', '/kiosk/waste', ['item_id' => $croissant, 'quantity' => 5, 'reason' => 'other'], $device, $emp);
check($s === 422 && $codes($b) === ['note:WASTE_NOTE_REQUIRED'], 'waste « other » needs a note');
[$s, $b] = $kiosk('POST', '/kiosk/waste', ['item_id' => $croissant, 'quantity' => 5, 'reason' => 'lost'], $device, $emp);
check($s === 422 && $codes($b) === ['reason:INVALID_CHOICE'], 'waste reason from the list');
[$s, $b] = $kiosk('POST', '/kiosk/waste', ['item_id' => $croissant, 'quantity' => 500, 'reason' => 'quality'], $device, $emp);
check($s === 409 && $b['description'] === 'WASTE_EXCEEDS_PRODUCED', 'waste never above the good quantity of the day');
[$s, $b] = $kiosk('POST', '/kiosk/waste', ['item_id' => $croissant, 'quantity' => 5, 'reason' => 'quality', 'output_id' => $b2['data']['id']], $device, $emp);
check($s === 422 && $codes($b) === ['output_id:WASTE_OUTPUT_MISMATCH'], 'waste only on a valid batch of the product and day');
$wUuid = '6c2d3e4f-5061-4b7c-9d8e-0f1a2b3c4d5e';
[$s, $pd] = $kiosk('POST', '/kiosk/waste', ['item_id' => $croissant, 'quantity' => 12, 'reason' => 'burnt', 'output_id' => $batchId, 'client_uuid' => $wUuid], $device, $emp);
$row = $wasteOf($pd);
check($s === 201 && $row['produced'] == 120.0 && $row['waste'] == 12.0 && $row['good'] == 108.0 && count($row['wastes']) === 1 && $row['wastes'][0]['reason'] === 'burnt'
    && $row['wastes'][0]['lot_code'] === $prefix . '01' && $row['wastes'][0]['employee'] !== null && $pd['data']['totals']['waste_pct'] == 10.0
    && $pd['data']['waste_reasons'] === ['quality', 'burnt', 'damaged', 'samples', 'other'], 'waste recorded on a batch: good = produced − waste');
[$s, $pd] = $kiosk('POST', '/kiosk/waste', ['item_id' => $croissant, 'quantity' => 12, 'reason' => 'burnt', 'client_uuid' => $wUuid], $device, $emp);
check($s === 201 && $pd['data']['replayed'] && count($wasteOf($pd)['wastes']) === 1, 'replayed waste (offline tablet) recorded once');
[$s, $pd] = $kiosk('POST', '/kiosk/waste', ['item_id' => $croissant, 'quantity' => 3, 'reason' => 'samples'], $device, $emp);
$extra = $wasteOf($pd)['wastes'][1]['id'] ?? 0;
check($s === 201 && $wasteOf($pd)['good'] == 105.0, 'second waste without a batch');
[$s, $pd] = $kiosk('PATCH', "/kiosk/waste/{$extra}", ['cancelled' => true], $device, $emp);
check($s === 200 && $wasteOf($pd)['good'] == 108.0 && $wasteOf($pd)['wastes'][1]['cancelled'], 'waste cancelled, good quantity back');
[$s, $b] = $kiosk('PATCH', "/kiosk/waste/{$extra}", ['cancelled' => true], $device, $emp);
check($s === 409 && $b['description'] === 'WASTE_CANCELLED', 'a cancelled waste stays cancelled');
check($pd['data']['closed'] === null && $pd['data']['editable'], 'day not validated yet');
check(is_array($pd['data']['categories']) && array_sum(array_column($pd['data']['categories'], 'count')) === count($pd['data']['catalog'])
    && $pd['data']['waste_photo'] === ['required' => true, 'max' => 4], 'group cards by category (buttons « Zakoduj produkcję »), waste photo rule');
$ord = array_column($pd['data']['ordered'] ?? [], null, 'item_id')[$croissant] ?? null;
check($ord && $ord['cartons'] == 3 && $ord['next_ship'] === $d1 && $ord['orders'] === 1 && $pd['data']['ordered_to'] === date('Y-m-d', strtotime($pd['data']['date'] . ' +7 days'))
, 'tablet « Zakoduj produkcję »: buttons = group products ordered by customers (open orders, 3 cartons, next shipping day), the rest by search');
// --- Zatwierdzenie linii dnia : plan → zrobione, strata (ilość, powód, zdjęcie) na tej samej linii
[$s, $b] = $kiosk('POST', '/kiosk/photos', ['photo' => 'data:image/jpeg;base64,AAAA'], $device, $emp);
check($s === 422 && $codes($b) === ['photo:INVALID_PHOTO'], 'waste photo must be an image');
[$s, $ph] = $kiosk('POST', '/kiosk/photos', ['photo' => 'data:image/jpeg;base64,' . base64_encode($jpeg)], $device, $emp);
$photoId = (int) ($ph['data']['id'] ?? 0);
check($s === 201 && $photoId > 0 && $ph['data']['bytes'] === strlen($jpeg), 'waste photo stored at once (id for the line)');
[$s, $b] = $kiosk('POST', '/kiosk/production/lines', ['item_id' => $croissant, 'produced' => 100], $device, $emp);
check($s === 422 && $codes($b) === ['note:LINE_SHORT_NOTE_REQUIRED'], 'less than the plan needs a reason');
[$s, $b] = $kiosk('POST', '/kiosk/production/lines', ['item_id' => $croissant, 'produced' => 150, 'waste_quantity' => 6, 'waste_reason' => 'damaged'], $device, $emp);
check($s === 422 && $codes($b) === ['photo_ids:WASTE_PHOTO_REQUIRED'], 'waste on the line needs a photo');
[$s, $b] = $kiosk('POST', '/kiosk/production/lines', ['item_id' => $croissant, 'produced' => 150, 'waste_quantity' => 6, 'waste_reason' => 'damaged', 'photo_ids' => [999999]], $device, $emp);
check($s === 422 && $codes($b) === ['photo_ids:WASTE_PHOTO_INVALID'], 'only a photo taken on this tablet and not used yet');
$lUuid = '7d3e4f50-6172-4c8d-ae9f-1a2b3c4d5e6f';
$lineBody = ['item_id' => $croissant, 'produced' => 150, 'waste_quantity' => 6, 'waste_reason' => 'damaged', 'photo_ids' => [$photoId], 'client_uuid' => $lUuid];
[$s, $pd] = $kiosk('POST', '/kiosk/production/lines', $lineBody, $device, $emp);
$row = $wasteOf($pd);
$live = array_values(array_filter($row['batches'] ?? [], fn($b) => !$b['cancelled']));
$lineWaste = array_values(array_filter($row['wastes'] ?? [], fn($w) => $w['reason'] === 'damaged' && !$w['cancelled']))[0] ?? null;
check($s === 200 && $row['produced'] == 150.0 && count($live) === 2 && $live[1]['quantity'] == 30.0 && $row['waste'] == 18.0 && $lineWaste && $lineWaste['photos'] === [$photoId]
    && $row['line']['produced'] == 150.0 && $row['line']['waste'] == 18.0 && $row['line']['employee'] !== null, 'line validated: missing 30 as a new batch, waste with its photo on the same line');
[$s, $pd] = $kiosk('POST', '/kiosk/production/lines', $lineBody, $device, $emp);
check($s === 200 && $pd['data']['replayed'] && $wasteOf($pd)['waste'] == 18.0, 'replayed line (offline tablet): waste recorded once');
[$s, $b] = $kiosk('POST', '/kiosk/production/lines', ['item_id' => $croissant, 'produced' => 150, 'waste_quantity' => 1, 'waste_reason' => 'quality', 'photo_ids' => [$photoId]], $device, $emp);
check($s === 422 && $codes($b) === ['photo_ids:WASTE_PHOTO_INVALID'], 'a photo is used once');
[$s, $pd] = $kiosk('POST', '/kiosk/production/lines', ['item_id' => $croissant, 'produced' => 130], $device, $emp);
$row = $wasteOf($pd);
$live = array_values(array_filter($row['batches'], fn($b) => !$b['cancelled']));
check($s === 200 && $row['produced'] == 130.0 && $live[1]['quantity'] == 10.0 && $row['line']['produced'] == 130.0, 'line corrected down: the newest batch reduced');
[$s, $b] = $kiosk('POST', '/kiosk/production/lines', ['item_id' => $croissant, 'produced' => 10, 'note' => 'awaria pieca'], $device, $emp);
check($s === 409 && $b['description'] === 'WASTE_EXCEEDS_PRODUCED', 'produced never below the waste of the day');
// --- Zatwierdzenie dnia : potem tablet tylko czyta (poprawki : kierownik w ERP)
[$s, $b] = $kiosk('POST', '/kiosk/production/close', [], $device, $emp);
check($s === 422 && $b['description'] === 'DAY_GAPS_NOTE_REQUIRED', 'gaps: validation without a note refused');
check(count($pd['data']['gaps']['qc']) > 0, 'day gaps: productions without quality check listed');
[$s, $pd] = $kiosk('POST', '/kiosk/production/close', ['note' => 'Piec 2 za gorący'], $device, $emp);
$close = $pdo->query('SELECT * FROM n_prod_day_close WHERE work_date = CURDATE() AND id_group = 1')->fetch();
$sum = array_column(json_decode((string) ($close['summary'] ?? '[]'), true), null, 'item_id');
check($s === 200 && $pd['data']['closed']['employee'] !== null && $pd['data']['closed']['note'] === 'Piec 2 za gorący' && !$pd['data']['closed']['changed']
    && $close && (int) $close['id_employee'] > 0 && $sum[$croissant]['produced'] == 130 && $sum[$croissant]['waste'] == 18, 'team validates the day (who, when, summary per product)');
check(!$pd['data']['editable'] && $pd['data']['closed']['locked'], 'validated day locked on the tablet');
[$s, $b] = $kiosk('POST', '/kiosk/waste', ['item_id' => $croissant, 'quantity' => 2, 'reason' => 'damaged'], $device, $emp);
check($s === 409 && $b['description'] === 'DAY_CLOSED', 'no waste after the validation');
[$s, $b] = $kiosk('POST', '/kiosk/production/lines', ['item_id' => $croissant, 'produced' => 140], $device, $emp);
check($s === 409 && $b['description'] === 'DAY_CLOSED', 'no line change after the validation');
[$s, $b] = $kiosk('POST', '/kiosk/production', ['item_id' => $croissant, 'quantity' => 5], $device, $emp);
check($s === 409 && $b['description'] === 'DAY_CLOSED', 'no new batch after the validation');
[$s, $b] = $kiosk('POST', '/kiosk/production/close', ['note' => 'jeszcze raz'], $device, $emp);
check($s === 409 && $b['description'] === 'DAY_CLOSED'
    && (int) $pdo->query('SELECT COUNT(*) FROM n_prod_day_close WHERE work_date = CURDATE() AND id_group = 1')->fetchColumn() === 1, 'validated once: one record per day and group');
[$s, $b] = $kiosk('PUT', "/kiosk/production/{$batchId}/lots/901", ['lot_number' => 'M-77'], $device, $emp);
check($s === 200 && $b['data']['lots_done'] === 2, 'material lots still filled in after the validation (traceability)');
[$s, $b] = $kiosk('POST', '/kiosk/production/close', ['date' => date('Y-m-d', strtotime('-5 days'))], $device, $emp);
check($s === 409 && $b['description'] === 'OUTPUT_LOCKED', 'old days are not validated on the tablet');
// --- Magazyn grupy : stan, min. / maks., ile wolno jeszcze zrobić (formuła Stanu magazynu)
[$s, $st] = $kiosk('GET', '/kiosk/stock', null, $device, $emp);
$stRow = array_values(array_filter($st['data']['items'] ?? [], fn($r) => $r['item_id'] === $croissant))[0] ?? null;
check($s === 200 && isset($st['data']['totals']['allowed_cartons'], $st['data']['totals']['below_min'])
    && ($stRow === null || abs($stRow['today_cartons'] - round(112 / 60, 1)) < 0.001), 'group stock: same formula as Stan magazynu, good of today deducted');
// --- Kierownik produkcji w ERP : dni z tabletów, poprawka ilości i anulowanie straty po zatwierdzeniu
[, $ml] = $call('POST', '/auth/login', ['login' => 'manager', 'password' => 'Secret-123']);
$mt = $ml['data']['access_token'];
[$s, $dl] = $call('GET', '/execution/days', null, $mt);
$todayRow = array_values(array_filter($dl['data'] ?? [], fn($r) => $r['date'] === date('Y-m-d') && $r['group']['id'] === 1))[0] ?? null;
check($s === 200 && $todayRow && $todayRow['closed_at'] !== null && $todayRow['lines_validated'] === 1, 'ERP: days of the tablets with their validation');
[$s, $dd] = $call('GET', '/execution/days/' . date('Y-m-d') . '/1', null, $mt);
$row = $wasteOf($dd);
check($s === 200 && $row['line']['produced'] == 130.0 && $lineWaste['photos'] === [$photoId], 'ERP: day of a group as on the tablet (lines, waste photos)');
[$s, $dd] = $call('PATCH', '/execution/days/' . date('Y-m-d') . '/1/items/' . $croissant, ['produced' => 140], $mt);
$row = $wasteOf($dd);
$close = $pdo->query('SELECT summary, id_employee FROM n_prod_day_close WHERE work_date = CURDATE() AND id_group = 1')->fetch();
$sum = array_column(json_decode((string) $close['summary'], true), null, 'item_id');
check($s === 200 && $row['produced'] == 140.0 && $row['line']['corrected_by'] !== null && !$dd['data']['closed']['changed'] && $dd['data']['closed']['locked']
    && $sum[$croissant]['produced'] == 140 && (int) $close['id_employee'] > 0, 'ERP correction after the validation: summary recalculated, day stays validated');
$damaged = $lineWaste['id'];
[$s, $dd] = $call('PATCH', '/execution/waste/' . $damaged, null, $mt);
$row = $wasteOf($dd);
check($s === 200 && $row['waste'] == 12.0 && $row['line']['waste'] == 12.0 && !$dd['data']['closed']['changed'], 'ERP: waste cancelled by the manager, line and summary updated');
[$s, $b] = $call('PATCH', '/execution/waste/' . $damaged, null, $mt);
check($s === 409 && $b['description'] === 'WASTE_CANCELLED', 'ERP: a cancelled waste stays cancelled');
[$s, $b] = $call('PATCH', '/execution/days/' . date('Y-m-d', strtotime('+3 days')) . '/1/items/' . $croissant, ['produced' => 1], $mt);
check($s === 404, 'ERP: no correction of a future day');
// Wydajność dnia : czas normatywny ÷ (odbicia − przerwa 15 min na osobę − sprzątanie), sprzątanie 0 / 15 / 30 min na osobę
check(array_key_exists('efficiency_pct', $todayRow), 'ERP: list of days carries the efficiency of the day');
[$s, $ef] = $call('GET', '/execution/days/' . date('Y-m-d') . '/1/efficiency', null, $mt);
check($s === 200 && $ef['data']['break_min'] === 15 && $ef['data']['target_pct'] == 85 && $ef['data']['cleaning_min'] === 0
    && isset($ef['data']['totals']['work_min'], $ef['data']['totals']['standard_min']) && is_array($ef['data']['positions']), 'ERP: efficiency of the day (break 15 min per person, target 85 %)');
[$s, $ef2] = $call('PUT', '/execution/days/' . date('Y-m-d') . '/1/cleaning', ['minutes' => 30], $mt);
$present = count(array_filter($ef2['data']['people'] ?? [], fn($p) => $p['clocked_min'] > 0));
check($s === 200 && $ef2['data']['cleaning_min'] === 30 && ($present === 0 || $ef2['data']['totals']['cleaning_min'] > 0), 'ERP: cleaning 30 min per person taken off the working time');
[$s, $b] = $call('PUT', '/execution/days/' . date('Y-m-d') . '/1/cleaning', ['minutes' => 20], $mt);
check($s === 422, 'ERP: cleaning only 0, 15 or 30 min');
$pdo->exec('DELETE FROM n_prod_day_cleaning WHERE work_date = CURDATE() AND id_group = 1');
$weekGood = (new \App\Repositories\Workshop\WeekRepository($pdo))->produced(date('Y-m-d'), date('Y-m-d'));
check(abs(($weekGood[$croissant] ?? 0) - (140 + 5 - 12)) < 0.001, 'week progress counts good quantity (produced − waste)');
// --- Nowe produkty na tablecie : produkty testowe pokazane grupie (bez działu = wszystkie grupy), karta z filmem, zdjęciami, etapami
$pdo->exec("INSERT INTO test_product_status (id, name) VALUES (1, 'Propozycja') ON DUPLICATE KEY UPDATE name = name");
$pdo->exec("INSERT INTO test_product_type (id, name) VALUES (1, 'Produkt') ON DUPLICATE KEY UPDATE name = name");
$pdo->exec("INSERT INTO test_product_stage (id, priority, name) VALUES (4, 2, 'Prototypage') ON DUPLICATE KEY UPDATE name = name");
$sect = (int) $pdo->query('SELECT id_section FROM n_prod_group WHERE id = 1')->fetchColumn();
$pdo->exec("INSERT INTO production_sections (id, name, depreciation, water_cost, power_supply_cost, fuel_cost, other_cost) VALUES (77, 'Inny dział', 0, 0, 0, 0, 0)");
$pdo->exec("INSERT INTO test_product (id, name, id_section, id_status, id_type) VALUES (901, 'Bagietka 10 zbóż', " . ($sect ?: 'NULL') . ", 1, 1), (902, 'Dla wszystkich', NULL, 1, 1),
    (903, 'Inny dział', 77, 1, 1), (904, 'Ukryty', NULL, 1, 1)");
$pdo->exec("INSERT INTO n_dev_product (id_test_product, on_tablet, video_url, notes) VALUES (901, 1, 'https://youtu.be/dQw4w9WgXcQ', 'Woda 22 °C'), (902, 1, 'https://example.test/film.mp4', NULL),
    (903, 1, NULL, NULL), (904, 0, NULL, NULL)");
$pdo->exec("INSERT INTO test_product_changelog (id_test_product, id_stage, description, deadline) VALUES (901, 4, 'Pierwszy wypiek', '2026-11-05 00:00:00')");
$devPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
$pdo->prepare('INSERT INTO n_dev_product_photo (id_test_product, mime, bytes, image, caption) VALUES (901, ?, ?, ?, ?)')->execute(['image/png', strlen($devPng), $devPng, 'Przekrój']);
[$s, $dv] = $kiosk('GET', '/kiosk/development', null, $device, $emp);
$names = array_column($dv['data']['products'] ?? [], 'name');
sort($names);
$p901 = array_column($dv['data']['products'] ?? [], null, 'id')[901] ?? null;
check($s === 200 && $names === ['Bagietka 10 zbóż', 'Dla wszystkich'] && $p901 && $p901['stage']['name'] === 'Prototypage' && $p901['stage']['deadline'] === '2026-11-05'
    && $p901['photo_count'] === 1 && $p901['has_video'] && $p901['has_notes'], 'new products: own section and no section shown, other section and hidden ones not');
[$s, $dp] = $kiosk('GET', '/kiosk/development/901', null, $device, $emp);
check($s === 200 && $dp['data']['video']['kind'] === 'youtube' && $dp['data']['video']['embed'] === 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ'
    && str_starts_with($dp['data']['photos'][0]['src'], 'data:image/png;base64,') && $dp['data']['photos'][0]['caption'] === 'Przekrój'
    && $dp['data']['notes'] === 'Woda 22 °C' && $dp['data']['recipe'] === null && count($dp['data']['stages']) === 1, 'new product card: YouTube player, photo, notes, stage, no recipe yet');
[$s, $dp] = $kiosk('GET', '/kiosk/development/902', null, $device, $emp);
check($s === 200 && $dp['data']['video']['kind'] === 'file', 'video file played on the tablet');
[$s] = $kiosk('GET', '/kiosk/development/903', null, $device, $emp);
[$s2] = $kiosk('GET', '/kiosk/development/904', null, $device, $emp);
check($s === 404 && $s2 === 404, 'product of another section or not shown: 404');
check(\App\Services\Workshop\Execution\DevProductService::video('https://vimeo.com/123456')['embed'] === 'https://player.vimeo.com/video/123456'
    && \App\Services\Workshop\Execution\DevProductService::video('https://www.youtube.com/shorts/dQw4w9WgXcQ')['kind'] === 'youtube'
    && \App\Services\Workshop\Execution\DevProductService::video('https://drive.example/x')['kind'] === 'link', 'video links: Vimeo, YouTube shorts, other link');

// --- TRS na tablecie : stany maszyny (praca, postój z powodem, koniec), TRS dnia = dostępność × wydajność × jakość
[$s, $b] = $kiosk('POST', "/kiosk/machines/{$cobotId}/state", ['state' => 'stop'], $device, $emp);
check($s === 422 && $codes($b) === ['reason:STOP_REASON_REQUIRED'], 'a stop needs a reason');
[$s, $b] = $kiosk('POST', "/kiosk/machines/{$cobotId}/state", ['state' => 'stop', 'reason' => 'other'], $device, $emp);
check($s === 422 && $codes($b) === ['note:STOP_NOTE_REQUIRED'], 'reason « other » needs a note');
[$s, $b] = $kiosk('POST', "/kiosk/machines/999999/state", ['state' => 'run'], $device, $emp);
check($s === 404, 'unknown machine');
$pdo->exec("INSERT INTO n_prod_workstation (code, id_group, name_pl, name_fr, type, capacity_per_pass, hourly_cost, oee_tracked, active) VALUES ('OEE_OTHER', 2, 'Maszyna grupy 2', 'Machine groupe 2', 'machine', 1, 0, 1, 1)");
$otherWs = (int) $pdo->lastInsertId();
[$s, $b] = $kiosk('POST', "/kiosk/machines/{$otherWs}/state", ['state' => 'run'], $device, $emp);
check($s === 403 && $b['description'] === 'MACHINE_NOT_IN_YOUR_GROUP', 'machines of another group are not driven from this tablet');
$stateUuid = '7d3e4f50-6172-4c8d-9e0f-1a2b3c4d5e6f';
[$s, $m] = $kiosk('POST', "/kiosk/machines/{$cobotId}/state", ['state' => 'run', 'client_uuid' => $stateUuid], $device, $emp);
$mine = array_column($m['data']['machines'] ?? [], null, 'id')[$cobotId] ?? null;
check($s === 200 && $mine && $mine['state']['state'] === 'run' && $mine['collaborative'] && !in_array($otherWs, array_column($m['data']['machines'], 'id'), true), 'machine running (tablet group only)');
[$s, $m] = $kiosk('POST', "/kiosk/machines/{$cobotId}/state", ['state' => 'run', 'client_uuid' => $stateUuid], $device, $emp);
[$s2] = $kiosk('POST', "/kiosk/machines/{$cobotId}/state", ['state' => 'run'], $device, $emp);
check($s === 200 && $m['data']['replayed'] && $s2 === 200 && (int) $pdo->query("SELECT COUNT(*) FROM n_prod_ws_state WHERE id_workstation = {$cobotId}")->fetchColumn() === 1, 'replay and same state: no new record');
[$s, $m] = $kiosk('POST', "/kiosk/machines/{$cobotId}/state", ['state' => 'stop', 'reason' => 'breakdown', 'note' => 'chwytak'], $device, $emp);
$mine = array_column($m['data']['machines'] ?? [], null, 'id')[$cobotId] ?? null;
check($s === 200 && $mine['state']['state'] === 'stop' && $mine['state']['reason'] === 'breakdown' && $mine['state']['note'] === 'chwytak'
    && (int) $pdo->query("SELECT COUNT(*) FROM n_prod_ws_state WHERE id_workstation = {$cobotId} AND ended_at IS NULL")->fetchColumn() === 1, 'stop: previous state closed, one open state');
[$s, $m] = $kiosk('POST', "/kiosk/machines/{$cobotId}/state", ['state' => 'off'], $device, $emp);
$mine = array_column($m['data']['machines'] ?? [], null, 'id')[$cobotId] ?? null;
check($s === 200 && $mine['state'] === null && (int) $pdo->query("SELECT COUNT(*) FROM n_prod_ws_state WHERE id_workstation = {$cobotId} AND ended_at IS NULL")->fetchColumn() === 0, 'end of work: no open state');
// Wczoraj : praca 08:00–10:00, awaria 10:00–10:30, przerwa 10:30–10:45 (planowana), praca 10:45–11:45 ; 600 rogali na cobocie (15 s/szt.), 30 strat.
$yday = date('Y-m-d', strtotime('-1 day'));
$pdo->exec("INSERT INTO n_prod_ws_state (id_workstation, state, reason, started_at, ended_at) VALUES
    ({$cobotId}, 'run', NULL, '{$yday} 08:00:00', '{$yday} 10:00:00'), ({$cobotId}, 'stop', 'breakdown', '{$yday} 10:00:00', '{$yday} 10:30:00'),
    ({$cobotId}, 'stop', 'break', '{$yday} 10:30:00', '{$yday} 10:45:00'), ({$cobotId}, 'run', NULL, '{$yday} 10:45:00', '{$yday} 11:45:00')");
[, $ci] = $call('GET', "/produits/items/{$croissant}", null, $access);
$croissantRouting = array_map(fn($st) => array_intersect_key($st, array_flip(['id', 'name_pl', 'name_fr', 'workstation_id', 'fixed_time_s', 'variable_time_s', 'capacity_per_pass', 'operators_required',
    'min_level_order', 'delay_after_s', 'delay_workstation_id', 'cleaning_required', 'cleaning_time_s', 'temperature_c'])) + ['alternatives' => array_map(fn($a) => array_intersect_key($a,
    array_flip(['workstation_id', 'fixed_time_s', 'variable_time_s', 'capacity_per_pass', 'priority'])), $st['alternatives'])], $ci['data']['routing'] ?? []);
// Etap 1 rogala przechodzi na cobota (własna kadencja 15 s/szt.) ; bez marszruty — jeden etap ręczny z cobotem.
$manualWs = (int) $pdo->query("SELECT id FROM n_prod_workstation WHERE id_group = 1 AND type = 'manuel' AND active = 1 ORDER BY id LIMIT 1")->fetchColumn();
$oeeRouting = $croissantRouting ?: [['name_pl' => 'Zwijanie', 'workstation_id' => $manualWs, 'fixed_time_s' => 0, 'variable_time_s' => 20, 'capacity_per_pass' => 1, 'operators_required' => 1, 'alternatives' => []]];
$oeeRouting[0]['alternatives'][] = ['workstation_id' => $cobotId, 'fixed_time_s' => 0, 'variable_time_s' => 15, 'capacity_per_pass' => 1];
[$s] = $call('PUT', "/produits/items/{$croissant}/routing", ['steps' => $oeeRouting], $access);
$pdo->exec("INSERT INTO n_prod_output (work_date, id_group, id_item, quantity, lot_code) VALUES ('{$yday}', 1, {$croissant}, 600, 'OEE-TEST-1')");
$oeeOutput = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO n_prod_waste (work_date, id_group, id_item, quantity, reason) VALUES ('{$yday}', 1, {$croissant}, 30, 'quality')");
$oeeWaste = (int) $pdo->lastInsertId();
[$s2, $m] = $kiosk('GET', "/kiosk/machines?date={$yday}", null, $device, $emp);
$mine = array_column($m['data']['machines'] ?? [], null, 'id')[$cobotId] ?? null;
$stops = array_column($mine['stops'] ?? [], null, 'reason');
check($s === 200 && $s2 === 200 && $mine && $mine['run_h'] == 3.0 && $mine['stop_h'] == 0.5 && $mine['planned_stop_h'] == 0.25 && $stops['breakdown']['minutes'] == 30.0 && $stops['break']['planned']
    && $mine['ideal_h'] == 2.5 && $mine['pieces'] == 600.0 && $mine['availability'] == 85.7 && $mine['performance'] == 83.3 && $mine['quality'] == 95.0 && $mine['oee'] == 67.9
    && count($mine['segments']) === 4 && $mine['items'][0]['item_id'] === $croissant, 'TRS of the day: 85.7 % × 83.3 % × 95 % = 67.9 % (cobot cadence from the routing)');
$pdo->exec("DELETE FROM n_prod_waste WHERE id = {$oeeWaste}");
$pdo->exec("DELETE FROM n_prod_output WHERE id = {$oeeOutput}");
$pdo->exec("DELETE FROM n_prod_ws_state WHERE id_workstation = {$cobotId}");
$pdo->exec("DELETE FROM n_prod_workstation WHERE id = {$otherWs}");
[$s] = $call('PUT', "/produits/items/{$croissant}/routing", ['steps' => $croissantRouting], $access);
check($s === 200, 'croissant routing restored');
// --- Receptury na tablecie : drzewo receptury na karton (podreceptury, surowce, etapy) i etapy produkcji karty
$pdo->exec("INSERT INTO product_recipe_connection (parent_recipe_id, child_recipe_id, child_ingredient_id, quantity) VALUES (701, NULL, 900, 750)");
$pdo->exec("INSERT INTO product_recipe_preparation_step (recipe_id, step_number, step_description) VALUES (701, 2, 'Laminować 3 × 4'), (701, 1, 'Wymieszać 4 min')");
$pdo->exec("INSERT INTO product_recipe_prepare_instruction_connection (id_recipe, prepare_step_num, prepare_step_desc, duration) VALUES (700, 1, 'Piec 18 min 180 °C', 60)");
[$s, $rl] = $kiosk('GET', '/kiosk/recipes', null, $device, $emp);
$rItem = array_values(array_filter($rl['data']['items'] ?? [], fn($i) => $i['item_id'] === $croissant))[0] ?? null;
check($s === 200 && $rItem && $rItem['ppc'] === 60, 'recipes: cards of the tablet group with a recipe');
[$s, $r] = $kiosk('GET', "/kiosk/recipes/{$croissant}", null, $device, $emp);
$lines = array_column($r['data']['tree']['lines'] ?? [], null, 'kind');
$dough = $lines['recipe'] ?? null;
$flourLine = $dough['node']['lines'][0] ?? null;
check($s === 200 && $r['data']['basis'] === 'carton' && $r['data']['tree']['recipe_id'] === 700 && $r['data']['tree']['steps'] === ['Piec 18 min 180 °C']
    && $dough && $dough['recipe_id'] === 701 && $dough['quantity'] == 2000.0 && $dough['node']['batches'] == 2.0 && $dough['node']['steps'] === ['Wymieszać 4 min', 'Laminować 3 × 4']
    && $flourLine && $flourLine['material_id'] === 900 && $flourLine['quantity'] == 1500.0 && $lines['material']['material_id'] === 901 && $lines['material']['quantity'] == 300.0,
    'recipe tree per carton: sub-recipe × its yield, materials, preparation steps (legacy instructions as fallback)');
[$s, $b] = $kiosk('GET', '/kiosk/recipes/999999', null, $device, $emp);
check($s === 404, 'unknown card');
// --- Kontrola jakości na tablecie : partia OK albo niezgodność (rejestr niezgodności ERP)
[$s, $q] = $kiosk('GET', '/kiosk/quality', null, $device, $emp);
$qb = array_column($q['data']['batches'] ?? [], null, 'id');
check($s === 200 && isset($qb[$batchId]) && $qb[$batchId]['qc'] === null && !isset($qb[$b2['data']['id']]) && !isset($qb[$foreign]) && $q['data']['catalog'],
    'quality: batches of the day of the tablet group (not cancelled), not checked yet');
[$s, $b] = $kiosk('POST', "/kiosk/quality/batches/{$batchId}", ['result' => 'nc'], $device, $emp);
check($s === 422 && $codes($b) === ['description:REQUIRED'], 'a non-conformity needs a description');
[$s, $q] = $kiosk('POST', "/kiosk/quality/batches/{$batchId}", ['result' => 'ok', 'note' => 'waga OK'], $device, $emp);
$qb = array_column($q['data']['batches'] ?? [], null, 'id');
check($s === 200 && $qb[$batchId]['qc']['status'] === 'ok' && $qb[$batchId]['qc']['note'] === 'waga OK' && $qb[$batchId]['qc']['employee'] !== null, 'batch checked OK (who, when)');
[$s, $q] = $kiosk('POST', "/kiosk/quality/batches/{$batchId}", ['result' => 'nc', 'description' => 'Za jasne, niedopieczone', 'severity' => 'major'], $device, $emp);
$qb = array_column($q['data']['batches'] ?? [], null, 'id');
$nc = $pdo->query("SELECT * FROM n_nc WHERE id = (SELECT id_nc FROM n_prod_output WHERE id = {$batchId})")->fetch();
check($s === 200 && $qb[$batchId]['qc']['status'] === 'nc' && $nc && $nc['source'] === 'production' && $nc['severity'] === 'major' && (int) $nc['id_prod_group'] === 1
    && (int) $nc['id_final_product'] === 501 && $nc['quantity'] == 120 && str_contains($nc['description'], $prefix . '01') && $qb[$batchId]['qc']['nc_number'] === $nc['number']
    && in_array($nc['number'], array_column($q['data']['reports'], 'number'), true), 'non-conformity of a batch: in the ERP register (production, product, quantity, lot, group)');
[$s, $b] = $kiosk('POST', "/kiosk/quality/batches/{$batchId}", ['result' => 'ok'], $device, $emp);
check($s === 409 && $b['description'] === 'QC_ALREADY_NC', 'a batch with a non-conformity is followed in the ERP');
[$s, $b] = $kiosk('POST', "/kiosk/quality/batches/{$foreign}", ['result' => 'ok'], $device, $emp);
check($s === 403, 'batches of another group are not checked');
[$s, $q] = $kiosk('POST', '/kiosk/quality/reports', ['item_id' => $croissant, 'description' => 'Folia rozdarta na rolce', 'severity' => 'minor'], $device, $emp);
check($s === 201 && count($q['data']['reports']) === 2 && (int) $pdo->query("SELECT COUNT(*) FROM n_nc WHERE source = 'production' AND id_prod_group = 1")->fetchColumn() === 2,
    'non-conformity reported from the tablet without a batch');
$pdo->exec("UPDATE n_prod_device SET id_group = NULL WHERE id = {$dev['data']['id']}");
[$s, $b] = $kiosk('GET', '/kiosk/production', null, $device, $emp);
check($s === 409 && $b['description'] === 'DEVICE_WITHOUT_GROUP', 'tablet without group');
$pdo->exec("UPDATE n_prod_device SET id_group = 1 WHERE id = {$dev['data']['id']}");
$pdo->exec("DELETE FROM n_prod_week_slot WHERE id_item = {$croissant}");
// Plan : sztuki do produkcji ÷ szt./karton × receptura na karton = surowce planu (półprodukty już w recepturze wypłaszczonej).
$finalCroissant = (float) $pdo->query("SELECT SUM(qty_final) FROM n_prod_plan_line WHERE id_plan = {$planId} AND id_item = {$croissant}")->fetchColumn();
[$s, $pl] = $call('GET', "/planning/plans/{$planId}", null, $access);
$mat = array_column($pl['data']['materials'] ?? [], null, 'material_id');
check($s === 200 && $finalCroissant > 0 && isset($mat[900], $mat[902]) && abs($mat[900]['quantity'] - $finalCroissant / 60 * 1500) < 0.01 && $mat[902]['packaging'] && !$mat[900]['packaging']
    && abs($mat[900]['value'] - $finalCroissant / 60 * 1500 * 0.004) < 0.01, 'plan materials: pieces ÷ pieces per carton × recipe per carton, with value');

[$s, $b] = $call('PATCH', "/kiosk/clocks/{$out['data']['clock']['id']}", ['clock_in' => date('Y-m-d H:i', strtotime('-2 hours'))], $access);
check($s === 422 && $codes($b) === ['note:REQUIRED'], 'a correction needs a reason');
[$s, $b] = $call('PATCH', "/kiosk/clocks/{$out['data']['clock']['id']}", ['clock_in' => date('Y-m-d H:i:s', strtotime($out['data']['clock']['clock_out']) - 7200), 'note' => 'zapomniał odbić'], $access);
check($s === 200 && $b['data']['corrected_by'] === 1, 'clock corrected by the manager');
$prevMonth = date('Y-m', strtotime('first day of last month'));
[$s, $b] = $call('POST', '/kiosk/clocks', ['employee_id' => $jan, 'clock_in' => $prevMonth . '-10 21:00', 'clock_out' => $prevMonth . '-11 07:00', 'note' => 'zmiana nocna'], $access);
check($s === 201, 'manual entry added');
[$s, $ts] = $call('GET', "/kiosk/employees/{$jan}/timesheet?month={$prevMonth}", null, $access);
check($s === 200 && $ts['data']['totals']['hours'] == 10.0 && $ts['data']['totals']['night_hours'] == 8.0 && $ts['data']['days'][0]['source'] === 'manual', 'timesheet: 10 h of which 8 h at night (21:00–05:00)');
[$s, $ts] = $call('GET', "/kiosk/employees/{$jan}/timesheet?month={$month}", null, $access);
check($s === 200 && $ts['data']['totals']['hours'] == 2.0 && $ts['data']['totals']['signed'] === 1 && $ts['data']['days'][0]['corrected'] && $ts['data']['month_signature'] !== null
    && $ts['data']['totals']['signed_in'] === 1 && $ts['data']['days'][0]['signature_in_id'] !== null, 'timesheet of the month: corrected 2 h, day signed at entry and exit, signed month');
$tsAnswers = $ts['data']['days'][0]['answers'];
check($tsAnswers['in']['total'] === count($qIn) && $tsAnswers['in']['yes'] === count($qIn) - 1 && $tsAnswers['in']['no'] === ['Pytanie testowe'] && $tsAnswers['out']['yes'] === $tsAnswers['out']['total'],
    'timesheet: confirmations of clock in / out (unconfirmed optional question named)');
[$s, $list] = $call('GET', "/kiosk/employees?month={$month}&group_id=1", null, $access);
$row = array_values(array_filter($list['data'], fn($r) => $r['employee_id'] === $jan))[0] ?? null;
check($s === 200 && $row && $row['hours'] == 2.0 && $row['month_signed'], 'monthly summary per person');
[$s, $b] = $call('GET', "/kiosk/employees/{$jan}/timesheet?month=2026-13", null, $access);
check($s === 422, 'month checked');

// Téléphone : QR changeant de la tablette, enregistrement nom + PIN, entrée / sortie en un geste
$phone = function (string $method, string $path, ?array $body, string $qr, ?string $phoneToken = null) use ($kernel): array {
    $server = ['HTTP_ACCEPT_LANGUAGE' => 'pl', 'CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '10.0.0.9', 'HTTP_X_QR_TOKEN' => $qr, 'HTTP_USER_AGENT' => 'Mozilla/5.0 (Linux; Android 14; Pixel 8)'];
    if ($phoneToken !== null) $server['HTTP_X_PHONE_TOKEN'] = $phoneToken;
    $request = Request::create('/api/v1/production' . $path, $method, [], [], [], $server, $body === null ? null : json_encode($body));
    $response = $kernel->handle($request, parse_url('/api/v1/production' . $path, PHP_URL_PATH));
    return [$response->getStatusCode(), json_decode((string) $response->getContent(), true)];
};
[$s, $b] = $kiosk('GET', '/kiosk/qr?base=' . rawurlencode('javascript:alert(1)'), null, $device);
check($s === 422 && $codes($b) === ['base:INVALID_URL'], 'QR address must be http(s)');
[$s, $q] = $kiosk('GET', '/kiosk/qr?base=' . rawurlencode('https://erp.example/production/'), null, $device);
$qr = substr($q['data']['url'], strpos($q['data']['url'], '#t=') + 3);
check($s === 200 && str_starts_with($q['data']['url'], 'https://erp.example/production/kiosk/scan#t=') && $q['data']['expires_in'] === 90 && $q['data']['refresh_s'] === 20
    && $q['data']['size'] >= 21 && count($q['data']['rows']) === $q['data']['size'] && strlen($q['data']['rows'][0]) === $q['data']['size'], 'tablet shows a QR of the scan page (matrix) with a short token');
check(strlen($qr) === 11 && $qr[0] === 'Q', 'QR address carries an 11-character code, not the signed token [355]');
[$s, $b] = $phone('GET', '/kiosk/phone/people', null, 'nonsense');
check($s === 401 && $b['description'] === 'QR_INVALID', 'invalid QR refused');
$expired = (new Jwt(str_repeat('s', 48)))->encode(['aud' => KioskAuthService::QR_AUDIENCE, 'dev' => $dev['data']['id'], 'iat' => time() - 200, 'nbf' => time() - 200, 'exp' => time() - 100]);
[$s, $b] = $phone('GET', '/kiosk/phone/people', null, $expired);
check($s === 401 && $b['description'] === 'QR_EXPIRED', 'a photo of an old QR does not work');
[$s, $b] = $phone('GET', '/kiosk/phone/people', null, $emp);
check($s === 401 && $b['description'] === 'QR_INVALID', 'a person token is not a QR');
[$s, $pp] = $phone('GET', '/kiosk/phone/people', null, $qr);
check($s === 200 && in_array($jan, array_column($pp['data'], 'id'), true) && !array_key_exists('clocked_in', $pp['data'][0]), 'first scan: people of the tablet group, presence not shown');
[$s, $b] = $phone('GET', '/kiosk/phone/me', null, $qr);
check($s === 401 && $b['description'] === 'PHONE_UNAUTHENTICATED', 'clocking needs a registered phone');
[$s, $b] = $phone('POST', '/kiosk/phone/enroll', ['employee_id' => $jan, 'pin' => '9999'], $qr);
check($s === 401 && $b['description'] === 'PIN_INVALID', 'phone registration checks the PIN');
[$s, $en] = $phone('POST', '/kiosk/phone/enroll', ['employee_id' => $jan, 'pin' => '2468'], $qr);
$phoneToken = $en['data']['phone_token'] ?? '';
check($s === 201 && strlen($phoneToken) === 64 && $en['data']['employee']['id'] === $jan && $en['data']['expires_in_days'] === 180, 'phone registered with name + PIN');
$storedPhone = $pdo->query("SELECT token_hash, label FROM n_prod_phone WHERE id_employee = {$jan}")->fetch();
check($storedPhone['token_hash'] === hash('sha256', $phoneToken) && str_contains($storedPhone['label'], 'Android'), 'phone token stored only as a hash, with the device description');
[$s, $pm] = $phone('GET', '/kiosk/phone/me', null, $qr, $phoneToken);
check($s === 200 && !$pm['data']['clocked_in'] && $pm['data']['employee']['id'] === $jan && !isset($pm['data']['operations']), 'phone: my clock state only');
[$s, $b] = $phone('GET', '/kiosk/phone/me', null, '', $phoneToken);
check($s === 401 && $b['description'] === 'QR_INVALID', 'no clocking from home: a fresh QR of the tablet is needed');
check(count($pm['data']['questions']['in']) === count($qIn), 'phone: same questions as the tablet');
[$s, $b] = $phone('POST', '/kiosk/phone/clock', ['client_uuid' => '8e9f0c2e-1a2b-4c3d-8e9f-0a1b2c3d4e5f'], $qr, $phoneToken);
check($s === 422 && $b['description'] === 'CLOCK_QUESTIONS_REQUIRED', 'phone: questions to confirm before OK');
check($pm['data']['signature'] === ['in' => true, 'out' => true], 'phone: signature required at clock in and out');
[$s, $b] = $phone('POST', '/kiosk/phone/clock', ['client_uuid' => '8e9f0c2e-1a2b-4c3d-8e9f-0a1b2c3d4e5f', 'answers' => $yes($pm['data']['questions']['in'])], $qr, $phoneToken);
check($s === 422 && $codes($b) === ['signature:SIGNATURE_REQUIRED'], 'phone: no clock in without the finger signature');
[$s, $pin] = $phone('POST', '/kiosk/phone/clock', ['client_uuid' => '8e9f0c2e-1a2b-4c3d-8e9f-0a1b2c3d4e5f', 'answers' => $yes($pm['data']['questions']['in']), 'signature' => $signature], $qr, $phoneToken);
check($s === 200 && $pin['data']['clock']['clock_out'] === null && $pin['data']['signed']
    && (int) $pdo->query("SELECT id_device FROM n_prod_clock WHERE id = {$pin['data']['clock']['id']}")->fetchColumn() === $dev['data']['id'], 'one tap on the phone: clock in, recorded at the tablet of the QR');
// Écran ouvert à temps, puis questions, photo et signature : le QR expiré depuis peu passe pour ce pointage, et seulement là.
$jwt = new Jwt(str_repeat('s', 48));
$oldQr = fn(int $iat, int $exp) => $jwt->encode(['aud' => KioskAuthService::QR_AUDIENCE, 'dev' => $dev['data']['id'], 'iat' => time() - $iat, 'nbf' => time() - $iat, 'exp' => time() - $exp]);
$used = fn(int $ago) => $pdo->exec("UPDATE n_prod_phone SET last_used_at = '" . date('Y-m-d H:i:s', time() - $ago) . "' WHERE id_employee = {$jan}");
$used(170);
[$s, $b] = $phone('POST', '/kiosk/phone/clock', [], $oldQr(200, 100), $phoneToken);
check($s === 422, 'phone: a QR that expired while the person was finishing still reaches the clock');
[$s, $b] = $phone('GET', '/kiosk/phone/me', null, $oldQr(200, 100), $phoneToken);
check($s === 401 && $b['description'] === 'QR_EXPIRED', 'phone: the expired QR opens nothing else');
$used(50);
[$s, $b] = $phone('POST', '/kiosk/phone/clock', [], $oldQr(200, 100), $phoneToken);
check($s === 401 && $b['description'] === 'QR_EXPIRED', 'phone: expired QR never opened in time is refused');
$used(480);
[$s, $b] = $phone('POST', '/kiosk/phone/clock', [], $oldQr(500, 400), $phoneToken);
check($s === 401 && $b['description'] === 'QR_EXPIRED', 'phone: no more than five minutes to finish');
[$s, $pout] = $phone('POST', '/kiosk/phone/clock', ['answers' => $yes($pm['data']['questions']['out']), 'signature' => $signature], $qr, $phoneToken);
check($s === 200 && $pout['data']['clock']['clock_out'] !== null && $pout['data']['signed'], 'second tap: clock out signed on the phone');
check((int) $pdo->query("SELECT COUNT(*) FROM n_prod_signature WHERE ref IN ('{$pin['data']['clock']['id']}', '{$pout['data']['clock']['id']}') AND purpose IN ('clock_in', 'clock_out')")->fetchColumn() === 2, 'phone signatures kept with the clocks');
[$s] = $phone('POST', '/kiosk/phone/signatures', ['purpose' => 'clock_in', 'ref' => (string) $pout['data']['clock']['id'], 'image' => 'data:image/png;base64,' . base64_encode($png)], $qr, $phoneToken);
check($s === 201, 'separate finger signature on the phone still possible (clock_in purpose)');
[$s, $list] = $call('GET', "/kiosk/employees?month={$month}&group_id=1", null, $access);
check((array_values(array_filter($list['data'], fn($r) => $r['employee_id'] === $jan))[0]['phones'] ?? null) === 1, 'manager sees the registered phone');
[$s, $r] = $call('DELETE', "/kiosk/employees/{$jan}/phones", null, $dir);
check($s === 403, 'direction cannot revoke phones');
[$s, $r] = $call('DELETE', "/kiosk/employees/{$jan}/phones", null, $access);
check($s === 200 && $r['data']['revoked'] === 1, 'manager revokes the phone');
[$s, $b] = $phone('POST', '/kiosk/phone/clock', [], $qr, $phoneToken);
check($s === 401 && $b['description'] === 'PHONE_REVOKED', 'revoked phone cannot clock');
[$s, $r] = $call('DELETE', "/kiosk/clock-questions/{$optId}", null, $access);
check($s === 200 && $r['data']['deleted'] && (int) $pdo->query("SELECT COUNT(*) FROM n_clock_answer WHERE id_question = {$optId}")->fetchColumn() >= 2, 'question deleted, given answers kept');
[$s, $b] = $call('DELETE', "/kiosk/clock-questions/{$optId}", null, $access);
check($s === 404, 'deleted question is gone');

[$s, $k] = $call('GET', '/execution/kpis?from=' . date('Y-m-d') . '&to=' . date('Y-m-d', strtotime('+6 days')), null, $dir);
check($s === 200 && $k['data']['totals']['operations_done'] >= 1 && $k['data']['totals']['qty_scrap'] == 2.0 && abs($k['data']['totals']['scrap_pct'] - 2 / 92 * 100) < 0.1, 'KPIs: done operations, scrap rate');
check(isset($k['data']['groups'][0]['efficiency_pct']) && array_key_exists('otd_pct', $k['data']['totals']), 'KPIs by group, on-time delivery');
[$s, $c] = $call('GET', '/execution/cockpit', null, $dir);
check($s === 200 && isset($c['data']['operations']['late']) && array_key_exists('punctuality_pct', $c['data']['week']) && $c['data']['people_present'] === 0, 'cockpit of the day');
[$s] = $call('GET', '/execution/cockpit', null, $lead);
check($s === 200, 'team lead reads the cockpit');

[$s, $b] = $call('PATCH', "/kiosk/devices/{$dev['data']['id']}", ['active' => false], $access);
[$s, $b] = $kiosk('GET', '/kiosk/people', null, $device);
check($s === 403 && $b['description'] === 'DEVICE_DISABLED', 'blocked tablet refused');
[$s, $re] = $call('PATCH', "/kiosk/devices/{$dev['data']['id']}", ['active' => true, 'new_pairing_code' => true], $access);
[$s, $b] = $kiosk('GET', '/kiosk/people', null, $device);
check($s === 401 && isset($re['data']['pairing_code']), 'new pairing code revokes the old tablet token');
[$s, $devices] = $call('GET', '/kiosk/devices', null, $access);
check($devices['data'][0]['pairing_pending'] && !$devices['data'][0]['paired'], 'device list shows pending pairing');

// --- Gantt tygodnia : produkty na dni (przeciągnij i upuść), « Rozdziel na dni », godziny i wykonanie
// Wszystkie dni tygodnia produkcyjne : test nie zależy od dnia, w którym działa.
[$s] = $call('PATCH', '/referentiels/params/week.production_days', ['value' => '1,2,3,4,5,6,7'], $access);
check($s === 200, 'production days are a parameter');
$today = date('Y-m-d');
// Tydzień produkcji od week.start_day (w pracowni środa) : $monday = pierwszy dzień tygodnia, $sunday = ostatni.
$weekStartDay = (int) ($pdo->query("SELECT value FROM n_prod_param WHERE code = 'week.start_day'")->fetchColumn() ?: 1);
$monday = App\Services\Workshop\Planning\WeekStart::of($today, $weekStartDay);
[$s, $w] = $call('GET', "/planning/week?date={$today}", null, $dir);
$wp = array_column($w['data']['products'] ?? [], null, 'item_id');
check($s === 200 && $w['data']['week_start'] === $monday && count($w['data']['days']) === 7 && $w['data']['source']['type'] === 'plan'
    && in_array($planId, array_column($w['data']['source']['plans'], 'id'), true), 'week: quantities of the validated plan, every day of the week');
check(isset($wp[$itemId]) && $wp[$itemId]['hours'] > 0 && $wp[$itemId]['unassigned_qty'] == $wp[$itemId]['quantity'] && $wp[$itemId]['slots'] === []
    && in_array('UNASSIGNED', array_column($w['data']['warnings'], 'code'), true), 'week: products wait in « to assign » with their standard hours');
$g1 = array_column($w['data']['groups'], null, 'id')[1] ?? null;
$sundayRow = $g1 ? array_values(array_filter($g1['days'], fn($d) => (int) date('N', strtotime($d['date'])) === 7))[0] ?? null : null;
check($g1 !== null && $g1['days'][0]['available_h'] == 16 && $sundayRow && $sundayRow['available_h'] == 0 && $g1['available_h'] == 16 * 6 && $w['data']['totals']['done_h'] > 0,
    'week: hours available = 2 people × 8 h on the days of the shift (no Sunday shift); done hours from finished operations');
check($w['data']['fte_hours'] == 40, 'week: full-time hours (FTE = group hours ÷ 40 h, parameter week.fte_hours)');
[$s, $sh] = $call('GET', "/planning/sheet?date={$today}", null, $dir);
$sr = array_column($sh['data']['rows'] ?? [], null, 'item_id');
check($s === 200 && isset($sr[$itemId]) && $sr[$itemId]['mode'] === 'MTS' && $sr[$itemId]['batch'] == 160 && $sr[$itemId]['stock_max'] !== null
    && $sr[$itemId]['batches'] === (int) ceil($sr[$itemId]['to_produce'] / 160 - 1e-9) && $sr[$itemId]['to_produce'] == $wp[$itemId]['quantity']
    && $sh['data']['fte_hours'] == 40 && $sh['data']['groups'] && $sh['data']['can_edit'] === false,
    'sheet: one line per product (same quantity as the week board, batches = to produce ÷ pieces per batch, rounded up)');
[$s, $b] = $call('GET', '/planning/week?date=jutro', null, $dir);
check($s === 422 && $codes($b) === ['date:INVALID_DATE'], 'week: date checked');
[$s, $b] = $call('POST', '/planning/week/distribute', ['date' => $today], $dir);
check($s === 403, 'direction does not plan the days');
[$s, $b] = $call('POST', '/planning/week/move', ['date' => $today, 'item_id' => $itemId, 'to' => date('Y-m-d', strtotime($monday . ' +8 days'))], $lead);
check($s === 422 && $codes($b) === ['to:DAY_NOT_IN_WEEK'], 'a product moves only to a day of the week');
if ($today !== $monday) {
    [$s, $b] = $call('POST', '/planning/week/move', ['date' => $today, 'item_id' => $itemId, 'to' => $monday], $lead);
    check($s === 422 && $codes($b) === ['to:DAY_IN_PAST'], 'no production planned on a past day');
}
[$s, $b] = $call('POST', '/planning/week/move', ['date' => $today, 'item_id' => 999, 'to' => $today], $lead);
check($s === 422 && $codes($b) === ['item_id:NOT_IN_WEEK'], 'only products of the week');
[$s, $d] = $call('POST', '/planning/week/distribute', ['date' => $today], $access);
$dp = array_column($d['data']['products'], null, 'item_id');
check($s === 200 && $d['data']['totals']['unassigned'] === 0 && $dp[$itemId]['slots'][0]['day'] >= $today && $dp[$itemId]['unassigned_qty'] == 0
    && !in_array('UNASSIGNED', array_column($d['data']['warnings'], 'code'), true), 'distribute by day: every product on a day from today');
$slotDay = $dp[$itemId]['slots'][0]['day'];
$qty = $dp[$itemId]['slots'][0]['quantity'];
[$s, $b] = $call('POST', '/planning/week/move', ['date' => $today, 'item_id' => $itemId, 'to' => $slotDay], $lead);
check($s === 422 && $codes($b) === ['from:NOTHING_TO_MOVE'], 'nothing left in « to assign »');
[$s, $b] = $call('POST', '/planning/week/move', ['date' => $today, 'item_id' => $itemId, 'from' => $slotDay, 'to' => null, 'quantity' => $qty + 1], $lead);
check($s === 422 && $codes($b) === ['quantity:OUT_OF_RANGE'], 'cannot move more than the block');
[$s, $b] = $call('POST', '/planning/week/move', ['date' => $today, 'item_id' => $itemId, 'from' => $slotDay, 'to' => null, 'quantity' => 16], $lead);
$bp = array_column($b['data']['products'], null, 'item_id')[$itemId];
check($s === 200 && $bp['unassigned_qty'] == 16 && $bp['slots'][0]['quantity'] == $qty - 16, 'team lead puts part of a block back to « to assign »');
$sunday = date('Y-m-d', strtotime($monday . ' +6 days'));
if ($slotDay < $sunday) {
    $other = date('Y-m-d', strtotime($slotDay . ' +1 day'));
    [$s, $b] = $call('POST', '/planning/week/move', ['date' => $today, 'item_id' => $itemId, 'from' => $slotDay, 'to' => $other], $lead);
    $bp = array_column($b['data']['products'], null, 'item_id')[$itemId];
    check($s === 200 && count($bp['slots']) === 1 && $bp['slots'][0]['day'] === $other && $bp['slots'][0]['quantity'] == $qty - 16, 'drag and drop: the block moves to another day');
    check((int) $pdo->query("SELECT COUNT(*) FROM n_prod_audit_log WHERE entity = 'week_slot' AND action = 'move'")->fetchColumn() === 2, 'day moves are audited');
    // Uszeregowanie : zlecenie MTS kończy się najpóźniej w dniu z Gantta tygodnia.
    $mtsOrder = (int) $pdo->query("SELECT id FROM n_prod_order WHERE id_plan = {$planId} AND origin = 'MTS'")->fetchColumn();
    [$s, $b] = $call('POST', "/planning/plans/{$planId}/schedule", null, $access);
    $due = $pdo->query("SELECT due_at FROM n_prod_order WHERE id = {$mtsOrder}")->fetchColumn();
    $lastEnd = $pdo->query("SELECT MAX(planned_end) FROM n_prod_operation WHERE id_order = {$mtsOrder} AND status = 'planned'")->fetchColumn();
    check($s === 200 && $due === $other . ' 23:59:00' && ($lastEnd === null || $lastEnd <= $due), 'scheduling: the MTS order is due on its day of the week Gantt');
}
[$s, $r] = $call('POST', '/planning/week/distribute', ['date' => $today, 'reset' => true], $access);
$rp = array_column($r['data']['products'], null, 'item_id');
check($s === 200 && $rp[$itemId]['unassigned_qty'] == 0 && $rp[$itemId]['slots'][0]['day'] === $slotDay, 'distribute again from scratch');
// Najpierw wysyłka (zamówienia, przed wyjazdem), magazyn tylko w dni magazynowe : tu tylko ostatni dzień tygodnia.
// Dzień magazynowy = ostatni dzień tygodnia produkcji (nigdy przed dzisiaj, niezależnie od dnia testu).
$weekSunday = date('Y-m-d', strtotime($monday . ' +6 days'));
$call('PATCH', '/referentiels/params/week.stock_days', ['value' => (string) date('N', strtotime($weekSunday))], $access);
[$s, $r] = $call('POST', '/planning/week/distribute', ['date' => $today, 'reset' => true], $access);
$stockP = array_values(array_filter($r['data']['products'] ?? [], fn($p) => $p['stock'] > 0 && $p['direct'] == 0));
$directP = array_values(array_filter($r['data']['products'] ?? [], fn($p) => $p['direct'] > 0));
$stockDay = array_values(array_filter($r['data']['days'], fn($d) => $d['stock_day']));
check($s === 200 && count($stockDay) === 1 && $stockDay[0]['date'] === $weekSunday && $stockP && $directP
    && array_sum(array_map(fn($p) => count(array_filter($p['slots'], fn($sl) => $sl['day'] !== $weekSunday)), $stockP)) === 0
    && array_sum(array_map(fn($p) => $p['stock_qty'] ?? array_sum(array_column($p['slots'], 'stock_qty')), $stockP)) == array_sum(array_column($stockP, 'stock')),
    'stock products only on stock days');
check(array_sum(array_map(fn($p) => count(array_filter($p['slots'], fn($sl) => $sl['direct_qty'] > 0 && $sl['day'] > $p['latest_day'])), $directP)) === 0
    && $r['data']['totals']['direct_h'] > 0 && abs($r['data']['totals']['direct_h'] + $r['data']['totals']['stock_h'] - $r['data']['totals']['hours']) < 0.05,
    'shipping first: orders never after the truck day; hours split shipping / stock');
$rp = array_column($r['data']['products'], null, 'item_id');
check($rp[$itemId]['batch'] == 160 && $rp[$itemId]['batches'] == $rp[$itemId]['quantity'] / 160 && $rp[$semiId]['batch'] == 5
    && array_sum(array_column($rp[$semiId]['slots'], 'quantity')) == $rp[$semiId]['quantity'] && fmod($rp[$semiId]['quantity'], 5.0) == 0.0,
    'week: production batch of the product card, quantities in whole batches');
$call('PATCH', '/referentiels/params/week.stock_days', ['value' => '3,4,5'], $access);

// --- 📌 Stałe partie co tydzień : blok w dniu przypięty → ten dzień tygodnia w każdym kolejnym tygodniu
[$s, $w] = $call('GET', "/planning/week?date={$today}", null, $access);
$wp = array_column($w['data']['products'], null, 'item_id')[$itemId];
$pinDay = $wp['slots'][0]['day'];
$pinQty = $wp['slots'][0]['quantity'];
$emptyDay = array_values(array_filter(array_column($w['data']['days'], 'date'), fn($d) => !in_array($d, array_column($wp['slots'], 'day'), true)))[0];
[$s, $b] = $call('POST', '/planning/week/pin', ['date' => $today, 'item_id' => $itemId, 'day' => $pinDay, 'pinned' => true], $dir);
check($s === 403, 'direction does not pin batches');
[$s, $b] = $call('POST', '/planning/week/pin', ['date' => $today, 'item_id' => $itemId, 'day' => $emptyDay, 'pinned' => true], $access);
check($s === 422 && $codes($b) === ['day:NOTHING_ON_DAY'], 'only a block placed on a day can be pinned');
[$s, $b] = $call('POST', '/planning/week/pin', ['date' => $today, 'item_id' => $itemId, 'day' => $pinDay, 'pinned' => false], $access);
check($s === 422 && $codes($b) === ['day:NOT_PINNED'], 'nothing to unpin');
[$s, $b] = $call('POST', '/planning/week/time', ['date' => $today, 'item_id' => $itemId, 'day' => $pinDay, 'time' => '25:00'], $access);
check($s === 422 && $codes($b) === ['time:INVALID_TIME'], 'start time checked');
[$s, $b] = $call('POST', '/planning/week/time', ['date' => $today, 'item_id' => $itemId, 'day' => $pinDay, 'time' => '05:30'], $access);
$bp = array_column($b['data']['products'] ?? [], null, 'item_id')[$itemId] ?? null;
check($s === 200 && $bp && array_column($bp['slots'], 'time', 'day')[$pinDay] === '05:30', 'typical week: start time of the block on its day');
[$s, $b] = $call('POST', '/planning/week/pin', ['date' => $today, 'item_id' => $itemId, 'day' => $pinDay, 'pinned' => true], $access);
$bp = array_column($b['data']['products'] ?? [], null, 'item_id')[$itemId] ?? null;
check($s === 200 && $bp && count($bp['pins']) === 1 && $bp['pins'][0]['weekday'] === (int) date('N', strtotime($pinDay)) && $bp['pins'][0]['quantity'] == $pinQty
    && $bp['fixed_qty'] == $pinQty && $bp['pins'][0]['filled'] == $pinQty && array_column($b['data']['pins'], 'item_id') === [$itemId] && $bp['pins'][0]['time'] === '05:30',
    'pin: the block becomes a fixed batch, every week on this weekday at its start time');
// Tydzień później : partie tygodnia (na żywo) wchodzą najpierw na przypięty dzień, do miejsca (ilość przypięta w pełnych
// partiach) ; nadmiar czeka w « Do zrobienia » ; przypięcie nie dokłada produkcji.
$nextDay = date('Y-m-d', strtotime($pinDay . ' +7 days'));
$room = ceil($pinQty / 160) * 160;
$onDay = fn($p, $day) => $p ? array_sum(array_map(fn($x) => $x['day'] === $day ? $x['quantity'] : 0, $p['slots'])) : 0;
$need = function (string $day) use ($call, $access, $itemId) {
    [, $w] = $call('GET', "/planning/week?date={$day}", null, $access);
    [, $dm] = $call('GET', '/planning/demand?from=' . $w['data']['week_start'] . '&to=' . $w['data']['week_end'], null, $access);
    $lines = array_filter($dm['data']['lines'] ?? [], fn($l) => $l['item_id'] === $itemId);
    return [array_sum(array_column($lines, 'qty_proposed')), array_sum(array_column($lines, 'qty_fixed'))];
};
// Potrzeba na następny tydzień : wysoki stan min./maks. (uzupełnienie kilku partii).
$pdo->exec("UPDATE n_prod_product_settings SET stock_min = 5000, stock_max = 5000 WHERE id_item = {$itemId}");
[$qNext, $fixedNext] = $need($nextDay);
[$s, $n] = $call('GET', "/planning/week?date={$nextDay}", null, $access);
$np = array_column($n['data']['products'] ?? [], null, 'item_id')[$itemId] ?? null;
$noShift = in_array('FIXED_NO_SHIFT', array_column($n['data']['warnings'] ?? [], 'code'), true);
$expect = $noShift ? 0.0 : min($room, $qNext);
check($s === 200 && $n['data']['source']['type'] === 'demand' && $fixedNext == 0 && $qNext > $room && $np && $np['quantity'] == $qNext,
    'a pin adds no production: the week quantity is the live need (orders + refill, whole batches)');
check($onDay($np, $nextDay) == $expect && abs($np['unassigned_qty'] - ($qNext - $expect)) < 0.001 && $np['pins'][0]['filled'] == $expect && $np['fixed_qty'] == $expect,
    'next week: the batches of the week go first on the pinned day (up to its room), the rest waits in « to do »');
check($onDay($np, $nextDay) == 0 || array_column($np['slots'], 'time', 'day')[$nextDay] === '05:30', 'next week: the pinned day keeps its start time');
[$s, $b] = $call('POST', '/planning/week/time', ['date' => $today, 'item_id' => $itemId, 'day' => $pinDay, 'time' => '06:00'], $access);
check($s === 200 && array_column($b['data']['products'], null, 'item_id')[$itemId]['pins'][0]['time'] === '06:00', 'changing the time of a pinned block changes the fixed batch time');
[$s, $n1] = $call('GET', "/planning/week?date={$nextDay}", null, $access);
$np1 = array_column($n1['data']['products'] ?? [], null, 'item_id')[$itemId] ?? null;
check($onDay($np1, $nextDay) == 0 || array_column($np1['slots'], 'time', 'day')[$nextDay] === '06:00', '… also in the later week where the batch is already placed');
if (!$noShift) {
    $weekday = (int) date('N', strtotime($pinDay));
    // Więcej miejsca niż partii : dzień dostaje wszystkie partie tygodnia, nic nie czeka, miejsce zostaje częściowo wolne.
    $pdo->exec("UPDATE n_prod_fixed_batch SET quantity = " . ($qNext + 3 * 160) . " WHERE id_item = {$itemId} AND weekday = {$weekday}");
    [, $n2] = $call('GET', "/planning/week?date={$nextDay}", null, $access);
    $np2 = array_column($n2['data']['products'], null, 'item_id')[$itemId];
    check($onDay($np2, $nextDay) == $qNext && $np2['unassigned_qty'] == 0 && $np2['pins'][0]['filled'] == $qNext && $np2['pins'][0]['room'] == $qNext + 3 * 160,
        'not enough batches for the pinned room: the day gets what the week needs, the rest of the room stays free');
    // Na żywo : potrzeba spada do zera (stan maks. = 0) → przypięty dzień pustoszeje ; wraca, gdy potrzeba wraca.
    $pdo->exec("UPDATE n_prod_product_settings SET stock_min = NULL, stock_max = 0 WHERE id_item = {$itemId}");
    [, $n3] = $call('GET', "/planning/week?date={$nextDay}", null, $access);
    $np3 = array_column($n3['data']['products'], null, 'item_id')[$itemId] ?? null;
    $emptied = (float) $pdo->query("SELECT COALESCE(SUM(quantity), 0) FROM n_prod_week_slot WHERE week_start = '{$n3['data']['week_start']}' AND id_item = {$itemId} AND work_date = '{$nextDay}'")->fetchColumn();
    $pdo->exec("UPDATE n_prod_product_settings SET stock_min = 5000, stock_max = 5000 WHERE id_item = {$itemId}");
    [, $n4] = $call('GET', "/planning/week?date={$nextDay}", null, $access);
    $np4 = array_column($n4['data']['products'], null, 'item_id')[$itemId];
    check($np3 === null && $emptied == 0 && $onDay($np4, $nextDay) == $qNext, 'live: no need → the pinned day is empty; the need comes back → the batches go back on the pinned day');
    $pdo->exec("UPDATE n_prod_fixed_batch SET quantity = {$pinQty} WHERE id_item = {$itemId} AND weekday = {$weekday}");
    [, $n5] = $call('GET', "/planning/week?date={$nextDay}", null, $access);
    $np5 = array_column($n5['data']['products'], null, 'item_id')[$itemId];
    check($onDay($np5, $nextDay) == $expect && abs($np5['unassigned_qty'] - ($qNext - $expect)) < 0.001, 'smaller pin again: the surplus is back in « to do »');
    // Partia zdjęta ręcznie z przypiętego dnia : w tym tygodniu dzień nie bierze już partii sam ; « Ułóż tydzień » znów go wypełnia.
    $call('POST', '/planning/week/move', ['date' => $nextDay, 'item_id' => $itemId, 'from' => $nextDay, 'to' => null], $access);
    [, $n6] = $call('GET', "/planning/week?date={$nextDay}", null, $access);
    $np6 = array_column($n6['data']['products'], null, 'item_id')[$itemId];
    check($onDay($np6, $nextDay) == 0 && $np6['unassigned_qty'] == $qNext && $np6['pins'][0]['released'], 'a pinned batch taken off its day by hand does not come back by itself that week');
    [$s, $n7] = $call('POST', '/planning/week/distribute', ['date' => $nextDay], $access);
    $np7 = array_column($n7['data']['products'], null, 'item_id')[$itemId];
    check($s === 200 && $onDay($np7, $nextDay) >= $expect && !$np7['pins'][0]['released'] && $np7['pins'][0]['filled'] == $expect, '« arrange the week » fills the pinned day first again');
}
[$s, $dm] = $call('GET', '/planning/demand?from=' . $n['data']['week_start'] . '&to=' . $n['data']['week_end'], null, $access);
check(array_sum(array_column(array_filter($dm['data']['lines'] ?? [], fn($l) => $l['item_id'] === $itemId), 'qty_proposed')) == $qNext,
    'proposal: unchanged by the pin (no minimum from fixed batches)');
[, $before] = $call('GET', "/planning/week?date={$nextDay}", null, $access);
$bpNext = array_column($before['data']['products'] ?? [], null, 'item_id')[$itemId] ?? null;
$placedNext = (float) $pdo->query("SELECT COALESCE(SUM(placed), 0) FROM n_prod_fixed_batch_week WHERE week_start > '{$monday}' AND id_item = {$itemId}")->fetchColumn();
[$s, $b] = $call('POST', '/planning/week/pin', ['date' => $today, 'item_id' => $itemId, 'day' => $pinDay, 'pinned' => false], $access);
$bp = array_column($b['data']['products'] ?? [], null, 'item_id')[$itemId] ?? null;
check($s === 200 && $bp && $bp['pins'] === [] && $b['data']['pins'] === [] && $onDay($bp, $pinDay) == $pinQty, 'unpin: this week stays as it is');
[$s, $n3] = $call('GET', "/planning/week?date={$nextDay}", null, $access);
$np3 = array_column($n3['data']['products'] ?? [], null, 'item_id')[$itemId] ?? null;
check($s === 200 && abs($onDay($np3, $nextDay) - ($onDay($bpNext, $nextDay) - $placedNext)) < 0.001
    && (int) $pdo->query("SELECT COUNT(*) FROM n_prod_fixed_batch_week WHERE week_start > '{$monday}'")->fetchColumn() === 0,
    'unpin: what the pin put in the later week is undone (what was placed by hand stays)');
check((int) $pdo->query("SELECT COUNT(*) FROM n_prod_audit_log WHERE entity = 'fixed_batch'")->fetchColumn() === 2, 'pin and unpin are audited');
$pdo->exec("UPDATE n_prod_product_settings SET stock_min = 60, stock_max = 300 WHERE id_item = {$itemId}");
// « Wyczyść tydzień » : wszystko z dni od dzisiaj wraca do « Do zrobienia »
[$s, $b] = $call('POST', '/planning/week/clear', ['date' => $today], $dir);
check($s === 403, 'direction does not clear the week');
[$s, $b] = $call('POST', '/planning/week/clear', ['date' => $today], $access);
$left = array_sum(array_map(fn($p) => count(array_filter($p['slots'], fn($x) => $x['day'] >= $today)), $b['data']['products'] ?? []));
check($s === 200 && $left === 0 && $b['data']['totals']['unassigned'] > 0, 'clear the week: every product from today is back in « to do »');
// Przypięty blok zdjęty z dnia, potem odpięty : partia tego dnia nie liczy się już w tygodniu (bez podwójnej ilości)
$call('POST', '/planning/week/move', ['date' => $today, 'item_id' => $itemId, 'to' => $today], $access);
[$s, $b] = $call('POST', '/planning/week/pin', ['date' => $today, 'item_id' => $itemId, 'day' => $today, 'pinned' => true], $access);
$call('POST', '/planning/week/move', ['date' => $today, 'item_id' => $itemId, 'from' => $today, 'to' => null], $access);
[$s, $b] = $call('POST', '/planning/week/pin', ['date' => $today, 'item_id' => $itemId, 'day' => $today, 'pinned' => false], $access);
$bp = array_column($b['data']['products'] ?? [], null, 'item_id')[$itemId] ?? null;
$others = (float) $pdo->query("SELECT COALESCE(SUM(placed), 0) FROM n_prod_fixed_batch_week WHERE week_start = '{$monday}' AND id_item = {$itemId} AND work_date <> '{$today}'")->fetchColumn();
$todayMarks = (int) $pdo->query("SELECT COUNT(*) FROM n_prod_fixed_batch_week WHERE week_start = '{$monday}' AND id_item = {$itemId} AND work_date = '{$today}'")->fetchColumn();
check($s === 200 && $bp && $todayMarks === 0 && abs($bp['fixed_qty'] - $others) < 0.001 && $bp['pins'] === [],
    'pinned block moved off its day then unpinned: no fixed batch left on that day this week');

// Pracownik dodany w ERP : obsada zmiany dziennej grupy działu nadąża (osoby × 40 h w Gantcie tygodnia).
$pdo->exec("INSERT INTO production_employee (id, name, surname, cost, id_section) VALUES (12, 'Ola', 'Wiśniewska', 5100, 1)");
(new App\Repositories\Employee\ProductionEmployeeRepository($pdo))->syncWorkshopHeadcount();
check((int) $pdo->query("SELECT planned_headcount FROM n_prod_team WHERE code = 'T1'")->fetchColumn() === 3, 'day team headcount follows the employees of the section');

// Coboty w planie : etap z cobotem (stanowisko alternatywne, własna kadencja) liczy się na cobocie — godziny × część osoby ;
// arkusz pokazuje godziny oszczędzone wobec pracy ręcznej.
[, $sh] = $call('GET', "/planning/sheet?date={$today}", null, $access);
$before = array_column($sh['data']['rows'] ?? [], null, 'item_id')[$itemId] ?? null;
[, $it] = $call('GET', "/produits/items/{$itemId}", null, $access);
$keep = ['id', 'name_pl', 'name_fr', 'workstation_id', 'fixed_time_s', 'variable_time_s', 'capacity_per_pass', 'operators_required', 'min_level_order',
    'delay_after_s', 'delay_workstation_id', 'cleaning_required', 'cleaning_time_s', 'temperature_c'];
$original = array_map(fn($st) => array_intersect_key($st, array_flip($keep)) + ['alternatives' => array_map(fn($a) => array_intersect_key($a, array_flip(['workstation_id', 'fixed_time_s', 'variable_time_s', 'capacity_per_pass', 'priority'])), $st['alternatives'])], $it['data']['routing']);
$withCobot = $original;
$withCobot[0]['alternatives'][] = ['workstation_id' => $cobotId, 'fixed_time_s' => $withCobot[0]['fixed_time_s'], 'variable_time_s' => $withCobot[0]['variable_time_s'], 'capacity_per_pass' => $withCobot[0]['capacity_per_pass']];
[$s, $b] = $call('PUT', "/produits/items/{$itemId}/routing", ['steps' => $withCobot], $access);
check($s === 200, 'routing step with a cobot alternative saved');
[, $sh] = $call('GET', "/planning/sheet?date={$today}", null, $access);
$after = array_column($sh['data']['rows'] ?? [], null, 'item_id')[$itemId] ?? null;
$group = array_column($sh['data']['groups'] ?? [], null, 'id')[$after['group_id'] ?? 0] ?? null;
$expectedSaved = $before['to_produce'] > 0 ? App\Services\Workshop\Product\StandardTime::step($original[0], $before['to_produce'])['labour_s'] * (1 - 0.5 / max(0.0001, (float) $original[0]['operators_required'])) / 3600 : 0.0;
check($before && $after && $before['to_produce'] > 0 && $after['cobot_saved_h'] > 0 && abs(($before['hours'] - $after['hours']) - $after['cobot_saved_h']) < 0.02
    && abs($after['cobot_saved_h'] - $expectedSaved) < 0.02 && in_array('Cobot test', $after['cobots'], true) && $group && $group['cobot_saved_h'] >= $after['cobot_saved_h'] - 0.01,
    'week sheet: step on the cobot (share 0.5), hours saved vs manual shown per product and group');
[$s] = $call('PUT', "/produits/items/{$itemId}/routing", ['steps' => $original], $access);
[, $sh] = $call('GET', "/planning/sheet?date={$today}", null, $access);
$restored = array_column($sh['data']['rows'] ?? [], null, 'item_id')[$itemId] ?? null;
check($s === 200 && $restored && $restored['cobot_saved_h'] == 0 && abs($restored['hours'] - $before['hours']) < 0.01, 'routing restored without the cobot');

// Czas partii w arkuszu : osoby × minuty = roboczogodziny na partię ; godziny tygodnia = partie × to (zamiast marszruty)
[, $sh] = $call('GET', "/planning/sheet?date={$today}", null, $access);
$row = array_column($sh['data']['rows'] ?? [], null, 'item_id')[$itemId] ?? null;
[$s, $b] = $call('PATCH', "/produits/items/{$itemId}/settings", ['batch_people' => 3, 'batch_minutes' => 0], $access);
check($s === 422 && $codes($b) === ['batch_minutes:OUT_OF_RANGE'], 'batch time must be more than 0 minutes');
[$s] = $call('PATCH', "/produits/items/{$itemId}/settings", ['batch_people' => 3, 'batch_minutes' => 90], $access);
[, $sh2] = $call('GET', "/planning/sheet?date={$today}", null, $access);
$row2 = array_column($sh2['data']['rows'] ?? [], null, 'item_id')[$itemId] ?? null;
check($s === 200 && $row && $row['hours_source'] === 'routing' && $row2 && $row2['hours_source'] === 'batch' && $row2['batch_hours'] == 4.5 && $row2['to_produce'] > 0
    && abs($row2['hours'] - $row2['to_produce'] / 160 * 4.5) < 0.01, 'batch time: 3 people × 90 min = 4.5 h per batch; week hours = batches × 4.5 h');
$call('PATCH', "/produits/items/{$itemId}/settings", ['batch_people' => null, 'batch_minutes' => null], $access);

// --- Kierownik produkcji : plan, cele (zatwierdzone przed okresem), raport, HACCP, premia, rozmowa, audyt kompetencji
$year = (int) date('Y');
[$s] = $call('GET', "/manager/plan?year={$year}", null, $lead);
check($s === 403, 'a team lead does not see the production manager module');
[$s] = $call('GET', "/manager/plan?year={$year}", null, $access);
check($s === 403, 'migration 050: the module is admin only — the production manager role no longer sees it');
// Parcours de la personne sur le poste (saisie non vérifiée) : droits de saisie rendus au rôle dans la base de test seulement.
$pdo->exec("INSERT INTO n_prod_role_permission (role_code, permission) VALUES ('prod_manager', 'prod.manager.read'), ('prod_manager', 'prod.manager.report')");
[, $tok] = $call('POST', '/auth/login', ['login' => 'manager', 'password' => 'Secret-123']);
$access = $tok['data']['access_token'] ?? $access;
[$s, $b] = $call('GET', "/manager/plan?year={$year}", null, $access);
check($s === 200 && !$b['data']['plan']['exists'] && count($b['data']['indicators']) === 12 && $b['data']['plan']['mission_hours_total'] == 168
    && !$b['data']['can_write'] && $b['data']['can_report'], 'manager plan: 12 indicators, 168 h a month split by mission; the holder reports but does not set his objectives');
[$s] = $call('PUT', '/manager/plan', ['year' => $year, 'salary_monthly' => 10000], $access);
check($s === 403, 'the holder cannot set his own pay');
[$s, $b] = $call('PUT', '/manager/plan', ['year' => $year, 'mission_hours' => ['cooking' => 5]], $dir);
check($s === 422 && $codes($b) === ['mission_hours:INVALID_JSON_VALUE'], 'hours only for the missions of the job');
[$s, $b] = $call('PUT', '/manager/plan', ['year' => $year, 'holder_user_id' => 1, 'holder_name' => 'Jan K.', 'holder_start' => "{$year}-01-01", 'salary_monthly' => 10000,
    'envelope_pct' => 20, 'margin_threshold_pct' => 30, 'audit_threshold' => 80, 'auditor' => 'Audit Sp. z o.o.', 'price_reference_date' => "{$year}-01-01",
    'workplace' => 'Wrocław', 'mission_hours' => ['production' => 60, 'development' => 30, 'purchasing' => 20, 'staffing' => 15, 'logistics' => 23, 'haccp' => 20]], $dir);
$mp = $b['data']['plan'] ?? [];
check($s === 200 && $mp['envelope_annual'] == 24000 && $mp['monthly_at_target'] == 12000 && $mp['monthly_at_cap'] == 12400 && $mp['mission_hours']['production'] == 60
    && $mp['mission_hours_total'] == 168, 'plan: 10 000 fixed + 20 % variable = 12 000 gross a month at 100 %, 12 400 at the 120 % cap; hours per mission');
// Cele : szkic, zatwierdzenie ; cel zatwierdzony po początku kwartału nie liczy się do premii tego kwartału
[$s, $b] = $call('PUT', '/manager/objectives', ['year' => $year, 'objectives' => ['otif_pct' => 95, 'nope' => 1]], $dir);
check($s === 422 && $codes($b) === ['objectives.nope:UNKNOWN_FIELD'], 'objectives only for the indicators of the job');
$targets = ['material_cost_pct' => 30, 'loss_pct' => 3, 'range_margin_pct' => 60, 'new_profitable_pct' => 70, 'below_threshold_pct' => 10, 'price_gap_pct' => 2,
    'stockouts' => 0, 'stock_days' => 20, 'staff_cost_per_carton' => 5, 'overtime_hours' => 10, 'otif_pct' => 95, 'logistics_cost_pct' => 8];
[$s, $b] = $call('PUT', '/manager/objectives', ['year' => $year, 'objectives' => $targets], $dir);
check($s === 200 && $b['data']['drafts'] === 12 && array_column($b['data']['indicators'], 'validated') === array_fill(0, 12, null), 'twelve draft objectives, none validated yet');
$quarter = $year . '-Q' . (intdiv((int) date('n') - 1, 3) + 1);
[$s, $bn] = $call('GET', "/manager/bonus?period={$quarter}", null, $access);
check($s === 200 && $bn['data']['sections'] && !array_filter($bn['data']['sections'], fn($x) => $x['status'] !== 'no_objective') && $bn['data']['total'] == 0,
    'no validated objective: no bonus for any section');
[$s, $b] = $call('POST', '/manager/objectives/validate', ['year' => $year], $dir);
check($s === 200 && $b['data']['drafts'] === 0 && $b['data']['indicators'][0]['validated']['target'] == 30, 'objectives validated');
[$s, $b] = $call('POST', '/manager/objectives/validate', ['year' => $year], $dir);
check($s === 409 && $b['description'] === 'MANAGER_NO_DRAFTS', 'nothing left to validate');
[$s, $bn] = $call('GET', "/manager/bonus?period={$quarter}", null, $access);
check(!array_filter($bn['data']['sections'], fn($x) => $x['status'] !== 'no_objective'), 'objectives validated after the start of the quarter do not count for this quarter');
// Cele zatwierdzone przed kwartałem : sekcje liczone z danych ERP (albo brak danych — wtedy brak premii, bez zgadywania)
$pdo->exec("UPDATE n_mgr_objective SET validated_at = '{$year}-01-01 00:00:00'");
[$s, $bn] = $call('GET', "/manager/bonus?period={$quarter}", null, $access);
$statuses = array_column($bn['data']['sections'], 'status', 'code');
check($s === 200 && !in_array('no_objective', $statuses, true) && $statuses['purchasing'] === 'missing_data' && $bn['data']['sections'][0]['provisional'],
    'objectives validated before the quarter: sections computed; stock-outs not entered → no purchasing bonus; the quarter is not over (provisional)');
// Wpis ręczny osoby na stanowisku = niezweryfikowany
$month = date('Y-m');
[$s, $b] = $call('PUT', '/manager/values', ['month' => $month, 'indicator' => 'material_cost_pct', 'value' => 10], $access);
check($s === 422 && $codes($b) === ['indicator:INVALID_CHOICE'], 'no manual value for an indicator the ERP computes');
[$s, $r] = $call('PUT', '/manager/values', ['month' => $month, 'indicator' => 'stockouts', 'value' => 1, 'note' => 'brak mąki'], $access);
$so = array_column($r['data']['indicators'] ?? [], null, 'code')['stockouts'] ?? null;
check($s === 200 && $so && $so['value'] == 1.0 && $so['origin'] === 'manual' && $so['unverified'] && $so['status'] === 'red'
    && in_array(['code' => 'UNVERIFIED_VALUE', 'indicator' => 'stockouts'], $r['data']['missing'], true), 'stock-out entered by the holder: counted, flagged as not verified, red against 0');
// HACCP : kontrola niekorzystna blokuje całą premię okresu ; alert HACCP pierwszy
[$s, $b] = $call('POST', '/manager/haccp', ['event_date' => date('Y-m-d'), 'kind' => 'official_control', 'authority' => 'Sanepid'], $access);
check($s === 422 && $codes($b) === ['result:REQUIRED'], 'an official control needs its result');
[$s, $b] = $call('POST', '/manager/haccp', ['event_date' => date('Y-m-d'), 'kind' => 'official_control', 'authority' => 'Sanepid', 'result' => 'unfavorable', 'description' => 'Brak zapisów temperatury'], $access);
$hid = $b['data']['id'] ?? 0;
check($s === 201 && $b['data']['unverified'], 'HACCP event recorded (entered by the holder: not verified)');
[$s, $r] = $call('GET', "/manager/report?month={$month}", null, $dir);
check($s === 200 && $r['data']['alerts'][0]['level'] === 'haccp' && $r['data']['alerts'][0]['code'] === 'OFFICIAL_CONTROL_UNFAVORABLE' && count($r['data']['indicators']) === 12
    && in_array('NO_AUDIT_QUARTER', array_column($r['data']['missing'], 'code'), true), 'monthly report: HACCP alert first, 12 indicators, missing independent audit reported');
[$s, $bn] = $call('GET', "/manager/bonus?period={$quarter}", null, $dir);
check($bn['data']['haccp']['blocked'] && !array_filter($bn['data']['sections'], fn($x) => $x['status'] !== 'haccp_blocked') && $bn['data']['total'] == 0,
    'HACCP condition: an unfavorable official control blocks the whole bonus of the period');
[$s] = $call('DELETE', "/manager/haccp/{$hid}", null, $access);
check($s === 403, 'the holder cannot delete a HACCP event');
[$s] = $call('POST', '/manager/haccp', ['event_date' => date('Y-m-d'), 'kind' => 'cold_chain_break', 'description' => 'Chłodnia 2 : −12 °C przez 3 h'], $dir);
[$s, $b] = $call('DELETE', "/manager/haccp/{$hid}", null, $dir);
[$s, $bn] = $call('GET', "/manager/bonus?period={$quarter}", null, $dir);
check($bn['data']['haccp']['blocked'] && $bn['data']['haccp']['blocking'][0]['code'] === 'COLD_CHAIN_UNTREATED', 'an untreated cold-chain break blocks the bonus');
$cid = $bn['data']['haccp']['blocking'][0]['event_id'];
[$s, $b] = $call('PATCH', "/manager/haccp/{$cid}", ['treated' => true, 'treated_at' => date('Y-m-d')], $dir);
[$s, $bn] = $call('GET', "/manager/bonus?period={$quarter}", null, $dir);
check($s === 200 && !$bn['data']['haccp']['blocked'], 'treated cold-chain break: the bonus is no longer blocked');
[$s, $b] = $call('POST', '/manager/haccp', ['event_date' => date('Y-m-d'), 'kind' => 'independent_audit', 'score' => 75], $dir);
[$s, $bn] = $call('GET', "/manager/bonus?period={$quarter}", null, $dir);
check($bn['data']['haccp']['blocked'] && $bn['data']['haccp']['blocking'][0]['code'] === 'AUDIT_BELOW_THRESHOLD', 'independent audit at 75 % under the 80 % threshold blocks the bonus');
$pdo->exec('DELETE FROM n_mgr_haccp_event');
// Nowy produkt : cele wprowadzenia i zalecana decyzja
$pdo->exec("UPDATE final_product SET create_timestamp = NOW() - INTERVAL 1 YEAR");
[$s, $b] = $call('PUT', '/manager/launches/501', ['launch_date' => date('Y-m-d', strtotime('-10 weeks')), 'min_margin_pct' => 99, 'expected_week_shop' => 1000, 'target_price' => 40], $access);
[$s2, $r] = $call('GET', "/manager/report?month={$month}", null, $dir);
$np = array_column($r['data']['products'] ?? [], null, 'product_id')[501] ?? null;
check($s === 200 && $np && $np['weeks'] >= 9 && $np['recommendation'] === 'stop', 'new product 10 weeks after launch, under its minimum margin and volume: stop recommended');
[$s] = $call('PUT', '/manager/launches/999999', ['launch_date' => date('Y-m-d')], $access);
check($s === 404, 'launch targets only for an existing product');
// Trzy działania
[$s, $b] = $call('PUT', '/manager/actions', ['month' => $month, 'actions' => array_fill(0, 4, ['text' => 'x'])], $access);
check($s === 422 && $codes($b) === ['actions:TOO_MANY'], 'three priority actions at most');
[$s, $r] = $call('PUT', '/manager/actions', ['month' => $month, 'actions' => [['text' => 'Zapas bezpieczeństwa mąki T65 : 2 tygodnie', 'owner' => 'Jan K.', 'due_date' => date('Y-m-t', strtotime('+1 month'))]]], $access);
check($s === 200 && !$r['data']['actions_suggested'] && $r['data']['actions'][0]['owner'] === 'Jan K.', 'actions of the month saved');
// Rozmowa : 3 miesiące
[$s, $b] = $call('GET', "/manager/interview?month={$month}", null, $dir);
check($s === 200 && count($b['data']['months']) === 3 && $b['data']['months'][2] === $month && count($b['data']['indicators']) === 12
    && in_array('stockouts', array_column($b['data']['indicators'], 'code'), true), 'interview: last 3 months, strengths, recurring gaps, proposed objectives');
// Audyt kompetencji : wszystkie pytania, skala 0–3, odchylenia poniżej poziomu oczekiwanego
[$s, $q] = $call('GET', '/manager/audits', null, $access);
$questions = array_merge(...array_values($q['data']['areas']));
check($s === 200 && count($q['data']['areas']) === 9 && count($questions) >= 20 && $q['data']['expected']['lang_pl'] === 3, 'competency questionnaire: 9 areas of the job');
[$s, $b] = $call('POST', '/manager/audits', ['audit_date' => date('Y-m-d'), 'assessed_name' => 'Jan K.', 'answers' => ['qual_haccp' => ['score' => 2]]], $dir);
check($s === 422 && $codes($b) === ['answers:INCOMPLETE'], 'every question must be answered');
$answers = array_fill_keys($questions, ['score' => 2]);
$answers['qual_haccp'] = ['score' => 1, 'comment' => 'Zapisy temperatur niekompletne'];
$answers['qual_audit'] = ['score' => 4];
[$s, $b] = $call('POST', '/manager/audits', ['audit_date' => date('Y-m-d'), 'assessed_name' => 'Jan K.', 'answers' => $answers], $dir);
check($s === 422 && $codes($b) === ['answers.qual_audit:OUT_OF_RANGE'], 'scores from 0 to 3');
$answers['qual_audit'] = ['score' => 3];
[$s, $b] = $call('POST', '/manager/audits', ['audit_date' => date('Y-m-d'), 'assessed_name' => 'Jan K.', 'answers' => $answers, 'comment' => 'Pierwszy audyt'], $dir);
$a = $b['data']['audits'][0] ?? null;
check($s === 201 && $a && array_column($a['gaps'], 'question') === ['qual_haccp', 'lang_pl'] && abs($a['areas']['quality'] - 2.0) < 1e-9,
    'competency audit saved: gaps under the expected level (HACCP 1/2, native Polish 2/3), score by area');
[$s, $b] = $call('GET', "/manager/interview?month={$month}", null, $dir);
check($b['data']['competency']['id'] === $a['id'], 'interview shows the latest competency audit');

// --- Zaopatrzenie : potrzeby z arkusza tygodnia, tryb i stany surowców, zamówienia do dostawców (mail), przyjęcia
$pdo->exec("INSERT INTO supplier (id, name, email, is_active) VALUES (60, 'Młyn test', 'mlyn@supplier.test', 1), (61, 'Pakcer test', '', 1)");
$pdo->exec("UPDATE raw_material SET id_current_supplier = 60, package_size_in_base_unit = 25000 WHERE id = 900");
$pdo->exec("INSERT INTO unit (id, name) VALUES (5, 'szt') ON DUPLICATE KEY UPDATE name = name");
$pdo->exec("UPDATE raw_material SET id_current_supplier = 61, package_size_in_base_unit = 100, id_unit = 5 WHERE id = 902");
$pdo->exec("UPDATE raw_material SET id_current_supplier = NULL WHERE id = 901");
[$s] = $call('GET', '/supply/needs', null, $lead);
check($s === 403, 'supply needs its own permission (team lead has none)');
[, $sh] = $call('GET', "/planning/sheet?date={$today}", null, $access);
$cartons = (array_column($sh['data']['rows'], null, 'item_id')[$itemId]['to_produce'] ?? 0) / 60;
[$s, $n] = $call('GET', "/supply/needs?date={$today}&weeks=1", null, $access);
$flour = array_column($n['data']['rows'] ?? [], null, 'id')[900] ?? null;
check($s === 200 && $cartons > 0 && $flour && abs($flour['need'] - $cartons * 1500) < 0.01 && $flour['unit'] === 'kg' && $flour['factor'] === 1000 && $flour['mode'] === 'order',
    'need = to produce ÷ pieces per carton × recipe per carton (grams shown in kg)');
check($flour['stock'] === null && $flour['to_order'] >= $flour['need'] && fmod($flour['to_order'], 25000) == 0 && $flour['packages'] === (int) ceil(round($flour['need'] / 25000, 6))
    && in_array('Masło', $n['data']['warnings']['no_supplier'], true), 'on-demand material: the missing quantity rounded up to full supplier packages (25 kg); material without supplier flagged');
[$s, $b] = $call('GET', "/supply/needs?date={$today}&weeks=9", null, $access);
check($s === 422 && $codes($b) === ['weeks:OUT_OF_RANGE'], 'horizon of 1 to 4 weeks');
// Na stanie : min. / maks., inwentaryzacja (stan na koniec dnia), zużycie z produkcji po niej
[$s, $b] = $call('PATCH', '/supply/materials/900', ['supply_mode' => 'stock', 'stock_min' => 50000, 'stock_max' => 10000], $access);
check($s === 422 && $codes($b) === ['stock_max:STOCK_MAX_BELOW_MIN'], 'stock max below min refused');
[$s, $m] = $call('PATCH', '/supply/materials/900', ['supply_mode' => 'stock', 'stock_min' => 50000, 'stock_max' => 200000], $lead);
check($s === 403, 'team lead cannot change supply settings');
[$s, $m] = $call('PATCH', '/supply/materials/900', ['supply_mode' => 'stock', 'stock_min' => 50000, 'stock_max' => 200000], $access);
check($s === 200 && $m['data']['mode'] === 'stock' && $m['data']['stock_max'] == 200000 && $m['data']['stock'] === null, 'material switched to stock with min / max');
[$s, $b] = $call('POST', '/supply/materials/900/count', ['quantity' => 30000, 'count_date' => date('Y-m-d', strtotime('+1 day'))], $access);
check($s === 422 && $codes($b) === ['count_date:IN_FUTURE'], 'no inventory in the future');
// Kartony croissanta : 1 w dniu inwentaryzacji (już w stanie na koniec dnia), 2 dziś (zużycie po inwentaryzacji).
$pdo->exec("INSERT INTO carton_stock (id_carton, batch_number, id_product, status, date_add) VALUES (9001, 9, 501, 1, CURDATE() - INTERVAL 1 DAY), (9002, 9, 501, 1, CURDATE()), (9003, 9, 501, 1, CURDATE())");
[$s, $m] = $call('POST', '/supply/materials/900/count', ['quantity' => 30000, 'count_date' => date('Y-m-d', strtotime('-1 day'))], $access);
$made = (int) $pdo->query("SELECT COUNT(*) FROM carton_stock WHERE id_product = 501 AND date_add > CURDATE() - INTERVAL 1 DAY")->fetchColumn();
check($s === 201 && $made === 2 && abs($m['data']['stock'] - (30000 - $made * 1500)) < 0.01 && $m['data']['stock_basis'] === 'count', 'stock = count + receipts − production after the count day (cartons × recipe)');
[$s, $n] = $call('GET', "/supply/needs?date={$today}&weeks=1", null, $access);
$flour = array_column($n['data']['rows'], null, 'id')[900];
$after = max(0, $flour['stock']) - $flour['need'];
$expect = $after < 50000 ? ceil(round((200000 - $after) / 25000, 6)) * 25000 : 0;
check(abs($flour['available_after'] - $after) < 0.01 && abs($flour['to_order'] - $expect) < 0.01 && abs($flour['value'] - $flour['to_order'] * 0.004) < 0.01,
    'stocked material: under min after production → refill up to max, in full packages, valued at the catalogue price');
// Zamówienia : jedno na dostawcę, mail, przyjęcia (ilości i ceny)
[$s, $b] = $call('POST', '/supply/orders', ['lines' => [['raw_material_id' => 901, 'quantity' => 1000]]], $access);
check($s === 422 && $b['description'] === 'SUPPLY_NO_SUPPLIER' && str_contains($b['message'], 'Masło'), 'a material without a supplier cannot be ordered');
[$s, $b] = $call('POST', '/supply/orders', ['lines' => [['raw_material_id' => 900, 'quantity' => 0], ['raw_material_id' => 999999, 'quantity' => 5]]], $access);
check($s === 422 && $codes($b) === ['lines.0.quantity:GREATER_THAN', 'lines.1.raw_material_id:REFERENCE_NOT_FOUND'], 'order lines validated');
[$s, $c] = $call('POST', '/supply/orders', ['week_start' => $n['data']['date'], 'lines' => [['raw_material_id' => 900, 'quantity' => 50000], ['raw_material_id' => 902, 'quantity' => 300]]], $access);
$bySupplier = array_column(array_map(fn($o) => $o + ['sid' => $o['supplier']['id']], $c['data']['orders'] ?? []), null, 'sid');
$flourPo = $bySupplier[60] ?? null;
$boxPo = $bySupplier[61] ?? null;
$delivery = max(date('Y-m-d', strtotime('tomorrow')), date('Y-m-d', strtotime($n['data']['date'] . ' -1 day')));
check($s === 201 && $flourPo && $boxPo && $flourPo['status'] === 'draft' && $flourPo['email_to'] === 'mlyn@supplier.test' && $boxPo['email_to'] === null
    && $flourPo['lines'][0]['package_size'] == 25000 && $flourPo['lines'][0]['unit_price'] == 0.004 && $flourPo['delivery_date'] === $delivery && preg_match('/^ZD-\d{8}-\d{3}$/', $flourPo['code']),
    'one draft order per supplier, catalogue price, delivery the day before the production week');
[, $n2] = $call('GET', "/supply/needs?date={$today}&weeks=1", null, $access);
check(abs(array_column($n2['data']['rows'], null, 'id')[900]['on_order'] - 50000) < 0.01, 'ordered quantities count as on order (no double proposal)');
[$s, $p] = $call('GET', "/supply/orders/{$flourPo['id']}/preview", null, $access);
check($s === 200 && str_contains($p['data']['body'], 'Mąka T65 — 50 kg (2 × 25 kg)') && str_contains($p['data']['subject'], $flourPo['code']) && $p['data']['recipient'] === 'mlyn@supplier.test',
    'e-mail preview: lines in kg with supplier packages');
[$s, $b] = $call('POST', "/supply/orders/{$boxPo['id']}/send", [], $access);
check($s === 422 && $b['description'] === 'PO_NO_EMAIL', 'no supplier e-mail: cannot send by e-mail');
[$s, $b] = $call('PATCH', "/supply/orders/{$boxPo['id']}", ['email_to' => 'not-an-email'], $access);
check($s === 422 && $codes($b) === ['email_to:INVALID_EMAIL'], 'order e-mail address validated');
[$s, $b] = $call('PATCH', "/supply/orders/{$boxPo['id']}", ['email_to' => 'biuro@pakcer.test', 'save_supplier_email' => true, 'language' => 'fr'], $access);
check($s === 200 && $b['data']['email_to'] === 'biuro@pakcer.test' && $b['data']['language'] === 'fr'
    && $pdo->query('SELECT email FROM supplier WHERE id = 61')->fetchColumn() === 'biuro@pakcer.test', 'address saved on the order and at the supplier');
[$s, $p] = $call('GET', "/supply/orders/{$boxPo['id']}/preview", null, $access);
check(str_starts_with($p['data']['body'], 'Bonjour') && str_contains($p['data']['body'], 'Karton 60 — 300 szt (3 × 100 szt)'), 'French e-mail for a French order');
[$s, $b] = $call('POST', "/supply/orders/{$flourPo['id']}/receive", ['lines' => [['id' => $flourPo['lines'][0]['id'], 'quantity' => 10]]], $access);
check($s === 409 && $b['description'] === 'PO_NOT_RECEIVABLE', 'a draft order cannot be received');
[$s, $sent] = $call('POST', "/supply/orders/{$flourPo['id']}/send", [], $access);
$msg = $pdo->query("SELECT m.recipient_email, m.status, m.message_type, COUNT(a.id) AS files FROM communication_message m LEFT JOIN communication_message_attachment a ON a.id_message = m.id WHERE m.id = " . (int) ($pdo->query("SELECT id_message FROM n_po WHERE id = {$flourPo['id']}")->fetchColumn() ?: 0) . ' GROUP BY m.id')->fetch();
check($s === 200 && $sent['data']['status'] === 'sent' && $sent['data']['sent_by'] === 'email' && $msg && $msg['recipient_email'] === 'mlyn@supplier.test'
    && $msg['status'] === 'queued' && $msg['message_type'] === 'supplier_order' && (int) $msg['files'] === 1, 'order sent: e-mail queued (CSV attached), nothing sent from the test');
[$s, $b] = $call('PATCH', "/supply/orders/{$flourPo['id']}", ['note' => 'x'], $access);
check($s === 409 && $b['description'] === 'PO_NOT_EDITABLE', 'a sent order is no longer editable');
[$s, $b] = $call('POST', "/supply/orders/{$boxPo['id']}/send", ['manual' => true], $access);
check($s === 200 && $b['data']['status'] === 'sent' && $b['data']['sent_by'] === 'manual', 'order placed by phone: marked as sent without e-mail');
$lineId = $flourPo['lines'][0]['id'];
[$s, $r] = $call('POST', "/supply/orders/{$flourPo['id']}/receive", ['lines' => [['id' => $lineId, 'quantity' => 25000, 'unit_price' => 0.0044]]], $access);
$l = $r['data']['lines'][0] ?? null;
check($s === 200 && $r['data']['status'] === 'partial' && $l && $l['received_qty'] == 25000 && $l['remaining'] == 25000 && abs($l['price_gap_pct'] - 10) < 0.01,
    'partial delivery at a higher price: received, remaining and price gap (+10 %)');
[, $mats] = $call('GET', '/supply/materials', null, $access);
$fm = array_column($mats['data']['rows'], null, 'id')[900];
check(abs($fm['stock'] - (30000 - $made * 1500 + 25000)) < 0.01 && abs($fm['on_order'] - 25000) < 0.01, 'the receipt adds to stock, the rest stays on order');
[$s, $r] = $call('POST', "/supply/orders/{$flourPo['id']}/receive", ['received_on' => date('Y-m-d'), 'lines' => [['id' => $lineId, 'quantity' => 25000]]], $access);
check($s === 200 && $r['data']['status'] === 'received' && $r['data']['lines'][0]['received_qty'] == 50000 && count($r['data']['receipts']) === 2, 'second delivery completes the order');
[$s, $list] = $call('GET', '/supply/orders?status=all', null, $access);
$sum = array_column($list['data']['orders'] ?? [], null, 'id')[$flourPo['id']] ?? null;
check($s === 200 && $sum && $sum['received_pct'] == 100 && $sum['price_gaps'] === 1 && abs($sum['value_ordered'] - 200) < 0.01 && abs($sum['value_received'] - 210) < 0.01,
    'order list: received %, price gaps, ordered 200 / received 210 PLN');
// Dostawy surowców (Produkcja) : kto dostarcza co i kiedy
[$s, $dv] = $call('GET', "/supply/deliveries?date={$today}", null, $lead);
$inWeek = array_column(array_merge(...array_map(fn($d) => $d['deliveries'], $dv['data']['days'] ?? [])), null, 'order_id');
$flourD = $inWeek[$flourPo['id']] ?? null;
$mill = array_column($dv['data']['suppliers'] ?? [], null, 'id')[60] ?? null;
check($s === 200 && $flourD && $flourD['state'] === 'received' && $flourD['date'] === $today && $flourD['lines'][0]['received'] == 50000 && $flourD['lines'][0]['unit'] === 'kg'
    && $mill && in_array(900, array_column($mill['materials'], 'id'), true) && $mill['last_delivery'] === $today && $mill['in_week'] === $today && $mill['deliveries'] === 1
    && $dv['data']['can_order'] === false && ($dv['data']['suppliers'][0]['id'] ?? 0) === 60,
    'deliveries of the week (team lead, read only): flour received on the receipt day, the mill supplies « Mąka T65 », listed first');
[$s, $dv2] = $call('GET', "/supply/deliveries?date={$delivery}", null, $access);
$boxD = array_column(array_merge(...array_map(fn($d) => $d['deliveries'], $dv2['data']['days'] ?? [])), null, 'order_id')[$boxPo['id']] ?? null;
$pakcer = array_column($dv2['data']['suppliers'] ?? [], null, 'id')[61] ?? null;
check($s === 200 && $boxD && $boxD['state'] === 'expected' && $boxD['date'] === $delivery && $boxD['supplier']['id'] === 61
    && $pakcer && $pakcer['next_delivery'] === $delivery && $pakcer['open_orders'] === 1 && $dv2['data']['can_order'] === true,
    'order placed by phone: expected on its delivery day, next delivery of the supplier');
[$s, $b] = $call('GET', '/supply/deliveries?date=2026-13-01', null, $access);
check($s === 422 && $codes($b) === ['date:INVALID_DATE'], 'deliveries: invalid date refused');
[$s, $b] = $call('GET', '/supply/orders?status=bad', null, $access);
check($s === 422, 'unknown status filter refused');
[$s, $b] = $call('DELETE', "/supply/orders/{$flourPo['id']}", null, $access);
check($s === 409, 'only a draft can be deleted');
[$s, $c] = $call('POST', '/supply/orders', ['lines' => [['raw_material_id' => 902, 'quantity' => 100]]], $access);
$draft = $c['data']['orders'][0]['id'];
[$s, $b] = $call('PUT', "/supply/orders/{$draft}/lines", ['lines' => [['raw_material_id' => 902, 'quantity' => 200, 'unit_price' => 3.5], ['raw_material_id' => 902, 'quantity' => 1]]], $access);
check($s === 422 && $codes($b) === ['lines.1.raw_material_id:DUPLICATE_IN_LIST'], 'a material appears once per order');
[$s, $b] = $call('PUT', "/supply/orders/{$draft}/lines", ['lines' => [['raw_material_id' => 902, 'quantity' => 200, 'unit_price' => 3.5]]], $access);
check($s === 200 && $b['data']['lines'][0]['quantity'] == 200 && $b['data']['lines'][0]['unit_price'] == 3.5 && $b['data']['value_ordered'] == 700, 'draft lines replaced');
[$s, $b] = $call('DELETE', "/supply/orders/{$draft}", null, $access);
check($s === 200 && $b['data']['deleted'] && (int) $pdo->query("SELECT COUNT(*) FROM n_po WHERE id = {$draft}")->fetchColumn() === 0, 'draft deleted');
[$s, $b] = $call('POST', "/supply/orders/{$boxPo['id']}/cancel", null, $access);
check($s === 200 && $b['data']['status'] === 'cancelled', 'sent order cancelled');
[$s] = $call('GET', '/supply/orders/999999', null, $access);
check($s === 404, 'unknown order → 404');

// --- Kontrola faktur : KSeF (symulowany), XML, PDF, przypisania nazw dostawcy, porównanie z zamówieniem
[$s] = $call('GET', '/supply/invoices', null, $lead);
check($s === 403, 'invoice control needs the supply permission');
[$s, $b] = $call('POST', '/supply/invoices/ksef/search', ['from' => '2000-01-01', 'to' => '2000-01-31'], $access);
check($s === 422 && $b['description'] === 'KSEF_UNAVAILABLE' && str_contains($b['message'], 'Brak tokenu'), 'KSeF not configured: clear message');
[$s, $k] = $call('POST', '/supply/invoices/ksef/search', ['from' => '2026-10-01', 'to' => '2026-10-31'], $access);
check($s === 200 && count($k['data']['invoices']) === 1 && $k['data']['invoices'][0]['imported'] === false, 'KSeF purchase invoices of the period (nothing stored)');
$ksefNo = $k['data']['invoices'][0]['ksef_number'];
[$s, $imp] = $call('POST', '/supply/invoices/ksef/import', ['ksef_numbers' => [$ksefNo]], $access);
$invId = $imp['data']['imported'][0] ?? 0;
[$s2, $again] = $call('POST', '/supply/invoices/ksef/import', ['ksef_numbers' => [$ksefNo]], $access);
check($s === 201 && $invId > 0 && $s2 === 201 && $again['data']['imported'] === [] && $again['data']['skipped'] === 1, 'KSeF invoice imported once (re-import skipped)');
[$s, $inv] = $call('GET', "/supply/invoices/{$invId}", null, $access);
$line = $inv['data']['lines'][0] ?? null;
check($s === 200 && $inv['data']['supplier']['id'] === 60 && $inv['data']['number'] === 'FV/1024/10/2026' && $inv['data']['total_net'] == 220
    && $line && $line['material'] === null && $inv['data']['control']['state'] === 'unmapped' && ($line['suggestions'][0]['raw_material_id'] ?? 0) === 900,
    'imported invoice: supplier found by name, line not yet mapped, « Mąka T65 » suggested');
check($inv['data']['lines'][0]['suggestions'][0]['factor'] == 25000, 'suggested factor: one invoice piece (bag) = supplier package of 25 kg');
[$s, $b] = $call('PUT', "/supply/invoices/{$invId}/lines/{$line['id']}/map", ['raw_material_id' => 900, 'factor' => 0], $access);
check($s === 422 && $codes($b) === ['factor:OUT_OF_RANGE'], 'factor must be more than 0');
[$s, $inv] = $call('PUT', "/supply/invoices/{$invId}/lines/{$line['id']}/map", ['raw_material_id' => 900, 'factor' => 25000], $access);
$c = $inv['data']['lines'][0]['control'] ?? [];
check($s === 200 && $inv['data']['order']['id'] === $flourPo['id'] && $c['quantity_base'] == 50000 && abs($c['price_gap_pct'] - 10) < 0.01
    && $c['flags'] === ['price_up', 'price_over'] && $inv['data']['control']['state'] === 'gaps' && abs($inv['data']['control']['value_gap'] - 20) < 0.01
    && $inv['data']['ready']['blockers'] === ['price_up'],
    'mapped (2 bags × 25 kg): linked to the flour order, quantity = received, price +10 % over the order → 20 PLN gap ; above the base price → to validate');
check((int) $pdo->query("SELECT COUNT(*) FROM n_inv_mapping WHERE supplier_key = 'nip:5260250274' AND id_raw_material = 900 AND factor = 25000")->fetchColumn() === 1
    && (int) $pdo->query("SELECT id_supplier FROM n_inv_supplier WHERE seller_nip = '5260250274'")->fetchColumn() === 60, 'supplier name mapping and seller NIP remembered');
[$s, $b] = $call('POST', "/supply/invoices/{$invId}/receive", null, $access);
check($s === 409 && $b['description'] === 'INVOICE_ALREADY_RECEIVED', 'an order already received is not received again from the invoice (quantities already in stock)');
[$s, $b] = $call('PUT', "/supply/invoices/{$invId}/lines", ['lines' => [['name' => 'x', 'quantity' => 1]]], $access);
check($s === 409 && $b['description'] === 'INVOICE_LINES_READ_ONLY', 'KSeF invoice lines are not edited');
[$s, $b] = $call('POST', "/supply/invoices/{$invId}/decision", ['status' => 'disputed', 'note' => 'Cena 4,40 zł/kg zamiast 4,00'], $access);
check($s === 200 && $b['data']['status'] === 'disputed' && $b['data']['note'] === 'Cena 4,40 zł/kg zamiast 4,00', 'invoice disputed with a note');
[$s, $b] = $call('PATCH', "/supply/invoices/{$invId}", ['note' => 'x'], $access);
check($s === 409 && $b['description'] === 'INVOICE_CLOSED', 'a closed invoice is not edited');
// Ten sam XML z pliku : duplikat ; inna faktura tego dostawcy : przypisanie zapamiętane stosowane od razu
$fa = fn(string $number, int $bags) => '<?xml version="1.0" encoding="UTF-8"?><Faktura xmlns="http://crd.gov.pl/wzor/2025/06/25/13775/"><Podmiot1><DaneIdentyfikacyjne><NIP>5260250274</NIP><Nazwa>Młyn test Sp. z o.o.</Nazwa></DaneIdentyfikacyjne></Podmiot1>'
    . "<Fa><KodWaluty>PLN</KodWaluty><P_1>2026-10-21</P_1><P_2>{$number}</P_2><P_13_3>" . ($bags * 100) . '.00</P_13_3><P_15>' . ($bags * 105) . '.00</P_15>'
    . "<FaWiersz><NrWierszaFa>1</NrWierszaFa><P_7>MĄKA PSZENNA T-65 WOREK 25KG</P_7><P_8A>szt</P_8A><P_8B>{$bags}</P_8B><P_9A>100.00</P_9A><P_11>" . ($bags * 100) . '.00</P_11><P_12>5</P_12></FaWiersz></Fa></Faktura>';
[$s, $b] = $call('POST', '/supply/invoices/upload', ['filename' => 'dup.xml', 'content_base64' => base64_encode($fa('FV/1024/10/2026', 2))], $access);
check($s === 409 && $b['description'] === 'INVOICE_EXISTS', 'same supplier and number already in the system → refused');
[$s, $b] = $call('POST', '/supply/invoices/upload', ['filename' => 'x.txt', 'content_base64' => base64_encode('hello')], $access);
check($s === 422 && $codes($b) === ['content_base64:INVALID_FILE'], 'only PDF or KSeF XML files');
[$s, $x2] = $call('POST', '/supply/invoices/upload', ['filename' => 'FV-1100.xml', 'content_base64' => base64_encode($fa('FV/1100/10/2026', 1))], $access);
check($s === 201 && $x2['data']['source'] === 'xml' && $x2['data']['lines'][0]['material']['id'] === 900 && $x2['data']['lines'][0]['factor'] == 25000,
    'next invoice of the supplier: remembered mapping applied on import');
[$s, $fl] = $call('GET', "/supply/invoices/{$x2['data']['id']}/file", null, $access);
[$s2, $kf] = $call('GET', "/supply/invoices/{$invId}/file", null, $access);
[$s3] = $call('GET', '/supply/invoices/999999/file', null, $access);
check($s === 200 && $fl['data']['mime'] === 'application/xml' && base64_decode($fl['data']['content_base64']) === $fa('FV/1100/10/2026', 1)
    && $s2 === 200 && str_contains(base64_decode($kf['data']['content_base64']), 'FV/1024/10/2026') && $s3 === 404, 'invoice file kept as received (uploaded file, XML from KSeF)');
// PDF : tekst (pdftotext), linie gdy ilość × cena = wartość ; dostawca z nazwy ; przyjęcie dostawy wg faktury
[$s, $c] = $call('POST', '/supply/orders', ['lines' => [['raw_material_id' => 902, 'quantity' => 300]]], $access);
$boxOrder = $c['data']['orders'][0]['id'];
$call('POST', "/supply/orders/{$boxOrder}/send", ['manual' => true], $access);
if (trim((string) shell_exec('command -v pdftotext'))) {
    $tc = new TCPDF();
    $tc->setPrintHeader(false);
    $tc->setPrintFooter(false);
    $tc->AddPage();
    $tc->SetFont('dejavusansmono', '', 9);
    foreach (["FAKTURA VAT nr FV/77/10/2026", "Sprzedawca:   Pakcer test Sp. j.", "NIP: 123-456-32-18", "Nabywca: ATELIER", "NIP: 897-190-26-20", "Data wystawienia: 21.10.2026", "",
              "Lp  Nazwa                     Ilość  J.m.  Cena netto  Wartość netto  VAT", "1   Karton 60 klapowy           300  szt         3,50       1 050,00  23%",
              "                                          Razem:       1 050,00", "Do zapłaty: 1 291,50 zł"] as $l) $tc->Cell(0, 5, $l, 0, 1);
    [$s, $pi] = $call('POST', '/supply/invoices/upload', ['filename' => 'FV-77.pdf', 'content_base64' => base64_encode($tc->Output('', 'S'))], $access);
    $pl = $pi['data']['lines'][0] ?? null;
    check($s === 201 && $pi['data']['source'] === 'pdf' && $pi['data']['supplier']['id'] === 61 && $pi['data']['number'] === 'FV/77/10/2026' && $pl && $pl['quantity'] == 300
        && $pl['net_value'] == 1050 && ($pl['suggestions'][0]['raw_material_id'] ?? 0) === 902 && str_contains((string) $pi['data']['text'], 'Karton 60'),
        'PDF invoice: text read, line found (300 × 3,50 = 1 050), supplier by name, « Karton 60 » suggested');
    $pid = $pi['data']['id'];
    [$s, $pi] = $call('PUT', "/supply/invoices/{$pid}/lines/{$pl['id']}/map", ['raw_material_id' => 902], $access);
    check($s === 200 && $pi['data']['order']['id'] === $boxOrder && $pi['data']['control']['state'] === 'clean' && $pi['data']['lines'][0]['control']['flags'] === ['price_under']
        && $pi['data']['can_receive'] && $pi['data']['lines'][0]['factor'] == 1, 'PDF line mapped (factor from units: szt = szt): linked to the open box order, quantity as ordered, cheaper than ordered (no issue)');
    [$s, $b] = $call('PUT', "/supply/invoices/{$pid}/lines", ['lines' => [['name' => 'Karton 60 klapowy', 'quantity' => 300, 'unit' => 'szt', 'unit_price' => 3.5], ['name' => 'Transport', 'quantity' => 1, 'net_value' => 40]]], $access);
    check($s === 200 && count($b['data']['lines']) === 2 && $b['data']['lines'][0]['material']['id'] === 902 && $b['data']['lines'][1]['material'] === null
        && $b['data']['control']['state'] === 'unmapped', 'PDF lines edited by hand: mapping kept, new line to map');
    [$s, $b] = $call('PUT', "/supply/invoices/{$pid}/lines", ['lines' => [['name' => 'Karton 60 klapowy', 'quantity' => 300, 'unit' => 'szt', 'unit_price' => 3.5]]], $access);
    [$s, $r] = $call('POST', "/supply/invoices/{$pid}/receive", null, $access);
    [, $po] = $call('GET', "/supply/orders/{$boxOrder}", null, $access);
    check($s === 200 && $po['data']['status'] === 'received' && $po['data']['lines'][0]['received_qty'] == 300 && abs($po['data']['lines'][0]['last_price'] - 3.5) < 1e-6,
        'delivery received from the invoice: quantities and prices into the order');
    // Ostatnie ceny z faktury do kartoteki : 3,50 zł/szt. dla kartonu 60, dostawca faktury, historia cen.
    $logBefore = (int) $pdo->query('SELECT COUNT(*) FROM raw_material_price_changelog WHERE id_raw_material = 902')->fetchColumn();
    [$s, $ip] = $call('POST', "/supply/invoices/{$pid}/prices", [], $access);
    $mat = $pdo->query('SELECT price_per_unit, id_current_supplier FROM raw_material WHERE id = 902')->fetch();
    check($s === 200 && abs((float) $mat['price_per_unit'] - 3.7) < 1e-6 && $ip['data']['imported_prices'] === [] && $ip['data']['held'] === ['Karton 60']
        && (int) $pdo->query('SELECT COUNT(*) FROM raw_material_price_changelog WHERE id_raw_material = 902')->fetchColumn() === $logBefore && $ip['data']['prices_imported_at'] !== null,
        'lower invoice price (3,50 < 3,70): the base price of the recipes stays the highest validated one, nothing logged');
    // Cena bazowa niższa (3,40) : 3,50 z faktury to podwyżka — po zatwierdzeniu trafia do kartoteki.
    $pdo->exec('UPDATE raw_material SET price_per_unit = 3.4 WHERE id = 902');
    [$s, $b] = $call('POST', "/supply/invoices/{$pid}/prices", [], $access);
    $call('POST', "/supply/invoices/{$pid}/price-decisions", ['decision' => 'accept'], $access);
    [$s2, $ip] = $call('POST', "/supply/invoices/{$pid}/prices", [], $access);
    $mat = $pdo->query('SELECT price_per_unit, id_current_supplier FROM raw_material WHERE id = 902')->fetch();
    check($s === 409 && $b['description'] === 'INVOICE_PRICE_UP_PENDING' && $s2 === 200 && abs((float) $mat['price_per_unit'] - 3.5) < 1e-6 && (int) $mat['id_current_supplier'] === 61
        && ($ip['data']['imported_prices'][0]['new_price'] ?? null) == 3.5 && (int) $pdo->query('SELECT COUNT(*) FROM raw_material_price_changelog WHERE id_raw_material = 902')->fetchColumn() === $logBefore + 1,
        'higher invoice price imported after the decision (price per unit, supplier, price history)');
    $logRow = $pdo->query('SELECT source, id_user FROM raw_material_price_changelog WHERE id_raw_material = 902 ORDER BY timestamp DESC, id DESC LIMIT 1')->fetch();
    check($logRow['source'] === 'invoice' && $logRow['id_user'] !== null, 'price history : source « invoice » and the ERP user who imported (audit 2, P21)');
    [$s, $b] = $call('POST', "/supply/invoices/{$pid}/prices", ['line_ids' => [999999]], $access);
    check($s === 422 && $b['description'] === 'INVOICE_NO_PRICES', 'no mapped line chosen → nothing to import');
    // Przeliczenie receptur po zmianie ceny spłaszcza recepturę z tabel receptur (w danych testowych niepełnych) : stan wyjściowy.
    $pdo->exec('DELETE FROM flattened_recipe_ingredient WHERE recipe_id = 700');
    $pdo->exec('INSERT INTO flattened_recipe_ingredient (recipe_id, material_id, quantity) VALUES (700, 900, 1500), (700, 901, 300), (700, 902, 1)');
    [$s, $b] = $call('POST', "/supply/invoices/{$pid}/decision", ['status' => 'accepted'], $access);
    check($s === 200 && $b['data']['status'] === 'accepted', 'invoice accepted');
}
// Skan i zdjęcie : tekst OCR z przeglądarki (ocr_text), linie jak w PDF ; PDF bez tekstu bez ocr_text → PDF_SCANNED.
$ocrText = "FAKTURA VAT nr FS/301/10/2026\nSprzedawca:   Mleczarnia test Sp. z o.o.\nNIP: 111-222-33-44\nData wystawienia: 22.1O.2026\n"
    . "| Lp | Nazwa | Ilość | J.m. | Cena netto | Wartość netto | VAT |\n| 1 | Masło extra 10 kg | 2 | szt | 3OO, 00 zł | 6OO,00 zł | 5% |\nDo zapłaty: 630,00 zł";
if (trim((string) shell_exec('command -v pdftotext'))) {
    $scan = new TCPDF();
    $scan->setPrintHeader(false);
    $scan->setPrintFooter(false);
    $scan->AddPage();
    $scanPdf = $scan->Output('', 'S');
    [$s, $b] = $call('POST', '/supply/invoices/upload', ['filename' => 'skan.pdf', 'content_base64' => base64_encode($scanPdf)], $access);
    check($s === 422 && $b['description'] === 'PDF_SCANNED', 'PDF without text (scan) and no OCR text → PDF_SCANNED (the browser reads it by OCR)');
    [$s, $os] = $call('POST', '/supply/invoices/upload', ['filename' => 'skan.pdf', 'content_base64' => base64_encode($scanPdf), 'ocr_text' => $ocrText], $access);
    $ol = $os['data']['lines'][0] ?? null;
    check($s === 201 && $os['data']['source'] === 'ocr' && $os['data']['number'] === 'FS/301/10/2026' && $os['data']['issue_date'] === '2026-10-22'
        && $os['data']['seller_nip'] === '1112223344' && $os['data']['file']['mime'] === 'application/pdf' && $ol && $ol['name'] === 'Masło extra 10 kg'
        && $ol['quantity'] == 2 && $ol['unit_price'] == 300 && $ol['net_value'] == 600 && $os['data']['lines_editable'] && str_contains((string) $os['data']['text'], '300,00'),
        'scanned PDF + OCR text: number, date (1O → 10), supplier NIP, line read through table bars and OCR slips (3OO, 00 zł → 300,00), text kept');
    $call('DELETE', "/supply/invoices/{$os['data']['id']}", null, $access);
}
$jpg = (function () { $im = imagecreatetruecolor(40, 20); imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255)); ob_start(); imagejpeg($im); return (string) ob_get_clean(); })();
[$s, $oj] = $call('POST', '/supply/invoices/upload', ['filename' => 'zdjecie.jpg', 'content_base64' => base64_encode($jpg), 'ocr_text' => $ocrText], $access);
[$s2, $ojf] = $call('GET', "/supply/invoices/{$oj['data']['id']}/file", null, $access);
check($s === 201 && $oj['data']['source'] === 'ocr' && count($oj['data']['lines']) === 1 && $oj['data']['file']['mime'] === 'image/jpeg'
    && $s2 === 200 && base64_decode($ojf['data']['content_base64']) === $jpg, 'photo + OCR text: invoice with its line, photo kept as received');
[$s] = $call('POST', '/supply/invoices/upload', ['filename' => 'zdjecie.jpg', 'content_base64' => base64_encode($jpg), 'ocr_text' => $ocrText], $access);
check($s === 409, 'same OCR invoice (supplier + number) again → already in the system');
[$s, $oe] = $call('POST', '/supply/invoices/upload', ['filename' => 'nieczytelne.jpg', 'content_base64' => base64_encode($jpg), 'ocr_text' => ''], $access);
[$s2, $oel] = $call('PUT', "/supply/invoices/{$oe['data']['id']}/lines", ['lines' => [['name' => 'Masło extra 10 kg', 'quantity' => 1, 'unit' => 'szt', 'unit_price' => 300]]], $access);
check($s === 201 && $oe['data']['source'] === 'ocr' && $oe['data']['lines'] === [] && $oe['data']['text'] === null && $oe['data']['lines_editable']
    && $s2 === 200 && count($oel['data']['lines']) === 1, 'unreadable photo: kept without lines, lines typed by hand');
$call('DELETE', "/supply/invoices/{$oj['data']['id']}", null, $access);
$call('DELETE', "/supply/invoices/{$oe['data']['id']}", null, $access);
// Bez zamówienia : ilości na stan przez zamówienie « przyjęte » utworzone z faktury.
[, $x2d] = $call('GET', "/supply/invoices/{$x2['data']['id']}", null, $access);
[$s, $xr] = $call('POST', "/supply/invoices/{$x2['data']['id']}/receive", null, $access);
$newPo = $xr['data']['order']['id'] ?? 0;
[, $npo] = $call('GET', "/supply/orders/{$newPo}", null, $access);
check($x2d['data']['order'] === null && $x2d['data']['can_receive'] && $x2d['data']['receive_mode'] === 'invoice' && $s === 200 && $newPo > 0
    && $npo['data']['status'] === 'received' && $npo['data']['supplier']['id'] === 60 && $npo['data']['lines'][0]['raw_material_id'] === 900
    && $npo['data']['lines'][0]['received_qty'] == 25000 && abs($npo['data']['lines'][0]['last_price'] - 0.004) < 1e-9 && !$xr['data']['can_receive'],
    'invoice without order: quantities into stock through a received order created from the invoice');
[$s, $list] = $call('GET', '/supply/invoices?status=all', null, $access);
$states = array_column(array_map(fn($i) => ['id' => $i['id'], 'state' => $i['control']['state']], $list['data']['invoices'] ?? []), 'state', 'id');
check($s === 200 && ($states[$invId] ?? null) === 'gaps', 'invoice list with the control state of each invoice');
// Rodzaj faktury (27/10/2026) : lista usług i odrzuconych, klasyfikacja przez API, Finanse tylko dla dyrekcji / administratora.
[$s, $sl] = $call('GET', '/supply/invoices?kind=service', null, $access);
[$s2, $bad] = $call('GET', '/supply/invoices?kind=x', null, $access);
check($s === 200 && $sl['data']['kind'] === 'service' && isset($sl['data']['counts']['rejected'], $sl['data']['kpi']['services_suspected']) && $s2 === 422, 'invoice list by kind (goods, service, rejected)');
[$s, $cl] = $call('POST', "/supply/invoices/{$x2['data']['id']}/classify", ['action' => 'service', 'cost_category' => 'fixed:OTHER'], $access);
check($s === 409 && $cl['description'] === 'INVOICE_PROCESSED', 'invoice with a received order stays in supply');
[$s] = $call('GET', '/finance/workspace', null, $access);
[$s2, $fw] = $call('GET', '/finance/workspace', null, $direction['data']['access_token']);
[$s3, $fm] = $call('GET', '/finance/services?month=' . date('Y-m'), null, $direction['data']['access_token']);
[$s4] = $call('GET', '/finance/services?month=2999-01', null, $direction['data']['access_token']);
[$s5] = $call('GET', '/supply/supplier-rules', null, $access);
check($s === 403 && $s2 === 200 && isset($fw['data']['map'], $fw['data']['price_ups'], $fw['data']['validate']) && $s3 === 200 && $fm['data']['month'] === date('Y-m') && $s4 === 422 && $s5 === 200,
    'Finanse: direction yes, production manager no ; month view ; supplier rules');
[$s, $maps] = $call('GET', '/supply/mappings', null, $access);
$m = array_column($maps['data']['mappings'] ?? [], null, 'raw_material_id')[900] ?? null;
check($s === 200 && $m && $m['supplier_name'] === 'MĄKA PSZENNA T-65 WOREK 25KG' && $m['factor'] == 25000 && $m['supplier'] === 'Młyn test', 'mappings listed: supplier name → our material');
[$s] = $call('DELETE', "/supply/mappings/{$m['id']}", null, $access);
[$s2] = $call('DELETE', "/supply/mappings/{$m['id']}", null, $access);
check($s === 200 && $s2 === 404, 'mapping deleted');
[$s] = $call('DELETE', "/supply/invoices/{$invId}", null, $access);
check($s === 409, 'a closed invoice is not deleted');
[$s, $b] = $call('DELETE', "/supply/invoices/{$x2['data']['id']}", null, $access);
check($s === 200 && $b['data']['deleted'], 'open invoice deleted');

// --- Plan zespołów (druk i tablet) : kalendarz, produkcja, dostawy surowców potrzebnych zespołowi
[$s, $ts] = $call('GET', "/planning/team-sheet?date={$today}", null, $access);
$withCroissant = array_values(array_filter($ts['data']['teams'] ?? [], fn($t) => in_array($croissant, array_column($t['products'], 'item_id'), true)));
$team = $withCroissant[0] ?? null;
$blocksSorted = $team && array_reduce($team['days'], fn($ok, $d) => $ok && array_map(fn($b) => $b['time'] ?? '99:99', $d['blocks']) === array_values(array_map(fn($b) => $b['time'] ?? '99:99', $d['blocks'])), true);
check($s === 200 && $ts['data']['days'] && $team && count($team['days']) === count($ts['data']['days']) && $blocksSorted
    // [386] « proposed » : reste réparti par calcul (en italique), pas un bloc posé sur le tableau de la semaine.
    && array_sum(array_map(fn($d) => count($d['blocks']), $team['days'])) === array_sum(array_map(fn($p) => count(array_filter($p['days'], fn($d) => $d['quantity'] - ($d['proposed'] ?? 0) > 0.001)), $team['products'])),
    'team sheet: teams producing this week, a calendar of the production days with the blocks of the week board, product table');
check(!array_filter($team['products'], fn($r) => abs($r['quantity'] - array_sum(array_column($r['days'], 'quantity')) - $r['unassigned_qty']) > 0.01 || !array_key_exists('need', $r)
        || abs($r['direct'] + $r['stock'] - $r['quantity']) > 0.01),
    'team sheet total = what lies on the days + what waits (weekly need given apart)');
// Dostawa mąki w tygodniu : zespół croissanta jej potrzebuje (receptura) — na liście i w kalendarzu dnia.
$deliveryDay = $ts['data']['days'][1]['date'];
$pdo->exec("UPDATE n_po SET delivery_date = '{$deliveryDay}' WHERE id = {$flourPo['id']}");
[$s, $ts] = $call('GET', "/planning/team-sheet?date={$today}&group_id={$team['id']}", null, $access);
$t1 = $ts['data']['teams'][0] ?? null;
$flourLine = null;
foreach ($t1['deliveries'] ?? [] as $o) foreach ($o['lines'] as $l) if ($o['order_id'] === $flourPo['id'] && $l['material_id'] === 900) $flourLine = $l + ['supplier' => $o['supplier']];
$dayDeliveries = array_column(array_column($t1['days'] ?? [], null, 'date')[$deliveryDay]['deliveries'] ?? [], 'supplier');
check($s === 200 && count($ts['data']['teams']) === 1 && $t1['id'] === $team['id'] && $flourLine && $flourLine['need'] > 0 && $flourLine['unit'] === 'kg' && $flourLine['factor'] === 1000
    && $flourLine['quantity'] == 50000 && in_array('Młyn test', $dayDeliveries, true),
    'flour delivered this week: listed for the croissant team (need of the week, products) and on the delivery day of the calendar');
$others = array_filter($ts['data']['groups'], fn($g) => $g['id'] !== $team['id']);
if ($others) {
    [$s, $o] = $call('GET', '/planning/team-sheet?date=' . $today . '&group_id=' . array_values($others)[0]['id'], null, $access);
    check($s === 200 && count($o['data']['teams']) === 1 && !array_filter($o['data']['teams'][0]['deliveries'], fn($d) => $d['order_id'] === $flourPo['id'] && !array_filter($d['lines'], fn($l) => $l['need'] > 0)),
        'a team only sees the deliveries it needs');
}
[$s] = $call('GET', "/planning/team-sheet?date={$today}&group_id=999999", null, $access);
[$s2, $b] = $call('GET', "/planning/team-sheet?date={$today}&group_id=abc", null, $access);
check($s === 404 && $s2 === 422 && $codes($b) === ['group_id:NOT_INTEGER'], 'unknown team → 404, invalid id → 422');
[$s, $pdf] = $call('GET', "/planning/team-sheet/pdf?date={$today}", null, $access);
$bin = base64_decode($pdf['data']['content_base64'] ?? '');
check($s === 200 && str_starts_with($bin, '%PDF') && preg_match('/^plan_zespolow_\d{4}-\d{2}-\d{2}\.pdf$/', $pdf['data']['filename']) && substr_count($bin, '/Type /Page') - substr_count($bin, '/Type /Pages') >= count($ts['data']['teams']),
    'team sheet PDF: A4 pages, one team per page');
// Tablet : plan zespołu tabletu bez identyfikacji osoby (tablet sparowany na nowo — stary token odwołany wyżej).
[, $pair2] = $call('POST', '/kiosk/pair', ['code' => $re['data']['pairing_code']]);
$device = $pair2['data']['device_token'];
[$s, $kw] = $kiosk('GET', "/kiosk/week?date={$today}", null, $device);
check($s === 200 && count($kw['data']['teams']) === 1 && $kw['data']['teams'][0]['id'] === 1, 'tablet: week plan of its own team (device token only)');
$pdo->exec("UPDATE n_prod_device SET id_group = NULL WHERE id = {$dev['data']['id']}");
[$s, $b] = $kiosk('GET', '/kiosk/week', null, $device);
$pdo->exec("UPDATE n_prod_device SET id_group = 1 WHERE id = {$dev['data']['id']}");
[$s2] = $kiosk('GET', '/kiosk/week', null, 'bad-token');
check($s === 409 && $b['description'] === 'DEVICE_WITHOUT_GROUP' && $s2 === 401, 'tablet without team → 409 ; unknown tablet → 401');

// --- Faktury jednym kliknięciem : « Przypisz wszystkie », « Zatwierdź fakturę », automat przy imporcie, « Zatwierdź gotowe », historia cen za kg
$price900 = $pdo->query('SELECT price_per_unit, id_current_supplier FROM raw_material WHERE id = 900')->fetch();
$pdo->exec('UPDATE raw_material SET price_per_unit = 0.002 WHERE id = 900');
// Zamówienie utworzone z usuniętej faktury (wyżej) : nie jest kandydatem do powiązania.
$pdo->exec("UPDATE n_po SET status = 'cancelled' WHERE id = {$newPo}");
[$s, $q1] = $call('POST', '/supply/invoices/upload', ['filename' => 'FV-1200.xml', 'content_base64' => base64_encode($fa('FV/1200/10/2026', 2))], $access);
$q1id = $q1['data']['id'] ?? 0;
$q1line = $q1['data']['lines'][0] ?? null;
check($s === 201 && $q1line && $q1line['material'] === null && $q1['data']['ready']['ok'] === false && $q1['data']['ready']['blockers'] === ['unmapped']
    && $q1['data']['auto_processed'] === null && ($q1line['suggestions'][0]['factor'] ?? 0) == 25000, 'new supplier name: not ready (line to map), factor read in the name « WOREK 25KG »');
[$s, $b] = $call('POST', "/supply/invoices/{$q1id}/process", [], $access);
check($s === 422 && $b['description'] === 'INVOICE_UNMAPPED' && str_contains($b['message'], '1 poz.'), 'process refused while a line is not mapped');
[$s, $b] = $call('PUT', "/supply/invoices/{$q1id}/map", ['lines' => [['line_id' => $q1line['id'], 'raw_material_id' => 999999]]], $access);
check($s === 422 && $codes($b) === ['lines.0.raw_material_id:REFERENCE_NOT_FOUND'], 'map all: unknown material refused');
[$s, $q1] = $call('PUT', "/supply/invoices/{$q1id}/map", ['lines' => [['line_id' => $q1line['id'], 'raw_material_id' => 900]]], $access);
$c1 = $q1['data']['lines'][0]['control'] ?? [];
$up1 = $q1['data']['price_ups'][0] ?? [];
check($s === 200 && $q1['data']['lines'][0]['factor'] == 25000 && in_array('price_jump', $c1['flags'], true) && in_array('price_up', $c1['flags'], true)
    && $q1['data']['ready']['warnings'] === ['price_jump'] && $q1['data']['ready']['blockers'] === ['price_up'] && $q1['data']['ready']['price_ups'] === 1
    && $q1['data']['control']['price_jumps'] === 1 && $q1['data']['control']['price_ups'] === 1 && (int) $pdo->query("SELECT COUNT(*) FROM n_inv_mapping WHERE supplier_key = 'nip:5260250274' AND id_raw_material = 900")->fetchColumn() === 1
    && ($up1['raw_material_id'] ?? 0) === 900 && abs($up1['base_price'] - 0.002) < 1e-9 && abs($up1['new_price'] - 0.004) < 1e-9 && $up1['change_pct'] == 100 && $up1['extra'] == 100
    && $up1['unit'] === 'kg' && is_int($up1['recipes']) && $up1['decision'] === null,
    'map all: factor from the name (2 bags = 50 kg), remembered ; 4 zł/kg vs 2 zł/kg (base price of the recipes) → price increase to validate (+100 %, +100 zł on this invoice)');
[$s, $b] = $call('POST', "/supply/invoices/{$q1id}/process", [], $access);
[$s2, $b2] = $call('POST', "/supply/invoices/{$q1id}/process", ['force' => true], $access);
[$s3, $b3] = $call('POST', "/supply/invoices/{$q1id}/prices", [], $access);
check($s === 409 && $b['description'] === 'INVOICE_PRICE_UP_PENDING' && $s2 === 409 && $b2['description'] === 'INVOICE_PRICE_UP_PENDING' && $s3 === 409 && $b3['description'] === 'INVOICE_PRICE_UP_PENDING'
    && abs((float) $pdo->query('SELECT price_per_unit FROM raw_material WHERE id = 900')->fetchColumn() - 0.002) < 1e-9,
    'price above the base price: neither « Zatwierdź fakturę » (even confirmed) nor the price import before a decision — base price unchanged');
[$s, $b] = $call('POST', "/supply/invoices/{$q1id}/price-decisions", ['decision' => 'maybe'], $access);
[$s2, $b2] = $call('POST', "/supply/invoices/{$q1id}/price-decisions", ['decision' => 'accept', 'raw_material_ids' => [902]], $access);
check($s === 422 && $codes($b) === ['decision:INVALID_CHOICE'] && $s2 === 422 && $codes($b2) === ['raw_material_ids:INVALID_CHOICE'], 'price decision: accept or keep, only for a material priced above its base');
[$s, $q1] = $call('POST', "/supply/invoices/{$q1id}/price-decisions", ['decision' => 'accept'], $access);
$c1 = $q1['data']['lines'][0]['control'] ?? [];
check($s === 200 && $q1['data']['decided'] === 1 && $q1['data']['price_ups'][0]['decision'] === 'accept' && $q1['data']['price_ups'][0]['decided_by'] !== null
    && in_array('price_up_accept', $c1['flags'], true) && !in_array('price_jump', $c1['flags'], true) && $q1['data']['ready']['ok'] === true
    && $pdo->query("SELECT CONCAT(price_decision, ':', price_ok_by) FROM n_inv_line WHERE id_inv = {$q1id}")->fetchColumn() === 'accept:1'
    && (int) $pdo->query("SELECT COUNT(*) FROM n_prod_audit_log WHERE action = 'price_decision' AND entity_id = {$q1id}")->fetchColumn() === 1,
    'new base price accepted (who, when, audited): the invoice is ready, the checked increase is no longer a « price jump »');
$stock900 = (float) $pdo->query('SELECT COALESCE(SUM(r.quantity), 0) FROM n_po_receipt r JOIN n_po_line l ON l.id = r.id_po_line WHERE l.id_raw_material = 900')->fetchColumn();
[$s, $q1] = $call('POST', "/supply/invoices/{$q1id}/process", [], $access);
$received = (float) $pdo->query('SELECT COALESCE(SUM(r.quantity), 0) FROM n_po_receipt r JOIN n_po_line l ON l.id = r.id_po_line WHERE l.id_raw_material = 900')->fetchColumn() - $stock900;
check($s === 200 && $q1['data']['status'] === 'accepted' && $q1['data']['processed'] === ['prices' => 1, 'prices_skipped' => [], 'prices_kept' => [], 'prices_held' => [], 'stock' => true, 'stock_skipped' => null, 'accepted' => true]
    && abs((float) $pdo->query('SELECT price_per_unit FROM raw_material WHERE id = 900')->fetchColumn() - 0.004) < 1e-9 && abs($received - 50000) < 0.01
    && $q1['data']['order']['status'] === 'received' && $q1['data']['ready'] === null,
    'Zatwierdź fakturę (after the price decision): price 4 zł/kg into the file, 50 kg into stock (received order created), invoice accepted — one click');
[$s, $q2] = $call('POST', '/supply/invoices/upload', ['filename' => 'FV-1201.xml', 'content_base64' => base64_encode($fa('FV/1201/10/2026', 1))], $access);
$q2id = $q2['data']['id'] ?? 0;
check($s === 201 && $q2['data']['lines'][0]['material']['id'] === 900 && ($q2['data']['auto_processed']['prices'] ?? null) === 1 && $q2['data']['prices_imported_at'] !== null
    && $q2['data']['status'] === 'open' && $q2['data']['ready']['ok'] === true && $q2['data']['can_receive']
    && abs(($q2['data']['price_refs']['900']['previous']['price'] ?? 0) - 0.004) < 1e-9 && ($q2['data']['price_refs']['900']['previous']['supplier_id'] ?? 0) === 60,
    'fully recognised invoice: prices updated automatically on import (default), stock and acceptance left to one click ; previous price of the material shown');
$call('PATCH', '/referentiels/params/supply.invoice_auto_full', ['value' => true], $access);
[$s, $q3] = $call('POST', '/supply/invoices/upload', ['filename' => 'FV-1202.xml', 'content_base64' => base64_encode($fa('FV/1202/10/2026', 3))], $access);
$call('PATCH', '/referentiels/params/supply.invoice_auto_full', ['value' => false], $access);
check($s === 201 && $q3['data']['status'] === 'accepted' && ($q3['data']['auto_processed']['stock'] ?? false) === true && ($q3['data']['auto_processed']['accepted'] ?? false) === true
    && $q3['data']['order']['status'] === 'received', 'supply.invoice_auto_full = 1: prices, stock and acceptance automatic on import');
$call('PATCH', '/referentiels/params/supply.invoice_auto_prices', ['value' => false], $access);
[$s, $q4] = $call('POST', '/supply/invoices/upload', ['filename' => 'FV-1203.xml', 'content_base64' => base64_encode($fa('FV/1203/10/2026', 1))], $access);
$call('PATCH', '/referentiels/params/supply.invoice_auto_prices', ['value' => true], $access);
check($s === 201 && $q4['data']['auto_processed'] === null && $q4['data']['prices_imported_at'] === null && $q4['data']['ready']['ok'] === true, 'automatic prices off: invoice waits, ready');
[$s, $lst] = $call('GET', '/supply/invoices', null, $access);
$readyIds = array_column(array_filter($lst['data']['invoices'] ?? [], fn($i) => $i['ready']['ok'] ?? false), 'id');
check($s === 200 && in_array($q2id, $readyIds, true) && in_array($q4['data']['id'], $readyIds, true) && $lst['data']['auto'] === ['prices' => true, 'full' => false, 'price_alert_pct' => 15.0, 'price_up_pct' => 0.0, 'cost_max_months' => 0],
    'invoice list: ready invoices flagged, automatic mode shown');
[$s, $pr] = $call('POST', '/supply/invoices/process-ready', [], $access);
$doneIds = array_column($pr['data']['processed'] ?? [], 'id');
check($s === 200 && in_array($q2id, $doneIds, true) && in_array($q4['data']['id'], $doneIds, true) && $pr['data']['errors'] === []
    && $pdo->query("SELECT status FROM n_inv WHERE id = {$q2id}")->fetchColumn() === 'accepted', 'Zatwierdź gotowe: every ready invoice validated in one click');
[$s, $sy] = $call('POST', '/supply/invoices/ksef/sync', null, $access);
check($s === 200 && $sy['data']['found'] === 1 && $sy['data']['imported'] === [] && $sy['data']['to'] === date('Y-m-d') && $sy['data']['from'] >= date('Y-m-d', strtotime('-89 days')),
    'Pobierz nowe z KSeF: period from the last KSeF invoice, nothing new to import');
// Historia cen za kg według dostawcy
[$s, $h] = $call('GET', '/supply/materials/900/prices?months=12', null, $access);
$inv900 = array_values(array_filter($h['data']['points'] ?? [], fn($p) => $p['kind'] === 'invoice' && $p['supplier_id'] === 60));
$catInv = array_values(array_filter($h['data']['points'] ?? [], fn($p) => $p['kind'] === 'catalog' && $p['ref'] === 'invoice' && abs($p['price'] - 0.004) < 1e-9));
$sup60 = array_column($h['data']['suppliers'] ?? [], null, 'supplier_id')[60] ?? null;
check($s === 200 && $h['data']['material']['unit'] === 'kg' && $h['data']['material']['factor'] === 1000 && count($inv900) >= 4 && $catInv === []
    && $sup60 && abs($sup60['last_price'] - 0.004) < 1e-9 && $sup60['qty'] >= 175000 && ($h['data']['best']['supplier_id'] ?? 0) !== 0,
    'price history of a material: invoice points per supplier (catalog changes from invoices not counted twice), per-supplier summary, cheapest supplier');
[$s, $ov] = $call('GET', '/supply/prices', null, $access);
$r900 = array_column($ov['data']['rows'] ?? [], null, 'raw_material_id')[900] ?? null;
[$s2, $b] = $call('GET', '/supply/prices?months=7', null, $access);
[$s3] = $call('GET', '/supply/materials/999999/prices', null, $access);
check($s === 200 && $r900 && abs($r900['last']['price'] - 0.004) < 1e-9 && $r900['unit'] === 'kg' && $r900['suppliers'] >= 1 && $s2 === 422 && $codes($b) === ['months:INVALID_CHOICE'] && $s3 === 404,
    'price overview (12 months): last price per kg and supplier ; invalid period → 422, unknown material → 404');
// Podwyżka przy imporcie (KSeF, plik) : nigdy automatycznie ; « bez zmian » — cena bazowa zostaje ; tolerancja supply.invoice_price_up_pct.
$faAt = fn(string $number, int $bags, float $price) => strtr($fa($number, $bags), [
    '<P_9A>100.00</P_9A>' => '<P_9A>' . number_format($price, 2, '.', '') . '</P_9A>',
    '<P_11>' . ($bags * 100) . '.00</P_11>' => '<P_11>' . number_format($bags * $price, 2, '.', '') . '</P_11>',
    '<P_13_3>' . ($bags * 100) . '.00</P_13_3>' => '<P_13_3>' . number_format($bags * $price, 2, '.', '') . '</P_13_3>',
]);
[$s, $q5] = $call('POST', '/supply/invoices/upload', ['filename' => 'FV-1204.xml', 'content_base64' => base64_encode($faAt('FV/1204/10/2026', 1, 101.0))], $access);
$q5id = $q5['data']['id'] ?? 0;
check($s === 201 && $q5['data']['auto_processed'] === null && $q5['data']['prices_imported_at'] === null && $q5['data']['ready']['blockers'] === ['price_up']
    && $q5['data']['ready']['warnings'] === [] && abs($q5['data']['price_ups'][0]['new_price'] - 0.00404) < 1e-9 && abs((float) $pdo->query('SELECT price_per_unit FROM raw_material WHERE id = 900')->fetchColumn() - 0.004) < 1e-9,
    'recognised invoice with a small increase (+1 %): no automatic price, waits for a decision');
$queue = $container->get(\App\Services\Workshop\Supply\InvoiceService::class)->pendingPriceUps();
check(in_array($q5id, array_column($queue, 'id'), true) && !in_array($q1id, array_column($queue, 'id'), true), 'invoices with an undecided increase listed for the action queue');
[$s, $q5] = $call('POST', "/supply/invoices/{$q5id}/price-decisions", ['decision' => 'keep', 'raw_material_ids' => [900]], $access);
[$s2, $q5] = $call('POST', "/supply/invoices/{$q5id}/process", [], $access);
check($s === 200 && $s2 === 200 && $q5['data']['status'] === 'accepted' && $q5['data']['processed']['prices'] === 0 && count($q5['data']['processed']['prices_kept']) === 1
    && $q5['data']['processed']['stock'] === true && abs((float) $pdo->query('SELECT price_per_unit FROM raw_material WHERE id = 900')->fetchColumn() - 0.004) < 1e-9,
    'decision « keep »: invoice accepted and received, base price of the recipes unchanged');
[$s, $b] = $call('POST', "/supply/invoices/{$q5id}/price-decisions", ['decision' => 'accept'], $access);
check($s === 409 && $b['description'] === 'INVOICE_CLOSED', 'no price decision on a closed invoice');
$call('PATCH', '/referentiels/params/supply.invoice_price_up_pct', ['value' => 2], $access);
[$s, $q6] = $call('POST', '/supply/invoices/upload', ['filename' => 'FV-1205.xml', 'content_base64' => base64_encode($faAt('FV/1205/10/2026', 1, 101.0))], $access);
[$s2, $q7] = $call('POST', '/supply/invoices/upload', ['filename' => 'FV-1206.xml', 'content_base64' => base64_encode($faAt('FV/1206/10/2026', 1, 106.0))], $access);
$call('PATCH', '/referentiels/params/supply.invoice_price_up_pct', ['value' => 0], $access);
check($s === 201 && ($q6['data']['auto_processed']['prices'] ?? null) === 1 && $s2 === 201 && $q7['data']['auto_processed'] === null && $q7['data']['ready']['blockers'] === ['price_up'],
    'supply.invoice_price_up_pct = 2: +1 % passes automatically (new base 4,04 zł/kg), +5 % waits for a decision');
// Nowe przypisanie / przelicznik : decyzja kasowana.
$q7line = $q7['data']['lines'][0]['id'];
$call('POST', "/supply/invoices/{$q7['data']['id']}/price-decisions", ['decision' => 'accept'], $access);
[$s, $q7] = $call('PUT', "/supply/invoices/{$q7['data']['id']}/lines/{$q7line}/map", ['raw_material_id' => 900, 'factor' => 25000, 'remember' => false], $access);
check($s === 200 && $q7['data']['price_ups'][0]['decision'] === null && $q7['data']['ready']['blockers'] === ['price_up'], 'a new mapping or factor cancels the price decision');
$call('DELETE', "/supply/invoices/{$q7['data']['id']}", null, $access);
// Koszt receptur po najwyższej zatwierdzonej cenie : niższa cena nie obniża ceny bazowej (młodszej niż prices.cost_max_months).
$base900 = fn() => (float) $pdo->query('SELECT price_per_unit FROM raw_material WHERE id = 900')->fetchColumn();
$log900 = fn() => (int) $pdo->query('SELECT COUNT(*) FROM raw_material_price_changelog WHERE id_raw_material = 900')->fetchColumn();
$logs = $log900();
[$s, $q8] = $call('POST', '/supply/invoices/upload', ['filename' => 'FV-1207.xml', 'content_base64' => base64_encode($faAt('FV/1207/10/2026', 1, 95.0))], $access);
check($s === 201 && ($q8['data']['auto_processed']['prices'] ?? null) === 0 && count($q8['data']['auto_processed']['prices_held'] ?? []) === 1 && $q8['data']['prices_imported_at'] !== null
    && abs($base900() - 0.00404) < 1e-9 && $log900() === $logs && $q8['data']['auto']['cost_max_months'] === 0,
    'lower invoice price (3,80 zł/kg): base price of the recipes stays the highest validated one (4,04 zł/kg), no change logged');
$pdo->exec("UPDATE raw_material_price_changelog SET timestamp = timestamp - INTERVAL 13 MONTH WHERE id_raw_material = 900");
[$s, $q8b] = $call('POST', '/supply/invoices/upload', ['filename' => 'FV-1209.xml', 'content_base64' => base64_encode($faAt('FV/1209/10/2026', 1, 93.0))], $access);
check(count($q8b['data']['auto_processed']['prices_held'] ?? []) === 1 && abs($base900() - 0.00404) < 1e-9, 'prices.cost_max_months = 0 (default): even an old base price is never lowered automatically');
$call('PATCH', '/referentiels/params/prices.cost_max_months', ['value' => 12], $access);
$pdo->exec("UPDATE n_inv SET issue_date = issue_date - INTERVAL 13 MONTH WHERE id <> {$q8['data']['id']} AND id IN (SELECT id_inv FROM n_inv_line WHERE id_raw_material = 900)");
[$s, $q9] = $call('POST', '/supply/invoices/upload', ['filename' => 'FV-1208.xml', 'content_base64' => base64_encode($faAt('FV/1208/10/2026', 1, 94.0))], $access);
$call('PATCH', '/referentiels/params/prices.cost_max_months', ['value' => 0], $access);
check($s === 201 && ($q9['data']['auto_processed']['prices'] ?? null) === 1 && abs($base900() - 0.0038) < 1e-9 && $log900() === $logs + 1,
    'prices.cost_max_months = 12 and a base price older than 12 months: a lower price brings it down to the highest validated price of the period (3,80 zł/kg, not the latest 3,76)');
// Faktura korygująca (KSeF KOR) : linia « przed korektą » to nie zakup — bez cen, bez historii cen, bez stanu.
$kor = '<?xml version="1.0" encoding="UTF-8"?><Faktura xmlns="http://crd.gov.pl/wzor/2025/06/25/13775/"><Podmiot1><DaneIdentyfikacyjne><NIP>5260250274</NIP><Nazwa>Młyn test Sp. z o.o.</Nazwa></DaneIdentyfikacyjne></Podmiot1>'
    . '<Fa><KodWaluty>PLN</KodWaluty><P_1>2026-10-22</P_1><P_2>KOR/1/10/2026</P_2><P_13_3>-120.00</P_13_3><P_15>-126.00</P_15><RodzajFaktury>KOR</RodzajFaktury>'
    . '<FaWiersz><NrWierszaFa>1</NrWierszaFa><P_7>MĄKA PSZENNA T-65 WOREK 25KG</P_7><P_8A>szt</P_8A><P_8B>1</P_8B><P_9A>120.00</P_9A><P_11>120.00</P_11><P_12>5</P_12><StanPrzed>1</StanPrzed></FaWiersz>'
    . '<FaWiersz><NrWierszaFa>2</NrWierszaFa><P_7>MĄKA PSZENNA T-65 WOREK 25KG</P_7><P_8A>szt</P_8A><P_8B>0</P_8B><P_9A>120.00</P_9A><P_11>0.00</P_11><P_12>5</P_12></FaWiersz></Fa></Faktura>';
$baseBefore = $base900();
[$s, $k] = $call('POST', '/supply/invoices/upload', ['filename' => 'KOR-1.xml', 'content_base64' => base64_encode($kor)], $access);
$kid = $k['data']['id'] ?? 0;
check($s === 201 && $k['data']['is_correction'] === true && $k['data']['price_ups'] === [] && in_array('correction', $k['data']['ready']['warnings'], true) && $k['data']['auto_processed'] === null
    && $k['data']['can_receive'] === false && $k['data']['can_import_prices'] === false, 'correction invoice (KOR): recognised, no price increase to validate, never processed automatically');
[$s, $b] = $call('POST', "/supply/invoices/{$kid}/prices", [], $access);
[$s2, $b2] = $call('POST', "/supply/invoices/{$kid}/receive", null, $access);
[$s3, $k] = $call('POST', "/supply/invoices/{$kid}/process", ['force' => true], $access);
[, $h] = $call('GET', '/supply/materials/900/prices?months=12', null, $access);
check($s === 409 && $b['description'] === 'INVOICE_CORRECTION' && $s2 === 409 && $b2['description'] === 'INVOICE_CORRECTION' && $s3 === 200 && $k['data']['status'] === 'accepted'
    && $k['data']['processed']['prices'] === 0 && $k['data']['processed']['stock'] === false && abs($base900() - $baseBefore) < 1e-9
    && !array_filter($h['data']['points'] ?? [], fn($p) => ($p['ref'] ?? '') === 'KOR/1/10/2026'),
    'correction invoice: accepted after confirmation, base price, price history and stock unchanged');
$pdo->prepare('UPDATE raw_material SET price_per_unit = ?, id_current_supplier = ? WHERE id = 900')->execute([$price900['price_per_unit'], $price900['id_current_supplier']]);

// Journal, en-têtes, JSON invalide, OpenAPI public
check((int) $pdo->query("SELECT COUNT(*) FROM n_prod_audit_log WHERE id_user = 1")->fetchColumn() >= 8, 'every write is audited');
[$s, $b] = $call('POST', '/referentiels/groups', null, $access);
$request = Request::create('/api/v1/production/referentiels/groups', 'POST', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $access, 'CONTENT_TYPE' => 'application/json'], '{bad');
$response = $kernel->handle($request, '/api/v1/production/referentiels/groups');
check($response->getStatusCode() === 400 && $response->headers->has('X-Request-Id'), 'invalid JSON → 400 with a request id');
$request = Request::create('/api/v1/production/referentiels/groups', 'GET', [], [], [], ['HTTP_X_ACCESS_TOKEN' => $access]);
check($kernel->handle($request, '/api/v1/production/referentiels/groups')->getStatusCode() === 200, 'X-Access-Token works behind Basic Auth');
// --- Jednostka surowca z formularza przypisania faktury (27/10/2026) : g → szt z wagą sztuki, bez wagi, kg ↔ g bez zmiany
$pdo->exec("INSERT INTO unit (id, name) VALUES (3, 'ml') ON DUPLICATE KEY UPDATE name = name");
$pdo->exec("INSERT INTO raw_material (id, name, id_unit, id_current_supplier, package_size_in_base_unit, price_per_unit, packaging_unit_weight_g)
            VALUES (930, 'Blacha papierowa test', 1, 61, 80, 0.0375, 80), (931, 'Folia test', 1, NULL, 500, 0.01, NULL)");
$pdo->exec("INSERT INTO n_inv_mapping (supplier_key, id_supplier, name_norm, unit_norm, supplier_name, supplier_unit, id_raw_material, factor, created_by)
            VALUES ('nip:test-unit', 61, 'tacka papierowa', 'op', 'TACKA PAPIEROWA', 'OP', 930, 4000, 1)");
[$s, $b] = $call('PATCH', '/supply/materials/930/unit', ['unit' => 'kg'], $access);
check($s === 200 && $b['data']['changed'] === false && $b['data']['base_unit'] === 'g', 'kg on a gram material: display scale only, nothing changed');
[$s, $b] = $call('PATCH', '/supply/materials/930/unit', ['unit' => 'szt'], $access);
$rm = $pdo->query("SELECT u.name AS unit, rm.package_size_in_base_unit AS pk, rm.price_per_unit AS p FROM raw_material rm JOIN unit u ON u.id = rm.id_unit WHERE rm.id = 930")->fetch();
check($s === 200 && $b['data']['changed'] && $b['data']['converted'] && $b['data']['base_unit'] === 'szt' && $rm['unit'] === 'szt'
    && (int) $rm['pk'] === 1 && abs((float) $rm['p'] - 3.0) < 1e-6 && abs($b['data']['ratio'] - 1 / 80) < 1e-6,
    'g → szt with the piece weight: material card updated, 0.0375 zł/g × 80 g = 3 zł/szt, package 80 g = 1 szt');
check(abs((float) $pdo->query("SELECT factor FROM n_inv_mapping WHERE id_raw_material = 930")->fetchColumn() - 50) < 1e-6, 'remembered invoice factor converted (4000 g → 50 szt)');
check($pdo->query("SELECT source FROM raw_material_price_changelog WHERE id_raw_material = 930 ORDER BY id DESC LIMIT 1")->fetchColumn() === 'unit', 'unit change written to the price history (source unit)');
[$s, $b] = $call('PATCH', '/supply/materials/931/unit', ['unit' => 'szt'], $access);
$rm = $pdo->query("SELECT u.name AS unit, rm.package_size_in_base_unit AS pk, rm.price_per_unit AS p FROM raw_material rm JOIN unit u ON u.id = rm.id_unit WHERE rm.id = 931")->fetch();
check($s === 200 && $b['data']['changed'] && !$b['data']['converted'] && $rm['unit'] === 'szt' && (int) $rm['pk'] === 500 && abs((float) $rm['p'] - 0.01) < 1e-9,
    'without piece weight: unit changed, numbers kept (converted = false, price to check)');
[$s, $b] = $call('PATCH', '/supply/materials/931/unit', ['unit' => 'tona'], $access);
check($s === 422, 'unknown unit refused');
[$s] = $call('PATCH', '/supply/materials/999999/unit', ['unit' => 'szt'], $access);
check($s === 404, 'unknown material');

[$s, $b] = $call('GET', '/openapi.json');
check($s === 200 && $b['openapi'] === '3.0.3', 'OpenAPI is public');

$pdo->exec("DROP DATABASE {$testDb}");
echo "tfb_api_test: OK\n";

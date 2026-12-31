<?php
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

// Journal d'une commande : qui a fait la modification. Un compte sans nom affiché (Administrator) n'est plus
// montré « System / API » : son identifiant de connexion, sinon « Użytkownik #id ». « System / API » = aucun utilisateur.
$ok = true;
$check = static function (bool $cond, string $label) use (&$ok): void { echo ($cond ? 'ok   ' : 'FAIL ') . $label . "\n"; $ok = $ok && $cond; };

define('ROOT', '/erp');
$changelog = [
    ['created_at' => '2026-12-27 20:03:00', 'id_user' => 7, 'displayed_name' => '', 'user_name' => '', 'user_surname' => '', 'user_login' => 'admin',
        'action_type' => 'update', 'source' => 'web', 'changed_fields' => null],
    ['created_at' => '2026-12-27 20:04:00', 'id_user' => 9, 'displayed_name' => null, 'user_name' => null, 'user_surname' => null, 'user_login' => null,
        'action_type' => 'update', 'source' => 'web', 'changed_fields' => null],
    ['created_at' => '2026-12-26 10:30:00', 'id_user' => null, 'displayed_name' => null, 'user_name' => null, 'user_surname' => null, 'user_login' => null,
        'action_type' => 'create', 'source' => 'api', 'changed_fields' => null],
    ['created_at' => '2026-12-26 12:04:00', 'id_user' => 3, 'displayed_name' => 'Ola', 'user_name' => 'Aleksandra', 'user_surname' => 'K', 'user_login' => 'ola',
        'action_type' => 'update', 'source' => 'web', 'changed_fields' => null],
];
$row = ['id' => 1572, 'company' => 'Klient testowy', 'name' => '', 'surname' => ''];
$order = $row;
$view = new class { public function view(string $name): void {} };
$file = __DIR__ . '/../App/Views/client/order/changelog.view.php';
$render = function () use ($file, $changelog, $row, $order) { ob_start(); include $file; return (string) ob_get_clean(); };
$html = \Closure::bind($render, $view, get_class($view))();
$rows = preg_split('~<tr>~', $html);
$cell = static fn(string $date): string => trim(strip_tags(preg_replace('~^.*?</td>\s*<td>(.*?)</td>.*$~s', '$1', (string) current(array_filter($rows, fn($r) => str_contains($r, $date))))));
$check($cell('2026-12-27 20:03:00') === 'admin', 'compte sans nom : identifiant de connexion');
$check($cell('2026-12-27 20:04:00') === 'Użytkownik #9', 'utilisateur introuvable : son numéro');
$check($cell('2026-12-26 10:30:00') === 'System / API', 'sans utilisateur : System / API');
$check($cell('2026-12-26 12:04:00') === 'Ola', 'nom affiché en premier');
$src = (string) file_get_contents(__DIR__ . '/../App/Repositories/Client/Order/OrderChangelogRepository.php');
$check(str_contains($src, 'u.login         AS user_login'), 'le journal lit l\'identifiant de connexion');
echo 'order_changelog_user_test: ' . ($ok ? 'OK' : 'ECHEC') . "\n";
exit($ok ? 0 : 1);

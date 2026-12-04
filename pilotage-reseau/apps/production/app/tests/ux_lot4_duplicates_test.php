<?php
/**
 * [453] Audit UX du 04.12.2026, lot 4 (pages en double, doublons stricts sans changement de droit) : /kiosk, /office et
 * /driver appelaient la même méthode que /tablet/production, /tablet/office et /tablet/driver → redirection (requête
 * conservée par App) ; /kiosk/scan (sans équivalent) reste une page.
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Core\Web\PageAccess;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$all = FastRoute\simpleDispatcher(require __DIR__ . '/../App/Core/Routes/routes.php');
$handler = fn(string $path) => ($r = $all->dispatch('GET', $path))[0] === FastRoute\Dispatcher::FOUND ? $r[1] : null;
foreach (['/kiosk' => '/tablet/production', '/office' => '/tablet/office', '/driver' => '/tablet/driver'] as $old => $new) {
    $check(($handler($old)['redirect'] ?? null) === $new && isset($handler($new)['method']) && PageAccess::keyFor($old) === PageAccess::keyFor($new), "{$old} → {$new} (same right)");
}
$check(($handler('/kiosk/scan')['method'] ?? null) === 'kioskScan', '/kiosk/scan stays a page');
echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);

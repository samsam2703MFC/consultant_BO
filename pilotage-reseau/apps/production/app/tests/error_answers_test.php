<?php
declare(strict_types=1);
/*
 * Réponses d'erreur : BaseController::handleAction ne renvoie jamais de trace, ses appelants voient un échec comme un échec,
 * et une exception non prévue (App) donne une phrase avec un numéro, le détail restant dans le journal du serveur.
 *   php tests/error_answers_test.php
 * Partie HTTP : ERP servi par php -S contre la base erp_error_answers_test (recréée puis supprimée).
 */
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/support/http_erp.php';

use App\Core\Web\BaseController;
use App\Exceptions\CustomException;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };

$log = tempnam(sys_get_temp_dir(), 'erp_err_');
ini_set('log_errors', '1');
ini_set('error_log', $log);

$c = new class extends BaseController {
    public function run(callable $f): array { return $this->handleAction($f, default: false); }
    public function file(array $r): mixed { return $this->fileError($r, 'Nie udało się utworzyć dokumentu.'); }
};

// --- handleAction
$r = $c->run(fn() => throw new RuntimeException('SQLSTATE secret detail'));
$check($r['ok'] === false && $r['code'] === 500 && $r['error'] === 'INTERNAL', 'unexpected exception : ok false, 500, short code');
$check(!str_contains(json_encode($r), 'secret detail') && !str_contains(json_encode($r), '.php') && !str_contains(json_encode($r), '#0'), 'no exception text, file or trace in the answer');
$check(preg_match('/^[0-9A-F]{8}$/', $r['reference']) === 1 && str_contains($r['message'], $r['reference']), 'the user gets a sentence with the reference');
$check(str_contains((string) file_get_contents($log), $r['reference']) && str_contains((string) file_get_contents($log), 'secret detail'), 'the server log has the full exception under the same reference');
$r = $c->run(fn() => throw new CustomException('DELETE_FAILED', 'errors', 500));
$check($r['error'] === 'DELETE_FAILED' && $r['code'] === 500 && str_starts_with($r['message'], 'Operacja nie powiodła się (DELETE_FAILED)'), 'bare code : the code is kept, the message is a sentence');
$r = $c->run(fn() => throw new CustomException('Klient ma otwarte zamówienia.', 'errors', 409));
$check($r['message'] === 'Klient ma otwarte zamówienia.' && $r['code'] === 409, 'business sentence kept as it is');
$check($c->run(fn() => throw new CustomException('X', 'errors', 7))['code'] === 400, 'an exception code that is not an HTTP status becomes 400');
$check($c->run(fn() => true) === ['ok' => true, 'code' => 200] && $c->run(fn() => ['file_string' => 'x'])['code'] === 200, 'success unchanged');

// --- appels en arrière-plan : le message est toujours là
$ok = json_decode($c->handleAjaxResponse($c->run(fn() => true), 'Zapisano', 'Nie zapisano')->getContent(), true);
$no = $c->handleAjaxResponse($c->run(fn() => false), 'Zapisano', 'Nie zapisano');
$check($ok['message'] === 'Zapisano' && json_decode($no->getContent(), true)['message'] === 'Nie zapisano' && $no->getStatusCode() === 500, 'handleAjaxResponse : message of the controller, failure is not a 200');
$pdf = $c->file($c->run(fn() => throw new CustomException('CMR_NOT_FOUND', 'errors', 404)));
$check($pdf->getStatusCode() === 404 && str_contains(json_decode($pdf->getContent(), true)['message'], 'CMR_NOT_FOUND'), 'document not produced : status and reason, not an empty PDF');

// --- plus aucun contrôleur ne prend le tableau d'échec pour un succès
$bad = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../App/Controllers', FilesystemIterator::SKIP_DOTS)) as $f) {
    if ($f->getExtension() !== 'php') continue;
    $src = (string) file_get_contents($f->getPathname());
    // Le test du résultat est dans les lignes qui suivent la fin de l'appel.
    if (!preg_match_all('/(\$\w+)\s*=\s*\$this->handleAction\(.*?default: false\);(.{0,400})/s', $src, $m, PREG_SET_ORDER)) continue;
    foreach ($m as [, $v, $after]) {
        $q = preg_quote($v, '/');
        if (preg_match('/if \(' . $q . '\)|if \(!' . $q . '\s*(\)|\|\|)|' . $q . ' === false|= ' . $q . ' \?/', explode('public function', $after)[0])) $bad[] = $f->getFilename() . ' ' . $v;
    }
}
$check($bad === [], 'no controller tests the whole result of handleAction' . ($bad ? ' : ' . implode(', ', $bad) : ''));

// --- vraies requêtes
try {
    $erp = new HttpErp('erp_error_answers_test');
} catch (Throwable $e) {
    echo "error_answers_test (HTTP): SKIPPED ({$e->getMessage()})\n";
    exit($fail ? 1 : 0);
}
$admin = $erp->user(9001, null);
$r = $erp->request('GET', '/ajax/cmr-documents/999999/document', $admin);
$check($r['status'] === 404 && str_starts_with($r['json']['message'] ?? '', 'Nie udało się utworzyć dokumentu CMR.'), 'unknown CMR, background call : 404 and a sentence (got ' . $r['status'] . ')');
$r = $erp->request('GET', '/ajax/cmr-documents/999999/document', $admin, null, ['Accept: text/html']);
$check($r['status'] === 404 && str_contains($r['body'], 'Nie udało się') && str_contains($r['body'], '</html>'), 'same link opened in the browser : ERP page');
$erp->db->exec('RENAME TABLE test_product TO test_product_x');
$r = $erp->request('POST', '/test-products/1/delete', $admin, ['x' => 1], ['X-Form: 1']);
$check(!str_contains($r['body'], 'SQLSTATE') && !str_contains($r['body'], 'Stack trace') && !str_contains($r['body'], '.php:'), 'database error on a form : no SQL, path or trace on the page (status ' . $r['status'] . ')');
$check($r['location'] === null && preg_match('/numer [0-9A-F]{8}|Operacja nie powiodła się/', $r['body']) === 1, 'the form does not go back to the list as if it had worked, it says why');
$erp->db->exec('RENAME TABLE test_product_x TO test_product');
$erp->db->exec('RENAME TABLE n_page_access TO n_page_access_x');
$r = $erp->request('GET', '/organization/access', $admin);
$check($r['status'] === 500 && preg_match('/numer ([0-9A-F]{8})/', $r['body'], $m) === 1 && !str_contains($r['body'], 'SQLSTATE'), 'page that fails : 500, sentence with a number (status ' . $r['status'] . ')');
$check(isset($m[1]) && str_contains($erp->log(), $m[1]), 'the number is in the server log');
$menu = fn(string $body) => str_contains($body, 'id="sidebar"') && str_contains($body, '</html>');
$check($menu($r['body']) && !str_contains($erp->log(), 'errors/failed : '), 'this page is an ERP page with its menu, not bare text');
$erp->db->exec('RENAME TABLE n_page_access_x TO n_page_access');
$erp->db->exec('RENAME TABLE n_margin_recalc_run TO n_margin_recalc_run_x');
$r = $erp->request('GET', '/ajax/price-wizard/costs', $admin);
$check($r['status'] === 500 && str_contains($r['json']['message'] ?? '', 'podaj administratorowi numer'), 'background call that fails : JSON with the sentence (status ' . $r['status'] . ')');
foreach (['/task-forms/999999' => 'Nie znaleziono protokołu.', '/purchasing/tenders/999999' => 'Nie znaleziono zapytania ofertowego.', '/test-products/999999/tablet' => 'Nie znaleziono produktu testowego.'] as $path => $text) {
    $r = $erp->request('GET', $path, $admin);
    $check($r['status'] === 404 && $menu($r['body']) && str_contains($r['body'], $text) && !str_contains($r['body'], 'błąd ERP'), "{$path} : 404, the real reason, the menu (status {$r['status']})");
}
$r = $erp->request('GET', '/nie-ma-takiej/strony', $admin);
$check($r['status'] === 404 && $r['location'] === null && $menu($r['body']) && str_contains($r['body'], 'Tej strony nie ma.'), 'unknown address : « not found » page with the menu, not the start page');
$r = $erp->request('GET', '/assets/brak.png', $admin);
$check($r['status'] === 404 && !str_contains($r['body'], '<html'), 'missing file : short 404');
$erp->db->exec('UPDATE final_product SET id_recipe = NULL');
$r = $erp->request('GET', '/ajax/recipes/final-recipes/costs/csv', $admin, null, ['Accept: text/csv']);
$check($r['status'] === 404 && ($r['json']['message'] ?? '') === 'Brak receptur z kosztami do eksportu.', 'coûts des recettes sans aucune recette : 404 et la raison (got ' . $r['status'] . ')');
// --- adres zapamiętany przed zalogowaniem : tylko strona, która istnieje
$erp->db->prepare('UPDATE user SET password = ? WHERE id = 9001')->execute([App\Core\Security\Passwords::forStorage('Haslo12345')]);
foreach (['/favicon.ico' => '/home', '/apple-touch-icon.png' => '/home', '/nie-ma-takiej/strony' => '/home', '/login' => '/login', '/organization/access?x=1' => '/organization/access?x=1'] as $first => $landing) {
    preg_match('/ERPSESSID=([^;]+)/', $erp->request('GET', '/')['headers'], $m);
    $r = $erp->request('GET', $first, $m[1]);
    $check($r['status'] === 302 && parse_url((string) $r['location'], PHP_URL_PATH) === '/', "{$first} sans session : écran de connexion");
    $r = $erp->request('POST', '/', $m[1], ['login' => 'test9001', 'password' => 'Haslo12345'], ['X-Form: 1']);
    $check(str_ends_with((string) $r['location'], $landing), "{$first}, puis connexion : {$landing} (got {$r['location']})");
}
$r = $erp->request('GET', '/login', $admin);
$check($r['status'] === 302 && str_ends_with((string) $r['location'], '/home'), '/login avec session : page de départ');
$check(str_contains($erp->request('GET', '/')['body'], 'rel="icon"'), 'écran de connexion : icône déclarée');
$erp->close();
@unlink($log);
echo $fail ? "error_answers_test: {$fail} FAIL\n" : "error_answers_test: OK\n";
exit($fail ? 1 : 0);

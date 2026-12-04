<?php
/**
 * [465] « Popraw pisownię » : SpellingService et POST /ajax/spelling (contrôleur réel construit par PHP-DI).
 * - limites refusées avec un message polonais (60 champs, 20 000 caractères, clé ≤ 64, clé vide ou en double, forme) ;
 * - sans clé Anthropic : HTTP 200, ok = false, « Brak klucza Anthropic : Ustawienia › Asystent AI », aucun appel ;
 * - avec clé : corrections renvoyées, champs inchangés filtrés, correction qui change un nombre écartée (skipped),
 *   clé inconnue ignorée, champs vides jamais envoyés, espaces de début/fin conservés, réécriture trop longue écartée ;
 * - forme de la requête SDK (beta messages, json_schema strict, effort low, fallbacks, système), clé seulement dans
 *   l'en-tête ; erreurs de l'API (429, 500, refus, réponse sans JSON) → messages polonais ; rien dans le journal
 *   (ni texte ni clé).
 *
 * AUCUN APPEL RÉEL À L'API : AiSettings::$clientFactory donne le client SDK officiel branché sur un gestionnaire Guzzle
 * local (réponses fabriquées ici, requêtes enregistrées).
 *
 * Base : TFB_TEST_DSN (défaut mysql:unix_socket=/run/mysqld/mysqld.sock), TFB_TEST_USER (root), TFB_TEST_PASS (vide).
 * Base erp_spelling_test recréée vide (AiSettings lit erp_cles, n_app_secret, n_prod_param : absentes = pas de clé,
 * modèle par défaut), supprimée à la fin.
 *   php tests/spelling_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/../App/Core/functions.php';

use Anthropic\Client;
use Anthropic\RequestOptions;
use App\Controllers\Web\Ai\SpellingController;
use App\Core\Api\Workshop\WorkshopConfig;
use App\Exceptions\CustomException;
use App\Services\Ai\SpellingService as S;
use App\Services\DevCard\AiSettings;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Symfony\Component\HttpFoundation\Request;

$fail = 0;
$count = 0;
$check = function (bool $ok, string $label) use (&$fail, &$count) { $count++; echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$refused = function (mixed $input): ?CustomException {
    try {
        S::validate($input);
        return null;
    } catch (CustomException $e) {
        return $e;
    }
};

// --- Journal dans un fichier temporaire : à la fin, ni texte ni clé ne doivent y être.
$log = tempnam(sys_get_temp_dir(), 'spelling_log_');
ini_set('error_log', $log);

// --- 1. Limites (sans base, sans API).
$f = fn(int $n, string $t = 'abc') => ['fields' => array_map(fn($i) => ['key' => 'f' . $i, 'text' => $t], range(0, $n - 1))];
$check($refused($f(60)) === null, 'limite : 60 champs acceptés');
$e = $refused($f(61));
$check($e !== null && $e->getCode() === 422 && str_contains($e->getMessage(), 'najwyżej 60') && str_contains($e->getMessage(), '61'), 'limite : 61 champs refusés (422, « Za dużo pól naraz : najwyżej 60 (jest 61) »)');
$check($refused($f(2, str_repeat('ą', 10000))) === null, 'limite : 20 000 caractères au total acceptés (comptés en caractères, pas en octets)');
$e = $refused($f(2, str_repeat('a', 10000) . 'b'));
$check($e !== null && $e->getCode() === 422 && str_contains($e->getMessage(), '20 000 znaków') && str_contains($e->getMessage(), '20 002'), 'limite : 20 002 caractères refusés (« Za dużo tekstu naraz : najwyżej 20 000 znaków (jest 20 002) »)');
$check($refused(['fields' => [['key' => str_repeat('k', 64), 'text' => 'x']]]) === null, 'clé de 64 caractères acceptée');
$e = $refused(['fields' => [['key' => str_repeat('k', 65), 'text' => 'x']]]);
$check($e !== null && $e->getCode() === 422 && str_contains($e->getMessage(), 'klucz dłuższy niż 64'), 'clé de 65 caractères refusée (« klucz dłuższy niż 64 znaki »)');
$e = $refused(['fields' => [['key' => ' ', 'text' => 'x']]]);
$check($e !== null && str_contains($e->getMessage(), 'brak klucza'), 'clé vide refusée (« Pole 1 : brak klucza »)');
$e = $refused(['fields' => [['key' => 'a', 'text' => 'x'], ['key' => 'a', 'text' => 'y']]]);
$check($e !== null && str_contains($e->getMessage(), 'Pole 2 : powtórzony klucz'), 'clé en double refusée');
$e = $refused(['fields' => [['key' => 'a', 'text' => ['x']]]]);
$check($e !== null && str_contains($e->getMessage(), 'tekst musi być napisem'), 'texte non textuel refusé');
foreach ([null, 'x', [], ['fields' => 'x'], ['fields' => ['a' => ['key' => 'a', 'text' => 'x']]]] as $i => $bad) {
    $e = $refused($bad);
    $check($e !== null && str_contains($e->getMessage(), 'Nieprawidłowe dane'), 'forme refusée #' . ($i + 1) . ' (« Nieprawidłowe dane : oczekiwano listy pól »)');
}

// --- 2. Garde-fou des nombres (multiensemble).
$check(S::sameNumbers('Temperatura 16-18 °C, 4,8 l', 'Temperatura: 16-18 °C; 4,8 l'), 'nombres : même multiensemble → accepté');
$check(!S::sameNumbers('4,8 l wody', '4.8 l wody'), 'nombres : « 4,8 » → « 4.8 » refusé (écriture changée)');
$check(!S::sameNumbers('2 razy po 2 min', '2 razy po min'), 'nombres : un « 2 » en moins refusé (multiensemble, pas ensemble)');
$check(!S::sameNumbers('maks. 8 °C', 'maks. 80 °C'), 'nombres : 8 → 80 refusé');
$check(S::sameNumbers('od 10 do 20', 'do 20 od 10'), 'nombres : ordre changé, mêmes nombres → accepté');

// --- 3. Base de test vide + PHP-DI comme App/Core/bootstrap.php.
$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
$dbUser = getenv('TFB_TEST_USER') ?: 'root';
$dbPass = getenv('TFB_TEST_PASS') ?: '';
$opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
try {
    $pdo = new PDO($dsn, $dbUser, $dbPass, $opts);
} catch (PDOException $e) {
    echo "spelling_test: PARTIAL (bez bazy : {$e->getMessage()}) — {$count} checks, {$fail} FAIL\n";
    exit($fail ? 1 : 0);
}
$pdo->exec('DROP DATABASE IF EXISTS erp_spelling_test');
$pdo->exec('CREATE DATABASE erp_spelling_test CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');

// Faux serveur Anthropic.
$history = [];
$reply = null; // fn(array $body): Response
$handler = function (RequestInterface $req, array $options) use (&$history, &$reply) {
    $raw = (string) $req->getBody();
    $history[] = ['req' => $req, 'raw' => $raw, 'body' => json_decode($raw, true) ?: []];
    return Create::promiseFor($reply(end($history)['body']));
};
$msg = fn(array $content, string $stop = 'end_turn') => new Response(200, ['Content-Type' => 'application/json'], json_encode(['id' => 'msg_test', 'type' => 'message',
    'role' => 'assistant', 'model' => 'claude-opus-5-5', 'content' => $content, 'stop_reason' => $stop, 'stop_sequence' => null,
    'usage' => ['input_tokens' => 100, 'output_tokens' => 50, 'cache_read_input_tokens' => 0, 'cache_creation_input_tokens' => 0]], JSON_UNESCAPED_UNICODE));
$answer = fn(array $corrections) => $msg([['type' => 'text', 'text' => json_encode(['corrections' => $corrections], JSON_UNESCAPED_UNICODE)]]);
AiSettings::$clientFactory = fn(string $key): Client => new Client(apiKey: $key, baseUrl: 'https://api.anthropic.test',
    requestOptions: RequestOptions::with(maxRetries: 0, transporter: new \GuzzleHttp\Client(['handler' => HandlerStack::create($handler)])));
$prevKey = getenv('ANTHROPIC_API_KEY');
putenv('ANTHROPIC_API_KEY');
unset($_ENV['ANTHROPIC_API_KEY']);

$b = new DI\ContainerBuilder();
$b->addDefinitions([PDO::class => fn() => new PDO($dsn . ';dbname=erp_spelling_test;charset=utf8mb4', $dbUser, $dbPass, $opts),
    WorkshopConfig::class => new WorkshopConfig(['PRODUCTION_JWT_SECRET' => str_repeat('s', 48), 'API_BASE_URL' => 'https://erp.test'])]);
$di = $b->build();
$settings = $di->get(AiSettings::class);
$ctl = $di->get(SpellingController::class);
$body = '';
// Corps JSON (php://input est vide en CLI) : la fabrique de Symfony reçoit le corps courant.
Request::setFactory(function ($q = [], $r = [], $a = [], $c = [], $f = [], $s = [], $content = null) use (&$body) { return new Request($q, $r, $a, $c, $f, $s, $body); });
$call = function (mixed $json) use ($ctl, &$body) {
    $_SESSION['USER'] = ['id' => 7, 'login' => 'u7'];
    $body = is_string($json) ? $json : json_encode($json, JSON_UNESCAPED_UNICODE);
    $res = $ctl->check();
    unset($_SESSION['USER']);
    return [$res->getStatusCode(), json_decode((string) $res->getContent(), true)];
};

// --- 4. Sans clé : 200, ok = false, message clair, aucun appel.
$fields = ['fields' => [
    ['key' => 's2_title', 'text' => 'Wyrób ciasto 4 minut na wolnych obrotach'],
    ['key' => 's2_body', 'text' => "  Ciasto ma byc gładkie ale nie elastyczne. Temperatura ciasta po wyrobieniu 16-18 °C.\n"],
    ['key' => 's3_body', 'text' => 'Nie dopuszczaj żeby masło przebiło ciasto.'],
    ['key' => 's1_title', 'text' => 'Odważ mąkę, wodę, sól i masło do ciasta'],
    ['key' => 's4_title', 'text' => '   '],
    ['key' => 's5_body', 'text' => 'Piec 18 min w 180 °C.'],
]];
[$code, $res] = $call($fields);
$check($code === 200 && ($res['ok'] ?? null) === false && ($res['code'] ?? '') === 'no_key' && ($res['message'] ?? '') === 'Brak klucza Anthropic : Ustawienia › Asystent AI' && $history === [],
    'sans clé : HTTP 200, ok = false, « Brak klucza Anthropic : Ustawienia › Asystent AI », aucun appel');
[$code, $res] = $call(['fields' => [['key' => 'a', 'text' => '  ']]]);
$check($code === 200 && ($res['ok'] ?? null) === true && $res['corrections'] === [] && $history === [], 'seulement des champs vides : ok, aucune correction, aucun appel (même sans clé)');
[$code, $res] = $call($f(61));
$check($code === 422 && ($res['ok'] ?? null) === false && str_contains((string) ($res['message'] ?? ''), 'najwyżej 60') && $history === [], 'contrôleur : 61 champs → 422 avec le message polonais, aucun appel');
[$code, $res] = $call('{pas du json');
$check($code === 422 && str_contains((string) ($res['message'] ?? ''), 'Nieprawidłowe dane'), 'contrôleur : corps illisible → 422 « Nieprawidłowe dane »');

// --- 5. Avec clé : corrections, filtres, garde-fou.
$key = 'sk-ant-test-000000000000000000000000SPEL';
putenv('ANTHROPIC_API_KEY=' . $key);
$_ENV['ANTHROPIC_API_KEY'] = $key;
$settings->forget();
$reply = fn(array $body) => $answer([
    ['key' => 's2_title', 'corrected' => 'Wyrób ciasto 4 minuty na wolnych obrotach'],
    // ponctuation + orthographe, mais 16-18 → 16-19 : écartée par le garde-fou des nombres
    ['key' => 's2_body', 'corrected' => 'Ciasto ma być gładkie, ale nie elastyczne. Temperatura ciasta po wyrobieniu 16-19 °C.'],
    ['key' => 's3_body', 'corrected' => 'Nie dopuszczaj, żeby masło przebiło ciasto.'],
    ['key' => 's1_title', 'corrected' => 'Odważ mąkę, wodę, sól i masło do ciasta'],   // inchangé : filtré
    ['key' => 'inconnu', 'corrected' => 'Coś'],                                         // clé inconnue : ignorée
    ['key' => 's3_body', 'corrected' => 'Doublon ignoré.'],                             // deuxième fois la même clé
    ['key' => 's5_body', 'corrected' => 'Piec 18 min w 180 °C. ' . str_repeat('Dodatkowe zdanie. ', 10)], // réécriture : écartée
]);
[$code, $res] = $call($fields);
$keys = array_column($res['corrections'] ?? [], 'corrected', 'key');
$check($code === 200 && ($res['ok'] ?? null) === true && array_keys($keys) === ['s2_title', 's3_body'], 'avec clé : seulement les champs changés et sûrs (s2_title, s3_body)');
$check(($keys['s2_title'] ?? '') === 'Wyrób ciasto 4 minuty na wolnych obrotach' && ($keys['s3_body'] ?? '') === 'Nie dopuszczaj, żeby masło przebiło ciasto.', 'corrections renvoyées telles quelles');
$check(!isset($keys['s2_body']) && ($res['skipped'] ?? null) === 2, 'garde-fou : 16-18 → 16-19 écarté, réécriture trop longue écartée (skipped = 2)');
$check(!isset($keys['s1_title']) && !isset($keys['inconnu']), 'champ inchangé filtré, clé inconnue ignorée');
$check(count($history) === 1, 'un seul appel à l\'API pour tous les champs');
$h = $history[0];
$sent = $h['body'];
$user = (string) ($sent['messages'][0]['content'] ?? '');
$pola = preg_match('~<pola>\n(.*)\n</pola>~s', $user, $m) ? (json_decode($m[1], true)['pola'] ?? null) : null;
$check(is_array($pola) && array_column($pola, 'key') === ['s2_title', 's2_body', 's3_body', 's1_title', 's5_body'], 'champs vides jamais envoyés (s4_title absent), ordre gardé');
$check((string) $h['req']->getUri() === 'https://api.anthropic.test/v1/messages' && str_contains($h['req']->getHeaderLine('anthropic-beta'), 'server-side-fallback-2026-07-01'),
    'SDK : beta messages, en-tête du repli côté serveur');
$check(($sent['model'] ?? '') === AiSettings::DEFAULT_MODEL && ($sent['output_config']['effort'] ?? '') === 'low'
    && ($sent['output_config']['format']['type'] ?? '') === 'json_schema' && ($sent['output_config']['format']['schema'] ?? null) === S::schema()
    && ($sent['fallbacks'] ?? null) === 'default' && !isset($sent['thinking']) && !isset($sent['temperature']), 'requête : modèle des réglages, effort low, json_schema, fallbacks, sans thinking');
$sys = is_string($sent['system'] ?? null) ? $sent['system'] : json_encode($sent['system'] ?? '', JSON_UNESCAPED_UNICODE);
$check(str_contains($sys, 'Nigdy nie zmieniaj liczb') && str_contains($sys, 'spacja przed dwukropkiem') && str_contains($sys, '« … »') && str_contains($sys, 'Zachowaj język tekstu'),
    'consigne : nombres intouchables, style maison « : » et « … », langue gardée');
$check(!str_contains($h['raw'], $key) && ($h['req']->getHeaderLine('x-api-key') === $key || $h['req']->getHeaderLine('Authorization') === 'Bearer ' . $key), 'clé seulement dans l\'en-tête, jamais dans le corps');

// Espaces de début et de fin conservés.
$history = [];
$reply = fn(array $body) => $answer([['key' => 'a', 'corrected' => 'Ciasto ma być gładkie.']]);
[$code, $res] = $call(['fields' => [['key' => 'a', 'text' => "  Ciasto ma byc gładkie.\n"]]]);
$check(($res['corrections'][0]['corrected'] ?? null) === "  Ciasto ma być gładkie.\n", 'espaces de début et de fin de l\'original conservés');
// Correction vide : écartée.
$reply = fn(array $body) => $answer([['key' => 'a', 'corrected' => '  ']]);
[$code, $res] = $call(['fields' => [['key' => 'a', 'text' => 'Tekst']]]);
$check($code === 200 && $res['corrections'] === [] && $res['skipped'] === 1, 'correction vide écartée (skipped)');
// Rien à corriger.
$reply = fn(array $body) => $answer([]);
[$code, $res] = $call(['fields' => [['key' => 'a', 'text' => 'Tekst poprawny.']]]);
$check($code === 200 && $res === ['ok' => true, 'corrections' => [], 'skipped' => 0], 'rien à corriger : {ok: true, corrections: [], skipped: 0}');

// --- 6. Erreurs de l'API → messages polonais, codes HTTP.
$errors = [
    'HTTP 429' => [fn() => new Response(429, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"rate_limit_error","message":"slow"}}'), 429, 'Limit zapytań Anthropic'],
    'HTTP 500' => [fn() => new Response(500, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"api_error","message":"x"}}'), 502, 'chwilowo niedostępna (HTTP 500)'],
    'HTTP 401' => [fn() => new Response(401, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"authentication_error","message":"x"}}'), 502, 'odrzucił klucz API'],
    'HTTP 400' => [fn() => new Response(400, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"invalid_request_error","message":"x"}}'), 502, 'odrzucił zapytanie (400)'],
    'refus' => [fn() => $msg([], 'refusal'), 422, 'odmówił sprawdzenia'],
    'coupée' => [fn() => $msg([['type' => 'text', 'text' => '{"corr']], 'max_tokens'), 502, 'Sprawdź mniej pól'],
    'sans JSON' => [fn() => $msg([['type' => 'text', 'text' => 'To nie jest JSON.']]), 502, 'w oczekiwanym formacie'],
];
foreach ($errors as $label => [$r, $status, $needle]) {
    $reply = $r;
    [$code, $res] = $call(['fields' => [['key' => 'a', 'text' => 'Ciasto ma byc gładkie. SEKRET-TEKSTU-123']]]);
    $check($code === $status && ($res['ok'] ?? null) === false && str_contains((string) ($res['message'] ?? ''), $needle), "API {$label} → HTTP {$status}, « {$needle} »");
}

// --- 7. Journal : ni texte ni clé.
$logged = (string) @file_get_contents($log);
$check(!str_contains($logged, $key) && !str_contains($logged, 'SEKRET-TEKSTU') && !str_contains($logged, 'gładkie'), 'journal : ni la clé ni le texte (' . strlen($logged) . ' octets journalisés)');

// --- 8. Route enregistrée (POST /ajax/spelling → SpellingController::check).
$dispatcher = FastRoute\simpleDispatcher(require __DIR__ . '/../App/Core/Routes/routes.php');
$route = $dispatcher->dispatch('POST', '/ajax/spelling');
$check($route[0] === FastRoute\Dispatcher::FOUND && $route[1]['controller'] === SpellingController::class && $route[1]['method'] === 'check', 'route POST /ajax/spelling → SpellingController::check');
$check($dispatcher->dispatch('GET', '/ajax/spelling')[0] === FastRoute\Dispatcher::METHOD_NOT_ALLOWED, 'GET /ajax/spelling refusé (405)');

// --- Nettoyage.
AiSettings::$clientFactory = null;
putenv($prevKey === false ? 'ANTHROPIC_API_KEY' : 'ANTHROPIC_API_KEY=' . $prevKey);
$pdo->exec('DROP DATABASE IF EXISTS erp_spelling_test');
@unlink($log);
echo "spelling_test: " . ($fail ? "FAIL ({$fail}/{$count})" : "OK ({$count} checks)") . "\n";
exit($fail ? 1 : 0);

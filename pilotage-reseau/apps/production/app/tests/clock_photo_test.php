<?php
declare(strict_types=1);
/*
 * Photo de la tenue de travail au pointage et contrôle par l'IA (Czas pracy › Dzień) :
 *   - migration 310 rejouable (une photo désactivée par l'administrateur le reste) ;
 *   - le pointage ne dépend jamais de la photo : photo valable, absente, illisible, trop grosse, table absente ;
 *   - image chiffrée en base, lisible seulement par l'ERP ; notice (jours, IA) envoyée à la tablette ;
 *   - verdict calculé par PHP (casque, vêtement, chaussures) ; refus, réponse coupée, valeur inconnue = erreur, jamais un résultat ;
 *   - requête envoyée : image et tenue exigée, ni nom ni numéro de personne ; clé refusée = passage arrêté sans user d'essai ;
 *   - réservation (pas deux contrôles à la fois), reprises espacées, cinq essais, pas de contrôle après une décision ;
 *   - décision du responsable prioritaire, au journal ; jour validable malgré une photo à vérifier ;
 *   - images supprimées après clock.photo_days jours, résultat gardé ;
 *   - HTTP : droit « Czas pracy » exigé, sans clé 409 avec un message (jamais 500), réponse non mise en cache.
 * AUCUN APPEL RÉEL À L'API : AiSettings::$clientFactory (client officiel sur un gestionnaire Guzzle local).
 *
 *   php tests/clock_photo_test.php
 */
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/support/http_erp.php';

use Anthropic\Client;
use Anthropic\RequestOptions;
use App\Core\Api\Workshop\ApiContext;
use App\Core\Api\Workshop\Translator;
use App\Core\Api\Workshop\WorkshopConfig;
use App\Exceptions\CustomException;
use App\Repositories\Workshop\ParamRepository;
use App\Services\DevCard\AiSettings;
use App\Services\Workshop\Execution\ClockPhotoCheckService;
use App\Services\Workshop\Execution\ClockPhotoService;
use App\Services\Workshop\Execution\ClockQuestionService;
use App\Services\Workshop\Execution\ExecutionService;
use App\Services\Workshop\Migration\MigrationRunner;
use App\Services\Workshop\Time\TimeService;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

$fail = 0;
$check = function (string $label, bool $ok, mixed $got = null) use (&$fail): void {
    if (!$ok) $fail++;
    echo ($ok ? 'ok   ' : 'FAIL ') . $label . ($ok ? '' : '  → ' . mb_substr(is_string($got) ? $got : (string) json_encode($got, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), 0, 600)) . "\n";
};
$code = function (callable $fn): string {
    try { $fn(); return 'ok'; } catch (CustomException $e) { return $e->getCode() . ' ' . $e->getMessage(); }
};

$erp = new HttpErp('erp_clock_photo_test');
$db = $erp->db;
$one = fn(string $sql) => $db->query($sql)->fetchColumn();
// Base de référence sans lignes : la question de tenue comme la crée 068, sans photo encore.
$db->exec('DELETE FROM n_clock_question');
$db->exec("INSERT INTO n_clock_question (id, text_pl, text_fr, direction, required, sort_order) VALUES
    (1, 'Jestem w odzieży roboczej (czepek, fartuch, obuwie)', 'Je suis en tenue de travail', 'in', 1, 10), (2, 'Mam umyte ręce', 'Mains lavées', 'in', 1, 20)");
$sql = MigrationRunner::splitStatements((string) file_get_contents(__DIR__ . '/../migrations/tfb/310_clock_photo.sql'));
$migrate = function () use ($db, $sql): void { foreach ($sql as $s) $db->exec($s); };

// --- 1. Migration
$db->exec('DROP TABLE n_clock_photo');
$db->exec('ALTER TABLE n_clock_question DROP COLUMN photo');
$migrate();
$check('310 : photo activée pour la question de tenue seulement', $db->query('SELECT photo FROM n_clock_question ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) == [1, 0]);
$db->exec('UPDATE n_clock_question SET photo = 0');
$migrate();
$check('310 rejouée : photo désactivée par l\'administrateur, elle le reste', (int) $one('SELECT SUM(photo) FROM n_clock_question') === 0);
$db->exec('ALTER TABLE n_clock_question DROP COLUMN photo');
$db->exec("UPDATE n_clock_question SET text_pl = 'Mam na sobie strój roboczy', direction = 'both' WHERE id = 1");
$migrate();
$check('310 : question reformulée par l\'administrateur reconnue aussi', $db->query('SELECT photo FROM n_clock_question ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) == [1, 0]);
$db->exec("UPDATE n_clock_question SET text_pl = 'Jestem w odzieży roboczej (czepek, fartuch, obuwie)', direction = 'in' WHERE id = 1");
// Coupure après chaque instruction, puis reprise depuis le début : même résultat, et le choix de l'administrateur survit.
$column = fn() => $db->query("SELECT CONCAT(IS_NULLABLE, '/', COLUMN_DEFAULT) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_clock_question' AND COLUMN_NAME = 'photo'")->fetchColumn();
$wrong = [];
foreach (array_keys($sql) as $stop) {
    $db->exec('ALTER TABLE n_clock_question DROP COLUMN photo');
    foreach (array_slice($sql, 0, $stop + 1) as $s) $db->exec($s);
    $migrate();
    if ($db->query('SELECT photo FROM n_clock_question ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) != [1, 0] || $column() !== 'NO/0') $wrong[] = $stop + 1;
}
$check('310 coupée puis reprise : photo activée quand même', $wrong === [], $wrong);
// Tout libellé de l'écran photo existe sur les trois écrans (bureau : office.json ; équipe et téléphone : kiosk.json), en pl et fr.
preg_match_all("/'(photo_[a-z_]+)'/", (string) file_get_contents(__DIR__ . '/../public/assets/js/workshop/clock-questions.js'), $used);
$lost = [];
foreach (['pl', 'fr'] as $l) foreach (['kiosk', 'office'] as $f) {
    $have = json_decode((string) file_get_contents(__DIR__ . "/../public/resources/lang/ui/{$l}/{$f}.json"), true);
    foreach (array_unique($used[1]) as $k) if (!isset($have[$k])) $lost[] = "{$l}/{$f} {$k}";
}
$check('libellés de l\'écran photo présents partout', count(array_unique($used[1])) >= 14 && $lost === [], $lost);

// --- Personnes et services
$db->exec("INSERT INTO n_prod_group (id, code, name_pl, name_fr, color, sort_order, active) VALUES (901, 'T1', 'Piekarnia', 'Boulangerie', '#C17A2A', 1, 1)");
$db->exec("INSERT INTO production_employee (id, name, surname, cost, id_section) VALUES (901, 'Zdzisława', 'Tajnowska', 0, 1)");
$db->exec('INSERT INTO n_prod_employee (id, id_production_employee, active, id_primary_group) VALUES (901, 901, 1, 901)');
$db->exec("UPDATE n_prod_param SET value = '0' WHERE code LIKE 'kiosk.signature_on_clock%'");
// Même secret que le serveur de test : il doit pouvoir relire l'image.
$env = is_file(__DIR__ . '/../.env') ? parse_ini_file(__DIR__ . '/../.env', false, INI_SCANNER_RAW) : [];
$b = new DI\ContainerBuilder();
$b->addDefinitions([PDO::class => $db, WorkshopConfig::class => new WorkshopConfig(['PRODUCTION_JWT_SECRET' => (string) ($env['PRODUCTION_JWT_SECRET'] ?? '')])]);
$di = $b->build();
$exec = $di->get(ExecutionService::class);
$photos = $di->get(ClockPhotoService::class);
$ai = $di->get(ClockPhotoCheckService::class);
$questions = $di->get(ClockQuestionService::class);
$time = $di->get(TimeService::class);
$settings = $di->get(AiSettings::class);
$param = fn(string $code, string $value) => $di->get(ParamRepository::class)->setValue($code, $value, null); // vide aussi le cache du service
$rc = new ReflectionClass(ApiContext::class);
$ctx = $rc->newInstanceWithoutConstructor();
foreach (['employeeId' => 901, 'deviceId' => null, 'userId' => null, 'requestId' => 'test', 'translator' => new Translator('pl')] as $k => $v) if ($rc->hasProperty($k)) $rc->getProperty($k)->setValue($ctx, $v);

$jpegOf = function (int $w, int $h): string {
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, 200, 180, 160));
    ob_start();
    imagejpeg($img, null, 80);
    return (string) ob_get_clean();
};
$jpeg = $jpegOf(640, 480);
$url = 'data:image/jpeg;base64,' . base64_encode($jpeg);
$now = time();
$n = 0;
/** Entrée puis sortie immédiate (la suivante est possible) ; renvoie la ligne de la photo. */
$clock = function (array $answer, ?int $at = null) use ($exec, $ctx, $db, $now, &$n): array {
    $at ??= $now - 3600 + 60 * ++$n;
    $r = $exec->clock(['direction' => 'in', 'answers' => [$answer + ['question_id' => 1, 'yes' => true], ['question_id' => 2, 'yes' => true]]], $ctx, $at);
    $db->exec('UPDATE n_prod_clock SET clock_out = DATE_ADD(clock_in, INTERVAL 1 SECOND) WHERE id = ' . $r['clock']['id']);
    return $db->query('SELECT * FROM n_clock_photo WHERE id_clock = ' . $r['clock']['id'])->fetch() ?: ['id_clock' => $r['clock']['id'], 'none' => true];
};
$row = fn(int $id) => $db->query("SELECT * FROM n_clock_photo WHERE id = {$id}")->fetch();

// --- 2. Pointage
$q = $questions->forKiosk(false);
$check('tablette : le point demande une photo, notice 14 jours avec IA', array_column($q['in'], 'photo') === [true, false] && $q['photo'] === ['days' => 14, 'ai' => true], $q);
$p = $clock(['photo' => $url]);
$check('photo enregistrée, en attente de l\'IA', $p['missing'] === null && $p['ai_status'] === 'pending' && $p['question'] === 'Jestem w odzieży roboczej (czepek, fartuch, obuwie)', array_diff_key($p, ['image_enc' => 1]));
$check('image chiffrée en base, relue à l\'identique', !str_contains($p['image_enc'], substr($jpeg, 0, 20)) && !str_contains($p['image_enc'], 'JFIF') && $photos->jpeg((int) $p['id']) === $jpeg);
foreach (['sans photo' => [[], 'no_camera'], 'photo nulle' => [['photo' => null], 'no_camera'], 'pas une image' => [['photo' => 'data:image/jpeg;base64,AAAA'], 'invalid'],
    'PNG' => [['photo' => 'data:image/png;base64,' . base64_encode('x')], 'invalid'], 'tableau' => [['photo' => ['x']], 'invalid'],
    'trop grosse' => [['photo' => 'data:image/jpeg;base64,' . base64_encode(str_repeat('x', ClockPhotoService::MAX_BYTES + 10))], 'invalid'],
    'dimensions trop grandes' => [['photo' => 'data:image/jpeg;base64,' . base64_encode($jpegOf(2500, 120))], 'invalid']] as $label => [$a, $want]) {
    $r = $clock($a);
    $check("{$label} : pointage enregistré, « {$want} », rien pour l'IA", ($r['missing'] ?? null) === $want && $r['image_enc'] === null && $r['ai_status'] === 'none', $r);
}
$db->exec("DELETE FROM n_clock_photo WHERE missing IS NOT NULL");
$db->exec('RENAME TABLE n_clock_photo TO n_clock_photo_x');
$r = $exec->clock(['direction' => 'in', 'answers' => [['question_id' => 1, 'yes' => true, 'photo' => $url], ['question_id' => 2, 'yes' => true]]], $ctx, $now - 3600 + 60 * ++$n);
$check('table absente (migration en retard) : pointage enregistré quand même', (int) $one('SELECT COUNT(*) FROM n_prod_clock WHERE id = ' . (int) $r['clock']['id']) === 1, $r);
$db->exec('UPDATE n_prod_clock SET clock_out = DATE_ADD(clock_in, INTERVAL 1 SECOND) WHERE id = ' . (int) $r['clock']['id']);
$db->exec('RENAME TABLE n_clock_photo_x TO n_clock_photo');
$db->exec("UPDATE n_clock_question SET required = 0 WHERE id = 1");
$r = $clock(['yes' => false, 'photo' => $url]);
$check('point non confirmé : aucune photo gardée', isset($r['none']), array_keys($r));
$db->exec("UPDATE n_clock_question SET required = 1 WHERE id = 1");

// --- 3. IA
$history = [];
$reply = null;
$handler = function (RequestInterface $req, array $o) use (&$history, &$reply) {
    $history[] = ['raw' => (string) $req->getBody(), 'body' => json_decode((string) $req->getBody(), true), 'headers' => $req->getHeaders()];
    return Create::promiseFor($reply());
};
AiSettings::$clientFactory = fn(string $key): Client => new Client(apiKey: $key, baseUrl: 'https://api.anthropic.test',
    requestOptions: RequestOptions::with(maxRetries: 0, transporter: new \GuzzleHttp\Client(['handler' => HandlerStack::create($handler)])));
$msg = fn(string $text, string $stop = 'end_turn') => fn() => new Response(200, ['Content-Type' => 'application/json'], json_encode(['id' => 'msg_t', 'type' => 'message', 'role' => 'assistant',
    'model' => 'claude-opus-5-5', 'content' => [['type' => 'text', 'text' => $text]], 'stop_reason' => $stop, 'stop_sequence' => null,
    'usage' => ['input_tokens' => 1500, 'output_tokens' => 80, 'cache_read_input_tokens' => 0, 'cache_creation_input_tokens' => 0]]));
$answer = fn(string $h, string $c, string $s, bool $person = true, string $why = 'Czepek i fartuch widoczne.') => $msg((string) json_encode(['person_visible' => $person, 'headwear' => $h, 'clothing' => $c, 'shoes' => $s, 'reason' => $why]));
$http = fn(int $status, string $type) => fn() => new Response($status, ['Content-Type' => 'application/json'], json_encode(['type' => 'error', 'error' => ['type' => $type, 'message' => 'x']]));
$prevKey = getenv('ANTHROPIC_API_KEY');
putenv('ANTHROPIC_API_KEY');
unset($_ENV['ANTHROPIC_API_KEY']);

$id = (int) $p['id'];
$reply = $answer('yes', 'yes', 'yes');
$r = $ai->run();
$check('sans clé : passage silencieux, photo toujours en attente, aucun appel', $r['checked'] === 0 && $r['error'] === null && $history === [] && $row($id)['ai_status'] === 'pending' && (int) $row($id)['ai_attempts'] === 0, $r);
$check('sans clé : bouton → message clair', str_starts_with($code(fn() => $ai->checkNow($id)), '409 Brak klucza'));
putenv('ANTHROPIC_API_KEY=sk-ant-test-' . str_repeat('a', 30));
$settings->forget();

$r = $ai->run();
$s = $row($id);
$check('contrôle : oui, éléments, modèle et jetons gardés', $r['checked'] === 1 && $s['ai_status'] === 'yes' && json_decode($s['ai_items'], true) === ['headwear' => 'yes', 'clothing' => 'yes', 'shoes' => 'yes'] && (int) $s['ai_tokens_in'] === 1500 && $s['ai_next_at'] === null, [$r, array_diff_key($s, ['image_enc' => 1])]);
$h = $history[0];
$check('requête : image, tenue exigée, schéma strict, repli', $h['body']['messages'][0]['content'][0]['source']['data'] === base64_encode($jpeg) && $h['body']['messages'][0]['content'][0]['source']['media_type'] === 'image/jpeg'
    && str_contains($h['body']['messages'][0]['content'][1]['text'], 'czepek') && $h['body']['output_config']['format']['schema']['additionalProperties'] === false && $h['body']['fallbacks'] === 'default' && !isset($h['body']['tool_choice']), array_keys($h['body']));
$check('requête : ni nom, ni numéro, ni clé dans le corps', !str_contains($h['raw'], 'Tajnowska') && !str_contains($h['raw'], 'Zdzis') && !str_contains($h['raw'], '901,') && !str_contains($h['raw'], 'sk-ant'));
$check('photo déjà vérifiée : pas reprise au passage suivant', $ai->run()['checked'] === 0 && count($history) === 1);

foreach ([['yes', 'yes', 'not_visible', true, 'yes'], ['no', 'yes', 'yes', true, 'no'], ['yes', 'no', 'not_visible', true, 'no'], ['yes', 'yes', 'no', true, 'no'], ['not_visible', 'yes', 'yes', true, 'unsure'],
    ['yes', 'not_visible', 'yes', true, 'unsure'], ['no', 'no', 'no', false, 'unsure']] as [$a, $c, $o, $person, $want]) {
    $v = ClockPhotoCheckService::verdict(['headwear' => $a, 'clothing' => $c, 'shoes' => $o, 'person_visible' => $person, 'reason' => 'x']);
    $check("verdict {$a} / {$c} / {$o}" . ($person ? '' : ' (personne absente)') . " = {$want}", $v['status'] === $want, $v);
}

$bad = ['refus' => $msg('', 'refusal'), 'réponse coupée' => $msg('{"person_visible":true,"headwear":"yes","clothing":"yes","shoes":"yes","reason":"x"}', 'max_tokens'), 'pas de JSON' => $msg('tak'),
    'valeur inconnue' => $msg('{"person_visible":true,"headwear":"maybe","clothing":"yes","shoes":"yes","reason":"x"}'), 'image refusée (400)' => fn() => new Response(400, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"invalid_request_error","message":"Could not process image"}}')];
foreach ($bad as $label => $rep) {
    $reply = $rep;
    $db->exec("UPDATE n_clock_photo SET ai_status = 'pending', ai_items = NULL, ai_attempts = 0, ai_next_at = NULL WHERE id = {$id}");
    $r = $ai->run();
    $s = $row($id);
    $check("{$label} : erreur, jamais un résultat ; reprise plus tard", $r['failed'] === 1 && $r['error'] === null && $s['ai_status'] === 'error' && $s['ai_items'] === null && (int) $s['ai_attempts'] === 1 && $s['ai_next_at'] > date('Y-m-d H:i:s', $now + 60), [$r, $s['ai_status'], $s['ai_reason']]);
}
$count = count($history);
$ai->run();
$check('pas de nouvel essai avant le délai', count($history) === $count);
$db->exec("UPDATE n_clock_photo SET ai_attempts = 5, ai_next_at = NULL WHERE id = {$id}");
$ai->run();
$check('cinq essais automatiques au plus', count($history) === $count);
$reply = $answer('yes', 'yes', 'yes');
$d = $ai->checkNow($id);
$check('le bouton essaie encore', $d['state'] === 'ok' && $d['ai']['status'] === 'yes' && str_starts_with($d['src'], 'data:image/jpeg;base64,'), array_diff_key($d, ['src' => 1]));

$p2 = $clock(['photo' => $url]);
$p3 = $clock(['photo' => $url]);
foreach (['clé refusée' => $http(401, 'authentication_error'), 'limite' => $http(429, 'rate_limit_error'), 'service en panne' => $http(529, 'overloaded_error'),
    'crédit épuisé (400 du compte, pas de la photo)' => fn() => new Response(400, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"invalid_request_error","message":"Your credit balance is too low to access the Anthropic API."}}'),
    'page d\'un intermédiaire au lieu de l\'API' => fn() => new Response(200, ['Content-Type' => 'text/html'], '<html>portal</html>')] as $label => $rep) {
    $reply = $rep;
    $db->exec('UPDATE n_clock_photo SET ai_status = \'pending\', ai_attempts = 0, ai_next_at = NULL WHERE id IN (' . $p2['id'] . ',' . $p3['id'] . ')');
    $count = count($history);
    $r = $ai->run();
    $check("{$label} : un seul appel, passage en erreur, essai non compté", count($history) === $count + 1 && $r['error'] !== null && (int) $row((int) $p2['id'])['ai_attempts'] === 0 && $row((int) $p3['id'])['ai_status'] === 'pending', $r);
}
$db->exec("UPDATE n_clock_photo SET ai_status = 'pending', ai_next_at = '" . date('Y-m-d H:i:s', time() + 500) . "' WHERE id = " . $p2['id']);
$check('contrôle en cours : le bouton ne le double pas', str_starts_with($code(fn() => $ai->checkNow((int) $p2['id'])), '409'));
$db->exec("UPDATE n_clock_photo SET ai_status = 'pending', ai_next_at = NULL WHERE id = " . $p2['id']);
$reply = $answer('no', 'yes', 'yes', true, 'Włosy odkryte.');
$param('clock.photo_ai', '0');
$count = count($history);
$ai->run();
$check('IA désactivée : aucun appel, bouton refusé, notice sans IA', count($history) === $count && str_starts_with($code(fn() => $ai->checkNow((int) $p2['id'])), '409') && $questions->forKiosk(true)['photo']['ai'] === false);
$param('clock.photo_ai', '1');
$photos->decide((int) $p3['id'], 'ok', null, null);
$r = $ai->run();
$check('le responsable a déjà décidé : pas d\'appel pour cette photo', $r['checked'] === 1 && $row((int) $p2['id'])['ai_status'] === 'no' && $row((int) $p3['id'])['ai_status'] === 'pending', $r);

// --- 4. Dzień
$day = date('Y-m-d', $now - 3600);
$view = $time->day($day, $now);
$me = array_values(array_filter($view['people'], fn($x) => $x['employee_id'] === 901))[0] ?? null;
$states = array_column($me['photos'] ?? [], 'state', 'id');
$check('Dzień : photos de la personne sans l\'image, compteurs', $view['clothes'] === ['total' => 3, 'ok' => 2, 'not_ok' => 0, 'open' => 1] && ($states[(int) $p2['id']] ?? null) === 'no' && !isset($me['photos'][0]['src']) && !str_contains((string) json_encode($view), base64_encode(substr($jpeg, 0, 30))), [$view['clothes'], $states]);
$check('la photo ne compte pas dans ce qui bloque la validation', $view['blocking'] === $view['counts']['open'] + $view['counts']['need_overtime'] + $view['counts']['need_absence']);

// --- 5. HTTP (serveur sans clé Anthropic)
$chief = $erp->user(951, null);
$none = $erp->user(952, '');
$u = '/ajax/time/photos/' . $p2['id'];
$r = $erp->request('GET', $u, $none);
$check('sans droit « Czas pracy » : photo refusée', $r['status'] === 403 && !str_contains($r['body'], 'base64'), $r['status']);
$check('sans droit : décision refusée', $erp->request('PUT', $u . '/decision', $none, ['decision' => 'ok'])['status'] === 403 && $row((int) $p2['id'])['decision'] === null);
$r = $erp->request('GET', $u);
$check('sans session : refusé, rien', $r['status'] !== 200 && !str_contains($r['body'], 'base64'), $r['status']);
$r = $erp->request('GET', $u, $chief);
$check('responsable : l\'image exacte', $r['status'] === 200 && $r['json']['data']['src'] === $url, $r['status']);
$check('réponse avec l\'image : jamais mise en cache', str_contains(strtolower($r['headers'] ?? ''), 'no-store'), $r['headers'] ?? 'pas d\'en-têtes');
$enc = $row((int) $p2['id'])['image_enc'];
$db->prepare('UPDATE n_clock_photo SET image_enc = ? WHERE id = ?')->execute([strrev($enc), $p2['id']]);
$r = $erp->request('GET', $u, $chief);
$check('image illisible (secret changé) : dit, pas d\'erreur 500', $r['status'] === 200 && $r['json']['data']['unreadable'] === true && $r['json']['data']['src'] === null, $r['status']);
$db->prepare('UPDATE n_clock_photo SET image_enc = ? WHERE id = ?')->execute([$enc, $p2['id']]);
$r = $erp->request('POST', $u . '/check', $chief);
$check('contrôle sans clé : 409 avec le chemin du réglage', $r['status'] === 409 && str_contains($r['json']['message'] ?? '', 'Asystent AI'), $r);
$check('photo inconnue : 404', $erp->request('GET', '/ajax/time/photos/999999', $chief)['status'] === 404);
$check('décision inconnue : 422', $erp->request('PUT', $u . '/decision', $chief, ['decision' => 'peut-être'])['status'] === 422);
$r = $erp->request('PUT', $u . '/decision', $chief, ['decision' => 'ok', 'note' => 'Czepek założony po zdjęciu']);
$check('décision : prioritaire sur l\'IA, avec nom et remarque', $r['status'] === 200 && $r['json']['data']['state'] === 'ok' && $r['json']['data']['decision']['by'] === 'Test 951' && $r['json']['data']['ai']['status'] === 'no', $r);
$log = $db->query("SELECT * FROM n_prod_audit_log WHERE entity = 'clock_photo' ORDER BY id DESC LIMIT 1")->fetch();
$check('décision au journal', $log && (int) $log['id_user'] === 951 && str_contains((string) json_encode($log), 'not_ok') === false, $log);
$r = $erp->request('PUT', $u . '/decision', $chief, ['decision' => '']);
$check('décision annulée : l\'avis de l\'IA revient', $r['json']['data']['state'] === 'no' && $r['json']['data']['decision'] === null, $r['json']['data']['state'] ?? null);
$page = $erp->request('GET', '/time?date=' . $day, $chief);
$check('page Dzień : 200, sans image', $page['status'] === 200 && str_contains($page['body'], '"clothes"') && !str_contains($page['body'], 'image/jpeg'), $page['status']);

// --- 6. Suppression des images
$db->exec("UPDATE n_clock_photo SET taken_at = '" . date('Y-m-d H:i:s', $now - 15 * 86400) . "' WHERE id IN (" . $p2['id'] . ',' . $p3['id'] . ')');
$param('clock.photo_ai', '0');
$r = $ai->run();
$a = $row((int) $p2['id']);
$b2 = $row((int) $p3['id']);
$check('après 14 jours : images supprimées même sans IA, résultat et décision gardés', $r['purged'] === 2 && $a['image_enc'] === null && $a['ai_status'] === 'no' && $b2['decision'] === 'ok' && $b2['ai_status'] === 'none' && $row($id)['image_enc'] !== null, $r);
$check('photo supprimée : détail sans image', $photos->detail((int) $p2['id'])['src'] === null && $photos->detail((int) $p2['id'])['purged_at'] !== null);
$check('journal PHP du serveur : ni image ni clé', !preg_match('/base64|sk-ant|Fatal|Uncaught/', $erp->log()), mb_substr($erp->log(), 0, 400));

AiSettings::$clientFactory = null;
putenv($prevKey === false ? 'ANTHROPIC_API_KEY' : 'ANTHROPIC_API_KEY=' . $prevKey);
echo $fail ? "clock_photo_test: {$fail} FAIL\n" : "clock_photo_test: OK\n";
exit($fail ? 1 : 0);

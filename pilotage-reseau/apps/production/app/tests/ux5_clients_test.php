<?php
/**
 * [454] Audit UX du 04.12.2026, lot 5, domaine Klienci i komunikacja (rapport lot_A) : pages en double fusionnées
 * (redirections), informations répétées retirées, défauts UX et accessibilité (libellés associés, boutons, mots d'état).
 * Contrôles statiques : routes, vues, contrôleurs ; aucune base.
 *
 *   php tests/ux5_clients_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Core\Web\PageTabs;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$root = __DIR__ . '/..';
$src = fn(string $f) => (string) @file_get_contents($root . '/' . $f);
$dispatcher = \FastRoute\simpleDispatcher(require $root . '/App/Core/Routes/routes.php');
/** Gestionnaire de la route (ou null). */
$route = function (string $method, string $path) use ($dispatcher): ?array {
    $info = $dispatcher->dispatch($method, $path);
    return $info[0] === \FastRoute\Dispatcher::FOUND ? $info[1] : null;
};

// --- A-12 : « Zwroty do wysłania » est la seule page des zamienniki ; les deux anciens onglets redirigent.
$check(($route('GET', '/client-complaints/pending-products')['redirect'] ?? '') === '/client-complaints/to-ship'
    && ($route('GET', '/client-complaints/pending-shipment')['redirect'] ?? '') === '/client-complaints/to-ship', 'A-12 : pending-products et pending-shipment redirigés vers to-ship');
$tabs = array_column(PageTabs::GROUPS['complaints']['tabs'], 0);
$check(in_array('/client-complaints/to-ship', $tabs, true) && !in_array('/client-complaints/pending-products', $tabs, true) && !in_array('/client-complaints/pending-shipment', $tabs, true),
    'A-12 : plus d\'onglets en double dans « Reklamacje i zwroty »');
$check(!is_file($root . '/App/Views/client/complaint/pending_products.view.php') && !is_file($root . '/App/Views/client/complaint/pending_shipment.view.php'), 'A-12 : anciennes vues supprimées');
$toShip = $src('App/Views/client/complaint/to_ship.twig');
$check(str_contains($toShip, 'data-ship-date') && str_contains($toShip, "{shipping_date: input.value}") && str_contains($toShip, 'po terminie'),
    'A-12 / A-55 : date d\'expédition modifiable reprise, retard dit par un mot');
$check(str_contains($toShip, "p.ppc ? ' / ' ~ p.ppc") && str_contains($src('App/Repositories/Client/Complaint/ReturnsRepository.php'), 'fp.ppc'), 'A-12 : remplissage du carton repris (oczekujące / szt. w kartonie)');
$check(!str_contains($toShip, 'zw-complaints') && str_contains($toShip, 'href="{{ root }}/franchise-complaints"><span class="at-tile-label">'), 'A-13 : réclamations sans décision = un compteur et un lien');
$real = $src('App/Views/client/complaint/realisation.view.php');
$check(!str_contains($real, 'pending-products') && str_contains($real, '/client-complaints/to-ship') && !str_contains($real, 'col-2')
    && str_contains($src('App/Controllers/Web/Client/Complaint/ComplaintController.php'), "ROOT . '/client-complaints/to-ship'"), 'A-12 / A-49 : la planification revient à to-ship, grille souple');

// --- A-14 : un seul journal d'envois (Historia wiadomości) ; la fiche client y mène, filtrée ; Stan wysyłek = erreurs.
$check(($route('GET', '/communication/messages')['method'] ?? '') === 'messages' && is_file($root . '/App/Views/communication/messages.twig')
    && !is_file($root . '/App/Views/communication/messages.view.php'), 'A-14 : /communication/messages = dziennik (Twig)');
$space = $src('App/Controllers/Web/Client/ClientSpaceController.php');
$check(str_contains($space, "PageAccess::visible('/communication/messages')") && str_contains($space, "'/communication/messages?' . http_build_query(['client' => \$id]"),
    'A-14 : onglet « Wysyłki » de la fiche client → journal filtré sur le client (même page si le droit Komunikacja manque)');
$spaceView = $src('App/Views/client/space.twig');
$check(str_contains($spaceView, "include 'communication/_journal.twig'") && !str_contains($spaceView, 'messages.counts'), 'A-14 : plus de second journal ni de tuiles dans la fiche client');
$journalView = $src('App/Views/communication/_journal.twig');
$check(str_contains($journalView, 'for="jr-client"') && str_contains($journalView, 'for="jr-status"') && str_contains($journalView, "can_see('/communication/outbox')"),
    'A-14 / A-41 : filtres client, kanał, okres, status libellés ; erreur → Stan wysyłek');
$check(str_contains($src('App/Views/communication/outbox.twig'), 'btn btn-sm btn-secondary" data-retry') && str_contains($src('App/Views/communication/outbox.twig'), 'aria-label="Powód'),
    'A-50 / A-52 : « Ponów » n\'est plus un bouton bordeaux par ligne, champ « powód » nommé');
$detail = $src('App/Views/communication/message.view.php');
$check(str_contains($detail, '$statusLabel') && str_contains($detail, "date('d.m.Y H:i'"), 'A-41 : détail du message, statut traduit et date lisible');

// Journal sur une base jetable (MariaDB locale) : tous les clients, un client, filtre de statut, brouillons à part.
$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
try {
    $pdo = new PDO($dsn . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (\PDOException $e) {
    $pdo = null;
    echo "skip journal (base) : {$e->getMessage()}\n";
}
if ($pdo) {
    $db = 'erp_ux5_clients_test';
    $pdo->exec("DROP DATABASE IF EXISTS {$db}");
    $pdo->exec("CREATE DATABASE {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
    $pdo->exec("USE {$db}");
    $pdo->exec("CREATE TABLE customer (id INT PRIMARY KEY, company VARCHAR(100))");
    $pdo->exec("CREATE TABLE user (id INT PRIMARY KEY, name VARCHAR(50), surname VARCHAR(50))");
    foreach (['document_proforma', 'document_wdt', 'document_invoice'] as $t) $pdo->exec("CREATE TABLE {$t} (id INT PRIMARY KEY, id_customer INT)");
    $pdo->exec("CREATE TABLE communication_message (id INT AUTO_INCREMENT PRIMARY KEY, message_type VARCHAR(60), id_customer INT NULL, id_proforma INT NULL, id_wdt INT NULL, id_invoice INT NULL,
        recipient_email VARCHAR(200), subject_text VARCHAR(200), body_text TEXT, status VARCHAR(20), error_message TEXT NULL, provider_message_id VARCHAR(200) NULL, created_by VARCHAR(60),
        attempts INT DEFAULT 0, created_at DATETIME, queued_at DATETIME NULL, sent_at DATETIME NULL)");
    $pdo->exec("CREATE TABLE n_user_mail_sent (id INT AUTO_INCREMENT PRIMARY KEY, id_user INT, to_list VARCHAR(200), subject VARCHAR(200), body_text TEXT, mode VARCHAR(20), status VARCHAR(20), error TEXT NULL, id_customer INT NULL, created_at DATETIME)");
    $pdo->exec("CREATE TABLE n_sms_log (id INT AUTO_INCREMENT PRIMARY KEY, id_customer INT NULL, context VARCHAR(40), recipient VARCHAR(40), body TEXT, status VARCHAR(20), provider VARCHAR(40), error TEXT NULL, created_by VARCHAR(60), ref_id INT NULL, created_at DATETIME)");
    $pdo->exec("INSERT INTO customer VALUES (7, 'Sklep A'), (8, 'Sklep B')");
    $pdo->exec("INSERT INTO user VALUES (2, 'Ola', 'Biuro')");
    $pdo->exec("INSERT INTO document_proforma VALUES (50, 7)");
    $now = date('Y-m-d H:i:s');
    $pdo->exec("INSERT INTO communication_message (message_type, id_customer, id_proforma, recipient_email, subject_text, body_text, status, provider_message_id, created_by, created_at, sent_at, error_message) VALUES
        ('invoice', 7, NULL, 'a@x', 'Faktura', 'x', 'sent', '<a@x>', 'user:2', '{$now}', '{$now}', NULL),
        ('proforma_reminder_2', NULL, 50, 'a@x', 'Rappel', 'x', 'queued', NULL, 'user:2', '{$now}', NULL, NULL),
        ('invoice', 8, NULL, 'b@x', 'Faktura B', 'x', 'failed', NULL, 'user:2', '{$now}', NULL, 'SMTP 550'),
        ('proforma', 7, NULL, 'a@x', 'Szkic', 'x', 'draft', NULL, 'user:2', '{$now}', NULL, NULL)");
    $pdo->exec("INSERT INTO n_user_mail_sent (id_user, to_list, subject, body_text, mode, status, id_customer, created_at) VALUES (2, 'b@x', 'Pytanie', 'Treść', 'live', 'sent', 8, '{$now}')");
    $pdo->exec("INSERT INTO n_sms_log (id_customer, context, recipient, body, status, provider, created_by, created_at) VALUES (7, 'delivery_notice', '+32476', 'Dostawa jutro', 'sent', 'smsapi', 'cron', '{$now}')");
    $svc = new \App\Services\Client\ClientMessageLogService(new \App\Repositories\Client\ClientMessageLogRepository($pdo));
    $all = $svc->journal(null, []);
    $byCustomer = array_count_values(array_map(fn($r) => (string) $r['customer'], $all['rows']));
    $check(count($all['rows']) === 5 && ($byCustomer['Sklep A'] ?? 0) === 3 && ($byCustomer['Sklep B'] ?? 0) === 2 && $all['filters']['client'] === null,
        'journal : e-maile (aussi par la proforma), Poczta et SMS de tous les clients, sans brouillon');
    $one = $svc->journal(7, ['period' => 'all']);
    $queued = array_values(array_filter($one['rows'], fn($r) => $r['status'] === 'queued'));
    $check(count($one['rows']) === 3 && count($queued) === 1 && $queued[0]['send_now'] && $queued[0]['detail'] && $queued[0]['customer'] === 'Sklep A',
        'journal filtré sur un client : e-mail en file avec « Wyślij teraz » et « Szczegóły »');
    $failed = $svc->journal(null, ['status' => 'failed']);
    $check(count($failed['rows']) === 1 && $failed['rows'][0]['customer'] === 'Sklep B' && !$failed['rows'][0]['send_now'], 'filtre de statut « Błąd »');
    $drafts = $svc->journal(null, ['status' => 'draft']);
    $check(count($drafts['rows']) === 1 && $drafts['rows'][0]['status'] === 'draft', 'brouillons : seulement avec le filtre « Szkice »');
    $check(count($svc->customers()) === 2 && $svc->journal(7, [])['counts']['email'] === 2, 'liste des clients du filtre ; compteurs 30 jours pour un client');
    $pdo->exec("DROP DATABASE IF EXISTS {$db}");
}

// --- A-17 / A-45 : une seule page d'alias (alergeny / surowce), plus de page relais ; droit inchangé (materials).
$check(($route('GET', '/aliases')['redirect'] ?? '') === '/allergens/aliases' && ($route('GET', '/materials/aliases')['redirect'] ?? '') === '/allergens/aliases?kind=material'
    && ($route('GET', '/allergens/aliases')['method'] ?? '') === 'aliases' && ($route('PATCH', '/ajax/materials/5/aliases')['method'] ?? '') === 'updateAliasByElementId',
    'A-17 : /aliases et /materials/aliases redirigés vers la page commune ; écritures inchangées');
$check(\App\Core\Web\PageAccess::keyFor('/allergens/aliases') === 'materials' && \App\Core\Web\PageAccess::keyFor('/materials/aliases') === 'materials', 'A-17 : droit inchangé (materials)');
$aliasView = $src('App/Views/alias/aliases.twig');
$check(!is_file($root . '/App/Views/alias/material.twig') && !is_file($root . '/App/Views/alias/allergen.twig') && !is_file($root . '/App/Views/alias/index.twig')
    && str_contains($aliasView, 'kind=material') && str_contains($aliasView, 'colspan="3"') && str_contains($aliasView, 'aria-label="Alias — {{ alias.name }}"') && !str_contains($aliasView, 'langLoadBtn'),
    'A-17 / A-45 / A-52 : un gabarit, titre propre au rodzaj, plus de « Wczytaj », colspan juste, champ alias nommé');
$check(str_contains($src('public/assets/js/modules/alias-editor.js'), "langSelect.addEventListener('change', reload)"), 'A-45 : la liste se recharge au changement de langue ou de type');

// --- A-21 / A-22 : réclamation dépliée sans champs répétés, un seul jeu d'actions aux mêmes verbes.
$cv = $src('App/Views/client/complaint/overview.view.php');
$body = substr($cv, (int) strpos($cv, 'accordion-body'), 6000);
$check(!str_contains($cv, 'Szczegóły reklamacji') && !str_contains($body, 'Ilość reklamowana') && !str_contains($body, 'Żądany sposób') && str_contains($body, 'Numer faktury') && str_contains($body, 'Data zgłoszenia'),
    'A-21 : le corps ne répète plus les champs de l\'en-tête (facture, dates, commentaire, pièces jointes seulement)');
$check(!str_contains($cv, 'openResolveModal') && !str_contains($cv, 'Przyjmij do weryfikacji') && !str_contains($cv, 'Odrzuć reklamację') && substr_count($cv, 'data-quick="accept"') === 1
    && str_contains($cv, 'Uznaj, przekaż do weryfikacji albo odrzuć'), 'A-22 : une seule barre d\'actions (Uznaj, Do weryfikacji, Odrzuć), sous-titre aux mêmes verbes');

echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);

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

// --- A-52 : champs avec libellé associé ou nom accessible.
$labelled = [
    'App/Views/client/client/overview.view.php' => ['aria-label="Rodzaj klientów"', 'aria-label="Aktywny — '],
    'App/Views/client/client/edit.view.php' => ['for="surname"', 'id="surname"'],
    'App/Views/client/franchise_network/franchises.view.php' => ['for="activation-link"'],
    'App/Views/client/order/new.view.php' => ['for="productSearchInput"', 'for="quantityInput"', 'for="priceDisplay"', 'aria-label="Wyczyść wybrany produkt"'],
    'App/Views/client/order/edit.view.php' => ['for="productSearchInput"', 'for="quantityInput"', 'for="priceDisplay"', 'aria-label="Wyczyść wybrany produkt"'],
    'App/Views/communication/templates.view.php' => ['for="template-type"', 'for="language-code"', 'for="template-name"', 'role="textbox" aria-labelledby="subject-editor-label"', 'aria-multiline="true"'],
    'App/Views/client/price_list/franchise_product_catalog.twig' => ['aria-label="Szukaj produktu', 'aria-expanded="false"'],
];
$miss = [];
foreach ($labelled as $f => $needles) foreach ($needles as $n) if (!str_contains($src($f), $n)) $miss[] = basename($f) . ' : ' . $n;
$check($miss === [], 'A-52 / A-53 : libellés associés et noms accessibles' . ($miss ? ' — ' . implode(', ', $miss) : ''));
$es = $src('App/Views/communication/email-settings.view.php');
$check(substr_count($es, 'for="es-<?= $e($purpose) ?>-') === 14 && !str_contains($es, '<label class="form-label">'), 'A-52 : les 14 champs des skrzynki firmowe ont leur libellé associé');
$check(str_contains($es, 'Skrzynki firmowe (wysyłka dokumentów)') && str_contains($es, '/mail/settings') && str_contains($es, 'inaczej niż hasła skrzynek osobistych'),
    'A-46 : page renommée, orientation vers Moja skrzynka et Skrzynki użytkowników, stockage des mots de passe dit sans contradiction');
$dist = $src('App/Views/communication/distribution.twig');
$check(!preg_match('/[\x{2709}\x{1F5A8}\x{26A0}]/u', $dist) && str_contains($dist, 'data-tab="settings"') && str_contains($dist, 'role="tab"') && str_contains($dist, 'tabindex="0" role="button"')
    && str_contains($dist, "e.key !== 'Enter'") && str_contains($dist, 'background:var(--table-head)'), 'A-48 / A-53 / A-56 : distribution sans emoji, cellules au clavier, onglets complets, en-tête DS');
$rem = $src('App/Views/communication/reminder.view.php');
$check(strpos($rem, 'unpaid-proformas-table') < strpos($rem, 'difference-id') && substr_count($rem, 'role="button" tabindex="0"') === 5 && str_contains($rem, "aria-sort"),
    'A-43 / A-53 : impayés d\'abord, en-têtes triables au clavier');
$q = $src('App/Views/client/order/queue.twig');
$check(!str_contains($q, '{% for code in top %}') && str_contains($q, 'class="table oq-table"') && str_contains($q, '<span class="at-pill">moje</span>') && !str_contains($q, 'po 3, 7, 14, 21 i 30 dniach'),
    'A-03 / A-27 / A-29 / A-50 : file sans tuiles en double, « moje » en mot, règle des relances en lien, boutons de ligne neutralisés');
$sp = $src('App/Views/client/space.twig');
$check(!str_contains($sp, 'cs-tile-big') && !str_contains($sp, 'role="tablist"') && str_contains($sp, 'aria-current="page"') && str_contains($sp, '/franchise-complaints?client={{ client.id }}') && str_contains($sp, "'↑ +'"),
    'A-10 / A-26 / A-47 / A-55 / A-56 : fiche client sans tuile bordeaux répétée, onglets DS, réclamations filtrées, écart N-1 en mot');
$check(str_contains($src('App/Controllers/Web/Client/Complaint/ComplaintController.php'), "\$_GET['client']"), 'A-47 : Reklamacje accepte ?client=');
$cat = $src('App/Views/client/price_list/franchise_product_catalog.twig');
$snap = $src('App/Views/client/price_list/franchise_product_snapshot.twig');
$check(!str_contains($cat . $snap, 'Valid from') && !str_contains($snap, 'Dostępność supplier') && str_contains($cat, '{% block title %}Produkty franczyzowe') && !str_contains($cat, 'catalog-stat') && !str_contains($snap, 'snapshot-stat')
    && str_contains($cat, 'ceny różne') && str_contains($cat, '/franchise-product-snapshot">') && str_contains($snap, '/franchise-products?q='),
    'A-19 / A-28 / A-44 / A-55 : libellés polonais, compteurs dans les filtres, écart de prix en mot, liens croisés catalogue ↔ zrzut');
$tpl = $src('App/Views/communication/templates.view.php');
$check(strpos($tpl, 'card-title mb-0">Szablony') < strpos($tpl, 'id="template-form"') && str_contains($tpl, "'nieaktywny'") && str_contains($tpl, '<details') && !str_contains($tpl, '#86b7fe'),
    'A-42 : liste avant le formulaire, statut « nieaktywny », explication repliable, couleurs DS');

// --- Formulaires clients et sieci : action principale, titres, suppression confirmée, grilles souples.
$ce = $src('App/Views/client/client/edit.view.php');
$check(!str_contains($ce, 'color:#8D1D2C') && str_contains($ce, 'class="btn btn-secondary">Anuluj</a>') && !preg_match('/class="col-[248]"/', $ce) && str_contains($ce, "— edycja</h3>"),
    'A-31 / A-34 / A-49 : fiche client — « Anuluj » à côté de « Zapisz », titres de bloc neutres, titre avec la firma, grille souple');
$co = $src('App/Views/client/client/overview.view.php');
$no = $src('App/Views/client/franchise_network/overview.view.php');
$check(!str_contains($co, '/delete"><i') && str_contains($co, 'data-at-confirm="Usunąć klienta') && str_contains($co, 'method="POST" action="<?= ROOT ?>/clients/<?= (int) $row[\'id\'] ?>/delete" hidden')
    && str_contains($no, 'data-at-confirm="Usunąć sieć') && !str_contains($no, 'btn btn-danger">Usuń</a>'), 'A-33 : suppression d\'un client ou d\'un réseau confirmée dans une fenêtre depuis la liste');
$check(str_contains($no, 'Dodaj nową sieć') && str_contains($no, '<th>Telefon</th>') && str_contains($no, 'Brak sieci.') && str_contains($no, 'at-more-toggle') && str_contains($no, '<h3>Sieci franczyzowe</h3>'),
    'A-36 / A-34 : liste des réseaux — coquille corrigée, en-têtes nommés, état vide, « Edytuj + ⋯ », titre = onglet');
$fr = $src('App/Views/client/franchise_network/franchises.view.php');
$check(str_contains($fr, 'Odłącz od sieci') && str_contains($fr, 'data-at-confirm="Odłączyć') && str_contains($fr, 'at-pill-ok">Zintegrowany') && str_contains($fr, 'colspan="6"'),
    'A-37 : « Odłącz od sieci » confirmé, « Zintegrowany » en pastille, colspan juste');
$ne = $src('App/Views/client/franchise_network/edit.view.php') . $src('App/Views/client/franchise_network/new.view.php');
$check(str_contains($ne, 'Kod zmieni się z') && !str_contains($ne, 'można edytować ręcznie') && !str_contains($ne, 'col-sm-2') && !preg_match('/class="col-[248]"/', $ne),
    'A-38 : changement de code annoncé, même gabarit en création et en édition');
$check(str_contains($src('App/Views/client/complaint/document/shipping_documents_overview.view.php'), '<h3>Dokumenty zwrotów</h3>') && str_contains($src('App/Views/client/client/new.view.php'), 'nowy klient</h3>'),
    'A-34 : titres propres (Dokumenty zwrotów, nouveau client)');

// --- Commandes et rédaction des messages.
$nw = $src('App/Views/client/order/new.view.php');
$check(str_contains($nw, '<?php if ($wizard): ?>') && str_contains($nw, 'name="expected_shipping_date" value="<?= htmlspecialchars($wDate) ?>"') && str_contains($nw, '/client-orders/new?')
    && str_contains($src('App/Views/client/order/wizard_start.view.php'), "\$_GET['note']"), 'A-20 : étape 2 de l\'assistant = récapitulatif en lecture + « Zmień » (valeurs reprises à l\'étape 1)');
$ov = $src('App/Views/client/order/overview.view.php');
$check(substr_count($ov, 'Proforma nieaktualna') === 1 && str_contains($ov, '<summary>Co oznaczają oznaczenia ?</summary>') && !str_contains($ov, '<strong>Uwaga — zamówienia gratisowe</strong>'),
    'A-23 / A-24 : « nieaktualna » une fois, légendes repliées et en info-bulle');
$check(str_contains($ov, 'at-pick-bar') && str_contains($ov, 'data-pick-count') && !str_contains($ov, 'Lista kompletacyjna [PDF]') && !str_contains($ov, 'btn btn-outline-info btn-sm" href="<?= ROOT ?>/archive')
    && str_contains($ov, 'width:44px;height:44px') && str_contains($ov, '.at-pay-switch{min-height:44px}'), 'A-39 / A-49 : archives dans « ⋯ », liste de picking au-dessus du tableau, cibles de 44 px');
$check(str_contains($src('App/Views/client/order/edit.view.php'), '<?php if (empty($timeline)): ?>'), 'A-25 : carte « Status » seulement sans frise');
$cp = $src('App/Views/communication/compose.view.php');
$check(!str_contains($cp, 'alert alert-info border') && str_contains($cp, 'Dokument nie istnieje') && str_contains($cp, 'd-flex flex-wrap gap-2'), 'A-30 / A-40 : mention du PDF une fois, état vide, boutons qui passent à la ligne');

// --- A-51 : page fournisseur — erreur dite sous le champ ; A-54 : libellés de tuiles lisibles.
$of = $src('App/Views/offer/supplier.twig');
$check(substr_count($of, 'aria-invalid="true"') >= 6 && str_contains($of, '{{ t.invalid }}') && str_contains($src('App/Controllers/Web/Supply/OfferController.php'), "'error_fields'")
    && !str_contains($src('App/Controllers/Web/Supply/OfferController.php'), 'na czerwono') && str_contains($src('App/Services/Workshop/Supply/BuyService.php'), "array_column(\$v->errors(), 'field')"),
    'A-51 : champ fautif marqué (aria-invalid, texte sous le champ), message sans « en rouge »');
$check(str_contains($src('public/assets/css/ds.css'), '.at-tile-label { font-size: 10.5px; letter-spacing: 0.08em; text-transform: uppercase; color: var(--muted); }'), 'A-54 : libellé de tuile en --muted');

// --- Interrupteur « Aktywny » : bloqué pendant l'enregistrement, revient en arrière si l'enregistrement échoue, conséquence expliquée.
$sw = $src('App/Views/client/client/overview.view.php');
$check(str_contains($sw, 'control.disabled = true') && str_contains($sw, 'control.checked = !wanted') && str_contains($sw, 'aria-describedby="clients-active-help"')
    && str_contains($sw, 'jest pomijany przy pobieraniu zamówień i reklamacji') && !str_contains($sw, "console.error('Error:'"), 'Aktywny : état réel toujours affiché, client inactif ignoré par les imports dit à l\'écran');

echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);

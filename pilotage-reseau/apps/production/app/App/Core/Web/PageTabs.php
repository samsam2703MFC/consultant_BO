<?php
declare(strict_types=1);

namespace App\Core\Web;

/**
 * Grupy stron pokazywane jako zakładki zamiast podmenu w railu : jedna pozycja w railu na grupę,
 * a na każdej stronie grupy pasek zakładek nad nagłówkiem (układ Twig i widoki .view.php).
 * Wyszukiwarka dostaje wszystkie strony grup z ukrytej listy w sidebar.twig.
 */
final class PageTabs
{
    /**
     * grupa => [rail : etykieta, sekcja, ikona ; tabs : [ścieżka, etykieta, ikona, tylko ta ścieżka (bez podstron) ?,
     * 'blank' = przycisk otwierający nową kartę (tablety)]]. [253] Klucz grupy = klucz pozycji railu (Rail::ITEMS) :
     * jedna pozycja w railu, jej strony jako zakładki ; grupy bez pozycji należą do pozycji z Rail::GROUP_PARENT.
     */
    public const GROUPS = [
        // --- Wspólne
        'mail' => ['label' => 'Poczta', 'section' => 'Start', 'icon' => 'bi-envelope', 'tabs' => [
            ['/mail', 'Skrzynka', 'bi-inbox'],
            ['/mail/settings', 'Ustawienia skrzynki', 'bi-envelope-at'],
            ['/mail/admin', 'Skrzynki użytkowników', 'bi-people'],
        ]],
        // [457] Zadania zespołu : jeden ekran, widoki (Dziś, Zadania, Stanowiska × dni, Raport) jako zakładki strony (?tab=).
        // --- Analiza
        // Rentowność : pulpit, wynik grup (miesiąc), rentowność grup (tydzień), raport miesięczny, analiza sprzedaży.
        'profitability' => ['label' => 'Rentowność', 'section' => 'Analiza', 'icon' => 'bi-graph-up', 'tabs' => [
            // [457] D-27 : etykieta zakładki = tytuł strony (h1).
            ['/dashboard', 'Rentowność', 'bi-speedometer2'],
            ['/dashboard/results', 'Wynik i produkcja grup', 'bi-bar-chart-steps'],
            ['/dashboard/groups', 'Rentowność grup : tydzień', 'bi-calendar-week'],
            ['/dashboard/monthly', 'Raport miesięczny', 'bi-file-earmark-bar-graph'],
            ['/finances/sales-analytics', 'Analiza sprzedaży', 'bi-bar-chart-line'],
        ]],
        'margins' => ['label' => 'Marże i ceny', 'section' => 'Analiza', 'icon' => 'bi-percent', 'tabs' => [
            ['/finances/product-margin', 'Marża produktów', 'bi-percent'],
            ['/finances/category-margin', 'Marża kategorii', 'bi-bar-chart-line'],
            ['/finances/price-wizard', 'Asystent cen', 'bi-magic'],
        ]],
        // Koszty : produktu i działów, kalkulator, faktury i koszty (przypisania, zatwierdzenie), usługi miesiąca, zamknięcie miesiąca.
        'costs' => ['label' => 'Koszty', 'section' => 'Analiza', 'icon' => 'bi-cash-coin', 'tabs' => [
            ['/finances/cost-analysis', 'Koszty produktu', 'bi-search'],
            ['/finances/cost-analysis/section', 'Koszty działów', 'bi-cash'],
            ['/cost-calculator', 'Kalkulator kosztów', 'bi-calculator'],
            ['/finances/invoices', 'Faktury i koszty', 'bi-inboxes'],
            ['/finances/costs', 'Koszty usług miesiąca', 'bi-calendar2-range'],
            ['/month-close', 'Zamknięcie miesiąca', 'bi-calendar2-check'],
        ]],
        // --- Produkcja
        // Produkcja na jednej stronie : arkusz tygodnia (jedna linia na produkt), plan tygodnia (dni), plan zespołów
        // (druk, tablet) z listami dnia (PDF), prognoza 13 tygodni, moce produkcyjne, dostawy surowców, partie, śledzenie
        // produkcji, niezgodności. Stanowiska robocze i tabela do wypełnienia : w Ustawieniach (production_settings).
        'production' => ['label' => 'Produkcja', 'section' => 'Produkcja', 'icon' => 'bi-gear-wide-connected', 'tabs' => [
            ['/workshop/sheet', 'Arkusz tygodnia', 'bi-table'],
            ['/workshop/gantt', 'Plan tygodnia', 'bi-calendar-week'],
            // Asystent produkcji : produkt po produkcie — produkować czy nie, ile, stan i dlaczego (tydzień bieżący).
            ['/production/assistant', 'Asystent produkcji', 'bi-clipboard-check'],
            ['/workshop/team-sheet', 'Plan zespołów i listy dnia (PDF)', 'bi-printer'],
            // Prognoza 13 tygodni [220] : kroczące tygodnie, gamy sezonowe panelu TF Buddy, zakupy, zatwierdzenie w poniedziałek.
            ['/production/forecast', 'Prognoza 13 tygodni', 'bi-graph-up'],
            // Plan zapasu na okres : ile musi być w zamrażarce w każdy poniedziałek przed szczytem (grudzień, Wielkanoc…).
            ['/production/stock-plan', 'Plan zapasu na okres', 'bi-snow'],
            // Moce produkcyjne [234] : wykorzystanie maszyn wobec planu, co jeszcze zmieszczę, ilość na zmianę, ustawienia maszyn.
            ['/production/capacity', 'Moce produkcyjne', 'bi-speedometer2'],
            ['/workshop/deliveries', 'Dostawy surowców', 'bi-truck'],
            ['/workshop/traceability', 'Partie i identyfikowalność', 'bi-upc-scan'],
            ['/production/follow-up', 'Śledzenie produkcji', 'bi-graph-up-arrow'],
            ['/purchasing/nc', 'Niezgodności', 'bi-exclamation-octagon'],
        ]],
        // Magazyn produktów gotowych : stan dziś (zamówienia, min., maks., do produkcji), zapas MTS (kartony, palety, wartość),
        // ruchy (przyjęcia, wydania, rozbieżności). Ta sama aplikacja co Karty produktów, otwarta na widoku magazynu.
        'warehouse' => ['label' => 'Magazyn', 'section' => 'Produkcja', 'icon' => 'bi-building', 'tabs' => [
            ['/workshop/stock', 'Stan magazynu', 'bi-bar-chart-line'],
            ['/workshop/stock/mts', 'Zapas MTS', 'bi-boxes'],
            ['/workshop/stock/forecast', 'Prognoza zapasu i okresy', 'bi-calendar2-range'],
            ['/workshop/stock-movements', 'Ruchy magazynowe', 'bi-arrow-left-right'],
        ]],
        // Zespół : pracownicy produkcji. [256] Budżet personelu, premie zespołów i moduł kierownika → Administracja › Płace i premie.
        'team' => ['label' => 'Zespół', 'section' => 'Produkcja', 'icon' => 'bi-person-badge', 'tabs' => [
            ['/production-employees', 'Pracownicy produkcji', 'bi-person-badge'],
        ]],
        // [262] Czas pracy : zatwierdzenie dnia (makieta 1), miesiąc i karty A4 (2), urlopy i dni wolne (3), nadgodziny (4).
        // [455] « Otwórz tablet biurowy » tylko w grupie Tablety (audit UX : przycisk był w obu grupach).
        // [271] HR (makiety 36–38).
        'hr' => ['label' => 'HR', 'section' => 'Produkcja', 'icon' => 'bi-person-vcard', 'tabs' => [
            ['/hr', 'Pracownicy', 'bi-people', true],
            ['/hr/documents', 'Dokumenty', 'bi-folder2'],
            ['/hr/templates', 'Szablony umów', 'bi-file-earmark-text'],
            ['/hr/succession', 'Sukcesja', 'bi-arrow-left-right'],
            ['/hr/notes', 'Notatki miesiąca', 'bi-journal-text'],
            ['/hr/settings', 'Ustawienia HR', 'bi-sliders'],
        ]],
        'time' => ['label' => 'Czas pracy', 'section' => 'Produkcja', 'icon' => 'bi-clock-history', 'tabs' => [
            ['/time', 'Dzień', 'bi-calendar-check', true],
            ['/time/month', 'Miesiąc', 'bi-calendar3'],
            ['/time/leave', 'Urlopy i dni wolne', 'bi-calendar-heart'],
            ['/time/overtime', 'Nadgodziny', 'bi-hourglass-split'],
            ['/time/costs', 'Koszty i premie', 'bi-cash-coin'],
        ]],
        // Tablety : zarządzanie (tablety, PIN), zatwierdzenia produkcji, zamówienia między grupami ;
        // przyciski otwierają tablety w nowej karcie.
        'tablets' => ['label' => 'Tablety', 'section' => 'Produkcja', 'icon' => 'bi-tablet', 'tabs' => [
            // [455] Godziny pracy i karta A4 : tylko w Czas pracy (zakładka tutaj = link do Czas pracy › Miesiąc).
            ['/workshop/execution', 'Tablety i PIN', 'bi-tablet'],
            ['/workshop/production-days', 'Zatwierdzenia produkcji', 'bi-check2-square'],
            ['/workshop/group-orders', 'Zamówienia między grupami', 'bi-arrow-left-right'],
            // [409] Tablet hali : kroki dnia grup i strefy sprzątania (droit « hala »).
            ['/production/hala', 'Tablet hali : kroki i strefy', 'bi-list-check'],
            ['/tablet/office', 'Otwórz tablet biurowy', 'bi-box-arrow-up-right', false, 'blank'],
            ['/tablet/production', 'Otwórz tablet grupy', 'bi-box-arrow-up-right', false, 'blank'],
            ['/tablet/driver', 'Otwórz tablet kierowcy', 'bi-box-arrow-up-right', false, 'blank'],
            ['/tablet/packing', 'Otwórz tablet pakowania', 'bi-box-arrow-up-right', false, 'blank'],
            ['/tablet/quality', 'Otwórz tablet jakości', 'bi-box-arrow-up-right', false, 'blank'],
        ]],
        // --- Zakupy
        // Zakupy : zakupy tygodnia (kreator), zaopatrzenie (zapotrzebowanie, zamówienia, faktury dostawców), kontrola przyjęć.
        'purchasing' => ['label' => 'Zakupy', 'section' => 'Zakupy', 'icon' => 'bi-cart3', 'tabs' => [
            ['/workshop/buy', 'Zakupy tygodnia', 'bi-cart3'],
            ['/workshop/supply', 'Zaopatrzenie i faktury dostawców', 'bi-cart-check'],
            ['/workshop/receiving', 'Kontrola przyjęć', 'bi-box-arrow-in-down'],
        ]],
        // Surowce i ceny : koszty surowców, ceny, oferty, karty surowców, wartości odżywcze.
        'materials' => ['label' => 'Surowce i ceny', 'section' => 'Zakupy', 'icon' => 'bi-basket', 'tabs' => [
            ['/purchasing', 'Koszty surowców', 'bi-basket', true],
            ['/materials/prices', 'Ceny surowców', 'bi-tags'],
            ['/purchasing/offers', 'Oferty cenowe', 'bi-tag'],
            ['/materials/all', 'Surowce', 'bi-basket2'],
        ]],
        'suppliers' => ['label' => 'Dostawcy', 'section' => 'Zakupy', 'icon' => 'bi-truck-front', 'tabs' => [
            ['/material-suppliers', 'Dostawcy', 'bi-truck-front'],
            ['/purchasing/tenders', 'Zapytania ofertowe', 'bi-envelope'],
            ['/purchasing/supplier-review', 'Ocena dostawców (kwartał)', 'bi-award'],
        ]],
        // --- Produkt
        // Produkty na jednej stronie : karty produktów (lista ERP, kategorie, MTO / MTS, stany), receptury, półprodukty,
        // kompozycje, nowe produkty (etapy od pomysłu do wprowadzenia, testy z tabletu grupy) i lista produktów testowych.
        // [452] Produkt (audit UX du 04.12.2026) : une entrée par travail, au plus 3 niveaux (section › entrée › onglet).
        'products' => ['label' => 'Produkty', 'section' => 'Produkt', 'icon' => 'bi-box-seam', 'tabs' => [
            ['/workshop/products', 'Karty produktów', 'bi-diagram-3'],
            ['/products/export', 'Eksport produktów', 'bi-download'],
        ]],
        // Receptury : trois types de la même table, une barre d'onglets (la barre locale en double est retirée).
        // [456] Une seule liste filtrée par type (/semi-products et /compositions y redirigent, voir ALIASES).
        'recipes' => ['label' => 'Receptury', 'section' => 'Produkt', 'icon' => 'bi-journal-text', 'tabs' => [
            ['/recipes', 'Produkty gotowe', 'bi-journal-text'],
            ['/recipes?type=semi', 'Półprodukty', 'bi-diagram-2'],
            ['/recipes?type=composition', 'Kompozycje', 'bi-layers'],
            ['/recipes/month', 'Przegląd miesiąca', 'bi-calendar2-check'],
        ]],
        // Nowe produkty : étapes (vue par défaut), liste, revue des lancements, karta technologiczna.
        'new_products' => ['label' => 'Nowe produkty', 'section' => 'Produkt', 'icon' => 'bi-kanban', 'tabs' => [
            ['/test-products/pipeline', 'Etapy', 'bi-kanban'],
            ['/test-products', 'Lista', 'bi-list-ul'],
            // [460] C-15 : onglet temporaire (« pending ») tant que des produits n'ont que l'ancien « Status » (PageTabs::$pending).
            ['/test-products/statuses', 'Statusy → etapy', 'bi-check2-square', true, 'pending'],
            ['/test-products/new', 'Karta technologiczna', 'bi-file-earmark-text'],
            ['/products/launches-review', 'Wprowadzenia — przegląd miesiąca', 'bi-rocket-takeoff'],
        ]],
        'sop' => ['label' => 'Dokumentacja i SOP', 'section' => 'Produkt', 'icon' => 'bi-journal-check', 'tabs' => [
            ['/sop', 'Procedury (SOP)', 'bi-journal-check'],
        ]],
        // Skład i etykiety : wartości odżywcze (dawniej Zakupy), języki etykiet (dawniej Ustawienia), aliasy alergenów.
        'composition' => ['label' => 'Skład i etykiety', 'section' => 'Produkt', 'icon' => 'bi-card-checklist', 'tabs' => [
            ['/materials/nutritional-values', 'Wartości odżywcze', 'bi-heart-pulse'],
            ['/settings/languages', 'Języki etykiet', 'bi-translate'],
            ['/allergens/aliases', 'Nazwy alergenów i surowców', 'bi-exclamation-diamond'],  // [454] jedna strona aliasów (A-17)
        ]],
        // Opakowania : kartony i palety, paleta mieszana, wagi produktów.
        'packaging' => ['label' => 'Opakowania', 'section' => 'Produkt', 'icon' => 'bi-recycle', 'tabs' => [
            ['/products/cartons', 'Kartony i palety', 'bi-boxes'],
            ['/products/cartons/mixed', 'Paleta mieszana', 'bi-grid-3x3-gap'],
            ['/audits/product-weights', 'Wagi produktów', 'bi-speedometer2'],
        ]],
        // BDO i PPWR : données et rapports, registre PPWR, cartons de vente, revue du mois, dossier d'audit.
        'bdo_ppwr' => ['label' => 'BDO i PPWR', 'section' => 'Produkt', 'icon' => 'bi-clipboard-data', 'tabs' => [
            ['/ppwr/register', 'Rejestr PPWR', 'bi-journal-check'],
            ['/ppwr/sales-packaging', 'Kartony sprzedażowe PPWR', 'bi-box-seam'],
            ['/ppwr/reports', 'Raporty PPWR', 'bi-file-earmark-text'],
            ['/audits/packaging-data', 'Dane opakowań BDO', 'bi-clipboard-data'],
            ['/audits/packaging-reports', 'Raporty BDO', 'bi-file-earmark-bar-graph'],
            ['/ppwr/month', 'Przegląd miesiąca', 'bi-calendar2-check'],
            ['/audit-folder', 'Teczka do audytu', 'bi-folder-check'],
        ]],
        // --- Sprzedaż
        'orders' => ['label' => 'Zamówienia', 'section' => 'Sprzedaż', 'icon' => 'bi-receipt', 'tabs' => [
            // [312] « Do obsłużenia » usunięte z zakładek (strona dalej pod bezpośrednim adresem).
            ['/client-orders', 'Zamówienia klientów', 'bi-receipt'],
        ]],
        'clients' => ['label' => 'Klienci', 'section' => 'Sprzedaż', 'icon' => 'bi-shop', 'tabs' => [
            ['/clients', 'Klienci', 'bi-shop'],
            ['/finances/clients', 'Wolumen i marża', 'bi-graph-up'],
            ['/price-lists/general', 'Cennik ogólny', 'bi-list-ol'],
            ['/price-lists/franchise', 'Cennik franczyzowy', 'bi-calendar-check'],
            ['/client-franchise-networks', 'Sieci franczyzowe', 'bi-diagram-3'],
            ['/franchise-products', 'Produkty franczyzy', 'bi-shop-window'],
        ]],
        // Reklamacje (franczyza) i zwroty : jedna pozycja.
        'complaints' => ['label' => 'Reklamacje i zwroty', 'section' => 'Sprzedaż', 'icon' => 'bi-arrow-counterclockwise', 'tabs' => [
            ['/franchise-complaints', 'Reklamacje', 'bi-exclamation-triangle'],
            ['/client-complaints/to-ship', 'Zwroty do wysłania', 'bi-box-arrow-up'],
            ['/client-complaints/picking-list', 'Listy kompletacyjne', 'bi-list-check'],
            ['/client-complaints/shipping-documents', 'Dokumenty zwrotów', 'bi-file-earmark-text'],
        ]],
        // Faktury i płatności : płatności dnia (wpłaty, potwierdzenia), różnice kursowe, proformy, faktury, przypomnienia płatności.
        'invoicing' => ['label' => 'Faktury i płatności', 'section' => 'Sprzedaż', 'icon' => 'bi-cash-stack', 'tabs' => [
            ['/finances/payments-day', 'Płatności dnia', 'bi-cash-stack'],
            // [440] Różnice kursowe : wpłaty klientów w walucie, kurs faktury / kurs wpłaty, zestawienie miesiąca.
            ['/finances/fx-differences', 'Różnice kursowe', 'bi-currency-exchange'],
            ['/proforma-documents', 'Proformy', 'bi-file-earmark'],
            ['/invoice-documents', 'Faktury', 'bi-file-earmark-text'],
            ['/communication/payment-reminders', 'Przypomnienia płatności', 'bi-bell'],
        ]],
        // --- Logistyka
        // Dzień wysyłki : jeden dzień logistyki w kolejności — plan dnia, załadunek ciężarówki, ekran paletyzacji, dokumenty
        // WZ / CMR / WDT (Wyślij dzień), wydruki dla kierowców, powiadomienia klientów, potwierdzenia dostaw z tabletu kierowcy.
        'shipping_day' => ['label' => 'Dzień wysyłki', 'section' => 'Logistyka', 'icon' => 'bi-calendar-check', 'tabs' => [
            ['/logistics', 'Plan dnia', 'bi-stack', true],   // /logistics/week, /vehicles, /tours : osobne strony
            ['/logistics/loading', 'Załadunek ciężarówki', 'bi-truck-flatbed'],
            ['/logistics/live', 'Ekran paletyzacji', 'bi-display'],
            ['/logistics/notices', 'Powiadomienia klientów', 'bi-chat-dots'],
            ['/shipping/wizard', 'Wyślij dzień', 'bi-send-check'],
            ['/logistics/documents', 'Dokumenty dla kierowców', 'bi-printer'],
            ['/logistics/deliveries', 'Potwierdzenia dostaw', 'bi-clipboard2-check'],
        ]],
        // Ciężarówki : plan na 12 tygodni (prognoza palet, klienci na ciężarówkach, święta, urlopy kierowców) [200] i tydzień
        // z zamówień (ciężarówki dzień po dniu, wypełnienie).
        'trucks' => ['label' => 'Ciężarówki', 'section' => 'Logistyka', 'icon' => 'bi-calendar-range', 'tabs' => [
            ['/logistics/plan', 'Plan 12 tygodni', 'bi-calendar-range'],
            ['/logistics/week', 'Tydzień : ciężarówki', 'bi-calendar-week'],
        ]],
        // [306] Trasy : klienci stali, pojazd i kierowca zwykle ci sami ; pojazdy (pojemność, kierowca).
        'tours' => ['label' => 'Trasy', 'section' => 'Logistyka', 'icon' => 'bi-signpost-split', 'tabs' => [
            ['/logistics/tours', 'Trasy', 'bi-signpost-split'],
            ['/logistics/vehicles', 'Pojazdy i kierowcy', 'bi-truck'],
        ]],
        // Jedna lista wysyłek z filtrem rodzaju dokumentu (dawniej Wysyłki, Dokumenty transportowe i Archiwum WZ / CMR / WDT / różnic)
        // oraz archiwum list kompletacyjnych.
        'shipments' => ['label' => 'Wysyłki i dokumenty', 'section' => 'Logistyka', 'icon' => 'bi-file-earmark-text', 'tabs' => [
            ['/shipments', 'Wysyłki i dokumenty', 'bi-truck'],
            ['/shipments/pallets', 'Palety i faktury', 'bi-receipt'],
            ['/shipments/differences', 'Różnice i problemy dostaw', 'bi-exclamation-diamond'],
            ['/archive/documents/picking-lists', 'Archiwum list kompletacyjnych', 'bi-list-check'],
        ]],
        // --- Administracja
        // Aktywność w ERP i licznik stron : jedna pozycja w Administracji (N7).
        // [256] Płace i premie (tylko administrator) : budżet personelu, premie zespołów, moduł kierownika produkcji.
        'bonuses' => ['label' => 'Płace i premie', 'section' => 'Administracja', 'icon' => 'bi-wallet2', 'tabs' => [
            ['/staff/team-bonus', 'Premie zespołów', 'bi-trophy'],
            ['/workshop/manager', 'Kierownik produkcji', 'bi-person-workspace'],
        ]],
        'payroll' => ['label' => 'Lista płac', 'section' => 'Administracja', 'icon' => 'bi-calculator', 'tabs' => [
            ['/payroll', 'Lista płac', 'bi-calculator', true],
            ['/payroll/settings', 'Ustawienia płac', 'bi-sliders'],
        ]],
        // [457] Aktywność w ERP i licznik stron : jeden ekran (widoki ?tab=), bez grupy zakładek.
        // Grupy w Ustawieniach (Rail::GROUP_PARENT) : komunikacja, wzory, ustawienia produkcji.
        // Komunikacja : kto dostaje jakie dokumenty, historia wiadomości, stan wysyłek (błędy, kolejki, ponów jedną pozycję).
        'communication' => ['label' => 'Komunikacja', 'section' => 'Ustawienia', 'icon' => 'bi-envelope', 'tabs' => [
            ['/communication/distribution', 'Dystrybucja dokumentów', 'bi-diagram-3'],
            ['/communication/messages', 'Historia wiadomości', 'bi-envelope-open'],
            ['/communication/outbox', 'Stan wysyłek', 'bi-send-exclamation'],
        ]],
        // Wzory wydruków PDF (przykłady w językach klientów) i szablony e-maili
        'templates' => ['label' => 'Wzory dokumentów i e-maili', 'section' => 'Ustawienia', 'icon' => 'bi-file-earmark-richtext', 'tabs' => [
            ['/communication/document-templates', 'Dokumenty PDF', 'bi-file-earmark-pdf'],
            ['/communication/templates', 'Szablony e-mail', 'bi-envelope-paper'],
        ]],
        // Ustawienia produkcji : stanowiska robocze i coboty, tabela do wypełnienia (Excel : dane rzeczywiste pracowni → import).
        'production_settings' => ['label' => 'Ustawienia produkcji', 'section' => 'Ustawienia', 'icon' => 'bi-sliders', 'tabs' => [
            ['/workshop/workstations', 'Stanowiska robocze i coboty', 'bi-robot'],
            ['/workshop/data-sheet', 'Tabela do wypełnienia', 'bi-file-earmark-spreadsheet'],
        ]],
    ];

    /** [253] Liczniki na zakładkach (data-count : /ajax/rail-counters) — ta sama liczba co przy pozycji railu. */
    public const TAB_COUNTS = ['/mail' => 'mail', '/franchise-complaints' => 'complaints'];

    /**
     * [460] Zakładki tymczasowe (5. pole 'pending') : adres => callable(): bool « jest jeszcze coś do zrobienia ». Bez
     * wpisu albo po błędzie zakładka jest ukryta (poza jej własną stroną) ; wynik liczony raz na żądanie.
     * @var array<string, callable(): bool>
     */
    public static array $pending = [];
    private static array $pendingMemo = [];

    public static function pendingShown(string $url): bool
    {
        if (!array_key_exists($url, self::$pendingMemo)) {
            try {
                self::$pendingMemo[$url] = isset(self::$pending[$url]) && (bool) (self::$pending[$url])();
            } catch (\Throwable $e) {
                error_log('[page-tabs] ' . $e->getMessage());
                self::$pendingMemo[$url] = false;
            }
        }
        return self::$pendingMemo[$url];
    }

    /** Zakładki grup bez zakładek tymczasowych, których nie trzeba już pokazywać (wyszukiwarka). */
    public static function visibleGroups(): array
    {
        $groups = self::GROUPS;
        foreach ($groups as &$g) {
            $g['tabs'] = array_values(array_filter($g['tabs'], fn(array $t) => ($t[4] ?? '') !== 'pending' || self::pendingShown($t[0])));
        }
        return $groups;
    }

    /** Bieżąca ścieżka trasy (jak w App::run : z parametru url). */
    public static function currentPath(): string
    {
        return isset($_GET['url']) ? '/' . trim((string) $_GET['url'], '/') : '/';
    }

    /**
     * [456] Podstrony należące do zakładki z zapytaniem : dawne listy typów receptur (przekierowane na /recipes?type=…),
     * których formularze i kalkulacje zostają pod starym adresem.
     */
    public const ALIASES = ['/semi-products' => '/recipes?type=semi', '/compositions' => '/recipes?type=composition'];

    /** Zapytanie bieżącej strony (bez parametru trasy url). */
    public static function currentQuery(): array
    {
        $query = $_GET;
        unset($query['url']);
        return $query;
    }

    /**
     * Grupa strony (najdłuższe dopasowanie : ścieżka równa zakładce albo jej podstrona) albo null. [456] Zakładka może mieć
     * zapytanie (/recipes?type=semi) : wygrywa na swojej stronie, gdy zapytanie strony je zawiera ; ALIASES dopisują jej podstrony.
     */
    public static function forPath(string $path, ?array $query = null): ?array
    {
        $query ??= self::currentQuery();
        $best = null;
        $bestScore = -1;
        $active = null;
        foreach (self::GROUPS as $key => $group) {
            foreach ($group['tabs'] as $tab) {
                if (($tab[4] ?? '') === 'blank') continue;
                [$base, $tabQuery] = self::splitUrl($tab[0]);
                $paths = [[$base, true]];
                foreach (self::ALIASES as $alias => $target) if ($target === $tab[0]) $paths[] = [$alias, false];
                foreach ($paths as [$p, $own]) {
                    if (!($path === $p || (empty($tab[3]) && str_starts_with($path, $p . '/')))) continue;
                    $bonus = 0;
                    if ($own && $tabQuery) {
                        // Zakładka z zapytaniem : tylko jej własna strona z tym samym zapytaniem.
                        if ($path !== $p || array_diff_assoc($tabQuery, array_map('strval', array_filter($query, 'is_scalar'))) !== []) continue;
                        $bonus = 1;
                    }
                    $score = strlen($p) * 2 + $bonus;
                    if ($score > $bestScore) {
                        $best = $key;
                        $bestScore = $score;
                        $active = $tab[0];
                    }
                }
            }
        }
        if ($best === null) return null;
        $group = self::GROUPS[$best];
        $group['key'] = $best;
        $group['tabs'] = array_map(fn(array $t) => ['url' => $t[0], 'label' => $t[1], 'icon' => $t[2], 'active' => $t[0] === $active, 'blank' => ($t[4] ?? '') === 'blank', 'pending' => ($t[4] ?? '') === 'pending'], $group['tabs']);
        return $group;
    }

    /** @return array{0: string, 1: array<string, string>} ścieżka i zapytanie adresu zakładki */
    private static function splitUrl(string $url): array
    {
        $parts = explode('?', $url, 2);
        $query = [];
        if (isset($parts[1])) parse_str($parts[1], $query);
        return [$parts[0], array_map('strval', $query)];
    }

    /** Grupy, w których zakładki przenoszą dzień strony (?date=) : ten sam dzień na każdej zakładce. */
    private const DATED = ['shipping_day'];

    /** Pasek zakładek grupy bieżącej strony (pusty, gdy strona nie należy do grupy). */
    public static function html(string $root, ?string $path = null, ?string $date = null): string
    {
        $group = self::forPath($path ?? self::currentPath());
        if ($group === null) return '';
        // [458] Audit UX E-21 : Dzień wysyłki = jedna nawigacja, pasek etapów (AppExtension::shippingDaySteps) z tymi samymi
        // stronami i etykietami ; grupa zostaje (rail, wyszukiwarka, pasek etapów), jej pasek zakładek nie jest rysowany.
        if ($group['key'] === 'shipping_day') return '';
        $query = in_array($group['key'], self::DATED, true) && $date !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? '?date=' . $date : '';
        $e = fn(string $v) => htmlspecialchars($v, ENT_QUOTES);
        $links = '';
        foreach ($group['tabs'] as $t) {
            if (!$t['active'] && !PageAccess::visible($t['url'])) continue;
            if (!$t['active'] && $t['pending'] && !self::pendingShown($t['url'])) continue;
            $blank = $t['blank'] ? ' target="_blank" rel="noopener"' : '';
            $links .= '<a class="at-page-tab' . ($t['active'] ? ' active" aria-current="page' : '') . ($t['blank'] ? ' at-page-tab-open' : '') . '" href="' . $e($root . $t['url'] . ($t['blank'] ? '' : $query)) . '"' . $blank . '>'
                . '<i class="bi ' . $e($t['icon']) . '"></i> ' . $e($t['label'])
                . (isset(self::TAB_COUNTS[$t['url']]) ? ' <span class="at-count" data-count="' . self::TAB_COUNTS[$t['url']] . '" hidden></span>' : '') . '</a>';
        }
        return '<nav class="at-page-tabs" aria-label="' . $e($group['label']) . '"><span class="at-page-tabs-title"><i class="bi ' . $e($group['icon']) . '"></i> '
            . $e($group['label']) . '</span>' . $links . '</nav>';
    }
}

<?php
declare(strict_types=1);

namespace App\Core\Web;

/**
 * Katalog stron ERP do uprawnień stanowisk : jedna pozycja na pozycję railu (grupy z podmenu razem), z prefiksami
 * ścieżek (strona i jej podstrony). Ścieżka należy do pozycji o najdłuższym pasującym prefiksie ; ścieżki spoza
 * katalogu (Dzisiaj, Moje zadania, logowanie, tablet) są dla wszystkich. Pozycje « admin » widzi tylko administrator.
 *
 * Sprawdzenie dla bieżącego użytkownika ustawia App (PageAccess::$checker) — rail, zakładki i linki go używają.
 */
final class PageAccess
{
    public const SECTIONS = ['Analiza', 'Produkcja', 'Zakupy', 'Produkt', 'Sprzedaż', 'Logistyka i pakowanie', 'Tablety', 'Administracja'];

    /** klucz => [etykieta, sekcja, prefiksy ścieżek, tylko administrator] */
    public const PAGES = [
        'dashboard' => ['Rentowność (pulpit, wynik i produkcja grup, raport miesięczny)', 'Analiza', ['/dashboard'], false],
        'sales' => ['Analiza sprzedaży', 'Analiza', ['/finances/sales-analytics'], false],
        // [373] Asystent « Płynność i gotówka » : page /finances/liquidity (préfixe /finances), appels ajax sous le même droit.
        'margins' => ['Marże i koszty (marże, koszty produktu i działów, kalkulator, zamknięcie miesiąca ; Finanse : faktury i koszty, koszty usług miesiąca)', 'Analiza', ['/finances', '/cost-calculator', '/month-close'], false],
        // [373] Asystent « Płynność i gotówka » : prawo osobne (decyzja z 22.11.2026), żeby Kierownik operacyjny miał tylko ten
        // ekran, bez faktur i kosztów ; dłuższy prefiks wygrywa z « /finances » (keyFor).
        'liquidity' => ['Płynność i gotówka (asystent : saldo, prognoza 4 tygodni, sygnały i decyzje)', 'Analiza', ['/finances/liquidity', '/ajax/finances/liquidity'], false],
        // [255] Magazyn (stan, zapas MTS, prognoza zapasu) i dostawy surowców : pod prawem Produkcja (wcześniej poza katalogiem = dla wszystkich).
        // [377] Asystent « Partie i kontrola dnia » (Jakość) : page /workshop/traceability/day-check (préfixe /workshop/traceability, comme
        // la création de NC /purchasing/nc vers laquelle il renvoie), appels ajax sous le même droit.
        // [380] Asystent « HACCP miesiąca » (Jakość, Kierownik produkcji) : page /production/haccp-month (préfixe /production), appels
        // ajax sous le même droit (comme le registre NC vers lequel il renvoie).
        'production' => ['Produkcja i magazyn (arkusz, plan tygodnia, plan zespołów, prognoza 13 tygodni, dostawy surowców, magazyn : stan, zapas MTS, prognoza zapasu, ruchy magazynowe ; partie, śledzenie, niezgodności, stanowiska, tabela do wypełnienia)', 'Produkcja',
            ['/workshop/sheet', '/workshop/gantt', '/workshop/team-sheet', '/stock', '/workshop/stock', '/workshop/stock-movements', '/workshop/deliveries', '/workshop/traceability', '/ajax/workshop/traceability/day-check', '/production', '/ajax/production/haccp-month', '/purchasing/nc', '/purchasing/nc-review', '/workshop/workstations', '/workshop/data-sheet'], false],
        // Moce produkcyjne [234] : bez tego prawa — tylko stan obecny (tydzień bieżący, do odczytu) ; z nim — pełna wersja.
        'capacity_full' => ['Moce produkcyjne — pełna wersja (co jeszcze zmieszczę, ilość na zmianę, ustawienia maszyn, co jeśli, wartość w €) : administrator, dyrektor zakładu ; bez tego prawa — tylko stan obecny', 'Produkcja',
            ['/production/capacity/full'], false],
        'tablet' => ['Tablety : zarządzanie (tablety, PIN, pytania przy wejściu, zatwierdzenia produkcji)', 'Tablety', ['/workshop/execution', '/workshop/production-days'], false],
        'supply' => ['Zaopatrzenie (zapotrzebowanie, zakupy tygodnia, zamówienia, faktury, stan)', 'Zakupy', ['/workshop/supply', '/workshop/buy'], false],
        'purchasing' => ['Koszty surowców, oferty i zapytania', 'Zakupy', ['/purchasing'], false],
        'receiving' => ['Kontrola przyjęć dnia (dostawy z zamówień, niezgodności ze zdjęciami, e-mail do dostawcy)', 'Zakupy', ['/workshop/receiving'], false],
        'supplier_review' => ['Ocena dostawców co kwartał (oceny A / B / C, surowce do zapytania, zapytanie ofertowe)', 'Zakupy', ['/purchasing/supplier-review'], false],
        'supplier_prices' => ['Ceny surowców i dostawcy', 'Zakupy', ['/materials/prices', '/material-suppliers'], false],
        'ksef_purchases' => ['Faktury zakupowe KSeF (pobieranie) i archiwum dostaw', 'Zakupy', ['/settings/ksef/purchase-invoices', '/purchases'], false],
        'employees' => ['Zespół : pracownicy produkcji', 'Produkcja', ['/production-employees'], false],
        // [262] Czas pracy : zatwierdzanie odbić dnia (zadanie nr 1 kierownika produkcji), miesiąc i karty A4, urlopy, nadgodziny.
        'time' => ['Czas pracy (zatwierdzanie odbić dnia, powody nadgodzin i nieobecności, miesiąc i karta A4, urlopy i dni wolne, nadgodziny i dni wolne za nie)', 'Produkcja', ['/time'], false],
        // [267] Koszty i premie (zakładka Czas pracy, do odczytu) : koszt pracodawcy grup i osób, progi i premie, brakująca
        // sprzedaż, premia kierownika produkcji. Osobne prawo : administrator przyznaje je stanowisku (kierownik produkcji).
        'team_costs' => ['Czas pracy › Koszty i premie (do odczytu : koszt pracodawcy grup i osób, premie, brakująca sprzedaż)', 'Produkcja', ['/time/costs'], false],
        // [256] Płace (koszt pracodawcy, minimum, % premii) : decyduje administrator, nie kierownik produkcji.
        'budget' => ['Płace : budżet personelu (koszt pracodawcy, minimum, % premii)', 'Administracja', ['/staff'], true],
        // [256] Premie zespołów (progi, minimum, zakładka « Premia » tabletów) : decyduje administrator, nie kierownik produkcji.
        'team_bonus' => ['Premie zespołów : progi, minimum, zakładka « Premia » na tabletach', 'Administracja', ['/staff/team-bonus'], true],
        'product_cards' => ['Produkty : karty produktów (lista, kategorie, MTO / MTS, stany)', 'Produkt', ['/workshop/products'], false],
        // [384] Asystent « Nowe produkty » (Kierownik produkcji) : page /products/launches-review (préfixe /products : produkty w rozwoju,
        // receptury — là où naissent les lancements et se font les corrections), appels ajax sous le même droit. Le module Kierownik
        // produkcji (objectifs de lancement) reste réservé à l'administrateur ; montants : droit « margins » (comme Marża produktów).
        'products' => ['Produkty : receptury, półprodukty, kompozycje, produkty w rozwoju, kartony i palety', 'Produkt', ['/product-categories', '/recipes', '/test-products', '/products', '/ajax/products/launches-review', '/semi-products', '/compositions', '/test-product-stages'], false],
        // [400] Asystent « Receptury i dane produktów » (Kierownik produkcji, co miesiąc) : droit propre (page /recipes/month — le préfixe le
        // plus long l'emporte sur « /recipes » — et appels ajax), donné au Kierownik produkcji par la migration 240.
        'recipes_month' => ['Receptury i dane produktów — przegląd miesiąca (asystent : produkty bez receptury, receptury i dane produktów z brakami)', 'Produkt', ['/recipes/month', '/ajax/recipes/month'], false],
        'materials' => ['Surowce (kategorie, wartości odżywcze)', 'Produkt', ['/material-categories', '/materials', '/allergens'], false],
        // [401] Asystent « Kartoteka surowców » (Kierownik produkcji, co miesiąc) : droit propre (page /materials/month — le préfixe le
        // plus long l'emporte sur « /materials » — et appels ajax), donné au Kierownik produkcji par la migration 241.
        'materials_month' => ['Kartoteka surowców — przegląd miesiąca (asystent : surowce aktywnych receptur z brakami w karcie, nowe surowce)', 'Produkt', ['/materials/month', '/ajax/materials/month'], false],
        'bdo' => ['Opakowania BDO', 'Produkt', ['/audits'], false],
        // [406] Asystent « Teczka do audytu i kontroli » (Kierownik produkcji, co kwartał) : droit propre (page /audit-folder, PDF et
        // appels ajax), donné au Kierownik produkcji par la migration 246.
        'audit_folder' => ['Teczka do audytu i kontroli (asystent : asystenci kontroli i otwarte sprawy w ERP, dokumenty do teczki, teczka PDF)', 'Produkt', ['/audit-folder', '/ajax/audit-folder'], false],
        'ppwr' => ['PPWR', 'Produkt', ['/ppwr'], false],
        // [397] Asystent « PPWR i opakowania » (Kierownik produkcji, co miesiąc) : droit propre (page /ppwr/month — le préfixe le
        // plus long l'emporte sur « /ppwr » — et appels ajax), donné au Kierownik produkcji par la migration 238.
        'ppwr_month' => ['PPWR i opakowania — przegląd miesiąca (asystent : braki danych PPWR i BDO opakowań i produktów, zmiany, dowody wysyłek)', 'Produkt', ['/ppwr/month', '/ajax/ppwr/month'], false],
        // [369] Assistant « Zamówienia dnia », [370] « Klienci bez zamówienia », [371] « Domówienia dnia », [375] « Terminowość tygodnia (OTIF) » :
        // pages sous /client-orders, appels ajax sous le même droit.
        'orders' => ['Zamówienia klientów', 'Sprzedaż', ['/client-orders', '/ajax/client-orders/day-check', '/ajax/client-orders/missing', '/ajax/client-orders/supplements', '/ajax/client-orders/otif'], false],
        // [385] Asystent « Dane klientów » (Administracja) : page /clients/data-check (préfixe /clients : fiche client et cennik client,
        // là où se font les corrections), appels ajax sous le même droit — aucun droit nouveau.
        'clients' => ['Klienci', 'Sprzedaż', ['/clients', '/ajax/clients/data-check'], false],
        'price_lists' => ['Cennik ogólny', 'Sprzedaż', ['/price-lists'], false],
        // Cennik franczyzowy : zmienia ceny w sklepach sieci, poza ERP ; nikt poza administratorem go nie ma, dopóki go nie przyzna.
        'franchise_prices' => ['Cennik franczyzowy (zmienia ceny w sklepach sieci)', 'Sprzedaż', ['/price-lists/franchise', '/ajax/price-lists/franchise'], false],
        // [379] Asystent « Reklamacje klientów » (Jakość) : page /franchise-complaints/review (préfixe /franchise-complaints, la liste
        // des réclamations où l'on décide et répond), appels ajax sous le même droit.
        'franchise' => ['Franczyza', 'Sprzedaż', ['/client-franchise-networks', '/franchise-products', '/franchise-complaints', '/ajax/franchise-complaints/review'], false],
        'invoices' => ['Proformy i faktury', 'Sprzedaż', ['/proforma-documents', '/invoice-documents'], false],
        'reminders' => ['Przypomnienia płatności (proformy 1–5, dopłaty różnic)', 'Sprzedaż', ['/communication/payment-reminders', '/communication/compose/reminder'], false],
        'payments_day' => ['Płatności dnia (wpłaty proform, potwierdzenia przelewów z e-maila, przypomnienia, różnice dostaw)', 'Sprzedaż', ['/finances/payments-day', '/finances/payment-proofs'], false],
        // [440] Różnice kursowe (Finanse) : prawo osobne (page, appels ajax, wyciągi, zestawienie PDF / CSV), donné au poste
        // Finanse (ADMINISTRACJA) par la migration 257 ; le préfixe le plus long l'emporte sur « /finances » (margins).
        'fx_differences' => ['Różnice kursowe (wpłaty klientów w walucie, kursy NBP, wyciągi ING, zestawienie miesiąca PDF / CSV dla księgowości)', 'Sprzedaż', ['/finances/fx-differences', '/ajax/finances/fx-differences'], false],
        'client_volume' => ['Klienci : wolumen i marża (N / N-1, marża, należności)', 'Sprzedaż', ['/finances/clients'], false],
        'returns' => ['Zwroty', 'Sprzedaż', ['/client-complaints'], false],
        'communication' => ['Komunikacja (dystrybucja dokumentów i e-maile automatyczne, wzory dokumentów i e-maili, wiadomości)', 'Sprzedaż', ['/communication'], false],
        // [335] Stany i palety : osobne prawo (CEO, finanse, produkcja, jakość — bez całej logistyki) ; usunięcie palety (AJAX) pod tym samym prawem.
        // [353] Procedury SOP : lista, asystent tworzenia, zatwierdzenie (procedura asystowana /procedure : każdy zalogowany).
        'sop' => ['Procedury SOP (tworzenie, zatwierdzanie, wykonania)', 'Produkcja', ['/sop', '/ajax/sop'], false],
        // [465] Instrukcje receptur : asystent bureau (etapy ze zdjęciami, wzorce jakości), zatwierdzenie wersji, nagrywanie na
        // tablecie ; donné au Kierownik produkcji et à Jakość par la migration 276 (comme « sop »). App ne contrôle que les pages :
        // les appels ajax vérifient le même droit (RecipeInstructionController).
        'recipe_instructions' => ['Instrukcje receptur (etapy ze zdjęciami, wzorce jakości, zatwierdzanie, nagrywanie na tablecie)', 'Produkt', ['/recipe-instructions', '/ajax/recipe-instructions'], false],
        // [405] Asystent « Serwisy i przeglądy maszyn » (Kierownik produkcji, co miesiąc i w każdej chwili) : droit propre (page
        // /maintenance et appels ajax : rejestry urządzeń, przeglądów, zgłoszeń), donné au Kierownik produkcji par la migration 245.
        // [409] Tablet hali : kroki dnia grup (« Mój dzień ») i strefy sprzątania — Jakość et Kierownik produkcji (migration 249) ; le
        // préfixe le plus long l'emporte sur « /production ».
        'hala' => ['Tablet hali : kroki dnia grup i strefy sprzątania (Jakość, Kierownik produkcji)', 'Tablety', ['/production/hala', '/ajax/production/hala'], false],
        'maintenance' => ['Serwisy i przeglądy maszyn (asystent : rejestr urządzeń, przeglądy i pomiary z terminem, zgłoszenia awarii i serwisów, awarie z tabletów)', 'Produkcja', ['/maintenance', '/ajax/maintenance'], false],
        // [403] Asystent « Stany magazynowe na koniec miesiąca » (Kierownik produkcji, co miesiąc) : droit propre (page /stock/month-end —
        // le préfixe le plus long l'emporte sur « /stock » — appels ajax, PDF et CSV), donné au Kierownik produkcji par la migration 243.
        'stock_month' => ['Stany magazynowe — zestawienie miesiąca (asystent : stany produktów i surowców na koniec miesiąca, PDF i CSV dla księgowości)', 'Logistyka i pakowanie', ['/stock/month-end', '/ajax/stock/month-end'], false],
        'stock_pallets' => ['Stany i palety (magazyn, palety, wysłane, stan ogólny, krótka data ; usunięcie palety)', 'Logistyka i pakowanie', ['/logistics/stock', '/ajax/logistics/stock'], false],
        // [374] Asystent « Opóźnienia dostaw » : page /logistics/delays (préfixe /logistics), appels ajax sous le même droit.
        // [381] Asystent « Palety zwrotne » (Logistyka, Kierowca-dostawca) : page /logistics/pallets-returns (préfixe /logistics, comme
        // l'écran des confirmations de livraison /logistics/deliveries vers lequel il renvoie), appels ajax sous le même droit.
        // [382] Asystent « Powiadomienia o dostawie » (Logistyka) : page /logistics/notices-check (préfixe /logistics, comme l'écran
        // Powiadomienia klientów /logistics/notices où l'on envoie l'avis), appels ajax sous le même droit.
        'logistics' => ['Logistyka i pakowanie (ekran paletyzacji, pakowanie, załadunek ciężarówki, plan 12 tygodni, tydzień, plan dnia, dokumenty dostawy, trasy i pojazdy)', 'Logistyka i pakowanie', ['/logistics', '/product-carrier-vehicles', '/ajax/logistics/delays', '/ajax/logistics/pallets-returns', '/ajax/logistics/notices-check'], false],
        // [378] Asystent « Faktury i KSeF dnia » (Administracja) : page /shipments/ksef-day (préfixe /shipments, comme l'écran
        // « Wysyłki i dokumenty » où l'on renvoie la WDT à KSeF), appels ajax sous le même droit.
        'shipping' => ['Wysyłka (wyślij dzień, wysyłki i dokumenty, przewoźnicy)', 'Logistyka i pakowanie', ['/shipping', '/shipments', '/ajax/shipments/ksef-day', '/shipping-transport-documents', '/shipping-documents', '/product-carriers'], false],
        // [402] Asystent « Dokumenty wysyłek miesiąca » (Kierownik produkcji, co miesiąc) : droit propre (page /shipments/documents-month —
        // le préfixe le plus long l'emporte sur « /shipments » — et appels ajax), donné au Kierownik produkcji par la migration 242.
        'shipping_docs_month' => ['Dokumenty wysyłek — przegląd miesiąca (asystent : WZ, CMR, WDT, różnice i potwierdzenia odbioru wysyłek poprzedniego miesiąca)', 'Logistyka i pakowanie', ['/shipments/documents-month', '/ajax/shipments/documents-month'], false],
        // [398] Asystent « Intrastat miesiąca » (Kierownik produkcji, co miesiąc) : droit propre (page /intrastat/month et appels
        // ajax), donné au Kierownik produkcji par la migration 239.
        'intrastat' => ['Intrastat miesiąca (asystent : wywóz z WDT, przywóz z faktur dostawców UE, kody CN, kursy, CSV do PUESC)', 'Logistyka i pakowanie', ['/intrastat', '/ajax/intrastat'], false],
        'archive' => ['Archiwum list kompletacyjnych', 'Logistyka i pakowanie', ['/archive'], false],
        'positions' => ['Funkcje i zadania, protokoły, struktura i obowiązki', 'Administracja', ['/organization', '/task-forms', '/ajax/organization/structure', '/ajax/organization/duties'], false],
        'settings' => ['Ustawienia (użytkownicy, aliasy, języki, e-mail, stopki e-maili i tłumacz, KSeF, licznik stron, inne)', 'Administracja',
            ['/users', '/aliases', '/settings', '/communication/email-settings', '/other-settings'], false],
        'devices' => ['Urządzenia (dostęp API)', 'Administracja', ['/devices'], false],
        'manager' => ['Kierownik produkcji : stanowisko, cele, raport, premia, rozmowa, audyt', 'Administracja', ['/workshop/manager'], true],
        'access' => ['Uprawnienia i menu (stanowiska)', 'Administracja', ['/organization/access'], true],
        'week_plan' => ['Zadania stanowisk (asystent, kiedy, minuty, automatycznie — cron, przypomnienia)', 'Administracja', ['/organization/week-plan'], true],
        'execution' => ['Kto co zrobił i Zadania zespołu (wykonanie zadań stanowisk i grup, filtry, spóźnione, przypomnij osobie albo grupie)', 'Administracja', ['/organization/execution', '/organization/team-tasks'], false],
        'activity' => ['Aktywność w ERP (sesje, strony, kliknięcia, koszt czasu)', 'Administracja', ['/organization/activity'], true],
        'panel_api' => ['API cen w sklepach (konto panelu franczyzy)', 'Administracja', ['/settings/panel-api'], true],
        // Aplikacja franczyzy : adres i sekret każdej sieci — tylko administrator. Porównanie i wysyłka produktu do katalogu
        // sieci (z listy produktów) : osobne prawo, bo zapisuje poza ERP ; nikt poza administratorem go nie ma, dopóki go nie przyzna.
        'franchise_app' => ['Aplikacja franczyzy (połączenia z sieciami, sekret, kontrola katalogu)', 'Administracja', ['/settings/franchise-applications'], true],
        'franchise_catalog' => ['Katalog sieci franczyzowych : porównanie i wysyłka produktu z listy produktów', 'Produkt', ['/ajax/products/catalog-states'], false],
        // [271] HR : pracownicy, dokumenty, notatki — administrator, kierownik produkcji, administracja i fakturowanie.
        'hr' => ['HR (pracownicy : kontakt, staż, umowy, emerytura ; dokumenty ; notatki i podsumowanie miesiąca)', 'Administracja', ['/hr'], false],
        // [404] Asystent « Badania i szkolenia » (Kierownik produkcji, co miesiąc) : droit propre (page /hr/deadlines — le préfixe le
        // plus long l'emporte sur « /hr » — et appels ajax), donné au Kierownik produkcji par la migration 244 ; l'assistant exige
        // aussi le droit « hr » (dates de badania du tableau HR).
        'staff_deadlines' => ['Badania i szkolenia — przegląd terminów (asystent : badania lekarskie z HR, rejestr szkoleń BHP i innych, umówione terminy)', 'Administracja', ['/hr/deadlines', '/ajax/hr/deadlines'], false],
        // [277] Lista płac (makieta 41) : wynagrodzenia miesiąca, paski, plik XML do banku ; dane płacowe w karcie HR i szablony umów.
        'payroll' => ['Lista płac (wynagrodzenia, paski, przelewy XML, stawki ZUS / PIT ; wynagrodzenie i rachunek w karcie HR, szablony umów)', 'Administracja', ['/payroll'], false],
        // [392] Asystent « Poczta od klientów » : droit propre (décision du 23.11.2026), donné à Administracja (migration 235).
        // Poczta (/mail) reste une page commune ; dans l'assistant, chacun ne voit toujours que la boîte qu'il lit dans Poczta.
        'customer_mail' => ['Poczta od klientów (asystent : e-maile klientów bez odpowiedzi)', 'Sprzedaż', ['/mail/customer-check', '/ajax/mail/customer-check'], false],
        'mail_admin' => ['Skrzynki pocztowe użytkowników (ustawienia skrzynki za użytkownika, « tylko administrator », wstrzymanie poczty)', 'Administracja', ['/mail/admin'], true],
        'ai' => ['Asystent AI (klucz Anthropic, model, prompt karty technologicznej)', 'Administracja', ['/settings/ai'], true],
        // [285] Raport stanowisk (makieta 39) : minuty zadań, wypełnienie stanowisk — tylko administrator (i profil CEO).
        'position_report' => ['Raport stanowisk (minuty zadań, wypełnienie dnia / tygodnia / miesiąca, zrobione)', 'Administracja', ['/organization/position-report'], true],
        // [281] Kontrola (profil CEO, makieta 47) : wszyscy dziś, tydzień stanowisk, decyzje — administrator i konta CEO.
        'control' => ['Kontrola (profil CEO : wszyscy dziś, tydzień stanowisk, decyzje — odblokuj, przypomnij)', 'Administracja', ['/control'], true],
    ];

    /**
     * [281] Profil CEO : strony « tylko administrator », które konto CEO widzi (kontrola, aktywność, moduł kierownika — do
     * odczytu) i strony ustawień, których nie widzi (ustawia administrator). Reszta jak u administratora ; zapis zablokowany
     * w App poza decyzjami (CEO_WRITES).
     */
    public const CEO_ADMIN_PAGES = ['control', 'activity', 'manager', 'position_report'];
    public const CEO_HIDDEN = ['settings', 'devices'];

    /** [281] Zapisy dozwolone kontu CEO (prefiksy) : decyzje (odblokuj, przypomnij), profil pod awatarem, powiadomienia, aktywność. */
    public const CEO_WRITES = ['/logout', '/ajax/view-session', '/ajax/activity/', '/ajax/app-notifications', '/ajax/notifications', '/ajax/tasks/unblock/',
        '/ajax/organization/execution/remind/', '/ajax/organization/team-tasks/remind', '/ajax/control/', '/ajax/search',
        // [289] Urlopy : CEO zatwierdza urlopy osób z biura (i składa własny).
        '/ajax/my-leave',
        // [311] Własny podpis do dokumentów (pole 22 CMR).
        '/ajax/my-signature'];

    /** [281] Czy konto CEO widzi pozycję katalogu. */
    public static function ceoSees(string $key): bool
    {
        if (in_array($key, self::CEO_HIDDEN, true)) return false;
        return !self::adminOnly($key) || in_array($key, self::CEO_ADMIN_PAGES, true);
    }

    /** [281] Czy zapis (POST…) jest dozwolony kontu CEO. */
    public static function ceoMayWrite(string $uri): bool
    {
        foreach (self::CEO_WRITES as $p) if ($uri === rtrim($p, '/') || str_starts_with($uri, $p)) return true;
        return false;
    }

    /** Strony startowe do wyboru dla stanowiska (logo, logowanie) : Dzisiaj dla produkcji, Rentowność dla kierownictwa. */
    public const HOME_PAGES = ['/today' => 'Dzisiaj', '/dashboard' => 'Rentowność', '/finances/invoices' => 'Faktury i koszty', '/time' => 'Czas pracy'];

    /** @var (callable(string): bool)|null sprawdzenie ścieżki dla zalogowanego użytkownika (null = wszystko widoczne) */
    public static $checker = null;

    /** @var array<string, bool> prefiks => widoczny dla użytkownika (rail i wyszukiwarka ; pusta = wszystko widoczne) */
    public static array $rail = [];

    /** Pozycja katalogu dla ścieżki (najdłuższy prefiks) albo null (strona wspólna). */
    public static function keyFor(string $path): ?string
    {
        $path = '/' . trim(strtok($path, '?#') ?: '/', '/');
        $best = null;
        $bestLen = -1;
        foreach (self::PAGES as $key => [, , $prefixes]) {
            foreach ($prefixes as $p) {
                if (($path === $p || str_starts_with($path, $p . '/')) && strlen($p) > $bestLen) {
                    $best = $key;
                    $bestLen = strlen($p);
                }
            }
        }
        return $best;
    }

    public static function adminOnly(string $key): bool
    {
        return (bool) (self::PAGES[$key][3] ?? false);
    }

    /** @return list<string> klucze, które można przyznać stanowisku */
    public static function grantable(): array
    {
        return array_values(array_filter(array_keys(self::PAGES), fn($k) => !self::adminOnly($k)));
    }

    /** Czy bieżący użytkownik widzi stronę (ścieżka bez prefiksu aplikacji). */
    public static function visible(string $path): bool
    {
        return self::$checker === null || (self::$checker)($path);
    }
}

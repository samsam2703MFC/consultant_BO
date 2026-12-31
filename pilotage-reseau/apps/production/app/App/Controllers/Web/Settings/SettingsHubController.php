<?php

namespace App\Controllers\Web\Settings;

use App\Core\Web\BaseController;

/**
 * Ustawienia (audyt 2, N6) : jedna strona z kartami zamiast siedmiu podmenu w railu — system, organizacja, klienci
 * i dokumenty, produkty, pracownia, logistyka, zakupy, alerty i cele, narzędzia administratora. Każda pozycja to
 * istniejąca strona ; widok pokazuje tylko strony, do których funkcja użytkownika ma dostęp (can_see).
 */
class SettingsHubController extends BaseController
{
    /**
     * karta => [ikona, opis, [ścieżka, etykieta, ikona, opis]].
     * [457] Audit UX (lot F n° 15, D-18) : tylko ustawienia bez własnej pozycji w railu. Strony, które mają pozycję albo
     * zakładkę w railu (Uprawnienia i menu, Klienci, Cennik ogólny, Sieci, Kategorie produktów, Języki etykiet (Skład
     * i etykiety), Tablety, Trasy, Pojazdy, Dostawcy, Ceny surowców, Kierownik produkcji, Aktywność, Licznik stron),
     * są już tylko w railu. Wzory, dystrybucja, stanowiska robocze i tabela do wypełnienia nie mają innej pozycji (zakładki
     * Ustawień) — zostają. Trzy linki do /other-settings → jedna pozycja « Parametry ».
     */
    private const CARDS = [
        'System' => ['bi-gear', 'Poczta, stopki e-maili, SMS, KSeF, dostęp API, asystent AI', [
            ['/communication/email-settings', 'Skrzynki firmowe (wysyłka dokumentów)', 'bi-envelope-at', 'Serwer poczty, z którego wychodzą dokumenty i przypomnienia'],
            ['/settings/mail-footers', 'Stopki e-maili i tłumacz', 'bi-translate', 'Stopka firmy w językach klientów, tłumacz DeepL (Poczta, Komunikacja)'],
            ['/settings/sms', 'SMS (SMSAPI)', 'bi-chat-dots', 'Bramka SMS jak w CRM : token, nadawca, SMS próbny, ostatnie SMS-y'],
            ['/settings/ksef', 'KSeF', 'bi-file-earmark-check', 'Certyfikat, środowisko, wysyłka faktur'],
            ['/devices', 'Urządzenia (dostęp API)', 'bi-display', 'Skanery i aplikacje z kluczem API'],
            ['/settings/panel-api', 'API cen w sklepach', 'bi-shop', 'Konto panelu franczyzy (ceny w sklepach w Belgii)'],
            ['/settings/franchise-applications', 'Aplikacja franczyzy', 'bi-diagram-3', 'Połączenie z katalogiem produktów każdej sieci : adres, sekret, kontrola'],
            ['/settings/ai', 'Asystent AI', 'bi-stars', 'Klucz Anthropic, model i prompt karty technologicznej z filmu'],
        ]],
        'Organizacja' => ['bi-people', 'Kto co robi', [
            ['/organization/positions', 'Funkcje i zadania', 'bi-person-workspace', 'Funkcje (stanowiska pracy biura), karty funkcji, zadania cykliczne'],
            ['/users', 'Użytkownicy', 'bi-people', 'Konta ERP, stanowisko, hasło'],
        ]],
        'Dokumenty i pracownia' => ['bi-file-earmark-richtext', 'Wzory i dystrybucja dokumentów, dane pracowni', [
            ['/communication/document-templates', 'Wzory dokumentów i e-maili', 'bi-file-earmark-pdf', 'PDF i szablony e-mail w językach klientów'],
            ['/communication/distribution', 'Dystrybucja dokumentów', 'bi-send', 'Kto dostaje jakie dokumenty i kiedy'],
            ['/workshop/workstations', 'Stanowiska robocze i coboty', 'bi-robot', 'Maszyny i stanowiska grup, pojemność, koszt godziny'],
            ['/workshop/data-sheet', 'Tabela do wypełnienia', 'bi-file-earmark-spreadsheet', 'Excel : zmiany, obsada, trasy, zamrażarka → import'],
            ['/product-carriers', 'Przewoźnicy', 'bi-truck', 'Przewoźnicy zewnętrzni'],
        ]],
        'Parametry' => ['bi-sliders', 'Zapasy, alerty i terminy, ceny nowych produktów, wszystkie parametry', [
            ['/other-settings', 'Parametry', 'bi-sliders', 'Tygodnie zapasu, alerty i terminy, ceny nowych produktów, każdy parametr modułu produkcji'],
        ]],
    ];

    public function index()
    {
        $this->view('settings/hub', ['cards' => self::CARDS]);
    }
}

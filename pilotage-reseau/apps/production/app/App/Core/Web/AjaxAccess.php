<?php
declare(strict_types=1);

namespace App\Core\Web;

/**
 * Wywołania w tle (/ajax/…) → strony ERP, z których się je wykonuje. Prawo do JEDNEJ z tych stron wystarczy ; pusta lista =
 * każdy zalogowany (własna poczta, powiadomienia, zadania… albo kontroler sam sprawdza prawo). Adres zapisany w katalogu
 * stron (PageAccess::PAGES, np. /ajax/hr/deadlines) ma prawo z katalogu i nie powtarza się tutaj.
 *
 * Klucz : początek adresu, « * » = jeden dowolny człon ; najdokładniejszy wygrywa. « PATCH /ajax/… » : tylko ta metoda
 * (przed kluczem bez metody). Nowa trasa /ajax bez wpisu : tests/ajax_access_test.php ją wskaże.
 */
final class AjaxAccess
{
    private const DOCUMENTS = ['/shipments', '/client-orders', '/clients', '/proforma-documents', '/invoice-documents', '/logistics', '/communication', '/communication/payment-reminders', '/finances/payments-day'];

    public const RULES = [
        // Każdy zalogowany
        '/ajax/activity' => [],
        '/ajax/app-notifications' => [],
        '/ajax/erp-entry' => [],
        '/ajax/login-qr' => [],
        '/ajax/mail' => [],
        '/ajax/my-leave' => [],
        '/ajax/my-signature' => [],
        '/ajax/my-tasks' => [],
        '/ajax/procedure' => [],
        '/ajax/rail-counters' => [],
        '/ajax/search' => [],
        '/ajax/spelling' => [],
        '/ajax/tasks' => [],
        '/ajax/translate' => [],
        '/ajax/view-session' => [],
        '/ajax/wizard-actions' => [],
        '/ajax/workshop/token' => [],

        // Analiza i finanse
        '/ajax/growth' => ['/dashboard'],
        '/ajax/profitability' => ['/dashboard'],
        '/ajax/category-margin' => ['/finances/category-margin'],
        '/ajax/product-margin' => ['/finances/product-margin'],
        '/ajax/price-wizard' => ['/finances/price-wizard'],
        '/ajax/price-wizard/path' => ['/finances/price-wizard', '/workshop/supply'],
        '/ajax/store-prices' => ['/finances/category-margin'],
        '/ajax/store-prices/sync' => ['/finances/category-margin', '/settings/panel-api'],
        '/ajax/cost-calculator' => ['/cost-calculator'],
        '/ajax/cost-media-types' => ['/cost-calculator'],
        '/ajax/month-close' => ['/month-close'],
        '/ajax/finances/payments-day' => ['/finances/payments-day'],
        '/ajax/finances/payment-proofs' => ['/finances/payments-day'],
        '/ajax/finances/sales-analytics' => ['/finances/sales-analytics'],

        // Zamówienia, klienci, sprzedaż
        '/ajax/ai/proposals' => ['/client-orders/day-check', '/logistics/delays', '/shipments/ksef-day'],
        '/ajax/client-orders' => ['/client-orders'],
        '/ajax/client-orders/*/proforma' => ['/client-orders', '/proforma-documents'],
        '/ajax/clients' => ['/clients'],
        '/ajax/clients/*/activate-integration' => ['/clients', '/client-franchise-networks'],
        '/ajax/clients/*/integration-invitation-code' => ['/clients', '/client-franchise-networks'],
        '/ajax/clients/*/price-list' => ['/clients', '/price-lists', '/finances/category-margin'],
        'GET /ajax/clients/*/products/*/price' => ['/clients', '/client-orders', '/invoice-documents'],
        '/ajax/client-franchise-networks' => ['/client-franchise-networks'],
        '/ajax/franchise-products' => ['/franchise-products'],
        '/ajax/franchise-complaints' => ['/franchise-complaints'],
        '/ajax/client-complaints' => ['/client-complaints'],
        '/ajax/proforma-documents' => self::DOCUMENTS,
        'POST /ajax/proforma-documents' => ['/proforma-documents', '/client-orders', '/finances/payments-day'],
        '/ajax/invoice-documents' => self::DOCUMENTS,
        '/ajax/communication' => ['/communication'],
        '/ajax/communication/email-settings' => ['/communication/email-settings'],
        '/ajax/communication/compose/reminder' => ['/communication/compose/reminder'],
        '/ajax/communication/compose/shortage' => ['/communication', '/shipping'],
        '/ajax/communication/differences' => ['/communication/payment-reminders'],
        '/ajax/communication/payment-reminders' => ['/communication/payment-reminders'],

        // Wysyłka i logistyka
        '/ajax/shipping' => ['/shipping'],
        '/ajax/shipments' => ['/shipments'],
        '/ajax/shipments/*/documents' => ['/shipments', '/logistics', '/shipments/documents-month', '/client-orders'],
        '/ajax/complaints' => ['/shipping'],
        '/ajax/wdt-documents' => [...self::DOCUMENTS, '/franchise-complaints'],
        'PATCH /ajax/wdt-documents' => ['/shipments'],
        '/ajax/cmr-documents' => self::DOCUMENTS,
        '/ajax/difference-documents' => self::DOCUMENTS,
        'PATCH /ajax/difference-documents' => ['/shipments'],
        '/ajax/product-carriers' => ['/product-carriers'],
        '/ajax/logistics' => ['/logistics'],
        '/ajax/logistics/plan' => ['/logistics', '/workshop/stock'],
        '/ajax/pallet' => ['/products', '/workshop/products', '/logistics'],

        // Produkcja i magazyn
        '/ajax/forecast' => ['/production/forecast'],
        '/ajax/production' => ['/production'],
        '/ajax/production/capacity' => ['/production', '/production/capacity/full', '/workshop/products'],
        '/ajax/production/input-check' => ['/workshop/traceability'],
        '/ajax/production/material-lots' => ['/workshop/traceability'],
        '/ajax/production/sample-rules' => ['/workshop/traceability'],
        '/ajax/production/samples' => ['/workshop/traceability'],
        '/ajax/production-list' => ['/workshop/team-sheet'],
        '/ajax/production-plan' => ['/workshop/team-sheet'],
        '/ajax/stock/forecast' => ['/workshop/stock'],
        '/ajax/stock/periods' => ['/workshop/stock'],
        '/ajax/stock/stock-state' => ['/stock', '/logistics/stock'],
        '/ajax/time' => ['/time'],
        '/ajax/time/costs' => ['/time/costs'],
        '/ajax/staff' => ['/staff'],
        '/ajax/staff/team-bonus' => ['/staff/team-bonus'],

        // Zakupy
        '/ajax/purchasing' => ['/purchasing'],
        '/ajax/purchasing/nc' => ['/purchasing/nc'],
        '/ajax/purchasing/nc-review' => ['/purchasing/nc-review'],
        '/ajax/purchasing/supplier-review' => ['/purchasing/supplier-review'],
        '/ajax/material-suppliers' => ['/material-suppliers', '/materials'],

        // Produkty, receptury, surowce
        '/ajax/products' => ['/products', '/workshop/products'],
        '/ajax/products/price-list' => ['/price-lists', '/products'],
        '/ajax/products/*/standard-price' => ['/price-lists', '/workshop/products'],
        '/ajax/products/*/compare' => ['/ajax/products/catalog-states'],
        '/ajax/products/*/publish-saved' => ['/ajax/products/catalog-states'],
        '/ajax/products/*/synchronize' => ['/ajax/products/catalog-states'],
        '/ajax/product-categories' => ['/product-categories', '/workshop/products'],
        '/ajax/compositions' => ['/compositions', '/workshop/products'],
        '/ajax/recipes' => ['/recipes'],
        '/ajax/recipes/products-without-recipe' => ['/recipes', '/recipes/month'],
        '/ajax/recipe-competencies' => ['/recipes', '/production-employees'],
        '/ajax/semi-products' => ['/semi-products', '/workshop/products'],
        '/ajax/test-products' => ['/test-products'],
        '/ajax/test-product-stages' => ['/test-product-stages'],
        '/ajax/dev-cards' => ['/test-products'],
        '/ajax/materials' => ['/materials'],
        '/ajax/materials/*/aliases' => ['/materials', '/aliases'],
        '/ajax/materials/*/price' => ['/materials/prices'],
        '/ajax/materials/*/price-history' => ['/materials/prices', '/materials', '/purchasing'],
        '/ajax/materials/*/recalculate-related-recipe-costs' => ['/materials/prices'],
        '/ajax/material-categories' => ['/material-categories'],
        '/ajax/allergens' => ['/allergens', '/aliases'],
        '/ajax/audits' => ['/audits'],
        '/ajax/audits/ppwr-data' => ['/ppwr'],
        '/ajax/audits/ppwr-product-packaging' => ['/ppwr'],

        // Administracja
        '/ajax/hr' => ['/hr'],
        '/ajax/payroll' => ['/payroll'],
        '/ajax/organization' => ['/organization'],
        '/ajax/organization/access' => ['/organization/access'],
        '/ajax/organization/menu' => ['/organization/access'],
        '/ajax/organization/erp-qr' => ['/organization/access'],
        '/ajax/organization/activity' => ['/organization/activity'],
        '/ajax/organization/execution' => ['/organization/execution', '/control'],
        '/ajax/organization/team-tasks' => ['/organization/team-tasks', '/control'],
        '/ajax/organization/week-plan' => ['/organization/week-plan'],
        '/ajax/organization/users' => ['/organization/users', '/users'],
        '/ajax/settings' => ['/settings'],
        '/ajax/settings/ai' => ['/settings/ai'],
        '/ajax/settings/franchise-applications' => ['/settings/franchise-applications'],
        '/ajax/settings/ksef/purchase-invoices' => ['/settings/ksef/purchase-invoices'],
        '/ajax/settings/panel-api' => ['/settings/panel-api'],
    ];

    /** Strony, z których jedna wystarcza ; [] = każdy zalogowany ; null = adres bez wpisu. @return list<string>|null */
    public static function pages(string $method, string $uri): ?array
    {
        $rule = self::rule($method, $uri);
        $fromCatalogue = self::catalogued($uri);
        if ($rule !== null && ($fromCatalogue === null || substr_count($rule, '/') > substr_count($fromCatalogue, '/'))) return self::RULES[$rule];
        return $fromCatalogue !== null ? [$fromCatalogue] : null;
    }

    /** Klucz RULES pasujący do adresu (najdokładniejszy) albo null. */
    public static function rule(string $method, string $uri): ?string
    {
        $uri = explode('/', trim($uri, '/'));
        $best = null;
        $bestScore = -1;
        foreach (self::RULES as $key => $_) {
            $path = $key;
            $score = 0;
            if ($key[0] !== '/') {
                [$only, $path] = explode(' ', $key, 2);
                if ($only !== $method) continue;
                $score = 1;
            }
            $parts = explode('/', trim($path, '/'));
            if (count($parts) > count($uri)) continue;
            foreach ($parts as $i => $part) {
                if ($part !== '*' && $part !== $uri[$i]) continue 2;
                $score += $part === '*' ? 10 : 11;
            }
            if ($score > $bestScore) {
                $best = $key;
                $bestScore = $score;
            }
        }
        return $best;
    }

    /** Adres /ajax/… zapisany w katalogu stron (najdłuższy pasujący) albo null. */
    private static function catalogued(string $uri): ?string
    {
        $best = null;
        foreach (PageAccess::PAGES as [, , $prefixes]) {
            foreach ($prefixes as $p) {
                if (str_starts_with($p, '/ajax/') && ($uri === $p || str_starts_with($uri, $p . '/')) && strlen($p) > strlen((string) $best)) $best = $p;
            }
        }
        return $best;
    }
}

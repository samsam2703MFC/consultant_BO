<?php
namespace App\Core\Twig;

use App\Core\Helpers\GlobalRegistry;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class AppExtension extends AbstractExtension
{
    private $old;

    public function __construct(array $old)
    {
        $this->old = $old;

    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('old', [ $this, 'getOld' ]),
            // Wersja zasobów (?v=) : JS, CSS i etykiety mają długą pamięć w przeglądarce (stale-while-revalidate),
            // nowy adres po każdym wdrożeniu — inaczej stary skrypt spotyka nowe etykiety (klucze zamiast tekstów).
            new TwigFunction('asset_v', [ self::class, 'assetVersion' ]),
            new TwigFunction('deployed_at', [ self::class, 'deployedAt' ]),
            // Zakładki grupy stron (BDO, PPWR, zwroty, archiwum) nad nagłówkiem ; lista grup dla railu i wyszukiwarki.
            new TwigFunction('page_tabs_html', fn(mixed $date = null) => \App\Core\Web\PageTabs::html(ROOT, null, is_string($date) ? $date : null), ['is_safe' => ['html']]),
            new TwigFunction('page_tab_groups', fn() => \App\Core\Web\PageTabs::visibleGroups()),
            // [253] Rail : menu bieżącego użytkownika (sekcje, pozycje) i wszystkie pozycje (wyszukiwarka).
            new TwigFunction('rail_menu', fn() => \App\Core\Web\Rail::menu()),
            new TwigFunction('rail_all', fn() => \App\Core\Web\Rail::all()),
            // Dzień wysyłki : 7 etapów dnia nad zakładkami tej grupy (Załadunek, Wyślij dzień, Dokumenty, Powiadomienia, Potwierdzenia).
            new TwigFunction('shipping_day_steps', [self::class, 'shippingDaySteps'], ['is_safe' => ['html']]),
            // Uprawnienia stanowisk : czy użytkownik widzi stronę ; prefiksy stron z widocznością dla railu i wyszukiwarki.
            // [353] Procedury SOP przypięte do bieżącej strony (przycisk « Procedura »).
            new TwigFunction('sop_here', [self::class, 'sopHere']),
            new TwigFunction('can_see', fn(string $path) => \App\Core\Web\PageAccess::visible($path)),
            new TwigFunction('rail_access', fn() => (object) \App\Core\Web\PageAccess::$rail),
            new TwigFunction('view_session', fn() => \App\Core\Web\ViewSession::menu()),
            // [275] Wejście do ERP przez QR : « W pracy od … · Zakończ dzień » w pasku u góry.
            new TwigFunction('rail_mail', fn() => \App\Core\Web\RailUser::mail()),
            new TwigFunction('erp_day', fn() => \App\Core\Web\ErpDay::state()),
            new TwigFunction('can', function(string $perm, array $perms = null) {
                $perms = $perms ?? (GlobalRegistry::get('user')['permissions'] ?? []);
                return in_array($perm, $perms, true);
            }),
            new TwigFunction('canAny', function(array $required, array $perms = null) {
                $perms = $perms ?? (GlobalRegistry::get('user')['permissions'] ?? []);
                return count(array_intersect($required, $perms)) > 0;
            }),
        ];
    }

    /** Pasek etapów dnia wysyłki (ShippingDayService) dla dnia strony ; pusty poza zakładkami « Dzień wysyłki » albo przy błędzie. */
    /** @return list<array{id:int, code:string, title:string, status:string}> procedury SOP bieżącej strony (bez błędu, gdy tabel jeszcze nie ma) */
    public static function sopHere(): array
    {
        $container = GlobalRegistry::get('container');
        if ($container === null) return [];
        try {
            return $container->get(\App\Services\Workshop\Production\SopService::class)->forPath(\App\Core\Web\PageTabs::currentPath());
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function shippingDaySteps(mixed $pageDate = null): string
    {
        $group = \App\Core\Web\PageTabs::forPath(\App\Core\Web\PageTabs::currentPath());
        $container = GlobalRegistry::get('container');
        if (($group['key'] ?? null) !== 'shipping_day' || $container === null) return '';
        try {
            // dzień pokazany przez stronę (każda ma swój domyślny), inaczej ?date=, inaczej najbliższy dzień wysyłki
            $date = is_string($pageDate) && $pageDate !== '' ? $pageDate : (string) ($_GET['date'] ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) $date = $container->get(\App\Services\Logistics\LogisticsService::class)->defaultDate();
            $day = $container->get(\App\Services\Logistics\ShippingDayService::class)->steps($date);
            $dates = $container->get(\App\Services\Logistics\LogisticsService::class)->dates();
        } catch (\Throwable $e) {
            return '';
        }
        $e = fn(string $v) => htmlspecialchars($v, ENT_QUOTES);
        $icons = ['done' => 'bi-check-circle-fill', 'current' => 'bi-circle-half', 'warn' => 'bi-exclamation-triangle-fill', 'todo' => 'bi-circle'];
        $states = ['done' => 'gotowe', 'current' => 'w toku', 'warn' => 'do sprawdzenia', 'todo' => 'do zrobienia'];
        $path = \App\Core\Web\PageTabs::currentPath();
        $items = '';
        foreach ($day['steps'] as $s) {
            $here = strtok($s['url'], '?') === $path;
            $items .= '<li class="at-day-step is-' . $e($s['state']) . ($here ? ' is-here' : '') . '"><a href="' . $e(ROOT . $s['url']) . '"' . ($here ? ' aria-current="step"' : '') . '>'
                . '<span class="at-day-step-n"><i class="bi ' . $icons[$s['state']] . '" aria-hidden="true"></i> ' . (int) $s['n'] . '</span>'
                . '<span class="at-day-step-label">' . $e($s['label']) . '</span>'
                . '<span class="at-day-step-detail">' . $e($s['detail']) . '<span class="visually-hidden"> — ' . $states[$s['state']] . '</span></span></a></li>';
        }
        // [458] Jedyny wybór dnia na stronach dnia (dawniej też lista na każdej stronie i dzień w podtytule) : dni wysyłki
        // (jak dawne listy) oraz dzień wcześniej / później (dowolny dzień, jak dawne pole daty Potwierdzeń i Dokumentów).
        $options = '';
        $found = false;
        foreach ($dates as $d) {
            $on = $d['ship_date'] === $day['date'];
            $found = $found || $on;
            $n = (int) $d['customers'];
            $options .= '<option value="' . $e($d['ship_date']) . '"' . ($on ? ' selected' : '') . '>' . $e(day_label_pl($d['ship_date'])) . ' · ' . $n . ' ' . ($n === 1 ? 'klient' : 'klientów') . '</option>';
        }
        if (!$found) $options = '<option value="' . $e($day['date']) . '" selected>' . $e(day_label_pl($day['date'])) . ' · brak zamówień</option>' . $options;
        $shift = fn(int $d) => $e(ROOT . $path . '?date=' . date('Y-m-d', strtotime($day['date'] . " {$d} day")));
        $picker = '<form method="get" action="' . $e(ROOT . $path) . '" class="at-day-pick">'
            . '<a class="btn btn-sm btn-outline-secondary" href="' . $shift(-1) . '" aria-label="Poprzedni dzień"><i class="bi bi-chevron-left" aria-hidden="true"></i></a>'
            . '<label for="atDayPick" class="visually-hidden">Dzień wysyłki</label><select id="atDayPick" name="date" class="form-select form-select-sm" onchange="this.form.submit()">' . $options . '</select>'
            . '<a class="btn btn-sm btn-outline-secondary" href="' . $shift(1) . '" aria-label="Następny dzień"><i class="bi bi-chevron-right" aria-hidden="true"></i></a></form>';
        return '<nav class="at-day-steps" aria-label="Dzień wysyłki ' . $e(day_label_pl($day['date'])) . '"><div class="at-day-steps-head"><strong>Dzień wysyłki</strong>' . $picker
            . ' <span>' . (int) $day['customers'] . ' klientów · etapy dnia po kolei</span></div><ol>' . $items . '</ol></nav>';
    }

    /** Najnowsza data zmiany skryptów modułu, arkuszy stylów i etykiet (raz na żądanie). */
    /**
     * [301] Dernière livraison du serveur : fichier DEPLOYED écrit par deploy/server.sh (« epoch commit ») ; sans lui,
     * date du fichier le plus récent des ressources. @return array{at:string, title:string}
     */
    public static function deployedAt(): array
    {
        static $out = null;
        if ($out !== null) return $out;
        $file = dirname(__DIR__, 3) . '/DEPLOYED';
        $parts = is_file($file) ? preg_split('/\s+/', trim((string) @file_get_contents($file))) : [];
        $ts = ctype_digit((string) ($parts[0] ?? '')) ? (int) $parts[0] : (int) self::assetVersion();
        $commit = preg_match('/^[0-9a-f]{7,40}$/', (string) ($parts[1] ?? '')) ? $parts[1] : '';
        return $out = ['at' => $ts > 0 ? date('d.m.Y H:i', $ts) : '', 'title' => 'Ostatnia aktualizacja serwera' . ($commit !== '' ? ' · ' . $commit : '')];
    }

    public static function assetVersion(): string
    {
        static $version = null;
        if ($version === null) {
            $public = dirname(__DIR__, 3) . '/public';
            $files = array_merge(glob($public . '/assets/js/workshop/*.js') ?: [], glob($public . '/assets/js/product/*.js') ?: [], glob($public . '/assets/js/at-*.js') ?: [], glob($public . '/assets/css/*.css') ?: [], glob($public . '/resources/lang/ui/*/*.json') ?: []);
            $version = (string) max(array_map(fn($f) => (int) @filemtime($f), $files ?: [__FILE__]));
        }
        return $version;
    }

    public function getFilters(): array
    {
        return [
            new \Twig\TwigFilter('currency', [ $this, 'formatCurrency' ]),
            new \Twig\TwigFilter('plural_pl', [ $this, 'pluralPl' ]),
            new \Twig\TwigFilter('day_pl', 'day_label_pl'),
            new \Twig\TwigFilter('eur', [ $this, 'formatEur' ]),
            new \Twig\TwigFilter('pct', [ $this, 'formatPct' ]),
            new \Twig\TwigFilter('pln', [ $this, 'formatPln' ]),
            new \Twig\TwigFilter('page_h1', [ self::class, 'pageH1' ], ['is_safe' => ['html']]),
        ];
    }

    /**
     * [457] Audit UX (D-29) : tytuł strony = h1. Bloki « page_heading » widoków używają h3 (stylowane jak h1 w ds.css) :
     * układ zamienia pierwszy nagłówek h3 bloku na h1, o ile blok nie ma już h1. Reszta HTML bez zmian.
     */
    /**
     * [457] To samo dla widoków .view.php (header.view.php / footer.view.php) : pierwszy h3 zaraz w bloku « page-title »
     * (tytuł strony) staje się h1 ; strona bez takiego bloku zostaje bez zmian.
     */
    public static function pageH1View(string $html): string
    {
        $pt = strpos($html, 'class="page-title');
        if ($pt === false) return $html;
        $h = stripos($html, '<h3', $pt);
        $h1 = stripos($html, '<h1', $pt);
        if ($h === false || $h - $pt > 600 || ($h1 !== false && $h1 < $h)) return $html;
        return substr($html, 0, $pt) . self::pageH1(substr($html, $pt));
    }

    public static function pageH1($html): string
    {
        $html = (string) $html;
        if ($html === '' || stripos($html, '<h1') !== false) return $html;
        $open = stripos($html, '<h3');
        if ($open === false) return $html;
        $close = stripos($html, '</h3>', $open);
        if ($close === false) return $html;
        return substr($html, 0, $open) . '<h1' . substr($html, $open + 3, $close - $open - 3) . '</h1>' . substr($html, $close + 5);
    }

    /**
     * Format number as currency (PLN)
     * @param float $amount
     * @param int $decimals
     * @return string
     */
    public function formatCurrency($amount, int $decimals = 2): string
    {
        return number_format((float)$amount, $decimals, ',', ' ') . ' zł';
    }

    /** Kwota w euro bez groszy: 12 345 € (null → —). */
    public function formatEur($amount, int $decimals = 0): string
    {
        return $amount === null ? '—' : number_format((float) $amount, $decimals, ',', ' ') . ' €';
    }

    /** Kwota w złotych bez groszy: 4 806 zł (null → —). */
    public function formatPln($amount, int $decimals = 0): string
    {
        return $amount === null ? '—' : number_format((float) $amount, $decimals, ',', ' ') . ' zł';
    }

    /** Procent z jednym miejscem po przecinku: 49,1 % (null → —). */
    public function formatPct($value, int $decimals = 1): string
    {
        return $value === null ? '—' : number_format((float) $value, $decimals, ',', ' ') . ' %';
    }

    /**
     * Liczba z polską odmianą: {{ n|plural_pl('zamówienie', 'zamówienia', 'zamówień') }}
     */
    public function pluralPl($count, string $one, string $few, string $many): string
    {
        $n = abs((int) $count);
        $word = $n === 1 ? $one
            : (($n % 10 >= 2 && $n % 10 <= 4 && ($n % 100 < 12 || $n % 100 > 14)) ? $few : $many);
        return number_format((int) $count, 0, ',', ' ') . ' ' . $word;
    }

    public function getOld(string $key, $default = '')
    {
        return $this->old[$key] ?? $default;
    }
    public function getGlobals(): array
    {
        return ['old' => $this->old];
    }
}
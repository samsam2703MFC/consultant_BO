<?php
declare(strict_types=1);

namespace App\Services\Organization;

use App\Core\Web\AjaxAccess;
use App\Core\Web\PageAccess;
use App\Repositories\Organization\AccessRefusalRepository;

/**
 * Prawa stanowisk przy wywołaniach w tle (/ajax/…) : strony są sprawdzane w App, wywołania dotąd nie. Parametr
 * access.ajax_check : off = bez sprawdzania ; log (na start) = wywołanie działa, a brak prawa trafia do n_access_refusal
 * (Uprawnienia i menu › Wywołania bez prawa) ; block = odmowa.
 */
final class AjaxAccessService
{
    public const DAYS = 30;

    public function __construct(private PageAccessService $access, private AccessRefusalRepository $refusals) {}

    /**
     * Komunikat odmowy albo null (wywołanie idzie dalej). $address : adres bez numerów (trasa), do zapisu.
     * Błąd bazy nie zatrzymuje pracy — jak przy stronach (App).
     */
    public function refuse(int $userId, string $method, string $uri, string $address): ?string
    {
        try {
            $pages = AjaxAccess::pages($method, $uri);
            if (!$pages) return null;
            foreach ($pages as $page) if ($this->access->canSee($userId, $page)) return null;
            $mode = $this->refusals->mode();
            if ($mode === 'off') return null;
            $rights = self::labels($pages);
            try {
                $this->refusals->add($userId, $method, $address, implode(' / ', $rights), $mode === 'block');
            } catch (\Throwable $e) {
                error_log('[ajax-access] ' . $e->getMessage()); // zapis się nie udał : odmowa (block) i tak obowiązuje
            }
            return $mode === 'block' ? 'Brak dostępu : ta czynność wymaga prawa « ' . implode(' » albo « ', array_slice($rights, 0, 3)) . ' ». Prawa nadaje administrator (Uprawnienia i menu).' : null;
        } catch (\Throwable $e) {
            error_log('[ajax-access] ' . $e->getMessage());
            return null;
        }
    }

    /** Tablica na stronie « Uprawnienia i menu ». @return array{mode:string, days:int, rows:array} */
    public function summary(): array
    {
        try {
            return ['mode' => $this->refusals->mode(), 'days' => self::DAYS, 'rows' => $this->refusals->recent(self::DAYS)];
        } catch (\Throwable $e) {
            error_log('[ajax-access] ' . $e->getMessage());
            return ['mode' => 'log', 'days' => self::DAYS, 'rows' => []];
        }
    }

    /** Krótkie nazwy praw (do nawiasu albo dwukropka), bez powtórzeń. @return list<string> */
    private static function labels(array $pages): array
    {
        $out = [];
        foreach ($pages as $page) {
            $key = PageAccess::keyFor($page);
            if ($key !== null) $out[$key] = trim(preg_split('/ \(| : | — /u', PageAccess::PAGES[$key][0])[0]);
        }
        return array_values(array_unique($out));
    }
}

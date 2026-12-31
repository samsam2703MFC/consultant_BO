<?php
declare(strict_types=1);

namespace App\Services\Communication;

use App\Services\Organization\PageAccessService;

/**
 * Wiadomości z danymi pracowników (godziny, karta miesiąca) w tej samej kolejce co e-maile do klientów : prawo « Komunikacja »
 * nie wystarcza, trzeba jeszcze widzieć stronę, z której wyszły. Dziennik, szczegóły i stan wysyłek pytają tutaj.
 */
final class RestrictedMessages
{
    /** Rodzaj wiadomości → strona, którą trzeba widzieć. */
    private const PAGES = ['time_day' => '/time', 'time_sheet' => '/time'];

    public function __construct(private PageAccessService $access) {}

    /** @return list<string> rodzaje niewidoczne dla tej osoby */
    public function hiddenFrom(?int $userId): array
    {
        return array_keys(array_filter(self::PAGES, fn(string $page) => !$this->access->canSee($userId, $page)));
    }
}

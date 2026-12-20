<?php
declare(strict_types=1);

namespace App\Repositories\Workshop;

/** Asystent produkcji : odczyty pomocnicze (tylko odczyt, nic nie zapisuje). */
final class ProductionAssistantRepository extends WorkshopRepository
{
    protected string $table = 'n_prod_group';

    /** @return array<int, string> id grupy => nazwa (PL) */
    public function groupNames(): array
    {
        $out = [];
        foreach ($this->all('SELECT id, name_pl FROM n_prod_group ORDER BY sort_order, name_pl') as $g) {
            $out[(int) $g['id']] = (string) $g['name_pl'];
        }
        return $out;
    }
}

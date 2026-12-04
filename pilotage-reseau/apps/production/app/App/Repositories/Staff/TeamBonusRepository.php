<?php
namespace App\Repositories\Staff;

use App\Repositories\Workshop\WorkshopRepository;

/**
 * Premie zespołów : progi (n_bonus_tier), zakładka « Premia » grupy (n_prod_group.bonus_visible) i dni obecności
 * osób grupy w miesiącu (odbicia n_prod_clock). Osoby grupy jak na tablecie : grupa główna albo zespół grupy.
 */
final class TeamBonusRepository extends WorkshopRepository
{
    protected string $table = 'n_bonus_tier';

    private const MEMBER = '(e.id_primary_group = ? OR e.id IN (SELECT m.id_employee FROM n_prod_team_member m JOIN n_prod_team t ON t.id = m.id_team WHERE t.id_group = ? AND t.active = 1))';

    /** @return list<array{id:int, from:float, amount:float, pct:?float}> rosnąco ; pct : [464] udział kosztu (%), null = próg sprzed [464] */
    public function tiers(): array
    {
        return array_map(fn($r) => ['id' => (int) $r['id'], 'from' => (float) $r['from_per_person_pln'], 'amount' => (float) $r['amount_pln'],
            'pct' => $r['cost_pct'] !== null ? (float) $r['cost_pct'] : null],
            $this->all('SELECT id, from_per_person_pln, amount_pln, cost_pct FROM n_bonus_tier ORDER BY from_per_person_pln'));
    }

    /** @param list<array{from:float, amount:float, pct?:?float}> $tiers zastępują wszystkie progi (w transakcji wywołującego) */
    public function replaceTiers(array $tiers, ?int $userId): void
    {
        $this->db->exec('DELETE FROM n_bonus_tier');
        $stmt = $this->db->prepare('INSERT INTO n_bonus_tier (from_per_person_pln, amount_pln, cost_pct, updated_by) VALUES (?, ?, ?, ?)');
        foreach ($tiers as $t) $stmt->execute([$t['from'], $t['amount'], $t['pct'] ?? null, $userId]);
    }

    /** Aktywne grupy z działem kosztów (sprzedaż WDT idzie na dział) i widocznością zakładki. */
    public function groups(): array
    {
        return $this->all('SELECT id, name_pl, name_fr, color, id_section, bonus_visible FROM n_prod_group WHERE active = 1 ORDER BY sort_order, name_pl');
    }

    public function group(int $id): ?array
    {
        return $this->all('SELECT id, name_pl, name_fr, color, id_section, bonus_visible FROM n_prod_group WHERE id = ? AND active = 1', [$id])[0] ?? null;
    }

    public function setVisible(int $groupId, bool $visible): void
    {
        $this->db->prepare('UPDATE n_prod_group SET bonus_visible = ? WHERE id = ?')->execute([(int) $visible, $groupId]);
    }

    /**
     * [449] Pracownicy produkcji (production_employee, strona /production-employees) z działem, stanem « aktywny »
     * (n_prod_employee.active, domyślnie tak), prawem do premii (n_staff_pay.bonus_eligible, domyślnie tak) i profilem
     * tabletu (n_prod_employee.id, dla dni obecności ; null = brak profilu).
     * @return list<array{id:int, name:string, section:int, active:bool, eligible:bool, prod_id:?int}>
     */
    public function sectionEmployees(): array
    {
        return array_map(fn($r) => ['id' => (int) $r['id'], 'name' => trim($r['name']), 'section' => (int) $r['id_section'],
                'active' => (int) $r['active'] === 1, 'eligible' => (int) $r['eligible'] === 1, 'prod_id' => $r['prod_id'] !== null ? (int) $r['prod_id'] : null],
            $this->all("SELECT pe.id, CONCAT(COALESCE(pe.name, ''), ' ', COALESCE(pe.surname, '')) AS name, pe.id_section,
                    COALESCE(e.active, 1) AS active, COALESCE(p.bonus_eligible, 1) AS eligible, e.id AS prod_id
                FROM production_employee pe
                LEFT JOIN n_prod_employee e ON e.id_production_employee = pe.id
                LEFT JOIN n_staff_pay p ON p.id_production_employee = pe.id
                WHERE pe.id_section IS NOT NULL
                ORDER BY pe.surname, pe.name"));
    }

    /**
     * [449] Dni z odbiciem w [from, to] dla profili tabletu ; group_days = dni, w których ktokolwiek z nich się odbił.
     * @param list<int> $prodIds
     * @return array{days:array<int,int>, group_days:int}
     */
    public function presenceOf(array $prodIds, string $from, string $to): array
    {
        $prodIds = array_values(array_unique(array_filter(array_map('intval', $prodIds), fn($i) => $i > 0)));
        if ($prodIds === []) return ['days' => [], 'group_days' => 0];
        $in = implode(',', array_fill(0, count($prodIds), '?'));
        $days = [];
        foreach ($this->all("SELECT k.id_employee, COUNT(DISTINCT DATE(k.clock_in)) AS n FROM n_prod_clock k
                WHERE k.id_employee IN ({$in}) AND k.clock_in >= ? AND k.clock_in < ? + INTERVAL 1 DAY GROUP BY k.id_employee", [...$prodIds, $from, $to]) as $r) {
            $days[(int) $r['id_employee']] = (int) $r['n'];
        }
        $all = $this->all("SELECT COUNT(DISTINCT DATE(k.clock_in)) AS n FROM n_prod_clock k
                WHERE k.id_employee IN ({$in}) AND k.clock_in >= ? AND k.clock_in < ? + INTERVAL 1 DAY", [...$prodIds, $from, $to]);
        return ['days' => $days, 'group_days' => (int) ($all[0]['n'] ?? 0)];
    }

    /** [267] Koszt pracodawcy (zł / miesiąc) aktywnych osób : profil produkcji (n_prod_employee.id) => koszt. */
    public function employerCosts(): array
    {
        return array_map('floatval', array_column($this->all('SELECT e.id, pe.cost FROM n_prod_employee e
            JOIN production_employee pe ON pe.id = e.id_production_employee WHERE e.active = 1'), 'cost', 'id'));
    }

    /**
     * Osoby grupy (aktywne) i ich dni z odbiciem w [from, to] ; group_days = dni, w których ktokolwiek z grupy się odbił.
     * @return array{people:list<array{id:int, name:string, days:int}>, group_days:int}
     */
    public function presence(int $groupId, string $from, string $to): array
    {
        $people = $this->all(
            "SELECT e.id, TRIM(CONCAT(pe.name, ' ', pe.surname)) AS name,
                    (SELECT COUNT(DISTINCT DATE(k.clock_in)) FROM n_prod_clock k WHERE k.id_employee = e.id AND k.clock_in >= ? AND k.clock_in < ? + INTERVAL 1 DAY) AS days
             FROM n_prod_employee e JOIN production_employee pe ON pe.id = e.id_production_employee
             WHERE e.active = 1 AND " . self::MEMBER . ' ORDER BY pe.surname, pe.name',
            [$from, $to, $groupId, $groupId]
        );
        $days = $this->all(
            'SELECT COUNT(DISTINCT DATE(k.clock_in)) AS n FROM n_prod_clock k JOIN n_prod_employee e ON e.id = k.id_employee
             WHERE k.clock_in >= ? AND k.clock_in < ? + INTERVAL 1 DAY AND ' . self::MEMBER,
            [$from, $to, $groupId, $groupId]
        );
        return [
            'people' => array_map(fn($p) => ['id' => (int) $p['id'], 'name' => $p['name'], 'days' => (int) $p['days']], $people),
            'group_days' => (int) ($days[0]['n'] ?? 0),
        ];
    }
}

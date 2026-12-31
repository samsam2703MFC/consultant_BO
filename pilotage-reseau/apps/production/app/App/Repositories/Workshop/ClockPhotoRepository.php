<?php
declare(strict_types=1);

namespace App\Repositories\Workshop;

/** Zdjęcia odzieży roboczej przy odbiciu (n_clock_photo) : obraz zaszyfrowany, wynik AI, decyzja kierownika. */
final class ClockPhotoRepository extends WorkshopRepository
{
    protected string $table = 'n_clock_photo';
    protected array $writable = ['id_clock', 'direction', 'id_question', 'question', 'taken_at', 'missing', 'image_enc', 'ai_status', 'ai_items', 'ai_reason',
        'ai_model', 'ai_tokens_in', 'ai_tokens_out', 'ai_checked_at', 'ai_next_at', 'decision', 'decision_note', 'decided_by', 'decided_at'];

    private const LIST = "p.id, p.id_clock, p.direction, p.question, p.taken_at, p.missing, p.image_enc IS NOT NULL AS has_image, p.purged_at, p.ai_status, p.ai_items,
        p.ai_reason, p.ai_checked_at, p.ai_attempts, p.ai_next_at, p.decision, p.decision_note, p.decided_at, COALESCE(NULLIF(u.displayed_name, ''), u.login) AS decided_name";

    /** @return array<int, list<array>> odbicie => zdjęcia (bez obrazu) */
    public function forClocks(array $clockIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $clockIds))));
        if (!$ids) return [];
        $out = [];
        foreach ($this->all('SELECT ' . self::LIST . ' FROM n_clock_photo p LEFT JOIN user u ON u.id = p.decided_by
                             WHERE p.id_clock IN (' . implode(',', $ids) . ') ORDER BY p.id') as $r) $out[(int) $r['id_clock']][] = $r;
        return $out;
    }

    /** Jedno zdjęcie bez obrazu. */
    public function summary(int $id): ?array
    {
        return $this->all('SELECT ' . self::LIST . ' FROM n_clock_photo p LEFT JOIN user u ON u.id = p.decided_by WHERE p.id = ?', [$id])[0] ?? null;
    }

    public function image(int $id): ?string
    {
        $r = $this->all('SELECT image_enc FROM n_clock_photo WHERE id = ?', [$id])[0] ?? null;
        return $r['image_enc'] ?? null;
    }

    /** Zdjęcia czekające na kontrolę AI (nowe i po nieudanej próbie, gdy minął odstęp). @return list<int> */
    public function due(string $now, int $maxAttempts, int $limit): array
    {
        return array_map('intval', array_column($this->all("SELECT id FROM n_clock_photo WHERE ai_status IN ('pending', 'error') AND image_enc IS NOT NULL AND decision IS NULL
            AND ai_attempts < ? AND (ai_next_at IS NULL OR ai_next_at <= ?) ORDER BY id LIMIT " . max(1, $limit), [$maxAttempts, $now]), 'id'));
    }

    /**
     * Rezerwacja przed wywołaniem AI : zadanie w tle i przycisk nie sprawdzają tego samego zdjęcia dwa razy naraz.
     * « pending » z terminem w przyszłości = kontrola trwa ; « error » z terminem = odstęp, przycisk go nie czeka.
     */
    public function claim(int $id, string $now, string $until, bool $manual): bool
    {
        $free = $manual ? "(ai_status <> 'pending' OR ai_next_at IS NULL OR ai_next_at <= ?)" : "ai_status IN ('pending', 'error') AND (ai_next_at IS NULL OR ai_next_at <= ?)";
        $s = $this->db->prepare("UPDATE n_clock_photo SET ai_status = 'pending', ai_attempts = LEAST(ai_attempts + 1, 200), ai_next_at = ? WHERE id = ? AND image_enc IS NOT NULL AND {$free}");
        $s->execute([$until, $id, $now]);
        return $s->rowCount() === 1;
    }

    /** Rezerwacja oddana bez liczenia próby (klucz odrzucony, brak sieci : to nie wina zdjęcia). */
    public function release(int $id, ?string $next, string $reason): void
    {
        $this->db->prepare("UPDATE n_clock_photo SET ai_status = 'error', ai_attempts = GREATEST(ai_attempts, 1) - 1, ai_next_at = ?, ai_reason = ? WHERE id = ?")->execute([$next, $reason, $id]);
    }

    /** Obrazy starsze niż termin : usunięte ; niesprawdzone przestają czekać. */
    public function purge(string $before, string $now): int
    {
        $s = $this->db->prepare("UPDATE n_clock_photo SET image_enc = NULL, purged_at = ?, ai_status = IF(ai_status IN ('pending', 'error'), 'none', ai_status), ai_next_at = NULL
                                 WHERE image_enc IS NOT NULL AND taken_at < ?");
        $s->execute([$now, $before]);
        return $s->rowCount();
    }
}

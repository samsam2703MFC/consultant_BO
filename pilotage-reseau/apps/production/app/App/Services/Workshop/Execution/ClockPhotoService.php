<?php
declare(strict_types=1);

namespace App\Services\Workshop\Execution;

use App\Core\Api\Workshop\WorkshopConfig;
use App\Exceptions\CustomException;
use App\Repositories\Workshop\AuditLogRepository;
use App\Repositories\Workshop\ClockPhotoRepository;
use App\Repositories\Workshop\ParamRepository;

/**
 * Zdjęcie odzieży roboczej, zrobione przy potwierdzeniu punktu « Jestem w odzieży roboczej » na tablecie albo telefonie.
 *
 * Zdjęcie nigdy nie blokuje odbicia : ewidencja czasu pracy jest ważniejsza. Bez aparatu, z nieczytelnym plikiem albo przy
 * błędzie zapisu odbicie jest zapisane, a kierownik widzi « brak zdjęcia » z przyczyną.
 *
 * Dane osobowe : obraz tylko w bazie, zaszyfrowany (AES-256-GCM, klucz z sekretu serwera — kopia bazy nie pokazuje twarzy),
 * nigdy w publicznym magazynie zdjęć ; widzą go tylko osoby z prawem « Czas pracy » ; usuwany po clock.photo_days dniach.
 * Decyzja należy do kierownika : wynik AI (ClockPhotoCheckService) tylko podpowiada i nie blokuje zatwierdzenia dnia.
 */
final class ClockPhotoService
{
    public const MAX_BYTES = 800000;
    public const MAX_EDGE = 2400;
    public const MISSING = ['no_camera' => 'aparat niedostępny', 'invalid' => 'plik nieczytelny', 'storage' => 'błąd zapisu zdjęcia'];
    public const ITEMS = ['headwear' => 'Głowa (czepek, siatka, czapka)', 'clothing' => 'Ubranie (fartuch, kitel, bluza)', 'shoes' => 'Obuwie robocze'];

    public function __construct(private ClockPhotoRepository $repo, private ParamRepository $params, private WorkshopConfig $config, private AuditLogRepository $log)
    {
    }

    public function days(): int
    {
        return max(1, min(90, (int) $this->params->get('clock.photo_days', '14')));
    }

    public function aiEnabled(): bool
    {
        return $this->params->get('clock.photo_ai', '1') === '1';
    }

    /** Informacja na ekranie aparatu : kto widzi zdjęcie i jak długo jest trzymane. */
    public function notice(): array
    {
        return ['days' => $this->days(), 'ai' => $this->aiEnabled()];
    }

    /**
     * Zapis po odbiciu (poza jego transakcją). $photos : [{id, text, image: ?string (data URL), missing: ?string}].
     * Żaden błąd nie wychodzi na zewnątrz : odbicie jest już zapisane.
     */
    public function save(int $clockId, string $direction, array $photos, string $at): void
    {
        foreach ($photos as $p) {
            $row = ['id_clock' => $clockId, 'direction' => $direction, 'id_question' => (int) $p['id'], 'question' => mb_substr((string) $p['text'], 0, 200), 'taken_at' => $at];
            try {
                $jpeg = self::decode($p['image'] ?? null);
                $missing = $jpeg !== null ? null : (($p['image'] ?? null) !== null ? 'invalid' : 'no_camera');
                $this->repo->insert($row + ['missing' => $missing, 'image_enc' => $jpeg !== null ? $this->encrypt($jpeg) : null,
                    'ai_status' => $jpeg !== null && $this->aiEnabled() ? 'pending' : 'none']);
            } catch (\Throwable $e) {
                // Klasa błędu tylko : komunikat SQL mógłby zawierać obraz.
                error_log('[clock-photo] ' . (new \ReflectionClass($e))->getShortName());
                try { $this->repo->insert($row + ['missing' => 'storage']); } catch (\Throwable) { /* baza bez migracji 310 albo zdjęcie już zapisane */ }
            }
        }
    }

    /** « data:image/jpeg;base64,… » → bajty ; null = brak albo nie jest to JPEG w dozwolonym rozmiarze. */
    public static function decode(mixed $image): ?string
    {
        if (!is_string($image) || !str_starts_with($image, 'data:image/jpeg;base64,') || strlen($image) > self::MAX_BYTES * 4 / 3 + 64) return null;
        $jpeg = base64_decode(substr($image, 23), true);
        if ($jpeg === false || strlen($jpeg) > self::MAX_BYTES) return null;
        $size = @getimagesizefromstring($jpeg);
        return $size && $size[2] === IMAGETYPE_JPEG && min($size[0], $size[1]) >= 100 && max($size[0], $size[1]) <= self::MAX_EDGE ? $jpeg : null;
    }

    /** @return array<int, list<array>> odbicie => zdjęcia do ekranu « Dzień » ; baza przed migracją 310 : brak */
    public function forClocks(array $clockIds): array
    {
        try {
            return array_map(fn(array $rows) => array_map(fn($r) => $this->row($r), $rows), $this->repo->forClocks($clockIds));
        } catch (\PDOException) {
            return [];
        }
    }

    /** Szczegóły z obrazem (data URL), do okna w « Dzień ». */
    public function detail(int $id): array
    {
        $r = $this->repo->summary($id) ?? throw new CustomException('Nie znaleziono zdjęcia.', 'errors', 404);
        $jpeg = $r['has_image'] ? $this->jpeg($id) : null;
        return $this->row($r) + ['src' => $jpeg !== null ? 'data:image/jpeg;base64,' . base64_encode($jpeg) : null, 'unreadable' => $r['has_image'] && $jpeg === null];
    }

    /** JPEG odszyfrowany ; null = brak, usunięty albo zapisany z innym sekretem serwera. */
    public function jpeg(int $id): ?string
    {
        $enc = $this->repo->image($id);
        if ($enc === null || strlen($enc) < 30) return null;
        $plain = openssl_decrypt(substr($enc, 28), 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, substr($enc, 0, 12), substr($enc, 12, 16));
        return $plain === false ? null : $plain;
    }

    /** Decyzja kierownika ; '' = cofnięta (wraca wynik AI). */
    public function decide(int $id, string $decision, ?string $note, ?int $userId): array
    {
        $before = $this->repo->summary($id) ?? throw new CustomException('Nie znaleziono zdjęcia.', 'errors', 404);
        if (!in_array($decision, ['ok', 'not_ok', ''], true)) throw new CustomException('Nieznana decyzja.', 'errors', 422);
        $note = trim((string) $note);
        if (mb_strlen($note) > 255) throw new CustomException('Uwaga : najwyżej 255 znaków.', 'errors', 422);
        $set = $decision === '' ? ['decision' => null, 'decision_note' => null, 'decided_by' => null, 'decided_at' => null]
            : ['decision' => $decision, 'decision_note' => $note !== '' ? $note : null, 'decided_by' => $userId, 'decided_at' => date('Y-m-d H:i:s')];
        $this->repo->update($id, $set);
        $this->log->record($userId, 'decide', 'clock_photo', $id, ['decision' => $before['decision'], 'ai' => $before['ai_status']], ['decision' => $set['decision'], 'note' => $set['decision_note']], null);
        return $this->detail($id);
    }

    public function purge(?int $now = null): int
    {
        $now ??= time();
        return $this->repo->purge(date('Y-m-d H:i:s', strtotime('-' . $this->days() . ' days', $now)), date('Y-m-d H:i:s', $now));
    }

    /**
     * state : ok / not_ok (decyzja kierownika albo AI « tak »), no / unsure (AI, bez decyzji), missing, pending, error, unchecked.
     * open : czy kierownik ma jeszcze coś do sprawdzenia.
     */
    private function row(array $r): array
    {
        $ai = (string) $r['ai_status'];
        $state = $r['decision'] ?? ($r['missing'] !== null ? 'missing' : match ($ai) { 'yes' => 'ok', 'none' => 'unchecked', default => $ai });
        $items = json_decode((string) $r['ai_items'], true);
        return ['id' => (int) $r['id'], 'clock_id' => (int) $r['id_clock'], 'direction' => $r['direction'], 'question' => $r['question'], 'taken_at' => $r['taken_at'],
            'state' => $state, 'open' => !in_array($state, ['ok', 'not_ok'], true), 'has_image' => (bool) $r['has_image'], 'purged_at' => $r['purged_at'],
            'missing' => $r['missing'] !== null ? (self::MISSING[$r['missing']] ?? $r['missing']) : null,
            'ai' => ['status' => $ai, 'reason' => $r['ai_reason'], 'checked_at' => $r['ai_checked_at'],
                'items' => is_array($items) ? array_map(fn($k) => ['label' => self::ITEMS[$k], 'value' => (string) ($items[$k] ?? 'not_visible')], array_keys(self::ITEMS)) : []],
            'decision' => $r['decision'] !== null ? ['value' => $r['decision'], 'note' => $r['decision_note'], 'by' => $r['decided_name'], 'at' => $r['decided_at']] : null];
    }

    /** iv (12) + znacznik (16) + treść. */
    private function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) throw new \RuntimeException('encrypt');
        return $iv . $tag . $cipher;
    }

    private function key(): string
    {
        $secret = $this->config->jwtSecret();
        if (strlen($secret) < 16) throw new \RuntimeException('secret');
        return hash_hmac('sha256', 'n-clock-photo-v1', $secret, true);
    }
}

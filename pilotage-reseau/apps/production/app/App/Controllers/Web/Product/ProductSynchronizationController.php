<?php
declare(strict_types=1);

namespace App\Controllers\Web\Product;

use App\Core\Web\BaseController;
use App\Core\Web\SessionCsrf;
use App\Services\Integration\FranchiseApplicationService;
use App\Services\Organization\PageAccessService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Katalog sieci franczyzowej z listy produktów : stan, porównanie i wysyłka jednego produktu (prawo « franchise_catalog »),
 * oraz wysyłka po zapisie produktu (każdy, kto zapisuje produkty, gdy administrator włączył franchise.auto_push).
 */
class ProductSynchronizationController extends BaseController
{
    use SessionCsrf;

    public const RIGHT = '/ajax/products/catalog-states';

    public function __construct(private FranchiseApplicationService $service, private PageAccessService $access)
    {
    }

    /** GET ?connection_id= : stan produktów w tej sieci (bez zapytania do sieci). */
    public function states(): JsonResponse
    {
        if (!$this->access->canSee($this->userId(), self::RIGHT)) return $this->json(['message' => 'Brak dostępu do katalogu sieci.'], 403);
        $connection = $this->positive($_GET['connection_id'] ?? null);
        if (!$connection) return $this->json(['message' => 'Wybierz sieć.'], 400);
        try {
            return $this->json(['states' => (object) $this->service->productStates($connection)]);
        } catch (\Throwable $e) {
            error_log('[franchise-catalog] ' . $e->getMessage());
            return $this->json(['message' => 'Stan katalogu sieci jest niedostępny.'], 503);
        }
    }

    public function synchronize($id): JsonResponse
    {
        return $this->process($id, true);
    }

    public function compare($id): JsonResponse
    {
        return $this->process($id, false);
    }

    /** Po zapisie produktu : nic, gdy wysyłka po zapisie jest wyłączona. */
    public function publishSaved($id): JsonResponse
    {
        $input = $this->input();
        if ($denied = $this->denied($input, '/workshop/products', '/products')) return $denied;
        $product = $this->positive($id);
        if (!$product) return $this->json(['message' => 'Nieprawidłowy produkt.'], 400);
        $this->detach();
        $sent = $this->service->pushSaved($product, $this->userId());
        if (!$sent) return $this->json(['ok' => true, 'skipped' => true]);
        $failed = array_column(array_filter($sent, static fn(array $s) => !$s['ok']), 'name');
        return $this->json(['ok' => !$failed, 'message' => $failed
            ? 'Produkt zapisany w ERP, ale katalog sieci nie potwierdził zmiany : ' . implode(', ', $failed) . '. Porównaj produkt na liście produktów.'
            : 'Produkt zapisany w ERP i w katalogu sieci : ' . implode(', ', array_column($sent, 'name')) . '.']);
    }

    private function process($id, bool $push): JsonResponse
    {
        $input = $this->input();
        if ($denied = $this->denied($input, self::RIGHT)) return $denied;
        $connection = $this->positive($input['connection_id'] ?? null);
        $product = $this->positive($id);
        if (!$connection || !$product) return $this->json(['message' => 'Wybierz sieć i prawidłowy produkt.'], 400);
        $this->detach();
        try {
            $report = $push ? $this->service->sendVerified($connection, $product, ['source' => 'manual', 'user_id' => $this->userId()])
                : $this->service->checkProducts($connection, $product);
            $state = $this->service->productStates($connection, $product)[$product] ?? null;
            $status = $report['comparison']['status'] ?? null;
            $busy = !empty($report['busy']);
            $ok = !$busy && $status !== null && (!$push || $status === 'matched');
            $message = match (true) {
                $busy => 'Trwa już wysyłka lub kontrola tej sieci. Spróbuj za chwilę.',
                !$push && $ok => 'Pobrano aktualne dane z katalogu sieci.',
                $ok => 'Produkt w katalogu sieci jest zgodny z ERP.',
                $push && empty($report['synced']) => 'Nie udało się wysłać produktu : ' . ($state['error_text'] ?? 'spróbuj ponownie') . '.',
                $push && $status !== null => 'Produkt wysłany, ale w katalogu sieci nadal są różnice.',
                default => 'Nie udało się odczytać produktu z katalogu sieci. Spróbuj ponownie.',
            };
            return $this->json(compact('ok', 'busy', 'state', 'message') + ['comparison' => $report['comparison'] ?? null]);
        } catch (\Throwable $e) {
            $messages = ['CONNECTION_DISABLED' => 'Połączenie z tą siecią jest wyłączone.', 'CONNECTION_NOT_FOUND' => 'To połączenie już nie istnieje.',
                'CONNECTION_SECRET_MISSING' => 'Brak sekretu połączenia z tą siecią (Ustawienia › Aplikacja franczyzy).', 'PRODUCT_NOT_FOUND' => 'Produkt nie istnieje.'];
            if (!isset($messages[$e->getMessage()])) error_log('[franchise-catalog] ' . get_class($e) . ' connection=' . $connection . ' product=' . $product);
            return $this->json(['ok' => false, 'message' => $messages[$e->getMessage()] ?? 'Katalog sieci jest niedostępny. Zgłoś to administratorowi.'], 503);
        }
    }

    /** Odmowa (401 / 403) albo null. Wystarczy prawo do jednej z podanych stron. */
    private function denied(array $input, string ...$pages): ?JsonResponse
    {
        if (!$this->userId()) return $this->json(['message' => 'Zaloguj się ponownie.'], 401);
        if (!array_filter($pages, fn(string $p) => $this->access->canSee($this->userId(), $p))) return $this->json(['message' => 'Brak dostępu do katalogu sieci.'], 403);
        if (!$this->csrfValid($input['csrf'] ?? null)) return $this->json(['message' => 'Odśwież stronę i spróbuj ponownie.'], 403);
        return null;
    }

    /** Zapytanie do sieci trwa do kilkunastu sekund : sesja wolna dla innych stron, zapis stanu także po zamknięciu karty. */
    private function detach(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        ignore_user_abort(true);
    }

    private function input(): array
    {
        return $this->getJson(Request::createFromGlobals());
    }

    private function positive(mixed $value): int
    {
        return (int) filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }

    private function userId(): ?int
    {
        return user('id') ? (int) user('id') : null;
    }
}

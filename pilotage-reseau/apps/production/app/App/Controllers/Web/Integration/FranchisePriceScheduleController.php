<?php
declare(strict_types=1);

namespace App\Controllers\Web\Integration;

use App\Core\Cohabitation;
use App\Core\Web\BaseController;
use App\Core\Web\JsonErrors;
use App\Core\Web\SessionCsrf;
use App\Exceptions\CustomException;
use App\Repositories\Integration\FranchisePriceChannel;
use App\Services\Integration\FranchiseApplicationService;
use App\Services\Integration\FranchisePriceScheduleService;
use App\Services\Organization\PageAccessService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Cennik franczyzowy (Sprzedaż › Klienci) : ceny produktów w sklepach sieci, plan od daty, odczyt i porównanie. Zmienia ceny
 * poza ERP : osobne prawo « franchise_prices », którego nikt poza administratorem nie ma, dopóki go nie przyzna.
 */
class FranchisePriceScheduleController extends BaseController
{
    use JsonErrors;
    use SessionCsrf;

    private const PAGE = '/price-lists/franchise';

    public function __construct(private FranchisePriceScheduleService $prices, private FranchiseApplicationService $connections,
                                private FranchisePriceChannel $channel, private PageAccessService $access)
    {
    }

    /** Parametry : connection_id, product_id (rozwinięty), price i date (propozycja z Asystenta cen, do zatwierdzenia), status. */
    public function index(): void
    {
        header('Cache-Control: no-store');
        $text = static fn(string $key): string => is_string($_GET[$key] ?? null) ? $_GET[$key] : '';
        $connections = $this->connections->activeConnections();
        $ids = array_column($connections, 'id');
        $connection = in_array((int) $text('connection_id'), $ids, true) ? (int) $text('connection_id') : ($ids[0] ?? 0);
        $data = ['connections' => $connections, 'connection' => $connection, 'csrf' => $this->csrfToken(), 'unavailable' => false, 'products' => [],
            'statuses' => FranchisePriceScheduleService::STATUSES, 'today' => date('Y-m-d'), 'open' => (int) $text('product_id'), 'status' => $text('status'),
            'cohabitation' => Cohabitation::on(), 'settings' => $this->access->canSee($this->userId(), '/settings/franchise-applications'), 'without_network' => [],
            'proposal' => ['price' => preg_match('/^\d{1,8}([.,]\d{1,2})?$/D', $text('price')) ? $text('price') : null,
                'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/D', $text('date')) && $text('date') >= date('Y-m-d') ? $text('date') : null]];
        if ($connection) {
            try {
                $data = array_replace($data, $this->prices->overview($connection), ['without_network' => $this->channel->withoutNetwork()]);
            } catch (\Throwable $e) {
                error_log('[franchise-prices] ' . $e->getMessage());
                $data['unavailable'] = true;
            }
        }
        $this->view('product/price/franchise_prices', $data);
    }

    /** Odczyt cen ze sklepów ; niczego nie zmienia. */
    public function check($id): JsonResponse
    {
        return $this->guarded(function () use ($id): array {
            $r = $this->read((int) $id);
            if (!empty($r['busy'])) throw new CustomException('Trwa inna operacja na cenach tej sieci. Spróbuj za chwilę.', 'errors', 409);
            if (!empty($r['failed'])) throw new CustomException('Nie udało się odczytać cen sklepów. Spróbuj ponownie albo sprawdź połączenie.', 'errors', 422);
            return ['message' => 'Pobrano ceny sklepów.' . ($r['different'] ? ' Produkty do sprawdzenia : ' . $r['different'] . '.' : ' Nie ma różnic do poprawienia.')];
        });
    }

    /** Jeden wpis, zatwierdzony przez osobę ; potem od razu odczyt, żeby pokazać, co naprawdę jest w sklepach. */
    public function publish($id): JsonResponse
    {
        return $this->guarded(function (array $input) use ($id): array {
            $r = $this->prices->publish((int) $id, $input, (int) $this->userId());
            if (!empty($r['busy'])) throw new CustomException('Trwa inna operacja na cenach tej sieci. Nic nie zmieniono, spróbuj za chwilę.', 'errors', 409);
            // Wpis jest zapisany w ERP : strona musi go pokazać (saved), nawet gdy sieć go nie potwierdziła.
            if (!empty($r['failed'])) return ['ok' => false, 'saved' => true, 'message' => 'Zapisano w ERP, ale nie w sklepach. ' . FranchisePriceScheduleService::errorText($r['error'] ?? null)];
            if (!empty($r['unchanged'])) return ['saved' => true, 'message' => 'Bez zmian : sieć ma już ten wpis.'];
            $read = $this->read((int) $id);
            return ['saved' => true, 'message' => 'Sieć potwierdziła zapis dla wszystkich sklepów.' . (empty($read['checked']) ? ' Nie udało się jeszcze odczytać cen, użyj « Pobierz ceny ze sklepów ».' : '')];
        });
    }

    private function read(int $connection): array
    {
        return $this->prices->checkPrices($connection, ['source' => 'manual', 'user_id' => $this->userId()]);
    }

    /** Prawo, żeton, potem sesja zamknięta ; zapytanie do sieci może trwać minutę i kończy się także po zamknięciu karty. */
    private function guarded(callable $action): JsonResponse
    {
        try {
            if (!$this->access->canSee($this->userId(), self::PAGE)) throw new CustomException('Brak dostępu do Cennika franczyzowego.', 'errors', 403);
            $input = $this->getJson(Request::createFromGlobals());
            if (!$this->csrfValid($input['csrf'] ?? null)) throw new CustomException('Odśwież stronę i spróbuj ponownie.', 'errors', 403);
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            ignore_user_abort(true);
            return $this->json($action($input));
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    private function userId(): ?int
    {
        return user('id') ? (int) user('id') : null;
    }
}

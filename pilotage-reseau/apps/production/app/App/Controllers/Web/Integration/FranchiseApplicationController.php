<?php
declare(strict_types=1);

namespace App\Controllers\Web\Integration;

use App\Core\AutoSend;
use App\Core\Web\BaseController;
use App\Core\Web\JsonErrors;
use App\Core\Web\SessionCsrf;
use App\Exceptions\CustomException;
use App\Repositories\Settings\LanguageRepository;
use App\Services\Integration\FranchiseApplicationService;
use App\Services\Integration\FranchiseCatalogCheckService;
use App\Services\Organization\PageAccessService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/** Ustawienia › Aplikacja franczyzy : połączenia z sieciami (adres, identyfikator, sekret), test i kontrola katalogu. Administrator. */
class FranchiseApplicationController extends BaseController
{
    use JsonErrors;
    use SessionCsrf;

    private const PAGE = '/settings/franchise-applications';

    public function __construct(private FranchiseApplicationService $franchise, private FranchiseCatalogCheckService $checks,
                                private LanguageRepository $languages, private PageAccessService $access)
    {
    }

    public function index(): void
    {
        header('Cache-Control: no-store');
        $data = ['connections' => [], 'networks' => [], 'sync_errors' => [], 'unavailable' => false, 'csrf' => $this->csrfToken(),
            'languages' => $this->languages->findActive() ?: [['code' => 'pl', 'name' => 'Polski']],
            'auto_push' => false, 'auto_send' => AutoSend::enabled()];
        try {
            $data['connections'] = array_map(fn(array $c) => $c + ['counts' => $this->franchise->counts((int) $c['id']), 'secret_code' => FranchiseApplicationService::secretCode((int) $c['id'])],
                $this->franchise->overview());
            $data['networks'] = $this->franchise->networks();
            $data['sync_errors'] = $this->franchise->errors();
            $data['auto_push'] = $this->franchise->autoPush();
        } catch (\Throwable $e) {
            error_log('[franchise-app] ' . $e->getMessage());
            $data['unavailable'] = true;
        }
        $this->view('settings/franchise_applications', $data);
    }

    public function save(): JsonResponse
    {
        return $this->guarded(function (array $input): array {
            $this->franchise->save($input, $this->userId());
            return ['message' => 'Zapisano połączenie.'];
        });
    }

    /** Przełącznik « wysyłaj produkt po zapisie » (parametr franchise.auto_push, domyślnie wyłączony). */
    public function autoPush(): JsonResponse
    {
        return $this->guarded(function (array $input): array {
            $on = ($input['enabled'] ?? null) === true;
            $this->franchise->setAutoPush($on, $this->userId());
            return ['message' => $on ? 'Produkty będą wysyłane do aktywnych sieci po każdym zapisie.' : 'Wysyłka po zapisie wyłączona. Produkty wysyłasz z listy produktów.'];
        });
    }

    public function check($id): JsonResponse
    {
        return $this->guarded(fn() => $this->franchise->check((int) $id)
            ? ['message' => 'Połączenie działa : aplikacja franczyzy rozpoznała nasze konto dostawcy.']
            : throw new CustomException('Aplikacja odpowiedziała, ale nie zna tego konta dostawcy. Sprawdź identyfikator integracji.', 'errors', 422));
    }

    public function verify($id): JsonResponse
    {
        return $this->guarded(function () use ($id): array {
            $r = $this->checks->verify((int) $id, ['source' => 'manual', 'user_id' => $this->userId()]);
            if (!empty($r['busy']) && empty($r['checked'])) throw new CustomException('Kontrola albo wysyłka do tej sieci już trwa. Spróbuj za chwilę.', 'errors', 409);
            $text = sprintf('Sprawdzono %d produktów. Inne dane : %d, brak w katalogu : %d, nie udało się sprawdzić : %d.', $r['checked'], $r['different'], $r['missing'], $r['failed']);
            if (!$r['checked'] && $r['failed']) throw new CustomException('Nie udało się odczytać katalogu sieci. Użyj « Sprawdź połączenie » i spróbuj ponownie.', 'errors', 422);
            return ['message' => $text];
        });
    }

    /** Prawo, żeton, potem sesja zamknięta : zapytanie do sieci trwa kilka sekund i nie może zatrzymać innych stron. */
    private function guarded(callable $action): JsonResponse
    {
        try {
            if (!$this->access->canSee($this->userId(), self::PAGE)) throw new CustomException('Połączenia z aplikacją franczyzy ustawia administrator.', 'errors', 403);
            $input = $this->getJson(Request::createFromGlobals());
            if (!$this->csrfValid($input['csrf'] ?? null)) throw new CustomException('Odśwież stronę i spróbuj ponownie.', 'errors', 403);
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            return $this->json($action($input));
        } catch (\RuntimeException $e) {
            $messages = ['CONNECTION_NOT_FOUND' => 'To połączenie już nie istnieje.', 'CONNECTION_DISABLED' => 'Najpierw włącz połączenie.',
                'CONNECTION_SECRET_MISSING' => 'Brak sekretu tego połączenia albo ma zły format.',
                'CONNECTION_OR_API_FAILED' => 'Brak poprawnej odpowiedzi. Sprawdź adres API, identyfikator i sekret.'];
            return isset($messages[$e->getMessage()]) ? $this->json(['message' => $messages[$e->getMessage()]], 422) : $this->jsonError($e);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    private function userId(): ?int
    {
        return user('id') ? (int) user('id') : null;
    }
}

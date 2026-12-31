<?php
namespace App\Controllers\Web\Mail;

use App\Core\Web\BaseController;
use App\Exceptions\CustomException;
use App\Services\Mail\UserMailService;
use App\Services\Translation\DeepLTranslator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Poczta użytkownika : skrzynka (odebrane, wysłane, wysłane z ERP), odczyt, odpowiedź, nowa wiadomość ; ustawienia skrzynki.
 * Tłumacz DeepL : wiadomość przychodząca, tekst odpowiedzi (język klienta), stopki i treść w Komunikacji.
 */
class MailController extends BaseController
{
    public function __construct(private UserMailService $mail, private DeepLTranslator $translator,
        private \App\Services\Finances\PaymentProof\PaymentProofService $proofs, private \App\Services\Organization\PageAccessService $access,
        private \App\Services\Mail\PositionMailboxService $positionBoxes, private \App\Repositories\Mail\UserMailRepository $boxes) {}

    public function index()
    {
        return $this->view('mail/index', ['mail_page' => 'inbox']);
    }

    public function settings()
    {
        return $this->view('mail/index', ['mail_page' => 'settings']);
    }

    public function state()
    {
        // [345] Skrzynki stanowisk (accounting@, logistyka@, produkcja@) aktualne przy otwarciu Poczty.
        try { $this->positionBoxes->provision(); } catch (\Throwable) {}
        return $this->run(function () {
            $user = $this->mailUser();
            // [347] Konta firmowe już skonfigurowane (accounting@, logistyka@, produkcja@) do wyboru w Ustawieniach skrzynki.
            return $this->mail->state($user) + ['company_accounts' => $this->positionBoxes->choices($user, $this->access->isAdmin($this->userId()))];
        });
    }

    /** [347] Wybór skonfigurowanego konta firmowego jako skrzynki (bez wpisywania serwera i hasła). */
    public function chooseAccount()
    {
        return $this->run(function () {
            $in = $this->getJson(Request::createFromGlobals());
            $user = $this->mailUser();
            $admin = $this->access->isAdmin($this->userId());
            if (!$admin) $this->mail->assertSelfManaged($user);
            $this->positionBoxes->choose($user, (int) ($in['account_id'] ?? 0), $admin);
            $test = $this->mail->test($user);
            return ['message' => 'Skrzynka firmowa podłączona.', 'test' => $test];
        });
    }

    public function saveSettings()
    {
        return $this->run(fn() => $this->mail->saveMailbox($this->mailUser(), $this->getJson(Request::createFromGlobals())));
    }

    public function deleteSettings()
    {
        return $this->run(function () {
            $this->mail->deleteMailbox($this->mailUser());
            return ['message' => 'Skrzynka odłączona, wiadomości usunięte z ERP (w skrzynce zostają).'];
        });
    }

    public function test()
    {
        return $this->run(fn() => $this->mail->test($this->mailUser()));
    }

    public function sync()
    {
        return $this->run(fn() => $this->mail->sync($this->mailUser()));
    }

    public function messages()
    {
        return $this->run(fn() => $this->mail->list($this->mailUser(), (string) ($_GET['folder'] ?? 'INBOX'), mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100), (int) ($_GET['page'] ?? 1)));
    }

    public function message($id)
    {
        return $this->run(function () use ($id) {
            $m = $this->mail->open($this->mailUser(), (int) $id);
            // Wpłata z e-maila [233] : « Zweryfikuj wpłatę », gdy wiadomość od klienta z proformą niezapłaconą (prawo « Płatności dnia »).
            $m['payment'] = null;
            if ($this->access->canSee($this->userId(), '/finances/payments-day')) {
                try { $m['payment'] = $this->proofs->mailHint($this->mailUser(), (int) $id); } catch (\Throwable $e) { error_log('[mail] payment hint : ' . $e->getMessage()); }
            }
            return $m;
        });
    }

    public function send()
    {
        return $this->run(fn() => $this->mail->send($this->mailUser(), $this->getJson(Request::createFromGlobals())));
    }

    public function translateMessage($id)
    {
        return $this->run(fn() => $this->mail->translate($this->mailUser(), (int) $id, (string) ($this->getJson(Request::createFromGlobals())['target'] ?? 'pl')));
    }

    public function contactLang()
    {
        return $this->run(fn() => $this->mail->contactLang($this->mailUser(), mb_substr((string) ($_GET['email'] ?? ''), 0, 1000)));
    }

    /** Tłumacz ustawiony ? « Przygotuj e-mail » pokazuje wtedy przycisk « Przetłumacz ». */
    public function translateStatus()
    {
        return $this->run(fn() => ['configured' => $this->translator->configured()]);
    }

    /** Dowolny tekst (odpowiedź, stopka, treść wiadomości w Komunikacji) na wybrany język. */
    public function translateText()
    {
        return $this->run(function () {
            $in = $this->getJson(Request::createFromGlobals());
            $target = strtolower((string) ($in['target'] ?? ''));
            $source = isset($in['source']) ? strtolower((string) $in['source']) : null;
            $r = $this->translator->translate([(string) ($in['text'] ?? '')], $target, (string) ($in['context'] ?? 'mail_out'), $this->userId(), $source)[0];
            return $r + ['source_label' => $r['source'] ? DeepLTranslator::label($r['source']) : null, 'target' => $target,
                'target_label' => DeepLTranslator::label($target, false)];
        });
    }

    // --- [270] Skrzynki użytkowników (administrator) : ustawienia za użytkownika, « tylko administrator », wstrzymanie

    public function admin()
    {
        if (!$this->access->isAdmin((int) user('id'))) return $this->view('mail/index', ['mail_page' => 'denied']);
        return $this->view('mail/index', ['mail_page' => 'admin']);
    }

    public function adminUsers()
    {
        return $this->run(function () {
            $this->adminId();
            return ['users' => $this->mail->adminUsers()];
        });
    }

    public function adminState($id)
    {
        return $this->run(function () use ($id) {
            $this->adminId();
            return $this->mail->state($this->mail->adminTarget((int) $id));
        });
    }

    public function adminSave($id)
    {
        return $this->run(function () use ($id) {
            $this->adminId();
            $target = $this->mail->adminTarget((int) $id);
            return $this->mail->saveMailbox($target, $this->getJson(Request::createFromGlobals()), true);
        });
    }

    public function adminDelete($id)
    {
        return $this->run(function () use ($id) {
            $this->adminId();
            $this->mail->deleteMailbox($this->mail->adminTarget((int) $id), true);
            return ['message' => 'Skrzynka odłączona, wiadomości usunięte z ERP (w skrzynce zostają).'];
        });
    }

    public function adminTest($id)
    {
        return $this->run(function () use ($id) {
            $this->adminId();
            return $this->mail->test($this->mail->adminTarget((int) $id), true);
        });
    }

    public function adminPolicy($id)
    {
        return $this->run(fn() => $this->mail->saveAdminPolicy((int) $id, $this->getJson(Request::createFromGlobals()), $this->adminId()));
    }

    private function adminId(): int
    {
        $id = $this->userId();
        if (!$this->access->isAdmin($id)) throw new CustomException('Skrzynki użytkowników ustawia administrator.', 'errors', 403);
        return $id;
    }

    public function attachment($id, $index)
    {
        try {
            $file = $this->mail->attachment($this->mailUser(), (int) $id, (int) $index);
        } catch (CustomException $e) {
            http_response_code($e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 404);
            return htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        }
        // Załącznik zawsze do pobrania (nigdy wyświetlany w ERP : HTML z wiadomości nie może działać na stronie).
        $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $file['filename']) ?: 'zalacznik';
        header('Content-Type: ' . (preg_match('#^[\w.+-]+/[\w.+-]+$#', $file['mime']) ? $file['mime'] : 'application/octet-stream'));
        header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($file['filename']));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        return $file['content'];
    }

    private function run(callable $action): JsonResponse
    {
        try {
            return $this->json($action());
        } catch (CustomException $e) {
            $code = (int) $e->getCode();
            return $this->json(['message' => $e->getMessage(), 'fields' => $e->getErrors()['fields'] ?? null], ($code >= 400 && $code < 600) ? $code : 422);
        } catch (\Throwable $e) {
            error_log('[mail] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            return $this->json(['message' => 'Błąd serwera — operacja nie została wykonana.'], 500);
        }
    }

    /**
     * [345] Czyja skrzynka : administrator w sesji stanowiska (np. Finanse) widzi skrzynkę osoby na tym stanowisku
     * (accounting@) ; poza sesją i dla pozostałych — własną.
     */
    private function mailUser(): int
    {
        $id = $this->userId();
        $position = $this->access->viewPosition($id);
        if ($position !== null) {
            $owner = $this->boxes->mailboxOwnerForPosition($position);
            if ($owner !== null) return $owner;
        }
        return $id;
    }

    private function userId(): int
    {
        $id = (int) user('id');
        if ($id <= 0) throw new CustomException('Zaloguj się ponownie.', 'errors', 401);
        return $id;
    }
}

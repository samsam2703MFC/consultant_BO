<?php

namespace App\Core\Web;

use App\Core\Helpers\GlobalRegistry;
use App\Core\Twig\AppExtension;
use App\Exceptions\DataNotFoundException;
use App\Exceptions\ProtectedResourceException;
use Exception;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;
use Twig\Extension\DebugExtension;
use Twig\Loader\FilesystemLoader;

class BaseController
{
    public $errors = []; // krytyczne błędy, blokują działanie
    public $information = []; // informacje niezwiązane bezpośrednio z akcją
    public $warnings = []; // błędy operacji, nie blokują GUI
    public $successes = []; // sukcesy operacji
    public $ignored_messages = [];
    /** Powód ostatniej nieudanej akcji (handleAction) ; bez znaczników HTML — część widoków go nie zabezpiecza. */
    private ?string $actionError = null;

    public function view($name, $data = [])
    {
        $reflector = new \ReflectionClass($this);
        $namespace = $reflector->getNamespaceName();

        $baseViewPath = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR;
        if (strpos($namespace, 'App\\Controllers') !== false) {
            $baseViewPath .= "App/Views/";
        }

        $filename = $baseViewPath . $name . ".view.php";


        $moduleName = "login";
        $splittedPathElems = explode("/", $name);
        //nazwą modułu jest katalog w którym znajdują się pliki otwierane przez Controller/view
        if(isset($splittedPathElems[0])){
            $moduleName = $splittedPathElems[0];
        }

        $langCode = GlobalRegistry::get('lang_code') ?? "pl";

        $globalTranslations = loadTranslations('page', $langCode, 'page_components');
        $moduleTranslations = loadTranslations('page', $langCode, $moduleName);

        $data['translations'] = array_merge($globalTranslations, $moduleTranslations);

        // Formularz po nieudanej akcji (handleAction) : powód jest zawsze na stronie, także gdy kontroler go nie dopisał.
        $data['errors'] = $this->errors ?: ($this->actionError === null ? [] : [$this->actionError]);
        $data['information'] = $this->information;
        $data['warnings'] = $this->warnings;
        $data['successes'] = $this->successes;

        $data['root'] = ROOT;
        $data['currency_symbol'] = CURRENCY_SYMBOL;


        $user = GlobalRegistry::get('user');

        $data['user'] = [
            'displayName' => $user ? $user->getDisplayName() : null,
            'role' => $user ? $user->getRole() : null,
        ];



        // Jeśli istnieje plik .twig, renderuj przez Twig
        $twigTemplate = $name . ".twig";
        if (file_exists($baseViewPath . $twigTemplate)) {
            $loader = new FilesystemLoader($baseViewPath);
            $twig = new Environment($loader, [
                // Szablony skompilowane raz i trzymane w katalogu cache (auto_reload : po zmianie pliku
                // kompilowane ponownie). Bez cache każda strona kompilowała układ, menu i szablon od nowa
                // — na serwerze 1,5–2,5 s na stronę.
                'cache' => self::twigCacheDir(),
                'auto_reload' => true,
                'autoescape' => 'html',
                'debug' => true, // Włącz debugowanie, jeśli potrzebujesz
            ]);
            $twig->addExtension(new DebugExtension());
            $twig->addExtension(new AppExtension($_POST));
            $t = microtime(true);
            $html = $twig->render($twigTemplate, $data);
            erp_timing('render', $t);
            if (!headers_sent()) header('Server-Timing: ' . erp_server_timing());
            echo $html;
            return;
        }

        // Fallback: klasyczny widok .view.php
        if (!empty($data)) {
            extract($data);
        }

        if (file_exists($filename)) {
            require $filename;
        } else {
            require $baseViewPath . "404.view.php";
        }
    }

    /** Katalog cache Twig : TWIG_CACHE_DIR z .env, inaczej katalog tymczasowy ; brak zapisu = bez cache. */
    private static function twigCacheDir(): string|false
    {
        $dir = ($_ENV['TWIG_CACHE_DIR'] ?? '') !== '' ? rtrim($_ENV['TWIG_CACHE_DIR'], '/')
            : sys_get_temp_dir() . '/erp-twig-' . substr(md5(dirname(__DIR__, 2)), 0, 8);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) return false;
        return is_writable($dir) ? $dir : false;
    }

    public function getInternalData()
    {
        header('Content-Type: application/json');
        echo json_encode([
            'lang' => GlobalRegistry::get('lang_code'),
            'tax_rates' => GlobalRegistry::get('tax_rates'),
            'currency' => GlobalRegistry::get('currency'),
            'currency_symbol' => GlobalRegistry::get('currency_symbol')
        ]);
    }


    protected function getJson(Request $request): array
    {
        return json_decode($request->getContent(), true) ?? [];
    }

    protected function json($data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status);
    }

    public function handleAjaxResponse(mixed $result, string $successMessage = 'Operacja zakończona sukcesem', string $errorMessage = 'Wystąpił błąd')
    {
        if ($result === true) {
            return $this->json(['message' => $successMessage], 200);
        }

        if ($result === false) {
            return $this->json(['message' => $errorMessage], 500);
        }

        if (is_array($result)) {
            // Wynik handleAction bez własnego komunikatu : tekst podany przez kontroler.
            if (isset($result['ok']) && !isset($result['message'])) $result['message'] = $result['ok'] ? $successMessage : $errorMessage;
            // Jeśli wynik zawiera kod, to go szanujemy
            if (isset($result['code'])) {
                return $this->json($result, $result['code']);
            }

            // Inaczej traktujemy jako poprawną odpowiedź
            return $this->json($result, 200);
        }

        // W przypadku np. null albo czegoś nieoczekiwanego
        return $this->json(['message' => $errorMessage], 400);
    }

    /**
     * Obsługuje akcję (np. metodę serwisu). Zwraca ZAWSZE niepustą tablicę — także przy błędzie : wynik sprawdza się przez
     * !empty($wynik['ok']) (akcja, która zwraca true/false) albo przez oczekiwany klucz (np. file_string), nigdy przez samo « if ($wynik) ».
     *  - sukces : tablica serwisu + code, albo ['ok' => true, 'code' => 200] ;
     *  - błąd : ['ok' => false, 'error' => kod albo tekst, 'message' => tekst dla użytkownika, 'code' => HTTP] ; strona
     *    formularza pokaże message sama (view()).
     * Błąd nieprzewidziany : pełny zapis tylko w logu, użytkownik dostaje numer błędu — nigdy ścieżek ani śladu wywołań.
     *
     * @param callable $action — funkcja anonimowa zawierająca wywołanie serwisu
     * @param mixed|null $default — nieużywane (dawne wywołania)
     */
    protected function handleAction(callable $action, mixed $default = null): array
    {
        $this->actionError = null;
        try {
            $out = $action();
            // normalizuj wynik
            if (is_array($out)) {
                // jeśli nie ma code, ustaw 200
                $out['code'] = $out['code'] ?? 200;
                return $out;
            }
            if (!$out) $this->actionError = 'Operacja nie powiodła się. Sprawdź dane i spróbuj ponownie.';
            return ['ok' => (bool)$out, 'code' => $out ? 200 : 500];
        } catch (\App\Exceptions\CustomException $e) {
            $code = (int) $e->getCode();
            // Sam kod (np. DELETE_FAILED) nic nie mówi użytkownikowi : pełne zdanie, kod w nawiasie.
            $text = preg_match('/^[A-Z][A-Z0-9_]+$/D', $e->getMessage()) ? 'Operacja nie powiodła się (' . $e->getMessage() . '). Sprawdź dane i spróbuj ponownie.' : $e->getMessage();
            $this->actionError = strip_tags($text);
            return ['ok' => false, 'error' => $e->getMessage(), 'message' => $text, 'code' => $code >= 400 && $code <= 599 ? $code : 400];
        } catch (\Throwable $e) {
            $reference = ErrorReference::log($e, static::class);
            $this->actionError = ErrorReference::message($reference);
            return ['ok' => false, 'error' => 'INTERNAL', 'message' => $this->actionError, 'reference' => $reference, 'code' => 500];
        }
    }

    /**
     * Dokument (PDF, CSV), którego nie udało się utworzyć : JSON dla wywołań w tle, strona ERP dla linku otwartego w przeglądarce.
     * $result : wynik handleAction bez file_string.
     */
    protected function fileError(array $result, string $message)
    {
        if (!empty($result['message'])) $message .= ' ' . strip_tags((string) $result['message']);
        $code = (int) ($result['code'] ?? 500);
        $code = $code >= 400 && $code <= 599 ? $code : 500;
        if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'text/html')) {
            http_response_code($code);
            $this->view('errors/failed', ['message' => $message]);
            return '';
        }
        return $this->json(['message' => $message], $code);
    }

    /**
     * Bezpieczne pobieranie danych z serwisu z obsługą wyjątków.
     * @param callable $callback - Funkcja zwracająca dane.
     * @param array &$errors - Tablica błędów do zapisu komunikatów.
     * @param mixed $default - Wartość domyślna w przypadku błędu (np. pusta tablica).
     * @return mixed - Zwraca wynik funkcji lub wartość domyślną.
     */
    protected function safeFetch(callable $callback, array &$errors, mixed $params = null, $default = []) {
        try {
            if ($params === null) {
                return call_user_func($callback);
            } elseif (is_array($params)) {
                return call_user_func_array($callback, $params);
            } else {
                return call_user_func($callback, $params);
            }
        } catch (DataNotFoundException $e) {
            $errors[] = $e->getMessage();
            return $default;
        } catch (ProtectedResourceException $e) {
            $errors[] = $e->getMessage();
            return $default;
        } catch (Exception $e) {
            $errors[] = "Nieoczekiwany błąd: " . $e->getMessage();
            error_log($e->getMessage());
            return $default;
        }
    }
}
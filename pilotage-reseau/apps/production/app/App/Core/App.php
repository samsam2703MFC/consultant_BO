<?php
namespace App\Core;

use FastRoute\Dispatcher;

class App
{
	private $controller = 'Home';
	private $method 	= 'index';

	/**
	 * Licznik stron (Ustawienia › Licznik stron) : jedno wyświetlenie strony na trasę z parametrami
	 * zastąpionymi nazwami (/products/{id}/edit), dzień, użytkownika i profil [314]. Błąd licznika nie zatrzymuje strony.
	 */
	private function countPageView($container, string $uri, array $vars): void
	{
		try {
			$route = self::routeName($uri, $vars);
			$userId = (int) (user('id') ?? 0);
			$profile = $userId ? $container->get(\App\Services\Organization\PageAccessService::class)->trackingProfile($userId) : 'none';
			$container->get(\App\Repositories\Settings\PageViewRepository::class)->hit($route, $uri, $userId, $profile);
		} catch (\Throwable $e) {
			error_log('[page-view] ' . $e->getMessage());
		}
	}

	/** Adres z parametrami zastąpionymi nazwami : /products/12/edit → /products/{id}/edit. */
	private static function routeName(string $uri, array $vars): string
	{
		$segments = explode('/', $uri);
		foreach ($segments as &$segment) {
			$name = array_search($segment, array_map('strval', $vars), true);
			if ($name !== false && $segment !== '') $segment = '{' . $name . '}';
		}
		return implode('/', $segments) ?: '/';
	}

	/** Wywołanie w tle bez prawa do strony, z której się je wykonuje : odmowa tylko przy access.ajax_check = block (na start sam zapis). */
	private function ajaxRefused($container, string $method, string $uri, string $address): bool
	{
		if (!str_starts_with($uri, '/ajax/') || empty($_SESSION['USER'])) return false;
		$message = $container->get(\App\Services\Organization\AjaxAccessService::class)->refuse((int) (user('id') ?? 0), $method, $uri, $address);
		if ($message === null) return false;
		http_response_code(403);
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(['message' => $message], JSON_UNESCAPED_UNICODE);
		return true;
	}

	/**
	 * Błąd, którego kontroler nie obsłużył : pełny zapis w logu pod numerem, użytkownik dostaje zdanie z tym numerem — nigdy pustej
	 * strony ani śladu wywołań. Wywołanie w tle : JSON ; strona : komunikat w układzie ERP.
	 */
	private function failed($container, \Throwable $e, string $request): void
	{
		// Odmowa z powodem (« Nie znaleziono protokołu. », 404…) : ten powód i jego kod, nie « błąd ERP » z numerem.
		$code = (int) $e->getCode();
		$known = ($e instanceof \App\Exceptions\CustomException || $e instanceof \App\Exceptions\DataNotFoundException)
			&& $code >= 400 && $code <= 499 && preg_match('/^(\w+|Error)$/D', trim($e->getMessage())) !== 1 && trim($e->getMessage()) !== '';
		if (!$known) $code = 500;
		$message = $known ? strip_tags($e->getMessage()) : \App\Core\Web\ErrorReference::message(\App\Core\Web\ErrorReference::log($e, $request));
		if (!headers_sent()) http_response_code($code);
		if (str_contains($request, ' /ajax/') && !str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'text/html')) {
			if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
			echo json_encode(['message' => $message], JSON_UNESCAPED_UNICODE);
			return;
		}
		// Strona już wysłana do przeglądarki : sam komunikat pod tym, co wyszło.
		if (headers_sent()) {
			echo '<div class="alert alert-danger m-3" role="alert">' . htmlspecialchars($message) . '</div>';
			return;
		}
		try {
			$container->get(\App\Core\Web\BaseController::class)->view($code === 404 ? 'errors/not_found' : 'errors/failed', ['message' => $message, 'back' => null]);
		} catch (\Throwable $view) {
			\App\Core\Web\ErrorReference::log($view, 'errors/failed');
			echo '<!DOCTYPE html><html lang="pl"><head><meta charset="UTF-8"><title>Nie udało się</title></head><body><h1>Nie udało się</h1><p>' . htmlspecialchars($message) . '</p></body></html>';
		}
	}

	/** Menu widziane przez tę osobę (rail, linki, stan dnia) : także na stronie « nie znaleziono ». */
	private function prepareMenu($container, int $userId): void
	{
		$access = $container->get(\App\Services\Organization\PageAccessService::class);
		\App\Core\Web\PageAccess::$rail = $access->railPrefixes($userId);
		// Menu (rail, linki) : w sesji administratora [239] — jak u wybranego stanowiska ; dostęp bez zmian.
		\App\Core\Web\PageAccess::$checker = fn(string $path) => $access->menuSees($userId, $path);
		\App\Core\Web\ViewSession::$menu = fn() => $access->sessionMenu($userId);
		\App\Core\Web\ErpDay::$state = fn() => $container->get(\App\Services\Organization\ErpEntryService::class)->state($userId);
		\App\Core\Web\RailUser::$mail = fn() => $container->get(\App\Services\Mail\UserMailService::class)->railState($userId);
		// [460] C-15 : zakładka « Statusy → etapy », dopóki produkty mają tylko dawny status.
		\App\Core\Web\PageTabs::$pending['/test-products/statuses'] = fn() => $container->get(\App\Services\Product\Test\StatusStageService::class)->pendingCount() > 0;
		// [253] Menu stanowiska (rail) : pozycje i strony otwierane ; null = całe menu.
		\App\Core\Web\Rail::$only = $access->railMenu($userId);
	}

	private static function dispatcher(): Dispatcher
	{
		return \FastRoute\simpleDispatcher(require __DIR__ . '/Routes/routes.php');
	}

	private function splitURL()
	{
		$URL = $_GET['url'] ?? 'login';
		$URL = explode("/", trim($URL,"/"));
		return $URL;	
	}

    public function loadController()
    {
        $tContainer = microtime(true);
        $container = require __DIR__ . '/bootstrap.php';
        erp_timing('container', $tContainer);
        \App\Core\Helpers\GlobalRegistry::set('container', $container);   // widoki : pasek etapów Dzień wysyłki (AppExtension)

        // Pobieranie URI z `$_GET['url']` lub domyślnie "/"
        $uri = isset($_GET['url']) ? '/' . trim($_GET['url'], '/') : '/';

        $method = $_SERVER['REQUEST_METHOD'];

        // Bez zalogowania dostępne są tylko logowanie (GET/POST /), wylogowanie i ekran tabletu
        // produkcji (/kiosk, /kiosk/scan telefonu : sama powłoka, dane wyłącznie przez API z tokenem tabletu
        // albo kodem QR z tabletu), tablet kierowcy (/driver), tablet biurowy (/office), tablet pakowania (/tablet/packing) i tablet
        // jakości (/tablet/quality, [415]) :
        // dane przez API z tokenem tabletu ;
        // link dostawcy z zapytania ofertowego (/offer/{token}) : formularz cen, token z e-maila ;
        // [300] logowanie kodem QR (/ajax/login-qr, /ajax/login-qr/status) : kod i oczekiwanie tej przeglądarki.
        if (empty($_SESSION['USER']) && !in_array($uri, ['/', '/logout', '/kiosk', '/kiosk/scan', '/driver', '/office', '/tablet/production', '/tablet/office', '/tablet/driver', '/tablet/packing', '/tablet/quality', '/ajax/login-qr', '/ajax/login-qr/status'], true)
            && !preg_match('#^/offer/[a-f0-9]{48}$#', $uri)
            // [354] Próbka z kodu QR (telefon, często bez sesji ERP) : karta próbki i « odłożona » ; dawne adresy QR → /q/KOD.
            && !preg_match('#^/(q|workshop/traceability/samples/s)/[A-Za-z0-9]{12}$#', $uri)) {
            if (str_starts_with($uri, '/ajax/')) {
                http_response_code(401);
                header('Content-Type: application/json');
                echo json_encode(['message' => 'Unauthorized']);
                return;
            }
            // [354] Strona otwierana bez sesji (np. kod QR procedury) : po zalogowaniu wraca się na nią, nie na /home.
            // Tylko istniejąca strona : przeglądarka sama pyta o /favicon.ico i po zalogowaniu lądowało się na « Tej strony nie ma ».
            if ($method === 'GET' && $uri !== '/' && !str_starts_with($uri, '/ajax/') && self::dispatcher()->dispatch('GET', $uri)[0] === Dispatcher::FOUND) {
                $_SESSION['AFTER_LOGIN'] = $uri . (($q = (string) ($_SERVER['QUERY_STRING'] ?? '')) !== '' ? '?' . preg_replace('/(^|&)url=[^&]*&?/', '$1', $q) : '');
            }
            header('Location: ' . ROOT . '/');
            return;
        }

        // Wywołania w tle, które sesję tylko czytają (dzwonek, liczniki, wyszukiwarka, token pracowni, aktywność) :
        // blokada pliku sesji zwalniana od razu — inaczej równoległe wywołania strony czekają jedno na drugie.
        if (in_array($uri, ['/ajax/app-notifications', '/ajax/rail-counters', '/ajax/search', '/ajax/workshop/token', '/ajax/activity/view', '/ajax/activity/beat'], true)
            && session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $routeInfo = self::dispatcher()->dispatch($method, $uri);

        switch ($routeInfo[0]) {
            case Dispatcher::FOUND:
                [$_, $handler, $vars] = $routeInfo;

                // Strona zastąpiona inną (audyt : jedna strona zamiast dwóch) : przekierowanie, zapytanie zachowane.
                if (isset($handler['redirect'])) {
                    $target = $handler['redirect'];
                    foreach ($vars as $k => $v) $target = str_replace('{' . $k . '}', rawurlencode((string) $v), $target);
                    $query = $_GET;
                    unset($query['url']);
                    header('Location: ' . ROOT . $target . ($query ? (str_contains($target, '?') ? '&' : '?') . http_build_query($query) : ''), true, 302);
                    return;
                }

                // Uprawnienia stanowisk : strona spoza uprawnień użytkownika → 403 (strona startowa Rentowność → Dzisiaj).
                // Błąd bazy (np. migracja 050 jeszcze nie wykonana) : zapis w logu, strona bez sprawdzenia — zamiast błędu na każdej stronie.
                $denied = false;
                $ceoReadOnly = false;
                if (!empty($_SESSION['USER'])) {
                    try {
                        $access = $container->get(\App\Services\Organization\PageAccessService::class);
                        $userId = (int) (user('id') ?? 0);
                        $this->prepareMenu($container, $userId);
                        $denied = !str_starts_with($uri, '/ajax/') && !$access->canSee($userId, $uri);
                        // [281] Konto CEO : widzi wszystko, zapisuje tylko decyzje (odblokuj, przypomnij), profil i powiadomienia.
                        $ceoReadOnly = $method !== 'GET' && $access->isCeo($userId) && !\App\Core\Web\PageAccess::ceoMayWrite($uri);
                    } catch (\Throwable $e) {
                        error_log('[page-access] ' . $e->getMessage());
                        \App\Core\Web\PageAccess::$checker = null;
                        \App\Core\Web\PageAccess::$rail = [];
                        \App\Core\Web\Rail::$only = null;
                    }
                    if ($ceoReadOnly ?? false) {
                        http_response_code(403);
                        header('Content-Type: application/json; charset=utf-8');
                        echo json_encode(['message' => 'Profil CEO : tylko podgląd i decyzje (odblokuj, przypomnij). Zmiany wprowadza administrator.'], JSON_UNESCAPED_UNICODE);
                        return;
                    }
                    if ($denied) {
                        if ($uri === '/dashboard' && $method === 'GET') {
                            header('Location: ' . ROOT . '/today', true, 302);
                            return;
                        }
                        http_response_code(403);
                        if ($method === 'GET') {
                            $container->get(\App\Controllers\Web\Organization\PageAccessController::class)->forbidden($uri);
                        } else {
                            echo 'Brak dostępu do tej strony.';
                        }
                        return;
                    }

                    if ($this->ajaxRefused($container, $method, $uri, self::routeName($uri, $vars))) return;

                    // [275] Wejście do ERP przez QR : stanowisko z opcją, konto powiązane z pracownikiem, wejście jeszcze nie
                    // odbite → tylko ekran kodu QR (i wylogowanie). Błąd (np. migracja 174 jeszcze nie wykonana) : bez blokady.
                    $free = $uri === '/erp-entry' || $uri === '/logout' || str_starts_with($uri, '/ajax/erp-entry/') || str_starts_with($uri, '/ajax/activity/')
                        // strona skanu telefonu i tablety : nigdy nie blokowane
                        || preg_match('#^/(kiosk|tablet|office|driver)(/|$)#', $uri) === 1;
                    if (!$free) {
                        try {
                            $locked = $container->get(\App\Services\Organization\ErpEntryService::class)->locked((int) (user('id') ?? 0));
                        } catch (\Throwable $e) {
                            error_log('[erp-entry] ' . $e->getMessage());
                            $locked = false;
                        }
                        if ($locked) {
                            if ($method === 'GET' && !str_starts_with($uri, '/ajax/')) {
                                $query = $_GET;
                                unset($query['url']);
                                $next = \App\Controllers\Web\Organization\ErpEntryController::safeNext($uri . ($query ? '?' . http_build_query($query) : ''));
                                header('Location: ' . ROOT . '/erp-entry' . ($next !== '' ? '?next=' . rawurlencode($next) : ''), true, 302);
                                return;
                            }
                            http_response_code(423);
                            header('Content-Type: application/json; charset=utf-8');
                            echo json_encode(['message' => 'Najpierw odbij wejście kodem QR (Czas pracy).', 'erp_entry' => ROOT . '/erp-entry'], JSON_UNESCAPED_UNICODE);
                            return;
                        }
                    }

                    // [280] Zadania obowiązkowe : zadanie po terminie blokady → tylko ekran « Najpierw to zadanie » i kreator
                    // zadania (strony ; wywołania AJAX stron kreatora działają). Błąd (np. migracja 175) : bez blokady.
                    if (!$free && $method === 'GET' && !str_starts_with($uri, '/ajax/') && !preg_match('#^/(tasks/|my-tasks/\d+/form)#', $uri)) {
                        try {
                            $blocking = $container->get(\App\Services\Organization\TaskLockService::class)->blocking((int) (user('id') ?? 0));
                        } catch (\Throwable $e) {
                            error_log('[task-lock] ' . $e->getMessage());
                            $blocking = [];
                        }
                        $open = false;
                        foreach ($blocking as $b) {
                            $path = (string) parse_url($b['link'], PHP_URL_PATH);
                            if ($path !== '' && ($uri === $path || str_starts_with($uri, rtrim($path, '/') . '/'))) $open = true;
                        }
                        if ($blocking && !$open) {
                            header('Location: ' . ROOT . '/tasks/required', true, 302);
                            return;
                        }
                    }
                }

                $controllerFQCN = $handler['controller'];
                $action         = $handler['method'];

                if ($method === 'GET' && !str_starts_with($uri, '/ajax/') && !empty($_SESSION['USER'])) {
                    $this->countPageView($container, $uri, $vars);
                }

                // Dawne widoki piszą od razu : strona czeka w buforze, żeby błąd w połowie nie zostawił jej uciętej z kodem 200.
                $level = ob_get_level();
                if (!str_starts_with($uri, '/ajax/')) ob_start();
                try {
                    $controller = $container->get($controllerFQCN);
                    $found = method_exists($controller, $action);
                    $result = $found ? call_user_func_array([$controller, $action], $vars) : null;
                    while (ob_get_level() > $level) ob_end_flush();
                } catch (\Throwable $e) {
                    while (ob_get_level() > $level) ob_end_clean();
                    $this->failed($container, $e, $method . ' ' . $uri);
                    return;
                }

                if ($found) {
                    if ($result instanceof \Symfony\Component\HttpFoundation\Response) {
                        $result->headers->set('Server-Timing', erp_server_timing());
                        $result->send();
                    } else {
                        echo $result;
                    }
                    return;
                }

                // brak metody – przechodzimy do starszego mechanizmu
                break;

            case Dispatcher::METHOD_NOT_ALLOWED:
                if ($this->ajaxRefused($container, $method, $uri, (string) \App\Core\Web\AjaxAccess::rule($method, $uri))) return;
                http_response_code(405);
                echo "405 Method Not Allowed";
                return;

            case Dispatcher::NOT_FOUND:
            default:
            // Jeśli to żądanie AJAX / API — zwróć 404 w JSON ($uri bez podkatalogu aplikacji)
            if (str_starts_with($uri, '/ajax/')) {
                if ($this->ajaxRefused($container, $method, $uri, (string) \App\Core\Web\AjaxAccess::rule($method, $uri))) return;
                http_response_code(404);
                header('Content-Type: application/json');
                echo json_encode(['message' => 'Endpoint not found']);
                return;
            }


            // Nieznany adres (użytkownik jest zalogowany) : strona « nie znaleziono » z menu, nie strona startowa bez słowa.
            http_response_code(404);
            if ($method !== 'GET' || (($_SERVER['HTTP_ACCEPT'] ?? '') !== '' && !preg_match('#text/html|\*/\*#', (string) $_SERVER['HTTP_ACCEPT'])) || preg_match('/\.[a-z0-9]{2,5}$/i', $uri)) {
                header('Content-Type: text/plain; charset=utf-8');
                echo 'Tej strony nie ma.';
                return;
            }
            try {
                $this->prepareMenu($container, (int) (user('id') ?? 0));
            } catch (\Throwable $e) {
                error_log('[page-access] ' . $e->getMessage());
            }
            $container->get(\App\Core\Web\BaseController::class)->view('errors/not_found', ['message' => 'Tej strony nie ma. Mogła zostać przeniesiona : poszukaj jej w menu albo w wyszukiwarce.', 'back' => null]);
            return;
        }

//        // Starszy mechanizm: fallback, np. Home/index
//        $URL = $this->splitURL();
//
//        $filename = "../App/Controllers/" . ucfirst($URL[0]) . ".php";
//
//        if (file_exists($filename)) {
//            require $filename;
//            $this->controller = ucfirst($URL[0]);
//            unset($URL[0]);
//        } else {
//            $filename = "../App/Controllers/_404.php";
//            require $filename;
//            $this->controller = "_404";
//        }
//
//        $controller = new $this->controller;
//
//        if (!empty($URL[1]) && method_exists($controller, $URL[1])) {
//            $this->method = $URL[1];
//            unset($URL[1]);
//        }
//
//        $result = call_user_func_array([$controller, $this->method], $URL);
//
//        if ($result instanceof \Symfony\Component\HttpFoundation\Response) {
//            $result->send();
//        } else {
//            echo $result;
//        }
    }
}



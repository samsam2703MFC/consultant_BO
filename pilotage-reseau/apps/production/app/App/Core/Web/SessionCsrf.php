<?php
declare(strict_types=1);

namespace App\Core\Web;

/**
 * Żeton sesji dla zapisów, które wychodzą poza ERP (aplikacja franczyzy) : ERP nie ma ogólnej ochrony CSRF, więc strona
 * dostaje żeton, a kontroler porównuje go z sesją.
 */
trait SessionCsrf
{
    protected function csrfToken(): string
    {
        return $_SESSION['franchise_csrf'] ??= bin2hex(random_bytes(32));
    }

    protected function csrfValid(mixed $token): bool
    {
        return is_string($token) && !empty($_SESSION['franchise_csrf']) && hash_equals($_SESSION['franchise_csrf'], $token);
    }
}

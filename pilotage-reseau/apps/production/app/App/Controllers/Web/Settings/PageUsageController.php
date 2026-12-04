<?php

namespace App\Controllers\Web\Settings;

use App\Core\Web\BaseController;
use App\Services\Organization\PageAccessService;
use App\Services\Settings\PageUsageService;

/**
 * Ustawienia › Licznik stron : które strony ERP są używane, przez kogo (osoba, profil [314]) i jak często.
 * [457] Audit UX (D-15) : jeden ekran — widok « Strony i profile » strony Aktywność w ERP. Kto widzi Aktywność
 * (administrator), przechodzi tam ; prawo « settings » bez prawa Aktywności (stanowisko) widzi ten sam widok tutaj —
 * uprawnienia bez zmian, licznik i jego dane bez zmian.
 */
class PageUsageController extends BaseController
{
    public function __construct(private PageUsageService $usage, private PageAccessService $access)
    {
    }

    public function index()
    {
        $userId = user('id') ? (int) user('id') : null;
        if ($this->access->canSee($userId, '/organization/activity')) {
            $q = array_intersect_key($_GET, ['days' => 1, 'profile' => 1]);
            header('Location: ' . ROOT . '/organization/activity?tab=strony' . ($q ? '&' . http_build_query($q) : ''), true, 302);
            return;
        }
        $this->view('settings/page_usage', $this->usage->report($_GET['days'] ?? null, $_GET['profile'] ?? null) + ['pu_base' => '/settings/page-usage?']);
    }
}

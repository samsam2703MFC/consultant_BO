<?php

namespace App\Controllers\Web\Settings;

use App\Core\Web\BaseController;
use App\Services\Ksef\KsefEventLogService;
use App\Services\Ksef\KsefIntegrationSettingsService;
use App\Services\Organization\PageAccessService;
use Symfony\Component\HttpFoundation\Request;

final class KsefSettingsController extends BaseController
{
    private const PATH = '/settings/ksef';
    private const DENIED = 'Brak dostępu do ustawień KSeF : poproś administratora o prawo « Ustawienia ».';

    public function __construct(private KsefIntegrationSettingsService $settings, private KsefEventLogService $events, private PageAccessService $access)
    {
    }

    public function index(): void
    {
        $this->view('settings/ksef', ['ksef' => $this->settings->getPublicSettings(), 'events' => $this->events->latest()]);
    }

    public function ajaxSave()
    {
        if (!$this->allowed()) return $this->json(['ok' => false, 'message' => self::DENIED], 403);
        try {
            return $this->json($this->settings->save($this->getJson(Request::createFromGlobals())));
        } catch (\Throwable $exception) {
            return $this->json(['ok' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function ajaxCheck()
    {
        if (!$this->allowed()) return $this->json(['ok' => false, 'message' => self::DENIED], 403);
        try {
            return $this->json($this->settings->checkConnection());
        } catch (\Throwable $exception) {
            return $this->json(['ok' => false, 'message' => $exception->getMessage(), 'settings' => $this->settings->getPublicSettings()], 422);
        }
    }

    /** App sprawdza prawa tylko dla stron : wywołania ajax wymagają tego samego prawa co ich strona. */
    private function allowed(): bool
    {
        $id = user('id');
        return $this->access->canSee($id ? (int) $id : null, self::PATH);
    }
}

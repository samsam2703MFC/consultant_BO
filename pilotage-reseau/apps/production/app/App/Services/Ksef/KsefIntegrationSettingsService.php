<?php

namespace App\Services\Ksef;

use App\Repositories\Company\ErpCompanyDataRepository;
use App\Repositories\Ksef\KsefIntegrationSettingsRepository;
use InvalidArgumentException;

final class KsefIntegrationSettingsService
{
    /** Ostrzeżenie o końcu ważności tokenu : tyle dni wcześniej. */
    public const TOKEN_WARNING_DAYS = 30;

    public function __construct(
        private KsefIntegrationSettingsRepository $repository,
        private KsefTokenCipher $cipher,
        private KsefApiClient $api,
        private KsefInvoiceSender $sender,
        private ErpCompanyDataRepository $company,
    ) {
    }

    public function getPublicSettings(?string $today = null): array
    {
        $row = $this->repository->get();
        $configured = !empty($row['token_encrypted']);
        $expires = $configured ? ($row['token_expires_at'] ?? null) : null;
        return [
            'environment' => $row['environment'] ?? 'test',
            'tokenConfigured' => $configured,
            'tokenExpiresAt' => $expires,
            'tokenWarning' => $expires !== null ? self::tokenWarning($expires, $today ?? date('Y-m-d')) : null,
            'tokenDateMissing' => $configured && $expires === null,
            'lastConnectionCheckAt' => $row['last_connection_check_at'] ?? null,
            'lastConnectionCheckMessage' => $row['last_connection_check_message'] ?? null,
        ];
    }

    /** Po polsku, na 30 dni przed końcem ważności tokenu i po nim ; null = nie ma o czym mówić. */
    public static function tokenWarning(string $expires, string $today): ?string
    {
        $days = (int) round((strtotime($expires) - strtotime($today)) / 86400);
        $day = date('d.m.Y', strtotime($expires));
        if ($days < 0) return 'Token KSeF stracił ważność ' . $day . ' : faktury nie wychodzą do KSeF i nie da się pobrać faktur zakupowych. Wygeneruj nowy token w Aplikacji Podatnika KSeF i zapisz go w ustawieniach KSeF.';
        if ($days > self::TOKEN_WARNING_DAYS) return null;
        return 'Token KSeF traci ważność ' . $day . ($days === 0 ? ' (dziś)' : ' (za ' . $days . ' ' . ($days === 1 ? 'dzień' : 'dni') . ')') . '. Wygeneruj nowy token w Aplikacji Podatnika KSeF i zapisz go w ustawieniach KSeF przed tą datą.';
    }

    public function save(array $data): array
    {
        $environment = (string) ($data['environment'] ?? 'test');
        if (!in_array($environment, ['test', 'production'], true)) {
            throw new InvalidArgumentException('Wybierz poprawne środowisko KSeF.');
        }

        $before = $this->repository->get();
        $update = ['environment' => $environment];
        $token = trim((string) ($data['token'] ?? ''));
        if ($token !== '') {
            $update['token_encrypted'] = $this->cipher->encrypt($token);
            $update['token_expires_at'] = null; // data starego tokenu nie dotyczy nowego
        }
        $expires = trim((string) ($data['tokenExpiresAt'] ?? ''));
        if ($expires !== '') {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $expires);
            if (!$d || $d->format('Y-m-d') !== $expires) throw new InvalidArgumentException('Wpisz poprawną datę ważności tokenu.');
            $update['token_expires_at'] = $expires;
        }
        $this->repository->save($update);

        $settings = $this->getPublicSettings();
        $message = 'Ustawienia KSeF zapisane.';
        if ($token === '' && $settings['tokenConfigured'] && ($before['environment'] ?? 'test') !== $environment) $message .= ' Zmieniono środowisko : każde ma własny token — kliknij « Sprawdź połączenie i token ».';
        elseif ($settings['tokenDateMissing']) $message .= ' Wpisz też datę ważności tokenu (Aplikacja Podatnika KSeF › Tokeny), aby ERP ostrzegł przed jej końcem.';
        return ['ok' => true, 'message' => $message, 'settings' => $settings];
    }

    /** Prawdziwy test : dostępność KSeF, a z zapisanym tokenem także logowanie (bez wysyłania i pobierania faktur). */
    public function checkConnection(): array
    {
        $settings = $this->getPublicSettings();
        try {
            $message = $this->api->checkAvailability($settings['environment']);
            if (!$settings['tokenConfigured']) {
                throw new \RuntimeException('KSeF odpowiada, ale nie ma zapisanego tokenu : wklej token i zapisz ustawienia.');
            }
            $this->sender->authenticate($this->companyNip());
            $message = 'Połączenie z KSeF (' . ($settings['environment'] === 'production' ? 'produkcja' : 'środowisko testowe') . ') działa i token jest ważny : logowanie udane.';
        } catch (\Throwable $e) {
            // Nieudany test też zostaje na ekranie, zamiast wyniku poprzedniego.
            $this->repository->save(['last_connection_check_at' => date('Y-m-d H:i:s'), 'last_connection_check_message' => mb_substr('Błąd : ' . $e->getMessage(), 0, 500)]);
            throw $e;
        }
        $this->repository->save([
            'last_connection_check_at' => date('Y-m-d H:i:s'),
            'last_connection_check_message' => $message,
        ]);

        return ['ok' => true, 'message' => $message, 'settings' => $this->getPublicSettings()];
    }

    private function companyNip(): string
    {
        $company = $this->company->first(['id' => 1]);
        $nip = preg_replace('/\D/', '', (string) ($company['wdt_company_nip'] ?? ''));
        if (!preg_match('/^\d{10}$/', $nip)) throw new \RuntimeException('Brak poprawnego NIP firmy w danych do faktur WDT : uzupełnij go przed testem.');
        return $nip;
    }
}

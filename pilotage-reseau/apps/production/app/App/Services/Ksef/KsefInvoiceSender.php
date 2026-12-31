<?php
namespace App\Services\Ksef;

use phpseclib3\Crypt\RSA;
use phpseclib3\File\X509;

final class KsefInvoiceSender
{
    /** Lectures de l'état du login (ms) : 0,25 s puis de plus en plus espacées, environ 20 s au total. */
    private const LOGIN_WAITS = [250, 250, 500, 500, 1000, 1000, 1500, 2000, 2000, 2500, 3000, 3000, 3000];

    public function __construct(private KsefApiClient $api, private KsefTokenCipher $cipher, private \App\Repositories\Ksef\KsefIntegrationSettingsRepository $settings) {}

    /**
     * Ouvre une session, envoie la facture, ferme la session.
     * $onSession(numéro de session) est appelé AVANT l'envoi de la facture : si la suite échoue, l'issue reste lisible dans KSeF.
     * Exceptions : KsefUncertainException = KSeF a peut-être la facture ; toute autre = la facture n'y est certainement pas.
     *
     * @param null|callable(string):void $onSession
     * @return array{sessionReference:string,invoiceReference:string,closeError:?string}
     */
    public function send(string $sellerNip, string $xml, ?callable $onSession = null): array
    {
        $env = $this->environment();
        $access = $this->authenticate($sellerNip);
        $sessionKey = $this->certificate($this->api->get($env, '/security/public-key-certificates'), 'SymmetricKeyEncryption');
        $key = random_bytes(32);
        $iv = random_bytes(16);
        $encrypted = openssl_encrypt($xml, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
        if ($encrypted === false) throw new \RuntimeException('Nie udało się zaszyfrować faktury dla KSeF.');
        $session = $this->api->post($env, '/sessions/online', [
            'formCode' => ['systemCode' => 'FA (3)', 'schemaVersion' => '1-0E', 'value' => 'FA'],
            'encryption' => ['encryptedSymmetricKey' => base64_encode($this->rsa($sessionKey['certificate'], $key)), 'initializationVector' => base64_encode($iv), 'publicKeyId' => $sessionKey['publicKeyId']],
        ], $access);
        $reference = (string) ($session['referenceNumber'] ?? '');
        if ($reference === '') throw new \RuntimeException('KSeF nie zwrócił numeru sesji. Spróbuj ponownie.');
        if ($onSession !== null) $onSession($reference);

        try {
            $invoice = $this->api->post($env, '/sessions/online/' . rawurlencode($reference) . '/invoices', [
                'invoiceHash' => base64_encode(hash('sha256', $xml, true)), 'invoiceSize' => strlen($xml),
                'encryptedInvoiceHash' => base64_encode(hash('sha256', $encrypted, true)), 'encryptedInvoiceSize' => strlen($encrypted),
                'encryptedInvoiceContent' => base64_encode($encrypted),
            ], $access);
        } catch (KsefApiException $e) {
            if (!self::outcomeUnknown($e)) throw $e;
            throw new KsefUncertainException($e->getMessage(), 0, $e);
        }
        if (empty($invoice['referenceNumber'])) throw new KsefUncertainException('KSeF nie potwierdził numeru przyjęcia faktury.');

        // Une session non fermée se ferme seule (12 h, CIRFMF ksef-docs, sesja-interaktywna.md) et le statut de la facture se
        // lit sans attendre : un échec ici ne dit rien de la facture.
        $closeError = null;
        try {
            $this->closeSession($access, $reference);
        } catch (\Throwable $e) {
            $closeError = $e->getMessage();
        }
        return ['sessionReference' => $reference, 'invoiceReference' => (string) $invoice['referenceNumber'], 'closeError' => $closeError];
    }

    /** Réseau coupé, délai dépassé, erreur 5xx ou réponse illisible après l'envoi : la facture est peut-être dans KSeF. */
    private static function outcomeUnknown(KsefApiException $e): bool
    {
        $status = $e->httpStatus();
        if ($status === null) return empty($e->details()['notSent']);
        return $status >= 500 || $status === 408 || $status < 300;
    }

    /** Token KSeF zapisany w ustawieniach (bez niego nic nie wysyłamy ani nie odpytujemy). */
    public function isConfigured(): bool
    {
        return !empty($this->settings->get()['token_encrypted']);
    }

    /**
     * Login par token KSeF. L'état se lit par GET /auth/rev2/{numer} : l'ancien GET /auth/{numer} est retiré le 15.06.2027
     * (CIRFMF ksef-docs, open-api.json et api-changelog.md) ; il ne sert plus que si le serveur ne connaît pas encore rev2.
     */
    public function authenticate(string $sellerNip): string
    {
        $config = $this->settings->get();
        $token = $this->cipher->decrypt($config['token_encrypted'] ?? null);
        if (!$token) throw new \RuntimeException('Najpierw zapisz token KSeF w ustawieniach (Ustawienia › KSeF).');
        $env = $config['environment'] ?? 'test';
        $tokenKey = $this->certificate($this->api->get($env, '/security/public-key-certificates'), 'KsefTokenEncryption');
        $challenge = $this->api->post($env, '/auth/challenge', []);
        $auth = $this->api->post($env, '/auth/ksef-token', ['challenge' => $challenge['challenge'], 'contextIdentifier' => ['type' => 'Nip', 'value' => preg_replace('/\D/', '', $sellerNip)],
            'encryptedToken' => base64_encode($this->rsa($tokenKey['certificate'], $token . '|' . $challenge['timestampMs'])), 'publicKeyId' => $tokenKey['publicKeyId']]);
        $authToken = (string) $auth['authenticationToken']['token'];
        $this->waitForLogin($env, (string) $auth['referenceNumber'], $authToken);
        return (string) $this->api->post($env, '/auth/token/redeem', [], $authToken)['accessToken']['token'];
    }

    /** 100 = w toku ; 200 = zalogowano ; inny kod = odmowa z powodem (koniec czekania od razu). */
    private function waitForLogin(string $env, string $reference, string $authToken): void
    {
        $path = '/auth/rev2/';
        foreach ([...self::LOGIN_WAITS, null] as $wait) {
            try {
                $status = $this->api->get($env, $path . rawurlencode($reference), $authToken)['status'] ?? [];
            } catch (KsefApiException $e) {
                if ($path !== '/auth/rev2/' || $e->httpStatus() !== 404) throw $e;
                $path = '/auth/';
                $status = $this->api->get($env, $path . rawurlencode($reference), $authToken)['status'] ?? [];
            }
            $code = (int) ($status['code'] ?? 0);
            if ($code === 200) return;
            if ($code !== 100 && $code !== 0) {
                $reason = trim(($status['description'] ?? '') . ' ' . implode(' ', array_filter((array) ($status['details'] ?? []), 'is_string')));
                throw new KsefApiException('Logowanie do KSeF odrzucone: ' . ($reason ?: 'kod ' . $code) . '. Sprawdź token w Ustawienia › KSeF.', 200, (string) $code, $path . '…');
            }
            if ($wait !== null) $this->api->pause($wait);
        }
        throw new \RuntimeException('KSeF nie potwierdził logowania w ciągu 20 sekund. Nic nie wysłano — spróbuj ponownie za kilka minut.');
    }

    public function environment(): string
    {
        return $this->settings->get()['environment'] ?? 'test';
    }

    /** @return array<string,mixed> */
    public function invoiceStatus(string $accessToken, string $sessionReference, string $invoiceReference): array
    {
        return $this->api->get($this->environment(), '/sessions/' . rawurlencode($sessionReference) . '/invoices/' . rawurlencode($invoiceReference), $accessToken);
    }

    public function invoiceUpo(string $accessToken, string $sessionReference, string $invoiceReference): string
    {
        return $this->api->getRaw($this->environment(), '/sessions/' . rawurlencode($sessionReference) . '/invoices/' . rawurlencode($invoiceReference) . '/upo', $accessToken);
    }

    /** UPO d'une facture reçue dans une autre session (réponse 440), par son numéro KSeF. */
    public function invoiceUpoByKsefNumber(string $accessToken, string $sessionReference, string $ksefNumber): string
    {
        return $this->api->getRaw($this->environment(), '/sessions/' . rawurlencode($sessionReference) . '/invoices/ksef/' . rawurlencode($ksefNumber) . '/upo', $accessToken);
    }

    public function closeSession(string $accessToken, string $sessionReference): void
    {
        $this->api->post($this->environment(), '/sessions/online/' . rawurlencode($sessionReference) . '/close', [], $accessToken);
    }

    /** Code d'état de la session interactive : 100 = ouverte ; autre = fermée, plus rien ne peut y entrer. */
    public function sessionCode(string $accessToken, string $sessionReference): int
    {
        return (int) ($this->api->get($this->environment(), '/sessions/' . rawurlencode($sessionReference), $accessToken)['status']['code'] ?? 0);
    }

    /** Facture d'une session reconnue par son empreinte ; null si KSeF ne l'y a pas. @return array<string,mixed>|null */
    public function findInSession(string $accessToken, string $sessionReference, string $xml): ?array
    {
        $hash = base64_encode(hash('sha256', $xml, true));
        // Une session de l'ERP contient une seule facture : la première page suffit.
        $page = $this->api->get($this->environment(), '/sessions/' . rawurlencode($sessionReference) . '/invoices?pageSize=10', $accessToken);
        foreach ($page['invoices'] ?? [] as $invoice) if (($invoice['invoiceHash'] ?? '') === $hash) return $invoice;
        return null;
    }

    /**
     * Métadonnées d'une facture que nous avons émise (Subject1 = sprzedawca), cherchée par son numéro KSeF autour de la date
     * contenue dans ce numéro (NIP-RRRRMMDD-…). null = KSeF ne la montre pas (ou pas encore). @return array<string,mixed>|null
     */
    public function issuedInvoice(string $accessToken, string $ksefNumber): ?array
    {
        $day = \DateTimeImmutable::createFromFormat('!Ymd', substr($ksefNumber, 11, 8), new \DateTimeZone('UTC'));
        if (!$day) return null;
        $query = ['subjectType' => 'Subject1', 'ksefNumber' => $ksefNumber,
            'dateRange' => ['dateType' => 'Invoicing', 'from' => $day->modify('-7 days')->format(DATE_ATOM), 'to' => $day->modify('+7 days')->format(DATE_ATOM)]];
        $page = $this->api->post($this->environment(), '/invoices/query/metadata?sortOrder=Asc&pageOffset=0&pageSize=10', $query, $accessToken);
        foreach ($page['invoices'] ?? [] as $invoice) if (strcasecmp((string) ($invoice['ksefNumber'] ?? ''), $ksefNumber) === 0) return $invoice;
        return null;
    }

    /**
     * Plusieurs clés peuvent servir au même usage : en prendre une valable maintenant, la plus récente (validFrom) — CIRFMF
     * ksef-docs, bezpieczenstwo/klucze-publiczne-do-szyfrowania.md. @param list<array<string,mixed>> $certs @return array<string,mixed>
     */
    private function certificate(array $certs, string $usage): array
    {
        $now = time();
        $best = null;
        foreach ($certs as $cert) {
            if (!is_array($cert) || !in_array($usage, $cert['usage'] ?? [], true)) continue;
            $from = isset($cert['validFrom']) ? strtotime((string) $cert['validFrom']) : false;
            $to = isset($cert['validTo']) ? strtotime((string) $cert['validTo']) : false;
            if (($from !== false && $from > $now) || ($to !== false && $to < $now)) continue;
            if ($best === null || (int) $from > $best[0]) $best = [(int) $from, $cert];
        }
        return $best[1] ?? throw new \RuntimeException('KSeF nie udostępnił ważnego klucza ' . $usage . '. Spróbuj ponownie za kilka minut.');
    }

    private function rsa(string $certificate, string $plain): string
    {
        $x509 = new X509();
        $x509->loadX509(base64_decode($certificate));
        return $x509->getPublicKey()->withPadding(RSA::ENCRYPTION_OAEP)->withHash('sha256')->withMGFHash('sha256')->encrypt($plain);
    }
}

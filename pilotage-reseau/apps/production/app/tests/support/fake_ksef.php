<?php
declare(strict_types=1);

use App\Services\Ksef\KsefApiClient;
use App\Services\Ksef\KsefApiException;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Crypt\RSA;

/**
 * Faux KSeF en mémoire pour les tests : aucun appel réseau. Déchiffre vraiment le token et la facture (clé RSA du test),
 * applique la règle d'unicité par numéro de facture (440, extensions.originalKsefNumber) et garde un état par environnement.
 * $fail['POST /sessions/online/'] = une exception (ou une fonction) levée au prochain appel dont le chemin commence ainsi ;
 * avec 'after:' devant, la requête est d'abord traitée puis la réponse se perd (coupure réseau).
 */
final class FakeKsef extends KsefApiClient
{
    /** @var array<string,array{sessions:array<string,array>,invoices:array<string,array>}> */
    public array $env = ['test' => ['sessions' => [], 'invoices' => []], 'production' => ['sessions' => [], 'invoices' => []]];
    /** @var list<string> */
    public array $calls = [];
    public array $fail = [];
    public int $paused = 0;
    public string $token = 'fake-token';
    /** Réponses « en cours » avant l'état final du login. */
    public int $loginDelay = 0;
    public int $loginCode = 200;
    /** Facture traitée au premier relevé (sinon elle reste « en cours »). */
    public bool $process = true;
    /** Facture refusée pour cette raison (code, texte). */
    public ?array $reject = null;
    public bool $upoReady = true;
    public bool $duplicateExtensions = true;
    /** @var list<array<string,mixed>> métadonnées des factures d'achat, ordre d'enregistrement */
    public array $purchases = [];
    /** @var list<array<string,mixed>> */
    public array $queries = [];
    public ?string $hwm = null;
    /** @var array<string,string> */
    public array $xml = [];
    public array $certificates;
    private RSA\PrivateKey $key;
    private int $seq = 0;

    public function __construct()
    {
        $res = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($res, $pem);
        $crt = openssl_csr_sign(openssl_csr_new(['commonName' => 'faux KSeF'], $res), null, $res, 30);
        openssl_x509_export($crt, $certificate);
        $this->key = PublicKeyLoader::loadPrivateKey($pem)->withPadding(RSA::ENCRYPTION_OAEP)->withHash('sha256')->withMGFHash('sha256');
        $der = preg_replace('/-----[^-]+-----|\s/', '', $certificate);
        $this->certificates = [['certificate' => $der, 'publicKeyId' => 'kid-1', 'validFrom' => gmdate(DATE_ATOM, time() - 86400), 'validTo' => gmdate(DATE_ATOM, time() + 86400), 'usage' => ['KsefTokenEncryption', 'SymmetricKeyEncryption']]];
    }

    public static function networkCut(): KsefApiException
    {
        return new KsefApiException('Nie można połączyć się z KSeF: Operation timed out', null, null, null, ['notSent' => false]);
    }

    public function error(int $status, string $detail = '', array $headers = []): KsefApiException
    {
        return $this->httpException($status, json_encode(['detail' => $detail]), null, $headers);
    }

    public function pause(int $milliseconds): void { $this->paused += $milliseconds; }
    public function checkAvailability(string $environment): string { $this->get($environment, '/security/public-key-certificates'); return 'KSeF odpowiada (' . $environment . ').'; }
    public function get(string $environment, string $path, ?string $token = null): array { return $this->call('GET', $environment, $path, null); }
    public function getRaw(string $environment, string $path, ?string $token = null): string { return $this->call('GET', $environment, $path, null)['raw']; }
    public function post(string $environment, string $path, array $payload, ?string $token = null): array { return $this->call('POST', $environment, $path, json_decode(json_encode($payload), true)); }

    /** Facture déjà présente dans KSeF (autre envoi, autre programme). @return string numéro KSeF */
    public function seed(string $environment, string $number, string $date, float $gross, string $currency = 'EUR', ?string $xml = null, ?string $buyer = null): string
    {
        $ksef = '1234567890-' . str_replace('-', '', $date) . '-' . strtoupper(str_pad(dechex(++$this->seq), 12, '0', STR_PAD_LEFT)) . '-AF';
        $this->env[$environment]['invoices']['seed-' . $this->seq] = ['number' => $number, 'ksef' => $ksef, 'hash' => base64_encode(hash('sha256', $xml ?? $ksef, true)), 'session' => 'S-OLD-' . $this->seq . '-000000000000',
            'date' => $date, 'gross' => $gross, 'currency' => $currency, 'buyer' => $buyer, 'status' => ['code' => 200]];
        return $ksef;
    }

    private function call(string $method, string $environment, string $path, ?array $body): array
    {
        $this->calls[] = $method . ' ' . $environment . ' ' . $path;
        foreach ($this->fail as $prefix => $e) {
            $after = str_starts_with($prefix, 'after:');
            $match = $after ? substr($prefix, 6) : $prefix;
            if (!preg_match($match, $method . ' ' . $path)) continue;
            unset($this->fail[$prefix]);
            if ($after) $this->answer($method, $environment, $path, $body);
            throw $e;
        }
        return $this->answer($method, $environment, $path, $body);
    }

    private function answer(string $method, string $environment, string $path, ?array $body): array
    {
        $e = &$this->env[$environment];
        $route = $method . ' ' . strtok($path, '?');
        if ($route === 'GET /security/public-key-certificates') return $this->certificates;
        if ($route === 'POST /auth/challenge') return ['challenge' => 'c', 'timestampMs' => 1];
        if ($route === 'POST /auth/ksef-token') {
            if ($body['publicKeyId'] === 'kid-1' && $this->key->decrypt(base64_decode($body['encryptedToken'])) !== $this->token . '|1') $this->loginCode = 450;
            return ['referenceNumber' => 'AUTH', 'authenticationToken' => ['token' => 'a']];
        }
        if (preg_match('#^GET /auth/(rev2/)?AUTH$#', $route)) {
            if ($this->loginDelay-- > 0) return ['status' => ['code' => 100]];
            return ['status' => ['code' => $this->loginCode, 'description' => $this->loginCode === 200 ? 'OK' : 'Nieprawidłowy token']];
        }
        if ($route === 'POST /auth/token/redeem') return ['accessToken' => ['token' => 'access']];
        if ($route === 'POST /sessions/online') {
            $ref = 'S-' . str_pad((string) ++$this->seq, 20, '0', STR_PAD_LEFT);
            $e['sessions'][$ref] = ['open' => true, 'key' => $this->key->decrypt(base64_decode($body['encryption']['encryptedSymmetricKey'])), 'iv' => base64_decode($body['encryption']['initializationVector'])];
            return ['referenceNumber' => $ref];
        }
        if (preg_match('#^POST /sessions/online/([^/]+)/invoices$#', $route, $m)) {
            $s = $e['sessions'][$m[1]];
            $xml = (string) openssl_decrypt(base64_decode($body['encryptedInvoiceContent']), 'AES-256-CBC', $s['key'], OPENSSL_RAW_DATA, $s['iv']);
            $doc = simplexml_load_string($xml);
            $ref = 'I-' . str_pad((string) ++$this->seq, 20, '0', STR_PAD_LEFT);
            $e['invoices'][$ref] = ['number' => (string) $doc->Fa->P_2, 'hash' => base64_encode(hash('sha256', $xml, true)), 'session' => $m[1], 'date' => (string) $doc->Fa->P_1, 'gross' => (float) $doc->Fa->P_15,
                'currency' => (string) $doc->Fa->KodWaluty, 'buyer' => (string) $doc->Podmiot2->DaneIdentyfikacyjne->NrVatUE, 'ksef' => null, 'status' => ['code' => 100], 'xml' => $xml];
            return ['referenceNumber' => $ref];
        }
        if (preg_match('#^POST /sessions/online/([^/]+)/close$#', $route, $m)) { $e['sessions'][$m[1]]['open'] = false; return []; }
        if (preg_match('#^GET /sessions/([^/]+)$#', $route, $m)) return ['status' => ['code' => isset($e['sessions'][$m[1]]) && $e['sessions'][$m[1]]['open'] ? 100 : 200]];
        if (preg_match('#^GET /sessions/([^/]+)/invoices$#', $route, $m)) {
            $list = [];
            foreach ($e['invoices'] as $ref => $i) if ($i['session'] === $m[1]) { $this->settle($environment, $ref); $list[] = $this->view($ref, $e['invoices'][$ref]); }
            return ['invoices' => $list];
        }
        if (preg_match('#^GET /sessions/([^/]+)/invoices/(ksef/)?([^/]+)/upo$#', $route)) {
            if (!$this->upoReady) throw $this->error(404, 'brak UPO');
            return ['raw' => '<UPO/>'];
        }
        if (preg_match('#^GET /sessions/([^/]+)/invoices/([^/]+)$#', $route, $m)) { $this->settle($environment, $m[2]); return $this->view($m[2], $e['invoices'][$m[2]]); }
        if ($route === 'POST /invoices/query/metadata') {
            parse_str((string) parse_url($path, PHP_URL_QUERY), $q);
            $this->queries[] = $q + ['body' => $body];
            if ($body['subjectType'] === 'Subject1') {
                $found = array_filter($e['invoices'], static fn($i) => $i['ksef'] === $body['ksefNumber']);
                return ['invoices' => array_values(array_map(static fn($i) => ['ksefNumber' => $i['ksef'], 'invoiceNumber' => $i['number'], 'invoiceHash' => $i['hash'], 'issueDate' => $i['date'], 'grossAmount' => $i['gross'],
                    'currency' => $i['currency'], 'buyer' => ['identifier' => ['value' => $i['buyer']]]], $found)), 'hasMore' => false];
            }
            $size = (int) $q['pageSize'];
            $range = $body['dateRange'];
            $field = $range['dateType'] === 'Issue' ? 'issueDate' : 'permanentStorageDate';
            $rows = array_values(array_filter($this->purchases, static fn($i) => strtotime($i[$field]) >= strtotime($range['from']) && (!isset($range['to']) || strtotime($i[$field]) <= strtotime($range['to']))));
            usort($rows, static fn($a, $b) => ($q['sortOrder'] === 'Asc' ? 1 : -1) * (strtotime($a[$field]) <=> strtotime($b[$field])));
            return ['invoices' => array_slice($rows, $size * (int) $q['pageOffset'], $size), 'hasMore' => count($rows) > $size * ((int) $q['pageOffset'] + 1), 'isTruncated' => false, 'permanentStorageHwmDate' => $this->hwm];
        }
        if (preg_match('#^GET /invoices/ksef/([^/]+)$#', $route, $m)) return ['raw' => $this->xml[$m[1]]];
        throw $this->error(404, $route);
    }

    /** Contrôle de KSeF : même numéro déjà accepté = 440. */
    private function settle(string $environment, string $ref): void
    {
        $i = &$this->env[$environment]['invoices'][$ref];
        if (!$this->process || $i['status']['code'] !== 100) return;
        if ($this->reject !== null) { $i['status'] = ['code' => $this->reject[0], 'description' => $this->reject[1]]; return; }
        foreach ($this->env[$environment]['invoices'] as $other) {
            if ($other['ksef'] === null || $other['number'] !== $i['number']) continue;
            $i['status'] = ['code' => 440, 'description' => 'Duplikat faktury', 'details' => ['Duplikat faktury. Faktura o numerze KSeF: ' . $other['ksef'] . ' została już prawidłowo przesłana do systemu w sesji: ' . $other['session']]]
                + ($this->duplicateExtensions ? ['extensions' => ['originalKsefNumber' => $other['ksef'], 'originalSessionReferenceNumber' => $other['session']]] : []);
            return;
        }
        $i['ksef'] = '1234567890-' . date('Ymd') . '-' . strtoupper(str_pad(dechex(++$this->seq), 12, '0', STR_PAD_LEFT)) . '-AF';
        $i['status'] = ['code' => 200, 'description' => 'Sukces'];
    }

    private function view(string $ref, array $i): array
    {
        return ['referenceNumber' => $ref, 'invoiceNumber' => $i['number'], 'invoiceHash' => $i['hash'], 'ksefNumber' => $i['ksef'], 'status' => $i['status']];
    }
}

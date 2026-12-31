<?php
declare(strict_types=1);

namespace App\Services\Integration;

use App\Core\AutoSend;
use App\Exceptions\CustomException;
use App\Repositories\Communication\SmsLogRepository;
use App\Repositories\Translation\AppSecretRepository;
use App\Services\Cron\CronRunService;
use App\Services\Mail\MailboxSecretCipher;
use App\Services\Product\ProductExportService;
use PDO;

/**
 * Połączenie z aplikacją franczyzy, jedno na sieć (przejęte z ProductionApp) : sprawdzenie, porównanie katalogu sieci z ERP
 * i wysyłka jednego produktu naraz. Tabele n_franchise_connection i n_franchise_catalog_state (migracja 287).
 *
 * Sekret HMAC : wspólna tabela kluczy ERP (erp_cles, klucz « franchise_app_<id> »), inaczej n_app_secret, zaszyfrowany ;
 * nigdy w overview(), w dzienniku ani w przeglądarce. Połączenie nieaktywne albo bez sekretu : żadnego zapytania
 * (wyjątek : check(), test połączenia przed włączeniem). post() to jedyne wyjście do sieci ; request() służy też innym
 * usługom (ceny).
 */
class FranchiseApplicationService
{
    public const AUTO_PUSH = 'franchise.auto_push';
    private const API = '/webhooks/material-suppliers/catalog/';

    /** Kody błędów produktu (nasze i API) => tekst dla użytkownika. */
    private const ERRORS = [
        'EXPORT_FAILED' => 'nie można przygotować danych produktu w ERP',
        'CONNECTION_OR_API_FAILED' => 'brak poprawnej odpowiedzi aplikacji franczyzy',
        'PRODUCT_SYNC_FAILED' => 'aplikacja franczyzy odrzuciła produkt',
        'UNKNOWN_PRODUCT_ALLERGEN' => 'aplikacja franczyzy nie zna jednego z alergenów',
        'MAPPED_PRODUCT_PACKAGE_CHANGE_REQUIRES_REVIEW' => 'zmiana liczby sztuk w kartonie wymaga sprawdzenia powiązań produktu w sklepach',
        'INVALID_PRODUCT_SYNC_ITEM' => 'nieprawidłowe dane podstawowe produktu',
        'INVALID_PRODUCT_SPECIFICATION' => 'nieprawidłowy skład, alergeny albo opis produktu',
        'AMBIGUOUS_PRODUCT_SKU' => 'w katalogu sieci kilka produktów ma ten sam numer',
    ];

    public function __construct(private PDO $db, private ProductExportService $exporter, private AppSecretRepository $secrets,
                                private MailboxSecretCipher $cipher, private SmsLogRepository $shared, private CronRunService $runs)
    {
    }

    private function sql(string $query, array $params = []): \PDOStatement
    {
        $stmt = $this->db->prepare($query);
        if (!$stmt || !$stmt->execute($params)) throw new \RuntimeException('CONNECTION_STORAGE_FAILED');
        return $stmt;
    }

    // --- Połączenia -------------------------------------------------------------------

    /** Wszystkie połączenia, bez sekretu : tylko skąd pochodzi (secret_source : erp_cles | settings | null). */
    public function overview(): array
    {
        $rows = $this->sql('SELECT id, name, base_url, integration_uid, language, network_id, is_active, last_checked_at, last_check_ok
                            FROM n_franchise_connection ORDER BY name, id')->fetchAll(PDO::FETCH_ASSOC);
        return array_map(fn(array $r) => $r + ['secret_source' => $this->secret((int) $r['id'])['source']], $rows);
    }

    /** Sieci klientów ERP do powiązania z połączeniem (ceny). @return list<array{id:int, name:string, shops:int}> */
    public function networks(): array
    {
        return array_map(fn(array $r) => ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'shops' => (int) $r['shops']], $this->sql(
            'SELECT n.id, n.name, (SELECT COUNT(*) FROM customer c WHERE c.franchise_network_id = n.id AND c.active = 1) AS shops
             FROM customer_franchise_network n ORDER BY n.name, n.id')->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Połączenia aktywne ; [] także przed migracją 287, żeby ekrany produktów działały jak wcześniej. @return list<array{id:int, name:string}> */
    public function activeConnections(): array
    {
        try {
            $rows = $this->sql('SELECT id, name FROM n_franchise_connection WHERE is_active = 1 ORDER BY name, id')->fetchAll(PDO::FETCH_ASSOC);
        } catch (\PDOException) {
            return [];
        }
        return array_map(fn(array $r) => ['id' => (int) $r['id'], 'name' => (string) $r['name']], $rows);
    }

    public static function secretCode(int $id): string
    {
        return 'franchise_app_' . $id;
    }

    /** @return array{value:string, source:?string} */
    private function secret(int $id): array
    {
        $shared = $this->shared->sharedKey(self::secretCode($id));
        if ($shared !== '') return ['value' => $shared, 'source' => 'erp_cles'];
        $row = $this->secrets->get(self::secretCode($id));
        try {
            $value = $row ? (string) $this->cipher->decrypt($row['secret']) : '';
        } catch (CustomException) {
            $value = ''; // serwer bez sekretu aplikacji : jak brak sekretu połączenia
        }
        return ['value' => $value, 'source' => $value !== '' ? 'settings' : null];
    }

    /** Połączenie z sekretem (klucz « secret ») : tylko wewnątrz usługi. */
    private function connection(int $id): array
    {
        $row = $this->sql('SELECT * FROM n_franchise_connection WHERE id = ?', [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new \RuntimeException('CONNECTION_NOT_FOUND');
        return $row + ['secret' => $this->secret($id)['value']];
    }

    private function activeConnection(int $id): array
    {
        $connection = $this->connection($id);
        if (!(int) $connection['is_active']) throw new \RuntimeException('CONNECTION_DISABLED');
        return $connection;
    }

    /** Nazwa blokady bazy : dwa zapisy albo wysyłki tej samej sieci nigdy naraz (z nazwą bazy, serwer może mieć kilka ERP). */
    private function lock(int $id): string
    {
        return $this->runs->syncLock('franchise_catalog', 'connection:' . $id);
    }

    /**
     * Nowe połączenie (id = 0) albo zmiana. Puste pole sekretu zachowuje zapisany ; zmiana adresu, identyfikatora, sekretu
     * lub języka kasuje stan katalogu (dotyczył innego celu). Włączyć można tylko połączenie z sekretem.
     */
    public function save(array $input, ?int $userId = null): int
    {
        $id = (int) ($input['id'] ?? 0);
        $lock = $this->lock($id);
        if ((int) $this->sql('SELECT GET_LOCK(?, 0)', [$lock])->fetchColumn() !== 1) throw new CustomException('Trwa wysyłka do tej sieci. Spróbuj za chwilę.', 'errors', 409);
        try {
            $old = $id ? $this->connection($id) : ['secret' => ''];
            [$name, $url, $uid, $language, $secret] = $this->validated($input);
            if ($secret !== '' && $id && $this->secret($id)['source'] === 'erp_cles') {
                throw new CustomException('Sekret tego połączenia jest we wspólnej tabeli kluczy ERP. Zmień go tam, a tutaj zostaw pole puste.', 'errors', 422);
            }
            $active = !empty($input['is_active']);
            if ($active && $secret === '' && $old['secret'] === '') throw new CustomException('Wpisz sekret, zanim włączysz połączenie.', 'errors', 422);
            $taken = $this->sql('SELECT 1 FROM n_franchise_connection WHERE integration_uid = ? AND id <> ?', [$uid, $id])->fetchColumn();
            if ($taken) throw new CustomException('Ten identyfikator integracji ma już inne połączenie.', 'errors', 422);
            $network = $this->network($input, $id, $id ? (int) $old['network_id'] : 0);

            $this->db->beginTransaction();
            try {
                $values = [$name, $url, $uid, $language, $network ?: null, (int) $active, $userId];
                if ($id) {
                    $this->sql('UPDATE n_franchise_connection SET name = ?, base_url = ?, integration_uid = ?, language = ?, network_id = ?, is_active = ?, updated_by = ? WHERE id = ?', [...$values, $id]);
                    if ($old['base_url'] !== $url || $old['integration_uid'] !== $uid || $old['language'] !== $language || ($secret !== '' && $secret !== $old['secret'])) {
                        $this->sql('DELETE FROM n_franchise_catalog_state WHERE connection_id = ?', [$id]);
                        $this->sql('UPDATE n_franchise_connection SET last_checked_at = NULL, last_check_ok = NULL WHERE id = ?', [$id]);
                    }
                } else {
                    $this->sql('INSERT INTO n_franchise_connection (name, base_url, integration_uid, language, network_id, is_active, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?)', $values);
                    $id = (int) $this->db->lastInsertId();
                }
                if ($secret !== '') $this->secrets->put(self::secretCode($id), $this->cipher->encrypt($secret), null, $userId);
                $this->db->commit();
            } catch (\Throwable $e) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                throw $e;
            }
            return $id;
        } finally {
            $this->sql('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    /** @return array{string, string, string, string, string} nazwa, adres, identyfikator, język, sekret ('' = bez zmiany) */
    private function validated(array $input): array
    {
        $text = static fn(string $key): string => is_scalar($input[$key] ?? '') ? trim((string) ($input[$key] ?? '')) : '';
        $fail = static fn(string $message) => throw new CustomException($message, 'errors', 422);
        $name = $text('name');
        if ($name === '' || mb_strlen($name) > 150) $fail('Nazwa sieci : od 1 do 150 znaków.');
        $url = rtrim($text('base_url'), '/');
        $parts = filter_var($url, FILTER_VALIDATE_URL) ? (parse_url($url) ?: []) : [];
        if (strtolower($parts['scheme'] ?? '') !== 'https' || array_intersect_key($parts, array_flip(['user', 'pass', 'query', 'fragment'])) || strlen($url) > 500) {
            $fail('Adres API : pełny adres zaczynający się od https://, bez loginu i bez parametrów.');
        }
        $uid = $text('integration_uid');
        if (!preg_match('/^[a-f0-9]{32}$/D', $uid)) $fail('Identyfikator integracji : 32 znaki (cyfry i litery a–f).');
        $language = $text('language') ?: 'pl';
        if (!preg_match('/^[a-z]{2}(?:-[A-Z]{2})?$/D', $language)) $fail('Wybierz język opisu produktów.');
        $secret = $text('secret');
        if ($secret !== '' && !preg_match('/^[a-f0-9]{64}$/iD', $secret)) $fail('Sekret : 64 znaki (cyfry i litery a–f).');
        return [$name, $url, $uid, $language, $secret];
    }

    /** Powiązana sieć klientów ERP ; brak pola w formularzu = bez zmiany, puste = bez powiązania (0). */
    private function network(array $input, int $id, int $old): int
    {
        if (!array_key_exists('network_id', $input)) return $old;
        $network = (int) filter_var($input['network_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$network) return 0;
        if (!$this->sql('SELECT 1 FROM customer_franchise_network WHERE id = ?', [$network])->fetchColumn()) throw new CustomException('Ta sieć klientów już nie istnieje. Odśwież stronę.', 'errors', 422);
        $other = $this->sql('SELECT name FROM n_franchise_connection WHERE network_id = ? AND id <> ?', [$network, $id])->fetchColumn();
        if ($other !== false) throw new CustomException('Ta sieć klientów ma już połączenie « ' . $other . ' ».', 'errors', 422);
        return $network;
    }

    /** Jedyne wyjście do sieci ; w testach zastępowane. Treść i sekret nie trafiają do dziennika. */
    protected function post(array $connection, string $endpoint, array $data): array
    {
        $raw = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $ch = curl_init($connection['base_url'] . $endpoint);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => str_contains($endpoint, '/catalog/') ? 10 : 60,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_POSTFIELDS => $raw,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Integration-Uid: ' . $connection['integration_uid'],
                'X-Signature: ' . hash_hmac('sha256', $raw, (string) hex2bin($connection['secret']))]]);
        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $reply = json_decode((string) $body, true);
        if ($errno || $status < 200 || $status >= 300 || !is_array($reply) || ($reply['ok'] ?? null) !== true) throw new \RuntimeException('CONNECTION_OR_API_FAILED');
        return $reply;
    }

    private function send(array $connection, string $endpoint, array $data): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/iD', $connection['secret'])) throw new \RuntimeException('CONNECTION_SECRET_MISSING');
        return $this->post($connection, $endpoint, $data);
    }

    /** Podpisane zapytanie do aplikacji franczyzy przez aktywne połączenie. */
    public function request(int $id, string $endpoint, array $data): array
    {
        return $this->send($this->activeConnection($id), $endpoint, $data);
    }

    /** Test połączenia, także nieaktywnego : czy aplikacja zna dostawcę. */
    public function check(int $id): bool
    {
        $connection = $this->connection($id);
        $ok = false;
        try {
            $reply = $this->send($connection, self::API . 'ping', ['check' => true]);
            $ok = (int) ($reply['supplier_id'] ?? 0) > 0;
        } finally {
            $this->sql('UPDATE n_franchise_connection SET last_checked_at = NOW(), last_check_ok = ? WHERE id = ?', [(int) $ok, $id]);
        }
        return $ok;
    }

    // --- Stan produktów w katalogu ------------------------------------------------------

    /** Produkty, których ostatnia wysyłka się nie udała. */
    public function errors(): array
    {
        return array_map(fn(array $r) => $r + ['message' => self::errorText($r['last_error'])], $this->sql(
            'SELECT s.connection_id, c.name AS connection_name, s.product_id, p.name, s.last_error, s.synced_at
             FROM n_franchise_catalog_state s JOIN n_franchise_connection c ON c.id = s.connection_id
             LEFT JOIN final_product p ON p.id = s.product_id
             WHERE s.last_error IS NOT NULL ORDER BY c.name, s.connection_id, p.name, s.product_id')->fetchAll(PDO::FETCH_ASSOC));
    }

    public static function errorText(?string $code): ?string
    {
        if ($code === null || $code === '') return null;
        return self::ERRORS[$code] ?? 'aplikacja franczyzy zgłosiła błąd ' . $code;
    }

    /** Liczba produktów wg wyniku porównania. @return array{matched:int, different:int, missing:int, error:int, unchecked:int} */
    public function counts(int $connectionId): array
    {
        $counts = ['matched' => 0, 'different' => 0, 'missing' => 0, 'error' => 0, 'unchecked' => 0];
        $rows = $this->sql('SELECT COALESCE(check_status, \'unchecked\') AS status, COUNT(*) AS n FROM n_franchise_catalog_state WHERE connection_id = ? GROUP BY 1', [$connectionId]);
        foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $r) if (isset($counts[$r['status']])) $counts[$r['status']] = (int) $r['n'];
        return $counts;
    }

    /** Stan produktów w sieci ; synced_at to ostatnia udana wysyłka, także po błędzie. @return array<int, array> id produktu => stan */
    public function productStates(int $connectionId, ?int $productId = null): array
    {
        $query = 'SELECT product_id, synced_at, last_error, check_status, checked_at FROM n_franchise_catalog_state WHERE connection_id = ?';
        $rows = $this->sql($query . ($productId !== null ? ' AND product_id = ?' : ''), $productId !== null ? [$connectionId, $productId] : [$connectionId])->fetchAll(PDO::FETCH_ASSOC);
        $states = [];
        foreach ($rows as $row) $states[(int) $row['product_id']] = $row + ['error_text' => self::errorText($row['last_error'])];
        return $states;
    }

    private function state(int $connection, int $product, ?string $hash, ?string $error): void
    {
        if ($error !== null) {
            $this->sql('INSERT INTO n_franchise_catalog_state (connection_id, product_id, last_error) VALUES (?, ?, ?)
                        ON DUPLICATE KEY UPDATE last_error = VALUES(last_error), check_status = NULL', [$connection, $product, $error]);
        } else {
            $this->sql('INSERT INTO n_franchise_catalog_state (connection_id, product_id, content_hash, synced_at) VALUES (?, ?, ?, NOW())
                        ON DUPLICATE KEY UPDATE content_hash = VALUES(content_hash), synced_at = NOW(), last_error = NULL, check_status = NULL', [$connection, $product, $hash]);
        }
    }

    // --- Wysyłka jednego produktu ---------------------------------------------------------

    /** Wysyłka jednego produktu, zapisana w historii. Całego katalogu nie da się wysłać naraz : świadomie nie ma takiej funkcji. */
    public function runProduct(int $id, int $productId, array $context = []): array
    {
        if ($productId < 1) throw new \InvalidArgumentException('INVALID_PRODUCT_ID');
        $context = ['connection_id' => $id, 'product_id' => $productId] + $context + ['source' => 'manual'];
        $run = $this->runs->track('catalog_sync', fn() => $this->pushOne($id, $productId), $context, true);
        return $run['result'] ?? ['busy' => true];
    }

    /** Wysyłka i ponowny odczyt z sieci : « wysłane » to dopiero produkt potwierdzony odczytem. */
    public function sendVerified(int $id, int $productId, array $context = []): array
    {
        // Najpierw kasuje stary wynik : nawet gdy wysyłka czeka na inną, « zgodny » już nie obowiązuje.
        $this->sql('UPDATE n_franchise_catalog_state SET check_status = NULL WHERE connection_id = ? AND product_id = ?', [$id, $productId]);
        $report = $this->runProduct($id, $productId, $context);
        return empty($report['synced']) ? $report : array_replace($report, $this->checkProducts($id, $productId));
    }

    private function sourceItem(array $source, string $language): array
    {
        $product = (int) $source['id'];
        $export = $this->exporter->exportProducts([$product], $language);
        $items = $export['data']['products'] ?? [];
        if (empty($export['success']) || count($items) !== 1 || (string) $items[0]['sku'] !== (string) $product) throw new \RuntimeException('EXPORT_FAILED');
        $item = $items[0];
        $item['sku'] = (string) $product;
        $item['active'] = !empty($source['active']) && empty($source['soft_delete']);
        if (empty($item['category_id'])) $item['category_name'] = null;
        return $item;
    }

    private function pushOne(int $id, int $productId): array
    {
        $lock = $this->lock($id);
        if ((int) $this->sql('SELECT GET_LOCK(?, 12)', [$lock])->fetchColumn() !== 1) return ['busy' => true];
        try {
            $connection = $this->activeConnection($id);
            $source = $this->sql('SELECT id, active, soft_delete FROM final_product WHERE id = ?', [$productId])->fetch(PDO::FETCH_ASSOC);
            if (!$source) throw new \RuntimeException('PRODUCT_NOT_FOUND');
            // Tabela stanu musi działać, zanim cokolwiek zmieni się w sieci.
            $this->productStates($id, $productId);
            $error = 'EXPORT_FAILED';
            $hash = null;
            try {
                $item = $this->sourceItem($source, $connection['language']);
                $hash = hash('sha256', json_encode([$connection['language'], $item], JSON_THROW_ON_ERROR));
                $error = 'CONNECTION_OR_API_FAILED';
                $reply = $this->send($connection, self::API . 'sync', ['language' => $connection['language'], 'products' => [$item]]);
                $result = $reply['results'][0] ?? [];
                if (count($reply['results'] ?? []) === 1 && ($result['sku'] ?? null) === $item['sku']) {
                    $code = $result['error'] ?? null;
                    $error = ($result['ok'] ?? false) === true ? null : (is_string($code) && preg_match('/^[A-Z_]{1,100}$/D', $code) ? $code : 'PRODUCT_SYNC_FAILED');
                }
            } catch (\Throwable) {
                // Zostaje tylko kod etapu, na którym się nie udało : treść wyjątku może zawierać dane.
            }
            $this->state($id, $productId, $hash, $error);
            return ['full' => false, 'synced' => (int) ($error === null), 'failed' => (int) ($error !== null), 'unchanged' => 0];
        } finally {
            $this->sql('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    // --- Porównanie (tylko odczyt z sieci) ----------------------------------------------------

    /** Pola, które ERP zapisuje w katalogu, w jednej postaci po obu stronach. */
    private function comparable(array $item): array
    {
        $codes = array_unique(array_column($item['allergens'], 'code'));
        sort($codes, SORT_STRING);
        return [
            'name' => $item['name'],
            'active' => (bool) $item['active'],
            'category_name' => trim((string) $item['category_name']),
            'package_size' => $item['package_size'] === null ? null : (float) $item['package_size'],
            'package_unit' => $item['package_unit'],
            'weight_grams' => $item['weight_grams'] === null ? null : (float) $item['weight_grams'],
            'shelf_life_days' => $item['shelf_life_days'] === null ? null : (float) $item['shelf_life_days'],
            'storage_info' => (string) $item['storage_info'],
            'preparation_info' => (string) $item['preparation_info'],
            'composition' => (string) $item['composition'],
            'allergens' => implode(', ', $codes),
        ];
    }

    /** Porównuje cały katalog (po 100 produktów) albo jeden produkt ; w sieci niczego nie zmienia. */
    public function checkProducts(int $id, ?int $productId = null): array
    {
        $report = ['checked' => 0, 'different' => 0, 'missing' => 0, 'failed' => 0];
        $sources = $this->sql('SELECT id FROM final_product ' . ($productId === null ? 'ORDER BY id' : 'WHERE id = ?'), $productId === null ? [] : [$productId])->fetchAll(PDO::FETCH_COLUMN);
        if ($productId !== null && !$sources) throw new \RuntimeException('PRODUCT_NOT_FOUND');
        $lock = $this->lock($id);
        foreach (array_chunk($sources, 100) as $batch) {
            if ((int) $this->sql('SELECT GET_LOCK(?, 5)', [$lock])->fetchColumn() !== 1) {
                $report['failed'] += count($batch);
                $report['busy'] = true;
                continue;
            }
            try {
                $connection = $this->activeConnection($id);
                $skus = array_map('strval', $batch);
                try {
                    $results = $this->send($connection, self::API . 'read', ['language' => $connection['language'], 'skus' => $skus])['results'] ?? [];
                } catch (\Throwable) {
                    $results = [];
                }
                foreach ($skus as $i => $sku) $this->compareOne($id, $connection['language'], $sku, is_array($results[$i] ?? null) ? $results[$i] : [], $report, $productId !== null);
            } finally {
                $this->sql('SELECT RELEASE_LOCK(?)', [$lock]);
            }
        }
        return $report;
    }

    /**
     * Wiersz produktu zablokowany tylko na czas porównania i zapisu wyniku, nigdy w trakcie zapytania do sieci : zmiana
     * zapisana w międzyczasie jest już widoczna tutaj, późniejsza skasuje wynik (FranchiseCatalogState).
     */
    private function compareOne(int $id, string $language, string $sku, array $result, array &$report, bool $details): void
    {
        $this->db->beginTransaction();
        try {
            $forUpdate = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $source = $this->sql('SELECT id, active, soft_delete FROM final_product WHERE id = ?' . $forUpdate, [$sku])->fetch(PDO::FETCH_ASSOC);
            if (!$source) {
                $this->db->rollBack();
                $report['failed']++;
                return;
            }
            try {
                if (($result['sku'] ?? null) !== $sku || ($result['ok'] ?? false) !== true || !array_key_exists('product', $result)) throw new \RuntimeException('INVALID_CATALOG_RESPONSE');
                $erp = $this->comparable(['package_unit' => 'pcs'] + $this->sourceItem($source, $language));
                $remote = $result['product'];
                if ($remote !== null && (!is_array($remote) || ($remote['sku'] ?? null) !== $sku || array_diff_key($erp, $remote))) throw new \RuntimeException('INVALID_CATALOG_PRODUCT');
                $supplier = $remote === null ? null : $this->comparable($remote);
                $status = $supplier === null ? 'missing' : ($erp === $supplier ? 'matched' : 'different');
                $report['checked']++;
                if ($status !== 'matched') $report[$status]++;
                if ($details) $report['comparison'] = compact('erp', 'supplier', 'status');
            } catch (\Throwable) {
                $status = 'error';
                $report['failed']++;
            }
            $this->sql('INSERT INTO n_franchise_catalog_state (connection_id, product_id, check_status, checked_at) VALUES (?, ?, ?, NOW())
                        ON DUPLICATE KEY UPDATE check_status = VALUES(check_status), checked_at = NOW()', [$id, $sku, $status]);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    // --- Wysyłka po zapisie produktu --------------------------------------------------------

    /**
     * Sieci, do których produkt idzie sam po zapisie. Pusta lista, gdy przełącznik franchise.auto_push jest wyłączony
     * (domyślnie), gdy wysyłki automatyczne ERP są wyłączone (kopie testowe, cohabitation) albo bez aktywnej sieci.
     */
    public function autoPushTargets(): array
    {
        return $this->autoPush() && AutoSend::enabled($this->db) ? $this->activeConnections() : [];
    }

    public function autoPush(): bool
    {
        try {
            return trim((string) $this->sql('SELECT value FROM n_prod_param WHERE code = ?', [self::AUTO_PUSH])->fetchColumn()) === '1';
        } catch (\PDOException) {
            return false;
        }
    }

    public function setAutoPush(bool $on, ?int $userId): void
    {
        $this->sql('UPDATE n_prod_param SET value = ?, updated_by = ? WHERE code = ?', [$on ? '1' : '0', $userId, self::AUTO_PUSH]);
    }

    /** Zapisany produkt do każdej takiej sieci. Błąd jednej nie zatrzymuje drugiej. @return list<array{name:string, ok:bool}> */
    public function pushSaved(int $productId, ?int $userId): array
    {
        $out = [];
        foreach ($this->autoPushTargets() as $c) {
            try {
                $report = $this->sendVerified($c['id'], $productId, ['source' => 'manual', 'user_id' => $userId]);
                $ok = ($report['comparison']['status'] ?? null) === 'matched';
            } catch (\Throwable $e) {
                error_log('[franchise-catalog] ' . get_class($e) . ' connection=' . $c['id'] . ' product=' . $productId);
                $ok = false;
            }
            $out[] = ['name' => $c['name'], 'ok' => $ok];
        }
        return $out;
    }
}

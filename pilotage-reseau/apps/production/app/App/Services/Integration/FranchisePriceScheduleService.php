<?php
declare(strict_types=1);

namespace App\Services\Integration;

use App\Exceptions\CustomException;
use App\Services\Cron\CronRunService;
use PDO;

/**
 * Cennik franczyzowy (przejęty z ProductionApp) : cena jednego produktu we wszystkich sklepach sieci, od dziś albo od daty.
 * Każdą zmianę zatwierdza osoba i wysyła się ją osobno, jako jeden wpis z numerem i wersją, więc ponowienie nie zapisze ceny
 * dwa razy. checkPrices() tylko odczytuje ceny sklepów i porównuje je z planem ERP ; niczego nie dosyła.
 * Tabele n_franchise_price_schedule i n_franchise_price_snapshot (migracja 292).
 */
final class FranchisePriceScheduleService
{
    private const API = '/webhooks/material-suppliers/prices/';
    /** Odczyt starszy niż 65 minut (kontrola jest co godzinę) niczego już nie potwierdza. */
    private const FRESH_SECONDS = 3900;

    /** Wynik porównania produktu => [tekst, ton]. */
    public const STATUSES = [
        'matched' => ['Zgodne', 'success'],
        'shops_differ' => ['Różne ceny w sklepach', 'danger'],
        'differs' => ['Różnica z ERP', 'danger'],
        'ambiguous' => ['Powielone wpisy w sieci', 'danger'],
        'to_send' => ['Wymaga wysyłki', 'warning'],
        'no_price' => ['Brak ceny', 'secondary'],
        'network_only' => ['Tylko we franczyzie', 'secondary'],
        'no_shops' => ['Brak sklepów', 'secondary'],
        'unchecked' => ['Niezweryfikowane', 'secondary'],
    ];
    private const PROBLEMS = ['shops_differ', 'differs', 'ambiguous'];

    /** Kody błędów (nasze i API) => tekst dla użytkownika. */
    private const ERRORS = [
        'PRICE_CONNECTION_FAILED' => 'Sieć nie potwierdziła zapisu. Ponów wysyłkę tego wpisu.',
        'PRICE_SYNC_REQUIRES_REVIEW' => 'Powiązania cen wymagają sprawdzenia w panelu administracyjnym sieci.',
        'PRICE_SYNC_BINDINGS_MISSING' => 'W cenniku sieci brakuje powiązanego wpisu. Sprawdź powiązania w panelu administracyjnym sieci.',
        'PRICE_SYNC_DATA_MISMATCH' => 'Cennik sieci różni się od zatwierdzonego planu ERP. Sprawdź wpis w panelu administracyjnym sieci.',
        'PRICE_DATE_CONFLICT' => 'W sieci jest już inny wpis ceny na ten dzień. Sprawdź harmonogram w panelu administracyjnym sieci.',
        'AMBIGUOUS_PRICE_ROWS' => 'W sieci jest kilka cen tego samego produktu, sklepu i dnia. Trzeba je sprawdzić w panelu administracyjnym sieci.',
        'PRICE_DATE_PASSED' => 'Termin niepotwierdzonego wpisu minął. Sprawdź ceny sklepów i ustaw nową cenę.',
        'PRICE_RECEIPT_MISSING' => 'Sieć nie ma potwierdzenia wcześniej wysłanego wpisu. Zgłoś to administratorowi sieci.',
        'PRICE_REVISION_CONFLICT' => 'Wersja wpisu w sieci jest inna niż w ERP. Sprawdź harmonogram.',
        'PRODUCT_NOT_FOUND_OR_AMBIGUOUS' => 'Sieć nie rozpoznała produktu. Porównaj produkt z katalogiem sieci (lista produktów).',
    ];

    public function __construct(private PDO $db, private FranchiseApplicationService $connections, private CronRunService $runs)
    {
    }

    private function sql(string $query, array $params = []): \PDOStatement
    {
        $stmt = $this->db->prepare($query);
        if (!$stmt || !$stmt->execute($params)) throw new \RuntimeException('PRICE_STORAGE_FAILED');
        return $stmt;
    }

    public static function errorText(?string $code): ?string
    {
        if ($code === null || $code === '') return null;
        return self::ERRORS[$code] ?? 'Sieć nie przyjęła wpisu (błąd ' . $code . ').';
    }

    private static function fail(string $message, int $code = 422): never
    {
        throw new CustomException($message, 'errors', $code);
    }

    /** Aktywne połączenie : skrót celu (inny adres = inny odczyt) i powiązana sieć klientów. @return array{hash:string, network_id:?int} */
    private function target(int $connection): array
    {
        $row = $this->sql('SELECT base_url, integration_uid, network_id FROM n_franchise_connection WHERE id = ? AND is_active = 1', [$connection])->fetch(PDO::FETCH_ASSOC);
        if (!$row) self::fail('Połączenie z tą siecią jest wyłączone.');
        return ['hash' => hash('sha256', json_encode([$row['base_url'], $row['integration_uid']], JSON_THROW_ON_ERROR)),
            'network_id' => $row['network_id'] === null ? null : (int) $row['network_id']];
    }

    /** Jedna operacja cenowa na sieć naraz : zapis, wysyłka albo odczyt. */
    private function locked(int $connection, callable $work): array
    {
        $lock = $this->runs->syncLock('franchise_prices', 'connection:' . $connection);
        if ((int) $this->sql('SELECT GET_LOCK(?, 3)', [$lock])->fetchColumn() !== 1) return ['busy' => true];
        try {
            return $work();
        } finally {
            $this->sql('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    // --- Zmiana ceny (zawsze jeden wpis, zawsze decyzja osoby) ----------------------------------

    /**
     * action : save (nowa cena albo korekta planowanej), cancel (planowana), unify (ta sama data we wszystkich sklepach),
     * retry (wysyłka zapisanego wpisu jeszcze raz).
     * @return array{synced?:int, failed?:int, unchanged?:int, error?:string, busy?:bool}
     */
    public function publish(int $connection, array $input, int $userId): array
    {
        // Bez powiązania asystent cen nadal wysyłałby tym sklepom swój cennik i nadpisywał te ceny.
        if ($this->target($connection)['network_id'] === null) self::fail('Najpierw powiąż to połączenie z siecią klientów w ERP (Ustawienia › Aplikacja franczyzy).');
        $action = $input['action'] ?? '';
        if (!in_array($action, ['save', 'cancel', 'unify', 'retry'], true)) self::fail('Nieznana operacja.');
        $product = (int) ($input['product_id'] ?? 0);
        return $this->locked($connection, function () use ($connection, $product, $input, $action, $userId): array {
            $id = $action === 'retry' ? (int) ($input['id'] ?? 0) : $this->save($connection, $product, $input, $userId);
            $row = $this->sql('SELECT * FROM n_franchise_price_schedule WHERE id = ? AND connection_id = ? AND product_id = ?', [$id, $connection, $product])->fetch(PDO::FETCH_ASSOC);
            if (!$row || ($action === 'retry' && (int) $row['revision'] !== (int) ($input['revision'] ?? 0))) self::fail('Ten wpis zmienił się w międzyczasie. Odśwież stronę.', 409);
            if ((int) $row['sent_revision'] === (int) $row['revision']) return ['synced' => 0, 'failed' => 0, 'unchanged' => 1];
            if ($action === 'retry') {
                if ($row['last_error'] === 'PRICE_DATE_PASSED') self::fail(self::ERRORS['PRICE_DATE_PASSED'], 409);
                if (!(int) $row['cancelled']) $this->assertProduct($product);
            }
            return $this->runs->track('price_sync', fn() => $this->send($connection, $row), ['source' => 'manual', 'user_id' => $userId,
                'connection_id' => $connection, 'product_id' => $product], true)['result'] ?? ['busy' => true];
        });
    }

    private function assertProduct(int $product): void
    {
        if (!$this->sql('SELECT 1 FROM final_product WHERE id = ? AND active = 1 AND soft_delete = 0', [$product])->fetchColumn()) self::fail('Ten produkt jest wyłączony w ERP.');
    }

    /** Zapis w ERP przed wysyłką ; numer i wersja wpisu zostają te same przy każdym ponowieniu. @return int id wpisu */
    private function save(int $connection, int $product, array $input, int $userId): int
    {
        $text = static fn(string $key): string => is_scalar($input[$key] ?? '') ? trim((string) ($input[$key] ?? '')) : '';
        $id = (int) ($input['id'] ?? 0);
        [$cancel, $unify] = [$input['action'] === 'cancel', $input['action'] === 'unify'];
        $today = date('Y-m-d');
        $this->db->beginTransaction();
        try {
            $forUpdate = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $old = $id ? $this->sql('SELECT * FROM n_franchise_price_schedule WHERE id = ?' . $forUpdate, [$id])->fetch(PDO::FETCH_ASSOC) : null;
            if (($id || $cancel || $unify) && (!$old || (int) $old['connection_id'] !== $connection || (int) $old['product_id'] !== $product
                || (int) $old['revision'] !== (int) ($input['revision'] ?? 0))) self::fail('Ten wpis zmienił się w międzyczasie. Odśwież stronę.', 409);
            if ($old && (int) $old['cancelled']) self::fail('Ten wpis jest już anulowany.', 409);
            if ($old && !$unify && $old['valid_from'] <= $today) self::fail('Ta cena już obowiązuje i zostaje w historii. Ustaw nową cenę od dziś albo od późniejszego dnia.');

            $date = $cancel ? $old['valid_from'] : $text('valid_from');
            $price = $cancel ? (string) $old['price_net'] : str_replace([',', ' ', "\u{a0}"], ['.', '', ''], $text('price_net'));
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (!$parsed || $parsed->format('Y-m-d') !== $date || $date < $today) self::fail('Podaj dzień : dziś albo później.');
            if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $price)) self::fail('Podaj cenę netto od 0 do 99 999 999,99 €, najwyżej dwa miejsca po przecinku.');
            if ($unify && $old['valid_from'] !== $date) self::fail('Wyrównanie dotyczy dnia tego wpisu. Aby zmienić dzień, wybierz « Zapisz korektę ».');
            if (!$cancel) {
                $this->assertProduct($product);
                if ($this->sql('SELECT 1 FROM n_franchise_price_schedule WHERE connection_id = ? AND product_id = ? AND valid_from = ? AND cancelled = 0 AND id <> ?', [$connection, $product, $date, $id])->fetchColumn()) {
                    self::fail('Na ten dzień jest już wpis. Popraw go w harmonogramie produktu.', 409);
                }
            }
            $amount = number_format((float) $price, 2, '.', '');
            if ($old && !$unify && !$cancel && $old['valid_from'] === $date && (float) $old['price_net'] === (float) $amount) {
                $this->db->commit();
                return $id;
            }
            $uid = $old['schedule_uid'] ?? bin2hex(random_bytes(16));
            $revision = $old ? (int) $old['revision'] + 1 : 1;
            $entry = ['uid' => $uid, 'revision' => $revision, 'sku' => (string) $product, 'valid_from' => $date, 'price_net' => $amount, 'cancelled' => $cancel];
            // Wyrównanie musi przetrwać ponowienie, ale nie należy do treści wpisu, którą sieć zapamiętuje.
            $payload = json_encode($entry + ($unify ? ['_unify' => true] : []), JSON_THROW_ON_ERROR);
            $now = date('Y-m-d H:i:s');
            if ($old) {
                $this->sql('UPDATE n_franchise_price_schedule SET valid_from = ?, price_net = ?, revision = ?, cancelled = ?, payload_json = ?, last_error = NULL, updated_by = ?, updated_at = ? WHERE id = ?',
                    [$date, $amount, $revision, (int) $cancel, $payload, $userId, $now, $id]);
            } else {
                $this->sql('INSERT INTO n_franchise_price_schedule (connection_id, schedule_uid, product_id, valid_from, price_net, revision, payload_json, updated_by, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$connection, $uid, $product, $date, $amount, $revision, $payload, $userId, $now]);
                $id = (int) $this->db->lastInsertId();
            }
            $this->db->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    private function send(int $connection, array $row): array
    {
        // Odczyt sprzed zapisu nie potwierdza już niczego, do następnego udanego odczytu.
        $this->sql('UPDATE n_franchise_price_snapshot SET failed_at = ? WHERE connection_id = ?', [date('Y-m-d H:i:s'), $connection]);
        $error = null;
        try {
            $entry = json_decode($row['payload_json'], true, 512, JSON_THROW_ON_ERROR);
            $unify = ($entry['_unify'] ?? false) === true;
            unset($entry['_unify']);
            $reply = $this->connections->request($connection, self::API . 'sync', ['entries' => [$entry], 'unify' => $unify]);
            $result = $reply['results'][0] ?? [];
            if (count($reply['results'] ?? []) !== 1 || ($result['uid'] ?? '') !== $row['schedule_uid'] || ($result['revision'] ?? null) !== (int) $row['revision']) {
                throw new \RuntimeException('INVALID_PRICE_RESPONSE');
            }
            if (($result['ok'] ?? false) !== true) {
                $code = $result['error'] ?? null;
                $error = is_string($code) && preg_match('/^[A-Z_]{1,100}$/D', $code) ? $code : 'PRICE_SYNC_FAILED';
            }
        } catch (\Throwable) {
            // Tylko kod : treść wyjątku może zawierać dane. Nie wiadomo, czy zapis dotarł, więc wpis zostaje do ponowienia.
            $error = 'PRICE_CONNECTION_FAILED';
        }
        if ($error !== null) {
            $this->sql('UPDATE n_franchise_price_schedule SET last_error = ? WHERE id = ? AND revision = ?', [$error, $row['id'], $row['revision']]);
            return ['synced' => 0, 'failed' => 1, 'error' => $error];
        }
        $this->sql('UPDATE n_franchise_price_schedule SET sent_revision = revision, synced_at = ?, last_error = NULL WHERE id = ? AND revision = ?', [date('Y-m-d H:i:s'), $row['id'], $row['revision']]);
        return ['synced' => 1, 'failed' => 0];
    }

    // --- Odczyt cen sklepów (co godzinę i na żądanie) ----------------------------------------------

    /** Pobiera ceny bieżące i przyszłe wszystkich sklepów ; different = produkty do poprawienia. @return array{checked?:int, different?:int, failed?:int, busy?:bool} */
    public function checkPrices(int $connection, array $context = ['source' => 'cron']): array
    {
        return $this->runs->track('price_reconciliation', fn() => $this->locked($connection, fn() => $this->refresh($connection)),
            ['connection_id' => $connection] + $context, true)['result'] ?? ['busy' => true];
    }

    /** Liczba produktów do poprawienia przy ostatnim udanym odczycie. */
    public function problems(int $connection): int
    {
        return (int) $this->sql('SELECT problems FROM n_franchise_price_snapshot WHERE connection_id = ?', [$connection])->fetchColumn();
    }

    private function refresh(int $connection): array
    {
        $source = $this->target($connection)['hash'];
        try {
            $today = date('Y-m-d');
            $snapshot = $this->normalize($this->connections->request($connection, self::API . 'snapshot', ['date' => $today]), $today);
            $this->sql('REPLACE INTO n_franchise_price_snapshot (connection_id, source_hash, checked_at, snapshot_json, failed_at) VALUES (?, ?, ?, ?, NULL)',
                [$connection, $source, date('Y-m-d H:i:s'), json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        } catch (\Throwable $e) {
            error_log('[franchise-prices] ' . get_class($e) . ' connection=' . $connection);
            $this->sql('UPDATE n_franchise_price_snapshot SET failed_at = ? WHERE connection_id = ?', [date('Y-m-d H:i:s'), $connection]);
            return ['checked' => 0, 'failed' => 1];
        }
        $different = count(array_filter($this->overview($connection)['products'], static fn(array $p) => in_array($p['status'], self::PROBLEMS, true)));
        $this->sql('UPDATE n_franchise_price_snapshot SET problems = ? WHERE connection_id = ?', [$different, $connection]);
        return ['checked' => count($snapshot['prices']), 'different' => $different, 'failed' => 0];
    }

    /** Odpowiedź sieci w jednej postaci ; nieprawidłowa odpowiedź odrzucana w całości. */
    private function normalize(array $reply, string $today): array
    {
        $invalid = static fn() => throw new \RuntimeException('INVALID_PRICE_RESPONSE');
        if (!is_array($reply['shops'] ?? null) || !is_array($reply['prices'] ?? null)) $invalid();
        $shops = $prices = $ambiguous = [];
        foreach ($reply['shops'] as $shop) {
            $id = (int) ($shop['id'] ?? 0);
            if ($id < 1 || isset($shops[$id])) $invalid();
            $shops[$id] = trim((string) ($shop['name'] ?? '')) ?: 'sklep nr ' . $id;
        }
        foreach ($reply['prices'] as $row) {
            $sku = (string) ($row['sku'] ?? '');
            if (!preg_match('/^[1-9][0-9]*$/D', $sku)) continue; // produkt spoza ERP
            $date = (string) ($row['valid_from'] ?? '');
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            $shop = (int) ($row['shop_id'] ?? 0);
            if (!isset($shops[$shop]) || !$parsed || $parsed->format('Y-m-d') !== $date || !is_numeric($row['price_net'] ?? null)) $invalid();
            if (isset($prices[$sku][$date][$shop])) {
                $ambiguous[$sku] = true;
                continue;
            }
            $prices[$sku][$date][$shop] = number_format((float) $row['price_net'], 2, '.', '');
        }
        return compact('shops', 'prices', 'today', 'ambiguous');
    }

    // --- Porównanie z planem ERP (bez zapytania do sieci) ---------------------------------------------

    /** @return array{products:list<array>, shop_count:int, fresh:bool, checked_at:?string, failed_at:?string, linked:bool} */
    public function overview(int $connection): array
    {
        $target = $this->target($connection);
        $snapshot = $this->sql('SELECT checked_at, snapshot_json, failed_at FROM n_franchise_price_snapshot WHERE connection_id = ? AND source_hash = ?', [$connection, $target['hash']])->fetch(PDO::FETCH_ASSOC) ?: null;
        $data = $snapshot ? json_decode($snapshot['snapshot_json'], true, 512, JSON_THROW_ON_ERROR) : [];
        $today = date('Y-m-d');
        $fresh = $snapshot && !$snapshot['failed_at'] && $today === $data['today'] && strtotime($snapshot['checked_at']) >= time() - self::FRESH_SECONDS;
        $shops = $data['shops'] ?? [];
        $entries = [];
        foreach ($this->sql('SELECT s.*, COALESCE(NULLIF(u.displayed_name, \'\'), u.login) AS by_name FROM n_franchise_price_schedule s LEFT JOIN user u ON u.id = s.updated_by
            WHERE s.connection_id = ? ORDER BY s.valid_from DESC, s.id DESC', [$connection])->fetchAll(PDO::FETCH_ASSOC) as $e) {
            $entries[(int) $e['product_id']][] = $e;
        }
        // Wyłączony produkt zostaje na liście, dopóki ma planowaną cenę : inaczej nie dałoby się jej anulować.
        $products = $this->sql('SELECT id, name, (active = 1 AND soft_delete = 0) AS active FROM final_product WHERE (active = 1 AND soft_delete = 0)
            OR id IN (SELECT product_id FROM n_franchise_price_schedule WHERE connection_id = ? AND valid_from > ? AND (cancelled = 0 OR sent_revision < revision))
            ORDER BY name, id', [$connection, $today])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($products as &$p) {
            $id = $p['id'] = (int) $p['id'];
            $p['active'] = (bool) $p['active'];
            $ambiguous = isset($data['ambiguous'][$id]);
            $p += $this->compare($entries[$id] ?? [], $ambiguous ? [] : ($data['prices'][$id] ?? []), $shops, $today, $fresh);
            if ($ambiguous) $p['status'] = 'ambiguous';
        }
        unset($p);
        return ['products' => $products, 'shop_count' => count($shops), 'fresh' => (bool) $fresh, 'checked_at' => $snapshot['checked_at'] ?? null,
            'failed_at' => $snapshot['failed_at'] ?? null, 'linked' => $target['network_id'] !== null];
    }

    /** Cena na dziś i każda planowana zmiana, sklep po sklepie (także sklepy bez ceny). */
    private function compare(array $entries, array $prices, array $shops, string $today, bool $fresh): array
    {
        $expected = $actual = $groups = [];
        $pending = false;
        foreach ($entries as &$e) {
            $e['revision'] = (int) $e['revision'];
            $e['expired'] = (int) $e['sent_revision'] < $e['revision'] && $e['last_error'] === 'PRICE_DATE_PASSED';
            $e['pending'] = (int) $e['sent_revision'] < $e['revision'] && !$e['expired'];
            $e['future'] = $e['valid_from'] > $today;
            $e['error_text'] = self::errorText($e['last_error']);
            $e['current'] = false;
            if ($e['expired']) continue; // sieć odrzuciła go ostatecznie, nie należy do planu
            $pending = $pending || $e['pending'];
            // Od najnowszego : wpis historyczny nie zastąpi obowiązującego.
            if (!(int) $e['cancelled']) $expected[max($e['valid_from'], $today)] ??= $e;
        }
        unset($e);
        ksort($prices);
        foreach ($prices as $date => $targets) {
            foreach ($targets as $shop => $price) $actual[max($date, $today)][$shop] = ['price' => $price, 'since' => $date];
        }
        $dates = array_keys([$today => true] + $expected + $actual);
        sort($dates);
        $different = $divergent = false;
        foreach ($dates as $date) {
            $rows = [];
            $target = $expected[$date] ?? null;
            foreach ($shops as $id => $name) {
                [$amount, $since] = [$actual[$date][$id]['price'] ?? '', $actual[$date][$id]['since'] ?? ''];
                $rows[$amount . '|' . $since] ??= ['price' => $amount, 'since' => $since, 'shops' => []];
                $rows[$amount . '|' . $since]['shops'][] = $name;
                if ($target ? $amount !== number_format((float) $target['price_net'], 2, '.', '') || $target['valid_from'] !== $since : $date > $today && $amount !== '') $different = true;
            }
            if (count(array_unique(array_column($rows, 'price'))) > 1) $divergent = true;
            $groups[] = ['date' => $date, 'today' => $date === $today, 'rows' => array_values($rows)];
        }
        $current = $expected[$today] ?? null;
        foreach ($entries as &$e) $e['current'] = $current !== null && $e['id'] === $current['id'];
        unset($e);
        $next = array_values(array_filter($expected, static fn(string $d) => $d > $today, ARRAY_FILTER_USE_KEY));
        usort($next, static fn(array $a, array $b) => $a['valid_from'] <=> $b['valid_from']);
        $status = match (true) {
            !$fresh => 'unchecked',
            !$shops => 'no_shops',
            $divergent => 'shops_differ',
            $pending => 'to_send',
            $different => 'differs',
            !$current && empty($actual[$today]) => 'no_price',
            !$current => 'network_only',
            default => 'matched',
        };
        return ['entries' => $entries, 'groups' => $groups, 'current' => $current, 'next' => $next[0] ?? null, 'status' => $status, 'pending' => $pending];
    }
}

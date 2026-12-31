<?php
declare(strict_types=1);
namespace App\Services\Document;

use PDO;
use RuntimeException;
use Throwable;

final class DifferenceRebuildService
{
    public function __construct(private PDO $db) {}

    private function assertSchema(): void
    {
        $db = $this->db;
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            return; // Isolated SQLite fixtures use the same calculation and write methods.
        }
        $tables = ['document_order_shipping_difference', 'document_order_shipping_difference_products',
            'shipment_log', 'document_wdt', 'document_wdt_product', 'customer_order',
            'document_proforma', 'document_proforma_product'];
        $stmt = $db->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
        foreach ($tables as $table) {
            $stmt->execute([$table]);
            if (strtoupper((string)$stmt->fetchColumn()) !== 'INNODB') {
                throw new RuntimeException('Wymagana istniejąca tabela InnoDB: ' . $table);
            }
        }
        $db->query('SELECT ordered_total_amount, invoiced_total_amount FROM document_order_shipping_difference_products LIMIT 0');
    }

    /** Rebuild one existing shipment directly from current sources, atomically. */
    public function rebuildForShipment(int $shipmentId): array
    {
        $db = $this->db;
        if ($db->inTransaction()) {
            throw new RuntimeException('Przeliczenie wymaga osobnej transakcji.');
        }
        $this->assertSchema();
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $db->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        }
        $db->beginTransaction();
        try {
            $lock = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $stmt = $db->prepare('SELECT id_diff FROM shipment_log WHERE id = ?' . $lock);
            $stmt->execute([$shipmentId]);
            $differenceId = $stmt->fetchColumn();
            if (!$differenceId) {
                throw new RuntimeException('Wysyłka nie ma dokumentu różnic.');
            }
            $plan = $this->plan((int)$differenceId);
            $summary = $this->summarize($plan);
            $this->applyWithLead($plan);
            $db->commit();
            return ['summary' => $summary, 'difference_id' => (int)$differenceId];
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Même calcul dans la transaction ouverte de l'appelant (prix corrigé sur le WDT, proforma payée après l'expédition).
     * Un refus laisse le document tel quel sans annuler l'opération de l'appelant ; un interblocage lui est rendu.
     * @return ?string null = recalculé, sinon la raison (phrase pour l'écran)
     */
    public function refresh(int $differenceId): ?string
    {
        $db = $this->db;
        $db->exec('SAVEPOINT difference_refresh');
        try {
            $this->applyWithLead($this->plan($differenceId));
            $db->exec('RELEASE SAVEPOINT difference_refresh');
            return null;
        } catch (Throwable $e) {
            if ($e instanceof \PDOException && in_array((int) ($e->errorInfo[1] ?? 0), [1205, 1213], true)) throw $e;
            $db->exec('ROLLBACK TO SAVEPOINT difference_refresh');
            error_log('[difference-refresh] ' . $differenceId . ' : ' . $e->getMessage());
            return $e instanceof RuntimeException && !$e instanceof \PDOException ? $e->getMessage() : 'Błąd zapisu.';
        }
    }

    /** Drugi odjazd dnia : jego produkty liczą się w dokumencie pierwszego, który trzeba przeliczyć razem z nim. */
    private function applyWithLead(array $plan): void
    {
        $this->applyPlan($plan);
        foreach (array_unique(array_filter([$plan['settled_before'], $plan['settled_in']])) as $lead) $this->applyPlan($this->plan((int) $lead));
    }

    /**
     * Wpłata zapisana albo cofnięta po wysyłce (także częściowa) : dokumenty różnic tej proformy liczą teraz to, co wpłacono.
     * Les écarts déjà réglés dans la file (n_shipping_issue « done ») ne bougent plus. Transaction de l'appelant ouverte.
     */
    public function afterPayment(int $proformaId): void
    {
        try {
            $st = $this->db->prepare("SELECT l.id_diff FROM shipment_log l WHERE l.id_diff > 0
                AND EXISTS (SELECT 1 FROM customer_order o WHERE o.id_wdt = l.id_wdt AND o.id_proforma = ?)
                AND NOT " . RebuildDifferenceProducts::settledCaseSql('l.id_diff'));
            $st->execute([$proformaId]);
            $ids = $st->fetchAll(PDO::FETCH_COLUMN);
        } catch (\PDOException $e) {
            error_log('[difference-refresh] proforma ' . $proformaId . ' : ' . $e->getMessage());
            return;
        }
        foreach ($ids as $id) $this->refresh((int) $id);
    }

    private function summarize(array $plan): array
    {
        $before = array_column($plan['before'], null, 'id_product');
        $retained = 0;
        foreach ($plan['after'] as $row) {
            if (isset($before[$row['id_product']])) {
                $retained++;
                unset($before[$row['id_product']]);
            }
        }
        return ['added' => count($plan['after']) - $retained, 'retained' => $retained,
            'removed' => count($before),
            'unpaid_proformas' => count(array_filter($plan['proformas'],
                static fn($row) => strtolower((string)($row['status'] ?? '')) !== 'paid'))];
    }

    /** Run in a transaction supplied by the caller. Does not modify headers or sources. */
    public function plan(int $differenceId): array
    {
        $db = $this->db;
        $lock = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $read = static function (string $sql, array $args = []) use ($db): array {
            $stmt = $db->prepare($sql);
            $stmt->execute($args);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        };
        $header = $read('SELECT * FROM document_order_shipping_difference WHERE id = ?' . $lock, [$differenceId]);
        if (count($header) !== 1) {
            throw new RuntimeException('Nie znaleziono dokumentu różnic.');
        }
        $links = $read('SELECT * FROM shipment_log WHERE id_diff = ?' . $lock, [$differenceId]);
        if (count($links) !== 1 || (int)$links[0]['id_wdt'] <= 0) {
            throw new RuntimeException('Dokument musi mieć dokładnie jedno powiązanie shipment_log z WDT.');
        }
        $wdtId = (int)$links[0]['id_wdt'];
        $otherLinks = $read('SELECT id_diff FROM shipment_log WHERE id_wdt = ?' . $lock, [$wdtId]);
        if (count($otherLinks) !== 1) {
            throw new RuntimeException('WDT ma niejednoznaczne powiązania z dokumentami różnic.');
        }
        $wdt = $read('SELECT * FROM document_wdt WHERE id = ?' . $lock, [$wdtId]);
        if (count($wdt) !== 1 || (int)$wdt[0]['id_customer'] !== (int)$header[0]['id_customer']
            || (int)$links[0]['id_customer'] !== (int)$header[0]['id_customer']) {
            throw new RuntimeException('Brak WDT lub niezgodność klienta dokumentów.');
        }
        $orders = $read('SELECT * FROM customer_order WHERE id_wdt = ?' . $lock, [$wdtId]);
        $products = new RebuildDifferenceProducts($db);
        if (!$orders && $products->leadDifferenceOfWdt($wdtId) === null) {
            throw new RuntimeException('Brak zamówień przypisanych do WDT; wymagana weryfikacja historycznych powiązań.');
        }
        foreach ($orders as $order) {
            if ((int)$order['id_customer'] !== (int)$header[0]['id_customer']) {
                throw new RuntimeException('Zamówienie przypisane do WDT należy do innego klienta.');
            }
        }
        $proformas = $read('SELECT d.* FROM document_proforma d WHERE EXISTS
            (SELECT 1 FROM customer_order o WHERE o.id_proforma = d.id AND o.id_wdt = ?)' . $lock, [$wdtId]);
        foreach ($proformas as $proforma) {
            if ((int)$proforma['id_customer'] !== (int)$header[0]['id_customer']) {
                throw new RuntimeException('Proforma należy do innego klienta.');
            }
            $items = $read('SELECT * FROM document_proforma_product WHERE id_proforma = ?' . $lock, [$proforma['id']]);
            if (strtolower((string)($proforma['status'] ?? '')) === 'paid' && !$items) {
                throw new RuntimeException('Opłacona proforma nie ma pozycji.');
            }
        }
        $read('SELECT * FROM document_wdt_product WHERE id_document_wdt = ?' . $lock, [$wdtId]);
        $before = $read('SELECT * FROM document_order_shipping_difference_products
            WHERE id_document_order_shipping_difference = ? ORDER BY id_product' . $lock, [$differenceId]);
        $seen = [];
        foreach ($before as $row) {
            if (isset($seen[$row['id_product']])) {
                throw new RuntimeException('Istnieją zduplikowane pozycje produktu; wymagana ręczna weryfikacja.');
            }
            $seen[$row['id_product']] = $row;
        }
        $settledBefore = $products->settlementOf($differenceId)['settled_in'];
        (new DifferenceSettlementService($products))->storeForWdt($differenceId, $wdtId);
        $after = [];
        foreach ($products->calculated as $row) {
            if ((int)$row['id_product'] <= 0 || $row['price_during_ordering'] === null
                || $row['price_during_invoicing'] === null || $row['ordered_total_amount'] === null
                || $row['invoiced_total_amount'] === null) {
                throw new RuntimeException('Nieprawidłowy produkt, brak kwoty lub zerowa suma ilości w źródłach.');
            }
            $row['difference_reason'] = $seen[$row['id_product']]['difference_reason'] ?? null;
            $after[] = $row;
        }
        return ['difference_id' => $differenceId, 'wdt_id' => $wdtId, 'currency' => $wdt[0]['currency'] ?? '',
            'header' => $header[0], 'orders' => $orders, 'proformas' => $proformas,
            'before' => $before, 'after' => $after,
            'received' => $products->received, 'settled_in' => $products->settledIn, 'settled_before' => $settledBefore];
    }

    public function applyPlan(array $plan): void
    {
        $db = $this->db;
        (new RebuildDifferenceProducts($db))->saveSettlement($plan['difference_id'], $plan['received'], $plan['settled_in']);
        $existing = [];
        foreach ($plan['before'] as $row) {
            $existing[$row['id_product']] = $row;
        }
        foreach ($plan['after'] as $row) {
            $productId = $row['id_product'];
            // Preserve the existing row ID and manual reason for retained products.
            unset($row['difference_reason']);
            $columns = array_keys($row);
            if (isset($existing[$productId])) {
                unset($row['id_product']);
                $sets = array_map(static fn($c) => "$c = ?", array_keys($row));
                $stmt = $db->prepare('UPDATE document_order_shipping_difference_products SET '
                    . implode(', ', $sets) . ' WHERE id_document_order_shipping_difference = ? AND id_product = ?');
                $stmt->execute([...array_values($row), $plan['difference_id'], $productId]);
                unset($existing[$productId]);
            } else {
                $stmt = $db->prepare('INSERT INTO document_order_shipping_difference_products ('
                    . implode(', ', $columns) . ', id_document_order_shipping_difference) VALUES ('
                    . implode(', ', array_fill(0, count($columns) + 1, '?')) . ')');
                $stmt->execute([...array_values($row), $plan['difference_id']]);
            }
        }
        foreach ($existing as $productId => $row) {
            $stmt = $db->prepare('DELETE FROM document_order_shipping_difference_products
                WHERE id_document_order_shipping_difference = ? AND id_product = ?');
            $stmt->execute([$plan['difference_id'], $productId]);
        }
    }


}

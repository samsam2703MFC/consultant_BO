<?php
namespace App\Repositories\Document\Wdt;

use App\Core\Helpers\BaseRepository;
use App\Domain\Client\Order\CustomerOrderStatus;
use App\Exceptions\CustomException;
use App\Repositories\Document\ProductCnCode;
use App\Repositories\Shipping\PaletDeliveryRepository;

/**
 * ShipmentLogModel class
 */
class WDTProductRepository extends BaseRepository
{

    protected string $table = 'document_wdt_product';

    protected $allowedColumns = [
        'id_document_wdt',
        'id_palette',
        'id_product',
        'name',
        'code',
        'quantity',
        'price_carton',
        'total_net',
        'total_tva',
        'price_brut',
        'tva_perc',
        'weight_carton',
        'weight_carton_total',
        'ppc',
        'price_per_piece'
    ];

    /** Une commande de ce WDT est reçue par la boutique (statut 6, date de réception ou réception commencée). */
    public function isReceivedByShop(int $idWdt): bool
    {
        $q = $this->db->prepare('SELECT id FROM customer_order WHERE id_wdt=? AND (status=6 OR franchise_delivered_at IS NOT NULL OR franchise_receipt_locked=1) LIMIT 1');
        $q->execute([$idWdt]);
        return $q->fetchColumn() !== false;
    }

    /**
     * Sklep zna inne ceny niż WDT : ostatnie dane dostawy (wysłane albo w kolejce) mają stare ceny. Zwraca zamówienie, z którego
     * wysyła się nową wersję (« Wyślij ponownie dane z WDT »), albo null ; także wtedy, gdy nowej wersji nie da się już wysłać.
     */
    public function orderWithOldShopPrices(int $idWdt): ?int
    {
        $q = $this->db->prepare('SELECT s.id_order, s.payload_json, o.status, o.shipment_key FROM webhook_outbox_shipments s JOIN customer_order o ON o.id = s.id_order
            WHERE o.id_wdt = ? ORDER BY s.id DESC LIMIT 1');
        $q->execute([$idWdt]);
        $last = $q->fetch(\PDO::FETCH_ASSOC);
        // Zrealizowane : nowa wersja tylko dla dostawy z kluczem (InTransitPusher::assertOpen).
        if ($last && (int) $last['status'] !== CustomerOrderStatus::IN_TRANSIT && !((int) $last['status'] === CustomerOrderStatus::COMPLETED && $last['shipment_key'])) return null;
        $products = $last ? (json_decode((string) $last['payload_json'], true)['products'] ?? null) : null;
        if (!is_array($products)) return null;
        $prices = static function (array $rows, string $sku, string $price): array {
            // Suma kartonów na produkt i cenę : starsze wiadomości mają jeden wiersz na produkt, WDT jeden na paletę.
            $out = [];
            foreach ($rows as $r) {
                $key = (int) ($r[$sku] ?? 0) . '|' . number_format((float) ($r[$price] ?? 0), 2, '.', '');
                $out[$key] = ($out[$key] ?? 0) + (int) ($r['quantity'] ?? 0);
            }
            ksort($out);
            return $out;
        };
        return $prices($products, 'sku', 'price_net') === $prices($this->getShipmentRows($idWdt), 'id_product', 'price_carton') ? null : (int) $last['id_order'];
    }

    /** Modification des lignes seulement avant la réception par la boutique (commandes du WDT verrouillées pendant l'écriture). */
    private function editBeforeReceipt(int $idWdt, callable $edit): mixed
    {
        $own = !$this->db->inTransaction();
        if ($own) $this->db->beginTransaction();
        try {
            $q = $this->db->prepare('SELECT status,franchise_delivered_at,franchise_receipt_locked FROM customer_order WHERE id_wdt=? FOR UPDATE');
            $q->execute([$idWdt]);
            foreach ($q->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                if ((int) $row['status'] === 6 || !empty($row['franchise_delivered_at']) || !empty($row['franchise_receipt_locked'])) {
                    throw new CustomException('ORDER_ALREADY_DELIVERED', 'errors', 409);
                }
            }
            $result = $edit();
            if ($own) $this->db->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($own && $this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Produkty, które na WDT miałyby cenę 0 (cena klienta 0 albo brak ceny klienta i standardowej), bez produktów z zamówień
     * darmowych. $rows : selectForStandardShipping. @param list<int> $orderIds zamówienia tej wysyłki @return list<string> nazwy
     */
    public function zeroPriced(array $rows, array $orderIds): array
    {
        $zero = [];
        foreach ($rows as $row) if ((float) $row['price_carton'] <= 0) $zero[(int) $row['id_product']] = (string) $row['name'];
        if ($zero === []) return [];
        $free = $this->db->query('SELECT DISTINCT cop.id_product FROM customer_order co JOIN customer_order_product cop ON cop.id_order = co.id
            WHERE co.is_freebie = 1 AND co.id IN (' . PaletDeliveryRepository::idList($orderIds) . ')')->fetchAll(\PDO::FETCH_COLUMN);
        $names = array_values(array_diff_key($zero, array_flip($free)));
        sort($names);
        return $names;
    }

    public function getProductsByIdWdt($id)
    {
        $sql = "SELECT
                                     wdtp.id_product,
                                     wdtp.name,
                                     SUM(wdtp.quantity) as quantity,
                                     wdtp.price_carton,
                                     SUM(wdtp.total_net) as total_net,
                                     (SELECT IFNULL(MAX(fpcp.price), fp.standard_price) FROM final_product_customer_price fpcp
                                      WHERE fpcp.id_customer = wdt.id_customer AND fpcp.id_final_product = wdtp.id_product) as suggested_price
                FROM document_wdt_product wdtp
                INNER JOIN document_wdt wdt
                    ON wdtp.id_document_wdt = wdt.id

                INNER JOIN final_product fp
                    ON wdtp.id_product = fp.id

                WHERE id_document_wdt = :id_document_wdt
                GROUP BY wdtp.id_product, wdtp.name, wdtp.price_carton, wdt.id_customer, fp.standard_price
                ORDER BY wdtp.name, wdtp.price_carton";
        return $this->query($sql, ['id_document_wdt' => $id]);
    }

    public function getByIdWdt($id)
    {
        $sql = "SELECT * FROM document_wdt_product WHERE id_document_wdt = :id_document_wdt";
        return $this->query($sql, ['id_document_wdt' => $id]);
    }

    /** Lignes du WDT pour le message à la boutique : sans regroupement (même produit à deux prix, gratis), palette comprise. */
    public function getShipmentRows(int $idWdt): array
    {
        return $this->query('SELECT id_palette,id_product,name,quantity,ppc,price_carton FROM document_wdt_product WHERE id_document_wdt=:id ORDER BY id_palette,id_product,price_carton,ppc,name,quantity'
            . ($this->db->inTransaction() ? ' FOR UPDATE' : ''), ['id' => $idWdt]) ?: [];
    }

    public function getGroupedByProducts($idWdt)
    {
        $sql = "SELECT 
                    id_product,
                    name,
                    SUM(quantity) as quantity,
                    price_carton,
                    SUM(total_net) as total_net,
                    SUM(total_tva) as total_tva,
                    price_brut,
                    tva_perc,
                    weight_carton,
                    SUM(weight_carton_total) as weight_carton_total,
                    ppc,
                    price_per_piece
                FROM document_wdt_product
                WHERE id_document_wdt = :id_document_wdt
                GROUP BY id_product, price_carton
                ORDER BY name";
        return $this->query($sql, ['id_document_wdt' => $idWdt]);
    }

    /** Cena kartonu z formularza : liczba od 0 do 99 999,99, zaokrąglona do groszy. */
    public static function price(mixed $value): string
    {
        $text = is_string($value) || is_int($value) || is_float($value) ? str_replace([' ', "\u{00A0}", ','], ['', '', '.'], (string) $value) : '';
        if (!preg_match('/^\d{1,5}(\.\d+)?$/', $text)) throw new CustomException('Wpisz cenę kartonu jako liczbę, na przykład 12,50.', 'errors', 422);
        return number_format(round((float) $text, 2), 2, '.', '');
    }

    /**
     * Nowa cena kartonu : wartość pozycji, cena sztuki, suma dokumentu i dokument różnic w jednej transakcji. Tylko pozycje
     * w cenie $oldPrice (null = wszystkie pozycje produktu). $assertOpen : odmowa, gdy KSeF ma już dokument.
     * @param callable(int): ?string $refreshDifference @return array{total_net: string, warning: ?string}
     */
    public function updatePrice(int $idWdt, int $idProduct, string $price, ?string $oldPrice, callable $assertOpen, callable $refreshDifference): array
    {
        return $this->editBeforeReceipt($idWdt, function () use ($idWdt, $idProduct, $price, $oldPrice, $assertOpen, $refreshDifference): array {
            $q = $this->db->prepare('SELECT id FROM ksef_submission WHERE id_document_wdt = ? FOR UPDATE');
            $q->execute([$idWdt]);
            $assertOpen();
            $where = 'WHERE id_document_wdt = ? AND id_product = ?' . ($oldPrice !== null ? ' AND price_carton = ?' : '');
            $args = array_merge([$idWdt, $idProduct], $oldPrice !== null ? [$oldPrice] : []);
            $found = $this->db->prepare("SELECT id FROM document_wdt_product {$where} FOR UPDATE");
            $found->execute($args);
            if (!$found->fetchColumn()) throw new CustomException('Tej pozycji nie ma już w tej cenie. Odśwież stronę i spróbuj ponownie.', 'errors', 409);
            $this->db->prepare("UPDATE document_wdt_product SET price_carton = ?, total_net = quantity * ?, price_per_piece = CASE WHEN ppc > 0 THEN ROUND(? / ppc, 2) ELSE 0 END,
                price_brut = CASE WHEN price_brut > 0 THEN ? ELSE price_brut END {$where}")->execute(array_merge([$price, $price, $price, $price], $args));
            $total = $this->totalNet($idWdt);
            $this->db->prepare('UPDATE document_wdt SET total_net = ? WHERE id = ?')->execute([$total, $idWdt]);
            // XML przygotowany przed zmianą nie może już wyjść : następna wysyłka buduje go od nowa.
            $this->db->prepare("UPDATE ksef_submission SET status = 'failed', error_code = NULL, error_message = 'Cena zmieniona przed wysyłką. Wyślij fakturę ponownie.' WHERE id_document_wdt = ? AND status = 'ready'")->execute([$idWdt]);
            $q = $this->db->prepare('SELECT id_diff FROM shipment_log WHERE id_wdt = ? AND id_diff > 0');
            $q->execute([$idWdt]);
            $reason = null;
            foreach ($q->fetchAll(\PDO::FETCH_COLUMN) as $id) $reason = $refreshDifference((int) $id) ?? $reason;
            return ['total_net' => $total, 'warning' => $reason === null ? null : 'Dokument różnic nie został przeliczony : ' . $reason];
        });
    }

    /** Pozycje WDT z palet wysyłki (PaletDeliveryRepository::lockReady), w cenach z kartoteki klienta ; ceny sklepu dochodzą potem (ShipmentPrices). */
    public function selectForStandardShipping(int $customerId, array $palletIds): array
    {
        $sql = "SELECT 
                        pd.id_palet as id_palette,
                        cs.id_product as id_product,
                        fp.name as name,
                        " . ProductCnCode::sql('fp.id') . " as code,
                        COUNT(cs.id_product) as quantity,
                        IFNULL(fpcp.price, fp.standard_price) as price_carton,
                        ((IFNULL(fpcp.price, fp.standard_price)) * COUNT(cs.id_product)) as total_net,
                        0 as total_tva,
                        0 as price_brut,
                        0 as tva_perc,
                        ((fp.weight * fp.ppc)/1000) as weight_carton,
                        (COUNT(cs.id_product)*((fp.weight*fp.ppc)/1000)) as weight_carton_total,
                        fp.ppc as ppc,
                        TRUNCATE((IFNULL(fpcp.price, fp.standard_price)/fp.ppc),2) as price_per_piece
                    FROM palets_delivery pd
                    INNER JOIN carton_pallet_connection cpc
                    ON pd.id_palet = cpc.id_palet
                    INNER JOIN carton_stock cs
                    ON cpc.id_carton = cs.id_carton
                    INNER JOIN final_product fp
                    ON cs.id_product = fp.id
                    LEFT JOIN (SELECT * FROM final_product_customer_price WHERE id_customer = :id_customer_price) fpcp
                    ON fp.id = fpcp.id_final_product
                    WHERE pd.id_palet IN (" . PaletDeliveryRepository::idList($palletIds) . ") AND " . PaletDeliveryRepository::LAST_PALLET . "
                    GROUP BY pd.id_palet, fp.id
                    ORDER BY pd.id_palet, fp.name" . ($this->db->inTransaction() ? ' LOCK IN SHARE MODE' : '');
        $rows = $this->query($sql, ['id_customer_price' => $customerId]);
        if (!is_array($rows)) throw new CustomException('SELECT_WDT_PRODUCTS_FAILED', 'errors', 500);
        return $rows;
    }

    /** Suma pozycji = kwota dokumentu. */
    public function totalNet(int $idWdt): string
    {
        $st = $this->db->prepare('SELECT COALESCE(SUM(total_net), 0) FROM document_wdt_product WHERE id_document_wdt = ?');
        $st->execute([$idWdt]);
        return number_format((float) $st->fetchColumn(), 2, '.', '');
    }
}

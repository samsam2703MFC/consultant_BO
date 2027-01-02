<?php
declare(strict_types=1);

namespace App\Repositories\Shipping;

use App\Repositories\Workshop\WorkshopRepository;

/**
 * Palety i faktury : tylko odczyt. Palety z ich dniem i klientem (palets_delivery), pozycje WDT z numerem palety
 * (document_wdt_product.id_palette, 0 = bez palety), stan KSeF, dokumenty zastąpione (n_wdt_superseded) i zeskanowane kartony.
 * Karton liczy się na swojej ostatniej palecie (carton_pallet_connection, największy id_key), jak w « Stany i palety ».
 * Daty WDT czytane jako tekst : w cohabitation te kolumny są jeszcze tekstem (migracja 077 czeka).
 */
final class PalletInvoiceRepository extends WorkshopRepository
{
    protected string $table = 'palets_delivery';

    /** Dzień WDT : wysyłki, a gdy go brak (pusty albo 0000-00-00), wystawienia. */
    private const WDT_DAY = "COALESCE(NULLIF(NULLIF(LEFT(CAST(w.shipping_date AS CHAR), 10), ''), '0000-00-00'), LEFT(CAST(w.established_date AS CHAR), 10))";
    private const CUSTOMER = "COALESCE(NULLIF(TRIM(cu.company), ''), TRIM(CONCAT(COALESCE(cu.name, ''), ' ', COALESCE(cu.surname, ''))))";
    private const CHUNK = 1000;

    /** @return list<string> miesiące z paletami (RRRR-MM), od najnowszego */
    public function months(): array
    {
        return array_column($this->all("SELECT DISTINCT DATE_FORMAT(delivery_date, '%Y-%m') AS m FROM palets_delivery WHERE delivery_date >= '2000-01-01' ORDER BY m DESC"), 'm');
    }

    /** Dzień ostatniej wysłanej palety : ten miesiąc otwiera się na początku. */
    public function lastShipped(string $today): ?string
    {
        return $this->all('SELECT MAX(delivery_date) AS d FROM palets_delivery WHERE status = 3 AND delivery_date <= ?', [$today])[0]['d'] ?? null;
    }

    /** Numery palet z tego okresu, także palety usunięte z ERP, które zostały na fakturze. @return list<int> */
    public function idsBetween(string $from, string $to): array
    {
        return $this->ids("SELECT id_palet AS id FROM palets_delivery WHERE delivery_date BETWEEN ? AND ?
            UNION SELECT p.id_palette FROM document_wdt w JOIN document_wdt_product p ON p.id_document_wdt = w.id
                LEFT JOIN palets_delivery pd ON pd.id_palet = p.id_palette
                WHERE " . self::WDT_DAY . " BETWEEN ? AND ? AND p.id_palette > 0 AND pd.id_palet IS NULL", [$from, $to, $from, $to]);
    }

    /** Paleta o tym numerze i palety z faktur o tym numerze (końcówka wystarczy : 3859 znajdzie 20263859), ze wszystkich miesięcy. @return list<int> */
    public function idsByNumber(?int $pallet, string $document): array
    {
        $ids = $pallet === null ? [] : $this->ids('SELECT id_palet AS id FROM palets_delivery WHERE id_palet = ?
            UNION SELECT id_palette FROM document_wdt_product WHERE id_palette = ? AND id_palette > 0', [$pallet, $pallet]);
        if (mb_strlen($document) < 3) return $ids;
        return array_values(array_unique([...$ids, ...$this->ids("SELECT DISTINCT p.id_palette AS id FROM document_wdt w JOIN document_wdt_product p ON p.id_document_wdt = w.id
            WHERE w.doc_num LIKE ? ESCAPE '|' AND p.id_palette > 0", ['%' . str_replace(['|', '%', '_'], ['||', '|%', '|_'], $document)])]));
    }

    /** Palety klienta z tego okresu : przygotowane dla niego albo policzone na jego fakturze (raport roczny). @return list<int> */
    public function idsOfCustomer(int $customer, string $from, string $to): array
    {
        return $this->ids("SELECT id_palet AS id FROM palets_delivery WHERE id_customer = ? AND delivery_date BETWEEN ? AND ?
            UNION SELECT p.id_palette FROM document_wdt w JOIN document_wdt_product p ON p.id_document_wdt = w.id
                LEFT JOIN palets_delivery pd ON pd.id_palet = p.id_palette
                WHERE w.id_customer = ? AND p.id_palette > 0
                AND COALESCE(CAST(pd.delivery_date AS CHAR), " . self::WDT_DAY . ") BETWEEN ? AND ?", [$customer, $from, $to, $customer, $from, $to]);
    }

    /** @return array<int, array> paleta → dzień, stan, klient (palety usuniętej z ERP tu nie ma) */
    public function pallets(array $ids): array
    {
        $out = [];
        foreach ($this->chunks($ids, 'SELECT pd.id_palet, pd.delivery_date, pd.status, pd.id_customer, ' . self::CUSTOMER . ' AS customer
            FROM palets_delivery pd LEFT JOIN customer cu ON cu.id = pd.id_customer WHERE pd.id_palet IN (%s)') as $r) $out[(int) $r['id_palet']] = $r;
        return $out;
    }

    /** Pozycje WDT z tych palet, jedna na (paleta, dokument, produkt), z odbiorcą wydrukowanym na fakturze. @return list<array> */
    public function lines(array $ids): array
    {
        return $this->chunks($ids, "SELECT p.id_palette AS id_palet, w.id AS id_wdt, w.doc_num, w.id_customer, COALESCE(NULLIF(TRIM(MAX(w.consignee_name)), ''), MAX(" . self::CUSTOMER . ")) AS customer,
                LEFT(CAST(w.established_date AS CHAR), 10) AS established_date, MAX(" . self::WDT_DAY . ") AS day, (SELECT MIN(sl.insert_timestamp) FROM shipment_log sl WHERE sl.id_wdt = w.id) AS created_at,
                MAX(ks.status) AS ksef_status, MAX(ks.environment) AS ksef_environment, MAX(ks.ksef_number) AS ksef_number, MAX(w.currency) AS currency,
                p.id_product, MAX(CAST(p.name AS CHAR(255))) AS product, SUM(p.quantity) AS cartons, SUM(p.quantity * p.price_carton) AS net
            FROM document_wdt_product p JOIN document_wdt w ON w.id = p.id_document_wdt
            LEFT JOIN customer cu ON cu.id = w.id_customer
            LEFT JOIN ksef_submission ks ON ks.id_document_wdt = w.id
            WHERE p.id_palette IN (%s)
            GROUP BY p.id_palette, w.id, w.doc_num, w.id_customer, w.established_date, p.id_product
            ORDER BY p.id_palette, w.id, product");
    }

    /** Kartony, które są teraz na tych paletach. @return list<array> */
    public function cartons(array $ids): array
    {
        return $this->chunks($ids, "SELECT c.id_palet, cs.id_product, MAX(fp.name) AS product, COUNT(DISTINCT c.id_carton) AS cartons
            FROM carton_pallet_connection c
            JOIN carton_stock cs ON cs.id_carton = c.id_carton
            LEFT JOIN final_product fp ON fp.id = cs.id_product
            WHERE c.id_palet IN (%s) AND c.id_key = (SELECT MAX(x.id_key) FROM carton_pallet_connection x WHERE x.id_carton = c.id_carton)
            GROUP BY c.id_palet, cs.id_product ORDER BY c.id_palet, product");
    }

    /** Te same kartony zeskanowane też na innej palecie (wcześniej albo później) ; there : ile z nich jest tam teraz. @return list<array> */
    public function rescanned(array $ids): array
    {
        return $this->chunks($ids, 'SELECT c.id_palet, o.id_palet AS other, cs.id_product, COUNT(DISTINCT c.id_carton) AS cartons,
                COUNT(DISTINCT CASE WHEN o.id_key = (SELECT MAX(x.id_key) FROM carton_pallet_connection x WHERE x.id_carton = o.id_carton) THEN o.id_carton END) AS there
            FROM carton_pallet_connection c
            JOIN carton_pallet_connection o ON o.id_carton = c.id_carton AND o.id_palet <> c.id_palet
            JOIN carton_stock cs ON cs.id_carton = c.id_carton
            WHERE c.id_palet IN (%s)
            GROUP BY c.id_palet, o.id_palet, cs.id_product');
    }

    /** @return array<int, int> zastąpiona WDT → nowa */
    public function replacements(): array
    {
        return array_map('intval', array_column($this->all('SELECT id_document_wdt, superseded_by FROM n_wdt_superseded'), 'superseded_by', 'id_document_wdt'));
    }

    /**
     * WDT z numerem KSeF innej faktury (przed kontrolą duplikatów druga faktura dostawała numer pierwszej) : w KSeF jej nie ma.
     * @return list<array{id:int, holder_id:int, holder:string, holder_date:?string}>
     */
    public function borrowedKsefNumbers(): array
    {
        return $this->all("SELECT k.id_document_wdt AS id, w.id AS holder_id, w.doc_num AS holder, LEFT(CAST(w.established_date AS CHAR), 10) AS holder_date
            FROM (SELECT ksef_number, MIN(id) AS first_id FROM ksef_submission WHERE status = 'accepted' AND environment = 'production' AND ksef_number <> '' GROUP BY ksef_number HAVING COUNT(*) > 1) f
            JOIN ksef_submission k ON k.ksef_number = f.ksef_number AND k.id <> f.first_id AND k.status = 'accepted' AND k.environment = 'production'
            JOIN ksef_submission h ON h.id = f.first_id
            JOIN document_wdt w ON w.id = h.id_document_wdt");
    }

    public function customerName(int $id): ?string
    {
        return $this->all('SELECT ' . self::CUSTOMER . ' AS name FROM customer cu WHERE cu.id = ?', [$id])[0]['name'] ?? null;
    }

    /** @return list<int> */
    private function ids(string $sql, array $params): array
    {
        return array_map('intval', array_column($this->all($sql, $params), 'id'));
    }

    private function chunks(array $ids, string $sql): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique(array_map('intval', $ids))), self::CHUNK) as $part) {
            array_push($out, ...$this->all(sprintf($sql, implode(',', $part))));
        }
        return $out;
    }
}

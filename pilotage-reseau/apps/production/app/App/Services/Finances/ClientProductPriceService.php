<?php

namespace App\Services\Finances;

use App\Core\TransactionManager;
use App\Exceptions\CustomException;
use App\Repositories\Client\ClientRepository;
use App\Repositories\Product\Price\FinalProductCustomerPriceRepository;

class ClientProductPriceService
{
    private FinalProductCustomerPriceRepository $finalProductCustomerPriceRepository;
    private TransactionManager $transactionManager;
    private ClientRepository $clientRepository;

    public function __construct(
        FinalProductCustomerPriceRepository $finalProductCustomerPriceRepository,
        TransactionManager                  $transactionManager,
        ClientRepository                    $clientRepository
    )
    {
        $this->finalProductCustomerPriceRepository = $finalProductCustomerPriceRepository;
        $this->transactionManager = $transactionManager;
        $this->clientRepository = $clientRepository;
    }

    public function getProductPriceByCustomer($id)
    {
        return $this->finalProductCustomerPriceRepository->getProductPriceByCustomer($id);
    }

    public function getActiveByClient($clientId)
    {
        return $this->finalProductCustomerPriceRepository->getActiveByClient($clientId);
    }

    public function selectProductPriceArrByCustomer($idClient)
    {
        return $this->finalProductCustomerPriceRepository->selectProductPriceArrByCustomer($idClient);
    }

    /** Kod odmowy, po której ekran pyta o potwierdzenie ceny 0. */
    public const ZERO_PRICE = 428;

    /** Nowa cena klienta. Cena 0 tylko z confirm_zero : trafia wprost na zamówienia i WDT. */
    public function updateForClient($idClient, $idProduct, $data)
    {
        $raw = is_scalar($data['price'] ?? null) ? str_replace([' ', "\u{00A0}", ','], ['', '', '.'], trim((string) $data['price'])) : '';
        if (!is_numeric($raw) || (float) $raw < 0 || (float) $raw > 99999999.99) {
            throw new CustomException('Podaj cenę : liczba większa od 0, np. 12,50.', 'errors', 422);
        }
        $price = number_format((float) $raw, 2, '.', '');
        if ((float) $price == 0.0 && empty($data['confirm_zero'])) {
            throw new CustomException('Cena 0 : produkt będzie bezpłatny na zamówieniach tego klienta, a WDT z ceną 0 powstanie tylko dla zamówienia darmowego. Zapisać cenę 0?', 'errors', self::ZERO_PRICE);
        }
        return $this->transactionManager->execute(function () use ($idClient, $idProduct, $price) {

            $exist = $this->finalProductCustomerPriceRepository->first(['id_customer' => $idClient, 'id_final_product' => $idProduct]);
            if (!$exist) {
                $res = $this->finalProductCustomerPriceRepository->insert(['id_customer' => $idClient, 'id_final_product' => $idProduct, 'price' => $price, 'available' => 0]);
            } else {
                $res = $this->finalProductCustomerPriceRepository->updatePrice($idClient, $idProduct, $price);
            }
            // 0 zmienionych wierszy = ta sama cena ; false = błąd bazy.
            if ($res === false) throw new CustomException('Nie udało się zapisać ceny. Spróbuj ponownie.', 'errors', 500);

            return $res;
        });
    }

    /**
     * Produkt włączony albo wyłączony u klienta. Bez ceny klienta zapisujemy cenę standardową : cena 0 z przełącznika
     * wystawiała następny WDT na 0,00. @return array{price: float} cena obowiązująca po zmianie
     */
    public function updateAvailable($idClient, $idProduct, $data)
    {
        if (!in_array($data['available'] ?? null, [0, 1, '0', '1', true, false], true)) throw new CustomException('Podaj, czy produkt ma być włączony.', 'errors', 422);
        $available = (int) $data['available'];
        return $this->transactionManager->execute(function () use ($idClient, $idProduct, $data, $available) {

            $exist = $this->finalProductCustomerPriceRepository->first(['id_customer' => $idClient, 'id_final_product' => $idProduct]);
            $price = $exist ? (float) $exist['price'] : $this->finalProductCustomerPriceRepository->standardPrice((int) $idProduct);
            if ($price === null) throw new CustomException('Nie znaleziono produktu.', 'errors', 404);
            if ($available === 1 && round($price, 2) <= 0.0 && empty($data['confirm_zero'])) {
                throw new CustomException(($exist ? 'Cena klienta wynosi 0' : 'Produkt nie ma ceny klienta ani ceny standardowej')
                    . ' : WDT z ceną 0 powstanie tylko dla zamówienia darmowego. Najpierw wpisz cenę albo potwierdź włączenie z ceną 0.', 'errors', self::ZERO_PRICE);
            }
            if (!$exist) {
                $res = $this->finalProductCustomerPriceRepository->insert([
                    'id_customer' => $idClient,
                    'id_final_product' => $idProduct,
                    'price' => number_format($price, 2, '.', ''),
                    'available' => $available]);
            } else {
                $res = $this->finalProductCustomerPriceRepository->updateAvailable($idClient, $idProduct, $available);
            }
            if ($res === false) throw new CustomException('Nie udało się zapisać zmiany. Spróbuj ponownie.', 'errors', 500);

            return ['price' => $price];
        });
    }

    public function getByClientAndProduct($idClient, $idProduct)
    {
        $res = $this->finalProductCustomerPriceRepository->getByClientAndProduct($idClient, $idProduct);
        if (!$res) {
            throw new CustomException("PRODUCT_PRICE_NOT_FOUND", 'errors', 404);
        }

        return $res[0];
    }

    public function getByClientAndProductCSV($idClient)
    {
        $client = $this->clientRepository->first(['id' => $idClient]);
        if (!$client) {
            throw new CustomException("CLIENT_NOT_FOUND", 'errors', 404);
        }


        $priceList = $this->finalProductCustomerPriceRepository->selectProductPriceArrByCustomer($idClient);
        if (!$priceList) {
            throw new CustomException("PRODUCT_PRICE_NOT_FOUND", 'errors', 404);
        }

        // Data wystawienia cennika
        $issuedAt = date('Y-m-d H:i');

        $headers = [
            "sku",
            "product_name",
            "gross_price",
            "net_price",
            "pack_quantity_in_base_unit"
        ];

        $output = fopen('php://temp', 'r+');

        // Wiersz informacyjny o dacie
        fputcsv($output, [ "meta_key", "meta_value"], ';');
        fputcsv($output, ["client_uid", $client['franchisee_uid']], ";");
        fputcsv($output, ["generated_at", $issuedAt], ";");
        fputcsv($output, ["currency", "EUR"], ";");
        fputcsv($output, [], ";");

        // Nagłówki kolumn
        fputcsv($output, $headers, ';');

        // Dane produktów
        foreach ($priceList as $row) {
            if ($row['is_available'] == 0 || $row['price'] == 0) continue;

            fputcsv($output, [
                $row['id'],
                $row['name'],
                $row['price'],
                $row['price'],
                $row['pieces_per_carton']
            ], ';');
        }

        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);

        // Data w nazwie pliku
        $safeCompany = preg_replace('/[^a-zA-Z0-9_-]/', '_', $client['company']);
        $filename = "price_list_{$safeCompany}_" . date('Ymd') . ".csv";

        return [
            'file_string' => $csv,
            'filename' => $filename
        ];
    }

    /**
     * Generate price list for client in JSON format
     * Includes full client data (with franchisee_uid), export timestamp, and products
     */
    public function getByClientAndProductJSON($idClient): array
    {
        $client = $this->clientRepository->first(['id' => $idClient]);
        if (!$client) {
            throw new CustomException("CLIENT_NOT_FOUND", 'errors', 404);
        }

        $priceList = $this->finalProductCustomerPriceRepository->selectProductPriceArrByCustomer($idClient);
        if (!$priceList) {
            throw new CustomException("PRODUCT_PRICE_NOT_FOUND", 'errors', 404);
        }

        // Przygotuj produkty (tylko dostępne i z ceną > 0)
        $products = [];
        foreach ($priceList as $row) {
            if ($row['is_available'] == 0 || $row['price'] == 0) continue;

            $products[] = [
                'sku' => $row['id'],
                'product_name' => $row['name'],
                'gross_price' => (float)$row['price'],
                'net_price' => (float)$row['price'],
                'pack_quantity_in_base_unit' => (int)$row['pieces_per_carton'],
                'is_available' => (int)$row['is_available']
            ];
        }

        // Data i godzina exportu
        $exportedAt = date('Y-m-d H:i:s');

        // Przygotuj pełne dane klienta
        $clientData = [
            'id' => (int)$client['id'],
            'company' => $client['company'] ?? '',
            'franchisee_uid' => $client['franchisee_uid'] ?? null,
            'franchisee_code' => $client['franchisee_code'] ?? null,
            'franchise_network_id' => $client['franchise_network_id'] ? (int)$client['franchise_network_id'] : null,
            'name' => $client['name'] ?? '',
            'surname' => $client['surname'] ?? '',
            'tax_number' => $client['tax_number'] ?? '',
            'email_head' => $client['email_head'] ?? '',
            'phone_head' => $client['phone_head'] ?? '',
            'default_currency' => $client['default_currency'] ?? 'EUR',
            'active' => (int)($client['active'] ?? 1)
        ];

        // Struktura JSON
        $jsonData = [
            'meta' => [
                'generated_at' => $exportedAt,
                'currency' => $client['default_currency'] ?? 'EUR',
                'products_count' => count($products)
            ],
            'client' => $clientData,
            'products' => $products
        ];

        return $jsonData;
    }
}


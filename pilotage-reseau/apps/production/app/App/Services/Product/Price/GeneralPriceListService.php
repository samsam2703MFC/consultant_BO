<?php

namespace App\Services\Product\Price;

use App\Exceptions\CustomException;
use App\Repositories\Client\ClientRepository;
use App\Services\Client\PriceList\ExternalPriceListService;
use App\Services\Product\ProductService;

/** Dane do pliku cennika ogólnego : ceny standardowe ERP albo ceny netto obowiązujące dziś w sklepie wybranego klienta. */
class GeneralPriceListService
{
    public function __construct(
        private ClientRepository $clients,
        private ProductService $products,
        private ExternalPriceListService $external
    ) {}

    /** @return array<int, string> aktywni klienci ze skonfigurowanym połączeniem ze sklepem (id => nazwa) */
    public function clientOptions(): array
    {
        $options = [];
        foreach ($this->clients->getActive() as $client) {
            $credentials = json_decode($client['credentials'] ?? '', true);
            if (empty($client['franchisee_uid'])
                || !filter_var($credentials['webhooks_base_url'] ?? '', FILTER_VALIDATE_URL)
                || !preg_match('/^[a-f0-9]{64}$/i', $credentials['secret'] ?? '')) {
                continue;
            }
            $name = trim($client['company'] ?? '') ?: trim(($client['name'] ?? '') . ' ' . ($client['surname'] ?? ''));
            $options[$client['id']] = $name . ' (#' . $client['id'] . ')';
        }
        return $options;
    }

    public function forExport(?string $clientId, bool $includeInactive, bool $includeZero): array
    {
        if ($clientId === null || $clientId === '') {
            return $this->products->getFiltered($includeInactive, $includeZero);
        }
        if (!isset($this->clientOptions()[$clientId])) {
            throw new \InvalidArgumentException('Wybierz aktywnego klienta z działającą integracją.');
        }

        try {
            $items = $this->external->getPriceListForClientByDate((int)$clientId, date('Y-m-d'));
        } catch (CustomException $e) {
            throw new \RuntimeException('Nie udało się pobrać cennika klienta. Sprawdź integrację i spróbuj ponownie.', 502, $e);
        }
        if (!$items) {
            throw new \RuntimeException('Nie otrzymano cennika klienta. Sprawdź połączenie z franczyzą.', 502);
        }

        $prices = [];
        foreach ($items as $item) {
            // Sklep zwraca też pozycje bez obowiązującej ceny, z zerem : to nie jest cena.
            if (!$item->getValidFrom() || !is_numeric($item->getPriceNet()) || $item->getPriceNet() < 0) {
                continue;
            }
            $sku = $item->getSku();
            $price = [(float)$item->getPriceNet(), (int)$item->getIsActive(), (float)$item->getVatRate()];
            if (isset($prices[$sku]) && $prices[$sku] !== $price) {
                throw new \RuntimeException('Cennik klienta zawiera sprzeczne dane dla tego samego SKU.', 502);
            }
            $prices[$sku] = $price;
        }

        $rows = [];
        foreach ($this->products->getFiltered($includeInactive, true) as $product) {
            if (!isset($prices[$product['id']])) {
                continue;
            }
            [$net, $active, $vat] = $prices[$product['id']];
            if ((!$includeInactive && !$active) || (!$includeZero && $net == 0)) {
                continue;
            }
            $product['active'] = (int)($active && $product['active']);
            $product['standard_price'] = $net;
            $product['gross_price'] = round($net * (1 + $vat / 100), 2);
            $rows[] = $product;
        }
        if (!$rows) {
            throw new \RuntimeException('Brak produktów ERP z obowiązującą ceną klienta dla wybranych opcji.', 422);
        }
        return $rows;
    }
}

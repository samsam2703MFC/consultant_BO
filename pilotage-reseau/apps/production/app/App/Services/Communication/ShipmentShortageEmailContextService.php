<?php
namespace App\Services\Communication;

use App\Exceptions\CustomException;
use App\Repositories\Company\ErpCompanyDataRepository;
use App\Services\Client\ClientSpaceService;
use App\Services\Shipping\Pallet\PalletDeliveryService;

/**
 * Kontekst wiadomości « Przeprosiny za braki w dostawie » (Wyślij dzień, krok 2) : klient, dzień wysyłki i produkty,
 * których zeskanowano mniej niż zamówiono. Lista braków w czterech językach (shortage.lines_fr…), bo formularz
 * pokazuje szablony wszystkich języków. Bez załącznika PDF. Nadmiary nie trafiają do wiadomości.
 */
final class ShipmentShortageEmailContextService
{
    public const LANGS = ['fr', 'nl', 'pl', 'en'];

    public function __construct(
        private ClientSpaceService $space,
        private ErpCompanyDataRepository $company,
        private PalletDeliveryService $pallets,
    ) {}

    public function forCustomer(int $customerId, string $shippingDate): array
    {
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $shippingDate);
        if (!$day || $day->format('Y-m-d') !== $shippingDate) throw new CustomException('Nieprawidłowy dzień wysyłki.', 'errors', 422);
        $client = $this->space->client($customerId);
        $missing = self::missing($this->pallets->getPendingProductsPreview($shippingDate, $customerId));
        if ($missing === []) throw new CustomException('Ten klient nie ma braków w dostawie z dnia ' . $day->format('d.m.Y') . '.', 'errors', 422);
        $company = $this->company->first(['id' => 1]) ?: [];
        $recipient = (string) (($client['email_head'] ?? '') ?: ($client['email_accountant'] ?? '') ?: ($client['email_salesman'] ?? ''));
        $shortage = ['count' => (string) count($missing), 'cartons' => (string) array_sum(array_column($missing, 'missing'))];
        foreach (self::LANGS as $lang) $shortage['lines_' . $lang] = self::lines($missing, $lang);
        return [
            'id_customer' => $customerId,
            'recipient_email' => $recipient,
            'document' => ['id' => $customerId, 'number' => 'Braki w dostawie ' . $day->format('d.m.Y'), 'date' => $shippingDate, 'label' => 'Braki w dostawie'],
            'shipping_date' => $shippingDate,
            'variables' => [
                'client' => ['company' => (string) ($client['company'] ?? ''), 'contact_name' => trim((string) (($client['name'] ?? '') . ' ' . ($client['surname'] ?? ''))) ?: (string) ($client['company'] ?? '')],
                'shipping' => ['date' => $day->format('d.m.Y')],
                'shortage' => $shortage,
                'company' => ['name' => (string) ($company['proforma_company_name'] ?? '')],
                'today' => ['date' => date('Y-m-d')],
            ],
        ];
    }

    /**
     * Produkty z brakiem (zamówione − zeskanowane > 0) z podglądu « Wyślij dzień ».
     * @return list<array{name:string, ordered:int, loaded:int, missing:int}>
     */
    public static function missing(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $ordered = (int) ($r['quantity_ordered'] ?? 0);
            $loaded = (int) ($r['quantity_scanned'] ?? 0);
            if ($ordered - $loaded <= 0) continue;
            $out[] = ['name' => trim((string) ($r['product_name'] ?? '')), 'ordered' => $ordered, 'loaded' => $loaded, 'missing' => $ordered - $loaded];
        }
        return $out;
    }

    /** Lista braków w języku klienta, jedna linia na produkt. */
    public static function lines(array $missing, string $lang): string
    {
        return implode("\n", array_map(static fn(array $m): string => '• ' . $m['name'] . ($lang === 'fr' ? ' : ' : ': ') . self::line($m, $lang), $missing));
    }

    private static function line(array $m, string $lang): string
    {
        [$n, $o, $l] = [$m['missing'], $m['ordered'], $m['loaded']];
        return match ($lang) {
            'nl' => $n . ' ' . ($n === 1 ? 'doos ontbreekt' : 'dozen ontbreken') . " (besteld $o, geladen $l)",
            'pl' => 'brak ' . $n . ' ' . ($n === 1 ? 'kartonu' : 'kartonów') . " (zamówiono $o, załadowano $l)",
            'en' => $n . ' ' . ($n === 1 ? 'carton' : 'cartons') . " missing (ordered $o, loaded $l)",
            default => $n . ' ' . ($n === 1 ? 'carton manquant' : 'cartons manquants') . " (commandés $o, chargés $l)",
        };
    }
}

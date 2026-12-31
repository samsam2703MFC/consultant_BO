<?php
namespace App\Services\Document;

use App\Exceptions\CustomException;
use App\Interfaces\IDocument;
use App\Repositories\Document\Wdt\WDTProductRepository;
use App\Repositories\Document\Wdt\WDTRepository;
use App\Repositories\Shipping\Difference\OrderShippingDifferenceProductRepository;
use App\Repositories\Shipping\Difference\OrderShippingDifferenceRepository;
use App\Repositories\Shipping\Log\ShippingLogRepository;
use App\Repositories\Client\ClientRepository;
use App\Services\Utils\DocumentLabels;
use App\Services\Utils\TCPDFService;

class OrderShippingDifferenceService implements IDocument
{

    private OrderShippingDifferenceRepository $orderShippingDifferenceRepository;
    private OrderShippingDifferenceProductRepository $orderShippingDifferenceProductRepository;
    private WDTRepository $wdtRepository;
    private ShippingLogRepository $shippingLogRepository;

    public function __construct(
        OrderShippingDifferenceRepository $orderShippingDifferenceRepository,
        OrderShippingDifferenceProductRepository $orderShippingDifferenceProductRepository,
        WDTRepository $wdtRepository,
        ShippingLogRepository $shippingLogRepository,
        private ClientRepository $clientRepository
    ) {
        $this->orderShippingDifferenceRepository = $orderShippingDifferenceRepository;
        $this->orderShippingDifferenceProductRepository = $orderShippingDifferenceProductRepository;
        $this->wdtRepository = $wdtRepository;
        $this->shippingLogRepository = $shippingLogRepository;
    }

    /** List do klienta w jego języku ; {name}, {amount}, {doc} podstawiane. */
    private const LETTER = [
        'fr' => [
            'hello' => 'Bonjour {name},',
            'intro' => ["Nous avons récemment pris connaissance des écarts entre la commande que nous avons reçue et la facture correspondante.",
                "Nous comprenons que des erreurs peuvent survenir, mais nous tenons à régulariser la situation.",
                "Voici un récapitulatif des différences entre la commande et la facture :"],
            'outro' => ["Nous sommes conscients de l'importance de maintenir des transactions transparentes et de la satisfaction de nos clients.",
                "Nous vous remercions de votre compréhension et de votre coopération."],
            'refund' => "Nous vous remboursons le montant suivant : {amount}, pour que le montant payé en acompte soit adéquat avec le montant de la facture {doc}.",
            'pay' => "Nous vous demandons de régler la différence de {amount} avec la mention « Facture : {doc} ».",
            'none' => "Aucun montant n'est à payer ni à rembourser pour la facture {doc}.",
            'free' => "Produits offerts (non comptés ci-dessus) : {list}.",
            'unpaid' => "La proforma {list} n'est pas encore payée. Payez-la une seule fois : si vous la réglez, ne réglez pas en plus le montant ci-dessus.",
            'received' => "Paiement déjà reçu, non compté dans le tableau : {amount}. Il est déduit du montant ci-dessous.",
            'with' => "Ce tableau comprend aussi les produits de la facture {list} (deuxième départ du même jour).",
            'moved' => "Les produits de la facture {doc} sont comptés dans le document d'écarts de la facture {list} (premier départ du même jour).",
            'bye' => 'Cordialement,',
        ],
        'nl' => [
            'hello' => 'Beste {name},',
            'intro' => ["Wij hebben onlangs verschillen vastgesteld tussen de bestelling die wij ontvingen en de bijbehorende factuur.",
                "Wij begrijpen dat er fouten kunnen gebeuren, maar wij willen de situatie graag rechtzetten.",
                "Hieronder vindt u een overzicht van de verschillen tussen de bestelling en de factuur:"],
            'outro' => ["Transparante transacties en de tevredenheid van onze klanten zijn voor ons zeer belangrijk.",
                "Wij danken u voor uw begrip en uw medewerking."],
            'refund' => "Wij betalen u het volgende bedrag terug: {amount}, zodat het betaalde voorschot overeenkomt met het bedrag van factuur {doc}.",
            'pay' => "Wij vragen u het verschil van {amount} te betalen met de vermelding « Factuur: {doc} ».",
            'none' => "Voor factuur {doc} is er niets te betalen of terug te betalen.",
            'free' => "Gratis producten (hierboven niet meegerekend): {list}.",
            'unpaid' => "Proforma {list} is nog niet betaald. Betaal slechts één keer: als u de proforma betaalt, betaal dan niet ook het bedrag hierboven.",
            'received' => "Reeds ontvangen betaling, niet in de tabel meegerekend: {amount}. Dit bedrag is hieronder afgetrokken.",
            'with' => "Deze tabel bevat ook de producten van factuur {list} (tweede vertrek van dezelfde dag).",
            'moved' => "De producten van factuur {doc} zijn meegerekend in het verschillendocument van factuur {list} (eerste vertrek van dezelfde dag).",
            'bye' => 'Met vriendelijke groeten,',
        ],
        'pl' => [
            'hello' => 'Dzień dobry {name},',
            'intro' => ["Stwierdziliśmy różnice między otrzymanym zamówieniem a odpowiadającą mu fakturą.",
                "Rozumiemy, że błędy mogą się zdarzyć, i chcemy uregulować tę sytuację.",
                "Poniżej zestawienie różnic między zamówieniem a fakturą:"],
            'outro' => ["Przejrzystość transakcji i zadowolenie naszych klientów są dla nas bardzo ważne.",
                "Dziękujemy za zrozumienie i współpracę."],
            'refund' => "Zwracamy Państwu kwotę {amount}, aby wpłacona zaliczka odpowiadała kwocie faktury {doc}.",
            'pay' => "Prosimy o dopłatę różnicy {amount} z tytułem przelewu « Faktura: {doc} ».",
            'none' => "Dla faktury {doc} nie ma nic do zapłaty ani do zwrotu.",
            'free' => "Produkty gratis (nieliczone powyżej): {list}.",
            'unpaid' => "Proforma {list} nie jest jeszcze opłacona. Prosimy zapłacić tylko raz: po opłaceniu proformy nie trzeba płacić kwoty powyżej.",
            'received' => "Wpłata już otrzymana, nieujęta w tabeli: {amount}. Jest odjęta od kwoty poniżej.",
            'with' => "Tabela obejmuje też produkty z faktury {list} (drugi odjazd tego samego dnia).",
            'moved' => "Produkty z faktury {doc} są policzone w dokumencie różnic faktury {list} (pierwszy odjazd tego samego dnia).",
            'bye' => 'Z poważaniem,',
        ],
        'en' => [
            'hello' => 'Dear {name},',
            'intro' => ["We have recently noticed differences between the order we received and the corresponding invoice.",
                "We understand that mistakes can happen, and we would like to settle the situation.",
                "Here is a summary of the differences between the order and the invoice:"],
            'outro' => ["Transparent transactions and the satisfaction of our customers matter to us.",
                "Thank you for your understanding and cooperation."],
            'refund' => "We are refunding the following amount: {amount}, so that the prepayment matches the amount of invoice {doc}.",
            'pay' => "Please pay the difference of {amount} with the reference « Invoice: {doc} ».",
            'none' => "Nothing is to be paid or refunded for invoice {doc}.",
            'free' => "Free products (not counted above): {list}.",
            'unpaid' => "Proforma {list} has not been paid yet. Please pay only once: if you pay the proforma, do not also pay the amount above.",
            'received' => "Payment already received, not included in the table: {amount}. It is deducted from the amount below.",
            'with' => "This table also includes the products of invoice {list} (second departure on the same day).",
            'moved' => "The products of invoice {doc} are counted in the differences document of invoice {list} (first departure on the same day).",
            'bye' => 'Kind regards,',
        ],
    ];

    public function renderDocument(TCPDFService $pdf, array $data): TCPDFService
    {
        $wdt = $data['wdtData'];
        $lang = DocumentLabels::lang($data['lang'] ?? 'fr', 'fr');
        $text = self::LETTER[$lang];
        $T = fn(string $key) => DocumentLabels::get($key, $lang);
        $fill = fn(string $t, array $v) => strtr($t, $v);

        $pdf->brandPage($T('doc_difference'), ['ref' => $wdt['doc_num'], 'lang' => $lang, 'company' => DocumentLabels::companyLine($wdt)]);
        $pdf->brandHeader($T('doc_difference'), [
            [$T('doc_invoice'), $wdt['doc_num']],
            [$T('date'), $data['differenceData']['established_date'] ?? $wdt['invoiced_date']],
        ]);
        $pdf->brandParties([
            'label' => $T('consignee'),
            'name' => $wdt['consignee_name'],
            'lines' => [$wdt['consignee_address_1'], $wdt['consignee_address_2'], 'NIP/TVA: ' . $wdt['consignee_nip']],
        ]);

        $pdf->brandText($fill($text['hello'], ['{name}' => $wdt['consignee_name']]), ['style' => 'B', 'after' => 3]);
        foreach ($text['intro'] as $paragraph) $pdf->brandText($paragraph);

        $columns = [
            ['label' => $T('code'), 'w' => 11],
            ['label' => $T('product'), 'w' => 40],
            ['label' => $T('quantity'), 'sub' => $T('ordered'), 'w' => 10, 'align' => 'R'],
            ['label' => $T('price'), 'sub' => $T('ordered'), 'w' => 11, 'align' => 'R'],
            ['label' => $T('quantity'), 'sub' => $T('invoiced'), 'w' => 10, 'align' => 'R'],
            ['label' => $T('price'), 'sub' => $T('invoiced'), 'w' => 11, 'align' => 'R'],
            ['label' => $T('difference'), 'w' => 13, 'align' => 'R'],
        ];
        $summary = self::differenceSummary($data['diffProductData']);
        $cents = fn(int $c) => DocumentLabels::money($c / 100);
        $rows = array_map(fn($r) => [$r['id_product'], $r['product_name'], DocumentLabels::number($r['quantity_ordered']), DocumentLabels::money($r['price_during_ordering']),
            DocumentLabels::number($r['invoiced_quantity']), DocumentLabels::money($r['price_during_invoicing']), $cents($r['difference_cents'])], $summary['rows']);
        $rows[] = ['_total' => ['', $T('total'), '', $cents($summary['ordered_cents']), '', $cents($summary['invoiced_cents']), $cents($summary['difference_cents'])]];
        $pdf->brandTable($columns, $rows);

        foreach ($text['outro'] as $paragraph) $pdf->brandText($paragraph);
        if (!empty($data['companions'])) $pdf->brandText($fill($text['with'], ['{list}' => implode(', ', $data['companions'])]));
        if (!empty($data['settledWdt'])) $pdf->brandText($fill($text['moved'], ['{doc}' => $wdt['doc_num'], '{list}' => $data['settledWdt']]));
        $received = DifferenceAmountCalculator::toCents(number_format((float) ($data['received'] ?? 0), 2, '.', ''));
        if ($received !== 0) $pdf->brandText($fill($text['received'], ['{amount}' => $cents($received)]), ['style' => 'B']);
        $due = $summary['difference_cents'] - $received;
        $amount = $cents(abs($due));
        $pdf->brandCallout($fill($due < 0 ? $text['refund'] : ($due > 0 ? $text['pay'] : $text['none']), ['{amount}' => $amount, '{doc}' => $wdt['doc_num']]));
        if (!empty($data['free'])) {
            $names = array_column($data['wdtProducts'] ?? [], 'product_name', 'id_product');
            $pdf->brandText($fill($text['free'], ['{list}' => implode(', ', array_map(fn($id, $n) => ($names[$id] ?? '#' . $id) . ' × ' . $n, array_keys($data['free']), $data['free']))]));
        }
        if (!empty($data['unpaid']) && $due > 0) $pdf->brandText($fill($text['unpaid'], ['{list}' => implode(', ', $data['unpaid'])]), ['style' => 'B']);

        $pdf->brandText($text['bye'], ['after' => 1]);
        $pdf->brandText($wdt['consignor_name'], ['style' => 'B']);

        return $pdf;
    }

    /**
     * Wiersze z różnicą (bez pozycji zgodnych) i sumy w groszach : różnica = zafakturowano − zamówiono.
     * @return array{rows: array, ordered_cents: int, invoiced_cents: int, difference_cents: int}
     */
    public static function differenceSummary(array $products): array
    {
        $rows = [];
        $ordered = 0;
        $invoiced = 0;
        $difference = 0;
        foreach ($products as $item) {
            $orderCents = array_key_exists('ordered_total_amount', $item) && $item['ordered_total_amount'] !== null
                ? DifferenceAmountCalculator::toCents($item['ordered_total_amount'])
                : DifferenceAmountCalculator::toCents($item['price_during_ordering']) * (int) $item['quantity_ordered'];
            $invoiceCents = array_key_exists('invoiced_total_amount', $item) && $item['invoiced_total_amount'] !== null
                ? DifferenceAmountCalculator::toCents($item['invoiced_total_amount'])
                : DifferenceAmountCalculator::toCents($item['price_during_invoicing']) * (int) $item['invoiced_quantity'];
            $diff = $invoiceCents - $orderCents;
            $difference += $diff;
            if ($diff === 0) continue;
            $ordered += $orderCents;
            $invoiced += $invoiceCents;
            $rows[] = $item + ['difference_cents' => $diff];
        }
        return ['rows' => $rows, 'ordered_cents' => $ordered, 'invoiced_cents' => $invoiced, 'difference_cents' => $difference];
    }

    public function buildDocumentFromId(TCPDFService $pdf, int $id): array
    {
        $differenceData = $this->orderShippingDifferenceRepository->first(['id' => $id]);
        if (!$differenceData) {
            throw new CustomException("DIFFERENCE_DATA_NOT_FOUND", 'errors', 404);
        }

        $diffProductData = $this->orderShippingDifferenceProductRepository->getAllByDifferenceId($id);

        $log = $this->shippingLogRepository->first(['id_diff' => $id]);
        if (!$log) {
            throw new CustomException("SHIPPING_LOG_NOT_FOUND", 'errors', 404);
        }

        $wdtData = $this->wdtRepository->first(['id' => $log['id_wdt']]);
        if (!$wdtData) {
            throw new CustomException("WDT_DATA_NOT_FOUND", 'errors', 404);
        }

        $settlement = $this->orderShippingDifferenceProductRepository->settlementOf($id);
        $this->renderDocument($pdf, [
            'differenceData' => $differenceData,
            'diffProductData' => $diffProductData,
            'wdtData' => $wdtData,
            'free' => $this->orderShippingDifferenceProductRepository->getFreeQuantitiesByWdt((int) $wdtData['id']),
            'wdtProducts' => $this->orderShippingDifferenceProductRepository->getShippedProductsByWdt((int) $wdtData['id']),
            'unpaid' => $this->orderShippingDifferenceProductRepository->getUnpaidProformasByWdt((int) $wdtData['id']),
            'received' => $settlement['received'],
            'settledWdt' => $settlement['settled_wdt'],
            'companions' => array_values($this->orderShippingDifferenceProductRepository->companionsOfWdt((int) $wdtData['id'])),
            'lang' => $this->clientRepository->communicationLang((int) $wdtData['id_customer'])
        ]);

        return ['file_string' => $pdf, "filename" => DocumentLabels::fileName('ROZNICE_' . $wdtData['doc_num'] . '.pdf')];
    }

    public function generateDocumentPDF(int $id): array
    {
        $pdf = new TCPDFService('P', 'mm', 'a4', true, 'UTF-8', false);

        $documentData = $this->buildDocumentFromId($pdf, $id);

        return [
            'filename' => $documentData['filename'],
            'file_string' => $documentData['file_string']->Output('', 'S')
        ];
    }

    public function getProductsByIdDifference($id)
    {
        return $this->orderShippingDifferenceProductRepository->getAllByDifferenceId($id);
    }

    /**
     * [458] Audit UX E-45 : powód różnicy produktu (jedyne pole edytowane na stronie « Powody różnic »). Dawniej
     * BaseRepository::update z błędnymi argumentami (zapis nigdy się nie udawał) — teraz updateDiffReason.
     */
    public function updateProduct($id, $idProduct, $data)
    {
        if (!is_array($data) || !array_key_exists('difference_reason', $data)) return ['message' => 'Brak powodu różnicy.', 'code' => 422];
        return $this->orderShippingDifferenceProductRepository->updateDiffReason([
            'difference_reason' => mb_substr(trim((string) $data['difference_reason']), 0, 255),
            'id_doc' => (int) $id,
            'id_product' => (int) $idProduct,
        ]);
    }
}

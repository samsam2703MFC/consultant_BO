<?php

namespace App\Services\Shipping;

use App\Exceptions\CustomException;
use App\Repositories\Shipping\Packaging\ShipmentPackagingReportRepository;

class ShipmentPackagingReportService
{
    /** Etykiety te same na ekranie i w pliku CSV. */
    public const CATEGORY_LABELS = [
        'PLASTIC' => 'Tworzywa sztuczne', 'ALUMINIUM' => 'Aluminium', 'FERROUS_METAL' => 'Metale żelazne', 'PAPER_CARDBOARD' => 'Papier i tektura',
        'GLASS' => 'Szkło', 'WOOD' => 'Drewno', 'MULTIMATERIAL' => 'Wielomateriałowe', 'OTHER' => 'Pozostałe',
    ];
    public const USAGE_LABELS = ['SINGLE_USE' => 'Jednorazowe', 'REUSABLE' => 'Wielokrotne'];
    public const SCOPE_NOTE = 'Masy dotyczą tylko opakowań produktów z receptur. Opakowania transportowe (palety, folia stretch, taśmy, pasy) nie są wliczone.';

    public function __construct(private ShipmentPackagingReportRepository $reportRepository)
    {
    }

    /**
     * Czego raport BDO albo PPWR nie obejmuje : opakowania transportowe i dostawy zastępcze (reklamacje) — ekran, PDF i CSV.
     * @return list<string>
     */
    public static function scopeNotes(array $coverage): array
    {
        $notes = [self::SCOPE_NOTE];
        if ((int)($coverage['replacement_shipment_count'] ?? 0) > 0) {
            $notes[] = 'Dostawy zastępcze (reklamacje) w tym okresie: ' . (int)$coverage['replacement_shipment_count'] . '. Ich opakowania nie są wliczone do raportu.';
        }
        return $notes;
    }

    /** @return array{date_from:string,date_to:string,summary:list<array<string,mixed>>,coverage:array<string,mixed>} */
    public function getReport(string $dateFrom, string $dateTo): array
    {
        $this->validateDateRange($dateFrom, $dateTo);

        return [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'summary' => $this->reportRepository->getSummary($dateFrom, $dateTo),
            'coverage' => $this->reportRepository->getCoverage($dateFrom, $dateTo),
        ];
    }

    /** @param array{date_from:string,date_to:string,summary:list<array<string,mixed>>,coverage:array<string,mixed>} $report */
    public function generateCsv(array $report): string
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, ['Raport opakowań BDO'], ';');
        fputcsv($stream, ['Okres', $report['date_from'] . ' – ' . $report['date_to']], ';');
        foreach (self::scopeNotes($report['coverage']) as $note) {
            fputcsv($stream, ['Uwaga', $note], ';');
        }
        fputcsv($stream, [], ';');
        fputcsv($stream, ['Kontrola kompletności', 'Liczba'], ';');
        foreach ([
            'Wysyłki w okresie' => $report['coverage']['shipment_count'],
            'Ewidencje kompletne' => $report['coverage']['complete_evidence_count'],
            'Ewidencje z brakami' => $report['coverage']['requires_data_count'],
            'Wysyłki bez ewidencji' => $report['coverage']['without_evidence_count'],
            'Ewidencje utworzone lub uzupełnione z danych bieżących' => $report['coverage']['current_data_evidence_count'],
            'Pozycje bez masy albo kategorii (niewliczone)' => $report['coverage']['incomplete_item_count'],
            'Dostawy zastępcze (niewliczone)' => $report['coverage']['replacement_shipment_count'],
        ] as $label => $value) {
            fputcsv($stream, [$label, (int)$value], ';');
        }
        fputcsv($stream, [], ';');
        fputcsv($stream, ['Kategoria BDO', 'Rodzaj użycia', 'Masa [g]', 'Masa [kg]'], ';');
        foreach ($report['summary'] as $row) {
            $grams = (float)$row['total_weight_g'];
            fputcsv($stream, [
                self::CATEGORY_LABELS[$row['category'] ?? ''] ?? '—',
                self::USAGE_LABELS[$row['usage_type'] ?? ''] ?? '—',
                number_format($grams, 2, ',', ''),
                number_format($grams / 1000, 2, ',', ''),
            ], ';');
        }

        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return $csv ?: '';
    }

    private function validateDateRange(string $dateFrom, string $dateTo): void
    {
        $from = \DateTimeImmutable::createFromFormat('!Y-m-d', $dateFrom);
        $to = \DateTimeImmutable::createFromFormat('!Y-m-d', $dateTo);
        if (!$from || !$to || $from->format('Y-m-d') !== $dateFrom || $to->format('Y-m-d') !== $dateTo) {
            throw new CustomException('Podaj prawidłowy zakres dat.', 'errors', 422);
        }
        if ($from > $to) {
            throw new CustomException('Data początku okresu nie może być późniejsza niż data końca.', 'errors', 422);
        }
    }
}

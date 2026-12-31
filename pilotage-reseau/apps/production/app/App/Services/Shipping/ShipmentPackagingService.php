<?php

namespace App\Services\Shipping;

use App\Core\TransactionManager;
use App\Exceptions\CustomException;
use App\Repositories\Document\Wz\WZRepository;
use App\Repositories\Shipping\Log\ShippingLogRepository;
use App\Repositories\Shipping\Packaging\ShipmentPackagingItemRepository;
use App\Repositories\Shipping\Packaging\ShipmentPackagingRecordRepository;
use App\Repositories\Shipping\Packaging\ShipmentPackagingSourceRepository;
use App\Repositories\Material\MaterialRepository;

class ShipmentPackagingService
{
    /** Pola części BDO i części PPWR jednej pozycji : każda ma własny status i jest uzupełniana osobno. */
    private const BDO_COLUMNS = ['bdo_material_category_snapshot', 'packaging_usage_type_snapshot', 'source_unit_snapshot', 'units_per_carton_snapshot',
        'packaging_units_total', 'unit_weight_g_snapshot', 'total_weight_g', 'calculation_status'];
    private const PPWR_COLUMNS = ['product_ppc_snapshot', 'is_sales_packaging_snapshot', 'sales_packaging_verification_status_snapshot',
        'ppwr_profile_id_snapshot', 'ppwr_identification_number_snapshot', 'ppwr_identification_source_snapshot', 'ppwr_packaging_level_snapshot',
        'ppwr_packaging_type_snapshot', 'ppwr_dominant_material_snapshot', 'ppwr_recycled_content_percent_snapshot', 'ppwr_recycled_content_status_snapshot',
        'ppwr_recyclability_status_snapshot', 'ppwr_recyclability_grade_snapshot', 'ppwr_recyclability_assessment_date_snapshot', 'ppwr_reuse_status_snapshot',
        'ppwr_target_reuse_cycles_snapshot', 'ppwr_minimisation_status_snapshot', 'ppwr_profile_verification_status_snapshot', 'ppwr_outer_volume_cm3_snapshot',
        'ppwr_inner_volume_cm3_snapshot', 'ppwr_packaging_units_total', 'ppwr_total_weight_g', 'ppwr_calculation_status'];
    /** Dana wejściowa obliczenia => kolumna, w której zapisano ją przy wysyłce. */
    private const SNAPSHOT_OF = [
        'product_ppc' => 'product_ppc_snapshot', 'sales_packaging_verification_status' => 'sales_packaging_verification_status_snapshot',
        'material_name' => 'material_name_snapshot', 'bdo_material_category' => 'bdo_material_category_snapshot',
        'packaging_usage_type' => 'packaging_usage_type_snapshot', 'packaging_unit_weight_g' => 'unit_weight_g_snapshot', 'units_per_carton' => 'units_per_carton_snapshot',
        'ppwr_profile_id' => 'ppwr_profile_id_snapshot', 'ppwr_identification_number' => 'ppwr_identification_number_snapshot',
        'ppwr_identification_source' => 'ppwr_identification_source_snapshot', 'ppwr_packaging_level' => 'ppwr_packaging_level_snapshot',
        'ppwr_packaging_type' => 'ppwr_packaging_type_snapshot', 'ppwr_dominant_material' => 'ppwr_dominant_material_snapshot',
        'ppwr_recycled_content_percent' => 'ppwr_recycled_content_percent_snapshot', 'ppwr_recycled_content_status' => 'ppwr_recycled_content_status_snapshot',
        'ppwr_recyclability_status' => 'ppwr_recyclability_status_snapshot', 'ppwr_recyclability_grade' => 'ppwr_recyclability_grade_snapshot',
        'ppwr_recyclability_assessment_date' => 'ppwr_recyclability_assessment_date_snapshot', 'ppwr_reuse_status' => 'ppwr_reuse_status_snapshot',
        'ppwr_target_reuse_cycles' => 'ppwr_target_reuse_cycles_snapshot', 'ppwr_minimisation_status' => 'ppwr_minimisation_status_snapshot',
        'ppwr_profile_verification_status' => 'ppwr_profile_verification_status_snapshot', 'ppwr_outer_volume_cm3' => 'ppwr_outer_volume_cm3_snapshot',
        'ppwr_inner_volume_cm3' => 'ppwr_inner_volume_cm3_snapshot',
    ];

    public function __construct(
        private ShipmentPackagingRecordRepository $recordRepository,
        private ShipmentPackagingItemRepository $itemRepository,
        private ShipmentPackagingSourceRepository $sourceRepository,
        private ShippingLogRepository $shippingLogRepository,
        private WZRepository $wzRepository,
        private MaterialRepository $materialRepository,
        private TransactionManager $transactionManager
    ) {
    }

    public function createSnapshot(
        int $shipmentId,
        int $wzId,
        ?int $employeeId = null,
        string $evidenceBasis = 'SHIPMENT_SNAPSHOT'
    ): int
    {
        $existing = $this->recordRepository->getByShipmentId($shipmentId);
        if ($existing) {
            return (int)$existing['id'];
        }

        $items = $this->calculateItems($wzId);
        $requiresData = count(array_filter(
            $items,
            static fn(array $item): bool => $item['calculation_status'] !== 'COMPLETE'
        )) > 0;

        $recordId = $this->recordRepository->insert([
            'id_shipment_log' => $shipmentId,
            'status' => $requiresData ? 'REQUIRES_DATA' : 'GENERATED',
            'evidence_basis' => $evidenceBasis,
            'ppwr_evidence_basis' => $evidenceBasis === 'SHIPMENT_SNAPSHOT' ? 'SHIPMENT_SNAPSHOT' : 'CURRENT_DATA_RECONSTRUCTION',
            'ppwr_generated_at' => date('Y-m-d H:i:s'),
            'id_employee_generated' => $employeeId,
        ]);

        if (!$recordId || !is_numeric($recordId)) {
            throw new CustomException('SHIPMENT_PACKAGING_RECORD_INSERT_FAILED', 'errors', 500);
        }

        foreach ($items as $item) {
            $item['id_shipment_packaging_record'] = (int)$recordId;
            $inserted = $this->itemRepository->insert($item);
            if (!$inserted) {
                throw new CustomException('SHIPMENT_PACKAGING_ITEM_INSERT_FAILED', 'errors', 500);
            }
        }

        return (int)$recordId;
    }

    /**
     * Creates evidence for an already shipped order using the current recipe and
     * current packaging master data. It intentionally never replaces an existing record.
     *
     * @return array{record_id:int,created:bool}
     */
    public function createCurrentDataEvidence(int $shipmentId): array
    {
        $shipment = $this->shippingLogRepository->first(['id' => $shipmentId]);
        if (!$shipment) {
            throw new CustomException('Nie znaleziono wysyłki.', 'errors', 404);
        }
        if (empty($shipment['id_wz'])) {
            throw new CustomException('Wysyłka nie ma dokumentu WZ, dlatego nie można utworzyć ewidencji opakowań.', 'errors', 422);
        }

        $existing = $this->recordRepository->getByShipmentId($shipmentId);
        if ($existing) {
            return ['record_id' => (int)$existing['id'], 'created' => false];
        }

        return [
            'record_id' => $this->createReconstruction($shipmentId, (int)$shipment['id_wz']),
            'created' => true,
        ];
    }

    /** Cała ewidencja albo nic ; drugie kliknięcie czeka i dostaje tę samą ewidencję. */
    private function createReconstruction(int $shipmentId, int $wzId): int
    {
        return $this->transactionManager->execute(function () use ($shipmentId, $wzId): int {
            $this->recordRepository->lockShipment($shipmentId);
            return $this->createSnapshot($shipmentId, $wzId, null, 'CURRENT_DATA_RECONSTRUCTION');
        });
    }

    /** @return list<array<string, mixed>> */
    public function calculateItems(int $wzId): array
    {
        return array_map(
            fn(array $input): array => $this->buildItem($wzId, $input, (int)$input['shipped_cartons'], $this->normaliseUnit((string)($input['unit_name'] ?? ''))),
            $this->sourceRepository->getPackagingInputsByWzId($wzId)
        );
    }

    /** @return array<string, mixed> pozycja ewidencji (bez id ewidencji) */
    private function buildItem(int $wzId, array $input, int $cartons, string $unit): array
    {
        $item = [
            'id_document_wz' => $wzId,
            'id_product' => (int)$input['id_product'],
            'product_name_snapshot' => (string)$input['product_name'],
            'product_ppc_snapshot' => $input['product_ppc'] !== null ? (int)$input['product_ppc'] : null,
            'id_raw_material' => $input['material_id'] !== null ? (int)$input['material_id'] : null,
            'is_sales_packaging_snapshot' => $input['material_id'] !== null
                && (int)$input['selected_sales_material_id'] === (int)$input['material_id'] ? 1 : 0,
            'sales_packaging_verification_status_snapshot' => $input['sales_packaging_verification_status'] ?: null,
            'material_name_snapshot' => $input['material_name'] ?: null,
            'ppwr_profile_id_snapshot' => $input['ppwr_profile_id'] !== null ? (int)$input['ppwr_profile_id'] : null,
            'ppwr_identification_number_snapshot' => $input['ppwr_identification_number'] ?: null,
            'ppwr_identification_source_snapshot' => $input['ppwr_identification_source'] ?: null,
            'ppwr_packaging_level_snapshot' => $input['ppwr_packaging_level'] ?: null,
            'ppwr_packaging_type_snapshot' => $input['ppwr_packaging_type'] ?: null,
            'ppwr_dominant_material_snapshot' => $input['ppwr_dominant_material'] ?: null,
            'ppwr_recycled_content_percent_snapshot' => $input['ppwr_recycled_content_percent'] !== null ? (float)$input['ppwr_recycled_content_percent'] : null,
            'ppwr_recycled_content_status_snapshot' => $input['ppwr_recycled_content_status'] ?: null,
            'ppwr_recyclability_status_snapshot' => $input['ppwr_recyclability_status'] ?: null,
            'ppwr_recyclability_grade_snapshot' => $input['ppwr_recyclability_grade'] ?: null,
            'ppwr_recyclability_assessment_date_snapshot' => $input['ppwr_recyclability_assessment_date'] ?: null,
            'ppwr_reuse_status_snapshot' => $input['ppwr_reuse_status'] ?: null,
            'ppwr_target_reuse_cycles_snapshot' => $input['ppwr_target_reuse_cycles'] !== null ? (int)$input['ppwr_target_reuse_cycles'] : null,
            'ppwr_minimisation_status_snapshot' => $input['ppwr_minimisation_status'] ?: null,
            'ppwr_profile_verification_status_snapshot' => $input['ppwr_profile_verification_status'] ?: null,
            'ppwr_outer_volume_cm3_snapshot' => $input['ppwr_outer_volume_cm3'] !== null ? (float)$input['ppwr_outer_volume_cm3'] : null,
            'ppwr_inner_volume_cm3_snapshot' => $input['ppwr_inner_volume_cm3'] !== null ? (float)$input['ppwr_inner_volume_cm3'] : null,
            'bdo_material_category_snapshot' => $input['bdo_material_category'] ?: null,
            'packaging_usage_type_snapshot' => $input['packaging_usage_type'] ?: null,
            'source_unit_snapshot' => $unit ?: null,
            'units_per_carton_snapshot' => $input['units_per_carton'] !== null ? (float)$input['units_per_carton'] : null,
            'shipped_cartons' => $cartons,
            'packaging_units_total' => null,
            'unit_weight_g_snapshot' => $input['packaging_unit_weight_g'] !== null ? (float)$input['packaging_unit_weight_g'] : null,
            'total_weight_g' => null,
            'calculation_status' => 'COMPLETE',
            ...$this->ppwrCalculationData($input, $cartons, $unit),
        ];

        if ($input['id_recipe'] === null) {
            $item['calculation_status'] = 'MISSING_RECIPE';
            return $item;
        }
        if ($input['material_id'] === null) {
            $item['calculation_status'] = 'MISSING_PACKAGING';
            return $item;
        }
        if (!$input['bdo_material_category'] || !$input['packaging_usage_type']) {
            $item['calculation_status'] = 'MISSING_CATEGORY';
            return $item;
        }

        $calculation = ShipmentPackagingCalculator::calculate(
            $cartons,
            (float)$input['units_per_carton'],
            $unit,
            $input['packaging_unit_weight_g'] !== null ? (float)$input['packaging_unit_weight_g'] : null
        );
        $item['packaging_units_total'] = $calculation['packaging_units_total'];
        if ($calculation['requires_unit_weight'] && $calculation['total_weight_g'] === null) {
            $item['calculation_status'] = 'MISSING_WEIGHT';
            return $item;
        }
        $item['total_weight_g'] = $calculation['total_weight_g'];
        return $item;
    }

    /** @return array{shipment: array<string,mixed>, record: array<string,mixed>, items: list<array<string,mixed>>, summary: list<array<string,mixed>>} */
    public function getSnapshotForShipment(int $shipmentId): array
    {
        $shipment = $this->shippingLogRepository->first(['id' => $shipmentId]);
        if (!$shipment) {
            throw new CustomException('SHIPMENT_NOT_FOUND', 'errors', 404);
        }

        $record = $this->recordRepository->getByShipmentId($shipmentId);
        if (!$record) {
            throw new CustomException('SHIPMENT_PACKAGING_NOT_FOUND', 'errors', 404);
        }

        $wz = $this->wzRepository->first(['id' => (int)$shipment['id_wz']]);
        if (!$wz) {
            throw new CustomException('WZ_NOT_FOUND', 'errors', 404);
        }

        return [
            'shipment' => $shipment,
            'wz' => $wz,
            'record' => $record,
            'items' => $this->itemRepository->getByRecordId((int)$record['id']),
            'summary' => $this->itemRepository->getSummaryByRecordId((int)$record['id']),
            'ppwr_summary' => $this->itemRepository->getPpwrSummaryByRecordId((int)$record['id']),
        ];
    }

    /**
     * Dane PPWR wysyłki : pozycje kompletne zostają bez zmian, braki są uzupełniane z bieżącej receptury i profili PPWR
     * (ewidencja oznaczona wtedy jako « dane bieżące », z datą).
     * @return array{record_id:int,created:bool,reconstructed:bool,updated:int,remaining:int}
     */
    public function createCurrentPpwrEvidence(int $shipmentId): array
    {
        $shipment = $this->shippingLogRepository->first(['id' => $shipmentId]);
        if (!$shipment) throw new CustomException('Nie znaleziono wysyłki.', 'errors', 404);
        if (empty($shipment['id_wz'])) throw new CustomException('Wysyłka nie ma dokumentu WZ.', 'errors', 422);

        $record = $this->recordRepository->getByShipmentId($shipmentId);
        if (!$record) {
            $recordId = $this->createReconstruction($shipmentId, (int)$shipment['id_wz']);
            return ['record_id' => $recordId, 'created' => true, 'reconstructed' => true, 'updated' => 0,
                'remaining' => count($this->incompleteItems($recordId, 'ppwr_calculation_status'))];
        }

        $result = $this->completeFromCurrentData($record, (int)$shipment['id_wz'], 'ppwr_calculation_status');
        return ['record_id' => (int)$record['id'], 'created' => false,
            'reconstructed' => $result['updated'] > 0 || ($record['ppwr_evidence_basis'] ?? null) !== 'SHIPMENT_SNAPSHOT'] + $result;
    }

    /**
     * Uzupełnia braki BDO wysyłki z bieżących danych (receptura dodana po wysyłce, dane surowca uzupełnione później).
     * @return array{updated:int,remaining:int,record_status:string}
     */
    public function completeBdoFromCurrentData(int $shipmentId): array
    {
        $shipment = $this->shippingLogRepository->first(['id' => $shipmentId]);
        if (!$shipment) throw new CustomException('Nie znaleziono wysyłki.', 'errors', 404);
        $record = $this->recordRepository->getByShipmentId($shipmentId);
        if (!$record) throw new CustomException('Nie znaleziono ewidencji BDO dla tej wysyłki.', 'errors', 404);

        $result = $this->completeFromCurrentData($record, (int)$shipment['id_wz'], 'calculation_status');
        return $result + ['record_status' => $result['remaining'] > 0 ? 'REQUIRES_DATA' : 'GENERATED'];
    }

    /**
     * Tylko pozycje niekompletne według $statusColumn (calculation_status = BDO, ppwr_calculation_status = PPWR).
     * To, co zapisano przy wysyłce (liczba kartonów, ilość w kartonie, masa, kategoria, profil), zostaje ; uzupełniane są
     * wyłącznie puste pola. Pozycja bez receptury albo bez opakowania jest zastępowana elementami bieżącej receptury.
     * @return array{updated:int,remaining:int} updated : pozycje, które stały się kompletne
     */
    private function completeFromCurrentData(array $record, int $wzId, string $statusColumn): array
    {
        return $this->transactionManager->execute(function () use ($record, $wzId, $statusColumn): array {
            $recordId = (int)$record['id'];
            $this->recordRepository->lock($recordId);
            $open = $this->incompleteItems($recordId, $statusColumn);

            $inputs = [];    // id produktu => elementy opakowania (jedna linia WZ, gdy produkt jest na WZ kilka razy)
            $lines = [];
            foreach ($open ? $this->sourceRepository->getPackagingInputsByWzId($wzId) : [] as $input) {
                $productId = (int)$input['id_product'];
                $lines[$productId] ??= (int)($input['id_wz_product'] ?? 0);
                if ($lines[$productId] === (int)($input['id_wz_product'] ?? 0)) $inputs[$productId][] = $input;
            }
            $materials = $open ? $this->sourceRepository->getMaterialInputs(array_column($open, 'id_raw_material')) : [];

            $changed = 0;
            $changedPpwr = 0;
            foreach ($open as $item) {
                if (empty($item['id_raw_material'])) {
                    $replacement = array_values(array_filter($inputs[(int)$item['id_product']] ?? [], static fn(array $input): bool => $input['material_id'] !== null));
                    if (!$replacement) continue;
                    foreach ($replacement as $i => $input) {
                        $new = $this->buildItem($wzId, $input, (int)$item['shipped_cartons'], $this->normaliseUnit((string)($input['unit_name'] ?? '')));
                        $new += ['id_shipment_packaging_record' => $recordId, 'recalculated_at' => date('Y-m-d H:i:s')];
                        $new['product_name_snapshot'] = $item['product_name_snapshot'];
                        $i === 0 ? $this->itemRepository->update((int)$item['id'], $new) : $this->itemRepository->insert($new);
                    }
                    $changed++;
                    $changedPpwr++;
                    continue;
                }

                $current = $materials[(int)$item['id_raw_material']] ?? null;
                foreach ($inputs[(int)$item['id_product']] ?? [] as $input) {
                    if ((int)$input['material_id'] === (int)$item['id_raw_material']) $current = $input;
                }
                if (!$current) continue;
                $new = $this->buildItem($wzId, $this->inputFromItem($item, $current), (int)$item['shipped_cartons'],
                    $this->normaliseUnit((string)($item['source_unit_snapshot'] ?: ($current['unit_name'] ?? ''))));
                $columns = $statusColumn === 'calculation_status' ? self::BDO_COLUMNS : self::PPWR_COLUMNS;
                $new = array_intersect_key($new, array_flip($columns));
                if (!array_filter($new, static fn($value, string $column): bool => (string)$value !== (string)(is_numeric($item[$column]) ? $item[$column] + 0 : $item[$column]), ARRAY_FILTER_USE_BOTH)) continue;
                if ($statusColumn === 'calculation_status') {
                    $new['recalculated_at'] = date('Y-m-d H:i:s');
                    $changed++;
                } else {
                    $changedPpwr++;
                }
                $this->itemRepository->update((int)$item['id'], $new);
            }

            $data = ['status' => $this->incompleteItems($recordId, 'calculation_status') ? 'REQUIRES_DATA' : ($record['status'] === 'CONFIRMED' ? 'CONFIRMED' : 'GENERATED')];
            if ($changed > 0) $data['evidence_basis'] = 'CURRENT_DATA_RECONSTRUCTION';
            if ($changedPpwr > 0 || ($statusColumn === 'ppwr_calculation_status' && empty($record['ppwr_evidence_basis']))) {
                $data += ['ppwr_evidence_basis' => 'CURRENT_DATA_RECONSTRUCTION', 'ppwr_generated_at' => date('Y-m-d H:i:s')];
            }
            $this->recordRepository->update($recordId, $data);

            $remaining = $this->incompleteItems($recordId, $statusColumn);
            $openIds = array_column($remaining, 'id');
            return [
                'updated' => count(array_filter($open, static fn(array $item): bool => !in_array($item['id'], $openIds))),
                'remaining' => count($remaining),
            ];
        });
    }

    /** @return list<array<string, mixed>> */
    private function incompleteItems(int $recordId, string $statusColumn): array
    {
        return array_values(array_filter(
            $this->itemRepository->getByRecordId($recordId),
            static fn(array $item): bool => $item[$statusColumn] !== 'COMPLETE'
        ));
    }

    /** Dane do obliczenia pozycji : to, co zapisano w ewidencji, a w pustych polach wartości z $current. */
    private function inputFromItem(array $item, array $current): array
    {
        $input = $current + ['id_recipe' => 0, 'selected_sales_material_id' => null];
        if (!empty($item['is_sales_packaging_snapshot'])) $input['selected_sales_material_id'] = $item['id_raw_material'];
        $input['id_recipe'] ??= 0;
        $input['id_product'] = $item['id_product'];
        $input['product_name'] = $item['product_name_snapshot'];
        $input['material_id'] = $item['id_raw_material'];
        foreach (self::SNAPSHOT_OF as $key => $column) {
            $known = $item[$column] ?? null;
            if (in_array($key, ['packaging_unit_weight_g', 'units_per_carton'], true) && (float)$known <= 0) $known = null;
            $input[$key] = $known !== null && $known !== '' ? $known : ($current[$key] ?? null);
        }
        return $input;
    }

    public function getDataIssues(): array
    {
        return $this->sourceRepository->getDataIssues();
    }

    /** @return list<array<string, mixed>> */
    public function getMissingItemsForShipment(int $shipmentId): array
    {
        $snapshot = $this->getSnapshotForShipment($shipmentId);
        $items = [];
        foreach ($snapshot['items'] as $item) {
            if ($item['calculation_status'] === 'COMPLETE') {
                continue;
            }

            $material = !empty($item['id_raw_material'])
                ? $this->materialRepository->getById((int)$item['id_raw_material'])
                : false;
            $unit = $this->normaliseUnit((string)($item['source_unit_snapshot'] ?? ''));
            $items[] = [
                'id' => (int)$item['id'],
                'id_product' => (int)$item['id_product'],
                'product_name' => $item['product_name_snapshot'],
                'material_name' => $item['material_name_snapshot'],
                'issue' => $item['calculation_status'],
                'editable' => (bool)$material,
                'unit_name' => $item['source_unit_snapshot'],
                'requires_unit_weight' => $unit !== 'g',
                'defaults' => [
                    'bdo_material_category' => $material['bdo_material_category'] ?? $item['bdo_material_category_snapshot'],
                    'packaging_usage_type' => $material['packaging_usage_type'] ?? $item['packaging_usage_type_snapshot'],
                    'packaging_unit_weight_g' => $unit === 'g'
                        ? null
                        : ($material['packaging_unit_weight_g'] ?? $item['unit_weight_g_snapshot']),
                ],
                'material_has_existing_data' => (bool)$material && (
                    !empty($material['bdo_material_category'])
                    || !empty($material['packaging_usage_type'])
                    || $material['packaging_unit_weight_g'] !== null
                ),
            ];
        }

        return $items;
    }

    /** @return array{record_status:string,material_updated:bool,remaining:int} */
    public function updateMissingItemForShipment(int $shipmentId, int $itemId, array $payload): array
    {
        $record = $this->recordRepository->getByShipmentId($shipmentId);
        if (!$record) {
            throw new CustomException('Nie znaleziono ewidencji BDO dla tej wysyłki.', 'errors', 404);
        }

        $item = $this->itemRepository->getById($itemId);
        if (!$item || (int)$item['id_shipment_packaging_record'] !== (int)$record['id']) {
            throw new CustomException('Wybrana pozycja nie należy do tej wysyłki.', 'errors', 404);
        }
        if ($item['calculation_status'] === 'COMPLETE') {
            throw new CustomException('Ta pozycja jest już kompletna. Odśwież stronę.', 'errors', 409);
        }
        if (empty($item['id_raw_material'])) {
            throw new CustomException('Tej pozycji nie można uzupełnić w tym formularzu, ponieważ brakuje powiązanego surowca opakowaniowego.', 'errors', 422);
        }

        $values = $this->resolvePackagingValues((string)$item['source_unit_snapshot'], $payload);
        $calculation = ShipmentPackagingCalculator::calculate(
            (int)$item['shipped_cartons'],
            (float)$item['units_per_carton_snapshot'],
            $this->normaliseUnit((string)$item['source_unit_snapshot']),
            $values['packaging_unit_weight_g']
        );
        if ($calculation['total_weight_g'] === null) {
            throw new CustomException('Nie udało się wyliczyć masy opakowania.', 'errors', 422);
        }

        // Ta sama masa jednej sztuki uzupełnia raport PPWR, gdy brakowało tam tylko jej.
        $ppwr = [];
        if ($item['ppwr_calculation_status'] === 'MISSING_WEIGHT' && $values['packaging_unit_weight_g'] !== null) {
            $input = $this->inputFromItem([...$item, 'unit_weight_g_snapshot' => $values['packaging_unit_weight_g']], []);
            $ppwr = $this->ppwrCalculationData($input, (int)$item['shipped_cartons'], $this->normaliseUnit((string)$item['source_unit_snapshot']));
        }

        return $this->transactionManager->execute(function () use ($record, $item, $itemId, $payload, $values, $calculation, $ppwr): array {
            $this->itemRepository->update($itemId, [
                'bdo_material_category_snapshot' => $values['bdo_material_category'],
                'packaging_usage_type_snapshot' => $values['packaging_usage_type'],
                'unit_weight_g_snapshot' => $values['packaging_unit_weight_g'],
                'packaging_units_total' => $calculation['packaging_units_total'],
                'total_weight_g' => $calculation['total_weight_g'],
                'calculation_status' => 'COMPLETE',
                'recalculated_at' => date('Y-m-d H:i:s'),
                ...$ppwr,
            ]);

            $materialUpdated = filter_var($payload['update_material'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if ($materialUpdated) {
                $this->materialRepository->update((int)$item['id_raw_material'], $values);
            }

            $remaining = count($this->incompleteItems((int)$record['id'], 'calculation_status'));
            $status = $remaining > 0 ? 'REQUIRES_DATA' : 'GENERATED';
            $data = ['status' => $status];
            if ($ppwr && !empty($record['ppwr_evidence_basis'])) {
                $data += ['ppwr_evidence_basis' => 'CURRENT_DATA_RECONSTRUCTION', 'ppwr_generated_at' => date('Y-m-d H:i:s')];
            }
            $this->recordRepository->update((int)$record['id'], $data);

            return ['record_status' => $status, 'material_updated' => $materialUpdated, 'remaining' => $remaining];
        });
    }

    /** @return array<string,mixed> */
    public function updatePackagingMaterial(int $materialId, array $payload): array
    {
        $material = $this->materialRepository->getById($materialId);
        if (!$material || empty($material['is_part_of_package'])) {
            throw new CustomException('Wybrany surowiec nie jest elementem opakowania.', 'errors', 422);
        }

        $values = $this->resolvePackagingValues((string)($material['unit_name'] ?? ''), $payload);

        $this->materialRepository->update($materialId, [
            ...$values,
        ]);

        return [
            'id' => $materialId,
            ...$values,
            'unit_name' => $material['unit_name'] ?? null,
        ];
    }

    /** @return array{bdo_material_category:string, packaging_usage_type:string, packaging_unit_weight_g:?float} */
    private function resolvePackagingValues(string $unitName, array $payload): array
    {
        $categories = ['PLASTIC', 'ALUMINIUM', 'FERROUS_METAL', 'PAPER_CARDBOARD', 'GLASS', 'WOOD', 'MULTIMATERIAL', 'OTHER'];
        $usageTypes = ['SINGLE_USE', 'REUSABLE'];
        $category = (string)($payload['bdo_material_category'] ?? '');
        $usageType = (string)($payload['packaging_usage_type'] ?? '');
        if (!in_array($category, $categories, true) || !in_array($usageType, $usageTypes, true)) {
            throw new CustomException('Wybierz kategorię BDO oraz rodzaj użycia opakowania.', 'errors', 422);
        }

        $unitWeight = $payload['packaging_unit_weight_g'] ?? null;
        if ($this->normaliseUnit($unitName) === 'g') {
            $unitWeight = null;
        } elseif (!is_numeric($unitWeight) || (float)$unitWeight <= 0) {
            throw new CustomException('Dla materiału liczonego w sztukach podaj masę jednej sztuki większą od 0 g.', 'errors', 422);
        } else {
            $unitWeight = round((float)$unitWeight, 4);
        }

        return [
            'bdo_material_category' => $category,
            'packaging_usage_type' => $usageType,
            'packaging_unit_weight_g' => $unitWeight,
        ];
    }

    private function normaliseUnit(string $unit): string
    {
        $unit = mb_strtolower(trim($unit));
        return ShipmentPackagingCalculator::isGramUnit($unit) ? 'g' : $unit;
    }

    private function ppwrCalculationData(array $input, int $cartons, string $unit): array
    {
        $data = ['ppwr_packaging_units_total' => null, 'ppwr_total_weight_g' => null, 'ppwr_calculation_status' => 'COMPLETE'];
        if ($input['id_recipe'] === null) { $data['ppwr_calculation_status'] = 'MISSING_RECIPE'; return $data; }
        if ($input['material_id'] === null) { $data['ppwr_calculation_status'] = 'MISSING_PACKAGING'; return $data; }
        $calculation = ShipmentPackagingCalculator::calculate($cartons, (float)$input['units_per_carton'], $unit, $input['packaging_unit_weight_g'] !== null ? (float)$input['packaging_unit_weight_g'] : null);
        $data['ppwr_packaging_units_total'] = $calculation['packaging_units_total'];
        $data['ppwr_total_weight_g'] = $calculation['total_weight_g'];
        if ($calculation['total_weight_g'] === null) { $data['ppwr_calculation_status'] = 'MISSING_WEIGHT'; return $data; }
        if ($input['ppwr_profile_id'] === null) { $data['ppwr_calculation_status'] = 'MISSING_PROFILE'; return $data; }
        if (empty($input['ppwr_identification_number'])) $data['ppwr_calculation_status'] = 'MISSING_IDENTIFIER';
        return $data;
    }
}

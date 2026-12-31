<?php

namespace App\Repositories\Shipping\Packaging;

use App\Core\Helpers\BaseRepository;

class ShipmentPackagingRecordRepository extends BaseRepository
{
    protected string $table = 'shipment_packaging_record';

    protected $allowedColumns = [
        'id_shipment_log', 'status', 'evidence_basis', 'ppwr_evidence_basis', 'ppwr_generated_at',
        'id_employee_generated', 'confirmed_at', 'id_employee_confirmed'
    ];

    public function getByShipmentId(int $shipmentId): array
    {
        return $this->first(['id_shipment_log' => $shipmentId]);
    }

    /** Blokada wysyłki przed utworzeniem ewidencji (jedna na wysyłkę). */
    public function lockShipment(int $shipmentId): void
    {
        $this->query('SELECT id FROM shipment_log WHERE id = :id FOR UPDATE', ['id' => $shipmentId]);
    }

    /** Blokada ewidencji do końca transakcji : dwa kliknięcia naraz nie liczą tych samych pozycji dwa razy. */
    public function lock(int $recordId): void
    {
        $this->query('SELECT id FROM shipment_packaging_record WHERE id = :id FOR UPDATE', ['id' => $recordId]);
    }
}

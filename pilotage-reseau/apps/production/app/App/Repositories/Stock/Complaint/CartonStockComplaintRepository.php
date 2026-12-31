<?php

namespace App\Repositories\Stock\Complaint;
use App\Core\Helpers\BaseRepository;

/**
 * ShipmentLogModel class
 */
class CartonStockComplaintRepository extends BaseRepository
{


    protected string $table = 'carton_stock_complaint';

    protected $allowedColumns = [
        'id_carton',
        'shipping_date',
        'id_customer',
        'status'
    ];

    public function getCustomerByShippingDate($date)
    {
        $sql = "SELECT DISTINCT 
                    csc.id_customer,
                    cust.company
                FROM carton_stock_complaint csc 
                INNER JOIN customer cust 
                    ON csc.id_customer = cust.id
                WHERE status = 1 AND shipping_date = :shipping_date
                ORDER BY cust.company";
        return $this->query($sql, ['shipping_date' => $date]);
    }

    /** Kartony czekające na wysyłkę tego dnia, zablokowane do końca transakcji. @return list<int> */
    public function lockReady(int $customerId, string $shippingDate): array
    {
        $st = $this->db->prepare('SELECT id FROM carton_stock_complaint WHERE id_customer = ? AND shipping_date = ? AND status = 1 ORDER BY id FOR UPDATE');
        $st->execute([$customerId, $shippingDate]);
        return array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** Te kartony wyjechały (WZ i CMR wystawione). */
    public function markShipped(array $ids): bool
    {
        $st = $this->db->prepare('UPDATE carton_stock_complaint SET status = 2 WHERE status = 1 AND id IN (' . (implode(',', array_map('intval', $ids)) ?: '0') . ')');
        $st->execute();
        return $st->rowCount() === count($ids);
    }
}
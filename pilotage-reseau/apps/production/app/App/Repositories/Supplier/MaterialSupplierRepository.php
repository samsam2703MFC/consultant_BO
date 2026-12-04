<?php
namespace App\Repositories\Supplier;

use App\Core\Helpers\BaseRepository;

/**
 * Categort model class
 */
class MaterialSupplierRepository extends BaseRepository
{

    protected string $table = 'supplier';

    protected $allowedColumns = [
        'name',
        'phone',
        'email',
        'nip',
        'delivery_weekdays',
        'order_lang',
        'is_active'
    ];

    public function getActive()
    {
        $sql = "SELECT id, name, phone, email, is_active FROM $this->table WHERE is_active = 1 ORDER BY name";
        return $this->query($sql);
    }

    /** [456] Lista dostawców : aktywni albo wszyscy (aktywni najpierw), z e-mailem zamówień i dniami dostaw. */
    public function getForList(bool $all = false)
    {
        $sql = "SELECT id, name, phone, email, delivery_weekdays, is_active FROM $this->table" . ($all ? '' : ' WHERE is_active = 1') . " ORDER BY is_active DESC, name";
        return $this->query($sql) ?: [];
    }



}
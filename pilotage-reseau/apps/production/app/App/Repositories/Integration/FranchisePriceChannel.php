<?php
declare(strict_types=1);

namespace App\Repositories\Integration;

use PDO;

/**
 * Kto ustawia ceny w sklepie klienta : dwie drogi nigdy nie piszą do tego samego sklepu. Klient sieci powiązanej z aktywnym
 * połączeniem ma ceny z « Cennika franczyzowego » ; pozostali dostają cały cennik z asystenta cen (PricelistPusher).
 * Bez aktywnego i powiązanego połączenia (domyślnie, także przed migracją 292) lista jest pusta i nic się nie zmienia.
 */
class FranchisePriceChannel
{
    public function __construct(private PDO $db)
    {
    }

    /** Klienci z cenami z Cennika franczyzowego. @return array<int, array{connection_id:int, network:string}> id klienta => sieć */
    public function customers(): array
    {
        try {
            $rows = $this->db->query('SELECT c.id, fc.id AS connection_id, fc.name FROM customer c
                JOIN n_franchise_connection fc ON fc.network_id = c.franchise_network_id AND fc.is_active = 1')->fetchAll(PDO::FETCH_ASSOC);
        } catch (\PDOException $e) {
            // Tylko brak tabeli albo kolumny znaczy « jeszcze nie ma » ; inny błąd nie może po cichu włączyć drugiej drogi.
            if (in_array($e->errorInfo[0] ?? null, ['42S02', '42S22'], true)) return [];
            throw $e;
        }
        $out = [];
        foreach ($rows as $r) $out[(int) $r['id']] = ['connection_id' => (int) $r['connection_id'], 'network' => (string) $r['name']];
        return $out;
    }

    /** Aktywni klienci ze sklepem, ale bez wybranej sieci : asystent cen nadal wysyła im cennik. @return list<array{id:int, name:string}> */
    public function withoutNetwork(): array
    {
        return array_map(fn(array $r) => ['id' => (int) $r['id'], 'name' => (string) $r['company']], $this->db->query(
            "SELECT id, company FROM customer WHERE active = 1 AND NULLIF(franchisee_uid, '') IS NOT NULL AND franchise_network_id IS NULL ORDER BY company, id")->fetchAll(PDO::FETCH_ASSOC));
    }
}

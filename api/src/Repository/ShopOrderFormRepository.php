<?php

declare(strict_types=1);

namespace Marketing\Repository;

use Marketing\Support\Database;

/**
 * Le bon de commande de chaque boutique, hors de tout catalogue (migration 059, `mar_shop_order_form`) — seul endroit
 * avec du SQL pour lui : son titre, ses langues, les produits de son webshop qu'il montre, avec ou sans leur description
 * (migration 060). Pas de ligne : rien de réglé.
 */
final class ShopOrderFormRepository
{
    /** @return array{shopId:int, title:string, langs:list<string>, products:list<int>, descriptions:bool, updatedAt:string}|null */
    public function find(int $shopId): ?array
    {
        $statement = Database::connection()->prepare('SELECT shop_id, title, langs, products, descriptions, updated_at FROM mar_shop_order_form WHERE shop_id = :s');
        $statement->execute(['s' => $shopId]);
        $row = $statement->fetch();
        if ($row === false) {
            return null;
        }
        $products = json_decode((string) ($row['products'] ?? ''), true);

        return [
            'shopId'    => (int) $row['shop_id'],
            'title'     => (string) ($row['title'] ?? ''),
            'langs'     => array_values(array_intersect(['fr', 'nl'], explode(',', (string) $row['langs']))),
            'products'  => is_array($products) ? array_values(array_map('intval', array_filter($products, 'is_int'))) : [],
            'descriptions' => (int) $row['descriptions'] === 1,
            'updatedAt' => (string) $row['updated_at'],
        ];
    }

    /** @param list<string> $langs @param list<int> $products */
    public function save(int $shopId, string $title, array $langs, array $products, bool $descriptions = true): void
    {
        Database::connection()->prepare(
            'INSERT INTO mar_shop_order_form (shop_id, title, langs, products, descriptions) VALUES (:s, :t, :l, :p, :d)
             ON DUPLICATE KEY UPDATE title = VALUES(title), langs = VALUES(langs), products = VALUES(products),
                                     descriptions = VALUES(descriptions), updated_at = CURRENT_TIMESTAMP'
        )->execute(['s' => $shopId, 't' => $title !== '' ? $title : null, 'l' => implode(',', $langs), 'p' => json_encode($products), 'd' => $descriptions ? 1 : 0]);
    }
}

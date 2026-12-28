<?php
declare(strict_types=1);

namespace App\Services\Logistics;

/**
 * Vraies palettes de la hala face à la projection de Dzień wysyłki (palettes calculées depuis les commandes).
 *
 * Une vraie palette est liée au client et au jour dès son ouverture sur la tablette ; ses cartons sont scannés un à un.
 * Association, dans l'ordre (palettes prêtes ou parties d'abord, puis celles en construction, par numéro) :
 *  1. une palette d'un seul produit va à une palette pleine projetée de ce produit ;
 *  2. sinon (palette mélangée, ou palette pleine en plus), à la palette projetée restante qui partage le plus de cartons ;
 *  3. ce qui ne trouve pas de place est « ponad projekcję » (en trop).
 * Classe sans base ni état : tests/logistics_real_pallets_test.php.
 */
final class RealPalletMatcher
{
    public const STATES = [1 => 'w budowie', 2 => 'gotowa', 3 => 'wysłana'];

    /**
     * Lignes de LogisticsRepository::realPallets() → palettes groupées par client.
     * @return array<int, list<array{id:int, code:string, customer_id:?int, customer:string, status:int, state:string, last:?string, items:list<array{product_id:int, product:string, cartons:int}>, cartons:int, kg:float}>>
     */
    public static function group(array $rows, float $tareKg): array
    {
        $pallets = [];
        foreach ($rows as $r) {
            $id = (int) $r['id_palet'];
            $status = (int) $r['status'];
            $pallets[$id] ??= ['id' => $id, 'code' => 'P-' . $id, 'customer_id' => $r['id_customer'] !== null ? (int) $r['id_customer'] : null,
                'customer' => (string) ($r['customer'] ?? ''), 'status' => $status, 'state' => self::STATES[$status] ?? 'nieznany',
                'last' => $r['last_update_date'] ?? null, 'items' => [], 'cartons' => 0, 'kg' => $tareKg];
            $n = (int) ($r['cartons'] ?? 0);
            if ($r['id_product'] === null || $n <= 0) continue;
            $pallets[$id]['items'][] = ['product_id' => (int) $r['id_product'], 'product' => (string) $r['product'], 'cartons' => $n];
            $pallets[$id]['cartons'] += $n;
            $pallets[$id]['kg'] += $n * (float) ($r['ppc'] ?? 0) * (float) ($r['weight_g'] ?? 0) / 1000;
        }
        $out = [];
        foreach ($pallets as $p) {
            $p['kg'] = round($p['kg'], 1);
            $out[$p['customer_id'] ?? 0][] = $p;
        }
        return $out;
    }

    /**
     * @param list<array{kind:string, items:list<array{product_id?:?int, cartons:int|float}>}> $projected palettes projetées du client, dans l'ordre affiché
     * @param list<array> $real vraies palettes du client (group())
     * @param array<int, float> $ordered produit → kartony commandés
     * @return array{match: array<int, array>, pallets: list<array>, extra: int, ready: int, building: int, shipped: int, count: int}
     *         match : index de la palette projetée → vraie palette (avec fill = kartony réels / kartony projetés)
     */
    public static function match(array $projected, array $real, array $ordered): array
    {
        usort($real, fn($a, $b) => [$a['status'] === 1, $a['id']] <=> [$b['status'] === 1, $b['id']]);
        $content = [];
        foreach ($projected as $i => $p) {
            foreach ($p['items'] as $it) {
                if (($it['product_id'] ?? null) === null) continue;
                $content[$i][(int) $it['product_id']] = ($content[$i][(int) $it['product_id']] ?? 0) + (float) $it['cartons'];
            }
        }
        $free = array_fill_keys(array_keys($projected), true);
        $match = [];
        $out = [];
        foreach ($real as $r) {
            $mine = [];
            foreach ($r['items'] as $it) $mine[$it['product_id']] = ($mine[$it['product_id']] ?? 0) + $it['cartons'];
            $target = null;
            // 1. Palette d'un seul produit → palette pleine projetée du même produit.
            if (count($mine) === 1) {
                $pid = array_key_first($mine);
                foreach ($projected as $i => $p) {
                    if ($free[$i] && $p['kind'] === 'full' && array_keys($content[$i] ?? []) === [$pid]) { $target = $i; break; }
                }
            }
            // 2. Sinon la palette restante qui partage le plus de kartony (une palette mélangée projetée d'abord, à égalité).
            if ($target === null && $mine) {
                $best = 0.0;
                foreach ($projected as $i => $p) {
                    if (!$free[$i]) continue;
                    $overlap = 0.0;
                    foreach ($mine as $pid => $n) $overlap += min($n, $content[$i][$pid] ?? 0);
                    $score = $overlap + ($p['kind'] !== 'full' ? 0.5 : 0);
                    if ($overlap > 0 && $score > $best) { $best = $score; $target = $i; }
                }
            }
            // Palette encore vide (ouverte, aucun carton) : la première palette projetée libre l'attend.
            if ($target === null && !$mine && $r['status'] === 1) {
                foreach ($projected as $i => $p) if ($free[$i]) { $target = $i; break; }
            }
            $planned = $target !== null ? array_sum($content[$target] ?? []) : 0;
            $r['target'] = $target;
            $r['fill'] = $planned > 0 ? ['cartons' => $r['cartons'], 'of' => (int) round($planned)] : null;
            // Produits sur la palette qu'aucune commande du jour ne demande à ce client.
            $r['unordered'] = array_values(array_map(fn($it) => $it['product'], array_filter($r['items'], fn($it) => ($ordered[$it['product_id']] ?? 0) <= 0)));
            if ($target !== null) { $free[$target] = false; $match[$target] = $r; }
            $out[] = $r;
        }
        usort($out, fn($a, $b) => [$a['target'] ?? PHP_INT_MAX, $a['id']] <=> [$b['target'] ?? PHP_INT_MAX, $b['id']]);
        return [
            'match' => $match, 'pallets' => $out,
            'extra' => count(array_filter($out, fn($r) => $r['target'] === null)),
            'ready' => count(array_filter($out, fn($r) => $r['status'] === 2)),
            'building' => count(array_filter($out, fn($r) => $r['status'] === 1)),
            'shipped' => count(array_filter($out, fn($r) => $r['status'] === 3)),
            'count' => count($out),
        ];
    }

    /**
     * Par produit : kartony commandés, déjà sur une vraie palette, reste à palettiser.
     * @param array<int, array{name:string, cartons:float}> $ordered produit → nom et kartony commandés
     * @return list<array{product_id:int, product:string, ordered:float, on_pallets:int, left:float, over:float}>
     */
    public static function products(array $ordered, array $real): array
    {
        $on = [];
        $names = [];
        foreach ($real as $r) foreach ($r['items'] as $it) {
            $on[$it['product_id']] = ($on[$it['product_id']] ?? 0) + $it['cartons'];
            $names[$it['product_id']] = $it['product'];
        }
        $out = [];
        foreach ($ordered + array_fill_keys(array_keys($on), null) as $pid => $o) {
            $want = (float) ($ordered[$pid]['cartons'] ?? 0);
            $have = (int) ($on[$pid] ?? 0);
            $out[] = ['product_id' => (int) $pid, 'product' => $ordered[$pid]['name'] ?? $names[$pid] ?? '?', 'ordered' => $want, 'on_pallets' => $have,
                'left' => max(0.0, $want - $have), 'over' => max(0.0, $have - $want)];
        }
        usort($out, fn($a, $b) => [$a['left'] <= 0, $a['product']] <=> [$b['left'] <= 0, $b['product']]);
        return $out;
    }
}

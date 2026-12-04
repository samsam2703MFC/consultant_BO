<?php
declare(strict_types=1);

namespace App\Services\Recipe;

use App\Core\TransactionManager;
use App\Domain\Product\ProductLogistics;
use App\Repositories\Workshop\ItemRepository;
use App\Repositories\Workshop\RecipeProducerRepository;
use App\Services\Material\MaterialService;
use App\Services\Workshop\Product\CompositionProducerService;

/**
 * [460] C-13 : jedyne wejście tworzenia półproduktu (POST /ajax/semi-products/quick), wspólne dla okna « Nowy półprodukt »
 * na liście Receptury › Półprodukty, w asystencie nowego produktu i w karcie produktu (dawna strona /semi-products/new
 * przekierowuje na listę z otwartym oknem).
 *
 * Okno : nazwa, grupa, która robi, wydajność partii (partia produkcyjna karty, w jednostce półproduktu), przydatność
 * (trwałość w pracowni, dni), receptura « od razu » (karta półproduktu na zakładce Receptura) albo « później » (półprodukt
 * bez składników, koszt 0 do czasu uzupełnienia). Przyjmuje też wszystko, co zapisywał dawny formularz : surowce,
 * kompozycje, czynności przygotowania, instrukcję i kompetencje. Półprodukt ma zawsze swoją kartę (n_prod_item) —
 * jedna karta na artykuł. Wszystko w jednej transakcji : błąd = nic nie zostaje zapisane.
 */
final class SemiProductQuickService
{
    public const RECIPE_CHOICES = ['now', 'later'];
    /** wydajność partii : > 0, do 1 000 000 (jednostka półproduktu) */
    public const BATCH_MAX = 1000000;
    /** Wydajność i przydatność w jednostce karty półproduktu (receptura półproduktu = 1 szt.). */
    public const UNIT = 'szt';

    public function __construct(
        private SemiProductService $semiProducts,
        private MaterialService $materials,
        private CompositionService $compositions,
        private PreparationService $preparations,
        private RecipeExtrasService $extras,
        private RecipeProducerRepository $producers,
        private CompositionProducerService $producerService,
        private ItemRepository $items,
        private TransactionManager $tx,
    ) {
    }

    /** Dane okna : grupy, które robią półprodukty, i zakres przydatności. */
    public function options(): array
    {
        return [
            'groups' => array_map(fn($g) => ['id' => (int) $g['id'], 'name' => (string) $g['name_pl'], 'name_fr' => (string) ($g['name_fr'] ?? '')], $this->producers->groups()),
            'shelf_life' => ProductLogistics::SHELF_LIFE,
            'unit' => self::UNIT,
        ];
    }

    /**
     * @return array{ok: bool, status: int, message: string, errors?: array<string,string>, data?: array}
     */
    public function create(array $in, ?int $userId): array
    {
        [$data, $errors] = $this->validate($in);
        if ($errors) return ['ok' => false, 'status' => 422, 'message' => implode(' ', array_unique(array_values($errors))), 'errors' => $errors];

        $result = $this->tx->execute(function () use ($data, $userId) {
            $id = (int) $this->semiProducts->insert($data['recipe']);
            if ($id <= 0) throw new \RuntimeException('INSERT_SEMI_PRODUCT_ERROR');
            // Grupa, która robi : n_recipe_producer + karta półproduktu w tej grupie (jak lista receptur i karta produktu).
            if ($data['group_id'] !== null) $this->producerService->set($id, $data['group_id'], $userId);
            $itemId = $this->items->idForRecipe($id) ?? $this->createCard($id, $userId);
            $settings = array_filter(['batch_multiple' => $data['batch'], 'shelf_life_workshop_days' => $data['shelf_life_days']], fn($v) => $v !== null);
            if ($settings) $this->items->saveSettings($itemId, $settings + ['updated_by' => $userId]);
            // Instrukcja i kompetencje (dawny formularz) : problem jednej części nie cofa półproduktu, trafia do komunikatu.
            $problems = $data['extras'] ? $this->extras->save($id, $data['extras'], true, $userId) : [];
            return ['id' => $id, 'item_id' => $itemId, 'problems' => $problems];
        });

        $id = $result['id'];
        $empty = !$data['recipe']['material_data'] && !$data['recipe']['composition_data'];
        return ['ok' => true, 'status' => 201,
            'message' => 'Półprodukt « ' . $data['recipe']['name'] . ' » utworzony.' . ($empty ? ' Receptura do uzupełnienia.' : '')
                . ($result['problems'] ? ' ' . implode(' ', $result['problems']) : ''),
            'data' => [
                'id' => $id,
                'name' => $data['recipe']['name'],
                'unit_name' => self::UNIT,
                'group_id' => $data['group_id'],
                'item_id' => $result['item_id'],
                'recipe' => $data['choice'],
                'empty_recipe' => $empty,
                'card_url' => self::cardUrl($result['item_id']),
                'edit_url' => '/semi-products/' . $id . '/edit',
                // Z karty produktu (dawne ?for_product=) : receptura produktu z nowym półproduktem na liście.
                'next' => $data['for_product'] !== null ? '/recipes/new?' . http_build_query(['product' => $data['for_product'], 'add_sfp' => $id]) : null,
            ]];
    }

    /** Karta półproduktu na zakładce Receptura (krok 4 karty), adres bez prefiksu aplikacji. */
    public static function cardUrl(int $itemId): string
    {
        return '/workshop/products#/item/' . $itemId . '/4';
    }

    /** @return array{0: array, 1: array<string,string>} */
    public function validate(array $in): array
    {
        $errors = [];
        $name = trim((string) (is_scalar($in['name'] ?? null) ? $in['name'] : ''));
        if ($name === '' || mb_strlen($name) > 255) $errors['name'] = 'Nazwa : od 1 do 255 znaków.';

        $choice = (string) (is_scalar($in['recipe'] ?? null) ? $in['recipe'] : 'now');
        if (!in_array($choice, self::RECIPE_CHOICES, true)) $errors['recipe'] = 'Receptura : « od razu » albo « później ».';

        $group = null;
        if (($in['group_id'] ?? null) !== null && ($in['group_id'] ?? '') !== '') {
            $group = filter_var($in['group_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($group === false || !$this->producers->groupExists($group)) { $errors['group_id'] = 'Nieznana grupa.'; $group = null; }
        }

        $batch = self::decimal($in['batch'] ?? null);
        if ($batch === false || ($batch !== null && ($batch <= 0 || $batch > self::BATCH_MAX))) { $errors['batch'] = 'Wydajność partii : liczba większa od zera.'; $batch = null; }

        $shelf = null;
        if (($in['shelf_life_days'] ?? null) !== null && ($in['shelf_life_days'] ?? '') !== '') {
            [$min, $max] = ProductLogistics::SHELF_LIFE;
            $shelf = filter_var($in['shelf_life_days'], FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
            if ($shelf === false) { $errors['shelf_life_days'] = "Przydatność : od {$min} do {$max} dni."; $shelf = null; }
        }

        $forProduct = null;
        if (($in['for_product'] ?? null) !== null && ($in['for_product'] ?? '') !== '') {
            $forProduct = filter_var($in['for_product'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        }

        // Składniki dawnego formularza (opcjonalne) : surowce i kompozycje {id, quantity}, czynności {id, duration_second}.
        $materials = $this->lines($in['materials'] ?? [], array_column($this->materials->getAll() ?: [], 'name', 'id'), 'materials', 'surowiec', $errors);
        $compositions = $this->lines($in['compositions'] ?? [], array_column($this->compositions->getAll() ?: [], 'name', 'id'), 'compositions', 'kompozycja', $errors);
        $preparation = [];
        $prepTypes = array_column($this->preparations->getPreparationTypes() ?: [], 'name', 'id');
        foreach (is_array($in['preparation'] ?? null) ? $in['preparation'] : [] as $p) {
            $pid = filter_var($p['id'] ?? null, FILTER_VALIDATE_INT);
            $sec = filter_var($p['duration_second'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 86400 * 7]]);
            if ($pid === false || !isset($prepTypes[$pid])) { $errors['preparation'] = 'Nieznana czynność przygotowania.'; continue; }
            if ($sec === false) { $errors['preparation'] = 'Czas czynności : liczba sekund od 0.'; continue; }
            $preparation[$pid] = ['id_preparation' => $pid, 'name' => (string) $prepTypes[$pid], 'duration_second' => $sec];
        }

        $extras = [];
        if (isset($in['steps_text']) && is_string($in['steps_text'])) $extras['steps_text'] = $in['steps_text'];
        if (isset($in['competency_ids']) && is_array($in['competency_ids'])) $extras += ['competencies_present' => '1', 'competency_ids' => $in['competency_ids']];

        $recipe = ['name' => $name, 'material_data' => $materials, 'composition_data' => $compositions];
        if ($preparation) $recipe['preparation_type'] = array_values($preparation);
        if (!$errors && !$this->semiProducts->validate($recipe, false)) {
            foreach ($this->semiProducts->errors() as $i => $m) $errors['recipe_' . $i] = $m;
        }

        return [['recipe' => $recipe, 'choice' => $choice, 'group_id' => $group, 'batch' => $batch, 'shelf_life_days' => $shelf,
            'for_product' => $forProduct, 'extras' => $extras], $errors];
    }

    /** @return array<int, array{id:int, name:string, quantity:float}> */
    private function lines(mixed $raw, array $known, string $field, string $label, array &$errors): array
    {
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $l) {
            $id = filter_var($l['id'] ?? null, FILTER_VALIDATE_INT);
            $qty = self::decimal($l['quantity'] ?? null);
            if ($id === false || !isset($known[$id])) { $errors[$field] = 'Nieznany składnik (' . $label . ').'; continue; }
            if ($qty === false || $qty === null || $qty <= 0 || $qty > 2147483647) { $errors[$field] = 'Ilość składnika (' . $label . ') : liczba większa od zera.'; continue; }
            if (isset($out[$id])) { $errors[$field] = 'Ten sam składnik (' . $label . ') występuje dwa razy.'; continue; }
            $out[$id] = ['id' => $id, 'name' => (string) $known[$id], 'quantity' => $qty];
        }
        return $out;
    }

    /** null = brak, false = nie liczba ; przecinek dziesiętny przyjęty. */
    public static function decimal(mixed $v): float|false|null
    {
        if ($v === null || $v === '') return null;
        if (is_int($v) || is_float($v)) return (float) $v;
        if (!is_string($v)) return false;
        $v = str_replace([' ', "\u{00A0}", ','], ['', '', '.'], trim($v));
        return is_numeric($v) ? (float) $v : false;
    }

    /** Karta półproduktu bez grupy (grupa : CompositionProducerService::ensureItem) — te same ustawienia początkowe. */
    private function createCard(int $recipeId, ?int $userId): int
    {
        $id = $this->items->insert(['item_type' => 'semi', 'id_recipe' => $recipeId, 'base_unit' => self::UNIT]);
        $this->items->saveSettings($id, ['mode' => 'MTO', 'never_frozen' => 0, 'id_primary_group' => null, 'status' => 'validated', 'wizard_step' => 1, 'updated_by' => $userId]);
        return $id;
    }
}

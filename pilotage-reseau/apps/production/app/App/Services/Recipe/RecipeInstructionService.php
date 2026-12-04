<?php
declare(strict_types=1);

namespace App\Services\Recipe;

use App\Core\TransactionManager;
use App\Exceptions\CustomException;
use App\Repositories\Workshop\RecipeInstructionRepository;
use App\Services\Utils\DataUrlImage;

/**
 * [465] Instrukcje receptur (décisions du 04.12.2026, maquettes 1 à 5). Les étapes illustrées vivent sur la recette
 * (product_recipe.id), pour les półprodukty comme pour les produits finis.
 *  - Brouillon : créé à la première ouverture, avec les anciennes étapes texte de la recette et, pour un produit fini,
 *    les photos et légendes des emplacements 1–4 de la fiche produit (octets copiés ; rien n'est supprimé de la fiche).
 *  - Assistant bureau (lot A) : étapes, références qualité « Dobry » / « Niedobry » (avec raison), raisons du produit.
 *  - Tablette (lot B) : recordStep / addQualityRef ajoutent au brouillon ; la tablette affiche published() seulement.
 *  - Approbation : version + 1, instantané published_json. Une modification ensuite → « zmieniona od vN » (changed = 1),
 *    l'instantané approuvé reste affiché sur la tablette jusqu'à la prochaine approbation.
 *
 * API stable pour les lots B et C : forEditor, save, approve, published, addPhoto, recordStep, addQualityRef, photo.
 */
final class RecipeInstructionService
{
    public const TAGS = ['haccp', 'bhp', 'quality'];
    public const CONTROLS = ['none', 'check', 'value', 'photo'];
    public const SOURCES = ['tablet', 'desk'];
    public const MAX_REFS = 6;
    public const PHOTO_MAX = 2_500_000;
    public const MAX_MINUTES = 1440;
    private const TYPES = [1 => 'composition', 2 => 'semi', 3 => 'product'];
    private const KIND_LABEL = ['good' => 'Dobry', 'bad' => 'Niedobry'];

    public function __construct(private RecipeInstructionRepository $repo, private TransactionManager $tx)
    {
    }

    /** Assistant bureau : instruction de la recette (brouillon créé au premier appel). */
    public function forEditor(int $recipeId, ?int $userId): array
    {
        $recipe = $this->recipeOr404($recipeId);
        $instr = $this->repo->byRecipe($recipeId) ?? $this->createDraft($recipeId, $recipe, $userId);
        return $this->payload($recipe, $instr);
    }

    /**
     * Enregistrement de l'assistant : étapes, références qualité et raisons, en une transaction.
     * $input = {steps: [{title, body, tag, minutes, control, value_min, value_max, value_unit, photo_id}],
     *           quality: [{kind: good|bad, photo_id, caption, reason_code}], reasons: [code]}
     */
    public function save(int $recipeId, array $input, ?int $userId): array
    {
        $recipe = $this->recipeOr404($recipeId);
        $instr = $this->repo->byRecipe($recipeId) ?? $this->createDraft($recipeId, $recipe, $userId);
        $reasonCodes = array_column($this->repo->reasons(), 'code');
        $steps = [];
        foreach (array_values((array) ($input['steps'] ?? [])) as $i => $s) $steps[] = $this->normStep((array) $s, 'Etap ' . ($i + 1));
        $refs = [];
        $n = ['good' => 0, 'bad' => 0];
        foreach ((array) ($input['quality'] ?? []) as $r) {
            $kind = (string) (((array) $r)['kind'] ?? '');
            if (!isset(self::KIND_LABEL[$kind])) throw new CustomException('Jakość : nieznany rodzaj wzorca.', 'errors', 422);
            $n[$kind]++;
            if ($n[$kind] > self::MAX_REFS) throw new CustomException('Jakość : najwyżej ' . self::MAX_REFS . ' zdjęć « ' . self::KIND_LABEL[$kind] . ' ».', 'errors', 422);
            $refs[] = $this->normRef((array) $r, 'Jakość · ' . self::KIND_LABEL[$kind] . ' ' . $n[$kind], $reasonCodes);
        }
        $reasons = [];
        foreach ((array) ($input['reasons'] ?? []) as $c) {
            if (!in_array((string) $c, $reasonCodes, true)) throw new CustomException('Jakość : nieznany powód « ' . mb_substr((string) $c, 0, 24) . ' ».', 'errors', 422);
            $reasons[] = (string) $c;
        }
        // Une raison utilisée par une photo « Niedobry » est toujours proposée sur la tablette.
        foreach ($refs as $r) if ($r['reason_code'] !== null) $reasons[] = $r['reason_code'];
        $photos = array_merge(array_filter(array_column($steps, 'photo_id')), array_column($refs, 'photo_id'));
        $known = $this->repo->existingPhotos($photos);
        foreach ($photos as $p) if (!isset($known[$p])) throw new CustomException('Nie znaleziono zdjęcia — dodaj je jeszcze raz.', 'errors', 422);
        $id = (int) $instr['id'];
        $this->tx->execute(function () use ($id, $steps, $refs, $reasons, $userId) {
            $this->repo->replaceSteps($id, $steps);
            $this->repo->replaceQualityRefs($id, $refs);
            $this->repo->replaceReasons($id, array_values(array_unique($reasons)));
            $this->touch($id, ['updated_by' => $userId, 'updated_by_employee' => null]);
        });
        return $this->forEditor($recipeId, $userId);
    }

    /** Approbation : refusée sans étape ou sans changement ; version + 1, changed = 0, instantané publié. */
    public function approve(int $recipeId, ?int $userId): array
    {
        $recipe = $this->recipeOr404($recipeId);
        $instr = $this->repo->byRecipe($recipeId) ?? $this->createDraft($recipeId, $recipe, $userId);
        $id = (int) $instr['id'];
        $snap = $this->snapshot($id);
        if (!$snap['steps']) throw new CustomException('Instrukcja bez etapów — dodaj co najmniej jeden etap.', 'errors', 422);
        $version = (int) $instr['version'];
        if ($version > 0 && !(int) $instr['changed']) throw new CustomException('Brak zmian od wersji v' . $version . '.', 'errors', 409);
        $now = date('Y-m-d H:i:s');
        $published = ['recipe_id' => $recipeId, 'recipe_name' => $this->name($recipe), 'version' => $version + 1, 'approved_at' => $now] + $snap;
        $this->repo->update($id, ['version' => $version + 1, 'changed' => 0, 'approved_by' => $userId, 'approved_at' => $now,
            'published_json' => json_encode($published, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        return $this->forEditor($recipeId, $userId);
    }

    /** Instantané approuvé pour la tablette (null : jamais approuvée). */
    public function published(int $recipeId): ?array
    {
        $instr = $this->repo->byRecipe($recipeId);
        if ($instr === null || (int) $instr['version'] === 0 || $instr['published_json'] === null) return null;
        $p = json_decode((string) $instr['published_json'], true);
        return is_array($p) ? $p : null;
    }

    /**
     * [465] Tablette jakości (maquette 5) : références « Dobry » / « Niedobry » de la version approuvée et raisons
     * « Niedobry » proposées — celles de l'instruction approuvée (encore actives), sinon toute la liste active.
     * $recipeId null (article sans recette) : la liste active seule.
     * @return array{version:int, good:list<array>, bad:list<array>, reasons:list<array{code:string,label:string}>, product_reasons:bool}
     */
    public function qualityGuide(?int $recipeId, bool $fr = false): array
    {
        $pub = $recipeId !== null ? $this->published($recipeId) : null;
        $active = $this->repo->reasonsByCode();
        $label = fn(array $r) => ['code' => (string) $r['code'], 'label' => (string) ($fr ? $r['label_fr'] : $r['label_pl'])];
        $reasons = [];
        foreach ((array) ($pub['reasons'] ?? []) as $r) if (isset($active[$r['code'] ?? ''])) $reasons[] = $label($active[$r['code']]);
        $reasonOf = function (array $q) use ($active, $label, $fr): ?string {
            $code = $q['reason_code'] ?? null;
            if ($code === null) return null;
            if (isset($active[$code])) return $label($active[$code])['label'];
            return (string) (($fr ? ($q['reason_fr'] ?? null) : ($q['reason_pl'] ?? null)) ?? $code);
        };
        $refs = fn(string $kind) => array_map(fn($q) => ['photo_id' => (int) $q['photo_id'], 'caption' => $q['caption'] ?? null,
            'reason_code' => $q['reason_code'] ?? null, 'reason' => $reasonOf($q)], array_values((array) ($pub['quality'][$kind] ?? [])));
        return ['version' => (int) ($pub['version'] ?? 0), 'good' => $refs('good'), 'bad' => $refs('bad'),
            'reasons' => $reasons ?: array_values(array_map($label, $active)), 'product_reasons' => (bool) $reasons];
    }

    /** Photo (data URL JPEG, PNG ou WebP, réduite à 1600 px par le navigateur ou la tablette) → id. */
    public function addPhoto(string $dataUrl, string $source, ?int $userId, ?int $employeeId): int
    {
        if (!in_array($source, self::SOURCES, true)) throw new CustomException('Nieznane źródło zdjęcia.', 'errors', 422);
        // Taille décodée estimée avant le décodage : message en clair « 2,5 MB » (DataUrlImage arrondit à l'entier).
        $comma = strpos($dataUrl, ',');
        if ($comma !== false && (int) floor((strlen($dataUrl) - $comma - 1) * 3 / 4) - 2 > self::PHOTO_MAX) {
            throw new CustomException('Zdjęcie za duże (najwyżej 2,5 MB).', 'errors', 422);
        }
        $img = DataUrlImage::parse($dataUrl, self::PHOTO_MAX);
        return $this->repo->insertPhoto($img['mime'], $img['bytes'], $source, $userId, $employeeId);
    }

    /**
     * Tablette (lot B) : étape enregistrée en direct, ajoutée à la fin du brouillon. $step = champs d'une étape (comme save)
     * + photo (data URL, facultative) ou photo_id. @return array l'étape telle que l'assistant la montre (avec « no »)
     */
    public function recordStep(int $recipeId, array $step, int $employeeId): array
    {
        $recipe = $this->recipeOr404($recipeId);
        $instr = $this->repo->byRecipe($recipeId) ?? $this->createDraft($recipeId, $recipe, null);
        return $this->appendStep((int) $instr['id'], $step, $employeeId);
    }

    /** Étape ajoutée à la fin d'une instruction (recette ou produit de test), photo en data URL ou photo_id. */
    private function appendStep(int $id, array $step, int $employeeId): array
    {
        $sort = $this->repo->nextStepSort($id);
        $norm = $this->normStep($step, 'Etap ' . $sort);
        $stepId = $this->tx->execute(function () use ($id, $step, $norm, $employeeId) {
            if (is_string($step['photo'] ?? null) && $step['photo'] !== '') $norm['photo_id'] = $this->addPhoto($step['photo'], 'tablet', null, $employeeId);
            elseif ($norm['photo_id'] !== null && !$this->repo->existingPhotos([$norm['photo_id']])) throw new CustomException('Nie znaleziono zdjęcia.', 'errors', 422);
            $stepId = $this->repo->insertStep($id, $this->repo->nextStepSort($id), $norm);
            $this->touch($id, ['updated_by' => null, 'updated_by_employee' => $employeeId]);
            return $stepId;
        });
        foreach ($this->repo->steps($id) as $i => $s) if ((int) $s['id'] === $stepId) return ['no' => $i + 1] + $this->stepOut($s);
        throw new CustomException('Nie zapisano etapu.', 'errors', 500);
    }

    /**
     * Tablette (lot B) : référence qualité ajoutée au brouillon. $ref = {kind: good|bad, photo (data URL) ou photo_id,
     * caption, reason_code (obligatoire si bad)}. La raison rejoint les raisons proposées du produit. @return array
     */
    public function addQualityRef(int $recipeId, array $ref, int $employeeId): array
    {
        $recipe = $this->recipeOr404($recipeId);
        $instr = $this->repo->byRecipe($recipeId) ?? $this->createDraft($recipeId, $recipe, null);
        return $this->appendRef((int) $instr['id'], $ref, $employeeId);
    }

    /** Référence qualité ajoutée à une instruction (recette ou produit de test). */
    private function appendRef(int $id, array $ref, int $employeeId): array
    {
        $kind = (string) ($ref['kind'] ?? '');
        if (!isset(self::KIND_LABEL[$kind])) throw new CustomException('Jakość : nieznany rodzaj wzorca.', 'errors', 422);
        $count = $this->repo->countQualityRefs($id, $kind);
        if ($count >= self::MAX_REFS) throw new CustomException('Jakość : najwyżej ' . self::MAX_REFS . ' zdjęć « ' . self::KIND_LABEL[$kind] . ' ».', 'errors', 422);
        $hasData = is_string($ref['photo'] ?? null) && $ref['photo'] !== '';
        $norm = $this->normRef(['photo_id' => $hasData ? -1 : ($ref['photo_id'] ?? null)] + $ref, 'Jakość · ' . self::KIND_LABEL[$kind] . ' ' . ($count + 1), array_column($this->repo->reasons(), 'code'));
        $refId = $this->tx->execute(function () use ($id, $ref, $norm, $hasData, $count, $employeeId) {
            if ($hasData) $norm['photo_id'] = $this->addPhoto($ref['photo'], 'tablet', null, $employeeId);
            elseif (!$this->repo->existingPhotos([$norm['photo_id']])) throw new CustomException('Nie znaleziono zdjęcia.', 'errors', 422);
            $refId = $this->repo->insertQualityRef($id, $count + 1, $norm);
            if ($norm['reason_code'] !== null) $this->repo->addReason($id, $norm['reason_code']);
            $this->touch($id, ['updated_by' => null, 'updated_by_employee' => $employeeId]);
            return $refId;
        });
        foreach ($this->repo->qualityRefs($id) as $q) if ((int) $q['id'] === $refId) return $this->refOut($q);
        throw new CustomException('Nie zapisano wzorca.', 'errors', 500);
    }

    // --- [465] B2 : Nowy produkt z tabletu — instruction du produit de test (avant la recette ERP) ------------------------
    // Les étapes (recette et wykończenie), photos et références qualité saisies sur la tablette vivent dans une instruction
    // rattachée au produit de test (id_test_product) ; au lancement, elle rejoint la recette du produit créé.

    /** Instruction du produit de test ; créée vide au premier besoin ($create). */
    public function devInstruction(int $testId, bool $create = true): ?array
    {
        $i = $this->repo->byTestProduct($testId);
        if ($i !== null || !$create) return $i;
        try {
            $this->repo->insert(['id_recipe' => null, 'id_test_product' => $testId, 'version' => 0, 'changed' => 0]);
        } catch (\PDOException $e) {
            if ($e->getCode() !== '23000') throw $e;   // deux appels simultanés : l'autre l'a créée
        }
        return $this->repo->byTestProduct($testId);
    }

    /** Étapes (avec phase, températures) et références qualité du produit de test ; vide sans instruction. */
    public function devContent(int $testId): array
    {
        $i = $this->repo->byTestProduct($testId);
        if ($i === null) return ['steps' => [], 'quality' => [], 'reasons' => []];
        return ['steps' => array_map(fn($s) => $this->stepOut($s), $this->repo->steps((int) $i['id'])),
            'quality' => array_map(fn($q) => $this->refOut($q), $this->repo->qualityRefs((int) $i['id'])),
            'reasons' => $this->repo->reasonCodes((int) $i['id'])];
    }

    public function recordDevStep(int $testId, array $step, int $employeeId): array
    {
        return $this->appendStep((int) $this->devInstruction($testId)['id'], $step, $employeeId);
    }

    public function addDevQualityRef(int $testId, array $ref, int $employeeId): array
    {
        return $this->appendRef((int) $this->devInstruction($testId)['id'], $ref, $employeeId);
    }

    /** Retrait d'une étape ou d'une référence (la photo reste en base). */
    public function removeDevItem(int $testId, string $what, int $itemId, int $employeeId): void
    {
        $i = $this->repo->byTestProduct($testId) ?? throw new CustomException('Nie znaleziono.', 'errors', 404);
        $ok = $what === 'step' ? $this->repo->deleteStep((int) $i['id'], $itemId) : $this->repo->deleteQualityRef((int) $i['id'], $itemId);
        if (!$ok) throw new CustomException('Nie znaleziono.', 'errors', 404);
        $this->touch((int) $i['id'], ['updated_by' => null, 'updated_by_employee' => $employeeId]);
    }

    /**
     * Lancement : l'instruction du produit de test rejoint la recette du produit créé — reprise telle quelle si la recette
     * n'en a pas, sinon ses étapes et références s'ajoutent à la fin du brouillon (« zmieniona » si déjà approuvée).
     * @return int étapes rattachées
     */
    public function attachDevToRecipe(int $testId, int $recipeId): int
    {
        $dev = $this->repo->byTestProduct($testId);
        if ($dev === null) return 0;
        $n = count($this->repo->steps((int) $dev['id']));
        $target = $this->repo->byRecipe($recipeId);
        $this->tx->execute(function () use ($dev, $target, $recipeId) {
            if ($target === null) {
                $this->repo->update((int) $dev['id'], ['id_recipe' => $recipeId, 'id_test_product' => null]);
                return;
            }
            $this->repo->moveContent((int) $dev['id'], (int) $target['id']);
            $this->touch((int) $target['id'], ['updated_by_employee' => $dev['updated_by_employee']]);
        });
        return $n;
    }

    /** @return array{mime: string, bytes: string}|null */
    public function photo(int $id): ?array
    {
        return $this->repo->photo($id);
    }

    /**
     * Fiche produit (lecture) : étapes de l'instruction de la recette du produit, état, lien vers l'assistant. Rien n'est
     * créé ici : sans instruction, seulement le nombre d'anciennes étapes texte.
     */
    public function forProductCard(int $productId): ?array
    {
        $recipeId = $this->repo->recipeOfProduct($productId);
        if ($recipeId === null) return null;
        $instr = $this->repo->byRecipe($recipeId);
        $base = ['recipe_id' => $recipeId, 'url' => '/recipe-instructions/' . $recipeId];
        if ($instr === null) return $base + ['exists' => false, 'state' => 'none', 'state_label' => 'brak instrukcji', 'version' => 0,
            'steps' => [], 'text_steps' => count($this->repo->textSteps($recipeId)), 'quality' => ['good' => 0, 'bad' => 0]];
        $q = ['good' => 0, 'bad' => 0];
        foreach ($this->repo->qualityRefs((int) $instr['id']) as $r) $q[$r['kind']]++;
        return $base + ['exists' => true, 'version' => (int) $instr['version']] + $this->state($instr) + [
            'steps' => array_map(fn($s) => ['title' => $s['title'], 'photo_id' => $s['id_photo'] !== null ? (int) $s['id_photo'] : null, 'tag' => $s['tag'],
                'minutes' => $s['minutes'] !== null ? (int) $s['minutes'] : null], $this->repo->steps((int) $instr['id'])),
            'quality' => $q];
    }

    // --- Brouillon ------------------------------------------------------------------------------------------------------

    /** Premier brouillon : anciennes étapes texte, puis étapes photo de la fiche produit (copie des octets). */
    private function createDraft(int $recipeId, array $recipe, ?int $userId): array
    {
        try {
            $this->tx->execute(function () use ($recipeId, $recipe, $userId) {
                $id = $this->repo->insert(['id_recipe' => $recipeId, 'version' => 0, 'changed' => 0, 'updated_by' => $userId]);
                $sort = 0;
                foreach ($this->repo->textSteps($recipeId) as $text) {
                    $text = trim((string) $text);
                    if ($text === '') continue;
                    [$title, $body] = self::splitText($text);
                    $this->repo->insertStep($id, ++$sort, ['title' => $title, 'body' => $body, 'tag' => null, 'minutes' => null, 'control' => 'none',
                        'value_min' => null, 'value_max' => null, 'value_unit' => null, 'photo_id' => null]);
                }
                if ((int) $recipe['id_type'] === 3) {
                    $seen = [];
                    foreach ($this->repo->productMediaSteps($recipeId) as $m) {
                        $caption = trim((string) ($m['caption'] ?? ''));
                        $photo = null;
                        if ($m['image'] !== null && $m['mime'] !== null && in_array($m['mime'], DataUrlImage::MIMES, true)) {
                            $hash = sha1((string) $m['image']);
                            $photo = $seen[$hash] ??= $this->repo->insertPhoto((string) $m['mime'], (string) $m['image'], 'desk', $userId, null);
                        }
                        if ($photo === null && $caption === '') continue;
                        [$title, $body] = $caption !== '' ? self::splitText($caption) : ['Etap ' . (int) $m['slot'] . ' (zdjęcie z karty produktu)', null];
                        $this->repo->insertStep($id, ++$sort, ['title' => $title, 'body' => $body, 'tag' => null, 'minutes' => null, 'control' => 'none',
                            'value_min' => null, 'value_max' => null, 'value_unit' => null, 'photo_id' => $photo]);
                    }
                }
            });
        } catch (\PDOException $e) {
            // Deux ouvertures simultanées : l'autre a créé le brouillon (clé unique id_recipe).
            if ($e->getCode() !== '23000') throw $e;
        }
        return $this->repo->byRecipe($recipeId) ?? throw new CustomException('Nie udało się utworzyć instrukcji.', 'errors', 500);
    }

    /** Texte d'une ancienne étape → [titre ≤ 200, description] : la première ligne ou phrase en titre, le texte entier en description s'il est plus long. */
    public static function splitText(string $text): array
    {
        $text = trim(str_replace("\r", '', $text));
        $flat = (string) preg_replace('/\s+/u', ' ', $text);
        if (!str_contains($text, "\n") && mb_strlen($flat) <= 200) return [$flat, null];
        $first = trim(strtok($text, "\n") ?: $flat);
        $first = (string) preg_replace('/\s+/u', ' ', $first);
        if (mb_strlen($first) > 200) {
            $cut = mb_substr($first, 0, 199);
            $dot = mb_strrpos($cut, '. ');
            $space = mb_strrpos($cut, ' ');
            $first = $dot !== false && $dot > 40 ? mb_substr($cut, 0, $dot + 1) : rtrim(mb_substr($cut, 0, $space !== false && $space > 40 ? $space : 199)) . '…';
        }
        return [$first, $text];
    }

    // --- Validation -----------------------------------------------------------------------------------------------------

    private function normStep(array $s, string $label): array
    {
        $title = trim((string) ($s['title'] ?? ''));
        if ($title === '') throw new CustomException("{$label} : wpisz tytuł.", 'errors', 422);
        if (mb_strlen($title) > 200) throw new CustomException("{$label} : tytuł najwyżej 200 znaków.", 'errors', 422);
        $body = trim((string) ($s['body'] ?? ''));
        if (mb_strlen($body) > 4000) throw new CustomException("{$label} : opis najwyżej 4000 znaków.", 'errors', 422);
        $tag = isset($s['tag']) && $s['tag'] !== '' && $s['tag'] !== null ? (string) $s['tag'] : null;
        if ($tag !== null && !in_array($tag, self::TAGS, true)) throw new CustomException("{$label} : nieznane oznaczenie.", 'errors', 422);
        $minutes = null;
        if (isset($s['minutes']) && trim((string) $s['minutes']) !== '') {
            $m = trim((string) $s['minutes']);
            if (!preg_match('/^\d+$/', $m) || (int) $m > self::MAX_MINUTES) throw new CustomException("{$label} : czas etapu 0–" . self::MAX_MINUTES . ' min.', 'errors', 422);
            $minutes = (int) $m;
        }
        // [465] B2 : température (°C) et humidité (%) de l'étape (garowanie, pieczenie…), phase prep / finish (wykończenie).
        $number = function ($v, float $min, float $max, string $msg) use ($label): ?float {
            $v = str_replace([' ', ','], ['', '.'], trim((string) ($v ?? '')));
            if ($v === '') return null;
            if (!is_numeric($v) || (float) $v < $min || (float) $v > $max) throw new CustomException("{$label} : {$msg}", 'errors', 422);
            return (float) $v;
        };
        $temp = $number($s['temp_c'] ?? null, -40, 350, 'temperatura od −40 do 350 °C.');
        $humidity = $number($s['humidity_pct'] ?? null, 0, 100, 'wilgotność od 0 do 100 %.');
        $phase = ($s['phase'] ?? 'prep') === 'finish' ? 'finish' : 'prep';
        $control = (string) ($s['control'] ?? 'none');
        if ($control === '') $control = 'none';
        if (!in_array($control, self::CONTROLS, true)) throw new CustomException("{$label} : nieznana kontrola.", 'errors', 422);
        $min = $max = $unit = null;
        if ($control === 'value') {
            $num = function ($v) use ($label) {
                $v = str_replace([' ', ','], ['', '.'], trim((string) ($v ?? '')));
                if ($v === '') return null;
                if (!is_numeric($v)) throw new CustomException("{$label} : wartość kontroli musi być liczbą.", 'errors', 422);
                if (abs((float) $v) >= 100_000_000) throw new CustomException("{$label} : wartość kontroli za duża.", 'errors', 422);
                return round((float) $v, 2);
            };
            $min = $num($s['value_min'] ?? null);
            $max = $num($s['value_max'] ?? null);
            if ($min === null && $max === null) throw new CustomException("{$label} : podaj zakres wartości (min. albo maks.).", 'errors', 422);
            if ($min !== null && $max !== null && $min > $max) throw new CustomException("{$label} : min. większe od maks.", 'errors', 422);
            $unit = trim((string) ($s['value_unit'] ?? ''));
            if ($unit === '') throw new CustomException("{$label} : podaj jednostkę wartości (np. °C).", 'errors', 422);
            if (mb_strlen($unit) > 16) throw new CustomException("{$label} : jednostka najwyżej 16 znaków.", 'errors', 422);
        }
        $photo = isset($s['photo_id']) && $s['photo_id'] !== null && $s['photo_id'] !== '' ? (int) $s['photo_id'] : null;
        return ['title' => $title, 'body' => $body !== '' ? $body : null, 'tag' => $tag, 'minutes' => $minutes, 'control' => $control,
            'value_min' => $min, 'value_max' => $max, 'value_unit' => $unit, 'photo_id' => $photo,
            'temp_c' => $temp !== null ? round($temp, 1) : null, 'humidity_pct' => $humidity !== null ? (int) round($humidity) : null, 'phase' => $phase];
    }

    private function normRef(array $r, string $label, array $reasonCodes): array
    {
        $kind = (string) ($r['kind'] ?? '');
        $photo = isset($r['photo_id']) && $r['photo_id'] !== null && $r['photo_id'] !== '' ? (int) $r['photo_id'] : null;
        if ($photo === null) throw new CustomException("{$label} : dodaj zdjęcie.", 'errors', 422);
        $caption = trim((string) ($r['caption'] ?? ''));
        if (mb_strlen($caption) > 300) throw new CustomException("{$label} : opis najwyżej 300 znaków.", 'errors', 422);
        $reason = isset($r['reason_code']) && $r['reason_code'] !== '' && $r['reason_code'] !== null ? (string) $r['reason_code'] : null;
        if ($kind === 'bad' && $reason === null) throw new CustomException("{$label} : wybierz powód.", 'errors', 422);
        if ($reason !== null && !in_array($reason, $reasonCodes, true)) throw new CustomException("{$label} : nieznany powód.", 'errors', 422);
        return ['kind' => $kind, 'photo_id' => $photo, 'caption' => $caption !== '' ? $caption : null, 'reason_code' => $kind === 'bad' ? $reason : null];
    }

    // --- État et sorties ------------------------------------------------------------------------------------------------

    /** Après une écriture : changed = le brouillon diffère de la version approuvée (version > 0 seulement). */
    private function touch(int $id, array $who): void
    {
        $instr = $this->repo->find($id);
        $changed = 0;
        if ($instr !== null && (int) $instr['version'] > 0) {
            $pub = json_decode((string) $instr['published_json'], true);
            $changed = is_array($pub) && self::fingerprint($pub) === self::fingerprint($this->snapshot($id)) ? 0 : 1;
        }
        $this->repo->update($id, ['changed' => $changed, 'updated_at' => date('Y-m-d H:i:s')] + $who);
    }

    /** Contenu du brouillon sous la forme publiée (ce que lit la tablette). */
    private function snapshot(int $id): array
    {
        $labels = array_column($this->repo->reasons(), null, 'code');
        $steps = [];
        foreach ($this->repo->steps($id) as $i => $s) {
            $steps[] = ['no' => $i + 1, 'title' => $s['title'], 'body' => $s['body'], 'tag' => $s['tag'], 'minutes' => $s['minutes'] !== null ? (int) $s['minutes'] : null,
                'control' => $s['control'], 'value_min' => $s['value_min'] !== null ? (float) $s['value_min'] : null,
                'value_max' => $s['value_max'] !== null ? (float) $s['value_max'] : null, 'value_unit' => $s['value_unit'],
                'photo_id' => $s['id_photo'] !== null ? (int) $s['id_photo'] : null] + self::climate($s);
        }
        $quality = ['good' => [], 'bad' => []];
        foreach ($this->repo->qualityRefs($id) as $q) {
            $quality[$q['kind']][] = ['photo_id' => (int) $q['id_photo'], 'caption' => $q['caption'], 'reason_code' => $q['reason_code'],
                'reason_pl' => $q['reason_code'] !== null ? ($labels[$q['reason_code']]['label_pl'] ?? $q['reason_code']) : null,
                'reason_fr' => $q['reason_code'] !== null ? ($labels[$q['reason_code']]['label_fr'] ?? $q['reason_code']) : null];
        }
        $reasons = array_map(fn($c) => ['code' => $c, 'label_pl' => $labels[$c]['label_pl'] ?? $c, 'label_fr' => $labels[$c]['label_fr'] ?? $c], $this->repo->reasonCodes($id));
        return ['steps' => $steps, 'quality' => $quality, 'reasons' => $reasons];
    }

    /** Empreinte du contenu (sans libellés ni dates) : comparaison brouillon / version approuvée. */
    private static function fingerprint(array $snap): string
    {
        $steps = array_map(fn($s) => [(string) $s['title'], (string) ($s['body'] ?? ''), (string) ($s['tag'] ?? ''), $s['minutes'] ?? null, (string) $s['control'],
            isset($s['value_min']) ? (float) $s['value_min'] : null, isset($s['value_max']) ? (float) $s['value_max'] : null, (string) ($s['value_unit'] ?? ''),
            $s['photo_id'] ?? null, isset($s['temp_c']) ? (float) $s['temp_c'] : null, isset($s['humidity_pct']) ? (int) $s['humidity_pct'] : null,
            (string) ($s['phase'] ?? 'prep')], $snap['steps'] ?? []);
        $refs = [];
        foreach (['good', 'bad'] as $k) foreach ($snap['quality'][$k] ?? [] as $q) $refs[] = [$k, (int) $q['photo_id'], (string) ($q['caption'] ?? ''), (string) ($q['reason_code'] ?? '')];
        $reasons = array_column($snap['reasons'] ?? [], 'code');
        sort($reasons);
        return json_encode([$steps, $refs, $reasons], JSON_UNESCAPED_UNICODE);
    }

    private function state(array $instr): array
    {
        $v = (int) $instr['version'];
        if ($v === 0) return ['state' => 'draft', 'state_label' => 'szkic'];
        if ((int) $instr['changed']) return ['state' => 'changed', 'state_label' => 'zmieniona od v' . $v];
        return ['state' => 'approved', 'state_label' => 'zatwierdzona v' . $v];
    }

    private function payload(array $recipe, array $instr): array
    {
        $id = (int) $instr['id'];
        $type = self::TYPES[(int) $recipe['id_type']] ?? 'semi';
        $pub = (int) $instr['version'] > 0 ? json_decode((string) $instr['published_json'], true) : null;
        $quality = [];
        foreach ($this->repo->qualityRefs($id) as $q) $quality[] = $this->refOut($q);
        $by = $instr['updated_by_employee'] !== null ? 'tablet · ' . ($instr['updated_by_employee_name'] ?: 'pracownik') : ($instr['updated_by_name'] ?: null);
        return [
            'id' => $id,
            'recipe' => ['id' => (int) $recipe['id'], 'name' => $this->name($recipe), 'type' => $type,
                'products' => array_map(fn($p) => ['id' => (int) $p['id'], 'name' => $p['name']], $this->repo->products((int) $recipe['id']))],
            'version' => (int) $instr['version'], 'changed' => (bool) (int) $instr['changed'],
            'approved_at' => $instr['approved_at'], 'approved_by' => $instr['approved_by_name'] ?: null,
            'updated_at' => $instr['updated_at'], 'updated_by' => $by,
            'published_steps' => is_array($pub) ? count($pub['steps'] ?? []) : 0,
            'steps' => array_map(fn($s) => $this->stepOut($s), $this->repo->steps($id)),
            'quality' => $quality,
            'reasons' => $this->repo->reasonCodes($id),
            'reason_list' => $this->repo->reasons(),
        ] + $this->state($instr);
    }

    private function stepOut(array $s): array
    {
        return ['id' => (int) $s['id'], 'title' => $s['title'], 'body' => $s['body'], 'tag' => $s['tag'], 'minutes' => $s['minutes'] !== null ? (int) $s['minutes'] : null,
            'control' => $s['control'], 'value_min' => $s['value_min'] !== null ? (float) $s['value_min'] : null,
            'value_max' => $s['value_max'] !== null ? (float) $s['value_max'] : null, 'value_unit' => $s['value_unit'],
            'photo_id' => $s['id_photo'] !== null ? (int) $s['id_photo'] : null, 'photo' => self::origin($s)] + self::climate($s);
    }

    /** [465] B2 : température, humidité, phase d'une étape (NULL / prep sans la migration 277). */
    private static function climate(array $s): array
    {
        return ['temp_c' => isset($s['temp_c']) ? (float) $s['temp_c'] : null, 'humidity_pct' => isset($s['humidity_pct']) ? (int) $s['humidity_pct'] : null,
            'phase' => ($s['phase'] ?? 'prep') === 'finish' ? 'finish' : 'prep'];
    }

    private function refOut(array $q): array
    {
        return ['id' => (int) $q['id'], 'kind' => $q['kind'], 'photo_id' => (int) $q['id_photo'], 'caption' => $q['caption'], 'reason_code' => $q['reason_code'],
            'photo' => self::origin($q)];
    }

    /** Origine d'une photo : tablette (qui, quand) ou bureau. */
    private static function origin(array $r): ?array
    {
        if (($r['photo_source'] ?? null) === null) return null;
        return ['source' => $r['photo_source'], 'by' => $r['photo_by'] ?: null, 'at' => $r['photo_at']];
    }

    private function name(array $recipe): string
    {
        return (string) ((int) $recipe['id_type'] === 3 && $recipe['product_name'] ? $recipe['product_name'] : $recipe['name']);
    }

    private function recipeOr404(int $recipeId): array
    {
        return $this->repo->recipe($recipeId) ?? throw new CustomException('Nie znaleziono receptury.', 'errors', 404);
    }
}

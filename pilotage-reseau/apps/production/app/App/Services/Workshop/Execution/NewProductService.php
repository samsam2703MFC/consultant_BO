<?php
declare(strict_types=1);

namespace App\Services\Workshop\Execution;

use App\Core\Api\Workshop\ApiContext;
use App\Core\Api\Workshop\ApiException;
use App\Core\Api\Workshop\Validator;
use App\Core\TransactionManager;
use App\Exceptions\CustomException;
use App\Repositories\Workshop\DevProductRepository;
use App\Repositories\Workshop\NewProductRepository;
use App\Repositories\Workshop\ProductMediaRepository;
use App\Repositories\Workshop\RecipeInstructionRepository;
use App\Services\Notification\AppNotificationService;
use App\Services\Recipe\RecipeInstructionService;

/**
 * [465] B2 « Nowy produkt » de A à Z sur la tablette du kierownik (décisions 5 à 7 du 04.12.2026, maquettes 6, 7, 8).
 *
 * Un fil en 4 écrans, reprenable : Receptura (ingrédients, rendement, étapes avec photo et température) → Produkt (nom PL /
 * FR, catégorie, poids après / avant cuisson, livré en magasin comme, photo principale = vignette, finition) → Kontrola
 * jakości (poids cible ± tolérance, photos Dobry / Niedobry avec raison) → Pakowanie (plaque du magasin, pièce cuite, écart
 * → pièces par plaque ; pièces par sachet qui tombent juste ; type d'emballage ; sachets par carton).
 *
 * Modèle (aucune structure parallèle) :
 *  - le produit est un produit de test du circuit « Nowe produkty » (test_product + n_dev_product, étape « idea » pendant la
 *    saisie, invisible des tablettes de groupe) ; « Wyślij do biura » le passe à « Wprowadzenie » (comme une recette
 *    confirmée sur tablette) ; la tablette ne crée jamais de produit au catalogue ni de recette ERP ;
 *  - brouillon de recette = n_dev_draft_line (surowiec ou półprodukt, quantité pour un zarób) + n_dev_draft.yield_pcs :
 *    au lancement, l'assistant « Nowy produkt z recepturą » le reçoit comme les ingrédients d'une karta technologiczna
 *    (zarób → 1 karton = ppb × bpc pièces) et crée la recette ERP ;
 *  - étapes (phase prep), finition (phase finish), photos et références qualité = instruction de recette du lot A, rattachée
 *    au produit de test (RecipeInstructionService::devInstruction) puis à la recette créée au lancement ;
 *  - photo principale, coupe, poids, cuisson, contrôle, emballage : n_dev_draft ; la photo principale devient la vignette
 *    (n_product_media, emplacement 0) du produit lancé.
 * Accès : personne badgée dont le poste a le droit « recipe_instructions » (vérifié ici : le kiosk ne lit pas n_page_access).
 */
final class NewProductService
{
    public const RIGHT = 'recipe_instructions';
    /** code => [PL, FR] */
    public const BAKE_STATES = ['none' => ['surowy mrożony', 'cru surgelé'], 'par_baked' => ['podpieczony', 'précuit'], 'baked' => ['upieczony', 'cuit']];
    public const PACK_TYPES = ['bag_pe' => ['worek PE', 'sachet PE'], 'carton' => ['karton', 'carton'], 'tray' => ['tacka', 'barquette']];
    public const MAX_LINES = 60;
    private const STEP_LABELS = [1 => ['Receptura', 'Recette'], 2 => ['Produkt', 'Produit'], 3 => ['Kontrola jakości', 'Contrôle qualité'], 4 => ['Pakowanie', 'Emballage']];
    /** Ce qu'il faut avant « Wyślij do biura » : clé => [PL, FR]. */
    private const REQUIRED = [
        'lines' => ['składniki', 'ingrédients'], 'yield' => ['wydajność', 'rendement'], 'category' => ['kategoria', 'catégorie'],
        'weight' => ['waga sztuki', 'poids de la pièce'], 'bake_state' => ['do sklepu jako', 'livré en magasin comme'], 'main_photo' => ['zdjęcie produktu', 'photo du produit'],
        'ppb' => ['sztuk w opakowaniu', 'pièces par sachet'], 'bpc' => ['opakowań w kartonie', 'sachets par carton'], 'pack_type' => ['opakowanie', 'emballage'],
    ];

    public function __construct(
        private NewProductRepository $repo,
        private DevProductRepository $dev,
        private RecipeInstructionService $instructions,
        private RecipeInstructionRepository $instructionRepo,
        private ProductMediaRepository $media,
        private TransactionManager $tx,
        private AppNotificationService $notifications,
    ) {
    }

    // --- Accès ----------------------------------------------------------------------------------------------------------------

    /** Personne badgée avec le droit « recipe_instructions » ; sinon 401 / 403 NEW_PRODUCT_RIGHT. */
    public function assertAllowed(ApiContext $context): array
    {
        if ($context->employeeId === null) throw new ApiException('EMPLOYEE_UNAUTHENTICATED', 401);
        if (!$this->repo->ready()) throw new ApiException('NEW_PRODUCT_NOT_READY', 409);
        if (!$this->repo->employeeHasRight($context->employeeId, self::RIGHT)) throw new ApiException('NEW_PRODUCT_RIGHT', 403);
        return ['id' => $context->employeeId, 'name' => $this->repo->employeeName($context->employeeId) ?? ''];
    }

    /** Pour l'onglet « Nowe produkty » de la tablette : la personne voit-elle « Nowy produkt » ? (jamais d'exception) */
    public function allowed(ApiContext $context): bool
    {
        return $context->employeeId !== null && $this->repo->ready() && $this->repo->employeeHasRight($context->employeeId, self::RIGHT);
    }

    /** Produits en cours (brouillons et envoyés pas encore lancés). */
    public function draftCount(): int
    {
        return $this->repo->ready() ? count($this->repo->drafts()) : 0;
    }

    // --- Tablette -------------------------------------------------------------------------------------------------------------

    /** Liste à reprendre + listes de choix (catégories, plaques, cuisson, emballages, raisons). */
    public function home(ApiContext $context): array
    {
        $me = $this->assertAllowed($context);
        $i = $this->lang($context);
        return ['employee' => $me, 'drafts' => array_map(fn($d) => $this->tile($d, $i), $this->repo->drafts()), 'options' => $this->options($i)];
    }

    public function options(int $i): array
    {
        return [
            'categories' => array_map(fn($c) => ['id' => (int) $c['id'], 'name' => (string) $c['name']], $this->repo->categories()),
            'trays' => array_map(fn($t) => ['id' => (int) $t['id'], 'name' => (string) $t['name'], 'width_mm' => (int) $t['width_mm'], 'depth_mm' => (int) $t['depth_mm']], $this->repo->trays()),
            'bake_states' => array_map(fn($k, $l) => ['code' => $k, 'label' => $l[$i]], array_keys(self::BAKE_STATES), self::BAKE_STATES),
            'pack_types' => array_map(fn($k, $l) => ['code' => $k, 'label' => $l[$i]], array_keys(self::PACK_TYPES), self::PACK_TYPES),
            'reasons' => array_map(fn($r) => ['code' => $r['code'], 'label' => $i ? $r['label_fr'] : $r['label_pl']], $this->instructionRepo->reasons()),
            'steps' => array_map(fn($l) => $l[$i], array_values(self::STEP_LABELS)),
        ];
    }

    /** Surowce et półprodukty (au moins 2 caractères), 20 au plus. */
    public function search(string $q, ApiContext $context): array
    {
        $this->assertAllowed($context);
        $q = trim($q);
        if (mb_strlen($q) < 2) return [];
        $fr = $this->lang($context) === 1;
        return array_map(fn($r) => ['kind' => $r['kind'], 'id' => (int) $r['id'], 'name' => $fr && trim((string) $r['name_fr']) !== '' ? (string) $r['name_fr'] : (string) $r['name'],
            'unit' => (string) $r['unit']], $this->repo->searchItems($q, 20));
    }

    /** Nouveau produit de test (étape « Pomysł », hors des tablettes de groupe tant qu'il n'est pas envoyé). */
    public function create(array $body, ApiContext $context): array
    {
        $me = $this->assertAllowed($context);
        $v = (new Validator($body))->only(['name'])->string('name', 255);
        $name = (string) $v->value('name', '');
        if (!$v->hasError('name') && mb_strlen($name) < 2) $v->add('name', 'TOO_SHORT', ['min' => 2]);
        $v->throwIfInvalid();
        $section = null;
        foreach ($this->dev->groups() as $g) if ($context->deviceGroupId !== null && (int) $g['id'] === $context->deviceGroupId) $section = $g['id_section'] !== null ? (int) $g['id_section'] : null;
        $id = $this->tx->execute(function () use ($name, $section, $context, $me) {
            $id = $this->dev->createTestProduct($name, $section);
            $this->dev->saveDev($id, ['on_tablet' => 0, 'id_group' => $context->deviceGroupId, 'stage' => 'idea', 'stage_changed_at' => date('Y-m-d H:i:s'),
                'notes' => 'Nowy produkt z tabletu (' . ($me['name'] ?: 'kierownik') . ').']);
            $this->repo->createDraft($id, $me['id']);
            return $id;
        });
        return $this->chain($id, $this->lang($context));
    }

    public function show(int $id, ApiContext $context): array
    {
        $this->assertAllowed($context);
        $this->draftOr404($id);
        return $this->chain($id, $this->lang($context));
    }

    /**
     * « Zapisz » d'un écran (sections données seulement) : step, recipe {yield_pcs, lines [{kind, id, quantity}]},
     * product {name, name_fr, id_category, weight_g, weight_raw_g, bake_state}, quality {target_g, tolerance_g},
     * packaging {id_tray, piece_w_mm, piece_d_mm, gap_mm, ppb, bpc, pack_type}. Pièces par plaque recalculées ici.
     */
    public function save(int $id, array $body, ApiContext $context): array
    {
        $me = $this->assertAllowed($context);
        $d = $this->editable($id);
        $top = (new Validator($body))->only(['step', 'recipe', 'product', 'quality', 'packaging'])->integer('step', false, 1, 4);
        $errors = $top->errors();
        $data = ['updated_by_employee' => $me['id']];
        if ($top->provided('step')) $data['step'] = $top->value('step');
        $lines = null;
        $testProduct = null;

        if (is_array($body['recipe'] ?? null)) {
            $v = (new Validator($body['recipe']))->only(['yield_pcs', 'lines'])->decimal('yield_pcs', false, 0, 100000, true, true);
            if ($v->provided('yield_pcs')) $data['yield_pcs'] = $v->value('yield_pcs');
            if ($v->hasRaw('lines')) {
                $lines = [];
                $raw = $v->raw('lines');
                if (!is_array($raw) || !array_is_list($raw)) $v->add('lines', 'NOT_ARRAY');
                elseif (count($raw) > self::MAX_LINES) $v->add('lines', 'TOO_MANY', ['max' => self::MAX_LINES]);
                else {
                    $seen = [];
                    foreach ($raw as $k => $l) {
                        $lv = (new Validator(is_array($l) ? $l : []))->only(['kind', 'id', 'quantity'])->choice('kind', ['material', 'semi'])->integer('id', true, 1)
                            ->decimal('quantity', true, 0, 10_000_000, false, true);
                        foreach ($lv->errors() as $e) $v->add("lines.{$k}." . $e['field'], $e['code'], $e['params']);
                        if ($lv->errors()) continue;
                        $key = $lv->value('kind') . ':' . $lv->value('id');
                        if (isset($seen[$key])) { $v->add("lines.{$k}.id", 'DUPLICATE_IN_LIST'); continue; }
                        $seen[$key] = true;
                        $lines[] = ['kind' => $lv->value('kind'), 'id' => (int) $lv->value('id'), 'quantity' => round((float) $lv->value('quantity'), 3)];
                    }
                    foreach (['material', 'semi'] as $kind) {
                        $ids = array_column(array_filter($lines, fn($l) => $l['kind'] === $kind), 'id');
                        $known = $this->repo->existing($kind, $ids);
                        foreach ($lines as $k => $l) if ($l['kind'] === $kind && !isset($known[$l['id']])) $v->add("lines.{$k}.id", 'REFERENCE_NOT_FOUND', ['id' => $l['id']]);
                    }
                }
            }
            $errors = array_merge($errors, array_map(fn($e) => ['field' => 'recipe.' . $e['field']] + $e, $v->errors()));
        }

        if (is_array($body['product'] ?? null)) {
            $v = (new Validator($body['product']))->only(['name', 'name_fr', 'id_category', 'weight_g', 'weight_raw_g', 'bake_state'])
                ->string('name', 255, false)->string('name_fr', 255, false, true)->integer('id_category', false, 1, null, true)
                ->decimal('weight_g', false, 0, 100000, true, true)->decimal('weight_raw_g', false, 0, 100000, true, true)
                ->choice('bake_state', array_keys(self::BAKE_STATES), false, true);
            if ($v->provided('id_category') && $v->value('id_category') !== null && !$this->repo->categoryExists((int) $v->value('id_category'))) $v->add('id_category', 'REFERENCE_NOT_FOUND', ['id' => (int) $v->value('id_category')]);
            if ($v->provided('name') && mb_strlen((string) $v->value('name')) < 2) $v->add('name', 'TOO_SHORT', ['min' => 2]);
            foreach (['name_fr', 'weight_g', 'weight_raw_g', 'bake_state'] as $f) if ($v->provided($f)) $data[$f] = $v->value($f);
            if ($v->provided('name') || $v->provided('id_category')) {
                $testProduct = ['name' => $v->provided('name') ? (string) $v->value('name') : (string) $d['name'],
                    'id_category' => $v->provided('id_category') ? $v->value('id_category') : ($d['id_category'] !== null ? (int) $d['id_category'] : null)];
            }
            $errors = array_merge($errors, array_map(fn($e) => ['field' => 'product.' . $e['field']] + $e, $v->errors()));
        }

        if (is_array($body['quality'] ?? null)) {
            $v = (new Validator($body['quality']))->only(['target_g', 'tolerance_g'])->decimal('target_g', false, 0, 100000, true, true)->decimal('tolerance_g', false, 0, 10000, true);
            if ($v->provided('target_g')) $data['qc_target_g'] = $v->value('target_g');
            if ($v->provided('tolerance_g')) $data['qc_tolerance_g'] = $v->value('tolerance_g');
            $target = $data['qc_target_g'] ?? $d['qc_target_g'];
            $tol = $data['qc_tolerance_g'] ?? $d['qc_tolerance_g'];
            if ($target !== null && $tol !== null && (float) $tol >= (float) $target) $v->add('tolerance_g', 'OUT_OF_RANGE', ['min' => 0, 'max' => (float) $target]);
            $errors = array_merge($errors, array_map(fn($e) => ['field' => 'quality.' . $e['field']] + $e, $v->errors()));
        }

        if (is_array($body['packaging'] ?? null)) {
            $v = (new Validator($body['packaging']))->only(['id_tray', 'piece_w_mm', 'piece_d_mm', 'gap_mm', 'ppb', 'bpc', 'pack_type'])
                ->integer('id_tray', false, 1, null, true)->integer('piece_w_mm', false, 1, 2000, true)->integer('piece_d_mm', false, 1, 2000, true)
                ->integer('gap_mm', false, 0, 500, true)->integer('ppb', false, 1, 999, true)->integer('bpc', false, 1, 999, true)
                ->choice('pack_type', array_keys(self::PACK_TYPES), false, true);
            if ($v->provided('id_tray') && $v->value('id_tray') !== null) {
                $t = $this->repo->tray((int) $v->value('id_tray'));
                if ($t === null || (!(int) $t['active'] && (int) $d['id_tray'] !== (int) $t['id'])) $v->add('id_tray', 'REFERENCE_NOT_FOUND', ['id' => (int) $v->value('id_tray')]);
            }
            foreach (['id_tray', 'piece_w_mm', 'piece_d_mm', 'gap_mm', 'ppb', 'bpc', 'pack_type'] as $f) if ($v->provided($f)) $data[$f] = $v->value($f);
            $errors = array_merge($errors, array_map(fn($e) => ['field' => 'packaging.' . $e['field']] + $e, $v->errors()));
        }
        if ($errors) throw ApiException::validation($errors);

        // Pièces par plaque : toujours recalculées depuis la plaque, la pièce et l'écart enregistrés.
        $m = $data + $d;
        $tray = $m['id_tray'] !== null ? $this->repo->tray((int) $m['id_tray']) : null;
        $data['per_tray'] = $tray !== null && $m['piece_w_mm'] && $m['piece_d_mm']
            ? self::trayFit((int) $tray['width_mm'], (int) $tray['depth_mm'], (int) $m['piece_w_mm'], (int) $m['piece_d_mm'], (int) ($m['gap_mm'] ?? 0))['count'] : null;

        $this->tx->execute(function () use ($id, $data, $lines, $testProduct) {
            $this->repo->saveDraft($id, $data);
            if ($lines !== null) $this->repo->replaceLines($id, $lines);
            if ($testProduct !== null) $this->repo->setTestProduct($id, $testProduct['name'], $testProduct['id_category']);
        });
        return $this->chain($id, $this->lang($context));
    }

    /** Étape avec photo (data URL) : {title, body?, minutes?, temp_c?, humidity_pct?, phase: prep|finish, photo?}. */
    public function addStep(int $id, array $body, ApiContext $context): array
    {
        $me = $this->assertAllowed($context);
        $this->editable($id);
        $step = array_intersect_key($body, array_flip(['title', 'body', 'minutes', 'temp_c', 'humidity_pct', 'phase', 'photo']));
        $this->refused(fn() => $this->instructions->recordDevStep($id, $step, $me['id']));
        $this->touch($id, $me['id']);
        return $this->chain($id, $this->lang($context));
    }

    /** Référence qualité : {kind: good|bad, photo (data URL), caption?, reason_code (obligatoire pour bad)}. */
    public function addQuality(int $id, array $body, ApiContext $context): array
    {
        $me = $this->assertAllowed($context);
        $this->editable($id);
        $ref = array_intersect_key($body, array_flip(['kind', 'photo', 'caption', 'reason_code']));
        $this->refused(fn() => $this->instructions->addDevQualityRef($id, $ref, $me['id']));
        $this->touch($id, $me['id']);
        return $this->chain($id, $this->lang($context));
    }

    public function removeItem(int $id, string $what, int $itemId, ApiContext $context): array
    {
        $me = $this->assertAllowed($context);
        $this->editable($id);
        try {
            $this->instructions->removeDevItem($id, $what, $itemId, $me['id']);
        } catch (CustomException) {
            throw ApiException::notFound($what === 'step' ? 'instruction_step' : 'quality_ref', $itemId);
        }
        $this->touch($id, $me['id']);
        return $this->chain($id, $this->lang($context));
    }

    /** Photo principale (vignette) ou coupe : {kind: main|cut, photo: data URL}. */
    public function setPhoto(int $id, array $body, ApiContext $context): array
    {
        $me = $this->assertAllowed($context);
        $this->editable($id);
        $v = (new Validator($body))->only(['kind', 'photo'])->choice('kind', ['main', 'cut'])->string('photo', 4_000_000);
        $v->throwIfInvalid();
        $photoId = $this->refused(fn() => $this->instructions->addPhoto((string) $v->value('photo'), 'tablet', null, $me['id']));
        $this->repo->saveDraft($id, [$v->value('kind') === 'main' ? 'id_main_photo' : 'id_cut_photo' => $photoId, 'updated_by_employee' => $me['id']]);
        return $this->chain($id, $this->lang($context));
    }

    /** Photo du produit (étape, finition, qualité, principale, coupe) en data URL — seulement une photo de ce produit. */
    public function photo(int $id, int $photoId, ApiContext $context): array
    {
        $this->assertAllowed($context);
        $this->draftOr404($id);
        $p = in_array($photoId, $this->photoIds($id), true) ? $this->instructions->photo($photoId) : null;
        if ($p === null) throw ApiException::notFound('photo', $photoId);
        return ['id' => $photoId, 'src' => 'data:' . $p['mime'] . ';base64,' . base64_encode((string) $p['bytes'])];
    }

    /**
     * « Wyślij do biura » : tout ce qu'il faut est là (sinon 422 NEW_PRODUCT_INCOMPLETE avec la liste) → étape
     * « Wprowadzenie » (recette confirmée par la personne badgée), produit visible sur la tablette du groupe, cloche ERP.
     */
    public function send(int $id, ApiContext $context): array
    {
        $me = $this->assertAllowed($context);
        $d = $this->editable($id);
        $i = $this->lang($context);
        $chain = $this->chain($id, $i);
        if ($chain['missing']) throw new ApiException('NEW_PRODUCT_INCOMPLETE', 422, [], ['missing' => implode(', ', array_column($chain['missing'], 'label'))]);
        $now = date('Y-m-d H:i:s');
        $this->tx->execute(function () use ($id, $d, $me, $now, $context) {
            $this->repo->saveDraft($id, ['status' => 'sent', 'sent_at' => $now, 'sent_by_employee' => $me['id'], 'updated_by_employee' => $me['id']]);
            $group = ($d['id_group'] ?? null) === null && $context->deviceGroupId !== null ? ['id_group' => $context->deviceGroupId] : [];
            $this->dev->saveDev($id, ['stage' => 'launch', 'stage_changed_at' => $now, 'recipe_confirmed_at' => $now, 'recipe_confirmed_by' => $me['id'], 'on_tablet' => 1] + $group);
            $this->dev->setTestProductStatus($id, 2);
        });
        $this->notifications->publish('dev_trial', 'info', 'Nowy produkt z tabletu : do wprowadzenia', trim((string) $d['name']) . ($me['name'] !== '' ? ' (' . $me['name'] . ')' : '')
            . ' — receptura, zdjęcia, kontrola jakości i pakowanie gotowe. Sprawdź, ustaw cenę i VAT, wprowadź produkt.',
            '/test-products/' . $id . '/tablet', ['id_test_product' => $id], 'dev_new_product:' . $id . ':' . substr($now, 0, 16));
        return $this->chain($id, $i);
    }

    // --- Bureau ---------------------------------------------------------------------------------------------------------------

    /** Carte du produit de test (lecture) : tout ce que la tablette a saisi ; null sans brouillon. */
    public function forDesk(int $id): ?array
    {
        if ($this->repo->draft($id) === null) return null;
        return $this->chain($id, 0);
    }

    /**
     * Assistant « Nowy produkt z recepturą » lancé depuis le produit de test : champs du produit (poids, pièces par sachet,
     * sachets par carton, pièces par carton) et ingrédients du zarób avec son rendement (même forme que la karta
     * technologiczna : l'assistant les ramène à 1 karton). null sans brouillon.
     */
    public function launchPrefill(int $id): ?array
    {
        $d = $this->repo->draft($id);
        if ($d === null) return null;
        $lines = $this->repo->lines($id);
        $pairs = fn(string $kind) => array_values(array_map(fn($l) => ['id' => (int) ($kind === 'material' ? $l['id_raw_material'] : $l['id_recipe']), 'quantity' => (float) $l['quantity'],
            'name' => (string) $l['name']], array_filter($lines, fn($l) => $l['kind'] === $kind)));
        $weight = self::productWeight($d);
        $ppb = $d['ppb'] !== null ? (int) $d['ppb'] : null;
        $bpc = $d['bpc'] !== null ? (int) $d['bpc'] : null;
        return [
            'weight' => $weight !== null ? (int) round($weight) : null, 'ppb' => $ppb, 'bpc' => $bpc, 'ppc' => $ppb && $bpc ? $ppb * $bpc : null,
            'name_fr' => $d['name_fr'], 'bake_state' => $d['bake_state'], 'bake_state_label' => $d['bake_state'] ? self::BAKE_STATES[$d['bake_state']][0] : null,
            'pack_type_label' => $d['pack_type'] ? self::PACK_TYPES[$d['pack_type']][0] : null,
            'card' => $lines ? ['id' => null, 'source' => 'tablet', 'name' => (string) $d['name'], 'yield_pcs' => $d['yield_pcs'] !== null ? (float) $d['yield_pcs'] : null,
                'materials' => $pairs('material'), 'semi_products' => $pairs('semi'), 'skipped' => [], 'check' => 0] : null,
        ];
    }

    /**
     * Après le lancement (produit ERP lié) : l'instruction du produit de test rejoint la recette du produit, la photo
     * principale devient sa vignette (emplacement 0, seulement s'il n'en a pas). @return array{steps:int, photo:bool}
     */
    public function onLaunch(int $id, int $productId, ?int $recipeId, ?int $userId): array
    {
        if ($this->repo->draft($id) === null) return ['steps' => 0, 'photo' => false];
        $d = $this->repo->draft($id);
        $steps = $recipeId !== null ? $this->instructions->attachDevToRecipe($id, $recipeId) : 0;
        $photo = false;
        if ($d['id_main_photo'] !== null && $this->media->image($productId, 0) === null) {
            $p = $this->instructions->photo((int) $d['id_main_photo']);
            if ($p !== null) {
                $this->media->saveImage($productId, 0, (string) $p['mime'], (string) $p['bytes'], $userId);
                $photo = true;
            }
        }
        return ['steps' => $steps, 'photo' => $photo];
    }

    /** Photo servie au bureau : seulement une photo de ce produit de test. */
    public function deskPhoto(int $id, int $photoId): ?array
    {
        if ($this->repo->draft($id) === null || !in_array($photoId, $this->photoIds($id), true)) return null;
        return $this->instructions->photo($photoId);
    }

    // --- Plaques (bureau) -----------------------------------------------------------------------------------------------------

    public function trays(): array
    {
        return array_map(fn($t) => ['id' => (int) $t['id'], 'name' => (string) $t['name'], 'width_mm' => (int) $t['width_mm'], 'depth_mm' => (int) $t['depth_mm'],
            'active' => (bool) $t['active']], $this->repo->trays(false));
    }

    /** Liste complète des plaques : [{id?, name, width_mm, depth_mm, active}] ; une plaque retirée est désactivée. */
    public function saveTrays(array $rows, ?int $userId): array
    {
        if (!$this->repo->ready()) throw new CustomException('Ustawienie blach nie jest jeszcze włączone (migracja 277).', 'errors', 409);
        $clean = [];
        foreach (array_values($rows) as $k => $r) {
            $r = is_array($r) ? $r : [];
            $n = $k + 1;
            $name = trim((string) ($r['name'] ?? ''));
            $w = filter_var($r['width_mm'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 100, 'max_range' => 2000]]);
            $dd = filter_var($r['depth_mm'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 100, 'max_range' => 2000]]);
            if ($name === '' || mb_strlen($name) > 60) throw new CustomException("Blacha {$n} : nazwa od 1 do 60 znaków.", 'errors', 422);
            if ($w === false || $dd === false) throw new CustomException("Blacha {$n} : wymiary od 100 do 2000 mm.", 'errors', 422);
            $id = isset($r['id']) && $r['id'] !== null && $r['id'] !== '' ? (int) $r['id'] : null;
            if ($id !== null && $this->repo->tray($id) === null) throw new CustomException("Blacha {$n} : nie znaleziono.", 'errors', 404);
            $clean[] = ['id' => $id, 'name' => $name, 'width_mm' => max($w, $dd), 'depth_mm' => min($w, $dd), 'active' => filter_var($r['active'] ?? true, FILTER_VALIDATE_BOOLEAN)];
        }
        if (count($clean) > 20) throw new CustomException('Najwyżej 20 blach.', 'errors', 422);
        $this->tx->execute(fn() => $this->repo->saveTrays($clean, $userId));
        return $this->trays();
    }

    // --- Calculs --------------------------------------------------------------------------------------------------------------

    /**
     * Pièces cuites sur une plaque : grille de pièces (longueur × largeur) séparées par l'écart, sans écart au bord ; les
     * deux orientations, on garde la meilleure. Sur une longueur L : n = ⌊(L + écart) / (pièce + écart)⌋.
     * @return array{count:int, cols:int, rows:int, rotated:bool, options:list<array{ppb:int, packs:int}>, recommended:?int}
     */
    public static function trayFit(int $trayW, int $trayD, int $pieceL, int $pieceW, int $gap): array
    {
        $fit = fn(int $len, int $piece) => $piece > 0 && $len > 0 ? intdiv($len + $gap, $piece + $gap) : 0;
        $a = ['cols' => $fit($trayW, $pieceL), 'rows' => $fit($trayD, $pieceW), 'rotated' => false];
        $b = ['cols' => $fit($trayW, $pieceW), 'rows' => $fit($trayD, $pieceL), 'rotated' => true];
        $a['count'] = $a['cols'] * $a['rows'];
        $b['count'] = $b['cols'] * $b['rows'];
        $best = $b['count'] > $a['count'] ? $b : $a;
        return $best + self::packOptions($best['count']);
    }

    /**
     * Sachets qui tombent juste : chaque diviseur d du nombre par plaque (≥ 2 pièces, sauf plaque d'une pièce) → 1 plaque =
     * n ÷ d sachets ; recommandé : 2 sachets par plaque (le magasin cuit une plaque pleine avec 2 sachets) si possible.
     * @return array{options:list<array{ppb:int, packs:int}>, recommended:?int}
     */
    public static function packOptions(int $perTray): array
    {
        if ($perTray <= 0) return ['options' => [], 'recommended' => null];
        $options = [];
        for ($d = $perTray; $d >= 1; $d--) if ($perTray % $d === 0 && ($d >= 2 || $perTray === 1)) $options[] = ['ppb' => $d, 'packs' => intdiv($perTray, $d)];
        return ['options' => $options, 'recommended' => $perTray % 2 === 0 && $perTray >= 4 ? intdiv($perTray, 2) : $perTray];
    }

    /** Poids d'une pièce vendue : cru (surgelé) → avant cuisson, sinon après cuisson (l'autre à défaut). */
    public static function productWeight(array $d): ?float
    {
        $raw = $d['weight_raw_g'] !== null ? (float) $d['weight_raw_g'] : null;
        $baked = $d['weight_g'] !== null ? (float) $d['weight_g'] : null;
        return ($d['bake_state'] ?? null) === 'none' ? ($raw ?? $baked) : ($baked ?? $raw);
    }

    // ---------------------------------------------------------------------------------------------------------------------------

    /** Le fil complet (tablette et carte du bureau). */
    private function chain(int $id, int $i): array
    {
        $d = $this->draftOr404($id);
        $lines = $this->repo->lines($id);
        $content = $this->instructions->devContent($id);
        $prep = array_values(array_filter($content['steps'], fn($s) => $s['phase'] !== 'finish'));
        $finish = array_values(array_filter($content['steps'], fn($s) => $s['phase'] === 'finish'));
        $good = array_values(array_filter($content['quality'], fn($q) => $q['kind'] === 'good'));
        $bad = array_values(array_filter($content['quality'], fn($q) => $q['kind'] === 'bad'));
        $reasons = array_column($this->instructionRepo->reasons(), null, 'code');
        $bad = array_map(fn($q) => $q + ['reason_label' => $q['reason_code'] !== null ? ($reasons[$q['reason_code']][$i ? 'label_fr' : 'label_pl'] ?? $q['reason_code']) : null], $bad);
        $num = fn($v) => $v !== null ? (float) $v : null;
        $int = fn($v) => $v !== null ? (int) $v : null;
        $calc = $d['tray_w'] !== null && $d['piece_w_mm'] && $d['piece_d_mm']
            ? self::trayFit((int) $d['tray_w'], (int) $d['tray_d'], (int) $d['piece_w_mm'], (int) $d['piece_d_mm'], (int) ($d['gap_mm'] ?? 0)) : null;
        $stage = (string) $d['stage'];
        $out = [
            'id' => $id, 'name' => trim((string) $d['name']), 'name_fr' => $d['name_fr'], 'status' => $d['status'], 'step' => (int) $d['step'],
            'stage' => $stage, 'stage_label' => DevProductService::STAGES[$stage][$i] ?? $stage, 'launched' => $stage === 'launched',
            'final_product_id' => $int($d['id_final_product']), 'created_by' => $d['created_by_name'] ?: null, 'created_at' => $d['created_at'], 'updated_at' => $d['updated_at'],
            'sent_at' => $d['sent_at'], 'sent_by' => $d['sent_by_name'] ?: null,
            'recipe' => ['yield_pcs' => $num($d['yield_pcs']), 'lines' => array_map(fn($l) => ['kind' => $l['kind'], 'id' => (int) ($l['kind'] === 'material' ? $l['id_raw_material'] : $l['id_recipe']),
                'name' => $i && trim((string) $l['name_fr']) !== '' ? (string) $l['name_fr'] : (string) $l['name'], 'unit' => (string) $l['unit'], 'quantity' => (float) $l['quantity']], $lines),
                'steps' => $prep],
            'product' => ['category' => $d['id_category'] !== null ? ['id' => (int) $d['id_category'], 'name' => $d['category_name']] : null,
                'weight_g' => $num($d['weight_g']), 'weight_raw_g' => $num($d['weight_raw_g']), 'bake_state' => $d['bake_state'],
                'bake_state_label' => $d['bake_state'] ? self::BAKE_STATES[$d['bake_state']][$i] : null,
                'main_photo_id' => $int($d['id_main_photo']), 'cut_photo_id' => $int($d['id_cut_photo']), 'finishing' => $finish],
            'quality' => ['target_g' => $num($d['qc_target_g']), 'tolerance_g' => $num($d['qc_tolerance_g']), 'good' => $good, 'bad' => $bad, 'reasons' => $content['reasons']],
            'packaging' => ['id_tray' => $int($d['id_tray']), 'tray' => $d['id_tray'] !== null ? ['name' => $d['tray_name'], 'width_mm' => $int($d['tray_w']), 'depth_mm' => $int($d['tray_d'])] : null,
                'piece_w_mm' => $int($d['piece_w_mm']), 'piece_d_mm' => $int($d['piece_d_mm']), 'gap_mm' => $int($d['gap_mm']), 'per_tray' => $int($d['per_tray']),
                'ppb' => $int($d['ppb']), 'bpc' => $int($d['bpc']), 'ppc' => $d['ppb'] && $d['bpc'] ? (int) $d['ppb'] * (int) $d['bpc'] : null,
                'packs_per_tray' => $d['per_tray'] && $d['ppb'] && (int) $d['per_tray'] % (int) $d['ppb'] === 0 ? intdiv((int) $d['per_tray'], (int) $d['ppb']) : null,
                'pack_type' => $d['pack_type'], 'pack_type_label' => $d['pack_type'] ? self::PACK_TYPES[$d['pack_type']][$i] : null, 'calc' => $calc],
        ];
        $out['done'] = [
            'recipe' => $lines && $d['yield_pcs'] !== null,
            'product' => $d['id_category'] !== null && self::productWeight($d) !== null && $d['bake_state'] !== null && $d['id_main_photo'] !== null,
            'quality' => $d['qc_target_g'] !== null && ($good || $bad),
            'packaging' => $d['ppb'] !== null && $d['bpc'] !== null && $d['pack_type'] !== null,
        ];
        $checks = ['lines' => (bool) $lines, 'yield' => $d['yield_pcs'] !== null, 'category' => $d['id_category'] !== null, 'weight' => self::productWeight($d) !== null,
            'bake_state' => $d['bake_state'] !== null, 'main_photo' => $d['id_main_photo'] !== null, 'ppb' => $d['ppb'] !== null, 'bpc' => $d['bpc'] !== null, 'pack_type' => $d['pack_type'] !== null];
        $out['missing'] = array_values(array_map(fn($k) => ['code' => $k, 'label' => self::REQUIRED[$k][$i]], array_keys(array_filter($checks, fn($ok) => !$ok))));
        $out['summary'] = $this->summary($out, $i);
        return $out;
    }

    /** Sous-titres des 4 écrans (maquettes : « 4 składniki, 4 etapy », « surowy mrożony · 95 g », « 2 Dobry · 3 Niedobry »). */
    private function summary(array $c, int $i): array
    {
        $n = count($c['recipe']['lines']);
        $s = count($c['recipe']['steps']);
        $w = self::productWeight(['weight_g' => $c['product']['weight_g'], 'weight_raw_g' => $c['product']['weight_raw_g'], 'bake_state' => $c['product']['bake_state']]);
        $p = $c['packaging'];
        return [
            'recipe' => $i ? "{$n} ingrédient" . ($n > 1 ? 's' : '') . ", {$s} étape" . ($s > 1 ? 's' : '') : $n . ' ' . self::plural($n, 'składnik', 'składniki', 'składników') . ', ' . $s . ' ' . self::plural($s, 'etap', 'etapy', 'etapów'),
            'product' => implode(' · ', array_filter([$c['product']['bake_state_label'], $w !== null ? self::fmt($w) . ' g' : null])),
            'quality' => count($c['quality']['good']) . ($i ? ' Bon · ' : ' Dobry · ') . count($c['quality']['bad']) . ($i ? ' Pas bon' : ' Niedobry'),
            'packaging' => implode(' · ', array_filter([$p['ppb'] ? $p['ppb'] . ($i ? ' pcs' : ' szt.') : null, $p['pack_type_label'], $p['bpc'] ? '× ' . $p['bpc'] : null])),
        ];
    }

    private function tile(array $d, int $i): array
    {
        $stage = (string) $d['stage'];
        return ['id' => (int) $d['id_test_product'], 'name' => trim((string) $d['name']), 'status' => $d['status'], 'step' => (int) $d['step'],
            'step_label' => self::STEP_LABELS[(int) $d['step']][$i] ?? '', 'stage_label' => DevProductService::STAGES[$stage][$i] ?? $stage,
            'updated_at' => $d['updated_at'], 'created_by' => $d['created_by_name'] ?: null, 'main_photo_id' => $d['id_main_photo'] !== null ? (int) $d['id_main_photo'] : null];
    }

    /** Identifiants de toutes les photos du produit (étapes, finition, qualité, principale, coupe). @return list<int> */
    private function photoIds(int $id): array
    {
        $d = $this->repo->draft($id);
        $c = $this->instructions->devContent($id);
        $ids = array_merge(array_column($c['steps'], 'photo_id'), array_column($c['quality'], 'photo_id'), [$d['id_main_photo'] ?? null, $d['id_cut_photo'] ?? null]);
        return array_values(array_unique(array_map('intval', array_filter($ids, fn($x) => $x !== null))));
    }

    private function draftOr404(int $id): array
    {
        return $this->repo->draft($id) ?? throw ApiException::notFound('new_product', $id);
    }

    /** Modifiable tant que le produit n'est ni lancé ni arrêté. */
    private function editable(int $id): array
    {
        $d = $this->draftOr404($id);
        if (in_array($d['stage'], ['launched', 'stopped'], true)) throw new ApiException('NEW_PRODUCT_CLOSED', 409);
        $dev = $this->dev->product($id);
        return $d + ['id_group' => $dev['id_group'] ?? null];
    }

    private function touch(int $id, int $employeeId): void
    {
        $this->repo->saveDraft($id, ['updated_by_employee' => $employeeId]);
    }

    /** Refus métier du service des instructions (message polonais) → 422 NEW_PRODUCT_REFUSED. */
    private function refused(callable $f): mixed
    {
        try {
            return $f();
        } catch (CustomException $e) {
            throw new ApiException('NEW_PRODUCT_REFUSED', $e->getCode() >= 400 && $e->getCode() < 500 ? (int) $e->getCode() : 422, [], ['message' => $e->getMessage()]);
        }
    }

    private function lang(ApiContext $context): int
    {
        return $context->translator->lang() === 'fr' ? 1 : 0;
    }

    private static function plural(int $n, string $one, string $few, string $many): string
    {
        if ($n === 1) return $one;
        return $n % 10 >= 2 && $n % 10 <= 4 && ($n % 100 < 12 || $n % 100 > 14) ? $few : $many;
    }

    private static function fmt(float $v): string
    {
        return rtrim(rtrim(number_format($v, 1, ',', ' '), '0'), ',');
    }
}

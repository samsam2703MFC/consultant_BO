<?php
declare(strict_types=1);

namespace App\Services\Workshop\Execution;

use App\Core\Api\Workshop\ApiContext;
use App\Core\Api\Workshop\ApiException;
use App\Core\Api\Workshop\Validator;
use App\Exceptions\CustomException;
use App\Repositories\Workshop\RecipeInstructionRepository;
use App\Services\Recipe\RecipeInstructionService;

/**
 * [465] Instrukcje receptur sur la tablette du groupe (onglet « Receptury », maquettes 3 et 4).
 *  - Lecture : la version APPROUVÉE de l'instruction (instantané published_json) — jamais le brouillon ; photos par
 *    GET /kiosk/recipe-instructions/photos/{id} (data URL, comme les photos de la tablette de hala).
 *  - Enregistrement (« Nagraj instrukcję ») : étapes et photos de référence « Dobry » / « Niedobry » ajoutées au brouillon,
 *    au nom de la personne badgée (PIN). Réservé aux postes qui portent le droit « recipe_instructions » (n_page_access) :
 *    le contexte de la tablette ne lit pas n_page_access, la vérification se fait ici, par poste (comme
 *    QualityRoundService::assertManager) — 403 RECIPE_INSTRUCTION_RIGHT sinon. Le bureau approuve ensuite.
 */
final class KioskInstructionService
{
    public const RIGHT = 'recipe_instructions';
    private const KINDS = ['good', 'bad'];

    public function __construct(private RecipeInstructionService $instructions, private RecipeInstructionRepository $repo)
    {
    }

    /** Instruction approuvée de la recette (null : jamais approuvée), droit d'enregistrer, brouillon pour l'enregistrement. */
    public function show(int $recipeId, ApiContext $context): array
    {
        $employee = $this->employee($context);
        $recipe = $this->recipe($recipeId);
        $fr = $context->translator->lang() === 'fr';
        $can = $this->repo->employeeHasRight($employee, self::RIGHT);
        $pub = $this->instructions->published($recipeId);
        return [
            'recipe_id' => $recipeId,
            'name' => (string) ((int) $recipe['id_type'] === 3 && $recipe['product_name'] ? $recipe['product_name'] : $recipe['name']),
            'instruction' => $pub !== null ? $this->publishedOut($pub, $fr) : null,
            'can_record' => $can,
            'draft' => $can ? $this->draft($recipeId) : null,
            'reasons' => $can ? $this->reasons($fr) : [],
        ];
    }

    /** « Następny etap » : étape enregistrée en direct (photo, titre, note, minutes), à la fin du brouillon. */
    public function recordStep(int $recipeId, array $body, ApiContext $context): array
    {
        $employee = $this->assertRecorder($context);
        $this->recipe($recipeId);
        $v = (new Validator($body))->only(['title', 'note', 'minutes', 'photo'])
            ->string('title', 200, true)->string('note', 4000, false, true)->integer('minutes', false, 0, RecipeInstructionService::MAX_MINUTES, true)
            ->string('photo', 4_000_000, false, true);
        $v->throwIfInvalid();
        $photo = $v->value('photo');
        $step = $this->refusedAs(fn() => $this->instructions->recordStep($recipeId, [
            'title' => (string) $v->value('title'), 'body' => $v->value('note'), 'minutes' => $v->value('minutes'),
            'photo' => is_string($photo) && $photo !== '' ? $photo : null,
        ], $employee));
        return ['step' => ['no' => $step['no'], 'title' => $step['title'], 'body' => $step['body'], 'minutes' => $step['minutes'], 'photo_id' => $step['photo_id']],
            'draft' => $this->draft($recipeId)];
    }

    /** Photo de référence « Dobry » / « Niedobry » (raison obligatoire pour « Niedobry ») ajoutée au brouillon. */
    public function addQualityRef(int $recipeId, array $body, ApiContext $context): array
    {
        $employee = $this->assertRecorder($context);
        $this->recipe($recipeId);
        $v = (new Validator($body))->only(['kind', 'photo', 'caption', 'reason_code'])
            ->choice('kind', self::KINDS, true)->string('photo', 4_000_000, true)->string('caption', 300, false, true)->string('reason_code', 24, false, true);
        if ($v->value('kind') === 'bad' && trim((string) $v->value('reason_code')) === '') $v->add('reason_code', 'REQUIRED');
        $v->throwIfInvalid();
        $ref = $this->refusedAs(fn() => $this->instructions->addQualityRef($recipeId, [
            'kind' => (string) $v->value('kind'), 'photo' => (string) $v->value('photo'), 'caption' => $v->value('caption'),
            'reason_code' => $v->value('kind') === 'bad' ? (string) $v->value('reason_code') : null,
        ], $employee));
        return ['ref' => ['id' => $ref['id'], 'kind' => $ref['kind'], 'photo_id' => $ref['photo_id'], 'caption' => $ref['caption'], 'reason_code' => $ref['reason_code']],
            'draft' => $this->draft($recipeId)];
    }

    /** Photo d'une instruction (étape ou référence) en data URL. */
    public function photo(int $id): array
    {
        $p = $this->instructions->photo($id) ?? throw ApiException::notFound('photo', $id);
        return ['id' => $id, 'src' => 'data:' . $p['mime'] . ';base64,' . base64_encode((string) $p['bytes'])];
    }

    /** La personne badgée, à un poste qui porte le droit « recipe_instructions ». @return int n_prod_employee.id */
    public function assertRecorder(ApiContext $context): int
    {
        $employee = $this->employee($context);
        if (!$this->repo->employeeHasRight($employee, self::RIGHT)) throw new ApiException('RECIPE_INSTRUCTION_RIGHT', 403);
        return $employee;
    }

    // ---------------------------------------------------------------------------------------------------------------

    private function employee(ApiContext $context): int
    {
        if ($context->employeeId === null) throw new ApiException('EMPLOYEE_UNAUTHENTICATED', 401);
        return $context->employeeId;
    }

    private function recipe(int $recipeId): array
    {
        return $this->repo->recipe($recipeId) ?? throw ApiException::notFound('recipe', $recipeId);
    }

    /** Erreurs métier du service (messages polonais) → 422 / 404 de l'API. */
    private function refusedAs(callable $fn): array
    {
        try {
            return $fn();
        } catch (CustomException $e) {
            $status = in_array((int) $e->getCode(), [404, 409], true) ? (int) $e->getCode() : 422;
            throw new ApiException('RECIPE_INSTRUCTION_REFUSED', $status, [], ['detail' => $e->getMessage()]);
        }
    }

    /** Ce que lit la tablette : étapes, références qualité et raisons de la version approuvée (libellés dans la langue). */
    private function publishedOut(array $p, bool $fr): array
    {
        $ref = fn(array $q) => ['photo_id' => (int) $q['photo_id'], 'caption' => $q['caption'] ?? null, 'reason_code' => $q['reason_code'] ?? null,
            'reason' => ($q['reason_code'] ?? null) !== null ? ($fr ? ($q['reason_fr'] ?? null) : ($q['reason_pl'] ?? null)) : null];
        return [
            'version' => (int) ($p['version'] ?? 0), 'approved_at' => $p['approved_at'] ?? null,
            'steps' => array_map(fn($s) => ['no' => (int) $s['no'], 'title' => (string) $s['title'], 'body' => $s['body'] ?? null, 'tag' => $s['tag'] ?? null,
                'minutes' => isset($s['minutes']) ? (int) $s['minutes'] : null, 'control' => (string) ($s['control'] ?? 'none'),
                'value_min' => isset($s['value_min']) ? (float) $s['value_min'] : null, 'value_max' => isset($s['value_max']) ? (float) $s['value_max'] : null,
                'value_unit' => $s['value_unit'] ?? null, 'photo_id' => isset($s['photo_id']) ? (int) $s['photo_id'] : null], array_values((array) ($p['steps'] ?? []))),
            'quality' => ['good' => array_map($ref, array_values((array) ($p['quality']['good'] ?? []))), 'bad' => array_map($ref, array_values((array) ($p['quality']['bad'] ?? [])))],
        ];
    }

    /** Brouillon (enregistrement) : étapes déjà là, références par sorte, numéro de la prochaine étape. */
    private function draft(int $recipeId): array
    {
        $instr = $this->repo->byRecipe($recipeId);
        if ($instr === null) {
            // Pas encore de brouillon : il sera créé au premier enregistrement avec les anciennes étapes texte.
            $text = count(array_filter($this->repo->textSteps($recipeId), fn($x) => trim((string) $x) !== ''));
            return ['exists' => false, 'version' => 0, 'steps' => [], 'next_no' => $text + 1, 'good' => 0, 'bad' => 0];
        }
        $id = (int) $instr['id'];
        $steps = [];
        foreach ($this->repo->steps($id) as $i => $s) $steps[] = ['no' => $i + 1, 'title' => $s['title'], 'photo_id' => $s['id_photo'] !== null ? (int) $s['id_photo'] : null];
        $refs = ['good' => 0, 'bad' => 0];
        foreach ($this->repo->qualityRefs($id) as $q) $refs[$q['kind']]++;
        return ['exists' => true, 'version' => (int) $instr['version'], 'steps' => $steps, 'next_no' => count($steps) + 1] + $refs;
    }

    /** Liste active des raisons « Niedobry » (enregistrement d'une référence). */
    private function reasons(bool $fr): array
    {
        return array_map(fn($r) => ['code' => $r['code'], 'label' => $fr ? $r['label_fr'] : $r['label_pl']], $this->repo->reasons());
    }
}

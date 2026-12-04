<?php
declare(strict_types=1);

namespace App\Core\Api\Workshop;

use App\Services\Recipe\RecipeInstructionService;

/**
 * OpenAPI : Instrukcje receptur sur la tablette du groupe [465] — lecture de la version approuvée (étape par étape),
 * enregistrement d'étapes et de photos de référence « Dobry » / « Niedobry » dans le brouillon, photos.
 */
final class OpenApiRecipeInstruction
{
    public static function operations(): array
    {
        $t = 'kiosk';
        $right = ' Réservé aux postes qui portent le droit « recipe_instructions » (n_page_access du poste de la personne badgée), sinon 403 RECIPE_INSTRUCTION_RIGHT.'
            . ' Erreur du service (titre vide, photo trop grande, trop de références…) : 422 RECIPE_INSTRUCTION_REFUSED, message en polonais.';
        return [
            'GET /kiosk/recipe-instructions/{id:\d+}' => ['tag' => $t, 'id' => 'kioskRecipeInstruction', 'summary' => 'Instrukcja receptury / Instruction de la recette', 'response' => 'KioskRecipeInstruction', 'errors' => [401, 404],
                'description' => "id = product_recipe.id. instruction : la version APPROUVÉE (null si jamais approuvée) — une modification au bureau après approbation ne change rien ici avant la "
                    . "nouvelle approbation. can_record : le poste de la personne badgée porte le droit « recipe_instructions » ; draft et reasons seulement dans ce cas."],
            'POST /kiosk/recipe-instructions/{id:\d+}/steps' => ['tag' => $t, 'id' => 'kioskRecipeInstructionStep', 'summary' => 'Nagraj etap / Enregistrer une étape', 'body' => 'KioskInstructionStepInput',
                'response' => 'KioskInstructionStepResult', 'ok' => 201, 'errors' => [400, 401, 404, 422],
                'description' => "Étape ajoutée à la fin du brouillon (créé au besoin), photo en n_recipe_instruction_photo (source tablet, created_by_employee = personne badgée). "
                    . "Le bureau la complète et approuve ; la tablette ne la montre qu'après approbation." . $right],
            'POST /kiosk/recipe-instructions/{id:\d+}/quality' => ['tag' => $t, 'id' => 'kioskRecipeInstructionQuality', 'summary' => 'Wzorzec Dobry / Niedobry / Référence qualité', 'body' => 'KioskQualityRefInput',
                'response' => 'KioskQualityRefResult', 'ok' => 201, 'errors' => [400, 401, 404, 422],
                'description' => 'Photo de référence ajoutée au brouillon ; reason_code (n_quality_reason) obligatoire pour « bad » et ajouté aux raisons proposées du produit ; '
                    . RecipeInstructionService::MAX_REFS . ' photos par sorte au plus.' . $right],
            'GET /kiosk/recipe-instructions/photos/{id:\d+}' => ['tag' => $t, 'id' => 'kioskRecipeInstructionPhoto', 'summary' => 'Zdjęcie instrukcji / Photo de l\'instruction', 'response' => 'KioskInstructionPhoto', 'errors' => [401, 404],
                'description' => 'Photo d\'une étape ou d\'une référence qualité (n_recipe_instruction_photo) en data URL ; tablette appairée (tablette du groupe ou tablette jakości).'],
        ];
    }

    public static function schemas(): array
    {
        $int = ['type' => 'integer'];
        $nInt = ['type' => 'integer', 'nullable' => true];
        $nNum = ['type' => 'number', 'nullable' => true];
        $str = ['type' => 'string'];
        $nStr = ['type' => 'string', 'nullable' => true];
        $ref = ['type' => 'object', 'properties' => ['photo_id' => $int, 'caption' => $nStr, 'reason_code' => $nStr, 'reason' => $nStr]];
        $reason = ['type' => 'object', 'properties' => ['code' => $str, 'label' => $str]];
        return [
            'KioskRecipeInstruction' => ['type' => 'object', 'properties' => [
                'recipe_id' => $int, 'name' => $str, 'can_record' => ['type' => 'boolean'],
                'instruction' => ['type' => 'object', 'nullable' => true, 'properties' => [
                    'version' => $int, 'approved_at' => $nStr,
                    'steps' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                        'no' => $int, 'title' => $str, 'body' => $nStr, 'tag' => ['type' => 'string', 'nullable' => true, 'enum' => RecipeInstructionService::TAGS],
                        'minutes' => $nInt, 'control' => ['type' => 'string', 'enum' => RecipeInstructionService::CONTROLS], 'value_min' => $nNum, 'value_max' => $nNum,
                        'value_unit' => $nStr, 'photo_id' => $nInt]]],
                    'quality' => ['type' => 'object', 'properties' => ['good' => ['type' => 'array', 'items' => $ref], 'bad' => ['type' => 'array', 'items' => $ref]]]]],
                'draft' => ['$ref' => '#/components/schemas/KioskInstructionDraft'],
                'reasons' => ['type' => 'array', 'items' => $reason]]],
            'KioskInstructionDraft' => ['type' => 'object', 'nullable' => true, 'properties' => ['exists' => ['type' => 'boolean'], 'version' => $int, 'next_no' => $int, 'good' => $int, 'bad' => $int,
                'steps' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['no' => $int, 'title' => $str, 'photo_id' => $nInt]]]]],
            'KioskInstructionStepInput' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['title'], 'properties' => [
                'title' => ['type' => 'string', 'maxLength' => 200], 'note' => ['type' => 'string', 'maxLength' => 4000, 'nullable' => true],
                'minutes' => ['type' => 'integer', 'minimum' => 0, 'maximum' => RecipeInstructionService::MAX_MINUTES, 'nullable' => true],
                'photo' => ['type' => 'string', 'nullable' => true, 'description' => 'data:image/jpeg;base64,… (1600 px au plus côté tablette, 2,5 MB au plus)']]],
            'KioskInstructionStepResult' => ['type' => 'object', 'properties' => ['step' => ['type' => 'object', 'properties' => ['no' => $int, 'title' => $str, 'body' => $nStr, 'minutes' => $nInt, 'photo_id' => $nInt]],
                'draft' => ['$ref' => '#/components/schemas/KioskInstructionDraft']]],
            'KioskQualityRefInput' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['kind', 'photo'], 'properties' => [
                'kind' => ['type' => 'string', 'enum' => ['good', 'bad']], 'photo' => ['type' => 'string', 'description' => 'data:image/jpeg;base64,…'],
                'caption' => ['type' => 'string', 'maxLength' => 300, 'nullable' => true], 'reason_code' => ['type' => 'string', 'maxLength' => 24, 'nullable' => true, 'description' => 'obligatoire pour « bad »']]],
            'KioskQualityRefResult' => ['type' => 'object', 'properties' => ['ref' => ['type' => 'object', 'properties' => ['id' => $int, 'kind' => $str, 'photo_id' => $int, 'caption' => $nStr, 'reason_code' => $nStr]],
                'draft' => ['$ref' => '#/components/schemas/KioskInstructionDraft']]],
            'KioskInstructionPhoto' => ['type' => 'object', 'properties' => ['id' => $int, 'src' => $str]],
        ];
    }
}

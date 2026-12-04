<?php
declare(strict_types=1);

namespace App\Core\Api\Workshop;

use App\Services\Workshop\Execution\NewProductService;

/**
 * OpenAPI : [465] B2 « Nowy produkt » de A à Z sur la tablette (onglet « Nowe produkty ») — Receptura → Produkt →
 * Kontrola jakości → Pakowanie, reprenable, puis « Wyślij do biura » (produit de test du circuit « Nowe produkty »).
 */
final class OpenApiNewProduct
{
    public static function operations(): array
    {
        $t = 'kiosk';
        $who = ' Personne identifiée dont le poste a le droit « recipe_instructions » (sinon 403 NEW_PRODUCT_RIGHT ; migration 277 absente : 409 NEW_PRODUCT_NOT_READY).';
        $chain = ' Réponse : le fil complet (NewProduct).';
        return [
            'GET /kiosk/new-products' => ['tag' => $t, 'id' => 'newProducts', 'summary' => 'Nowy produkt : do dokończenia / Nouveau produit : à reprendre', 'response' => 'NewProductHome', 'errors' => [401, 403, 409],
                'description' => 'Produits commencés sur la tablette, pas encore lancés ni arrêtés (brouillons d\'abord), et listes de choix (catégories, plaques actives, cuisson, emballages, raisons « Niedobry »).' . $who],
            'POST /kiosk/new-products' => ['tag' => $t, 'id' => 'newProductCreate', 'summary' => 'Nowy produkt / Nouveau produit', 'body' => 'NewProductCreate', 'response' => 'NewProduct', 'ok' => 201, 'errors' => [400, 401, 403, 409, 422],
                'description' => 'Produit de test (Propozycja) dans le circuit « Nowe produkty », étape « Pomysł », hors des tablettes de groupe tant qu\'il n\'est pas envoyé ; section du groupe de la tablette.' . $who],
            'GET /kiosk/new-products/items' => ['tag' => $t, 'id' => 'newProductItems', 'summary' => 'Szukaj surowca lub półproduktu / Chercher une matière ou un semi-produit', 'response' => 'NewProductItem', 'list' => true, 'errors' => [401, 403, 409],
                'query' => ['q' => ['type' => 'string', 'description' => 'au moins 2 caractères']], 'description' => '20 résultats au plus, les noms les plus courts d\'abord.' . $who],
            'GET /kiosk/new-products/{id:\d+}' => ['tag' => $t, 'id' => 'newProduct', 'summary' => 'Nowy produkt : 4 kroki / Nouveau produit : 4 écrans', 'response' => 'NewProduct', 'errors' => [401, 403, 404, 409], 'description' => 'Reprise du fil.' . $who],
            'PUT /kiosk/new-products/{id:\d+}' => ['tag' => $t, 'id' => 'newProductSave', 'summary' => 'Zapisz / Enregistrer', 'body' => 'NewProductInput', 'response' => 'NewProduct', 'errors' => [400, 401, 403, 404, 409, 422],
                'description' => 'Sections données seulement (recipe, product, quality, packaging) ; lines remplace la liste. Pièces par plaque recalculées (meilleure orientation). Produit lancé ou arrêté : 409 NEW_PRODUCT_CLOSED.' . $who . $chain],
            'POST /kiosk/new-products/{id:\d+}/steps' => ['tag' => $t, 'id' => 'newProductStep', 'summary' => 'Dodaj etap (receptura lub wykończenie) / Ajouter une étape', 'body' => 'NewProductStepInput', 'response' => 'NewProduct', 'ok' => 201, 'errors' => [400, 401, 403, 404, 409, 422],
                'description' => 'Étape de l\'instruction du produit (phase prep = receptura, finish = wykończenie), photo en data URL (JPEG / PNG / WebP, 2,5 MB). Refus métier : 422 NEW_PRODUCT_REFUSED.' . $who . $chain],
            'DELETE /kiosk/new-products/{id:\d+}/steps/{step:\d+}' => ['tag' => $t, 'id' => 'newProductStepDelete', 'summary' => 'Usuń etap / Supprimer une étape', 'response' => 'NewProduct', 'errors' => [401, 403, 404, 409], 'description' => $who . $chain],
            'POST /kiosk/new-products/{id:\d+}/quality' => ['tag' => $t, 'id' => 'newProductQuality', 'summary' => 'Wzorzec Dobry / Niedobry / Référence Bon / Pas bon', 'body' => 'NewProductQualityInput', 'response' => 'NewProduct', 'ok' => 201, 'errors' => [400, 401, 403, 404, 409, 422],
                'description' => 'Photo de référence ; « bad » : raison de la liste commune obligatoire (422 NEW_PRODUCT_REFUSED).' . $who . $chain],
            'DELETE /kiosk/new-products/{id:\d+}/quality/{ref:\d+}' => ['tag' => $t, 'id' => 'newProductQualityDelete', 'summary' => 'Usuń wzorzec / Supprimer une référence', 'response' => 'NewProduct', 'errors' => [401, 403, 404, 409], 'description' => $who . $chain],
            'POST /kiosk/new-products/{id:\d+}/photo' => ['tag' => $t, 'id' => 'newProductPhoto', 'summary' => 'Zdjęcie produktu lub przekroju / Photo du produit ou de la coupe', 'body' => 'NewProductPhotoInput', 'response' => 'NewProduct', 'errors' => [400, 401, 403, 404, 409, 422],
                'description' => 'main = photo principale (vignette du produit lancé), cut = coupe.' . $who . $chain],
            'GET /kiosk/new-products/{id:\d+}/photos/{photo:\d+}' => ['tag' => $t, 'id' => 'newProductPhotoShow', 'summary' => 'Zdjęcie / Photo', 'response' => 'NewProductPhoto', 'errors' => [401, 403, 404, 409],
                'description' => 'Seulement une photo de ce produit (étape, finition, qualité, principale, coupe), en data URL.' . $who],
            'POST /kiosk/new-products/{id:\d+}/send' => ['tag' => $t, 'id' => 'newProductSend', 'summary' => 'Wyślij do biura / Envoyer au bureau', 'response' => 'NewProduct', 'errors' => [401, 403, 404, 409, 422],
                'description' => 'Tout le nécessaire saisi (sinon 422 NEW_PRODUCT_INCOMPLETE, missing) → étape « Wprowadzenie » (recette confirmée par la personne), produit visible sur la tablette du groupe, cloche ERP. Le bureau vérifie, fixe prix et TVA et lance le produit.' . $who . $chain],
        ];
    }

    public static function schemas(): array
    {
        $int = ['type' => 'integer'];
        $nInt = ['type' => 'integer', 'nullable' => true];
        $num = ['type' => 'number'];
        $nNum = ['type' => 'number', 'nullable' => true];
        $str = ['type' => 'string'];
        $nStr = ['type' => 'string', 'nullable' => true];
        $bool = ['type' => 'boolean'];
        $code = ['type' => 'object', 'properties' => ['code' => $str, 'label' => $str]];
        $step = ['type' => 'object', 'properties' => ['id' => $int, 'title' => $str, 'body' => $nStr, 'minutes' => $nInt, 'temp_c' => $nNum, 'humidity_pct' => $nInt,
            'phase' => ['type' => 'string', 'enum' => ['prep', 'finish']], 'photo_id' => $nInt]];
        $ref = ['type' => 'object', 'properties' => ['id' => $int, 'kind' => ['type' => 'string', 'enum' => ['good', 'bad']], 'photo_id' => $nInt, 'caption' => $nStr, 'reason_code' => $nStr, 'reason_label' => $nStr]];
        $kind = ['type' => 'string', 'enum' => ['material', 'semi'], 'description' => 'material = surowiec, semi = półprodukt (recette de type 2)'];
        $bake = ['type' => 'string', 'nullable' => true, 'enum' => array_keys(NewProductService::BAKE_STATES), 'description' => 'none = surowy mrożony, par_baked = podpieczony, baked = upieczony'];
        $pack = ['type' => 'string', 'nullable' => true, 'enum' => array_keys(NewProductService::PACK_TYPES), 'description' => 'bag_pe = worek PE, carton = karton, tray = tacka'];
        $tile = ['type' => 'object', 'properties' => ['id' => $int, 'name' => $str, 'status' => ['type' => 'string', 'enum' => ['draft', 'sent']], 'step' => $int, 'step_label' => $str, 'stage_label' => $str,
            'updated_at' => $str, 'created_by' => $nStr, 'main_photo_id' => $nInt]];
        return [
            'NewProductHome' => ['type' => 'object', 'properties' => ['employee' => ['type' => 'object', 'properties' => ['id' => $int, 'name' => $str]], 'drafts' => ['type' => 'array', 'items' => $tile],
                'options' => ['type' => 'object', 'properties' => [
                    'categories' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['id' => $int, 'name' => $str]]],
                    'trays' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['id' => $int, 'name' => $str, 'width_mm' => $int, 'depth_mm' => $int]]],
                    'bake_states' => ['type' => 'array', 'items' => $code], 'pack_types' => ['type' => 'array', 'items' => $code], 'reasons' => ['type' => 'array', 'items' => $code],
                    'steps' => ['type' => 'array', 'items' => $str]]]]],
            'NewProductItem' => ['type' => 'object', 'properties' => ['kind' => $kind, 'id' => $int, 'name' => $str, 'unit' => $str]],
            'NewProductCreate' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['name'], 'properties' => ['name' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 255]]],
            'NewProduct' => ['type' => 'object', 'properties' => [
                'id' => $int, 'name' => $str, 'name_fr' => $nStr, 'status' => ['type' => 'string', 'enum' => ['draft', 'sent']], 'step' => $int, 'stage' => $str, 'stage_label' => $str, 'launched' => $bool,
                'final_product_id' => $nInt, 'created_by' => $nStr, 'created_at' => $str, 'updated_at' => $str, 'sent_at' => $nStr, 'sent_by' => $nStr,
                'recipe' => ['type' => 'object', 'properties' => ['yield_pcs' => ['type' => 'number', 'nullable' => true, 'description' => 'pièces par zarób'],
                    'lines' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['kind' => $kind, 'id' => $int, 'name' => $str, 'unit' => $str, 'quantity' => ['type' => 'number', 'description' => 'pour un zarób']]]],
                    'steps' => ['type' => 'array', 'items' => $step]]],
                'product' => ['type' => 'object', 'properties' => ['category' => ['type' => 'object', 'nullable' => true, 'properties' => ['id' => $int, 'name' => $str]],
                    'weight_g' => ['type' => 'number', 'nullable' => true, 'description' => 'après cuisson'], 'weight_raw_g' => ['type' => 'number', 'nullable' => true, 'description' => 'avant cuisson'],
                    'bake_state' => $bake, 'bake_state_label' => $nStr, 'main_photo_id' => $nInt, 'cut_photo_id' => $nInt, 'finishing' => ['type' => 'array', 'items' => $step]]],
                'quality' => ['type' => 'object', 'properties' => ['target_g' => $nNum, 'tolerance_g' => $nNum, 'good' => ['type' => 'array', 'items' => $ref], 'bad' => ['type' => 'array', 'items' => $ref],
                    'reasons' => ['type' => 'array', 'items' => $str]]],
                'packaging' => ['type' => 'object', 'properties' => ['id_tray' => $nInt, 'tray' => ['type' => 'object', 'nullable' => true, 'properties' => ['name' => $str, 'width_mm' => $int, 'depth_mm' => $int]],
                    'piece_w_mm' => $nInt, 'piece_d_mm' => $nInt, 'gap_mm' => $nInt, 'per_tray' => $nInt, 'ppb' => $nInt, 'bpc' => $nInt, 'ppc' => $nInt, 'packs_per_tray' => $nInt,
                    'pack_type' => $pack, 'pack_type_label' => $nStr,
                    'calc' => ['type' => 'object', 'nullable' => true, 'properties' => ['count' => $int, 'cols' => $int, 'rows' => $int, 'rotated' => $bool, 'recommended' => $nInt,
                        'options' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['ppb' => $int, 'packs' => $int]]]]]]],
                'done' => ['type' => 'object', 'properties' => ['recipe' => $bool, 'product' => $bool, 'quality' => $bool, 'packaging' => $bool]],
                'missing' => ['type' => 'array', 'items' => $code],
                'summary' => ['type' => 'object', 'properties' => ['recipe' => $str, 'product' => $str, 'quality' => $str, 'packaging' => $str]]]],
            'NewProductInput' => ['type' => 'object', 'additionalProperties' => false, 'properties' => [
                'step' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 4, 'description' => 'écran où reprendre'],
                'recipe' => ['type' => 'object', 'additionalProperties' => false, 'properties' => ['yield_pcs' => ['type' => 'number', 'nullable' => true, 'exclusiveMinimum' => 0],
                    'lines' => ['type' => 'array', 'maxItems' => NewProductService::MAX_LINES, 'items' => ['type' => 'object', 'required' => ['kind', 'id', 'quantity'],
                        'properties' => ['kind' => $kind, 'id' => $int, 'quantity' => ['type' => 'number', 'exclusiveMinimum' => 0]]]]]],
                'product' => ['type' => 'object', 'additionalProperties' => false, 'properties' => ['name' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 255], 'name_fr' => $nStr,
                    'id_category' => $nInt, 'weight_g' => $nNum, 'weight_raw_g' => $nNum, 'bake_state' => $bake]],
                'quality' => ['type' => 'object', 'additionalProperties' => false, 'properties' => ['target_g' => $nNum, 'tolerance_g' => ['type' => 'number', 'nullable' => true, 'description' => 'inférieure au poids cible']]],
                'packaging' => ['type' => 'object', 'additionalProperties' => false, 'properties' => ['id_tray' => $nInt, 'piece_w_mm' => $nInt, 'piece_d_mm' => $nInt, 'gap_mm' => $nInt,
                    'ppb' => $nInt, 'bpc' => $nInt, 'pack_type' => $pack]]]],
            'NewProductStepInput' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['title'], 'properties' => ['title' => ['type' => 'string', 'maxLength' => 200], 'body' => $nStr,
                'minutes' => $nInt, 'temp_c' => ['type' => 'number', 'nullable' => true, 'minimum' => -40, 'maximum' => 350], 'humidity_pct' => ['type' => 'integer', 'nullable' => true, 'minimum' => 0, 'maximum' => 100],
                'phase' => ['type' => 'string', 'enum' => ['prep', 'finish']], 'photo' => ['type' => 'string', 'nullable' => true, 'description' => 'data URL']]],
            'NewProductQualityInput' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['kind', 'photo'], 'properties' => ['kind' => ['type' => 'string', 'enum' => ['good', 'bad']],
                'photo' => ['type' => 'string', 'description' => 'data URL'], 'caption' => $nStr, 'reason_code' => $nStr]],
            'NewProductPhotoInput' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['kind', 'photo'], 'properties' => ['kind' => ['type' => 'string', 'enum' => ['main', 'cut']],
                'photo' => ['type' => 'string', 'description' => 'data URL']]],
            'NewProductPhoto' => ['type' => 'object', 'properties' => ['id' => $int, 'src' => ['type' => 'string', 'description' => 'data URL']]],
        ];
    }
}

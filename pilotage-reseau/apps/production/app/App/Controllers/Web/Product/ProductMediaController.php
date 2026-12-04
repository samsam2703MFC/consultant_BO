<?php
namespace App\Controllers\Web\Product;

use App\Core\Web\BaseController;
use App\Core\Web\JsonErrors;
use App\Services\Organization\PageAccessService;
use App\Services\Recipe\RecipeInstructionService;
use App\Services\Workshop\ProductMediaService;
use Symfony\Component\HttpFoundation\Request;

/**
 * Karta produktu : zdjęcie produktu (slot 0). [465] Etapy : ceux de l'instruction de la recette du produit, en lecture, avec le
 * lien vers l'assistant « Instrukcja receptury » (droit « recipe_instructions ») ; les emplacements 1–4 ne s'éditent plus ici.
 */
class ProductMediaController extends BaseController
{
    use JsonErrors;

    public function __construct(private ProductMediaService $media, private RecipeInstructionService $instructions, private PageAccessService $access) {}

    public function sheet($id)
    {
        $data = $this->media->sheet((int) $id);
        try {
            $data['instruction'] = $this->instructions->forProductCard((int) $id);
            if ($data['instruction'] !== null) $data['instruction']['can_open'] = $this->access->canSee($this->userId(), '/recipe-instructions');
        } catch (\Throwable $e) {
            // Migration 276 pas encore jouée : la fiche reste utilisable, sans le bloc des étapes.
            error_log('[product-card instruction] ' . $e->getMessage());
            $data['instruction'] = null;
        }
        return $this->json(['data' => $data]);
    }

    public function save($id, $slot)
    {
        try {
            return $this->json(['message' => 'Zapisano.', 'data' => $this->media->save((int) $id, (int) $slot, $this->getJson(Request::createFromGlobals()), $this->userId())]);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    public function deleteImage($id, $slot)
    {
        try {
            return $this->json(['message' => 'Usunięto zdjęcie.', 'data' => $this->media->deleteImage((int) $id, (int) $slot)]);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    public function image($id, $slot)
    {
        $img = $this->media->image((int) $id, (int) $slot);
        if ($img === null) {
            http_response_code(404);
            return '';
        }
        header('Content-Type: ' . $img['mime']);
        header('Cache-Control: private, max-age=604800');
        header('X-Content-Type-Options: nosniff');
        return $img['image'];
    }

    private function userId(): ?int
    {
        $id = user('id');
        return $id ? (int) $id : null;
    }
}

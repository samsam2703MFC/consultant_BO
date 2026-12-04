<?php
declare(strict_types=1);

namespace App\Controllers\Web\Recipe;

use App\Core\Web\BaseController;
use App\Core\Web\JsonErrors;
use App\Exceptions\CustomException;
use App\Services\Organization\PageAccessService;
use App\Services\Workshop\Execution\NewProductService;
use Symfony\Component\HttpFoundation\Request;

/**
 * [465] B2 : blachy sklepów (60 × 40, 40 × 30 cm…) pour l'écran « Pakowanie » de « Nowy produkt » sur la tablette (pièces
 * par plaque). Même droit que les instructions de recette : la page est sous /recipe-instructions, l'appel ajax le vérifie.
 */
final class StoreTrayController extends BaseController
{
    use JsonErrors;

    public function __construct(private NewProductService $products, private PageAccessService $access)
    {
    }

    /** GET /recipe-instructions/trays */
    public function index()
    {
        $this->view('recipe/trays', ['trays' => $this->products->trays()]);
    }

    /** PUT /ajax/recipe-instructions/trays {trays: [{id?, name, width_mm, depth_mm, active}]} */
    public function save()
    {
        try {
            if (!$this->access->canSee($this->userId(), RecipeInstructionController::PATH)) throw new CustomException('Brak dostępu do ustawień blach.', 'errors', 403);
            $in = $this->getJson(Request::createFromGlobals()) ?: [];
            $rows = is_array($in['trays'] ?? null) ? $in['trays'] : [];
            return $this->json(['message' => 'Zapisano blachy.', 'data' => $this->products->saveTrays($rows, $this->userId())]);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    private function userId(): ?int
    {
        $id = user('id');
        return $id ? (int) $id : null;
    }
}

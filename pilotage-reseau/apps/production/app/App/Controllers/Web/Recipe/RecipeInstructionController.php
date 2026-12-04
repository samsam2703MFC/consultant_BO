<?php
declare(strict_types=1);

namespace App\Controllers\Web\Recipe;

use App\Core\Web\BaseController;
use App\Core\Web\JsonErrors;
use App\Exceptions\CustomException;
use App\Services\Organization\PageAccessService;
use App\Services\Recipe\RecipeInstructionService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * [465] Instrukcje receptur — assistant bureau (maquettes 1 et 2) : Opis → Etapy → Jakość → Zatwierdź, photos (fichier,
 * Ctrl+V), approbation avec version. Droit « recipe_instructions » : App contrôle les pages (assistant, photos), les appels
 * ajax vérifient le même droit ici.
 */
final class RecipeInstructionController extends BaseController
{
    use JsonErrors;

    public const PATH = '/recipe-instructions';

    public function __construct(private RecipeInstructionService $instructions, private PageAccessService $access)
    {
    }

    /** GET /recipe-instructions/{recipeId} — assistant (brouillon créé à la première ouverture). */
    public function index($recipeId)
    {
        try {
            $data = $this->instructions->forEditor((int) $recipeId, $this->userId());
        } catch (CustomException $e) {
            return new Response($e->getMessage(), (int) $e->getCode() ?: 400, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $this->view('recipe/instruction', ['instruction' => $data]);
    }

    /** PUT /ajax/recipe-instructions/{recipeId} {steps, quality, reasons} */
    public function save($recipeId)
    {
        return $this->run(fn() => ['message' => 'Szkic zapisany.', 'data' => $this->instructions->save((int) $recipeId, $this->input(), $this->userId())]);
    }

    /** POST /ajax/recipe-instructions/{recipeId}/approve */
    public function approve($recipeId)
    {
        return $this->run(function () use ($recipeId) {
            $d = $this->instructions->approve((int) $recipeId, $this->userId());
            return ['message' => 'Instrukcja v' . $d['version'] . ' zatwierdzona — widoczna na tablecie.', 'data' => $d];
        });
    }

    /** POST /ajax/recipe-instructions/photos {photo: dataURL} — zdjęcie etapu albo wzorca jakości (plik, Ctrl+V). */
    public function upload()
    {
        return $this->run(function () {
            $id = $this->instructions->addPhoto((string) ($this->input()['photo'] ?? ''), 'desk', $this->userId(), null);
            return ['message' => 'Zdjęcie dodane.', 'data' => ['id' => $id, 'url' => ROOT . self::PATH . '/photo/' . $id]];
        });
    }

    /** GET /recipe-instructions/photo/{id} */
    public function photo($id)
    {
        $p = $this->instructions->photo((int) $id);
        if ($p === null) return new Response('', 404);
        return new Response($p['bytes'], 200, ['Content-Type' => $p['mime'], 'Cache-Control' => 'private, max-age=86400',
            'Content-Length' => (string) strlen($p['bytes']), 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Droit vérifié, puis réponse JSON (erreurs : JsonErrors). */
    private function run(callable $f)
    {
        try {
            if (!$this->access->canSee($this->userId(), self::PATH)) throw new CustomException('Brak dostępu do instrukcji receptur.', 'errors', 403);
            return $this->json($f());
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    private function input(): array
    {
        return $this->getJson(Request::createFromGlobals());
    }

    private function userId(): ?int
    {
        $id = user('id');
        return $id ? (int) $id : null;
    }
}

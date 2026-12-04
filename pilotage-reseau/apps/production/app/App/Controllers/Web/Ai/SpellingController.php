<?php
declare(strict_types=1);

namespace App\Controllers\Web\Ai;

use App\Core\Web\BaseController;
use App\Exceptions\CustomException;
use App\Services\Ai\SpellingService;
use Symfony\Component\HttpFoundation\Request;

/**
 * [465] « Popraw pisownię » (assets/js/spell-panel.js) : POST /ajax/spelling, session bureau connectée (App refuse
 * toute route /ajax/ sans session : 401). Tout utilisateur connecté : rien n'est écrit, la page applique elle-même
 * les corrections cochées et les enregistre avec ses propres droits.
 *
 * Réponses : 200 {ok: true, corrections, skipped} ; 200 {ok: false, code: 'no_key', message} sans clé Anthropic ;
 * 4xx/5xx {ok: false, message} pour une entrée refusée ou une erreur de l'API. Jamais le texte dans le journal.
 */
final class SpellingController extends BaseController
{
    public function __construct(private SpellingService $spelling)
    {
    }

    /** POST {fields: [{key, text}]} */
    public function check()
    {
        $input = json_decode((string) Request::createFromGlobals()->getContent(), true);
        // L'appel à l'API peut durer : la session (seulement lue) est libérée pour ne pas bloquer les autres onglets.
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        try {
            return $this->json($this->spelling->check($input));
        } catch (CustomException $e) {
            $code = (int) $e->getCode();
            return $this->json(['ok' => false, 'message' => $e->getMessage()], $code >= 400 && $code < 600 ? $code : 422);
        } catch (\Throwable $e) {
            // Classe seulement : le message d'une bibliothèque pourrait reprendre le texte envoyé.
            error_log('[spelling] ' . (new \ReflectionClass($e))->getShortName());
            return $this->json(['ok' => false, 'message' => 'Sprawdzanie pisowni chwilowo nie działa — spróbuj ponownie.'], 500);
        }
    }
}

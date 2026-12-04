<?php

namespace App\Controllers\Web\Alias;

use App\Core\Route;
use App\Core\Web\AbstractAliasController;
use App\Services\Generic\GenericAliasService;
use App\Services\Settings\LanguageService;
use Symfony\Component\HttpFoundation\Request;

class AllergenController extends AbstractAliasController
{
    public function __construct(GenericAliasService $svc, private LanguageService $languageService, private \App\Services\Organization\PageAccessService $access)
    {
        parent::__construct($svc);
    }

    protected function aliasConfig(): array
    {
        return [
            'fields' => [
                'name' => [
                    'alias_table' => 'allergen_alias',
                    'fk_col'      => 'allergen_id',
                    'base_table'  => 'allergen',
                    'base_field'  => 'name',
                    'value_type'  => 'short',
                ],
            ],
        ];
    }

    #[Route('GET', '/allergens/aliases')]
    public function aliases()
    {
        // [454] Audit UX A-17 : page commune des noms d'allergènes et de surowce (?kind=material, ancienne /materials/aliases).
        $kind = ($_GET['kind'] ?? '') === 'material' ? 'material' : 'allergen';
        $data = ['languages' => $this->languageService->getActive(), 'kind' => $kind];

        // La liste se charge après le choix de la langue.
        if (isset($_GET['lang_code'])) {
            $data['langCode'] = $_GET['lang_code'];
            $data['aliasType'] = $_GET['alias_type'] ?? 'default';
            $data['aliases'] = $kind === 'material'
                ? $this->svc->getAllByLangCodeField(MaterialController::NAME_FIELD, strtolower((string) $_GET['lang_code']), (string) $data['aliasType'])
                : $this->listInternal('name');
        }

        $this->view('alias/aliases', $data);
    }

    #[Route('PATCH', '/ajax/allergens/{id:\d+}/aliases')]
    public function updateAliasByElementId($id)
    {
        // [450] App ne contrôle que les pages : l'écriture vérifie le droit de la page (« materials »).
        $userId = user('id') ? (int) user('id') : null;
        if (!$this->access->canSee($userId, '/allergens/aliases')) return $this->json(['message' => 'Brak dostępu do aliasów alergenów.'], 403);
        $request = Request::createFromGlobals();
        $data = $this->getJson($request);
        $resp = $this->upsertInternal((int)$id, $data, 'name');

        return $this->json($resp);
    }
}
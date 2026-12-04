<?php

namespace App\Controllers\Web\Alias;

use App\Core\Route;
use App\Core\Web\AbstractAliasController;
use App\Core\Web\BaseController;
use App\Services\Generic\GenericAliasService;
use Symfony\Component\HttpFoundation\Request;

class MaterialController extends AbstractAliasController
{
    public function __construct(GenericAliasService $svc)
    {
        parent::__construct($svc);
    }

    /** Nom des surowce et ses alias (aussi lu par la page commune /allergens/aliases?kind=material). */
    public const NAME_FIELD = [
        'alias_table' => 'raw_material_alias',
        'fk_col'      => 'material_id',
        'base_table'  => 'raw_material',
        'base_field'  => 'name',
        'value_type'  => 'short',
    ];

    protected function aliasConfig(): array
    {
        return ['fields' => ['name' => self::NAME_FIELD]];
    }


    #[Route('PATCH', '/ajax/materials/{id:\d+}/aliases')]
    public function updateAliasByElementId($id)
    {
        $request = Request::createFromGlobals();
        $data = $this->getJson($request);
        $resp = $this->upsertInternal($id, $data, 'name');

        return $this->json($resp);
    }
}
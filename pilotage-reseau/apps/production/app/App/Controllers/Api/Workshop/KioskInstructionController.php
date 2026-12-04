<?php
declare(strict_types=1);

namespace App\Controllers\Api\Workshop;

use App\Core\Api\Workshop\ApiRequest;
use App\Core\Api\Workshop\ApiResult;
use App\Services\Workshop\Execution\KioskInstructionService;

/**
 * [465] Instrukcje receptur sur la tablette du groupe : lecture de la version approuvée, enregistrement d'étapes et de
 * photos de référence (droit « recipe_instructions » du poste de la personne badgée), photos.
 */
final class KioskInstructionController
{
    public function __construct(private KioskInstructionService $instructions)
    {
    }

    public function show(ApiRequest $request): ApiResult { return new ApiResult($this->instructions->show($request->id(), $request->context)); }
    public function step(ApiRequest $request): ApiResult { return new ApiResult($this->instructions->recordStep($request->id(), $request->body(), $request->context), 201); }
    public function quality(ApiRequest $request): ApiResult { return new ApiResult($this->instructions->addQualityRef($request->id(), $request->body(), $request->context), 201); }
    public function photo(ApiRequest $request): ApiResult { return new ApiResult($this->instructions->photo($request->id())); }
}

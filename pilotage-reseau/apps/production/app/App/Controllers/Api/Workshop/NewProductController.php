<?php
declare(strict_types=1);

namespace App\Controllers\Api\Workshop;

use App\Core\Api\Workshop\ApiRequest;
use App\Core\Api\Workshop\ApiResult;
use App\Services\Workshop\Execution\NewProductService;

/**
 * [465] B2 « Nowy produkt » sur la tablette (onglet « Nowe produkty ») : liste à reprendre, création, fil en 4 écrans
 * (Receptura, Produkt, Kontrola jakości, Pakowanie), étapes et références qualité avec photo, photo principale,
 * « Wyślij do biura ». Chaque appel vérifie le droit « recipe_instructions » du poste (403 NEW_PRODUCT_RIGHT).
 */
final class NewProductController
{
    public function __construct(private NewProductService $products)
    {
    }

    public function home(ApiRequest $request): ApiResult { return new ApiResult($this->products->home($request->context)); }
    public function items(ApiRequest $request): ApiResult { return ApiResult::list($this->products->search((string) ($request->query('q') ?? ''), $request->context)); }
    public function create(ApiRequest $request): ApiResult { return new ApiResult($this->products->create($request->body(), $request->context), 201); }
    public function show(ApiRequest $request): ApiResult { return new ApiResult($this->products->show($request->id(), $request->context)); }
    public function save(ApiRequest $request): ApiResult { return new ApiResult($this->products->save($request->id(), $request->body(), $request->context)); }
    public function addStep(ApiRequest $request): ApiResult { return new ApiResult($this->products->addStep($request->id(), $request->body(), $request->context), 201); }
    public function removeStep(ApiRequest $request): ApiResult { return new ApiResult($this->products->removeItem($request->id(), 'step', $request->id('step'), $request->context)); }
    public function addQuality(ApiRequest $request): ApiResult { return new ApiResult($this->products->addQuality($request->id(), $request->body(), $request->context), 201); }
    public function removeQuality(ApiRequest $request): ApiResult { return new ApiResult($this->products->removeItem($request->id(), 'quality', $request->id('ref'), $request->context)); }
    public function photo(ApiRequest $request): ApiResult { return new ApiResult($this->products->setPhoto($request->id(), $request->body(), $request->context)); }
    public function showPhoto(ApiRequest $request): ApiResult { return new ApiResult($this->products->photo($request->id(), $request->id('photo'), $request->context)); }
    public function send(ApiRequest $request): ApiResult { return new ApiResult($this->products->send($request->id(), $request->context)); }
}

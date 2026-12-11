<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Services\ESiteFolderRegisterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderRegisterStoreController extends AbstractApiController
{
    public function __invoke(Request $request, ESiteFolderRegisterService $register): JsonResponse
    {
        abort_unless($request->user()?->can('esitefolder:sites:manage'), 403);

        $validated = $request->validate(ESiteFolderRegisterService::writeRules(true));
        $item = $register->store($validated, $request->user());

        return $this->created($register->present($item));
    }
}

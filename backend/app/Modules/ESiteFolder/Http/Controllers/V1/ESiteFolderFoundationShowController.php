<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Services\ESiteFolderRegisterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderFoundationShowController extends AbstractApiController
{
    public function __invoke(Request $request, ESiteFolderRegisterService $register): JsonResponse
    {
        abort_unless($request->user()?->can('esitefolder:register:view'), 403);

        $register->ensureSeeded($request->user());

        return $this->ok($register->foundation());
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Models\ESiteFolderRegisterItem;
use App\Modules\ESiteFolder\Services\ESiteFolderRegisterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderRegisterShowController extends AbstractApiController
{
    public function __invoke(Request $request, string $registerItem, ESiteFolderRegisterService $register): JsonResponse
    {
        abort_unless($request->user()?->can('esitefolder:register:view'), 403);

        $item = ESiteFolderRegisterItem::query()->whereKey($registerItem)->first();
        if (! $item instanceof ESiteFolderRegisterItem) {
            abort(404);
        }

        return $this->ok($register->present($item));
    }
}

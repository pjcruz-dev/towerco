<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Services\ESiteFolderRegisterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ESiteFolderRegisterIndexController extends AbstractApiController
{
    public function __invoke(Request $request, ESiteFolderRegisterService $register): JsonResponse
    {
        abort_unless($request->user()?->can('esitefolder:register:view'), 403);

        $validated = $request->validate([
            'library' => ['sometimes', 'string', Rule::in(['general', 'restricted', 'restricted_recommended'])],
            'scope' => ['sometimes', 'string', Rule::in(['batch', 'site', 'event'])],
        ]);

        $register->ensureSeeded($request->user());

        return $this->ok($register->filtered($validated));
    }
}

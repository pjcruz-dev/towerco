<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Models\ESiteFolderRecurringProposal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderRecurringIndexController extends AbstractApiController
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('esitefolder:sites:view'), 403);

        $rows = ESiteFolderRecurringProposal::query()->orderBy('sort_order')->get()->map(static fn (ESiteFolderRecurringProposal $item): array => [
            'id' => (string) $item->id,
            'code' => (string) $item->code,
            'name' => (string) $item->name,
            'library' => (string) $item->library,
            'frequency' => (string) $item->frequency,
            'approval' => (string) $item->approval,
        ])->all();

        return $this->ok($rows);
    }
}

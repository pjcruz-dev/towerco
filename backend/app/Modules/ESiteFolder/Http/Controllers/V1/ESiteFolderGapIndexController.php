<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Models\ESiteFolderGapItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderGapIndexController extends AbstractApiController
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('esitefolder:sites:view'), 403);

        $rows = ESiteFolderGapItem::query()->orderBy('sort_order')->get()->map(static fn (ESiteFolderGapItem $item): array => [
            'id' => (string) $item->id,
            'item' => (string) $item->item,
            'proposed_handling' => (string) $item->proposed_handling,
            'folder' => (string) $item->folder,
            'state' => (string) $item->state,
        ])->all();

        return $this->ok($rows);
    }
}

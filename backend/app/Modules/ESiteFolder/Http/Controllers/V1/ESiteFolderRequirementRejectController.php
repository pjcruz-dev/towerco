<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Services\ESiteFolderReviewService;
use App\Modules\ESiteFolder\Services\ESiteFolderSiteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderRequirementRejectController extends AbstractApiController
{
    public function __invoke(
        Request $request,
        ESiteFolderSiteService $sites,
        ESiteFolderReviewService $review,
        string $site,
        string $code,
    ): JsonResponse {
        abort_unless($request->user()?->can('esitefolder:documents:verify'), 403);
        $actor = $request->user();
        abort_if($actor === null, 403);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        return $this->ok($review->reject($sites->find($site), $code, (string) $validated['reason'], $actor));
    }
}

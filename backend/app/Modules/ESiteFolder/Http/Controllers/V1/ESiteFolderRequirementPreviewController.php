<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Modules\ESiteFolder\Services\ESiteFolderLibraryGuard;
use App\Modules\ESiteFolder\Services\ESiteFolderReviewService;
use App\Modules\ESiteFolder\Services\ESiteFolderSiteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ESiteFolderRequirementPreviewController
{
    public function __invoke(
        Request $request,
        ESiteFolderSiteService $sites,
        ESiteFolderReviewService $review,
        ESiteFolderLibraryGuard $libraries,
        string $site,
        string $code,
    ): StreamedResponse {
        abort_unless($request->user()?->can('esitefolder:sites:view'), 403);

        $file = $review->latestFile($sites->find($site), $code);
        $libraries->assertFile($request->user(), $file);
        $disk = Storage::disk((string) $file->disk);
        abort_unless($disk->exists((string) $file->object_key), 404);

        return $disk->response(
            (string) $file->object_key,
            (string) $file->display_name,
            ['Content-Type' => 'application/pdf'],
        );
    }
}

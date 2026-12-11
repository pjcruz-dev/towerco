<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Services\ESiteFolderUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderUploadFileStoreController extends AbstractApiController
{
    public function __invoke(Request $request, string $token, ESiteFolderUploadService $uploads): JsonResponse
    {
        abort_unless($request->user()?->can('esitefolder:sites:manage'), 403);

        $request->validate([
            'file' => ['required', 'file'],
        ]);

        $uploaded = $request->file('file');
        $bytes = $uploaded !== null ? (string) file_get_contents((string) $uploaded->getRealPath()) : '';

        return $this->created($uploads->storeLocal($token, $bytes, $request->user()));
    }
}

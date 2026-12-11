<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Modules\ESiteFolder\Models\ESiteFolderFile;
use App\Modules\ESiteFolder\Services\ESiteFolderLibraryGuard;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ESiteFolderPublicFileController
{
    public function __invoke(ESiteFolderFile $file, ESiteFolderLibraryGuard $libraries): StreamedResponse
    {
        $restricted = (string) $file->disk === (string) config('toweros.esitefolder.restricted_disk');
        abort_if($restricted, 404);

        try {
            $libraries->assertFile(null, $file);
        } catch (ValidationException) {
            abort(404);
        }

        $disk = Storage::disk((string) $file->disk);
        abort_unless($disk->exists((string) $file->object_key), 404);

        return $disk->response(
            (string) $file->object_key,
            (string) $file->display_name,
            [
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }
}

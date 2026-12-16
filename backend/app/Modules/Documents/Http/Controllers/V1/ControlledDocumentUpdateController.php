<?php

declare(strict_types=1);

namespace App\Modules\Documents\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\Documents\Models\ControlledDocument;
use App\Modules\Documents\Services\ControlledDocumentAccessService;
use App\Modules\Documents\Services\ControlledDocumentRegistryService;
use App\Modules\Identity\Models\TenantUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ControlledDocumentUpdateController extends AbstractApiController
{
    public function __invoke(
        Request $request,
        ControlledDocument $controlledDocument,
        ControlledDocumentRegistryService $registry,
        ControlledDocumentAccessService $access,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof TenantUser && $user->can('documents:controlled:import'), 403);
        abort_unless($access->canViewDocument($user, $controlledDocument), 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:500'],
            'department' => ['nullable', 'string', 'max:120'],
            'document_type' => ['nullable', 'string', 'max:120'],
            'effective_date' => ['nullable', 'date'],
            'next_review_date' => ['nullable', 'date'],
            'current_revision' => ['sometimes', 'integer', 'min:0', 'max:999'],
        ]);

        $updated = $registry->updateDetails($controlledDocument, $user, $data);

        return $this->ok($registry->show($updated));
    }
}

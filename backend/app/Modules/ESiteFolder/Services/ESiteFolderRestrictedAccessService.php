<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Services;

use App\Core\Services\AbstractDomainService;
use App\Modules\ESiteFolder\Models\ESiteFolderBatch;
use App\Modules\ESiteFolder\Models\ESiteFolderFile;
use App\Modules\ESiteFolder\Models\ESiteFolderRegisterItem;
use App\Modules\ESiteFolder\Models\ESiteFolderRestrictedAccessRequest;
use App\Modules\ESiteFolder\Models\ESiteFolderSite;
use App\Modules\ESiteFolder\Notifications\ESiteFolderRestrictedAccessMail;
use App\Modules\Identity\Models\TenantUser;
use App\Modules\Workspace\Services\TenantActivityLogger;
use App\Modules\Workspace\Support\WorkspaceAuditTaxonomy;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ESiteFolderRestrictedAccessService extends AbstractDomainService
{
    public const GRANT_DAYS = 3;

    public function __construct(
        Dispatcher $events,
        private readonly TenantActivityLogger $audit,
    ) {
        parent::__construct($events);
    }

    public function canOpen(?Authenticatable $actor, ESiteFolderFile $file): bool
    {
        if ((string) $file->disk !== (string) config('toweros.esitefolder.restricted_disk')) {
            return true;
        }

        if ($actor?->can('esitefolder:restricted:approve') === true) {
            return true;
        }

        $userId = $actor?->getAuthIdentifier();
        if (! is_string($userId) && ! is_int($userId)) {
            return false;
        }

        $code = trim((string) $file->register_code);
        if ($code === '') {
            return false;
        }

        return $this->activeGrant(
            (string) $userId,
            $file->esf_site_id !== null ? (string) $file->esf_site_id : null,
            $file->esf_batch_id !== null ? (string) $file->esf_batch_id : null,
            $code,
        );
    }

    /**
     * @return array{can_open: bool, status: string, expires_at: ?string, request_id: ?string}
     */
    public function stateForSite(ESiteFolderSite $site, ?Authenticatable $actor): array
    {
        return $this->approverState($actor);
    }

    /**
     * @return array{can_open: bool, status: string, expires_at: ?string, request_id: ?string}
     */
    public function stateForBatch(ESiteFolderBatch $batch, ?Authenticatable $actor): array
    {
        return $this->approverState($actor);
    }

    /**
     * @return array{can_open: bool, status: string, expires_at: ?string, request_id: ?string}
     */
    public function stateForCode(
        ?Authenticatable $actor,
        string $library,
        string $code,
        ?string $siteId,
        ?string $batchId,
    ): array {
        if (! str_starts_with($library, 'restricted')) {
            return ['can_open' => true, 'status' => 'open', 'expires_at' => null, 'request_id' => null];
        }

        return $this->state($actor, $siteId, $batchId, $code);
    }

    /**
     * @return array{restricted: bool, can_open: bool, site_id: ?string, batch_id: ?string, register_code: string, status: string, expires_at: ?string, request_id: ?string}
     */
    public function fileAccess(ESiteFolderFile $file, ?Authenticatable $actor): array
    {
        $restricted = (string) $file->disk === (string) config('toweros.esitefolder.restricted_disk');
        $siteId = $file->esf_site_id !== null ? (string) $file->esf_site_id : null;
        $batchId = $file->esf_batch_id !== null ? (string) $file->esf_batch_id : null;
        $code = (string) $file->register_code;
        $state = $restricted
            ? $this->state($actor, $siteId, $batchId, $code)
            : ['can_open' => true, 'status' => 'open', 'expires_at' => null, 'request_id' => null];

        return [
            'restricted' => $restricted,
            'can_open' => $state['can_open'],
            'site_id' => $siteId,
            'batch_id' => $batchId,
            'register_code' => $code,
            'status' => $state['status'],
            'expires_at' => $state['expires_at'],
            'request_id' => $state['request_id'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function requestForSite(ESiteFolderSite $site, Authenticatable $actor, string $code, ?string $reason): array
    {
        $item = $this->restrictedItem($code, 'site');

        return $this->request($actor, (string) $site->id, null, (string) $item->code, (string) $site->anchor_site_id, $reason);
    }

    /**
     * @return array<string, mixed>
     */
    public function requestForBatch(ESiteFolderBatch $batch, Authenticatable $actor, string $code, ?string $reason): array
    {
        $item = $this->restrictedItem($code, 'batch');
        $label = trim((string) $batch->mno.' '.(string) ($batch->reference ?? ''));

        return $this->request($actor, null, (string) $batch->id, (string) $item->code, $label !== '' ? $label : 'batch', $reason);
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, per_page: int, current_page: int, last_page: int}}
     */
    public function queue(int $page, int $perPage): array
    {
        $paginator = ESiteFolderRestrictedAccessRequest::query()
            ->where('status', ESiteFolderRestrictedAccessRequest::STATUS_PENDING)
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'page', $page);

        $rows = $paginator->getCollection();
        $sites = ESiteFolderSite::query()
            ->whereIn('id', $rows->pluck('esf_site_id')->filter()->unique()->values()->all())
            ->get()
            ->keyBy('id');
        $batches = ESiteFolderBatch::query()
            ->whereIn('id', $rows->pluck('esf_batch_id')->filter()->unique()->values()->all())
            ->get()
            ->keyBy('id');
        $users = TenantUser::query()
            ->whereIn('id', $rows->pluck('requester_id')->unique()->values()->all())
            ->get(['id', 'name', 'email'])
            ->keyBy('id');
        $items = ESiteFolderRegisterItem::query()
            ->whereIn('code', $rows->pluck('register_code')->filter()->unique()->values()->all())
            ->get(['code', 'name'])
            ->keyBy('code');

        $data = $rows->map(function (ESiteFolderRestrictedAccessRequest $row) use ($sites, $batches, $users, $items): array {
            $site = $row->esf_site_id !== null ? $sites->get($row->esf_site_id) : null;
            $batch = $row->esf_batch_id !== null ? $batches->get($row->esf_batch_id) : null;
            $user = $users->get($row->requester_id);
            $item = $row->register_code !== null ? $items->get($row->register_code) : null;

            return [
                'id' => (string) $row->id,
                'site_id' => $row->esf_site_id !== null ? (string) $row->esf_site_id : null,
                'batch_id' => $row->esf_batch_id !== null ? (string) $row->esf_batch_id : null,
                'register_code' => $row->register_code !== null ? (string) $row->register_code : null,
                'document_name' => $item === null ? null : (string) $item->name,
                'anchor_site_id' => $site === null ? null : (string) $site->anchor_site_id,
                'batch_label' => $batch === null ? null : trim((string) $batch->mno.' '.(string) ($batch->reference ?? '')),
                'requester_name' => $user === null ? '' : (string) $user->name,
                'requester_email' => $user === null ? '' : (string) $user->email,
                'reason' => $row->reason,
                'created_at' => $row->created_at?->toIso8601String(),
            ];
        })->values()->all();

        return [
            'data' => $data,
            'meta' => [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function approve(ESiteFolderRestrictedAccessRequest $request, Authenticatable $actor): array
    {
        return $this->decide($request, $actor, ESiteFolderRestrictedAccessRequest::STATUS_APPROVED);
    }

    /**
     * @return array<string, mixed>
     */
    public function deny(ESiteFolderRestrictedAccessRequest $request, Authenticatable $actor): array
    {
        return $this->decide($request, $actor, ESiteFolderRestrictedAccessRequest::STATUS_DENIED);
    }

    public function find(string $id): ESiteFolderRestrictedAccessRequest
    {
        $request = ESiteFolderRestrictedAccessRequest::query()->find($id);
        abort_if($request === null, 404);

        return $request;
    }

    /**
     * @return array{can_open: bool, status: string, expires_at: ?string, request_id: ?string}
     */
    private function approverState(?Authenticatable $actor): array
    {
        if ($actor?->can('esitefolder:restricted:approve') === true) {
            return ['can_open' => true, 'status' => 'approver', 'expires_at' => null, 'request_id' => null];
        }

        return ['can_open' => false, 'status' => 'none', 'expires_at' => null, 'request_id' => null];
    }

    /**
     * @return array{can_open: bool, status: string, expires_at: ?string, request_id: ?string}
     */
    private function state(?Authenticatable $actor, ?string $siteId, ?string $batchId, string $code): array
    {
        if ($actor?->can('esitefolder:restricted:approve') === true) {
            return ['can_open' => true, 'status' => 'approver', 'expires_at' => null, 'request_id' => null];
        }

        $userId = $actor?->getAuthIdentifier();
        if ((! is_string($userId) && ! is_int($userId)) || trim($code) === '') {
            return ['can_open' => false, 'status' => 'none', 'expires_at' => null, 'request_id' => null];
        }

        $grant = $this->grantQuery((string) $userId, $siteId, $batchId, $code)
            ->where('status', ESiteFolderRestrictedAccessRequest::STATUS_APPROVED)
            ->where('expires_at', '>', now())
            ->orderByDesc('expires_at')
            ->first();
        if ($grant !== null) {
            return [
                'can_open' => true,
                'status' => 'granted',
                'expires_at' => $grant->expires_at?->toIso8601String(),
                'request_id' => (string) $grant->id,
            ];
        }

        $pending = $this->grantQuery((string) $userId, $siteId, $batchId, $code)
            ->where('status', ESiteFolderRestrictedAccessRequest::STATUS_PENDING)
            ->orderByDesc('created_at')
            ->first();
        if ($pending !== null) {
            return ['can_open' => false, 'status' => 'pending', 'expires_at' => null, 'request_id' => (string) $pending->id];
        }

        $denied = $this->grantQuery((string) $userId, $siteId, $batchId, $code)
            ->where('status', ESiteFolderRestrictedAccessRequest::STATUS_DENIED)
            ->orderByDesc('decided_at')
            ->first();

        return [
            'can_open' => false,
            'status' => $denied === null ? 'none' : 'denied',
            'expires_at' => null,
            'request_id' => $denied === null ? null : (string) $denied->id,
        ];
    }

    private function activeGrant(string $userId, ?string $siteId, ?string $batchId, string $code): bool
    {
        return $this->grantQuery($userId, $siteId, $batchId, $code)
            ->where('status', ESiteFolderRestrictedAccessRequest::STATUS_APPROVED)
            ->where('expires_at', '>', now())
            ->exists();
    }

    /**
     * @return Builder<ESiteFolderRestrictedAccessRequest>
     */
    private function grantQuery(string $userId, ?string $siteId, ?string $batchId, string $code)
    {
        $query = ESiteFolderRestrictedAccessRequest::query()
            ->where('requester_id', $userId)
            ->where('register_code', $code);
        if ($siteId !== null) {
            return $query->where('esf_site_id', $siteId);
        }
        if ($batchId !== null) {
            return $query->where('esf_batch_id', $batchId);
        }

        return $query->whereRaw('1 = 0');
    }

    private function restrictedItem(string $code, string $scope): ESiteFolderRegisterItem
    {
        $item = ESiteFolderRegisterItem::query()->where('code', $code)->first();
        if ($item === null) {
            throw ValidationException::withMessages([
                'code' => 'That register code is not on this folder.',
            ]);
        }
        if (! str_starts_with((string) $item->library, 'restricted')) {
            throw ValidationException::withMessages([
                'code' => 'That code is not Restricted.',
            ]);
        }
        if ((string) $item->scope !== $scope) {
            throw ValidationException::withMessages([
                'code' => $scope === 'site'
                    ? 'Request that Restricted code on the site.'
                    : 'Request that Restricted code on the batch.',
            ]);
        }

        return $item;
    }

    /**
     * @return array<string, mixed>
     */
    private function request(
        Authenticatable $actor,
        ?string $siteId,
        ?string $batchId,
        string $code,
        string $place,
        ?string $reason,
    ): array {
        $userId = (string) $actor->getAuthIdentifier();
        if ($actor->can('esitefolder:restricted:approve') === true) {
            throw ValidationException::withMessages([
                'access' => 'A Restricted Approver can already open these files.',
            ]);
        }

        $state = $this->state($actor, $siteId, $batchId, $code);
        if ($state['can_open']) {
            throw ValidationException::withMessages([
                'access' => 'Restricted access is already open for '.$code.'.',
            ]);
        }
        if ($state['status'] === 'pending') {
            throw ValidationException::withMessages([
                'access' => 'A Restricted access request for '.$code.' is already waiting.',
            ]);
        }

        $label = $code.' on '.$place;
        $created = $this->transaction(function () use ($userId, $siteId, $batchId, $code, $reason, $actor, $label, $place): ESiteFolderRestrictedAccessRequest {
            $row = ESiteFolderRestrictedAccessRequest::query()->create([
                'esf_site_id' => $siteId,
                'esf_batch_id' => $batchId,
                'register_code' => $code,
                'requester_id' => $userId,
                'status' => ESiteFolderRestrictedAccessRequest::STATUS_PENDING,
                'reason' => $reason,
            ]);

            $this->audit->record(
                module: 'esitefolder',
                action: 'restricted_access.requested',
                summary: 'Requested Restricted access for '.$label.'.',
                entityType: $siteId !== null ? 'esf_site' : 'esf_batch',
                entityId: $siteId ?? $batchId,
                entityLabel: $place,
                actor: $actor,
                metadata: ['request_id' => (string) $row->id, 'register_code' => $code],
                category: WorkspaceAuditTaxonomy::CATEGORY_ACCESS,
                severity: WorkspaceAuditTaxonomy::SEVERITY_MEDIUM,
            );

            return $row;
        });

        $this->mailApprovers($label, $actor);

        return $this->present($created);
    }

    /**
     * @return array<string, mixed>
     */
    private function decide(ESiteFolderRestrictedAccessRequest $request, Authenticatable $actor, string $status): array
    {
        $updated = $this->transaction(function () use ($request, $actor, $status): ESiteFolderRestrictedAccessRequest {
            $locked = ESiteFolderRestrictedAccessRequest::query()->whereKey($request->id)->lockForUpdate()->first();
            abort_if($locked === null, 404);
            if ($locked->status !== ESiteFolderRestrictedAccessRequest::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'status' => 'Only a waiting request can be decided.',
                ]);
            }

            $expires = $status === ESiteFolderRestrictedAccessRequest::STATUS_APPROVED
                ? now()->addDays(self::GRANT_DAYS)
                : null;
            $locked->update([
                'status' => $status,
                'decided_by' => (string) $actor->getAuthIdentifier(),
                'decided_at' => now(),
                'expires_at' => $expires,
            ]);

            $label = $this->label($locked);
            $this->audit->record(
                module: 'esitefolder',
                action: $status === ESiteFolderRestrictedAccessRequest::STATUS_APPROVED
                    ? 'restricted_access.approved'
                    : 'restricted_access.denied',
                summary: ($status === ESiteFolderRestrictedAccessRequest::STATUS_APPROVED ? 'Approved' : 'Denied').' Restricted access for '.$label.'.',
                entityType: $locked->esf_site_id !== null ? 'esf_site' : 'esf_batch',
                entityId: $locked->esf_site_id ?? $locked->esf_batch_id,
                entityLabel: $label,
                actor: $actor,
                metadata: [
                    'request_id' => (string) $locked->id,
                    'requester_id' => (string) $locked->requester_id,
                    'register_code' => $locked->register_code,
                    'expires_at' => $expires?->toIso8601String(),
                ],
                category: WorkspaceAuditTaxonomy::CATEGORY_ACCESS,
                severity: WorkspaceAuditTaxonomy::SEVERITY_MEDIUM,
            );

            return $locked->fresh() ?? $locked;
        });

        $this->mailRequester($updated);

        return $this->present($updated);
    }

    private function mailApprovers(string $label, Authenticatable $actor): void
    {
        $requester = $actor instanceof TenantUser ? $actor : TenantUser::query()->find($actor->getAuthIdentifier());
        $name = $requester === null ? 'A user' : (string) $requester->name;
        $approvers = TenantUser::query()
            ->permission('esitefolder:restricted:approve')
            ->where('is_active', true)
            ->get();

        foreach ($approvers as $approver) {
            if ($requester !== null && (string) $approver->id === (string) $requester->id) {
                continue;
            }
            $this->sendMail(
                $approver,
                'Restricted access requested',
                $name.' requested Restricted access for '.$label.'. Approval opens that code for 3 days.',
                '/esitefolder/restricted-access',
                'Open the request queue',
            );
        }
    }

    private function mailRequester(ESiteFolderRestrictedAccessRequest $request): void
    {
        $requester = TenantUser::query()->find($request->requester_id);
        if ($requester === null) {
            return;
        }

        $label = $this->label($request);
        $approved = $request->status === ESiteFolderRestrictedAccessRequest::STATUS_APPROVED;
        $path = $request->esf_site_id !== null
            ? '/esitefolder/sites/'.$request->esf_site_id
            : '/esitefolder/batches/'.$request->esf_batch_id;
        $line = $approved
            ? 'Restricted access for '.$label.' is open until '.$request->expires_at?->timezone(config('app.timezone'))->format('j M Y H:i').'.'
            : 'Restricted access for '.$label.' was denied. You can request it again.';

        $this->sendMail(
            $requester,
            $approved ? 'Restricted access approved' : 'Restricted access denied',
            $line,
            $path,
            $approved ? 'Open the site' : 'Open the request',
        );
    }

    private function sendMail(TenantUser $user, string $subject, string $line, string $path, string $action): void
    {
        $email = trim((string) $user->email);
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        try {
            Notification::send($user, new ESiteFolderRestrictedAccessMail($subject, $line, $path, $action));
        } catch (Throwable $e) {
            $this->logError($e, 'esitefolder.restricted_access.mail_failed', [
                'user_id' => (string) $user->id,
            ]);
        }
    }

    private function label(ESiteFolderRestrictedAccessRequest $request): string
    {
        $code = trim((string) $request->register_code);
        $place = 'site';
        if ($request->esf_site_id !== null) {
            $site = ESiteFolderSite::query()->find($request->esf_site_id);
            $place = $site === null ? 'site' : (string) $site->anchor_site_id;
        } else {
            $batch = $request->esf_batch_id !== null ? ESiteFolderBatch::query()->find($request->esf_batch_id) : null;
            $place = $batch === null ? 'batch' : trim((string) $batch->mno.' '.(string) ($batch->reference ?? ''));
        }

        return $code !== '' ? $code.' on '.$place : $place;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(ESiteFolderRestrictedAccessRequest $request): array
    {
        return [
            'id' => (string) $request->id,
            'site_id' => $request->esf_site_id !== null ? (string) $request->esf_site_id : null,
            'batch_id' => $request->esf_batch_id !== null ? (string) $request->esf_batch_id : null,
            'register_code' => $request->register_code !== null ? (string) $request->register_code : null,
            'status' => (string) $request->status,
            'reason' => $request->reason,
            'expires_at' => $request->expires_at?->toIso8601String(),
        ];
    }
}

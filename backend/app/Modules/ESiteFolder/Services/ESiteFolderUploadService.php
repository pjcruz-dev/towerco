<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Services;

use App\Core\Services\AbstractDomainService;
use App\Modules\ESiteFolder\Models\ESiteFolderBatch;
use App\Modules\ESiteFolder\Models\ESiteFolderFile;
use App\Modules\ESiteFolder\Models\ESiteFolderRegisterItem;
use App\Modules\ESiteFolder\Models\ESiteFolderSetting;
use App\Modules\ESiteFolder\Models\ESiteFolderSite;
use App\Modules\ESiteFolder\Models\ESiteFolderSiteRequirement;
use App\Modules\ESiteFolder\Models\ESiteFolderUploadIntent;
use App\Modules\ESiteFolder\Support\ESiteFolderFileRules;
use App\Modules\ESiteFolder\Support\ESiteFolderLatestFile;
use App\Modules\Workspace\Services\TenantActivityLogger;
use App\Modules\Workspace\Support\WorkspaceAuditTaxonomy;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ESiteFolderUploadService extends AbstractDomainService
{
    public function __construct(
        Dispatcher $events,
        private readonly TenantActivityLogger $audit,
        private readonly ESiteFolderLibraryGuard $libraries,
    ) {
        parent::__construct($events);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function open(array $input, ?Authenticatable $actor): array
    {
        $siteId = $this->nullableString($input['site_id'] ?? null);
        $batchId = $this->nullableString($input['batch_id'] ?? null);
        if (($siteId === null) === ($batchId === null)) {
            throw ValidationException::withMessages([
                'site_id' => 'Choose a site or a batch.',
            ]);
        }

        $code = strtoupper(trim((string) ($input['code'] ?? '')));
        $subCode = $this->nullableString($input['sub_code'] ?? null);
        if ($subCode !== null) {
            $subCode = strtoupper($subCode);
        }
        $size = (int) ($input['size_bytes'] ?? 0);
        if ($size < 1) {
            throw ValidationException::withMessages([
                'size_bytes' => 'The PDF is empty.',
            ]);
        }

        $maxKb = ESiteFolderSetting::query()->where('singleton', true)->value('max_size_kb');
        if ($maxKb !== null && $size > ((int) $maxKb) * 1024) {
            throw ValidationException::withMessages([
                'size_bytes' => 'The PDF is larger than the configured limit.',
            ]);
        }

        return $this->transaction(function () use ($siteId, $batchId, $code, $subCode, $size, $actor): array {
            [$site, $batch, $item] = $this->target($siteId, $batchId, $code);
            $this->libraries->assertAllowed($actor, (string) $item->library, $site?->id, $batch?->id, $code);
            $this->assertUploadable($site, $item, $subCode);
            if ($site !== null) {
                ESiteFolderSiteRequirement::query()
                    ->where('esf_site_id', $site->id)
                    ->where('register_code', $code)
                    ->lockForUpdate()
                    ->first();
            } else {
                ESiteFolderBatch::query()->whereKey($batch?->id)->lockForUpdate()->first();
            }

            $version = $this->nextVersion($site, $batch, $code, $subCode);
            $keyName = $site !== null ? (string) $site->anchor_site_id : (string) $batch?->reference;
            $fileId = (string) Str::orderedUuid();
            $disk = $this->diskFor((string) $item->library);
            $objectKey = $this->objectKey($site, $batch, $code, $fileId);
            $display = ESiteFolderFileRules::displayName($keyName, $code, $subCode, $version, now()->format('Ymd'));
            $token = Str::random(48);

            $intent = new ESiteFolderUploadIntent([
                'token' => $token,
                'esf_site_id' => $site?->id,
                'esf_batch_id' => $batch?->id,
                'register_code' => $code,
                'sub_code' => $subCode,
                'version' => $version,
                'display_name' => $display,
                'disk' => $disk,
                'object_key' => $objectKey,
                'size_bytes' => $size,
                'uploaded_by' => $actor?->getAuthIdentifier(),
                'expires_at' => now()->addMinutes($this->ttlMinutes((string) $item->library)),
            ]);
            $intent->id = $fileId;
            $intent->save();

            $mode = $this->driver($disk) === 's3' ? 'presigned' : 'local';

            return [
                'token' => $intent->token,
                'mode' => $mode,
                'version' => $version,
                'display_name' => $display,
                'expires_at' => $intent->expires_at?->toIso8601String(),
                'upload' => $mode === 'presigned' ? $this->presign($disk, $objectKey, $size, $intent->expires_at) : null,
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function storeLocal(string $token, string $bytes, ?Authenticatable $actor): array
    {
        $intent = $this->intent($token, $actor);
        $this->libraries->assertAllowed(
            $actor,
            $this->libraryForDisk((string) $intent->disk),
            $intent->esf_site_id !== null ? (string) $intent->esf_site_id : null,
            $intent->esf_batch_id !== null ? (string) $intent->esf_batch_id : null,
            (string) $intent->register_code,
        );
        if ($this->driver((string) $intent->disk) === 's3') {
            throw ValidationException::withMessages([
                'file' => 'Send this PDF with the presigned URL, then complete the upload.',
            ]);
        }

        $this->assertPdf($bytes, (int) $intent->size_bytes);
        Storage::disk((string) $intent->disk)->put((string) $intent->object_key, $bytes);

        return $this->finish($intent, $bytes, $actor);
    }

    /**
     * @return array<string, mixed>
     */
    public function complete(string $token, ?Authenticatable $actor): array
    {
        $intent = $this->intent($token, $actor);
        $this->libraries->assertAllowed(
            $actor,
            $this->libraryForDisk((string) $intent->disk),
            $intent->esf_site_id !== null ? (string) $intent->esf_site_id : null,
            $intent->esf_batch_id !== null ? (string) $intent->esf_batch_id : null,
            (string) $intent->register_code,
        );
        if ($this->driver((string) $intent->disk) !== 's3') {
            throw ValidationException::withMessages([
                'token' => 'Send the PDF to the upload URL for this session.',
            ]);
        }

        $disk = Storage::disk((string) $intent->disk);
        if (! $disk->exists((string) $intent->object_key)) {
            throw ValidationException::withMessages([
                'token' => 'The PDF was not found in storage.',
            ]);
        }

        $size = $disk->size((string) $intent->object_key);
        $stream = $disk->readStream((string) $intent->object_key);
        $head = is_resource($stream) ? (string) fread($stream, 5) : '';
        if (is_resource($stream)) {
            fclose($stream);
        }
        if ($size !== (int) $intent->size_bytes || ! str_starts_with($head, '%PDF')) {
            throw ValidationException::withMessages([
                'token' => 'Only a PDF of the declared size can be stored.',
            ]);
        }

        $bytes = (string) $disk->get((string) $intent->object_key);

        return $this->finish($intent, $bytes, $actor);
    }

    /**
     * Match dropped file names to sites and register codes. Nothing is stored.
     *
     * @param  list<string>  $names
     * @return list<array<string, mixed>>
     */
    public function plan(array $names, ?int $milestone): array
    {
        $sites = ESiteFolderSite::query()->get(['id', 'anchor_site_id']);
        $exact = [];
        $folded = [];
        foreach ($sites as $site) {
            $anchor = (string) $site->anchor_site_id;
            $exact[$anchor] = $site;
            $folded[strtoupper($anchor)][] = $site;
        }

        $items = ESiteFolderRegisterItem::query()->get()->keyBy(
            static fn (ESiteFolderRegisterItem $item): string => strtoupper((string) $item->code),
        );

        $matchedSiteIds = [];
        $parsed = [];
        foreach ($names as $name) {
            $parts = ESiteFolderFileRules::parseUploadName($name);
            $site = null;
            $siteReason = null;
            if ($parts !== null) {
                $site = $exact[$parts['anchor']] ?? null;
                if ($site === null) {
                    $hits = $folded[strtoupper($parts['anchor'])] ?? [];
                    if (count($hits) === 1) {
                        $site = $hits[0];
                    } elseif (count($hits) > 1) {
                        $siteReason = 'More than one site matches this anchor ID.';
                    }
                }
                if ($site !== null) {
                    $matchedSiteIds[(string) $site->id] = (string) $site->id;
                }
            }
            $parsed[] = ['name' => $name, 'parts' => $parts, 'site' => $site, 'site_reason' => $siteReason];
        }

        $status = [];
        if ($matchedSiteIds !== []) {
            $requirements = ESiteFolderSiteRequirement::query()
                ->whereIn('esf_site_id', array_values($matchedSiteIds))
                ->get(['esf_site_id', 'register_code', 'status']);
            foreach ($requirements as $requirement) {
                $status[(string) $requirement->esf_site_id][strtoupper((string) $requirement->register_code)] = (string) $requirement->status;
            }
        }

        $seen = [];
        $rows = [];
        foreach ($parsed as $row) {
            $rows[] = $this->planRow($row, $milestone, $items, $status, $seen);
        }

        return $rows;
    }

    /**
     * @param  array{name: string, parts: ?array{anchor: string, code: string, sub_code: ?string, date: string, version: int}, site: ?ESiteFolderSite, site_reason: ?string}  $row
     * @param  Collection<string, ESiteFolderRegisterItem>  $items
     * @param  array<string, array<string, string>>  $status
     * @param  array<string, true>  $seen
     * @return array<string, mixed>
     */
    private function planRow(array $row, ?int $milestone, Collection $items, array $status, array &$seen): array
    {
        $blank = [
            'name' => $row['name'],
            'ready' => false,
            'reason' => 'Name the PDF SITEID_D08.pdf or SITEID_D08_X-X-X.pdf. It is stored as SITEID_D08_YYYYMMDD_v01.pdf.',
            'site_id' => null,
            'anchor_site_id' => null,
            'code' => null,
            'sub_code' => null,
            'milestone' => null,
            'document' => null,
        ];
        $parts = $row['parts'];
        if ($parts === null) {
            return $blank;
        }

        $blank['code'] = $parts['code'];
        $blank['sub_code'] = $parts['sub_code'];
        $blank['anchor_site_id'] = $parts['anchor'];

        if ($row['site_reason'] !== null) {
            $blank['reason'] = $row['site_reason'];

            return $blank;
        }

        $site = $row['site'];
        if ($site === null) {
            $blank['reason'] = 'No site uses this anchor ID.';

            return $blank;
        }

        $blank['site_id'] = (string) $site->id;
        $blank['anchor_site_id'] = (string) $site->anchor_site_id;
        $item = $items->get($parts['code']);
        if ($item === null) {
            $blank['reason'] = 'That code is not on the register.';

            return $blank;
        }

        $blank['milestone'] = (int) $item->milestone;
        $blank['document'] = (string) $item->name;
        if ($milestone !== null && (int) $item->milestone !== $milestone) {
            $blank['reason'] = 'That document is in another milestone.';

            return $blank;
        }

        $tags = ESiteFolderFileRules::tags($item->sub_codes);
        if ($tags === [] && $parts['sub_code'] !== null) {
            $blank['reason'] = 'This document has no sub-code.';

            return $blank;
        }
        if ($tags !== [] && ($parts['sub_code'] === null || ! in_array($parts['sub_code'], $tags, true))) {
            $blank['reason'] = $parts['sub_code'] === null
                ? 'This document needs a sub-code in the file name.'
                : 'That sub-code is not on the register.';

            return $blank;
        }

        $current = $status[(string) $site->id][$parts['code']] ?? null;
        if ($current === null && ! in_array($item->scope, ['batch', 'event'], true)) {
            $blank['reason'] = 'This document is not on the site.';

            return $blank;
        }
        if (in_array($current, [
            ESiteFolderSiteRequirement::STATUS_NOT_APPLICABLE,
            ESiteFolderSiteRequirement::STATUS_VERIFIED,
        ], true)) {
            $blank['reason'] = 'This document is not waiting for a file.';

            return $blank;
        }

        $key = (string) $site->id.'|'.$parts['code'].'|'.($parts['sub_code'] ?? '');
        if (isset($seen[$key])) {
            $blank['reason'] = 'Another file in this drop uses the same site and document.';

            return $blank;
        }
        $seen[$key] = true;

        $blank['ready'] = true;
        $blank['reason'] = null;

        return $blank;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function history(?string $siteId, ?string $batchId, string $code): array
    {
        $query = ESiteFolderFile::query()->where('register_code', strtoupper($code))->orderByDesc('version');
        if ($siteId !== null) {
            $query->where('esf_site_id', $siteId);
        }
        if ($batchId !== null) {
            $query->where('esf_batch_id', $batchId);
        }

        return $query->get()->map(fn (ESiteFolderFile $file): array => $this->present($file))->all();
    }

    public function find(string $id): ESiteFolderFile
    {
        $file = ESiteFolderFile::query()->find($id);
        abort_if($file === null, 404);

        return $file;
    }

    /**
     * @return array<string, mixed>
     */
    public function present(ESiteFolderFile $file): array
    {
        return [
            'id' => (string) $file->id,
            'register_code' => (string) $file->register_code,
            'sub_code' => $file->sub_code,
            'version' => (int) $file->version,
            'display_name' => (string) $file->display_name,
            'size_bytes' => (int) $file->size_bytes,
            'scan_state' => (string) $file->scan_state,
            'created_at' => $file->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array{0: ?ESiteFolderSite, 1: ?ESiteFolderBatch, 2: ESiteFolderRegisterItem}
     */
    private function target(?string $siteId, ?string $batchId, string $code): array
    {
        $item = ESiteFolderRegisterItem::query()->where('code', $code)->first();
        abort_if($item === null, 404);

        if ($siteId !== null) {
            $site = ESiteFolderSite::query()->find($siteId);
            abort_if($site === null, 404);

            return [$site, null, $item];
        }

        $batch = ESiteFolderBatch::query()->find($batchId);
        abort_if($batch === null, 404);
        if ($item->scope !== 'batch') {
            throw ValidationException::withMessages([
                'code' => 'Only batch documents are filed on a batch.',
            ]);
        }
        $reference = trim((string) $batch->reference);
        if ($reference === '' || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,64}$/', $reference) !== 1) {
            throw ValidationException::withMessages([
                'reference' => 'Set a batch reference before filing batch documents. The workbook does not name one.',
            ]);
        }

        return [null, $batch, $item];
    }

    private function assertUploadable(?ESiteFolderSite $site, ESiteFolderRegisterItem $item, ?string $subCode): void
    {
        $tags = ESiteFolderFileRules::tags($item->sub_codes);
        if ($tags === [] && $subCode !== null) {
            throw ValidationException::withMessages([
                'sub_code' => 'This document has no sub-code.',
            ]);
        }
        if ($tags !== [] && ($subCode === null || ! in_array($subCode, $tags, true))) {
            throw ValidationException::withMessages([
                'sub_code' => 'Choose a sub-code from the register. Proposed sub-codes stay labeled proposed.',
            ]);
        }

        if ($site === null) {
            return;
        }

        $requirement = ESiteFolderSiteRequirement::query()
            ->where('esf_site_id', $site->id)
            ->where('register_code', $item->code)
            ->first();
        if ($requirement === null) {
            if (in_array($item->scope, ['batch', 'event'], true)) {
                return;
            }
            abort(404);
        }

        if (in_array($requirement->status, [
            ESiteFolderSiteRequirement::STATUS_NOT_APPLICABLE,
            ESiteFolderSiteRequirement::STATUS_VERIFIED,
        ], true)) {
            throw ValidationException::withMessages([
                'code' => 'This document is not waiting for a file.',
            ]);
        }
    }

    private function nextVersion(?ESiteFolderSite $site, ?ESiteFolderBatch $batch, string $code, ?string $subCode): int
    {
        $files = ESiteFolderFile::query()->where('register_code', $code);
        $intents = ESiteFolderUploadIntent::query()
            ->where('register_code', $code)
            ->whereNull('consumed_at')
            ->where(function ($query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });
        foreach ([$files, $intents] as $query) {
            if ($site !== null) {
                $query->where('esf_site_id', $site->id);
            } else {
                $query->where('esf_batch_id', $batch?->id);
            }
            if ($subCode === null) {
                $query->whereNull('sub_code');
            } else {
                $query->where('sub_code', $subCode);
            }
        }

        return max((int) $files->max('version'), (int) $intents->max('version')) + 1;
    }

    private function objectKey(?ESiteFolderSite $site, ?ESiteFolderBatch $batch, string $code, string $fileId): string
    {
        $tenant = tenant();
        $tenantId = $tenant !== null ? (string) $tenant->getTenantKey() : 'unknown';
        if ($site !== null) {
            return $tenantId.'/esitefolder/sites/'.$site->id.'/'.$code.'/'.$fileId.'.pdf';
        }

        return $tenantId.'/esitefolder/batches/'.$batch?->id.'/'.$code.'/'.$fileId.'.pdf';
    }

    private function ttlMinutes(string $library): int
    {
        if ($library === 'general') {
            return (int) config('toweros.esitefolder.upload_ttl_minutes', 15);
        }

        return (int) config('toweros.esitefolder.restricted_upload_ttl_minutes', 5);
    }

    private function libraryForDisk(string $disk): string
    {
        return $disk === (string) config('toweros.esitefolder.restricted_disk') ? 'restricted' : 'general';
    }

    private function diskFor(string $library): string
    {
        $name = $library === 'general' ? 'general_disk' : 'restricted_disk';

        return (string) config('toweros.esitefolder.'.$name);
    }

    private function driver(string $disk): string
    {
        return (string) config('filesystems.disks.'.$disk.'.driver', 'local');
    }

    /**
     * @return array{method: string, url: string, headers: array<string, string>}
     */
    private function presign(string $disk, string $objectKey, int $size, ?\DateTimeInterface $expiresAt): array
    {
        /** @var FilesystemAdapter $adapter */
        $adapter = Storage::disk($disk);
        if (! method_exists($adapter, 'getClient')) {
            throw ValidationException::withMessages([
                'upload' => 'Presigned upload is not available on this disk.',
            ]);
        }

        $client = $adapter->getClient();
        $bucket = config('filesystems.disks.'.$disk.'.bucket');
        $command = $client->getCommand('PutObject', [
            'Bucket' => $bucket,
            'Key' => $objectKey,
            'ContentType' => 'application/pdf',
            'ContentLength' => $size,
        ]);
        $request = $client->createPresignedRequest($command, $expiresAt ?? now()->addMinutes(15));

        return [
            'method' => 'PUT',
            'url' => (string) $request->getUri(),
            'headers' => [
                'Content-Type' => 'application/pdf',
                'Content-Length' => (string) $size,
            ],
        ];
    }

    private function intent(string $token, ?Authenticatable $actor): ESiteFolderUploadIntent
    {
        $intent = ESiteFolderUploadIntent::query()->where('token', $token)->whereNull('consumed_at')->first();
        abort_if($intent === null, 404);
        if ($intent->expires_at !== null && $intent->expires_at->isPast()) {
            throw ValidationException::withMessages([
                'token' => 'This upload session has expired.',
            ]);
        }
        if ((string) $intent->uploaded_by !== (string) $actor?->getAuthIdentifier()) {
            abort(403);
        }

        return $intent;
    }

    private function assertPdf(string $bytes, int $expected): void
    {
        if (strlen($bytes) !== $expected || ! str_starts_with($bytes, '%PDF')) {
            throw ValidationException::withMessages([
                'file' => 'Only a PDF of the declared size can be stored.',
            ]);
        }
    }

    /**
     * @return array{display_name: string, version: int, remaining: int, status: ?string}
     */
    public function removeLatest(
        ESiteFolderSite $site,
        string $code,
        ?Authenticatable $actor,
        bool $scoped = false,
        ?string $subCode = null,
    ): array {
        $item = ESiteFolderRegisterItem::query()->where('code', $code)->first();
        abort_if($item === null, 404);
        $this->assertRemovableSubCode($item, $scoped, $subCode);

        $removed = $this->transaction(function () use ($site, $code, $actor, $scoped, $subCode): array {
            $file = ESiteFolderLatestFile::forRemoval($site, $code, $scoped, $subCode);
            abort_if($file === null, 404);

            $this->libraries->assertStored($actor, $file);

            $disk = (string) $file->disk;
            $objectKey = (string) $file->object_key;
            $display = (string) $file->display_name;
            $version = (int) $file->version;
            $file->delete();

            $remaining = ESiteFolderFile::query()
                ->where('esf_site_id', $site->id)
                ->where('register_code', $code)
                ->count();

            $requirement = ESiteFolderSiteRequirement::query()
                ->where('esf_site_id', $site->id)
                ->where('register_code', $code)
                ->first();
            $status = $requirement === null ? null : (string) $requirement->status;
            if ($remaining === 0 && $requirement !== null) {
                $requirement->update([
                    'status' => ESiteFolderSiteRequirement::STATUS_PENDING_UPLOAD,
                ]);
                $status = ESiteFolderSiteRequirement::STATUS_PENDING_UPLOAD;
            }

            $this->audit->record(
                module: 'esitefolder',
                action: 'file.removed',
                summary: 'Removed '.$display.'.',
                entityType: 'esf_file',
                entityId: (string) $file->id,
                entityLabel: $display,
                actor: $actor,
                metadata: [
                    'register_code' => $code,
                    'sub_code' => $file->sub_code,
                    'version' => $version,
                    'remaining' => $remaining,
                    'disk' => $disk,
                ],
                category: WorkspaceAuditTaxonomy::CATEGORY_DATA_CHANGE,
                severity: WorkspaceAuditTaxonomy::SEVERITY_MEDIUM,
            );

            return [
                'display_name' => $display,
                'version' => $version,
                'remaining' => $remaining,
                'status' => $status,
                'disk' => $disk,
                'object_key' => $objectKey,
            ];
        });

        Storage::disk($removed['disk'])->delete($removed['object_key']);

        return [
            'display_name' => $removed['display_name'],
            'version' => $removed['version'],
            'remaining' => $removed['remaining'],
            'status' => $removed['status'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function finish(ESiteFolderUploadIntent $intent, string $bytes, ?Authenticatable $actor): array
    {
        return $this->transaction(function () use ($intent, $bytes, $actor): array {
            $locked = ESiteFolderUploadIntent::query()->whereKey($intent->id)->lockForUpdate()->first();
            abort_if($locked === null || $locked->consumed_at !== null, 404);

            $file = new ESiteFolderFile([
                'esf_site_id' => $locked->esf_site_id,
                'esf_batch_id' => $locked->esf_batch_id,
                'register_code' => $locked->register_code,
                'sub_code' => $locked->sub_code,
                'version' => $locked->version,
                'display_name' => $locked->display_name,
                'disk' => $locked->disk,
                'object_key' => $locked->object_key,
                'mime' => 'application/pdf',
                'size_bytes' => strlen($bytes),
                'checksum' => hash('sha256', $bytes),
                'scan_state' => ESiteFolderFile::SCAN_NOT_CONFIGURED,
                'uploaded_by' => $locked->uploaded_by,
            ]);
            $file->id = (string) $locked->id;
            $file->save();

            if ($locked->esf_site_id !== null) {
                $requirement = ESiteFolderSiteRequirement::query()
                    ->where('esf_site_id', $locked->esf_site_id)
                    ->where('register_code', $locked->register_code)
                    ->first();
                if ($requirement === null) {
                    $requirement = new ESiteFolderSiteRequirement([
                        'esf_site_id' => $locked->esf_site_id,
                        'register_code' => $locked->register_code,
                        'status' => ESiteFolderSiteRequirement::STATUS_UPLOADED,
                    ]);
                    $requirement->save();
                } else {
                    $requirement->update([
                        'status' => ESiteFolderSiteRequirement::STATUS_UPLOADED,
                    ]);
                }
            }

            $locked->consumed_at = now();
            $locked->save();

            $this->audit->record(
                module: 'esitefolder',
                action: 'file.stored',
                summary: 'Stored '.$locked->display_name.'.',
                entityType: 'esf_file',
                entityId: (string) $file->id,
                entityLabel: (string) $locked->display_name,
                actor: $actor,
                metadata: [
                    'register_code' => $locked->register_code,
                    'version' => (int) $locked->version,
                    'disk' => $locked->disk,
                ],
                category: WorkspaceAuditTaxonomy::CATEGORY_DATA_CHANGE,
                severity: WorkspaceAuditTaxonomy::SEVERITY_LOW,
            );

            return $this->present($file);
        });
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function assertRemovableSubCode(ESiteFolderRegisterItem $item, bool $scoped, ?string $subCode): void
    {
        $tags = ESiteFolderFileRules::tags($item->sub_codes);
        if ($tags !== [] && ! $scoped) {
            throw ValidationException::withMessages(['sub_code' => 'Choose the sub-code to remove.']);
        }
        if ($tags === [] && $scoped && $subCode !== null) {
            throw ValidationException::withMessages(['sub_code' => 'This document has no sub-code.']);
        }
    }
}

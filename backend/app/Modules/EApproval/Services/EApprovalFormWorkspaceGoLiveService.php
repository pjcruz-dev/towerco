<?php

declare(strict_types=1);

namespace App\Modules\EApproval\Services;

use App\Modules\AdminOne\Models\TenantRole;
use App\Modules\AdminOne\Services\RoleCatalogService;
use App\Modules\EApproval\Models\EApprovalForm;
use App\Modules\EApproval\Support\EApprovalFormWorkspaceSupport;
use App\Modules\Identity\Models\TenantUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns a published form into a live app: sidebar pages, app roles, and related forms.
 */
final class EApprovalFormWorkspaceGoLiveService
{
    /** @var list<string> */
    private const CASH_FAMILIES = ['cash_advance', 'liquidation', 'reimbursement'];

    public function __construct(
        private readonly RoleCatalogService $roles,
        private readonly EApprovalFormWorkspaceService $workspaces,
        private readonly EApprovalAuditLogger $audit,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function preview(EApprovalForm $form): array
    {
        $metadata = is_array($form->metadata_json) ? $form->metadata_json : [];
        $family = $this->familyOf($form);
        $config = EApprovalFormWorkspaceSupport::configFromForm($form);
        $slug = is_array($config) ? (string) $config['slug'] : $this->slugFromName((string) $form->name);

        return [
            'published' => $form->status === 'published',
            'live' => $config !== null,
            'form_family' => $family !== '' ? $family : null,
            'preset' => $this->cashPresetAvailable($family) ? 'cash_expenses' : null,
            'suggested' => [
                'title' => is_array($config) && trim((string) ($config['title'] ?? '')) !== ''
                    ? (string) $config['title']
                    : (string) $form->name,
                'slug' => $slug,
                'description' => is_array($config) ? ($config['description'] ?? null) : null,
                'pages' => is_array($config)
                    ? EApprovalFormWorkspaceSupport::normalizePages($config['pages'] ?? null)
                    : EApprovalFormWorkspaceSupport::normalizePages(null),
            ],
            'workspace' => $config,
            'related_forms' => $this->relatedFormRows($form, $config),
            'roles' => $this->roleNamesForSlug($slug),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function goLive(EApprovalForm $form, array $input, TenantUser $actor): array
    {
        if ($form->status !== 'published') {
            throw ValidationException::withMessages([
                'form' => [__('Publish the form before it can go live.')],
            ]);
        }

        $slug = strtolower(trim((string) ($input['slug'] ?? '')));
        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '') {
            $title = (string) $form->name;
        }
        if ($slug === '') {
            $slug = $this->slugFromName($title);
        }

        $preset = isset($input['preset']) ? trim((string) $input['preset']) : '';
        $requestedMembers = is_array($input['member_form_ids'] ?? null) ? $input['member_form_ids'] : [];
        $memberIds = $this->resolveMemberIds($form, $requestedMembers, $preset === 'cash_expenses');
        $pages = EApprovalFormWorkspaceSupport::normalizePages($input['pages'] ?? null);
        $createRoles = ($input['create_roles'] ?? true) !== false;
        $roleNames = $createRoles ? $this->roleNamesForSlug($slug) : [];

        $metadata = is_array($form->metadata_json) ? $form->metadata_json : [];
        $existing = is_array($metadata['workspace'] ?? null) ? $metadata['workspace'] : [];
        $existingActions = is_array($existing['actions'] ?? null) ? $existing['actions'] : [];

        $metadata['workspace'] = array_merge($existing, [
            'enabled' => true,
            'slug' => $slug,
            'title' => $title,
            'description' => trim((string) ($input['description'] ?? ($existing['description'] ?? ''))) ?: null,
            'default_list_scope' => ($existing['default_list_scope'] ?? 'own') === 'approver' ? 'approver' : 'own',
            'visibility' => in_array(($existing['visibility'] ?? 'workspace_all'), ['own', 'approver', 'workspace_all', 'tenant_all'], true)
                ? ($existing['visibility'] ?? 'workspace_all')
                : 'workspace_all',
            'nav' => [
                'show_in_sidebar' => true,
                'section' => 'Operate',
            ],
            'actions' => [
                'new_request_mode' => ($existingActions['new_request_mode'] ?? 'focused') === 'standard' ? 'standard' : 'focused',
                'show_export' => true,
            ],
            'pages' => $pages,
            'member_form_ids' => $memberIds,
            'forms' => [
                'mode' => $memberIds === [] ? 'single' : 'multi',
                'linked_form_ids' => $memberIds,
            ],
            'roles' => $roleNames,
            'acl' => [
                'roles' => array_values($roleNames),
                'enforce_form_restricted_to' => true,
            ],
        ]);

        EApprovalFormWorkspaceSupport::assertUniqueSlug($metadata, (string) $form->id);
        EApprovalFormWorkspaceSupport::assertValidWorkspaceMetadata($metadata, (string) $form->id);

        if ($createRoles) {
            $roleNames = $this->ensureAppRoles($roleNames);
            $metadata['workspace']['roles'] = $roleNames;
            $metadata['workspace']['acl'] = [
                'roles' => array_values($roleNames),
                'enforce_form_restricted_to' => true,
            ];
        }

        DB::transaction(function () use ($form, $metadata): void {
            $form->metadata_json = $metadata;
            $form->save();
        });

        $this->workspaces->forgetPublishedSlugMap();

        $this->audit->log(
            'form_went_live',
            (string) $form->id,
            'Form went live · '.$title,
            $actor,
            [
                'slug' => ['from' => null, 'to' => $slug],
            ],
            [],
            'form',
            (string) $form->name,
        );

        $form->refresh();

        return [
            'workspace' => EApprovalFormWorkspaceSupport::configFromForm($form),
            'roles' => $roleNames,
        ];
    }

    public function stopLive(EApprovalForm $form, TenantUser $actor): array
    {
        $metadata = is_array($form->metadata_json) ? $form->metadata_json : [];
        $workspace = is_array($metadata['workspace'] ?? null) ? $metadata['workspace'] : null;
        if ($workspace === null || ($workspace['enabled'] ?? false) !== true) {
            throw ValidationException::withMessages([
                'form' => [__('This form is not live.')],
            ]);
        }

        $workspace['enabled'] = false;
        $nav = is_array($workspace['nav'] ?? null) ? $workspace['nav'] : [];
        $nav['show_in_sidebar'] = false;
        $workspace['nav'] = $nav;
        $metadata['workspace'] = $workspace;

        DB::transaction(function () use ($form, $metadata): void {
            $form->metadata_json = $metadata;
            $form->save();
        });

        $this->workspaces->forgetPublishedSlugMap();

        $this->audit->log(
            'form_stopped_live',
            (string) $form->id,
            'Live app stopped · '.(string) ($workspace['title'] ?? $form->name),
            $actor,
            [
                'enabled' => ['from' => true, 'to' => false],
            ],
            [],
            'form',
            (string) $form->name,
        );

        return [
            'workspace' => $metadata['workspace'],
        ];
    }

    /**
     * @return array{requestor: string, approver: string, coordinator: string}
     */
    private function roleNamesForSlug(string $slug): array
    {
        $base = substr(str_replace('-', '_', strtolower(trim($slug))), 0, 51);
        $base = trim($base, '_');
        if ($base === '') {
            $base = 'live_app';
        }

        return [
            'requestor' => $base.'_requestor',
            'approver' => $base.'_approver',
            'coordinator' => $base.'_coordinator',
        ];
    }

    /**
     * @param  array{requestor: string, approver: string, coordinator: string}  $names
     * @return array{requestor: string, approver: string, coordinator: string}
     */
    private function ensureAppRoles(array $names): array
    {
        $sets = [
            'requestor' => [
                'dashboard:view',
                'e_approval:view',
                'e_approval:submissions:create',
                'e_approval:submissions:view',
            ],
            'approver' => [
                'dashboard:view',
                'e_approval:view',
                'e_approval:submissions:view',
                'e_approval:approve',
            ],
            'coordinator' => [
                'dashboard:view',
                'e_approval:view',
                'e_approval:submissions:create',
                'e_approval:submissions:view',
                'e_approval:approve',
            ],
        ];

        foreach ($names as $key => $name) {
            $existing = TenantRole::query()->where('name', $name)->where('guard_name', 'sanctum')->first();
            if ($existing !== null) {
                continue;
            }
            $this->roles->createCustomRole($name, $sets[$key]);
        }

        return $names;
    }

    /**
     * @param  list<mixed>  $requested
     * @return list<string>
     */
    private function resolveMemberIds(EApprovalForm $form, array $requested, bool $cashPreset): array
    {
        $ids = [];
        foreach ($requested as $id) {
            $value = trim((string) $id);
            if ($value !== '' && $value !== (string) $form->id) {
                $ids[$value] = $value;
            }
        }

        if ($cashPreset) {
            foreach ($this->cashFamilyCandidates($form) as $candidate) {
                if (EApprovalFormWorkspaceSupport::configFromForm($candidate) !== null) {
                    continue;
                }
                $ids[(string) $candidate->id] = (string) $candidate->id;
            }
        }

        return array_values($ids);
    }

    /**
     * @return list<EApprovalForm>
     */
    private function cashFamilyCandidates(EApprovalForm $form): array
    {
        $rows = [];
        foreach (EApprovalForm::query()->where('status', 'published')->where('id', '!=', $form->id)->orderBy('name')->get() as $candidate) {
            if (in_array($this->familyOf($candidate), self::CASH_FAMILIES, true)) {
                $rows[] = $candidate;
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>|null  $config
     * @return list<array<string, mixed>>
     */
    private function relatedFormRows(EApprovalForm $form, ?array $config): array
    {
        if (! $this->cashPresetAvailable($this->familyOf($form))) {
            return [];
        }

        $selected = [];
        foreach ($config['member_form_ids'] ?? [] as $id) {
            $selected[(string) $id] = true;
        }

        $rows = [];
        foreach ($this->cashFamilyCandidates($form) as $candidate) {
            $ownsWorkspace = EApprovalFormWorkspaceSupport::configFromForm($candidate) !== null;
            $rows[] = [
                'id' => (string) $candidate->id,
                'name' => (string) $candidate->name,
                'form_family' => $this->familyOf($candidate),
                'selected' => isset($selected[(string) $candidate->id]),
                'owns_workspace' => $ownsWorkspace,
            ];
        }

        return $rows;
    }

    private function cashPresetAvailable(string $family): bool
    {
        return in_array($family, self::CASH_FAMILIES, true);
    }

    private function familyOf(EApprovalForm $form): string
    {
        $metadata = is_array($form->metadata_json) ? $form->metadata_json : [];

        return strtolower(trim((string) ($metadata['form_family'] ?? '')));
    }

    private function slugFromName(string $name): string
    {
        $slug = strtolower(trim($name));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
        $slug = trim($slug, '-');

        return $slug !== '' ? substr($slug, 0, 64) : 'live-app';
    }
}

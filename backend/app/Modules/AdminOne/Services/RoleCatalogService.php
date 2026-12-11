<?php

declare(strict_types=1);

namespace App\Modules\AdminOne\Services;

use App\Modules\AdminOne\Models\TenantPermission;
use App\Modules\AdminOne\Models\TenantRole;
use App\Modules\AdminOne\Support\RoleAccessMatrix;
use App\Modules\Identity\Models\TenantUser;
use App\Modules\Tenancy\Services\TenantRbacBaselineService;
use App\Modules\Tenancy\Support\TenantRbacPermissionCatalog;
use App\Modules\Tenancy\Support\TenantRbacSystemRoles;
use App\Modules\Workspace\Services\TenantActivityLogger;
use App\Modules\Workspace\Support\WorkspaceAuditChanges;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

class RoleCatalogService
{
    /** @var list<string> */
    public const BASELINE_ROLES = TenantRbacSystemRoles::CORE_BASELINE;

    /** @var list<string> */
    public const SYSTEM_ROLES = TenantRbacSystemRoles::ALL;

    /** @var array<string, string> role name prefix → enabled_modules key */
    private const MODULE_ROLE_PREFIXES = [
        'ticketing_' => 'ticketing',
        'documents_' => 'documents',
        'dcf_' => 'document_register',
        'e_approval_' => 'e_approval',
        'ai_assistant_' => 'ai_assistant',
        'doc_extract_' => 'doc_extract',
        'dynamic_entities_' => 'dynamic_entities',
        'assets_' => 'asset_management',
        'esitefolder_' => 'esitefolder',
    ];

    public function __construct(
        private readonly TenantRbacBaselineService $rbacBaseline,
        private readonly TenantRbacPermissionCatalog $permissionCatalog,
        private readonly TenantActivityLogger $activity,
    ) {}

    public function ensureBaseline(): void
    {
        $this->rbacBaseline->ensure();
    }

    /**
     * GET catalog is read-only. Permission/role sync belongs on ensure() (writes / provision).
     */
    private function ensureCatalogReady(): void {}

    /**
     * @return array{
     *     roles: list<array<string, mixed>>,
     *     permissions: list<string>,
     *     permission_groups: array<string, array{label: string, permissions: list<string>}>,
     *     enabled_modules: list<string>
     * }
     */
    public function catalog(): array
    {
        $this->ensureCatalogReady();

        $enabled = $this->permissionCatalog->enabledPermissions();
        $userCounts = $this->userCountsByRoleId();

        $roles = TenantRole::query()
            ->where('guard_name', 'sanctum')
            ->with('permissions:id,name')
            ->orderBy('name')
            ->get()
            ->filter(fn (TenantRole $role): bool => $this->isRoleAssignableForEnabledModules(
                (string) $role->name,
                $this->permissionCatalog->enabledModules(),
            ))
            ->map(fn (TenantRole $role): array => $this->roleSummary($role, $enabled, $userCounts))
            ->values()
            ->all();

        return [
            'roles' => $roles,
            'permissions' => $enabled,
            'permission_groups' => $this->permissionCatalog->permissionGroupsForApi(),
            'enabled_modules' => $this->permissionCatalog->enabledModules(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function show(TenantRole $role): array
    {
        $this->ensureCatalogReady();

        if ($role->guard_name !== 'sanctum' || TenantRbacSystemRoles::isHiddenFromCatalog((string) $role->name)) {
            throw ValidationException::withMessages([
                'role' => [__('Role not found.')],
            ]);
        }

        $role->loadMissing('permissions:id,name');
        $enabled = $this->permissionCatalog->enabledPermissions();
        $userCounts = $this->userCountsByRoleId();

        return [
            ...$this->roleSummary($role, $enabled, $userCounts),
            'users' => $this->assignedUsers($role),
        ];
    }

    /**
     * @param  list<string>  $permissions
     */
    public function createCustomRole(string $name, array $permissions): TenantRole
    {
        $this->ensureBaseline();
        $normalized = $this->normalizeRoleName($name);

        if (
            in_array($normalized, self::SYSTEM_ROLES, true)
            || TenantRbacSystemRoles::isOwnerAlias($normalized)
        ) {
            throw ValidationException::withMessages([
                'name' => [__('This role name is reserved.')],
            ]);
        }

        if (TenantRole::query()->where('name', $normalized)->where('guard_name', 'sanctum')->exists()) {
            throw ValidationException::withMessages([
                'name' => [__('A role with this name already exists.')],
            ]);
        }

        $this->assertPermissionsExist($permissions);

        $role = TenantRole::query()->create([
            'name' => $normalized,
            'guard_name' => 'sanctum',
        ]);
        $role->syncPermissions($permissions);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $fresh = $role->fresh(['permissions']);
        $actor = Auth::user();
        $this->activity->record(
            module: 'team_access',
            action: 'rbac.role_created',
            summary: 'Role created · '.$normalized,
            entityType: 'role',
            entityId: (string) $fresh->id,
            entityLabel: $normalized,
            actor: $actor instanceof TenantUser ? $actor : null,
            changes: WorkspaceAuditChanges::of([
                'permissions_count' => [
                    'from' => null,
                    'to' => count($permissions),
                ],
            ]),
        );

        return $fresh;
    }

    public function cloneRole(TenantRole $source, string $name): TenantRole
    {
        if ($source->guard_name !== 'sanctum') {
            throw ValidationException::withMessages([
                'role' => [__('Role not found.')],
            ]);
        }

        $source->loadMissing('permissions:id,name');
        $permissions = $source->permissions->pluck('name')->values()->all();

        if ($permissions === []) {
            throw ValidationException::withMessages([
                'role' => [__('Cannot clone a role without permissions.')],
            ]);
        }

        return $this->createCustomRole($name, $permissions);
    }

    /**
     * @param  list<string>  $permissions
     * @param  array<string, mixed>|null  $accessMatrix
     */
    public function updateCustomRolePermissions(
        TenantRole $role,
        array $permissions,
        ?array $accessMatrix = null,
    ): TenantRole {
        $systemRole = TenantRbacSystemRoles::isSystem($role->name);
        if (
            $systemRole
            && (
                $role->name === TenantRbacSystemRoles::FULL_ADMIN
                || TenantRbacSystemRoles::isOwnerAlias((string) $role->name)
            )
        ) {
            throw ValidationException::withMessages([
                'role' => [__('The workspace owner role stays unrestricted.')],
            ]);
        }

        $beforeCount = $role->permissions()->count();
        $permissions = $this->alignAiAssistantPermissions($permissions, $accessMatrix);
        $this->assertPermissionsExist($permissions);
        $role->syncPermissions($permissions);

        if ($accessMatrix !== null && Schema::connection('tenant')->hasColumn('roles', 'access_matrix_json')) {
            $role->access_matrix_json = RoleAccessMatrix::normalize($accessMatrix);
            $role->save();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $fresh = $role->fresh(['permissions']);
        $actor = Auth::user();
        $this->activity->record(
            module: 'team_access',
            action: 'rbac.role_permissions_updated',
            summary: 'Role permissions updated · '.$role->name,
            entityType: 'role',
            entityId: (string) $role->id,
            entityLabel: (string) $role->name,
            actor: $actor instanceof TenantUser ? $actor : null,
            changes: WorkspaceAuditChanges::of([
                'permissions_count' => [
                    'from' => $beforeCount,
                    'to' => count($permissions),
                ],
            ]),
        );

        return $fresh;
    }

    /**
     * The AI Assistant tab is the control for this role's assistant permissions.
     * Other permissions on the role are left as submitted.
     *
     * @param  list<string>  $permissions
     * @param  array<string, mixed>|null  $accessMatrix
     * @return list<string>
     */
    private function alignAiAssistantPermissions(array $permissions, ?array $accessMatrix): array
    {
        if ($accessMatrix === null || ! array_key_exists('ai', $accessMatrix)) {
            return $permissions;
        }

        $managed = ['ai_assistant:use', 'ai_assistant:tools:use', 'ai_assistant:actions:execute'];
        $kept = array_values(array_diff($permissions, $managed));
        $normalized = RoleAccessMatrix::normalize(['ai' => $accessMatrix['ai']]);
        $ai = $normalized['ai'] ?? null;

        if ($ai === null) {
            $grant = $managed;
        } else {
            $preset = (string) ($ai['preset'] ?? 'unrestricted');
            $caps = RoleAccessMatrix::capabilitiesForPreset(
                $preset,
                is_array($ai['capabilities'] ?? null) ? $ai['capabilities'] : [],
            );
            if ($preset === 'none' || ! in_array(true, $caps, true)) {
                $grant = [];
            } else {
                $grant = ['ai_assistant:use'];
                if ($caps['ask_lookup'] ?? false) {
                    $grant[] = 'ai_assistant:tools:use';
                }
                foreach (['create_update', 'delete_records', 'build_reports', 'build_system', 'workflows', 'users_roles', 'read_code'] as $cap) {
                    if ($caps[$cap] ?? false) {
                        $grant[] = 'ai_assistant:actions:execute';
                        break;
                    }
                }
            }
        }

        $grant = array_values(array_filter(
            $grant,
            fn (string $permission): bool => $this->permissionCatalog->isEnabled($permission),
        ));

        $present = TenantPermission::query()
            ->where('guard_name', 'sanctum')
            ->whereIn('name', $grant)
            ->pluck('name')
            ->all();

        return array_values(array_unique([...$kept, ...$present]));
    }

    public function deleteCustomRole(TenantRole $role): void
    {
        if (TenantRbacSystemRoles::isSystem($role->name)) {
            throw ValidationException::withMessages([
                'role' => [__('System roles cannot be deleted.')],
            ]);
        }

        $assignedCount = $this->assignedUserCount($role);
        if ($assignedCount > 0) {
            throw ValidationException::withMessages([
                'role' => [__('This role is assigned to :count user(s). Reassign them before deleting.', ['count' => $assignedCount])],
            ]);
        }

        $roleName = (string) $role->name;
        $roleId = (string) $role->id;
        $role->syncPermissions([]);
        $role->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $actor = Auth::user();
        $this->activity->record(
            module: 'team_access',
            action: 'rbac.role_deleted',
            summary: 'Role deleted · '.$roleName,
            entityType: 'role',
            entityId: $roleId,
            entityLabel: $roleName,
            actor: $actor instanceof TenantUser ? $actor : null,
            changes: WorkspaceAuditChanges::of([
                'status' => [
                    'from' => 'active',
                    'to' => 'deleted',
                ],
            ]),
        );
    }

    /**
     * @return array{
     *     left: array<string, mixed>,
     *     right: array<string, mixed>,
     *     only_left: list<string>,
     *     only_right: list<string>,
     *     shared: list<string>
     * }
     */
    public function compare(TenantRole $left, TenantRole $right): array
    {
        $this->ensureCatalogReady();

        foreach ([$left, $right] as $role) {
            if ($role->guard_name !== 'sanctum') {
                throw ValidationException::withMessages([
                    'role' => [__('Role not found.')],
                ]);
            }
        }

        $left->loadMissing('permissions:id,name');
        $right->loadMissing('permissions:id,name');
        $enabled = $this->permissionCatalog->enabledPermissions();
        $userCounts = $this->userCountsByRoleId();

        $leftPermissions = $left->permissions
            ->pluck('name')
            ->filter(static fn (string $name): bool => in_array($name, $enabled, true))
            ->sort()
            ->values()
            ->all();
        $rightPermissions = $right->permissions
            ->pluck('name')
            ->filter(static fn (string $name): bool => in_array($name, $enabled, true))
            ->sort()
            ->values()
            ->all();

        return [
            'left' => $this->roleSummary($left, $enabled, $userCounts),
            'right' => $this->roleSummary($right, $enabled, $userCounts),
            'only_left' => array_values(array_diff($leftPermissions, $rightPermissions)),
            'only_right' => array_values(array_diff($rightPermissions, $leftPermissions)),
            'shared' => array_values(array_intersect($leftPermissions, $rightPermissions)),
        ];
    }

    /**
     * Hide system roles for modules that are not enabled on this tenant.
     * Core / custom roles always remain available.
     *
     * @param  list<string>  $enabledModules
     */
    private function isRoleAssignableForEnabledModules(string $roleName, array $enabledModules): bool
    {
        if (TenantRbacSystemRoles::isHiddenFromCatalog($roleName)) {
            return false;
        }

        if ($enabledModules === []) {
            return true;
        }

        // Billing role is always available (subscription self-serve lives under Team & Access).
        if ($roleName === 'billing') {
            return true;
        }

        if (TenantRbacSystemRoles::isCoreBaseline($roleName)) {
            return true;
        }

        foreach (self::MODULE_ROLE_PREFIXES as $prefix => $module) {
            if (str_starts_with($roleName, $prefix)) {
                return in_array($module, $enabledModules, true);
            }
        }

        // Custom roles (not system-prefixed) stay visible.
        return true;
    }

    /**
     * @param  list<string>  $enabled
     * @param  array<int|string, int>  $userCounts
     * @return array<string, mixed>
     */
    private function roleSummary(TenantRole $role, array $enabled, array $userCounts): array
    {
        $summary = [
            'id' => $role->id,
            'name' => $role->name,
            'is_baseline' => TenantRbacSystemRoles::isCoreBaseline($role->name),
            'is_system' => TenantRbacSystemRoles::isSystem($role->name),
            'permissions' => $role->permissions
                ->pluck('name')
                ->filter(static fn (string $name): bool => in_array($name, $enabled, true))
                ->values()
                ->all(),
            'user_count' => $userCounts[(int) $role->id] ?? 0,
        ];

        if ($this->hasAccessMatrixColumn()) {
            $summary['access_matrix'] = $role->accessMatrix();
        }

        return $summary;
    }

    /**
     * @return array<int|string, int>
     */
    private function userCountsByRoleId(): array
    {
        $table = (string) config('permission.table_names.model_has_roles');

        return DB::table($table)
            ->where('model_type', TenantUser::class)
            ->select('role_id', DB::raw('COUNT(*) as user_count'))
            ->groupBy('role_id')
            ->pluck('user_count', 'role_id')
            ->map(static fn ($count): int => (int) $count)
            ->all();
    }

    private function assignedUserCount(TenantRole $role): int
    {
        $table = (string) config('permission.table_names.model_has_roles');

        return (int) DB::table($table)
            ->where('role_id', $role->id)
            ->where('model_type', TenantUser::class)
            ->count();
    }

    /**
     * @return list<array{id: string, name: string, email: string, is_active: bool}>
     */
    private function assignedUsers(TenantRole $role): array
    {
        return TenantUser::query()
            ->whereHas('roles', static function ($query) use ($role): void {
                $query->where('roles.id', $role->id);
            })
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name', 'email', 'is_active'])
            ->map(static fn (TenantUser $user): array => [
                'id' => (string) $user->id,
                'name' => (string) $user->name,
                'email' => (string) $user->email,
                'is_active' => $user->isActive(),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $permissions
     */
    private function assertPermissionsExist(array $permissions): void
    {
        if ($permissions === []) {
            return;
        }

        foreach ($permissions as $permission) {
            if (! $this->permissionCatalog->isEnabled($permission)) {
                throw ValidationException::withMessages([
                    'permissions' => [__('Permission :permission is not available for this tenant.', ['permission' => $permission])],
                ]);
            }
        }

        $existing = TenantPermission::query()
            ->where('guard_name', 'sanctum')
            ->whereIn('name', $permissions)
            ->pluck('name')
            ->all();

        $missing = array_values(array_diff($permissions, $existing));
        if ($missing !== []) {
            throw ValidationException::withMessages([
                'permissions' => [__('Permission :permission does not exist.', ['permission' => $missing[0]])],
            ]);
        }
    }

    private function hasAccessMatrixColumn(): bool
    {
        static $cached = null;
        if ($cached === null) {
            $cached = Schema::connection('tenant')->hasColumn('roles', 'access_matrix_json');
        }

        return $cached;
    }

    private function normalizeRoleName(string $name): string
    {
        $normalized = Str::of($name)->trim()->lower()->replace(' ', '_')->toString();

        if ($normalized === '' || strlen($normalized) > 64) {
            throw ValidationException::withMessages([
                'name' => [__('Role name is invalid.')],
            ]);
        }

        return $normalized;
    }
}

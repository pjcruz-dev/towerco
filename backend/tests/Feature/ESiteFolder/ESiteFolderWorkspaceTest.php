<?php

declare(strict_types=1);

namespace Tests\Feature\ESiteFolder;

use App\Core\Http\Middleware\EnsureActiveSession;
use App\Core\Http\Middleware\EnsureMfaVerified;
use App\Models\Tenant;
use App\Modules\ESiteFolder\Models\ESiteFolderSiteRequirement;
use App\Modules\ESiteFolder\Support\ESiteFolderRegisterCatalog;
use App\Modules\Identity\Models\TenantUser;
use App\Modules\Tenancy\Services\TenantRbacBaselineService;
use App\Modules\Workspace\Models\TenantActivityLog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\DatabaseManager;
use Stancl\Tenancy\Jobs\CreateDatabase;
use Stancl\Tenancy\Jobs\MigrateDatabase;
use Tests\Support\Concerns\InteractsWithInMemoryTenantApi;
use Tests\TestCase;

final class ESiteFolderWorkspaceTest extends TestCase
{
    use InteractsWithInMemoryTenantApi;

    protected function setUp(): void
    {
        putenv('PERMISSION_CACHE_STORE=array');
        putenv('CACHE_STORE=array');
        $_ENV['PERMISSION_CACHE_STORE'] = 'array';
        $_ENV['CACHE_STORE'] = 'array';
        $_SERVER['PERMISSION_CACHE_STORE'] = 'array';
        $_SERVER['CACHE_STORE'] = 'array';

        parent::setUp();

        $this->withoutMiddleware([
            EnsureMfaVerified::class,
            EnsureActiveSession::class,
        ]);

        config([
            'cache.default' => 'array',
            'permission.cache.store' => 'array',
            'toweros.tenant_modules.enabled' => [
                'core',
                'team_access',
                'esitefolder',
            ],
        ]);

        $this->bootInMemoryTenantApi();
    }

    public function test_workspace_completion_ignores_batch_events_and_not_applicable(): void
    {
        $catalog = collect(ESiteFolderRegisterCatalog::items());
        $siteItems = $catalog->where('scope', 'site');
        $required = $siteItems->where('applies_to', 'All')->count();
        $conditional = $siteItems->count() - $required;

        $created = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites', [
                'anchor_site_id' => 'WS-1',
                'region' => 'NCR',
                'mno' => 'GLOBE',
            ]);
        $created->assertCreated()->assertJsonPath('data.completion_percent', 0);
        $id = (string) $created->json('data.id');

        tenancy()->initialize($this->testTenant);
        $this->assertSame($siteItems->count(), ESiteFolderSiteRequirement::query()->where('esf_site_id', $id)->count());
        $this->assertSame(
            $required,
            ESiteFolderSiteRequirement::query()->where('esf_site_id', $id)->where('status', 'pending_upload')->count(),
        );
        $this->assertSame(
            $conditional,
            ESiteFolderSiteRequirement::query()->where('esf_site_id', $id)->where('status', 'unconfirmed')->count(),
        );
        $this->assertFalse(
            ESiteFolderSiteRequirement::query()->where('esf_site_id', $id)->whereIn('register_code', ['D01', 'D07', 'E01', 'E08'])->exists(),
        );

        $pending = ESiteFolderSiteRequirement::query()
            ->where('esf_site_id', $id)
            ->where('status', 'pending_upload')
            ->orderBy('register_code')
            ->get();
        $pending[0]->update(['status' => ESiteFolderSiteRequirement::STATUS_VERIFIED]);
        $pending[1]->update([
            'status' => ESiteFolderSiteRequirement::STATUS_NOT_APPLICABLE,
            'na_reason' => 'Condition does not apply.',
        ]);
        ESiteFolderSiteRequirement::query()->create([
            'esf_site_id' => $id,
            'register_code' => 'E01',
            'status' => ESiteFolderSiteRequirement::STATUS_VERIFIED,
        ]);
        $verifiedCode = (string) $pending[0]->register_code;
        tenancy()->end();

        $applicable = $required - 1;
        $percent = (int) round(100 / $applicable);

        $workspace = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites/'.$id.'/workspace');

        $workspace->assertOk()
            ->assertJsonPath('data.site.anchor_site_id', 'WS-1')
            ->assertJsonPath('data.site.completion_percent', $percent)
            ->assertJsonPath('data.completion.verified', 1)
            ->assertJsonPath('data.completion.applicable', $applicable)
            ->assertJsonPath('data.completion.percent', $percent)
            ->assertJsonPath('data.completion.unconfirmed', $conditional)
            ->assertJsonPath('data.completion.not_applicable', 1)
            ->assertJsonPath('data.completion.pending_upload', $required - 2)
            ->assertJsonCount(7, 'data.milestones')
            ->assertJsonPath('data.milestones.0.number', 1)
            ->assertJsonPath('data.milestones.0.kind', 'batch')
            ->assertJsonPath('data.milestones.0.verified', null)
            ->assertJsonPath('data.milestones.0.document_count', 7)
            ->assertJsonPath('data.milestones.0.documents.0.code', 'D01')
            ->assertJsonPath('data.milestones.0.documents.0.status', 'shared')
            ->assertJsonPath('data.milestones.0.documents.0.requirement_id', null)
            ->assertJsonPath('data.milestones.6.number', 7)
            ->assertJsonPath('data.milestones.6.kind', 'event')
            ->assertJsonPath('data.milestones.6.added', 1);

        /** @var list<array<string, mixed>> $milestones */
        $milestones = $workspace->json('data.milestones');
        $verifiedDocument = collect($milestones)
            ->flatMap(static fn (array $milestone): array => $milestone['documents'])
            ->firstWhere('code', $verifiedCode);
        $this->assertIsArray($verifiedDocument);
        $this->assertSame('verified', $verifiedDocument['status']);
        $milestone2 = collect($milestones)->firstWhere('number', 2);
        $this->assertIsArray($milestone2);
        /** @var Collection<int, array<string, mixed>> $documents */
        $documents = collect($milestone2['documents']);
        $this->assertSame('unconfirmed', $documents->firstWhere('code', 'D09')['status'] ?? null);
        $this->assertTrue($documents->contains(static fn (array $document): bool => $document['status'] === 'pending_upload'));

        $events = collect($milestones)->firstWhere('number', 7);
        $this->assertIsArray($events);
        $this->assertSame('verified', collect($events['documents'])->firstWhere('code', 'E01')['status'] ?? null);
        $this->assertSame('not_added', collect($events['documents'])->firstWhere('code', 'E02')['status'] ?? null);

        $again = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites/'.$id.'/workspace');
        $again->assertOk()->assertJsonPath('data.completion.verified', 1);

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites?search=WS-1')
            ->assertOk()
            ->assertJsonPath('data.0.completion_percent', $percent);

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites/'.$id)
            ->assertOk()
            ->assertJsonPath('data.completion_percent', $percent);

        tenancy()->initialize($this->testTenant);
        $this->assertSame($siteItems->count() + 1, ESiteFolderSiteRequirement::query()->where('esf_site_id', $id)->count());
        $this->assertSame(
            ESiteFolderSiteRequirement::STATUS_VERIFIED,
            ESiteFolderSiteRequirement::query()->where('esf_site_id', $id)->where('register_code', $verifiedCode)->value('status'),
        );
        $this->assertSame(
            1,
            TenantActivityLog::query()->where('module', 'esitefolder')->where('action', 'requirements.initialized')->count(),
        );
        tenancy()->end();
    }

    public function test_workspace_view_is_gated(): void
    {
        $this->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites/'.Str::uuid().'/workspace')
            ->assertUnauthorized();

        $created = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites', [
                'anchor_site_id' => 'WS-VIEW',
                'region' => 'VIS',
                'mno' => 'SMART',
            ]);
        $created->assertCreated();
        $id = (string) $created->json('data.id');

        tenancy()->initialize($this->testTenant);
        $staff = TenantUser::query()->create([
            'name' => 'Staff',
            'email' => 'staff-ws@test.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $viewer = TenantUser::query()->create([
            'name' => 'Viewer',
            'email' => 'viewer-ws@test.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $viewer->assignRole('esitefolder_viewer');
        tenancy()->end();

        $this->actingAs($staff, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites/'.$id.'/workspace')
            ->assertForbidden();

        $this->actingAs($viewer, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites/'.$id.'/workspace')
            ->assertOk()
            ->assertJsonPath('data.completion.percent', 0)
            ->assertJsonPath('data.completion.verified', 0);
    }

    public function test_workspace_is_forbidden_when_the_module_is_off(): void
    {
        if (! Schema::connection('central')->hasColumn('tenants', 'enabled_modules')) {
            Schema::connection('central')->table('tenants', function (Blueprint $table): void {
                $table->json('enabled_modules')->nullable();
            });
        }

        $this->testTenant->enabled_modules = ['core', 'team_access'];
        $this->testTenant->save();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites/'.Str::uuid().'/workspace')
            ->assertForbidden();
    }

    public function test_another_tenant_cannot_open_the_workspace(): void
    {
        $created = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites', [
                'anchor_site_id' => 'WS-TENANT',
                'region' => 'SLZ',
                'mno' => 'DITO',
            ]);
        $created->assertCreated();
        $id = (string) $created->json('data.id');

        $other = Tenant::withoutEvents(function (): Tenant {
            $tenant = Tenant::query()->create(['id' => (string) Str::uuid()]);
            $tenant->domains()->create(['domain' => 'workspace-other.localhost']);

            return $tenant;
        });
        (new CreateDatabase($other))->handle(app(DatabaseManager::class));
        (new MigrateDatabase($other))->handle();

        tenancy()->initialize($other);
        app(TenantRbacBaselineService::class)->ensure();
        $otherAdmin = TenantUser::query()->create([
            'name' => 'Other Admin',
            'email' => 'admin@workspace-other.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $otherAdmin->assignRole('tenant_admin');
        tenancy()->end();

        $this->actingAs($otherAdmin, 'sanctum')
            ->withHeaders(['X-Tenant-Id' => $other->id])
            ->getJson('/api/v1/esitefolder/sites/'.$id.'/workspace')
            ->assertNotFound();
    }

    public function test_requirements_migration_rolls_back_and_migrates_again(): void
    {
        tenancy()->initialize($this->testTenant);
        $this->assertTrue(Schema::hasTable('esf_site_requirements'));

        $migration = require base_path('database/migrations/tenant/2026_12_09_120000_create_esf_site_requirements_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('esf_site_requirements'));
        $migration->up();
        $this->assertTrue(Schema::hasTable('esf_site_requirements'));
        $this->assertTrue(Schema::hasColumn('esf_site_requirements', 'register_code'));
        $this->assertTrue(Schema::hasColumn('esf_site_requirements', 'na_reason'));
        tenancy()->end();
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\ESiteFolder;

use App\Core\Http\Middleware\EnsureActiveSession;
use App\Core\Http\Middleware\EnsureMfaVerified;
use App\Models\Tenant;
use App\Modules\AdminOne\Models\TenantRole;
use App\Modules\ESiteFolder\Models\ESiteFolderFile;
use App\Modules\ESiteFolder\Models\ESiteFolderRegisterItem;
use App\Modules\ESiteFolder\Models\ESiteFolderSiteRequirement;
use App\Modules\Identity\Models\TenantUser;
use App\Modules\Tenancy\Services\TenantRbacBaselineService;
use App\Modules\Workspace\Models\TenantActivityLog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\DatabaseManager;
use Stancl\Tenancy\Jobs\CreateDatabase;
use Stancl\Tenancy\Jobs\MigrateDatabase;
use Tests\Support\Concerns\InteractsWithInMemoryTenantApi;
use Tests\TestCase;

final class ESiteFolderFoundationTest extends TestCase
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

    public function test_foundation_loads_the_register_and_blank_settings(): void
    {
        $response = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/foundation');

        $response->assertOk()
            ->assertJsonPath('data.register_count', 97)
            ->assertJsonPath('data.batch_count', 7)
            ->assertJsonPath('data.site_level_count', 82)
            ->assertJsonPath('data.event_count', 8)
            ->assertJsonPath('data.general_count', 87)
            ->assertJsonPath('data.restricted_count', 8)
            ->assertJsonPath('data.restricted_recommended_count', 2)
            ->assertJsonPath('data.conditional_site_count', 17)
            ->assertJsonPath('data.settings.max_size_kb', null)
            ->assertJsonPath('data.settings.batch_reference', null)
            ->assertJsonPath('data.overview.site_count', 0)
            ->assertJsonCount(7, 'data.overview.milestones')
            ->assertJsonPath('data.overview.milestones.0.number', 1)
            ->assertJsonPath('data.overview.milestones.0.kind', 'batch')
            ->assertJsonPath('data.overview.milestones.0.document_count', 7)
            ->assertJsonPath('data.overview.milestones.6.kind', 'event');
    }

    public function test_register_index_marks_batch_codes_and_omits_recurring_proposals(): void
    {
        $batch = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/register?scope=batch');

        $batch->assertOk();
        $codes = array_column($batch->json('data'), 'code');
        $this->assertSame(['D01', 'D02', 'D03', 'D04', 'D05', 'D06', 'D07'], $codes);
        $this->assertSame('general', $batch->json('data.0.library'));
        $this->assertSame('batch', $batch->json('data.0.scope'));

        $all = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/register');

        $all->assertOk();
        $allCodes = array_column($all->json('data'), 'code');
        $this->assertCount(97, $allCodes);
        foreach (['R01', 'R02', 'R03', 'R04', 'R05'] as $code) {
            $this->assertNotContains($code, $allCodes);
        }
    }

    public function test_register_filter_rejects_an_unknown_library(): void
    {
        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/register?library=secret')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['library']);
    }

    public function test_guest_is_unauthorized_and_a_user_without_the_permission_is_forbidden(): void
    {
        $this->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/foundation')
            ->assertUnauthorized();

        tenancy()->initialize($this->testTenant);
        $staff = TenantUser::query()->create([
            'name' => 'Staff',
            'email' => 'staff@test.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        tenancy()->end();

        $this->actingAs($staff, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/foundation')
            ->assertForbidden();
    }

    public function test_another_tenant_cannot_read_this_register_row(): void
    {
        $shown = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/register?scope=batch');
        $shown->assertOk();
        $id = (string) $shown->json('data.0.id');

        $other = Tenant::withoutEvents(function (): Tenant {
            $tenant = Tenant::query()->create(['id' => (string) Str::uuid()]);
            $tenant->domains()->create(['domain' => 'other.localhost']);

            return $tenant;
        });
        (new CreateDatabase($other))->handle(app(DatabaseManager::class));
        (new MigrateDatabase($other))->handle();

        tenancy()->initialize($other);
        app(TenantRbacBaselineService::class)->ensure();
        $otherAdmin = TenantUser::query()->create([
            'name' => 'Other Admin',
            'email' => 'admin@other.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $otherAdmin->assignRole('tenant_admin');
        tenancy()->end();

        $this->actingAs($otherAdmin, 'sanctum')
            ->withHeaders(['X-Tenant-Id' => $other->id])
            ->getJson('/api/v1/esitefolder/register/'.$id)
            ->assertNotFound();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/register/'.$id)
            ->assertOk()
            ->assertJsonPath('data.code', 'D01');
    }

    public function test_foundation_is_forbidden_when_the_module_is_off(): void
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
            ->getJson('/api/v1/esitefolder/foundation')
            ->assertForbidden();
    }

    public function test_a_missing_code_is_inserted_again_and_audited(): void
    {
        tenancy()->initialize($this->testTenant);
        ESiteFolderRegisterItem::query()->where('code', 'D09')->delete();
        tenancy()->end();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/foundation')
            ->assertOk()
            ->assertJsonPath('data.register_count', 97)
            ->assertJsonPath('data.restricted_count', 8);

        tenancy()->initialize($this->testTenant);
        $this->assertTrue(
            TenantActivityLog::query()
                ->where('module', 'esitefolder')
                ->where('action', 'register.seeded')
                ->exists(),
        );
        $this->assertSame('restricted', ESiteFolderRegisterItem::query()->where('code', 'D09')->value('library'));
        tenancy()->end();
    }

    public function test_a_viewer_created_before_its_permissions_receives_them_once(): void
    {
        tenancy()->initialize($this->testTenant);
        $role = TenantRole::query()->where('name', 'esitefolder_viewer')->firstOrFail();
        $role->syncPermissions(['dashboard:view']);

        app(TenantRbacBaselineService::class)->ensure();

        $role->unsetRelation('permissions');
        $names = $role->permissions()->pluck('name')->all();
        $this->assertContains('esitefolder:register:view', $names);
        $this->assertContains('esitefolder:sites:view', $names);
        $this->assertNotContains('esitefolder:sites:manage', $names);

        $role->revokePermissionTo('esitefolder:sites:view');
        app(TenantRbacBaselineService::class)->ensure();

        $names = $role->permissions()->pluck('name')->all();
        $this->assertNotContains('esitefolder:sites:view', $names);
        $this->assertContains('esitefolder:register:view', $names);
        tenancy()->end();
    }

    public function test_a_contributor_can_file_sites_and_cannot_verify(): void
    {
        tenancy()->initialize($this->testTenant);
        app(TenantRbacBaselineService::class)->ensure();

        $role = TenantRole::query()->where('name', 'esitefolder_contributor')->firstOrFail();
        $names = $role->permissions()->pluck('name')->all();
        $this->assertContains('esitefolder:sites:view', $names);
        $this->assertContains('esitefolder:sites:manage', $names);
        $this->assertNotContains('esitefolder:documents:verify', $names);
        tenancy()->end();
    }

    public function test_a_document_can_be_added_to_any_milestone_and_shows_on_the_site(): void
    {
        $created = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites', [
                'anchor_site_id' => 'REG-1',
                'region' => 'NCR',
                'mno' => 'GLOBE',
            ]);
        $created->assertCreated();
        $siteId = (string) $created->json('data.id');

        $milestoneOne = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/register', [
                'code' => 'd90',
                'name' => 'Extra endorsement note',
                'gate' => 'g1',
                'milestone' => 1,
                'applies_to' => 'All (per MNO batch)',
                'library' => 'general',
            ]);
        $milestoneOne->assertCreated()
            ->assertJsonPath('data.code', 'D90')
            ->assertJsonPath('data.milestone', 1)
            ->assertJsonPath('data.scope', 'batch')
            ->assertJsonPath('data.gate', 'G1');

        $milestoneFive = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/register', [
                'code' => 'D91',
                'name' => 'Extra construction record',
                'gate' => 'G10',
                'milestone' => 5,
                'applies_to' => 'All',
                'library' => 'general',
            ]);
        $milestoneFive->assertCreated()
            ->assertJsonPath('data.scope', 'site')
            ->assertJsonPath('data.milestone_label', '5 Construction & implementation');

        $workspace = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites/'.$siteId.'/workspace');
        $workspace->assertOk();
        $codes = collect($workspace->json('data.milestones'))
            ->flatMap(fn (array $milestone): array => collect($milestone['documents'])->pluck('code')->all())
            ->all();
        $this->assertContains('D90', $codes);
        $this->assertContains('D91', $codes);

        tenancy()->initialize($this->testTenant);
        $this->assertSame(
            'pending_upload',
            ESiteFolderSiteRequirement::query()
                ->where('esf_site_id', $siteId)
                ->where('register_code', 'D91')
                ->value('status'),
        );
        tenancy()->end();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/foundation')
            ->assertOk()
            ->assertJsonPath('data.overview.milestones.0.document_count', 8)
            ->assertJsonPath('data.overview.milestones.4.document_count', 18);
    }

    public function test_overview_counts_each_sub_code_that_has_a_file(): void
    {
        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/foundation')
            ->assertOk();

        $created = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites', [
                'anchor_site_id' => 'FILL-1',
                'region' => 'NCR',
                'mno' => 'GLOBE',
            ]);
        $created->assertCreated();
        $siteId = (string) $created->json('data.id');

        $before = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/foundation')
            ->assertOk();
        $batchWaiting = (int) $before->json('data.overview.milestones.0.waiting');
        $waitingBefore = (int) $before->json('data.overview.waiting');

        tenancy()->initialize($this->testTenant);
        $item = ESiteFolderRegisterItem::query()->where('scope', 'site')->where('applies_to', 'All')->orderBy('sort_order')->firstOrFail();
        $item->sub_codes = 'PLAN, DOH';
        $item->save();
        ESiteFolderSiteRequirement::query()
            ->where('esf_site_id', $siteId)
            ->where('register_code', $item->code)
            ->update(['status' => ESiteFolderSiteRequirement::STATUS_UPLOADED]);

        foreach ([['PLAN', 1], ['PLAN', 2]] as [$subCode, $version]) {
            ESiteFolderFile::query()->create([
                'esf_site_id' => $siteId,
                'register_code' => $item->code,
                'sub_code' => $subCode,
                'version' => $version,
                'display_name' => 'FILL-1_'.$item->code.'_'.$subCode.'_v0'.$version.'.pdf',
                'disk' => (string) config('toweros.esitefolder.general_disk'),
                'object_key' => 'filled/'.$subCode.'-'.$version,
                'mime' => 'application/pdf',
                'size_bytes' => 12,
                'scan_state' => ESiteFolderFile::SCAN_NOT_CONFIGURED,
                'uploaded_by' => $this->testTenantAdmin->id,
            ]);
        }
        tenancy()->end();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/foundation')
            ->assertOk()
            ->assertJsonPath('data.overview.filed', 1)
            ->assertJsonPath('data.overview.waiting', $waitingBefore)
            ->assertJsonPath('data.overview.milestones.0.waiting', $batchWaiting);
    }
}

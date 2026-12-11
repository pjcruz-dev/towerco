<?php

declare(strict_types=1);

namespace Tests\Feature\ESiteFolder;

use App\Core\Http\Middleware\EnsureActiveSession;
use App\Core\Http\Middleware\EnsureMfaVerified;
use App\Models\Tenant;
use App\Modules\ESiteFolder\Models\ESiteFolderGapItem;
use App\Modules\ESiteFolder\Models\ESiteFolderRegisterItem;
use App\Modules\ESiteFolder\Models\ESiteFolderSiteRequirement;
use App\Modules\ESiteFolder\Support\ESiteFolderRegisterCatalog;
use App\Modules\Identity\Models\TenantUser;
use App\Modules\Tenancy\Services\TenantRbacBaselineService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\DatabaseManager;
use Stancl\Tenancy\Jobs\CreateDatabase;
use Stancl\Tenancy\Jobs\MigrateDatabase;
use Tests\Support\Concerns\InteractsWithInMemoryTenantApi;
use Tests\TestCase;

final class ESiteFolderRegisterRulesTest extends TestCase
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

    public function test_not_applicable_needs_a_reason_and_a_batch_link_does_not_create_site_files(): void
    {
        $required = collect(ESiteFolderRegisterCatalog::items())
            ->where('scope', 'site')
            ->where('applies_to', 'All')
            ->count();

        $created = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites', [
                'anchor_site_id' => 'RULE-1',
                'region' => 'NCR',
                'mno' => 'GLOBE',
            ]);
        $created->assertCreated();
        $id = (string) $created->json('data.id');

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$id.'/requirements/D08/not-applicable', [
                'reason' => 'Does not apply',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$id.'/requirements/D09/not-applicable', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$id.'/requirements/D09/not-applicable', [
                'reason' => 'No individual lessor.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'not_applicable')
            ->assertJsonPath('data.na_reason', 'No individual lessor.');

        $held = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites/'.$id.'/workspace');
        $held->assertOk()
            ->assertJsonPath('data.completion.applicable', $required);

        $d52 = collect($held->json('data.milestones'))
            ->flatMap(static fn (array $milestone): array => $milestone['documents'])
            ->firstWhere('code', 'D52');
        $this->assertIsArray($d52);
        $this->assertTrue($d52['subcodes_proposed']);
        $this->assertStringContainsString('FSEC', (string) $d52['sub_codes']);

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$id.'/requirements/D09/reinstate')
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_upload')
            ->assertJsonPath('data.na_reason', null);

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites/'.$id.'/workspace')
            ->assertOk()
            ->assertJsonPath('data.completion.applicable', $required + 1);

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$id.'/requirements/D09/not-applicable', [
                'reason' => 'Confirmed: no individual lessor.',
            ])
            ->assertOk();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites/'.$id.'/workspace')
            ->assertOk()
            ->assertJsonPath('data.completion.applicable', $required)
            ->assertJsonPath('data.completion.not_applicable', 1);

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$id.'/requirements/D09/remarks', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['body']);

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$id.'/requirements/D09/remarks', [
                'body' => 'Checked the lessor type.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.register_code', 'D09');

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$id.'/requirements/D01/remarks', [
                'body' => 'Should not attach to a batch code.',
            ])
            ->assertNotFound();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$id.'/events', ['code' => 'D08'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$id.'/events', ['code' => 'E01'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending_upload');

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$id.'/events', ['code' => 'E01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);

        $batch = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/batches', ['mno' => 'GLOBE']);
        $batch->assertCreated()
            ->assertJsonPath('data.reference', null)
            ->assertJsonPath('data.documents.0.code', 'D01')
            ->assertJsonPath('data.documents.0.status', 'shared');
        $batchId = (string) $batch->json('data.id');

        $linked = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/batches/'.$batchId.'/sites', [
                'site_ids' => [$id],
            ]);
        $linked->assertOk()->assertJsonPath('data.site_count', 1);

        tenancy()->initialize($this->testTenant);
        $this->assertFalse(
            ESiteFolderSiteRequirement::query()->where('esf_site_id', $id)->where('register_code', 'D01')->exists(),
        );
        $this->assertSame(
            'pending_upload',
            ESiteFolderSiteRequirement::query()->where('esf_site_id', $id)->where('register_code', 'E01')->value('status'),
        );
        $this->assertNull(ESiteFolderRegisterItem::query()->where('code', 'R01')->first());
        tenancy()->end();

        $recurring = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/recurring');
        $recurring->assertOk()->assertJsonCount(5, 'data')->assertJsonPath('data.0.code', 'R01')->assertJsonPath('data.0.approval', 'proposed');

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/recurring', ['code' => 'R01'])
            ->assertMethodNotAllowed();

        $gaps = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/gaps');
        $gaps->assertOk()->assertJsonCount(12, 'data');
        $items = collect($gaps->json('data'))->pluck('state')->unique()->all();
        $this->assertSame(['to_confirm'], $items);
        $this->assertTrue(collect($gaps->json('data'))->contains(static fn (array $row): bool => $row['item'] === '22 tracker-only sites'));
        $this->assertTrue(collect($gaps->json('data'))->contains(static fn (array $row): bool => $row['item'] === '192 regulatory-tracker-only sites'));
    }

    public function test_view_can_read_rules_and_cannot_change_them(): void
    {
        $this->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/gaps')
            ->assertUnauthorized();

        $created = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites', [
                'anchor_site_id' => 'RULE-VIEW',
                'region' => 'VIS',
                'mno' => 'SMART',
            ]);
        $id = (string) $created->json('data.id');

        tenancy()->initialize($this->testTenant);
        $viewer = TenantUser::query()->create([
            'name' => 'Viewer',
            'email' => 'rules-viewer@test.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $viewer->assignRole('esitefolder_viewer');
        tenancy()->end();

        $this->actingAs($viewer, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/recurring')
            ->assertOk();

        $this->actingAs($viewer, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$id.'/requirements/D09/not-applicable', [
                'reason' => 'No',
            ])
            ->assertForbidden();
    }

    public function test_rules_are_forbidden_when_the_module_is_off(): void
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
            ->getJson('/api/v1/esitefolder/gaps')
            ->assertForbidden();
    }

    public function test_another_tenant_cannot_mark_not_applicable(): void
    {
        $created = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites', [
                'anchor_site_id' => 'RULE-TENANT',
                'region' => 'MIN',
                'mno' => 'DITO',
            ]);
        $id = (string) $created->json('data.id');

        $other = Tenant::withoutEvents(function (): Tenant {
            $tenant = Tenant::query()->create(['id' => (string) Str::uuid()]);
            $tenant->domains()->create(['domain' => 'rules-other.localhost']);

            return $tenant;
        });
        (new CreateDatabase($other))->handle(app(DatabaseManager::class));
        (new MigrateDatabase($other))->handle();

        tenancy()->initialize($other);
        app(TenantRbacBaselineService::class)->ensure();
        $otherAdmin = TenantUser::query()->create([
            'name' => 'Other Admin',
            'email' => 'admin@rules-other.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $otherAdmin->assignRole('tenant_admin');
        tenancy()->end();

        $this->actingAs($otherAdmin, 'sanctum')
            ->withHeaders(['X-Tenant-Id' => $other->id])
            ->postJson('/api/v1/esitefolder/sites/'.$id.'/requirements/D09/not-applicable', [
                'reason' => 'Cross tenant',
            ])
            ->assertNotFound();
    }

    public function test_rule_tables_roll_back_and_migrate_again(): void
    {
        tenancy()->initialize($this->testTenant);
        $this->assertTrue(Schema::hasTable('esf_events'));
        $this->assertTrue(Schema::hasColumn('esf_recurring_proposals', 'code'));

        $migration = require base_path('database/migrations/tenant/2026_12_09_130000_create_esf_register_rule_tables.php');
        Schema::disableForeignKeyConstraints();
        try {
            $migration->down();
            $this->assertFalse(Schema::hasTable('esf_batches'));
            $this->assertFalse(Schema::hasTable('esf_events'));
            $migration->up();
        } finally {
            Schema::enableForeignKeyConstraints();
        }
        $this->assertTrue(Schema::hasTable('esf_batch_sites'));
        $this->assertTrue(Schema::hasColumn('esf_remarks', 'body'));
        $this->assertSame(12, ESiteFolderGapItem::query()->count());
        tenancy()->end();
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\ESiteFolder;

use App\Core\Http\Middleware\EnsureActiveSession;
use App\Core\Http\Middleware\EnsureMfaVerified;
use App\Models\Tenant;
use App\Modules\ESiteFolder\Models\ESiteFolderFile;
use App\Modules\ESiteFolder\Models\ESiteFolderSite;
use App\Modules\Identity\Models\ModuleListExport;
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

final class ESiteFolderSiteDirectoryTest extends TestCase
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

    public function test_site_import_plan_requires_a_signed_in_manager(): void
    {
        $this->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/import/plan', [
                'anchor_site_ids' => ['M1'],
            ])
            ->assertUnauthorized();
    }

    public function test_a_list_of_site_ids_can_be_previewed_and_imported(): void
    {
        tenancy()->initialize($this->testTenant);
        $viewer = TenantUser::query()->create([
            'name' => 'Import Viewer',
            'email' => 'import-viewer@test.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $viewer->assignRole('esitefolder_viewer');
        tenancy()->end();

        $this->actingAs($viewer, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/import/plan', [
                'anchor_site_ids' => ['NEW-1'],
            ])
            ->assertForbidden();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites', [
                'anchor_site_id' => 'EXIST-1',
                'region' => 'NCR',
                'mno' => 'GLOBE',
            ])
            ->assertCreated();

        $plan = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/import/plan', [
                'anchor_site_ids' => ['EXIST-1', 'NEW-1', 'NEW-1', 'bad id', 'NEW-2'],
            ]);

        $plan->assertOk()
            ->assertJsonPath('data.0.anchor_site_id', 'EXIST-1')
            ->assertJsonPath('data.0.ready', true)
            ->assertJsonPath('data.0.action', 'update')
            ->assertJsonPath('data.0.reason', null)
            ->assertJsonPath('data.1.anchor_site_id', 'NEW-1')
            ->assertJsonPath('data.1.ready', true)
            ->assertJsonPath('data.1.action', 'create')
            ->assertJsonPath('data.2.reason', 'This Site ID is repeated in the list.')
            ->assertJsonPath('data.3.reason', 'Use letters, numbers, dots, hyphens, or underscores.')
            ->assertJsonPath('data.4.anchor_site_id', 'NEW-2')
            ->assertJsonPath('data.4.ready', true);

        $imported = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/import', [
                'anchor_site_ids' => ['EXIST-1', 'NEW-1', 'NEW-2'],
            ]);

        $imported->assertOk()
            ->assertJsonPath('data.created', 2)
            ->assertJsonPath('data.updated', 1)
            ->assertJsonPath('data.skipped', []);

        tenancy()->initialize($this->testTenant);
        $added = ESiteFolderSite::query()->where('anchor_site_id', 'NEW-1')->first();
        $this->assertNotNull($added);
        $this->assertNull($added->region);
        $this->assertNull($added->mno);
        $this->assertSame('WIP', $added->status);
        $this->assertSame('GLOBE', ESiteFolderSite::query()->where('anchor_site_id', 'EXIST-1')->value('mno'));
        tenancy()->end();
    }

    public function test_site_import_keeps_tco_mno_and_the_other_directory_columns(): void
    {
        $row = [
            'anchor_site_id' => 'COL-1',
            'tco_site_id' => ' TCO-9 ',
            'search_ring' => 'Ring A',
            'region' => 'ncr',
            'mno' => 'globe',
            'territory' => 'Quezon',
            'city' => 'Quezon City',
            'site_type' => 'rooftop',
            'status' => 'rfi',
        ];

        $plan = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/import/plan', [
                'sites' => [
                    $row,
                    [
                        'anchor_site_id' => 'COL-2',
                        'mno' => 'PLDT',
                    ],
                    [
                        'anchor_site_id' => 'COL-3',
                        'status' => 'DONE',
                    ],
                ],
            ]);

        $plan->assertOk()
            ->assertJsonPath('data.0.anchor_site_id', 'COL-1')
            ->assertJsonPath('data.0.ready', true)
            ->assertJsonPath('data.0.tco_site_id', 'TCO-9')
            ->assertJsonPath('data.0.region', 'NCR')
            ->assertJsonPath('data.0.mno', 'GLOBE')
            ->assertJsonPath('data.0.site_type', 'Rooftop')
            ->assertJsonPath('data.0.status', 'RFI')
            ->assertJsonPath('data.1.anchor_site_id', 'COL-2')
            ->assertJsonPath('data.1.ready', false)
            ->assertJsonPath('data.1.reason', 'MNO must be GLOBE, SMART, or DITO.')
            ->assertJsonPath('data.2.anchor_site_id', 'COL-3')
            ->assertJsonPath('data.2.ready', false)
            ->assertJsonPath('data.2.reason', 'Status must be RFI, WIP, KIV, or Not Doable.');

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/import', [
                'sites' => [
                    $row,
                    ['anchor_site_id' => 'COL-2', 'mno' => 'PLDT'],
                    ['anchor_site_id' => 'COL-3', 'status' => 'DONE'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.skipped.0.anchor_site_id', 'COL-2');

        tenancy()->initialize($this->testTenant);
        $added = ESiteFolderSite::query()->where('anchor_site_id', 'COL-1')->first();
        $this->assertNotNull($added);
        $this->assertSame('TCO-9', $added->tco_site_id);
        $this->assertSame('Ring A', $added->search_ring);
        $this->assertSame('NCR', $added->region);
        $this->assertSame('GLOBE', $added->mno);
        $this->assertSame('Quezon', $added->territory);
        $this->assertSame('Quezon City', $added->city);
        $this->assertSame('Rooftop', $added->site_type);
        $this->assertSame('RFI', $added->status);
        $this->assertNull(ESiteFolderSite::query()->where('anchor_site_id', 'COL-2')->first());
        tenancy()->end();
    }

    public function test_import_updates_an_existing_site_by_site_id_and_keeps_its_documents(): void
    {
        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites', [
                'anchor_site_id' => 'Exist-1',
                'tco_site_id' => 'OLD-TCO',
                'region' => 'NCR',
                'mno' => 'GLOBE',
                'status' => 'WIP',
            ])
            ->assertCreated();

        tenancy()->initialize($this->testTenant);
        $site = ESiteFolderSite::query()->where('anchor_site_id', 'Exist-1')->firstOrFail();
        $requirementCount = ESiteFolderSiteRequirement::query()->where('esf_site_id', $site->id)->count();
        $siteId = (string) $site->id;
        tenancy()->end();

        $plan = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/import/plan', [
                'sites' => [[
                    'anchor_site_id' => 'EXIST-1',
                    'tco_site_id' => 'NEW-TCO',
                    'city' => 'Manila',
                    'status' => 'RFI',
                    'mno' => 'NOT-AN-MNO',
                ]],
            ]);

        $plan->assertOk()
            ->assertJsonPath('data.0.ready', false)
            ->assertJsonPath('data.0.reason', 'MNO must be GLOBE, SMART, or DITO.');

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/import', [
                'sites' => [[
                    'anchor_site_id' => 'EXIST-1',
                    'tco_site_id' => 'NEW-TCO',
                    'city' => 'Manila',
                    'status' => 'RFI',
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.updated', 1)
            ->assertJsonPath('data.skipped', []);

        tenancy()->initialize($this->testTenant);
        $fresh = ESiteFolderSite::query()->findOrFail($siteId);
        $this->assertSame('Exist-1', $fresh->anchor_site_id);
        $this->assertSame('NEW-TCO', $fresh->tco_site_id);
        $this->assertSame('Manila', $fresh->city);
        $this->assertSame('RFI', $fresh->status);
        $this->assertSame('NCR', $fresh->region);
        $this->assertSame('GLOBE', $fresh->mno);
        $this->assertSame(1, ESiteFolderSite::query()->whereRaw('UPPER(anchor_site_id) = ?', ['EXIST-1'])->count());
        $this->assertSame(
            $requirementCount,
            ESiteFolderSiteRequirement::query()->where('esf_site_id', $siteId)->count(),
        );
        tenancy()->end();
    }

    public function test_region_and_mno_nullability_rolls_back_and_migrates_again(): void
    {
        tenancy()->initialize($this->testTenant);
        $nullable = static function (string $column): bool {
            $found = collect(Schema::getColumns('esf_sites'))->firstWhere('name', $column);

            return (bool) ($found['nullable'] ?? false);
        };
        $this->assertTrue($nullable('mno'));
        $this->assertTrue($nullable('region'));

        $migration = require base_path('database/migrations/tenant/2026_12_10_110000_make_esf_site_region_and_mno_nullable.php');
        $migration->down();
        $this->assertFalse($nullable('mno'));
        $this->assertFalse($nullable('region'));
        $migration->up();
        $this->assertTrue($nullable('mno'));
        $this->assertTrue($nullable('region'));
        tenancy()->end();
    }

    public function test_directory_starts_empty_and_create_lists_with_filters(): void
    {
        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('data', []);

        $created = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites', [
                'anchor_site_id' => ' M1053 ',
                'tco_site_id' => 'TCO-19',
                'search_ring' => 'Ring A',
                'region' => 'NCR',
                'mno' => 'GLOBE',
                'territory' => 'Quezon',
                'city' => 'Quezon City',
            ]);

        $created->assertCreated()
            ->assertJsonPath('data.anchor_site_id', 'M1053')
            ->assertJsonPath('data.status', 'WIP')
            ->assertJsonPath('data.current_milestone', null)
            ->assertJsonPath('data.last_step_date', null)
            ->assertJsonPath('data.completion_percent', 0)
            ->assertJsonPath('data.lessor_type', null)
            ->assertJsonPath('data.within_hoa', null)
            ->assertJsonPath('data.site_id', null)
            ->assertJsonPath('data.rollout_program_id', null);

        $id = (string) $created->json('data.id');

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites', [
                'anchor_site_id' => 'M1053',
                'region' => 'NCR',
                'mno' => 'GLOBE',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['anchor_site_id']);

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites', [
                'anchor_site_id' => 'bad id',
                'region' => 'ATL',
                'mno' => 'GLOBE',
                'current_milestone' => 7,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['anchor_site_id', 'region', 'current_milestone']);

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites', [
                'anchor_site_id' => 'VIS-1',
                'region' => 'VIS',
                'mno' => 'SMART',
                'territory' => 'Cebu',
                'status' => 'KIV',
                'current_milestone' => 0,
                'site_type' => 'Rooftop',
                'last_step_date' => '2026-11-02',
            ])
            ->assertCreated()
            ->assertJsonPath('data.current_milestone', 0)
            ->assertJsonPath('data.last_step_date', '2026-11-02');

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites', [
                'anchor_site_id' => 'MIN-9',
                'region' => 'MIN',
                'mno' => 'DITO',
                'city' => 'Davao',
            ])
            ->assertCreated();

        $filtered = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites?search=TCO-19&region=NCR&territory=Quezon&status=WIP&mno=GLOBE&sort=anchor_site_id:asc');

        $filtered->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.completion_percent', 0)
            ->assertJsonPath('meta.territories', ['Cebu', 'Quezon']);

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites?search=Davao')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.anchor_site_id', 'MIN-9');

        $page = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites?per_page=2&page=2&sort=anchor_site_id:asc');

        $page->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.anchor_site_id', 'VIS-1');

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites?sort=not-a-column:asc')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sort']);

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites?per_page=101')
            ->assertUnprocessable();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites/'.$id)
            ->assertOk()
            ->assertJsonPath('data.anchor_site_id', 'M1053')
            ->assertJsonPath('data.completion_percent', 0);

        tenancy()->initialize($this->testTenant);
        $this->assertTrue(
            TenantActivityLog::query()
                ->where('module', 'esitefolder')
                ->where('action', 'site.created')
                ->where('entity_id', $id)
                ->exists(),
        );
        $this->assertSame(3, ESiteFolderSite::query()->count());
        tenancy()->end();
    }

    public function test_view_and_manage_are_separated_and_the_module_gate_holds(): void
    {
        $this->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites')
            ->assertUnauthorized();

        tenancy()->initialize($this->testTenant);
        $staff = TenantUser::query()->create([
            'name' => 'Staff',
            'email' => 'staff@test.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $viewer = TenantUser::query()->create([
            'name' => 'Viewer',
            'email' => 'viewer@test.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $viewer->assignRole('esitefolder_viewer');
        tenancy()->end();

        $this->actingAs($staff, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites')
            ->assertForbidden();

        $this->actingAs($viewer, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites')
            ->assertOk();

        $this->actingAs($viewer, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites', [
                'anchor_site_id' => 'M2000',
                'region' => 'SLZ',
                'mno' => 'GLOBE',
            ])
            ->assertForbidden();
    }

    public function test_sites_are_forbidden_when_the_module_is_off(): void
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
            ->getJson('/api/v1/esitefolder/sites')
            ->assertForbidden();
    }

    public function test_another_tenant_cannot_read_or_export_this_site(): void
    {
        $created = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites', [
                'anchor_site_id' => 'NCR-44',
                'region' => 'NCR',
                'mno' => 'GLOBE',
            ]);
        $created->assertCreated();
        $id = (string) $created->json('data.id');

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
        $otherSite = ESiteFolderSite::query()->create([
            'anchor_site_id' => 'OTHER-1',
            'mno' => 'SMART',
            'region' => 'VIS',
            'status' => 'WIP',
        ]);
        tenancy()->end();

        $this->actingAs($otherAdmin, 'sanctum')
            ->withHeaders(['X-Tenant-Id' => $other->id])
            ->getJson('/api/v1/esitefolder/sites/'.$id)
            ->assertNotFound();

        $this->actingAs($otherAdmin, 'sanctum')
            ->withHeaders(['X-Tenant-Id' => $other->id])
            ->getJson('/api/v1/esitefolder/sites')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.anchor_site_id', 'OTHER-1');

        $export = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->get('/api/v1/esitefolder/sites/export?format=csv&ids[]='.$otherSite->id);
        $export->assertOk();
        $csv = $export->streamedContent();
        $this->assertStringContainsString('Site ID', $csv);
        $this->assertStringContainsString('01 Endorsement & Planning', $csv);
        $this->assertStringNotContainsString('OTHER-1', $csv);
        $this->assertStringNotContainsString('NCR-44', $csv);
    }

    public function test_export_follows_the_current_filter_and_can_be_queued(): void
    {
        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites', [
                'anchor_site_id' => 'NCR-1',
                'region' => 'NCR',
                'mno' => 'GLOBE',
            ])
            ->assertCreated();
        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites', [
                'anchor_site_id' => 'MIN-1',
                'region' => 'MIN',
                'mno' => 'DITO',
                'status' => 'RFI',
            ])
            ->assertCreated();

        tenancy()->initialize($this->testTenant);
        $site = ESiteFolderSite::query()->where('anchor_site_id', 'MIN-1')->firstOrFail();
        ESiteFolderFile::query()->create([
            'esf_site_id' => $site->id,
            'register_code' => 'D01',
            'version' => 1,
            'display_name' => 'MIN-1_D01_20261211_v01.pdf',
            'disk' => 'esitefolder_general',
            'object_key' => 'sites/'.$site->id.'/D01/v1.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 12,
            'scan_state' => 'not_configured',
        ]);
        tenancy()->end();

        $csv = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->get('/api/v1/esitefolder/sites/export?format=csv&region=MIN');
        $csv->assertOk();
        $body = $csv->streamedContent();
        $this->assertStringContainsString('MIN-1', $body);
        $this->assertStringContainsString('Site ID', $body);
        $this->assertStringContainsString('01 Endorsement & Planning', $body);
        $this->assertStringContainsString('Endorsement Letter (MLA Annexure D)', $body);
        $this->assertStringContainsString('MIN-1_D01_Endorsement Letter (MLA Annexure D)', $body);
        $this->assertStringContainsString('Count', $body);
        $this->assertStringNotContainsString(' uploaded', $body);
        $this->assertStringContainsString('/esitefolder/files/', $body);
        $this->assertStringNotContainsString('&file=', $body);
        $this->assertStringNotContainsString('1 file', $body);
        $this->assertStringNotContainsString('NCR-1', $body);
        $this->assertStringNotContainsString('completion', $body);

        $xlsx = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->get('/api/v1/esitefolder/sites/export?format=xlsx');
        $xlsx->assertOk();
        $this->assertStringContainsString(
            'spreadsheetml',
            (string) $xlsx->headers->get('content-type'),
        );
        $this->assertStringStartsWith('PK', $xlsx->streamedContent());

        $queued = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites/export?format=csv&async=1');
        $queued->assertStatus(202)
            ->assertJsonPath('data.async', true)
            ->assertJsonPath('data.export.module', 'esitefolder');

        $exportId = (string) $queued->json('data.export.id');
        tenancy()->initialize($this->testTenant);
        $export = ModuleListExport::query()->findOrFail($exportId);
        $this->assertSame(ModuleListExport::STATUS_COMPLETED, $export->status);
        $this->assertNotNull($export->file_path);
        $stored = (string) file_get_contents(storage_path('app/'.$export->file_path));
        $this->assertStringContainsString('NCR-1', $stored);
        $this->assertStringContainsString('MIN-1', $stored);
        $this->assertStringContainsString('File links', $stored);
        tenancy()->end();
    }

    public function test_export_names_the_sub_code_for_every_attachment(): void
    {
        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites', [
                'anchor_site_id' => 'SUB-1',
                'region' => 'NCR',
                'mno' => 'GLOBE',
            ])
            ->assertCreated();

        tenancy()->initialize($this->testTenant);
        $site = ESiteFolderSite::query()->where('anchor_site_id', 'SUB-1')->firstOrFail();
        $restricted = (string) config('toweros.esitefolder.restricted_disk');
        ESiteFolderFile::query()->create([
            'esf_site_id' => $site->id,
            'register_code' => 'D26',
            'sub_code' => 'TIT',
            'version' => 1,
            'display_name' => 'SUB-1_D26_TIT_20261215_v01.pdf',
            'disk' => $restricted,
            'object_key' => 'sites/'.$site->id.'/D26/tit.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 12,
            'scan_state' => 'not_configured',
        ]);
        ESiteFolderFile::query()->create([
            'esf_site_id' => $site->id,
            'register_code' => 'D26',
            'sub_code' => 'LIS',
            'version' => 1,
            'display_name' => 'SUB-1_D26_LIS_20261215_v01.pdf',
            'disk' => $restricted,
            'object_key' => 'sites/'.$site->id.'/D26/lis.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 12,
            'scan_state' => 'not_configured',
        ]);
        ESiteFolderFile::query()->create([
            'esf_site_id' => $site->id,
            'register_code' => 'D26',
            'sub_code' => 'TIT',
            'version' => 2,
            'display_name' => 'SUB-1_D26_TIT_20261217_v02.pdf',
            'disk' => $restricted,
            'object_key' => 'sites/'.$site->id.'/D26/tit-v2.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 12,
            'scan_state' => 'not_configured',
        ]);
        tenancy()->end();

        $csv = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->get('/api/v1/esitefolder/sites/export?format=csv&ids[]='.$site->id);
        $csv->assertOk();
        $body = $csv->streamedContent();
        $this->assertStringContainsString('Sub-code TIT · v02 · SUB-1_D26_TIT_20261217_v02.pdf', $body);
        $this->assertStringNotContainsString('SUB-1_D26_TIT_20261215_v01.pdf', $body);
        $this->assertStringContainsString('Count', $body);
        $this->assertStringNotContainsString(' uploaded', $body);
        $this->assertStringContainsString('Sub-code LIS · v01 · SUB-1_D26_LIS_20261215_v01.pdf', $body);
        $this->assertStringContainsString('File links', $body);
        $this->assertStringContainsString('/esitefolder/open/', $body);
        $this->assertStringNotContainsString('/esitefolder/files/', $body);

        $xlsx = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->get('/api/v1/esitefolder/sites/export?format=xlsx&ids[]='.$site->id);
        $xlsx->assertOk();
        $binary = $xlsx->streamedContent();
        $this->assertStringStartsWith('PK', $binary);
        $zip = new \ZipArchive;
        $tmp = tempnam(sys_get_temp_dir(), 'esf-xlsx-');
        $this->assertNotFalse($tmp);
        file_put_contents($tmp, $binary);
        $this->assertTrue($zip->open($tmp) === true);
        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $links = (string) $zip->getFromName('xl/worksheets/sheet2.xml');
        $rels = (string) $zip->getFromName('xl/worksheets/_rels/sheet2.xml.rels');
        $siteRels = (string) $zip->getFromName('xl/worksheets/_rels/sheet1.xml.rels');
        $zip->close();
        @unlink($tmp);
        $this->assertStringContainsString('File links', $workbook);
        preg_match_all('#/esitefolder/open/[0-9a-fA-F-]+#', $siteRels, $openLinks);
        $this->assertCount(2, array_unique($openLinks[0]));
        $this->assertStringContainsString('<v>1</v>', $sheet);
        $this->assertStringContainsString('<autoFilter', $sheet);
        $this->assertStringContainsString('<mergeCell', $sheet);
        $this->assertStringContainsString('state="frozen"', $sheet);
        $this->assertStringNotContainsString(' uploaded', $sheet);
        $this->assertStringContainsString('Sub-code TIT', $sheet);
        $this->assertStringContainsString('Sub-code LIS', $sheet);
        $this->assertStringContainsString('Sub-code', $links);
        $this->assertStringContainsString('/esitefolder/open/', $rels);
    }

    public function test_sites_migration_rolls_back_and_migrates_again(): void
    {
        tenancy()->initialize($this->testTenant);
        $this->assertTrue(Schema::hasTable('esf_sites'));

        $migration = require base_path('database/migrations/tenant/2026_12_09_110000_create_esf_sites_table.php');
        Schema::disableForeignKeyConstraints();
        try {
            $migration->down();
            $this->assertFalse(Schema::hasTable('esf_sites'));
            $migration->up();
        } finally {
            Schema::enableForeignKeyConstraints();
        }
        $this->assertTrue(Schema::hasTable('esf_sites'));
        $this->assertTrue(Schema::hasColumn('esf_sites', 'anchor_site_id'));
        $this->assertTrue(Schema::hasColumn('esf_sites', 'lessor_type'));

        tenancy()->end();
    }
}

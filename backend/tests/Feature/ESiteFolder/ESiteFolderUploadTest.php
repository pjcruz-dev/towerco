<?php

declare(strict_types=1);

namespace Tests\Feature\ESiteFolder;

use App\Core\Http\Middleware\EnsureActiveSession;
use App\Core\Http\Middleware\EnsureMfaVerified;
use App\Models\Tenant;
use App\Modules\ESiteFolder\Models\ESiteFolderFile;
use App\Modules\ESiteFolder\Models\ESiteFolderSetting;
use App\Modules\ESiteFolder\Models\ESiteFolderSiteRequirement;
use App\Modules\ESiteFolder\Support\ESiteFolderFileRules;
use App\Modules\ESiteFolder\Support\ESiteFolderRegisterCatalog;
use App\Modules\Identity\Models\TenantUser;
use App\Modules\Tenancy\Services\TenantRbacBaselineService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Stancl\Tenancy\Database\DatabaseManager;
use Stancl\Tenancy\Jobs\CreateDatabase;
use Stancl\Tenancy\Jobs\MigrateDatabase;
use Tests\Support\Concerns\InteractsWithInMemoryTenantApi;
use Tests\TestCase;

final class ESiteFolderUploadTest extends TestCase
{
    use InteractsWithInMemoryTenantApi;

    private string $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";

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
            'toweros.tenant_modules.enabled' => ['core', 'team_access', 'esitefolder'],
        ]);

        $this->bootInMemoryTenantApi();
        Storage::fake('esitefolder_general');
        Storage::fake('esitefolder_restricted');
    }

    public function test_upload_plan_requires_a_signed_in_manager(): void
    {
        $this->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/uploads/plan', [
                'files' => [['name' => 'UP-1_D08_20261210_v01.pdf']],
            ])
            ->assertUnauthorized();
    }

    public function test_upload_plan_accepts_a_site_and_code_without_a_date(): void
    {
        $created = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())->postJson('/api/v1/esitefolder/sites', [
            'anchor_site_id' => 'M1053',
            'region' => 'NCR',
            'mno' => 'GLOBE',
        ]);
        $created->assertCreated();
        $siteId = (string) $created->json('data.id');

        $plan = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/uploads/plan', [
                'files' => [
                    ['name' => 'M1053_D08_X-X-X.pdf'],
                    ['name' => 'M1053_D08.pdf'],
                    ['name' => 'M1053_D09_20261210_v01.pdf'],
                    ['name' => 'M1053_D26-TITLE_X-X-X.pdf'],
                    ['name' => 'M1053_D26.pdf'],
                    ['name' => 'checklist.pdf'],
                ],
            ]);

        $plan->assertOk()
            ->assertJsonPath('data.0.ready', true)
            ->assertJsonPath('data.0.site_id', $siteId)
            ->assertJsonPath('data.0.code', 'D08')
            ->assertJsonPath('data.0.sub_code', null)
            ->assertJsonPath('data.1.ready', false)
            ->assertJsonPath('data.1.reason', 'Another file in this drop uses the same site and document.')
            ->assertJsonPath('data.2.ready', true)
            ->assertJsonPath('data.2.code', 'D09')
            ->assertJsonPath('data.3.ready', true)
            ->assertJsonPath('data.3.code', 'D26')
            ->assertJsonPath('data.3.sub_code', 'TITLE')
            ->assertJsonPath('data.4.ready', false)
            ->assertJsonPath('data.4.reason', 'This document needs a sub-code in the file name.')
            ->assertJsonPath('data.5.reason', 'Name the PDF SITEID_D08.pdf or SITEID_D08_X-X-X.pdf. It is stored as SITEID_D08_YYYYMMDD_v01.pdf.');

        $this->storePdf($siteId, null, 'D08', null, $this->pdf)
            ->assertCreated()
            ->assertJsonPath('data.display_name', 'M1053_D08_'.now()->format('Ymd').'_v01.pdf');
    }

    public function test_a_pdf_is_versioned_on_the_esitefolder_disk_and_a_batch_file_stays_off_the_site(): void
    {
        $this->assertSame('local', config('filesystems.disks.esitefolder_general.driver'));
        $this->assertStringContainsString('esitefolder-general', (string) config('filesystems.disks.esitefolder_general.root'));
        $this->assertStringNotContainsString('tenant-files', (string) config('filesystems.disks.esitefolder_general.root'));

        $created = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())->postJson('/api/v1/esitefolder/sites', [
            'anchor_site_id' => 'UP-1',
            'region' => 'NCR',
            'mno' => 'GLOBE',
        ]);
        $created->assertCreated();
        $siteId = (string) $created->json('data.id');

        $plan = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/uploads/plan', [
                'files' => [
                    ['name' => 'UP-1_D08_20261210_v01.pdf'],
                    ['name' => 'UP-1_D09_20261210_v01.pdf'],
                    ['name' => 'UP-1_E01_20261210_v01.pdf'],
                    ['name' => 'notes.txt'],
                    ['name' => 'MISSING_D08_20261210_v01.pdf'],
                    ['name' => 'UP-1_D08_20261210_v02.pdf'],
                ],
            ]);
        $plan->assertOk()
            ->assertJsonPath('data.0.ready', true)
            ->assertJsonPath('data.0.site_id', $siteId)
            ->assertJsonPath('data.0.code', 'D08')
            ->assertJsonPath('data.1.ready', true)
            ->assertJsonPath('data.1.code', 'D09')
            ->assertJsonPath('data.2.ready', true)
            ->assertJsonPath('data.2.code', 'E01')
            ->assertJsonPath('data.3.ready', false)
            ->assertJsonPath('data.4.reason', 'No site uses this anchor ID.')
            ->assertJsonPath('data.5.ready', false);

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/uploads/plan', [
                'milestone' => 2,
                'files' => [['name' => 'UP-1_D33_20261210_v01.pdf']],
            ])
            ->assertOk()
            ->assertJsonPath('data.0.reason', 'That document is in another milestone.');

        $this->storePdf($siteId, null, 'D08', null, $this->pdf)
            ->assertCreated()
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.scan_state', 'not_configured');

        tenancy()->initialize($this->testTenant);
        ESiteFolderSiteRequirement::query()
            ->where('esf_site_id', $siteId)
            ->where('register_code', 'D08')
            ->update(['status' => ESiteFolderSiteRequirement::STATUS_REJECTED]);
        tenancy()->end();

        $this->storePdf($siteId, null, 'D08', null, $this->pdf)
            ->assertCreated()
            ->assertJsonPath('data.version', 2);

        $workspace = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites/'.$siteId.'/workspace');
        $workspace->assertOk();
        $d08 = collect($workspace->json('data.milestones'))
            ->flatMap(static fn (array $milestone): array => $milestone['documents'] ?? [])
            ->firstWhere('code', 'D08');
        $this->assertIsArray($d08);
        $this->assertSame('Test Admin', $d08['latest_file']['uploaded_by_name']);
        $this->assertSame(2, $d08['latest_file']['version']);
        $this->assertSame('Test Admin', $d08['previous_files'][0]['uploaded_by_name']);
        $this->assertSame(1, $d08['previous_files'][0]['version']);

        $this->storePdf($siteId, null, 'D09', null, $this->pdf)
            ->assertCreated()
            ->assertJsonPath('data.version', 1);

        $this->storePdf($siteId, null, 'E01', null, $this->pdf)
            ->assertCreated()
            ->assertJsonPath('data.display_name', 'UP-1_E01_'.now()->format('Ymd').'_v01.pdf');

        $this->storePdf($siteId, null, 'D01', null, $this->pdf)
            ->assertCreated()
            ->assertJsonPath('data.display_name', 'UP-1_D01_'.now()->format('Ymd').'_v01.pdf');

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/uploads', [
                'site_id' => $siteId,
                'code' => 'D01',
                'size_bytes' => strlen($this->pdf),
            ])
            ->assertCreated()
            ->assertJsonPath('data.version', 2);

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/uploads', [
                'site_id' => $siteId,
                'code' => 'R01',
                'size_bytes' => strlen($this->pdf),
            ])
            ->assertNotFound();

        $bad = 'not-a-pdf';
        $opened = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())->postJson('/api/v1/esitefolder/uploads', [
            'site_id' => $siteId,
            'code' => 'D11',
            'size_bytes' => strlen($bad),
        ]);
        $opened->assertCreated();
        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())->post('/api/v1/esitefolder/uploads/'.$opened->json('data.token'), [
            'file' => UploadedFile::fake()->createWithContent('nope.pdf', $bad),
        ])->assertUnprocessable()->assertJsonValidationErrors(['file']);

        $restricted = collect(ESiteFolderRegisterCatalog::items())->first(
            static fn (array $row): bool => $row['scope'] === 'site' && $row['library'] !== 'general' && $row['applies_to'] === 'All',
        );
        $this->assertIsArray($restricted);
        $tags = ESiteFolderFileRules::tags($restricted['sub_codes']);
        $this->storePdf($siteId, null, (string) $restricted['code'], $tags[0] ?? null, $this->pdf)->assertCreated();

        $blank = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())->postJson('/api/v1/esitefolder/batches', [
            'mno' => 'GLOBE',
        ]);
        $blank->assertCreated();
        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())->postJson('/api/v1/esitefolder/uploads', [
            'batch_id' => $blank->json('data.id'),
            'code' => 'D01',
            'size_bytes' => strlen($this->pdf),
        ])->assertUnprocessable()->assertJsonValidationErrors(['reference']);

        $batch = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())->postJson('/api/v1/esitefolder/batches', [
            'mno' => 'GLOBE',
            'reference' => 'BATCH-1',
        ]);
        $batch->assertCreated();
        $this->storePdf(null, (string) $batch->json('data.id'), 'D01', null, $this->pdf)
            ->assertCreated()
            ->assertJsonPath('data.display_name', 'BATCH-1_D01_'.now()->format('Ymd').'_v01.pdf');

        tenancy()->initialize($this->testTenant);
        $versions = ESiteFolderFile::query()->where('register_code', 'D08')->orderBy('version')->get();
        $this->assertCount(2, $versions);
        $this->assertSame(2, (int) $versions->last()->version);
        $this->assertStringContainsString((string) $this->testTenant->id, (string) $versions->first()->object_key);
        $this->assertStringContainsString('/esitefolder/sites/', (string) $versions->first()->object_key);
        $this->assertStringNotContainsString('/documents/', (string) $versions->first()->object_key);
        $this->assertSame('esitefolder_general', $versions->first()->disk);
        Storage::disk('esitefolder_general')->assertExists((string) $versions->first()->object_key);
        $this->assertSame(
            'esitefolder_restricted',
            ESiteFolderFile::query()->where('register_code', $restricted['code'])->value('disk'),
        );
        $siteD01 = ESiteFolderFile::query()->where('esf_site_id', $siteId)->where('register_code', 'D01')->first();
        $this->assertNotNull($siteD01);
        $this->assertStringContainsString('/esitefolder/sites/', (string) $siteD01->object_key);
        $this->assertSame(
            'uploaded',
            ESiteFolderSiteRequirement::query()->where('esf_site_id', $siteId)->where('register_code', 'D01')->value('status'),
        );
        $this->assertSame(
            'uploaded',
            ESiteFolderSiteRequirement::query()->where('esf_site_id', $siteId)->where('register_code', 'D08')->value('status'),
        );
        ESiteFolderSetting::query()->where('singleton', true)->update(['max_size_kb' => 1]);
        tenancy()->end();

        $workspace = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites/'.$siteId.'/workspace');
        $workspace->assertOk()->assertJsonPath('data.completion.verified', 0);
        $d08 = collect($workspace->json('data.milestones'))
            ->flatMap(static fn (array $milestone): array => $milestone['documents'])
            ->firstWhere('code', 'D08');
        $this->assertIsArray($d08);
        $this->assertSame(2, $d08['file_count']);
        $this->assertSame(2, $d08['latest_file']['version']);
        $this->assertSame('uploaded', $d08['status']);

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())->postJson('/api/v1/esitefolder/uploads', [
            'site_id' => $siteId,
            'code' => 'D12',
            'size_bytes' => 2048,
        ])->assertUnprocessable()->assertJsonValidationErrors(['size_bytes']);

        $fileId = (string) $versions->first()->id;
        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->get('/api/v1/esitefolder/files/'.$fileId)
            ->assertOk();

        $other = Tenant::withoutEvents(function (): Tenant {
            $tenant = Tenant::query()->create(['id' => (string) Str::uuid()]);
            $tenant->domains()->create(['domain' => 'upload-other.localhost']);

            return $tenant;
        });
        (new CreateDatabase($other))->handle(app(DatabaseManager::class));
        (new MigrateDatabase($other))->handle();
        tenancy()->initialize($other);
        app(TenantRbacBaselineService::class)->ensure();
        $otherAdmin = TenantUser::query()->create([
            'name' => 'Other Admin',
            'email' => 'admin@upload-other.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $otherAdmin->assignRole('tenant_admin');
        tenancy()->end();

        $this->actingAs($otherAdmin, 'sanctum')
            ->withHeaders(['X-Tenant-Id' => $other->id])
            ->get('/api/v1/esitefolder/files/'.$fileId)
            ->assertNotFound();
    }

    public function test_a_contributor_can_file_a_restricted_document_and_a_viewer_cannot(): void
    {
        $created = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())->postJson('/api/v1/esitefolder/sites', [
            'anchor_site_id' => 'REST-1',
            'region' => 'NCR',
            'mno' => 'GLOBE',
        ]);
        $created->assertCreated();
        $siteId = (string) $created->json('data.id');

        $restricted = collect(ESiteFolderRegisterCatalog::items())->first(
            static fn (array $row): bool => $row['scope'] === 'site' && $row['library'] !== 'general' && $row['applies_to'] === 'All',
        );
        $this->assertIsArray($restricted);
        $code = (string) $restricted['code'];
        $tags = ESiteFolderFileRules::tags($restricted['sub_codes']);
        $subCode = $tags[0] ?? null;

        tenancy()->initialize($this->testTenant);
        $contributor = TenantUser::query()->create([
            'name' => 'Contributor',
            'email' => 'upload-contributor@test.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $contributor->assignRole('esitefolder_contributor');
        $viewer = TenantUser::query()->create([
            'name' => 'Viewer',
            'email' => 'upload-restricted-viewer@test.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $viewer->assignRole('esitefolder_viewer');
        tenancy()->end();

        $this->actingAs($viewer, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/uploads', array_filter([
                'site_id' => $siteId,
                'code' => $code,
                'sub_code' => $subCode,
                'size_bytes' => strlen($this->pdf),
            ], static fn (mixed $value): bool => $value !== null))
            ->assertForbidden();

        $opened = $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/uploads', array_filter([
                'site_id' => $siteId,
                'code' => $code,
                'sub_code' => $subCode,
                'size_bytes' => strlen($this->pdf),
            ], static fn (mixed $value): bool => $value !== null));
        $opened->assertCreated()->assertJsonPath('data.mode', 'local');

        $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->post('/api/v1/esitefolder/uploads/'.$opened->json('data.token'), [
                'file' => UploadedFile::fake()->createWithContent('file.pdf', $this->pdf),
            ])
            ->assertCreated()
            ->assertJsonPath('data.register_code', $code);
    }

    public function test_upload_is_gated(): void
    {
        $this->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/uploads', [
                'site_id' => (string) Str::uuid(),
                'code' => 'D08',
                'size_bytes' => 10,
            ])
            ->assertUnauthorized();

        tenancy()->initialize($this->testTenant);
        $viewer = TenantUser::query()->create([
            'name' => 'Viewer',
            'email' => 'upload-viewer@test.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $viewer->assignRole('esitefolder_viewer');
        tenancy()->end();

        $this->actingAs($viewer, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/uploads', [
                'site_id' => (string) Str::uuid(),
                'code' => 'D08',
                'size_bytes' => 10,
            ])
            ->assertForbidden();
    }

    public function test_upload_is_forbidden_when_the_module_is_off(): void
    {
        if (! Schema::connection('central')->hasColumn('tenants', 'enabled_modules')) {
            Schema::connection('central')->table('tenants', function (Blueprint $table): void {
                $table->json('enabled_modules')->nullable();
            });
        }

        $this->testTenant->enabled_modules = ['core', 'team_access'];
        $this->testTenant->save();

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/uploads', [
                'site_id' => (string) Str::uuid(),
                'code' => 'D08',
                'size_bytes' => 10,
            ])
            ->assertForbidden();
    }

    public function test_file_tables_roll_back_and_migrate_again(): void
    {
        tenancy()->initialize($this->testTenant);
        $migration = require base_path('database/migrations/tenant/2026_12_09_140000_create_esf_files_tables.php');
        Schema::disableForeignKeyConstraints();
        try {
            $migration->down();
            $this->assertFalse(Schema::hasTable('esf_files'));
            $migration->up();
        } finally {
            Schema::enableForeignKeyConstraints();
        }
        $this->assertTrue(Schema::hasTable('esf_upload_intents'));
        $this->assertTrue(Schema::hasColumn('esf_files', 'object_key'));
        tenancy()->end();
    }

    public function test_removing_a_file_requires_a_signed_in_manager(): void
    {
        $this->withHeaders($this->tenantApiHeaders())
            ->deleteJson('/api/v1/esitefolder/sites/00000000-0000-7000-8000-000000000001/requirements/D08/file')
            ->assertUnauthorized();
    }

    public function test_the_latest_uploaded_file_can_be_removed_and_the_last_file_returns_the_document_to_pending(): void
    {
        tenancy()->initialize($this->testTenant);
        $viewer = TenantUser::query()->create([
            'name' => 'Remove Viewer',
            'email' => 'remove-viewer@test.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $viewer->assignRole('esitefolder_viewer');
        tenancy()->end();

        $created = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())->postJson('/api/v1/esitefolder/sites', [
            'anchor_site_id' => 'RM-1',
            'region' => 'NCR',
            'mno' => 'GLOBE',
        ]);
        $created->assertCreated();
        $siteId = (string) $created->json('data.id');

        $this->actingAs($viewer, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->deleteJson('/api/v1/esitefolder/sites/'.$siteId.'/requirements/D08/file')
            ->assertForbidden();

        $this->storePdf($siteId, null, 'D08', null, $this->pdf)->assertCreated();
        $this->storePdf($siteId, null, 'D08', null, $this->pdf)->assertCreated();

        tenancy()->initialize($this->testTenant);
        $latest = ESiteFolderFile::query()
            ->where('esf_site_id', $siteId)
            ->where('register_code', 'D08')
            ->orderByDesc('version')
            ->first();
        $this->assertNotNull($latest);
        $disk = (string) $latest->disk;
        $objectKey = (string) $latest->object_key;
        tenancy()->end();

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->deleteJson('/api/v1/esitefolder/sites/'.$siteId.'/requirements/D08/file')
            ->assertOk()
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.remaining', 1)
            ->assertJsonPath('data.status', 'uploaded');

        Storage::disk($disk)->assertMissing($objectKey);

        tenancy()->initialize($this->testTenant);
        $this->assertSame(1, ESiteFolderFile::query()->where('esf_site_id', $siteId)->where('register_code', 'D08')->count());
        $this->assertSame(
            ESiteFolderSiteRequirement::STATUS_UPLOADED,
            ESiteFolderSiteRequirement::query()->where('esf_site_id', $siteId)->where('register_code', 'D08')->value('status'),
        );
        tenancy()->end();

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->deleteJson('/api/v1/esitefolder/sites/'.$siteId.'/requirements/D08/file')
            ->assertOk()
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.remaining', 0)
            ->assertJsonPath('data.status', 'pending_upload');

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->deleteJson('/api/v1/esitefolder/sites/'.$siteId.'/requirements/D08/file')
            ->assertNotFound();

        $other = Tenant::withoutEvents(function (): Tenant {
            $tenant = Tenant::query()->create(['id' => (string) Str::uuid()]);
            $tenant->domains()->create(['domain' => 'remove-other.localhost']);

            return $tenant;
        });
        (new CreateDatabase($other))->handle(app(DatabaseManager::class));
        (new MigrateDatabase($other))->handle();

        tenancy()->initialize($other);
        app(TenantRbacBaselineService::class)->ensure();
        $otherAdmin = TenantUser::query()->create([
            'name' => 'Other Admin',
            'email' => 'admin@remove-other.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $otherAdmin->assignRole('tenant_admin');
        tenancy()->end();

        $this->actingAs($otherAdmin, 'sanctum')
            ->withHeaders(['X-Tenant-Id' => $other->id])
            ->deleteJson('/api/v1/esitefolder/sites/'.$siteId.'/requirements/D08/file')
            ->assertNotFound();
    }

    public function test_a_general_file_opens_as_a_pdf_without_signing_in(): void
    {
        $created = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())->postJson('/api/v1/esitefolder/sites', [
            'anchor_site_id' => 'PUB-1',
            'region' => 'NCR',
            'mno' => 'GLOBE',
        ]);
        $created->assertCreated();
        $siteId = (string) $created->json('data.id');

        $stored = $this->storePdf($siteId, null, 'D08', null, $this->pdf);
        $stored->assertCreated();
        $fileId = (string) $stored->json('data.id');

        $open = $this->withHeaders($this->tenantApiHeaders())
            ->get('/api/v1/public/esitefolder/files/'.$fileId);
        $open->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $open->headers->get('content-type'));
        ob_start();
        $open->sendContent();
        $body = ob_get_clean();
        $this->assertIsString($body);
        $this->assertStringStartsWith('%PDF', $body);

        $restricted = collect(ESiteFolderRegisterCatalog::items())->first(
            static fn (array $row): bool => $row['scope'] === 'site' && $row['library'] !== 'general' && $row['applies_to'] === 'All',
        );
        $this->assertIsArray($restricted);
        $tags = ESiteFolderFileRules::tags($restricted['sub_codes']);
        $hidden = $this->storePdf($siteId, null, (string) $restricted['code'], $tags[0] ?? null, $this->pdf);
        $hidden->assertCreated();

        $this->withHeaders($this->tenantApiHeaders())
            ->get('/api/v1/public/esitefolder/files/'.$hidden->json('data.id'))
            ->assertNotFound();
    }

    private function storePdf(?string $siteId, ?string $batchId, string $code, ?string $subCode, string $bytes): TestResponse
    {
        $opened = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())->postJson('/api/v1/esitefolder/uploads', array_filter([
            'site_id' => $siteId,
            'batch_id' => $batchId,
            'code' => $code,
            'sub_code' => $subCode,
            'size_bytes' => strlen($bytes),
        ], static fn (mixed $value): bool => $value !== null));
        $opened->assertCreated()->assertJsonPath('data.mode', 'local');

        return $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())->post('/api/v1/esitefolder/uploads/'.$opened->json('data.token'), [
            'file' => UploadedFile::fake()->createWithContent('file.pdf', $bytes),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\ESiteFolder;

use App\Core\Http\Middleware\EnsureActiveSession;
use App\Core\Http\Middleware\EnsureMfaVerified;
use App\Models\Tenant;
use App\Modules\ESiteFolder\Models\ESiteFolderFile;
use App\Modules\ESiteFolder\Models\ESiteFolderSite;
use App\Modules\Identity\Models\TenantUser;
use App\Modules\Tenancy\Services\TenantRbacBaselineService;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\DatabaseManager;
use Stancl\Tenancy\Jobs\CreateDatabase;
use Stancl\Tenancy\Jobs\MigrateDatabase;
use Tests\Support\Concerns\InteractsWithInMemoryTenantApi;
use Tests\TestCase;

final class ESiteFolderReportTest extends TestCase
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
            'toweros.tenant_modules.enabled' => ['core', 'team_access', 'esitefolder'],
        ]);

        $this->bootInMemoryTenantApi();
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00:00', 'Asia/Manila'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_report_requires_a_signed_in_user(): void
    {
        $this->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/reports')
            ->assertUnauthorized();

        $this->withHeaders($this->tenantApiHeaders())
            ->get('/api/v1/esitefolder/reports/export')
            ->assertUnauthorized();
    }

    public function test_report_is_forbidden_without_site_access(): void
    {
        tenancy()->initialize($this->testTenant);
        $user = TenantUser::query()->create([
            'name' => 'No Sites',
            'email' => 'no.sites@test.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        tenancy()->end();

        $this->actingAs($user, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/reports')
            ->assertForbidden();

        $this->actingAs($user, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->get('/api/v1/esitefolder/reports/export')
            ->assertForbidden();
    }

    public function test_report_rejects_a_bad_period_and_a_backwards_range(): void
    {
        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/reports?period=4')
            ->assertUnprocessable();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/reports?uploaded_from=2026-12-21&uploaded_to=2026-12-01')
            ->assertUnprocessable();
    }

    public function test_report_counts_uploads_by_manila_day(): void
    {
        $siteId = $this->seedUploads();
        $viewer = $this->viewer();

        $response = $this->actingAs($viewer, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/reports?period=30');

        $response->assertOk()
            ->assertJsonPath('data.timezone', 'Asia/Manila')
            ->assertJsonPath('data.from', '2026-11-22')
            ->assertJsonPath('data.to', '2026-12-21')
            ->assertJsonPath('data.counts.today', 1)
            ->assertJsonPath('data.counts.days_7', 1)
            ->assertJsonPath('data.counts.days_30', 1)
            ->assertJsonPath('data.counts.period', 1)
            ->assertJsonPath('data.days.0.date', '2026-12-21')
            ->assertJsonPath('data.days.0.uploads', 1)
            ->assertJsonPath('data.days.1.date', '2026-12-20')
            ->assertJsonPath('data.days.1.uploads', 0)
            ->assertJsonPath('data.recent.0.site_id', $siteId)
            ->assertJsonPath('data.recent.0.file_name', 'today.pdf')
            ->assertJsonPath('data.recent.0.uploaded_at', '2026-12-21T00:30:00+08:00');

        $this->actingAs($viewer, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/reports?uploaded_from=2026-12-21&uploaded_to=2026-12-21')
            ->assertOk()
            ->assertJsonPath('data.counts.period', 1)
            ->assertJsonPath('data.days.0.date', '2026-12-21')
            ->assertJsonPath('data.days.0.uploads', 1);

        $this->assertCount(30, $response->json('data.days'));

        $week = $this->actingAs($viewer, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/reports?period=7');

        $week->assertOk()
            ->assertJsonPath('data.counts.period', 1)
            ->assertJsonPath('data.from', '2026-12-15');
        $this->assertCount(7, $week->json('data.days'));

        $export = $this->actingAs($viewer, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->get('/api/v1/esitefolder/reports/export?period=7');

        $export->assertOk();
        $csv = $export->streamedContent();
        $this->assertStringContainsString('Date,Uploads,Sites,People', $csv);
        $this->assertStringContainsString('2026-12-21,1,1,1', $csv);
        $this->assertStringNotContainsString('older.pdf', $csv);
    }

    public function test_viewer_does_not_see_restricted_uploads(): void
    {
        $this->seedUploads();
        $viewer = $this->viewer();

        $this->actingAs($viewer, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/reports?period=1')
            ->assertOk()
            ->assertJsonPath('data.counts.today', 1)
            ->assertJsonPath('data.recent.0.file_name', 'today.pdf');

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/reports?period=1')
            ->assertOk()
            ->assertJsonPath('data.counts.today', 2);
    }

    public function test_region_filter_and_other_tenant_stay_separate(): void
    {
        $this->seedUploads();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/reports?period=30&region=VIS')
            ->assertOk()
            ->assertJsonPath('data.counts.period', 0)
            ->assertJsonPath('data.counts.today', 0);

        $other = Tenant::withoutEvents(function (): Tenant {
            $tenant = Tenant::query()->create(['id' => (string) Str::uuid()]);
            $tenant->domains()->create(['domain' => 'other-report.localhost']);

            return $tenant;
        });
        (new CreateDatabase($other))->handle(app(DatabaseManager::class));
        (new MigrateDatabase($other))->handle();

        tenancy()->initialize($other);
        app(TenantRbacBaselineService::class)->ensure();
        $otherAdmin = TenantUser::query()->create([
            'name' => 'Other Admin',
            'email' => 'admin@other-report.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $otherAdmin->assignRole('tenant_admin');
        tenancy()->end();

        $this->actingAs($otherAdmin, 'sanctum')
            ->withHeaders(['X-Tenant-Id' => $other->id])
            ->getJson('/api/v1/esitefolder/reports?period=30')
            ->assertOk()
            ->assertJsonPath('data.counts.today', 0)
            ->assertJsonPath('data.counts.days_30', 0)
            ->assertJsonPath('data.recent', []);

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/reports?period=30')
            ->assertOk()
            ->assertJsonPath('data.counts.today', 2);
    }

    private function viewer(): TenantUser
    {
        tenancy()->initialize($this->testTenant);
        $viewer = TenantUser::query()->create([
            'name' => 'Viewer',
            'email' => 'report-viewer@test.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $viewer->assignRole('esitefolder_viewer');
        tenancy()->end();

        return $viewer;
    }

    private function seedUploads(): string
    {
        tenancy()->initialize($this->testTenant);

        $site = ESiteFolderSite::query()->create([
            'anchor_site_id' => 'M1053',
            'mno' => 'GLOBE',
            'region' => 'NCR',
            'status' => 'WIP',
        ]);

        $this->file($site->id, 'older.pdf', 'D08', '2026-11-01 12:00:00', false, 1);
        $this->file($site->id, 'week.pdf', 'D08', '2026-12-14 12:00:00', false, 2);
        $this->file($site->id, 'yesterday.pdf', 'D08', '2026-12-20 23:30:00', false, 3);
        $this->file($site->id, 'today.pdf', 'D08', '2026-12-21 00:30:00', false, 4);
        $this->file($site->id, 'secret.pdf', 'D09', '2026-12-21 09:00:00', true, 1);

        tenancy()->end();

        return (string) $site->id;
    }

    private function file(string $siteId, string $name, string $code, string $manilaTime, bool $restricted, int $version = 1): void
    {
        $file = ESiteFolderFile::query()->create([
            'esf_site_id' => $siteId,
            'register_code' => $code,
            'version' => $version,
            'display_name' => $name,
            'disk' => $restricted
                ? (string) config('toweros.esitefolder.restricted_disk')
                : (string) config('toweros.esitefolder.general_disk'),
            'object_key' => 'reports/'.$name,
            'mime' => 'application/pdf',
            'size_bytes' => 12,
            'scan_state' => ESiteFolderFile::SCAN_NOT_CONFIGURED,
            'uploaded_by' => $this->testTenantAdmin->id,
        ]);

        ESiteFolderFile::query()->whereKey($file->id)->update([
            'created_at' => Carbon::parse($manilaTime, 'Asia/Manila')->utc()->format('Y-m-d H:i:s'),
            'updated_at' => Carbon::parse($manilaTime, 'Asia/Manila')->utc()->format('Y-m-d H:i:s'),
        ]);
    }
}

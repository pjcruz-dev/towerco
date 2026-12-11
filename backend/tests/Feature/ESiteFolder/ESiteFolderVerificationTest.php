<?php

declare(strict_types=1);

namespace Tests\Feature\ESiteFolder;

use App\Core\Http\Middleware\EnsureActiveSession;
use App\Core\Http\Middleware\EnsureMfaVerified;
use App\Models\Tenant;
use App\Modules\AdminOne\Models\TenantRole;
use App\Modules\ESiteFolder\Models\ESiteFolderRegisterItem;
use App\Modules\ESiteFolder\Models\ESiteFolderRemark;
use App\Modules\ESiteFolder\Models\ESiteFolderSiteRequirement;
use App\Modules\Identity\Models\TenantUser;
use App\Modules\Tenancy\Services\TenantRbacBaselineService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\PermissionRegistrar;
use Stancl\Tenancy\Database\DatabaseManager;
use Stancl\Tenancy\Jobs\CreateDatabase;
use Stancl\Tenancy\Jobs\MigrateDatabase;
use Tests\Support\Concerns\InteractsWithInMemoryTenantApi;
use Tests\TestCase;

final class ESiteFolderVerificationTest extends TestCase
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

    public function test_submit_verify_and_reject_follow_the_register_verifier(): void
    {
        $created = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())->postJson('/api/v1/esitefolder/sites', [
            'anchor_site_id' => 'VF-1',
            'region' => 'NCR',
            'mno' => 'GLOBE',
        ]);
        $created->assertCreated();
        $siteId = (string) $created->json('data.id');

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->get('/api/v1/esitefolder/sites/'.$siteId.'/requirements/D08/preview')
            ->assertNotFound();

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$siteId.'/requirements/D08/submit')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$siteId.'/requirements/D09/submit')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$siteId.'/requirements/D01/submit')
            ->assertNotFound();

        $this->storePdf($siteId, 'D08')->assertCreated();

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->get('/api/v1/esitefolder/sites/'.$siteId.'/requirements/D08/preview')
            ->assertOk();

        tenancy()->initialize($this->testTenant);
        $item = ESiteFolderRegisterItem::query()->where('code', 'D08')->first();
        $this->assertNotNull($item);
        $roleName = trim((string) $item->verified_by_role);
        $this->assertNotSame('', $roleName);
        $library = (string) $item->library;
        $bare = ESiteFolderRegisterItem::query()
            ->where('scope', 'site')
            ->where('applies_to', 'All')
            ->where('code', '!=', 'D08')
            ->orderBy('sort_order')
            ->value('code');
        $this->assertIsString($bare);
        ESiteFolderSiteRequirement::query()
            ->where('esf_site_id', $siteId)
            ->where('register_code', $bare)
            ->update(['status' => ESiteFolderSiteRequirement::STATUS_UPLOADED]);
        tenancy()->end();

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$siteId.'/requirements/'.$bare.'/submit')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);

        $filed = $this->workspace($siteId)->assertOk();
        $filedD08 = collect($filed->json('data.milestones'))
            ->flatMap(static fn (array $milestone): array => $milestone['documents'])
            ->firstWhere('code', 'D08');
        $this->assertIsArray($filedD08);
        $this->assertSame('uploaded', $filedD08['status']);

        tenancy()->initialize($this->testTenant);
        ESiteFolderSiteRequirement::query()
            ->where('esf_site_id', $siteId)
            ->where('register_code', 'D08')
            ->update(['status' => ESiteFolderSiteRequirement::STATUS_PENDING_VERIFICATION]);
        tenancy()->end();

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$siteId.'/requirements/D08/submit')
            ->assertUnprocessable();

        $this->workspace($siteId)->assertOk()->assertJsonPath('data.completion.verified', 0);

        $queue = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/verification');
        $queue->assertOk();
        $this->assertContains('D08', collect($queue->json('data'))->pluck('code')->all());
        $this->assertGreaterThanOrEqual(1, $queue->json('meta.total'));
        $opposite = str_starts_with($library, 'restricted') ? 'general' : 'restricted';
        $filtered = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/verification?library='.$opposite);
        $filtered->assertOk();
        $this->assertNotContains('D08', collect($filtered->json('data'))->pluck('code')->all());

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$siteId.'/requirements/D08/verify')
            ->assertForbidden();

        tenancy()->initialize($this->testTenant);
        $this->assertSame(
            'pending_verification',
            ESiteFolderSiteRequirement::query()->where('esf_site_id', $siteId)->where('register_code', 'D08')->value('status'),
        );
        $role = TenantRole::query()->firstOrCreate([
            'name' => $roleName,
            'guard_name' => 'sanctum',
        ]);
        $role->givePermissionTo('esitefolder:documents:verify');
        $verifier = TenantUser::query()->create([
            'name' => 'Register Verifier',
            'email' => 'verifier@test.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $verifier->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        tenancy()->end();

        $this->actingAs($verifier, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$siteId.'/requirements/D08/reject', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);

        $this->actingAs($verifier, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$siteId.'/requirements/D08/reject', ['reason' => '   '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);

        $this->actingAs($verifier, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$siteId.'/requirements/D08/reject', [
                'reason' => 'Scan is unreadable.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        tenancy()->initialize($this->testTenant);
        $this->assertSame(
            'Scan is unreadable.',
            ESiteFolderRemark::query()->where('esf_site_id', $siteId)->where('register_code', 'D08')->value('body'),
        );
        tenancy()->end();

        $this->workspace($siteId)->assertOk()->assertJsonPath('data.completion.verified', 0);

        $this->storePdf($siteId, 'D08')->assertCreated();
        tenancy()->initialize($this->testTenant);
        ESiteFolderSiteRequirement::query()
            ->where('esf_site_id', $siteId)
            ->where('register_code', 'D08')
            ->update(['status' => ESiteFolderSiteRequirement::STATUS_PENDING_VERIFICATION]);
        tenancy()->end();

        $this->actingAs($verifier, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$siteId.'/requirements/D08/verify')
            ->assertOk()
            ->assertJsonPath('data.status', 'verified');

        $verified = $this->workspace($siteId);
        $verified->assertOk();
        $this->assertSame(1, $verified->json('data.completion.verified'));
        $this->assertGreaterThan(0, $verified->json('data.completion.percent'));
        $d08 = collect($verified->json('data.milestones'))
            ->flatMap(static fn (array $milestone): array => $milestone['documents'])
            ->firstWhere('code', 'D08');
        $this->assertIsArray($d08);
        $this->assertSame('verified', $d08['status']);
        $this->assertSame($roleName, $d08['verified_by_role']);

        $this->actingAs($verifier, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$siteId.'/requirements/D08/verify')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);

        $after = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/verification');
        $after->assertOk();
        $this->assertNotContains('D08', collect($after->json('data'))->pluck('code')->all());

        $other = Tenant::withoutEvents(function (): Tenant {
            $tenant = Tenant::query()->create(['id' => (string) Str::uuid()]);
            $tenant->domains()->create(['domain' => 'verify-other.localhost']);

            return $tenant;
        });
        (new CreateDatabase($other))->handle(app(DatabaseManager::class));
        (new MigrateDatabase($other))->handle();
        tenancy()->initialize($other);
        app(TenantRbacBaselineService::class)->ensure();
        $otherAdmin = TenantUser::query()->create([
            'name' => 'Other Admin',
            'email' => 'admin@verify-other.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $otherAdmin->assignRole('tenant_admin');
        tenancy()->end();

        $this->actingAs($otherAdmin, 'sanctum')
            ->withHeaders(['X-Tenant-Id' => $other->id])
            ->postJson('/api/v1/esitefolder/sites/'.$siteId.'/requirements/D08/verify')
            ->assertNotFound();
    }

    public function test_verification_is_gated(): void
    {
        $this->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/verification')
            ->assertUnauthorized();

        tenancy()->initialize($this->testTenant);
        $viewer = TenantUser::query()->create([
            'name' => 'Viewer',
            'email' => 'verify-viewer@test.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $viewer->assignRole('esitefolder_viewer');
        tenancy()->end();

        $this->actingAs($viewer, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.Str::uuid().'/requirements/D08/verify')
            ->assertForbidden();
    }

    public function test_verification_is_forbidden_when_the_module_is_off(): void
    {
        if (! Schema::connection('central')->hasColumn('tenants', 'enabled_modules')) {
            Schema::connection('central')->table('tenants', function (Blueprint $table): void {
                $table->json('enabled_modules')->nullable();
            });
        }

        $this->testTenant->enabled_modules = ['core', 'team_access'];
        $this->testTenant->save();

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/verification')
            ->assertForbidden();
    }

    private function workspace(string $siteId): TestResponse
    {
        return $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites/'.$siteId.'/workspace');
    }

    private function storePdf(string $siteId, string $code): TestResponse
    {
        $opened = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())->postJson('/api/v1/esitefolder/uploads', [
            'site_id' => $siteId,
            'code' => $code,
            'size_bytes' => strlen($this->pdf),
        ]);
        $opened->assertCreated();

        return $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())->post('/api/v1/esitefolder/uploads/'.$opened->json('data.token'), [
            'file' => UploadedFile::fake()->createWithContent('file.pdf', $this->pdf),
        ]);
    }
}

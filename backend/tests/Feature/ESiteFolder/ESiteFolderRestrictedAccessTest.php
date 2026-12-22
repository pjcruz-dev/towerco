<?php

declare(strict_types=1);

namespace Tests\Feature\ESiteFolder;

use App\Core\Http\Middleware\EnsureActiveSession;
use App\Core\Http\Middleware\EnsureMfaVerified;
use App\Models\Tenant;
use App\Modules\AdminOne\Models\TenantRole;
use App\Modules\ESiteFolder\Models\ESiteFolderFile;
use App\Modules\ESiteFolder\Models\ESiteFolderRestrictedAccessRequest;
use App\Modules\ESiteFolder\Notifications\ESiteFolderRestrictedAccessMail;
use App\Modules\ESiteFolder\Support\ESiteFolderFileRules;
use App\Modules\ESiteFolder\Support\ESiteFolderRegisterCatalog;
use App\Modules\Identity\Models\TenantUser;
use App\Modules\Tenancy\Services\TenantRbacBaselineService;
use App\Modules\Workspace\Models\TenantActivityLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\DatabaseManager;
use Stancl\Tenancy\Jobs\CreateDatabase;
use Stancl\Tenancy\Jobs\MigrateDatabase;
use Tests\Support\Concerns\InteractsWithInMemoryTenantApi;
use Tests\TestCase;

final class ESiteFolderRestrictedAccessTest extends TestCase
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
        Notification::fake();
    }

    public function test_restricted_file_needs_a_three_day_grant_before_download(): void
    {
        [$siteId, $fileId, $contributor, $approver, $code] = $this->filedRestrictedSite();

        $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->get('/api/v1/esitefolder/files/'.$fileId)
            ->assertForbidden();

        $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/files/'.$fileId.'/access')
            ->assertOk()
            ->assertJsonPath('data.restricted', true)
            ->assertJsonPath('data.can_open', false)
            ->assertJsonPath('data.register_code', $code)
            ->assertJsonPath('data.status', 'none');

        $requested = $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$siteId.'/restricted-access', [
                'code' => $code,
                'reason' => 'Need the title for closing.',
            ]);
        $requested->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.register_code', $code);
        $requestId = (string) $requested->json('data.id');

        Notification::assertSentTo($approver, ESiteFolderRestrictedAccessMail::class);

        $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$siteId.'/restricted-access', ['code' => $code])
            ->assertUnprocessable();

        $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/restricted-access')
            ->assertForbidden();

        $queue = $this->actingAs($approver, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/restricted-access');
        $queue->assertOk()->assertJsonPath('data.0.id', $requestId)->assertJsonPath('data.0.register_code', $code);

        $this->actingAs($approver, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->get('/api/v1/esitefolder/files/'.$fileId)
            ->assertOk();

        $approved = $this->actingAs($approver, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/restricted-access/'.$requestId.'/approve');
        $approved->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertNotNull($approved->json('data.expires_at'));

        Notification::assertSentTo($contributor, ESiteFolderRestrictedAccessMail::class);

        $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->get('/api/v1/esitefolder/files/'.$fileId)
            ->assertOk();

        tenancy()->initialize($this->testTenant);
        $grant = ESiteFolderRestrictedAccessRequest::query()->findOrFail($requestId);
        $this->assertTrue($grant->expires_at?->greaterThan(now()->addDays(2)));
        $this->assertTrue($grant->expires_at?->lessThanOrEqualTo(now()->addDays(3)->addMinute()));
        $this->assertTrue(
            TenantActivityLog::query()
                ->where('module', 'esitefolder')
                ->where('action', 'restricted_access.approved')
                ->exists(),
        );
        $grant->update(['expires_at' => now()->subMinute()]);
        tenancy()->end();

        $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->get('/api/v1/esitefolder/files/'.$fileId)
            ->assertForbidden();
    }

    public function test_a_denied_request_keeps_the_file_closed_and_a_viewer_can_ask_again(): void
    {
        [$siteId, $fileId, $contributor, $approver, $code] = $this->filedRestrictedSite();

        $requested = $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$siteId.'/restricted-access', ['code' => $code]);
        $requested->assertCreated();

        $this->actingAs($approver, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/restricted-access/'.$requested->json('data.id').'/deny')
            ->assertOk()
            ->assertJsonPath('data.status', 'denied');

        Notification::assertSentTo($contributor, ESiteFolderRestrictedAccessMail::class);

        $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->get('/api/v1/esitefolder/files/'.$fileId)
            ->assertForbidden();

        $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$siteId.'/restricted-access', ['code' => $code])
            ->assertCreated();
    }

    public function test_approving_one_code_does_not_open_another_restricted_code(): void
    {
        [$siteId, $fileId, $contributor, $approver, $code] = $this->filedRestrictedSite();
        $otherCode = $code === 'D26' ? 'D14' : 'D26';
        $otherFileId = $this->fileRestrictedCode($siteId, $contributor, $otherCode);

        $requested = $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$siteId.'/restricted-access', ['code' => $code]);
        $requested->assertCreated();

        $this->actingAs($approver, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/restricted-access/'.$requested->json('data.id').'/approve')
            ->assertOk();

        $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->get('/api/v1/esitefolder/files/'.$fileId)
            ->assertOk();
        $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->get('/api/v1/esitefolder/files/'.$otherFileId)
            ->assertForbidden();
        $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/files/'.$otherFileId.'/access')
            ->assertOk()
            ->assertJsonPath('data.can_open', false)
            ->assertJsonPath('data.register_code', $otherCode);
    }

    public function test_restricted_access_endpoints_are_gated_and_tenant_scoped(): void
    {
        [$siteId, $fileId, $contributor, , $code] = $this->filedRestrictedSite();

        auth()->forgetGuards();

        $this->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$siteId.'/restricted-access', ['code' => $code])
            ->assertUnauthorized();
        $this->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/restricted-access')
            ->assertUnauthorized();
        $this->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/files/'.$fileId.'/access')
            ->assertUnauthorized();

        $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/restricted-access/'.(string) Str::uuid().'/approve')
            ->assertForbidden();

        $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$siteId.'/restricted-access')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);
        $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$siteId.'/restricted-access', [
                'code' => $code,
                'reason' => str_repeat('a', 501),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);
        $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/sites/'.$siteId.'/restricted-access', [
                'code' => 'D01',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);

        $other = Tenant::withoutEvents(function (): Tenant {
            $tenant = Tenant::query()->create(['id' => (string) Str::uuid()]);
            $tenant->domains()->create(['domain' => 'restricted-other.localhost']);

            return $tenant;
        });
        (new CreateDatabase($other))->handle(app(DatabaseManager::class));
        (new MigrateDatabase($other))->handle();
        tenancy()->initialize($other);
        app(TenantRbacBaselineService::class)->ensure();
        $otherAdmin = TenantUser::query()->create([
            'name' => 'Other Admin',
            'email' => 'admin@restricted-other.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $otherAdmin->assignRole('tenant_admin');
        tenancy()->end();

        $this->actingAs($otherAdmin, 'sanctum')
            ->withHeaders(['X-Tenant-Id' => $other->id])
            ->getJson('/api/v1/esitefolder/files/'.$fileId.'/access')
            ->assertNotFound();
        $this->actingAs($otherAdmin, 'sanctum')
            ->withHeaders(['X-Tenant-Id' => $other->id])
            ->postJson('/api/v1/esitefolder/sites/'.$siteId.'/restricted-access', ['code' => $code])
            ->assertNotFound();
    }

    public function test_the_approver_role_is_seeded_and_the_table_rolls_back(): void
    {
        tenancy()->initialize($this->testTenant);
        app(TenantRbacBaselineService::class)->ensure();
        $role = TenantRole::query()->where('name', 'esitefolder_restricted_approver')->firstOrFail();
        $names = $role->permissions()->pluck('name')->all();
        $this->assertContains('esitefolder:restricted:approve', $names);
        $this->assertContains('esitefolder:sites:view', $names);
        $this->assertNotContains('esitefolder:sites:manage', $names);

        $codeMigration = require base_path('database/migrations/tenant/2026_12_22_170000_add_register_code_to_esf_restricted_access_requests.php');
        $migration = require base_path('database/migrations/tenant/2026_12_22_160000_create_esf_restricted_access_requests_table.php');
        $codeMigration->down();
        $this->assertFalse(Schema::hasColumn('esf_restricted_access_requests', 'register_code'));
        $codeMigration->up();
        $this->assertTrue(Schema::hasColumn('esf_restricted_access_requests', 'register_code'));
        $migration->down();
        $this->assertFalse(Schema::hasTable('esf_restricted_access_requests'));
        $migration->up();
        $codeMigration->up();
        $this->assertTrue(Schema::hasTable('esf_restricted_access_requests'));
        $this->assertTrue(Schema::hasColumn('esf_restricted_access_requests', 'register_code'));
        tenancy()->end();
    }

    /**
     * @return array{0: string, 1: string, 2: TenantUser, 3: TenantUser, 4: string}
     */
    private function filedRestrictedSite(): array
    {
        $created = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())->postJson('/api/v1/esitefolder/sites', [
            'anchor_site_id' => 'ACC-1',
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
        app(TenantRbacBaselineService::class)->ensure();
        $contributor = TenantUser::query()->create([
            'name' => 'Contributor',
            'email' => 'access-contributor@test.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $contributor->assignRole('esitefolder_contributor');
        $approver = TenantUser::query()->create([
            'name' => 'Approver',
            'email' => 'access-approver@test.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $approver->assignRole('esitefolder_restricted_approver');
        tenancy()->end();

        $opened = $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/uploads', array_filter([
                'site_id' => $siteId,
                'code' => $code,
                'sub_code' => $subCode,
                'size_bytes' => strlen($this->pdf),
            ], static fn (mixed $value): bool => $value !== null));
        $opened->assertCreated();

        $stored = $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->post('/api/v1/esitefolder/uploads/'.$opened->json('data.token'), [
                'file' => UploadedFile::fake()->createWithContent('file.pdf', $this->pdf),
            ]);
        $stored->assertCreated();

        tenancy()->initialize($this->testTenant);
        $fileId = (string) ESiteFolderFile::query()->where('esf_site_id', $siteId)->where('register_code', $code)->value('id');
        tenancy()->end();
        $this->assertNotSame('', $fileId);

        return [$siteId, $fileId, $contributor, $approver, $code];
    }

    private function fileRestrictedCode(string $siteId, TenantUser $contributor, string $code): string
    {
        $item = collect(ESiteFolderRegisterCatalog::items())->first(
            static fn (array $row): bool => $row['code'] === $code,
        );
        $this->assertIsArray($item);
        $tags = ESiteFolderFileRules::tags($item['sub_codes']);
        $subCode = $tags[0] ?? null;

        $opened = $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/uploads', array_filter([
                'site_id' => $siteId,
                'code' => $code,
                'sub_code' => $subCode,
                'size_bytes' => strlen($this->pdf),
            ], static fn (mixed $value): bool => $value !== null));
        $opened->assertCreated();

        $stored = $this->actingAs($contributor, 'sanctum')->withHeaders($this->tenantApiHeaders())
            ->post('/api/v1/esitefolder/uploads/'.$opened->json('data.token'), [
                'file' => UploadedFile::fake()->createWithContent('file.pdf', $this->pdf),
            ]);
        $stored->assertCreated();

        tenancy()->initialize($this->testTenant);
        $fileId = (string) ESiteFolderFile::query()->where('esf_site_id', $siteId)->where('register_code', $code)->value('id');
        tenancy()->end();
        $this->assertNotSame('', $fileId);

        return $fileId;
    }
}

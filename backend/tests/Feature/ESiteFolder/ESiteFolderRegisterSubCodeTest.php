<?php

declare(strict_types=1);

namespace Tests\Feature\ESiteFolder;

use App\Core\Http\Middleware\EnsureActiveSession;
use App\Core\Http\Middleware\EnsureMfaVerified;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\Concerns\InteractsWithInMemoryTenantApi;
use Tests\TestCase;

final class ESiteFolderRegisterSubCodeTest extends TestCase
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

    public function test_renaming_a_sub_code_updates_stored_files_and_removing_one_leaves_them(): void
    {
        $created = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())->postJson('/api/v1/esitefolder/sites', [
            'anchor_site_id' => 'SUB-REN',
            'region' => 'NCR',
            'mno' => 'GLOBE',
        ]);
        $created->assertCreated();
        $siteId = (string) $created->json('data.id');

        $added = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/register', [
                'code' => 'D92',
                'name' => 'Sub-code sample',
                'gate' => 'G2',
                'milestone' => 5,
                'applies_to' => 'All',
                'library' => 'general',
                'sub_codes' => [
                    ['tag' => 'plan', 'proposed' => false],
                    ['tag' => 'doh', 'proposed' => true],
                ],
            ]);
        $added->assertCreated()
            ->assertJsonPath('data.sub_codes', 'PLAN, proposed: DOH')
            ->assertJsonPath('data.subcodes_proposed', true);
        $registerId = (string) $added->json('data.id');

        $date = now()->format('Ymd');
        $this->storePdf($siteId, 'D92', 'PLAN')
            ->assertCreated()
            ->assertJsonPath('data.display_name', 'SUB-REN_D92-PLAN_'.$date.'_v01.pdf');

        $fields = [
            'name' => 'Sub-code sample',
            'gate' => 'G2',
            'milestone' => 5,
            'applies_to' => 'All',
            'library' => 'general',
        ];

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->patchJson('/api/v1/esitefolder/register/'.$registerId, [
                ...$fields,
                'sub_codes' => [
                    ['tag' => 'PLANNING', 'proposed' => false, 'from' => 'PLAN'],
                    ['tag' => 'DOH', 'proposed' => true, 'from' => 'DOH'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.sub_codes', 'PLANNING, proposed: DOH');

        $renamed = $this->document($siteId);
        $this->assertSame('PLANNING', $renamed['latest_file']['sub_code']);
        $this->assertSame('SUB-REN_D92-PLANNING_'.$date.'_v01.pdf', $renamed['latest_file']['display_name']);

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->patchJson('/api/v1/esitefolder/register/'.$registerId, [
                ...$fields,
                'sub_codes' => [
                    ['tag' => 'DOH', 'proposed' => true, 'from' => 'DOH'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.sub_codes', 'proposed: DOH');

        $kept = $this->document($siteId);
        $this->assertSame('PLANNING', $kept['latest_file']['sub_code']);
        $this->assertSame('SUB-REN_D92-PLANNING_'.$date.'_v01.pdf', $kept['latest_file']['display_name']);

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->patchJson('/api/v1/esitefolder/register/'.$registerId, [
                ...$fields,
                'sub_codes' => [
                    ['tag' => 'PLANNING', 'proposed' => false, 'from' => 'DOH'],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sub_codes']);
    }

    public function test_remove_deletes_only_the_chosen_sub_code(): void
    {
        $created = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())->postJson('/api/v1/esitefolder/sites', [
            'anchor_site_id' => 'SUB-RM',
            'region' => 'NCR',
            'mno' => 'GLOBE',
        ]);
        $created->assertCreated();
        $siteId = (string) $created->json('data.id');

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/esitefolder/register', [
                'code' => 'D94',
                'name' => 'Removable sub-code',
                'gate' => 'G2',
                'milestone' => 5,
                'applies_to' => 'All',
                'library' => 'general',
                'sub_codes' => [
                    ['tag' => 'PLAN', 'proposed' => false],
                    ['tag' => 'DOH', 'proposed' => false],
                ],
            ])
            ->assertCreated();

        $this->storePdf($siteId, 'D94', 'PLAN')->assertCreated();
        $shown = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites/'.$siteId);
        $shown->assertOk();
        $this->assertGreaterThan(0, $shown->json('data.completion_percent'));
        $this->storePdf($siteId, 'D94', 'PLAN')->assertCreated();
        $this->storePdf($siteId, 'D94', 'DOH')->assertCreated();

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->deleteJson('/api/v1/esitefolder/sites/'.$siteId.'/requirements/D94/file')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sub_code']);

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->deleteJson('/api/v1/esitefolder/sites/'.$siteId.'/requirements/D94/file?sub_code=PLAN')
            ->assertOk()
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.remaining', 2)
            ->assertJsonPath('data.status', 'uploaded');

        $left = $this->storedSubCodes($siteId, 'D94');
        $this->assertSame(['DOH', 'PLAN'], $left);

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->deleteJson('/api/v1/esitefolder/sites/'.$siteId.'/requirements/D94/file?sub_code=PLAN')
            ->assertOk()
            ->assertJsonPath('data.remaining', 1)
            ->assertJsonPath('data.status', 'uploaded');
        $this->assertSame(['DOH'], $this->storedSubCodes($siteId, 'D94'));

        $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->deleteJson('/api/v1/esitefolder/sites/'.$siteId.'/requirements/D94/file?sub_code=DOH')
            ->assertOk()
            ->assertJsonPath('data.remaining', 0)
            ->assertJsonPath('data.status', 'pending_upload');
        $this->assertSame([], $this->storedSubCodes($siteId, 'D94'));
    }

    /**
     * @return array<string, mixed>
     */
    private function document(string $siteId): array
    {
        $workspace = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites/'.$siteId.'/workspace');
        $workspace->assertOk();
        $document = collect($workspace->json('data.milestones'))
            ->flatMap(static fn (array $milestone): array => $milestone['documents'] ?? [])
            ->firstWhere('code', 'D92');
        $this->assertIsArray($document);

        return $document;
    }

    /**
     * @return list<string>
     */
    private function storedSubCodes(string $siteId, string $code): array
    {
        $workspace = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/esitefolder/sites/'.$siteId.'/workspace');
        $workspace->assertOk();
        $document = collect($workspace->json('data.milestones'))
            ->flatMap(static fn (array $milestone): array => $milestone['documents'] ?? [])
            ->firstWhere('code', $code);
        $this->assertIsArray($document);
        $files = array_values(array_filter([
            $document['latest_file'] ?? null,
            ...($document['previous_files'] ?? []),
        ]));
        $codes = array_map(static fn (array $file): string => (string) ($file['sub_code'] ?? ''), $files);
        sort($codes);

        return $codes;
    }

    private function storePdf(string $siteId, string $code, string $subCode): TestResponse
    {
        $opened = $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())->postJson('/api/v1/esitefolder/uploads', [
            'site_id' => $siteId,
            'code' => $code,
            'sub_code' => $subCode,
            'size_bytes' => strlen($this->pdf),
        ]);
        $opened->assertCreated()->assertJsonPath('data.mode', 'local');

        return $this->actingAsTenantAdmin()->withHeaders($this->tenantApiHeaders())->post('/api/v1/esitefolder/uploads/'.$opened->json('data.token'), [
            'file' => UploadedFile::fake()->createWithContent('file.pdf', $this->pdf),
        ]);
    }
}

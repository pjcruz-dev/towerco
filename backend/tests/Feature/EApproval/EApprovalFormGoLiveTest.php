<?php

declare(strict_types=1);

namespace Tests\Feature\EApproval;

use App\Core\Http\Middleware\EnsureActiveSession;
use App\Core\Http\Middleware\EnsureMfaVerified;
use App\Modules\AdminOne\Models\TenantRole;
use App\Modules\EApproval\Models\EApprovalForm;
use App\Modules\EApproval\Support\EApprovalFormWorkspaceSupport;
use App\Modules\Identity\Models\TenantUser;
use Illuminate\Support\Str;
use Tests\Support\Concerns\InteractsWithInMemoryTenantApi;
use Tests\TestCase;

final class EApprovalFormGoLiveTest extends TestCase
{
    use InteractsWithInMemoryTenantApi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            EnsureMfaVerified::class,
            EnsureActiveSession::class,
        ]);

        $this->bootInMemoryTenantApi();
    }

    public function test_go_live_creates_app_roles_and_sidebar_pages(): void
    {
        tenancy()->initialize($this->testTenant);
        $form = $this->publishedForm('Document Approval', 'document_approval');
        tenancy()->end();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/e-approval/forms/'.$form->id.'/go-live', [
                'title' => 'Document Approval',
                'slug' => 'document-approval',
                'description' => 'Controlled document requests',
                'pages' => [
                    'overview' => true,
                    'submissions' => true,
                    'approvals' => true,
                    'reports' => true,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.workspace.slug', 'document-approval')
            ->assertJsonPath('data.workspace.enabled', true)
            ->assertJsonPath('data.roles.requestor', 'document_approval_requestor');

        tenancy()->initialize($this->testTenant);
        $this->assertNotNull(
            TenantRole::query()->where('name', 'document_approval_coordinator')->where('guard_name', 'sanctum')->first(),
        );
        tenancy()->end();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/e-approval/workspaces')
            ->assertOk()
            ->assertJsonFragment([
                'slug' => 'document-approval',
                'title' => 'Document Approval',
            ]);
    }

    public function test_go_live_rejects_a_draft_and_a_requestor(): void
    {
        tenancy()->initialize($this->testTenant);
        $draft = $this->publishedForm('Draft form', null);
        $draft->status = 'draft';
        $draft->save();

        $requestor = TenantUser::query()->create([
            'name' => 'Requestor',
            'email' => 'golive-requestor@test.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $requestor->assignRole('e_approval_requestor');
        tenancy()->end();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/e-approval/forms/'.$draft->id.'/go-live', [
                'title' => 'Draft form',
                'slug' => 'draft-form',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['form']);

        $this->actingAs($requestor, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/e-approval/forms/'.$draft->id.'/go-live', [
                'title' => 'Draft form',
                'slug' => 'draft-form',
            ])
            ->assertForbidden();
    }

    public function test_go_live_unknown_form_is_not_found(): void
    {
        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/e-approval/forms/'.Str::uuid().'/go-live', [
                'title' => 'Missing',
                'slug' => 'missing-form',
            ])
            ->assertNotFound();
    }

    public function test_cash_expenses_preset_links_liquidation_and_leaves_reimbursement_standalone(): void
    {
        tenancy()->initialize($this->testTenant);
        $cashAdvance = $this->publishedForm('Cash advance', 'cash_advance');
        $liquidation = $this->publishedForm('Liquidation', 'liquidation');
        $reimbursement = $this->publishedForm('Reimbursement', 'reimbursement');
        tenancy()->end();

        $response = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/e-approval/forms/'.$cashAdvance->id.'/go-live', [
                'title' => 'Cash & expenses',
                'slug' => 'cash-expenses',
                'preset' => 'cash_expenses',
            ]);

        $response->assertOk();
        $members = $response->json('data.workspace.member_form_ids');
        $this->assertContains((string) $liquidation->id, $members);
        $this->assertContains((string) $reimbursement->id, $members);

        tenancy()->initialize($this->testTenant);
        $reimbursement->refresh();
        $metadata = is_array($reimbursement->metadata_json) ? $reimbursement->metadata_json : [];
        $this->assertNotSame(true, $metadata['requires_parent_submission'] ?? null);
        $this->assertNull(EApprovalFormWorkspaceSupport::configFromForm($reimbursement));
        tenancy()->end();
    }

    public function test_stop_live_hides_the_app_and_keeps_the_form_published(): void
    {
        tenancy()->initialize($this->testTenant);
        $form = $this->publishedForm('Document Approval', 'document_approval');
        tenancy()->end();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/e-approval/forms/'.$form->id.'/go-live', [
                'title' => 'Document Approval',
                'slug' => 'document-approval',
            ])
            ->assertOk();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->postJson('/api/v1/e-approval/forms/'.$form->id.'/stop-live')
            ->assertOk()
            ->assertJsonPath('data.workspace.enabled', false);

        tenancy()->initialize($this->testTenant);
        $form->refresh();
        $this->assertSame('published', $form->status);
        tenancy()->end();

        $items = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/e-approval/workspaces')
            ->assertOk()
            ->json('data.items');

        $slugs = array_column(is_array($items) ? $items : [], 'slug');
        $this->assertNotContains('document-approval', $slugs);
    }

    private function publishedForm(string $name, ?string $family): EApprovalForm
    {
        $metadata = [];
        if ($family !== null) {
            $metadata['form_family'] = $family;
        }

        return EApprovalForm::query()->create([
            'id' => (string) Str::uuid(),
            'name' => $name,
            'category' => 'general',
            'status' => 'published',
            'schema_version' => 1,
            'owner_code' => 'GEN',
            'doc_type_code' => 'F',
            'metadata_json' => $metadata === [] ? null : $metadata,
        ]);
    }
}

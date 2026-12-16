<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Core\Http\Middleware\EnsureActiveSession;
use App\Core\Http\Middleware\EnsureMfaVerified;
use App\Modules\Documents\Models\ControlledDocument;
use App\Modules\Documents\Models\ControlledDocumentRevision;
use App\Modules\Documents\Services\ControlledDocumentDcfNumberService;
use App\Modules\Documents\Services\ControlledDocumentEApprovalHookService;
use App\Modules\Documents\Services\ControlledDocumentEApprovalValuesService;
use App\Modules\Documents\Services\ControlledDocumentPendingImportService;
use App\Modules\Documents\Support\ControlledDocumentStatus;
use App\Modules\EApproval\Models\EApprovalAttachment;
use App\Modules\EApproval\Models\EApprovalForm;
use App\Modules\EApproval\Models\EApprovalFormField;
use App\Modules\EApproval\Models\EApprovalFormValue;
use App\Modules\EApproval\Models\EApprovalMasterDataRow;
use App\Modules\EApproval\Models\EApprovalMasterDataSet;
use App\Modules\EApproval\Models\EApprovalRequestApproval;
use App\Modules\EApproval\Models\EApprovalSubmission;
use App\Modules\EApproval\Models\EApprovalWorkflowStep;
use App\Modules\EApproval\Models\EApprovalWorkflowTemplate;
use App\Modules\EApproval\Services\EApprovalDocumentSequenceService;
use App\Modules\EApproval\Support\EApprovalSubmissionStatus;
use App\Modules\Identity\Models\TenantUser;
use App\Modules\Tenancy\Services\TenantRbacBaselineService;
use App\Modules\Workspace\Models\TenantActivityLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\Concerns\InteractsWithInMemoryTenantApi;
use Tests\TestCase;

final class ControlledDocumentTest extends TestCase
{
    use InteractsWithInMemoryTenantApi;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'toweros.tenant_modules.enabled' => [
                'core', 'team_access', 'documents', 'document_register', 'e_approval',
            ],
        ]);

        $this->withoutMiddleware([
            EnsureMfaVerified::class,
            EnsureActiveSession::class,
        ]);

        $this->bootInMemoryTenantApi();
        Storage::fake('tenant_files');
        config(['toweros.tenant_files.disk' => 'tenant_files']);

        tenancy()->initialize($this->testTenant);
        app(TenantRbacBaselineService::class)->ensure();
        tenancy()->end();
    }

    public function test_csv_import_creates_published_master_record(): void
    {
        $csv = <<<'CSV'
document_code,title,document_type,department,revision_number,effective_date
ATC-QMS-P-001,Quality Policy,Policies and Procedures,QMS,0,2025-05-20
CSV;

        $response = $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->post('/api/v1/documents/controlled/import', [
                'file' => UploadedFile::fake()->createWithContent('import.csv', $csv),
            ]);

        $response->assertOk()
            ->assertJsonPath('data.processed', 1);

        tenancy()->initialize($this->testTenant);
        $document = ControlledDocument::query()->where('document_code', 'ATC-QMS-P-001')->first();
        $this->assertNotNull($document);
        $this->assertSame('Quality Policy', $document->title);
        $this->assertSame(0, $document->current_revision);
        $this->assertSame(ControlledDocumentStatus::PUBLISHED, $document->status);
        tenancy()->end();
    }

    public function test_approved_submission_with_sync_metadata_publishes_to_registry(): void
    {
        tenancy()->initialize($this->testTenant);

        $form = EApprovalForm::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Document Control',
            'status' => 'published',
            'metadata_json' => json_encode([
                'controlledDocumentSync' => ['enabled' => true],
            ], JSON_THROW_ON_ERROR),
        ]);

        $submission = EApprovalSubmission::query()->create([
            'id' => (string) Str::uuid(),
            'document_no' => 'ATC-QMS-P-002',
            'form_id' => $form->id,
            'requestor_id' => $this->testTenantAdmin->id,
            'status' => EApprovalSubmissionStatus::APPROVED,
            'current_step' => 1,
        ]);

        tenancy()->end();

        tenancy()->initialize($this->testTenant);
        app(ControlledDocumentEApprovalHookService::class)
            ->afterSubmissionMutation($submission->fresh(['form', 'values.field', 'attachments']), $this->testTenantAdmin);
        $document = ControlledDocument::query()->where('document_code', 'ATC-QMS-P-002')->first();
        $this->assertNotNull($document);
        $this->assertSame(0, $document->current_revision);
        $this->assertCount(1, $document->revisions);
        tenancy()->end();
    }

    public function test_pending_submission_is_listed_until_it_is_approved_or_withdrawn(): void
    {
        tenancy()->initialize($this->testTenant);

        $form = EApprovalForm::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'ISO Approval',
            'status' => 'published',
            'metadata_json' => json_encode([
                'controlledDocumentSync' => ['enabled' => true],
            ], JSON_THROW_ON_ERROR),
        ]);

        $hook = app(ControlledDocumentEApprovalHookService::class);
        $pending = EApprovalSubmission::query()->create([
            'id' => (string) Str::uuid(),
            'document_no' => 'ATC-QMS-P-020',
            'form_id' => $form->id,
            'requestor_id' => $this->testTenantAdmin->id,
            'status' => EApprovalSubmissionStatus::PENDING,
            'current_step' => 1,
        ]);

        $hook->afterSubmissionOpened($pending->fresh(['form']), $this->testTenantAdmin);
        $document = ControlledDocument::query()->where('document_code', 'ATC-QMS-P-020')->first();
        $this->assertNotNull($document);
        $this->assertSame(ControlledDocumentStatus::PENDING, $document->status);
        $this->assertNull($document->published_at);

        $sourcePath = 'tenant/e-approval/'.$pending->id.'/sample.pdf';
        Storage::disk('tenant_files')->put($sourcePath, 'pending-file');
        EApprovalAttachment::query()->create([
            'id' => (string) Str::uuid(),
            'submission_id' => $pending->id,
            'field_name' => 'attachments',
            'file_path' => $sourcePath,
            'file_name' => 'Sample.pdf',
        ]);
        $hook->afterAttachmentStored($pending->fresh(['form', 'attachments']));
        $pendingRevision = $document->revisions()->first();
        $this->assertNotNull($pendingRevision);
        $this->assertSame('Sample.pdf', $pendingRevision->original_filename);
        $firstStoredPath = (string) $pendingRevision->stored_path;
        $this->assertNotSame('', $firstStoredPath);

        $replacedPath = 'tenant/e-approval/'.$pending->id.'/replaced.pdf';
        Storage::disk('tenant_files')->put($replacedPath, 'replaced-file');
        $firstAttachment = EApprovalAttachment::query()->where('submission_id', $pending->id)->first();
        $this->assertNotNull($firstAttachment);
        $firstAttachment->metadata = ['superseded_at' => now()->toIso8601String()];
        $firstAttachment->save();
        EApprovalAttachment::query()->create([
            'id' => (string) Str::uuid(),
            'submission_id' => $pending->id,
            'field_name' => 'attachments',
            'file_path' => $replacedPath,
            'file_name' => 'Replaced.pdf',
        ]);
        $hook->afterAttachmentStored($pending->fresh(['form', 'attachments']));
        $pendingRevision->refresh();
        $this->assertSame('Replaced.pdf', $pendingRevision->original_filename);
        $this->assertNotSame($firstStoredPath, (string) $pendingRevision->stored_path);
        $this->assertFalse(Storage::disk('tenant_files')->exists($firstStoredPath));
        $this->assertSame('replaced-file', Storage::disk('tenant_files')->get((string) $pendingRevision->stored_path));

        $published = ControlledDocument::query()->create([
            'id' => (string) Str::uuid(),
            'document_code' => 'ATC-QMS-P-001',
            'title' => 'Quality Policy',
            'current_revision' => 0,
            'status' => ControlledDocumentStatus::PUBLISHED,
            'published_at' => now(),
        ]);
        $this->assertSame(ControlledDocumentStatus::PUBLISHED, $published->status);
        $revisionRequest = EApprovalSubmission::query()->create([
            'id' => (string) Str::uuid(),
            'document_no' => 'ATC-QMS-P-001-R001',
            'form_id' => $form->id,
            'requestor_id' => $this->testTenantAdmin->id,
            'status' => EApprovalSubmissionStatus::PENDING,
            'current_step' => 1,
        ]);
        $hook->afterSubmissionOpened($revisionRequest->fresh(['form']), $this->testTenantAdmin);
        $published->refresh();
        $this->assertSame(ControlledDocumentStatus::PUBLISHED, $published->status);
        $this->assertNull(ControlledDocument::query()->where('document_code', 'ATC-QMS-P-001-R001')->first());

        $pending->status = EApprovalSubmissionStatus::APPROVED;
        $pending->save();
        $hook->afterSubmissionMutation($pending->fresh(['form', 'values.field', 'attachments']), $this->testTenantAdmin);
        $document->refresh();
        $this->assertSame(ControlledDocumentStatus::PUBLISHED, $document->status);
        $this->assertNotNull($document->published_at);

        $withdrawn = EApprovalSubmission::query()->create([
            'id' => (string) Str::uuid(),
            'document_no' => 'ATC-QMS-P-021',
            'form_id' => $form->id,
            'requestor_id' => $this->testTenantAdmin->id,
            'status' => EApprovalSubmissionStatus::PENDING,
            'current_step' => 1,
        ]);
        $hook->afterSubmissionOpened($withdrawn->fresh(['form']), $this->testTenantAdmin);
        $this->assertNotNull(ControlledDocument::query()->where('document_code', 'ATC-QMS-P-021')->first());
        $withdrawn->status = EApprovalSubmissionStatus::CANCELLED;
        $withdrawn->save();
        $hook->afterSubmissionClosed($withdrawn);
        $this->assertNull(ControlledDocument::query()->where('document_code', 'ATC-QMS-P-021')->first());

        tenancy()->end();
    }

    public function test_controlled_index_requires_permission(): void
    {
        $viewer = $this->createViewerUser();

        $this->actingAs($viewer, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/documents/controlled')
            ->assertForbidden();
    }

    public function test_lookup_returns_next_revision_for_existing_document(): void
    {
        tenancy()->initialize($this->testTenant);
        ControlledDocument::query()->create([
            'id' => (string) Str::uuid(),
            'document_code' => 'ATC-QMS-P-010',
            'title' => 'Quality Manual',
            'document_type' => 'P',
            'department' => 'QMS',
            'current_revision' => 2,
            'status' => ControlledDocumentStatus::PUBLISHED,
        ]);
        tenancy()->end();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/documents/controlled/lookup?document_code=ATC-QMS-P-010')
            ->assertOk()
            ->assertJsonPath('data.exists', true)
            ->assertJsonPath('data.current_revision', 2)
            ->assertJsonPath('data.next_revision', 3);
    }

    public function test_auto_revision_assigns_next_number_when_field_blank(): void
    {
        tenancy()->initialize($this->testTenant);

        ControlledDocument::query()->create([
            'id' => (string) Str::uuid(),
            'document_code' => 'ATC-QMS-P-011',
            'title' => 'Policy',
            'current_revision' => 1,
            'status' => ControlledDocumentStatus::PUBLISHED,
        ]);

        $form = EApprovalForm::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'ISO Approval',
            'status' => 'published',
            'metadata_json' => json_encode([
                'controlledDocumentSync' => [
                    'enabled' => true,
                    'autoRevision' => true,
                    'documentCodeField' => 'document_code',
                ],
            ], JSON_THROW_ON_ERROR),
        ]);

        $service = app(ControlledDocumentEApprovalValuesService::class);
        $prepared = $service->prepareForSubmit($form, [
            'document_code' => 'ATC-QMS-P-011',
            'title' => 'Policy',
        ], fn (): string => 'ATC-QMS-P-999');

        $this->assertSame('ATC-QMS-P-011-R001', $prepared['document_no']);
        $this->assertSame('ATC-QMS-P-011', $prepared['values']['document_code']);
        $this->assertSame('2', $prepared['values']['revision_number']);

        $newDoc = $service->prepareForSubmit($form, [
            'title' => 'New policy',
        ], fn (): string => 'ATC-QMS-P-020');

        $this->assertSame('ATC-QMS-P-020', $newDoc['document_no']);
        $this->assertSame('ATC-QMS-P-020', $newDoc['values']['document_code']);
        $this->assertSame('0', $newDoc['values']['revision_number']);

        tenancy()->end();
    }

    public function test_document_number_template_uses_department_and_document_type(): void
    {
        tenancy()->initialize($this->testTenant);

        $form = EApprovalForm::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'ISO Approval',
            'status' => 'published',
            'doc_no_custom_enabled' => true,
            'doc_no_template' => 'ATC-{department}-{documentType}-{seq:3}',
        ]);

        $number = app(EApprovalDocumentSequenceService::class)->nextDocumentNumber($form, [
            'department' => 'QMS',
            'document_type' => 'P',
        ]);

        $this->assertSame('ATC-QMS-P-001', $number);

        tenancy()->end();
    }

    public function test_register_access_can_be_read_and_updated_by_manager(): void
    {
        tenancy()->initialize($this->testTenant);

        $form = EApprovalForm::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'ISO Document Control',
            'status' => 'published',
            'metadata_json' => [
                'form_family' => 'iso_document_control',
                'controlledDocumentSync' => [
                    'enabled' => true,
                    'accessPolicy' => [
                        'viewerRoles' => ['member'],
                        'fullAccessRoles' => ['document_controller'],
                        'roleDepartmentMap' => ['member' => ['QMS']],
                    ],
                ],
            ],
        ]);

        tenancy()->end();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/documents/controlled/register-access')
            ->assertOk()
            ->assertJsonPath('data.form_id', $form->id)
            ->assertJsonPath('data.configured', true)
            ->assertJsonPath('data.access_policy.viewer_roles.0', 'member')
            ->assertJsonPath('data.access_policy.role_department_map.member.0', 'QMS');

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->putJson('/api/v1/documents/controlled/register-access', [
                'viewer_roles' => ['viewer'],
                'full_access_roles' => ['quality_manager'],
                'role_department_map' => ['viewer' => ['PMO', 'QMS']],
            ])
            ->assertOk()
            ->assertJsonPath('data.access_policy.viewer_roles.0', 'viewer')
            ->assertJsonPath('data.access_policy.full_access_roles.0', 'quality_manager')
            ->assertJsonPath('data.access_policy.role_department_map.viewer.1', 'QMS');

        tenancy()->initialize($this->testTenant);
        $form->refresh();
        $metadata = is_array($form->metadata_json) ? $form->metadata_json : [];
        if ($metadata === [] && is_string($form->metadata_json)) {
            $metadata = json_decode($form->metadata_json, true) ?: [];
        }
        $policy = $metadata['controlledDocumentSync']['accessPolicy'] ?? [];
        $this->assertSame(['viewer'], $policy['viewerRoles'] ?? null);
        $this->assertSame(['PMO', 'QMS'], $policy['roleDepartmentMap']['viewer'] ?? null);
        tenancy()->end();
    }

    public function test_document_drafts_stay_inside_document_control(): void
    {
        tenancy()->initialize($this->testTenant);

        $iso = EApprovalForm::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'ISO Document Control',
            'status' => 'published',
            'metadata_json' => ['form_family' => 'iso_document_control'],
        ]);
        $other = EApprovalForm::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Cash advance',
            'status' => 'published',
            'metadata_json' => ['form_family' => 'cash_advance'],
        ]);
        $mine = EApprovalSubmission::query()->create([
            'document_no' => 'DRAFT-EDCS',
            'form_id' => $iso->id,
            'requestor_id' => $this->testTenantAdmin->id,
            'status' => EApprovalSubmissionStatus::DRAFT,
            'current_step' => 0,
        ]);
        EApprovalSubmission::query()->create([
            'document_no' => 'DRAFT-CA',
            'form_id' => $other->id,
            'requestor_id' => $this->testTenantAdmin->id,
            'status' => EApprovalSubmissionStatus::DRAFT,
            'current_step' => 0,
        ]);

        tenancy()->end();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/documents/controlled/drafts')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', (string) $mine->id)
            ->assertJsonPath('data.items.0.href', '/documents/controlled/new?form_id='.$iso->id);

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/documents/controlled/overview')
            ->assertOk()
            ->assertJsonPath('data.drafts.count', 1)
            ->assertJsonPath('data.drafts.href', '/documents/controlled/drafts');
    }

    public function test_author_sees_only_documents_in_their_department(): void
    {
        tenancy()->initialize($this->testTenant);

        $set = EApprovalMasterDataSet::query()->create([
            'id' => (string) Str::uuid(),
            'key' => 'departments',
            'name' => 'Departments',
            'status' => 'active',
        ]);
        EApprovalMasterDataRow::query()->create([
            'id' => (string) Str::uuid(),
            'set_id' => $set->id,
            'code' => 'PID',
            'label' => 'Project Implementation Department',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        EApprovalMasterDataRow::query()->create([
            'id' => (string) Str::uuid(),
            'set_id' => $set->id,
            'code' => 'QMS',
            'label' => 'Quality Management System',
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $author = TenantUser::query()->create([
            'name' => 'Demetrio Pilar',
            'email' => 'pid.author@test.localhost',
            'password' => 'password',
            'is_active' => true,
            'department' => 'Project Implementation',
        ]);
        $author->assignRole('dcf_author');

        $this->makeControlledDocument('ATC-PID-P-001', 'PID procedure', [
            'department' => 'Project Implementation Department',
            'created_by_id' => $this->testTenantAdmin->id,
            'published_at' => now(),
        ]);
        $this->makeControlledDocument('ATC-QMS-P-001', 'Quality policy', [
            'department' => 'Quality Management System',
            'created_by_id' => $author->id,
            'published_at' => now(),
        ]);

        tenancy()->end();

        $this->actingAs($author, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/documents/controlled/overview')
            ->assertOk()
            ->assertJsonPath('data.counts.published', 1)
            ->assertJsonPath('data.counts.total', 1);

        $this->actingAs($author, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/documents/controlled')
            ->assertOk()
            ->assertJsonPath('data.documents.total', 1)
            ->assertJsonPath('data.documents.data.0.document_code', 'ATC-PID-P-001');
    }

    public function test_viewer_sees_only_documents_in_their_department(): void
    {
        tenancy()->initialize($this->testTenant);

        $set = EApprovalMasterDataSet::query()->create([
            'id' => (string) Str::uuid(),
            'key' => 'departments',
            'name' => 'Departments',
            'status' => 'active',
        ]);
        EApprovalMasterDataRow::query()->create([
            'id' => (string) Str::uuid(),
            'set_id' => $set->id,
            'code' => 'FAD',
            'label' => 'Financial Accounting Department',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        EApprovalMasterDataRow::query()->create([
            'id' => (string) Str::uuid(),
            'set_id' => $set->id,
            'code' => 'QMS',
            'label' => 'Quality Management System',
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $viewer = TenantUser::query()->create([
            'name' => 'Finance Viewer',
            'email' => 'finance.viewer@test.localhost',
            'password' => 'password',
            'is_active' => true,
            'department' => 'Finance and Accounting',
        ]);
        $viewer->assignRole('dcf_viewer');

        $this->makeControlledDocument('ATC-FAD-P-001', 'Finance procedure', [
            'department' => 'Financial Accounting Department',
            'created_by_id' => $this->testTenantAdmin->id,
            'published_at' => now(),
        ]);
        $this->makeControlledDocument('ATC-QMS-P-001', 'Quality policy', [
            'department' => 'Quality Management System',
            'created_by_id' => $this->testTenantAdmin->id,
            'published_at' => now(),
        ]);

        tenancy()->end();

        $this->actingAs($viewer, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/documents/controlled/overview')
            ->assertOk()
            ->assertJsonPath('data.counts.total', 1)
            ->assertJsonPath('data.counts.published', 1);

        $this->actingAs($viewer, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/documents/controlled')
            ->assertOk()
            ->assertJsonPath('data.documents.total', 1)
            ->assertJsonPath('data.documents.data.0.document_code', 'ATC-FAD-P-001');
    }

    public function test_index_filters_by_review_file_effective_date_and_keeps_status_counts(): void
    {
        tenancy()->initialize($this->testTenant);

        $overdue = $this->makeControlledDocument('ATC-QMS-P-100', 'Quality Policy', [
            'department' => 'QMS',
            'document_type' => 'Policy',
            'status' => ControlledDocumentStatus::PUBLISHED,
            'effective_date' => '2024-01-15',
            'next_review_date' => now()->subDay()->toDateString(),
        ]);
        $this->makeRevision($overdue, storedPath: null);

        $dueSoon = $this->makeControlledDocument('ATC-OMD-P-100', 'Leasing Procedure', [
            'department' => 'OMD',
            'document_type' => 'Procedure',
            'status' => ControlledDocumentStatus::PUBLISHED,
            'effective_date' => '2026-03-01',
            'next_review_date' => now()->addDays(10)->toDateString(),
        ]);
        $this->makeRevision($dueSoon, storedPath: 'controlled/leasing.docx');

        $obsolete = $this->makeControlledDocument('ATC-QMS-P-101', 'Retired Manual', [
            'department' => 'QMS',
            'document_type' => 'Manual',
            'status' => ControlledDocumentStatus::OBSOLETE,
            'effective_date' => '2020-06-01',
            'next_review_date' => null,
        ]);
        $this->makeRevision($obsolete, storedPath: null);

        tenancy()->end();

        $headers = $this->tenantApiHeaders();

        $this->actingAsTenantAdmin()
            ->withHeaders($headers)
            ->getJson('/api/v1/documents/controlled?review=overdue')
            ->assertOk()
            ->assertJsonPath('data.documents.total', 1)
            ->assertJsonPath('data.documents.data.0.document_code', 'ATC-QMS-P-100')
            ->assertJsonPath('data.documents.data.0.has_file', false);

        $this->actingAsTenantAdmin()
            ->withHeaders($headers)
            ->getJson('/api/v1/documents/controlled?file=has')
            ->assertOk()
            ->assertJsonPath('data.documents.total', 1)
            ->assertJsonPath('data.documents.data.0.document_code', 'ATC-OMD-P-100')
            ->assertJsonPath('data.documents.data.0.has_file', true);

        $this->actingAsTenantAdmin()
            ->withHeaders($headers)
            ->getJson('/api/v1/documents/controlled?file=missing&department=QMS')
            ->assertOk()
            ->assertJsonPath('data.documents.total', 2)
            ->assertJsonPath('data.kpis.total', 2)
            ->assertJsonPath('data.kpis.published', 1)
            ->assertJsonPath('data.kpis.obsolete', 1);

        $this->actingAsTenantAdmin()
            ->withHeaders($headers)
            ->getJson('/api/v1/documents/controlled?department=QMS&status=published')
            ->assertOk()
            ->assertJsonPath('data.documents.total', 1)
            ->assertJsonPath('data.kpis.published', 1)
            ->assertJsonPath('data.kpis.obsolete', 1)
            ->assertJsonPath('data.facets.departments.0', 'OMD');

        $this->actingAsTenantAdmin()
            ->withHeaders($headers)
            ->getJson('/api/v1/documents/controlled?effective_from=2026-01-01&effective_to=2026-12-31')
            ->assertOk()
            ->assertJsonPath('data.documents.total', 1)
            ->assertJsonPath('data.documents.data.0.document_code', 'ATC-OMD-P-100');

        $this->actingAsTenantAdmin()
            ->withHeaders($headers)
            ->getJson('/api/v1/documents/controlled?review=nope')
            ->assertUnprocessable();
    }

    public function test_incoming_filter_lists_published_rows_with_an_open_revision(): void
    {
        tenancy()->initialize($this->testTenant);

        $form = EApprovalForm::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'ISO Approval',
            'status' => 'published',
        ]);
        $incoming = $this->makeControlledDocument('ATC-QMS-P-200', 'Incoming Policy', [
            'status' => ControlledDocumentStatus::PUBLISHED,
        ]);
        $this->makeControlledDocument('ATC-QMS-P-201', 'Quiet Policy', [
            'status' => ControlledDocumentStatus::PUBLISHED,
        ]);
        EApprovalSubmission::query()->create([
            'id' => (string) Str::uuid(),
            'document_no' => 'ATC-QMS-P-200-R001',
            'form_id' => $form->id,
            'requestor_id' => $this->testTenantAdmin->id,
            'status' => EApprovalSubmissionStatus::PENDING,
        ]);

        tenancy()->end();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/documents/controlled?status=incoming')
            ->assertOk()
            ->assertJsonPath('data.kpis.incoming', 1)
            ->assertJsonPath('data.kpis.published', 2)
            ->assertJsonPath('data.documents.total', 1)
            ->assertJsonPath('data.documents.data.0.document_code', 'ATC-QMS-P-200')
            ->assertJsonPath('data.documents.data.0.status', ControlledDocumentStatus::PUBLISHED)
            ->assertJsonPath('data.documents.data.0.incoming_revision', 1)
            ->assertJsonPath('data.documents.data.0.id', (string) $incoming->id);
    }

    public function test_controlled_document_index_requires_document_register_module(): void
    {
        config([
            'toweros.tenant_modules.enabled' => [
                'core', 'team_access', 'documents', 'e_approval',
            ],
        ]);

        tenancy()->initialize($this->testTenant);
        app(TenantRbacBaselineService::class)->ensure();
        tenancy()->end();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/documents/controlled')
            ->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeControlledDocument(string $code, string $title, array $attributes): ControlledDocument
    {
        return ControlledDocument::query()->create(array_merge([
            'id' => (string) Str::uuid(),
            'document_code' => $code,
            'title' => $title,
            'current_revision' => 0,
            'status' => ControlledDocumentStatus::PUBLISHED,
        ], $attributes));
    }

    private function makeRevision(ControlledDocument $document, ?string $storedPath): void
    {
        ControlledDocumentRevision::query()->create([
            'id' => (string) Str::uuid(),
            'controlled_document_id' => $document->id,
            'revision_number' => (int) $document->current_revision,
            'status' => 'published',
            'stored_path' => $storedPath,
            'original_filename' => $storedPath !== null ? 'file.docx' : null,
        ]);
    }

    public function test_pending_import_opens_an_iso_approval_for_the_approver_email(): void
    {
        tenancy()->initialize($this->testTenant);

        $approver = TenantUser::query()->create([
            'name' => 'Pending Approver',
            'email' => 'pending.approver@test.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $author = TenantUser::query()->create([
            'name' => 'Pending Author',
            'email' => 'pending.author@test.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);

        $form = EApprovalForm::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'ISO Approval',
            'status' => 'published',
            'metadata_json' => [
                'default_controlled_document_form' => true,
                'controlledDocumentSync' => [
                    'enabled' => true,
                    'documentCodeField' => 'document_code',
                    'fieldMap' => ['revision_number' => 'revision'],
                ],
            ],
        ]);
        $template = EApprovalWorkflowTemplate::query()->create([
            'id' => (string) Str::uuid(),
            'form_id' => $form->id,
        ]);
        EApprovalWorkflowStep::query()->create([
            'id' => (string) Str::uuid(),
            'template_id' => $template->id,
            'step_order' => 1,
            'approver_type' => 'user',
            'approver_id' => (string) $this->testTenantAdmin->id,
        ]);

        ControlledDocument::query()->create([
            'id' => (string) Str::uuid(),
            'document_code' => 'ATC-QMS-P-030',
            'title' => 'Published Policy',
            'current_revision' => 0,
            'status' => ControlledDocumentStatus::PUBLISHED,
            'published_at' => now(),
        ]);

        $service = app(ControlledDocumentPendingImportService::class);
        $created = $service->open([
            'document_code' => 'ATC-QMS-P-031',
            'title' => 'Waiting Policy',
            'status' => 'pending',
            'approver_email' => 'pending.approver@test.localhost',
            'pending_since' => '2026-10-01',
            'revision_number' => '0',
        ], $this->testTenantAdmin, null);

        $this->assertSame('created', $created);
        $document = ControlledDocument::query()->where('document_code', 'ATC-QMS-P-031')->first();
        $this->assertSame(ControlledDocumentStatus::PENDING, $document?->status);
        $submission = EApprovalSubmission::query()->where('document_no', 'ATC-QMS-P-031')->first();
        $this->assertNotNull($submission);
        $approval = EApprovalRequestApproval::query()->where('submission_id', $submission->id)->first();
        $this->assertSame((string) $approver->id, (string) $approval?->approver_id);

        $revised = $service->open([
            'document_code' => 'ATC-QMS-P-030',
            'title' => 'Published Policy',
            'status' => 'pending',
            'approver_email' => 'pending.approver@test.localhost',
        ], $this->testTenantAdmin, null);

        $this->assertSame('updated', $revised);
        $published = ControlledDocument::query()->where('document_code', 'ATC-QMS-P-030')->first();
        $this->assertSame(ControlledDocumentStatus::PUBLISHED, $published?->status);
        $this->assertNotNull(
            EApprovalSubmission::query()->where('document_no', 'like', 'ATC-QMS-P-030-R%')->first(),
        );

        $waiting = ControlledDocument::query()->create([
            'id' => (string) Str::uuid(),
            'document_code' => 'ATC-QMS-P-032',
            'title' => 'Already pending',
            'current_revision' => 1,
            'status' => ControlledDocumentStatus::PENDING,
        ]);
        $waitingRevision = ControlledDocumentRevision::query()->create([
            'id' => (string) Str::uuid(),
            'controlled_document_id' => $waiting->id,
            'revision_number' => 1,
            'status' => 'pending',
        ]);

        $linked = $service->open([
            'document_code' => 'ATC-QMS-P-032',
            'title' => 'Already pending',
            'status' => 'pending',
            'approver_email' => 'pending.approver@test.localhost',
            'created_by_email' => 'pending.author@test.localhost',
            'revision_number' => '0',
        ], $this->testTenantAdmin, null);

        $this->assertSame('updated', $linked);
        $waitingSubmission = EApprovalSubmission::query()->where('document_no', 'ATC-QMS-P-032')->first();
        $this->assertNotNull($waitingSubmission);
        $this->assertSame((string) $author->id, (string) $waitingSubmission->requestor_id);
        $waitingRevision->refresh();
        $this->assertSame((string) $waitingSubmission->id, (string) $waitingRevision->e_approval_submission_id);
        $this->assertSame(1, (int) $waiting->fresh()?->current_revision);

        tenancy()->end();
    }

    public function test_publish_stamps_a_monthly_dcf_number(): void
    {
        Carbon::setTestNow('2026-10-20 08:00:00');

        try {
            tenancy()->initialize($this->testTenant);
            $form = $this->controlledForm();
            $hook = app(ControlledDocumentEApprovalHookService::class);

            $first = $this->pendingSubmission($form, 'ATC-BDD-P-010');
            $hook->afterSubmissionOpened($first->fresh(['form']), $this->testTenantAdmin);
            $pending = ControlledDocument::query()->where('document_code', 'ATC-BDD-P-010')->first();
            $this->assertNotNull($pending);
            $this->assertNull($pending->dcf_number);

            $first->status = EApprovalSubmissionStatus::APPROVED;
            $first->save();
            $hook->afterSubmissionMutation($first->fresh(['form', 'values.field', 'attachments']), $this->testTenantAdmin);
            $pending->refresh();
            $this->assertSame('2026-10-001', $pending->dcf_number);
            $this->assertSame('2026-10-001', $pending->revisions()->first()?->dcf_number);

            $second = $this->approvedSubmission($form, 'ATC-BDD-P-011');
            $hook->afterSubmissionMutation($second->fresh(['form', 'values.field', 'attachments']), $this->testTenantAdmin);
            $this->assertSame(
                '2026-10-002',
                ControlledDocument::query()->where('document_code', 'ATC-BDD-P-011')->value('dcf_number'),
            );

            Carbon::setTestNow('2026-11-03 08:00:00');
            $third = $this->approvedSubmission($form, 'ATC-BDD-P-012');
            $hook->afterSubmissionMutation($third->fresh(['form', 'values.field', 'attachments']), $this->testTenantAdmin);
            $this->assertSame(
                '2026-11-001',
                ControlledDocument::query()->where('document_code', 'ATC-BDD-P-012')->value('dcf_number'),
            );

            $direct = app(ControlledDocumentDcfNumberService::class)->next();
            $this->assertSame('2026-11-002', $direct);
            tenancy()->end();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_cancelled_controlled_request_reuses_its_document_code(): void
    {
        tenancy()->initialize($this->testTenant);
        $form = $this->controlledForm('ATC-{department}-{documentType}-{seq:3}');
        $numbers = app(EApprovalDocumentSequenceService::class);

        $first = $numbers->nextDocumentNumber($form, [
            'department' => 'BDD',
            'document_type' => 'P',
        ]);
        $this->assertSame('ATC-BDD-P-001', $first);

        $second = $numbers->nextDocumentNumber($form, [
            'department' => 'BDD',
            'document_type' => 'P',
        ]);
        $this->assertSame('ATC-BDD-P-002', $second);

        $cancelled = $this->submission($form, $first, EApprovalSubmissionStatus::CANCELLED);
        app(ControlledDocumentEApprovalHookService::class)->afterSubmissionClosed($cancelled->fresh('form'));
        $cancelled->refresh();
        $this->assertSame('ATC-BDD-P-001-CANCELLED', $cancelled->document_no);

        $reused = $numbers->nextDocumentNumber($form, [
            'department' => 'BDD',
            'document_type' => 'P',
        ]);
        $this->assertSame('ATC-BDD-P-001', $reused);

        $next = $numbers->nextDocumentNumber($form, [
            'department' => 'BDD',
            'document_type' => 'P',
        ]);
        $this->assertSame('ATC-BDD-P-003', $next);

        $revisionNo = $numbers->nextRevisionNumber('ATC-BDD-P-002');
        $revision = $this->submission($form, $revisionNo, EApprovalSubmissionStatus::CANCELLED);
        app(ControlledDocumentEApprovalHookService::class)->afterSubmissionClosed($revision->fresh('form'));
        $revision->refresh();
        $this->assertSame($revisionNo, $revision->document_no);

        $afterRevisionCancel = $numbers->nextDocumentNumber($form, [
            'department' => 'BDD',
            'document_type' => 'P',
        ]);
        $this->assertSame('ATC-BDD-P-004', $afterRevisionCancel);

        $rejected = $this->submission($form, 'ATC-BDD-P-004', EApprovalSubmissionStatus::REJECTED);
        app(ControlledDocumentEApprovalHookService::class)->afterSubmissionClosed($rejected->fresh('form'));
        $rejected->refresh();
        $this->assertSame('ATC-BDD-P-004', $rejected->document_no);

        $hook = app(ControlledDocumentEApprovalHookService::class);
        $openedCode = $numbers->nextDocumentNumber($form, [
            'department' => 'BDD',
            'document_type' => 'P',
        ]);
        $opened = $this->pendingSubmission($form, $openedCode);
        $hook->afterSubmissionOpened($opened->fresh(['form']), $this->testTenantAdmin);
        $this->assertNotNull(ControlledDocument::query()->where('document_code', $openedCode)->first());
        $opened->status = EApprovalSubmissionStatus::CANCELLED;
        $opened->save();
        $hook->afterSubmissionClosed($opened->fresh('form'));
        $opened->refresh();
        $this->assertNull(ControlledDocument::query()->where('document_code', $openedCode)->first());
        $this->assertSame($openedCode.'-CANCELLED', $opened->document_no);
        $this->assertSame($openedCode, $numbers->nextDocumentNumber($form, [
            'department' => 'BDD',
            'document_type' => 'P',
        ]));

        tenancy()->end();
    }

    public function test_imported_register_row_exposes_a_revision_form(): void
    {
        tenancy()->initialize($this->testTenant);
        $form = $this->controlledForm();
        ControlledDocument::query()->create([
            'id' => (string) Str::uuid(),
            'document_code' => 'ATC-BDD-P-050',
            'title' => 'Imported policy',
            'current_revision' => 0,
            'status' => ControlledDocumentStatus::PUBLISHED,
            'published_at' => now(),
        ]);
        tenancy()->end();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->getJson('/api/v1/documents/controlled?search=ATC-BDD-P-050')
            ->assertOk()
            ->assertJsonPath('data.default_form_id', $form->id)
            ->assertJsonPath('data.documents.data.0.revision_form_id', $form->id)
            ->assertJsonPath('data.documents.data.0.e_approval_form_id', null)
            ->assertJsonPath('data.documents.data.0.dcf_number', null);
    }

    private function controlledForm(?string $template = null): EApprovalForm
    {
        return EApprovalForm::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Document Control',
            'status' => 'published',
            'doc_no_custom_enabled' => $template !== null,
            'doc_no_template' => $template,
            'metadata_json' => [
                'controlledDocumentSync' => ['enabled' => true],
            ],
        ]);
    }

    private function pendingSubmission(EApprovalForm $form, string $documentNo): EApprovalSubmission
    {
        return $this->submission($form, $documentNo, EApprovalSubmissionStatus::PENDING);
    }

    private function approvedSubmission(EApprovalForm $form, string $documentNo): EApprovalSubmission
    {
        return $this->submission($form, $documentNo, EApprovalSubmissionStatus::APPROVED);
    }

    private function submission(EApprovalForm $form, string $documentNo, string $status): EApprovalSubmission
    {
        return EApprovalSubmission::query()->create([
            'id' => (string) Str::uuid(),
            'document_no' => $documentNo,
            'form_id' => $form->id,
            'requestor_id' => $this->testTenantAdmin->id,
            'status' => $status,
            'current_step' => 1,
        ]);
    }

    public function test_admin_can_correct_register_metadata_and_controllers_cannot(): void
    {
        tenancy()->initialize($this->testTenant);
        $document = $this->makeControlledDocument('ATC-TQGO-P-009', 'IT User access and Onboarding docx', [
            'department' => 'Wrong office',
            'document_type' => 'Policies and Procedures',
            'effective_date' => '2026-11-03',
        ]);
        $code = $document->document_code;
        $id = (string) $document->id;
        $controller = TenantUser::query()->create([
            'name' => 'Document Controller',
            'email' => 'dcf.controller@test.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $controller->assignRole('dcf_controller');
        tenancy()->end();

        $payload = [
            'title' => 'IT User Access and Onboarding',
            'department' => 'Technology and Quality Governance Office',
            'document_type' => 'Policies and Procedures',
            'effective_date' => '2026-11-03',
            'next_review_date' => '2027-11-03',
            'current_revision' => 2,
        ];

        $this->actingAs($controller, 'sanctum')
            ->withHeaders($this->tenantApiHeaders())
            ->patchJson('/api/v1/documents/controlled/'.$id, $payload)
            ->assertForbidden();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->patchJson('/api/v1/documents/controlled/'.(string) Str::uuid(), $payload)
            ->assertNotFound();

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->patchJson('/api/v1/documents/controlled/'.$id, [
                ...$payload,
                'title' => '',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title']);

        $this->actingAsTenantAdmin()
            ->withHeaders($this->tenantApiHeaders())
            ->patchJson('/api/v1/documents/controlled/'.$id, $payload)
            ->assertOk()
            ->assertJsonPath('data.department', 'Technology and Quality Governance Office')
            ->assertJsonPath('data.title', 'IT User Access and Onboarding')
            ->assertJsonPath('data.next_review_date', '2027-11-03')
            ->assertJsonPath('data.current_revision', 2)
            ->assertJsonPath('data.document_code', $code);

        tenancy()->initialize($this->testTenant);
        $saved = ControlledDocument::query()->find($id);
        $this->assertNotNull($saved);
        $this->assertSame('Technology and Quality Governance Office', $saved->department);
        $this->assertSame($code, $saved->document_code);
        $this->assertTrue(
            TenantActivityLog::query()
                ->where('action', 'controlled_document.updated')
                ->where('entity_id', $id)
                ->exists(),
        );
        tenancy()->end();
    }

    public function test_later_pending_code_takes_the_first_open_number_when_published(): void
    {
        tenancy()->initialize($this->testTenant);
        $form = $this->seriesForm();
        $field = $this->seriesCodeField($form);

        $older = $this->openSeriesSubmission($form, $field, 'ATC-BDD-P-001');
        $newer = $this->openSeriesSubmission($form, $field, 'ATC-BDD-P-002');
        ControlledDocument::query()->where('document_code', 'ATC-BDD-P-001')->update(['title' => 'Older procedure']);
        ControlledDocument::query()->where('document_code', 'ATC-BDD-P-002')->update(['title' => 'Newer procedure']);

        $newer->status = EApprovalSubmissionStatus::APPROVED;
        $newer->save();
        app(ControlledDocumentEApprovalHookService::class)
            ->afterSubmissionMutation($newer->fresh(['form', 'values.field', 'attachments']), $this->testTenantAdmin);

        $published = ControlledDocument::query()->where('title', 'Newer procedure')->first();
        $waiting = ControlledDocument::query()->where('title', 'Older procedure')->first();
        $this->assertNotNull($published);
        $this->assertNotNull($waiting);
        $this->assertSame('ATC-BDD-P-001', $published->document_code);
        $this->assertSame(ControlledDocumentStatus::PUBLISHED, $published->status);
        $this->assertSame('ATC-BDD-P-002', $waiting->document_code);
        $this->assertSame(ControlledDocumentStatus::PENDING, $waiting->status);
        $newer->refresh();
        $older->refresh();
        $this->assertSame('ATC-BDD-P-001', $newer->document_no);
        $this->assertSame('ATC-BDD-P-002', $older->document_no);
        $this->assertSame('ATC-BDD-P-001', EApprovalFormValue::query()->where('submission_id', $newer->id)->value('value'));
        $this->assertSame('ATC-BDD-P-002', EApprovalFormValue::query()->where('submission_id', $older->id)->value('value'));
        tenancy()->end();
    }

    public function test_pending_codes_below_the_one_published_each_move_up_one(): void
    {
        tenancy()->initialize($this->testTenant);
        $form = $this->seriesForm();
        $field = $this->seriesCodeField($form);

        $first = $this->openSeriesSubmission($form, $field, 'ATC-BDD-P-001');
        $second = $this->openSeriesSubmission($form, $field, 'ATC-BDD-P-002');
        $third = $this->openSeriesSubmission($form, $field, 'ATC-BDD-P-003');
        ControlledDocument::query()->where('document_code', 'ATC-BDD-P-001')->update(['title' => 'First waiting']);
        ControlledDocument::query()->where('document_code', 'ATC-BDD-P-002')->update(['title' => 'Second waiting']);
        ControlledDocument::query()->where('document_code', 'ATC-BDD-P-003')->update(['title' => 'Published first']);

        $third->status = EApprovalSubmissionStatus::APPROVED;
        $third->save();
        app(ControlledDocumentEApprovalHookService::class)
            ->afterSubmissionMutation($third->fresh(['form', 'values.field', 'attachments']), $this->testTenantAdmin);

        $this->assertSame('ATC-BDD-P-001', ControlledDocument::query()->where('title', 'Published first')->value('document_code'));
        $this->assertSame(ControlledDocumentStatus::PUBLISHED, ControlledDocument::query()->where('title', 'Published first')->value('status'));
        $this->assertSame('ATC-BDD-P-002', ControlledDocument::query()->where('title', 'First waiting')->value('document_code'));
        $this->assertSame(ControlledDocumentStatus::PENDING, ControlledDocument::query()->where('title', 'First waiting')->value('status'));
        $this->assertSame('ATC-BDD-P-003', ControlledDocument::query()->where('title', 'Second waiting')->value('document_code'));
        $first->refresh();
        $second->refresh();
        $third->refresh();
        $this->assertSame('ATC-BDD-P-002', $first->document_no);
        $this->assertSame('ATC-BDD-P-003', $second->document_no);
        $this->assertSame('ATC-BDD-P-001', $third->document_no);
        tenancy()->end();
    }

    public function test_a_published_lower_number_is_not_given_away(): void
    {
        tenancy()->initialize($this->testTenant);
        $form = $this->seriesForm();
        $field = $this->seriesCodeField($form);
        ControlledDocument::query()->create([
            'id' => (string) Str::uuid(),
            'document_code' => 'ATC-BDD-P-001',
            'title' => 'Already published',
            'current_revision' => 0,
            'status' => ControlledDocumentStatus::PUBLISHED,
            'published_at' => now(),
        ]);

        $second = $this->openSeriesSubmission($form, $field, 'ATC-BDD-P-002');
        $third = $this->openSeriesSubmission($form, $field, 'ATC-BDD-P-003');
        ControlledDocument::query()->where('document_code', 'ATC-BDD-P-002')->update(['title' => 'Still waiting']);
        ControlledDocument::query()->where('document_code', 'ATC-BDD-P-003')->update(['title' => 'Publishes next']);

        $third->status = EApprovalSubmissionStatus::APPROVED;
        $third->save();
        app(ControlledDocumentEApprovalHookService::class)
            ->afterSubmissionMutation($third->fresh(['form', 'values.field', 'attachments']), $this->testTenantAdmin);

        $kept = ControlledDocument::query()->where('document_code', 'ATC-BDD-P-001')->first();
        $this->assertNotNull($kept);
        $this->assertSame('Already published', $kept->title);
        $this->assertSame(ControlledDocumentStatus::PUBLISHED, $kept->status);
        $this->assertSame('ATC-BDD-P-002', ControlledDocument::query()->where('title', 'Publishes next')->value('document_code'));
        $this->assertSame('ATC-BDD-P-003', ControlledDocument::query()->where('title', 'Still waiting')->value('document_code'));
        $second->refresh();
        $third->refresh();
        $this->assertSame('ATC-BDD-P-003', $second->document_no);
        $this->assertSame('ATC-BDD-P-002', $third->document_no);
        tenancy()->end();
    }

    private function seriesForm(): EApprovalForm
    {
        return EApprovalForm::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'ISO Approval',
            'status' => 'published',
            'metadata_json' => json_encode([
                'controlledDocumentSync' => ['enabled' => true],
            ], JSON_THROW_ON_ERROR),
        ]);
    }

    private function seriesCodeField(EApprovalForm $form): EApprovalFormField
    {
        return EApprovalFormField::query()->create([
            'id' => (string) Str::uuid(),
            'form_id' => $form->id,
            'type' => 'text',
            'name' => 'document_code',
            'label' => 'Document code',
        ]);
    }

    private function openSeriesSubmission(EApprovalForm $form, EApprovalFormField $field, string $code): EApprovalSubmission
    {
        $submission = EApprovalSubmission::query()->create([
            'id' => (string) Str::uuid(),
            'document_no' => $code,
            'form_id' => $form->id,
            'requestor_id' => $this->testTenantAdmin->id,
            'status' => EApprovalSubmissionStatus::PENDING,
            'current_step' => 1,
        ]);
        EApprovalFormValue::query()->create([
            'id' => (string) Str::uuid(),
            'submission_id' => $submission->id,
            'field_id' => $field->id,
            'value' => $code,
        ]);
        app(ControlledDocumentEApprovalHookService::class)
            ->afterSubmissionOpened($submission->fresh(['form']), $this->testTenantAdmin);

        return $submission->fresh();
    }

    private function createViewerUser(): TenantUser
    {
        tenancy()->initialize($this->testTenant);
        $user = TenantUser::query()->create([
            'name' => 'Docs Viewer',
            'email' => 'docs.viewer@test.localhost',
            'password' => 'password',
            'is_active' => true,
        ]);
        $user->assignRole('viewer');
        tenancy()->end();

        return $user;
    }
}

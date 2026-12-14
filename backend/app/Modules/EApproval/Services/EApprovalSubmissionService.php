<?php

declare(strict_types=1);

namespace App\Modules\EApproval\Services;

use App\Core\Support\AllowlistedSort;
use App\Modules\Documents\Services\ControlledDocumentEApprovalHookService;
use App\Modules\Documents\Services\ControlledDocumentEApprovalValuesService;
use App\Modules\EApproval\Models\EApprovalAuditLog;
use App\Modules\EApproval\Models\EApprovalForm;
use App\Modules\EApproval\Models\EApprovalFormValue;
use App\Modules\EApproval\Models\EApprovalRequestApproval;
use App\Modules\EApproval\Models\EApprovalSubmission;
use App\Modules\EApproval\Support\EApprovalApprovalStatus;
use App\Modules\EApproval\Support\EApprovalAwaitingApproverFilter;
use App\Modules\EApproval\Support\EApprovalFormRequestAccessSupport;
use App\Modules\EApproval\Support\EApprovalFormWorkflowOptions;
use App\Modules\EApproval\Support\EApprovalRevisionRouting;
use App\Modules\EApproval\Support\EApprovalRoleFieldAccess;
use App\Modules\EApproval\Support\EApprovalSubmissionFieldFilter;
use App\Modules\EApproval\Support\EApprovalSubmissionSearchFields;
use App\Modules\EApproval\Support\EApprovalSubmissionStatus;
use App\Modules\Identity\Models\TenantUser;
use App\Modules\Workspace\Support\WorkspaceAuditChanges;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class EApprovalSubmissionService
{
    private const SORTABLE = [
        'document_no',
        'status',
        'current_step',
        'created_at',
        'updated_at',
    ];

    public function __construct(
        private readonly EApprovalDocumentSequenceService $documentNumbers,
        private readonly EApprovalSubmissionSnapshotService $snapshots,
        private readonly SubmissionWorkflowService $workflow,
        private readonly EApprovalSubmissionLifecycleService $lifecycle,
        private readonly EApprovalFormValueDisplayService $valueDisplay,
        private readonly EApprovalSubmissionValuesValidator $valuesValidator,
        private readonly EApprovalAuditLogger $audit,
        private readonly EApprovalInAppNotificationService $inApp,
        private readonly EApprovalNotificationDispatcher $mail,
        private readonly EApprovalSubmissionParentLinkService $parentLinks,
        private readonly EApprovalSubmissionRelatedService $relatedSubmissions,
        private readonly EApprovalDocumentLinkService $documentLinks,
        private readonly EApprovalSubmissionFinanceAuditService $financeAudit,
        private readonly EApprovalFieldComputedService $computedFields,
        private readonly EApprovalSubmissionWorkflowPreparer $workflowPreparer,
        private readonly ControlledDocumentEApprovalValuesService $controlledDocumentValues,
        private readonly ControlledDocumentEApprovalHookService $controlledDocumentHook,
        private readonly EApprovalFinanceStageService $financeStage,
        private readonly EApprovalRoleFieldAccess $roleAccess,
    ) {}

    public function paginate(
        TenantUser $viewer,
        int $page,
        int $perPage,
        string $search,
        ?string $status,
        bool $canViewAll,
        ?string $formId = null,
        ?string $from = null,
        ?string $to = null,
        ?array $eagerFieldNames = null,
        ?array $formIds = null,
        ?string $sort = null,
        ?string $subsidiary = null,
        ?string $department = null,
        ?string $awaitingApproverId = null,
        ?array $onlyIds = null,
    ): LengthAwarePaginator {
        $query = EApprovalSubmission::query();

        if ($formIds !== null && $formIds !== []) {
            $query->whereIn('form_id', $formIds);
        } elseif ($formId !== null && $formId !== '') {
            $query->where('form_id', $formId);
        }

        if ($onlyIds !== null) {
            if ($onlyIds === []) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('id', $onlyIds);
            }
        }

        if (! $canViewAll) {
            $query->where(static function ($q) use ($viewer): void {
                $q->where('requestor_id', $viewer->id)
                    ->orWhereIn('id', EApprovalRequestApproval::query()
                        ->where('approver_id', $viewer->id)
                        ->select('submission_id'));
            });
        }

        if ($status !== null && $status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $scopeFormIdsForSearch = $formIds !== null && $formIds !== []
                ? $formIds
                : (($formId !== null && $formId !== '') ? [$formId] : []);
            EApprovalSubmissionSearchFields::applySearch(
                $query,
                $search,
                $scopeFormIdsForSearch,
                $eagerFieldNames,
            );
        }

        if ($from !== null && $from !== '') {
            $query->where('created_at', '>=', $from);
        }

        if ($to !== null && $to !== '') {
            $query->where('created_at', '<=', $to);
        }

        $scopeFormIds = $formIds !== null && $formIds !== []
            ? $formIds
            : (($formId !== null && $formId !== '') ? [$formId] : []);
        // Apply subsidiary/department even without a form scope (global submissions list).
        EApprovalSubmissionFieldFilter::applyWorkspaceColumnFilters($query, $scopeFormIds, [
            'subsidiary' => $subsidiary,
            'department' => $department,
        ]);

        if ($awaitingApproverId !== null && trim($awaitingApproverId) !== '') {
            EApprovalAwaitingApproverFilter::apply($query, $awaitingApproverId);
        }

        $query->with([
            'form:id,name',
            'form.workflowTemplate.steps:id,template_id,step_order',
            'requestor:id,name,email',
            'approvals.step:id,step_order',
            'approvals.approver:id,name,email',
            'publicationTrainings.user:id,name',
            'values' => static function ($relation) use ($eagerFieldNames): void {
                $names = ['subsidiary', 'department'];
                if ($eagerFieldNames !== null && $eagerFieldNames !== []) {
                    $names = array_values(array_unique([...$names, ...$eagerFieldNames]));
                }
                $relation
                    ->whereHas('field', static fn ($field) => $field->whereIn('name', $names))
                    ->with(['field:id,name']);
            },
        ]);

        [$column, $direction] = AllowlistedSort::resolve(
            (string) ($sort ?? 'created_at:desc'),
            self::SORTABLE,
            'created_at',
            'desc',
        );
        $query->orderBy($column, $direction);

        return $query->paginate($perPage, ['*'], 'page', $page);
    }

    public function assertCanView(EApprovalSubmission $submission, TenantUser $viewer, bool $canViewAll): void
    {
        if ($canViewAll) {
            return;
        }

        if ((string) $submission->requestor_id === (string) $viewer->id) {
            return;
        }

        $isApprover = EApprovalRequestApproval::query()
            ->where('submission_id', $submission->id)
            ->where('approver_id', $viewer->id)
            ->exists();

        if ($isApprover) {
            return;
        }

        if (app(EApprovalPublicationTrainingService::class)->isInvitee($submission, $viewer)) {
            return;
        }

        throw ValidationException::withMessages([
            'submission' => [__('You cannot access this submission.')],
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function create(
        string $formId,
        array $values,
        TenantUser $requestor,
        ?string $parentSubmissionId = null,
        ?string $forceCurrentApproverId = null,
        array $attachmentCountsByFieldName = [],
        ?TenantUser $recordedRequestor = null,
    ): EApprovalSubmission {
        $values = $this->guardWritableValues($requestor, $values);
        $form = EApprovalForm::query()->with(['fields', 'workflowTemplate.steps'])->find($formId);
        if ($form === null) {
            throw ValidationException::withMessages(['form_id' => [__('Form not found.')]]);
        }

        if ($form->status === 'draft') {
            throw ValidationException::withMessages(['form_id' => [__('This form is not published yet.')]]);
        }

        if ($form->accepts_new_submissions === false) {
            throw ValidationException::withMessages(['form_id' => [__('This form is retired and no longer accepts new submissions.')]]);
        }

        $this->assertViewerCanStartForm($form, $requestor);
        $this->financeStage->assertCanSubmitCashAdvance($form, $requestor);

        $parentId = $this->resolveParentSubmissionId($parentSubmissionId, $requestor, $form, true);
        $values = $this->enrichValuesForParent($parentId, $form, $values);
        $values = $this->computedFields->apply($form, $values);
        $overspendWarning = $this->assertParentChildAmounts($form, $parentId, $values);
        $controlled = $this->controlledDocumentValues->prepareForSubmit(
            $form,
            $values,
            fn () => $this->documentNumbers->nextDocumentNumber($form, $values, $requestor),
        );
        $values = $controlled['values'];

        $this->valuesValidator->validate($form, $values, true, $attachmentCountsByFieldName, [], $requestor);

        $owner = $recordedRequestor ?? $requestor;

        return DB::connection('tenant')->transaction(function () use ($form, $values, $requestor, $owner, $parentId, $overspendWarning, $controlled, $forceCurrentApproverId) {
            $submissionId = (string) Str::uuid();
            $prepared = $this->workflowPreparer->prepare($form, $values, $submissionId, (string) $requestor->email);
            $documentNo = $controlled['document_no'];

            $submission = EApprovalSubmission::query()->create([
                'id' => $submissionId,
                'document_no' => $documentNo,
                'form_id' => $form->id,
                'requestor_id' => $owner->id,
                'parent_submission_id' => $parentId,
                'status' => EApprovalSubmissionStatus::PENDING,
                'current_step' => 1,
                'schema_snapshot_json' => $prepared['schema_snapshot_json'],
                'workflow_snapshot_json' => $prepared['workflow_snapshot_json'],
                'workflow_version_id' => $prepared['workflow_version_id'],
                'approval_policy_version_id' => $prepared['approval_policy_version_id'],
                'approval_policy_label' => $prepared['approval_policy_label'],
            ]);

            $this->persistValues($submission, $form, $values);
            $this->workflow->initiateWorkflow(
                $submission,
                $form,
                $values,
                $prepared['steps'],
                false,
                'initial',
                $forceCurrentApproverId,
            );
            $this->workflow->notifyCompiledExclusiveSkips($submission, $prepared['skipped_steps']);
            $this->audit->log('submission_created', $submission->id, $documentNo, $requestor);
            if ($prepared['approval_policy_label'] !== null) {
                $this->audit->log(
                    'approval_policy_applied',
                    $submission->id,
                    $prepared['approval_policy_label'],
                    $requestor,
                );
            }
            $this->financeAudit->logParentLinkChange((string) $submission->id, null, $parentId, $requestor);
            $this->logOverspendPolicyAllowedIfNeeded($overspendWarning, (string) $submission->id, $requestor);

            $fresh = $submission->fresh(['form', 'requestor', 'values.field', 'approvals.step', 'approvals.approver']);
            $this->controlledDocumentHook->afterSubmissionOpened($fresh, $requestor);

            return $fresh;
        });
    }

    public function findRequestorDraft(TenantUser $requestor, string $formId): ?EApprovalSubmission
    {
        return EApprovalSubmission::query()
            ->where('form_id', $formId)
            ->where('requestor_id', $requestor->id)
            ->where('status', EApprovalSubmissionStatus::DRAFT)
            ->orderByDesc('updated_at')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function createDraft(
        string $formId,
        array $values,
        TenantUser $requestor,
        ?string $parentSubmissionId = null,
        bool $updateParentLink = true,
        bool $forceNew = false,
    ): EApprovalSubmission {
        $values = $this->guardWritableValues($requestor, $values);
        if (! $forceNew) {
            $existing = $this->findRequestorDraft($requestor, $formId);
            if ($existing !== null) {
                return $this->updateDraft($existing, $values, $requestor, $parentSubmissionId, $updateParentLink);
            }
        }

        $form = EApprovalForm::query()->with(['fields', 'workflowTemplate.steps'])->find($formId);
        if ($form === null) {
            throw ValidationException::withMessages(['form_id' => [__('Form not found.')]]);
        }

        if ($form->status === 'draft') {
            throw ValidationException::withMessages(['form_id' => [__('This form is not published yet.')]]);
        }

        if ($form->accepts_new_submissions === false) {
            throw ValidationException::withMessages(['form_id' => [__('This form is retired and no longer accepts new submissions.')]]);
        }

        $this->assertViewerCanStartForm($form, $requestor);

        $parentId = $this->resolveParentSubmissionId($parentSubmissionId, $requestor, $form, $updateParentLink);
        $values = $this->enrichValuesForParent($parentId, $form, $values);
        $values = $this->computedFields->apply($form, $values);
        $values = $this->controlledDocumentValues->prepareForDraft($form, $values);
        $overspendWarning = $this->assertParentChildAmounts($form, $parentId, $values);

        $this->valuesValidator->validate($form, $values, false, [], [], $requestor);

        return DB::connection('tenant')->transaction(function () use ($form, $values, $requestor, $parentId, $overspendWarning) {
            $snapshot = $this->snapshots->capture($form);
            $draftNo = 'DRAFT-'.strtoupper(substr(str_replace('-', '', (string) Str::uuid()), 0, 8));

            $submission = EApprovalSubmission::query()->create([
                'id' => (string) Str::uuid(),
                'document_no' => $draftNo,
                'form_id' => $form->id,
                'requestor_id' => $requestor->id,
                'parent_submission_id' => $parentId,
                'status' => EApprovalSubmissionStatus::DRAFT,
                'current_step' => 0,
                'schema_snapshot_json' => $snapshot['schema_snapshot_json'],
                'workflow_snapshot_json' => $snapshot['workflow_snapshot_json'],
                'workflow_version_id' => $snapshot['workflow_version_id'],
            ]);

            $this->persistValues($submission, $form, $values);
            $this->audit->log('submission_draft_saved', $submission->id, $draftNo, $requestor);
            $this->financeAudit->logParentLinkChange((string) $submission->id, null, $parentId, $requestor);
            $this->logOverspendPolicyAllowedIfNeeded($overspendWarning, (string) $submission->id, $requestor);

            return $submission->fresh(['form', 'requestor', 'values.field']);
        });
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function updateDraft(
        EApprovalSubmission $submission,
        array $values,
        TenantUser $requestor,
        ?string $parentSubmissionId = null,
        bool $updateParentLink = false,
    ): EApprovalSubmission {
        $values = $this->guardWritableValues($requestor, $values, $submission);
        $this->assertDraftOwner($submission, $requestor);

        $previousParentId = $submission->parent_submission_id;
        $form = EApprovalForm::query()->with('fields')->findOrFail($submission->form_id);
        $parentId = $this->resolveParentSubmissionId(
            $parentSubmissionId,
            $requestor,
            $form,
            $updateParentLink,
            $submission->parent_submission_id,
            (string) $submission->id,
        );
        $values = $this->enrichValuesForParent($parentId, $form, $values);
        $values = $this->computedFields->apply($form, $values);
        $values = $this->controlledDocumentValues->prepareForDraft($form, $values);
        $overspendWarning = $this->assertParentChildAmounts($form, $parentId, $values, (string) $submission->id);
        $this->valuesValidator->validate($form, $values, false, [], [], $requestor);

        return DB::connection('tenant')->transaction(function () use ($submission, $form, $values, $requestor, $parentId, $updateParentLink, $overspendWarning, $previousParentId) {
            EApprovalFormValue::query()->where('submission_id', $submission->id)->delete();
            $this->persistValues($submission, $form, $values);
            if ($updateParentLink) {
                $submission->parent_submission_id = $parentId;
            }
            $submission->touch();
            $submission->save();
            $this->audit->log('submission_draft_saved', $submission->id, $submission->document_no, $requestor);
            $this->financeAudit->logParentLinkChange(
                (string) $submission->id,
                $previousParentId,
                $submission->parent_submission_id,
                $requestor,
            );
            $this->logOverspendPolicyAllowedIfNeeded($overspendWarning, (string) $submission->id, $requestor);

            return $submission->fresh(['form', 'requestor', 'values.field']);
        });
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function submitDraft(
        EApprovalSubmission $submission,
        array $values,
        TenantUser $requestor,
        ?string $parentSubmissionId = null,
        bool $updateParentLink = false,
    ): EApprovalSubmission {
        $values = $this->guardWritableValues($requestor, $values, $submission);
        $this->assertDraftOwner($submission, $requestor);

        $formForGuard = EApprovalForm::query()->find($submission->form_id);
        if ($formForGuard instanceof EApprovalForm) {
            $this->financeStage->assertCanSubmitCashAdvance($formForGuard, $requestor);
        }

        $previousParentId = $submission->parent_submission_id;
        $form = EApprovalForm::query()->with(['fields', 'workflowTemplate.steps'])->findOrFail($submission->form_id);
        $parentId = $this->resolveParentSubmissionId(
            $parentSubmissionId,
            $requestor,
            $form,
            $updateParentLink,
            $submission->parent_submission_id,
            (string) $submission->id,
        );
        $values = $this->enrichValuesForParent($parentId, $form, $values);
        $values = $this->computedFields->apply($form, $values);
        $overspendWarning = $this->assertParentChildAmounts($form, $parentId, $values, (string) $submission->id);
        $controlled = $this->controlledDocumentValues->prepareForSubmit(
            $form,
            $values,
            fn () => $this->documentNumbers->nextDocumentNumber($form, $values, $requestor),
        );
        $values = $controlled['values'];
        $this->valuesValidator->validate(
            $form,
            $values,
            true,
            $this->attachmentCountsByFieldName($submission),
            $this->attachmentSlotsByFieldName($submission),
            $requestor,
        );

        return DB::connection('tenant')->transaction(function () use ($submission, $form, $values, $requestor, $parentId, $updateParentLink, $overspendWarning, $previousParentId, $controlled) {
            $documentNo = $controlled['document_no'];
            $prepared = $this->workflowPreparer->prepare($form, $values, (string) $submission->id, (string) $requestor->email);

            EApprovalFormValue::query()->where('submission_id', $submission->id)->delete();

            $submission->fill([
                'document_no' => $documentNo,
                'status' => EApprovalSubmissionStatus::PENDING,
                'current_step' => 1,
                'schema_snapshot_json' => $prepared['schema_snapshot_json'],
                'workflow_snapshot_json' => $prepared['workflow_snapshot_json'],
                'workflow_version_id' => $prepared['workflow_version_id'],
                'approval_policy_version_id' => $prepared['approval_policy_version_id'],
                'approval_policy_label' => $prepared['approval_policy_label'],
            ]);
            if ($updateParentLink || $submission->parent_submission_id === null) {
                $submission->parent_submission_id = $parentId;
            }
            $submission->save();

            $this->persistValues($submission, $form, $values);
            $this->workflow->initiateWorkflow($submission, $form, $values, $prepared['steps']);
            $this->workflow->notifyCompiledExclusiveSkips($submission, $prepared['skipped_steps']);
            $this->audit->log('submission_created', $submission->id, $documentNo, $requestor);
            if ($prepared['approval_policy_label'] !== null) {
                $this->audit->log(
                    'approval_policy_applied',
                    $submission->id,
                    $prepared['approval_policy_label'],
                    $requestor,
                );
            }
            $this->financeAudit->logParentLinkChange(
                (string) $submission->id,
                $previousParentId,
                $submission->parent_submission_id,
                $requestor,
            );
            $this->logOverspendPolicyAllowedIfNeeded($overspendWarning, (string) $submission->id, $requestor);

            $fresh = $submission->fresh(['form', 'requestor', 'values.field', 'approvals.step', 'approvals.approver']);
            $this->controlledDocumentHook->afterSubmissionOpened($fresh, $requestor);

            return $fresh;
        });
    }

    public function cancel(EApprovalSubmission $submission, TenantUser $actor): EApprovalSubmission
    {
        if ((string) $submission->requestor_id !== (string) $actor->id) {
            throw ValidationException::withMessages([
                'submission' => [__('Only the requestor can cancel this submission.')],
            ]);
        }

        $cancellable = [
            EApprovalSubmissionStatus::PENDING,
            EApprovalSubmissionStatus::DRAFT,
            EApprovalSubmissionStatus::RETURNED,
        ];
        if (! in_array($submission->status, $cancellable, true)) {
            throw ValidationException::withMessages([
                'status' => [__('Only draft, pending, or returned submissions can be cancelled.')],
            ]);
        }

        $wasPending = $submission->status === EApprovalSubmissionStatus::PENDING
            || $submission->status === EApprovalSubmissionStatus::RETURNED;
        $previousStatus = (string) $submission->status;

        $pendingApproverIds = [];
        if ($wasPending) {
            $pendingApproverIds = EApprovalRequestApproval::query()
                ->where('submission_id', $submission->id)
                ->where('status', EApprovalApprovalStatus::PENDING)
                ->whereNotNull('approver_id')
                ->pluck('approver_id')
                ->map(static fn ($id) => (string) $id)
                ->unique()
                ->values()
                ->all();
        }

        $submission->status = EApprovalSubmissionStatus::CANCELLED;
        $submission->current_step = 0;
        $submission->save();

        if ($wasPending) {
            // Clear open-path rows so the workflow diagram cannot keep showing Pending.
            EApprovalRequestApproval::query()
                ->where('submission_id', $submission->id)
                ->whereIn('status', [
                    EApprovalApprovalStatus::PENDING,
                    EApprovalApprovalStatus::INVALIDATED,
                ])
                ->update(['status' => EApprovalApprovalStatus::CANCELLED]);
        }

        $this->audit->log(
            'submission_cancelled',
            $submission->id,
            $submission->document_no,
            $actor,
            WorkspaceAuditChanges::of([
                'status' => [
                    'from' => $previousStatus,
                    'to' => EApprovalSubmissionStatus::CANCELLED,
                ],
            ]),
            entityLabel: $submission->document_no,
        );

        $fresh = $submission->fresh(['form', 'requestor', 'values.field']);
        $this->controlledDocumentHook->afterSubmissionClosed($fresh);
        $this->notifySubmissionCancelled($fresh, $actor, $pendingApproverIds);

        return $fresh;
    }

    /**
     * @param  list<string>  $pendingApproverIds
     */
    private function notifySubmissionCancelled(
        EApprovalSubmission $submission,
        TenantUser $actor,
        array $pendingApproverIds,
    ): void {
        $requestorId = (string) ($submission->requestor_id ?? '');
        $recipientIds = $pendingApproverIds;
        if ($requestorId !== '') {
            $recipientIds[] = $requestorId;
        }

        $recipientIds = array_values(array_unique(array_filter($recipientIds)));
        $actorName = $actor->name;

        foreach ($recipientIds as $recipientId) {
            $this->inApp->notify(
                $recipientId,
                'cancelled',
                (string) $submission->id,
                __('Request :doc was cancelled.', ['doc' => $submission->document_no]),
                submission: $submission,
                actor: $actor,
            );
            $this->mail->dispatchCancelled($submission, $recipientId, $actorName);
        }
    }

    /**
     * A revised subsidiary (or department) belongs on a number for that series.
     * The previous number goes back into its own series.
     *
     * @param  array<string, mixed>  $values
     */
    private function reissueDocumentNumberForValues(
        EApprovalSubmission $submission,
        EApprovalForm $form,
        array $values,
        TenantUser $actor,
    ): void {
        if (! $form->doc_no_custom_enabled) {
            return;
        }

        $current = trim((string) $submission->document_no);
        if ($current === '' || preg_match('/-R\d+$/i', $current) === 1) {
            return;
        }

        $prefix = $this->documentNumbers->prefixFor($form, $values, $actor);
        if ($this->documentNumbers->issuedNumberUsesPrefix($current, $prefix)) {
            return;
        }

        $next = $this->documentNumbers->nextDocumentNumber($form, $values, $actor);
        $submission->document_no = $next;
        $submission->save();
        $this->documentNumbers->releaseDocumentCode($current);
        $this->audit->log('document_no_reissued', $submission->id, $current.' -> '.$next, $actor);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function resubmit(EApprovalSubmission $submission, array $values, TenantUser $actor): EApprovalSubmission
    {
        if (! in_array($submission->status, [EApprovalSubmissionStatus::RETURNED, EApprovalSubmissionStatus::REJECTED], true)
            && ! $actor->can('e_approval:forms:manage')) {
            throw ValidationException::withMessages([
                'submission' => [__('This submission cannot be resubmitted.')],
            ]);
        }

        if ((string) $submission->requestor_id !== (string) $actor->id && ! $actor->can('e_approval:forms:manage')) {
            throw ValidationException::withMessages([
                'submission' => [__('Only the requestor can resubmit.')],
            ]);
        }

        $form = EApprovalForm::query()->with(['fields', 'workflowTemplate.steps'])->findOrFail($submission->form_id);
        $values = $this->guardWritableValues($actor, $values, $submission);

        $overspendWarning = $this->assertLinkedParentAmounts($submission, $form, $values);
        $this->valuesValidator->validate(
            $form,
            $values,
            true,
            $this->attachmentCountsByFieldName($submission),
            $this->attachmentSlotsByFieldName($submission),
            $actor,
        );

        $previousValues = $this->currentValuesMap($submission);
        $revisionConfig = EApprovalRevisionRouting::fromFormMetadata(
            is_array($form->metadata_json) ? $form->metadata_json : [],
        );
        $routingDecision = $this->resolveRevisionResubmitRouting(
            $submission,
            $form,
            $values,
            $previousValues,
            $revisionConfig,
        );

        return DB::connection('tenant')->transaction(function () use (
            $submission,
            $form,
            $values,
            $actor,
            $overspendWarning,
            $routingDecision,
        ) {
            EApprovalFormValue::query()->where('submission_id', $submission->id)->delete();

            $this->reissueDocumentNumberForValues($submission, $form, $values, $actor);

            $submission->loadMissing('requestor');
            $prepared = $this->workflowPreparer->prepare(
                $form,
                $values,
                (string) $submission->id,
                $submission->requestor?->email,
            );
            $currentCycle = max(1, (int) ($submission->approval_cycle ?: 1));
            $willResume = $routingDecision['routed'] === EApprovalRevisionRouting::RESUME_RETURNING_STEP;
            $nextCycle = $willResume ? $currentCycle : $currentCycle + 1;

            $submission->fill([
                'status' => EApprovalSubmissionStatus::PENDING,
                'schema_snapshot_json' => $prepared['schema_snapshot_json'],
                'workflow_snapshot_json' => $prepared['workflow_snapshot_json'],
                'workflow_version_id' => $prepared['workflow_version_id'],
                'approval_policy_version_id' => $prepared['approval_policy_version_id'],
                'approval_policy_label' => $prepared['approval_policy_label'],
                'approval_cycle' => $nextCycle,
                'last_revision_routing' => $routingDecision['routed'],
                'last_revision_routing_reason' => $routingDecision['reason'],
                'force_full_restart' => false,
            ]);

            if ($willResume) {
                $submission->current_step = (int) $routingDecision['target_step'];
                $submission->save();
                $this->persistValues($submission, $form, $values);

                $resumeResult = $this->workflow->resumeWorkflowAtStep(
                    $submission,
                    $form,
                    $values,
                    (int) $routingDecision['target_step'],
                    $prepared['steps'],
                );
                $submission->last_revision_routing = $resumeResult['routed'];
                $submission->last_revision_routing_reason = $resumeResult['reason'];
                $submission->returned_from_step = null;
                $submission->save();
            } else {
                // Prior-cycle decisions become historical; rebuild pending queue from step 1.
                EApprovalRequestApproval::query()
                    ->where('submission_id', $submission->id)
                    ->whereIn('status', [
                        EApprovalApprovalStatus::APPROVED,
                        EApprovalApprovalStatus::ACKNOWLEDGED,
                        EApprovalApprovalStatus::PENDING,
                        EApprovalApprovalStatus::INVALIDATED,
                        EApprovalApprovalStatus::CANCELLED,
                    ])
                    ->update([
                        'status' => EApprovalApprovalStatus::SUPERSEDED,
                        'remarks' => __('Superseded by full workflow restart.'),
                        'acted_at' => now(),
                    ]);

                $submission->current_step = 1;
                $submission->returned_from_step = null;
                $submission->save();
                $this->persistValues($submission, $form, $values);
                $this->workflow->initiateWorkflow(
                    $submission,
                    $form,
                    $values,
                    $prepared['steps'],
                    preserveHistoricalApprovals: true,
                    notifyMode: 'restart',
                );
            }

            $this->workflow->notifyCompiledExclusiveSkips($submission, $prepared['skipped_steps']);

            $this->audit->log(
                'submission_resubmitted',
                $submission->id,
                sprintf(
                    'routing=%s reason=%s step=%s',
                    (string) $submission->last_revision_routing,
                    (string) $submission->last_revision_routing_reason,
                    (string) $submission->current_step,
                ),
                $actor,
            );
            if ($prepared['approval_policy_label'] !== null) {
                $this->audit->log(
                    'approval_policy_applied',
                    $submission->id,
                    $prepared['approval_policy_label'],
                    $actor,
                );
            }
            $this->logOverspendPolicyAllowedIfNeeded($overspendWarning, (string) $submission->id, $actor);

            $fresh = $submission->fresh(['form', 'requestor', 'values.field', 'approvals.step', 'approvals.approver']);
            $this->controlledDocumentHook->afterSubmissionOpened($fresh, $actor);

            return $fresh;
        });
    }

    /**
     * @param  array<string, mixed>  $newValues
     * @param  array<string, mixed>  $previousValues
     * @param  array{routing: string, material_fields: list<string>, approver_can_force_full_restart: bool}  $revisionConfig
     * @return array{routed: string, reason: string, target_step: int|null}
     */
    private function resolveRevisionResubmitRouting(
        EApprovalSubmission $submission,
        EApprovalForm $form,
        array $newValues,
        array $previousValues,
        array $revisionConfig,
    ): array {
        // Rejected submissions always restart.
        if ((string) $submission->status === EApprovalSubmissionStatus::REJECTED) {
            return [
                'routed' => EApprovalRevisionRouting::RESTART_FROM_START,
                'reason' => EApprovalRevisionRouting::REASON_DEFAULT,
                'target_step' => 1,
            ];
        }

        if ($revisionConfig['routing'] !== EApprovalRevisionRouting::RESUME_RETURNING_STEP) {
            return [
                'routed' => EApprovalRevisionRouting::RESTART_FROM_START,
                'reason' => EApprovalRevisionRouting::REASON_FORM_SETTING,
                'target_step' => 1,
            ];
        }

        if ((bool) $submission->force_full_restart) {
            return [
                'routed' => EApprovalRevisionRouting::RESTART_FROM_START,
                'reason' => EApprovalRevisionRouting::REASON_FORCE_FLAG,
                'target_step' => 1,
            ];
        }

        $returnedFromStep = (int) ($submission->returned_from_step ?? 0);
        if ($returnedFromStep < 1) {
            return [
                'routed' => EApprovalRevisionRouting::RESTART_FROM_START,
                'reason' => EApprovalRevisionRouting::REASON_MISSING_RETURN_STEP,
                'target_step' => 1,
            ];
        }

        if ($this->materialFieldsChanged($revisionConfig['material_fields'], $previousValues, $newValues)) {
            return [
                'routed' => EApprovalRevisionRouting::RESTART_FROM_START,
                'reason' => EApprovalRevisionRouting::REASON_MATERIAL_FIELDS,
                'target_step' => 1,
            ];
        }

        if (! $this->workflow->stepOrderIsActivatable($submission, $form, $newValues, $returnedFromStep)) {
            return [
                'routed' => EApprovalRevisionRouting::RESTART_FROM_START,
                'reason' => EApprovalRevisionRouting::REASON_STEP_CONDITION,
                'target_step' => 1,
            ];
        }

        return [
            'routed' => EApprovalRevisionRouting::RESUME_RETURNING_STEP,
            'reason' => EApprovalRevisionRouting::REASON_RESUME,
            'target_step' => $returnedFromStep,
        ];
    }

    /**
     * @param  list<string>  $materialFields
     * @param  array<string, mixed>  $previousValues
     * @param  array<string, mixed>  $newValues
     */
    private function materialFieldsChanged(array $materialFields, array $previousValues, array $newValues): bool
    {
        foreach ($materialFields as $field) {
            $before = $this->normalizeComparableValue($previousValues[$field] ?? null);
            $after = $this->normalizeComparableValue($newValues[$field] ?? null);
            if ($before !== $after) {
                return true;
            }
        }

        return false;
    }

    private function normalizeComparableValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_scalar($value)) {
            return trim((string) $value);
        }

        return (string) json_encode($value);
    }

    /**
     * @return array<string, mixed>
     */
    private function currentValuesMap(EApprovalSubmission $submission): array
    {
        $submission->loadMissing('values.field');
        $map = [];
        foreach ($submission->values as $row) {
            $key = $row->field?->name ?? (string) $row->field_id;
            $map[$key] = $row->value;
        }

        return $map;
    }

    /**
     * @return array<string, mixed>
     */
    public function toDetailPayload(EApprovalSubmission $submission, ?TenantUser $viewer = null): array
    {
        $submission->loadMissing(['form.workflowTemplate.steps', 'requestor', 'values.field', 'approvals.step', 'approvals.approver', 'attachments']);
        $snapshotFields = $this->snapshotFieldsFromSubmission($submission);
        $viewerContext = $this->viewerContext($submission, $viewer);

        return array_merge($submission->toListRow(), $this->lifecycle->manualFollowUpMeta($submission), [
            'form_schema_version_at_submit' => $this->schemaVersionFromSnapshot($submission),
            'workflow_version_id' => $submission->workflow_version_id,
            'approval_policy_version_id' => $submission->approval_policy_version_id,
            'approval_policy_label' => $submission->approval_policy_label,
            'workflow_policy' => $this->workflowPolicyMetaFromSnapshot($submission),
            'parent_submission_id' => $submission->parent_submission_id,
            'related_submissions' => $this->relatedSubmissions->listForSubmission($submission),
            'related_form_navigation' => $this->relatedSubmissions->relatedFormNavigation($submission->form),
            'form_fields' => $snapshotFields,
            'document_links' => $this->documentLinks->listOutgoing($submission),
            'incoming_document_links' => $this->documentLinks->listIncoming($submission),
            'values' => $this->valueDisplay->mapForApi($submission->values),
            'revision_baseline' => is_array($submission->revision_baseline_json) ? $submission->revision_baseline_json : null,
            'approvals' => $submission->approvals->map(static fn ($a) => $a->toListRow())->values()->all(),
            'attachments' => $submission->attachments->map(static fn ($a) => [
                'id' => (string) $a->id,
                'field_name' => $a->field_name,
                'file_name' => $a->file_name,
                'file_path' => $a->file_path,
                'created_at' => $a->created_at?->toIso8601String(),
                'metadata' => is_array($a->metadata) ? $a->metadata : null,
            ])->values()->all(),
            'viewer_is_requestor' => $viewerContext['viewer_is_requestor'],
            'viewer_pending_approval_id' => $viewerContext['viewer_pending_approval_id'],
            'optional_next' => $viewerContext['viewer_pending_approval_id']
                && EApprovalFormWorkflowOptions::optionalApproverEnabled(
                    is_array($submission->form?->metadata_json) ? $submission->form->metadata_json : null,
                )
                ? $this->workflow->optionalContinuation($submission)
                : null,
            'send_approved_files' => EApprovalFormWorkflowOptions::sendApprovedFiles(
                is_array($submission->form?->metadata_json) ? $submission->form->metadata_json : null,
            ),
            'request_comments' => EApprovalFormWorkflowOptions::requestCommentsEnabled(
                is_array($submission->form?->metadata_json) ? $submission->form->metadata_json : null,
            ),
            'publishes_on_approve' => (bool) $viewerContext['viewer_pending_approval_id']
                && EApprovalFormWorkflowOptions::sendApprovedFiles(
                    is_array($submission->form?->metadata_json) ? $submission->form->metadata_json : null,
                )
                && $this->workflow->publishesOnThisStep($submission),
            'sends_file_link' => (bool) $viewerContext['viewer_pending_approval_id']
                && EApprovalFormWorkflowOptions::sendApprovedFiles(
                    is_array($submission->form?->metadata_json) ? $submission->form->metadata_json : null,
                )
                && $this->workflow->currentStepSendsFileLink($submission),
            'revision_config' => EApprovalRevisionRouting::fromFormMetadata(
                is_array($submission->form?->metadata_json) ? $submission->form->metadata_json : [],
            ),
            'revision_routing_applied' => $submission->last_revision_routing
                ? [
                    'routing' => $submission->last_revision_routing,
                    'reason' => $submission->last_revision_routing_reason,
                    'current_step' => $submission->current_step,
                ]
                : null,
            ...$this->revisionFeedbackMeta($submission),
            'settlement_record' => $this->settlementRecord($submission),
            'settlement_balance' => $this->financeStage->settlementBalance($submission),
            'publication_training' => app(EApprovalPublicationTrainingService::class)->detail(
                $submission,
                $viewer,
                (bool) $viewer?->can('e_approval:forms:manage'),
            ),
            'awaits_publication_training' => app(EApprovalPublicationTrainingService::class)->awaitsTraining($submission),
        ]);
    }

    /**
     * Latest approver feedback when the requestor must revise or acknowledge rejection.
     *
     * @return array{
     *     revision_remarks: string|null,
     *     revision_remarks_at: string|null,
     *     revision_remarks_by: string|null
     * }
     */
    private function revisionFeedbackMeta(EApprovalSubmission $submission): array
    {
        $empty = [
            'revision_remarks' => null,
            'revision_remarks_at' => null,
            'revision_remarks_by' => null,
        ];

        $action = match ((string) $submission->status) {
            EApprovalSubmissionStatus::RETURNED => 'revision_requested',
            EApprovalSubmissionStatus::REJECTED => 'request_rejected',
            default => null,
        };

        if ($action === null) {
            return $empty;
        }

        /** @var EApprovalAuditLog|null $log */
        $log = EApprovalAuditLog::query()
            ->with('user:id,name')
            ->where('target_id', $submission->id)
            ->where('action', $action)
            ->orderByDesc('created_at')
            ->first();

        if ($log === null) {
            return $empty;
        }

        $remarks = trim((string) ($log->remarks ?? ''));

        return [
            'revision_remarks' => $remarks !== '' ? $remarks : null,
            'revision_remarks_at' => $log->created_at?->toIso8601String(),
            'revision_remarks_by' => $log->user?->name,
        ];
    }

    /**
     * Latest settlement capture. Paid, Received, and Settled mean the cash already moved.
     *
     * @return array{status: string, reference: string|null, date: string|null, amount: string|null}|null
     */
    private function settlementRecord(EApprovalSubmission $submission): ?array
    {
        $finance = is_array($submission->finance_json) ? $submission->finance_json : [];
        $entries = is_array($finance['settlement_captures'] ?? null) ? $finance['settlement_captures'] : [];
        $latest = null;
        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $status = strtolower(trim((string) ($entry['status'] ?? '')));
            if (! in_array($status, ['paid', 'received', 'settled', 'hold'], true)) {
                continue;
            }
            $latest = $entry;
            $latest['status'] = $status;
        }
        if ($latest === null) {
            return null;
        }

        $reference = trim((string) ($latest['reference'] ?? $finance['settlement_reference'] ?? ''));
        $date = trim((string) ($latest['date'] ?? ''));
        $amount = trim((string) ($finance['settlement_amount'] ?? ''));

        return [
            'status' => (string) $latest['status'],
            'reference' => $reference !== '' ? $reference : null,
            'date' => $date !== '' ? $date : null,
            'amount' => $amount !== '' ? $amount : null,
        ];
    }

    /**
     * @return array{viewer_is_requestor: bool, viewer_pending_approval_id: string|null}
     */
    private function viewerContext(EApprovalSubmission $submission, ?TenantUser $viewer): array
    {
        if ($viewer === null) {
            return [
                'viewer_is_requestor' => false,
                'viewer_pending_approval_id' => null,
            ];
        }

        $viewerIsRequestor = (string) $submission->requestor_id === (string) $viewer->id;
        $viewerPendingApprovalId = null;
        $viewerId = (string) $viewer->id;
        $currentStep = (int) $submission->current_step;
        $cycle = max(1, (int) ($submission->approval_cycle ?: 1));
        $delegation = app(EApprovalDelegationService::class);
        $activeStepIds = array_fill_keys(
            app(EApprovalSubmissionWorkflowResolver::class)->currentCompiledStepIds($submission),
            true,
        );

        $submissionIsOpen = in_array(
            (string) $submission->status,
            EApprovalSubmissionStatus::open(),
            true,
        );

        $pendingAtStep = $submissionIsOpen
            ? $submission->approvals
                ->filter(
                    static function (EApprovalRequestApproval $approval) use ($currentStep, $cycle, $activeStepIds): bool {
                        if ($approval->status !== EApprovalApprovalStatus::PENDING) {
                            return false;
                        }
                        if ((int) ($approval->step?->step_order ?? 0) !== $currentStep) {
                            return false;
                        }
                        $approvalCycle = (int) ($approval->approval_cycle ?: 1);
                        if ($approvalCycle !== $cycle) {
                            return false;
                        }
                        if ($activeStepIds !== [] && ! isset($activeStepIds[(string) $approval->step_id])) {
                            return false;
                        }

                        return true;
                    },
                )
                ->values()
            : collect();

        // Prefer the viewer's own pending row (critical for parallel any/all/N-of-M bands).
        /** @var EApprovalRequestApproval|null $pending */
        $pending = $pendingAtStep->first(
            static fn (EApprovalRequestApproval $approval): bool => (string) ($approval->approver_id ?? '') === $viewerId,
        );

        if ($pending === null) {
            $pending = $pendingAtStep->first(
                static fn (EApprovalRequestApproval $approval): bool => ($assignedId = (string) ($approval->approver_id ?? '')) !== ''
                    && $delegation->canActForApprover($viewer, $assignedId),
            );
        }

        // Forms managers may act on any pending member of the current step.
        if ($pending === null && $viewer->can('e_approval:forms:manage')) {
            $pending = $pendingAtStep->first();
        }

        if ($pending !== null) {
            $viewerPendingApprovalId = (string) $pending->id;
        }

        return [
            'viewer_is_requestor' => $viewerIsRequestor,
            'viewer_pending_approval_id' => $viewerPendingApprovalId,
        ];
    }

    /**
     * @return list<array{
     *     id: string,
     *     type: string|null,
     *     name: string|null,
     *     label: string|null,
     *     semantic_type: string|null,
     *     validation: mixed,
     *     options: mixed
     * }>
     */
    private function snapshotFieldsFromSubmission(EApprovalSubmission $submission): array
    {
        $raw = $submission->schema_snapshot_json;
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return [];
        }

        $fields = is_array($decoded) ? ($decoded['fields'] ?? null) : null;
        if (! is_array($fields)) {
            return [];
        }

        return collect($fields)
            ->filter(static fn ($f): bool => is_array($f))
            ->map(static function (array $field): array {
                return [
                    'id' => (string) ($field['id'] ?? ''),
                    'type' => isset($field['type']) ? (string) $field['type'] : null,
                    'name' => isset($field['name']) ? (string) $field['name'] : null,
                    'label' => isset($field['label']) ? (string) $field['label'] : null,
                    'semantic_type' => isset($field['semantic_type']) ? (string) $field['semantic_type'] : null,
                    'validation' => $field['validation'] ?? null,
                    'options' => $field['options'] ?? null,
                ];
            })
            ->values()
            ->all();
    }

    private function schemaVersionFromSnapshot(EApprovalSubmission $submission): ?int
    {
        $raw = $submission->schema_snapshot_json;
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }

        $version = is_array($decoded) ? ($decoded['form']['schema_version'] ?? null) : null;

        return is_numeric($version) ? (int) $version : null;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function assertDraftOwner(EApprovalSubmission $submission, TenantUser $requestor): void
    {
        if ($submission->status !== EApprovalSubmissionStatus::DRAFT) {
            throw ValidationException::withMessages([
                'submission' => [__('This submission is not a draft.')],
            ]);
        }

        if ((string) $submission->requestor_id !== (string) $requestor->id) {
            throw ValidationException::withMessages([
                'submission' => [__('You cannot edit this draft.')],
            ]);
        }
    }

    public function assertCanEditDraft(EApprovalSubmission $submission, TenantUser $requestor): void
    {
        $this->assertDraftOwner($submission, $requestor);
    }

    /**
     * The requestor can replace a file while the request is still in review.
     * The previous file stays, with its marks. The new file starts clean.
     */
    public function assertCanEditAttachments(EApprovalSubmission $submission, TenantUser $actor): void
    {
        $editable = [
            EApprovalSubmissionStatus::DRAFT,
            EApprovalSubmissionStatus::PENDING,
            EApprovalSubmissionStatus::RETURNED,
            EApprovalSubmissionStatus::REJECTED,
        ];

        if (! in_array($submission->status, $editable, true)) {
            throw ValidationException::withMessages([
                'submission' => [__('Attachments cannot be changed for this submission status.')],
            ]);
        }

        if ((string) $submission->requestor_id !== (string) $actor->id && ! $actor->can('e_approval:forms:manage')) {
            throw ValidationException::withMessages([
                'submission' => [__('Only the requestor can change attachments on this submission.')],
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function resolveParentSubmissionId(
        ?string $parentSubmissionId,
        TenantUser $requestor,
        EApprovalForm $form,
        bool $updateParentLink,
        ?string $existingParentId = null,
        ?string $currentSubmissionId = null,
    ): ?string {
        if ($updateParentLink) {
            return $this->parentLinks->resolve($parentSubmissionId, $requestor, $form, $currentSubmissionId);
        }

        if ($existingParentId !== null && $existingParentId !== '') {
            return $this->parentLinks->resolve($existingParentId, $requestor, $form, $currentSubmissionId);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function enrichValuesForParent(?string $parentId, EApprovalForm $form, array $values): array
    {
        if ($parentId === null) {
            return $values;
        }

        /** @var EApprovalSubmission $parent */
        $parent = EApprovalSubmission::query()->with('form')->findOrFail($parentId);

        return $this->parentLinks->enrichValues($parent, $form, $values);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array{
     *     policy_kind: string,
     *     parent_submission_id: string,
     *     amount: float,
     *     strict_open_balance: float|null,
     *     policy_max_amount: float|null,
     *     warning: string
     * }|null
     */
    public function assertLinkedParentAmounts(EApprovalSubmission $submission, EApprovalForm $form, array $values): ?array
    {
        $parentId = $submission->parent_submission_id;
        if ($parentId === null || $parentId === '') {
            return null;
        }

        return $this->assertParentChildAmounts($form, $parentId, $values, (string) $submission->id);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array{
     *     policy_kind: string,
     *     parent_submission_id: string,
     *     amount: float,
     *     strict_open_balance: float|null,
     *     policy_max_amount: float|null,
     *     warning: string
     * }|null
     */
    private function assertParentChildAmounts(
        EApprovalForm $form,
        ?string $parentId,
        array $values,
        ?string $excludeSubmissionId = null,
    ): ?array {
        if ($parentId === null || trim($parentId) === '') {
            return null;
        }

        return $this->parentLinks->assertChildAmounts($form, $parentId, $values, $excludeSubmissionId);
    }

    /**
     * @param  array{
     *     policy_kind: string,
     *     parent_submission_id: string,
     *     amount: float,
     *     strict_open_balance: float|null,
     *     policy_max_amount: float|null,
     *     warning: string
     * }|null  $context
     */
    private function logOverspendPolicyAllowedIfNeeded(
        ?array $context,
        string $submissionId,
        ?TenantUser $actor,
    ): void {
        if ($context === null) {
            return;
        }

        $this->financeAudit->logOverspendPolicyAllowed($context, $submissionId, $actor);
    }

    /**
     * Keep values this role cannot edit. Incoming copies of those fields are dropped.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function guardWritableValues(TenantUser $actor, array $values, ?EApprovalSubmission $existing = null): array
    {
        $stored = [];
        if ($existing !== null) {
            $existing->loadMissing('values.field');
            foreach ($existing->values as $row) {
                $name = $row->field?->name;
                if (! is_string($name) || $name === '') {
                    continue;
                }
                if (! $this->roleAccess->editable($actor, $name)) {
                    $stored[$name] = $row->value;
                }
            }
        }

        $editable = $this->roleAccess->onlyEditable($actor, $values);

        return array_merge($stored, $editable);
    }

    private function persistValues(EApprovalSubmission $submission, EApprovalForm $form, array $values): void
    {
        $fieldsByName = $form->fields->keyBy('name');

        foreach ($values as $key => $raw) {
            $field = $fieldsByName->get($key) ?? $form->fields->firstWhere('id', $key);
            if ($field === null) {
                continue;
            }

            $stored = $raw === null
                ? ''
                : (is_scalar($raw) ? (string) $raw : json_encode($raw, JSON_THROW_ON_ERROR));

            EApprovalFormValue::query()->create([
                'id' => (string) Str::uuid(),
                'submission_id' => $submission->id,
                'field_id' => $field->id,
                'value' => $stored,
            ]);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function workflowPolicyMetaFromSnapshot(EApprovalSubmission $submission): ?array
    {
        $raw = $submission->workflow_snapshot_json;
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }

        if (! is_array($decoded)) {
            return null;
        }

        if (! isset($decoded['approval_policy_version_id']) && ! isset($decoded['workflow_profile_key'])) {
            return null;
        }

        return [
            'approval_policy_version_id' => $decoded['approval_policy_version_id'] ?? $submission->approval_policy_version_id,
            'approval_policy_label' => $decoded['approval_policy_label'] ?? $submission->approval_policy_label,
            'workflow_profile_key' => $decoded['workflow_profile_key'] ?? null,
            'workflow_profile_label' => $decoded['workflow_profile_label'] ?? null,
            'policy_context' => $decoded['policy_context'] ?? null,
        ];
    }

    /**
     * @return array<string, int>
     */
    private function attachmentCountsByFieldName(EApprovalSubmission $submission): array
    {
        $submission->loadMissing('attachments');
        $counts = [];

        foreach ($submission->attachments as $attachment) {
            if ($attachment->isSuperseded()) {
                continue;
            }
            $fieldName = trim((string) ($attachment->field_name ?? ''));
            if ($fieldName === '') {
                continue;
            }

            $counts[$fieldName] = ($counts[$fieldName] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * @return array<string, list<string>>
     */
    private function attachmentSlotsByFieldName(EApprovalSubmission $submission): array
    {
        $submission->loadMissing('attachments');
        $slots = [];

        foreach ($submission->attachments as $attachment) {
            if ($attachment->isSuperseded()) {
                continue;
            }
            $fieldName = trim((string) ($attachment->field_name ?? ''));
            if ($fieldName === '') {
                continue;
            }

            $metadata = is_array($attachment->metadata) ? $attachment->metadata : [];
            $slot = isset($metadata['slot']) ? trim((string) $metadata['slot']) : '';
            if ($slot === '') {
                continue;
            }

            $slots[$fieldName] ??= [];
            if (! in_array($slot, $slots[$fieldName], true)) {
                $slots[$fieldName][] = $slot;
            }
        }

        return $slots;
    }

    private function assertViewerCanStartForm(EApprovalForm $form, TenantUser $requestor): void
    {
        if (EApprovalFormRequestAccessSupport::viewerCanStart(
            $requestor,
            is_array($form->metadata_json) ? $form->metadata_json : null,
        )) {
            return;
        }

        throw ValidationException::withMessages([
            'form_id' => [__('You are not allowed to start a request with this form.')],
        ]);
    }
}

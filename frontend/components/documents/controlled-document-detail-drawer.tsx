"use client";

import Link from "next/link";
import {
  useMutation,
  useQuery,
  useQueryClient,
} from "@tanstack/react-query";
import { useRef, useState, type ReactNode } from "react";
import {
  AlertTriangle,
  Archive,
  CalendarDays,
  CheckCircle2,
  Clock,
  Download,
  ExternalLink,
  FileText,
  GitBranch,
  History,
  Paperclip,
  Pencil,
  Tag,
  UploadCloud,
  Users,
} from "lucide-react";

import { StatusBadge } from "@/components/ui/status-badge";
import { controlledDocumentStatusTone, statusToneClasses } from "@/components/ui/status-tone";
import { Button, buttonVariants } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { DatePicker } from "@/components/ui/date-picker";
import {
  Dialog,
  DialogBody,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
} from "@/components/ui/sheet";
import {
  fetchControlledDocument,
  getControlledRevisionDownloadInfo,
  markControlledDocumentObsolete,
  updateControlledDocument,
  type ControlledDocumentCorrection,
  type ControlledDocumentDetail,
} from "@/lib/api/modules/controlled-documents-api";
import { apiClient } from "@/lib/api/client";
import { getApiFieldErrors, getErrorMessage } from "@/lib/api/error";
import { formatDisplayDate } from "@/lib/format-display-date";
import { controlledDocumentSubmissionUrl } from "@/modules/documents/controlled-document-submission-url";
import { useNotificationStore } from "@/stores/notification-store";
import { cn } from "@/lib/utils";

type Props = {
  documentId: string | null;
  canCreate: boolean;
  canManage: boolean;
  canCorrect: boolean;
  editRequest: { id: string; nonce: number } | null;
  departments: string[];
  documentTypes: string[];
  onClose: () => void;
};

function correctionFrom(doc: ControlledDocumentDetail): ControlledDocumentCorrection {
  return {
    title: doc.title,
    department: doc.department ?? "",
    document_type: doc.document_type ?? "",
    effective_date: doc.effective_date ?? "",
    next_review_date: doc.next_review_date ?? "",
  };
}

function DocumentStatusChip({ status }: { status: string }) {
  const Icon = status === "obsolete" ? Archive : status === "pending" ? Clock : CheckCircle2;
  const label = status === "obsolete" ? "Obsolete" : status === "pending" ? "Pending" : "Published";
  return (
    <StatusBadge tone={controlledDocumentStatusTone(status)}>
      <Icon className="h-3 w-3" />
      {label}
    </StatusBadge>
  );
}

function RevisionStatusPill({ status }: { status: string }) {
  const tone = status === "published" ? "success" : "neutral";
  const label = status === "superseded" ? "Obsolete" : status === "published" ? "Published" : status;
  return (
    <StatusBadge tone={tone} className="capitalize text-[10px]">
      {label}
    </StatusBadge>
  );
}

function MetaRow({
  icon: Icon,
  label,
  value,
}: {
  icon: React.ElementType;
  label: string;
  value: React.ReactNode;
}) {
  return (
    <div className="flex items-start gap-3">
      <span className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground">
        <Icon className="h-3.5 w-3.5" />
      </span>
      <div className="min-w-0">
        <p className="text-[11px] font-medium text-muted-foreground">{label}</p>
        <p className="mt-0.5 text-sm text-foreground">{value}</p>
      </div>
    </div>
  );
}

function LoadingSkeleton() {
  return (
    <div className="mt-6 animate-pulse space-y-4">
      <div className="h-5 w-2/3 rounded bg-muted" />
      <div className="h-4 w-1/3 rounded bg-muted" />
      <div className="mt-4 grid grid-cols-2 gap-4">
        {Array.from({ length: 6 }).map((_, i) => (
          <div key={i} className="space-y-1.5">
            <div className="h-3 w-1/2 rounded bg-muted" />
            <div className="h-4 w-3/4 rounded bg-muted" />
          </div>
        ))}
      </div>
      <div className="h-24 rounded-lg bg-muted" />
      <div className="h-20 rounded-lg bg-muted" />
    </div>
  );
}

export function ControlledDocumentDetailDrawer({
  documentId,
  canCreate,
  canManage,
  canCorrect,
  editRequest,
  departments,
  documentTypes,
  onClose,
}: Props) {
  const push = useNotificationStore((s) => s.push);
  const queryClient = useQueryClient();
  const fileInputRef = useRef<HTMLInputElement>(null);
  const [uploadRevisionId, setUploadRevisionId] = useState<string | null>(null);
  const [confirmForId, setConfirmForId] = useState<string | null>(null);
  const [editing, setEditing] = useState(false);
  const [seenEditNonce, setSeenEditNonce] = useState<number | null>(null);
  const [draft, setDraft] = useState<ControlledDocumentCorrection | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

  const query = useQuery({
    queryKey: ["documents", "controlled", documentId],
    queryFn: () => fetchControlledDocument(documentId!),
    enabled: documentId !== null,
  });

  const obsoleteMutation = useMutation({
    mutationFn: markControlledDocumentObsolete,
    onSuccess: () => {
      setConfirmForId(null);
      void queryClient.invalidateQueries({ queryKey: ["documents", "controlled"] });
      push({ level: "success", title: "Document marked obsolete" });
    },
    onError: (error) => {
      push({ level: "error", title: "Update failed", message: getErrorMessage(error) });
    },
  });

  const updateMutation = useMutation({
    mutationFn: (payload: ControlledDocumentCorrection) => updateControlledDocument(documentId!, payload),
    onSuccess: (updated) => {
      queryClient.setQueryData(["documents", "controlled", documentId], updated);
      void queryClient.invalidateQueries({ queryKey: ["documents", "controlled"] });
      setEditing(false);
      setDraft(null);
      setFieldErrors({});
      push({ level: "success", title: "Document updated" });
    },
    onError: (error) => {
      const errors = getApiFieldErrors(error);
      setFieldErrors(errors);
      if (Object.keys(errors).length === 0) {
        push({ level: "error", title: "Update failed", message: getErrorMessage(error) });
      }
    },
  });

  const uploadMutation = useMutation({
    mutationFn: ({ revisionId, file }: { revisionId: string; file: File }) =>
      uploadControlledRevisionFile(documentId!, revisionId, file),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ["documents", "controlled", documentId] });
      push({ level: "success", title: "File attached" });
      setUploadRevisionId(null);
    },
    onError: (error) => {
      push({ level: "error", title: "Upload failed", message: getErrorMessage(error) });
    },
  });

  const doc = query.data;
  const isObsolete = doc?.status === "obsolete";
  const confirmObsolete = documentId !== null && confirmForId === documentId;

  if (documentId === null && (editing || seenEditNonce !== null || draft !== null)) {
    setEditing(false);
    setSeenEditNonce(null);
    setDraft(null);
    setFieldErrors({});
  }
  if (
    canCorrect &&
    editRequest &&
    documentId === editRequest.id &&
    doc &&
    seenEditNonce !== editRequest.nonce
  ) {
    setSeenEditNonce(editRequest.nonce);
    setEditing(true);
    setDraft(correctionFrom(doc));
    setFieldErrors({});
  }

  function beginEdit(source: ControlledDocumentDetail) {
    setFieldErrors({});
    setDraft(correctionFrom(source));
    setEditing(true);
  }

  return (
    <>
    <Sheet open={documentId !== null} onOpenChange={(open) => !open && onClose()}>
      <SheetContent className="flex w-full flex-col gap-0 overflow-hidden p-0 sm:max-w-md">
        {/* ── Header ── */}
        <SheetHeader className="border-b border-border px-5 pb-4 pt-5">
          <div className="flex items-start justify-between gap-3">
            <div className="min-w-0 flex-1">
              <SheetTitle className="truncate text-base font-semibold leading-snug">
                {doc?.title ?? "Document"}
              </SheetTitle>
              <SheetDescription className="mt-1 flex items-center gap-2">
                <code className="rounded bg-muted px-1.5 py-0.5 font-mono text-[11px] text-foreground">
                  {doc?.document_code ?? "—"}
                </code>
                {doc ? <DocumentStatusChip status={doc.status} /> : null}
              </SheetDescription>
            </div>
            {canCorrect && doc && !editing ? (
              <Button type="button" variant="outline" size="sm" className="shrink-0" onClick={() => beginEdit(doc)}>
                <Pencil className="mr-1.5 h-3.5 w-3.5" />
                Edit
              </Button>
            ) : null}
          </div>
        </SheetHeader>

        {/* ── Body ── */}
        <div className="flex-1 overflow-y-auto px-5 py-5">
          {query.isLoading ? (
            <LoadingSkeleton />
          ) : doc ? (
            <div className="space-y-6">

              {editing && draft ? (
                <RegisterCorrectionForm
                  draft={draft}
                  fieldErrors={fieldErrors}
                  departments={departments}
                  documentTypes={documentTypes}
                  pending={updateMutation.isPending}
                  onChange={setDraft}
                  onCancel={() => {
                    setEditing(false);
                    setDraft(null);
                    setFieldErrors({});
                  }}
                  onSubmit={() => updateMutation.mutate(draft)}
                />
              ) : null}

              {/* Metadata grid */}
              <div className={cn("grid grid-cols-2 gap-x-4 gap-y-4", editing && "hidden")}>
                <MetaRow
                  icon={FileText}
                  label="DCF number"
                  value={
                    <span className="font-mono tabular-nums">{doc.dcf_number ?? "—"}</span>
                  }
                />
                <MetaRow icon={Tag} label="Document type" value={doc.document_type ?? "—"} />
                <MetaRow icon={Users} label="Department" value={doc.department ?? "—"} />
                <MetaRow
                  icon={GitBranch}
                  label="Current revision"
                  value={
                    <span className="font-mono font-medium">Rev {doc.current_revision}</span>
                  }
                />
                <MetaRow
                  icon={CheckCircle2}
                  label="Status"
                  value={<DocumentStatusChip status={doc.status} />}
                />
                <MetaRow
                  icon={CalendarDays}
                  label="Effective date"
                  value={formatDisplayDate(doc.effective_date, "date") ?? doc.effective_date ?? "—"}
                />
                <MetaRow
                  icon={Clock}
                  label="Next review"
                  value={
                    doc.next_review_date ? (
                      <span
                        className={cn(
                          doc.next_review_date < new Date().toISOString().slice(0, 10) &&
                            statusToneClasses.warning.icon,
                        )}
                      >
                        {formatDisplayDate(doc.next_review_date, "date") ?? doc.next_review_date}
                      </span>
                    ) : (
                      "—"
                    )
                  }
                />
              </div>

              {doc.incoming_submission_id && doc.incoming_revision != null ? (
                <div className="rounded-lg border border-border bg-muted/40 px-3 py-2.5 text-sm">
                  <p className="text-foreground">Revision {doc.incoming_revision} is pending.</p>
                  <Link
                    href={`/e-approval/submissions/${doc.incoming_submission_id}`}
                    className="mt-1 inline-flex items-center gap-1 font-medium text-foreground underline-offset-2 hover:underline"
                  >
                    {doc.incoming_document_no ?? "Open the request"}
                    <ExternalLink className="size-3.5" />
                  </Link>
                </div>
              ) : null}

              {/* Primary actions */}
              {!isObsolete ? (
                <div className="flex flex-wrap gap-2 rounded-xl border border-border bg-muted/30 px-4 py-3">
                  {canCreate && (doc.revision_form_id || doc.e_approval_form_id) ? (
                    <Link
                      href={controlledDocumentSubmissionUrl({
                        formId: doc.revision_form_id || doc.e_approval_form_id || "",
                        mode: "revision",
                        documentCode: doc.document_code,
                      })}
                      className={buttonVariants({ size: "sm" })}
                    >
                      <GitBranch className="mr-1.5 h-3.5 w-3.5" />
                      Submit revision
                    </Link>
                  ) : null}
                  {canManage ? (
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      disabled={obsoleteMutation.isPending}
                      onClick={() => setConfirmForId(doc.id)}
                    >
                      <Archive className="mr-1.5 h-3.5 w-3.5" />
                      {obsoleteMutation.isPending ? "Updating…" : "Mark obsolete"}
                    </Button>
                  ) : null}
                </div>
              ) : (
                <div className="flex items-center gap-2 rounded-xl border border-muted bg-muted/20 px-4 py-3 text-sm text-muted-foreground">
                  <AlertTriangle className="h-4 w-4 shrink-0" />
                  This document is obsolete and no longer in active use.
                </div>
              )}

              {/* Revision history */}
              <section>
                <div className="mb-3 flex items-center gap-2">
                  <History className="h-4 w-4 text-muted-foreground" />
                  <h3 className="text-sm font-medium text-foreground">Revision history</h3>
                  <span className="ml-auto rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground">
                    {doc.revisions.length}
                  </span>
                </div>

                {doc.revisions.length === 0 ? (
                  <p className="rounded-lg border border-dashed border-border py-6 text-center text-sm text-muted-foreground">
                    No revisions yet
                  </p>
                ) : (
                  <div className="space-y-2">
                    {doc.revisions.map((revision, idx) => (
                      <div
                        key={revision.id}
                        className={cn(
                          "rounded-xl border bg-card px-4 py-3 text-sm",
                          idx === 0
                            ? "border-primary/20 bg-primary/[0.02]"
                            : "border-border",
                        )}
                      >
                        {/* Rev header */}
                        <div className="flex items-center justify-between gap-2">
                          <div className="flex items-center gap-2">
                            <span
                              className={cn(
                                "font-mono text-xs font-semibold",
                                idx === 0 ? "text-primary" : "text-foreground",
                              )}
                            >
                              Rev {revision.revision_number}
                            </span>
                            <RevisionStatusPill status={revision.status} />
                            {revision.dcf_number ? (
                              <span className="font-mono text-[11px] tabular-nums text-muted-foreground">
                                {revision.dcf_number}
                              </span>
                            ) : null}
                          </div>
                          {revision.approved_at ? (
                            <span className="text-[11px] text-muted-foreground">
                              {formatDisplayDate(revision.approved_at, "date") ?? revision.approved_at}
                            </span>
                          ) : null}
                        </div>

                        {/* Change summary */}
                        {revision.change_summary ? (
                          <p className="mt-2 text-xs text-muted-foreground">
                            {revision.change_summary}
                          </p>
                        ) : null}

                        {/* Approved by */}
                        {revision.approved_by_name ? (
                          <p className="mt-1.5 flex items-center gap-1 text-[11px] text-muted-foreground">
                            <CheckCircle2 className={cn("h-3 w-3", statusToneClasses.success.icon)} />
                            Approved by {revision.approved_by_name}
                          </p>
                        ) : null}

                        {/* File / E-Forms links */}
                        <div className="mt-2.5 flex flex-wrap items-center gap-2 border-t border-border/60 pt-2.5">
                          {revision.has_file && (revision.status !== "superseded" || canManage) ? (
                            <Button
                              type="button"
                              variant="outline"
                              size="sm"
                              className="h-7 gap-1.5 text-xs"
                              onClick={async () => {
                                try {
                                  const info = await getControlledRevisionDownloadInfo(doc.id, revision.id);
                                  if (info.stream) {
                                    // Local-disk file: fetch through the authenticated API client
                                    // (carries bearer token + tenant headers) and trigger a blob download.
                                    const blob = await apiClient
                                      .get<Blob>(info.url, { responseType: "blob" })
                                      .then((r) => r.data);
                                    const objectUrl = URL.createObjectURL(blob);
                                    const a = document.createElement("a");
                                    a.href = objectUrl;
                                    a.download = revision.original_filename ?? "document";
                                    a.click();
                                    URL.revokeObjectURL(objectUrl);
                                  } else {
                                    // S3 presigned URL — open directly in a new tab.
                                    window.open(info.url, "_blank", "noopener,noreferrer");
                                  }
                                } catch (error) {
                                  push({
                                    level: "error",
                                    title: "Download failed",
                                    message: getErrorMessage(error),
                                  });
                                }
                              }}
                            >
                              <Download className="h-3 w-3" />
                              {revision.original_filename
                                ? revision.original_filename.length > 22
                                  ? revision.original_filename.slice(0, 22) + "…"
                                  : revision.original_filename
                                : "Download"}
                            </Button>
                          ) : revision.has_file && revision.status === "superseded" ? (
                            <span className="text-xs text-muted-foreground">Document control only</span>
                          ) : canManage ? (
                            <Button
                              type="button"
                              variant="outline"
                              size="sm"
                              className="h-7 gap-1.5 text-xs"
                              onClick={() => {
                                setUploadRevisionId(revision.id);
                                fileInputRef.current?.click();
                              }}
                            >
                              {uploadMutation.isPending && uploadRevisionId === revision.id ? (
                                <UploadCloud className="h-3 w-3 animate-pulse" />
                              ) : (
                                <Paperclip className="h-3 w-3" />
                              )}
                              Attach file
                            </Button>
                          ) : (
                            <span className="flex items-center gap-1 text-[11px] text-muted-foreground">
                              <FileText className="h-3 w-3" />
                              No file attached
                            </span>
                          )}

                          {revision.e_approval_submission_id ? (
                            <a
                              href={`/e-approval/submissions/${revision.e_approval_submission_id}`}
                              className="flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                            >
                              <ExternalLink className="h-3 w-3" />
                              {revision.e_approval_document_no ?? "E-Forms"}
                            </a>
                          ) : null}
                        </div>
                      </div>
                    ))}
                  </div>
                )}
              </section>
            </div>
          ) : null}
        </div>

        <input
          ref={fileInputRef}
          type="file"
          className="hidden"
          onChange={(event) => {
            const file = event.target.files?.[0];
            if (file && uploadRevisionId) {
              uploadMutation.mutate({ revisionId: uploadRevisionId, file });
            }
            event.target.value = "";
          }}
        />
      </SheetContent>
    </Sheet>
    {doc ? (
      <Dialog
        open={confirmObsolete}
        onOpenChange={(open) => {
          if (!obsoleteMutation.isPending) {
            setConfirmForId(open ? doc.id : null);
          }
        }}
      >
        <DialogContent>
          <DialogHeader>
            <DialogTitle className="break-words">Mark {doc.document_code} obsolete</DialogTitle>
            <DialogDescription className="break-words">
              {doc.document_code} leaves active use. The register will keep the record, and it will no longer be a current controlled document.
            </DialogDescription>
          </DialogHeader>
          <DialogBody>
            <p className="text-sm text-muted-foreground break-words">
              {doc.title}
            </p>
          </DialogBody>
          <DialogFooter>
            <Button
              type="button"
              variant="outline"
              onClick={() => setConfirmForId(null)}
              disabled={obsoleteMutation.isPending}
            >
              Cancel
            </Button>
            <Button
              type="button"
              onClick={() => obsoleteMutation.mutate(doc.id)}
              disabled={obsoleteMutation.isPending}
            >
              {obsoleteMutation.isPending ? "Updating…" : "Mark obsolete"}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    ) : null}
    </>
  );
}

function RegisterCorrectionForm({
  draft,
  fieldErrors,
  departments,
  documentTypes,
  pending,
  onChange,
  onCancel,
  onSubmit,
}: {
  draft: ControlledDocumentCorrection;
  fieldErrors: Record<string, string>;
  departments: string[];
  documentTypes: string[];
  pending: boolean;
  onChange: (next: ControlledDocumentCorrection) => void;
  onCancel: () => void;
  onSubmit: () => void;
}) {
  const departmentOptions = uniqueOptions(departments, draft.department);
  const typeOptions = uniqueOptions(documentTypes, draft.document_type);

  return (
    <form
      className="space-y-3"
      onSubmit={(event) => {
        event.preventDefault();
        onSubmit();
      }}
    >
      <p className="text-xs text-muted-foreground">
        Fixes the register record. The file and revision history stay as they are.
      </p>
      <CorrectionField label="Title" htmlFor="cdr-edit-title" error={fieldErrors.title} required>
        <Input
          id="cdr-edit-title"
          value={draft.title}
          aria-invalid={fieldErrors.title ? true : undefined}
          onChange={(event) => onChange({ ...draft, title: event.target.value })}
        />
      </CorrectionField>
      <CorrectionField label="Department" htmlFor="cdr-edit-department" error={fieldErrors.department}>
        <Input
          id="cdr-edit-department"
          list="cdr-edit-departments"
          value={draft.department}
          aria-invalid={fieldErrors.department ? true : undefined}
          onChange={(event) => onChange({ ...draft, department: event.target.value })}
        />
        <datalist id="cdr-edit-departments">
          {departmentOptions.map((option) => (
            <option key={option} value={option} />
          ))}
        </datalist>
      </CorrectionField>
      <CorrectionField label="Document type" htmlFor="cdr-edit-type" error={fieldErrors.document_type}>
        <Input
          id="cdr-edit-type"
          list="cdr-edit-types"
          value={draft.document_type}
          aria-invalid={fieldErrors.document_type ? true : undefined}
          onChange={(event) => onChange({ ...draft, document_type: event.target.value })}
        />
        <datalist id="cdr-edit-types">
          {typeOptions.map((option) => (
            <option key={option} value={option} />
          ))}
        </datalist>
      </CorrectionField>
      <CorrectionField label="Effective date" htmlFor="cdr-edit-effective" error={fieldErrors.effective_date}>
        <DatePicker
          id="cdr-edit-effective"
          value={draft.effective_date}
          aria-invalid={fieldErrors.effective_date ? true : undefined}
          onChange={(value) => onChange({ ...draft, effective_date: value })}
        />
      </CorrectionField>
      <CorrectionField label="Next review" htmlFor="cdr-edit-review" error={fieldErrors.next_review_date}>
        <DatePicker
          id="cdr-edit-review"
          value={draft.next_review_date}
          aria-invalid={fieldErrors.next_review_date ? true : undefined}
          onChange={(value) => onChange({ ...draft, next_review_date: value })}
        />
      </CorrectionField>
      <div className="flex justify-end gap-2 pt-1">
        <Button type="button" variant="outline" size="sm" onClick={onCancel} disabled={pending}>
          Cancel
        </Button>
        <Button type="submit" size="sm" disabled={pending}>
          {pending ? "Updating…" : "Update"}
        </Button>
      </div>
    </form>
  );
}

function CorrectionField({
  label,
  htmlFor,
  error,
  required = false,
  children,
}: {
  label: string;
  htmlFor: string;
  error?: string;
  required?: boolean;
  children: ReactNode;
}) {
  return (
    <div className="space-y-1">
      <Label htmlFor={htmlFor} className="text-xs font-medium text-muted-foreground">
        {label}
        {required ? <span className="text-destructive"> *</span> : null}
      </Label>
      {children}
      {error ? <p className="text-xs text-destructive">{error}</p> : null}
    </div>
  );
}

function uniqueOptions(options: string[], current: string): string[] {
  const values = new Set(options.filter((option) => option.trim() !== ""));
  if (current.trim() !== "") {
    values.add(current);
  }
  return [...values].sort((left, right) => left.localeCompare(right));
}

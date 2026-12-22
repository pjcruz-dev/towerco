"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { useParams, usePathname, useRouter, useSearchParams } from "next/navigation";
import { useState } from "react";

import { useESiteFolderAccess } from "@/components/esitefolder/esitefolder-role-field-access";
import { ESiteFolderPdfDrop } from "@/components/esitefolder/esitefolder-pdf-drop";
import { ESiteFolderPdfPreviewDialog } from "@/components/esitefolder/esitefolder-pdf-preview-dialog";
import { LiveProductTourHost } from "@/components/help/live-product-tour-host";
import { PermissionGate } from "@/components/layout/permission-gate";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogBody,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Label } from "@/components/ui/label";
import { PageLoadingShell } from "@/components/ui/page-skeletons";
import { StatusBadge } from "@/components/ui/status-badge";
import type { StatusTone } from "@/components/ui/status-tone";
import { Textarea } from "@/components/ui/textarea";
import { getErrorMessage } from "@/lib/api/error";
import { fieldControlClassName } from "@/lib/ui/field-control";
import {
  completeESiteFolderUpload,
  createESiteFolderUpload,
  downloadESiteFolderFile,
  fetchESiteFolderWorkspace,
  requestESiteFolderSiteRestrictedAccess,
  rejectESiteFolderRequirement,
  removeESiteFolderFile,
  sendESiteFolderPresignedUpload,
  storeESiteFolderUpload,
  verifyESiteFolderRequirement,
} from "@/lib/api/modules/esitefolder-api";
import { hasPermission, permissions } from "@/lib/rbac/permissions";
import type {
  ESiteFolderRestrictedAccess,
  ESiteFolderStoredFile,
  ESiteFolderWorkspaceDocument,
  ESiteFolderWorkspaceMilestone,
} from "@/modules/esitefolder/types";
import { useAuthStore } from "@/stores/auth-store";

function shownStatus(status: string): string {
  if (status === "uploaded" || status === "pending_verification" || status === "verified") {
    return "uploaded";
  }
  return "pending_upload";
}

function statusTone(status: string): StatusTone {
  if (status === "RFI") return "success";
  if (status === "WIP") return "info";
  if (status === "KIV") return "warning";
  if (status === "Not Doable") return "danger";
  if (shownStatus(status) === "uploaded") return "success";
  return "info";
}

function statusLabel(status: string): string {
  const labels: Record<string, string> = {
    pending_upload: "Pending upload",
    unconfirmed: "Unconfirmed",
    not_applicable: "Not applicable",
    uploaded: "Uploaded",
    pending_verification: "Uploaded",
    verified: "Verified",
    rejected: "Rejected",
    shared: "Shared",
    not_added: "Not added",
  };
  return labels[status] ?? status;
}

function libraryLabel(library: ESiteFolderWorkspaceDocument["library"]): string {
  if (library === "restricted_recommended") return "Restricted (recommended)";
  if (library === "restricted") return "Restricted";
  return "General";
}

function requirementLabel(appliesTo: string): string {
  if (appliesTo === "All") return "Required";
  if (appliesTo.startsWith("All (")) return appliesTo;
  return `Conditional · ${appliesTo}`;
}

function actionError(error: unknown): string {
  if (typeof error === "object" && error !== null && "response" in error) {
    const data = (error as { response?: { data?: { errors?: Record<string, string[]>; message?: string } } }).response?.data;
    const first = data?.errors ? Object.values(data.errors).flat()[0] : undefined;
    if (typeof first === "string" && first !== "") return first;
    if (data?.message) return data.message;
  }
  return getErrorMessage(error);
}

function filedWhen(value: string | null): string {
  if (!value) return "";
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? "" : date.toLocaleString(undefined, { dateStyle: "medium", timeStyle: "short" });
}

function filedBy(file: ESiteFolderStoredFile): string {
  const who = file.uploaded_by_name?.trim() || "Unknown";
  const when = filedWhen(file.created_at);
  const version = `v${String(file.version).padStart(2, "0")}`;
  return when === "" ? `${who} · ${version}` : `${who} · ${when} · ${version}`;
}

function canUpload(document: ESiteFolderWorkspaceDocument): boolean {
  const shown = shownStatus(document.status);
  return shown === "pending_upload" || shown === "uploaded";
}

function removeChoices(document: ESiteFolderWorkspaceDocument): { value: string; subCode: string | null; label: string }[] {
  const groups = fileGroups(document);
  const tagged = subcodeOptions(document.sub_codes).length > 0 || groups.some((group) => group.subCode !== null);
  if (!tagged) return [];
  return groups.map((group) => ({
    value: group.subCode ?? "__none__",
    subCode: group.subCode,
    label: group.subCode ? `Sub-code ${group.subCode}` : "No sub-code",
  }));
}

function fileGroups(document: ESiteFolderWorkspaceDocument): { subCode: string | null; files: ESiteFolderStoredFile[] }[] {
  const files = [document.latest_file, ...(document.previous_files ?? [])].filter(
    (file): file is ESiteFolderStoredFile => file != null,
  );
  if (files.length === 0) {
    return [];
  }

  const order = subcodeOptions(document.sub_codes).map((option) => option.tag);
  const buckets = new Map<string, ESiteFolderStoredFile[]>();
  for (const file of files) {
    const key = (file.sub_code ?? "").trim().toUpperCase();
    const list = buckets.get(key) ?? [];
    list.push(file);
    buckets.set(key, list);
  }

  return [...buckets.keys()]
    .sort((left, right) => {
      if (left === "") return 1;
      if (right === "") return -1;
      const leftIndex = order.indexOf(left);
      const rightIndex = order.indexOf(right);
      if (leftIndex === -1 && rightIndex === -1) return left.localeCompare(right);
      if (leftIndex === -1) return 1;
      if (rightIndex === -1) return -1;
      return leftIndex - rightIndex;
    })
    .map((key) => ({
      subCode: key === "" ? null : key,
      files: (buckets.get(key) ?? []).slice().sort((left, right) => right.version - left.version),
    }));
}

function subcodeOptions(raw: string | null): { tag: string; proposed: boolean }[] {
  if (!raw) return [];
  return raw
    .split(/[;,]/)
    .map((part) => part.trim())
    .filter((part) => part !== "")
    .map((part) => ({
      tag: part.replace(/^proposed:\s*/i, "").trim().toUpperCase(),
      proposed: /^proposed:\s*/i.test(part),
    }))
    .filter((option) => option.tag !== "");
}

export function ESiteFolderSitePageClient() {
  const params = useParams<{ id: string }>();
  const id = params.id;
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const user = useAuthStore((state) => state.user);
  const effectivePermissions = useAuthStore((state) => state.effectivePermissions);
  const scopedUser = user ? { ...user, permissions: effectivePermissions() } : null;
  const canManage = hasPermission(scopedUser, [permissions.esitefolderSitesManage]);
  const folderAccess = useESiteFolderAccess();
  const canUploadFiles = canManage && folderAccess.allows("edit");
  const canRemoveFiles = canManage && folderAccess.allows("delete");
  const canVerify = hasPermission(scopedUser, [permissions.esitefolderDocumentsVerify]);
  const roles = user?.roles ?? [];
  const query = useQuery({
    queryKey: ["esitefolder", "workspace", id],
    queryFn: () => fetchESiteFolderWorkspace(id),
    enabled: Boolean(id),
  });
  const workspace = query.data;
  const site = workspace?.site;
  const requested = searchParams.get("milestone");
  const openMilestone =
    requested === "none"
      ? null
      : requested && /^[1-7]$/.test(requested)
        ? Number(requested)
        : site?.current_milestone && site.current_milestone >= 1 && site.current_milestone <= 7
          ? site.current_milestone
          : null;

  const requestedFile = searchParams.get("file");

  function setMilestone(next: number | null) {
    const params = new URLSearchParams(searchParams.toString());
    params.delete("file");
    if (next === null) params.set("milestone", "none");
    else params.set("milestone", String(next));
    const qs = params.toString();
    router.replace(qs ? `${pathname}?${qs}` : pathname, { scroll: false });
  }

  return (
    <PermissionGate requiredPermissions={[permissions.esitefolderSitesView]}>
      <LiveProductTourHost />
      <div className="space-y-6">
        <p>
          <Link
            href="/esitefolder/sites"
            className="text-sm font-medium text-foreground underline-offset-4 hover:underline"
          >
            Site directory
          </Link>
        </p>

        {query.isPending ? <PageLoadingShell label="Loading workspace" /> : null}

        {query.isError ? (
          <div className="rounded-xl border border-border bg-card p-4 shadow-sm" role="alert">
            <p className="text-sm text-foreground">{getErrorMessage(query.error)}</p>
            <Button type="button" className="mt-3" onClick={() => void query.refetch()}>
              Retry
            </Button>
          </div>
        ) : null}

        {workspace && site ? (
          <>
            <section className="sticky top-0 z-20 rounded-xl border border-border bg-card shadow-sm">
              <div className="flex flex-wrap items-start justify-between gap-4 px-4 py-3">
                <div className="min-w-0">
                  <p className="text-xs font-medium text-muted-foreground">Site record</p>
                  <h1 className="mt-0.5 truncate text-2xl font-semibold tracking-tight text-foreground">
                    {site.anchor_site_id}
                  </h1>
                  <p className="mt-1 truncate text-sm text-muted-foreground">
                    {[
                      site.tco_site_id ? `TCO ${site.tco_site_id}` : null,
                      site.city,
                      site.mno,
                      [site.region, site.territory].filter(Boolean).join(" / "),
                    ]
                      .filter(Boolean)
                      .join(" · ") || "No location on this site yet"}
                  </p>
                </div>
                <StatusBadge tone={statusTone(site.status)}>{site.status}</StatusBadge>
              </div>
              <div className="border-t border-border px-4 py-3">
                <CompletionBar
                  filed={workspace.completion.uploaded + workspace.completion.verified}
                  total={workspace.completion.applicable}
                  pending={workspace.completion.pending_upload}
                />
              </div>
            </section>

            <RestrictedAccessBanner access={workspace.restricted_access} />

            <div className="space-y-3" data-help="esf-milestones">
              {workspace.milestones.map((milestone) => (
                <MilestoneCard
                  key={milestone.number}
                  siteId={id}
                  milestone={milestone}
                  canUpload={canUploadFiles}
                  canRemove={canRemoveFiles}
                  canVerify={canVerify}
                  roles={roles}
                  open={openMilestone === milestone.number}
                  openFileId={openMilestone === milestone.number ? requestedFile : null}
                  onToggle={() =>
                    setMilestone(openMilestone === milestone.number ? null : milestone.number)
                  }
                />
              ))}
            </div>
          </>
        ) : null}
      </div>
    </PermissionGate>
  );
}

function CompletionBar({ filed, total, pending }: { filed: number; total: number; pending: number }) {
  const percent = total > 0 ? Math.round((filed * 100) / total) : 0;

  return (
    <div>
      <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-sm">
        <p className="text-muted-foreground">Files uploaded</p>
        <p className="tabular-nums text-foreground">
          {percent}% ({filed}/{total})
          <span className="text-muted-foreground"> · {pending} pending</span>
        </p>
      </div>
      <div
        className="mt-2 h-1.5 overflow-hidden rounded-full bg-muted"
        role="progressbar"
        aria-valuemin={0}
        aria-valuemax={100}
        aria-valuenow={percent}
        aria-label={`Files uploaded ${percent} percent, ${filed} of ${total}`}
      >
        <div className="h-full rounded-full bg-primary" style={{ width: `${percent}%` }} />
      </div>
    </div>
  );
}

function RestrictedAccessBanner({
  access,
}: {
  access: ESiteFolderRestrictedAccess;
}) {
  if (access.status === "approver") {
    return null;
  }

  return (
    <section className="rounded-xl border border-border bg-card p-4 shadow-sm">
      <h2 className="text-base font-medium text-foreground">Restricted files</h2>
      <p className="mt-1 text-sm text-muted-foreground">
        Restricted and Restricted (recommended) files need approval before view or download. Request the code you need. One approval opens that code on this site for 3 days.
      </p>
    </section>
  );
}

function codeCanOpen(document: ESiteFolderWorkspaceDocument): boolean {
  if (document.library === "general") {
    return true;
  }
  return document.restricted_access?.can_open === true;
}

function RestrictedCodeAccess({
  siteId,
  document,
}: {
  siteId: string;
  document: ESiteFolderWorkspaceDocument;
}) {
  const queryClient = useQueryClient();
  const [message, setMessage] = useState<string | null>(null);
  const access = document.restricted_access;
  const request = useMutation({
    mutationFn: () => requestESiteFolderSiteRestrictedAccess(siteId, document.code),
    onSuccess: async () => {
      setMessage(null);
      await queryClient.invalidateQueries({ queryKey: ["esitefolder", "workspace", siteId] });
    },
    onError: (error) => setMessage(actionError(error)),
  });

  if (document.library === "general" || access?.status === "approver") {
    return null;
  }

  const expires = access?.expires_at ? new Date(access.expires_at).toLocaleString() : null;

  return (
    <div className="mt-2">
      <p className="text-xs text-muted-foreground">
        {access?.status === "granted" && expires
          ? `Restricted access for ${document.code} is open until ${expires}.`
          : access?.status === "pending"
            ? `A Restricted Approver has your ${document.code} request.`
            : access?.status === "denied"
              ? `The last ${document.code} request was denied. You can ask again.`
              : `Request ${document.code} before view or download.`}
      </p>
      {message ? (
        <p className="mt-1 text-xs text-destructive" role="alert">
          {message}
        </p>
      ) : null}
      {!codeCanOpen(document) && access?.status !== "pending" ? (
        <Button
          type="button"
          size="sm"
          className="mt-2"
          disabled={request.isPending}
          onClick={() => request.mutate()}
        >
          {request.isPending ? "Sending request…" : `Request ${document.code} access`}
        </Button>
      ) : null}
    </div>
  );
}

function MilestoneCard({
  siteId,
  milestone,
  canUpload: canUploadFiles,
  canRemove: canRemoveFiles,
  canVerify,
  roles,
  open,
  openFileId,
  onToggle,
}: {
  siteId: string;
  milestone: ESiteFolderWorkspaceMilestone;
  canUpload: boolean;
  canRemove: boolean;
  canVerify: boolean;
  roles: string[];
  open: boolean;
  openFileId: string | null;
  onToggle: () => void;
}) {
  const queryClient = useQueryClient();
  const [uploadCode, setUploadCode] = useState<string | null>(null);
  const [uploadSub, setUploadSub] = useState("");
  const [uploadFile, setUploadFile] = useState<File | null>(null);
  const [uploadPercent, setUploadPercent] = useState<number | null>(null);
  const [rejectCode, setRejectCode] = useState<string | null>(null);
  const [rejectReason, setRejectReason] = useState("");
  const linkedFile = open && openFileId
    ? milestone.documents.find((document) => document.latest_file?.id === openFileId)?.latest_file ?? null
    : null;
  const [dismissedFileId, setDismissedFileId] = useState<string | null>(null);
  const [chosenFile, setChosenFile] = useState<{ id: string; name: string } | null>(null);
  const linkedDocument = linkedFile
    ? milestone.documents.find((document) => document.latest_file?.id === linkedFile.id) ?? null
    : null;
  const linkedLocked = linkedDocument !== null && !codeCanOpen(linkedDocument);
  const previewFile = chosenFile
    ?? (linkedFile && !linkedLocked && dismissedFileId !== linkedFile.id
      ? { id: linkedFile.id, name: linkedFile.display_name }
      : null);
  const [actionMessage, setActionMessage] = useState<string | null>(null);
  const [removeTarget, setRemoveTarget] = useState<{
    code: string;
    groups: { value: string; subCode: string | null; label: string }[];
    sub: string;
  } | null>(null);

  const refresh = () => {
    void queryClient.invalidateQueries({ queryKey: ["esitefolder", "verification"] });
    void queryClient.invalidateQueries({ queryKey: ["esitefolder", "foundation"] });
    return queryClient.invalidateQueries({ queryKey: ["esitefolder", "workspace", siteId] });
  };

  const uploadMutation = useMutation({
    mutationFn: async () => {
      if (!uploadCode || !uploadFile) {
        throw new Error("Choose a PDF.");
      }
      setUploadPercent(0);
      const opened = await createESiteFolderUpload({
        site_id: siteId,
        code: uploadCode,
        sub_code: uploadSub === "" ? null : uploadSub,
        size_bytes: uploadFile.size,
      });
      if (opened.mode === "presigned" && opened.upload) {
        await sendESiteFolderPresignedUpload(opened.upload, uploadFile, setUploadPercent);
        return completeESiteFolderUpload(opened.token);
      }
      return storeESiteFolderUpload(opened.token, uploadFile, setUploadPercent);
    },
    onSuccess: async () => {
      setUploadCode(null);
      setUploadFile(null);
      setUploadSub("");
      setUploadPercent(null);
      setActionMessage(null);
      await refresh();
    },
    onSettled: () => setUploadPercent(null),
    onError: (error) => setActionMessage(actionError(error)),
  });

  const verifyMutation = useMutation({
    mutationFn: (code: string) => verifyESiteFolderRequirement(siteId, code),
    onSuccess: async () => {
      setActionMessage(null);
      await refresh();
    },
    onError: (error) => setActionMessage(actionError(error)),
  });

  const rejectMutation = useMutation({
    mutationFn: () => rejectESiteFolderRequirement(siteId, rejectCode ?? "", rejectReason.trim()),
    onSuccess: async () => {
      setRejectCode(null);
      setRejectReason("");
      setActionMessage(null);
      await refresh();
    },
    onError: (error) => setActionMessage(actionError(error)),
  });

  const removeMutation = useMutation({
    mutationFn: (target: { code: string; sub: string | null }) => removeESiteFolderFile(siteId, target.code, target.sub),
    onSuccess: async () => {
      setRemoveTarget(null);
      setActionMessage(null);
      await refresh();
    },
    onError: (error) => setActionMessage(actionError(error)),
  });
  const number = String(milestone.number).padStart(2, "0");
  const panelId = `esf-milestone-${milestone.number}`;
  const filed = milestone.documents.filter((document) => {
    const status = shownStatus(document.status);
    return status === "uploaded" || status === "verified";
  }).length;
  const waiting = milestone.documents.filter((document) => {
    const status = shownStatus(document.status);
    return status === "pending_upload" || status === "rejected";
  }).length;
  const summary = `${milestone.gates.join(", ")} · ${filed} filed · ${waiting} waiting`;
  const uploadSpot = canUploadFiles
    ? milestone.documents.find((document) => canUpload(document))?.code ?? null
    : null;

  return (
    <section className="rounded-xl border border-border bg-card shadow-sm">
      <h2>
        <button
          type="button"
          className="flex w-full items-center gap-3 rounded-xl px-4 py-3 text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
          aria-expanded={open}
          aria-controls={panelId}
          onClick={onToggle}
        >
          <span className="w-8 shrink-0 font-mono text-sm tabular-nums text-muted-foreground">{number}</span>
          <span className="min-w-0 flex-1">
            <span className="block text-base font-medium text-foreground">
              Milestone {number} — {milestone.label}
            </span>
            <span className="mt-0.5 block text-sm text-muted-foreground">{summary}</span>
          </span>
          {milestone.current ? <StatusBadge tone="info">Current</StatusBadge> : null}
          {filed + waiting > 0 ? (
            <span className="hidden w-28 shrink-0 sm:block">
              <span className="sr-only">
                {filed} of {filed + waiting} filed
              </span>
              <span className="block h-1.5 overflow-hidden rounded-full bg-muted" aria-hidden="true">
                <span
                  className="block h-full rounded-full bg-primary"
                  style={{
                    width: `${filed + waiting > 0 ? (filed * 100) / (filed + waiting) : 0}%`,
                  }}
                />
              </span>
            </span>
          ) : null}
          <span className="text-sm text-muted-foreground" aria-hidden="true">
            {open ? "Hide" : "Show"}
          </span>
        </button>
      </h2>
      {open ? (
        <div id={panelId} className="border-t border-border px-4 py-3">
          <p className="mb-3 text-sm text-muted-foreground">
            {milestone.documents.length} document{milestone.documents.length === 1 ? "" : "s"} on this milestone.
          </p>
          {actionMessage ? (
            <p className="mb-3 text-sm text-destructive" role="alert">
              {actionMessage}
            </p>
          ) : null}
          <div className="overflow-x-auto rounded-lg border border-border">
            <table className="w-full min-w-[760px] text-left text-sm">
              <thead>
                <tr className="border-b border-border bg-muted/40 text-xs font-medium text-muted-foreground">
                  <th scope="col" className="w-16 px-3 py-2.5">Code</th>
                  <th scope="col" className="px-3 py-2.5">Document</th>
                  <th scope="col" className="w-16 px-3 py-2.5">Gate</th>
                  <th scope="col" className="px-3 py-2.5">Requirement</th>
                  <th scope="col" className="px-3 py-2.5">Library</th>
                  <th scope="col" className="px-3 py-2.5">Status</th>
                  {canUploadFiles || canRemoveFiles || canVerify ? <th scope="col" className="px-3 py-2.5 text-right">Actions</th> : null}
                </tr>
              </thead>
              <tbody>
                {milestone.documents.map((document) => (
                  <tr key={document.code} className="border-b border-border last:border-0 hover:bg-muted/30">
                    <td className="px-3 py-2.5 align-middle font-mono text-xs font-medium text-foreground">{document.code}</td>
                    <td className="max-w-sm px-3 py-2.5 align-top text-foreground">
                      {document.name}
                      {document.sub_codes ? (
                        <span className="mt-1 block text-xs text-muted-foreground">
                          Sub-codes: {document.sub_codes}
                          {document.subcodes_proposed ? " · Proposed" : ""}
                        </span>
                      ) : null}
                      {document.na_reason ? (
                        <span className="mt-1 block text-xs text-muted-foreground">Reason: {document.na_reason}</span>
                      ) : null}
                      {document.remarks.length > 0 ? (
                        <ul className="mt-1 space-y-1 text-xs text-muted-foreground">
                          {document.remarks.map((remark) => (
                            <li key={remark.id}>{remark.body}</li>
                          ))}
                        </ul>
                      ) : null}
                      {fileGroups(document).map((group) => (
                        <div key={group.subCode ?? "none"} className="mt-2 space-y-1">
                          {group.subCode ? (
                            <p className="text-xs font-medium text-foreground">Sub-code {group.subCode}</p>
                          ) : document.sub_codes ? (
                            <p className="text-xs font-medium text-foreground">No sub-code</p>
                          ) : null}
                          {group.files.map((file, index) => (
                            <div key={file.id} className="break-all text-xs text-muted-foreground">
                              {index > 0 ? "Previous · " : null}
                              <button
                                type="button"
                                className="text-left font-mono text-foreground underline-offset-4 hover:underline"
                                onClick={() => {
                                  if (!codeCanOpen(document)) {
                                    setActionMessage(`Request ${document.code} access before opening this file.`);
                                    return;
                                  }
                                  void downloadESiteFolderFile(file.id, file.display_name).catch((error: unknown) => {
                                    setActionMessage(actionError(error));
                                  });
                                }}
                              >
                                {file.display_name}
                              </button>
                              {" · "}
                              <button
                                type="button"
                                className="text-foreground underline-offset-4 hover:underline"
                                onClick={() => {
                                  if (!codeCanOpen(document)) {
                                    setActionMessage(`Request ${document.code} access before opening this file.`);
                                    return;
                                  }
                                  setChosenFile({ id: file.id, name: file.display_name });
                                }}
                              >
                                Preview
                              </button>
                              {index > 0 ? (
                                <>
                                  {" · "}
                                  {filedBy(file)}
                                </>
                              ) : (
                                <span className="mt-0.5 block">Uploaded by {filedBy(file)}</span>
                              )}
                            </div>
                          ))}
                        </div>
                      ))}
                      <RestrictedCodeAccess siteId={siteId} document={document} />
                    </td>
                    <td className="px-3 py-2.5 align-middle text-foreground">{document.gate}</td>
                    <td className="px-3 py-2.5 align-middle text-foreground">{requirementLabel(document.applies_to)}</td>
                    <td className="px-3 py-2.5 align-middle">
                      {document.library === "general" ? (
                        <span className="text-muted-foreground">{libraryLabel(document.library)}</span>
                      ) : (
                        <StatusBadge tone="neutral">{libraryLabel(document.library)}</StatusBadge>
                      )}
                    </td>
                    <td className="px-3 py-2.5 align-middle">
                      <StatusBadge tone={statusTone(document.status)}>{statusLabel(shownStatus(document.status))}</StatusBadge>
                    </td>
                    {canUploadFiles || canRemoveFiles || canVerify ? (
                      <td className="px-3 py-2.5 align-middle whitespace-nowrap">
                        <div className="flex justify-end gap-2">
                          {canUploadFiles && canUpload(document) ? (
                            <Button
                              type="button"
                              size="sm"
                              variant="outline"
                              data-help={document.code === uploadSpot ? "esf-upload" : undefined}
                              onClick={() => {
                                setActionMessage(null);
                                setUploadFile(null);
                                setUploadSub("");
                                setUploadCode(document.code);
                              }}
                            >
                              Upload
                            </Button>
                          ) : null}
                          {canRemoveFiles && document.latest_file ? (
                            <Button
                              type="button"
                              size="sm"
                              variant="outline"
                              className="text-destructive"
                              onClick={() => {
                                const latest = document.latest_file;
                                if (!latest) return;
                                setActionMessage(null);
                                const groups = removeChoices(document);
                                setRemoveTarget({
                                  code: document.code,
                                  groups,
                                  sub: groups.length === 1 ? groups[0].value : "",
                                });
                              }}
                            >
                              Remove
                            </Button>
                          ) : null}
                          {canVerify && document.status === "pending_verification" && roles.includes(document.verified_by_role) ? (
                            <>
                              <Button
                                type="button"
                                size="sm"
                                disabled={verifyMutation.isPending}
                                onClick={() => verifyMutation.mutate(document.code)}
                              >
                                Verify
                              </Button>
                              <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => {
                                  setActionMessage(null);
                                  setRejectReason("");
                                  setRejectCode(document.code);
                                }}
                              >
                                Reject
                              </Button>
                            </>
                          ) : null}
                        </div>
                      </td>
                    ) : null}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <ESiteFolderPdfPreviewDialog
            file={previewFile}
            onClose={() => {
              setChosenFile(null);
              if (linkedFile) setDismissedFileId(linkedFile.id);
            }}
          />
          <Dialog open={rejectCode !== null} onOpenChange={(next) => { if (!next) setRejectCode(null); }}>
            <DialogContent>
              <DialogHeader className="pr-12">
                <DialogTitle>Reject {rejectCode}</DialogTitle>
                <DialogDescription>A reason is required. The document goes back to rejected and can be uploaded again.</DialogDescription>
              </DialogHeader>
              <DialogBody className="space-y-2">
                <Label htmlFor={`esf-reject-${milestone.number}`}>Reason</Label>
                <Textarea
                  id={`esf-reject-${milestone.number}`}
                  value={rejectReason}
                  onChange={(event) => setRejectReason(event.target.value)}
                />
              </DialogBody>
              <DialogFooter>
                <Button type="button" variant="outline" onClick={() => setRejectCode(null)}>Cancel</Button>
                <Button
                  type="button"
                  disabled={rejectReason.trim() === "" || rejectMutation.isPending}
                  onClick={() => rejectMutation.mutate()}
                >
                  Reject
                </Button>
              </DialogFooter>
            </DialogContent>
          </Dialog>
          <Dialog
            open={removeTarget !== null}
            onOpenChange={(next) => {
              if (!next && !removeMutation.isPending) setRemoveTarget(null);
            }}
          >
            <DialogContent>
              <DialogHeader className="pr-12">
                <DialogTitle>Remove {removeTarget?.code}</DialogTitle>
                <DialogDescription>
                  {removeTarget && removeTarget.groups.length > 0
                    ? "The latest file of the sub-code you choose comes off. An older file of that same sub-code stays. Other sub-codes stay. The row returns to Pending upload only when every file is gone."
                    : "The latest file comes off this document. An older version stays if one is already stored. The last file returns the row to Pending upload."}
                </DialogDescription>
              </DialogHeader>
              {removeTarget && removeTarget.groups.length > 0 ? (
                <DialogBody className="space-y-2">
                  <Label htmlFor={`esf-remove-sub-${milestone.number}`}>Sub-code</Label>
                  <select
                    id={`esf-remove-sub-${milestone.number}`}
                    className={`${fieldControlClassName} h-9`}
                    value={removeTarget.sub}
                    onChange={(event) => setRemoveTarget({ ...removeTarget, sub: event.target.value })}
                  >
                    {removeTarget.groups.length > 1 ? <option value="">Choose</option> : null}
                    {removeTarget.groups.map((group) => (
                      <option key={group.value} value={group.value}>
                        {group.label}
                      </option>
                    ))}
                  </select>
                </DialogBody>
              ) : null}
              <DialogFooter>
                <Button type="button" variant="outline" onClick={() => setRemoveTarget(null)} disabled={removeMutation.isPending}>
                  Cancel
                </Button>
                <Button
                  type="button"
                  variant="destructive"
                  disabled={removeTarget === null || (removeTarget.groups.length > 0 && removeTarget.sub === "") || removeMutation.isPending}
                  onClick={() => {
                    if (!removeTarget) return;
                    const chosen = removeTarget.groups.find((group) => group.value === removeTarget.sub);
                    const sub = removeTarget.groups.length === 0 ? null : (chosen?.subCode ?? "");
                    removeMutation.mutate({ code: removeTarget.code, sub });
                  }}
                >
                  Remove file
                </Button>
              </DialogFooter>
            </DialogContent>
          </Dialog>
          <Dialog open={uploadCode !== null} onOpenChange={(next) => { if (!next) setUploadCode(null); }}>
            <DialogContent>
              <DialogHeader className="pr-12">
                <DialogTitle>Upload {uploadCode}</DialogTitle>
                <DialogDescription>
                  Drop a PDF on the box. The stored name is SITEID_CODE_YYYYMMDD_vNN.pdf. The size limit is not configured, and the file is not scanned.
                </DialogDescription>
              </DialogHeader>
              <DialogBody className="space-y-3">
                {subcodeOptions(milestone.documents.find((document) => document.code === uploadCode)?.sub_codes ?? null).length > 0 ? (
                  <div className="space-y-2">
                    <Label htmlFor={`esf-upload-sub-${milestone.number}`}>Sub-code</Label>
                    <select
                      id={`esf-upload-sub-${milestone.number}`}
                      className={`${fieldControlClassName} h-9`}
                      value={uploadSub}
                      onChange={(event) => setUploadSub(event.target.value)}
                    >
                      <option value="">Choose</option>
                      {subcodeOptions(milestone.documents.find((document) => document.code === uploadCode)?.sub_codes ?? null).map((option) => (
                        <option key={option.tag} value={option.tag}>
                          {option.tag}{option.proposed ? " (proposed)" : ""}
                        </option>
                      ))}
                    </select>
                  </div>
                ) : null}
                <ESiteFolderPdfDrop
                  file={uploadFile}
                  disabled={uploadMutation.isPending}
                  progress={uploadPercent}
                  onFile={setUploadFile}
                />
              </DialogBody>
              <DialogFooter>
                <Button type="button" variant="outline" onClick={() => setUploadCode(null)}>Cancel</Button>
                <Button
                  type="button"
                  disabled={uploadFile === null || uploadMutation.isPending || (subcodeOptions(milestone.documents.find((document) => document.code === uploadCode)?.sub_codes ?? null).length > 0 && uploadSub === "")}
                  onClick={() => uploadMutation.mutate()}
                >
                  Store PDF
                </Button>
              </DialogFooter>
            </DialogContent>
          </Dialog>
        </div>
      ) : null}
    </section>
  );
}


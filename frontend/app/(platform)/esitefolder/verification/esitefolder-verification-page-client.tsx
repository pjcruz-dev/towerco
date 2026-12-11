"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useState } from "react";

import { ESiteFolderPdfPreviewDialog } from "@/components/esitefolder/esitefolder-pdf-preview-dialog";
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
import { Textarea } from "@/components/ui/textarea";
import { getErrorMessage } from "@/lib/api/error";
import {
  downloadESiteFolderFile,
  fetchESiteFolderVerification,
  rejectESiteFolderRequirement,
  verifyESiteFolderRequirement,
} from "@/lib/api/modules/esitefolder-api";
import { hasPermission, permissions } from "@/lib/rbac/permissions";
import type { ESiteFolderVerificationRow } from "@/modules/esitefolder/types";
import { useAuthStore } from "@/stores/auth-store";

function libraryLabel(library: string): string {
  if (library === "restricted_recommended") return "Restricted (recommended)";
  if (library.startsWith("restricted")) return "Restricted";
  if (library === "general") return "General";
  return library;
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

export function ESiteFolderVerificationPageClient() {
  const searchParams = useSearchParams();
  const router = useRouter();
  const pathname = usePathname();
  const queryClient = useQueryClient();
  const user = useAuthStore((state) => state.user);
  const effectivePermissions = useAuthStore((state) => state.effectivePermissions);
  const scopedUser = user ? { ...user, permissions: effectivePermissions() } : null;
  const canVerify = hasPermission(scopedUser, [permissions.esitefolderDocumentsVerify]);
  const roles = user?.roles ?? [];
  const library = searchParams.get("library") === "restricted" || searchParams.get("library") === "general"
    ? searchParams.get("library") ?? ""
    : "";
  const page = Math.max(1, Number(searchParams.get("page") ?? "1") || 1);
  const [rejectRow, setRejectRow] = useState<ESiteFolderVerificationRow | null>(null);
  const [previewFile, setPreviewFile] = useState<{ id: string; name: string } | null>(null);
  const [rejectReason, setRejectReason] = useState("");
  const [actionMessage, setActionMessage] = useState<string | null>(null);

  const queue = useQuery({
    queryKey: ["esitefolder", "verification", library, page],
    queryFn: () => fetchESiteFolderVerification({ library: library || undefined, page }),
  });

  const verifyMutation = useMutation({
    mutationFn: (row: ESiteFolderVerificationRow) => verifyESiteFolderRequirement(row.site_id, row.code),
    onSuccess: async () => {
      setActionMessage(null);
      await queryClient.invalidateQueries({ queryKey: ["esitefolder", "verification"] });
      await queryClient.invalidateQueries({ queryKey: ["esitefolder", "workspace"] });
    },
    onError: (error) => setActionMessage(actionError(error)),
  });

  const rejectMutation = useMutation({
    mutationFn: () => rejectESiteFolderRequirement(rejectRow?.site_id ?? "", rejectRow?.code ?? "", rejectReason.trim()),
    onSuccess: async () => {
      setRejectRow(null);
      setRejectReason("");
      setActionMessage(null);
      await queryClient.invalidateQueries({ queryKey: ["esitefolder", "verification"] });
      await queryClient.invalidateQueries({ queryKey: ["esitefolder", "workspace"] });
    },
    onError: (error) => setActionMessage(actionError(error)),
  });

  function replaceParams(next: { library?: string; page?: number }) {
    const params = new URLSearchParams(searchParams.toString());
    const libraryValue = next.library ?? library;
    if (libraryValue === "") params.delete("library");
    else params.set("library", libraryValue);
    const pageValue = next.page ?? page;
    if (pageValue <= 1) params.delete("page");
    else params.set("page", String(pageValue));
    const qs = params.toString();
    router.replace(qs ? `${pathname}?${qs}` : pathname, { scroll: false });
  }

  const rows = queue.data?.data ?? [];
  const meta = queue.data?.meta;

  return (
    <PermissionGate requiredPermissions={[permissions.esitefolderSitesView]}>
      <div className="space-y-6">
        <header>
          <h1 className="text-2xl font-semibold tracking-tight text-foreground">Verification queue</h1>
          <p className="mt-1 max-w-3xl text-sm text-muted-foreground">
            Documents submitted for review. You can verify or reject one only when your role is the register verifier.
            Department roles are not configured, and there is no override.
          </p>
        </header>

        <div className="flex flex-wrap items-center gap-3">
          <label className="text-sm text-foreground" htmlFor="esf-verification-library">
            Library
          </label>
          <select
            id="esf-verification-library"
            className="h-9 rounded-md border border-border bg-background px-3 text-sm text-foreground"
            value={library}
            onChange={(event) => replaceParams({ library: event.target.value, page: 1 })}
          >
            <option value="">All libraries</option>
            <option value="general">General</option>
            <option value="restricted">Restricted</option>
          </select>
        </div>

        {actionMessage ? (
          <p className="text-sm text-destructive" role="alert">{actionMessage}</p>
        ) : null}

        {queue.isPending ? <PageLoadingShell label="Loading verification queue" /> : null}

        {queue.isError ? (
          <div className="rounded-xl border border-border bg-card p-4 shadow-sm" role="alert">
            <p className="text-sm text-foreground">{getErrorMessage(queue.error)}</p>
            <Button type="button" className="mt-3" onClick={() => void queue.refetch()}>
              Retry
            </Button>
          </div>
        ) : null}

        {queue.data && rows.length === 0 ? (
          <p className="text-sm text-muted-foreground">
            {library === ""
              ? "No documents are waiting for verification."
              : "No documents in this library are waiting for verification."}
          </p>
        ) : null}

        {rows.length > 0 ? (
          <div className="overflow-x-auto rounded-xl border border-border bg-card shadow-sm">
            <table className="w-full min-w-[860px] text-left text-sm">
              <thead>
                <tr className="border-b border-border text-xs font-medium text-muted-foreground">
                  <th scope="col" className="px-4 py-2">Site</th>
                  <th scope="col" className="px-4 py-2">Code</th>
                  <th scope="col" className="px-4 py-2">Document</th>
                  <th scope="col" className="px-4 py-2">Library</th>
                  <th scope="col" className="px-4 py-2">Verifier</th>
                  <th scope="col" className="px-4 py-2">File</th>
                  <th scope="col" className="px-4 py-2">Actions</th>
                </tr>
              </thead>
              <tbody>
                {rows.map((row) => {
                  const mine = canVerify && roles.includes(row.verified_by_role);
                  return (
                    <tr key={row.requirement_id} className="border-b border-border last:border-0">
                      <td className="px-4 py-2">
                        <Link href={`/esitefolder/sites/${row.site_id}`} className="font-medium text-foreground underline-offset-4 hover:underline">
                          {row.anchor_site_id ?? row.site_id}
                        </Link>
                      </td>
                      <td className="px-4 py-2 font-mono text-xs font-medium text-foreground">{row.code}</td>
                      <td className="px-4 py-2 text-foreground">{row.name}</td>
                      <td className="px-4 py-2">
                        {row.library === "general" ? (
                          <span className="text-muted-foreground">{libraryLabel(row.library)}</span>
                        ) : (
                          <StatusBadge tone="neutral">{libraryLabel(row.library)}</StatusBadge>
                        )}
                      </td>
                      <td className="px-4 py-2 text-foreground">{row.verified_by_role}</td>
                      <td className="px-4 py-2 text-xs text-muted-foreground">
                        {row.latest_file ? (
                          <span className="font-mono text-foreground">{row.latest_file.display_name}</span>
                        ) : (
                          "—"
                        )}
                      </td>
                      <td className="px-4 py-2">
                        <div className="flex flex-wrap gap-2">
                          {row.latest_file ? (
                            <>
                              <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => {
                                  const file = row.latest_file;
                                  if (!file) return;
                                  setPreviewFile({ id: file.id, name: file.display_name });
                                }}
                              >
                                Preview
                              </Button>
                              <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => {
                                  const file = row.latest_file;
                                  if (!file) return;
                                  void downloadESiteFolderFile(file.id, file.display_name).catch((error: unknown) => setActionMessage(actionError(error)));
                                }}
                              >
                                Download
                              </Button>
                            </>
                          ) : null}
                          {mine ? (
                            <>
                              <Button
                                type="button"
                                size="sm"
                                disabled={verifyMutation.isPending}
                                onClick={() => verifyMutation.mutate(row)}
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
                                  setRejectRow(row);
                                }}
                              >
                                Reject
                              </Button>
                            </>
                          ) : null}
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        ) : null}

        {meta && meta.last_page > 1 ? (
          <div className="flex items-center gap-3 text-sm text-muted-foreground">
            <Button type="button" variant="outline" size="sm" disabled={page <= 1} onClick={() => replaceParams({ page: page - 1 })}>
              Previous
            </Button>
            <span className="tabular-nums">Page {meta.current_page} of {meta.last_page}</span>
            <Button type="button" variant="outline" size="sm" disabled={page >= meta.last_page} onClick={() => replaceParams({ page: page + 1 })}>
              Next
            </Button>
          </div>
        ) : null}

        <ESiteFolderPdfPreviewDialog file={previewFile} onClose={() => setPreviewFile(null)} />
        <Dialog open={rejectRow !== null} onOpenChange={(next) => { if (!next) setRejectRow(null); }}>
          <DialogContent>
            <DialogHeader className="pr-12">
              <DialogTitle>Reject {rejectRow?.code}</DialogTitle>
              <DialogDescription>A reason is required. The document can be uploaded again after rejection.</DialogDescription>
            </DialogHeader>
            <DialogBody className="space-y-2">
              <Label htmlFor="esf-queue-reject">Reason</Label>
              <Textarea
                id="esf-queue-reject"
                value={rejectReason}
                onChange={(event) => setRejectReason(event.target.value)}
              />
            </DialogBody>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setRejectRow(null)}>Cancel</Button>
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
      </div>
    </PermissionGate>
  );
}

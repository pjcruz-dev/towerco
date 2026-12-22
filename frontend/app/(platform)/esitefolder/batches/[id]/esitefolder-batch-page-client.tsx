"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { useParams } from "next/navigation";
import { useState } from "react";

import { ESiteFolderPdfDrop } from "@/components/esitefolder/esitefolder-pdf-drop";
import { PermissionGate } from "@/components/layout/permission-gate";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { PageLoadingShell } from "@/components/ui/page-skeletons";
import { StatusBadge } from "@/components/ui/status-badge";
import { getErrorMessage } from "@/lib/api/error";
import { attachESiteFolderBatchSites, completeESiteFolderUpload, createESiteFolderUpload, downloadESiteFolderFile, fetchESiteFolderBatch, fetchESiteFolderSites, requestESiteFolderBatchRestrictedAccess, storeESiteFolderUpload } from "@/lib/api/modules/esitefolder-api";
import { hasPermission, permissions } from "@/lib/rbac/permissions";
import { useAuthStore } from "@/stores/auth-store";

export function ESiteFolderBatchPageClient() {
  const params = useParams<{ id: string }>();
  const id = params.id;
  const queryClient = useQueryClient();
  const user = useAuthStore((state) => state.user);
  const effectivePermissions = useAuthStore((state) => state.effectivePermissions);
  const scopedUser = user ? { ...user, permissions: effectivePermissions() } : null;
  const canManage = hasPermission(scopedUser, [permissions.esitefolderSitesManage]);
  const [search, setSearch] = useState("");
  const [submitted, setSubmitted] = useState("");
  const [selected, setSelected] = useState<string[]>([]);
  const [message, setMessage] = useState<string | null>(null);
  const [storingCode, setStoringCode] = useState<string | null>(null);

  const query = useQuery({
    queryKey: ["esitefolder", "batch", id],
    queryFn: () => fetchESiteFolderBatch(id),
    enabled: Boolean(id),
  });
  const sites = useQuery({
    queryKey: ["esitefolder", "batch-site-search", id, submitted, query.data?.mno],
    queryFn: () =>
      fetchESiteFolderSites({
        search: submitted,
        mno: query.data?.mno,
        per_page: 20,
      }),
    enabled: Boolean(query.data) && submitted.trim() !== "",
  });

  const attach = useMutation({
    mutationFn: () => attachESiteFolderBatchSites(id, selected),
    onSuccess: async () => {
      setSelected([]);
      setMessage(null);
      await queryClient.invalidateQueries({ queryKey: ["esitefolder", "batch", id] });
      await queryClient.invalidateQueries({ queryKey: ["esitefolder", "batches"] });
    },
    onError: (error) => setMessage(fieldMessage(error)),
  });

  const batch = query.data;

  return (
    <PermissionGate requiredPermissions={[permissions.esitefolderSitesView]}>
      <div className="space-y-6">
        <p>
          <Link href="/esitefolder/batches" className="text-sm font-medium text-foreground underline-offset-4 hover:underline">
            Batches
          </Link>
        </p>
        {query.isPending ? <PageLoadingShell label="Loading batch" /> : null}
        {query.isError ? (
          <div className="rounded-xl border border-border bg-card p-4 shadow-sm" role="alert">
            <p className="text-sm text-foreground">{getErrorMessage(query.error)}</p>
            <Button type="button" className="mt-3" onClick={() => void query.refetch()}>
              Retry
            </Button>
          </div>
        ) : null}
        {batch ? (
          <>
            <header>
              <h1 className="text-2xl font-semibold tracking-tight text-foreground">
                {batch.mno} batch
              </h1>
              <p className="mt-1 text-sm text-muted-foreground">
                Reference {batch.reference ?? "not set"} · {batch.site_count} site{batch.site_count === 1 ? "" : "s"}
              </p>
            </header>

            {batch.restricted_access && batch.restricted_access.status !== "approver" && batch.documents.some((document) => document.library !== "general") ? (
              <section className="rounded-xl border border-border bg-card p-4 shadow-sm">
                <h2 className="text-base font-medium text-foreground">Restricted files</h2>
                <p className="mt-1 text-sm text-muted-foreground">
                  Restricted files on this batch need approval before view or download. Request the code you need. One approval opens that code for 3 days.
                </p>
              </section>
            ) : null}

            <section className="rounded-xl border border-border bg-card p-4 shadow-sm">
              <h2 className="text-base font-medium text-foreground">Shared documents</h2>
              <p className="mt-1 text-sm text-muted-foreground">
                These files belong to the batch. Linking a site does not create a site file.
                {batch.reference
                  ? " PDF only. A new store keeps the previous version."
                  : " Filing needs a batch reference. The workbook does not name one, so this batch cannot take batch documents yet."}
              </p>
              <div className="mt-3 overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <thead>
                    <tr className="border-b border-border text-xs font-medium text-muted-foreground">
                      <th scope="col" className="px-2 py-2">Code</th>
                      <th scope="col" className="px-2 py-2">Document</th>
                      <th scope="col" className="px-2 py-2">Status</th>
                    </tr>
                  </thead>
                  <tbody>
                    {batch.documents.map((document) => (
                      <tr key={document.code} className="border-b border-border last:border-0">
                        <td className="px-2 py-2 font-mono text-xs text-foreground">{document.code}</td>
                        <td className="px-2 py-2 text-foreground">
                          {document.name}
                          {document.subcodes_proposed ? (
                            <span className="mt-1 block text-xs text-muted-foreground">Proposed sub-codes</span>
                          ) : null}
                          {document.latest_file ? (
                            <button
                              type="button"
                              className="mt-1 block font-mono text-xs text-foreground underline-offset-4 hover:underline"
                              onClick={() => {
                                if (document.library !== "general" && document.restricted_access?.can_open !== true) {
                                  setMessage(`Request ${document.code} access before opening this file.`);
                                  return;
                                }
                                void downloadESiteFolderFile(document.latest_file?.id ?? "", document.latest_file?.display_name ?? "file.pdf")
                                  .catch((error: unknown) => setMessage(fieldMessage(error)));
                              }}
                            >
                              {document.latest_file.display_name}
                            </button>
                          ) : null}
                          {document.library !== "general" && document.restricted_access?.status !== "approver" ? (
                            <div className="mt-2">
                              <p className="text-xs text-muted-foreground">
                                {document.restricted_access?.status === "granted"
                                  ? `${document.code} access is open.`
                                  : document.restricted_access?.status === "pending"
                                    ? `A Restricted Approver has your ${document.code} request.`
                                    : document.restricted_access?.status === "denied"
                                      ? `The last ${document.code} request was denied. You can ask again.`
                                      : `Request ${document.code} before view or download.`}
                              </p>
                              {document.restricted_access?.can_open !== true && document.restricted_access?.status !== "pending" ? (
                                <Button
                                  type="button"
                                  size="sm"
                                  className="mt-2"
                                  onClick={() => {
                                    void requestESiteFolderBatchRestrictedAccess(id, document.code)
                                      .then(() => queryClient.invalidateQueries({ queryKey: ["esitefolder", "batch", id] }))
                                      .catch((error: unknown) => setMessage(fieldMessage(error)));
                                  }}
                                >
                                  Request {document.code} access
                                </Button>
                              ) : null}
                            </div>
                          ) : null}
                        </td>
                        <td className="px-2 py-2">
                          <StatusBadge tone="neutral">Shared</StatusBadge>
                          {canManage && batch.reference ? (
                            <div className="mt-2 max-w-xs">
                              <ESiteFolderPdfDrop
                                compact
                                file={null}
                                disabled={storingCode !== null}
                                onFile={(file) => {
                                  if (!file) return;
                                  setMessage(null);
                                  setStoringCode(document.code);
                                  void (async () => {
                                    try {
                                      const opened = await createESiteFolderUpload({
                                        batch_id: batch.id,
                                        code: document.code,
                                        size_bytes: file.size,
                                      });
                                      if (opened.mode === "presigned" && opened.upload) {
                                        const sent = await fetch(opened.upload.url, {
                                          method: opened.upload.method,
                                          headers: opened.upload.headers,
                                          body: file,
                                        });
                                        if (!sent.ok) throw new Error("The PDF was not accepted by storage.");
                                        await completeESiteFolderUpload(opened.token);
                                      } else {
                                        await storeESiteFolderUpload(opened.token, file);
                                      }
                                      await queryClient.invalidateQueries({ queryKey: ["esitefolder", "batch", id] });
                                    } catch (error) {
                                      setMessage(fieldMessage(error));
                                    } finally {
                                      setStoringCode(null);
                                    }
                                  })();
                                }}
                              />
                            </div>
                          ) : null}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </section>

            <section className="rounded-xl border border-border bg-card p-4 shadow-sm">
              <h2 className="text-base font-medium text-foreground">Linked sites</h2>
              {batch.sites.length === 0 ? (
                <p className="mt-2 text-sm text-muted-foreground">No sites linked.</p>
              ) : (
                <ul className="mt-2 space-y-1 text-sm">
                  {batch.sites.map((site) => (
                    <li key={site.id}>
                      <Link href={`/esitefolder/sites/${site.id}`} className="font-medium text-foreground underline-offset-4 hover:underline">
                        {site.anchor_site_id}
                      </Link>
                      <span className="text-muted-foreground"> · {site.region}</span>
                    </li>
                  ))}
                </ul>
              )}

              {canManage ? (
                <form
                  className="mt-4 space-y-3"
                  onSubmit={(event) => {
                    event.preventDefault();
                    setSubmitted(search.trim());
                  }}
                >
                  <div className="space-y-2">
                    <Label htmlFor="esf-batch-site-search">Find a {batch.mno} site</Label>
                    <div className="flex gap-2">
                      <Input
                        id="esf-batch-site-search"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder="Anchor site id"
                      />
                      <Button type="submit" variant="outline">
                        Search
                      </Button>
                    </div>
                  </div>
                  {sites.data ? (
                    sites.data.data.length === 0 ? (
                      <p className="text-sm text-muted-foreground">No matching sites.</p>
                    ) : (
                      <ul className="space-y-2">
                        {sites.data.data.map((site) => (
                          <li key={site.id}>
                            <label className="flex items-center gap-2 text-sm text-foreground">
                              <input
                                type="checkbox"
                                checked={selected.includes(site.id)}
                                onChange={(event) =>
                                  setSelected((current) =>
                                    event.target.checked ? [...current, site.id] : current.filter((value) => value !== site.id),
                                  )
                                }
                              />
                              <span className="font-mono text-xs">{site.anchor_site_id}</span>
                              <span className="text-muted-foreground">{site.region}</span>
                            </label>
                          </li>
                        ))}
                      </ul>
                    )
                  ) : null}
                  <Button type="button" disabled={selected.length === 0 || attach.isPending} onClick={() => attach.mutate()}>
                    Link selected sites
                  </Button>
                  {message ? (
                    <p className="text-sm text-destructive" role="alert">
                      {message}
                    </p>
                  ) : null}
                </form>
              ) : null}
            </section>
          </>
        ) : null}
      </div>
    </PermissionGate>
  );
}

function fieldMessage(error: unknown): string {
  if (typeof error === "object" && error !== null && "response" in error) {
    const data = (error as { response?: { data?: { errors?: Record<string, string[]>; message?: string } } }).response?.data;
    const first = data?.errors ? Object.values(data.errors).flat()[0] : undefined;
    if (typeof first === "string" && first !== "") return first;
    if (data?.message) return data.message;
  }
  return getErrorMessage(error);
}

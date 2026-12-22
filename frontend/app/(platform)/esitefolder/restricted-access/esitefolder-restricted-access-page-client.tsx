"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useState } from "react";

import { PermissionGate } from "@/components/layout/permission-gate";
import { Button } from "@/components/ui/button";
import { PageLoadingShell } from "@/components/ui/page-skeletons";
import { getErrorMessage } from "@/lib/api/error";
import {
  approveESiteFolderRestrictedAccess,
  denyESiteFolderRestrictedAccess,
  fetchESiteFolderRestrictedAccessQueue,
} from "@/lib/api/modules/esitefolder-api";
import { permissions } from "@/lib/rbac/permissions";
import type { ESiteFolderRestrictedAccessRow } from "@/modules/esitefolder/types";

function placeLabel(row: ESiteFolderRestrictedAccessRow): string {
  if (row.anchor_site_id) return row.anchor_site_id;
  if (row.batch_label) return row.batch_label;
  return "Restricted files";
}

function placeHref(row: ESiteFolderRestrictedAccessRow): string | null {
  if (row.site_id) return `/esitefolder/sites/${row.site_id}`;
  if (row.batch_id) return `/esitefolder/batches/${row.batch_id}`;
  return null;
}

export function ESiteFolderRestrictedAccessPageClient() {
  const searchParams = useSearchParams();
  const router = useRouter();
  const pathname = usePathname();
  const queryClient = useQueryClient();
  const page = Math.max(1, Number(searchParams.get("page") ?? "1") || 1);
  const [message, setMessage] = useState<string | null>(null);

  const queue = useQuery({
    queryKey: ["esitefolder", "restricted-access", page],
    queryFn: () => fetchESiteFolderRestrictedAccessQueue(page),
  });

  const decide = useMutation({
    mutationFn: ({ id, approve }: { id: string; approve: boolean }) =>
      approve ? approveESiteFolderRestrictedAccess(id) : denyESiteFolderRestrictedAccess(id),
    onSuccess: async () => {
      setMessage(null);
      await queryClient.invalidateQueries({ queryKey: ["esitefolder", "restricted-access"] });
    },
    onError: (error) => setMessage(getErrorMessage(error)),
  });

  const rows = queue.data?.data ?? [];
  const meta = queue.data?.meta;

  function setPage(next: number) {
    const params = new URLSearchParams(searchParams.toString());
    if (next <= 1) params.delete("page");
    else params.set("page", String(next));
    const qs = params.toString();
    router.replace(qs ? `${pathname}?${qs}` : pathname);
  }

  return (
    <PermissionGate requiredPermissions={[permissions.esitefolderRestrictedApprove]}>
      <div className="space-y-6">
        <header>
          <h1 className="text-2xl font-semibold tracking-tight text-foreground">Restricted access</h1>
          <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
            Approve a request to open that Restricted code on the site for 3 days. The requester gets an email when you decide.
          </p>
        </header>

        {queue.isPending ? <PageLoadingShell label="Loading Restricted access requests" /> : null}

        {queue.isError ? (
          <div className="rounded-xl border border-border bg-card p-4 shadow-sm" role="alert">
            <p className="text-sm text-foreground">{getErrorMessage(queue.error)}</p>
            <Button type="button" className="mt-3" onClick={() => void queue.refetch()}>
              Retry
            </Button>
          </div>
        ) : null}

        {message ? (
          <p className="text-sm text-destructive" role="alert">
            {message}
          </p>
        ) : null}

        {queue.data && rows.length === 0 ? (
          <p className="text-sm text-muted-foreground">No Restricted access requests are waiting.</p>
        ) : null}

        {rows.length > 0 ? (
          <div className="overflow-x-auto rounded-xl border border-border bg-card shadow-sm">
            <table className="w-full min-w-[720px] text-left text-sm">
              <thead>
                <tr className="border-b border-border bg-muted/40 text-xs font-medium text-muted-foreground">
                  <th scope="col" className="px-4 py-2.5">Site</th>
                  <th scope="col" className="px-4 py-2.5">Code</th>
                  <th scope="col" className="px-4 py-2.5">Requester</th>
                  <th scope="col" className="px-4 py-2.5">Reason</th>
                  <th scope="col" className="px-4 py-2.5 text-right">Actions</th>
                </tr>
              </thead>
              <tbody>
                {rows.map((row) => {
                  const href = placeHref(row);
                  return (
                    <tr key={row.id} className="border-b border-border last:border-0">
                      <td className="px-4 py-2.5 align-middle">
                        {href ? (
                          <Link href={href} className="font-medium text-foreground underline-offset-4 hover:underline">
                            {placeLabel(row)}
                          </Link>
                        ) : (
                          placeLabel(row)
                        )}
                      </td>
                      <td className="px-4 py-2.5 align-middle">
                        <span className="font-mono text-xs text-foreground">{row.register_code ?? "—"}</span>
                        {row.document_name ? (
                          <span className="mt-0.5 block text-xs text-muted-foreground">{row.document_name}</span>
                        ) : null}
                      </td>
                      <td className="px-4 py-2.5 align-middle text-foreground">
                        {row.requester_name}
                        <span className="mt-0.5 block text-xs text-muted-foreground">{row.requester_email}</span>
                      </td>
                      <td className="px-4 py-2.5 align-middle text-muted-foreground">{row.reason || "No reason given"}</td>
                      <td className="px-4 py-2.5 align-middle">
                        <div className="flex justify-end gap-2">
                          <Button
                            type="button"
                            size="sm"
                            disabled={decide.isPending}
                            onClick={() => decide.mutate({ id: row.id, approve: true })}
                          >
                            Approve
                          </Button>
                          <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={decide.isPending}
                            onClick={() => decide.mutate({ id: row.id, approve: false })}
                          >
                            Deny
                          </Button>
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
          <div className="flex items-center gap-2">
            <Button type="button" variant="outline" size="sm" disabled={page <= 1} onClick={() => setPage(page - 1)}>
              Previous
            </Button>
            <p className="text-sm text-muted-foreground">
              Page {meta.current_page} of {meta.last_page}
            </p>
            <Button
              type="button"
              variant="outline"
              size="sm"
              disabled={page >= meta.last_page}
              onClick={() => setPage(page + 1)}
            >
              Next
            </Button>
          </div>
        ) : null}
      </div>
    </PermissionGate>
  );
}

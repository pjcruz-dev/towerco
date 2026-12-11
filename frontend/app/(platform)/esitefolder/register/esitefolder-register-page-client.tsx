"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { useState } from "react";

import { ESiteFolderRegisterDocumentSheet } from "@/components/esitefolder/esitefolder-register-document-sheet";
import { LiveProductTourHost } from "@/components/help/live-product-tour-host";
import { ESiteFolderHelpEntryActions } from "@/components/help/esitefolder-help-entry-actions";
import { PermissionGate } from "@/components/layout/permission-gate";
import { Button } from "@/components/ui/button";
import { PageLoadingShell } from "@/components/ui/page-skeletons";
import { getErrorMessage } from "@/lib/api/error";
import { fetchESiteFolderRegister } from "@/lib/api/modules/esitefolder-api";
import { ESITEFOLDER_MILESTONES, esitefolderMilestoneLabel } from "@/lib/esitefolder/milestones";
import { hasPermission, permissions } from "@/lib/rbac/permissions";
import type { ESiteFolderRegisterItem } from "@/modules/esitefolder/types";
import { useAuthStore } from "@/stores/auth-store";

function libraryLabel(library: ESiteFolderRegisterItem["library"]): string {
  if (library === "restricted_recommended") return "Restricted (recommended)";
  if (library === "restricted") return "Restricted";
  return "General";
}

export function ESiteFolderRegisterPageClient() {
  const queryClient = useQueryClient();
  const user = useAuthStore((state) => state.user);
  const effectivePermissions = useAuthStore((state) => state.effectivePermissions);
  const scopedUser = user ? { ...user, permissions: effectivePermissions() } : null;
  const canManage = hasPermission(scopedUser, [permissions.esitefolderSitesManage]);
  const query = useQuery({
    queryKey: ["esitefolder", "register"],
    queryFn: fetchESiteFolderRegister,
  });
  const [draft, setDraft] = useState<{ milestone: number; item: ESiteFolderRegisterItem | null } | null>(null);

  const items = query.data ?? [];

  return (
    <PermissionGate requiredPermissions={[permissions.esitefolderRegisterView]}>
      <LiveProductTourHost />
      <div className="space-y-6" data-help="esf-register">
        <header className="flex flex-wrap items-end justify-between gap-3">
          <div>
            <h1 className="text-2xl font-semibold tracking-tight text-foreground">Documents</h1>
            <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
              Codes, gates, and requirements for every milestone. A new document shows on the site and on Overview.
            </p>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <ESiteFolderHelpEntryActions showHelp showTour={false} />
            {canManage ? (
              <Button type="button" data-help="esf-add-document" onClick={() => setDraft({ milestone: 1, item: null })}>
                Add document
              </Button>
            ) : null}
          </div>
        </header>

        {query.isPending ? <PageLoadingShell label="Loading documents" /> : null}
        {query.isError ? (
          <div className="rounded-xl border border-border bg-card p-4 shadow-sm" role="alert">
            <p className="text-sm text-foreground">{getErrorMessage(query.error)}</p>
            <Button type="button" className="mt-3" onClick={() => void query.refetch()}>
              Retry
            </Button>
          </div>
        ) : null}

        {query.data && items.length === 0 ? (
          <p className="text-sm text-muted-foreground">No documents yet. Refresh to load the register.</p>
        ) : null}

        {items.length > 0 ? (
          <div className="space-y-4">
            {ESITEFOLDER_MILESTONES.map((milestone) => {
              const rows = items.filter((item) => item.milestone === milestone.number);
              return (
                <section key={milestone.number} className="overflow-hidden rounded-xl border border-border bg-card shadow-sm">
                  <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border px-4 py-3">
                    <h2 className="text-base font-medium text-foreground">
                      <span className="font-mono text-xs tabular-nums text-muted-foreground">
                        {String(milestone.number).padStart(2, "0")}
                      </span>{" "}
                      {esitefolderMilestoneLabel(milestone.number)}
                    </h2>
                    {canManage ? (
                      <Button type="button" variant="outline" size="sm" onClick={() => setDraft({ milestone: milestone.number, item: null })}>
                        Add to this milestone
                      </Button>
                    ) : null}
                  </div>
                  {rows.length === 0 ? (
                    <p className="px-4 py-3 text-sm text-muted-foreground">No documents on this milestone.</p>
                  ) : (
                    <div className="overflow-x-auto">
                      <table className="w-full min-w-[720px] text-left text-sm">
                        <thead>
                          <tr className="border-b border-border bg-muted/40 text-xs font-medium text-muted-foreground">
                            <th scope="col" className="px-4 py-2.5">Code</th>
                            <th scope="col" className="px-4 py-2.5">Document</th>
                            <th scope="col" className="px-4 py-2.5">Gate</th>
                            <th scope="col" className="px-4 py-2.5">Requirement</th>
                            <th scope="col" className="px-4 py-2.5">Library</th>
                            {canManage ? <th scope="col" className="px-4 py-2.5 text-right">Actions</th> : null}
                          </tr>
                        </thead>
                        <tbody>
                          {rows.map((item) => (
                            <tr key={item.id} className="border-b border-border last:border-0 hover:bg-muted/30">
                              <td className="px-4 py-2.5 font-mono text-xs font-medium text-foreground">{item.code}</td>
                              <td className="px-4 py-2.5 text-foreground">{item.name}</td>
                              <td className="px-4 py-2.5 text-foreground">{item.gate}</td>
                              <td className="px-4 py-2.5 text-muted-foreground">{item.applies_to}</td>
                              <td className="px-4 py-2.5 text-muted-foreground">{libraryLabel(item.library)}</td>
                              {canManage ? (
                                <td className="px-4 py-2.5 text-right">
                                  <Button type="button" variant="outline" size="sm" onClick={() => setDraft({ milestone: item.milestone, item })}>
                                    Edit
                                  </Button>
                                </td>
                              ) : null}
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  )}
                </section>
              );
            })}
          </div>
        ) : null}

        <ESiteFolderRegisterDocumentSheet
          open={draft !== null}
          milestone={draft?.milestone ?? 1}
          item={draft?.item ?? null}
          onOpenChange={(open) => {
            if (!open) setDraft(null);
          }}
          onSaved={() => {
            void queryClient.invalidateQueries({ queryKey: ["esitefolder"] });
          }}
        />
      </div>
    </PermissionGate>
  );
}

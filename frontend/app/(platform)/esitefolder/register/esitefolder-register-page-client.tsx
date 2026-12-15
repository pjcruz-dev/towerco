"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { ChevronDown } from "lucide-react";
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
import { cn } from "@/lib/utils";
import { hasPermission, permissions } from "@/lib/rbac/permissions";
import type { ESiteFolderRegisterItem } from "@/modules/esitefolder/types";
import { useAuthStore } from "@/stores/auth-store";

function libraryLabel(library: ESiteFolderRegisterItem["library"]): string {
  if (library === "restricted_recommended") return "Restricted (recommended)";
  if (library === "restricted") return "Restricted";
  return "General";
}

function subCodeLabel(raw: string): string {
  return raw
    .split(/[;,]/)
    .map((part) => part.trim())
    .filter((part) => part !== "")
    .map((part) => {
      const proposed = /^proposed:\s*/i.test(part);
      const tag = part.replace(/^proposed:\s*/i, "").trim().toUpperCase();
      return proposed ? `${tag} (proposed)` : tag;
    })
    .filter((tag) => tag !== "" && tag !== "(proposed)")
    .join(", ");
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
  const [openMilestones, setOpenMilestones] = useState<number[]>(() => ESITEFOLDER_MILESTONES.map((milestone) => milestone.number));

  const items = query.data ?? [];
  const allOpen = ESITEFOLDER_MILESTONES.every((milestone) => openMilestones.includes(milestone.number));

  function toggleMilestone(number: number) {
    setOpenMilestones((current) =>
      current.includes(number) ? current.filter((value) => value !== number) : [...current, number],
    );
  }

  return (
    <PermissionGate requiredPermissions={[permissions.esitefolderSitesManage]}>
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
            <div className="flex justify-end">
              <Button
                type="button"
                variant="ghost"
                size="sm"
                onClick={() =>
                  setOpenMilestones(allOpen ? [] : ESITEFOLDER_MILESTONES.map((milestone) => milestone.number))
                }
              >
                {allOpen ? "Collapse all" : "Expand all"}
              </Button>
            </div>
            {ESITEFOLDER_MILESTONES.map((milestone) => {
              const rows = items.filter((item) => item.milestone === milestone.number);
              const open = openMilestones.includes(milestone.number);
              const panelId = `esf-milestone-${milestone.number}`;
              return (
                <section key={milestone.number} className="overflow-hidden rounded-xl border border-border bg-card shadow-sm">
                  <div className={cn("flex flex-wrap items-center justify-between gap-3 px-4 py-3", open && "border-b border-border")}>
                    <h2 className="min-w-0 flex-1 text-base font-medium text-foreground">
                      <button
                        type="button"
                        className="flex w-full items-center gap-2 text-left"
                        aria-expanded={open}
                        aria-controls={panelId}
                        onClick={() => toggleMilestone(milestone.number)}
                      >
                        <ChevronDown
                          className={cn("size-4 shrink-0 text-muted-foreground transition-transform", open ? "" : "-rotate-90")}
                          aria-hidden
                        />
                        <span className="font-mono text-xs tabular-nums text-muted-foreground">
                          {String(milestone.number).padStart(2, "0")}
                        </span>
                        <span>{esitefolderMilestoneLabel(milestone.number)}</span>
                        <span className="text-xs font-normal text-muted-foreground">
                          {rows.length} {rows.length === 1 ? "document" : "documents"}
                        </span>
                      </button>
                    </h2>
                    {canManage ? (
                      <Button type="button" variant="outline" size="sm" onClick={() => setDraft({ milestone: milestone.number, item: null })}>
                        Add to this milestone
                      </Button>
                    ) : null}
                  </div>
                  {open && rows.length === 0 ? (
                    <p id={panelId} className="px-4 py-3 text-sm text-muted-foreground">No documents on this milestone.</p>
                  ) : null}
                  {open && rows.length > 0 ? (
                    <div id={panelId} className="overflow-x-auto">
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
                              <td className="px-4 py-2.5 text-foreground">
                                <div>{item.name}</div>
                                {item.sub_codes ? (
                                  <p className="mt-0.5 text-xs text-muted-foreground">{subCodeLabel(item.sub_codes)}</p>
                                ) : null}
                              </td>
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
                  ) : null}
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

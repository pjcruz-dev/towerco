"use client";

import { useQuery } from "@tanstack/react-query";
import { usePathname, useRouter, useSearchParams } from "next/navigation";

import { PermissionGate } from "@/components/layout/permission-gate";
import { Button } from "@/components/ui/button";
import { PageLoadingShell } from "@/components/ui/page-skeletons";
import { StatusBadge } from "@/components/ui/status-badge";
import { getErrorMessage } from "@/lib/api/error";
import { fetchESiteFolderGaps, fetchESiteFolderRecurring } from "@/lib/api/modules/esitefolder-api";
import { permissions } from "@/lib/rbac/permissions";

export function ESiteFolderTrackingPageClient() {
  const searchParams = useSearchParams();
  const router = useRouter();
  const pathname = usePathname();
  const tab = searchParams.get("tab") === "recurring" ? "recurring" : "gaps";

  const gaps = useQuery({
    queryKey: ["esitefolder", "gaps"],
    queryFn: fetchESiteFolderGaps,
    enabled: tab === "gaps",
  });
  const recurring = useQuery({
    queryKey: ["esitefolder", "recurring"],
    queryFn: fetchESiteFolderRecurring,
    enabled: tab === "recurring",
  });
  const query = tab === "gaps" ? gaps : recurring;

  function setTab(next: "gaps" | "recurring") {
    const params = new URLSearchParams(searchParams.toString());
    params.set("tab", next);
    router.replace(`${pathname}?${params.toString()}`, { scroll: false });
  }

  return (
    <PermissionGate requiredPermissions={[permissions.esitefolderSitesView]}>
      <div className="space-y-6">
        <header>
          <h1 className="text-2xl font-semibold tracking-tight text-foreground">Tracking</h1>
          <p className="mt-1 max-w-3xl text-sm text-muted-foreground">
            Gaps and recurring proposals are read-only. They are not register codes, and there is no upload for them.
            The 22 and 192 site exceptions stay unresolved.
          </p>
        </header>

        <div className="flex gap-2" role="tablist" aria-label="Tracking lists">
          <Button type="button" variant={tab === "gaps" ? "default" : "outline"} role="tab" aria-selected={tab === "gaps"} onClick={() => setTab("gaps")}>
            Gaps
          </Button>
          <Button type="button" variant={tab === "recurring" ? "default" : "outline"} role="tab" aria-selected={tab === "recurring"} onClick={() => setTab("recurring")}>
            Recurring
          </Button>
        </div>

        {query.isPending ? <PageLoadingShell label="Loading tracking" /> : null}
        {query.isError ? (
          <div className="rounded-xl border border-border bg-card p-4 shadow-sm" role="alert">
            <p className="text-sm text-foreground">{getErrorMessage(query.error)}</p>
            <Button type="button" className="mt-3" onClick={() => void query.refetch()}>
              Retry
            </Button>
          </div>
        ) : null}

        {tab === "gaps" && gaps.data ? (
          gaps.data.length === 0 ? (
            <p className="text-sm text-muted-foreground">No gaps recorded.</p>
          ) : (
            <div className="overflow-x-auto rounded-xl border border-border bg-card shadow-sm">
              <table className="w-full min-w-[720px] text-left text-sm">
                <thead>
                  <tr className="border-b border-border text-xs font-medium text-muted-foreground">
                    <th scope="col" className="px-4 py-2">Item</th>
                    <th scope="col" className="px-4 py-2">Proposed handling</th>
                    <th scope="col" className="px-4 py-2">Folder</th>
                    <th scope="col" className="px-4 py-2">State</th>
                  </tr>
                </thead>
                <tbody>
                  {gaps.data.map((row) => (
                    <tr key={row.id} className="border-b border-border last:border-0">
                      <td className="px-4 py-2 text-foreground">{row.item}</td>
                      <td className="px-4 py-2 text-muted-foreground">{row.proposed_handling}</td>
                      <td className="px-4 py-2 text-foreground">{row.folder}</td>
                      <td className="px-4 py-2">
                        <StatusBadge tone="warning">To confirm</StatusBadge>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )
        ) : null}

        {tab === "recurring" && recurring.data ? (
          recurring.data.length === 0 ? (
            <p className="text-sm text-muted-foreground">No recurring proposals.</p>
          ) : (
            <div className="overflow-x-auto rounded-xl border border-border bg-card shadow-sm">
              <table className="w-full min-w-[720px] text-left text-sm">
                <thead>
                  <tr className="border-b border-border text-xs font-medium text-muted-foreground">
                    <th scope="col" className="px-4 py-2">Code</th>
                    <th scope="col" className="px-4 py-2">Document</th>
                    <th scope="col" className="px-4 py-2">Library</th>
                    <th scope="col" className="px-4 py-2">Frequency</th>
                    <th scope="col" className="px-4 py-2">Approval</th>
                  </tr>
                </thead>
                <tbody>
                  {recurring.data.map((row) => (
                    <tr key={row.id} className="border-b border-border last:border-0">
                      <td className="px-4 py-2 font-mono text-xs text-foreground">{row.code}</td>
                      <td className="px-4 py-2 text-foreground">{row.name}</td>
                      <td className="px-4 py-2 text-foreground">{row.library}</td>
                      <td className="px-4 py-2 text-foreground">{row.frequency}</td>
                      <td className="px-4 py-2">
                        <StatusBadge tone="warning">Proposed</StatusBadge>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )
        ) : null}
      </div>
    </PermissionGate>
  );
}

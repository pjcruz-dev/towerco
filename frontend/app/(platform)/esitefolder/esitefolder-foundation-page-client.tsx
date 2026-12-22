"use client";

import { keepPreviousData, useQuery } from "@tanstack/react-query";
import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";

import { ESiteFolderReportFilterBar } from "@/components/esitefolder/esitefolder-report-filter-bar";
import { ESiteFolderHelpEntryActions } from "@/components/help/esitefolder-help-entry-actions";
import { LiveProductTourHost } from "@/components/help/live-product-tour-host";
import { PermissionGate } from "@/components/layout/permission-gate";
import { Button } from "@/components/ui/button";
import { PageLoadingShell } from "@/components/ui/page-skeletons";
import { getErrorMessage } from "@/lib/api/error";
import { fetchESiteFolderFoundation, fetchESiteFolderReport } from "@/lib/api/modules/esitefolder-api";
import {
  ESITEFOLDER_OVERVIEW_PATH,
  esitefolderReportHref,
  readESiteFolderReportQuery,
} from "@/modules/esitefolder/esitefolder-reports-query";
import { usePermission } from "@/hooks/use-permission";
import { permissions } from "@/lib/rbac/permissions";
import type { ESiteFolderOverviewMilestone, ESiteFolderOverviewSite } from "@/modules/esitefolder/types";

export function ESiteFolderFoundationPageClient() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const queryState = readESiteFolderReportQuery(searchParams);
  const canViewSites = usePermission([permissions.esitefolderSitesView]);
  const customRange = Boolean(queryState.uploadedFrom || queryState.uploadedTo);

  const query = useQuery({
    queryKey: ["esitefolder", "foundation"],
    queryFn: fetchESiteFolderFoundation,
  });

  const reportQuery = useQuery({
    queryKey: ["esitefolder", "reports", "overview", queryState],
    queryFn: () =>
      fetchESiteFolderReport({
        period: customRange ? undefined : queryState.period,
        region: queryState.region || undefined,
        code: queryState.code || undefined,
        uploaded_from: queryState.uploadedFrom || undefined,
        uploaded_to: queryState.uploadedTo || undefined,
      }),
    enabled: canViewSites,
    placeholderData: keepPreviousData,
  });

  const foundation = query.data;
  const overview = foundation?.overview;
  const report = reportQuery.data;

  function replaceFilters(patch: Record<string, string | null>) {
    router.replace(esitefolderReportHref(searchParams, patch, ESITEFOLDER_OVERVIEW_PATH), { scroll: false });
  }

  return (
    <PermissionGate requiredPermissions={[permissions.esitefolderRegisterView]}>
      <LiveProductTourHost />
      <div className="space-y-6">
        <header className="flex flex-wrap items-end justify-between gap-3">
          <div>
            <h1 className="text-2xl font-semibold tracking-tight text-foreground">Overview</h1>
            <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
              Project waterfall for the seven milestones. Each stage fills as documents are filed on the sites.
            </p>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <ESiteFolderHelpEntryActions />
            <Button variant="outline" render={<Link href="/esitefolder/sites" />}>
              Site directory
            </Button>
          </div>
        </header>

        {canViewSites ? (
          <ESiteFolderReportFilterBar
            idPrefix="esf-overview"
            queryState={queryState}
            regions={report?.facets.regions ?? []}
            codes={report?.facets.codes ?? []}
            onReplace={replaceFilters}
          />
        ) : null}

        {canViewSites && reportQuery.isError ? (
          <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-card px-4 py-3" role="alert">
            <p className="text-sm text-foreground">{getErrorMessage(reportQuery.error)}</p>
            <Button type="button" variant="outline" size="sm" onClick={() => void reportQuery.refetch()}>
              Retry
            </Button>
          </div>
        ) : null}

        {query.isPending ? <PageLoadingShell label="Loading overview" /> : null}

        {query.isError ? (
          <div className="rounded-xl border border-border bg-card p-4 shadow-sm" role="alert">
            <p className="text-sm text-foreground">{getErrorMessage(query.error)}</p>
            <Button type="button" className="mt-3" onClick={() => void query.refetch()}>
              Retry
            </Button>
          </div>
        ) : null}

        {foundation && foundation.register_count === 0 ? (
          <div className="rounded-xl border border-border bg-card p-4 shadow-sm">
            <h2 className="text-base font-medium text-foreground">Register is empty</h2>
            <p className="mt-1 text-sm text-muted-foreground">
              This workspace has no document codes yet. Refresh to load the approved register.
            </p>
            <Button type="button" className="mt-3" onClick={() => void query.refetch()}>
              Refresh
            </Button>
          </div>
        ) : null}

        {overview && foundation && foundation.register_count > 0 ? (
          <>
            <section className={canViewSites ? "grid gap-3 sm:grid-cols-2 xl:grid-cols-4" : "grid gap-3 sm:grid-cols-3"}>
              <Metric label="Sites" value={String(overview.site_count)} hint="In this workspace" />
              <Metric label="Documents filed" value={String(overview.filed)} hint="Each sub-code with a file counts" />
              <Metric label="Waiting for a file" value={String(overview.waiting)} hint="Each missing sub-code counts" />
              {canViewSites ? (
                <Metric
                  label="Uploads"
                  value={report ? String(report.counts.period) : "—"}
                  hint={report ? `${report.from} to ${report.to}. Newest version counts.` : "Newest version in the selected period"}
                />
              ) : null}
            </section>

            {overview.unplaced_sites.length > 0 ? (
              <p className="text-sm text-muted-foreground">
                {overview.unplaced_sites.length === 1 ? "1 site has" : `${overview.unplaced_sites.length} sites have`} no current milestone:{" "}
                <SiteLinks sites={overview.unplaced_sites} withCount={false} />
              </p>
            ) : null}

            <section aria-labelledby="esf-waterfall-heading" data-help="esf-overview">
              <h2 id="esf-waterfall-heading" className="text-base font-medium text-foreground">
                Milestone waterfall
              </h2>
              <p className="mt-1 text-sm text-muted-foreground">
                Stages run in order from endorsement through handover. Events are filed on the site when they occur.
              </p>
              <ol className="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4 2xl:grid-cols-7">
                {overview.milestones.map((stage) => (
                  <li key={stage.number} className="min-w-0">
                    <StageCard stage={stage} />
                  </li>
                ))}
              </ol>
            </section>

            <section className="overflow-hidden rounded-xl border border-border bg-card shadow-sm" aria-labelledby="esf-waterfall-table">
              <h2 id="esf-waterfall-table" className="border-b border-border px-4 py-3 text-base font-medium text-foreground">
                Stage totals
              </h2>
              <div className="overflow-x-auto">
                <table className="w-full min-w-[760px] text-left text-sm">
                  <thead>
                    <tr className="border-b border-border bg-muted/40 text-xs font-medium text-muted-foreground">
                      <th scope="col" className="px-4 py-2.5">Stage</th>
                      <th scope="col" className="px-4 py-2.5">Gates</th>
                      <th scope="col" className="px-4 py-2.5 text-right">Documents</th>
                      <th scope="col" className="px-4 py-2.5 text-right">Filed</th>
                      <th scope="col" className="px-4 py-2.5 text-right">Waiting</th>
                      <th scope="col" className="px-4 py-2.5">Progress</th>
                      <th scope="col" className="px-4 py-2.5">Sites in this stage</th>
                    </tr>
                  </thead>
                  <tbody>
                    {overview.milestones.map((stage) => (
                      <tr key={stage.number} className="border-b border-border last:border-0 hover:bg-muted/30">
                        <th scope="row" className="px-4 py-3 text-left font-medium text-foreground">
                          <span className="font-mono text-xs tabular-nums text-muted-foreground">
                            {String(stage.number).padStart(2, "0")}
                          </span>{" "}
                          {stage.label}
                        </th>
                        <td className="px-4 py-3 text-foreground">{stage.gates.join(", ")}</td>
                        <td className="px-4 py-3 text-right tabular-nums text-foreground">{stage.document_count}</td>
                        <td className="px-4 py-3 text-right tabular-nums text-foreground">
                          {stage.kind === "event" ? `${stage.added ?? 0} added` : stage.filed}
                        </td>
                        <td className="px-4 py-3 text-right tabular-nums text-foreground">
                          {stage.kind === "event" ? "—" : stage.waiting}
                        </td>
                        <td className="px-4 py-3">
                          <ProgressMeter percent={stage.percent} label={stage.label} />
                        </td>
                        <td className="px-4 py-3 text-foreground">
                          {stage.sites.length > 0 ? (
                            <SiteLinks sites={stage.sites} milestone={stage.number} />
                          ) : (
                            <span className="text-muted-foreground">No sites</span>
                          )}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </section>
          </>
        ) : null}
      </div>
    </PermissionGate>
  );
}

function StageCard({ stage }: { stage: ESiteFolderOverviewMilestone }) {
  const number = String(stage.number).padStart(2, "0");
  const detail = stage.kind === "event"
    ? `${stage.added ?? 0} added`
    : `${stage.filed} filed · ${stage.waiting} waiting`;

  return (
    <article className="flex h-full min-h-48 flex-col rounded-xl border border-border bg-card p-4 shadow-sm">
      <div className="flex items-start justify-between gap-2">
        <p className="font-mono text-xs tabular-nums text-muted-foreground">{number}</p>
        <p className="text-sm font-medium tabular-nums text-foreground">{stage.percent}%</p>
      </div>
      <h3 className="mt-2 text-sm font-medium text-foreground">{stage.label}</h3>
      <p className="mt-1 text-xs text-muted-foreground">{stage.gates.join(", ")}</p>
      <ProgressMeter percent={stage.percent} label={stage.label} showValue={false} className="mt-3" />
      <p className="mt-2 text-xs text-muted-foreground">{detail}</p>
      <p className="mt-auto pt-3 text-xs text-muted-foreground">
        {stage.sites.length > 0 ? (
          <SiteLinks sites={stage.sites} milestone={stage.number} />
        ) : (
          "No site is in this stage"
        )}
      </p>
    </article>
  );
}

function ProgressMeter({
  percent,
  label,
  showValue = true,
  className = "",
}: {
  percent: number;
  label: string;
  showValue?: boolean;
  className?: string;
}) {
  return (
    <div className={`flex items-center gap-2 ${className}`}>
      <div
        className="h-1.5 min-w-16 flex-1 overflow-hidden rounded-full bg-muted"
        role="progressbar"
        aria-valuemin={0}
        aria-valuemax={100}
        aria-valuenow={percent}
        aria-label={`${label} ${percent} percent`}
      >
        <div className="h-full rounded-full bg-primary" style={{ width: `${percent}%` }} />
      </div>
      {showValue ? (
        <span className="w-9 shrink-0 text-right text-xs tabular-nums text-foreground">{percent}%</span>
      ) : null}
    </div>
  );
}

function SiteLinks({
  sites,
  milestone,
  withCount = true,
}: {
  sites: ESiteFolderOverviewSite[];
  milestone?: number;
  withCount?: boolean;
}) {
  const shown = sites.slice(0, 3);
  const rest = sites.length - shown.length;

  return (
    <span className="inline">
      {withCount ? (
        <span className="tabular-nums">{sites.length} site{sites.length === 1 ? "" : "s"}</span>
      ) : null}
      {withCount && shown.length > 0 ? " · " : null}
      {shown.map((site, index) => (
        <span key={site.id}>
          {index > 0 ? ", " : null}
          <Link
            href={milestone ? `/esitefolder/sites/${site.id}?milestone=${milestone}` : `/esitefolder/sites/${site.id}`}
            className="font-medium text-foreground underline-offset-4 hover:underline"
          >
            {site.anchor_site_id}
          </Link>
        </span>
      ))}
      {rest > 0 ? ` · ${rest} more` : null}
    </span>
  );
}

function Metric({ label, value, hint }: { label: string; value: string; hint: string }) {
  return (
    <article className="rounded-xl border border-border bg-card px-4 py-3 shadow-sm">
      <p className="text-xs font-medium text-muted-foreground">{label}</p>
      <p className="mt-1 text-2xl font-semibold tabular-nums text-foreground">{value}</p>
      <p className="mt-1 text-xs text-muted-foreground">{hint}</p>
    </article>
  );
}

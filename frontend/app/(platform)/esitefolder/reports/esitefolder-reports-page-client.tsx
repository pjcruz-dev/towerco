"use client";

import { Download } from "lucide-react";
import Link from "next/link";
import { keepPreviousData, useQuery } from "@tanstack/react-query";
import { useRouter, useSearchParams } from "next/navigation";
import { useState } from "react";

import { DashboardBarChart } from "@/components/dashboard/dashboard-bar-chart";
import { DashboardDonutChart } from "@/components/dashboard/dashboard-donut-chart";
import { DashboardLineChart } from "@/components/dashboard/dashboard-line-chart";
import { ESiteFolderReportFilterBar } from "@/components/esitefolder/esitefolder-report-filter-bar";
import { PermissionGate } from "@/components/layout/permission-gate";
import { WorkspacePageHeader } from "@/components/layout/workspace-page-header";
import { Button } from "@/components/ui/button";
import { Spinner } from "@/components/ui/spinner";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import {
  downloadESiteFolderReport,
  fetchESiteFolderReport,
} from "@/lib/api/modules/esitefolder-api";
import { getErrorMessage } from "@/lib/api/error";
import { permissions } from "@/lib/rbac/permissions";
import {
  esitefolderReportHref,
  readESiteFolderReportQuery,
} from "@/modules/esitefolder/esitefolder-reports-query";

export function ESiteFolderReportsPageClient() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const queryState = readESiteFolderReportQuery(searchParams);
  const [exportError, setExportError] = useState<string | null>(null);
  const [exporting, setExporting] = useState(false);

  const customRange = Boolean(queryState.uploadedFrom || queryState.uploadedTo);
  const reportParams = {
    period: customRange ? undefined : queryState.period,
    region: queryState.region || undefined,
    code: queryState.code || undefined,
    uploaded_from: queryState.uploadedFrom || undefined,
    uploaded_to: queryState.uploadedTo || undefined,
  };

  const reportQuery = useQuery({
    queryKey: ["esitefolder", "reports", queryState],
    queryFn: () => fetchESiteFolderReport(reportParams),
    placeholderData: keepPreviousData,
  });
  const data = reportQuery.data;
  const customRangeActive = Boolean(queryState.uploadedFrom || queryState.uploadedTo);
  const filtered = Boolean(
    queryState.region || queryState.code || customRangeActive || queryState.period !== 30,
  );
  const chartDays = [...(data?.days ?? [])].reverse();
  const periodUploads = data?.counts.period ?? 0;

  function replace(patch: Record<string, string | null>) {
    router.replace(esitefolderReportHref(searchParams, patch), { scroll: false });
  }

  async function onExport() {
    setExporting(true);
    setExportError(null);
    try {
      const blob = await downloadESiteFolderReport(reportParams);
      const url = URL.createObjectURL(blob);
      const anchor = document.createElement("a");
      anchor.href = url;
      anchor.download = "esitefolder-uploads-by-day.csv";
      anchor.click();
      URL.revokeObjectURL(url);
    } catch (error) {
      setExportError(getErrorMessage(error));
    } finally {
      setExporting(false);
    }
  }

  return (
    <PermissionGate requiredPermissions={[permissions.esitefolderSitesView]}>
      <div className="space-y-4">
        <WorkspacePageHeader
          title="Reports"
          description={
            data
              ? `${data.from} to ${data.to}. Days are counted in ${data.timezone}. Today, the last 7 days, and the last 30 days stay on the cards. The chart and the day table follow the period.`
              : "Upload counts by day. Today, the last 7 days, and the last 30 days stay on the cards."
          }
          actions={
            <div className="flex flex-wrap items-center justify-end gap-1.5">
              <Button type="button" variant="outline" size="sm" disabled={exporting} onClick={() => void onExport()}>
                <Download className="mr-1.5 h-4 w-4" />
                {exporting ? "Exporting…" : "Export CSV"}
              </Button>
              <Button
                type="button"
                size="sm"
                variant="outline"
                onClick={() => void reportQuery.refetch()}
                disabled={reportQuery.isFetching}
              >
                {reportQuery.isFetching ? <Spinner className="mr-1.5 size-3.5" /> : null}
                Refresh
              </Button>
            </div>
          }
        />

        {exportError ? <p className="text-sm text-destructive">{exportError}</p> : null}
        {reportQuery.isError ? (
          <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-card px-4 py-3">
            <p className="text-sm text-foreground">{getErrorMessage(reportQuery.error)}</p>
            <Button type="button" variant="outline" size="sm" onClick={() => void reportQuery.refetch()}>
              Retry
            </Button>
          </div>
        ) : null}

        <ESiteFolderReportFilterBar
          idPrefix="esf-report"
          queryState={queryState}
          regions={data?.facets.regions ?? []}
          codes={data?.facets.codes ?? []}
          onReplace={replace}
        />

        <div className="grid grid-cols-2 gap-3 lg:grid-cols-6">
          <Metric label="Today" value={data?.counts.today} detail="Newest version since midnight" />
          <Metric label="Last 7 days" value={data?.counts.days_7} detail="Newest version, including today" />
          <Metric label="Last 30 days" value={data?.counts.days_30} detail="Newest version, including today" />
          <Metric
            label="In this period"
            value={data?.counts.period}
            detail={data ? `${data.from} – ${data.to}` : "Selected window"}
          />
          <Metric label="Sites" value={data?.counts.sites} detail="Sites with an upload in this period" />
          <Metric label="People" value={data?.counts.people} detail="Uploaders in this period" />
        </div>

        <DashboardLineChart
          title="Uploads per day"
          description="One point per day in the selected period. A replaced version is left out, and the newest file counts on the day it was uploaded."
          headline="total"
          height={220}
          data={chartDays}
          emptyMessage={reportQuery.isError ? getErrorMessage(reportQuery.error) : "No days in this period."}
        />

        <div className="grid items-start gap-3 xl:grid-cols-5">
          <div className="xl:col-span-3">
            <DashboardBarChart
              title="By region"
              description="Newest version of each sub-code in this period."
              data={data?.by_region ?? []}
              layout="horizontal"
              categoryWidth={120}
              height={Math.max(220, (data?.by_region.length ?? 0) * 28)}
              emptyMessage={reportQuery.isError ? getErrorMessage(reportQuery.error) : "No regions in this period."}
            />
          </div>
          <div className="xl:col-span-2">
            <DashboardDonutChart
              title="By document"
              description="Same period, split by register code."
              className="h-auto"
              height={200}
              data={data?.by_document ?? []}
              emptyMessage={reportQuery.isError ? getErrorMessage(reportQuery.error) : "No documents in this period."}
            />
          </div>
        </div>

        <section className="overflow-hidden rounded-xl border border-border bg-card shadow-sm">
          <div className="border-b border-border px-4 py-2.5">
            <h2 className="text-sm font-medium text-foreground">By day</h2>
            <p className="text-xs text-muted-foreground">
              Newest day first. A quiet day stays on the list with zero. Only the newest version of each sub-code counts.
            </p>
          </div>
          {reportQuery.isLoading && !data ? (
            <p className="px-4 py-6 text-center text-sm text-muted-foreground">Loading the day list.</p>
          ) : (data?.days.length ?? 0) === 0 ? (
            <p className="px-4 py-6 text-center text-sm text-muted-foreground">No days in this period.</p>
          ) : (
            <div className="max-h-[28rem] overflow-auto">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>Date</TableHead>
                    <TableHead className="text-right">Uploads</TableHead>
                    <TableHead className="text-right">Sites</TableHead>
                    <TableHead className="text-right">People</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {data?.days.map((day) => (
                    <TableRow key={day.date}>
                      <TableCell className="font-medium tabular-nums">{day.date}</TableCell>
                      <TableCell className="text-right tabular-nums">{day.uploads}</TableCell>
                      <TableCell className="text-right tabular-nums">{day.sites}</TableCell>
                      <TableCell className="text-right tabular-nums">{day.people}</TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </div>
          )}
        </section>

        <section className="overflow-hidden rounded-xl border border-border bg-card shadow-sm">
          <div className="border-b border-border px-4 py-2.5">
            <h2 className="text-sm font-medium text-foreground">Recent uploads</h2>
            <p className="text-xs text-muted-foreground">The latest 25 current files in this period. An older version is left out.</p>
          </div>
          {(data?.recent.length ?? 0) === 0 ? (
            <p className="px-4 py-6 text-center text-sm text-muted-foreground">
              {filtered ? "No uploads match these filters." : "No uploads in this period."}
            </p>
          ) : (
            <div className="overflow-x-auto">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>When</TableHead>
                    <TableHead>Site</TableHead>
                    <TableHead>Document</TableHead>
                    <TableHead>File</TableHead>
                    <TableHead>Uploaded by</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {data?.recent.map((row) => (
                    <TableRow key={row.id}>
                      <TableCell className="whitespace-nowrap tabular-nums">
                        {formatUploadTime(row.uploaded_at)}
                      </TableCell>
                      <TableCell>
                        {row.site_id ? (
                          <Link href={`/esitefolder/sites/${row.site_id}`} className="font-medium text-foreground underline-offset-2 hover:underline">
                            {row.site}
                          </Link>
                        ) : (
                          row.site
                        )}
                        {row.region ? <span className="text-muted-foreground"> · {row.region}</span> : null}
                      </TableCell>
                      <TableCell>
                        {row.code}
                        {row.document !== row.code ? <span className="text-muted-foreground"> · {row.document}</span> : null}
                        <span className="text-muted-foreground"> · v{row.version}</span>
                      </TableCell>
                      <TableCell className="max-w-56 truncate" title={row.file_name}>
                        {row.file_name}
                      </TableCell>
                      <TableCell>{row.uploaded_by}</TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </div>
          )}
        </section>

        <p className="sr-only">
          {data
            ? `${periodUploads} uploads from ${data.from} to ${data.to}.`
            : "Upload report is loading."}
        </p>
      </div>
    </PermissionGate>
  );
}

function Metric({
  label,
  value,
  detail,
}: {
  label: string;
  value: number | null | undefined;
  detail: string;
}) {
  return (
    <div className="rounded-xl border border-border bg-card px-4 py-3 shadow-sm">
      <p className="text-xs text-muted-foreground">{label}</p>
      <p className="mt-0.5 text-2xl font-medium tabular-nums text-foreground">{value ?? "—"}</p>
      <p className="mt-0.5 text-xs tabular-nums text-muted-foreground">{detail}</p>
    </div>
  );
}

function formatUploadTime(value: string): string {
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) {
    return value;
  }
  return date.toLocaleString(undefined, {
    year: "numeric",
    month: "short",
    day: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  });
}

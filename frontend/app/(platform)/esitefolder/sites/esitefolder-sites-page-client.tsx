"use client";

import { keepPreviousData, useQuery } from "@tanstack/react-query";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useCallback, useEffect, useMemo, useState } from "react";

import { useESiteFolderAccess } from "@/components/esitefolder/esitefolder-role-field-access";
import { ESiteFolderAddSiteSheet } from "@/components/esitefolder/esitefolder-add-site-sheet";
import { ESiteFolderBatchUploadDialog } from "@/components/esitefolder/esitefolder-batch-upload-dialog";
import { ESiteFolderSiteImportDialog } from "@/components/esitefolder/esitefolder-site-import-dialog";
import {
  buildESiteFolderSiteColumns,
  ESITEFOLDER_SITE_EXPORT_COLUMN_MAP,
} from "@/components/esitefolder/esitefolder-site-table-columns";
import { LiveProductTourHost } from "@/components/help/live-product-tour-host";
import { PermissionGate } from "@/components/layout/permission-gate";
import { ModuleListToolbar } from "@/components/registry/module-list-toolbar";
import { PaginatedListFooter } from "@/components/registry/paginated-list-footer";
import { RegistryDataTableView } from "@/components/registry/registry-data-table-view";
import { Button } from "@/components/ui/button";
import { createRowSelectionColumn } from "@/components/ui/data-table-row-selection";
import { Input } from "@/components/ui/input";
import { SelectField } from "@/components/ui/select-field";
import { useDebouncedValue } from "@/hooks/use-debounced-value";
import { downloadESiteFolderSitesExport, fetchESiteFolderSites } from "@/lib/api/modules/esitefolder-api";
import { getErrorMessage } from "@/lib/api/error";
import { hasPermission, permissions } from "@/lib/rbac/permissions";
import { createSortingChangeHandler, sortingStateFromSortParam } from "@/lib/table/server-sort";
import { saveBlob, printModuleListTable } from "@/lib/ui/module-list-download";
import {
  applyRowSelectionToSelectedIds,
  selectedIdsList,
  selectedIdsToRowSelection,
} from "@/lib/ui/module-list-selection";
import { mapVisibleExportColumns } from "@/lib/ui/module-list-visible-columns";
import {
  ESITEFOLDER_MNOS,
  ESITEFOLDER_REGIONS,
  ESITEFOLDER_SITE_PAGE_SIZE,
  ESITEFOLDER_SITE_SORT,
  ESITEFOLDER_STATUSES,
} from "@/modules/esitefolder/site-options";
import type { ESiteFolderSite } from "@/modules/esitefolder/types";
import { useAuthStore } from "@/stores/auth-store";
import { useNotificationStore } from "@/stores/notification-store";

const SORTABLE = [
  "anchor_site_id",
  "tco_site_id",
  "mno",
  "region",
  "territory",
  "site_type",
  "status",
  "current_milestone",
  "last_step_date",
] as const;

const PRINT_LABELS: Record<string, string> = {
  anchor_site_id: "Site ID",
  tco_site_id: "TCO",
  mno: "MNO",
  region: "Region",
  territory: "Territory",
  site_type: "Site type",
  status: "Status",
  current_milestone: "Milestone",
  last_step_date: "Last updated",
};

function cellText(row: ESiteFolderSite, columnId: string): string {
  if (columnId === "anchor_site_id") return row.anchor_site_id;
  if (columnId === "tco_site_id") return row.tco_site_id ?? "";
  if (columnId === "mno") return row.mno;
  if (columnId === "region") return row.region;
  if (columnId === "territory") return row.territory ?? "";
  if (columnId === "site_type") return row.site_type ?? "";
  if (columnId === "status") return row.status;
  if (columnId === "current_milestone") return row.current_milestone == null ? "" : String(row.current_milestone);
  if (columnId === "last_step_date") return row.last_step_date ?? "";
  return "";
}

export function ESiteFolderSitesPageClient() {
  const searchParams = useSearchParams();
  const router = useRouter();
  const pathname = usePathname();
  const notify = useNotificationStore((state) => state.push);
  const user = useAuthStore((state) => state.user);
  const effectivePermissions = useAuthStore((state) => state.effectivePermissions);
  const scopedUser = user ? { ...user, permissions: effectivePermissions() } : null;
  const canManage = hasPermission(scopedUser, [permissions.esitefolderSitesManage]);
  const folderAccess = useESiteFolderAccess();
  const canAdd = canManage && folderAccess.allows("create");
  const canUploadFiles = canManage && folderAccess.allows("edit");
  const canImport = canManage && folderAccess.allows("import");
  const canExport = folderAccess.allows("export");

  const q = searchParams.get("q") ?? "";
  const sort = searchParams.get("sort") || ESITEFOLDER_SITE_SORT;
  const region = searchParams.get("region") ?? "";
  const territory = searchParams.get("territory") ?? "";
  const status = searchParams.get("status") ?? "";
  const mno = searchParams.get("mno") ?? "";
  const page = Math.max(1, Number(searchParams.get("page") || "1") || 1);

  const [searchDraft, setSearchDraft] = useState<string | null>(null);
  if (searchDraft !== null && searchDraft === q) {
    setSearchDraft(null);
  }
  const searchInput = searchDraft ?? q;
  const [addOpen, setAddOpen] = useState(false);
  const [uploadOpen, setUploadOpen] = useState(false);
  const [importOpen, setImportOpen] = useState(false);
  const [selectedIds, setSelectedIds] = useState<Set<string>>(new Set());
  const debounced = useDebouncedValue(searchInput, 250);

  const writeParams = useCallback(
    (updates: Record<string, string | null>, resetPage = false) => {
      const params = new URLSearchParams(searchParams.toString());
      for (const [key, value] of Object.entries(updates)) {
        if (value == null || value === "") params.delete(key);
        else params.set(key, value);
      }
      if (resetPage) params.delete("page");
      const qs = params.toString();
      router.replace(qs ? `${pathname}?${qs}` : pathname, { scroll: false });
    },
    [pathname, router, searchParams],
  );

  useEffect(() => {
    if (debounced === q) return;
    writeParams({ q: debounced || null }, true);
  }, [debounced, q, writeParams]);

  const sorting = useMemo(() => sortingStateFromSortParam(sort, {}, SORTABLE), [sort]);
  const onSortingChange = useMemo(
    () => createSortingChangeHandler(sorting, (next) => writeParams({ sort: next }, true), ESITEFOLDER_SITE_SORT),
    [sorting, writeParams],
  );

  const listQuery = useQuery({
    queryKey: ["esitefolder", "sites", { page, q, sort, region, territory, status, mno }],
    queryFn: () =>
      fetchESiteFolderSites({
        page,
        per_page: ESITEFOLDER_SITE_PAGE_SIZE,
        search: q || undefined,
        sort,
        region: region || undefined,
        territory: territory || undefined,
        status: status || undefined,
        mno: mno || undefined,
      }),
    placeholderData: keepPreviousData,
  });

  const rows = listQuery.data?.data ?? [];
  const meta = listQuery.data?.meta;
  const territoryOptions = useMemo(() => {
    const values = new Set(listQuery.data?.meta.territories ?? []);
    if (territory) values.add(territory);
    return [...values].sort().map((value) => ({ value, label: value }));
  }, [listQuery.data?.meta.territories, territory]);

  const columns = useMemo(
    () =>
      [createRowSelectionColumn<ESiteFolderSite>(), ...buildESiteFolderSiteColumns()].filter((column) => {
        const id = "accessorKey" in column && typeof column.accessorKey === "string" ? column.accessorKey : column.id;
        if (!id || id === "select" || id === "open") return true;
        return folderAccess.visible(id, "table");
      }),
    [folderAccess],
  );

  const filtered = Boolean(q || region || territory || status || mno);
  const isEmpty = !listQuery.isPending && !listQuery.isError && rows.length === 0;

  const exportSites = useCallback(
    async (format: "csv" | "xlsx", scope: "selected" | "all", visibleColumnIds: string[]) => {
      const ids = scope === "selected" ? selectedIdsList(selectedIds) : [];
      const result = await downloadESiteFolderSitesExport({
        format,
        search: q,
        sort,
        region,
        territory,
        status,
        mno,
        columns: mapVisibleExportColumns(visibleColumnIds, {
          map: ESITEFOLDER_SITE_EXPORT_COLUMN_MAP,
        }),
        ids: ids.length > 0 ? ids : undefined,
      });
      if (result.mode === "async") {
        notify({
          level: "info",
          title: "Export queued",
          message: result.message,
        });
        return;
      }
      saveBlob(result.blob, `esitefolder-sites-${new Date().toISOString().slice(0, 10)}.${format}`);
      if (result.truncated) {
        notify({
          level: "info",
          title: "Export truncated",
          message: `Downloaded ${result.maxRows.toLocaleString()} of ${result.totalRows.toLocaleString()} rows.`,
        });
      }
      if (scope === "selected" && ids.length > 0) setSelectedIds(new Set());
    },
    [mno, notify, q, region, selectedIds, sort, status, territory],
  );

  return (
    <PermissionGate requiredPermissions={[permissions.esitefolderSitesView]}>
      <LiveProductTourHost />
      <div className="space-y-4">
        <header className="flex flex-wrap items-end justify-between gap-3" data-help="esf-sites">
          <div>
            <h1 className="text-2xl font-semibold tracking-tight text-foreground">Site directory</h1>
            <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
              Anchor site IDs for this workspace. Import can include TCO, MNO, region, status, and the other directory columns. Open a site to file its documents.
            </p>
          </div>
          {canAdd || canUploadFiles || canImport ? (
            <div className="flex flex-wrap gap-2">
              {canImport ? (
                <Button type="button" variant="outline" data-help="esf-import" onClick={() => setImportOpen(true)}>
                  Import
                </Button>
              ) : null}
              {canUploadFiles ? (
                <Button type="button" variant="outline" onClick={() => setUploadOpen(true)}>
                  Upload
                </Button>
              ) : null}
              {canAdd ? (
                <Button type="button" onClick={() => setAddOpen(true)}>
                  Add site
                </Button>
              ) : null}
            </div>
          ) : null}
        </header>

        <div className="overflow-hidden rounded-xl border border-border bg-card shadow-sm">
        <div className="grid gap-3 border-b border-border bg-muted/30 p-4 sm:grid-cols-2 xl:grid-cols-5">
          <label className="grid gap-1.5 text-xs font-medium text-muted-foreground">
            Search
            <Input
              value={searchInput}
              onChange={(event) => setSearchDraft(event.target.value)}
              placeholder="Site ID, TCO, city, territory"
              aria-label="Search sites"
            />
          </label>
          <label className="grid gap-1.5 text-xs font-medium text-muted-foreground">
            Region
            <SelectField
              value={region}
              onChange={(value) => writeParams({ region: value || null }, true)}
              options={ESITEFOLDER_REGIONS.map((value) => ({ value, label: value }))}
              emptyLabel="All regions"
            />
          </label>
          <label className="grid gap-1.5 text-xs font-medium text-muted-foreground">
            Territory
            <SelectField
              value={territory}
              onChange={(value) => writeParams({ territory: value || null }, true)}
              options={territoryOptions}
              emptyLabel="All territories"
            />
          </label>
          <label className="grid gap-1.5 text-xs font-medium text-muted-foreground">
            Status
            <SelectField
              value={status}
              onChange={(value) => writeParams({ status: value || null }, true)}
              options={ESITEFOLDER_STATUSES.map((value) => ({ value, label: value }))}
              emptyLabel="All statuses"
            />
          </label>
          <label className="grid gap-1.5 text-xs font-medium text-muted-foreground">
            MNO
            <SelectField
              value={mno}
              onChange={(value) => writeParams({ mno: value || null }, true)}
              options={ESITEFOLDER_MNOS.map((value) => ({ value, label: value }))}
              emptyLabel="All MNOs"
            />
          </label>
        </div>

        {filtered ? (
          <div className="flex justify-end border-b border-border px-4 py-2">
            <Button type="button" variant="outline" size="sm" onClick={() => router.replace(pathname)}>
              Clear filters
            </Button>
          </div>
        ) : null}

        {listQuery.isError ? (
          <div className="rounded-xl border border-border bg-card p-4 shadow-sm" role="alert">
            <p className="text-sm text-foreground">{getErrorMessage(listQuery.error)}</p>
            <Button type="button" className="mt-3" onClick={() => void listQuery.refetch()}>
              Retry
            </Button>
          </div>
        ) : (
          <div aria-busy={listQuery.isFetching}>
            <RegistryDataTableView
              columns={columns}
              data={rows}
              getRowId={(row) => row.id}
              isLoading={listQuery.isPending}
              isEmpty={isEmpty}
              emptyMessage={filtered ? "No sites match these filters." : "No sites in this directory."}
              emptyContent={
                <div className="px-4 py-10 text-center">
                  <p className="text-sm font-medium text-foreground">
                    {filtered ? "No sites match these filters." : "No sites in this directory."}
                  </p>
                  <p className="mt-1 text-sm text-muted-foreground">
                    {filtered
                      ? "Clear the filters to see every site in this workspace."
                      : "Add a site when you have its MNO anchor ID."}
                  </p>
                  {filtered ? (
                    <Button type="button" variant="outline" className="mt-3" onClick={() => router.replace(pathname)}>
                      Clear filters
                    </Button>
                  ) : null}
                  {!filtered && canAdd ? (
                    <Button type="button" className="mt-3" onClick={() => setAddOpen(true)}>
                      Add site
                    </Button>
                  ) : null}
                </div>
              }
              enableRowSelection
              rowSelection={selectedIdsToRowSelection(selectedIds)}
              onRowSelectionChange={(updater) =>
                applyRowSelectionToSelectedIds(updater, selectedIds, setSelectedIds)
              }
              sorting={sorting}
              onSortingChange={onSortingChange}
              manualSorting
              enableColumnVisibility
              columnVisibilityStorageKey="toweros.table.columns.esitefolder.sites"
              toolbarEnd={({ visibleColumnIds }) => (
                <ModuleListToolbar
                  selectedCount={selectedIds.size}
                  onClearSelection={() => setSelectedIds(new Set())}
                  exportDisabled={listQuery.isPending || (meta?.total ?? 0) === 0 || !canExport}
                  exportAllCount={meta?.total}
                  onExport={async (format) => {
                    try {
                      await exportSites(format, "selected", visibleColumnIds);
                    } catch (error) {
                      notify({ level: "error", title: "Export failed", message: getErrorMessage(error) });
                    }
                  }}
                  onExportAll={async (format) => {
                    try {
                      await exportSites(format, "all", visibleColumnIds);
                    } catch (error) {
                      notify({ level: "error", title: "Export failed", message: getErrorMessage(error) });
                    }
                  }}
                  printDisabled={rows.length === 0}
                  onPrint={() => {
                    const printable = visibleColumnIds.filter((id) => PRINT_LABELS[id]);
                    printModuleListTable({
                      title: "eSiteFolder sites",
                      columns: printable.map((id) => PRINT_LABELS[id] ?? id),
                      rows: rows.map((row) => printable.map((id) => cellText(row, id))),
                    });
                  }}
                />
              )}
            />
            {meta && meta.total > 0 ? (
              <PaginatedListFooter
                meta={meta}
                isPending={listQuery.isFetching}
                onPageChange={(next) => writeParams({ page: next <= 1 ? null : String(next) })}
              />
            ) : null}
          </div>
        )}
        </div>
      </div>
      {canAdd ? <ESiteFolderAddSiteSheet open={addOpen} onOpenChange={setAddOpen} /> : null}
      {canImport ? (
        <ESiteFolderSiteImportDialog
          open={importOpen}
          onOpenChange={setImportOpen}
          onImported={() => void listQuery.refetch()}
        />
      ) : null}
      {canUploadFiles ? (
        <ESiteFolderBatchUploadDialog
          open={uploadOpen}
          onOpenChange={setUploadOpen}
          onUploaded={() => void listQuery.refetch()}
        />
      ) : null}
    </PermissionGate>
  );
}

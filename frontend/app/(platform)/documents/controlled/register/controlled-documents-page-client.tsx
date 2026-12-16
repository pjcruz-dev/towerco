"use client";

import Link from "next/link";
import { FilePlus2, Search, X } from "lucide-react";
import { keepPreviousData, useQuery, useQueryClient } from "@tanstack/react-query";
import { useRouter, useSearchParams } from "next/navigation";
import { useCallback, useEffect, useMemo, useState } from "react";
import type { OnChangeFn, SortingState } from "@tanstack/react-table";

import { ControlledDocumentDetailDrawer } from "@/components/documents/controlled-document-detail-drawer";
import { ControlledDocumentImportDialog } from "@/components/documents/controlled-document-import-dialog";
import { createControlledDocumentsTableColumns } from "@/components/documents/controlled-documents-table-columns";
import {
  useDocumentRegisterAccess,
  useDocumentRegisterRolePreview,
} from "@/components/documents/document-register-role-field-access";
import { EdcsHelpEntryActions } from "@/components/help/edcs-help-entry-actions";
import { LiveProductTourHost } from "@/components/help/live-product-tour-host";
import { WorkspacePageHeader } from "@/components/layout/workspace-page-header";
import { PermissionGate } from "@/components/layout/permission-gate";
import { Button, buttonVariants } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { DatePicker } from "@/components/ui/date-picker";
import { FilterSelect } from "@/components/forms/filter-select";
import { PaginatedListFooter } from "@/components/registry/paginated-list-footer";
import { RegistryDataTableView } from "@/components/registry/registry-data-table-view";
import { DataListCard } from "@/components/ui/data-list-card";
import { RefreshingHint } from "@/components/ui/refreshing-hint";
import { resolveLiveTour } from "@/lib/help/e-approval-live-tour";
import { fetchControlledDocuments } from "@/lib/api/modules/controlled-documents-api";
import { getErrorMessage } from "@/lib/api/error";
import { permissions } from "@/lib/rbac/permissions";
import { sortParamFromSortingState, sortingStateFromSortParam } from "@/lib/table/server-sort";
import { controlledDocumentSubmissionUrl } from "@/modules/documents/controlled-document-submission-url";
import {
  controlledRegisterClearFilters,
  controlledRegisterCountLabel,
  controlledRegisterFilterChips,
  controlledRegisterHasFilters,
  controlledRegisterHref,
  controlledRegisterParams,
  readControlledRegisterQuery,
} from "@/modules/documents/controlled-document-register-query";
import { usePermission } from "@/hooks/use-permission";
import { filterBarFieldsClassName } from "@/lib/ui/field-control";
import { cn } from "@/lib/utils";

const DEFAULT_SORT = "document_code:asc";
const REGISTER_PAGE_SIZE = 50;
const SORTABLE = [
  "document_code",
  "dcf_number",
  "title",
  "document_type",
  "department",
  "status",
  "effective_date",
  "current_revision",
] as const;

const FOCUS_RING =
  "focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background";

export function ControlledDocumentsPageClient() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const queryClient = useQueryClient();
  const access = useDocumentRegisterAccess();
  const preview = useDocumentRegisterRolePreview();
  const canImport =
    usePermission([permissions.documentsControlledImport]) &&
    access.allows("import") &&
    preview.allowsPermission(permissions.documentsControlledImport);
  const canManage =
    usePermission([permissions.documentsControlledManage]) &&
    preview.allowsPermission(permissions.documentsControlledManage);
  const canCreate =
    usePermission([permissions.documentsControlledCreate]) &&
    access.allows("create") &&
    preview.allowsPermission(permissions.documentsControlledCreate);
  const canCorrect =
    usePermission([permissions.documentsControlledImport]) &&
    preview.allowsPermission(permissions.documentsControlledImport);
  const [editRequest, setEditRequest] = useState<{ id: string; nonce: number } | null>(null);
  const queryState = useMemo(
    () => readControlledRegisterQuery(searchParams, DEFAULT_SORT),
    [searchParams],
  );
  const [search, setSearch] = useState(queryState.q);
  const [syncedQuery, setSyncedQuery] = useState(queryState.q);
  const [importOpen, setImportOpen] = useState(false);
  if (queryState.q !== syncedQuery) {
    setSyncedQuery(queryState.q);
    setSearch(queryState.q);
  }

  const replace = useCallback(
    (patch: Record<string, string | null>) => {
      router.replace(controlledRegisterHref(searchParams, patch, DEFAULT_SORT), { scroll: false });
    },
    [router, searchParams],
  );

  useEffect(() => {
    if (search === queryState.q) {
      return;
    }
    const timer = window.setTimeout(() => {
      replace({ [controlledRegisterParams.q]: search || null });
    }, 250);
    return () => window.clearTimeout(timer);
  }, [search, queryState.q, replace]);

  const listQuery = useQuery({
    queryKey: ["documents", "controlled", queryState],
    queryFn: () =>
      fetchControlledDocuments({
        search: queryState.q || undefined,
        department: queryState.department || undefined,
        status: queryState.status || undefined,
        document_type: queryState.documentType || undefined,
        file: queryState.file || undefined,
        effective_from: queryState.effectiveFrom || undefined,
        effective_to: queryState.effectiveTo || undefined,
        published_from: queryState.publishedFrom || undefined,
        published_to: queryState.publishedTo || undefined,
        page: queryState.page,
        per_page: REGISTER_PAGE_SIZE,
        sort: queryState.sort,
      }),
    placeholderData: keepPreviousData,
  });

  const kpis = listQuery.data?.kpis;
  const documentsPage = listQuery.data?.documents;
  const documentRows = documentsPage?.data;

  useEffect(() => {
    if (!documentsPage || listQuery.isPlaceholderData) {
      return;
    }

    const pageKey = controlledRegisterParams.page;
    if (documentsPage.total === 0) {
      if (queryState.page !== 1) {
        replace({ [pageKey]: null });
      }
      return;
    }

    if (queryState.page > documentsPage.last_page) {
      replace({
        [pageKey]: documentsPage.last_page <= 1 ? null : String(documentsPage.last_page),
      });
    }
  }, [documentsPage, listQuery.isPlaceholderData, queryState.page, replace]);
  const rows = useMemo(() => documentRows ?? [], [documentRows]);
  const departments = useMemo(() => {
    const values = new Set(listQuery.data?.facets?.departments ?? []);
    if (queryState.department) {
      values.add(queryState.department);
    }
    return [...values].sort();
  }, [listQuery.data?.facets?.departments, queryState.department]);
  const documentTypes = useMemo(() => {
    const values = new Set(listQuery.data?.facets?.document_types ?? []);
    if (queryState.documentType) {
      values.add(queryState.documentType);
    }
    return [...values].sort();
  }, [listQuery.data?.facets?.document_types, queryState.documentType]);

  const defaultFormId = useMemo(
    () =>
      listQuery.data?.default_form_id ??
      rows.find((row) => row.revision_form_id)?.revision_form_id ??
      rows.find((row) => row.e_approval_form_id)?.e_approval_form_id ??
      null,
    [listQuery.data?.default_form_id, rows],
  );
  const newRequestHref = defaultFormId
    ? controlledDocumentSubmissionUrl({ formId: defaultFormId, mode: "new" })
    : "/documents/controlled/new";

  const openDocument = useCallback(
    (id: string) => {
      replace({ [controlledRegisterParams.document]: id });
    },
    [replace],
  );

  const editDocument = useCallback(
    (id: string) => {
      setEditRequest({ id, nonce: Date.now() });
      openDocument(id);
    },
    [openDocument],
  );

  const tourStepIndex = Number.parseInt(searchParams.get("tourStep") ?? "", 10);
  const revealRevisionMenu = useMemo(() => {
    const tour = resolveLiveTour(searchParams.get("tour"), {
      canApprove: false,
      canCreate: false,
      allowsDocumentPath: preview.allowsHref,
      canCreateControlledDocument:
        preview.allowsPermission(permissions.documentsControlledCreate) && canCreate,
    });
    return tour?.id === "edcs" && tour.steps[tourStepIndex]?.id === "edcs-revision-menu";
  }, [canCreate, preview.allowsHref, preview.allowsPermission, searchParams, tourStepIndex]);

  const columns = useMemo(() => {
    const all = createControlledDocumentsTableColumns({
      canCreate,
      canCorrect,
      onOpen: openDocument,
      onEdit: editDocument,
      revealRevisionMenu,
    });
    return all.filter((column) => {
      const id = column.id ?? "";
      if (id === "actions") return access.allows("view");
      return access.visible(id, "table");
    });
  }, [access, canCreate, canCorrect, editDocument, openDocument, revealRevisionMenu]);

  const sorting = useMemo(
    () => sortingStateFromSortParam(queryState.sort, {}, SORTABLE),
    [queryState.sort],
  );
  const onSortingChange = useCallback<OnChangeFn<SortingState>>(
    (updater) => {
      const next = typeof updater === "function" ? updater(sorting) : updater;
      replace({
        [controlledRegisterParams.sort]: sortParamFromSortingState(next, DEFAULT_SORT),
      });
    },
    [replace, sorting],
  );

  const chips = controlledRegisterFilterChips(queryState);
  const filtered = controlledRegisterHasFilters(queryState);

  function selectStatus(value: "" | "pending" | "published" | "obsolete" | "incoming") {
    replace({
      [controlledRegisterParams.status]: value === "" || queryState.status === value ? null : value,
    });
  }

  return (
    <PermissionGate requiredPermissions={[permissions.documentsControlledView]}>
      <LiveProductTourHost />
      <div className="space-y-6" data-help="edcs-register">
        <WorkspacePageHeader
          title="Register"
          description="ISO master list. Pending includes documents that have never been published and approved documents with a revision still in approval. Obsolete includes withdrawn documents and published documents that still have an older revision."
          actions={
            <>
              {preview.allowsHref("/documents/controlled/reports") ? (
              <Link
                href="/documents/controlled/reports"
                className={buttonVariants({ variant: "outline", size: "sm" })}
              >
                Reports
              </Link>
              ) : null}
              <EdcsHelpEntryActions showHelp={false} />
              {canCreate ? (
                <Link href={newRequestHref} data-help="edcs-register-new" className={buttonVariants({ size: "sm" })}>
                  <FilePlus2 className="mr-1.5 h-4 w-4" />
                  New controlled document
                </Link>
              ) : null}
              {canImport ? (
                <Button type="button" variant="outline" size="sm" data-help="edcs-register-import" onClick={() => setImportOpen(true)}>
                  Import
                </Button>
              ) : null}
            </>
          }
        />

        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" role="group" aria-label="Register status" data-help="edcs-register-status">
          <StatusMetric
            label="Documents in register"
            value={kpis?.total}
            accent="blue"
            pressed={queryState.status === ""}
            onClick={() => selectStatus("")}
          />
          <StatusMetric
            label="Pending"
            value={kpis?.pending}
            accent="orange"
            pressed={queryState.status === "pending"}
            onClick={() => selectStatus("pending")}
          />
          <StatusMetric
            label="Published"
            value={kpis?.published}
            accent="green"
            pressed={queryState.status === "published"}
            onClick={() => selectStatus("published")}
          />
          <StatusMetric
            label="Obsolete"
            value={kpis?.obsolete}
            accent="red"
            pressed={queryState.status === "obsolete"}
            onClick={() => selectStatus("obsolete")}
          />
        </div>

        <div data-help="edcs-register-list">
        <DataListCard>
          <div className="space-y-2 border-b border-border px-3 py-2">
            <div className={filterBarFieldsClassName}>
              <div className="min-w-[220px] flex-1 space-y-1.5">
                <label htmlFor="cdr-search" className="text-xs font-medium text-muted-foreground">
                  Search
                </label>
                <div className="relative">
                  <Search className="pointer-events-none absolute top-2.5 left-2.5 h-4 w-4 text-muted-foreground" />
                  <Input
                    id="cdr-search"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                    placeholder="Document code, title, or DCF number"
                    className="pl-9"
                  />
                </div>
              </div>
              <div>
                <FilterSelect
                  id="cdr-dept"
                  label="Department"
                  value={queryState.department}
                  onChange={(value) => replace({ [controlledRegisterParams.department]: value || null })}
                >
                  <option value="">All departments</option>
                  {departments.map((item) => (
                    <option key={item} value={item}>
                      {item}
                    </option>
                  ))}
                </FilterSelect>
              </div>
              <div>
                <FilterSelect
                  id="cdr-type"
                  label="Document type"
                  value={queryState.documentType}
                  onChange={(value) => replace({ [controlledRegisterParams.documentType]: value || null })}
                >
                  <option value="">All types</option>
                  {documentTypes.map((item) => (
                    <option key={item} value={item}>
                      {item}
                    </option>
                  ))}
                </FilterSelect>
              </div>
              <div>
                <FilterSelect
                  id="cdr-file"
                  label="File"
                  value={queryState.file}
                  onChange={(value) => replace({ [controlledRegisterParams.file]: value || null })}
                >
                  <option value="">Any file</option>
                  <option value="has">Has file</option>
                  <option value="missing">Missing file</option>
                </FilterSelect>
              </div>
              <div>
                <label htmlFor="cdr-effective-from" className="text-xs font-medium text-muted-foreground">
                  Effective from
                </label>
                <DatePicker
                  id="cdr-effective-from"
                  value={queryState.effectiveFrom}
                  onChange={(value) => replace({ [controlledRegisterParams.effectiveFrom]: value || null })}
                />
              </div>
              <div>
                <label htmlFor="cdr-effective-to" className="text-xs font-medium text-muted-foreground">
                  Effective to
                </label>
                <DatePicker
                  id="cdr-effective-to"
                  value={queryState.effectiveTo}
                  onChange={(value) => replace({ [controlledRegisterParams.effectiveTo]: value || null })}
                />
              </div>
            </div>

            {chips.length > 0 ? (
              <div className="flex flex-wrap items-center gap-2">
                {chips.map((chip) => (
                  <button
                    key={chip.id}
                    type="button"
                    className={cn(
                      "inline-flex h-7 items-center gap-1 rounded-full border border-border bg-muted px-2 text-xs text-foreground",
                      FOCUS_RING,
                    )}
                    onClick={() => replace(chip.clear)}
                  >
                    {chip.label}
                    <X className="size-3" aria-hidden />
                    <span className="sr-only">Remove {chip.label}</span>
                  </button>
                ))}
                <button
                  type="button"
                  className={cn("text-xs font-medium text-foreground underline-offset-2 hover:underline", FOCUS_RING)}
                  onClick={() => replace(controlledRegisterClearFilters())}
                >
                  Clear filters
                </button>
                {listQuery.isFetching ? <RefreshingHint label="Updating register" /> : null}
              </div>
            ) : listQuery.isFetching ? (
              <RefreshingHint label="Updating register" />
            ) : null}
          </div>

          {listQuery.isError ? (
            <div className="space-y-3 px-4 py-8 text-center">
              <p className="text-sm text-foreground">{getErrorMessage(listQuery.error)}</p>
              <Button type="button" variant="outline" size="sm" onClick={() => void listQuery.refetch()}>
                Retry
              </Button>
            </div>
          ) : (
            <RegistryDataTableView
              columns={columns}
              data={rows}
              getRowId={(row) => row.id}
              isLoading={listQuery.isLoading}
              isEmpty={!listQuery.isLoading && rows.length === 0}
              emptyContent={
                <RegisterEmptyState
                  filtered={filtered}
                  canCreate={canCreate}
                  newRequestHref={newRequestHref}
                  onClear={() => replace(controlledRegisterClearFilters())}
                />
              }
              enableColumnVisibility
              columnVisibilityStorageKey="toweros.table.columns.documents.controlled"
              sorting={sorting}
              onSortingChange={onSortingChange}
              manualSorting
              toolbarStart={
                <p className="text-xs text-muted-foreground tabular-nums" aria-live="polite">
                  {controlledRegisterCountLabel(documentsPage, listQuery.isLoading)}
                </p>
              }
            />
          )}
          {!listQuery.isError && documentsPage && documentsPage.last_page > 1 ? (
            <PaginatedListFooter
              meta={{
                total: documentsPage.total,
                per_page: documentsPage.per_page,
                current_page: documentsPage.current_page,
                last_page: documentsPage.last_page,
              }}
              onPageChange={(page) =>
                replace({
                  [controlledRegisterParams.page]: page <= 1 ? null : String(page),
                })
              }
              isPending={listQuery.isFetching}
            />
          ) : null}
        </DataListCard>
        </div>
      </div>

      <ControlledDocumentImportDialog
        open={importOpen}
        onOpenChange={setImportOpen}
        onImported={() => {
          void queryClient.invalidateQueries({ queryKey: ["documents", "controlled"] });
        }}
      />

      <ControlledDocumentDetailDrawer
        documentId={queryState.documentId}
        canCreate={canCreate}
        canManage={canManage}
        canCorrect={canCorrect}
        editRequest={editRequest}
        departments={departments}
        documentTypes={documentTypes}
        onClose={() => {
          setEditRequest(null);
          replace({ [controlledRegisterParams.document]: null });
        }}
      />
    </PermissionGate>
  );
}

function StatusMetric({
  label,
  value,
  pressed,
  onClick,
}: {
  label: string;
  value: number | undefined;
  accent?: string;
  pressed: boolean;
  onClick: () => void;
}) {
  return (
    <button
      type="button"
      aria-pressed={pressed}
      onClick={onClick}
      className={cn(
        "rounded-xl border border-border bg-card px-4 py-3 text-left shadow-sm transition-colors",
        FOCUS_RING,
        pressed ? "border-foreground" : "hover:bg-muted/40",
      )}
    >
      <p className="text-xs text-muted-foreground">{label}</p>
      <p className="mt-1 text-2xl font-medium tabular-nums">{value ?? "—"}</p>
    </button>
  );
}

function RegisterEmptyState({
  filtered,
  canCreate,
  newRequestHref,
  onClear,
}: {
  filtered: boolean;
  canCreate: boolean;
  newRequestHref: string;
  onClear: () => void;
}) {
  if (filtered) {
    return (
      <div className="space-y-3 px-4 py-10 text-center">
        <p className="text-sm text-muted-foreground">No documents match these filters.</p>
        <Button type="button" variant="outline" size="sm" onClick={onClear}>
          Clear filters
        </Button>
      </div>
    );
  }

  return (
    <div className="space-y-3 px-4 py-10 text-center">
      <p className="text-sm text-muted-foreground">
        {canCreate
          ? "No controlled documents visible for your account. Authors only see documents from their approved E-Forms requests."
          : "No controlled documents yet."}
      </p>
      {canCreate ? (
        <Link href={newRequestHref} className={buttonVariants({ size: "sm" })}>
          <FilePlus2 className="mr-1.5 h-4 w-4" />
          New controlled document
        </Link>
      ) : null}
    </div>
  );
}

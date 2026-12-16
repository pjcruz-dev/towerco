"use client";

import Link from "next/link";
import { useMemo } from "react";

import { AwaitingMeHub, awaitingModuleCount } from "@/components/dashboard/awaiting-me-hub";
import { ConfigurableModulePageHeader } from "@/components/dashboard/configurable-module-page-header";
import { DashboardBoardSkeleton } from "@/components/dashboard/dashboard-board-skeleton";
import { DashboardLayoutToolbar } from "@/components/dashboard/dashboard-layout-toolbar";
import { DashboardWidgetBoard } from "@/components/dashboard/dashboard-widget-board";
import { LiveProductTourHost } from "@/components/help/live-product-tour-host";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Spinner } from "@/components/ui/spinner";
import { useDashboardBoardLayoutHandlers } from "@/hooks/use-dashboard-board-layout-handlers";
import {
  useDashboardCustomizeMode,
  useDashboardLayoutPrefs,
} from "@/hooks/use-dashboard-layout-prefs";
import { useWorkspaceNavGroups } from "@/hooks/use-workspace-nav-groups";
import { useWorkspaceDashboard } from "@/hooks/use-workspace-dashboard";
import { moduleShellLinksFromGroups } from "@/lib/navigation/module-shell";
import { emptyWorkspaceDashboard } from "@/lib/api/modules/workspace-dashboard-api";
import {
  bindableCatalogEntries,
  buildDynamicBoardWidgets,
} from "@/lib/ui/build-dynamic-board-widgets";
import { applyPageEnhancements, workspaceDashboardEnhancements } from "@/lib/ui/page-enhancement-bags";
import { normalizeWorkspaceDashboard } from "@/lib/ui/normalize-dashboard-data";
import { WORKSPACE_DASHBOARD_PAGE_CHROME } from "@/lib/ui/page-chrome-config";
import type { DashboardWidgetDef } from "@/lib/ui/dashboard-widget-registry";
import { cn } from "@/lib/utils";
import type { WorkspaceDashboardActivity } from "@/modules/workspace/types";

const LAYOUT_KEY = "toweros.workspace.dashboard.layout";

const DEFAULT_ENABLED_IDS = ["awaiting_me", "recent_activity"] as const;

const moduleLabels: Record<string, string> = {
  e_approval: "E-Forms",
  ticketing: "Ticketing",
  documents: "EDCS",
  notifications: "Notifications",
};

function formatActivityTime(iso: string | null): string {
  if (!iso) {
    return "—";
  }
  try {
    return new Intl.DateTimeFormat(undefined, {
      month: "short",
      day: "numeric",
      hour: "2-digit",
      minute: "2-digit",
    }).format(new Date(iso));
  } catch {
    return iso;
  }
}

function RecentActivityPanel({ items }: { items: WorkspaceDashboardActivity[] }) {
  return (
    <section className="rounded-xl border bg-card p-4 shadow-sm">
      <h2 className="text-sm font-medium text-foreground">Recent activity</h2>
      <p className="mt-1 text-xs text-muted-foreground">
        Latest notifications and workflow updates for your account.
      </p>

      <div className="mt-4 divide-y divide-border">
        {items.length === 0 ? (
          <p className="py-6 text-sm text-muted-foreground">No recent activity yet.</p>
        ) : (
          items.map((item) => {
            const content = (
              <div className="py-3">
                <div className="flex items-center justify-between gap-2">
                  <span className="rounded bg-muted px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground">
                    {moduleLabels[item.module] ?? item.module}
                  </span>
                  <span className="font-mono text-[10px] text-muted-foreground">
                    {formatActivityTime(item.created_at)}
                  </span>
                </div>
                <p className="mt-1 text-sm font-medium text-foreground">{item.label}</p>
                {item.detail ? (
                  <p className="mt-0.5 text-xs text-muted-foreground">{item.detail}</p>
                ) : null}
              </div>
            );

            if (item.href) {
              return (
                <Link
                  key={item.id}
                  href={item.href}
                  className="block transition-colors hover:bg-muted/40"
                >
                  {content}
                </Link>
              );
            }

            return (
              <div key={item.id} className="block">
                {content}
              </div>
            );
          })
        )}
      </div>
    </section>
  );
}

const appCopy: Record<string, string> = {
  e_approval: "Approvals and workflows",
  ticketing: "IT and facility queue",
  document_register: "Controlled documents",
  doc_extract: "Document capture",
  esitefolder: "Site document libraries",
  asset_management: "Company assets",
  dynamic_entities: "Records",
};

function appStatus(id: string, items: { module: string }[]): string | null {
  if (id === "e_approval") {
    const count = awaitingModuleCount(items, "e_approval");
    if (count === 0) return "Nothing waiting";
    return count === 1 ? "1 awaiting approval" : `${count} awaiting approval`;
  }
  if (id === "ticketing") {
    const count = awaitingModuleCount(items, "ticketing");
    if (count === 0) return "No open tickets";
    return count === 1 ? "1 open" : `${count} open`;
  }
  return null;
}

function WorkspaceAppCards({ items }: { items: { module: string }[] }) {
  const { catalogGroups } = useWorkspaceNavGroups();
  const apps = moduleShellLinksFromGroups(catalogGroups);
  if (apps.length === 0) {
    return null;
  }

  return (
    <section>
      <h2 className="text-sm font-medium text-foreground">Your apps</h2>
      <p className="mt-0.5 text-xs text-muted-foreground">Open an app. The sidebar then shows only that app.</p>
      <ul className="mt-3 grid gap-3" style={{ gridTemplateColumns: "repeat(auto-fit, minmax(205px, 1fr))" }}>
        {apps.map((app) => {
          const Icon = app.icon;
          const status = appStatus(app.id, items);
          return (
            <li key={app.id}>
              <Link
                href={app.homeHref}
                className="flex h-full flex-col justify-between rounded-xl border border-border bg-card p-4 shadow-sm outline-none hover:bg-muted/40 focus-visible:ring-2 focus-visible:ring-ring"
              >
                <span>
                  <span className="flex h-9 w-9 items-center justify-center rounded-lg border border-border bg-muted text-foreground">
                    <Icon className="h-4 w-4" aria-hidden />
                  </span>
                  <span className="mt-3 block text-sm font-medium text-foreground">{app.title}</span>
                  <span className="mt-0.5 block text-xs text-muted-foreground">
                    {appCopy[app.id] ?? `Open ${app.title}`}
                  </span>
                </span>
                {status ? (
                  <span className="mt-3 inline-flex w-fit rounded-md border border-border bg-muted/60 px-2 py-0.5 text-[11px] font-medium text-foreground tabular-nums">
                    {status}
                  </span>
                ) : null}
              </Link>
            </li>
          );
        })}
      </ul>
    </section>
  );
}

function QueueMix({ items }: { items: { module: string }[] }) {
  const tickets = awaitingModuleCount(items, "ticketing");
  const forms = awaitingModuleCount(items, "e_approval");
  const total = tickets + forms;
  const ticketPct = total > 0 ? Math.round((tickets / total) * 100) : 0;
  const formPct = total > 0 ? 100 - ticketPct : 0;

  return (
    <section className="rounded-xl border border-border bg-card p-4 shadow-sm">
      <h2 className="text-sm font-medium text-foreground">Queue</h2>
      <p className="mt-0.5 text-xs text-muted-foreground">Tickets and approvals waiting on you.</p>
      <p className="mt-3 text-xs text-muted-foreground">
        <span className="font-medium text-foreground tabular-nums">{tickets}</span> tickets
        <span className="px-1.5">·</span>
        <span className="font-medium text-foreground tabular-nums">{forms}</span> approvals
      </p>
      <div className="mt-2 flex h-2 overflow-hidden rounded-full bg-muted">
        <div className="h-full bg-amber-500" style={{ width: `${ticketPct}%` }} />
        <div className="h-full bg-foreground/70" style={{ width: `${formPct}%` }} />
      </div>
      <div className="mt-2 flex gap-4 text-[11px] text-muted-foreground">
        <span>Ticketing</span>
        <span>E-Forms</span>
      </div>
    </section>
  );
}

export function TenantWorkspaceDashboard() {
  const { data, isFetching, isError, isPlaceholderData, refetch } = useWorkspaceDashboard();
  const dashboard = data ?? emptyWorkspaceDashboard;
  const showSkeleton = isFetching && isPlaceholderData;
  const {
    layout,
    setLayout,
    tenantDefault,
    publishTenantDefault,
    resetToTenantDefault,
    flushPersonalPersist,
  } = useDashboardLayoutPrefs(LAYOUT_KEY);
  const { editing, setEditing } = useDashboardCustomizeMode({ onExitEdit: flushPersonalPersist });

  const layoutMeta = useMemo(
    () => [
      { id: "awaiting_me", label: "Awaiting you" },
      { id: "recent_activity", label: "Recent activity" },
    ],
    [],
  );

  const defaultEnabledIds = useMemo(() => [...DEFAULT_ENABLED_IDS], []);

  const boardWidgets = useMemo((): DashboardWidgetDef[] => {
    return [
      {
        id: "awaiting_me",
        label: "Awaiting you",
        hideable: false,
        removable: false,
        defaultSpan: "full",
        render: () => (
          <AwaitingMeHub
            total={dashboard.awaiting_me?.total ?? 0}
            items={dashboard.awaiting_me?.items ?? []}
          />
        ),
      },
      {
        id: "recent_activity",
        label: "Recent activity",
        defaultSpan: "half",
        render: () => <RecentActivityPanel items={dashboard.recent_activity} />,
      },
    ];
  }, [dashboard]);

  const titleOverrides = useMemo(() => {
    const map: Record<string, string | undefined> = {};
    for (const [id, opt] of Object.entries(layout.widgetOptions)) {
      map[id] = opt.title;
    }
    return map;
  }, [layout.widgetOptions]);

  const normalizedData = useMemo(
    () =>
      applyPageEnhancements(
        normalizeWorkspaceDashboard(dashboard),
        workspaceDashboardEnhancements({
          awaitingTotal: dashboard.awaiting_me?.total ?? 0,
          quickLinks: dashboard.quick_links,
        }),
      ),
    [dashboard],
  );

  const catalogBoardWidgets = useMemo(
    () =>
      buildDynamicBoardWidgets({
        moduleId: "workspace",
        data: normalizedData,
        slots: boardWidgets,
        enabledIds: layout.enabledWidgetIds.length > 0 ? layout.enabledWidgetIds : defaultEnabledIds,
        titleOverrides,
        widgetOptions: layout.widgetOptions,
      }),
    [
      boardWidgets,
      defaultEnabledIds,
      layout.enabledWidgetIds,
      layout.widgetOptions,
      normalizedData,
      titleOverrides,
    ],
  );

  const bindableCatalog = useMemo(
    () => bindableCatalogEntries("workspace", boardWidgets, normalizedData),
    [boardWidgets, normalizedData],
  );

  const addableCatalog = useMemo(() => {
    const enabled = new Set(
      layout.enabledWidgetIds.length > 0 ? layout.enabledWidgetIds : defaultEnabledIds,
    );
    return bindableCatalog.filter((entry) => !enabled.has(entry.id));
  }, [bindableCatalog, defaultEnabledIds, layout.enabledWidgetIds]);

  const boardHandlers = useDashboardBoardLayoutHandlers(layout, setLayout, defaultEnabledIds);

  return (
    <div className="flex flex-col gap-6">
      <LiveProductTourHost />
      <ConfigurableModulePageHeader
        defaults={WORKSPACE_DASHBOARD_PAGE_CHROME}
        prefs={layout.pageChrome}
        editing={editing}
        onChromeChange={(pageChrome) => setLayout((current) => ({ ...current, pageChrome }))}
        renderActions={({ isVisible }) => (
          <>
            {isVisible("customize") ? (
              <DashboardLayoutToolbar
                widgets={layoutMeta}
                catalogModule="workspace"
                layout={layout}
                editing={editing}
                onEditingChange={setEditing}
                onChange={setLayout}
                defaultEnabledIds={defaultEnabledIds}
                bindableCatalog={bindableCatalog}
                hasTenantDefault={Boolean(tenantDefault)}
                onPublishTenantDefault={publishTenantDefault}
                onResetToTenantDefault={resetToTenantDefault}
                data={normalizedData}
              />
            ) : null}
            {isVisible("refresh") ? (
              <Button size="sm" variant="outline" onClick={() => void refetch()} disabled={isFetching}>
                {isFetching ? <Spinner className="mr-1.5 size-3.5" /> : null}
                Refresh
              </Button>
            ) : null}
          </>
        )}
      />

      <WorkspaceAppCards items={dashboard.awaiting_me?.items ?? []} />

      {dashboard.quick_links.length > 0 && !editing && !showSkeleton ? (
        <p className="flex flex-wrap gap-x-4 gap-y-1 text-xs font-medium">
          {dashboard.quick_links.map((link) => (
            <Link
              key={link.href}
              href={link.href}
              className="text-primary underline-offset-4 hover:underline"
            >
              {link.label}
            </Link>
          ))}
        </p>
      ) : null}

      {showSkeleton ? (
        <DashboardBoardSkeleton layout={layout} defaultEnabledIds={[...DEFAULT_ENABLED_IDS]} />
      ) : editing ? (
        <DashboardWidgetBoard
          widgets={catalogBoardWidgets}
          order={layout.widgetOrder}
          hiddenIds={layout.hiddenWidgetIds}
          enabledIds={layout.enabledWidgetIds.length > 0 ? layout.enabledWidgetIds : defaultEnabledIds}
          layoutPrefs={layout}
          editing={editing}
          addableCatalog={addableCatalog}
          data={normalizedData}
          {...boardHandlers}
        />
      ) : (
        <div className="grid items-start gap-6 lg:grid-cols-12">
          <div className="lg:col-span-8">
            <AwaitingMeHub
              total={dashboard.awaiting_me?.total ?? 0}
              items={dashboard.awaiting_me?.items ?? []}
            />
          </div>
          <div className="space-y-5 lg:col-span-4">
            <QueueMix items={dashboard.awaiting_me?.items ?? []} />
            <RecentActivityPanel items={dashboard.recent_activity} />
          </div>
        </div>
      )}

      {isError ? (
        <Card className={cn("border-destructive/40 bg-destructive/5")}>
          <CardHeader className="pb-2">
            <CardTitle className="text-base font-medium text-destructive">
              Unable to load dashboard
            </CardTitle>
          </CardHeader>
          <CardContent className="text-sm text-muted-foreground">
            Check API connectivity and try refresh. Module-specific dashboards remain available from
            the sidebar.
          </CardContent>
        </Card>
      ) : null}
    </div>
  );
}

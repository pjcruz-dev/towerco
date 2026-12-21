"use client";

import Link from "next/link";
import { usePathname, useSearchParams } from "next/navigation";
import { useMemo, type ReactNode } from "react";
import type { LucideIcon } from "lucide-react";

import { EApprovalAnywhereMenu, EApprovalNavTargetFrame, filterEApprovalPreviewNav, useEApprovalRolePreview } from "@/components/e-approval/e-approval-role-field-access";
import { DocumentRegisterAnywhereMenu, DocumentRegisterNavTargetFrame, DocumentRegisterRoleAccessProvider, filterDocumentRegisterPreviewNav, useDocumentRegisterRolePreview } from "@/components/documents/document-register-role-field-access";
import { ESiteFolderAnywhereMenu, ESiteFolderNavTargetFrame, ESiteFolderRoleAccessProvider, filterESiteFolderPreviewNav, useESiteFolderRolePreview } from "@/components/esitefolder/esitefolder-role-field-access";
import { TicketingAnywhereMenu, TicketingNavTargetFrame, TicketingRoleAccessProvider, filterTicketingPreviewNav, useTicketingRolePreview } from "@/components/ticketing/ticketing-role-field-access";
import { SidebarBrand } from "@/components/layout/sidebar-brand";
import { SidebarNavGroup, type SidebarSubNavItem } from "@/components/layout/sidebar-nav-group";
import {
  Sidebar,
  SidebarContent,
  SidebarFooter,
  SidebarHeader,
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
  useSidebar,
} from "@/components/ui/sidebar";
import { useQuery } from "@tanstack/react-query";

import {
  EAPPROVAL_FORM_WORKSPACES_QUERY_KEY,
  fetchEApprovalFormWorkspaces,
} from "@/lib/api/modules/e-approval-api";
import { useTenantNotificationUnreadCount } from "@/hooks/use-tenant-notifications";
import { notificationShellForPath } from "@/modules/notifications/shell";
import { isEApprovalSampleTourActive } from "@/lib/help/e-approval-tour-fixtures";
import { isDocExtractTourActive } from "@/lib/help/doc-extract-live-tour";
import { isEdcsTourActive } from "@/lib/help/edcs-live-tour";
import { isESiteFolderTourActive } from "@/lib/help/esitefolder-live-tour";
import { isTicketingTourActive } from "@/lib/help/ticketing-live-tour";
import { liveAppNavItem } from "@/lib/navigation/live-app-nav";
import { isNavActive } from "@/lib/navigation/is-nav-active";
import { applyModuleShellToGroups, compressShellFooter, resolveModuleShell, shellFooterItems } from "@/lib/navigation/module-shell";
import { filterByTenantModules, filterTop } from "@/lib/navigation/workspace-command-index";
import { workspaceNavGroups } from "@/lib/navigation/workspace-nav-config";
import {
  notificationsModuleEnabled,
  resolveEnabledModulesForUser,
} from "@/lib/tenant/enabled-modules";
import { hasPermission, permissions } from "@/lib/rbac/permissions";
import { useAuthStore } from "@/stores/auth-store";

type SubNav = SidebarSubNavItem & { permissions: string[]; section?: string };

function resolveNavGroupHomeHref(items: SubNav[], fallback: string): string {
  const overview = items.find((item) => item.exact);
  return overview?.href ?? items[0]?.href ?? fallback;
}

const navButtonClass =
  "h-8 text-sidebar-foreground/70 transition-colors hover:bg-sidebar-accent hover:text-sidebar-accent-foreground data-active:bg-sidebar-accent data-active:text-sidebar-accent-foreground";

function SidebarNavLink({
  title,
  href,
  exact,
  icon: Icon,
  badge,
}: {
  title: string;
  href: string;
  exact?: boolean;
  icon: LucideIcon;
  badge?: number;
}) {
  const pathname = usePathname();
  const { isMobile, setOpenMobile } = useSidebar();
  const active = isNavActive(pathname, href, exact);

  return (
    <SidebarMenuItem>
      <SidebarMenuButton
        render={
          <Link
            href={href}
            prefetch={false}
            onClick={() => {
              if (isMobile) {
                setOpenMobile(false);
              }
            }}
          />
        }
        tooltip={title}
        isActive={active}
        className={navButtonClass}
      >
        <Icon className="h-4 w-4" />
        <span>{title}</span>
        {badge !== undefined && badge > 0 ? (
          <span className="ml-auto inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-sidebar-primary px-1.5 text-[10px] font-medium text-sidebar-primary-foreground group-data-[collapsible=icon]:hidden">
            {badge > 99 ? "99+" : badge}
          </span>
        ) : null}
      </SidebarMenuButton>
    </SidebarMenuItem>
  );
}

export function AppSidebar() {
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const tourActive =
    isEApprovalSampleTourActive(searchParams) ||
    isTicketingTourActive(searchParams) ||
    isDocExtractTourActive(searchParams) ||
    isEdcsTourActive(searchParams) ||
    isESiteFolderTourActive(searchParams);
  const user = useAuthStore((state) => state.user);
  const activeTenantId = useAuthStore((state) => state.activeTenantId);
  const effectivePermissions = useAuthStore((state) => state.effectivePermissions);

  const scopedUser = useMemo(() => {
    if (!user || !activeTenantId) {
      return user;
    }
    return { ...user, permissions: effectivePermissions() };
  }, [activeTenantId, effectivePermissions, user]);

  const enabledModules = useMemo(
    () => resolveEnabledModulesForUser(user, activeTenantId),
    [activeTenantId, user],
  );

  const groups = useMemo(() => {
    const can = (perms: string[]) => hasPermission(scopedUser, perms);
    const accessMatrix = scopedUser?.accessMatrix;
    return workspaceNavGroups
      .map((group) => ({
        group: group.group,
        items: filterTop(
          filterByTenantModules(group.items, enabledModules),
          can,
          enabledModules,
          accessMatrix,
        ),
      }))
      .filter((group) => group.items.length > 0);
  }, [enabledModules, scopedUser]);

  const canViewNotifications = useMemo(
    () =>
      notificationsModuleEnabled(enabledModules) &&
      hasPermission(scopedUser, [permissions.eApprovalView]),
    [enabledModules, scopedUser],
  );
  const unreadQuery = useTenantNotificationUnreadCount(
    canViewNotifications,
    notificationShellForPath(pathname),
  );
  const notificationUnread = unreadQuery.data ?? 0;

  const canViewEApproval = useMemo(
    () => hasPermission(scopedUser, [permissions.eApprovalView]),
    [scopedUser],
  );
  const workspacesQuery = useQuery({
    queryKey: [...EAPPROVAL_FORM_WORKSPACES_QUERY_KEY],
    queryFn: fetchEApprovalFormWorkspaces,
    enabled: canViewEApproval,
    staleTime: 60_000,
  });

  const eApprovalPreview = useEApprovalRolePreview();

  const groupsWithBadges = useMemo(() => {
    const liveApps =
      workspacesQuery.data
        ?.map((workspace) => liveAppNavItem(workspace))
        .filter((item): item is NonNullable<typeof item> => item !== null) ?? [];

    return groups.map((group) => {
      if (group.group !== "Operations" || liveApps.length === 0) {
        return group;
      }

      const withoutPeers = group.items.filter(
        (item) => !item.href?.startsWith("/e-approval/w/") && !liveApps.some((app) => app.title === item.title),
      );
      const eApprovalIndex = withoutPeers.findIndex((item) => item.title === "E-Forms");
      const insertAt = eApprovalIndex >= 0 ? eApprovalIndex : withoutPeers.length;

      return {
        ...group,
        items: [...withoutPeers.slice(0, insertAt), ...liveApps, ...withoutPeers.slice(insertAt)],
      };
    });
  }, [groups, workspacesQuery.data]);

  const documentPreview = useDocumentRegisterRolePreview();
  const ticketingPreview = useTicketingRolePreview();
  const esitefolderPreview = useESiteFolderRolePreview();

  const { visibleGroups, footerItems } = useMemo(() => {
    const previewed = filterESiteFolderPreviewNav(
      filterTicketingPreviewNav(
        filterDocumentRegisterPreviewNav(
          filterEApprovalPreviewNav(groupsWithBadges, eApprovalPreview.allowsHref, eApprovalPreview.active),
          documentPreview.allowsHref,
          documentPreview.active,
        ),
        ticketingPreview.allowsHref,
        ticketingPreview.active,
      ),
      esitefolderPreview.allowsHref,
      esitefolderPreview.active,
    );
    const visibleGroups = applyModuleShellToGroups(previewed, resolveModuleShell(pathname));
    return {
      visibleGroups,
      footerItems: compressShellFooter(shellFooterItems(previewed, visibleGroups)),
    };
  }, [
    documentPreview.active,
    documentPreview.allowsHref,
    eApprovalPreview.active,
    eApprovalPreview.allowsHref,
    groupsWithBadges,
    pathname,
    esitefolderPreview.active,
    esitefolderPreview.allowsHref,
    ticketingPreview.active,
    ticketingPreview.allowsHref,
  ]);

  return (
    <Sidebar variant="sidebar" collapsible="icon" className="border-r border-sidebar-border bg-sidebar text-sidebar-foreground print:hidden">
      <SidebarHeader className="border-b border-sidebar-border p-4 group-data-[collapsible=icon]:p-2">
        <SidebarBrand variant="tenant" />
      </SidebarHeader>
      <SidebarContent className="scrollbar-hide gap-1 px-2 py-2">
        {visibleGroups.map((group) => (
          <div key={group.group} className="mt-2 first:mt-0">
            {group.items.length === 1 && group.items[0]?.title === group.group ? null : (
              <div className="px-2 py-2 text-xs font-medium text-sidebar-foreground/45 group-data-[collapsible=icon]:hidden">
                {group.group}
              </div>
            )}
            <SidebarMenu>
              {group.items.map((item) => {
                const node = item.items ? (
                  <SidebarNavGroup
                    key={item.title}
                    title={item.title}
                    icon={item.icon}
                    href={resolveNavGroupHomeHref(item.items as SubNav[], item.href ?? "/dashboard")}
                    dataHelp={
                      item.title === "Settings"
                        ? "ea-nav-settings"
                        : item.title === "E-Forms"
                          ? "ea-nav-e-approval"
                          : item.title === "Ticketing"
                            ? "tk-nav-ticketing"
                              : item.title === "DocExtract"
                              ? "dx-nav-doc-extract"
                              : item.title === "eSiteFolder"
                                ? "esf-nav-esitefolder"
                                : item.title === "EDCS"
                                  ? "edcs-nav-edcs"
                                  : undefined
                    }
                    forceOpen={
                      tourActive &&
                      (item.title === "Settings" ||
                        item.title === "E-Forms" ||
                        item.title === "Ticketing" ||
                        item.title === "DocExtract" ||
                        item.title === "eSiteFolder" ||
                        item.title === "EDCS")
                    }
                    wrapSub={
                      item.title === "E-Forms"
                        ? (sub, link: ReactNode) => (
                            <EApprovalNavTargetFrame href={sub.href}>{link}</EApprovalNavTargetFrame>
                          )
                        : item.module === "document_register"
                          ? (sub, link: ReactNode) => (
                              <DocumentRegisterNavTargetFrame href={sub.href}>{link}</DocumentRegisterNavTargetFrame>
                            )
                          : item.title === "Ticketing"
                            ? (sub, link: ReactNode) => (
                                <TicketingNavTargetFrame href={sub.href}>{link}</TicketingNavTargetFrame>
                              )
                            : item.title === "eSiteFolder"
                              ? (sub, link: ReactNode) => (
                                  <ESiteFolderNavTargetFrame href={sub.href}>{link}</ESiteFolderNavTargetFrame>
                                )
                              : undefined
                    }
                    items={item.items.map(({ title, href, exact, section, badge }) => {
                      const pathOnly = href.split("?")[0] ?? href;
                      const eApprovalNav =
                        pathOnly === "/e-approval"
                          ? { dataHelp: "ea-nav-e-approval-overview", tourNav: "/e-approval" }
                          : pathOnly === "/e-approval/submissions"
                            ? {
                                dataHelp: "ea-nav-e-approval-submissions",
                                tourNav: "/e-approval/submissions",
                              }
                            : pathOnly === "/e-approval/approvals"
                              ? {
                                  dataHelp: "ea-nav-e-approval-approvals",
                                  tourNav: "/e-approval/approvals",
                                }
                              : pathOnly === "/e-approval/profile"
                                ? {
                                    dataHelp: "ea-nav-e-approval-profile",
                                    tourNav: "/e-approval/profile",
                                  }
                                : null;
                      const ticketingNav =
                        pathOnly === "/ticketing"
                          ? { dataHelp: "tk-nav-ticketing-overview", tourNav: "/ticketing" }
                          : pathOnly === "/ticketing/tickets"
                            ? {
                                dataHelp: "tk-nav-ticketing-tickets",
                                tourNav: "/ticketing/tickets",
                              }
                            : pathOnly === "/ticketing/tickets/new"
                              ? {
                                  dataHelp: "tk-nav-ticketing-new",
                                  tourNav: "/ticketing/tickets/new",
                                }
                              : null;
                      const docExtractNav =
                        pathOnly === "/doc-extract"
                          ? { dataHelp: "dx-nav-doc-extract-dashboard", tourNav: "/doc-extract" }
                          : pathOnly === "/doc-extract/batches"
                            ? { dataHelp: "dx-nav-doc-extract-batches", tourNav: "/doc-extract/batches" }
                          : pathOnly === "/doc-extract/new"
                            ? { dataHelp: "dx-nav-doc-extract-new", tourNav: "/doc-extract/new" }
                            : pathOnly === "/doc-extract/templates"
                              ? {
                                  dataHelp: "dx-nav-doc-extract-templates",
                                  tourNav: "/doc-extract/templates",
                                }
                              : null;
                      const esitefolderNav =
                        pathOnly === "/esitefolder"
                          ? { dataHelp: "esf-nav-overview", tourNav: "/esitefolder" }
                          : pathOnly === "/esitefolder/sites"
                            ? { dataHelp: "esf-nav-sites", tourNav: "/esitefolder/sites" }
                            : pathOnly === "/esitefolder/register"
                              ? { dataHelp: "esf-nav-documents", tourNav: "/esitefolder/register" }
                              : pathOnly === "/esitefolder/reports"
                                ? { dataHelp: "esf-nav-reports", tourNav: "/esitefolder/reports" }
                                : null;
                      const edcsNav =
                        pathOnly === "/documents/controlled"
                          ? { dataHelp: "edcs-nav-overview", tourNav: "/documents/controlled" }
                          : pathOnly === "/documents/controlled/register"
                            ? { dataHelp: "edcs-nav-register", tourNav: "/documents/controlled/register" }
                            : pathOnly === "/documents/controlled/approvals"
                              ? { dataHelp: "edcs-nav-approvals", tourNav: "/documents/controlled/approvals" }
                              : pathOnly === "/documents/controlled/obsolete"
                                ? { dataHelp: "edcs-nav-files", tourNav: "/documents/controlled/obsolete" }
                                : pathOnly === "/documents/controlled/reports"
                                  ? { dataHelp: "edcs-nav-reports", tourNav: "/documents/controlled/reports" }
                                  : null;
                      const tourNavMeta = eApprovalNav ?? ticketingNav ?? docExtractNav ?? esitefolderNav ?? edcsNav;
                      return {
                        title,
                        href,
                        exact,
                        section,
                        badge,
                        dataHelp: tourNavMeta?.dataHelp,
                        tourNav: tourNavMeta?.tourNav,
                      };
                    })}
                    buttonClassName={navButtonClass}
                  />                ) : (
                  <SidebarNavLink
                    key={item.title}
                    title={item.title}
                    href={item.href!}
                    exact={item.exact}
                    icon={item.icon}
                    badge={item.title === "Notifications" ? notificationUnread : undefined}
                  />
                );
                if (item.module === "document_register") {
                  return (
                    <DocumentRegisterRoleAccessProvider key={item.title}>
                      <DocumentRegisterAnywhereMenu className="block">{node}</DocumentRegisterAnywhereMenu>
                    </DocumentRegisterRoleAccessProvider>
                  );
                }
                if (item.title === "Ticketing") {
                  return (
                    <TicketingRoleAccessProvider key={item.title}>
                      <TicketingAnywhereMenu className="block">{node}</TicketingAnywhereMenu>
                    </TicketingRoleAccessProvider>
                  );
                }
                if (item.title === "eSiteFolder") {
                  return (
                    <ESiteFolderRoleAccessProvider key={item.title}>
                      <ESiteFolderAnywhereMenu className="block">{node}</ESiteFolderAnywhereMenu>
                    </ESiteFolderRoleAccessProvider>
                  );
                }
                if (item.title === "E-Forms") {
                  return (
                    <EApprovalAnywhereMenu key={item.title} className="block">
                      {node}
                    </EApprovalAnywhereMenu>
                  );
                }
                return node;
              })}
            </SidebarMenu>
          </div>
        ))}
      </SidebarContent>
      {footerItems.length > 0 ? (
        <SidebarFooter className="border-t border-sidebar-border">
          <SidebarMenu>
            {footerItems.map((item) =>
              item.items ? (
                <SidebarNavGroup
                  key={item.title}
                  title={item.title}
                  icon={item.icon}
                  href={resolveNavGroupHomeHref(item.items as SubNav[], item.href ?? "/settings")}
                  items={item.items.map(({ title, href, exact, section, badge }) => ({
                    title,
                    href,
                    exact,
                    section,
                    badge,
                  }))}
                  buttonClassName={navButtonClass}
                />
              ) : (
                <SidebarNavLink
                  key={item.title}
                  title={item.title}
                  href={item.href!}
                  exact={item.exact}
                  icon={item.icon}
                />
              ),
            )}
          </SidebarMenu>
        </SidebarFooter>
      ) : null}
    </Sidebar>
  );
}

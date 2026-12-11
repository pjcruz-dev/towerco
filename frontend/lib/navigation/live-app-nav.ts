import { LayoutDashboard } from "lucide-react";

import type { WorkspaceSubNavItem, WorkspaceTopNavItem } from "@/lib/navigation/workspace-nav-config";
import { permissions } from "@/lib/rbac/permissions";

export type LiveAppPage = "overview" | "submissions" | "approvals" | "reports";

export type LiveAppNavSource = {
  title: string;
  slug: string;
  /** Server-filtered pages for this viewer. When omitted, every page is offered and gated by permission. */
  pages?: LiveAppPage[];
};

const PAGE_ORDER: LiveAppPage[] = ["overview", "submissions", "approvals", "reports"];

const PAGE_PERMISSIONS: Record<LiveAppPage, { permissions: string[]; permissionsMatch?: "any" }> = {
  overview: { permissions: [permissions.eApprovalView] },
  submissions: { permissions: [permissions.eApprovalSubmissionsView] },
  approvals: { permissions: [permissions.eApprovalApprove] },
  reports: {
    permissions: [permissions.eApprovalAuditView, permissions.eApprovalFormsManage],
    permissionsMatch: "any",
  },
};

export function liveAppHref(slug: string, page: LiveAppPage): string {
  const base = `/e-approval/w/${slug}`;
  if (page === "overview") return base;
  if (page === "approvals") return `${base}/approvals?awaiting_me=1`;
  return `${base}/${page}`;
}

export function liveAppNavItem(workspace: LiveAppNavSource): WorkspaceTopNavItem | null {
  const slug = workspace.slug.trim();
  if (slug === "") return null;

  const serverFiltered = Array.isArray(workspace.pages);
  const pages = serverFiltered ? workspace.pages! : PAGE_ORDER;
  const items: WorkspaceSubNavItem[] = [];

  for (const page of PAGE_ORDER) {
    if (!pages.includes(page)) continue;
    const gate = serverFiltered
      ? { permissions: [permissions.eApprovalView] }
      : PAGE_PERMISSIONS[page];
    items.push({
      title: pageLabel(page),
      href: liveAppHref(slug, page),
      exact: page === "overview",
      section: page === "approvals" ? "Decide" : "Operate",
      permissions: gate.permissions,
      permissionsMatch: "permissionsMatch" in gate ? gate.permissionsMatch : undefined,
      module: "e_approval",
    });
  }

  if (items.length === 0) return null;

  return {
    title: workspace.title,
    icon: LayoutDashboard,
    module: "e_approval",
    permissions: [permissions.eApprovalView],
    items,
  };
}

function pageLabel(page: LiveAppPage): string {
  if (page === "overview") return "Overview";
  if (page === "submissions") return "Submissions";
  if (page === "approvals") return "Approvals";
  return "Reports";
}

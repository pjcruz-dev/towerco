import type { EApprovalFormWorkspaceSummary } from "@/modules/e-approval/form-workspace-types";
import type { WorkspaceCommandItem } from "@/lib/navigation/workspace-command-index";
import { liveAppHref, type LiveAppPage } from "@/lib/navigation/live-app-nav";
import { LayoutDashboard } from "lucide-react";

const PAGE_LABEL: Record<LiveAppPage, string> = {
  overview: "Overview",
  submissions: "Submissions",
  approvals: "Approvals",
  reports: "Reports",
};

export function formWorkspacesToCommandItems(
  workspaces: EApprovalFormWorkspaceSummary[],
): WorkspaceCommandItem[] {
  return workspaces.flatMap((workspace) => {
    const pages = workspace.pages?.length
      ? workspace.pages
      : (["overview", "submissions", "approvals", "reports"] as LiveAppPage[]);

    return pages.map((page) => ({
      id: `workspace:${workspace.slug}:${page}`,
      kind: "navigate" as const,
      title: page === "overview" ? workspace.title : `${workspace.title} · ${PAGE_LABEL[page]}`,
      description: workspace.is_multi_form
        ? `Live app · ${workspace.form_name}`
        : `Live app · ${workspace.form_name}`,
      href: liveAppHref(workspace.slug, page),
      icon: LayoutDashboard,
      group: workspace.title,
      parent: workspace.title,
      section: page === "approvals" ? "Decide" : "Operate",
      module: "e_approval" as const,
      keywords: [workspace.title, workspace.form_name, workspace.slug, page, "workspace", "e-approval"],
    }));
  });
}

import type { RoleAccessMatrix } from "@/lib/api/modules/admin-roles-api";
import { canEntityAction, type EntityAccessAction } from "@/lib/rbac/entity-access";

/** Access-matrix slug for the site directory and a site workspace. A missing row stays open. */
export const ESITEFOLDER_SITE_ENTITY = "esf_site";

/** Shared by the eSiteFolder pages and both navigation layouts. */
export const ESITEFOLDER_VIEWING_AS_KEY = "toweros.esitefolder.viewing-as";

/** Pages an admin can hide for the role they are viewing as. Overview matches only its own URL. */
export const ESITEFOLDER_NAV_TARGETS = [
  { href: "/esitefolder", label: "Overview" },
  { href: "/esitefolder/sites", label: "Sites" },
  { href: "/esitefolder/register", label: "Documents" },
  { href: "/esitefolder/reports", label: "Reports" },
  { href: "/esitefolder/restricted-access", label: "Restricted access" },
] as const;

export const ESITEFOLDER_LIST_FIELDS = [
  { id: "anchor_site_id", label: "Site ID" },
  { id: "tco_site_id", label: "TCO" },
  { id: "mno", label: "MNO" },
  { id: "region", label: "Region" },
  { id: "territory", label: "Territory" },
  { id: "site_type", label: "Site type" },
  { id: "status", label: "Status" },
  { id: "current_milestone", label: "Milestone" },
  { id: "completion_percent", label: "Completion" },
  { id: "last_step_date", label: "Last updated" },
] as const;

export const ESITEFOLDER_ROLE_ACTIONS = [
  { action: "view" as const, label: "View" },
  { action: "create" as const, label: "Add site" },
  { action: "edit" as const, label: "Upload" },
  { action: "delete" as const, label: "Remove" },
  { action: "import" as const, label: "Import" },
  { action: "export" as const, label: "Export" },
];

/** Spatie permissions behind each menu action. View and export read the register. Remove follows manage. */
export function esitefolderRoleCan(granted: readonly string[], action: EntityAccessAction): boolean {
  if (action === "view" || action === "export") {
    return granted.includes("esitefolder:sites:view") || granted.includes("esitefolder:register:view");
  }
  if (action === "create" || action === "edit" || action === "import" || action === "delete") {
    return granted.includes("esitefolder:sites:manage");
  }
  return true;
}

export function esitefolderNavTargetKey(href: string): string {
  return `nav:${esitefolderPath(href)}`;
}

export function esitefolderNavTargetHidden(
  matrix: RoleAccessMatrix | null | undefined,
  href: string,
): boolean {
  const path = esitefolderPath(href);
  if (!path.startsWith("/esitefolder")) return false;
  const fields = matrix?.fields?.[ESITEFOLDER_SITE_ENTITY];
  if (!fields) return false;

  for (const target of ESITEFOLDER_NAV_TARGETS) {
    if (fields[esitefolderNavTargetKey(target.href)] !== "hide") continue;
    if (esitefolderPathMatchesTarget(path, target.href)) return true;
  }
  return false;
}

export function esitefolderHasHiddenNavTargets(matrix: RoleAccessMatrix | null | undefined): boolean {
  const fields = matrix?.fields?.[ESITEFOLDER_SITE_ENTITY];
  if (!fields) return false;
  return ESITEFOLDER_NAV_TARGETS.some((target) => fields[esitefolderNavTargetKey(target.href)] === "hide");
}

/** The page a right-click is about. A site record stays on Sites. */
export function esitefolderNavTargetForPath(href: string): (typeof ESITEFOLDER_NAV_TARGETS)[number] | null {
  const path = esitefolderPath(href);
  const ordered = [...ESITEFOLDER_NAV_TARGETS].sort((left, right) => right.href.length - left.href.length);
  return ordered.find((target) => esitefolderPathMatchesTarget(path, target.href)) ?? null;
}

function esitefolderPath(href: string): string {
  return (href.split("?")[0] ?? href).split("#")[0] ?? href;
}

function esitefolderPathMatchesTarget(path: string, target: string): boolean {
  if (target === "/esitefolder") return path === "/esitefolder" || path === "/esitefolder/";
  return path === target || path.startsWith(`${target}/`);
}

/**
 * Missing slug stays allowed. A role configured only for E-Forms must not lose eSiteFolder.
 * Once this slug has a row, the row decides.
 */
export function esitefolderEntityAllows(
  matrix: RoleAccessMatrix | null | undefined,
  action: EntityAccessAction,
): boolean {
  const row = matrix?.entities?.[ESITEFOLDER_SITE_ENTITY];
  if (!row) return true;
  return canEntityAction(matrix, ESITEFOLDER_SITE_ENTITY, action);
}

type NavRule = {
  match: (path: string) => boolean;
  permissions: string[];
  mode: "any" | "all";
  action?: EntityAccessAction;
};

const NAV_RULES: NavRule[] = [
  {
    match: (path) => path === "/esitefolder/sites" || path.startsWith("/esitefolder/sites/"),
    permissions: ["esitefolder:sites:view"],
    mode: "all",
    action: "view",
  },
  {
    match: (path) => path === "/esitefolder/register" || path.startsWith("/esitefolder/register/"),
    permissions: ["esitefolder:sites:manage"],
    mode: "all",
    action: "view",
  },
  {
    match: (path) => path === "/esitefolder/reports" || path.startsWith("/esitefolder/reports/"),
    permissions: ["esitefolder:sites:view"],
    mode: "all",
    action: "view",
  },
  {
    match: (path) => path === "/esitefolder/restricted-access" || path.startsWith("/esitefolder/restricted-access/"),
    permissions: ["esitefolder:restricted:approve"],
    mode: "all",
  },
  {
    match: (path) => path === "/esitefolder" || path === "/esitefolder/",
    permissions: ["esitefolder:register:view"],
    mode: "all",
    action: "view",
  },
];

function roleHasPermissions(granted: readonly string[], required: string[], mode: "any" | "all"): boolean {
  if (required.length === 0) return true;
  return mode === "any"
    ? required.some((permission) => granted.includes(permission))
    : required.every((permission) => granted.includes(permission));
}

/** Whether a preview role may open this href. Paths outside eSiteFolder stay visible. */
export function esitefolderPreviewAllowsPath(
  granted: readonly string[] | null | undefined,
  matrix: RoleAccessMatrix | null | undefined,
  href: string,
): boolean {
  const path = esitefolderPath(href);
  if (!path.startsWith("/esitefolder")) return true;
  if (esitefolderNavTargetHidden(matrix, path)) return false;

  const permissions = granted ?? [];
  const rule = NAV_RULES.find((candidate) => candidate.match(path));
  if (!rule) return true;
  if (!roleHasPermissions(permissions, rule.permissions, rule.mode)) return false;
  if (rule.action && !esitefolderEntityAllows(matrix, rule.action)) return false;
  return true;
}

/** What the navigation does with this page: shown, hidden by the admin, or unavailable for the role. */
export function esitefolderPageListState(
  granted: readonly string[] | null | undefined,
  matrix: RoleAccessMatrix | null | undefined,
  href: string,
): "shown" | "hidden" | "no-access" {
  const fields = { ...(matrix?.fields?.[ESITEFOLDER_SITE_ENTITY] ?? {}) };
  const key = esitefolderNavTargetKey(href);
  const hidden = fields[key] === "hide";
  delete fields[key];
  const stripped: RoleAccessMatrix = {
    ...(matrix ?? {}),
    fields: {
      ...(matrix?.fields ?? {}),
      [ESITEFOLDER_SITE_ENTITY]: fields,
    },
  };
  if (!esitefolderPreviewAllowsPath(granted, stripped, href)) return "no-access";
  return hidden ? "hidden" : "shown";
}

type PreviewNavNode = {
  title: string;
  href?: string | null;
  items?: Array<{ href?: string | null }>;
};

/** Hide eSiteFolder links the preview role cannot open. The group stays so it can still be right-clicked. */
export function filterNavGroupsForESiteFolderPreview<T extends PreviewNavNode>(
  groups: Array<{ group: string; items: T[] }>,
  allowsHref: (href: string) => boolean,
): Array<{ group: string; items: T[] }> {
  return groups
    .map((group) => ({
      ...group,
      items: group.items.flatMap((item): T[] => {
        if (item.items) {
          if (item.items.length === 0) {
            return [item];
          }
          const next = item.items.filter((sub) => allowsHref(sub.href ?? ""));
          if (item.title === "eSiteFolder") {
            return [{ ...item, items: next }];
          }
          if (next.length === 0) {
            return item.href && allowsHref(item.href) ? [{ ...item, items: next }] : [];
          }
          return [{ ...item, items: next }];
        }
        if (item.href && !allowsHref(item.href)) return [];
        return [item];
      }),
    }))
    .filter((group) => group.items.length > 0);
}

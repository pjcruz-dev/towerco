export type WorkspaceBreadcrumb = {
  label: string;
  href?: string;
};

const MODULE_ROOTS: Record<string, { label: string; href: string }> = {
  "e-approval": { label: "E-Forms", href: "/e-approval" },
  "doc-extract": { label: "DocExtract", href: "/doc-extract" },
  "dynamic-entities": { label: "Dynamic Entities", href: "/dynamic-entities" },
};

const SEGMENT_LABELS: Record<string, string> = {
  dashboard: "Dashboard",
  notifications: "Notifications",
  sites: "Sites",
  projects: "Projects",
  approvals: "Approvals",
  gis: "GIS",
  users: "Users",
  roles: "Roles & permissions",
  billing: "Billing",
  settings: "Settings",
  account: "Account",
  exports: "My exports",
  security: "My security",
  admin: "Administration",
  kpi: "KPI & SLA",
  forms: "Forms",
  submissions: "Submissions",
  templates: "Templates",
  audit: "Audit log",
  "approval-policies": "Approval policies",
  profile: "My profile",
  reports: "Reports & exports",
  request: "New request",
  "master-data": "Master data",
  new: "New",
  create: "New form",
  batch: "Batch",
  batches: "Batches",
  "doc-extract": "DocExtract",
  fields: "Manage Fields",
  "field-groups": "Field Groups",
  "ticketing-board": "Ticketing Board",
};

const NEW_SEGMENT_LABELS: Record<string, string> = {
  "e-approval/submissions/new": "New request",
};

const PATH_LABELS: Record<string, string> = {
  "documents/controlled/reports": "Reports",
  "documents/controlled/obsolete": "Files",
};

const UUID_PATTERN = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

function formatSegment(segment: string): string {
  return segment
    .split("-")
    .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
    .join(" ");
}

function labelForSegment(segment: string, pathPrefix: string, isLast: boolean): string {
  if (PATH_LABELS[pathPrefix]) {
    return PATH_LABELS[pathPrefix];
  }

  if (segment === "new" && isLast) {
    return NEW_SEGMENT_LABELS[pathPrefix] ?? "New";
  }

  if (UUID_PATTERN.test(segment)) {
    return isLast ? "Detail" : segment;
  }

  return SEGMENT_LABELS[segment] ?? formatSegment(segment);
}

function normalizePathname(pathname: string): string {
  const pathOnly = pathname.split("?")[0] ?? pathname;
  return pathOnly.replace(/\/$/, "") || "/";
}

function pushPathSegments(parts: string[], startIndex: number, crumbs: WorkspaceBreadcrumb[]): WorkspaceBreadcrumb[] {
  for (let index = startIndex; index < parts.length; index += 1) {
    const segment = parts[index]!;
    const isLast = index === parts.length - 1;
    const pathPrefix = parts.slice(0, index + 1).join("/");
    const label = labelForSegment(segment, pathPrefix, isLast);
    crumbs.push(isLast ? { label } : { label, href: `/${pathPrefix}` });
  }

  return crumbs;
}

/**
 * Resolves sidebar-aligned breadcrumbs: Module / Feature / Current.
 * Returns an empty array on shallow top-level pages (e.g. /dashboard).
 */
export function resolveWorkspaceBreadcrumbs(pathname: string): WorkspaceBreadcrumb[] {
  const normalizedPath = normalizePathname(pathname);
  const parts = normalizedPath.split("/").filter(Boolean);

  if (parts.length === 0) {
    return [];
  }

  const root = parts[0]!;
  const moduleRoot = MODULE_ROOTS[root];

  if (moduleRoot) {
    if (parts.length === 1) {
      return [];
    }

    if (root === "e-approval" && parts[1] === "w" && parts[2]) {
      const appHref = `/e-approval/w/${parts[2]}`;
      const appLabel = formatSegment(parts[2]);
      if (parts.length === 3) {
        return [{ label: appLabel }];
      }
      return [
        { label: appLabel, href: appHref },
        { label: labelForSegment(parts[3]!, parts.slice(0, 4).join("/"), true) },
      ];
    }

    const crumbs: WorkspaceBreadcrumb[] = [{ label: moduleRoot.label, href: moduleRoot.href }];

    if (root === "doc-extract" && parts[1] === "batches") {
      if (parts.length === 2) {
        crumbs.push({ label: "Batches" });
        return crumbs;
      }
      crumbs.push({ label: "Batches", href: "/doc-extract/batches" });
      pushPathSegments(parts, 2, crumbs);
      return crumbs;
    }

    pushPathSegments(parts, 1, crumbs);
    return crumbs;
  }

  if (root === "documents" && parts[1] === "controlled") {
    const crumbs: WorkspaceBreadcrumb[] = [
      { label: "EDCS", href: "/documents/controlled" },
    ];
    if (parts.length === 2) {
      crumbs.push({ label: "Overview" });
      return crumbs;
    }
    if (parts[2] === "new") {
      crumbs.push({ label: "New document" });
      return crumbs;
    }
    if (parts[2] === "approvals") {
      crumbs.push({ label: "Approvals" });
      return crumbs;
    }
    if (parts[2] === "drafts") {
      crumbs.push({ label: "Drafts" });
      return crumbs;
    }
    if (parts[2] === "requests") {
      crumbs.push({ label: "Request" });
      return crumbs;
    }
    pushPathSegments(parts, 2, crumbs);
    return crumbs;
  }

  if (root === "users") {
    const crumbs: WorkspaceBreadcrumb[] = [{ label: "Team & Access", href: "/users" }];

    if (parts.length === 1) {
      crumbs.push({ label: "Users" });
      return crumbs;
    }

    if (parts[1] === "roles") {
      crumbs.push({ label: "Roles & permissions" });
      return crumbs;
    }

    if (parts[1] === "org") {
      crumbs.push({ label: "Organization" });
      return crumbs;
    }

    pushPathSegments(parts, 1, crumbs);
    return crumbs;
  }

  if (root === "settings") {
    const crumbs: WorkspaceBreadcrumb[] = [{ label: "Settings", href: "/settings" }];
    pushPathSegments(parts, 1, crumbs);
    return crumbs;
  }

  if (root === "account") {
    const crumbs: WorkspaceBreadcrumb[] = [{ label: "Account", href: "/account/security" }];
    pushPathSegments(parts, 1, crumbs);
    return crumbs;
  }

  if (root === "admin" && parts[1] === "settings") {
    const crumbs: WorkspaceBreadcrumb[] = [{ label: "Settings", href: "/settings" }];
    pushPathSegments(parts, 2, crumbs);
    return crumbs;
  }

  const shallowRoots = new Set(["dashboard", "notifications", "sites", "gis", "billing"]);
  if (parts.length === 1 && shallowRoots.has(root)) {
    return [];
  }

  const crumbs: WorkspaceBreadcrumb[] = [];
  pushPathSegments(parts, 0, crumbs);
  return crumbs.length > 1 ? crumbs : [];
}

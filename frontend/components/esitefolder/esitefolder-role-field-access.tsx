"use client";

import { useQuery } from "@tanstack/react-query";
import { EyeOff, Lock } from "lucide-react";
import { usePathname } from "next/navigation";
import { useMemo, useSyncExternalStore, type ReactNode } from "react";

import {
  RoleFieldAccessMenuItems,
  RoleFieldAccessProvider,
  RoleRowActionsMenuItems,
  useRoleFieldAccessContext,
} from "@/components/dynamic-entities/dyn-role-field-access";
import {
  ContextMenu,
  ContextMenuContent,
  ContextMenuItem,
  ContextMenuLabel,
  ContextMenuSeparator,
  ContextMenuSub,
  ContextMenuTrigger,
} from "@/components/ui/context-menu";
import { usePermission } from "@/hooks/use-permission";
import { fetchAdminRoleCatalog, type AdminRoleRow } from "@/lib/api/modules/admin-roles-api";
import {
  ESITEFOLDER_LIST_FIELDS,
  ESITEFOLDER_NAV_TARGETS,
  ESITEFOLDER_ROLE_ACTIONS,
  ESITEFOLDER_SITE_ENTITY,
  ESITEFOLDER_VIEWING_AS_KEY,
  esitefolderEntityAllows,
  esitefolderHasHiddenNavTargets,
  esitefolderRoleCan,
  esitefolderNavTargetForPath,
  esitefolderNavTargetHidden,
  esitefolderNavTargetKey,
  esitefolderPageListState,
  esitefolderPreviewAllowsPath,
  filterNavGroupsForESiteFolderPreview,
} from "@/lib/esitefolder/site-role-access";
import { fieldAccessLevel, type EntityAccessAction } from "@/lib/rbac/entity-access";
import { fieldVisibleOnSurface, type FieldSurface } from "@/lib/rbac/field-surface-access";
import { permissions } from "@/lib/rbac/permissions";
import { useAuthStore } from "@/stores/auth-store";
import { cn } from "@/lib/utils";

export function ESiteFolderRoleAccessProvider({ children }: { children: ReactNode }) {
  return (
    <RoleFieldAccessProvider entitySlug={ESITEFOLDER_SITE_ENTITY} storageKey={ESITEFOLDER_VIEWING_AS_KEY}>
      {children}
    </RoleFieldAccessProvider>
  );
}

function previewRoleIsOwner(name: string | undefined): boolean {
  return name === "tenant_admin" || name === "administrator";
}

function readStoredRoleId(): number | null {
  if (typeof window === "undefined") return null;
  const raw = window.sessionStorage.getItem(ESITEFOLDER_VIEWING_AS_KEY);
  if (!raw) return null;
  const parsed = Number(raw);
  return Number.isFinite(parsed) ? parsed : null;
}

function subscribeESiteFolderPreview(onStoreChange: () => void) {
  function onPreview(event: Event) {
    const detail = (event as CustomEvent<{ storageKey?: string }>).detail;
    if (detail?.storageKey && detail.storageKey !== ESITEFOLDER_VIEWING_AS_KEY) return;
    onStoreChange();
  }
  window.addEventListener("toweros:viewing-as", onPreview);
  return () => window.removeEventListener("toweros:viewing-as", onPreview);
}

/** The eSiteFolder preview role, including when the menu lives outside the page provider. */
export function useESiteFolderRolePreview() {
  const canManageRoles = usePermission([permissions.roleManage]);
  const accessMatrix = useAuthStore((state) => state.user?.accessMatrix);
  const roleId = useSyncExternalStore(subscribeESiteFolderPreview, readStoredRoleId, () => null);
  const catalog = useQuery({
    queryKey: ["admin", "roles"],
    queryFn: fetchAdminRoleCatalog,
    enabled: canManageRoles,
    staleTime: 30_000,
  });

  const selected = catalog.data?.roles.find((role) => String(role.id) === String(roleId)) ?? null;
  const previewing = Boolean(selected) && !previewRoleIsOwner(selected?.name);
  const matrix = previewing ? selected?.access_matrix : accessMatrix;
  const filtering = previewing || esitefolderHasHiddenNavTargets(matrix);

  return useMemo(() => {
    const allowsHref = (href: string) => {
      if (esitefolderNavTargetHidden(matrix, href)) return false;
      if (!previewing || !selected) return true;
      return esitefolderPreviewAllowsPath(selected.permissions, selected.access_matrix, href);
    };
    return { active: filtering, allowsHref, selected: selected as AdminRoleRow | null };
  }, [filtering, matrix, previewing, selected]);
}

export function filterESiteFolderPreviewNav<
  T extends { title: string; href?: string | null; items?: Array<{ href?: string | null }> },
>(
  groups: Array<{ group: string; items: T[] }>,
  allowsHref: (href: string) => boolean,
  active: boolean,
) {
  if (!active) return groups;
  return filterNavGroupsForESiteFolderPreview(groups, allowsHref);
}

/** Same menu on the page and in either navigation layout. */
export function ESiteFolderRoleMenuItems({ href }: { href?: string }) {
  const access = useRoleFieldAccessContext();
  const permissions = access?.selected?.permissions;

  return (
    <>
      <RoleRowActionsMenuItems
        columns={ESITEFOLDER_LIST_FIELDS}
        actions={ESITEFOLDER_ROLE_ACTIONS}
        always
        granted={(action) => (permissions ? esitefolderRoleCan(permissions, action) : true)}
      />
      <ESiteFolderPagesMenuItems href={href} />
    </>
  );
}

export function ESiteFolderAnywhereMenu({ className, children }: { className?: string; children: ReactNode }) {
  const access = useRoleFieldAccessContext();
  const pathname = usePathname();
  if (!access?.canManageRoles) return <>{children}</>;

  return (
    <ContextMenu>
      <ContextMenuTrigger className={cn("select-text", className)} render={<div />}>
        {children}
      </ContextMenuTrigger>
      <ContextMenuContent className="min-w-[14rem]">
        <ESiteFolderRoleMenuItems href={pathname} />
      </ContextMenuContent>
    </ContextMenu>
  );
}

export function ESiteFolderModuleFrame({ children }: { children: ReactNode }) {
  const pathname = usePathname();
  const gate = useESiteFolderRolePreview();
  const allowed = gate.allowsHref(pathname);
  const body = allowed ? (
    children
  ) : (
    <div className="rounded-xl border border-border bg-card px-6 py-10 text-center">
      <h1 className="text-base font-medium text-foreground">This role cannot open this page</h1>
      <p className="mx-auto mt-2 max-w-md text-sm text-muted-foreground">
        Right-click and choose another role, or open a page that role is allowed to use.
      </p>
    </div>
  );

  return <ESiteFolderAnywhereMenu className="block min-h-[calc(100vh-8rem)]">{body}</ESiteFolderAnywhereMenu>;
}

function previewAllowsManage(permissions: readonly string[], action: EntityAccessAction): boolean {
  return esitefolderRoleCan(permissions, action);
}

export function useESiteFolderAccess() {
  const preview = useRoleFieldAccessContext();
  const accessMatrix = useAuthStore((state) => state.user?.accessMatrix);
  const canManageRoles = usePermission([permissions.roleManage]);
  const previewing = Boolean(preview?.selected);
  const matrix = previewing ? preview?.selected?.access_matrix : accessMatrix;
  const configuring = canManageRoles && !previewing;

  return useMemo(
    () => ({
      allows(action: EntityAccessAction) {
        if (configuring) return true;
        if (!esitefolderEntityAllows(matrix, action)) return false;
        if (!previewing || !preview?.selected) return true;
        return previewAllowsManage(preview.selected.permissions, action);
      },
      visible(field: string, surface: FieldSurface) {
        if (configuring || field === "") return true;
        return fieldVisibleOnSurface(fieldAccessLevel(matrix, ESITEFOLDER_SITE_ENTITY, field), surface);
      },
    }),
    [configuring, matrix, preview, previewing],
  );
}

function pageLocked(access: NonNullable<ReturnType<typeof useRoleFieldAccessContext>>): boolean {
  const selected = access.selected;
  if (!selected) return true;
  return selected.name === "tenant_admin" || selected.name === "administrator" || selected.permissions.length === 0 || access.saving;
}

export function ESiteFolderPagesMenuItems({ href }: { href?: string }) {
  const access = useRoleFieldAccessContext();
  if (!access?.canManageRoles) return null;

  const locked = pageLocked(access);
  const current = href ? esitefolderNavTargetForPath(href) : null;
  const stateFor = (targetHref: string) =>
    access.selected
      ? esitefolderPageListState(access.selected.permissions, access.selected.access_matrix, targetHref)
      : "shown";
  const currentState = current ? stateFor(current.href) : "shown";

  return (
    <>
      <ContextMenuSeparator />
      <ContextMenuLabel className="uppercase tracking-wide">Pages</ContextMenuLabel>
      {current ? (
        <ContextMenuItem
          disabled={locked || currentState === "no-access"}
          onClick={() =>
            access.setLevel(esitefolderNavTargetKey(current.href), currentState === "hidden" ? "full" : "hide")
          }
        >
          {currentState === "shown" ? (
            <Lock className="size-3.5 text-emerald-600" />
          ) : (
            <EyeOff className="size-3.5 text-destructive" />
          )}
          <span className="flex-1">
            {currentState === "no-access"
              ? current.label
              : currentState === "hidden"
                ? `Show ${current.label}`
                : `Hide ${current.label}`}
          </span>
          <span className="text-xs text-muted-foreground">
            {currentState === "no-access" ? "No access" : currentState === "hidden" ? "Hidden" : "Shown"}
          </span>
        </ContextMenuItem>
      ) : null}
      <ContextMenuSub label="All pages">
        {ESITEFOLDER_NAV_TARGETS.map((target) => {
          const state = stateFor(target.href);
          return (
            <ContextMenuItem
              key={target.href}
              disabled={locked || state === "no-access"}
              onClick={() => access.setLevel(esitefolderNavTargetKey(target.href), state === "hidden" ? "full" : "hide")}
            >
              <span className="flex-1">{target.label}</span>
              <span className="text-xs text-muted-foreground">
                {state === "no-access" ? "No access" : state === "hidden" ? "Hidden" : "Shown"}
              </span>
            </ContextMenuItem>
          );
        })}
      </ContextMenuSub>
    </>
  );
}

/** Right-click an eSiteFolder navigation item to hide that page. */
export function ESiteFolderNavTargetFrame({ href, children }: { href: string; children: ReactNode }) {
  const access = useRoleFieldAccessContext();
  if (!access?.canManageRoles) return <>{children}</>;

  return (
    <ContextMenu>
      <ContextMenuTrigger className="block select-text" title="Right-click to hide this page from the role" render={<div />}>
        {children}
      </ContextMenuTrigger>
      <ContextMenuContent className="min-w-[14rem]">
        <ESiteFolderRoleMenuItems href={href} />
      </ContextMenuContent>
    </ContextMenu>
  );
}

/** Right-click a site-directory cell to set what this role can see. */
export function ESiteFolderRoleFieldFrame({
  fieldName,
  fieldLabel,
  menu = "field",
  className,
  children,
}: {
  fieldName: string;
  fieldLabel: string;
  menu?: "field" | "actions";
  className?: string;
  children: ReactNode;
}) {
  const access = useRoleFieldAccessContext();
  const pathname = usePathname();
  if (!access?.canManageRoles) return <>{children}</>;

  return (
    <ContextMenu>
      <ContextMenuTrigger className={cn("block select-text", className)} title="Right-click to set what this role can see" render={<div />}>
        {children}
      </ContextMenuTrigger>
      <ContextMenuContent className="min-w-[14rem]">
        {menu === "actions" ? (
          <ESiteFolderRoleMenuItems href={pathname} />
        ) : (
          <>
            <RoleFieldAccessMenuItems fieldName={fieldName} fieldLabel={fieldLabel} columns={ESITEFOLDER_LIST_FIELDS} />
            <ESiteFolderPagesMenuItems href={pathname} />
          </>
        )}
      </ContextMenuContent>
    </ContextMenu>
  );
}

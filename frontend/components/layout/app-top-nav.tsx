"use client";

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useMemo, useState, type ReactNode } from "react";
import {
  Archive,
  ChevronDown,
  CreditCard,
  Menu,
  ScrollText,
  Settings,
  Users,
  type LucideIcon,
} from "lucide-react";

import { AppTopNavUtilities } from "@/components/layout/app-top-nav-utilities";
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover";
import {
  Sheet,
  SheetContent,
  SheetHeader,
  SheetTitle,
  SheetTrigger,
} from "@/components/ui/sheet";
import { EApprovalAnywhereMenu, EApprovalNavTargetFrame } from "@/components/e-approval/e-approval-role-field-access";
import { DocumentRegisterAnywhereMenu, DocumentRegisterNavTargetFrame, DocumentRegisterRoleAccessProvider } from "@/components/documents/document-register-role-field-access";
import { ESiteFolderAnywhereMenu, ESiteFolderNavTargetFrame, ESiteFolderRoleAccessProvider } from "@/components/esitefolder/esitefolder-role-field-access";
import { TicketingAnywhereMenu, TicketingNavTargetFrame, TicketingRoleAccessProvider } from "@/components/ticketing/ticketing-role-field-access";
import { useWorkspaceNavGroups, type WorkspaceNavGroupView } from "@/hooks/use-workspace-nav-groups";
import { isNavActive } from "@/lib/navigation/is-nav-active";
import { applyModuleShellToGroups, compressShellFooter, resolveModuleShell, shellFooterItems } from "@/lib/navigation/module-shell";
import type { WorkspaceSubNavItem, WorkspaceTopNavItem } from "@/lib/navigation/workspace-nav-config";
import { cn } from "@/lib/utils";

function groupHomeHref(item: WorkspaceTopNavItem): string {
  if (item.href) return item.href;
  const overview = item.items?.find((sub) => sub.exact);
  return overview?.href ?? item.items?.[0]?.href ?? "/dashboard";
}

function hrefMatches(pathname: string, href: string, exact?: boolean): boolean {
  return isNavActive(pathname, href, exact);
}

function itemMatchesPath(pathname: string, item: WorkspaceTopNavItem): boolean {
  if (item.href && hrefMatches(pathname, item.href, item.exact)) return true;
  return Boolean(item.items?.some((sub) => hrefMatches(pathname, sub.href, sub.exact)));
}

function groupHasActivePath(pathname: string, group: WorkspaceNavGroupView | undefined): boolean {
  return Boolean(group?.items.some((item) => itemMatchesPath(pathname, item)));
}

function inferSection(itemTitle: string, sub: WorkspaceSubNavItem): string | undefined {
  if (sub.section) return sub.section;

  if (itemTitle === "Sites") {
    if (/dashboard/i.test(sub.title) || /dashboard/i.test(sub.href)) return "Dashboards";
    if (sub.href === "/dynamic-entities" || /all entities/i.test(sub.title)) return "Catalog";
    if (/document|permit|lease|contract|colocation|utilit/i.test(sub.title)) return "Documents & contracts";
    return "Portfolio";
  }

  if (itemTitle === "Finance") {
    if (/report|aging|petty|trial|income|balance|cash|management|bir compliance|cas /i.test(sub.title)) {
      return "Reports";
    }
    return "Ledgers & masters";
  }

  if (itemTitle === "Procurement") {
    if (/report|monitoring|sales|stock on hand|bank recon/i.test(sub.title)) return "Reports";
    return "Transactions";
  }

  if (itemTitle === "System Core") {
    return "Platform";
  }

  if (itemTitle === "Dynamic Entities") {
    if (/field|relation|printable|html report|report builder|email/i.test(sub.title)) return "Data & print";
    if (/workflow|hook/i.test(sub.title)) return "Automation";
    return "Schema";
  }

  return undefined;
}

function sectionedItems(
  itemTitle: string,
  items: WorkspaceSubNavItem[],
): Array<{ section: string | null; items: WorkspaceSubNavItem[] }> {
  const enriched = items.map((sub) => ({
    ...sub,
    section: inferSection(itemTitle, sub),
  }));

  const order: string[] = [];
  const map = new Map<string | null, WorkspaceSubNavItem[]>();

  for (const sub of enriched) {
    const key = sub.section ?? null;
    if (!map.has(key)) {
      map.set(key, []);
      if (key) order.push(key);
    }
    map.get(key)!.push(sub);
  }

  const unsectioned = map.get(null);
  const blocks: Array<{ section: string | null; items: WorkspaceSubNavItem[] }> = [];

  if (unsectioned?.length && order.length === 0) {
    return [{ section: null, items: unsectioned }];
  }

  for (const section of order) {
    blocks.push({ section, items: map.get(section) ?? [] });
  }
  if (unsectioned?.length) {
    blocks.push({ section: null, items: unsectioned });
  }

  return blocks;
}

function TopNavDropdown({
  item,
  notificationUnread,
  wrapSub,
}: {
  item: WorkspaceTopNavItem;
  notificationUnread: number;
  wrapSub?: (sub: { href: string }, link: ReactNode) => ReactNode;
}) {
  const pathname = usePathname();
  const [open, setOpen] = useState(false);
  const Icon = item.icon;
  const home = groupHomeHref(item);
  const active = itemMatchesPath(pathname, item);
  const badge = item.title === "Notifications" ? notificationUnread : undefined;

  const blocks = useMemo(
    () => (item.items?.length ? sectionedItems(item.title, item.items) : []),
    [item.items, item.title],
  );
  const multiSection = blocks.filter((b) => b.section).length > 1;
  const wide = (item.items?.length ?? 0) >= 10;

  const triggerClass = cn(
    "inline-flex h-7 items-center gap-1 rounded-md px-2 text-xs font-medium transition-colors",
    active
      ? "bg-background text-foreground shadow-sm"
      : "text-slate-200 hover:bg-white/10 hover:text-white",
  );

  if (!item.items?.length) {
    return (
      <Link href={home} prefetch={false} className={triggerClass}>
        <Icon className="hidden size-3 shrink-0 opacity-90 xl:inline" />
        <span className="whitespace-nowrap">{item.title}</span>
        {badge !== undefined && badge > 0 ? (
          <span
            className={cn(
              "inline-flex h-4 min-w-4 items-center justify-center rounded-full px-1 text-[9px] font-medium",
              active ? "bg-foreground/10 text-foreground" : "bg-sky-500 text-white",
            )}
          >
            {badge > 99 ? "99+" : badge}
          </span>
        ) : null}
      </Link>
    );
  }

  return (
    <Popover open={open} onOpenChange={setOpen}>
      <PopoverTrigger render={<button type="button" className={triggerClass} />}>
        <Icon className="hidden size-3 shrink-0 opacity-90 xl:inline" />
        <span className="whitespace-nowrap">{item.title}</span>
        <ChevronDown className="size-3 opacity-60" />
      </PopoverTrigger>
      <PopoverContent align="start" className={cn("p-1", wide ? "w-[28rem]" : "w-64")}>
        {wrapSub ? (
          wrapSub(
            { href: home },
            <Link
              href={home}
              prefetch={false}
              onClick={() => setOpen(false)}
              className="block rounded-md px-2.5 py-1.5 text-xs font-medium text-foreground hover:bg-muted"
            >
              {item.title} overview
            </Link>,
          )
        ) : (
          <Link
            href={home}
            prefetch={false}
            onClick={() => setOpen(false)}
            className="block rounded-md px-2.5 py-1.5 text-xs font-medium text-foreground hover:bg-muted"
          >
            {item.title} overview
          </Link>
        )}
        <div className="my-1 border-t border-border" />
        <div className={cn(multiSection && wide && "grid grid-cols-2 gap-x-2")}>
          {blocks.map((block) => (
            <div key={block.section ?? "_"} className="min-w-0">
              {block.section ? (
                <p className="px-2.5 pt-1.5 pb-0.5 text-[10px] font-medium tracking-wide text-muted-foreground uppercase">
                  {block.section}
                </p>
              ) : null}
              {block.items.map((sub) => {
                const subActive = hrefMatches(pathname, sub.href, sub.exact);
                const link = (
                  <Link
                    href={sub.href}
                    prefetch={false}
                    onClick={() => setOpen(false)}
                    className={cn(
                      "block rounded-md px-2.5 py-1.5 text-xs hover:bg-muted",
                      subActive
                        ? "bg-muted font-medium text-foreground"
                        : "text-muted-foreground",
                    )}
                  >
                    {sub.title}
                  </Link>
                );
                return (
                  <span key={sub.href} className="contents">
                    {wrapSub ? wrapSub(sub, link) : link}
                  </span>
                );
              })}
            </div>
          ))}
        </div>
      </PopoverContent>
    </Popover>
  );
}

type SetupTile = {
  id: string;
  title: string;
  icon: LucideIcon;
  href: string;
  items?: WorkspaceSubNavItem[];
};

function setupTileIcon(title: string, fallback: LucideIcon): LucideIcon {
  const key = title.toLowerCase();
  if (key.includes("team") || key.includes("access") || key.includes("user")) return Users;
  if (key.includes("audit")) return ScrollText;
  if (key.includes("backup")) return Archive;
  if (key.includes("billing")) return CreditCard;
  if (key.includes("setting")) return Settings;
  return fallback;
}

/** Flatten Administration into Metacoresoft-style Setup tiles (Governance leaves become tiles). */
function buildSetupTiles(group: WorkspaceNavGroupView): SetupTile[] {
  const tiles: SetupTile[] = [];

  for (const item of group.items) {
    if (item.title === "Governance" && item.items?.length) {
      for (const sub of item.items) {
        tiles.push({
          id: sub.href,
          title: sub.title,
          icon: setupTileIcon(sub.title, item.icon),
          href: sub.href,
        });
      }
      continue;
    }

    tiles.push({
      id: item.title,
      title: item.title,
      icon: setupTileIcon(item.title, item.icon),
      href: groupHomeHref(item),
      items: item.items,
    });
  }

  return tiles;
}

/** Right-side Setup control — icon grid + sub-list (Operations stays visible). */
function SetupMenu({ group }: { group: WorkspaceNavGroupView }) {
  const pathname = usePathname();
  const router = useRouter();
  const [open, setOpen] = useState(false);
  const tiles = useMemo(() => buildSetupTiles(group), [group]);
  const active = groupHasActivePath(pathname, group);

  const defaultTileId = useMemo(() => {
    const match = tiles.find((tile) => {
      if (hrefMatches(pathname, tile.href)) return true;
      return tile.items?.some((sub) => hrefMatches(pathname, sub.href, sub.exact));
    });
    return match?.id ?? tiles[0]?.id ?? "";
  }, [pathname, tiles]);

  const [selectedId, setSelectedId] = useState(defaultTileId);
  const selected = tiles.find((tile) => tile.id === selectedId) ?? tiles[0];

  return (
    <Popover
      open={open}
      onOpenChange={(next) => {
        setOpen(next);
        if (next) setSelectedId(defaultTileId);
      }}
    >
      <PopoverTrigger
        render={
          <button
            type="button"
            className={cn(
              "inline-flex h-7 items-center gap-1 rounded-md px-2 text-[10px] font-medium tracking-wide uppercase transition-colors",
              active || open
                ? "bg-white/12 text-white"
                : "text-slate-400 hover:bg-white/8 hover:text-slate-200",
            )}
            aria-label="Open setup menu"
          />
        }
      >
        Setup
        <ChevronDown className="size-3 opacity-70" aria-hidden />
      </PopoverTrigger>
      <PopoverContent align="end" className="w-[20rem] p-2">
        {tiles.length === 0 ? (
          <p className="px-2 py-3 text-xs text-muted-foreground">No setup items.</p>
        ) : (
          <div className="space-y-2">
            <div role="tablist" aria-label="Setup" className="grid grid-cols-3 gap-1">
              {tiles.map((tile) => {
                const Icon = tile.icon;
                const isSelected = tile.id === selected?.id;
                return (
                  <button
                    key={tile.id}
                    type="button"
                    role="tab"
                    aria-selected={isSelected}
                    onClick={() => {
                      setSelectedId(tile.id);
                      if (!tile.items?.length) {
                        setOpen(false);
                        router.push(tile.href);
                      }
                    }}
                    className={cn(
                      "flex flex-col items-center gap-1 rounded-md px-1.5 py-2 text-center transition-colors",
                      isSelected
                        ? "bg-muted text-foreground"
                        : "text-muted-foreground hover:bg-muted/70 hover:text-foreground",
                    )}
                  >
                    <Icon className="size-3.5 shrink-0" aria-hidden />
                    <span className="line-clamp-2 text-[10px] font-medium leading-tight">
                      {tile.title}
                    </span>
                  </button>
                );
              })}
            </div>

            {selected?.items?.length ? (
              <>
                <div className="border-t border-border" />
                <div role="tabpanel" className="max-h-64 space-y-0.5 overflow-y-auto">
                  <Link
                    href={selected.href}
                    prefetch={false}
                    onClick={() => setOpen(false)}
                    className="block rounded-md px-2.5 py-1.5 text-xs font-medium text-foreground hover:bg-muted"
                  >
                    {selected.title} overview
                  </Link>
                  {selected.items.map((sub) => {
                    const subActive = hrefMatches(pathname, sub.href, sub.exact);
                    return (
                      <Link
                        key={sub.href}
                        href={sub.href}
                        prefetch={false}
                        onClick={() => setOpen(false)}
                        className={cn(
                          "block rounded-md px-2.5 py-1.5 text-xs hover:bg-muted",
                          subActive
                            ? "bg-muted font-medium text-foreground"
                            : "text-muted-foreground",
                        )}
                      >
                        {sub.title}
                      </Link>
                    );
                  })}
                </div>
              </>
            ) : null}
          </div>
        )}
      </PopoverContent>
    </Popover>
  );
}

function MobileOperationsSheet({
  operations,
  administration,
  footerItems,
  notificationUnread,
}: {
  operations: WorkspaceNavGroupView | undefined;
  administration: WorkspaceNavGroupView | undefined;
  footerItems: WorkspaceTopNavItem[];
  notificationUnread: number;
}) {
  const pathname = usePathname();
  const [open, setOpen] = useState(false);
  const items = operations?.items ?? [];

  return (
    <Sheet open={open} onOpenChange={setOpen}>
      <SheetTrigger
        render={
          <button
            type="button"
            className="inline-flex size-11 shrink-0 items-center justify-center rounded-md text-slate-200 hover:bg-white/10 hover:text-white md:hidden"
            aria-label="Open operations menu"
          />
        }
      >
        <Menu className="size-5" aria-hidden />
      </SheetTrigger>
      <SheetContent side="left" className="w-[min(100%,20rem)] gap-0 bg-slate-900 p-0 text-slate-100">
        <SheetHeader className="border-b border-white/10">
          <SheetTitle className="text-slate-100">Operations</SheetTitle>
        </SheetHeader>
        <nav className="min-h-0 flex-1 overflow-y-auto px-2 py-3" aria-label="Operations">
          {items.map((item) => {
            const home = groupHomeHref(item);
            const active = itemMatchesPath(pathname, item);
            const Icon = item.icon;
            const badge = item.title === "Notifications" ? notificationUnread : undefined;

            return (
              <div key={`${item.module ?? "nav"}:${item.title}:${home}`} className="mb-2">
                <Link
                  href={home}
                  prefetch={false}
                  onClick={() => setOpen(false)}
                  className={cn(
                    "flex min-h-11 items-center gap-2 rounded-md px-3 text-sm font-medium",
                    active ? "bg-white/15 text-white" : "text-slate-200 hover:bg-white/10 hover:text-white",
                  )}
                >
                  <Icon className="size-4 shrink-0 opacity-80" aria-hidden />
                  <span className="min-w-0 flex-1 truncate">{item.title}</span>
                  {badge !== undefined && badge > 0 ? (
                    <span className="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-sky-500 px-1 text-[10px] font-medium text-white">
                      {badge > 99 ? "99+" : badge}
                    </span>
                  ) : null}
                </Link>
                {item.items?.length ? (
                  <div className="mt-0.5 ms-6 space-y-0.5">
                    {item.items.map((sub) => (
                      <Link
                        key={sub.href}
                        href={sub.href}
                        prefetch={false}
                        onClick={() => setOpen(false)}
                        className={cn(
                          "flex min-h-11 items-center rounded-md px-3 text-sm",
                          hrefMatches(pathname, sub.href, sub.exact)
                            ? "bg-white/10 text-white"
                            : "text-slate-400 hover:bg-white/8 hover:text-slate-200",
                        )}
                      >
                        {sub.title}
                      </Link>
                    ))}
                  </div>
                ) : null}
              </div>
            );
          })}

          {footerItems.length > 0 ? (
            <div className="mt-3 border-t border-white/10 pt-3">
              {footerItems.map((item) => {
                const Icon = item.icon;
                const home = groupHomeHref(item);
                return (
                  <div key={item.title} className="mb-2">
                    <Link
                      href={home}
                      prefetch={false}
                      onClick={() => setOpen(false)}
                      className="flex min-h-11 items-center gap-2 rounded-md px-3 text-sm text-slate-200 hover:bg-white/10 hover:text-white"
                    >
                      <Icon className="size-4 shrink-0 opacity-80" aria-hidden />
                      {item.title}
                    </Link>
                    {item.items?.length ? (
                      <div className="mt-0.5 ms-6 space-y-0.5">
                        {item.items.map((sub) => (
                          <Link
                            key={`${sub.section ?? ""}:${sub.href}`}
                            href={sub.href}
                            prefetch={false}
                            onClick={() => setOpen(false)}
                            className="flex min-h-11 items-center rounded-md px-3 text-sm text-slate-400 hover:bg-white/8 hover:text-slate-200"
                          >
                            {sub.title}
                          </Link>
                        ))}
                      </div>
                    ) : null}
                  </div>
                );
              })}
            </div>
          ) : null}

          {administration ? (
            <div className="mt-3 border-t border-white/10 pt-3">
              <p className="px-3 pb-1 text-[10px] font-medium tracking-wide text-slate-500 uppercase">
                Setup
              </p>
              {buildSetupTiles(administration).map((tile) => {
                const Icon = tile.icon;
                return (
                  <Link
                    key={tile.id}
                    href={tile.href}
                    prefetch={false}
                    onClick={() => setOpen(false)}
                    className="flex min-h-11 items-center gap-2 rounded-md px-3 text-sm text-slate-200 hover:bg-white/10 hover:text-white"
                  >
                    <Icon className="size-4 shrink-0 opacity-80" aria-hidden />
                    {tile.title}
                  </Link>
                );
              })}
            </div>
          ) : null}
        </nav>
      </SheetContent>
    </Sheet>
  );
}

/**
 * Dark module strip: one row on desktop (scroll if packed) · sheet on mobile.
 */
export function AppTopNav() {
  const pathname = usePathname();
  const { groups, notificationUnread } = useWorkspaceNavGroups();
  const shell = resolveModuleShell(pathname);
  const scoped = applyModuleShellToGroups(groups, shell);

  const operations = scoped[0];
  const administration = scoped.find((group) => group.group === "Administration");
  const footerItems = compressShellFooter(shellFooterItems(groups, scoped));
  const sectionLabel = shell.kind === "hub" ? "Apps" : shell.title;

  return (
    <div className="shrink-0 border-b border-border bg-slate-900 print:hidden dark:bg-slate-950">
      <div className="flex h-12 items-center gap-1.5 px-3 md:h-10 sm:px-4 md:px-6">
        <MobileOperationsSheet
          operations={operations}
          administration={administration}
          footerItems={footerItems}
          notificationUnread={notificationUnread}
        />

        <div className="hidden md:contents">
          <AppTopNavUtilities />
          <span className="mr-0.5 hidden shrink-0 px-1 text-[9px] font-medium tracking-wide text-slate-500 uppercase lg:inline">
            {sectionLabel}
          </span>
        </div>

        <nav
          className="hidden min-w-0 flex-1 flex-nowrap items-center gap-0.5 overflow-x-auto scrollbar-hide md:flex"
          aria-label={sectionLabel}
        >
          {(operations?.items ?? []).map((item) => {
            const wrapSub =
              item.title === "E-Forms"
                ? (sub: { href: string }, link: ReactNode) => (
                    <EApprovalNavTargetFrame href={sub.href}>{link}</EApprovalNavTargetFrame>
                  )
                : item.module === "document_register"
                  ? (sub: { href: string }, link: ReactNode) => (
                      <DocumentRegisterNavTargetFrame href={sub.href}>{link}</DocumentRegisterNavTargetFrame>
                    )
                  : item.title === "Ticketing"
                    ? (sub: { href: string }, link: ReactNode) => (
                        <TicketingNavTargetFrame href={sub.href}>{link}</TicketingNavTargetFrame>
                      )
                    : item.title === "eSiteFolder"
                      ? (sub: { href: string }, link: ReactNode) => (
                          <ESiteFolderNavTargetFrame href={sub.href}>{link}</ESiteFolderNavTargetFrame>
                        )
                      : undefined;
            const dropdown = (
              <TopNavDropdown
                item={item}
                notificationUnread={notificationUnread}
                wrapSub={wrapSub}
              />
            );
            const key = `${item.module ?? "nav"}:${item.title}:${item.href ?? item.items?.[0]?.href ?? ""}`;
            if (item.module === "document_register") {
              return (
                <DocumentRegisterRoleAccessProvider key={key}>
                  <DocumentRegisterAnywhereMenu className="block">{dropdown}</DocumentRegisterAnywhereMenu>
                </DocumentRegisterRoleAccessProvider>
              );
            }
            if (item.title === "Ticketing") {
              return (
                <TicketingRoleAccessProvider key={key}>
                  <TicketingAnywhereMenu className="block">{dropdown}</TicketingAnywhereMenu>
                </TicketingRoleAccessProvider>
              );
            }
            if (item.title === "eSiteFolder") {
              return (
                <ESiteFolderRoleAccessProvider key={key}>
                  <ESiteFolderAnywhereMenu className="block">{dropdown}</ESiteFolderAnywhereMenu>
                </ESiteFolderRoleAccessProvider>
              );
            }
            if (item.title === "E-Forms") {
              return (
                <EApprovalAnywhereMenu key={key} className="block">
                  {dropdown}
                </EApprovalAnywhereMenu>
              );
            }
            return <span key={key} className="contents">{dropdown}</span>;
          })}
        </nav>

        <p className="min-w-0 flex-1 truncate text-sm text-slate-200 md:hidden">
          {operations?.group ?? sectionLabel}
        </p>

        {footerItems.length > 0 ? (
          <div className="ml-auto hidden shrink-0 items-center gap-0.5 border-l border-white/10 pl-2 md:flex">
            {footerItems.map((item) => (
              <TopNavDropdown key={item.title} item={item} notificationUnread={notificationUnread} />
            ))}
          </div>
        ) : administration ? (
          <div className="ml-auto hidden shrink-0 items-center border-l border-white/10 pl-2 md:flex">
            <SetupMenu group={administration} />
          </div>
        ) : null}
      </div>
    </div>
  );
}

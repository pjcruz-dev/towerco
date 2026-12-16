"use client";

import Link from "next/link";
import { useMemo, useState } from "react";

import { buttonVariants } from "@/components/ui/button";
import { cn } from "@/lib/utils";
import type { WorkspaceAwaitingMeItem } from "@/modules/workspace/types";

const moduleLabels: Record<string, string> = {
  e_approval: "E-Forms",
  ticketing: "Ticketing",
  notifications: "Notifications",
};

const filters = [
  { id: "all", label: "All" },
  { id: "ticketing", label: "Ticketing" },
  { id: "e_approval", label: "E-Forms" },
] as const;

type FilterId = (typeof filters)[number]["id"];

function formatWaiting(iso: string | null): string | null {
  if (!iso) return null;
  const then = new Date(iso).getTime();
  if (!Number.isFinite(then)) return null;
  const minutes = Math.max(0, Math.round((Date.now() - then) / 60000));
  if (minutes < 1) return "Just now";
  if (minutes < 60) return `${minutes}m ago`;
  const hours = Math.round(minutes / 60);
  if (hours < 24) return `${hours}h ago`;
  const days = Math.round(hours / 24);
  return days === 1 ? "Yesterday" : `${days}d ago`;
}

function actionLabel(module: string): string {
  if (module === "e_approval") return "Review";
  if (module === "ticketing") return "View ticket";
  return "Open";
}

type Props = {
  total: number;
  items: WorkspaceAwaitingMeItem[];
};

export function AwaitingMeHub({ total, items }: Props) {
  const [filter, setFilter] = useState<FilterId>("all");
  const counts = useMemo(
    () => ({
      all: items.length,
      ticketing: items.filter((item) => item.module === "ticketing").length,
      e_approval: items.filter((item) => item.module === "e_approval").length,
    }),
    [items],
  );
  const visible = items.filter((item) => filter === "all" || item.module === filter);

  return (
    <section className="overflow-hidden rounded-xl border border-border bg-card shadow-sm">
      <div className="flex flex-col gap-3 border-b border-border px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
        <div>
          <div className="flex items-center gap-2">
            <h2 className="text-base font-medium text-foreground">Awaiting you</h2>
            <span className="rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-800 tabular-nums dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
              {total} open
            </span>
          </div>
          <p className="mt-1 text-xs text-muted-foreground">
            E-Forms approvals and tickets assigned to you, in one queue.
          </p>
        </div>
        <div className="inline-flex items-center gap-1 self-start rounded-lg border border-border bg-muted/50 p-1" role="tablist" aria-label="Filter the queue">
          {filters.map((entry) => {
            const selected = filter === entry.id;
            return (
              <button
                key={entry.id}
                type="button"
                role="tab"
                aria-selected={selected}
                onClick={() => setFilter(entry.id)}
                className={cn(
                  "rounded-md px-2.5 py-1 text-xs font-medium tabular-nums",
                  selected ? "bg-card text-foreground shadow-sm" : "text-muted-foreground hover:text-foreground",
                )}
              >
                {entry.label} ({counts[entry.id]})
              </button>
            );
          })}
        </div>
      </div>

      <div>
        {visible.length === 0 ? (
          <p className="px-5 py-10 text-center text-sm text-muted-foreground">Nothing is waiting on you.</p>
        ) : (
          visible.map((item) => {
            const waiting = formatWaiting(item.created_at);
            const forms = item.module === "e_approval";
            return (
              <div
                key={item.id}
                className={cn(
                  "flex flex-col gap-3 border-b border-border border-l-4 px-4 py-3.5 last:border-b-0 sm:flex-row sm:items-center sm:justify-between sm:px-5",
                  forms ? "border-l-foreground/40" : "border-l-amber-500",
                )}
              >
                <div className="min-w-0">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="rounded-md border border-border bg-muted px-2 py-0.5 text-[11px] font-medium text-foreground">
                      {moduleLabels[item.module] ?? item.module}
                    </span>
                    {waiting ? <span className="text-[11px] text-muted-foreground">{waiting}</span> : null}
                  </div>
                  <p className="mt-1 truncate text-sm font-medium text-foreground">{item.label}</p>
                  {item.detail ? <p className="mt-0.5 truncate text-xs text-muted-foreground">{item.detail}</p> : null}
                </div>
                <Link
                  href={item.href}
                  className={cn(
                    buttonVariants({ size: "sm", variant: forms ? "default" : "outline" }),
                    "shrink-0 self-start sm:self-center",
                  )}
                >
                  {actionLabel(item.module)}
                </Link>
              </div>
            );
          })
        )}
      </div>
    </section>
  );
}

export function awaitingModuleCount(items: { module: string }[], module: string): number {
  return items.filter((item) => item.module === module).length;
}

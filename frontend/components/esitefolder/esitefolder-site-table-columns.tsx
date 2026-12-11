"use client";

import Link from "next/link";
import type { ReactNode } from "react";
import type { ColumnDef } from "@tanstack/react-table";

import { ESiteFolderRoleFieldFrame } from "@/components/esitefolder/esitefolder-role-field-access";
import { buttonVariants } from "@/components/ui/button";
import { DataTableColumnHeader } from "@/components/ui/data-table-column-header";
import { StatusBadge } from "@/components/ui/status-badge";
import type { StatusTone } from "@/components/ui/status-tone";
import type { ESiteFolderSite } from "@/modules/esitefolder/types";

function statusTone(status: string): StatusTone {
  if (status === "RFI") return "success";
  if (status === "WIP") return "info";
  if (status === "KIV") return "warning";
  if (status === "Not Doable") return "danger";
  return "neutral";
}

function framed(fieldName: string, fieldLabel: string, node: ReactNode) {
  return (
    <ESiteFolderRoleFieldFrame fieldName={fieldName} fieldLabel={fieldLabel}>
      {node}
    </ESiteFolderRoleFieldFrame>
  );
}

function dash(value: string | number | null | undefined): string {
  if (value === null || value === undefined || value === "") return "—";
  return String(value);
}

export const ESITEFOLDER_SITE_EXPORT_COLUMN_MAP = {
  select: null,
  anchor_site_id: "anchor_site_id",
  tco_site_id: "tco_site_id",
  mno: "mno",
  region: "region",
  territory: "territory",
  site_type: "site_type",
  status: "status",
  current_milestone: "current_milestone",
  completion_percent: null,
  last_step_date: "last_step_date",
  open: null,
} as const;

export function buildESiteFolderSiteColumns(): ColumnDef<ESiteFolderSite, unknown>[] {
  return [
    {
      accessorKey: "anchor_site_id",
      header: ({ column }) => <DataTableColumnHeader column={column} title="Site ID" />,
      cell: ({ row }) => framed("anchor_site_id", "Site ID", <span className="font-medium text-foreground">{row.original.anchor_site_id}</span>),
      enableSorting: true,
    },
    {
      accessorKey: "tco_site_id",
      header: ({ column }) => <DataTableColumnHeader column={column} title="TCO" />,
      cell: ({ row }) => framed("tco_site_id", "TCO", dash(row.original.tco_site_id)),
      enableSorting: true,
    },
    {
      accessorKey: "mno",
      header: ({ column }) => <DataTableColumnHeader column={column} title="MNO" />,
      cell: ({ row }) => framed("mno", "MNO", row.original.mno),
      enableSorting: true,
    },
    {
      accessorKey: "region",
      header: ({ column }) => <DataTableColumnHeader column={column} title="Region" />,
      cell: ({ row }) => framed("region", "Region", row.original.region),
      enableSorting: true,
    },
    {
      accessorKey: "territory",
      header: ({ column }) => <DataTableColumnHeader column={column} title="Territory" />,
      cell: ({ row }) => framed("territory", "Territory", dash(row.original.territory)),
      enableSorting: true,
    },
    {
      accessorKey: "site_type",
      header: ({ column }) => <DataTableColumnHeader column={column} title="Site type" />,
      cell: ({ row }) => framed("site_type", "Site type", dash(row.original.site_type)),
      enableSorting: true,
    },
    {
      accessorKey: "status",
      header: ({ column }) => <DataTableColumnHeader column={column} title="Status" />,
      cell: ({ row }) => framed("status", "Status", <StatusBadge tone={statusTone(row.original.status)}>{row.original.status}</StatusBadge>),
      enableSorting: true,
    },
    {
      accessorKey: "current_milestone",
      header: ({ column }) => <DataTableColumnHeader column={column} title="Milestone" />,
      cell: ({ row }) => framed("current_milestone", "Milestone", <span className="tabular-nums">{dash(row.original.current_milestone)}</span>),
      enableSorting: true,
    },
    {
      id: "completion_percent",
      header: () => <span className="text-xs font-medium text-muted-foreground">Completion</span>,
      cell: ({ row }) => {
        const value = row.original.completion_percent;
        if (value === null) {
          return framed("completion_percent", "Completion", <span aria-label="Not calculated">—</span>);
        }
        return framed("completion_percent", "Completion", (
          <span className="flex min-w-24 items-center gap-2">
            <span className="h-1.5 w-16 overflow-hidden rounded-full bg-muted" aria-hidden="true">
              <span className="block h-full rounded-full bg-primary" style={{ width: `${value}%` }} />
            </span>
            <span className="tabular-nums text-foreground">{value}%</span>
          </span>
        ));
      },
      enableSorting: false,
    },
    {
      accessorKey: "last_step_date",
      header: ({ column }) => <DataTableColumnHeader column={column} title="Last updated" />,
      cell: ({ row }) => framed("last_step_date", "Last updated", dash(row.original.last_step_date)),
      enableSorting: true,
    },
    {
      id: "open",
      header: () => <span className="sr-only">Open</span>,
      cell: ({ row }) => (
        <ESiteFolderRoleFieldFrame fieldName="open" fieldLabel="Open" menu="actions">
          <Link
            href={`/esitefolder/sites/${row.original.id}`}
            className={buttonVariants({ variant: "outline", size: "sm" })}
            aria-label={`Open ${row.original.anchor_site_id}`}
            {...(row.index === 0
              ? {
                  "data-help": "esf-open-site",
                  "data-tour-nav": `/esitefolder/sites/${row.original.id}`,
                }
              : {})}
          >
            Open
          </Link>
        </ESiteFolderRoleFieldFrame>
      ),
      enableSorting: false,
      enableHiding: false,
    },
  ];
}

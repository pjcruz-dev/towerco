"use client";

import Link from "next/link";
import type { ReactNode } from "react";
import type { ColumnDef } from "@tanstack/react-table";

import { DocumentRegisterRoleFieldFrame } from "@/components/documents/document-register-role-field-access";

import {
  createActionsColumn,
  createTextColumn,
} from "@/components/ui/data-table-column-helpers";
import { RowActionsMenu } from "@/components/ui/row-actions-menu";
import type { ControlledDocumentRow } from "@/lib/api/modules/controlled-documents-api";
import { controlledDocumentStatusTone, statusToneClassName } from "@/lib/ui/status-tone";
import { controlledDocumentSubmissionUrl } from "@/modules/documents/controlled-document-submission-url";

function roleCell(field: string, label: string, node: ReactNode) {
  return (
    <DocumentRegisterRoleFieldFrame fieldName={field} fieldLabel={label}>
      {node}
    </DocumentRegisterRoleFieldFrame>
  );
}

export function createControlledDocumentsTableColumns(options: {
  canCreate: boolean;
  canCorrect: boolean;
  onOpen: (documentId: string) => void;
  onEdit: (documentId: string) => void;
  /** Open the first row menu and mark Submit revision for the tour. */
  revealRevisionMenu?: boolean;
}): ColumnDef<ControlledDocumentRow>[] {
  return [
    createTextColumn("document_code", "Code", (row) => roleCell("document_code", "Code", row.document_code), {
      className: "font-mono text-xs",
      enableSorting: true,
    }),
    createTextColumn("dcf_number", "DCF number", (row) => roleCell("dcf_number", "DCF number", row.dcf_number ?? "—"), {
      className: "font-mono text-xs tabular-nums",
      enableSorting: true,
    }),
    createTextColumn(
      "title",
      "Title",
      (row) => roleCell("title", "Title", (
        <button
          type="button"
          className="rounded-md text-left font-medium text-foreground underline-offset-2 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
          aria-label={`Open ${row.title}`}
          onClick={() => options.onOpen(row.id)}
        >
          {row.title}
        </button>
      )),
      { enableSorting: true },
    ),
    createTextColumn("document_type", "Type", (row) => roleCell("document_type", "Type", row.document_type ?? "—"), {
      className: "text-muted-foreground",
      enableSorting: true,
    }),
    createTextColumn("department", "Department", (row) => roleCell("department", "Department", row.department ?? "—"), {
      className: "text-muted-foreground",
      enableSorting: true,
    }),
    createTextColumn("current_revision", "Rev", (row) => roleCell("current_revision", "Revision", String(row.current_revision)), {
      className: "tabular-nums",
    }),
    createTextColumn(
      "status",
      "Status",
      (row) => roleCell("status", "Status", (
        <span className="inline-flex flex-wrap items-center gap-1.5">
          <span className={statusToneClassName(controlledDocumentStatusTone(row.status))}>
            {row.status}
          </span>
          {row.incoming_submission_id && row.incoming_revision != null ? (
            <Link
              href={`/e-approval/submissions/${row.incoming_submission_id}`}
              className={statusToneClassName("warning")}
            >
              Rev {row.incoming_revision} pending
            </Link>
          ) : null}
        </span>
      )),
      { enableSorting: true },
    ),
    createTextColumn("effective_date", "Effective", (row) => roleCell("effective_date", "Effective", row.effective_date ?? "—"), {
      className: "text-muted-foreground tabular-nums",
      enableSorting: true,
    }),
    createTextColumn(
      "aging",
      "Aging",
      (row) => {
        const people = row.aging ?? [];
        if (people.length === 0) {
          return "—";
        }
        return roleCell("aging", "Aging", (
          <span className="flex max-w-sm flex-col gap-0.5 whitespace-normal">
            {people.map((person) => (
              <span key={`${person.submission_id}-${person.name}`} className="text-xs text-muted-foreground">
                {person.age_days}d · {person.name} · {person.requestor_department ?? "—"}
              </span>
            ))}
          </span>
        ));
      },
      { className: "whitespace-normal align-top" },
    ),
    createTextColumn(
      "has_file",
      "File",
      (row) => roleCell("has_file", "File", (
        <span className={statusToneClassName(row.has_file ? "success" : "neutral")}>
          {row.has_file ? "Has file" : "Missing file"}
        </span>
      )),
    ),
    createActionsColumn("Actions", (row) => {
      const revisionFormId = row.original.revision_form_id || row.original.e_approval_form_id;
      const canRevise =
        options.canCreate && Boolean(revisionFormId) && row.original.status !== "obsolete";
      const revisionHref =
        canRevise && revisionFormId
          ? controlledDocumentSubmissionUrl({
              formId: revisionFormId,
              mode: "revision",
              documentCode: row.original.document_code,
            })
          : null;

      return (
        <DocumentRegisterRoleFieldFrame fieldName="actions" fieldLabel="Actions" menu="actions">
        <div data-help={row.index === 0 ? "edcs-register-actions" : undefined}>
        <RowActionsMenu
          open={options.revealRevisionMenu && row.index === 0 && Boolean(revisionHref) ? true : undefined}
          items={[
            {
              key: "open",
              label: "Open",
              onSelect: () => options.onOpen(row.original.id),
            },
            {
              key: "edit",
              label: "Edit",
              hidden: !options.canCorrect,
              onSelect: () => options.onEdit(row.original.id),
            },
            {
              key: "revision",
              label: "Submit revision",
              hidden: !revisionHref,
              href: revisionHref ?? undefined,
              helpId: options.revealRevisionMenu && row.index === 0 ? "edcs-revision-menu" : undefined,
            },
          ]}
        />
        </div>
        </DocumentRegisterRoleFieldFrame>
      );
    }),
  ];
}

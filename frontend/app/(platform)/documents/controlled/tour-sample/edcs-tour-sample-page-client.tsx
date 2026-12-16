"use client";

import { Suspense, useEffect } from "react";
import { useRouter, useSearchParams } from "next/navigation";
import { FileText } from "lucide-react";

import { EApprovalStatusBadge } from "@/components/e-approval/e-approval-status-badge";
import { LiveProductTourHost } from "@/components/help/live-product-tour-host";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { isEdcsTourActive } from "@/lib/help/edcs-live-tour";

const REVIEWERS = [
  "Alvin Toventino (alvin@alliancetowers.com)",
  "Arale Angeles (amangeles@alliancetowers.com)",
  "Anne Marie Acaso (amacaso@alliancetowers.com)",
  "Christan Cabioces (chcabiodes@alliancetowers.com)",
];

function RequiredLabel({ children, htmlFor }: { children: string; htmlFor: string }) {
  return (
    <label htmlFor={htmlFor} className="text-sm font-medium text-foreground">
      {children}
      <span className="text-destructive"> *</span>
    </label>
  );
}

function CreateForm() {
  return (
    <article className="space-y-4">
      <header className="space-y-1">
        <p className="text-xs font-medium text-muted-foreground">Create</p>
        <h2 className="text-xl font-semibold tracking-tight text-foreground">New controlled document</h2>
        <p className="text-sm text-muted-foreground">
          This is the form behind New controlled document. These are the only fields on it.
        </p>
      </header>

      <section data-help="edcs-sample-identity" className="space-y-4 rounded-xl border border-border bg-card p-4 shadow-sm">
        <h3 className="text-sm font-medium text-foreground">ISO</h3>
        <div className="space-y-1.5">
          <RequiredLabel htmlFor="edcs-sample-title">Title</RequiredLabel>
          <Input id="edcs-sample-title" disabled readOnly defaultValue="Site Acquisition Procedure" />
        </div>
        <div className="grid gap-4 sm:grid-cols-2">
          <div className="space-y-1.5">
            <RequiredLabel htmlFor="edcs-sample-type">Document type</RequiredLabel>
            <select
              id="edcs-sample-type"
              disabled
              defaultValue="Procedure"
              className="h-9 w-full rounded-md border border-border bg-background px-3 text-sm text-foreground"
            >
              <option value="Procedure">Procedure</option>
            </select>
          </div>
          <div className="space-y-1.5">
            <RequiredLabel htmlFor="edcs-sample-department">Department</RequiredLabel>
            <select
              id="edcs-sample-department"
              disabled
              defaultValue="Operations"
              className="h-9 w-full rounded-md border border-border bg-background px-3 text-sm text-foreground"
            >
              <option value="Operations">Operations</option>
            </select>
          </div>
        </div>
        <div className="space-y-1.5">
          <RequiredLabel htmlFor="edcs-sample-effective">Proposed Effective date</RequiredLabel>
          <Input id="edcs-sample-effective" type="date" disabled readOnly defaultValue="2026-07-01" />
        </div>
      </section>

      <section data-help="edcs-sample-approver" className="space-y-2 rounded-xl border border-border bg-card p-4 shadow-sm">
        <h3 className="text-sm font-medium text-foreground">Authorization</h3>
        <RequiredLabel htmlFor="edcs-sample-reviewer-0">Reviewers</RequiredLabel>
        <ul className="max-h-36 space-y-2 overflow-y-auto rounded-md border border-border px-3 py-2">
          {REVIEWERS.map((name, index) => (
            <li key={name}>
              <label className="flex items-start gap-2 text-sm text-foreground">
                <input
                  id={index === 0 ? "edcs-sample-reviewer-0" : undefined}
                  type="checkbox"
                  disabled
                  defaultChecked={index === 0}
                  className="mt-0.5"
                />
                <span>{name}</span>
              </label>
            </li>
          ))}
        </ul>
        <p className="text-xs text-muted-foreground">Select one or more stakeholders. They will approve in parallel.</p>
      </section>

      <section data-help="edcs-sample-file" className="space-y-3 rounded-xl border border-border bg-card p-4 shadow-sm">
        <h3 className="text-sm font-medium text-foreground">Controlled document file</h3>
        <Button type="button" size="sm" variant="outline" disabled>
          <FileText className="mr-1.5 h-3.5 w-3.5" aria-hidden />
          Add files
        </Button>
        <div className="flex items-center gap-2 rounded-lg border border-border bg-muted/20 px-3 py-2 text-sm">
          <FileText className="h-4 w-4 shrink-0 text-muted-foreground" aria-hidden />
          <span className="truncate text-foreground">Site-Acquisition-Procedure.pdf</span>
        </div>
        <p className="text-xs text-muted-foreground">Up to 5 files · PDF · max 25 MB per file. The sample file is not uploaded.</p>
      </section>

      <div className="flex flex-wrap items-center justify-end gap-2 border-t border-border pt-4" data-help="edcs-sample-submit">
        <Button type="button" size="sm" variant="outline" disabled>
          Cancel
        </Button>
        <Button type="button" size="sm" variant="outline" disabled>
          Save draft
        </Button>
        <Button type="button" size="sm" disabled>
          Submit request
        </Button>
      </div>
    </article>
  );
}

function CreateRequest() {
  return (
    <section data-help="edcs-sample-after" className="space-y-4 border-t border-border pt-8">
      <header className="space-y-1">
        <p className="text-xs font-medium text-muted-foreground">End of create</p>
        <h2 className="text-xl font-semibold tracking-tight text-foreground">The request</h2>
        <p className="text-sm text-muted-foreground">
          Submit request opens this screen. Open it again from EDCS → Approvals. Create finishes here.
        </p>
      </header>
      <div className="space-y-4 rounded-xl border border-border bg-card p-4 shadow-sm">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p className="text-xs font-medium text-muted-foreground">Submission</p>
            <p className="font-mono text-2xl font-semibold tabular-nums tracking-tight text-foreground">DCF-0042</p>
            <p className="mt-1 text-sm text-muted-foreground">Document Control Form</p>
          </div>
          <EApprovalStatusBadge status="pending" kind="submission" />
        </div>
        <dl className="grid gap-4 border-t border-border pt-4 text-sm sm:grid-cols-2">
          <div>
            <dt className="text-xs font-medium text-muted-foreground">Title</dt>
            <dd className="mt-0.5 text-foreground">Site Acquisition Procedure</dd>
          </div>
          <div>
            <dt className="text-xs font-medium text-muted-foreground">Document type</dt>
            <dd className="mt-0.5 text-foreground">Procedure</dd>
          </div>
          <div>
            <dt className="text-xs font-medium text-muted-foreground">Department</dt>
            <dd className="mt-0.5 text-foreground">Operations</dd>
          </div>
          <div>
            <dt className="text-xs font-medium text-muted-foreground">Proposed Effective date</dt>
            <dd className="mt-0.5 text-foreground">01 Jul 2026</dd>
          </div>
          <div>
            <dt className="text-xs font-medium text-muted-foreground">Waiting on</dt>
            <dd className="mt-0.5 text-foreground">Alvin Toventino</dd>
          </div>
          <div>
            <dt className="text-xs font-medium text-muted-foreground">File</dt>
            <dd className="mt-0.5 text-foreground">Site-Acquisition-Procedure.pdf</dd>
          </div>
        </dl>
        <p className="border-t border-border pt-3 text-sm text-muted-foreground">
          Approve publishes this document on the register. Send back returns this request so you can correct it and
          submit again.
        </p>
      </div>
    </section>
  );
}

function TourSampleInner() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const tourActive = isEdcsTourActive(searchParams);

  useEffect(() => {
    if (!tourActive) {
      router.replace("/documents/controlled");
    }
  }, [router, tourActive]);

  if (!tourActive) {
    return <p className="text-sm text-muted-foreground">Redirecting…</p>;
  }

  return (
    <div className="mx-auto max-w-3xl space-y-8">
      <LiveProductTourHost />
      <p className="rounded-lg border border-dashed border-sky-300 bg-sky-50/80 px-3 py-2 text-xs text-sky-950 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-100">
        This sample is the create form only. After the request, the tour returns to the register to file a revision.
        Nothing here is saved.
      </p>
      <CreateForm />
      <CreateRequest />
    </div>
  );
}

export function EdcsTourSamplePageClient() {
  return (
    <Suspense fallback={null}>
      <TourSampleInner />
    </Suspense>
  );
}

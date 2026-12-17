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
        <div className="space-y-1.5" data-help="edcs-sample-title">
          <RequiredLabel htmlFor="edcs-sample-title">Title</RequiredLabel>
          <Input id="edcs-sample-title" disabled readOnly defaultValue="Site Acquisition Procedure" />
        </div>
        <div className="grid gap-4 sm:grid-cols-2">
          <div className="space-y-1.5" data-help="edcs-sample-type">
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
          <div className="space-y-1.5" data-help="edcs-sample-department">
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
        <div className="space-y-1.5" data-help="edcs-sample-effective">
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

      <div className="flex flex-wrap items-center justify-end gap-2 border-t border-border pt-4">
        <span data-help="edcs-sample-cancel" className="inline-flex">
          <Button type="button" size="sm" variant="outline" disabled>
            Cancel
          </Button>
        </span>
        <span data-help="edcs-sample-draft" className="inline-flex">
          <Button type="button" size="sm" variant="outline" disabled>
            Save draft
          </Button>
        </span>
        <span data-help="edcs-sample-submit" className="inline-flex">
          <Button type="button" size="sm" disabled>
            Submit request
          </Button>
        </span>
      </div>
    </article>
  );
}

function CreateRequest({ returned }: { returned: boolean }) {
  return (
    <section data-help="edcs-sample-after" className="space-y-4 border-t border-border pt-8">
      <header className="space-y-1">
        <p className="text-xs font-medium text-muted-foreground">End of create</p>
        <h2 className="text-xl font-semibold tracking-tight text-foreground">The request</h2>
        <p className="text-sm text-muted-foreground">
          Submit request opens this screen. Open it again from EDCS → Approvals. The next steps are what the reviewer sees, then approve, decline, and return.
        </p>
      </header>
      <div className="space-y-4 rounded-xl border border-border bg-card p-4 shadow-sm">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p className="text-xs font-medium text-muted-foreground">Submission</p>
            <p className="font-mono text-2xl font-semibold tabular-nums tracking-tight text-foreground">DCF-0042</p>
            <p className="mt-1 text-sm text-muted-foreground">Document Control Form</p>
          </div>
          <span data-help="edcs-sample-request-status">
            <EApprovalStatusBadge status={returned ? "returned" : "pending"} kind="submission" />
          </span>
        </div>
        <dl className="grid gap-4 border-t border-border pt-4 text-sm sm:grid-cols-2">
          <div data-help="edcs-sample-request-number">
            <dt className="text-xs font-medium text-muted-foreground">Request</dt>
            <dd className="mt-0.5 font-mono text-foreground">DCF-0042</dd>
          </div>
          <div data-help="edcs-sample-request-title">
            <dt className="text-xs font-medium text-muted-foreground">Title</dt>
            <dd className="mt-0.5 text-foreground">Site Acquisition Procedure</dd>
          </div>
          <div data-help="edcs-sample-request-type">
            <dt className="text-xs font-medium text-muted-foreground">Document type</dt>
            <dd className="mt-0.5 text-foreground">Procedure</dd>
          </div>
          <div data-help="edcs-sample-request-department">
            <dt className="text-xs font-medium text-muted-foreground">Department</dt>
            <dd className="mt-0.5 text-foreground">Operations</dd>
          </div>
          <div data-help="edcs-sample-request-date">
            <dt className="text-xs font-medium text-muted-foreground">Proposed Effective date</dt>
            <dd className="mt-0.5 text-foreground">01 Jul 2026</dd>
          </div>
          <div data-help="edcs-sample-request-waiting">
            <dt className="text-xs font-medium text-muted-foreground">Waiting on</dt>
            <dd className="mt-0.5 text-foreground">Alvin Toventino</dd>
          </div>
          <div data-help="edcs-sample-request-file">
            <dt className="text-xs font-medium text-muted-foreground">File</dt>
            <dd className="mt-0.5 text-foreground">Site-Acquisition-Procedure.pdf</dd>
          </div>
        </dl>
        <div data-help="edcs-sample-decide" className="flex flex-wrap gap-2 border-t border-border pt-3">
          <span data-help="edcs-sample-approve" className="inline-flex">
            <Button type="button" size="sm" disabled>
              Approve
            </Button>
          </span>
          <span data-help="edcs-sample-reject" className="inline-flex">
            <Button type="button" size="sm" variant="destructive" disabled>
              Reject
            </Button>
          </span>
          <span data-help="edcs-sample-return" className="inline-flex">
            <Button type="button" size="sm" variant="outline" disabled>
              Request revision
            </Button>
          </span>
        </div>
        <p className="text-xs text-muted-foreground">
          Sample only. Approve, Reject, and Request revision do not save. Remarks are required for Reject and Request revision.
        </p>
      </div>
      {returned ? <CreateReturned /> : null}
    </section>
  );
}

function CreateReturned() {
  return (
    <div className="space-y-4">
      <div data-help="edcs-revise-banner" className="space-y-2 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm dark:border-amber-900 dark:bg-amber-950/40">
        <p className="font-medium text-foreground">Needs revision</p>
        <p data-help="edcs-revise-remarks">
          Alvin Toventino: “Department should be Site Acquisition, and the PDF is the draft, not the procedure to publish. Fix both and send it back.”
        </p>
        <p data-help="edcs-revise-resume" className="text-xs text-muted-foreground">
          Awaiting resubmit · will return to the reviewers you ticked.
        </p>
      </div>
      <div data-help="edcs-revise-actions" className="flex flex-wrap gap-2">
        <span data-help="edcs-revise-edit" className="inline-flex">
          <Button type="button" size="sm" disabled>
            Edit and resubmit
          </Button>
        </span>
        <span data-help="edcs-revise-same" className="inline-flex">
          <Button type="button" size="sm" variant="outline" disabled>
            Resubmit without changes
          </Button>
        </span>
        <span data-help="edcs-revise-cancel" className="inline-flex">
          <Button type="button" size="sm" variant="outline" disabled>
            Cancel request
          </Button>
        </span>
      </div>
      <div data-help="edcs-revise-form" className="space-y-4 rounded-xl border border-border bg-card p-4 shadow-sm">
        <div>
          <h3 className="text-sm font-medium text-foreground">Edit the returned request</h3>
          <p className="mt-1 text-xs text-muted-foreground">
            The form opens with the same answers. Change only what the remarks named. Sample only — nothing is saved.
          </p>
        </div>
        <label data-help="edcs-revise-department" className="block space-y-1.5 text-sm">
          <span className="font-medium text-foreground">Department</span>
          <Input disabled readOnly defaultValue="Site Acquisition" />
        </label>
        <div data-help="edcs-revise-file" className="rounded-lg border border-dashed border-border px-3 py-2 text-sm">
          <p className="font-medium text-foreground">Controlled document file</p>
          <p className="mt-1 text-xs text-muted-foreground">Replace the draft with Site-Acquisition-Procedure.pdf. Leave the title and the date if the remarks did not mention them.</p>
        </div>
        <div className="flex justify-end">
          <span data-help="edcs-revise-submit" className="inline-flex">
            <Button type="button" size="sm" disabled>
              Resubmit request
            </Button>
          </span>
        </div>
      </div>
    </div>
  );
}

function TourSampleInner() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const tourActive = isEdcsTourActive(searchParams);
  const returned = searchParams.get("sample") === "returned";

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
      <CreateRequest returned={returned} />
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

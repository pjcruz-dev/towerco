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

function TourRevisionInner() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const tourActive = isEdcsTourActive(searchParams);
  const returned = searchParams.get("sample") === "returned";

  useEffect(() => {
    if (!tourActive) {
      router.replace("/documents/controlled/register");
    }
  }, [router, tourActive]);

  if (!tourActive) {
    return <p className="text-sm text-muted-foreground">Redirecting…</p>;
  }

  return (
    <div className="mx-auto max-w-3xl space-y-4">
      <LiveProductTourHost />
      <p className="rounded-lg border border-dashed border-sky-300 bg-sky-50/80 px-3 py-2 text-xs text-sky-950 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-100">
        This is the form that opens after Submit revision, which you choose from the row menu on the register. Nothing here is saved.
      </p>

      <header className="space-y-1">
        <p className="text-xs font-medium text-muted-foreground">The form that opens</p>
        <h1 className="text-xl font-semibold tracking-tight text-foreground">Revision request</h1>
        <p className="text-sm text-muted-foreground">
          This opens after you choose Submit revision in the row menu on the register.
        </p>
      </header>

      <section data-help="edcs-revision-picked" className="rounded-xl border border-border bg-muted/30 px-4 py-3">
        <p className="text-xs font-medium text-muted-foreground">Already on the register</p>
        <p className="mt-1 font-mono text-sm tabular-nums text-foreground">ATC-FAD-P-001</p>
        <p className="text-sm text-foreground">PCF and CRF Replenishment Report</p>
        <p className="text-xs text-muted-foreground">Rev 1 · Published · Financial Accounting Department · Forms</p>
      </section>

      <section data-help="edcs-revision-date" className="space-y-1.5 rounded-xl border border-border bg-card p-4 shadow-sm">
        <label htmlFor="edcs-revision-effective" className="text-sm font-medium text-foreground">
          Proposed Effective date
          <span className="text-destructive"> *</span>
        </label>
        <Input id="edcs-revision-effective" type="date" disabled readOnly defaultValue="2026-08-01" />
      </section>

      <section className="space-y-4 rounded-xl border border-border bg-card p-4 shadow-sm">
        <div className="space-y-1.5" data-help="edcs-revision-details">
          <label htmlFor="edcs-revision-details" className="text-sm font-medium text-foreground">
            Details of change
          </label>
          <textarea
            id="edcs-revision-details"
            disabled
            readOnly
            rows={2}
            defaultValue="Updated the replenishment thresholds for PCF and CRF."
            className="w-full rounded-md border border-border bg-background px-3 py-2 text-sm text-foreground"
          />
        </div>
        <div className="space-y-1.5" data-help="edcs-revision-reason">
          <label htmlFor="edcs-revision-reason" className="text-sm font-medium text-foreground">
            Reason for change
          </label>
          <textarea
            id="edcs-revision-reason"
            disabled
            readOnly
            rows={2}
            defaultValue="Finance asked for the new thresholds before the next close."
            className="w-full rounded-md border border-border bg-background px-3 py-2 text-sm text-foreground"
          />
        </div>
      </section>

      <section data-help="edcs-revision-reviewers" className="space-y-2 rounded-xl border border-border bg-card p-4 shadow-sm">
        <h2 className="text-sm font-medium text-foreground">Authorization</h2>
        <p className="text-sm font-medium text-foreground">
          Reviewers<span className="text-destructive"> *</span>
        </p>
        <ul className="max-h-36 space-y-2 overflow-y-auto rounded-md border border-border px-3 py-2">
          {REVIEWERS.map((name) => (
            <li key={name}>
              <label className="flex items-start gap-2 text-sm text-foreground">
                <input type="checkbox" disabled defaultChecked={name.startsWith("Alvin")} className="mt-0.5" />
                <span>{name}</span>
              </label>
            </li>
          ))}
        </ul>
        <p className="text-xs text-muted-foreground">Select one or more stakeholders. They will approve in parallel.</p>
      </section>

      <section data-help="edcs-revision-file" className="space-y-3 rounded-xl border border-border bg-card p-4 shadow-sm">
        <h2 className="text-sm font-medium text-foreground">Controlled document file</h2>
        <Button type="button" size="sm" variant="outline" disabled>
          <FileText className="mr-1.5 h-3.5 w-3.5" aria-hidden />
          Add files
        </Button>
        <div className="flex items-center gap-2 rounded-lg border border-border bg-muted/20 px-3 py-2 text-sm">
          <FileText className="h-4 w-4 shrink-0 text-muted-foreground" aria-hidden />
          <span className="truncate text-foreground">PCF-CRF-Replenishment-Report-Rev2.pdf</span>
        </div>
        <p className="text-xs text-muted-foreground">Up to 5 files · PDF · max 25 MB per file. The sample file is not uploaded.</p>
      </section>

      <div className="flex flex-wrap items-center justify-end gap-2 border-t border-border pt-4">
        <span data-help="edcs-revision-cancel" className="inline-flex">
          <Button type="button" size="sm" variant="outline" disabled>
            Cancel
          </Button>
        </span>
        <span data-help="edcs-revision-draft" className="inline-flex">
          <Button type="button" size="sm" variant="outline" disabled>
            Save draft
          </Button>
        </span>
        <span data-help="edcs-revision-submit" className="inline-flex">
          <Button type="button" size="sm" disabled>
            Submit request
          </Button>
        </span>
      </div>

      <section data-help="edcs-revision-request" className="space-y-3 rounded-xl border border-border bg-card p-4 shadow-sm">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p className="text-xs font-medium text-muted-foreground">Submission</p>
            <p className="font-mono text-2xl font-semibold tabular-nums tracking-tight text-foreground">DCF-0043</p>
            <p className="mt-1 text-sm text-muted-foreground">Revision of ATC-FAD-P-001</p>
          </div>
          <EApprovalStatusBadge status={returned ? "returned" : "pending"} kind="submission" />
        </div>
        <dl className="grid gap-3 border-t border-border pt-3 text-sm sm:grid-cols-2">
          <div data-help="edcs-revision-request-number">
            <dt className="text-xs font-medium text-muted-foreground">Request</dt>
            <dd className="mt-0.5 font-mono text-foreground">DCF-0043</dd>
          </div>
          <div data-help="edcs-revision-request-doc">
            <dt className="text-xs font-medium text-muted-foreground">Document</dt>
            <dd className="mt-0.5 text-foreground">ATC-FAD-P-001 · Rev 1</dd>
          </div>
          <div data-help="edcs-revision-request-date">
            <dt className="text-xs font-medium text-muted-foreground">Proposed Effective date</dt>
            <dd className="mt-0.5 text-foreground">01 Aug 2026</dd>
          </div>
          <div data-help="edcs-revision-request-waiting">
            <dt className="text-xs font-medium text-muted-foreground">Waiting on</dt>
            <dd className="mt-0.5 text-foreground">Alvin Toventino</dd>
          </div>
        </dl>
        <div data-help="edcs-revision-decide" className="flex flex-wrap gap-2 border-t border-border pt-3">
          <span data-help="edcs-revision-approve" className="inline-flex">
            <Button type="button" size="sm" disabled>
              Approve
            </Button>
          </span>
          <span data-help="edcs-revision-reject" className="inline-flex">
            <Button type="button" size="sm" variant="destructive" disabled>
              Reject
            </Button>
          </span>
          <span data-help="edcs-revision-return" className="inline-flex">
            <Button type="button" size="sm" variant="outline" disabled>
              Request revision
            </Button>
          </span>
        </div>
        {returned ? (
          <div data-help="edcs-revision-returned" className="space-y-3 border-t border-border pt-3">
            <p data-help="edcs-revision-returned-remarks" className="text-sm text-foreground">
              Alvin Toventino: “Details of change must name the old threshold and the new one.”
            </p>
            <label data-help="edcs-revision-returned-details" className="block space-y-1.5 text-sm">
              <span className="font-medium text-foreground">Details of change</span>
              <textarea
                disabled
                readOnly
                rows={2}
                defaultValue="PCF threshold moves from 50,000 to 75,000. CRF threshold stays 20,000."
                className="w-full rounded-md border border-border bg-background px-3 py-2 text-sm text-foreground"
              />
            </label>
            <div className="flex justify-end">
              <span data-help="edcs-revision-returned-submit" className="inline-flex">
                <Button type="button" size="sm" disabled>
                  Resubmit request
                </Button>
              </span>
            </div>
          </div>
        ) : null}
      </section>
    </div>
  );
}

export function EdcsTourRevisionPageClient() {
  return (
    <Suspense fallback={null}>
      <TourRevisionInner />
    </Suspense>
  );
}

"use client";

import { Suspense, useEffect } from "react";
import { useRouter, useSearchParams } from "next/navigation";
import { FileText } from "lucide-react";

import { LiveProductTourHost } from "@/components/help/live-product-tour-host";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { isEdcsTourActive } from "@/lib/help/edcs-live-tour";

function Field({
  label,
  value,
  hint,
}: {
  label: string;
  value: string;
  hint?: string;
}) {
  return (
    <label className="block space-y-1.5 text-sm">
      <span className="font-medium text-foreground">{label}</span>
      <Input disabled defaultValue={value} readOnly />
      {hint ? <span className="block text-xs text-muted-foreground">{hint}</span> : null}
    </label>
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
    <div className="mx-auto max-w-3xl space-y-4">
      <LiveProductTourHost />
      <p className="rounded-lg border border-dashed border-sky-300 bg-sky-50/80 px-3 py-2 text-xs text-sky-950 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-100">
        Sample for this tour only. Nothing here is saved, and it does not create a real approval.
      </p>
      <header className="space-y-1">
        <h1 className="text-[20px] font-semibold leading-7 tracking-tight text-foreground">New controlled document</h1>
        <p className="text-sm text-muted-foreground">
          This is the Document Control Form. Submit sends it to the authorizer as an approval.
        </p>
      </header>

      <section data-help="edcs-sample-identity" className="space-y-4 rounded-xl border border-border bg-card p-4 shadow-sm">
        <h2 className="text-sm font-medium text-foreground">1. Name the document</h2>
        <div className="grid gap-4 sm:grid-cols-2">
          <Field
            label="Document number"
            value=""
            hint="Leave this blank for a new document. The register assigns the number when it is published."
          />
          <Field label="Document title" value="Site Acquisition Procedure" />
          <Field label="Document type" value="Procedure" />
          <Field label="Department" value="Operations" />
        </div>
      </section>

      <section data-help="edcs-sample-change" className="space-y-4 rounded-xl border border-border bg-card p-4 shadow-sm">
        <h2 className="text-sm font-medium text-foreground">2. Say what changed</h2>
        <label className="block space-y-1.5 text-sm">
          <span className="font-medium text-foreground">Details of change</span>
          <textarea
            disabled
            readOnly
            rows={2}
            defaultValue="First issue. Sets the steps a site team follows before construction."
            className="w-full rounded-md border border-border bg-background px-3 py-2 text-sm text-foreground"
          />
        </label>
        <label className="block space-y-1.5 text-sm">
          <span className="font-medium text-foreground">Reason for change</span>
          <textarea
            disabled
            readOnly
            rows={2}
            defaultValue="Site teams need one approved procedure."
            className="w-full rounded-md border border-border bg-background px-3 py-2 text-sm text-foreground"
          />
        </label>
      </section>

      <section data-help="edcs-sample-approver" className="space-y-2 rounded-xl border border-border bg-card p-4 shadow-sm">
        <h2 className="text-sm font-medium text-foreground">3. Choose who approves</h2>
        <Field
          label="Document control authorization"
          value="Document Control"
          hint="This person receives the approval. They approve it or send it back."
        />
      </section>

      <section data-help="edcs-sample-file" className="space-y-3 rounded-xl border border-dashed border-border bg-card p-4 shadow-sm">
        <h2 className="text-sm font-medium text-foreground">4. Attach the PDF</h2>
        <div className="flex items-center gap-2 rounded-lg border border-border bg-muted/20 px-3 py-2 text-sm">
          <FileText className="h-4 w-4 shrink-0 text-muted-foreground" aria-hidden />
          <span className="truncate text-foreground">Site-Acquisition-Procedure.pdf</span>
        </div>
        <p className="text-xs text-muted-foreground">Sample file only. It is not uploaded.</p>
      </section>

      <div className="flex flex-wrap items-center justify-end gap-2 border-t border-border pt-4" data-help="edcs-sample-submit">
        <Button type="button" size="sm" variant="outline" disabled>
          Save draft
        </Button>
        <Button type="button" size="sm" disabled>
          Submit request
        </Button>
      </div>

      <section data-help="edcs-sample-after" className="space-y-2 rounded-xl border border-border bg-card p-4 shadow-sm">
        <h2 className="text-sm font-medium text-foreground">After you submit</h2>
        <p className="text-sm text-foreground">DCF-0042 · Site Acquisition Procedure · Pending</p>
        <p className="text-sm text-muted-foreground">
          Waiting on Document Control. They open EDCS → Approvals, read the PDF, then Approve or send it back.
          Approve publishes the document on the register. Send back returns it to you to correct and submit again.
        </p>
      </section>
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

"use client";

import { Suspense, useEffect } from "react";
import { useRouter, useSearchParams } from "next/navigation";

import { EApprovalStatusBadge } from "@/components/e-approval/e-approval-status-badge";
import { LiveProductTourHost } from "@/components/help/live-product-tour-host";
import { Button } from "@/components/ui/button";
import { isEdcsTourActive } from "@/lib/help/edcs-live-tour";

function TourListInner() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const tourActive = isEdcsTourActive(searchParams);
  const list = searchParams.get("list") ?? "pending";
  const menuOpen = searchParams.get("menu") === "open";

  useEffect(() => {
    if (!tourActive) {
      router.replace("/documents/controlled");
    }
  }, [router, tourActive]);

  if (!tourActive) {
    return <p className="text-sm text-muted-foreground">Redirecting…</p>;
  }

  return (
    <div className="mx-auto max-w-4xl space-y-4">
      <LiveProductTourHost />
      <p className="rounded-lg border border-dashed border-sky-300 bg-sky-50/80 px-3 py-2 text-xs text-sky-950 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-100">
        Sample list only. These rows are not on the live register and they are not your requests.
      </p>
      {list === "register" ? <DummyRegister menuOpen={menuOpen} /> : null}
      {list === "returned" ? <ReturnedCreateList /> : null}
      {list === "revision-returned" ? <ReturnedRevisionList /> : null}
      {list !== "register" && list !== "returned" && list !== "revision-returned" ? <PendingList /> : null}
    </div>
  );
}

function PendingList() {
  return (
    <section data-help="edcs-inbox" className="overflow-hidden rounded-xl border border-border bg-card shadow-sm">
      <header className="border-b border-border px-4 py-3">
        <p className="text-xs font-medium text-muted-foreground">EDCS → Approvals</p>
        <h1 className="text-lg font-semibold text-foreground">Awaiting decision</h1>
        <p className="mt-1 text-sm text-muted-foreground">
          A submitted request waits here until a reviewer decides. It is not on the register yet.
        </p>
      </header>
      <table className="w-full text-left text-sm">
        <thead className="border-b border-border bg-muted/40 text-xs font-medium text-muted-foreground">
          <tr>
            <th className="px-4 py-2">Request</th>
            <th className="px-4 py-2">Title</th>
            <th className="px-4 py-2">Waiting on</th>
            <th className="px-4 py-2">Status</th>
          </tr>
        </thead>
        <tbody>
          <tr data-help="edcs-inbox-row" className="border-b border-border">
            <td className="px-4 py-3 font-mono font-medium text-foreground">DCF-0042</td>
            <td className="px-4 py-3 text-foreground">Site Acquisition Procedure</td>
            <td className="px-4 py-3 text-muted-foreground">Alvin Toventino</td>
            <td className="px-4 py-3">
              <EApprovalStatusBadge status="pending" kind="submission" />
            </td>
          </tr>
          <tr className="border-b border-border last:border-0">
            <td className="px-4 py-3 font-mono text-foreground">DCF-0038</td>
            <td className="px-4 py-3 text-foreground">Visitor log</td>
            <td className="px-4 py-3 text-muted-foreground">Anne Marie Acaso</td>
            <td className="px-4 py-3">
              <EApprovalStatusBadge status="pending" kind="submission" />
            </td>
          </tr>
        </tbody>
      </table>
    </section>
  );
}

function ReturnedCreateList() {
  return (
    <section data-help="edcs-returned-list" className="overflow-hidden rounded-xl border border-border bg-card shadow-sm">
      <header className="border-b border-border px-4 py-3">
        <p className="text-xs font-medium text-muted-foreground">EDCS → Approvals · Needs revision</p>
        <h1 className="text-lg font-semibold text-foreground">Returned to you</h1>
        <p className="mt-1 text-sm text-muted-foreground">
          Filter Approvals to Needs revision. Open the row to correct it and resubmit.
        </p>
      </header>
      <table className="w-full text-left text-sm">
        <thead className="border-b border-border bg-muted/40 text-xs font-medium text-muted-foreground">
          <tr>
            <th className="px-4 py-2">Request</th>
            <th className="px-4 py-2">Title</th>
            <th className="px-4 py-2">Returned by</th>
            <th className="px-4 py-2">Status</th>
          </tr>
        </thead>
        <tbody>
          <tr data-help="edcs-returned-row">
            <td className="px-4 py-3 font-mono font-medium text-foreground">DCF-0042</td>
            <td className="px-4 py-3 text-foreground">Site Acquisition Procedure</td>
            <td className="px-4 py-3 text-muted-foreground">Alvin Toventino</td>
            <td className="px-4 py-3">
              <EApprovalStatusBadge status="returned" kind="submission" />
            </td>
          </tr>
        </tbody>
      </table>
    </section>
  );
}

function ReturnedRevisionList() {
  return (
    <section data-help="edcs-revision-returned-list" className="overflow-hidden rounded-xl border border-border bg-card shadow-sm">
      <header className="border-b border-border px-4 py-3">
        <p className="text-xs font-medium text-muted-foreground">EDCS → Approvals · Needs revision</p>
        <h1 className="text-lg font-semibold text-foreground">Returned revision</h1>
        <p className="mt-1 text-sm text-muted-foreground">
          A returned revision uses the same Needs revision list. The published document stays live until this request is approved.
        </p>
      </header>
      <table className="w-full text-left text-sm">
        <thead className="border-b border-border bg-muted/40 text-xs font-medium text-muted-foreground">
          <tr>
            <th className="px-4 py-2">Request</th>
            <th className="px-4 py-2">Document</th>
            <th className="px-4 py-2">Returned by</th>
            <th className="px-4 py-2">Status</th>
          </tr>
        </thead>
        <tbody>
          <tr data-help="edcs-revision-returned-row">
            <td className="px-4 py-3 font-mono font-medium text-foreground">DCF-0043</td>
            <td className="px-4 py-3 text-foreground">ATC-FAD-P-001 · PCF and CRF Replenishment Report</td>
            <td className="px-4 py-3 text-muted-foreground">Alvin Toventino</td>
            <td className="px-4 py-3">
              <EApprovalStatusBadge status="returned" kind="submission" />
            </td>
          </tr>
        </tbody>
      </table>
    </section>
  );
}

function DummyRegister({ menuOpen }: { menuOpen: boolean }) {
  return (
    <section data-help="edcs-dummy-register" className="rounded-xl border border-border bg-card shadow-sm">
      <header className="border-b border-border px-4 py-3">
        <p className="text-xs font-medium text-muted-foreground">EDCS → Register · sample</p>
        <h1 className="text-lg font-semibold text-foreground">Published document</h1>
        <p className="mt-1 text-sm text-muted-foreground">
          A revision starts on a Published row. This row is a sample. The live register is not opened.
        </p>
      </header>
      <table className="w-full text-left text-sm">
        <thead className="border-b border-border bg-muted/40 text-xs font-medium text-muted-foreground">
          <tr>
            <th className="px-4 py-2">Code</th>
            <th className="px-4 py-2">Title</th>
            <th className="px-4 py-2">Rev</th>
            <th className="px-4 py-2">Status</th>
            <th className="px-4 py-2">Actions</th>
          </tr>
        </thead>
        <tbody>
          <tr>
            <td className="px-4 py-3 font-mono text-foreground">ATC-FAD-P-001</td>
            <td className="px-4 py-3 text-foreground">PCF and CRF Replenishment Report</td>
            <td className="px-4 py-3 tabular-nums text-foreground">1</td>
            <td className="px-4 py-3">
              <EApprovalStatusBadge status="approved" label="Published" kind="submission" />
            </td>
            <td className="relative px-4 py-3">
              <span data-help="edcs-dummy-actions" className="inline-flex">
                <Button type="button" size="sm" variant="outline" disabled>
                  Actions
                </Button>
              </span>
              {menuOpen ? (
                <ul className="absolute right-4 z-20 mt-1 w-44 rounded-lg border border-border bg-popover p-1 text-sm shadow-md">
                  <li className="rounded-md px-2 py-1.5 text-foreground">Open</li>
                  <li className="rounded-md px-2 py-1.5 text-foreground">Edit</li>
                  <li data-help="edcs-dummy-revision" className="rounded-md px-2 py-1.5 font-medium text-foreground">
                    Submit revision
                  </li>
                </ul>
              ) : null}
            </td>
          </tr>
        </tbody>
      </table>
    </section>
  );
}

export function EdcsTourListPageClient() {
  return (
    <Suspense fallback={null}>
      <TourListInner />
    </Suspense>
  );
}

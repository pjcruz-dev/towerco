import type { LiveTourDefinition } from "@/lib/help/e-approval-live-tour";

/** Standalone product tour for the Electronic Document Control System. */
export const EDCS_LIVE_TOUR_ID = "edcs";

const TOUR_QUERY = "tour";
const TOUR_STEP_QUERY = "tourStep";

const SAMPLE = "/documents/controlled/tour-sample";

export const edcsLiveTour: LiveTourDefinition = {
  id: EDCS_LIVE_TOUR_ID,
  title: "EDCS tour",
  steps: [
    {
      id: "edcs-overview",
      path: "/documents/controlled",
      entryPath: "/documents/controlled",
      target: "edcs-overview",
      title: "Create and revision are different",
      body: "A document that is not on the register yet is a create request. Start it with New controlled document. A document already on the register is a revision. Start it with Submit revision on that row. Each request is its own approval. When the reviewer approves it, the document is published. Until then it stays Pending.",
    },
    {
      id: "edcs-overview-counts",
      path: "/documents/controlled",
      entryPath: "/documents/controlled",
      target: "edcs-overview-counts",
      title: "Pending, approved, obsolete",
      body: "Pending means an approval is still open. That can be a new document, or a revision of one that is already approved. Approved means the current revision is published. Obsolete means it was withdrawn, or an older revision is still on file. Open a card to see those rows on the register.",
    },
    {
      id: "edcs-register",
      path: "/documents/controlled/register",
      entryPath: "/documents/controlled/register",
      target: "edcs-register",
      title: "The register",
      body: "Each row is one controlled document: code, title, type, department, and status. Search by code, title, or DCF number. To change a row, open Actions and choose Submit revision, or open the row and use Submit revision. That is the revision form. New controlled document is the create form. The samples ahead show each form on its own.",
    },
    {
      id: "edcs-register-new",
      path: "/documents/controlled/register",
      entryPath: "/documents/controlled/register",
      target: "edcs-register-new",
      title: "Create — New controlled document",
      body: "This button opens the create form only. You fill Title, Document type, Department, Proposed Effective date, Reviewers, and the PDF, then Submit request. Next shows that form filled in. Nothing in the sample is saved.",
      missingHint: "New controlled document is shown when you can create documents. Next still opens the sample.",
      skipIfMissing: true,
    },
    {
      id: "edcs-sample-identity",
      path: SAMPLE,
      entryPath: SAMPLE,
      target: "edcs-sample-identity",
      title: "Create — these fields only",
      body: "Title, Document type, and Department are required. Document type and Department are lists. Proposed Effective date is the date you want the document to take effect. This form stops there. It does not ask for a document number or a description of the change.",
    },
    {
      id: "edcs-sample-approver",
      path: SAMPLE,
      entryPath: SAMPLE,
      target: "edcs-sample-approver",
      title: "Create — Reviewers",
      body: "Under Authorization, tick one or more reviewers. They approve in parallel. After you submit, the request waits on the people you ticked. The revision form uses this same Reviewers list.",
    },
    {
      id: "edcs-sample-file",
      path: SAMPLE,
      entryPath: SAMPLE,
      target: "edcs-sample-file",
      title: "Create — the PDF",
      body: "Controlled document file is the PDF that gets published. Add files takes a PDF, up to 25 MB. The sample file is not uploaded. The revision form asks for the new PDF the same way.",
    },
    {
      id: "edcs-sample-submit",
      path: SAMPLE,
      entryPath: SAMPLE,
      target: "edcs-sample-submit",
      title: "Create — Submit request",
      body: "Submit request sends this create request for approval. Save draft keeps it with you. Cancel leaves the form. On a real form these buttons work. Here they stay off so the tour cannot file a document.",
    },
    {
      id: "edcs-sample-revision",
      path: SAMPLE,
      entryPath: SAMPLE,
      target: "edcs-sample-revision",
      title: "Revision — Submit revision",
      body: "This is the other form. Open it from a register row: Actions → Submit revision. The line at the top names the document you picked. You fill Proposed Effective date, Details of change, Reason for change, Reviewers, and the new PDF. Title, Document type, Department, and the document number stay on the register.",
    },
    {
      id: "edcs-sample-after",
      path: SAMPLE,
      entryPath: SAMPLE,
      target: "edcs-sample-after",
      title: "What the reviewer does",
      body: "Submit request on either form creates a Pending approval, for example DCF-0042. The reviewer opens EDCS → Approvals, opens the request, and reads the PDF. Approve publishes a new document, or publishes the new revision of the existing one. Send back returns the form to you. You correct it and submit again.",
    },
    {
      id: "edcs-files",
      path: "/documents/controlled/obsolete",
      entryPath: "/documents/controlled/obsolete",
      target: "edcs-files",
      title: "Where the PDF lives",
      body: "After approval, the live PDF is under Files → Approved files. A create or a revision that is still in approval is under Pending. Obsolete holds older revisions. If a row has no file, upload attaches the PDF to that revision.",
    },
    {
      id: "edcs-complete",
      path: "/documents/controlled",
      entryPath: "/documents/controlled",
      target: "edcs-overview",
      title: "You can do this yourself",
      body: "Create: Register → New controlled document → Title, type, department, proposed effective date, reviewers, PDF → Submit request. Revision: open the row → Submit revision → proposed effective date, details of change, reason for change, reviewers, PDF → Submit request. The reviewer approves it from Approvals. Finish tour closes this guide. The samples are not saved.",
    },
  ],
};

export function edcsTourStartHref(stepIndex = 0): string {
  const clamped = Math.max(0, Math.min(stepIndex, edcsLiveTour.steps.length - 1));
  return `/documents/controlled?${TOUR_QUERY}=${EDCS_LIVE_TOUR_ID}&${TOUR_STEP_QUERY}=${clamped}`;
}

export function isEdcsTourActive(searchParams: URLSearchParams | { get: (key: string) => string | null }): boolean {
  return searchParams.get(TOUR_QUERY) === EDCS_LIVE_TOUR_ID;
}

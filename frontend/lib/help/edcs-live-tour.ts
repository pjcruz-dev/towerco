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
      title: "How EDCS works",
      body: "The register is the master list of controlled documents. To add a document, or to change one, you submit a Document Control Form. That form is the approval. When the authorizer approves it, the document is published on the register. Until then it stays Pending.",
    },
    {
      id: "edcs-overview-counts",
      path: "/documents/controlled",
      entryPath: "/documents/controlled",
      target: "edcs-overview-counts",
      title: "Pending, approved, obsolete",
      body: "Pending means an approval is still open: a new document, or an approved document that has a revision waiting. Approved means the current revision is published. Obsolete means it was withdrawn, or an older revision is still on file. Open a card to see those rows on the register.",
    },
    {
      id: "edcs-register",
      path: "/documents/controlled/register",
      entryPath: "/documents/controlled/register",
      target: "edcs-register",
      title: "The register",
      body: "Each row is one controlled document: code, title, type, department, and status. Search by code, title, or DCF number. Open a row to see its revisions. To change a document that is already here, open it and start a revision. That revision is another approval.",
    },
    {
      id: "edcs-register-new",
      path: "/documents/controlled/register",
      entryPath: "/documents/controlled/register",
      target: "edcs-register-new",
      title: "Start an approval",
      body: "New controlled document opens the Document Control Form. You fill the title, type, department, what changed, who must approve, and the PDF, then Submit. Next shows a filled sample. Nothing in the sample is saved.",
      missingHint: "New controlled document is shown when you can create documents. Next still opens the sample.",
      skipIfMissing: true,
    },
    {
      id: "edcs-sample-identity",
      path: SAMPLE,
      entryPath: SAMPLE,
      target: "edcs-sample-identity",
      title: "1. Name the document",
      body: "Leave Document number blank for a new document. The number is assigned when it is published. Enter the title, document type, and department. For a revision of a document already on the register, the number and the previous revision are filled in for you.",
    },
    {
      id: "edcs-sample-change",
      path: SAMPLE,
      entryPath: SAMPLE,
      target: "edcs-sample-change",
      title: "2. Say what changed",
      body: "Details of change is what is different in the file. Reason for change is why you are asking. An approver reads these before they decide.",
    },
    {
      id: "edcs-sample-approver",
      path: SAMPLE,
      entryPath: SAMPLE,
      target: "edcs-sample-approver",
      title: "3. Choose who approves",
      body: "Document control authorization is the approver. After you submit, the request waits on that person. They are the only one who can approve it or send it back.",
    },
    {
      id: "edcs-sample-file",
      path: SAMPLE,
      entryPath: SAMPLE,
      target: "edcs-sample-file",
      title: "4. Attach the PDF",
      body: "Attach the controlled file. This is the PDF that gets published with the document. The sample file is not uploaded.",
    },
    {
      id: "edcs-sample-submit",
      path: SAMPLE,
      entryPath: SAMPLE,
      target: "edcs-sample-submit",
      title: "5. Submit the approval",
      body: "Submit request creates the approval. Save draft keeps it with you and does not send it. On a real form these buttons work. Here they stay off so the tour cannot file a document.",
    },
    {
      id: "edcs-sample-after",
      path: SAMPLE,
      entryPath: SAMPLE,
      target: "edcs-sample-after",
      title: "What the approver does",
      body: "The request is now Pending, for example DCF-0042. The authorizer opens EDCS → Approvals, opens the request, and reads the PDF. Approve publishes it on the register. Send back returns it to you. You correct the form and submit again.",
    },
    {
      id: "edcs-files",
      path: "/documents/controlled/obsolete",
      entryPath: "/documents/controlled/obsolete",
      target: "edcs-files",
      title: "Where the PDF lives",
      body: "After approval, the live PDF is under Files → Approved files. A revision still in approval is under Pending. Obsolete holds older revisions. If a row has no file, upload attaches the PDF to that revision.",
    },
    {
      id: "edcs-complete",
      path: "/documents/controlled",
      entryPath: "/documents/controlled",
      target: "edcs-overview",
      title: "You can do this yourself",
      body: "Register → New controlled document → fill the form → Submit. The authorizer approves it from Approvals, and the document appears on the register. Finish tour closes this guide. The sample is not saved.",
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

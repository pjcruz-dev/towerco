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
      target: "edcs-overview-intro",
      title: "This step: the EDCS home",
      body: "You are on Overview. It is the summary of the controlled-document register: how many are waiting, published, or withdrawn, and which department they belong to. Open register opens the document list. Files opens the PDFs. Reports opens the longer breakdown. This tour explains each block on this page, then how to create a document, then how to file a revision.",
    },
    {
      id: "edcs-overview-filters",
      path: "/documents/controlled",
      entryPath: "/documents/controlled",
      target: "edcs-overview-filters",
      title: "This step: the filters",
      body: "These filters decide which documents the numbers below include. Department and Document type limit the set. Status keeps Pending, Published, or Obsolete. File keeps documents that have a PDF, or documents that are missing one. Published from and Published to limit the approval chart to that range. Clear filters puts the full register back.",
    },
    {
      id: "edcs-overview-counts",
      path: "/documents/controlled",
      entryPath: "/documents/controlled",
      target: "edcs-overview-counts",
      title: "This step: the five totals",
      body: "Each card is a count, and selecting it opens those rows on the register. Pending is a new document, or a published document with a revision still in approval. Approved is the live published document. Obsolete is a withdrawn document, or a published document that still has an older revision. Drafts are requests you saved and have not sent. Aging is how many pending documents still have a reviewer or approver waiting.",
    },
    {
      id: "edcs-overview-charts",
      path: "/documents/controlled",
      entryPath: "/documents/controlled",
      target: "edcs-overview-charts",
      title: "This step: mix and approvals",
      body: "Register mix counts each document once. Pending is amber, approved is green, obsolete is slate. Approved over 30 days is how many documents were published in that window. It is the total for the window, not a single day. If you set Published from and Published to, this chart switches to that range.",
      missingHint: "The charts load with the overview. Next continues.",
      skipIfMissing: true,
    },
    {
      id: "edcs-overview-departments",
      path: "/documents/controlled",
      entryPath: "/documents/controlled",
      target: "edcs-overview-departments",
      title: "This step: departments",
      body: "The bars are the live controlled documents in each department. The table under them adds Pending and Obsolete for the same department. Obsolete counts each older revision, so one live document can add more than one obsolete row. A department name opens the register for that department.",
      missingHint: "The department chart loads with the overview. Next continues.",
      skipIfMissing: true,
    },
    {
      id: "edcs-overview-aging",
      path: "/documents/controlled",
      entryPath: "/documents/controlled",
      target: "edcs-overview-aging",
      title: "This step: who is waiting",
      body: "Aging lists each pending request and the reviewer or approver it is waiting on. Waiting is how long they have had it on this round. A new revision starts that clock again. The document code opens the request.",
      missingHint: "The aging list loads with the overview. Next continues.",
      skipIfMissing: true,
    },
    {
      id: "edcs-register-status",
      path: "/documents/controlled/register",
      entryPath: "/documents/controlled/register",
      target: "edcs-register-status",
      title: "This step: the register totals",
      body: "You are now on the register, the master list. These four cards filter the list under them. Documents in register is every row you can see. Pending, Published, and Obsolete are the same sets as on Overview. Published here is what Overview calls Approved. Select a card to keep only those rows.",
    },
    {
      id: "edcs-register",
      path: "/documents/controlled/register",
      entryPath: "/documents/controlled/register",
      target: "edcs-register-list",
      title: "This step: the document list",
      body: "One row is one controlled document: code, title, type, department, revision, and status. Search matches document code, title, or DCF number. The other filters narrow the same list. Open a row to read it. To change a published document, open Actions on that row and choose Submit revision. That path is shown after create is finished.",
    },
    {
      id: "edcs-register-new",
      path: "/documents/controlled/register",
      entryPath: "/documents/controlled/register",
      target: "edcs-register-new",
      title: "This step: New controlled document",
      body: "This button starts a create request. It is for a document that is not on the register yet. It opens the Document Control Form. The next steps are a filled sample of that form, then the request you get after submit. Nothing in the sample is saved.",
      missingHint: "New controlled document is shown when you can create documents. Next still opens the sample.",
      skipIfMissing: true,
    },
    {
      id: "edcs-sample-identity",
      path: SAMPLE,
      entryPath: SAMPLE,
      target: "edcs-sample-identity",
      title: "This step: the create fields",
      body: "This is the create form, and only these fields. Title, Document type, and Department are required. Document type and Department are lists. Proposed Effective date is the date the document should take effect. The form does not ask for a document number or a description of a change. Those belong to a revision, which comes later.",
    },
    {
      id: "edcs-sample-approver",
      path: SAMPLE,
      entryPath: SAMPLE,
      target: "edcs-sample-approver",
      title: "This step: Reviewers",
      body: "Under Authorization, tick one or more reviewers. They approve in parallel. After you submit, the request waits on the people you ticked. You will see that wait on the request screen at the end of create.",
    },
    {
      id: "edcs-sample-file",
      path: SAMPLE,
      entryPath: SAMPLE,
      target: "edcs-sample-file",
      title: "This step: the PDF",
      body: "Controlled document file is the PDF that will be published with the document. Add files accepts a PDF, up to 25 MB per file, and up to 5 files. The file shown here is a sample. It is not uploaded.",
    },
    {
      id: "edcs-sample-submit",
      path: SAMPLE,
      entryPath: SAMPLE,
      target: "edcs-sample-submit",
      title: "This step: Submit request",
      body: "Submit request files the create request and opens the request. Save draft keeps it with you and does not send it to the reviewers. Cancel leaves the form. On a real form these buttons work. Here they stay off so the tour cannot file a document. Next is the request itself. That is the end of create.",
    },
    {
      id: "edcs-sample-after",
      path: SAMPLE,
      entryPath: SAMPLE,
      target: "edcs-sample-after",
      title: "This step: the request you filed",
      body: "Create ends on this screen. DCF-0042 is the request number, and Pending means a reviewer still has to decide. Open it again from EDCS → Approvals. The reviewer reads the PDF here. Approve publishes the document on the register. Send back returns the request so you can correct it and submit again.",
    },
    {
      id: "edcs-sample-revision-how",
      path: SAMPLE,
      entryPath: SAMPLE,
      target: "edcs-sample-revision-how",
      title: "This step: where a revision starts",
      body: "A revision is a separate request. It is a different form from create. Start on the register, on a document that is already published. Open that row's Actions and choose Submit revision. You can also open the document and click Submit revision. The next step is the form that opens.",
    },
    {
      id: "edcs-sample-revision",
      path: SAMPLE,
      entryPath: SAMPLE,
      target: "edcs-sample-revision",
      title: "This step: the revision form",
      body: "The line at the top is the document you picked. You do not retype the title, type, department, or document number. You fill Proposed Effective date, Details of change, Reason for change, Reviewers, and the new PDF. Submit request files it. You then open that request from EDCS → Approvals. It stays Pending until Approve publishes the new revision.",
    },
    {
      id: "edcs-files",
      path: "/documents/controlled/obsolete",
      entryPath: "/documents/controlled/obsolete",
      target: "edcs-files-views",
      title: "This step: where the PDF is kept",
      body: "Files has three lists. Obsolete is an older revision. Approved files is the live published PDF. Pending is a create or a revision that is still in approval. Select a card to switch lists. If a row has no file, upload attaches the PDF to that revision.",
    },
    {
      id: "edcs-complete",
      path: "/documents/controlled",
      entryPath: "/documents/controlled",
      target: "edcs-overview-intro",
      title: "This step: you can do this yourself",
      body: "Create: Register → New controlled document → title, type, department, proposed effective date, reviewers, PDF → Submit request → open the request under Approvals. Revision: open a published row → Actions → Submit revision → proposed effective date, details of change, reason for change, reviewers, PDF → Submit request. Approve publishes it. Finish tour closes this guide. The samples were not saved.",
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

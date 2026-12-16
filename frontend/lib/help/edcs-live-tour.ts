import type { LiveTourDefinition } from "@/lib/help/e-approval-live-tour";

/** Standalone product tour for the Electronic Document Control System. */
export const EDCS_LIVE_TOUR_ID = "edcs";

const TOUR_QUERY = "tour";
const TOUR_STEP_QUERY = "tourStep";

export const edcsLiveTour: LiveTourDefinition = {
  id: EDCS_LIVE_TOUR_ID,
  title: "EDCS tour",
  steps: [
    {
      id: "edcs-nav",
      path: "/documents/controlled",
      entryPath: "/documents/controlled",
      target: "edcs-nav-edcs",
      title: "Open EDCS",
      body: "In the sidebar, open EDCS. Overview is the register at a glance. Register is the master list. Approvals, Files, and Reports sit beside it.",
      missingHint: "Look for EDCS in the left sidebar.",
    },
    {
      id: "edcs-nav-overview",
      path: "/documents/controlled",
      entryPath: "/documents/controlled",
      target: "edcs-nav-overview",
      title: "Overview",
      body: "Overview counts pending, approved, and obsolete documents, and who has been waiting on an approval.",
      missingHint: "Expand EDCS and choose Overview.",
    },
    {
      id: "edcs-overview",
      path: "/documents/controlled",
      entryPath: "/documents/controlled",
      target: "edcs-overview",
      title: "Electronic Document Control",
      body: "Pending includes a new document and an approved document that still has a revision in approval. Obsolete is a withdrawn document or one that still has an older revision.",
    },
    {
      id: "edcs-overview-filters",
      path: "/documents/controlled",
      entryPath: "/documents/controlled",
      target: "edcs-overview-filters",
      title: "Filter the picture",
      body: "Narrow by department, document type, status, whether a file is attached, and the published date. The cards and charts follow the filter.",
    },
    {
      id: "edcs-overview-counts",
      path: "/documents/controlled",
      entryPath: "/documents/controlled",
      target: "edcs-overview-counts",
      title: "Counts",
      body: "Open a card to land on the register already filtered. Pending, Approved, and Obsolete are the three states a controlled document moves through.",
    },
    {
      id: "edcs-nav-register",
      path: "/documents/controlled/register",
      entryPath: "/documents/controlled/register",
      target: "edcs-nav-register",
      title: "Register",
      body: "The register is the ISO master list: code, title, type, department, status, and the next review date.",
      missingHint: "Expand EDCS and choose Register.",
    },
    {
      id: "edcs-register",
      path: "/documents/controlled/register",
      entryPath: "/documents/controlled/register",
      target: "edcs-register",
      title: "Master list",
      body: "Search by document code, title, or DCF number. Status chips filter the same list. Open a row to see the document and its revisions.",
    },
    {
      id: "edcs-register-new",
      path: "/documents/controlled/register",
      entryPath: "/documents/controlled/register",
      target: "edcs-register-new",
      title: "New controlled document",
      body: "New controlled document starts a request. It stays pending until the approval is finished, then it is published on the register.",
      missingHint: "New controlled document is shown when you can create documents.",
      skipIfMissing: true,
    },
    {
      id: "edcs-register-import",
      path: "/documents/controlled/register",
      entryPath: "/documents/controlled/register",
      target: "edcs-register-import",
      title: "Import",
      body: "Import brings an existing master list in from a spreadsheet. Pending rows open an approval. Created and updated rows write the register.",
      missingHint: "Import is shown when you can import controlled documents.",
      skipIfMissing: true,
    },
    {
      id: "edcs-nav-approvals",
      path: "/documents/controlled/register",
      entryPath: "/documents/controlled/register",
      target: "edcs-nav-approvals",
      title: "Approvals",
      body: "Approvals is the queue for document-control requests waiting on you. Open a request, review the file, then approve or send it back. A finished approval publishes the document onto the register. The link is shown when you can approve.",
      missingHint: "Approvals is shown when you can approve.",
      skipIfMissing: true,
    },
    {
      id: "edcs-nav-files",
      path: "/documents/controlled/obsolete",
      entryPath: "/documents/controlled/obsolete",
      target: "edcs-nav-files",
      title: "Files",
      body: "Files holds the PDFs: obsolete revisions, the live approved file, and revisions still in approval.",
      missingHint: "Expand EDCS and choose Files.",
    },
    {
      id: "edcs-files",
      path: "/documents/controlled/obsolete",
      entryPath: "/documents/controlled/obsolete",
      target: "edcs-files",
      title: "Attach the PDF",
      body: "A missing file is listed first. Upload attaches it to that revision. The live revision stays on the register.",
    },
    {
      id: "edcs-nav-reports",
      path: "/documents/controlled/reports",
      entryPath: "/documents/controlled/reports",
      target: "edcs-nav-reports",
      title: "Reports",
      body: "Reports is the same register, counted and charted, with an export of the filtered list.",
      missingHint: "Expand EDCS and choose Reports.",
    },
    {
      id: "edcs-reports",
      path: "/documents/controlled/reports",
      entryPath: "/documents/controlled/reports",
      target: "edcs-reports",
      title: "Export",
      body: "Change the filters and every count follows. Export CSV downloads this list, up to 5,000 rows.",
    },
    {
      id: "edcs-complete",
      path: "/documents/controlled",
      entryPath: "/documents/controlled",
      target: "edcs-overview",
      title: "Tour complete",
      body: "You can read the register, start a controlled document, attach its file, and export a report. Finish tour closes this guide.",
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

import type { LiveTourDefinition } from "@/lib/help/e-approval-live-tour";

export const ESITEFOLDER_LIVE_TOUR_ID = "esitefolder";
export const ESITEFOLDER_TOUR_GUIDE_PATH = "/help/esitefolder/tour";

const TOUR_QUERY = "tour";
const TOUR_STEP_QUERY = "tourStep";

export const esitefolderLiveTour: LiveTourDefinition = {
  id: ESITEFOLDER_LIVE_TOUR_ID,
  title: "eSiteFolder tour",
  steps: [
    {
      id: "esf-nav",
      path: "/esitefolder",
      entryPath: "/esitefolder",
      target: "esf-nav-esitefolder",
      title: "Open eSiteFolder",
      body: "In the sidebar, open eSiteFolder. Overview is the project waterfall. Sites is the directory. Documents is where you add a code to any milestone.",
      missingHint: "Look for eSiteFolder in the left sidebar.",
    },
    {
      id: "esf-nav-overview",
      path: "/esitefolder",
      entryPath: "/esitefolder",
      target: "esf-nav-overview",
      title: "Overview",
      body: "Overview counts filed and waiting documents for all seven milestones. A code you add later shows up here without a new release.",
      missingHint: "Expand eSiteFolder and choose Overview.",
    },
    {
      id: "esf-overview",
      path: "/esitefolder",
      entryPath: "/esitefolder",
      target: "esf-overview",
      title: "Seven milestones",
      body: "Endorsement, site acquisition, pre-construction, permitting, construction, handover, and events. Each card is one stage. The document count is whatever is on that milestone now.",
      missingHint: "Stay on Overview to see the milestone waterfall.",
    },
    {
      id: "esf-nav-sites",
      path: "/esitefolder/sites",
      entryPath: "/esitefolder/sites",
      target: "esf-nav-sites",
      title: "Site directory",
      body: "Sites lists every anchor site ID, with TCO, MNO, region, territory, and site type.",
      missingHint: "Expand eSiteFolder and choose Sites.",
    },
    {
      id: "esf-sites",
      path: "/esitefolder/sites",
      entryPath: "/esitefolder/sites",
      target: "esf-sites",
      title: "Bring sites in",
      body: "Add one site, or Import a spreadsheet. The template columns are Site ID, TCO, Search ring, Region, MNO, Territory, City, and Site type. Site ID is required. A blank cell stays blank. You can still paste one Site ID per line.",
      missingHint: "Open Sites to see the directory and Import.",
    },
    {
      id: "esf-import",
      path: "/esitefolder/sites",
      entryPath: "/esitefolder/sites",
      target: "esf-import",
      title: "Download the template",
      body: "Import opens a dialog. Download template, fill the columns, then upload the file. Region is NCR, NLZ, SLZ, VIS, or MIN. MNO is GLOBE, SMART, or DITO. Site type is Greenfield, Rooftop, or Small cell.",
      missingHint: "Import is available when you can manage sites.",
      skipIfMissing: true,
    },
    {
      id: "esf-nav-documents",
      path: "/esitefolder/register",
      entryPath: "/esitefolder/register",
      target: "esf-nav-documents",
      title: "Documents",
      body: "Documents is the register for every milestone, not only Endorsement & planning. Open it to add or edit a code.",
      missingHint: "Expand eSiteFolder and choose Documents.",
    },
    {
      id: "esf-register",
      path: "/esitefolder/register",
      entryPath: "/esitefolder/register",
      target: "esf-register",
      title: "Any milestone",
      body: "Each stage lists its codes, gates, and requirements. Add document on milestone 01 or on construction, permitting, or events. The new row appears on every site in that milestone and on Overview.",
      missingHint: "Open Documents to see all seven milestones.",
    },
    {
      id: "esf-add-document",
      path: "/esitefolder/register",
      entryPath: "/esitefolder/register",
      target: "esf-add-document",
      title: "Add a code",
      body: "Set the code, document name, gate, milestone, requirement, and library. Example: a new code on milestone 01 uses a gate such as G1. The same form works for milestones 02 through 07. Pick the milestone in the form.",
      missingHint: "Add document is available when you can manage sites.",
      skipIfMissing: true,
    },
    {
      id: "esf-milestones",
      path: "/esitefolder/sites/",
      pathMatch: "prefix",
      entryPath: "/esitefolder/sites",
      target: "esf-milestones",
      title: "File on a site",
      body: "Open a site from the directory. Every milestone is on the page. Expand one, then upload the PDF for that code. A document you added in the register is already in the list.",
      missingHint: "Open any site from Sites. The milestone list is under the site record.",
      skipIfMissing: true,
    },
    {
      id: "esf-complete",
      path: "/esitefolder",
      entryPath: "/esitefolder",
      target: "esf-overview",
      title: "Tour complete",
      body: "You can import sites with TCO and MNO, file documents on any milestone, and add a new code without waiting for a code change. Finish tour closes this guide.",
    },
  ],
};

export function esitefolderTourStartHref(stepIndex = 0): string {
  const clamped = Math.max(0, Math.min(stepIndex, esitefolderLiveTour.steps.length - 1));
  return `/esitefolder?${TOUR_QUERY}=${ESITEFOLDER_LIVE_TOUR_ID}&${TOUR_STEP_QUERY}=${clamped}`;
}

export function isESiteFolderTourActive(searchParams: URLSearchParams | { get: (key: string) => string | null }): boolean {
  return searchParams.get(TOUR_QUERY) === ESITEFOLDER_LIVE_TOUR_ID;
}

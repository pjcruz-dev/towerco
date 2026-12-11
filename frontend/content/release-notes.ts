export type ProductReleaseSection = {
  heading: string;
  body: string;
};

export type ProductRelease = {
  version: string;
  title: string;
  summary: string;
  sections: ProductReleaseSection[];
};

export const PRODUCT_RELEASE_NOTES_KEY = "product-release.current";
export const PRODUCT_RELEASE_SEEN_KEY = "product-release.seen";

/** Shipped with the app. A published tenant note replaces this until the version changes. */
export const bundledRelease: ProductRelease = {
  version: "v1.0.16",
  title: "Live form apps, register corrections, and eSiteFolder",
  summary:
    "A published form can go live as its own sidebar. Document-control admins can correct a register row in place. eSiteFolder is ready for site milestone files. Existing records stay in place.",
  sections: [
    {
      heading: "Forms that go live",
      body: "On a published form, Go live adds it to the sidebar with Overview, Submissions, Approvals, and Reports. Stop live takes that sidebar entry down. The requests already filed stay.",
    },
    {
      heading: "Document register",
      body: "A document-control admin can open a controlled document and correct the title, department, document type, effective date, or next review date. The file, document code, and revision history stay as they are.",
    },
    {
      heading: "eSiteFolder",
      body: "The site register tracks the seven project milestones, site files, batches, and verification. It appears for people who have eSiteFolder access.",
    },
    {
      heading: "Exports",
      body: "List exports download as Excel workbooks, with a header row you can read in Excel.",
    },
  ],
};

export function parseProductRelease(value: unknown): ProductRelease | null {
  if (!value || typeof value !== "object") {
    return null;
  }

  const row = value as Record<string, unknown>;
  const version = typeof row.version === "string" ? row.version.trim() : "";
  const title = typeof row.title === "string" ? row.title.trim() : "";
  if (!version || !title) {
    return null;
  }

  const summary = typeof row.summary === "string" ? row.summary.trim() : "";
  const sectionsRaw = Array.isArray(row.sections) ? row.sections : [];
  const sections = sectionsRaw.flatMap((item) => {
    if (!item || typeof item !== "object") {
      return [];
    }
    const section = item as Record<string, unknown>;
    const heading = typeof section.heading === "string" ? section.heading.trim() : "";
    const body = typeof section.body === "string" ? section.body.trim() : "";
    if (!heading && !body) {
      return [];
    }
    return [{ heading, body }];
  });

  return { version, title, summary, sections };
}

/** Accepts the note itself, or `{ "release": { ... } }` from a shared preference payload. */
export function parseProductReleaseImport(raw: string): ProductRelease | null {
  const text = raw.trim();
  if (!text) {
    return null;
  }

  let parsed: unknown;
  try {
    parsed = JSON.parse(text) as unknown;
  } catch {
    return null;
  }

  if (parsed && typeof parsed === "object" && "release" in parsed) {
    parsed = (parsed as { release: unknown }).release;
  }

  return parseProductRelease(parsed);
}

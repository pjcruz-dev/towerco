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
  version: "v1.0.17",
  title: "Site updates, document numbers, and eSiteFolder export",
  summary:
    "Importing a site that already exists updates it by Site ID. A published document takes the first open number in its series. All sites export again, and each document milestone can be collapsed. Existing records stay in place.",
  sections: [
    {
      heading: "Site import",
      body: "Site ID is the key. A Site ID already in the directory is updated. A new Site ID is added. A blank cell on an existing site keeps the current value. Filed documents stay on the site.",
    },
    {
      heading: "Document numbers",
      body: "When a later number in a series is published while an earlier number is still pending, the published document takes the open number and the pending document moves up. Approved documents stay on their codes.",
    },
    {
      heading: "eSiteFolder",
      body: "Export all sites downloads as CSV or Excel again. A file link in that sheet opens the PDF. On Documents, each milestone collapses so the register is easier to scan. A new document code is added from Documents.",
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

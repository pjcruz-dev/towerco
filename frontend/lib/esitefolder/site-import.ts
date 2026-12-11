export const SITE_IMPORT_COLUMNS = [
  {
    key: "anchor_site_id",
    header: "Site ID",
    headers: ["site id", "site_id", "siteid", "anchor site id", "anchor_site_id"],
  },
  {
    key: "tco_site_id",
    header: "TCO",
    headers: ["tco", "tco site id", "tco_site_id", "tco site"],
  },
  {
    key: "search_ring",
    header: "Search ring",
    headers: ["search ring", "search_ring", "searchring"],
  },
  {
    key: "region",
    header: "Region",
    headers: ["region"],
  },
  {
    key: "mno",
    header: "MNO",
    headers: ["mno"],
  },
  {
    key: "territory",
    header: "Territory",
    headers: ["territory"],
  },
  {
    key: "city",
    header: "City",
    headers: ["city"],
  },
  {
    key: "site_type",
    header: "Site type",
    headers: ["site type", "site_type", "sitetype"],
  },
  {
    key: "status",
    header: "Status",
    headers: ["status", "site status"],
  },
] as const;

export type SiteImportField = (typeof SITE_IMPORT_COLUMNS)[number]["key"];

export type SiteImportRow = {
  anchor_site_id: string;
  tco_site_id: string | null;
  search_ring: string | null;
  region: string | null;
  mno: string | null;
  territory: string | null;
  city: string | null;
  site_type: string | null;
  status: string | null;
};

const EMPTY_ROW: Omit<SiteImportRow, "anchor_site_id"> = {
  tco_site_id: null,
  search_ring: null,
  region: null,
  mno: null,
  territory: null,
  city: null,
  site_type: null,
  status: null,
};

export const SITE_IMPORT_TEMPLATE_CSV = `\uFEFF${SITE_IMPORT_COLUMNS.map((column) => column.header).join(",")}\r\n`;

export function downloadSiteImportTemplate() {
  const blob = new Blob([SITE_IMPORT_TEMPLATE_CSV], { type: "text/csv;charset=utf-8" });
  const url = URL.createObjectURL(blob);
  const link = document.createElement("a");
  link.href = url;
  link.download = "esitefolder-sites-template.csv";
  link.click();
  URL.revokeObjectURL(url);
}

function splitCsvLine(line: string): string[] {
  const cells: string[] = [];
  let current = "";
  let quoted = false;
  for (let index = 0; index < line.length; index += 1) {
    const char = line[index] ?? "";
    if (char === '"') {
      if (quoted && line[index + 1] === '"') {
        current += '"';
        index += 1;
      } else {
        quoted = !quoted;
      }
      continue;
    }
    if (char === "," && !quoted) {
      cells.push(current.trim());
      current = "";
      continue;
    }
    current += char;
  }
  cells.push(current.trim());
  return cells;
}

function blankToNull(value: string | undefined): string | null {
  const trimmed = (value ?? "").trim();
  return trimmed === "" ? null : trimmed;
}

function headerIndex(cells: string[]): Map<SiteImportField, number> | null {
  const map = new Map<SiteImportField, number>();
  cells.forEach((cell, index) => {
    const name = cell.toLowerCase();
    for (const column of SITE_IMPORT_COLUMNS) {
      if (column.headers.includes(name) && !map.has(column.key)) {
        map.set(column.key, index);
      }
    }
  });
  return map.has("anchor_site_id") ? map : null;
}

function rowFromCells(cells: string[], columns: Map<SiteImportField, number> | null): SiteImportRow | null {
  const siteId = blankToNull(cells[columns?.get("anchor_site_id") ?? 0]);
  if (siteId === null) return null;
  const row: SiteImportRow = { anchor_site_id: siteId, ...EMPTY_ROW };
  SITE_IMPORT_COLUMNS.forEach((column, index) => {
    if (column.key === "anchor_site_id") return;
    const cellIndex = columns?.get(column.key) ?? (columns === null ? index : undefined);
    if (cellIndex === undefined) return;
    row[column.key] = blankToNull(cells[cellIndex]);
  });
  return row;
}

/** A header row reads named columns. A plain list is still one Site ID per line. */
export function parseSiteImport(text: string): SiteImportRow[] {
  const lines = text.split(/\r?\n/).map((line) => line.replace(/^\uFEFF/, "")).filter((line) => line.trim() !== "");
  if (lines.length === 0) return [];
  const table = lines.map(splitCsvLine);
  const columns = headerIndex(table[0] ?? []);
  const start = columns === null ? 0 : 1;
  const rows: SiteImportRow[] = [];
  for (let index = start; index < table.length; index += 1) {
    const row = rowFromCells(table[index] ?? [], columns);
    if (row) rows.push(row);
  }
  return rows;
}

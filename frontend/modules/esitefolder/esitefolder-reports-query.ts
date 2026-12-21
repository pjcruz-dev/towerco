export const ESITEFOLDER_OVERVIEW_PATH = "/esitefolder";
export const ESITEFOLDER_REPORTS_PATH = "/esitefolder/reports";

export type ESiteFolderReportPeriod = 1 | 7 | 30 | 90;

export type ESiteFolderReportQuery = {
  period: ESiteFolderReportPeriod;
  region: string;
  code: string;
  uploadedFrom: string;
  uploadedTo: string;
};

const PERIODS = new Set<ESiteFolderReportPeriod>([1, 7, 30, 90]);

export function readESiteFolderReportQuery(params: URLSearchParams): ESiteFolderReportQuery {
  const periodRaw = Number(params.get("period") ?? "30");
  const period: ESiteFolderReportPeriod = PERIODS.has(periodRaw as ESiteFolderReportPeriod)
    ? (periodRaw as ESiteFolderReportPeriod)
    : 30;

  return {
    period,
    region: params.get("region") ?? "",
    code: params.get("code") ?? "",
    uploadedFrom: params.get("uploaded_from") ?? "",
    uploadedTo: params.get("uploaded_to") ?? "",
  };
}

export function esitefolderReportHref(
  current: { toString(): string },
  patch: Record<string, string | null>,
  path = ESITEFOLDER_REPORTS_PATH,
): string {
  const next = new URLSearchParams(current.toString());

  for (const [key, value] of Object.entries(patch)) {
    if (value === null || value === "") {
      next.delete(key);
    } else {
      next.set(key, value);
    }
  }

  if ((next.get("period") ?? "30") === "30") {
    next.delete("period");
  }

  const qs = next.toString();

  return qs ? `${path}?${qs}` : path;
}

import { describe, expect, it } from "vitest";

import { esitefolderReportHref, readESiteFolderReportQuery } from "@/modules/esitefolder/esitefolder-reports-query";

describe("esitefolder report query", () => {
  it("defaults to the last 30 days", () => {
    expect(readESiteFolderReportQuery(new URLSearchParams())).toEqual({
      period: 30,
      region: "",
      code: "",
      uploadedFrom: "",
      uploadedTo: "",
    });
    expect(esitefolderReportHref(new URLSearchParams(), { period: "30" })).toBe("/esitefolder/reports");
  });

  it("keeps a custom range and a region in the address", () => {
    const href = esitefolderReportHref(new URLSearchParams("period=7"), {
      period: null,
      uploaded_from: "2026-12-01",
      uploaded_to: "2026-12-21",
      region: "NCR",
    });
    expect(href).toBe("/esitefolder/reports?uploaded_from=2026-12-01&uploaded_to=2026-12-21&region=NCR");
    expect(readESiteFolderReportQuery(new URLSearchParams(href.split("?")[1]))).toMatchObject({
      uploadedFrom: "2026-12-01",
      uploadedTo: "2026-12-21",
      region: "NCR",
    });
  });
});

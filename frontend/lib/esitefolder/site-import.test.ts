import { describe, expect, it } from "vitest";

import { parseSiteImport, SITE_IMPORT_TEMPLATE_CSV } from "@/lib/esitefolder/site-import";

describe("parseSiteImport", () => {
  it("reads the template columns, not only Site ID", () => {
    const text = [
      SITE_IMPORT_TEMPLATE_CSV.trim(),
      'M1053,TCO-19,Ring A,NCR,GLOBE,Quezon,Quezon City,Rooftop,WIP',
      "M1054,,,,,,,,",
    ].join("\n");

    expect(parseSiteImport(text)).toEqual([
      {
        anchor_site_id: "M1053",
        tco_site_id: "TCO-19",
        search_ring: "Ring A",
        region: "NCR",
        mno: "GLOBE",
        territory: "Quezon",
        city: "Quezon City",
        site_type: "Rooftop",
        status: "WIP",
      },
      {
        anchor_site_id: "M1054",
        tco_site_id: null,
        search_ring: null,
        region: null,
        mno: null,
        territory: null,
        city: null,
        site_type: null,
        status: null,
      },
    ]);
  });

  it("still accepts one Site ID per line", () => {
    expect(parseSiteImport("M1053\nM1054\n")).toEqual([
      {
        anchor_site_id: "M1053",
        tco_site_id: null,
        search_ring: null,
        region: null,
        mno: null,
        territory: null,
        city: null,
        site_type: null,
        status: null,
      },
      {
        anchor_site_id: "M1054",
        tco_site_id: null,
        search_ring: null,
        region: null,
        mno: null,
        territory: null,
        city: null,
        site_type: null,
        status: null,
      },
    ]);
  });

  it("keeps a quoted territory that contains a comma", () => {
    const text = 'Site ID,Territory\nM1053,"Quezon, Metro"\n';
    expect(parseSiteImport(text)[0]).toMatchObject({
      anchor_site_id: "M1053",
      territory: "Quezon, Metro",
      tco_site_id: null,
    });
  });
});

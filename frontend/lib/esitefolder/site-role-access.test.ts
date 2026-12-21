import { describe, expect, it } from "vitest";

import {
  esitefolderEntityAllows,
  esitefolderNavTargetForPath,
  esitefolderNavTargetHidden,
  esitefolderPreviewAllowsPath,
  esitefolderRoleCan,
  filterNavGroupsForESiteFolderPreview,
} from "@/lib/esitefolder/site-role-access";

describe("esitefolder role access", () => {
  it("leaves a role open until eSiteFolder access is set", () => {
    expect(esitefolderEntityAllows(undefined, "view")).toBe(true);
    expect(
      esitefolderEntityAllows(
        { entities: { e_approval_submission: { view: false, create: false, edit: false, delete: false, export: false } } },
        "view",
      ),
    ).toBe(true);
  });

  it("hides Sites without hiding Overview", () => {
    const granted = ["esitefolder:register:view", "esitefolder:sites:view"];
    const matrix = {
      fields: {
        esf_site: { "nav:/esitefolder/sites": "hide" as const },
      },
    };
    expect(esitefolderNavTargetHidden(matrix, "/esitefolder/sites")).toBe(true);
    expect(esitefolderNavTargetHidden(matrix, "/esitefolder/sites/abc")).toBe(true);
    expect(esitefolderPreviewAllowsPath(granted, matrix, "/esitefolder/sites")).toBe(false);
    expect(esitefolderPreviewAllowsPath(granted, matrix, "/esitefolder")).toBe(true);
    expect(esitefolderPreviewAllowsPath(granted, matrix, "/e-approval")).toBe(true);
  });

  it("treats a site record as Sites and the directory home as Overview", () => {
    expect(esitefolderNavTargetForPath("/esitefolder/sites/abc")?.label).toBe("Sites");
    expect(esitefolderNavTargetForPath("/esitefolder")?.label).toBe("Overview");
  });

  it("keeps the eSiteFolder group when Sites is hidden", () => {
    const groups = filterNavGroupsForESiteFolderPreview(
      [
        {
          group: "Operations",
          items: [
            {
              title: "eSiteFolder",
              href: "/esitefolder",
              items: [
                { title: "Overview", href: "/esitefolder" },
                { title: "Sites", href: "/esitefolder/sites" },
              ],
            },
          ],
        },
      ],
      (href) => href !== "/esitefolder/sites",
    );
    expect(groups[0]?.items[0]?.items?.map((item) => item.href)).toEqual(["/esitefolder"]);
  });

  it("lets a viewer open pages and keeps remove with manage", () => {
    const viewer = ["dashboard:view", "esitefolder:register:view", "esitefolder:sites:view"];
    const manager = [...viewer, "esitefolder:sites:manage"];
    expect(esitefolderRoleCan(viewer, "view")).toBe(true);
    expect(esitefolderRoleCan(viewer, "export")).toBe(true);
    expect(esitefolderRoleCan(viewer, "create")).toBe(false);
    expect(esitefolderRoleCan(viewer, "edit")).toBe(false);
    expect(esitefolderRoleCan(viewer, "delete")).toBe(false);
    expect(esitefolderRoleCan(viewer, "import")).toBe(false);
    expect(esitefolderRoleCan(manager, "delete")).toBe(true);
    expect(esitefolderRoleCan(manager, "edit")).toBe(true);
    expect(esitefolderPreviewAllowsPath(viewer, undefined, "/esitefolder")).toBe(true);
    expect(esitefolderPreviewAllowsPath(viewer, undefined, "/esitefolder/sites")).toBe(true);
    expect(esitefolderPreviewAllowsPath(viewer, undefined, "/esitefolder/register")).toBe(false);
    expect(esitefolderPreviewAllowsPath(viewer, undefined, "/esitefolder/reports")).toBe(true);
    expect(esitefolderPreviewAllowsPath(manager, undefined, "/esitefolder/register")).toBe(true);
    expect(esitefolderNavTargetForPath("/esitefolder/reports")?.label).toBe("Reports");
    expect(esitefolderNavTargetForPath("/esitefolder/register")?.label).toBe("Documents");
    expect(esitefolderPreviewAllowsPath(["dashboard:view"], undefined, "/esitefolder")).toBe(false);
  });

  it("refuses Sites when the role cannot view sites", () => {
    expect(esitefolderPreviewAllowsPath(["esitefolder:register:view"], undefined, "/esitefolder/sites")).toBe(false);
    expect(esitefolderPreviewAllowsPath(["esitefolder:register:view"], undefined, "/esitefolder/reports")).toBe(false);
    expect(esitefolderPreviewAllowsPath(["esitefolder:register:view"], undefined, "/esitefolder")).toBe(true);
  });
});

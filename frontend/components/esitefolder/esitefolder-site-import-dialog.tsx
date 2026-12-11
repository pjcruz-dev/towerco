"use client";

import { useQueryClient } from "@tanstack/react-query";
import { ArrowRight, Check, Download, Upload } from "lucide-react";
import { useState } from "react";

import { ESiteFolderUploadMeter } from "@/components/esitefolder/esitefolder-upload-progress";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogBody,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Textarea } from "@/components/ui/textarea";
import { getErrorMessage } from "@/lib/api/error";
import {
  importESiteFolderSites,
  planESiteFolderSiteImport,
  type ESiteFolderSiteImportRow,
} from "@/lib/api/modules/esitefolder-api";
import { downloadSiteImportTemplate, parseSiteImport, type SiteImportRow } from "@/lib/esitefolder/site-import";

const IMPORT_CHUNK = 20;
const PLAN_CHUNK = 500;

type Step = "upload" | "preview" | "done";

function siteDetail(row: ESiteFolderSiteImportRow): string {
  return [row.tco_site_id, row.search_ring, row.region, row.mno, row.territory, row.city, row.site_type, row.status]
    .filter((part): part is string => typeof part === "string" && part.trim() !== "")
    .join(" · ");
}

export function ESiteFolderSiteImportDialog({
  open,
  onOpenChange,
  onImported,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  onImported: () => void;
}) {
  const queryClient = useQueryClient();
  const [step, setStep] = useState<Step>("upload");
  const [text, setText] = useState("");
  const [rows, setRows] = useState<ESiteFolderSiteImportRow[]>([]);
  const [busy, setBusy] = useState(false);
  const [progress, setProgress] = useState<{ done: number; total: number } | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [created, setCreated] = useState(0);
  const [updated, setUpdated] = useState(0);
  const [skipped, setSkipped] = useState<{ anchor_site_id: string; reason: string }[]>([]);
  const [wasOpen, setWasOpen] = useState(false);
  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) {
      setStep("upload");
      setText("");
      setRows([]);
      setBusy(false);
      setProgress(null);
      setError(null);
      setCreated(0);
      setUpdated(0);
      setSkipped([]);
    }
  }

  const parsed = parseSiteImport(text);
  const ready = rows.filter((row) => row.ready);
  const adding = ready.filter((row) => row.action !== "update");
  const updating = ready.filter((row) => row.action === "update");
  const leftOut = rows.filter((row) => !row.ready);

  async function onMatch() {
    if (parsed.length === 0) {
      setError("Add at least one Site ID.");
      return;
    }
    setBusy(true);
    setError(null);
    const matched: ESiteFolderSiteImportRow[] = [];
    const seen = new Set<string>();
    try {
      for (let index = 0; index < parsed.length; index += PLAN_CHUNK) {
        setProgress({ done: index, total: parsed.length });
        const planned = await planESiteFolderSiteImport(parsed.slice(index, index + PLAN_CHUNK));
        for (const row of planned) {
          const key = row.anchor_site_id.toUpperCase();
          if (row.ready && seen.has(key)) {
            matched.push({
              ...row,
              ready: false,
              reason: "This Site ID is repeated in the list.",
            });
            continue;
          }
          if (row.ready) seen.add(key);
          matched.push(row);
        }
      }
      setRows(matched);
      setStep("preview");
    } catch (matchError) {
      setError(getErrorMessage(matchError));
    } finally {
      setBusy(false);
      setProgress(null);
    }
  }

  async function onImport() {
    const pending: SiteImportRow[] = ready.map((row) => ({
      anchor_site_id: row.anchor_site_id,
      tco_site_id: row.tco_site_id ?? null,
      search_ring: row.search_ring ?? null,
      region: row.region ?? null,
      mno: row.mno ?? null,
      territory: row.territory ?? null,
      city: row.city ?? null,
      site_type: row.site_type ?? null,
      status: row.status ?? null,
    }));
    if (pending.length === 0) return;
    setBusy(true);
    setError(null);
    let added = 0;
    let changed = 0;
    const skippedRows: { anchor_site_id: string; reason: string }[] = [];
    try {
      for (let index = 0; index < pending.length; index += IMPORT_CHUNK) {
        const chunk = pending.slice(index, index + IMPORT_CHUNK);
        setProgress({ done: index, total: pending.length });
        const result = await importESiteFolderSites({ sites: chunk });
        added += result.created;
        changed += result.updated;
        skippedRows.push(...result.skipped);
      }
      setCreated(added);
      setUpdated(changed);
      setSkipped(skippedRows);
      setStep("done");
      if (added + changed > 0) {
        await queryClient.invalidateQueries({ queryKey: ["esitefolder"] });
        onImported();
      }
    } catch {
      if (added + changed > 0) {
        setCreated(added);
        setUpdated(changed);
        setSkipped(skippedRows);
        setStep("done");
        setError("The import stopped early. Site IDs already saved stay in the directory. Import again to finish the rest.");
        await queryClient.invalidateQueries({ queryKey: ["esitefolder"] });
        onImported();
      } else {
        setError("The import did not finish. Nothing was confirmed. Try again.");
      }
    } finally {
      setBusy(false);
      setProgress(null);
    }
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="w-[min(calc(100vw-2rem),640px)]" showCloseButton>
        <DialogHeader className="pr-12">
          <DialogTitle className="flex items-center gap-2">
            <Upload className="size-4 text-muted-foreground" />
            {step === "upload" && "Import sites"}
            {step === "preview" && "Step 2: Validation preview"}
            {step === "done" && "Import complete"}
          </DialogTitle>
          <DialogDescription>
            {step === "upload"
              ? "Bring the directory in before any documents. Site ID is required. TCO, MNO, and the other columns are saved when the cell has a value."
              : step === "preview"
                ? "Nothing has been written yet. Site ID is the key. A Site ID already in the directory is updated. A new Site ID is added. A blank cell on an existing site keeps the current value."
                : "Summary of the sites that were added or updated."}
          </DialogDescription>
        </DialogHeader>

        <DialogBody className="space-y-4">
          {step === "upload" ? (
            <>
              <div className="rounded-lg border border-border bg-muted/40 px-3 py-2.5 text-sm text-muted-foreground">
                Step 1: Download the template and fill Site ID, TCO, Search ring, Region, MNO, Territory, City, Site type, and Status.
                Region is NCR, NLZ, SLZ, VIS, or MIN. MNO is GLOBE, SMART, or DITO. Site type is Greenfield, Rooftop, Small cell, Macro, GBT, RTT, or SC.
                Status is RFI, WIP, KIV, or Not Doable. A blank Status is saved as WIP.
                A blank column stays blank. You can still paste one Site ID per line, for example <span className="font-medium text-foreground">M1053</span>.
              </div>
              <div className="space-y-1.5">
                <div className="flex items-center justify-between gap-2">
                  <label className="text-xs font-medium text-muted-foreground" htmlFor="esf-import-file">
                    CSV or text file
                  </label>
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="gap-1.5"
                    onClick={downloadSiteImportTemplate}
                  >
                    <Download className="size-3.5" />
                    Download template
                  </Button>
                </div>
                <Input
                  id="esf-import-file"
                  type="file"
                  accept=".csv,.txt,text/csv,text/plain"
                  className="h-10 cursor-pointer"
                  disabled={busy}
                  onChange={(event) => {
                    const file = event.target.files?.[0];
                    if (!file) return;
                    void file.text().then((contents) => {
                      setText(contents);
                      setError(null);
                    });
                  }}
                />
              </div>
              <div className="space-y-1.5">
                <label className="text-xs font-medium text-muted-foreground" htmlFor="esf-import-paste">
                  Or paste sites
                </label>
                <Textarea
                  id="esf-import-paste"
                  value={text}
                  disabled={busy}
                  placeholder={"M1053\nM1054"}
                  onChange={(event) => {
                    setText(event.target.value);
                    setError(null);
                  }}
                />
                {parsed.length > 0 ? (
                  <p className="text-xs text-muted-foreground">
                    {parsed.length} site{parsed.length === 1 ? "" : "s"}
                  </p>
                ) : null}
              </div>
            </>
          ) : null}

          {step === "preview" ? (
            <div className="space-y-3">
              <div className="rounded-lg border border-border bg-muted/40 px-3 py-2.5 text-sm text-foreground">
                {previewSummary(adding.length, updating.length, leftOut.length)}
              </div>
              <div className="grid grid-cols-3 gap-2">
                <Stat label="Ready to add" value={adding.length} />
                <Stat label="Ready to update" value={updating.length} />
                <Stat label="Left out" value={leftOut.length} />
              </div>
              {leftOut.length > 0 ? (
                <div className="max-h-48 overflow-y-auto rounded-lg border border-border">
                  <ul className="divide-y divide-border text-sm">
                    {leftOut.slice(0, 40).map((row) => {
                      const index = parsed.findIndex(
                        (source) => source.anchor_site_id.toUpperCase() === row.anchor_site_id.toUpperCase(),
                      );
                      const rowNumber = index >= 0 ? index + 2 : null;
                      return (
                        <li key={`${row.anchor_site_id}-${row.reason}`} className="px-3 py-2">
                          <span className="font-medium text-destructive">
                            {rowNumber === null ? row.anchor_site_id : `Row ${rowNumber}`}
                            :
                          </span>{" "}
                          <span className="text-muted-foreground">
                            {row.anchor_site_id}. {row.reason}
                          </span>
                        </li>
                      );
                    })}
                  </ul>
                </div>
              ) : ready.some((row) => siteDetail(row) !== "") ? (
                <div className="max-h-48 overflow-y-auto rounded-lg border border-border">
                  <ul className="divide-y divide-border text-sm">
                    {ready.slice(0, 40).map((row) => (
                      <li key={row.anchor_site_id} className="px-3 py-2">
                        <span className="font-medium text-foreground">{row.anchor_site_id}</span>
                        <span className="text-muted-foreground"> · {siteDetail(row)}</span>
                      </li>
                    ))}
                  </ul>
                </div>
              ) : (
                <p className="text-sm text-muted-foreground">
                  {ready.length} site{ready.length === 1 ? "" : "s"} matched.
                </p>
              )}
            </div>
          ) : null}

          {step === "done" ? (
            <div className="space-y-3">
              <div className="grid grid-cols-3 gap-2">
                <Stat label="Added" value={created} />
                <Stat label="Updated" value={updated} />
                <Stat label="Left out" value={skipped.length} />
              </div>
              {skipped.length > 0 ? (
                <div className="max-h-40 overflow-y-auto rounded-lg border border-border">
                  <ul className="divide-y divide-border text-sm">
                    {skipped.slice(0, 40).map((item) => (
                      <li key={`${item.anchor_site_id}-${item.reason}`} className="px-3 py-2">
                        <span className="font-medium text-foreground">{item.anchor_site_id}:</span>{" "}
                        <span className="text-muted-foreground">{item.reason}</span>
                      </li>
                    ))}
                  </ul>
                </div>
              ) : null}
            </div>
          ) : null}

          {progress ? (
            <ESiteFolderUploadMeter
              percent={(progress.done / progress.total) * 100}
              label={`${step === "upload" ? "Matching" : "Saving"} ${Math.min(progress.done + 1, progress.total)} of ${progress.total}`}
            />
          ) : null}
          {error ? <p className="text-sm text-destructive">{error}</p> : null}
        </DialogBody>

        <DialogFooter>
          {step === "upload" ? (
            <>
              <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                Cancel
              </Button>
              <Button type="button" disabled={busy || parsed.length === 0} className="gap-1.5" onClick={() => void onMatch()}>
                {busy ? "Validating…" : "Validate import"}
                <ArrowRight className="size-3.5" />
              </Button>
            </>
          ) : null}
          {step === "preview" ? (
            <>
              <Button type="button" variant="outline" disabled={busy} onClick={() => setStep("upload")}>
                Back
              </Button>
              <Button type="button" disabled={busy || ready.length === 0} className="gap-1.5" onClick={() => void onImport()}>
                <Check className="size-3.5" />
                {busy ? "Importing…" : importButtonLabel(adding.length, updating.length, leftOut.length)}
              </Button>
            </>
          ) : null}
          {step === "done" ? (
            <Button type="button" onClick={() => onOpenChange(false)}>
              Close
            </Button>
          ) : null}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function previewSummary(adding: number, updating: number, leftOut: number): string {
  const parts: string[] = [];
  if (updating > 0) {
    parts.push(`${updating} Site ID${updating === 1 ? "" : "s"} will be updated`);
  }
  if (adding > 0) {
    parts.push(`${adding} Site ID${adding === 1 ? "" : "s"} will be added`);
  }
  if (leftOut > 0) {
    parts.push(`${leftOut} Site ID${leftOut === 1 ? "" : "s"} will be left out`);
  }
  if (parts.length === 0) return "No Site IDs to import.";
  return `${parts.join(". ")}.`;
}

function importButtonLabel(adding: number, updating: number, leftOut: number): string {
  if (updating > 0 && adding === 0) return "Update sites";
  if (leftOut === 0 && updating === 0) return "Start import";
  return "Import ready sites";
}

function Stat({ label, value }: { label: string; value: number }) {
  return (
    <div className="rounded-lg border border-border bg-card px-3 py-2">
      <p className="text-xs text-muted-foreground">{label}</p>
      <p className="mt-1 text-lg font-semibold tabular-nums text-foreground">{value}</p>
    </div>
  );
}

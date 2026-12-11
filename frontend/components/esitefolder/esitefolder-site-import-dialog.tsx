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

const SITE_ID_HEADERS = new Set([
  "site id",
  "site_id",
  "siteid",
  "anchor site id",
  "anchor_site_id",
]);

const IMPORT_CHUNK = 20;
const PLAN_CHUNK = 500;

type Step = "upload" | "preview" | "done";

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

const SITE_IMPORT_TEMPLATE_CSV = "\uFEFFSite ID\r\n";

export function downloadSiteImportTemplate() {
  const blob = new Blob([SITE_IMPORT_TEMPLATE_CSV], { type: "text/csv;charset=utf-8" });
  const url = URL.createObjectURL(blob);
  const link = document.createElement("a");
  link.href = url;
  link.download = "esitefolder-site-ids-template.csv";
  link.click();
  URL.revokeObjectURL(url);
}

export function parseSiteIdList(text: string): string[] {
  const lines = text.split(/\r?\n/).map((line) => line.trim()).filter((line) => line !== "");
  if (lines.length === 0) return [];
  const rows = lines.map(splitCsvLine);
  const header = (rows[0] ?? []).map((cell) => cell.toLowerCase());
  const headerIndex = header.findIndex((cell) => SITE_ID_HEADERS.has(cell));
  const start = headerIndex >= 0 ? 1 : 0;
  const column = headerIndex >= 0 ? headerIndex : 0;
  const ids: string[] = [];
  for (let index = start; index < rows.length; index += 1) {
    const cell = (rows[index]?.[column] ?? "").trim();
    if (cell !== "") ids.push(cell);
  }
  return ids;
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
      setSkipped([]);
    }
  }

  const ids = parseSiteIdList(text);
  const ready = rows.filter((row) => row.ready);
  const leftOut = rows.filter((row) => !row.ready);

  async function onMatch() {
    if (ids.length === 0) {
      setError("Add at least one Site ID.");
      return;
    }
    setBusy(true);
    setError(null);
    const matched: ESiteFolderSiteImportRow[] = [];
    const seen = new Set<string>();
    try {
      for (let index = 0; index < ids.length; index += PLAN_CHUNK) {
        setProgress({ done: index, total: ids.length });
        const planned = await planESiteFolderSiteImport(ids.slice(index, index + PLAN_CHUNK));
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
    const pending = ready.map((row) => row.anchor_site_id);
    if (pending.length === 0) return;
    setBusy(true);
    setError(null);
    let saved = 0;
    const skippedRows: { anchor_site_id: string; reason: string }[] = [];
    try {
      for (let index = 0; index < pending.length; index += IMPORT_CHUNK) {
        const chunk = pending.slice(index, index + IMPORT_CHUNK);
        setProgress({ done: index, total: pending.length });
        const result = await importESiteFolderSites({ anchor_site_ids: chunk });
        saved += result.created;
        skippedRows.push(...result.skipped);
      }
      setCreated(saved);
      setSkipped(skippedRows);
      setStep("done");
      if (saved > 0) {
        await queryClient.invalidateQueries({ queryKey: ["esitefolder"] });
        onImported();
      }
    } catch {
      if (saved > 0) {
        setCreated(saved);
        setSkipped(skippedRows);
        setStep("done");
        setError("The import stopped early. Site IDs already added stay in the directory. Import again to add the rest.");
        await queryClient.invalidateQueries({ queryKey: ["esitefolder"] });
        onImported();
      } else {
        setError("The import did not finish. No new Site IDs were confirmed. Try Import ready Site IDs again.");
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
            {step === "upload" && "Import Site IDs"}
            {step === "preview" && "Step 2: Validation preview"}
            {step === "done" && "Import complete"}
          </DialogTitle>
          <DialogDescription>
            {step === "upload"
              ? "Bring the directory in before any documents. The list is Site IDs only."
              : step === "preview"
                ? "Nothing has been written yet. IDs already in the directory are left out."
                : "Summary of the Site IDs that were added."}
          </DialogDescription>
        </DialogHeader>

        <DialogBody className="space-y-4">
          {step === "upload" ? (
            <>
              <div className="rounded-lg border border-border bg-muted/40 px-3 py-2.5 text-sm text-muted-foreground">
                Step 1: One Site ID per line, for example <span className="font-medium text-foreground">M1053</span>.
                A spreadsheet can use a column named Site ID. Documents are uploaded after the sites are in the directory.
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
                  Or paste Site IDs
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
                {ids.length > 0 ? (
                  <p className="text-xs text-muted-foreground">
                    {ids.length} Site ID{ids.length === 1 ? "" : "s"}
                  </p>
                ) : null}
              </div>
            </>
          ) : null}

          {step === "preview" ? (
            <div className="space-y-3">
              <div className="rounded-lg border border-border bg-muted/40 px-3 py-2.5 text-sm text-foreground">
                {leftOut.length > 0
                  ? `${leftOut.length} Site ID${leftOut.length === 1 ? "" : "s"} will be left out. The rest can be added.`
                  : "Every Site ID can be added."}
              </div>
              <div className="grid gap-2 sm:grid-cols-2">
                <Stat label="Ready to add" value={ready.length} />
                <Stat label="Left out" value={leftOut.length} />
              </div>
              {leftOut.length > 0 ? (
                <div className="max-h-48 overflow-y-auto rounded-lg border border-border">
                  <ul className="divide-y divide-border text-sm">
                    {leftOut.slice(0, 40).map((row) => (
                      <li key={`${row.anchor_site_id}-${row.reason}`} className="px-3 py-2">
                        <span className="font-medium text-foreground">{row.anchor_site_id}:</span>{" "}
                        <span className="text-muted-foreground">{row.reason}</span>
                      </li>
                    ))}
                  </ul>
                </div>
              ) : (
                <p className="text-sm text-muted-foreground">
                  {ready.length} Site ID{ready.length === 1 ? "" : "s"} matched.
                </p>
              )}
            </div>
          ) : null}

          {step === "done" ? (
            <div className="space-y-3">
              <div className="grid gap-2 sm:grid-cols-2">
                <Stat label="Added" value={created} />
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
              label={`${step === "upload" ? "Matching" : "Adding"} ${Math.min(progress.done + 1, progress.total)} of ${progress.total}`}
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
              <Button type="button" disabled={busy || ids.length === 0} className="gap-1.5" onClick={() => void onMatch()}>
                {busy ? "Matching…" : "Match Site IDs"}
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
                {busy ? "Importing…" : leftOut.length > 0 ? "Import ready Site IDs" : "Start import"}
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

function Stat({ label, value }: { label: string; value: number }) {
  return (
    <div className="rounded-lg border border-border bg-card px-3 py-2">
      <p className="text-xs text-muted-foreground">{label}</p>
      <p className="mt-1 text-lg font-semibold tabular-nums text-foreground">{value}</p>
    </div>
  );
}

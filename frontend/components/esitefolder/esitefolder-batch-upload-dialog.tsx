"use client";

import { useQueryClient } from "@tanstack/react-query";
import { ArrowRight, Check, Upload } from "lucide-react";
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
import { Select } from "@/components/ui/select";
import { getErrorMessage } from "@/lib/api/error";
import {
  completeESiteFolderUpload,
  createESiteFolderUpload,
  planESiteFolderUpload,
  sendESiteFolderPresignedUpload,
  storeESiteFolderUpload,
  type ESiteFolderUploadPlanRow,
} from "@/lib/api/modules/esitefolder-api";

const MILESTONES = [
  { value: "1", label: "01 Endorsement & Planning" },
  { value: "2", label: "02 Site Acquisition (SAQ)" },
  { value: "3", label: "03 Pre-construction (Engineering & Design)" },
  { value: "4", label: "04 Permitting" },
  { value: "5", label: "05 Construction & Implementation" },
  { value: "6", label: "06 RFTI, Site License, Billing & Handover" },
  { value: "7", label: "07 Project Governance & Contract Controls (Events)" },
] as const;

type Step = "upload" | "preview" | "done";

type PlannedFile = {
  file: File;
  plan: ESiteFolderUploadPlanRow;
  state: "pending" | "stored" | "failed";
  detail: string | null;
};

function isPdf(file: File): boolean {
  return file.type === "application/pdf" || file.name.toLowerCase().endsWith(".pdf");
}

export function ESiteFolderBatchUploadDialog({
  open,
  onOpenChange,
  onUploaded,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  onUploaded: () => void;
}) {
  const queryClient = useQueryClient();
  const [step, setStep] = useState<Step>("upload");
  const [milestone, setMilestone] = useState("");
  const [files, setFiles] = useState<File[]>([]);
  const [rows, setRows] = useState<PlannedFile[]>([]);
  const [busy, setBusy] = useState(false);
  const [progress, setProgress] = useState<{ done: number; total: number; filePercent: number; name: string } | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [stored, setStored] = useState(0);
  const [failed, setFailed] = useState<{ name: string; message: string }[]>([]);
  const [wasOpen, setWasOpen] = useState(false);
  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) {
      setStep("upload");
      setMilestone("");
      setFiles([]);
      setRows([]);
      setBusy(false);
      setProgress(null);
      setError(null);
      setStored(0);
      setFailed([]);
    }
  }

  const pdfs = files.filter(isPdf);
  const ready = rows.filter((row) => row.plan.ready);
  const leftOut = rows.filter((row) => !row.plan.ready);

  async function onMatch() {
    if (pdfs.length === 0) {
      setError("Select at least one PDF.");
      return;
    }
    if (pdfs.length > 2000) {
      setError("Choose 2,000 PDFs or fewer in one drop.");
      return;
    }
    setBusy(true);
    setError(null);
    try {
      const planned = await planESiteFolderUpload({
        milestone: milestone === "" ? null : Number(milestone),
        files: pdfs.map((file) => ({ name: file.name })),
      });
      setRows(pdfs.map((file, index) => ({
        file,
        plan: planned[index] ?? {
          name: file.name,
          ready: false,
          reason: "The file was not matched.",
          site_id: null,
          anchor_site_id: null,
          code: null,
          sub_code: null,
          milestone: null,
          document: null,
        },
        state: "pending",
        detail: null,
      })));
      setStep("preview");
    } catch (matchError) {
      setError(getErrorMessage(matchError));
    } finally {
      setBusy(false);
    }
  }

  async function onStore() {
    const pending = rows.filter((row) => row.plan.ready && row.plan.site_id && row.plan.code);
    if (pending.length === 0) return;
    setBusy(true);
    setError(null);
    const problems: { name: string; message: string }[] = [];
    let saved = 0;
    try {
      for (let index = 0; index < pending.length; index += 1) {
        const row = pending[index];
        if (!row) continue;
        setProgress({ done: index, total: pending.length, filePercent: 0, name: row.file.name });
        try {
          const opened = await createESiteFolderUpload({
            site_id: row.plan.site_id,
            code: row.plan.code ?? "",
            sub_code: row.plan.sub_code,
            size_bytes: row.file.size,
          });
          const onFileProgress = (filePercent: number) => {
            setProgress({ done: index, total: pending.length, filePercent, name: row.file.name });
          };
          if (opened.mode === "presigned" && opened.upload) {
            await sendESiteFolderPresignedUpload(opened.upload, row.file, onFileProgress);
            await completeESiteFolderUpload(opened.token);
          } else {
            await storeESiteFolderUpload(opened.token, row.file, onFileProgress);
          }
          saved += 1;
        } catch (storeError) {
          problems.push({ name: row.file.name, message: getErrorMessage(storeError) });
        }
      }
      setStored(saved);
      setFailed(problems);
      setStep("done");
      if (saved > 0) {
        await queryClient.invalidateQueries({ queryKey: ["esitefolder"] });
        onUploaded();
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
            {step === "upload" && "Upload site documents"}
            {step === "preview" && "Step 2: Validation preview"}
            {step === "done" && "Upload complete"}
          </DialogTitle>
          <DialogDescription>
            {step === "upload"
              ? "One drop can cover many sites. The file name says which site and which document."
              : step === "preview"
                ? "Nothing has been written yet. Files that do not match a site and a milestone are left out."
                : "Summary of the PDFs that were stored."}
          </DialogDescription>
        </DialogHeader>

        <DialogBody className="space-y-4">
          {step === "upload" ? (
            <>
              <div className="rounded-lg border border-border bg-muted/40 px-3 py-2.5 text-sm text-muted-foreground">
                Step 1: Name each PDF <span className="font-medium text-foreground">SITE-01_D08.pdf</span> or{" "}
                <span className="font-medium text-foreground">SITE-01_D08_X-X-X.pdf</span>.
                SITE-01 is the anchor site ID. D08 is the document code. Anything after the code is ignored.
                The stored file is named <span className="font-medium text-foreground">SITE-01_D08_YYYYMMDD_v01.pdf</span>.
                The register already places D08 in milestone 02, so the file is filed there.
                A document with a sub-code is named SITE-01_D26-TITLE.pdf or SITE-01_D26-TITLE_X-X-X.pdf.
              </div>
              <div className="space-y-1.5">
                <label className="text-xs font-medium text-muted-foreground" htmlFor="esf-upload-milestone">
                  Milestone
                </label>
                <Select
                  id="esf-upload-milestone"
                  className="h-10 w-full rounded-md border border-border bg-background px-2 text-sm"
                  value={milestone}
                  disabled={busy}
                  onChange={(event) => setMilestone(event.target.value)}
                >
                  <option value="">All milestones</option>
                  {MILESTONES.map((item) => (
                    <option key={item.value} value={item.value}>{item.label}</option>
                  ))}
                </Select>
                <p className="text-xs text-muted-foreground">
                  A chosen milestone leaves out files whose code belongs to another stage.
                </p>
              </div>
              <div className="space-y-1.5">
                <label className="text-xs font-medium text-muted-foreground" htmlFor="esf-upload-files">
                  PDF files
                </label>
                <Input
                  id="esf-upload-files"
                  type="file"
                  accept="application/pdf,.pdf"
                  multiple
                  className="h-10 cursor-pointer"
                  disabled={busy}
                  onChange={(event) => {
                    setFiles(Array.from(event.target.files ?? []));
                    setError(null);
                  }}
                />
                {files.length > 0 ? (
                  <p className="text-xs text-muted-foreground">
                    {pdfs.length} PDF{pdfs.length === 1 ? "" : "s"}
                    {files.length - pdfs.length > 0 ? `, ${files.length - pdfs.length} other file${files.length - pdfs.length === 1 ? "" : "s"} skipped` : ""}
                  </p>
                ) : null}
              </div>
              <div className="space-y-1.5">
                <label className="text-xs font-medium text-muted-foreground" htmlFor="esf-upload-folder">
                  Or a folder of those PDFs
                </label>
                <Input
                  id="esf-upload-folder"
                  type="file"
                  accept="application/pdf,.pdf"
                  multiple
                  className="h-10 cursor-pointer"
                  disabled={busy}
                  {...{ webkitdirectory: "", directory: "" }}
                  onChange={(event) => {
                    setFiles(Array.from(event.target.files ?? []));
                    setError(null);
                  }}
                />
              </div>
            </>
          ) : null}

          {step === "preview" ? (
            <div className="space-y-3">
              <div className="rounded-lg border border-border bg-muted/40 px-3 py-2.5 text-sm text-foreground">
                {leftOut.length > 0
                  ? `${leftOut.length} file${leftOut.length === 1 ? "" : "s"} will be left out. The other files can be stored.`
                  : "Every file matches a site and a document."}
              </div>
              <div className="grid gap-2 sm:grid-cols-2">
                <Stat label="Ready to store" value={ready.length} />
                <Stat label="Left out" value={leftOut.length} />
              </div>
              {leftOut.length > 0 ? (
                <div className="max-h-48 overflow-y-auto rounded-lg border border-border">
                  <ul className="divide-y divide-border text-sm">
                    {leftOut.slice(0, 40).map((row) => (
                      <li key={row.file.name} className="px-3 py-2">
                        <span className="font-medium text-foreground">{row.file.name}:</span>{" "}
                        <span className="text-muted-foreground">{row.plan.reason}</span>
                      </li>
                    ))}
                  </ul>
                </div>
              ) : (
                <p className="text-sm text-muted-foreground">
                  {ready.length} file{ready.length === 1 ? "" : "s"} matched.
                </p>
              )}
            </div>
          ) : null}

          {step === "done" ? (
            <div className="space-y-3">
              <div className="grid gap-2 sm:grid-cols-2">
                <Stat label="Stored" value={stored} />
                <Stat label="Failed" value={failed.length} />
              </div>
              {failed.length > 0 ? (
                <div className="max-h-40 overflow-y-auto rounded-lg border border-border">
                  <ul className="divide-y divide-border text-sm">
                    {failed.slice(0, 40).map((item) => (
                      <li key={`${item.name}-${item.message}`} className="px-3 py-2">
                        <span className="font-medium text-foreground">{item.name}:</span>{" "}
                        <span className="text-muted-foreground">{item.message}</span>
                      </li>
                    ))}
                  </ul>
                </div>
              ) : null}
            </div>
          ) : null}

          {progress ? (
            <ESiteFolderUploadMeter
              percent={((progress.done + progress.filePercent / 100) / progress.total) * 100}
              label={`Storing ${Math.min(progress.done + 1, progress.total)} of ${progress.total}`}
              detail={progress.name}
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
              <Button type="button" disabled={busy || pdfs.length === 0} className="gap-1.5" onClick={() => void onMatch()}>
                {busy ? "Matching…" : "Match files"}
                <ArrowRight className="size-3.5" />
              </Button>
            </>
          ) : null}
          {step === "preview" ? (
            <>
              <Button type="button" variant="outline" disabled={busy} onClick={() => setStep("upload")}>
                Back
              </Button>
              <Button
                type="button"
                disabled={busy || ready.length === 0}
                className="gap-1.5"
                onClick={() => void onStore()}
              >
                <Check className="size-3.5" />
                {busy ? "Storing…" : leftOut.length > 0 ? "Store ready files" : "Start upload"}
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

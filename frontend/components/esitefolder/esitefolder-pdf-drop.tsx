"use client";

import { useId, useRef, useState } from "react";

import { ESiteFolderPercentRing } from "@/components/esitefolder/esitefolder-upload-progress";
import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";

function isPdf(file: File): boolean {
  return file.type === "application/pdf" || file.name.toLowerCase().endsWith(".pdf");
}

export function ESiteFolderPdfDrop({
  file,
  onFile,
  disabled = false,
  compact = false,
  progress = null,
}: {
  file: File | null;
  onFile: (file: File | null) => void;
  disabled?: boolean;
  compact?: boolean;
  progress?: number | null;
}) {
  const inputId = useId();
  const hintId = useId();
  const inputRef = useRef<HTMLInputElement>(null);
  const [over, setOver] = useState(false);
  const [reject, setReject] = useState<string | null>(null);

  function take(next: File | undefined) {
    if (disabled) return;
    if (!next || !isPdf(next)) {
      setReject("Only a PDF can be filed.");
      onFile(null);
      return;
    }
    setReject(null);
    onFile(next);
  }

  return (
    <div
      data-esf-drop
      role="group"
      aria-labelledby={hintId}
      className={cn(
        "relative flex flex-col items-center justify-center gap-2 rounded-lg border border-dashed text-center",
        compact ? "min-h-16 px-3 py-3" : "min-h-28 px-4 py-5",
        over ? "border-primary bg-muted" : "border-border bg-background",
        disabled ? "opacity-60" : "",
      )}
      onDragEnter={(event) => {
        event.preventDefault();
        if (!disabled) setOver(true);
      }}
      onDragOver={(event) => {
        event.preventDefault();
        if (!disabled) setOver(true);
      }}
      onDragLeave={(event) => {
        event.preventDefault();
        if (event.currentTarget.contains(event.relatedTarget as Node | null)) return;
        setOver(false);
      }}
      onDrop={(event) => {
        event.preventDefault();
        setOver(false);
        take(event.dataTransfer.files?.[0]);
      }}
    >
      {progress != null ? (
        <div className="absolute inset-0 z-10 flex flex-col items-center justify-center gap-1 rounded-lg bg-background/85">
          <ESiteFolderPercentRing percent={progress} />
          <p className="text-xs font-medium text-foreground">Uploading…</p>
        </div>
      ) : null}
      <p id={hintId} className="text-sm font-medium text-foreground">
        {over ? "Release to add the PDF" : "Drop a PDF here"}
      </p>
      {file ? (
        <p className="max-w-full truncate text-xs text-foreground">{file.name}</p>
      ) : (
        <p className="text-xs text-muted-foreground">Drop the PDF onto this box.</p>
      )}
      {reject ? (
        <p className="text-xs text-destructive" role="alert">
          {reject}
        </p>
      ) : null}
      <input
        ref={inputRef}
        id={inputId}
        type="file"
        accept="application/pdf,.pdf"
        className="sr-only"
        disabled={disabled}
        onChange={(event) => {
          take(event.target.files?.[0]);
          event.target.value = "";
        }}
      />
      <Button
        type="button"
        variant="outline"
        size="sm"
        disabled={disabled}
        onClick={() => inputRef.current?.click()}
      >
        Browse
      </Button>
    </div>
  );
}

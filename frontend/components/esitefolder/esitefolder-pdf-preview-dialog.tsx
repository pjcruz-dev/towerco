"use client";

import axios from "axios";
import { useEffect, useState } from "react";

import {
  Dialog,
  DialogBody,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { getErrorMessage } from "@/lib/api/error";
import { fetchESiteFolderFileBlob } from "@/lib/api/modules/esitefolder-api";
import { pdfObjectUrlForPreview } from "@/lib/browser/safari";

async function previewError(error: unknown): Promise<string> {
  if (axios.isAxiosError(error) && error.response?.data instanceof Blob) {
    try {
      const text = await error.response.data.text();
      const json = JSON.parse(text) as { message?: string; errors?: Record<string, string[]> };
      const first = json.errors ? Object.values(json.errors).flat()[0] : undefined;
      if (typeof first === "string" && first !== "") return first;
      if (json.message) return json.message;
    } catch {
      // The body was not JSON.
    }
  }
  return getErrorMessage(error);
}

function PreviewFrame({ file }: { file: { id: string; name: string } }) {
  const [url, setUrl] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    let active = true;
    let objectUrl: string | null = null;

    void fetchESiteFolderFileBlob(file.id)
      .then((blob) => {
        const next = URL.createObjectURL(blob.type === "application/pdf" ? blob : new Blob([blob], { type: "application/pdf" }));
        if (!active) {
          URL.revokeObjectURL(next);
          return;
        }
        objectUrl = next;
        setUrl(next);
      })
      .catch((reason: unknown) => {
        void previewError(reason).then((message) => {
          if (active) setError(message);
        });
      });

    return () => {
      active = false;
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    };
  }, [file.id]);

  if (error) {
    return <p className="text-sm text-destructive" role="alert">{error}</p>;
  }
  if (!url) {
    return <p className="text-sm text-muted-foreground">Loading preview</p>;
  }
  return (
    <iframe
      title={file.name}
      src={pdfObjectUrlForPreview(url)}
      className="h-[min(70vh,40rem)] w-full rounded-lg border border-border bg-card"
    />
  );
}

export function ESiteFolderPdfPreviewDialog({
  file,
  onClose,
}: {
  file: { id: string; name: string } | null;
  onClose: () => void;
}) {
  return (
    <Dialog open={file !== null} onOpenChange={(next) => { if (!next) onClose(); }}>
      <DialogContent className="w-[min(calc(100vw-2rem),56rem)]">
        <DialogHeader className="pr-12">
          <DialogTitle>Preview</DialogTitle>
          <DialogDescription>{file?.name ?? "Stored PDF"}</DialogDescription>
        </DialogHeader>
        <DialogBody className="min-h-80">
          {file ? <PreviewFrame key={file.id} file={file} /> : null}
        </DialogBody>
      </DialogContent>
    </Dialog>
  );
}

"use client";

import Link from "next/link";
import { useEffect, useState } from "react";

import { PermissionGate } from "@/components/layout/permission-gate";
import { Spinner } from "@/components/ui/spinner";
import { getErrorMessage } from "@/lib/api/error";
import { fetchESiteFolderFileBlob } from "@/lib/api/modules/esitefolder-api";
import { permissions } from "@/lib/rbac/permissions";
import { useAuthStore } from "@/stores/auth-store";

/**
 * Opens a site PDF from an Excel link. General files use the public file page.
 * Restricted files land here so the spreadsheet never exposes them without a sign-in.
 */
export function ESiteFolderFileOpenPageClient({ fileId }: { fileId: string }) {
  const permissionsReady = useAuthStore((state) => state.permissionsReady);
  const user = useAuthStore((state) => state.user);
  const [url, setUrl] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!permissionsReady || !user || !fileId) {
      return;
    }

    let cancelled = false;
    let objectUrl: string | null = null;

    void (async () => {
      try {
        const blob = await fetchESiteFolderFileBlob(fileId);
        if (cancelled) {
          return;
        }
        const pdf = blob.type === "application/pdf" ? blob : new Blob([blob], { type: "application/pdf" });
        objectUrl = URL.createObjectURL(pdf);
        setUrl(objectUrl);
      } catch (err) {
        if (!cancelled) {
          setError(getErrorMessage(err));
        }
      }
    })();

    return () => {
      cancelled = true;
      if (objectUrl) {
        URL.revokeObjectURL(objectUrl);
      }
    };
  }, [fileId, permissionsReady, user]);

  return (
    <PermissionGate requiredPermissions={[permissions.esitefolderSitesView]}>
      <div className="flex min-h-[70vh] flex-col gap-3">
        <p>
          <Link
            href="/esitefolder/sites"
            className="text-sm font-medium text-foreground underline-offset-4 hover:underline"
          >
            Site directory
          </Link>
        </p>
        {error ? (
          <div className="rounded-xl border border-border bg-card p-4" role="alert">
            <p className="text-sm font-medium text-foreground">This file could not be opened</p>
            <p className="mt-1 text-sm text-muted-foreground">{error}</p>
          </div>
        ) : null}
        {!error && url === null ? (
          <div className="flex flex-1 flex-col items-center justify-center gap-3">
            <Spinner className="size-5" />
            <p className="text-sm text-muted-foreground">Opening the PDF…</p>
          </div>
        ) : null}
        {url ? (
          <iframe
            title="Site file"
            src={url}
            className="min-h-[70vh] w-full flex-1 rounded-xl border border-border bg-card"
          />
        ) : null}
      </div>
    </PermissionGate>
  );
}

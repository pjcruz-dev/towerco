"use client";

import Link from "next/link";
import { useEffect, useState } from "react";

import { PermissionGate } from "@/components/layout/permission-gate";
import { Button } from "@/components/ui/button";
import { Spinner } from "@/components/ui/spinner";
import { getErrorMessage } from "@/lib/api/error";
import {
  fetchESiteFolderFileAccess,
  fetchESiteFolderFileBlob,
  requestESiteFolderBatchRestrictedAccess,
  requestESiteFolderSiteRestrictedAccess,
} from "@/lib/api/modules/esitefolder-api";
import { permissions } from "@/lib/rbac/permissions";
import type { ESiteFolderFileAccess } from "@/modules/esitefolder/types";
import { useAuthStore } from "@/stores/auth-store";

/**
 * Opens a site PDF from an Excel link. General files use the public file page.
 * Restricted files land here so the spreadsheet never exposes them without a sign-in.
 */
export function ESiteFolderFileOpenPageClient({ fileId }: { fileId: string }) {
  const permissionsReady = useAuthStore((state) => state.permissionsReady);
  const user = useAuthStore((state) => state.user);
  const [url, setUrl] = useState<string | null>(null);
  const [access, setAccess] = useState<ESiteFolderFileAccess | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [requesting, setRequesting] = useState(false);

  useEffect(() => {
    if (!permissionsReady || !user || !fileId) {
      return;
    }

    let cancelled = false;
    let objectUrl: string | null = null;

    void (async () => {
      try {
        const nextAccess = await fetchESiteFolderFileAccess(fileId);
        if (cancelled) {
          return;
        }
        setAccess(nextAccess);
        if (nextAccess.restricted && !nextAccess.can_open) {
          return;
        }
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

  async function requestAccess() {
    if (!access) {
      return;
    }
    setRequesting(true);
    setError(null);
    try {
      if (access.site_id) {
        await requestESiteFolderSiteRestrictedAccess(access.site_id, access.register_code);
      } else if (access.batch_id) {
        await requestESiteFolderBatchRestrictedAccess(access.batch_id, access.register_code);
      }
      const nextAccess = await fetchESiteFolderFileAccess(fileId);
      setAccess(nextAccess);
    } catch (err) {
      setError(getErrorMessage(err));
    } finally {
      setRequesting(false);
    }
  }

  const locked = access?.restricted === true && access.can_open === false;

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
        {locked ? (
          <div className="rounded-xl border border-border bg-card p-4 shadow-sm">
            <p className="text-sm font-medium text-foreground">Restricted access is required</p>
            <p className="mt-1 text-sm text-muted-foreground">
              {access?.status === "pending"
                ? "A Restricted Approver has your request. This file opens after approval, for 3 days."
                : `Ask for ${access?.register_code ?? "this code"} access. One approval opens that code on this site for 3 days.`}
            </p>
            {access?.status !== "pending" ? (
              <Button type="button" className="mt-3" disabled={requesting} onClick={() => void requestAccess()}>
                {requesting ? "Sending request…" : "Request Restricted access"}
              </Button>
            ) : null}
          </div>
        ) : null}
        {!error && !locked && url === null ? (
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

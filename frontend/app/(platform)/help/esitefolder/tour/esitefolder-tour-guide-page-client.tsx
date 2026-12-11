"use client";

import Link from "next/link";
import { Play } from "lucide-react";

import { LiveProductTourHost } from "@/components/help/live-product-tour-host";
import { PermissionGate } from "@/components/layout/permission-gate";
import { buttonVariants } from "@/components/ui/button";
import { dismissLiveTourPrompt } from "@/lib/help/e-approval-tour-prompt-preference";
import { ESITEFOLDER_LIVE_TOUR_ID, esitefolderLiveTour, esitefolderTourStartHref } from "@/lib/help/esitefolder-live-tour";
import { permissions } from "@/lib/rbac/permissions";
import { cn } from "@/lib/utils";
import { useAuthStore } from "@/stores/auth-store";

export function ESiteFolderTourGuidePageClient() {
  const userId = useAuthStore((state) => state.user?.id ?? null);
  const tenantId = useAuthStore((state) => state.activeTenantId);

  return (
    <PermissionGate requiredPermissions={[permissions.esitefolderRegisterView]}>
      <LiveProductTourHost />
      <div className="mx-auto max-w-3xl space-y-6">
        <header className="flex flex-wrap items-end justify-between gap-3">
          <div>
            <p className="text-xs font-medium text-muted-foreground">eSiteFolder</p>
            <h1 className="mt-1 text-2xl font-semibold tracking-tight text-foreground">Tour guide</h1>
            <p className="mt-1 text-sm text-muted-foreground">
              How to bring sites in, upload an attachment on a site ID for each milestone, and add a document code yourself.
            </p>
          </div>
          <Link
            href={esitefolderTourStartHref(0)}
            className={cn(buttonVariants({ size: "sm" }), "gap-1.5")}
            onClick={() => dismissLiveTourPrompt(ESITEFOLDER_LIVE_TOUR_ID, userId, tenantId)}
          >
            <Play className="size-3.5" aria-hidden />
            Start tour
          </Link>
        </header>

        <ol className="space-y-3">
          {esitefolderLiveTour.steps
            .filter((step) => step.id !== "esf-complete")
            .map((step, index) => (
              <li key={step.id} className="rounded-xl border border-border bg-card px-4 py-3 shadow-sm">
                <p className="text-xs font-medium text-muted-foreground">Step {index + 1}</p>
                <h2 className="mt-1 text-base font-medium text-foreground">{step.title}</h2>
                <p className="mt-1 text-sm text-muted-foreground">{step.body}</p>
              </li>
            ))}
        </ol>
      </div>
    </PermissionGate>
  );
}

"use client";

import Link from "next/link";
import { BookOpen, Play } from "lucide-react";

import { buttonVariants } from "@/components/ui/button";
import { dismissLiveTourPrompt } from "@/lib/help/e-approval-tour-prompt-preference";
import { ESITEFOLDER_LIVE_TOUR_ID, ESITEFOLDER_TOUR_GUIDE_PATH, esitefolderTourStartHref } from "@/lib/help/esitefolder-live-tour";
import { cn } from "@/lib/utils";
import { useAuthStore } from "@/stores/auth-store";

export function ESiteFolderHelpEntryActions({
  className,
  size = "sm",
  showHelp = true,
  showTour = true,
}: {
  className?: string;
  size?: "sm" | "default";
  showHelp?: boolean;
  showTour?: boolean;
}) {
  const userId = useAuthStore((state) => state.user?.id ?? null);
  const tenantId = useAuthStore((state) => state.activeTenantId);

  if (!showHelp && !showTour) return null;

  return (
    <div className={cn("flex flex-wrap items-center gap-2", className)}>
      {showHelp ? (
        <Link href={ESITEFOLDER_TOUR_GUIDE_PATH} className={cn(buttonVariants({ variant: "outline", size }))}>
          <BookOpen className="mr-1.5 h-3.5 w-3.5" aria-hidden />
          Tour guide
        </Link>
      ) : null}
      {showTour ? (
        <Link
          href={esitefolderTourStartHref(0)}
          className={cn(buttonVariants({ variant: "outline", size }))}
          onClick={() => dismissLiveTourPrompt(ESITEFOLDER_LIVE_TOUR_ID, userId, tenantId)}
        >
          <Play className="mr-1.5 h-3.5 w-3.5" aria-hidden />
          Start tour
        </Link>
      ) : null}
    </div>
  );
}

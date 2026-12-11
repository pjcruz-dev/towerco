import { Suspense } from "react";

import { PageLoadingShell } from "@/components/ui/page-skeletons";

import { ESiteFolderSitePageClient } from "./esitefolder-site-page-client";

export default function ESiteFolderSitePage() {
  return (
    <Suspense fallback={<PageLoadingShell label="Loading workspace" />}>
      <ESiteFolderSitePageClient />
    </Suspense>
  );
}

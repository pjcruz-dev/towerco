import { Suspense } from "react";

import { PageLoadingShell } from "@/components/ui/page-skeletons";

import { ESiteFolderSitesPageClient } from "./esitefolder-sites-page-client";

export default function ESiteFolderSitesPage() {
  return (
    <Suspense fallback={<PageLoadingShell label="Loading site directory" />}>
      <ESiteFolderSitesPageClient />
    </Suspense>
  );
}

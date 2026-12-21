import { Suspense } from "react";

import { PageLoadingShell } from "@/components/ui/page-skeletons";

import { ESiteFolderFoundationPageClient } from "./esitefolder-foundation-page-client";

export default function ESiteFolderPage() {
  return (
    <Suspense fallback={<PageLoadingShell label="Loading overview" />}>
      <ESiteFolderFoundationPageClient />
    </Suspense>
  );
}

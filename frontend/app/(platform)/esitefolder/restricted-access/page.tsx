import { Suspense } from "react";

import { PageLoadingShell } from "@/components/ui/page-skeletons";

import { ESiteFolderRestrictedAccessPageClient } from "./esitefolder-restricted-access-page-client";

export default function ESiteFolderRestrictedAccessPage() {
  return (
    <Suspense fallback={<PageLoadingShell label="Loading Restricted access requests" />}>
      <ESiteFolderRestrictedAccessPageClient />
    </Suspense>
  );
}

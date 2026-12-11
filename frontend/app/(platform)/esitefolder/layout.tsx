"use client";

import type { ReactNode } from "react";

import { ESiteFolderModuleFrame, ESiteFolderRoleAccessProvider } from "@/components/esitefolder/esitefolder-role-field-access";

export default function ESiteFolderLayout({ children }: { children: ReactNode }) {
  return (
    <ESiteFolderRoleAccessProvider>
      <ESiteFolderModuleFrame>{children}</ESiteFolderModuleFrame>
    </ESiteFolderRoleAccessProvider>
  );
}

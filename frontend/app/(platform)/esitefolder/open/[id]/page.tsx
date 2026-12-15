import { ESiteFolderFileOpenPageClient } from "./esitefolder-file-open-page-client";

type PageProps = {
  params: Promise<{ id: string }>;
};

export default async function ESiteFolderFileOpenPage({ params }: PageProps) {
  const { id } = await params;

  return <ESiteFolderFileOpenPageClient key={id} fileId={id} />;
}

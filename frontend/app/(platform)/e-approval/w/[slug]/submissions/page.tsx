import { EApprovalFormWorkspacePageClient } from "../e-approval-form-workspace-page-client";

type Props = {
  params: Promise<{ slug: string }>;
  searchParams: Promise<{
    queue?: string | string[];
    form_id?: string | string[];
    settlement?: string | string[];
    status?: string | string[];
  }>;
};

function first(value: string | string[] | undefined): string | null {
  const picked = Array.isArray(value) ? value[0] : value;
  return picked?.trim() ? picked : null;
}

export default async function EApprovalFormWorkspaceSubmissionsPage({ params, searchParams }: Props) {
  const { slug } = await params;
  const query = await searchParams;
  return (
    <EApprovalFormWorkspacePageClient
      slug={slug}
      surface="submissions"
      queue={first(query.queue)}
      linkedFormId={first(query.form_id)}
      settlement={first(query.settlement)}
      status={first(query.status)}
    />
  );
}

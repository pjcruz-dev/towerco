import { EApprovalApprovalsPageClient } from "../../../approvals/e-approval-approvals-page-client";

type Props = { params: Promise<{ slug: string }> };

export default async function EApprovalFormWorkspaceApprovalsPage({ params }: Props) {
  const { slug } = await params;
  return <EApprovalApprovalsPageClient workspaceSlug={slug} />;
}

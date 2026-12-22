export type ESiteFolderSettings = {
  max_size_kb: number | null;
  batch_reference: string | null;
};

export type ESiteFolderOverviewSite = {
  id: string;
  anchor_site_id: string;
  status: string;
};

export type ESiteFolderOverviewMilestone = {
  number: number;
  label: string;
  kind: "batch" | "site" | "event";
  gates: string[];
  document_count: number;
  filed: number;
  waiting: number;
  added: number | null;
  percent: number;
  sites: ESiteFolderOverviewSite[];
};

export type ESiteFolderOverview = {
  site_count: number;
  filed: number;
  waiting: number;
  unplaced_sites: ESiteFolderOverviewSite[];
  milestones: ESiteFolderOverviewMilestone[];
};

export type ESiteFolderFoundation = {
  register_count: number;
  batch_count: number;
  site_level_count: number;
  event_count: number;
  general_count: number;
  restricted_count: number;
  restricted_recommended_count: number;
  conditional_site_count: number;
  settings: ESiteFolderSettings;
  overview: ESiteFolderOverview;
};

export type ESiteFolderSite = {
  id: string;
  anchor_site_id: string;
  tco_site_id: string | null;
  mno: string;
  region: string;
  territory: string | null;
  site_type: string | null;
  city: string | null;
  search_ring: string | null;
  status: string;
  current_milestone: number | null;
  last_step_date: string | null;
  completion_percent: number | null;
};

export type ESiteFolderSiteDetail = ESiteFolderSite & {
  lessor_type: string | null;
  within_hoa: boolean | null;
  community_info: boolean | null;
  neighbor_consent: boolean | null;
  flood_cert: boolean | null;
  caap: boolean | null;
  denr: boolean | null;
  dc_power: boolean | null;
  site_id: string | null;
  rollout_program_id: string | null;
  created_at: string | null;
  updated_at: string | null;
};

export type ESiteFolderSiteListMeta = {
  total: number;
  per_page: number;
  current_page: number;
  last_page: number;
  territories: string[];
};

export type ESiteFolderCompletion = {
  verified: number;
  applicable: number;
  percent: number;
  pending_upload: number;
  unconfirmed: number;
  not_applicable: number;
  pending_verification: number;
  uploaded: number;
  rejected: number;
};

export type ESiteFolderRemark = {
  id: string;
  body: string;
  created_at: string | null;
};

export type ESiteFolderStoredFile = {
  id: string;
  display_name: string;
  version: number;
  sub_code: string | null;
  scan_state: string;
  created_at: string | null;
  uploaded_by_name: string | null;
};

export type ESiteFolderWorkspaceDocument = {
  code: string;
  name: string;
  gate: string;
  applies_to: string;
  library: "general" | "restricted" | "restricted_recommended";
  verified_by_role: string;
  sub_codes: string | null;
  subcodes_proposed: boolean;
  status: string;
  requirement_id: string | null;
  na_reason: string | null;
  remarks: ESiteFolderRemark[];
  file_count: number;
  restricted_access: ESiteFolderRestrictedAccess;
  latest_file: ESiteFolderStoredFile | null;
  previous_files: ESiteFolderStoredFile[];
};

export type ESiteFolderWorkspaceBatch = {
  id: string;
  mno: string;
  reference: string | null;
};

export type ESiteFolderWorkspaceMilestone = {
  number: number;
  label: string;
  kind: "batch" | "site" | "event";
  gates: string[];
  document_count: number;
  current: boolean;
  verified: number | null;
  applicable: number | null;
  unconfirmed: number | null;
  added: number | null;
  documents: ESiteFolderWorkspaceDocument[];
};

export type ESiteFolderRestrictedAccess = {
  can_open: boolean;
  status: "approver" | "granted" | "pending" | "denied" | "none" | "open";
  expires_at: string | null;
  request_id: string | null;
};

export type ESiteFolderFileAccess = ESiteFolderRestrictedAccess & {
  restricted: boolean;
  site_id: string | null;
  batch_id: string | null;
  register_code: string;
};

export type ESiteFolderRestrictedAccessRow = {
  id: string;
  site_id: string | null;
  batch_id: string | null;
  register_code: string | null;
  document_name: string | null;
  anchor_site_id: string | null;
  batch_label: string | null;
  requester_name: string;
  requester_email: string;
  reason: string | null;
  created_at: string | null;
};

export type ESiteFolderWorkspace = {
  site: ESiteFolderSiteDetail;
  completion: ESiteFolderCompletion;
  batches: ESiteFolderWorkspaceBatch[];
  restricted_access: ESiteFolderRestrictedAccess;
  milestones: ESiteFolderWorkspaceMilestone[];
};

export type ESiteFolderBatch = {
  id: string;
  mno: string;
  reference: string | null;
  site_count: number;
};

export type ESiteFolderBatchDocument = {
  code: string;
  name: string;
  gate: string;
  library: string;
  sub_codes: string | null;
  subcodes_proposed: boolean;
  status: string;
  restricted_access: ESiteFolderRestrictedAccess;
  latest_file: ESiteFolderStoredFile | null;
};

export type ESiteFolderBatchDetail = ESiteFolderBatch & {
  sites: { id: string; anchor_site_id: string; region: string }[];
  documents: ESiteFolderBatchDocument[];
  restricted_access: ESiteFolderRestrictedAccess;
};

export type ESiteFolderGap = {
  id: string;
  item: string;
  proposed_handling: string;
  folder: string;
  state: string;
};

export type ESiteFolderRecurringProposal = {
  id: string;
  code: string;
  name: string;
  library: string;
  frequency: string;
  approval: string;
};

export type ESiteFolderRegisterItem = {
  id: string;
  code: string;
  name: string;
  gate: string;
  milestone: number;
  milestone_label: string;
  applies_to: string;
  uploaded_by_role: string;
  verified_by_role: string;
  library: "general" | "restricted" | "restricted_recommended";
  sub_codes: string | null;
  subcodes_proposed: boolean;
  wbs: string;
  notes: string | null;
  file_name_rule: string;
  scope: "batch" | "site" | "event";
};

export type ESiteFolderReportDay = {
  key: string;
  label: string;
  date: string;
  uploads: number;
  sites: number;
  people: number;
  value: number;
};

export type ESiteFolderReportSlice = {
  key: string;
  label: string;
  value: number;
};

export type ESiteFolderReportRecent = {
  id: string;
  uploaded_at: string;
  site_id: string | null;
  site: string;
  region: string | null;
  code: string;
  document: string;
  version: number;
  file_name: string;
  uploaded_by: string;
};

export type ESiteFolderReport = {
  timezone: string;
  from: string;
  to: string;
  facets: {
    regions: string[];
    codes: Array<{ code: string; name: string }>;
  };
  counts: {
    today: number;
    days_7: number;
    days_30: number;
    period: number;
    sites: number;
    people: number;
  };
  days: ESiteFolderReportDay[];
  by_region: ESiteFolderReportSlice[];
  by_document: ESiteFolderReportSlice[];
  recent: ESiteFolderReportRecent[];
};

export type ESiteFolderVerificationRow = {
  requirement_id: string;
  site_id: string;
  anchor_site_id: string | null;
  code: string;
  name: string;
  library: string;
  verified_by_role: string;
  latest_file: ESiteFolderStoredFile | null;
};

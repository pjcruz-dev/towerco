/** Per-form workspace config stored in e_approval_forms.metadata_json.workspace */

export type EApprovalFormWorkspaceVisibility = "own" | "approver" | "workspace_all" | "tenant_all";

export type EApprovalFormWorkspaceWidgetType =
  | "kpis"
  | "status_chart"
  | "chart_by_status"
  | "chart_by_subsidiary"
  | "recent_activity"
  | "audit_log"
  | "submissions_table";

export type EApprovalFormWorkspaceConfig = {
  enabled: boolean;
  slug: string;
  title?: string | null;
  description?: string | null;
  default_list_scope?: "own" | "approver";
  visibility?: EApprovalFormWorkspaceVisibility;
  nav?: {
    show_in_sidebar?: boolean;
    section?: string;
  };
  actions?: {
    new_request_mode?: "focused" | "standard";
    show_export?: boolean;
  };
  acl?: {
    roles?: string[];
    enforce_form_restricted_to?: boolean;
  };
  forms?: {
    mode?: "single" | "multi";
    linked_form_ids?: string[];
  };
  pages?: {
    overview?: boolean;
    submissions?: boolean;
    approvals?: boolean;
    reports?: boolean;
  };
  roles?: {
    requestor?: string;
    approver?: string;
    coordinator?: string;
  };
  member_form_ids?: string[];
  dashboard?: {
    widgets?: Array<{
      id: string;
      type: EApprovalFormWorkspaceWidgetType;
      enabled: boolean;
      order: number;
    }>;
    table_columns?: Array<{
      key: string;
      label: string;
      kind: "system" | "field";
      field_name?: string;
      visible: boolean;
      order: number;
    }>;
    saved_views?: Array<{
      id: string;
      label: string;
      status?: string;
      mine?: boolean;
      period_days?: number;
      order: number;
    }>;
  };
};

export type EApprovalFormWorkspaceSummary = {
  form_id: string;
  form_name: string;
  slug: string;
  title: string;
  description: string | null;
  is_multi_form?: boolean;
  pages?: Array<"overview" | "submissions" | "approvals" | "reports">;
};

export type EApprovalFormWorkspaceDashboard = {
  form: {
    id: string;
    name: string;
    description: string | null;
    status: string;
    category: string;
  };
  forms: Array<{ id: string; name: string; form_family?: string | null }>;
  is_multi_form: boolean;
  workspace: EApprovalFormWorkspaceConfig;
  dashboard: NonNullable<EApprovalFormWorkspaceConfig["dashboard"]>;
  available_columns: Array<{
    key: string;
    label: string;
    kind: "system" | "field";
    field_name?: string;
  }>;
  filter_options?: {
    subsidiaries: string[];
    departments: string[];
  };
  applied_filters?: {
    status?: string | null;
    from?: string | null;
    to?: string | null;
    subsidiary?: string | null;
    department?: string | null;
    mine?: boolean;
  };
  kpis: Array<{
    key: string;
    label: string;
    value: string;
    change?: string | null;
    tone?: "default" | "success" | "warning" | "danger";
    href?: string | null;
  }>;
  money?: {
    family: "cash_advance" | "liquidation";
    outstanding: number;
    forecast_total: number;
    actual_total: number;
  } | null;
  continue_drafts?: Array<{
    id: string;
    document_no: string;
    form_id: string;
    form_name?: string;
    requestor_name: string;
    created_at: string | null;
    can_continue: boolean;
    href: string;
  }>;
  status_breakdown: Array<{
    status: string;
    label: string;
    count: number;
  }>;
  subsidiary_breakdown?: Array<{
    key: string;
    label: string;
    count: number;
    amount?: number;
  }>;
  recent_activity: Array<{
    id: string;
    document_no: string;
    status: string;
    form_name?: string;
    requestor_name: string;
    created_at: string | null;
  }>;
  recent_audit: Array<{
    id: string;
    action: string;
    target_id: string;
    remarks: string | null;
    created_at: string | null;
    user_name: string;
  }>;
  viewer: {
    can_submit: boolean;
    can_export: boolean;
    can_manage_form: boolean;
    list_scope: "own" | "all";
    new_request_href: string;
    new_requests?: Array<{
      form_id: string;
      form_family?: string | null;
      label: string;
      href: string;
    }>;
  };
};

export const ISO_FORM_WORKSPACE_SLUG = "iso-approval";
export const ISO_FORM_FAMILY = "iso_document_control";

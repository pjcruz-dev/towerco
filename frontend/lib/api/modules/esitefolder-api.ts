import { apiClient } from "@/lib/api/client";
import { moduleListExportParamsSerializer } from "@/lib/api/module-list-export-params";
import type { PaginatedEnvelope } from "@/lib/api/paginated";
import { parseModuleListExportResponse, type ModuleListExportResult } from "@/lib/ui/module-list-export-response";
import type {
  ESiteFolderBatch,
  ESiteFolderBatchDetail,
  ESiteFolderFileAccess,
  ESiteFolderFoundation,
  ESiteFolderGap,
  ESiteFolderRecurringProposal,
  ESiteFolderRegisterItem,
  ESiteFolderReport,
  ESiteFolderRemark,
  ESiteFolderRestrictedAccessRow,
  ESiteFolderSite,
  ESiteFolderSiteDetail,
  ESiteFolderSiteListMeta,
  ESiteFolderStoredFile,
  ESiteFolderVerificationRow,
  ESiteFolderWorkspace,
} from "@/modules/esitefolder/types";

export async function fetchESiteFolderFoundation(): Promise<ESiteFolderFoundation> {
  const response = await apiClient.get<{ data: ESiteFolderFoundation }>("/esitefolder/foundation");
  return response.data.data;
}

export type ESiteFolderRegisterSubCodeInput = {
  tag: string;
  proposed?: boolean;
  from?: string | null;
};

export type ESiteFolderRegisterInput = {
  code?: string;
  name: string;
  gate: string;
  milestone: number;
  applies_to: string;
  library: ESiteFolderRegisterItem["library"];
  uploaded_by_role?: string | null;
  verified_by_role?: string | null;
  sub_codes?: ESiteFolderRegisterSubCodeInput[];
};

export async function fetchESiteFolderRegister(): Promise<ESiteFolderRegisterItem[]> {
  const response = await apiClient.get<{ data: ESiteFolderRegisterItem[] }>("/esitefolder/register");
  return response.data.data;
}

export async function createESiteFolderRegisterItem(
  input: ESiteFolderRegisterInput & { code: string },
): Promise<ESiteFolderRegisterItem> {
  const response = await apiClient.post<{ data: ESiteFolderRegisterItem }>("/esitefolder/register", input);
  return response.data.data;
}

export async function updateESiteFolderRegisterItem(
  id: string,
  input: ESiteFolderRegisterInput,
): Promise<ESiteFolderRegisterItem> {
  const response = await apiClient.patch<{ data: ESiteFolderRegisterItem }>(`/esitefolder/register/${id}`, input);
  return response.data.data;
}

export async function fetchESiteFolderSites(params: {
  page?: number;
  per_page?: number;
  search?: string;
  sort?: string;
  region?: string;
  territory?: string;
  status?: string;
  mno?: string;
}): Promise<{ data: ESiteFolderSite[]; meta: ESiteFolderSiteListMeta }> {
  const response = await apiClient.get<{ data: ESiteFolderSite[]; meta: ESiteFolderSiteListMeta }>(
    "/esitefolder/sites",
    { params },
  );
  return { data: response.data.data, meta: response.data.meta };
}

export async function fetchESiteFolderSite(id: string): Promise<ESiteFolderSiteDetail> {
  const response = await apiClient.get<{ data: ESiteFolderSiteDetail }>(`/esitefolder/sites/${id}`);
  return response.data.data;
}

export async function fetchESiteFolderWorkspace(id: string): Promise<ESiteFolderWorkspace> {
  const response = await apiClient.get<{ data: ESiteFolderWorkspace }>(`/esitefolder/sites/${id}/workspace`);
  return response.data.data;
}

export type ESiteFolderSiteImportInput = {
  anchor_site_id: string;
  tco_site_id?: string | null;
  search_ring?: string | null;
  region?: string | null;
  mno?: string | null;
  territory?: string | null;
  city?: string | null;
  site_type?: string | null;
  status?: string | null;
};

export type ESiteFolderSiteImportRow = ESiteFolderSiteImportInput & {
  ready: boolean;
  /** create for a new Site ID, update when that Site ID is already in the directory. */
  action: "create" | "update" | null;
  reason: string | null;
};

export async function planESiteFolderSiteImport(
  sites: ESiteFolderSiteImportInput[],
): Promise<ESiteFolderSiteImportRow[]> {
  const response = await apiClient.post<{ data: ESiteFolderSiteImportRow[] }>(
    "/esitefolder/sites/import/plan",
    { sites },
    { timeout: 120_000 },
  );

  return response.data.data;
}

export async function importESiteFolderSites(input: {
  sites: ESiteFolderSiteImportInput[];
}): Promise<{ created: number; updated: number; skipped: { anchor_site_id: string; reason: string }[] }> {
  const response = await apiClient.post<{
    data: { created: number; updated?: number; skipped: { anchor_site_id: string; reason: string }[] };
  }>("/esitefolder/sites/import", input, { timeout: 120_000 });

  return {
    created: response.data.data.created,
    updated: response.data.data.updated ?? 0,
    skipped: response.data.data.skipped,
  };
}

export async function createESiteFolderSite(input: {
  anchor_site_id: string;
  tco_site_id?: string | null;
  search_ring?: string | null;
  region: string;
  mno: string;
}): Promise<ESiteFolderSiteDetail> {
  const response = await apiClient.post<{ data: ESiteFolderSiteDetail }>("/esitefolder/sites", input);
  return response.data.data;
}

export async function downloadESiteFolderSitesExport(params?: {
  format?: "csv" | "xlsx";
  search?: string;
  sort?: string;
  region?: string;
  territory?: string;
  status?: string;
  mno?: string;
  columns?: string[];
  ids?: string[];
  async?: boolean;
}): Promise<ModuleListExportResult> {
  const response = await apiClient.get<Blob | { data: Record<string, unknown> }>("/esitefolder/sites/export", {
    params: {
      format: params?.format ?? "csv",
      search: params?.search?.trim() || undefined,
      sort: params?.sort || undefined,
      region: params?.region || undefined,
      territory: params?.territory || undefined,
      status: params?.status || undefined,
      mno: params?.mno || undefined,
      columns: params?.columns && params.columns.length > 0 ? params.columns : undefined,
      ids: params?.ids && params.ids.length > 0 ? params.ids : undefined,
      async: params?.async ? 1 : undefined,
    },
    paramsSerializer: moduleListExportParamsSerializer,
    responseType: "blob",
    validateStatus: (status) => (status >= 200 && status < 300) || status === 202,
  });
  return parseModuleListExportResponse(response);
}

export async function markESiteFolderNotApplicable(
  siteId: string,
  code: string,
  reason: string,
): Promise<{ id: string; register_code: string; status: string; na_reason: string | null }> {
  const response = await apiClient.post<{ data: { id: string; register_code: string; status: string; na_reason: string | null } }>(
    `/esitefolder/sites/${siteId}/requirements/${code}/not-applicable`,
    { reason },
  );
  return response.data.data;
}

export async function reinstateESiteFolderRequirement(
  siteId: string,
  code: string,
): Promise<{ id: string; register_code: string; status: string; na_reason: string | null }> {
  const response = await apiClient.post<{ data: { id: string; register_code: string; status: string; na_reason: string | null } }>(
    `/esitefolder/sites/${siteId}/requirements/${code}/reinstate`,
  );
  return response.data.data;
}

export async function addESiteFolderRemark(siteId: string, code: string, body: string): Promise<ESiteFolderRemark & { register_code: string }> {
  const response = await apiClient.post<{ data: ESiteFolderRemark & { register_code: string } }>(
    `/esitefolder/sites/${siteId}/requirements/${code}/remarks`,
    { body },
  );
  return response.data.data;
}

export async function addESiteFolderEvent(
  siteId: string,
  code: string,
): Promise<{ id: string; register_code: string; status: string }> {
  const response = await apiClient.post<{ data: { id: string; register_code: string; status: string } }>(
    `/esitefolder/sites/${siteId}/events`,
    { code },
  );
  return response.data.data;
}

export async function fetchESiteFolderBatches(): Promise<ESiteFolderBatch[]> {
  const response = await apiClient.get<{ data: ESiteFolderBatch[] }>("/esitefolder/batches");
  return response.data.data;
}

export async function createESiteFolderBatch(input: { mno: string; reference?: string | null }): Promise<ESiteFolderBatchDetail> {
  const response = await apiClient.post<{ data: ESiteFolderBatchDetail }>("/esitefolder/batches", input);
  return response.data.data;
}

export async function fetchESiteFolderBatch(id: string): Promise<ESiteFolderBatchDetail> {
  const response = await apiClient.get<{ data: ESiteFolderBatchDetail }>(`/esitefolder/batches/${id}`);
  return response.data.data;
}

export async function attachESiteFolderBatchSites(id: string, siteIds: string[]): Promise<ESiteFolderBatchDetail> {
  const response = await apiClient.post<{ data: ESiteFolderBatchDetail }>(`/esitefolder/batches/${id}/sites`, {
    site_ids: siteIds,
  });
  return response.data.data;
}

export async function fetchESiteFolderGaps(): Promise<ESiteFolderGap[]> {
  const response = await apiClient.get<{ data: ESiteFolderGap[] }>("/esitefolder/gaps");
  return response.data.data;
}

export async function fetchESiteFolderRecurring(): Promise<ESiteFolderRecurringProposal[]> {
  const response = await apiClient.get<{ data: ESiteFolderRecurringProposal[] }>("/esitefolder/recurring");
  return response.data.data;
}

export type ESiteFolderUploadIntent = {
  token: string;
  mode: "local" | "presigned";
  version: number;
  display_name: string;
  expires_at: string | null;
  upload: { method: string; url: string; headers: Record<string, string> } | null;
};

export type ESiteFolderUploadPlanRow = {
  name: string;
  ready: boolean;
  reason: string | null;
  site_id: string | null;
  anchor_site_id: string | null;
  code: string | null;
  sub_code: string | null;
  milestone: number | null;
  document: string | null;
};

export async function planESiteFolderUpload(input: {
  milestone?: number | null;
  files: { name: string }[];
}): Promise<ESiteFolderUploadPlanRow[]> {
  const response = await apiClient.post<{ data: ESiteFolderUploadPlanRow[] }>("/esitefolder/uploads/plan", {
    milestone: input.milestone ?? undefined,
    files: input.files,
  });
  return response.data.data;
}

export async function createESiteFolderUpload(input: {
  site_id?: string | null;
  batch_id?: string | null;
  code: string;
  sub_code?: string | null;
  size_bytes: number;
}): Promise<ESiteFolderUploadIntent> {
  const response = await apiClient.post<{ data: ESiteFolderUploadIntent }>("/esitefolder/uploads", input);
  return response.data.data;
}

export async function storeESiteFolderUpload(
  token: string,
  file: File,
  onProgress?: (percent: number) => void,
): Promise<ESiteFolderStoredFile> {
  const body = new FormData();
  body.append("file", file);
  const response = await apiClient.post<{ data: ESiteFolderStoredFile }>(`/esitefolder/uploads/${token}`, body, {
    timeout: 120_000,
    onUploadProgress: (event) => {
      if (!onProgress || !event.total) return;
      onProgress(Math.round((event.loaded / event.total) * 100));
    },
  });
  return response.data.data;
}

export function sendESiteFolderPresignedUpload(
  upload: { method: string; url: string; headers: Record<string, string> },
  file: File,
  onProgress?: (percent: number) => void,
): Promise<void> {
  return new Promise((resolve, reject) => {
    const request = new XMLHttpRequest();
    request.open(upload.method, upload.url);
    for (const [key, value] of Object.entries(upload.headers)) {
      request.setRequestHeader(key, value);
    }
    request.upload.onprogress = (event) => {
      if (!onProgress || !event.lengthComputable) return;
      onProgress(Math.round((event.loaded / event.total) * 100));
    };
    request.onload = () => {
      if (request.status >= 200 && request.status < 300) {
        resolve();
        return;
      }
      reject(new Error("The PDF was not accepted by storage."));
    };
    request.onerror = () => reject(new Error("The PDF was not accepted by storage."));
    request.send(file);
  });
}

export async function completeESiteFolderUpload(token: string): Promise<ESiteFolderStoredFile> {
  const response = await apiClient.post<{ data: ESiteFolderStoredFile }>(`/esitefolder/uploads/${token}/complete`);
  return response.data.data;
}

export async function downloadESiteFolderFile(id: string, name: string): Promise<void> {
  const response = await apiClient.get<Blob>(`/esitefolder/files/${id}`, { responseType: "blob" });
  const url = URL.createObjectURL(response.data);
  const link = document.createElement("a");
  link.href = url;
  link.download = name;
  link.click();
  URL.revokeObjectURL(url);
}

export async function fetchESiteFolderFileBlob(id: string): Promise<Blob> {
  const response = await apiClient.get<Blob>(`/esitefolder/files/${id}`, { responseType: "blob" });
  return response.data;
}

export async function fetchESiteFolderFileAccess(id: string): Promise<ESiteFolderFileAccess> {
  const response = await apiClient.get<{ data: ESiteFolderFileAccess }>(`/esitefolder/files/${id}/access`);
  return response.data.data;
}

export async function requestESiteFolderSiteRestrictedAccess(siteId: string, code: string, reason?: string): Promise<void> {
  await apiClient.post(`/esitefolder/sites/${siteId}/restricted-access`, { code, reason: reason || undefined });
}

export async function requestESiteFolderBatchRestrictedAccess(batchId: string, code: string, reason?: string): Promise<void> {
  await apiClient.post(`/esitefolder/batches/${batchId}/restricted-access`, { code, reason: reason || undefined });
}

export async function fetchESiteFolderRestrictedAccessQueue(page = 1): Promise<PaginatedEnvelope<ESiteFolderRestrictedAccessRow>> {
  const response = await apiClient.get<PaginatedEnvelope<ESiteFolderRestrictedAccessRow>>("/esitefolder/restricted-access", {
    params: { page },
  });
  return response.data;
}

export async function approveESiteFolderRestrictedAccess(id: string): Promise<void> {
  await apiClient.post(`/esitefolder/restricted-access/${id}/approve`);
}

export async function denyESiteFolderRestrictedAccess(id: string): Promise<void> {
  await apiClient.post(`/esitefolder/restricted-access/${id}/deny`);
}

export async function submitESiteFolderRequirement(
  siteId: string,
  code: string,
): Promise<{ id: string; register_code: string; status: string }> {
  const response = await apiClient.post<{ data: { id: string; register_code: string; status: string } }>(
    `/esitefolder/sites/${siteId}/requirements/${code}/submit`,
  );
  return response.data.data;
}

export async function verifyESiteFolderRequirement(
  siteId: string,
  code: string,
): Promise<{ id: string; register_code: string; status: string }> {
  const response = await apiClient.post<{ data: { id: string; register_code: string; status: string } }>(
    `/esitefolder/sites/${siteId}/requirements/${code}/verify`,
  );
  return response.data.data;
}

export async function removeESiteFolderFile(
  siteId: string,
  code: string,
  subCode?: string | null,
): Promise<{ display_name: string; version: number; remaining: number; status: string | null }> {
  const response = await apiClient.delete<{
    data: { display_name: string; version: number; remaining: number; status: string | null };
  }>(`/esitefolder/sites/${siteId}/requirements/${code}/file`, {
    params: subCode == null ? undefined : { sub_code: subCode },
  });
  return response.data.data;
}

export async function rejectESiteFolderRequirement(
  siteId: string,
  code: string,
  reason: string,
): Promise<{ id: string; register_code: string; status: string }> {
  const response = await apiClient.post<{ data: { id: string; register_code: string; status: string } }>(
    `/esitefolder/sites/${siteId}/requirements/${code}/reject`,
    { reason },
  );
  return response.data.data;
}

export type ESiteFolderReportParams = {
  period?: number;
  region?: string;
  code?: string;
  uploaded_from?: string;
  uploaded_to?: string;
};

export async function fetchESiteFolderReport(params: ESiteFolderReportParams): Promise<ESiteFolderReport> {
  const response = await apiClient.get<{ data: ESiteFolderReport }>("/esitefolder/reports", { params });
  return response.data.data;
}

export async function downloadESiteFolderReport(params: ESiteFolderReportParams): Promise<Blob> {
  const response = await apiClient.get<Blob>("/esitefolder/reports/export", {
    params,
    responseType: "blob",
  });
  return response.data;
}

export async function fetchESiteFolderVerification(input: {
  library?: string;
  page?: number;
}): Promise<PaginatedEnvelope<ESiteFolderVerificationRow>> {
  const response = await apiClient.get<PaginatedEnvelope<ESiteFolderVerificationRow>>("/esitefolder/verification", {
    params: {
      library: input.library || undefined,
      page: input.page,
    },
  });
  return response.data;
}

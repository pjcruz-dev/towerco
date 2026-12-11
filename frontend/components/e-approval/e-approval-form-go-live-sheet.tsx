"use client";

import { useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";

import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetFooter,
  SheetHeader,
  SheetTitle,
} from "@/components/ui/sheet";
import { Textarea } from "@/components/ui/textarea";
import {
  EAPPROVAL_FORM_WORKSPACES_QUERY_KEY,
  fetchEApprovalGoLivePreview,
  goLiveEApprovalForm,
  type EApprovalGoLivePreview,
} from "@/lib/api/modules/e-approval-api";
import { getErrorMessage } from "@/lib/api/error";
import { slugifyWorkspaceSlug } from "@/modules/e-approval/form-workspace-config";
import type { EApprovalFormWorkspaceConfig } from "@/modules/e-approval/form-workspace-types";
import { useNotificationStore } from "@/stores/notification-store";

type Pages = EApprovalGoLivePreview["suggested"]["pages"];

const PAGE_OPTIONS: Array<{ key: keyof Pages; label: string; hint: string }> = [
  { key: "overview", label: "Overview", hint: "What needs attention" },
  { key: "submissions", label: "Submissions", hint: "Requests for this app" },
  { key: "approvals", label: "Approvals", hint: "Inbox for this app" },
  { key: "reports", label: "Reports", hint: "Charts and export" },
];

type Props = {
  formId: string;
  formName: string;
  open: boolean;
  onOpenChange: (open: boolean) => void;
  onApplied: (workspace: EApprovalFormWorkspaceConfig) => void;
};

export function EApprovalFormGoLiveSheet({ formId, formName, open, onOpenChange, onApplied }: Props) {
  const push = useNotificationStore((state) => state.push);
  const queryClient = useQueryClient();
  const previewQuery = useQuery({
    queryKey: ["e-approval", "form", formId, "go-live"],
    queryFn: () => fetchEApprovalGoLivePreview(formId),
    enabled: open,
  });
  const preview = previewQuery.data;

  const [title, setTitle] = useState(formName);
  const [slug, setSlug] = useState("");
  const [description, setDescription] = useState("");
  const [pages, setPages] = useState<Pages>({
    overview: true,
    submissions: true,
    approvals: true,
    reports: true,
  });
  const [createRoles, setCreateRoles] = useState(true);
  const [memberIds, setMemberIds] = useState<string[]>([]);
  const [useCashPreset, setUseCashPreset] = useState(false);
  const previewStamp = preview
    ? [
        preview.suggested.slug,
        preview.suggested.title,
        preview.suggested.description ?? "",
        preview.related_forms.map((form) => `${form.id}:${form.selected ? 1 : 0}:${form.owns_workspace ? 1 : 0}`).join(","),
      ].join("|")
    : "";
  const [seededStamp, setSeededStamp] = useState("");
  if (preview && seededStamp !== previewStamp) {
    setSeededStamp(previewStamp);
    setTitle(preview.suggested.title || formName);
    setSlug(preview.suggested.slug || slugifyWorkspaceSlug(formName));
    setDescription(preview.suggested.description ?? "");
    setPages(preview.suggested.pages);
    setMemberIds(preview.related_forms.filter((form) => form.selected && !form.owns_workspace).map((form) => form.id));
    setUseCashPreset(false);
  }

  const mutation = useMutation({
    mutationFn: () =>
      goLiveEApprovalForm(formId, {
        title: title.trim(),
        slug: slugifyWorkspaceSlug(slug),
        description: description.trim() || null,
        pages,
        create_roles: createRoles,
        member_form_ids: memberIds,
        preset: useCashPreset ? "cash_expenses" : null,
      }),
    onSuccess: async (result) => {
      onApplied(result.workspace);
      await queryClient.invalidateQueries({ queryKey: [...EAPPROVAL_FORM_WORKSPACES_QUERY_KEY] });
      push({ level: "success", title: "App is live", message: `${title.trim() || formName} is in the sidebar.` });
      onOpenChange(false);
    },
    onError: (error) => {
      push({ level: "error", title: "Could not go live", message: getErrorMessage(error) });
    },
  });

  const slugPreview = slugifyWorkspaceSlug(slug || title || formName);
  const roleBase = slugPreview.replace(/-/g, "_");

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent side="right" className="flex w-full flex-col gap-0 sm:max-w-lg">
        <SheetHeader>
          <SheetTitle>Go live</SheetTitle>
          <SheetDescription>
            This form becomes its own sidebar app. E-Forms stays where you build the form.
          </SheetDescription>
        </SheetHeader>

        <div className="flex-1 space-y-6 overflow-y-auto px-4 py-4">
          <section className="space-y-3">
            <h2 className="text-sm font-medium text-foreground">App</h2>
            <div className="space-y-2">
              <Label htmlFor="go-live-title">Name</Label>
              <Input id="go-live-title" value={title} onChange={(event) => setTitle(event.target.value)} />
            </div>
            <div className="space-y-2">
              <Label htmlFor="go-live-slug">URL slug</Label>
              <Input id="go-live-slug" value={slug} onChange={(event) => setSlug(event.target.value)} />
              <p className="text-xs text-muted-foreground">/e-approval/w/{slugPreview || "your-slug"}</p>
            </div>
            <div className="space-y-2">
              <Label htmlFor="go-live-description">Description</Label>
              <Textarea
                id="go-live-description"
                value={description}
                className="min-h-[72px]"
                onChange={(event) => setDescription(event.target.value)}
              />
            </div>
            <div className="rounded-lg border border-border bg-muted/30 px-3 py-2 text-sm">
              <p className="font-medium text-foreground">{title.trim() || formName}</p>
              <ul className="mt-1 space-y-0.5 text-muted-foreground">
                {PAGE_OPTIONS.filter((page) => pages[page.key]).map((page) => (
                  <li key={page.key}>{page.label}</li>
                ))}
              </ul>
            </div>
          </section>

          <section className="space-y-2">
            <h2 className="text-sm font-medium text-foreground">Pages</h2>
            {PAGE_OPTIONS.map((page) => (
              <label key={page.key} className="flex items-start gap-3 rounded-lg border border-border px-3 py-2">
                <Checkbox
                  checked={pages[page.key]}
                  onCheckedChange={(checked) => setPages((current) => ({ ...current, [page.key]: checked === true }))}
                  className="mt-0.5"
                />
                <span>
                  <span className="block text-sm text-foreground">{page.label}</span>
                  <span className="block text-xs text-muted-foreground">{page.hint}</span>
                </span>
              </label>
            ))}
          </section>

          <section className="space-y-2">
            <h2 className="text-sm font-medium text-foreground">People</h2>
            <label className="flex items-start gap-3 rounded-lg border border-border px-3 py-2">
              <Checkbox
                checked={createRoles}
                onCheckedChange={(checked) => setCreateRoles(checked === true)}
                className="mt-0.5"
              />
              <span className="text-sm text-foreground">
                Create roles for this app
                <span className="mt-1 block text-xs text-muted-foreground">
                  {roleBase}_requestor submits and sees their own. {roleBase}_approver uses the inbox.{" "}
                  {roleBase}_coordinator sees every request, export, and reports.
                </span>
              </span>
            </label>
          </section>

          {preview?.preset === "cash_expenses" ? (
            <section className="space-y-2">
              <h2 className="text-sm font-medium text-foreground">Related forms</h2>
              <p className="text-xs text-muted-foreground">
                Liquidation must be filed against an approved cash advance and cannot exceed the open balance.
                Reimbursement can be filed alone.
              </p>
              <Button
                type="button"
                size="sm"
                variant={useCashPreset ? "secondary" : "outline"}
                onClick={() => {
                  setUseCashPreset(true);
                  setTitle("Cash & expenses");
                  setSlug("cash-expenses");
                  setMemberIds(
                    (preview.related_forms ?? []).filter((form) => !form.owns_workspace).map((form) => form.id),
                  );
                }}
              >
                Use Cash & expenses
              </Button>
              {preview.related_forms.map((form) => (
                <label key={form.id} className="flex items-start gap-3 rounded-lg border border-border px-3 py-2">
                  <Checkbox
                    checked={memberIds.includes(form.id)}
                    disabled={form.owns_workspace}
                    onCheckedChange={(checked) => {
                      setMemberIds((current) =>
                        checked === true ? [...current, form.id] : current.filter((id) => id !== form.id),
                      );
                    }}
                    className="mt-0.5"
                  />
                  <span className="text-sm text-foreground">
                    {form.name}
                    <span className="mt-0.5 block text-xs text-muted-foreground">
                      {form.owns_workspace ? "Already its own app" : form.form_family.replaceAll("_", " ")}
                    </span>
                  </span>
                </label>
              ))}
            </section>
          ) : null}
        </div>

        <SheetFooter>
          <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
            Cancel
          </Button>
          <Button type="button" disabled={!preview?.published || mutation.isPending} onClick={() => mutation.mutate()}>
            {mutation.isPending ? "Going live…" : "Go live"}
          </Button>
        </SheetFooter>
      </SheetContent>
    </Sheet>
  );
}

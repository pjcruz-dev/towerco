"use client";

import { useState, type FormEvent, type ReactNode } from "react";

import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
} from "@/components/ui/sheet";
import { getApiFieldErrors, getErrorMessage } from "@/lib/api/error";
import {
  createESiteFolderRegisterItem,
  updateESiteFolderRegisterItem,
  type ESiteFolderRegisterInput,
} from "@/lib/api/modules/esitefolder-api";
import { defaultRegisterRequirement, ESITEFOLDER_MILESTONES } from "@/lib/esitefolder/milestones";
import { fieldControlClassName } from "@/lib/ui/field-control";
import type { ESiteFolderRegisterItem } from "@/modules/esitefolder/types";

const LIBRARIES: { value: ESiteFolderRegisterItem["library"]; label: string }[] = [
  { value: "general", label: "General" },
  { value: "restricted", label: "Restricted" },
  { value: "restricted_recommended", label: "Restricted (recommended)" },
];

type SubCodeDraft = {
  key: string;
  from: string | null;
  tag: string;
  proposed: boolean;
};

type Draft = {
  code: string;
  name: string;
  gate: string;
  milestone: number;
  applies_to: string;
  library: ESiteFolderRegisterItem["library"];
  subCodes: SubCodeDraft[];
};

function subCodeDrafts(raw: string | null): SubCodeDraft[] {
  if (!raw) return [];
  return raw
    .split(/[;,]/)
    .map((part) => part.trim())
    .filter((part) => part !== "")
    .map((part) => {
      const proposed = /^proposed:\s*/i.test(part);
      const tag = part.replace(/^proposed:\s*/i, "").trim().toUpperCase();
      return { key: tag, from: tag, tag, proposed };
    })
    .filter((row) => row.tag !== "");
}

function draftFrom(milestone: number, item: ESiteFolderRegisterItem | null): Draft {
  if (item) {
    return {
      code: item.code,
      name: item.name,
      gate: item.gate,
      milestone: item.milestone,
      applies_to: item.applies_to,
      library: item.library,
      subCodes: subCodeDrafts(item.sub_codes),
    };
  }
  return {
    code: "",
    name: "",
    gate: "",
    milestone,
    applies_to: defaultRegisterRequirement(milestone),
    library: "general",
    subCodes: [],
  };
}

export function ESiteFolderRegisterDocumentSheet({
  open,
  onOpenChange,
  milestone,
  item = null,
  onSaved,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  milestone: number;
  item?: ESiteFolderRegisterItem | null;
  onSaved: () => void;
}) {
  const [draft, setDraft] = useState<Draft>(() => draftFrom(milestone, item));
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
  const [seen, setSeen] = useState(`${milestone}:${item?.id ?? "new"}:${open}`);
  const key = `${milestone}:${item?.id ?? "new"}:${open}`;
  if (key !== seen) {
    setSeen(key);
    setDraft(draftFrom(milestone, item));
    setError(null);
    setFieldErrors({});
  }

  async function onSubmit(event: FormEvent) {
    event.preventDefault();
    const input: ESiteFolderRegisterInput = {
      name: draft.name.trim(),
      gate: draft.gate.trim(),
      milestone: draft.milestone,
      applies_to: draft.applies_to.trim(),
      library: draft.library,
      sub_codes: draft.subCodes
        .map((row) => ({
          tag: row.tag.trim(),
          proposed: row.proposed,
          from: row.from,
        }))
        .filter((row) => row.tag !== ""),
    };
    setBusy(true);
    setError(null);
    setFieldErrors({});
    try {
      if (item) {
        await updateESiteFolderRegisterItem(item.id, input);
      } else {
        await createESiteFolderRegisterItem({ ...input, code: draft.code.trim() });
      }
      onSaved();
      onOpenChange(false);
    } catch (saveError) {
      const fields = getApiFieldErrors(saveError);
      setFieldErrors(fields);
      if (Object.keys(fields).length === 0) {
        setError(getErrorMessage(saveError));
      }
    } finally {
      setBusy(false);
    }
  }

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-md">
        <SheetHeader className="pr-12">
          <SheetTitle>{item ? `Edit ${item.code}` : "Add document"}</SheetTitle>
          <SheetDescription>
            The code, gate, requirement, and sub-codes are saved on the milestone. The site page and the overview pick them up on the next load.
          </SheetDescription>
        </SheetHeader>
        <form className="flex flex-col gap-4 px-4 pb-4" onSubmit={(event) => void onSubmit(event)} noValidate>
          <Field label="Code" htmlFor="esf-doc-code" error={fieldErrors.code}>
            <input
              id="esf-doc-code"
              className={fieldControlClassName}
              value={draft.code}
              disabled={item !== null || busy}
              autoComplete="off"
              placeholder="D90"
              onChange={(event) => setDraft((current) => ({ ...current, code: event.target.value }))}
            />
          </Field>
          <Field label="Document" htmlFor="esf-doc-name" error={fieldErrors.name}>
            <input
              id="esf-doc-name"
              className={fieldControlClassName}
              value={draft.name}
              disabled={busy}
              autoComplete="off"
              onChange={(event) => setDraft((current) => ({ ...current, name: event.target.value }))}
            />
          </Field>
          <Field label="Gate" htmlFor="esf-doc-gate" error={fieldErrors.gate}>
            <input
              id="esf-doc-gate"
              className={fieldControlClassName}
              value={draft.gate}
              disabled={busy}
              autoComplete="off"
              placeholder="G1"
              onChange={(event) => setDraft((current) => ({ ...current, gate: event.target.value }))}
            />
          </Field>
          <Field label="Milestone" htmlFor="esf-doc-milestone" error={fieldErrors.milestone}>
            <select
              id="esf-doc-milestone"
              className={`${fieldControlClassName} h-9`}
              value={draft.milestone}
              disabled={busy}
              onChange={(event) => {
                const next = Number(event.target.value);
                setDraft((current) => ({
                  ...current,
                  milestone: next,
                  applies_to: item ? current.applies_to : defaultRegisterRequirement(next),
                }));
              }}
            >
              {ESITEFOLDER_MILESTONES.map((row) => (
                <option key={row.number} value={row.number}>
                  {String(row.number).padStart(2, "0")} — {row.label}
                </option>
              ))}
            </select>
          </Field>
          <Field label="Requirement" htmlFor="esf-doc-requirement" error={fieldErrors.applies_to}>
            <input
              id="esf-doc-requirement"
              className={fieldControlClassName}
              value={draft.applies_to}
              disabled={busy}
              autoComplete="off"
              onChange={(event) => setDraft((current) => ({ ...current, applies_to: event.target.value }))}
            />
          </Field>
          <Field label="Library" htmlFor="esf-doc-library" error={fieldErrors.library}>
            <select
              id="esf-doc-library"
              className={`${fieldControlClassName} h-9`}
              value={draft.library}
              disabled={busy}
              onChange={(event) =>
                setDraft((current) => ({
                  ...current,
                  library: event.target.value as ESiteFolderRegisterItem["library"],
                }))
              }
            >
              {LIBRARIES.map((option) => (
                <option key={option.value} value={option.value}>
                  {option.label}
                </option>
              ))}
            </select>
          </Field>
          <div className="grid gap-1.5">
            <div className="flex items-center justify-between gap-2">
              <Label id="esf-doc-subcodes-label">Sub-codes</Label>
              <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={busy}
                onClick={() =>
                  setDraft((current) => ({
                    ...current,
                    subCodes: [
                      ...current.subCodes,
                      { key: `new-${current.subCodes.length}-${Date.now()}`, from: null, tag: "", proposed: false },
                    ],
                  }))
                }
              >
                Add sub-code
              </Button>
            </div>
            <p className="text-xs text-muted-foreground">
              A renamed sub-code updates files already stored under the old tag. Removing a sub-code leaves those files on the site.
            </p>
            {draft.subCodes.length === 0 ? (
              <p className="text-sm text-muted-foreground">No sub-codes. Uploads for this document do not ask for one.</p>
            ) : (
              <ul className="grid gap-2" aria-labelledby="esf-doc-subcodes-label">
                {draft.subCodes.map((row) => (
                  <li key={row.key} className="grid gap-2 rounded-md border border-border p-2 sm:grid-cols-[minmax(0,1fr)_auto_auto] sm:items-center">
                    <input
                      className={fieldControlClassName}
                      value={row.tag}
                      disabled={busy}
                      autoComplete="off"
                      aria-label={row.from ? `Sub-code ${row.from}` : "New sub-code"}
                      placeholder="PLAN"
                      onChange={(event) =>
                        setDraft((current) => ({
                          ...current,
                          subCodes: current.subCodes.map((entry) =>
                            entry.key === row.key ? { ...entry, tag: event.target.value.toUpperCase() } : entry,
                          ),
                        }))
                      }
                    />
                    <label className="flex items-center gap-1.5 text-xs text-muted-foreground">
                      <input
                        type="checkbox"
                        checked={row.proposed}
                        disabled={busy}
                        onChange={(event) =>
                          setDraft((current) => ({
                            ...current,
                            subCodes: current.subCodes.map((entry) =>
                              entry.key === row.key ? { ...entry, proposed: event.target.checked } : entry,
                            ),
                          }))
                        }
                      />
                      Proposed
                    </label>
                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      disabled={busy}
                      aria-label={row.tag.trim() === "" ? "Remove sub-code" : `Remove ${row.tag.trim()}`}
                      onClick={() =>
                        setDraft((current) => ({
                          ...current,
                          subCodes: current.subCodes.filter((entry) => entry.key !== row.key),
                        }))
                      }
                    >
                      Remove
                    </Button>
                  </li>
                ))}
              </ul>
            )}
            {fieldErrors.sub_codes ? (
              <p className="text-sm text-destructive" role="alert">
                {fieldErrors.sub_codes}
              </p>
            ) : null}
          </div>
          {error ? (
            <p className="text-sm text-destructive" role="alert">
              {error}
            </p>
          ) : null}
          <div className="flex justify-end gap-2">
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              Cancel
            </Button>
            <Button type="submit" disabled={busy}>
              {busy ? "Saving…" : item ? "Update" : "Add document"}
            </Button>
          </div>
        </form>
      </SheetContent>
    </Sheet>
  );
}

function Field({
  label,
  htmlFor,
  error,
  children,
}: {
  label: string;
  htmlFor: string;
  error?: string;
  children: ReactNode;
}) {
  return (
    <div className="grid gap-1.5">
      <Label htmlFor={htmlFor}>{label}</Label>
      {children}
      {error ? (
        <p className="text-sm text-destructive" role="alert">
          {error}
        </p>
      ) : null}
    </div>
  );
}

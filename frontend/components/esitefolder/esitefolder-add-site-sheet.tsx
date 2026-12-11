"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { useMutation } from "@tanstack/react-query";
import { useRouter } from "next/navigation";
import { Controller, useForm } from "react-hook-form";
import { z } from "zod";

import { FormInput } from "@/components/forms/form-input";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { SelectField } from "@/components/ui/select-field";
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
} from "@/components/ui/sheet";
import { createESiteFolderSite } from "@/lib/api/modules/esitefolder-api";
import { getApiFieldErrors, getErrorMessage } from "@/lib/api/error";
import { ESITEFOLDER_MNOS, ESITEFOLDER_REGIONS } from "@/modules/esitefolder/site-options";
import { useNotificationStore } from "@/stores/notification-store";

const schema = z.object({
  anchor_site_id: z
    .string()
    .trim()
    .min(1, "Site ID is required.")
    .max(128)
    .regex(/^[A-Za-z0-9][A-Za-z0-9._-]*$/, "Use letters, numbers, dots, hyphens, or underscores."),
  tco_site_id: z.string().trim().max(128),
  search_ring: z.string().trim().max(128),
  region: z.string().trim().min(1, "Select a region."),
  mno: z.string().trim().min(1, "Select an MNO."),
});

type FormValues = z.infer<typeof schema>;

const regionOptions = ESITEFOLDER_REGIONS.map((value) => ({ value, label: value }));
const mnoOptions = ESITEFOLDER_MNOS.map((value) => ({ value, label: value }));

export function ESiteFolderAddSiteSheet({
  open,
  onOpenChange,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
}) {
  const router = useRouter();
  const notify = useNotificationStore((state) => state.push);
  const form = useForm<FormValues>({
    resolver: zodResolver(schema),
    defaultValues: {
      anchor_site_id: "",
      tco_site_id: "",
      search_ring: "",
      region: "",
      mno: "",
    },
  });

  const mutation = useMutation({
    mutationFn: createESiteFolderSite,
    onSuccess: (site) => {
      form.reset();
      onOpenChange(false);
      notify({ level: "success", title: "Site added", message: site.anchor_site_id });
      router.push(`/esitefolder/sites/${site.id}`);
    },
    onError: (error) => {
      const fieldErrors = getApiFieldErrors(error);
      let mapped = false;
      for (const [field, message] of Object.entries(fieldErrors)) {
        if (field in form.getValues()) {
          form.setError(field as keyof FormValues, { message });
          mapped = true;
        }
      }
      if (!mapped) {
        notify({ level: "error", title: "Site was not added", message: getErrorMessage(error) });
      }
    },
  });

  return (
    <Sheet
      open={open}
      onOpenChange={(next) => {
        if (!next) form.reset();
        onOpenChange(next);
      }}
    >
      <SheetContent className="w-full overflow-y-auto sm:max-w-md">
        <SheetHeader className="pr-12">
          <SheetTitle>Add site</SheetTitle>
          <SheetDescription>
            The MNO anchor site ID is the filename key. Status starts as WIP. The current milestone
            stays blank. Completion starts at 0% of the applicable site documents.
          </SheetDescription>
        </SheetHeader>
        <form
          className="flex flex-col gap-4 px-4 pb-4"
          onSubmit={form.handleSubmit((values) => {
            mutation.mutate({
              anchor_site_id: values.anchor_site_id,
              tco_site_id: values.tco_site_id || null,
              search_ring: values.search_ring || null,
              region: values.region,
              mno: values.mno,
            });
          })}
          noValidate
        >
          <FormInput
            id="esf-anchor-site-id"
            label="Site ID"
            autoComplete="off"
            aria-required="true"
            error={form.formState.errors.anchor_site_id}
            {...form.register("anchor_site_id")}
          />
          <FormInput
            id="esf-tco-site-id"
            label="TCO"
            autoComplete="off"
            error={form.formState.errors.tco_site_id}
            {...form.register("tco_site_id")}
          />
          <FormInput
            id="esf-search-ring"
            label="Search ring"
            autoComplete="off"
            error={form.formState.errors.search_ring}
            {...form.register("search_ring")}
          />
          <div className="grid gap-1.5">
            <Label htmlFor="esf-region">Region</Label>
            <Controller
              name="region"
              control={form.control}
              render={({ field }) => (
                <SelectField
                  id="esf-region"
                  value={field.value}
                  onChange={field.onChange}
                  options={regionOptions}
                  allowEmpty={false}
                  placeholder="Select a region"
                  aria-invalid={form.formState.errors.region ? true : undefined}
                />
              )}
            />
            {form.formState.errors.region ? (
              <p className="text-sm text-destructive" role="alert">
                {form.formState.errors.region.message}
              </p>
            ) : null}
          </div>
          <div className="grid gap-1.5">
            <Label htmlFor="esf-mno">MNO</Label>
            <Controller
              name="mno"
              control={form.control}
              render={({ field }) => (
                <SelectField
                  id="esf-mno"
                  value={field.value}
                  onChange={field.onChange}
                  options={mnoOptions}
                  allowEmpty={false}
                  placeholder="Select an MNO"
                  aria-invalid={form.formState.errors.mno ? true : undefined}
                />
              )}
            />
            {form.formState.errors.mno ? (
              <p className="text-sm text-destructive" role="alert">
                {form.formState.errors.mno.message}
              </p>
            ) : null}
          </div>
          <div className="flex justify-end gap-2">
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              Cancel
            </Button>
            <Button type="submit" disabled={mutation.isPending}>
              {mutation.isPending ? "Adding…" : "Add site"}
            </Button>
          </div>
        </form>
      </SheetContent>
    </Sheet>
  );
}

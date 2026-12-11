"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";

import { PermissionGate } from "@/components/layout/permission-gate";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { PageLoadingShell } from "@/components/ui/page-skeletons";
import { getErrorMessage } from "@/lib/api/error";
import { fieldControlClassName } from "@/lib/ui/field-control";
import { createESiteFolderBatch, fetchESiteFolderBatches } from "@/lib/api/modules/esitefolder-api";
import { hasPermission, permissions } from "@/lib/rbac/permissions";
import { useAuthStore } from "@/stores/auth-store";

const MNOS = ["GLOBE", "SMART", "DITO"] as const;

export function ESiteFolderBatchesPageClient() {
  const router = useRouter();
  const queryClient = useQueryClient();
  const user = useAuthStore((state) => state.user);
  const effectivePermissions = useAuthStore((state) => state.effectivePermissions);
  const scopedUser = user ? { ...user, permissions: effectivePermissions() } : null;
  const canManage = hasPermission(scopedUser, [permissions.esitefolderSitesManage]);
  const [mno, setMno] = useState<(typeof MNOS)[number]>("GLOBE");
  const [reference, setReference] = useState("");
  const [message, setMessage] = useState<string | null>(null);

  const query = useQuery({
    queryKey: ["esitefolder", "batches"],
    queryFn: fetchESiteFolderBatches,
  });

  const create = useMutation({
    mutationFn: () =>
      createESiteFolderBatch({
        mno,
        reference: reference.trim() === "" ? null : reference.trim(),
      }),
    onSuccess: async (batch) => {
      setMessage(null);
      await queryClient.invalidateQueries({ queryKey: ["esitefolder", "batches"] });
      router.push(`/esitefolder/batches/${batch.id}`);
    },
    onError: (error) => setMessage(getErrorMessage(error)),
  });

  return (
    <PermissionGate requiredPermissions={[permissions.esitefolderSitesView]}>
      <div className="space-y-6">
        <header>
          <h1 className="text-2xl font-semibold tracking-tight text-foreground">Batches</h1>
          <p className="mt-1 max-w-3xl text-sm text-muted-foreground">
            Batch documents stay on the batch. Linking a site does not copy those files onto the site, and it does not
            create a site requirement. The workbook does not name a batch reference, so leave it blank.
          </p>
        </header>

        {canManage ? (
          <section className="rounded-xl border border-border bg-card p-4 shadow-sm">
            <h2 className="text-base font-medium text-foreground">New batch</h2>
            <form
              className="mt-3 grid gap-3 sm:grid-cols-[12rem_1fr_auto] sm:items-end"
              onSubmit={(event) => {
                event.preventDefault();
                create.mutate();
              }}
            >
              <div className="space-y-2">
                <Label htmlFor="esf-batch-mno">MNO</Label>
                <select
                  id="esf-batch-mno"
                  className={`${fieldControlClassName} h-9`}
                  value={mno}
                  onChange={(event) => setMno(event.target.value as (typeof MNOS)[number])}
                >
                  {MNOS.map((option) => (
                    <option key={option} value={option}>
                      {option}
                    </option>
                  ))}
                </select>
              </div>
              <div className="space-y-2">
                <Label htmlFor="esf-batch-reference">Reference</Label>
                <Input
                  id="esf-batch-reference"
                  value={reference}
                  onChange={(event) => setReference(event.target.value)}
                  placeholder="Leave blank"
                />
              </div>
              <Button type="submit" disabled={create.isPending}>
                Create batch
              </Button>
            </form>
            {message ? (
              <p className="mt-3 text-sm text-destructive" role="alert">
                {message}
              </p>
            ) : null}
          </section>
        ) : null}

        {query.isPending ? <PageLoadingShell label="Loading batches" /> : null}
        {query.isError ? (
          <div className="rounded-xl border border-border bg-card p-4 shadow-sm" role="alert">
            <p className="text-sm text-foreground">{getErrorMessage(query.error)}</p>
            <Button type="button" className="mt-3" onClick={() => void query.refetch()}>
              Retry
            </Button>
          </div>
        ) : null}
        {query.data ? (
          query.data.length === 0 ? (
            <p className="text-sm text-muted-foreground">No batches yet.</p>
          ) : (
            <div className="overflow-x-auto rounded-xl border border-border bg-card shadow-sm">
              <table className="w-full text-left text-sm">
                <thead>
                  <tr className="border-b border-border text-xs font-medium text-muted-foreground">
                    <th scope="col" className="px-4 py-2">MNO</th>
                    <th scope="col" className="px-4 py-2">Reference</th>
                    <th scope="col" className="px-4 py-2">Sites</th>
                  </tr>
                </thead>
                <tbody>
                  {query.data.map((batch) => (
                    <tr key={batch.id} className="border-b border-border last:border-0">
                      <td className="px-4 py-2">
                        <Link href={`/esitefolder/batches/${batch.id}`} className="font-medium text-foreground underline-offset-4 hover:underline">
                          {batch.mno}
                        </Link>
                      </td>
                      <td className="px-4 py-2 text-foreground">{batch.reference ?? "—"}</td>
                      <td className="px-4 py-2 tabular-nums text-foreground">{batch.site_count}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )
        ) : null}
      </div>
    </PermissionGate>
  );
}

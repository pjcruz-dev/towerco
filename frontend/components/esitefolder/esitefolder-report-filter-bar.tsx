"use client";

import { FilterSelect } from "@/components/forms/filter-select";
import { Button } from "@/components/ui/button";
import { DatePicker } from "@/components/ui/date-picker";
import { filterBarClassName } from "@/lib/ui/field-control";
import type { ESiteFolderReportQuery } from "@/modules/esitefolder/esitefolder-reports-query";

export function ESiteFolderReportFilterBar({
  idPrefix,
  queryState,
  regions,
  codes,
  onReplace,
}: {
  idPrefix: string;
  queryState: ESiteFolderReportQuery;
  regions: string[];
  codes: Array<{ code: string; name: string }>;
  onReplace: (patch: Record<string, string | null>) => void;
}) {
  const customRange = Boolean(queryState.uploadedFrom || queryState.uploadedTo);
  const filtered = Boolean(
    queryState.region || queryState.code || customRange || queryState.period !== 30,
  );

  return (
    <div className={filterBarClassName}>
      <div>
        <FilterSelect
          id={`${idPrefix}-period`}
          label="Period"
          value={customRange ? "custom" : String(queryState.period)}
          onChange={(value) => {
            if (value === "custom") {
              return;
            }
            onReplace({ period: value === "30" ? null : value, uploaded_from: null, uploaded_to: null });
          }}
        >
          {customRange ? <option value="custom">Custom range</option> : null}
          <option value="1">Today</option>
          <option value="7">Last 7 days</option>
          <option value="30">Last 30 days</option>
          <option value="90">Last 90 days</option>
        </FilterSelect>
      </div>
      <div>
        <label htmlFor={`${idPrefix}-from`} className="text-xs font-medium text-muted-foreground">
          Uploaded from
        </label>
        <DatePicker
          id={`${idPrefix}-from`}
          value={queryState.uploadedFrom}
          onChange={(value) => onReplace({ uploaded_from: value || null, period: null })}
        />
      </div>
      <div>
        <label htmlFor={`${idPrefix}-to`} className="text-xs font-medium text-muted-foreground">
          Uploaded to
        </label>
        <DatePicker
          id={`${idPrefix}-to`}
          value={queryState.uploadedTo}
          minDate={queryState.uploadedFrom || undefined}
          onChange={(value) => onReplace({ uploaded_to: value || null, period: null })}
        />
      </div>
      <div>
        <FilterSelect
          id={`${idPrefix}-region`}
          label="Region"
          value={queryState.region}
          onChange={(value) => onReplace({ region: value || null })}
        >
          <option value="">All regions</option>
          {regions.map((region) => (
            <option key={region} value={region}>
              {region}
            </option>
          ))}
        </FilterSelect>
      </div>
      <div>
        <FilterSelect
          id={`${idPrefix}-code`}
          label="Document"
          value={queryState.code}
          onChange={(value) => onReplace({ code: value || null })}
        >
          <option value="">All documents</option>
          {codes.map((item) => (
            <option key={item.code} value={item.code}>
              {item.code} · {item.name}
            </option>
          ))}
        </FilterSelect>
      </div>
      {filtered ? (
        <Button
          type="button"
          variant="outline"
          size="sm"
          onClick={() =>
            onReplace({
              period: null,
              uploaded_from: null,
              uploaded_to: null,
              region: null,
              code: null,
            })
          }
        >
          Clear
        </Button>
      ) : null}
    </div>
  );
}

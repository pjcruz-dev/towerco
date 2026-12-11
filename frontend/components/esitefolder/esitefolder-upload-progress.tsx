export function ESiteFolderPercentRing({ percent }: { percent: number }) {
  const pct = Math.min(100, Math.max(0, Math.round(percent)));
  const radius = 28;
  const circumference = 2 * Math.PI * radius;
  const offset = circumference - (pct / 100) * circumference;

  return (
    <div className="relative h-16 w-16 shrink-0" aria-hidden="true">
      <svg className="h-16 w-16 -rotate-90" viewBox="0 0 72 72">
        <circle cx="36" cy="36" r={radius} fill="none" className="text-muted-foreground/30" stroke="currentColor" strokeWidth="6" />
        <circle
          cx="36"
          cy="36"
          r={radius}
          fill="none"
          className="text-primary transition-[stroke-dashoffset] duration-150 ease-out"
          stroke="currentColor"
          strokeWidth="6"
          strokeLinecap="round"
          strokeDasharray={circumference}
          strokeDashoffset={offset}
        />
      </svg>
      <span className="absolute inset-0 flex items-center justify-center text-sm font-semibold tabular-nums text-foreground">
        {pct}%
      </span>
    </div>
  );
}

export function ESiteFolderUploadMeter({
  percent,
  label,
  detail,
}: {
  percent: number;
  label: string;
  detail?: string | null;
}) {
  const pct = Math.min(100, Math.max(0, Math.round(percent)));

  return (
    <div
      className="flex items-center gap-3 rounded-lg border border-border bg-muted/40 px-3 py-2.5"
      role="progressbar"
      aria-valuenow={pct}
      aria-valuemin={0}
      aria-valuemax={100}
      aria-label={label}
    >
      <ESiteFolderPercentRing percent={pct} />
      <div className="min-w-0 flex-1">
        <p className="text-sm font-medium text-foreground">{label}</p>
        {detail ? <p className="truncate text-xs text-muted-foreground">{detail}</p> : null}
        <span className="mt-2 block h-1.5 overflow-hidden rounded-full bg-muted">
          <span className="block h-full rounded-full bg-primary" style={{ width: `${pct}%` }} />
        </span>
      </div>
    </div>
  );
}

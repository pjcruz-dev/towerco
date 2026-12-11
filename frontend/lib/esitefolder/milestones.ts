export const ESITEFOLDER_MILESTONES = [
  { number: 1, label: "Endorsement & planning" },
  { number: 2, label: "Site acquisition (SAQ)" },
  { number: 3, label: "Pre-construction (engineering & design)" },
  { number: 4, label: "Permitting" },
  { number: 5, label: "Construction & implementation" },
  { number: 6, label: "RFTI, site license, billing & handover" },
  { number: 7, label: "Project governance & contract controls" },
] as const;

export function esitefolderMilestoneLabel(number: number): string {
  return ESITEFOLDER_MILESTONES.find((row) => row.number === number)?.label ?? `Milestone ${number}`;
}

export function defaultRegisterRequirement(milestone: number): string {
  if (milestone === 1) return "All (per MNO batch)";
  if (milestone === 7) return "If required";
  return "All";
}

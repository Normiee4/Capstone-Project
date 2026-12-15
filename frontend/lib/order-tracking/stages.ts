import type { Tone } from "@/components/ui/workspace-ui"
import { dateTime } from "@/lib/workspace/format"
import type {
  AccountingReview,
  DealStatus,
  PoSourceType,
  PoStatus,
  StageKey,
  StageStatus,
  StageSummary,
  TimelineEventType,
} from "./types"

export const STAGE_ORDER: StageKey[] = [
  "lead_crm",
  "accounting",
  "purchasing",
  "inventory",
  "technical",
  "invoice",
  "delivery",
  "collection",
]

export const STAGE_LABELS: Record<StageKey, string> = {
  lead_crm: "Lead CRM",
  accounting: "Accounting",
  purchasing: "Purchasing",
  inventory: "Inventory",
  technical: "Technical",
  invoice: "Invoicing",
  delivery: "Delivery",
  collection: "Collection",
}

export const STAGE_ABBR: Record<StageKey, string> = {
  lead_crm: "LC",
  accounting: "AC",
  purchasing: "PU",
  inventory: "IN",
  technical: "TE",
  invoice: "IV",
  delivery: "DL",
  collection: "CO",
}

export const STAGE_STATUS_META: Record<
  StageStatus,
  { tone: Tone; label: string }
> = {
  done: { tone: "ok", label: "Done" },
  in_progress: { tone: "signal", label: "In progress" },
  partial: { tone: "signal", label: "Partial" },
  returned: { tone: "warn", label: "Returned" },
  not_required: { tone: "neutral", label: "Skipped" },
  not_started: { tone: "neutral", label: "Pending" },
}

export const DEAL_STATUS_META: Record<
  DealStatus,
  { tone: Tone; label: string }
> = {
  active: { tone: "signal", label: "Active" },
  completed: { tone: "ok", label: "Completed" },
  cancelled: { tone: "danger", label: "Cancelled" },
}

export const PO_STATUS_META: Record<PoStatus, { tone: Tone; label: string }> = {
  draft: { tone: "neutral", label: "Draft" },
  generated: { tone: "signal", label: "Generated" },
  partially_received: { tone: "warn", label: "Partially received" },
  received: { tone: "ok", label: "Received" },
  superseded: { tone: "neutral", label: "Superseded" },
  cancelled: { tone: "danger", label: "Cancelled" },
}

export const PO_SOURCE_LABELS: Record<PoSourceType, string> = {
  customer_order: "Customer order",
  reserved: "Reserved",
  restock: "Restock",
}

export const EVENT_LABELS: Record<TimelineEventType, string> = {
  "deal.imported": "Deal imported",
  "check.failed": "Check failed",
  "review.validated": "Deal validated",
  "review.approved": "Deal approved",
  "review.returned": "Deal returned",
  "po.drafted": "PO drafted",
  "po.generated": "PO generated",
  "rr.generated": "Receiving report generated",
}

// Statuses that keep a stage "open" (drives currentStage + aria-current).
const ACTIVE_STATUSES: StageStatus[] = ["in_progress", "partial", "returned"]

export function stageOf(
  stages: StageSummary[],
  key: StageKey
): StageSummary | undefined {
  return stages.find((s) => s.stage === key)
}

export function activeStageKey(stages: StageSummary[]): StageKey | null {
  for (const key of STAGE_ORDER) {
    const found = stageOf(stages, key)
    if (found && ACTIVE_STATUSES.includes(found.status)) return key
  }
  return null
}

// First stage in STAGE_ORDER with status ∈ {in_progress, partial, returned};
// else "Completed" if deal.status === "completed", else "Active".
export function currentStage(
  stages: StageSummary[],
  dealStatus: DealStatus
): { stage: StageKey | null; label: string; status: StageStatus | null } {
  const stage = activeStageKey(stages)
  if (stage) {
    return {
      stage,
      label: STAGE_LABELS[stage],
      status: stageOf(stages, stage)?.status ?? "not_started",
    }
  }
  return {
    stage: null,
    label: dealStatus === "completed" ? "Completed" : "Active",
    status: null,
  }
}

// Headline for the deal's current-stage banner on the detail page.
// Banner.tone is a different union than Tone — it takes "info", not "signal".
export function currentBanner(current: ReturnType<typeof currentStage>): {
  tone: "info" | "warn" | "danger" | "ok"
  title: string
  description: string
} {
  if (current.status === "returned") {
    return {
      tone: "warn",
      title: "Returned",
      description:
        "Awaiting re-validation — see Order activity for the reason.",
    }
  }
  if (current.status === "in_progress" || current.status === "partial") {
    return {
      tone: "info",
      title: current.label,
      description: `${STAGE_STATUS_META[current.status].label} — this stage is being worked on.`,
    }
  }
  if (current.label === "Completed") {
    return {
      tone: "ok",
      title: "Completed",
      description: "Every stage on this deal is finished.",
    }
  }
  return {
    tone: "info",
    title: "Active",
    description: "No stage is currently in progress.",
  }
}

// Panel subtitle + chip for the Accounting review block.
export function accountingState(
  review: AccountingReview | null,
  status: StageStatus
): { label: string; tone: Tone; subtitle: string } {
  if (review?.approved_at) {
    return {
      label: "Approved",
      tone: "ok",
      subtitle: `Approved ${dateTime(review.approved_at)}`,
    }
  }
  if (status === "returned") {
    return {
      label: "Returned",
      tone: "warn",
      subtitle: "Returned — awaiting re-validation",
    }
  }
  if (review?.validated_at) {
    return {
      label: "Validated",
      tone: "signal",
      subtitle: `Validated ${dateTime(review.validated_at)}`,
    }
  }
  return {
    label: "Awaiting validation",
    tone: "neutral",
    subtitle: "Awaiting validation",
  }
}

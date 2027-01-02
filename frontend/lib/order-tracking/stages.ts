import type { Tone } from "@/components/ui/workspace-ui"
import { dateTime } from "@/lib/workspace/format"
import type {
  AccountingReview,
  Cert2307Status,
  CollectionStatus,
  DealStatus,
  MovableStage,
  PoSourceType,
  PoStatus,
  ReceivingReportStatus,
  StageKey,
  StageStatus,
  StageSummary,
  TimelineEvent,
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

export const STAGE_STATUS_META: Record<
  StageStatus,
  { tone: Tone; label: string }
> = {
  done: { tone: "ok", label: "Done" },
  in_progress: { tone: "signal", label: "In progress" },
  partial: { tone: "signal", label: "Partial" },
  ready: { tone: "ok", label: "Ready to move" },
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

export const RR_STATUS_META: Record<
  ReceivingReportStatus,
  { tone: Tone; label: string }
> = {
  active: { tone: "signal", label: "Active" },
  partial: { tone: "warn", label: "Partial" },
  posted: { tone: "ok", label: "Posted" },
}

export const PO_SOURCE_LABELS: Record<PoSourceType, string> = {
  customer_order: "Customer order",
  restock: "Restock",
}

export const EVENT_LABELS: Record<TimelineEventType, string> = {
  "deal.imported": "Deal imported",
  "check.failed": "Check failed",
  "review.validated": "Deal validated",
  "review.approved": "Deal approved",
  "review.returned": "Deal returned",
  "review.held": "Deal put on hold",
  "review.released": "Hold released",
  "po.drafted": "PO drafted",
  "po.terms_updated": "PO terms changed",
  "po.generated": "PO generated",
  "rr.started": "Receiving report saved",
  "rr.generated": "Receiving report posted",
  "rr.cost_mismatch": "Supplier cost differs from PO",
  "delivery.scheduled": "Delivery scheduled",
  "delivery.confirmed": "Delivery confirmed",
  "payment.recorded": "Payment recorded",
  "collection.2307_received": "2307 received",
  "collection.completed": "Deal fully paid",
  "comment.added": "Comment added",
  "cheque.created": "Cheque created",
  "technical.approved": "Technical work approved",
  "invoice.issued": "Invoice issued",
  "stage.moved": "Moved to the next stage",
  "stage.mirrored": "Moved in Bitrix24",
  "stage.claimed": "Claimed this deal",
  "stage.released": "Released this deal",
  "stage.reassigned": "Gave this deal to someone else",
  "deal.cancelled": "Deal cancelled in Bitrix24",
}

export const MOVABLE_STAGES: MovableStage[] = [
  "accounting",
  "purchasing",
  "inventory",
  "technical",
  "invoice",
  "delivery",
  "collection",
]

export function isMovable(stage: StageKey): stage is MovableStage {
  return (MOVABLE_STAGES as StageKey[]).includes(stage)
}

// What has to happen before each stage can move (mirrors the StageReady check).
export const MOVE_NEEDS: Record<MovableStage, string> = {
  accounting: "Approve the deal before moving it.",
  purchasing: "Generate POs for every deal item before moving the deal.",
  inventory: "Receive every PO in full before moving the deal.",
  technical: "Approve the technical work before moving the deal.",
  invoice: "Issue the invoice before moving the deal.",
  delivery: "Confirm the delivery before moving the deal.",
  collection: "Record full payment and the 2307 before closing the deal.",
}

// Statuses that keep a stage "open" (drives focusStage). A ready stage stays
// the current step until someone moves the deal on.
const ACTIVE_STATUSES: StageStatus[] = [
  "in_progress",
  "partial",
  "ready",
  "returned",
]

export function stageOf<T extends StageSummary>(
  stages: T[],
  key: StageKey
): T | undefined {
  return stages.find((s) => s.stage === key)
}

export function isFinished(status: StageStatus | undefined): boolean {
  return status === "done" || status === "not_required"
}

// The step a deal is on: the first open stage, else the first unfinished one,
// else the last stage.
export function focusStage(stages: StageSummary[]): StageKey {
  const statusOf = (key: StageKey) => stageOf(stages, key)?.status
  return (
    STAGE_ORDER.find((key) =>
      ACTIVE_STATUSES.includes(statusOf(key) ?? "not_started")
    ) ??
    STAGE_ORDER.find((key) => !isFinished(statusOf(key))) ??
    STAGE_ORDER[STAGE_ORDER.length - 1]
  )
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
  if (review?.held_at) {
    return {
      label: "On hold",
      tone: "warn",
      subtitle: `On hold since ${dateTime(review.held_at)}`,
    }
  }
  if (status === "returned") {
    return {
      label: "Returned",
      tone: "warn",
      subtitle: "Returned, awaiting re-validation",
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

export const COLLECTION_STATUS_META: Record<
  CollectionStatus,
  { tone: Tone; label: string }
> = {
  unpaid: { tone: "danger", label: "Unpaid" },
  partial: { tone: "warn", label: "Partly paid" },
  paid: { tone: "ok", label: "Paid" },
}

// The server keeps a deal "partial" until the 2307 arrives, even when nothing
// is owed; say that instead of "Partly paid".
export function collectionStatusMeta(
  status: CollectionStatus,
  unpaid: string,
  cert2307: Cert2307Status
): { tone: Tone; label: string } {
  if (status === "partial" && Number(unpaid) === 0 && cert2307 === "pending") {
    return { tone: "warn", label: "Paid, waiting for the 2307" }
  }
  return COLLECTION_STATUS_META[status]
}

export const CERT_2307_LABELS: Record<Cert2307Status, string> = {
  not_required: "Not needed",
  pending: "Waiting for the 2307",
  received: "Received",
}

// The API sends "3 DAYS OVERDUE"; the page shows "3 days overdue".
export function agingState(aging: string | null): {
  tone: Tone
  label: string
} | null {
  if (!aging) return null
  const label = aging.toLowerCase().replace(/^1 days/, "1 day")
  if (aging.includes("OVERDUE")) return { tone: "danger", label }
  if (aging === "DUE TODAY") return { tone: "warn", label: "Due today" }
  return { tone: "neutral", label }
}

// Bitrix24's "Done" stage in the Operation Process pipeline.
const BITRIX_DONE_STAGE = "C1:WON"

// A mirror event sits on the stage the deal moved to, so the label names it.
export function eventLabel(event: TimelineEvent): string {
  if (event.type === "stage.mirrored") {
    return event.bitrix_stage_id === BITRIX_DONE_STAGE
      ? "Marked done in Bitrix24"
      : `Moved to ${STAGE_LABELS[event.stage]} in Bitrix24`
  }
  // Handler changes (v7.5) name the people involved.
  const from = event.from_user_name ?? "someone"
  const to = event.to_user_name ?? "someone"
  if (event.type === "stage.released") {
    if (event.reason === "unassigned") {
      return `Released from ${from}, who is no longer assigned here`
    }
    return event.from_user_id === event.user_id
      ? "Released this deal"
      : `Released this deal from ${from}`
  }
  if (event.type === "stage.reassigned") {
    if (event.to_user_id === event.user_id)
      return `Took over this deal from ${from}`
    return event.from_user_id == null
      ? `Gave this deal to ${to}`
      : `Gave this deal from ${from} to ${to}`
  }
  return EVENT_LABELS[event.type]
}

// Who did it: Bitrix24 for mirror events, else the user or the system.
export function eventActor(event: TimelineEvent): string {
  if (event.type === "stage.mirrored" || event.type === "deal.cancelled") {
    return "Bitrix24"
  }
  if (event.user_id == null) return "System"
  return event.user_name ?? `User #${event.user_id}`
}

"use client"

import { UserRound } from "lucide-react"
import { Banner, PillButton } from "@/components/ui/workspace-ui"
import {
  useSetStageHandler,
  useStageAssignees,
} from "@/lib/order-tracking/queries"
import { STAGE_LABELS } from "@/lib/order-tracking/stages"
import type {
  MovableStage,
  StageStatus,
  UserRef,
} from "@/lib/order-tracking/types"
import { useWorkspace } from "@/lib/workspace/store"

// A handler can change only while the stage is open (deal-handlers.md, v7.5).
const OPEN_STATUSES: StageStatus[] = [
  "in_progress",
  "partial",
  "returned",
  "ready",
]

export function StageHandlerBar({
  dealId,
  stage,
  status,
  dealOpen,
  handler,
  userId,
  canHandle,
  isHead,
  stagePending,
}: {
  dealId: string
  stage: MovableStage
  status: StageStatus
  dealOpen: boolean
  handler: UserRef | null
  userId: number | null
  canHandle: boolean
  isHead: boolean
  stagePending: boolean
}) {
  const { pushToast } = useWorkspace()
  const setHandler = useSetStageHandler(dealId, stage)
  const open = dealOpen && OPEN_STATUSES.includes(status)
  const assignees = useStageAssignees(dealId, stage)

  // A finished stage keeps its handler as a record; an untouched one shows nothing.
  if (!open && handler === null) return null

  const mine = handler !== null && handler.id === userId
  const label = STAGE_LABELS[stage]
  const busy = setHandler.isPending || stagePending
  const others = (assignees.data ?? []).filter(
    (person) => person.id !== handler?.id
  )

  function change(nextUserId: number | null, done: string) {
    setHandler.reset()
    setHandler.mutate(nextUserId, {
      onSuccess: () => pushToast({ tone: "ok", title: done }),
    })
  }

  return (
    <div className="space-y-3">
      {setHandler.error ? (
        <Banner
          tone="danger"
          title={
            setHandler.error.status === 409
              ? "This deal changed"
              : "Couldn't change who handles this deal"
          }
          description={setHandler.error.message}
        />
      ) : null}
      <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-border/60 bg-card px-5 py-3.5 shadow-soft dark:border-border">
        <p className="flex min-w-0 items-center gap-2 text-sm text-foreground-2">
          <UserRound
            aria-hidden="true"
            className="size-4 shrink-0 text-muted-foreground"
          />
          {handler ? (
            <span>
              {label} handled by{" "}
              <span className="font-semibold text-foreground">
                {handler.name}
              </span>
              {mine ? " (you)" : ""}
            </span>
          ) : (
            <span>
              <span className="font-semibold text-foreground">
                Nobody is handling {label} yet.
              </span>
              {canHandle && !isHead ? " Claim this deal to work on it." : ""}
            </span>
          )}
        </p>

        {open ? (
          <div className="flex flex-wrap items-center gap-2">
            {canHandle && handler === null ? (
              <PillButton
                size="sm"
                disabled={busy || userId === null}
                onClick={() => change(userId, "You are handling this deal")}
              >
                {setHandler.isPending ? "Claiming…" : "Claim deal"}
              </PillButton>
            ) : null}
            {isHead && handler !== null && !mine ? (
              <PillButton
                size="sm"
                variant="secondary"
                disabled={busy || userId === null}
                onClick={() => change(userId, "You took over this deal")}
              >
                Take over
              </PillButton>
            ) : null}
            {handler !== null && (mine || isHead) ? (
              <PillButton
                size="sm"
                variant="outline"
                disabled={busy}
                onClick={() => change(null, "The deal is unclaimed again")}
              >
                Release
              </PillButton>
            ) : null}
            {isHead && others.length > 0 ? (
              <select
                aria-label={`Give ${label} to someone`}
                value=""
                disabled={busy}
                onChange={(event) => {
                  const person = others.find(
                    (option) => option.id === Number(event.target.value)
                  )
                  if (person)
                    change(person.id, `${person.name} is handling this deal`)
                }}
                className="h-9 cursor-pointer rounded-full border border-transparent bg-muted pr-3 pl-4 text-xs text-foreground transition-[background-color,border-color,box-shadow] duration-200 outline-none hover:border-border focus-visible:border-ring/40 focus-visible:bg-card focus-visible:ring-3 focus-visible:ring-ring/15"
              >
                <option value="" disabled>
                  Give to…
                </option>
                {others.map((person) => (
                  <option key={person.id} value={person.id}>
                    {person.name}
                  </option>
                ))}
              </select>
            ) : null}
          </div>
        ) : null}
      </div>
    </div>
  )
}

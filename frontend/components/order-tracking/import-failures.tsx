"use client"

import {
  Banner,
  Panel,
  PanelHeader,
  PillButton,
} from "@/components/ui/workspace-ui"
import { checkFailure } from "@/lib/order-tracking/failures"
import { useImportFailures, useRetryImport } from "@/lib/order-tracking/queries"
import type { ImportFailure } from "@/lib/order-tracking/types"
import { useWorkspace } from "@/lib/workspace/store"
import { dateFull } from "@/lib/workspace/format"

// Won deals that did not pass the Lead CRM checks. Hidden while there are none.
export function ImportFailures() {
  const query = useImportFailures()
  const failures = query.data?.data ?? []
  const total = query.data?.total ?? 0

  if (query.isError) {
    return (
      <Banner
        tone="danger"
        title="Failed imports unavailable"
        description="The list of deals that could not be imported did not load."
        action={
          <PillButton
            variant="secondary"
            size="sm"
            onClick={() => void query.refetch()}
          >
            Retry
          </PillButton>
        }
      />
    )
  }
  if (failures.length === 0) return null

  return (
    <Panel>
      <PanelHeader
        title="Failed imports"
        subtitle={`${total} won deal${total === 1 ? "" : "s"} could not be imported${total > failures.length ? `, showing the latest ${failures.length}` : ""}. Correct the deal in its source, then retry.`}
      />
      <ul className="divide-y divide-border-soft">
        {failures.map((failure) => (
          <FailureRow key={failure.import_failure_id} failure={failure} />
        ))}
      </ul>
    </Panel>
  )
}

function FailureRow({ failure }: { failure: ImportFailure }) {
  const { pushToast } = useWorkspace()
  const retry = useRetryImport()
  const name = failure.deal_number || `Bitrix deal ${failure.bitrix_deal_id}`

  function handleRetry() {
    retry.mutate(failure.import_failure_id, {
      onSuccess: () => pushToast({ tone: "ok", title: `${name} imported` }),
      onError: (error) => {
        if (error.status === 422) {
          // The list reloads with the new reason.
          pushToast({ tone: "warn", title: `${name} still fails a check` })
          return
        }
        const { title, description } = checkFailure(error)
        pushToast({ tone: "danger", title, detail: description })
      },
    })
  }

  return (
    <li className="flex flex-col gap-3 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
      <div className="min-w-0 text-sm">
        <p className="font-semibold wrap-anywhere text-foreground">{name}</p>
        <p className="mt-0.5 text-foreground-2">{failure.reason}</p>
        <p className="mt-0.5 text-xs text-muted-foreground">
          Last tried {dateFull(failure.last_attempt_at)}, {failure.attempts}{" "}
          attempt{failure.attempts === 1 ? "" : "s"}
        </p>
      </div>
      <PillButton
        variant="secondary"
        size="sm"
        className="shrink-0 self-start sm:self-center"
        disabled={retry.isPending}
        aria-label={`Retry ${name}`}
        onClick={handleRetry}
      >
        {retry.isPending ? "Retrying…" : "Retry"}
      </PillButton>
    </li>
  )
}

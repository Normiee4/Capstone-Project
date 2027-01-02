import * as React from "react"
import { Inbox } from "lucide-react"
import { Banner, EmptyState, PillButton } from "@/components/ui/workspace-ui"
import type { PaginationMeta } from "@/lib/types"

export function DataTable({
  label,
  headers,
  isLoading,
  error,
  onRetry,
  isEmpty = false,
  emptyText = "",
  meta,
  onPage,
  children,
}: {
  label: string
  headers: string[]
  isLoading: boolean
  error: Error | null
  onRetry: () => void
  isEmpty?: boolean
  emptyText?: string
  meta?: PaginationMeta
  onPage?: (page: number) => void
  children: React.ReactNode
}) {
  if (error) {
    return (
      <div className="p-5">
        <Banner
          tone="danger"
          title="Couldn't load this list"
          description={error.message}
          action={
            <PillButton variant="secondary" size="sm" onClick={onRetry}>
              Retry
            </PillButton>
          }
        />
      </div>
    )
  }

  if (isEmpty) {
    return (
      <EmptyState
        icon={<Inbox className="size-5" />}
        title="Nothing to show"
        description={emptyText}
      />
    )
  }

  return (
    <>
      <div className="overflow-x-auto">
        <table
          aria-label={label}
          aria-busy={isLoading}
          className="w-full text-left text-sm"
        >
          <thead>
            <tr className="border-b border-border-soft text-xs text-muted-foreground">
              {headers.map((header) => (
                <th
                  key={header}
                  scope="col"
                  className="px-3 py-3 font-medium whitespace-nowrap first:pl-6 last:pr-6"
                >
                  {header}
                </th>
              ))}
            </tr>
          </thead>
          <tbody className="divide-y divide-border-soft [&_td]:px-3 [&_td]:py-3.5 [&_td:first-child]:pl-6 [&_td:last-child]:pr-6">
            {isLoading ? (
              <tr>
                <td colSpan={headers.length} className="text-muted-foreground">
                  Loading…
                </td>
              </tr>
            ) : (
              children
            )}
          </tbody>
        </table>
      </div>
      {meta && onPage && meta.last_page > 1 ? (
        <div className="flex items-center justify-between gap-3 border-t border-border-soft px-6 py-3 text-xs text-muted-foreground">
          <span>
            Page {meta.current_page} of {meta.last_page} · {meta.total} total
          </span>
          <div className="flex gap-2">
            <PillButton
              variant="secondary"
              size="sm"
              disabled={meta.current_page <= 1}
              onClick={() => onPage(meta.current_page - 1)}
            >
              Previous
            </PillButton>
            <PillButton
              variant="secondary"
              size="sm"
              disabled={meta.current_page >= meta.last_page}
              onClick={() => onPage(meta.current_page + 1)}
            >
              Next
            </PillButton>
          </div>
        </div>
      ) : null}
    </>
  )
}

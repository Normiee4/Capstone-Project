"use client"

import * as React from "react"
import { MessageSquare, X } from "lucide-react"
import {
  Banner,
  EmptyState,
  Panel,
  PanelHeader,
  PillButton,
} from "@/components/ui/workspace-ui"
import type { ApiError } from "@/lib/api/client"
import { STAGE_LABELS } from "@/lib/order-tracking/stages"
import type { StageComment } from "@/lib/order-tracking/types"
import { cn } from "@/lib/utils"
import { dateTime } from "@/lib/workspace/format"
import { useWorkspace } from "@/lib/workspace/store"
import { useCommentsContext } from "./CommentsProvider"
import { INPUT_CLASS } from "./form-field"

const MAX_BODY = 2000
const MAX_MENTIONS = 10

// The API sends "Y-m-d H:i:s"; the T makes every browser read it as local time.
export function commentTime(createdAt: string): string {
  return dateTime(createdAt.replace(" ", "T"))
}

export function StageComments() {
  const { stage, comments, isLoading, error } = useCommentsContext()

  return (
    <Panel>
      <PanelHeader
        title={`${STAGE_LABELS[stage]} comments`}
        subtitle={
          comments.length > 0
            ? `${comments.length} comment${comments.length === 1 ? "" : "s"}`
            : "Notes for the people working on this stage"
        }
      />
      {isLoading ? (
        <p
          role="status"
          aria-busy="true"
          className="px-6 py-5 text-sm text-muted-foreground"
        >
          Loading comments…
        </p>
      ) : error ? (
        <div className="px-6 py-5">
          <Banner
            tone="danger"
            title="Couldn't load the comments"
            description={error.message}
          />
        </div>
      ) : comments.length === 0 ? (
        <EmptyState
          compact
          icon={<MessageSquare className="size-5" />}
          title="No comments yet"
          description="Write the first one below. A mention adds the comment to that person's My mentions list."
        />
      ) : (
        <ol className="divide-y divide-border-soft">
          {comments.map((comment) => (
            <CommentItem key={comment.comment_id} comment={comment} />
          ))}
        </ol>
      )}
      <CommentForm />
    </Panel>
  )
}

function CommentItem({ comment }: { comment: StageComment }) {
  return (
    <li className="space-y-1.5 px-6 py-4">
      <p className="text-xs text-muted-foreground">
        <span className="font-medium text-foreground">{comment.user.name}</span>
        {" · "}
        <time dateTime={comment.created_at.replace(" ", "T")}>
          {commentTime(comment.created_at)}
        </time>
      </p>
      <p className="text-sm leading-relaxed break-words whitespace-pre-wrap text-foreground">
        {comment.body}
      </p>
      {comment.mentions.length > 0 ? (
        <p className="text-xs text-muted-foreground">
          Mentioned{" "}
          {comment.mentions
            .map((mention) => mention.name ?? "a removed user")
            .join(", ")}
        </p>
      ) : null}
    </li>
  )
}

function CommentForm() {
  const { stage, assignees, assigneesLoading, add, adding } =
    useCommentsContext()
  const { pushToast } = useWorkspace()
  const [body, setBody] = React.useState("")
  const [mentions, setMentions] = React.useState<number[]>([])
  const [error, setError] = React.useState<string | null>(null)

  const trimmed = body.trim()
  const canSubmit = !adding && trimmed.length > 0
  const available = assignees.filter((user) => !mentions.includes(user.id))
  const nameOf = (id: number) =>
    assignees.find((user) => user.id === id)?.name ?? `User ${id}`

  async function submit(event?: React.FormEvent) {
    event?.preventDefault()
    if (!canSubmit) return
    setError(null)
    try {
      await add(trimmed, mentions)
      setBody("")
      setMentions([])
    } catch (caught) {
      const message = (caught as ApiError).message
      setError(message)
      pushToast({
        tone: "danger",
        title: "Couldn't add the comment",
        detail: message,
      })
    }
  }

  return (
    <form
      onSubmit={(event) => void submit(event)}
      className="space-y-3 border-t border-border-soft px-6 py-4"
    >
      {error ? (
        <Banner tone="danger" title="Comment not added" description={error} />
      ) : null}
      <label className="block space-y-1.5">
        <span className="sr-only">Comment on {STAGE_LABELS[stage]}</span>
        <textarea
          rows={3}
          maxLength={MAX_BODY}
          value={body}
          disabled={adding}
          placeholder={`Comment on ${STAGE_LABELS[stage]}. Ctrl+Enter posts it.`}
          aria-keyshortcuts="Control+Enter Meta+Enter"
          onChange={(event) => setBody(event.target.value)}
          onKeyDown={(event) => {
            if (event.key === "Enter" && (event.ctrlKey || event.metaKey)) {
              void submit()
            }
          }}
          className={cn(INPUT_CLASS, "resize-y")}
        />
      </label>

      {mentions.length > 0 ? (
        <ul aria-label="Mentioned" className="flex flex-wrap gap-1.5">
          {mentions.map((id) => (
            <li key={id}>
              <button
                type="button"
                disabled={adding}
                onClick={() =>
                  setMentions((current) => current.filter((m) => m !== id))
                }
                aria-label={`Remove mention of ${nameOf(id)}`}
                className="inline-flex h-7 items-center gap-1 rounded-full border border-signal/40 bg-signal-soft px-2.5 text-xs font-medium text-signal transition-colors hover:border-signal"
              >
                @{nameOf(id)}
                <X aria-hidden="true" className="size-3" />
              </button>
            </li>
          ))}
        </ul>
      ) : null}

      <div className="flex flex-wrap items-center justify-between gap-2">
        <select
          aria-label="Mention someone assigned to this stage"
          value=""
          disabled={
            adding ||
            assigneesLoading ||
            available.length === 0 ||
            mentions.length >= MAX_MENTIONS
          }
          onChange={(event) => {
            const id = Number(event.target.value)
            if (id) setMentions((current) => [...current, id])
          }}
          className="h-9 max-w-full rounded-lg border border-border bg-background px-3 text-xs text-foreground-2 disabled:cursor-not-allowed disabled:opacity-60"
        >
          <option value="">
            {assigneesLoading
              ? "Loading assignees…"
              : assignees.length === 0
                ? "Nobody is assigned to this stage"
                : mentions.length >= MAX_MENTIONS
                  ? "10 mentions at most"
                  : "Mention someone"}
          </option>
          {available.map((user) => (
            <option key={user.id} value={user.id}>
              {user.name}
            </option>
          ))}
        </select>
        <div className="flex items-center gap-3">
          <span
            aria-live="polite"
            className="font-mono text-[11px] text-muted-foreground"
          >
            {trimmed.length}/{MAX_BODY}
          </span>
          <PillButton type="submit" size="sm" disabled={!canSubmit}>
            {adding ? "Posting…" : "Post comment"}
          </PillButton>
        </div>
      </div>
    </form>
  )
}

"use client"

import * as React from "react"
import type { ApiError } from "@/lib/api/client"
import {
  useAddComment,
  useComments,
  useStageAssignees,
} from "@/lib/order-tracking/queries"
import type {
  StageComment,
  StageKey,
  UserRef,
} from "@/lib/order-tracking/types"

interface CommentsContextValue {
  dealId: string
  stage: StageKey
  comments: StageComment[] // this stage's, oldest first
  isLoading: boolean
  error: ApiError | null
  // Staff assigned to the stage: the only people a comment can mention.
  assignees: UserRef[]
  assigneesLoading: boolean
  add: (body: string, mentions: number[]) => Promise<void>
  adding: boolean
}

const CommentsContext = React.createContext<CommentsContextValue | null>(null)

// Gives StageComments the comments and assignees of one stage of a deal.
export function CommentsProvider({
  dealId,
  stage,
  children,
}: {
  dealId: string
  stage: StageKey
  children: React.ReactNode
}) {
  const query = useComments(dealId)
  const assignees = useStageAssignees(dealId, stage)
  const mutation = useAddComment(dealId, stage)

  const comments = React.useMemo(
    () => (query.data ?? []).filter((comment) => comment.stage === stage),
    [query.data, stage]
  )

  const value: CommentsContextValue = {
    dealId,
    stage,
    comments,
    isLoading: query.isPending,
    error: query.error,
    assignees: assignees.data ?? [],
    assigneesLoading: assignees.isPending,
    add: async (body, mentions) => {
      await mutation.mutateAsync({
        body,
        mentions: mentions.length > 0 ? mentions : undefined,
      })
    },
    adding: mutation.isPending,
  }

  return (
    <CommentsContext.Provider value={value}>
      {children}
    </CommentsContext.Provider>
  )
}

export function useCommentsContext(): CommentsContextValue {
  const value = React.useContext(CommentsContext)
  if (!value) {
    throw new Error("useCommentsContext must be used inside CommentsProvider")
  }
  return value
}

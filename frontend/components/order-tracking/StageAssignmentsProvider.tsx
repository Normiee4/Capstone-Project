"use client"

import * as React from "react"
import type { ApiError } from "@/lib/api/client"
import { useAuth } from "@/lib/auth"
import {
  useDepartments,
  useStageAssignments,
  useUpdateStageAssignment,
} from "@/lib/order-tracking/queries"
import { STAGE_LABELS } from "@/lib/order-tracking/stages"
import type {
  DepartmentOption,
  StageAssignmentRow,
  StageKey,
} from "@/lib/order-tracking/types"
import { useWorkspace } from "@/lib/workspace/store"

interface StageAssignmentsContextValue {
  // A super admin picks the department; a head always sees their own.
  picksDepartment: boolean
  departments: DepartmentOption[]
  departmentsLoading: boolean
  departmentId: number | null
  setDepartmentId: (id: number | null) => void
  stage: StageKey | null
  rows: StageAssignmentRow[] | undefined
  isLoading: boolean
  error: ApiError | null
  retry: () => void
  savingUserId: number | null
  setAssigned: (row: StageAssignmentRow, assigned: boolean) => void
}

const StageAssignmentsContext =
  React.createContext<StageAssignmentsContextValue | null>(null)

export function StageAssignmentsProvider({
  children,
}: {
  children: React.ReactNode
}) {
  const { user } = useAuth()
  const { pushToast } = useWorkspace()
  const picksDepartment = user?.role === "super_admin"
  const [departmentId, setDepartmentId] = React.useState<number | null>(null)

  const departments = useDepartments(picksDepartment)
  const listDepartment = picksDepartment ? departmentId : null
  const list = useStageAssignments(
    listDepartment,
    !picksDepartment || departmentId !== null
  )
  const update = useUpdateStageAssignment(listDepartment)
  const stage = list.data?.stage ?? null

  function setAssigned(row: StageAssignmentRow, assigned: boolean) {
    if (!stage) return
    const label = STAGE_LABELS[stage]
    update.mutate(
      { userId: row.user_id, assigned },
      {
        onSuccess: () =>
          pushToast({
            tone: "ok",
            title: assigned
              ? `${row.name} now works on ${label}`
              : `${row.name} no longer works on ${label}`,
          }),
        onError: (error) =>
          pushToast({
            tone: "danger",
            title: `Couldn't update ${row.name}`,
            detail: error.message,
          }),
      }
    )
  }

  const value: StageAssignmentsContextValue = {
    picksDepartment,
    departments: departments.data ?? [],
    departmentsLoading: picksDepartment && departments.isPending,
    departmentId,
    setDepartmentId,
    stage,
    rows: list.data?.data,
    isLoading: list.isLoading,
    error: list.error ?? departments.error ?? null,
    retry: () => {
      void list.refetch()
      if (picksDepartment) void departments.refetch()
    },
    savingUserId: update.isPending ? (update.variables?.userId ?? null) : null,
    setAssigned,
  }

  return (
    <StageAssignmentsContext.Provider value={value}>
      {children}
    </StageAssignmentsContext.Provider>
  )
}

export function useStageAssignmentsContext() {
  const context = React.useContext(StageAssignmentsContext)
  if (!context) {
    throw new Error(
      "useStageAssignmentsContext must be used inside StageAssignmentsProvider"
    )
  }
  return context
}

"use client"

import Link from "next/link"
import { Building2, ChevronLeft, Users } from "lucide-react"
import {
  Banner,
  EmptyState,
  Panel,
  PanelHeader,
  PillButton,
} from "@/components/ui/workspace-ui"
import {
  StageAssignmentsProvider,
  useStageAssignmentsContext,
} from "@/components/order-tracking/StageAssignmentsProvider"
import { STAGE_LABELS } from "@/lib/order-tracking/stages"

export default function StageTeamPage() {
  return (
    <StageAssignmentsProvider>
      <div className="space-y-6">
        <Link
          href="/order-tracking"
          className="inline-flex items-center gap-1 text-sm font-medium text-signal hover:underline"
        >
          <ChevronLeft aria-hidden="true" className="size-4" />
          All deals
        </Link>
        <TeamPanel />
      </div>
    </StageAssignmentsProvider>
  )
}

function TeamPanel() {
  const {
    picksDepartment,
    departments,
    departmentsLoading,
    departmentId,
    setDepartmentId,
    stage,
    rows,
    isLoading,
    error,
    retry,
    savingUserId,
    setAssigned,
  } = useStageAssignmentsContext()

  const label = stage ? STAGE_LABELS[stage] : null
  const assignedCount = rows?.filter((row) => row.assigned).length ?? 0

  const subtitle =
    label && rows
      ? `${assignedCount} of ${rows.length} employee${rows.length === 1 ? "" : "s"} work on ${label}. They do the stage's work, and only the department head approves and moves deals on.`
      : "Choose which employees work on your department's stage."

  return (
    <Panel>
      <PanelHeader
        title={label ? `${label} team` : "Stage team"}
        subtitle={subtitle}
        actions={
          picksDepartment ? (
            <select
              aria-label="Department"
              value={departmentId ?? ""}
              disabled={departmentsLoading}
              onChange={(event) =>
                setDepartmentId(
                  event.target.value ? Number(event.target.value) : null
                )
              }
              className="h-10 cursor-pointer rounded-full border border-transparent bg-muted pr-3 pl-4 text-sm text-foreground transition-[background-color,border-color,box-shadow] duration-200 outline-none hover:border-border focus-visible:border-ring/40 focus-visible:bg-card focus-visible:ring-3 focus-visible:ring-ring/15"
            >
              <option value="">
                {departmentsLoading
                  ? "Loading departments…"
                  : "Choose a department"}
              </option>
              {departments.map((department) => (
                <option
                  key={department.department_id}
                  value={department.department_id}
                >
                  {department.name}
                </option>
              ))}
            </select>
          ) : null
        }
      />

      {error ? (
        <div className="px-6 py-5">
          <Banner
            tone="danger"
            title="Couldn't load the team"
            description={
              error.status === 403
                ? "Only department heads and super admins can assign stage work."
                : error.message
            }
            action={
              <PillButton variant="secondary" size="sm" onClick={retry}>
                Retry
              </PillButton>
            }
          />
        </div>
      ) : picksDepartment && departmentId === null ? (
        <EmptyState
          compact
          icon={<Building2 className="size-5" />}
          title="Choose a department"
          description="Pick a department to see its employees and who works on its stage."
        />
      ) : isLoading || !rows ? (
        <div
          aria-busy="true"
          aria-label="Loading the team"
          className="m-6 h-40 animate-pulse rounded-2xl bg-muted"
        />
      ) : !stage ? (
        <EmptyState
          compact
          icon={<Building2 className="size-5" />}
          title="This department has no Order Tracking stage"
          description="Only a department that owns a stage, such as Accounting or Delivery, assigns stage work."
        />
      ) : rows.length === 0 ? (
        <EmptyState
          compact
          icon={<Users className="size-5" />}
          title="No employees in this department"
          description="Add employees to the department in user management, then assign them here."
        />
      ) : (
        <ul className="divide-y divide-border-soft">
          {rows.map((row) => {
            const saving = savingUserId === row.user_id
            const inputId = `assign-${row.user_id}`
            return (
              <li key={row.user_id}>
                {/* The whole row is the label, so the tap target is the row, not the 16px box. */}
                <label
                  htmlFor={inputId}
                  className="flex min-h-14 cursor-pointer items-center justify-between gap-4 px-6 py-3 hover:bg-background/40 has-[:disabled]:cursor-not-allowed"
                >
                  <span className="min-w-0 text-sm font-medium text-foreground">
                    {row.name}
                    <span className="mt-0.5 block text-xs font-normal text-muted-foreground">
                      {saving
                        ? "Saving…"
                        : row.assigned
                          ? `Works on ${label}`
                          : `Does not work on ${label}`}
                    </span>
                  </span>
                  <input
                    id={inputId}
                    type="checkbox"
                    checked={row.assigned}
                    disabled={savingUserId !== null}
                    onChange={(event) => setAssigned(row, event.target.checked)}
                    className="size-4 shrink-0 cursor-pointer rounded border-input disabled:cursor-not-allowed"
                  />
                </label>
              </li>
            )
          })}
        </ul>
      )}
    </Panel>
  )
}

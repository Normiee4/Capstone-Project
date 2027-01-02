"use client"

import { useQuery } from "@tanstack/react-query"
import { DataTable } from "@/components/admin/data-table"
import { Panel, PanelHeader, StatusChip } from "@/components/ui/workspace-ui"
import { adminApi } from "@/lib/api/admin"

export default function DepartmentsPage() {
  const departments = useQuery({
    queryKey: ["departments"],
    queryFn: adminApi.departments,
  })

  return (
    <Panel>
      <PanelHeader
        title="Departments"
        subtitle="Heads, people, and modules in each department"
      />
      <DataTable
        label="Departments"
        headers={["Department", "Head", "People", "Modules", "Status"]}
        isLoading={departments.isPending}
        error={departments.error}
        onRetry={() => void departments.refetch()}
        isEmpty={departments.data?.data.length === 0}
        emptyText="No departments have been set up."
      >
        {departments.data?.data.map((department) => (
          <tr key={department.department_id}>
            <td>
              <p className="font-medium">{department.name}</p>
              <p className="text-xs text-muted-foreground">
                {department.description}
              </p>
            </td>
            <td>{department.heads.join(", ") || "None assigned"}</td>
            <td className="tabular-nums">{department.users_count}</td>
            <td className="tabular-nums">{department.modules_count}</td>
            <td>
              <StatusChip
                label={department.status === "active" ? "Active" : "Inactive"}
                tone={department.status === "active" ? "ok" : "neutral"}
              />
            </td>
          </tr>
        ))}
      </DataTable>
    </Panel>
  )
}

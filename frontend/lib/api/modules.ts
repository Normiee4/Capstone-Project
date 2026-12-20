import { apiRequest, type RequestOptions } from "./client"
import type {
  ConnectionConfig,
  ConnectionStatus,
  ImportResult,
  ModuleField,
  ModuleItem,
  ModuleOverview,
  ModulePipelineRule,
  ModuleRecord,
  ModuleStatus,
  ModuleSyncRun,
  ModuleType,
  PaginatedResponse,
  PipelineValidationResult,
} from "@/lib/types"

export interface CreateModulePayload {
  department_id: number
  name: string
  address_key: string
  aggregate_record: string
  description?: string | null
  type: ModuleType
  status?: ModuleStatus
  connection_status?: ConnectionStatus
  connection_config?: ConnectionConfig | null
  creates_deals?: boolean
  fields?: ModuleField[]
}

export interface UpdateModulePayload {
  department_id?: number
  name?: string
  address_key?: string
  aggregate_record?: string
  description?: string | null
  type?: ModuleType
  connection_status?: ConnectionStatus
  connection_config?: ConnectionConfig | null
  creates_deals?: boolean
  fields?: ModuleField[]
}

export const modulesApi = {
  list(params?: { page?: number; status?: ModuleStatus }) {
    const query = new URLSearchParams()
    if (params?.page) query.set("page", String(params.page))
    if (params?.status) query.set("status", params.status)
    const suffix = query.toString() ? `?${query.toString()}` : ""
    return apiRequest<PaginatedResponse<ModuleItem>>(`/modules${suffix}`)
  },

  async overview() {
    const res = await apiRequest<{ data: ModuleOverview }>("/modules/overview")
    return res.data
  },

  async get(moduleId: number | string) {
    const res = await apiRequest<{ data: ModuleItem } | ModuleItem>(
      `/modules/${moduleId}`
    )
    return "data" in res ? res.data : res
  },

  async create(payload: CreateModulePayload) {
    const res = await apiRequest<{ data: ModuleItem } | ModuleItem>(
      "/modules",
      {
        method: "POST",
        body: payload,
      }
    )
    return "data" in res ? res.data : res
  },

  async update(moduleId: number | string, payload: UpdateModulePayload) {
    const res = await apiRequest<{ data: ModuleItem } | ModuleItem>(
      `/modules/${moduleId}`,
      {
        method: "PUT",
        body: payload,
      }
    )
    return "data" in res ? res.data : res
  },

  async updateStatus(moduleId: number | string, status: ModuleStatus) {
    const res = await apiRequest<{ data: ModuleItem } | ModuleItem>(
      `/modules/${moduleId}/status`,
      {
        method: "PATCH",
        body: { status },
      }
    )
    return "data" in res ? res.data : res
  },

  async syncRuns(moduleId: number | string) {
    const res = await apiRequest<{ data: ModuleSyncRun[] }>(
      `/modules/${moduleId}/sync-runs`
    )
    return res.data
  },

  remove(moduleId: number | string) {
    return apiRequest<{ message: string }>(`/modules/${moduleId}`, {
      method: "DELETE",
    })
  },

  async updatePipelineRules(
    moduleId: number | string,
    rules: ModulePipelineRule[]
  ) {
    const res = await apiRequest<{ data: ModuleItem } | ModuleItem>(
      `/modules/${moduleId}/pipeline-rules`,
      {
        method: "PUT",
        body: { rules },
      }
    )
    return "data" in res ? res.data : res
  },

  async validatePipeline(
    moduleId: number | string,
    input: { records?: Record<string, unknown>[]; importFile?: File }
  ) {
    let body: FormData | { records: Record<string, unknown>[] }
    if (input.importFile) {
      const formData = new FormData()
      formData.append("import_file", input.importFile)
      body = formData
    } else {
      body = { records: input.records ?? [] }
    }

    const res = await apiRequest<{ data: PipelineValidationResult }>(
      `/modules/${moduleId}/pipeline/validate`,
      {
        method: "POST",
        body,
      }
    )
    return res.data
  },

  async importRecords(
    moduleId: number | string,
    input: { records?: Record<string, unknown>[]; importFile?: File }
  ) {
    let body: FormData | { records: Record<string, unknown>[] }
    if (input.importFile) {
      const formData = new FormData()
      formData.append("import_file", input.importFile)
      body = formData
    } else {
      body = { records: input.records ?? [] }
    }

    const res = await apiRequest<{ data: ImportResult }>(
      `/modules/${moduleId}/import`,
      {
        method: "POST",
        body,
      }
    )
    return res.data
  },

  listRecords(moduleId: number | string, page = 1, options?: RequestOptions) {
    return apiRequest<PaginatedResponse<ModuleRecord>>(
      `/modules/${moduleId}/records?page=${page}`,
      options
    )
  },

  async createRecord(
    moduleId: number | string,
    payload: {
      aggregate_key?: string | null
      status?: string
      payload: Record<string, unknown>
    }
  ) {
    const res = await apiRequest<{ data: ModuleRecord } | ModuleRecord>(
      `/modules/${moduleId}/records`,
      {
        method: "POST",
        body: payload,
      }
    )
    return "data" in res ? res.data : res
  },

  async archiveRecord(moduleId: number | string, recordId: number | string) {
    const res = await apiRequest<{ data: ModuleRecord } | ModuleRecord>(
      `/modules/${moduleId}/records/${recordId}/archive`,
      {
        method: "PATCH",
      }
    )
    return "data" in res ? res.data : res
  },
}

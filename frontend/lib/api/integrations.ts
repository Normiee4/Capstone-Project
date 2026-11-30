import { apiRequest } from "./client"
import type { CreateModulePayload } from "./modules"
import type {
  ConnectionStatus,
  ModuleItem,
  PaginatedResponse,
} from "@/lib/types"

export const integrationsApi = {
  async listExternalSystems(): Promise<ModuleItem[]> {
    const collected: ModuleItem[] = []
    let currentPage = 1
    let lastPage = 1

    do {
      const res = await apiRequest<PaginatedResponse<ModuleItem>>(
        `/integrations?page=${currentPage}`
      )
      collected.push(...res.data)
      lastPage = res.meta?.last_page ?? 1
      currentPage += 1
    } while (currentPage <= lastPage && currentPage <= 10)

    return collected.filter((item) => item.type === "external")
  },

  async connectSystem(payload: Omit<CreateModulePayload, "type">) {
    const res = await apiRequest<{ data: ModuleItem } | ModuleItem>(
      "/integrations",
      {
        method: "POST",
        body: {
          ...payload,
          type: "external",
        },
      }
    )
    return "data" in res ? res.data : res
  },

  async updateConnectionStatus(
    moduleId: number | string,
    connectionStatus: ConnectionStatus
  ) {
    const res = await apiRequest<{ data: ModuleItem } | ModuleItem>(
      `/integrations/${moduleId}`,
      {
        method: "PUT",
        body: { connection_status: connectionStatus },
      }
    )
    return "data" in res ? res.data : res
  },
}

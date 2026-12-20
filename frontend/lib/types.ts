export type UserStatus = "active" | "invited" | "disabled" | "archived"

export interface User {
  id: number
  name: string
  email: string
  status: UserStatus | string
  role: string | null
  department: string | null
  actions: string[]
  last_login_at: string | null
}

export interface AuthTokenResponse {
  user: User
  access_token: string
  refresh_token: string
  expires_in: number
}

export type ModuleType = "native" | "external"
export type ModuleStatus = "active" | "inactive"
export type ConnectionStatus = "connected" | "disconnected" | "pending" | "n/a"
export type ModuleFieldType =
  "int" | "amount" | "text" | "date" | "status" | "items"
export type PipelineRuleType = "required" | "min" | "max" | "regex" | "in"

export interface ModuleField {
  field_id?: number
  field_name: string
  field_type: ModuleFieldType
  is_required: boolean
  enum_options?: string[] | null
  sort_order?: number
}

export interface ModulePipelineRule {
  rule_id?: number
  field_name: string
  rule_type: PipelineRuleType
  rule_value: string | null
  error_message: string | null
  is_active: boolean
}

export interface ConnectionConfig {
  endpoint?: string
  protocol?: string
  auth_method?: string
  sync_interval?: string
  owner_team?: string
  notes?: string
  [key: string]: unknown
}

export interface ModuleItem {
  module_id: number
  department_id: number
  department?: string | null
  name: string
  address_key: string
  aggregate_record: string
  description: string | null
  type: ModuleType
  status: ModuleStatus
  connection_status: ConnectionStatus
  connection_config: ConnectionConfig | null
  creates_deals: boolean
  fields?: ModuleField[]
  pipeline_rules?: ModulePipelineRule[]
  created_at: string | null
  updated_at: string | null
}

export interface ModuleSyncRun {
  sync_run_id: number
  status: "success" | "partial" | "failed"
  found_count: number
  added_count: number
  updated_count: number
  rejected_count: number
  message: string | null
  started_at: string
  finished_at: string | null
}

export interface ModuleRecord {
  record_id: number
  module_id: number
  department_id: number
  assigned_to: number | null
  aggregate_key: string | null
  status: string
  payload: Record<string, unknown>
  source: string | null
  created_at: string | null
  updated_at: string | null
}

export interface SuperAdminOverview {
  role: "super_admin"
  modules: {
    total: number
    active: number
    inactive: number
    native: number
    external: number
  }
  integration_hub: {
    connected: number
    disconnected: number
    pending: number
  }
}

export interface DeptHeadOverview {
  role: "dept_head"
  department_modules: number
  active_modules: number
  kpis: {
    total_records: number
    completed_records: number
    completion_rate: number
  }
}

export interface EmployeeOverview {
  role: "employee"
  department_modules: number
  tasks: {
    total: number
    open: number
    completed: number
  }
  bandwidth: {
    active_load: number
  }
  performance: {
    completion_rate: number
  }
}

export type ModuleOverview =
  SuperAdminOverview | DeptHeadOverview | EmployeeOverview

export interface PaginationMeta {
  current_page: number
  last_page: number
  per_page: number
  total: number
}

export interface PaginatedResponse<T> {
  data: T[]
  meta?: PaginationMeta
  links?: {
    first: string | null
    last: string | null
    prev: string | null
    next: string | null
  }
}

export interface ImportResult {
  imported_count: number
  rejected_count: number
  duplicate_count: number
  errors: NonNullable<PipelineValidationResult["errors"]>
}

export interface PipelineValidationResult {
  valid_count?: number
  invalid_count?: number
  duplicate_count?: number
  /** Rows as they will be saved, after cleaning. */
  valid_rows?: Record<string, unknown>[]
  errors?: Array<{
    row?: number
    field?: string
    message?: string
    errors?: string[]
    data?: Record<string, unknown>
  }>
  [key: string]: unknown
}

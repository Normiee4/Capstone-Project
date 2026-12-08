export type RoleId = "super_admin" | "dept_head" | "employee"

export interface RolePermissions {
  manageModules: boolean
  editRules: boolean
  manageBackups: boolean
  inputRecords: boolean
  viewAll: boolean
}

export interface RoleDefinition {
  id: RoleId
  label: string
  blurb: string
  person: {
    name: string
    initials: string
  }
  perms: RolePermissions
}

export type AdapterType = "native" | "file" | "database" | "api" | "webhook"

export interface AdapterFieldDef {
  key: string
  label: string
  placeholder?: string
  type?: "text" | "select"
  options?: string[]
  required?: boolean
}

export interface AdapterDef {
  id: AdapterType
  label: string
  hint: string
  fields: AdapterFieldDef[]
}

export type FieldType = "text" | "number" | "enum" | "date" | "email"

export interface SchemaField {
  key: string
  label: string
  type: FieldType
  required: boolean
  options?: string[]
}

export interface SchemaPreset {
  id: string
  label: string
  hint: string
  fields: SchemaField[]
}

export type RuleType =
  "required" | "numeric" | "allowed" | "duplicate" | "format"

export interface ValidationRule {
  id: string
  field: string
  type: RuleType
  label: string
  enabled: boolean
  params?: {
    min?: number
    max?: number
    values?: string[]
    scope?: string
    kind?: "date" | "email"
  }
}

export interface ModuleMetricDef {
  key: string
  label: string
  type: "count" | "sum" | "sumProduct" | "distinct" | "countWhere"
  field?: string
  field2?: string
  params?: {
    values?: string[]
  }
}

export interface ModuleDashboardConfig {
  metrics: ModuleMetricDef[]
  trend?: {
    field: string
    label: string
    type: "sum" | "count"
    bucket: "day" | "period"
    days?: number
  }
  group?: {
    field: string
    label: string
    type: "sum" | "count"
    valueField?: string
  }
  panels?: Array<{
    id: string
    title: string
    sub: string
    tag: string
    columns: string[]
    sort: { field: string; dir: "asc" | "desc" }
    limit: number
  }>
}

export interface ModuleRecord {
  id: string
  _source?: string
  _ingestedAt?: string
  [key: string]: string | number | boolean | undefined
}

export interface WorkspaceModule {
  id: string
  name: string
  key: string
  kind: "native" | "external"
  owner: string
  version: string
  description: string
  status: "active" | "disabled"
  createdAt: string
  adapter: {
    type: AdapterType
    syncMode: "realtime" | "batch"
    interval: string
    connection: Record<string, string>
    mapping: Record<string, string>
  }
  schema: SchemaField[]
  rules: ValidationRule[]
  dashboard: ModuleDashboardConfig
  sharedMetrics: string[]
  source: {
    state: "up" | "down"
    lastSyncedAt: string
  }
  records: ModuleRecord[]
}

export interface ValidationFailure {
  ruleId: string
  field: string
  message: string
  value: string
}

export interface RejectedRecord {
  id: string
  moduleId: string
  source: string
  receivedAt: string
  payload: Record<string, string | number | boolean | undefined>
  reasons: ValidationFailure[]
}

export interface PipelineRun {
  id: string
  moduleId: string
  source: string
  ingested: number
  passed: number
  rejected: number
  durationMs: number
  at: string
  actor: string
}

export type MovementType = "receive" | "issue" | "adjust" | "transfer"

export interface StockMovement {
  id: string
  moduleId: string
  recordId: string
  sku: string
  itemName: string
  warehouse: string
  targetWarehouse?: string
  type: MovementType
  delta: number
  beforeQty: number
  afterQty: number
  reference: string
  note: string
  actor: string
  at: string
}

export interface BackupSnapshot {
  id: string
  createdAt: string
  trigger: "scheduled" | "manual"
  sizeMb: number
  durationSec: number
  records: number
  status: "verified" | "pending"
}

export interface BackupConfig {
  schedule: "daily" | "weekly"
  time: string
  retentionDays: number
  destination: string
}

export interface ActivityLogItem {
  at: string
  actor: string
  action: string
  detail: string
  icon: "pipeline" | "sync" | "alert" | "module" | "rule" | "backup" | "user"
}

export interface WorkspaceState {
  role: RoleId
  modules: WorkspaceModule[]
  runs: PipelineRun[]
  rejected: RejectedRecord[]
  movements: StockMovement[]
  backups: {
    config: BackupConfig
    items: BackupSnapshot[]
  }
  activity: ActivityLogItem[]
  runSeq: number
}

export interface ToastMessage {
  id: string
  tone: "info" | "ok" | "warn" | "danger"
  title: string
  detail?: string
}

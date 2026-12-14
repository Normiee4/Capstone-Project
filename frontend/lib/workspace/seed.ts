import type {
  AdapterDef,
  AdapterType,
  RoleDefinition,
  RoleId,
  SchemaPreset,
  WorkspaceModule,
  WorkspaceState,
} from "./types"

export const ROLES: Record<RoleId, RoleDefinition> = {
  super_admin: {
    id: "super_admin",
    label: "Super Admin",
    blurb: "Full platform access across all departments, modules, and users",
    person: { name: "Super Admin", initials: "SA" },
    perms: {
      manageModules: true,
      editRules: true,
      manageBackups: true,
      inputRecords: true,
      viewAll: true,
    },
  },
  dept_head: {
    id: "dept_head",
    label: "Department Head",
    blurb: "Runs pipelines, manages backups, and oversees department records",
    person: { name: "Department Head", initials: "DH" },
    perms: {
      manageModules: false,
      editRules: true,
      manageBackups: true,
      inputRecords: true,
      viewAll: true,
    },
  },
  employee: {
    id: "employee",
    label: "Department Employee",
    blurb: "Views department monitoring and enters assigned records",
    person: { name: "Department Employee", initials: "DE" },
    perms: {
      manageModules: false,
      editRules: false,
      manageBackups: false,
      inputRecords: true,
      viewAll: false,
    },
  },
}

export const ADAPTERS: Record<AdapterType, AdapterDef> = {
  native: {
    id: "native",
    label: "Native module",
    hint: "Records are entered directly inside the workspace",
    fields: [],
  },
  file: {
    id: "file",
    label: "File",
    hint: "Delimited export dropped on a schedule",
    fields: [
      {
        key: "path",
        label: "File location",
        placeholder: "/exports/module/export.csv",
        required: true,
      },
      {
        key: "delimiter",
        label: "Delimiter",
        type: "select",
        options: ["Comma", "Semicolon", "Tab", "Pipe"],
        required: true,
      },
      {
        key: "encoding",
        label: "Encoding",
        type: "select",
        options: ["UTF-8", "Windows-1252"],
        required: true,
      },
    ],
  },
  database: {
    id: "database",
    label: "Database",
    hint: "Read-only connection to an existing system of record",
    fields: [
      {
        key: "host",
        label: "Host",
        placeholder: "db.internal.local",
        required: true,
      },
      {
        key: "port",
        label: "Port",
        type: "select",
        options: ["3306", "5432", "1433"],
        required: true,
      },
      {
        key: "database",
        label: "Database name",
        placeholder: "database_name",
        required: true,
      },
      {
        key: "user",
        label: "Read-only user",
        placeholder: "readonly_user",
        required: true,
      },
    ],
  },
  api: {
    id: "api",
    label: "API",
    hint: "Records pulled from a documented endpoint",
    fields: [
      {
        key: "endpoint",
        label: "Base endpoint",
        placeholder: "https://api.example.com/v1/records",
        required: true,
      },
      {
        key: "auth",
        label: "Authentication",
        type: "select",
        options: ["Bearer token", "API key header", "OAuth 2.0 client"],
        required: true,
      },
      {
        key: "pageSize",
        label: "Page size",
        type: "select",
        options: ["50", "100", "250"],
        required: true,
      },
    ],
  },
  webhook: {
    id: "webhook",
    label: "Webhook",
    hint: "Source pushes events into a workspace receiver",
    fields: [
      {
        key: "receiver",
        label: "Receiver URL",
        placeholder: "https://workspace.example.com/hooks/module",
        required: true,
      },
      {
        key: "secret",
        label: "Signing secret",
        placeholder: "whsec_...",
        required: true,
      },
      {
        key: "events",
        label: "Subscribed events",
        type: "select",
        options: ["All events", "Created and updated", "Created only"],
        required: true,
      },
    ],
  },
}

export const SCHEMA_PRESETS: Record<string, SchemaPreset> = {
  assets: {
    id: "assets",
    label: "Asset register",
    hint: "Tracked equipment, licences and network gear",
    fields: [
      { key: "assetTag", label: "Asset tag", type: "text", required: true },
      {
        key: "description",
        label: "Description",
        type: "text",
        required: true,
      },
      {
        key: "category",
        label: "Category",
        type: "enum",
        required: true,
        options: ["Hardware", "Software", "Furniture", "Network"],
      },
      { key: "unitValue", label: "Unit value", type: "number", required: true },
      {
        key: "condition",
        label: "Condition",
        type: "enum",
        required: true,
        options: ["New", "Good", "Fair", "Retired"],
      },
      { key: "updatedAt", label: "Last updated", type: "date", required: true },
    ],
  },
  serviceRequests: {
    id: "serviceRequests",
    label: "Service request log",
    hint: "Requests captured from support channels",
    fields: [
      { key: "requestNo", label: "Request no.", type: "text", required: true },
      { key: "requester", label: "Requester", type: "text", required: true },
      {
        key: "channel",
        label: "Channel",
        type: "enum",
        required: true,
        options: ["Email", "Phone", "Walk-in", "Portal"],
      },
      {
        key: "priority",
        label: "Priority",
        type: "enum",
        required: true,
        options: ["Urgent", "High", "Normal", "Low"],
      },
      { key: "openedAt", label: "Opened at", type: "date", required: true },
    ],
  },
  fulfilment: {
    id: "fulfilment",
    label: "Order fulfilment",
    hint: "Outbound orders handed to logistics",
    fields: [
      { key: "orderRef", label: "Order ref", type: "text", required: true },
      { key: "customer", label: "Customer", type: "text", required: true },
      {
        key: "region",
        label: "Region",
        type: "enum",
        required: true,
        options: ["NCR", "Luzon", "Visayas", "Mindanao"],
      },
      { key: "value", label: "Order value", type: "number", required: true },
      {
        key: "status",
        label: "Status",
        type: "enum",
        required: true,
        options: ["Open", "Picked", "Delivered", "Returned"],
      },
      { key: "orderedAt", label: "Ordered at", type: "date", required: true },
    ],
  },
}

export const WAREHOUSES = ["Cebu Main", "Manila Hub", "Davao Depot"]
export const REGIONS = ["NCR", "Luzon", "Visayas", "Mindanao"]

export const COMPANIES = ["Client Placeholder"]
export const CONTACTS = ["contact@example.com"]
export const ITEMS: Array<[string, string, number]> = [
  ["SKU-0001", "Item Placeholder", 0],
]

export function createInitialState(): WorkspaceState {
  return {
    role: "super_admin",
    modules: [],
    runs: [],
    rejected: [],
    movements: [],
    backups: {
      config: {
        schedule: "daily",
        time: "02:00",
        retentionDays: 30,
        destination: "Not configured",
      },
      items: [],
    },
    activity: [],
    runSeq: 0,
  }
}

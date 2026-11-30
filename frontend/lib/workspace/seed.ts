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
  org_admin: {
    id: "org_admin",
    label: "Organization admin",
    blurb: "Registers modules, edits pipeline rules, configures backups",
    person: { name: "Organization Admin", initials: "OA" },
    perms: {
      manageModules: true,
      editRules: true,
      manageBackups: true,
      inputRecords: true,
      viewAll: true,
    },
  },
  user: {
    id: "user",
    label: "Department employee",
    blurb: "Reads dashboards and enters records in native modules",
    person: { name: "Department Employee", initials: "DE" },
    perms: {
      manageModules: false,
      editRules: false,
      manageBackups: false,
      inputRecords: true,
      viewAll: true,
    },
  },
  super_admin: {
    id: "super_admin",
    label: "Client super admin",
    blurb: "Read-only oversight across every registered module",
    person: { name: "Super Admin", initials: "SA" },
    perms: {
      manageModules: false,
      editRules: false,
      manageBackups: false,
      inputRecords: false,
      viewAll: true,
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
      { key: "path", label: "File location", placeholder: "/exports/module/export.csv", required: true },
      { key: "delimiter", label: "Delimiter", type: "select", options: ["Comma", "Semicolon", "Tab", "Pipe"], required: true },
      { key: "encoding", label: "Encoding", type: "select", options: ["UTF-8", "Windows-1252"], required: true },
    ],
  },
  database: {
    id: "database",
    label: "Database",
    hint: "Read-only connection to an existing system of record",
    fields: [
      { key: "host", label: "Host", placeholder: "db.internal.local", required: true },
      { key: "port", label: "Port", type: "select", options: ["3306", "5432", "1433"], required: true },
      { key: "database", label: "Database name", placeholder: "database_name", required: true },
      { key: "user", label: "Read-only user", placeholder: "readonly_user", required: true },
    ],
  },
  api: {
    id: "api",
    label: "API",
    hint: "Records pulled from a documented endpoint",
    fields: [
      { key: "endpoint", label: "Base endpoint", placeholder: "https://api.example.com/v1/records", required: true },
      { key: "auth", label: "Authentication", type: "select", options: ["Bearer token", "API key header", "OAuth 2.0 client"], required: true },
      { key: "pageSize", label: "Page size", type: "select", options: ["50", "100", "250"], required: true },
    ],
  },
  webhook: {
    id: "webhook",
    label: "Webhook",
    hint: "Source pushes events into a workspace receiver",
    fields: [
      { key: "receiver", label: "Receiver URL", placeholder: "https://workspace.example.com/hooks/module", required: true },
      { key: "secret", label: "Signing secret", placeholder: "whsec_...", required: true },
      { key: "events", label: "Subscribed events", type: "select", options: ["All events", "Created and updated", "Created only"], required: true },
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
      { key: "description", label: "Description", type: "text", required: true },
      { key: "category", label: "Category", type: "enum", required: true, options: ["Hardware", "Software", "Furniture", "Network"] },
      { key: "unitValue", label: "Unit value", type: "number", required: true },
      { key: "condition", label: "Condition", type: "enum", required: true, options: ["New", "Good", "Fair", "Retired"] },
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
      { key: "channel", label: "Channel", type: "enum", required: true, options: ["Email", "Phone", "Walk-in", "Portal"] },
      { key: "priority", label: "Priority", type: "enum", required: true, options: ["Urgent", "High", "Normal", "Low"] },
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
      { key: "region", label: "Region", type: "enum", required: true, options: ["NCR", "Luzon", "Visayas", "Mindanao"] },
      { key: "value", label: "Order value", type: "number", required: true },
      { key: "status", label: "Status", type: "enum", required: true, options: ["Open", "Picked", "Delivered", "Returned"] },
      { key: "orderedAt", label: "Ordered at", type: "date", required: true },
    ],
  },
}

export const WAREHOUSES = ["Cebu Main", "Manila Hub", "Davao Depot"]
export const REGIONS = ["NCR", "Luzon", "Visayas", "Mindanao"]

export const COMPANIES = ["Client Placeholder"]
export const CONTACTS = ["contact@example.com"]
export const ITEMS: Array<[string, string, number]> = [["SKU-0001", "Item Placeholder", 0]]

export function createInitialState(): WorkspaceState {
  const nowIso = new Date().toISOString()

  const modules: WorkspaceModule[] = [
    {
      id: "ims",
      name: "IMS",
      key: "ims",
      kind: "native",
      owner: "Operations",
      version: "2.4.0",
      description:
        "Inventory Management System — stock positions per warehouse and the workspace system of record for physical goods.",
      status: "active",
      createdAt: nowIso,
      adapter: {
        type: "native",
        syncMode: "realtime",
        interval: "On save",
        connection: {},
        mapping: {},
      },
      schema: [
        { key: "sku", label: "SKU", type: "text", required: true },
        { key: "itemName", label: "Item name", type: "text", required: true },
        { key: "qty", label: "Quantity", type: "number", required: true },
        { key: "reorderPoint", label: "Reorder point", type: "number", required: true },
        { key: "warehouse", label: "Warehouse", type: "enum", required: true, options: WAREHOUSES },
        { key: "unitCost", label: "Unit cost", type: "number", required: true },
        { key: "updatedAt", label: "Last updated", type: "date", required: true },
      ],
      rules: [
        { id: "ims-r1", field: "sku", type: "required", label: "SKU is required", enabled: true },
        { id: "ims-r2", field: "itemName", type: "required", label: "Item name is required", enabled: true },
        { id: "ims-r3", field: "qty", type: "numeric", label: "Quantity must be a number of at least 1", enabled: true, params: { min: 1 } },
        { id: "ims-r4", field: "unitCost", type: "numeric", label: "Unit cost cannot be negative", enabled: true, params: { min: 0 } },
        { id: "ims-r5", field: "warehouse", type: "allowed", label: "Warehouse must be a known location", enabled: true, params: { values: WAREHOUSES } },
        { id: "ims-r6", field: "sku", type: "duplicate", label: "SKU + warehouse must be unique in the central database", enabled: true, params: { scope: "warehouse" } },
        { id: "ims-r7", field: "updatedAt", type: "format", label: "Last updated must be a valid date", enabled: true, params: { kind: "date" } },
        { id: "ims-r8", field: "reorderPoint", type: "numeric", label: "Reorder point must be a number of at least 0", enabled: true, params: { min: 0 } },
      ],
      dashboard: {
        metrics: [
          { key: "units", label: "Units on hand", type: "sum", field: "qty" },
          { key: "value", label: "Stock value", type: "sumProduct", field: "qty", field2: "unitCost" },
          { key: "skus", label: "Active SKUs", type: "distinct", field: "sku" },
          { key: "depleted", label: "Out-of-stock lines", type: "countWhere", field: "qty", params: { values: ["0"] } },
        ],
        trend: { field: "qty", label: "Units received per day", type: "sum", bucket: "day", days: 14 },
        group: { field: "warehouse", label: "Units by warehouse", type: "sum", valueField: "qty" },
        panels: [
          {
            id: "replenishment",
            title: "Replenishment watch",
            sub: "Lowest stock lines · on hand against reorder point",
            tag: "Qty · ascending",
            columns: ["sku", "itemName", "qty", "reorderPoint", "warehouse"],
            sort: { field: "qty", dir: "asc" },
            limit: 6,
          },
        ],
      },
      sharedMetrics: ["records"],
      source: { state: "up", lastSyncedAt: "" },
      records: [],
    },
    {
      id: "sales",
      name: "Sales Operation",
      key: "sales",
      kind: "native",
      owner: "Commercial Ops",
      version: "1.9.2",
      description:
        "Order lifecycle tracking from confirmation through clearing, purchasing, invoicing, delivery, and collection.",
      status: "active",
      createdAt: nowIso,
      adapter: {
        type: "native",
        syncMode: "realtime",
        interval: "On save",
        connection: {},
        mapping: {},
      },
      schema: [
        { key: "orderRef", label: "Order ref", type: "text", required: true },
        { key: "customer", label: "Customer", type: "text", required: true },
        { key: "region", label: "Region", type: "enum", required: true, options: REGIONS },
        { key: "amount", label: "Amount", type: "number", required: true },
        { key: "status", label: "Status", type: "enum", required: true, options: ["Open", "Invoiced", "Closed", "Cancelled"] },
        { key: "placedAt", label: "Placed at", type: "date", required: true },
      ],
      rules: [
        { id: "sales-r1", field: "orderRef", type: "required", label: "Order ref is required", enabled: true },
        { id: "sales-r2", field: "customer", type: "required", label: "Customer is required", enabled: true },
        { id: "sales-r3", field: "amount", type: "numeric", label: "Amount must be a number of at least 0", enabled: true, params: { min: 0 } },
        { id: "sales-r4", field: "region", type: "allowed", label: "Region must be NCR, Luzon, Visayas, or Mindanao", enabled: true, params: { values: REGIONS } },
        { id: "sales-r5", field: "orderRef", type: "duplicate", label: "Order ref must be unique in the central database", enabled: true },
      ],
      dashboard: {
        metrics: [
          { key: "orders", label: "Total orders", type: "count" },
          { key: "revenue", label: "Order volume", type: "sum", field: "amount" },
          { key: "open", label: "Open orders", type: "countWhere", field: "status", params: { values: ["Open"] } },
          { key: "invoiced", label: "Invoiced", type: "countWhere", field: "status", params: { values: ["Invoiced"] } },
        ],
        trend: { field: "amount", label: "Order value per day", type: "sum", bucket: "day", days: 14 },
        group: { field: "region", label: "Orders by region", type: "count" },
      },
      sharedMetrics: ["records", "revenue"],
      source: { state: "up", lastSyncedAt: "" },
      records: [],
    },
    {
      id: "billing-api",
      name: "Billing API",
      key: "billing-api",
      kind: "external",
      owner: "Finance",
      version: "1.4.0",
      description: "Read-only invoice mirror pulled from the billing REST API.",
      status: "disabled",
      createdAt: nowIso,
      adapter: {
        type: "api",
        syncMode: "batch",
        interval: "Every 15 min",
        connection: {
          endpoint: "Not configured",
          auth: "Bearer token",
          pageSize: "100",
        },
        mapping: {
          invoiceNo: "invoice_number",
          customer: "client_name",
          amount: "total_php",
          status: "payment_state",
          issuedAt: "issued_timestamp",
        },
      },
      schema: [
        { key: "invoiceNo", label: "Invoice no.", type: "text", required: true },
        { key: "customer", label: "Customer", type: "text", required: true },
        { key: "amount", label: "Amount", type: "number", required: true },
        { key: "status", label: "Status", type: "enum", required: true, options: ["Paid", "Sent", "Overdue", "Draft"] },
        { key: "issuedAt", label: "Issued at", type: "date", required: true },
      ],
      rules: [
        { id: "bill-r1", field: "invoiceNo", type: "required", label: "Invoice no. is required", enabled: true },
        { id: "bill-r2", field: "amount", type: "numeric", label: "Amount must be >= 0", enabled: true, params: { min: 0 } },
      ],
      dashboard: {
        metrics: [
          { key: "count", label: "Invoices", type: "count" },
          { key: "billed", label: "Total billed", type: "sum", field: "amount" },
          { key: "overdue", label: "Overdue", type: "countWhere", field: "status", params: { values: ["Overdue"] } },
        ],
        trend: { field: "amount", label: "Billed per day", type: "sum", bucket: "day", days: 14 },
        group: { field: "status", label: "Invoices by status", type: "count" },
      },
      sharedMetrics: ["records"],
      source: { state: "up", lastSyncedAt: "" },
      records: [],
    },
    {
      id: "support-desk",
      name: "Support Desk",
      key: "support-desk",
      kind: "external",
      owner: "Customer Care",
      version: "1.1.3",
      description: "Webhook receiver capturing incoming customer support tickets.",
      status: "disabled",
      createdAt: nowIso,
      adapter: {
        type: "webhook",
        syncMode: "realtime",
        interval: "Real-time push",
        connection: {
          receiver: "Not configured",
          secret: "Not configured",
          events: "Created and updated",
        },
        mapping: {
          ticketId: "ticket_id",
          subject: "title",
          priority: "severity",
          status: "state",
          contactEmail: "requester_email",
        },
      },
      schema: [
        { key: "ticketId", label: "Ticket ID", type: "text", required: true },
        { key: "subject", label: "Subject", type: "text", required: true },
        { key: "priority", label: "Priority", type: "enum", required: true, options: ["Urgent", "High", "Normal", "Low"] },
        { key: "status", label: "Status", type: "enum", required: true, options: ["Open", "Pending", "Resolved"] },
        { key: "contactEmail", label: "Contact email", type: "email", required: true },
      ],
      rules: [
        { id: "sup-r1", field: "ticketId", type: "required", label: "Ticket ID is required", enabled: true },
        { id: "sup-r2", field: "contactEmail", type: "format", label: "Contact email must be valid", enabled: true, params: { kind: "email" } },
      ],
      dashboard: {
        metrics: [
          { key: "tickets", label: "Total tickets", type: "count" },
          { key: "open", label: "Open tickets", type: "countWhere", field: "status", params: { values: ["Open"] } },
          { key: "urgent", label: "Urgent", type: "countWhere", field: "priority", params: { values: ["Urgent"] } },
        ],
        trend: { field: "openedAt", label: "Tickets opened per day", type: "count", bucket: "day", days: 14 },
        group: { field: "priority", label: "Tickets by priority", type: "count" },
      },
      sharedMetrics: ["records"],
      source: { state: "up", lastSyncedAt: "" },
      records: [],
    },
    {
      id: "payroll-export",
      name: "Payroll Export",
      key: "payroll-export",
      kind: "external",
      owner: "HR & Payroll",
      version: "1.0.4",
      description: "Scheduled CSV file drop for monthly payroll run summaries.",
      status: "disabled",
      createdAt: nowIso,
      adapter: {
        type: "file",
        syncMode: "batch",
        interval: "Daily 03:00",
        connection: {
          path: "Not configured",
          delimiter: "Comma",
          encoding: "UTF-8",
        },
        mapping: {
          employeeId: "emp_code",
          employee: "full_name",
          period: "pay_period",
          gross: "gross_pay",
          status: "approval_status",
        },
      },
      schema: [
        { key: "employeeId", label: "Employee ID", type: "text", required: true },
        { key: "employee", label: "Employee", type: "text", required: true },
        { key: "period", label: "Period", type: "text", required: true },
        { key: "gross", label: "Gross pay", type: "number", required: true },
        { key: "status", label: "Status", type: "enum", required: true, options: ["Draft", "Approved", "Paid"] },
      ],
      rules: [
        { id: "pay-r1", field: "employeeId", type: "required", label: "Employee ID is required", enabled: true },
        { id: "pay-r2", field: "gross", type: "numeric", label: "Gross pay must be >= 0", enabled: true, params: { min: 0 } },
      ],
      dashboard: {
        metrics: [
          { key: "entries", label: "Payroll lines", type: "count" },
          { key: "gross", label: "Total gross", type: "sum", field: "gross" },
        ],
        trend: { field: "period", label: "Gross by period", type: "sum", bucket: "period" },
        group: { field: "status", label: "Lines by status", type: "count" },
      },
      sharedMetrics: ["records"],
      source: { state: "up", lastSyncedAt: "" },
      records: [],
    },
    {
      id: "crm-mirror",
      name: "CRM Mirror",
      key: "crm-mirror",
      kind: "external",
      owner: "Sales",
      version: "1.2.1",
      description: "Read-only database mirror of enterprise account pipeline stages.",
      status: "disabled",
      createdAt: nowIso,
      adapter: {
        type: "database",
        syncMode: "batch",
        interval: "Every 30 min",
        connection: {
          host: "Not configured",
          port: "5432",
          database: "Not configured",
          user: "Not configured",
        },
        mapping: {
          accountId: "id",
          account: "company_name",
          owner: "rep_name",
          stage: "deal_stage",
          value: "arr_php",
        },
      },
      schema: [
        { key: "accountId", label: "Account ID", type: "text", required: true },
        { key: "account", label: "Account", type: "text", required: true },
        { key: "owner", label: "Owner", type: "text", required: true },
        { key: "stage", label: "Stage", type: "enum", required: true, options: ["Prospect", "Qualify", "Proposal", "Negotiation", "Won", "Lost"] },
        { key: "value", label: "Value", type: "number", required: true },
      ],
      rules: [
        { id: "crm-r1", field: "accountId", type: "required", label: "Account ID is required", enabled: true },
        { id: "crm-r2", field: "value", type: "numeric", label: "Value must be >= 0", enabled: true, params: { min: 0 } },
      ],
      dashboard: {
        metrics: [
          { key: "accounts", label: "Accounts", type: "count" },
          { key: "pipeline", label: "Pipeline value", type: "sum", field: "value" },
        ],
        trend: { field: "value", label: "Pipeline updates", type: "sum", bucket: "day", days: 14 },
        group: { field: "stage", label: "Accounts by stage", type: "count" },
      },
      sharedMetrics: ["records"],
      source: { state: "up", lastSyncedAt: "" },
      records: [],
    },
  ]

  return {
    role: "org_admin",
    modules,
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

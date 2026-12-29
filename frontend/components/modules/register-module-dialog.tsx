"use client"

import * as React from "react"
import { AlertCircle, Loader2, Plus, Trash2 } from "lucide-react"
import { Button } from "@/components/ui/button"
import { Dialog } from "@/components/ui/dialog"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Select } from "@/components/ui/select"
import { Textarea } from "@/components/ui/textarea"
import { ApiError } from "@/lib/api/client"
import { modulesApi } from "@/lib/api/modules"
import { useWorkspace } from "@/lib/workspace/store"
import type {
  ConnectionStatus,
  ModuleField,
  ModuleFieldType,
  ModuleItem,
  ModuleStatus,
  ModuleType,
} from "@/lib/types"

interface DraftField {
  field_name: string
  field_type: ModuleFieldType
  is_required: boolean
  enum_options_text: string
}

interface RegisterModuleDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  defaultType?: ModuleType
  onCreated: (module: ModuleItem) => void
}

function slugifyKey(value: string) {
  return value
    .toLowerCase()
    .trim()
    .replace(/[^a-z0-9]+/g, "_")
    .replace(/^_+|_+$/g, "")
}

export function RegisterModuleDialog({
  open,
  onOpenChange,
  defaultType = "native",
  onCreated,
}: RegisterModuleDialogProps) {
  const { pushToast } = useWorkspace()
  const [departmentId, setDepartmentId] = React.useState("1")
  const [name, setName] = React.useState("")
  const [addressKey, setAddressKey] = React.useState("")
  const [addressTouched, setAddressTouched] = React.useState(false)
  const [aggregateRecord, setAggregateRecord] = React.useState("")
  const [description, setDescription] = React.useState("")
  const [type, setType] = React.useState<ModuleType>(defaultType)
  const [status, setStatus] = React.useState<ModuleStatus>("active")
  const [connectionStatus, setConnectionStatus] =
    React.useState<ConnectionStatus>("pending")
  const [endpoint, setEndpoint] = React.useState("")
  const [createsDeals, setCreatesDeals] = React.useState(false)
  const [protocol, setProtocol] = React.useState("REST")
  const [syncInterval, setSyncInterval] = React.useState("15m")
  const [fields, setFields] = React.useState<DraftField[]>([
    {
      field_name: "title",
      field_type: "text",
      is_required: true,
      enum_options_text: "",
    },
  ])
  const [error, setError] = React.useState<string | null>(null)
  const [submitting, setSubmitting] = React.useState(false)

  function handleNameChange(value: string) {
    setName(value)
    if (!addressTouched) {
      setAddressKey(slugifyKey(value))
    }
  }

  function addField() {
    setFields((prev) => [
      ...prev,
      {
        field_name: "",
        field_type: "text",
        is_required: false,
        enum_options_text: "",
      },
    ])
  }

  function updateField(index: number, patch: Partial<DraftField>) {
    setFields((prev) =>
      prev.map((field, idx) => (idx === index ? { ...field, ...patch } : field))
    )
  }

  function removeField(index: number) {
    setFields((prev) => prev.filter((_, idx) => idx !== index))
  }

  async function handleSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setError(null)
    setSubmitting(true)

    try {
      const preparedFields: ModuleField[] = fields
        .filter((f) => f.field_name.trim().length > 0)
        .map((f, index) => ({
          field_name: f.field_name.trim(),
          field_type: f.field_type,
          is_required: f.is_required,
          enum_options:
            f.field_type === "status"
              ? f.enum_options_text
                  .split(",")
                  .map((s) => s.trim())
                  .filter(Boolean)
              : undefined,
          sort_order: index,
        }))

      const created = await modulesApi.create({
        department_id: Number(departmentId) || 1,
        name: name.trim(),
        address_key: addressKey.trim(),
        aggregate_record: aggregateRecord.trim(),
        description: description.trim() || null,
        type,
        status,
        connection_status: type === "external" ? connectionStatus : "n/a",
        connection_config:
          type === "external"
            ? {
                endpoint: endpoint.trim() || undefined,
                protocol: protocol.trim() || undefined,
                sync_interval: syncInterval.trim() || undefined,
              }
            : null,
        creates_deals: createsDeals,
        fields: preparedFields,
      })

      onCreated(created)
      pushToast({
        tone: "ok",
        title:
          type === "external"
            ? "External system connected"
            : "Module registered",
        detail: created.name,
      })
      onOpenChange(false)
      setName("")
      setAddressKey("")
      setAddressTouched(false)
      setAggregateRecord("")
      setDescription("")
      setEndpoint("")
      setCreatesDeals(false)
    } catch (err) {
      const message =
        err instanceof ApiError ? err.message : "Failed to register module."
      setError(message)
      pushToast({
        tone: "danger",
        title:
          type === "external"
            ? "Couldn't connect system"
            : "Couldn't register module",
        detail: message,
      })
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <Dialog
      open={open}
      onOpenChange={onOpenChange}
      title={
        type === "external" ? "Connect external system" : "Register module"
      }
      description="Define module metadata, schema fields, and connection details."
    >
      <form onSubmit={handleSubmit} className="space-y-5">
        {error ? (
          <div
            role="alert"
            className="flex items-start gap-2.5 rounded-2xl border border-destructive/30 bg-destructive/10 px-3.5 py-2.5 text-sm text-destructive"
          >
            <AlertCircle className="mt-0.5 size-4 shrink-0" />
            <span>{error}</span>
          </div>
        ) : null}

        <div className="grid gap-4 sm:grid-cols-2">
          <div className="space-y-1.5">
            <Label htmlFor="mod-name">Module name</Label>
            <Input
              id="mod-name"
              required
              placeholder="Procurement ledger"
              value={name}
              onChange={(e) => handleNameChange(e.target.value)}
            />
          </div>

          <div className="space-y-1.5">
            <Label htmlFor="mod-key">Address key</Label>
            <Input
              id="mod-key"
              required
              placeholder="procurement_ledger"
              value={addressKey}
              onChange={(e) => {
                setAddressTouched(true)
                setAddressKey(e.target.value)
              }}
              className="font-mono"
            />
          </div>

          <div className="space-y-1.5">
            <Label htmlFor="mod-aggregate">Aggregate record</Label>
            <Input
              id="mod-aggregate"
              required
              placeholder="purchase_order"
              value={aggregateRecord}
              onChange={(e) => setAggregateRecord(e.target.value)}
              className="font-mono"
            />
          </div>

          <div className="space-y-1.5">
            <Label htmlFor="mod-dept">Department ID</Label>
            <Input
              id="mod-dept"
              type="number"
              min={1}
              required
              value={departmentId}
              onChange={(e) => setDepartmentId(e.target.value)}
            />
          </div>

          <div className="space-y-1.5">
            <Label htmlFor="mod-type">Module type</Label>
            <Select
              id="mod-type"
              value={type}
              onChange={(e) => setType(e.target.value as ModuleType)}
            >
              <option value="native">Native</option>
              <option value="external">External</option>
            </Select>
          </div>

          <div className="space-y-1.5">
            <Label htmlFor="mod-status">Status</Label>
            <Select
              id="mod-status"
              value={status}
              onChange={(e) => setStatus(e.target.value as ModuleStatus)}
            >
              <option value="active">Active</option>
              <option value="inactive">Inactive</option>
            </Select>
          </div>
        </div>

        <div className="space-y-1.5">
          <Label htmlFor="mod-desc">Description</Label>
          <Textarea
            id="mod-desc"
            placeholder="Purpose and record scope for this module."
            value={description}
            onChange={(e) => setDescription(e.target.value)}
          />
        </div>

        <label className="flex items-start gap-2.5 text-sm">
          <input
            type="checkbox"
            checked={createsDeals}
            onChange={(e) => setCreatesDeals(e.target.checked)}
            className="mt-0.5 size-4 rounded border-input"
          />
          <span>
            <span className="font-medium">
              Create Order Tracking deals from these records
            </span>
            <span className="block text-xs text-muted-foreground">
              A record with the stage Deal won becomes a deal. Saving adds the
              fields a deal needs.
            </span>
          </span>
        </label>

        {type === "external" ? (
          <div className="space-y-3 rounded-xl border border-border bg-muted/30 p-4">
            <div className="text-xs font-medium tracking-wider text-muted-foreground uppercase">
              External connection
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
              <div className="space-y-1.5 sm:col-span-2">
                <Label htmlFor="ext-endpoint">Endpoint URL</Label>
                <Input
                  id="ext-endpoint"
                  placeholder="https://erp.example.com/api/orders"
                  value={endpoint}
                  onChange={(e) => setEndpoint(e.target.value)}
                />
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="ext-protocol">Protocol</Label>
                <Select
                  id="ext-protocol"
                  value={protocol}
                  onChange={(e) => setProtocol(e.target.value)}
                >
                  <option value="REST">REST</option>
                  <option value="GraphQL">GraphQL</option>
                  <option value="Webhook">Webhook</option>
                  <option value="SFTP">SFTP</option>
                </Select>
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="ext-conn-status">Connection status</Label>
                <Select
                  id="ext-conn-status"
                  value={connectionStatus}
                  onChange={(e) =>
                    setConnectionStatus(e.target.value as ConnectionStatus)
                  }
                >
                  <option value="connected">Connected</option>
                  <option value="pending">Pending</option>
                  <option value="disconnected">Disconnected</option>
                </Select>
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="ext-sync">Sync interval</Label>
                <Input
                  id="ext-sync"
                  placeholder="15m"
                  value={syncInterval}
                  onChange={(e) => setSyncInterval(e.target.value)}
                />
              </div>
            </div>
          </div>
        ) : null}

        <div className="space-y-3">
          <div className="flex items-center justify-between">
            <Label>Schema fields</Label>
            <Button
              type="button"
              variant="outline"
              size="xs"
              onClick={addField}
            >
              <Plus className="size-3" />
              Add field
            </Button>
          </div>

          <div className="space-y-2.5">
            {fields.map((field, index) => (
              <div
                key={index}
                className="grid gap-2 rounded-xl border border-border p-3 sm:grid-cols-[1fr_120px_auto_auto]"
              >
                <Input
                  placeholder="field_name"
                  value={field.field_name}
                  onChange={(e) =>
                    updateField(index, { field_name: e.target.value })
                  }
                  className="font-mono text-xs"
                />
                <Select
                  value={field.field_type}
                  onChange={(e) =>
                    updateField(index, {
                      field_type: e.target.value as ModuleFieldType,
                    })
                  }
                >
                  <option value="text">text</option>
                  <option value="int">int</option>
                  <option value="amount">amount</option>
                  <option value="date">date</option>
                  <option value="status">status</option>
                  <option value="items">items</option>
                </Select>
                <label className="flex items-center gap-1.5 px-2 text-xs text-muted-foreground">
                  <input
                    type="checkbox"
                    checked={field.is_required}
                    onChange={(e) =>
                      updateField(index, { is_required: e.target.checked })
                    }
                    className="rounded border-input"
                  />
                  Required
                </label>
                <Button
                  type="button"
                  variant="ghost"
                  size="icon-sm"
                  onClick={() => removeField(index)}
                  aria-label="Remove field"
                >
                  <Trash2 className="size-3.5 text-muted-foreground" />
                </Button>

                {field.field_type === "status" ? (
                  <div className="sm:col-span-4">
                    <Input
                      placeholder="Enum options (comma-separated, e.g. open, approved, closed)"
                      value={field.enum_options_text}
                      onChange={(e) =>
                        updateField(index, {
                          enum_options_text: e.target.value,
                        })
                      }
                      className="text-xs"
                    />
                  </div>
                ) : null}
              </div>
            ))}
          </div>
        </div>

        <div className="flex justify-end gap-2 border-t border-border pt-4">
          <Button
            type="button"
            variant="outline"
            onClick={() => onOpenChange(false)}
            disabled={submitting}
          >
            Cancel
          </Button>
          <Button type="submit" disabled={submitting}>
            {submitting ? (
              <>
                <Loader2 className="size-4 animate-spin" />
                Saving
              </>
            ) : type === "external" ? (
              "Connect system"
            ) : (
              "Register module"
            )}
          </Button>
        </div>
      </form>
    </Dialog>
  )
}

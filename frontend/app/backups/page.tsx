"use client"

import * as React from "react"
import { useQuery, useQueryClient } from "@tanstack/react-query"
import { useMutation } from "@/hooks/use-mutation"
import {
  CalendarClock,
  Check,
  Clock,
  DatabaseBackup,
  HardDrive,
  Play,
  RotateCcw,
} from "lucide-react"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Select } from "@/components/ui/select"
import {
  Badge,
  Banner,
  EmptyState,
  MetricCard,
  Modal,
  Panel,
  PanelHeader,
  PillButton,
} from "@/components/ui/workspace-ui"
import { backupsApi, type Backup, type BackupSettings } from "@/lib/api/backups"
import { dateTime, fmtInt, relTime } from "@/lib/workspace/format"
import { useWorkspace } from "@/lib/workspace/store"

const TRIGGER_LABELS: Record<Backup["trigger"], string> = {
  manual: "Manual",
  scheduled: "Scheduled",
  "pre-restore": "Before a restore",
}

function fmtSize(bytes: number) {
  return bytes < 1024 * 1024
    ? `${Math.max(1, Math.round(bytes / 1024))} KB`
    : `${(bytes / 1024 / 1024).toFixed(1)} MB`
}

function ScheduleForm({ settings }: { settings: BackupSettings | null }) {
  const queryClient = useQueryClient()
  const { pushToast } = useWorkspace()
  const [frequency, setFrequency] = React.useState(
    settings?.frequency ?? "daily"
  )
  const [time, setTime] = React.useState(settings?.time ?? "02:00")
  const [retention, setRetention] = React.useState(
    String(settings?.retention_days ?? 30)
  )

  const save = useMutation({
    mutationFn: () =>
      backupsApi.saveSettings({
        frequency,
        time,
        timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
        retention_days: Number(retention),
      }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ["backups"] })
      pushToast({ tone: "ok", title: "Backup schedule saved" })
    },
    onError: (error) =>
      pushToast({
        tone: "danger",
        title: "Couldn't save the schedule",
        detail: error.message,
      }),
  })

  return (
    <form
      className="space-y-5 p-6"
      onSubmit={(e) => {
        e.preventDefault()
        save.mutate()
      }}
    >
      {save.error ? (
        <div role="alert">
          <Banner
            tone="danger"
            title="Couldn't save the schedule"
            description={save.error.message}
          />
        </div>
      ) : null}
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div className="space-y-1.5">
          <Label htmlFor="backup-frequency">Frequency</Label>
          <Select
            id="backup-frequency"
            value={frequency}
            onChange={(e) =>
              setFrequency(e.target.value as BackupSettings["frequency"])
            }
          >
            <option value="daily">Daily</option>
            <option value="weekly">Weekly</option>
          </Select>
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="backup-time">Run at</Label>
          <Input
            id="backup-time"
            type="time"
            required
            value={time}
            onChange={(e) => setTime(e.target.value)}
          />
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="backup-retention">Keep for (days)</Label>
          <Input
            id="backup-retention"
            type="number"
            min={1}
            max={365}
            required
            value={retention}
            onChange={(e) => setRetention(e.target.value)}
          />
        </div>
      </div>
      <PillButton
        type="submit"
        variant="secondary"
        size="sm"
        disabled={save.isPending}
      >
        <Check className="size-3.5" />
        {save.isPending ? "Saving…" : "Save schedule"}
      </PillButton>
    </form>
  )
}

function RestoreModal({
  backup,
  onClose,
}: {
  backup: Backup
  onClose: () => void
}) {
  const queryClient = useQueryClient()
  const { pushToast } = useWorkspace()
  const [confirm, setConfirm] = React.useState("")

  const restore = useMutation({
    mutationFn: () => backupsApi.restore(backup.id, confirm),
    onSuccess: () => {
      // Everything cached came from the replaced database.
      void queryClient.invalidateQueries()
      window.dispatchEvent(new Event("modules:changed"))
      pushToast({
        tone: "ok",
        title: "Database restored",
        detail: `Now at ${dateTime(backup.created_at)}`,
      })
      onClose()
    },
    onError: (error) =>
      pushToast({
        tone: "danger",
        title: "Restore failed",
        detail: error.message,
      }),
  })
  const close = () => {
    if (!restore.isPending) onClose()
  }

  return (
    <Modal
      open
      onClose={close}
      title="Restore this backup?"
      subtitle={`${dateTime(backup.created_at)} · ${fmtInt(backup.records)} records`}
      footer={
        <>
          <PillButton
            variant="secondary"
            onClick={close}
            disabled={restore.isPending}
          >
            Cancel
          </PillButton>
          <PillButton
            type="submit"
            form="restore-form"
            variant="danger"
            disabled={confirm !== "RESTORE" || restore.isPending}
          >
            {restore.isPending ? "Restoring…" : "Restore database"}
          </PillButton>
        </>
      }
    >
      <form
        id="restore-form"
        className="space-y-4"
        onSubmit={(e) => {
          e.preventDefault()
          if (confirm === "RESTORE") restore.mutate()
        }}
      >
        {restore.error ? (
          <div role="alert">
            <Banner
              tone="danger"
              title="The database was not restored"
              description={restore.error.message}
            />
          </div>
        ) : null}
        <Banner
          tone="danger"
          title="This replaces all current data"
          description="Orders, records, users and modules return to how they were at this time. The current data is backed up first, so you can undo this."
        />
        <div className="space-y-1.5">
          <Label htmlFor="restore-confirm">Type RESTORE to confirm</Label>
          <Input
            id="restore-confirm"
            autoComplete="off"
            value={confirm}
            onChange={(e) => setConfirm(e.target.value)}
          />
        </div>
      </form>
    </Modal>
  )
}

export default function BackupsPage() {
  const queryClient = useQueryClient()
  const { pushToast } = useWorkspace()
  const [target, setTarget] = React.useState<Backup | null>(null)

  const backups = useQuery({ queryKey: ["backups"], queryFn: backupsApi.list })
  const create = useMutation({
    mutationFn: backupsApi.create,
    onSuccess: (res) => {
      void queryClient.invalidateQueries({ queryKey: ["backups"] })
      pushToast({
        tone: "ok",
        title: "Backup created",
        detail: `${fmtInt(res.data.records)} records saved`,
      })
    },
    onError: (error) =>
      pushToast({
        tone: "danger",
        title: "Backup failed",
        detail: error.message,
      }),
  })

  if (backups.isPending) {
    return <p className="text-sm text-muted-foreground">Loading backups…</p>
  }

  if (backups.error) {
    return (
      <Banner
        tone="danger"
        title="Couldn't load backups"
        description={backups.error.message}
        action={
          <PillButton
            variant="secondary"
            size="sm"
            onClick={() => void backups.refetch()}
          >
            Retry
          </PillButton>
        }
      />
    )
  }

  const { data: items, settings, disk } = backups.data
  const latest = items[0]

  return (
    <div className="space-y-6">
      <section className="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">
        <MetricCard
          label="Last backup"
          value={latest ? relTime(latest.created_at) : "—"}
          note={latest ? dateTime(latest.created_at) : "No backups yet"}
          accent
          icon={<Clock />}
        />
        <MetricCard
          label="Backups kept"
          value={fmtInt(items.length)}
          note="Available to restore"
          icon={<DatabaseBackup />}
        />
        <MetricCard
          label="Total size"
          value={
            items.length ? fmtSize(items.reduce((t, i) => t + i.size, 0)) : "—"
          }
          note={
            disk === "s3"
              ? "Stored in Amazon S3"
              : "Stored on this server for testing"
          }
          icon={<HardDrive />}
        />
        <MetricCard
          label="Schedule"
          value={
            settings
              ? settings.frequency === "daily"
                ? "Daily"
                : "Weekly"
              : "Off"
          }
          note={
            settings
              ? `${settings.time} (${settings.timezone}), kept ${settings.retention_days} days`
              : "Save a schedule to turn it on"
          }
          icon={<CalendarClock />}
        />
      </section>

      <Panel>
        <PanelHeader
          title="Backup schedule"
          subtitle="Covers the whole database, across every department"
        />
        <ScheduleForm settings={settings} />
      </Panel>

      <Panel>
        <PanelHeader
          title="Backup history"
          subtitle="Newest first"
          actions={
            <PillButton
              size="sm"
              disabled={create.isPending}
              onClick={() => create.mutate()}
            >
              <Play className="size-3.5" />
              {create.isPending ? "Backing up…" : "Back up now"}
            </PillButton>
          }
        />
        {items.length === 0 ? (
          <EmptyState
            icon={<DatabaseBackup className="size-5" />}
            title="No backups yet"
            description="Select Back up now to create the first one."
          />
        ) : (
          <div className="overflow-x-auto">
            <table
              aria-label="Backup history"
              className="w-full text-left text-sm"
            >
              <thead>
                <tr className="border-b border-border-soft text-xs text-muted-foreground">
                  {["Created", "Type", "Records", "Size", "Action"].map((h) => (
                    <th
                      key={h}
                      scope="col"
                      className="px-3 py-3 font-medium first:pl-6 last:pr-6"
                    >
                      {h}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody className="divide-y divide-border-soft">
                {items.map((item) => (
                  <tr key={item.id}>
                    <td className="py-3.5 pr-3 pl-6">
                      {dateTime(item.created_at)}
                      <span className="block text-xs text-muted-foreground">
                        {relTime(item.created_at)}
                      </span>
                    </td>
                    <td className="px-3 py-3.5">
                      <Badge
                        variant={
                          item.trigger === "manual" ? "native" : "neutral"
                        }
                      >
                        {TRIGGER_LABELS[item.trigger]}
                      </Badge>
                    </td>
                    <td className="px-3 py-3.5 tabular-nums">
                      {fmtInt(item.records)}
                    </td>
                    <td className="px-3 py-3.5 tabular-nums">
                      {fmtSize(item.size)}
                    </td>
                    <td className="py-3.5 pr-6 pl-3">
                      <PillButton
                        variant="secondary"
                        size="sm"
                        onClick={() => setTarget(item)}
                      >
                        <RotateCcw className="size-3" /> Restore
                      </PillButton>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Panel>

      {target ? (
        <RestoreModal backup={target} onClose={() => setTarget(null)} />
      ) : null}
    </div>
  )
}

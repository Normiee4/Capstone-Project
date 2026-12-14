"use client"

import * as React from "react"
import {
  CalendarClock,
  Check,
  Clock,
  DatabaseBackup,
  HardDrive,
  Lock,
  Play,
  RotateCcw,
  ShieldAlert,
} from "lucide-react"
import { useWorkspace } from "@/lib/workspace/store"
import {
  dateTime,
  fmtClock,
  fmtInt,
  fmtMb,
  relTime,
} from "@/lib/workspace/format"
import {
  Badge,
  Banner,
  EmptyState,
  MetricCard,
  Modal,
  Panel,
  PanelHeader,
  PillButton,
  StatusChip,
} from "@/components/ui/workspace-ui"

export default function BackupsPage() {
  const { state, can, saveBackupConfig, runBackupNow, restoreBackup } =
    useWorkspace()

  const canManage = can("manageBackups")
  const cfg = state.backups.config
  const items = state.backups.items
  const latest = items[0]
  const totalMb = items.reduce((acc, i) => acc + i.sizeMb, 0)

  const [draft, setDraft] = React.useState<{
    schedule?: "daily" | "weekly"
    time?: string
    retentionDays?: string
    destination?: string
  }>({})
  const [restoreTarget, setRestoreTarget] = React.useState<string | null>(null)

  const schedule = draft.schedule ?? cfg.schedule
  const time = draft.time ?? cfg.time
  const retentionDays = draft.retentionDays ?? String(cfg.retentionDays)
  const destination = draft.destination ?? cfg.destination

  function handleSaveSchedule(e: React.FormEvent) {
    e.preventDefault()
    saveBackupConfig({
      schedule,
      time,
      retentionDays: Math.max(1, Number(retentionDays) || 30),
      destination: destination.trim() || "Not configured",
    })
    setDraft({})
  }

  return (
    <div className="space-y-6">
      <section className="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">
        <MetricCard
          label="Last snapshot"
          value={latest ? relTime(latest.createdAt) : "—"}
          note={latest ? latest.id : "No snapshot recorded yet"}
          accent
          icon={<Clock />}
        />
        <MetricCard
          label="Retained snapshots"
          value={fmtInt(items.length)}
          note="Verified central DB points"
          icon={<DatabaseBackup />}
        />
        <MetricCard
          label="Total storage"
          value={items.length ? fmtMb(totalMb) : "0 MB"}
          note="Across retained snapshots"
          icon={<HardDrive />}
        />
        <MetricCard
          label="Retention window"
          value={fmtInt(cfg.retentionDays)}
          unit="days"
          note={`${cfg.schedule} at ${cfg.time}`}
          icon={<CalendarClock />}
        />
      </section>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-[1.15fr_0.85fr]">
        {/* Schedule Configuration */}
        <Panel>
          <PanelHeader
            title="Backup schedule"
            subtitle="Applies to every registered module in one central database"
            actions={
              canManage ? (
                <StatusChip label="Editable" tone="ok" />
              ) : (
                <Badge variant="neutral">
                  <Lock className="size-3" /> Admin only
                </Badge>
              )
            }
          />
          <form onSubmit={handleSaveSchedule} className="space-y-5 p-6">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
              <label className="block space-y-1.5">
                <span className="text-xs font-medium text-foreground-2">
                  Frequency
                </span>
                <select
                  disabled={!canManage}
                  value={schedule}
                  onChange={(e) =>
                    setDraft((d) => ({
                      ...d,
                      schedule: e.target.value as "daily" | "weekly",
                    }))
                  }
                  className="w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground disabled:opacity-60"
                >
                  <option value="daily">Daily</option>
                  <option value="weekly">Weekly</option>
                </select>
              </label>

              <label className="block space-y-1.5">
                <span className="text-xs font-medium text-foreground-2">
                  Run at (24h)
                </span>
                <input
                  type="time"
                  disabled={!canManage}
                  value={time}
                  onChange={(e) =>
                    setDraft((d) => ({ ...d, time: e.target.value }))
                  }
                  className="w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground disabled:opacity-60"
                />
              </label>

              <label className="block space-y-1.5">
                <span className="text-xs font-medium text-foreground-2">
                  Retention (days)
                </span>
                <input
                  type="number"
                  min={1}
                  disabled={!canManage}
                  value={retentionDays}
                  onChange={(e) =>
                    setDraft((d) => ({ ...d, retentionDays: e.target.value }))
                  }
                  className="w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground disabled:opacity-60"
                />
              </label>
            </div>

            <label className="block space-y-1.5">
              <span className="text-xs font-medium text-foreground-2">
                Storage destination
              </span>
              <input
                type="text"
                disabled={!canManage}
                value={destination}
                onChange={(e) =>
                  setDraft((d) => ({ ...d, destination: e.target.value }))
                }
                placeholder="e.g. s3://bucket-name/region"
                className="w-full rounded-xl border border-border bg-background px-3 py-2 font-mono text-xs text-foreground disabled:opacity-60"
              />
            </label>

            {canManage ? (
              <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border-soft pt-4">
                <PillButton type="submit" variant="secondary" size="sm">
                  <Check className="size-3.5" /> Save schedule
                </PillButton>
                <PillButton
                  type="button"
                  variant="primary"
                  size="sm"
                  onClick={runBackupNow}
                >
                  <Play className="size-3.5" /> Run backup now
                </PillButton>
              </div>
            ) : (
              <p className="border-t border-border-soft pt-3 text-xs text-muted-foreground">
                Only the Organization admin can edit the schedule or trigger a
                manual snapshot.
              </p>
            )}
          </form>
        </Panel>

        {/* Restore Danger Zone */}
        <Panel danger>
          <PanelHeader
            title="Restore a snapshot"
            subtitle="Destructive — rolls back the central database to a chosen snapshot"
            actions={<ShieldAlert className="size-4 text-danger-text" />}
          />
          <div className="space-y-4 p-6">
            <Banner
              tone="danger"
              title="Restoring replaces current data"
              description="Every module serves the snapshot contents after a restore. Records, rule edits, and pipeline runs recorded after the snapshot timestamp are excluded."
            />
            <p className="text-xs leading-relaxed text-muted-foreground">
              Select <strong>Restore</strong> on any verified snapshot in the
              history table below. You will be asked to confirm before any
              rollback is logged.
            </p>
          </div>
        </Panel>
      </div>

      {/* Snapshot History */}
      <Panel>
        <PanelHeader
          title="Snapshot history"
          subtitle="Verified restore points captured for the central database"
          actions={
            <StatusChip
              label={
                items.length
                  ? `Retention ${cfg.retentionDays}d`
                  : "No snapshots"
              }
              tone={items.length ? "ok" : "neutral"}
            />
          }
        />
        {items.length === 0 ? (
          <div className="p-6">
            <EmptyState
              icon={<DatabaseBackup className="size-5" />}
              title="No snapshots yet"
              description="Trigger a manual backup to create your first verified snapshot of the central database."
              action={
                canManage ? (
                  <PillButton size="sm" onClick={runBackupNow}>
                    <Play className="size-3.5" /> Run backup now
                  </PillButton>
                ) : undefined
              }
            />
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead>
                <tr className="border-b border-border-soft bg-background/40 text-muted-foreground">
                  <th className="py-3 pr-3 pl-6 font-semibold">Snapshot ID</th>
                  <th className="px-3 py-3 font-semibold">Created</th>
                  <th className="px-3 py-3 font-semibold">Trigger</th>
                  <th className="px-3 py-3 text-right font-semibold">Size</th>
                  <th className="px-3 py-3 text-right font-semibold">
                    Duration
                  </th>
                  <th className="px-3 py-3 text-right font-semibold">
                    Records
                  </th>
                  <th className="px-3 py-3 font-semibold">Status</th>
                  <th className="py-3 pr-6 pl-3 text-right font-semibold">
                    Action
                  </th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border-soft">
                {items.map((item) => (
                  <tr key={item.id} className="hover:bg-background/40">
                    <td className="py-3.5 pr-3 pl-6 font-mono font-semibold text-foreground">
                      {item.id}
                    </td>
                    <td className="px-3 py-3.5">
                      <span className="text-foreground-2">
                        {dateTime(item.createdAt)}
                      </span>
                      <span className="block text-[11px] text-muted-foreground">
                        {relTime(item.createdAt)}
                      </span>
                    </td>
                    <td className="px-3 py-3.5">
                      <Badge
                        variant={
                          item.trigger === "manual" ? "native" : "neutral"
                        }
                      >
                        {item.trigger === "manual" ? "Manual" : "Scheduled"}
                      </Badge>
                    </td>
                    <td className="px-3 py-3.5 text-right font-mono tabular-nums">
                      {fmtMb(item.sizeMb)}
                    </td>
                    <td className="px-3 py-3.5 text-right font-mono tabular-nums">
                      {fmtClock(item.durationSec)}
                    </td>
                    <td className="px-3 py-3.5 text-right font-mono tabular-nums">
                      {fmtInt(item.records)}
                    </td>
                    <td className="px-3 py-3.5">
                      <Badge variant="ok">Verified</Badge>
                    </td>
                    <td className="py-3.5 pr-6 pl-3 text-right">
                      {canManage ? (
                        <PillButton
                          variant="secondary"
                          size="sm"
                          onClick={() => setRestoreTarget(item.id)}
                        >
                          <RotateCcw className="size-3" /> Restore
                        </PillButton>
                      ) : (
                        <Badge variant="neutral">
                          <Lock className="size-3" /> Admin only
                        </Badge>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Panel>

      <Modal
        open={Boolean(restoreTarget)}
        onClose={() => setRestoreTarget(null)}
        title="Confirm database restore"
        subtitle="This action rolls back the central database state."
      >
        <div className="space-y-4">
          <p className="text-sm text-foreground-2">
            Are you sure you want to restore snapshot{" "}
            <span className="font-mono font-semibold text-foreground">
              {restoreTarget}
            </span>
            ? Changes made after this snapshot was captured will not be
            included.
          </p>
          <div className="flex justify-end gap-2">
            <PillButton
              variant="ghost"
              size="sm"
              onClick={() => setRestoreTarget(null)}
            >
              Cancel
            </PillButton>
            <PillButton
              variant="danger"
              size="sm"
              onClick={() => {
                if (restoreTarget) restoreBackup(restoreTarget)
                setRestoreTarget(null)
              }}
            >
              Confirm restore
            </PillButton>
          </div>
        </div>
      </Modal>
    </div>
  )
}

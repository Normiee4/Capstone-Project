import { apiRequest } from "./client"

export interface Backup {
  id: string
  created_at: string
  trigger: "manual" | "scheduled" | "pre-restore"
  records: number
  size: number
}

export interface BackupSettings {
  frequency: "daily" | "weekly"
  time: string
  timezone: string
  retention_days: number
}

export const backupsApi = {
  list: () =>
    apiRequest<{
      data: Backup[]
      settings: BackupSettings | null
      disk: string
    }>("/backups"),
  create: () => apiRequest<{ data: Backup }>("/backups", { method: "POST" }),
  restore: (id: string, confirm: string) =>
    apiRequest<{ safety_backup: Backup }>(`/backups/${id}/restore`, {
      method: "POST",
      body: { confirm },
    }),
  saveSettings: (body: BackupSettings) =>
    apiRequest<{ settings: BackupSettings }>("/backups/settings", {
      method: "PUT",
      body,
    }),
}

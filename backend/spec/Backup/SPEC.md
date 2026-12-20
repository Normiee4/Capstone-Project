# `Backup & Restore` Specification

- **Status:** `Implemented`
- **Module / Domain:** `Backup`, plus import file storage in `ModuleRegistry`
- **Methodology:** Spec-Driven Development (SDD) + Test-Driven Development (TDD)

---

## 1. Problem & Solution

- **Problem:** The Backups page was a browser-only demo. It saved nothing and could not restore anything. Import files were discarded after being read.
- **Solution:** Real whole-database backups, restore, a schedule, and stored import files. Files go to a local folder until S3 is connected.
- **Use Case:** The Super Admin creates a backup, makes changes, then restores the backup to return to the earlier state.

---

## 2. User Stories

1. As a `super_admin`, I want to back up the database on demand so that I can undo a mistake.
2. As a `super_admin`, I want scheduled backups with a retention period so that I do not have to remember.
3. As a `super_admin`, I want to restore a backup, with the current data saved first, so that a restore can be undone.
4. As a `super_admin`, I want original import files kept so that imported records can be traced to their source.

---

## 3. Data Model & Schema

No new tables. Files on the default disk are the source of truth, so the list survives losing the database.

| Path under `backend/storage/app/private` | Content |
| --- | --- |
| `backups/backup_<UTC time>_<trigger>_<records>_<random>.jsonl.gz` | One backup. Trigger is `manual`, `scheduled` or `pre-restore` |
| `backups/settings.json` | Schedule: frequency, time, timezone, retention |
| `imports/<module_id>/<UTC time>_<random>_<name>.csv` | Original import file |
| `imports/<module_id>/cleaned/<same name>` | Rows saved, after cleaning |
| `imports/<module_id>/rejected/<same name>` | Rejected rows with the reason, if any |

Laravel creates the folders on first use. They are ignored by Git.

### Backup file
Gzipped JSON lines: a header with the migration list, one `[table, row]` line per record, and a footer with the record count.

### Not included
`migrations`, `cache`, `cache_locks`, `sessions`, `jobs`, `job_batches`, `failed_jobs`, `personal_access_tokens`, `password_reset_tokens`, `invitation_tokens`, `audit_logs`. Sign-ins stay valid, and audit history is never rewound. Stored import files are not included either.

---

## 4. Roles, Permissions & Authorization

| Role | Action | Scope | Notes |
| --- | --- | --- | --- |
| `super_admin` | `backups.manage` | `all` | Full access |
| `dept_head` | `backups.manage` | `department` | Refused. Backups cover every department |
| `employee` | none | | No access |

### Guardrails
- Restore requires `confirm: "RESTORE"`.
- The file is fully checked before any data is deleted. Damaged, incomplete or different-version backups return `422`.
- The current data is backed up before every restore.
- A restore runs in one transaction. If it fails, the current data stays.
- Only one backup or restore runs at a time; another returns `409`.

---

## 5. API Endpoints & Contracts

All paths start with `/api/v1/backups` and use `auth:sanctum`, `user.active` and `can:backups.manage`.

| Method | Endpoint | Request | Response |
| --- | --- | --- | --- |
| `GET` | `/` | none | `200` `{ data, settings, disk }` |
| `POST` | `/` | none | `201` `{ data }` |
| `POST` | `/{backup}/restore` | `confirm` | `200` `{ safety_backup }` |
| `PUT` | `/settings` | `frequency`, `time`, `timezone`, `retention_days` (1 to 365) | `200` `{ settings }` |

---

## 6. Implementation Plan

1. **Application Layer:** `BackupService`, `ModuleRecordService::keepFiles()`.
2. **Scheduling:** `php artisan backups:run`, started by the Laravel scheduler when due.
3. **HTTP Layer:** `BackupController` and Next.js proxy routes.
4. **Client:** `/backups` page. The browser-only demo code was removed.

### Setup
- Scheduled backups need the scheduler running: `php artisan schedule:work`. Manual backups do not.
- Scheduled backups are off until a schedule is saved. A missed run is made up when the scheduler next starts.

### Moving to S3
1. `composer require league/flysystem-aws-s3-v3 "^3.0"`
2. Set the `AWS_*` values and `FILESYSTEM_DISK=s3`. Use a private bucket.
3. Copy the existing `backups` and `imports` folders to the bucket.

---

## 7. Rules & Methodology

- **20/80 Principle:** Uses PHP and Laravel storage only. No `mysqldump`, new packages or new tables.
- **Out of scope:** downloading, uploading or deleting backups from the page, encryption, cleanup of old import files.

### Known limits
- Local backups sit on the same machine as the app, so they do not protect against losing that machine.
- Backups contain business data and password hashes and are not encrypted. Keep the storage private.
- A backup can only be restored with the same set of migrations it was made with.
- The start point of the next Bitrix24 sync is stored in the database (`module_sync_runs`), so a restore takes it back too and newer deals are not missed.

---

## 8. Verification & Test Cases

### Acceptance Criteria / Test Checklist
- [x] Restoring returns changed, deleted and added rows to the backed-up state.
- [x] Restoring the safety backup undoes a restore.
- [x] Sign-ins survive a restore and tokens are never in the file.
- [x] Damaged, incomplete and different-version files change nothing.
- [x] Restore needs confirmation and an existing backup.
- [x] Department Heads and employees receive `403`.
- [x] A second backup is refused while one is running.
- [x] The schedule runs once per slot, respects the timezone, and removes expired backups.
- [x] An imported CSV is stored unchanged.

Tests: `backend/tests/Feature/Backup/BackupTest.php` and `ModulePipelineAndRecordsTest.php`

### Audit Loop
- Audit all tasks against this spec and run the test suite (`php artisan test`).
- If tests fail or behavior drifts from the spec, loop back, diagnose root causes efficiently, and re-verify.

# Zentra backend (API) test cases

Read [README.md](README.md) first: it lists the test accounts, how to create a test deal, and the conventions.

- **Base URL:** `http://<server>/api/v1`. Send `Accept: application/json` on every request, and `Authorization: Bearer <access_token>` on every protected one.
- **Getting a token:** `POST /auth/login` (AUTH-01). Keep one token per test account.
- **Error shapes:** Laravel validation errors are `422` with `{ "message", "errors": { "<field>": [...] } }`. A failed Order Tracking check is `422` with `{ "check_name", "reason" }`. A permission failure is `403`, and a missing token is `401` with `{ "message": "Unauthenticated." }`.

---

## 1. Authentication (AUTH)

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| AUTH-01 | P1 | Sign in with valid credentials | Seeded database | `POST /auth/login` with `superadmin1@example.com` / `Password123!` | `200` with `user` (role, department, `actions` list), `access_token`, `refresh_token` and `expires_in`. `last_login_at` is updated | |
| AUTH-02 | P1 | Wrong password | — | `POST /auth/login` with a correct email and a wrong password | `422` with `errors.email: ["Invalid credentials."]`, which does not say which part was wrong. No token. Audit `login.failure` | |
| AUTH-03 | P1 | Unknown email | — | `POST /auth/login` with `nobody@example.com` | Same response as AUTH-02, so it does not reveal whether the email exists | |
| AUTH-04 | P1 | Suspended account cannot sign in | A user with status `suspended` (set with USR-07) | Sign in as that user | `403` "Account is not active." No token. Audit `login.blocked` | |
| AUTH-05 | P1 | Invited account cannot sign in before accepting | A user created by invitation (USR-11), not yet accepted | Sign in with any password | `422` "Invalid credentials." (an invited user has no password yet). No token | |
| AUTH-06 | P2 | Missing or badly formed fields | — | `POST /auth/login` with no email; with `email: "abc"`; with no password | `422` naming each missing or invalid field | |
| AUTH-07 | P1 | Login rate limit | — | Send 6 failed logins for the same email from the same machine within one minute | The 6th returns `429 Too Many Requests` | |
| AUTH-08 | P1 | Refresh the access token | A `refresh_token` from AUTH-01 | `POST /auth/refresh` with it | `200` with a new `access_token` and a new `refresh_token` | |
| AUTH-09 | P1 | A refresh token works only once | AUTH-08 done | Send the **old** refresh token again | `401`; the old token was rotated out | |
| AUTH-10 | P1 | An access token cannot be used as a refresh token | — | `POST /auth/refresh` with an `access_token` | `401` | |
| AUTH-11 | P1 | A refresh token cannot call the API | — | `GET /auth/me` with the refresh token as the bearer token | `401` or `403` | |
| AUTH-12 | P2 | Access token expires | An access token older than 15 minutes | `GET /auth/me` with it | `401` | |
| AUTH-13 | P1 | Current profile | Signed in | `GET /auth/me` | `200` with `id`, `name`, `email`, `status`, `role`, `department`, `actions`, `last_login_at`. No password | |
| AUTH-14 | P1 | Sign out | Signed in | `POST /auth/logout`, then `GET /auth/me` with the same token | Logout `200`; then `401` | |
| AUTH-15 | P2 | Sign out revokes the refresh token | AUTH-14 with the `refresh_token` in the body | `POST /auth/refresh` with that refresh token | `401` | |
| AUTH-16 | P1 | Protected route without a token | — | `GET /auth/me` with no `Authorization` header | `401` `{ "message": "Unauthenticated." }` | |
| AUTH-17 | P1 | A user suspended while signed in is cut off | Signed in as an employee; a Super Admin then suspends them (USR-07) | `GET /auth/me` with the employee's token | `403` "Account is not active." | |
| AUTH-18 | P2 | Request a password reset for an existing user | — | `POST /auth/password-reset-request` with `accounting.emp1@example.com` | `200` with a generic message. Super Admins are notified (see the mail log). Audit `password.reset.requested` | |
| AUTH-19 | P2 | Request a reset for an unknown email | — | `POST /auth/password-reset-request` with `nobody@example.com` | `200`, same generic message as AUTH-18. Nobody is notified | |
| AUTH-20 | P1 | Reset the password with a valid token | A reset link sent by a Super Admin (USR-10); token from the mail log | `POST /auth/reset-password` with `email`, `token`, `password`, `password_confirmation` | `200`. Signing in with the new password works, the old one fails, and every old token of the user is revoked | |
| AUTH-21 | P1 | Reset with a wrong or used token | AUTH-20 done | Send the same token again; send a made-up token | `422` both times. The password does not change | |
| AUTH-22 | P2 | Reset password rules | A valid token | Send `password` shorter than 8 characters; send a different `password_confirmation` | `422` on `password` | |
| AUTH-23 | P1 | Accept an invitation | An invitation link from USR-11 (from the mail log or the `invite_url` response) | `POST /auth/accept-invitation` with `email`, `token`, `password`, `password_confirmation` | `200`. The user becomes `active` and can sign in with that password and the assigned role | |
| AUTH-24 | P1 | Invitation link works once | AUTH-23 done | Accept again with the same token | `422` | |
| AUTH-25 | P2 | Expired invitation | An invitation created more than 72 hours ago, or replaced by a newer link (USR-13) | Accept it | `422` | |
| AUTH-26 | P2 | Invitation of a suspended user | Invite a user, then suspend them before they accept | Accept the link | `422` | |

## 2. Users, roles, departments and audit (USR)

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| USR-01 | P1 | Super Admin lists every user | Super Admin token | `GET /users`; then `GET /users?q=accounting`; then `?status=active` | `200`, 15 per page, all departments. The search and status filters narrow the list | |
| USR-02 | P1 | Department Head sees only their employees | `accounting.head` token | `GET /users` | Only `employee` users of Accounting. No heads, no Super Admins, no other department | |
| USR-03 | P1 | Employee cannot list users | `accounting.emp1` token | `GET /users`, `GET /roles`, `GET /departments`, `GET /audit-logs` | `403` each | |
| USR-04 | P1 | Super Admin creates a user | Super Admin token | `POST /users` with name, unique email, password, `role_id`, `department_id` | `201`; audit `user.created`. Creating with an email that exists returns `422` | |
| USR-05 | P1 | Department Head cannot create users directly | `accounting.head` token | `POST /users` for an employee in Accounting; then for an employee in Delivery; then for a `dept_head` | `403` all three: seeded heads have `users.invite`, not `users.create`, so they add employees by invitation (USR-14) | |
| USR-06 | P1 | Super Admin edits a user | Super Admin token | `PUT /users/{id}` with `name`, `email` and a new `department_id` | `200`; audit `user.updated` lists the changed fields, never the password | |
| USR-07 | P1 | Suspend and reactivate a user | Super Admin token | `PUT /users/{id}` with `status: "suspended"`, then `status: "active"` | `200` each time. While suspended the user cannot sign in or call the API (AUTH-04, AUTH-17) | |
| USR-08 | P1 | Department Head edit limits | `accounting.head` token | Update an Accounting employee's name (allowed); change their `role_id`; change their `department_id`; set `status: "invited"`; update a Delivery employee | Name: `200`. The others: `403` | |
| USR-09 | P1 | Delete rules | Super Admin token | Delete a normal user; delete yourself; delete the last remaining Super Admin | First `200` with audit `user.deleted`. Self-delete `403`. Last Super Admin `403` | |
| USR-10 | P2 | Send a password reset link | Super Admin token | `POST /users/{id}/password-reset` | `200`; the link is in the mail log; audit `password.reset.link_sent` | |
| USR-11 | P1 | Invite a new user | Super Admin token | `POST /users/invitations` with `name`, `email`, `role_id` (employee), `department_id` | `201` with `data` (status `invited`), `invite_url` and `email_sent`. Audit `user.invited` | |
| USR-12 | P2 | Invitation validation | Super Admin token | Invite without `role_id`; an employee without `department_id`; a Super Admin **with** a `department_id` | `422` each | |
| USR-13 | P2 | Reissue an invitation | USR-11 done | `POST /users/{id}/invitation` | `200` with a new link; the old link stops working (AUTH-25). For an active user: `422` | |
| USR-14 | P2 | Department Head invites only own-department employees | `accounting.head` token | Invite an Accounting employee; a Delivery employee; another Department Head; reissue a link for a head | First `201`. The others `403` | |
| USR-15 | P2 | Roles list | Super Admin token | `GET /roles` | `200` with the active roles: `super_admin`, `dept_head`, `employee` | |
| USR-16 | P2 | Departments list | Super Admin and `accounting.head` tokens | `GET /departments` as each | Super Admin: all departments with heads and counts. Head: only their own department | |
| USR-17 | P2 | Audit log | Super Admin token; some sign-ins and user changes done | `GET /audit-logs`; then `?q=user.updated` | `200`, newest first. Entries name the actor and subject. `token.refreshed` is not listed. No entry contains a password or token | |
| USR-18 | P2 | Business activity | Super Admin token; at least one deal | `GET /monitoring/activity` | `200` with `stages`, `data`, `meta`, only deals the caller can see | |
| USR-19 | P2 | Permissions match the matrix | Fresh seed | `GET /auth/me` for a Super Admin, a Department Head and an Employee; compare `actions` with `backend/spec/Auth/SPEC.md` Section 4 | Each list matches. Super Admin has no `tracking.act`, `tracking.stage.approve` or `tracking.stage.move` (AU-01, AU-07, AU-14) | |

## 3. Module Registry (MOD)

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| MOD-01 | P1 | Register a native module | Super Admin token | `POST /modules` with `name`, unique `address_key`, `department_id`, `aggregate_record`, `type: "native"` and fields of each type: `int`, `amount`, `text`, `date`, `status` (with `enum_options`), `items` | `201` with the module, its fields in order, `connection_status: "n/a"` | |
| MOD-02 | P2 | Module validation | Super Admin token | Register with an existing `address_key`; a `status` field without `enum_options`; two fields with the same name; an unknown `field_type` | `422` each, nothing saved | |
| MOD-03 | P1 | Register an external module | Super Admin token | `POST /modules` with `type: "external"` and `connection_config` with an endpoint URL | `201`. The response shows the URL as `https://host/********`, never the real path | |
| MOD-04 | P1 | The secret URL is kept when the masked value is sent back | MOD-03 done | `PUT /modules/{id}` sending the masked URL unchanged with a new name | `200`; the real URL is still stored (a later sync still works). It is never returned in full | |
| MOD-05 | P1 | Register with initial data | Super Admin token | `POST /modules` with `records` (JSON) or an `import_file` CSV, all rows valid; then repeat with one bad row | First: `201` and the records exist with `source: "import"`. Second: the whole import is refused (stricter than a normal import) | |
| MOD-06 | P1 | List modules per role | Modules in two departments, one inactive | `GET /modules` as Super Admin, as `accounting.head`, as `accounting.emp1`; then `?status=inactive` as Super Admin | Super Admin: all, active and inactive. Head and employee: only Accounting modules (employee: active only). The filter works | |
| MOD-07 | P1 | View one module | A Delivery module | `GET /modules/{id}` as Super Admin, as `delivery.emp1`, as `accounting.emp1` | `200` with fields, pipeline rules and department for the first two; `403` for Accounting | |
| MOD-08 | P1 | Only Super Admin manages modules | A module | As `accounting.head` and `accounting.emp1`: `POST /modules`, `PUT /modules/{id}`, `PATCH /modules/{id}/status`, `DELETE /modules/{id}`, `PUT /modules/{id}/pipeline-rules` | `403` every time | |
| MOD-09 | P2 | Update and replace fields | Super Admin token | `PUT /modules/{id}` with a new description and a changed field list | `200`; the new schema is returned | |
| MOD-10 | P1 | Activate and deactivate | Super Admin token | `PATCH /modules/{id}/status` with `inactive`, then `active` | `200` each. An inactive module is hidden from employees and does not sync | |
| MOD-11 | P2 | Delete a module | Super Admin token | `DELETE /modules/{id}`, then `GET /modules/{id}` | `200`/`204`, then `404`. Its records and rules are gone | |
| MOD-12 | P1 | Overview per role | Modules with records | `GET /modules/overview` as Super Admin, Department Head and Employee | Super Admin: module and integration counts. Head: department totals and completion rate. Employee: personal tasks, bandwidth and performance | |
| MOD-13 | P1 | A deal-supplying module gets its fields | Super Admin token | Register a module with `creates_deals: true` and only a `title` field | The module now also has `id` (required), `stage`, `client_id`, `items` (type `items`), `client_name`, `client_contact`, `client_phone`, `client_email`, `client_address`, `sales_agent` | |
| MOD-14 | P1 | Deal modules need import rights | A `creates_deals` module in Accounting | As `accounting.emp1` (has `records.create`, not `tracking.import.retry`), create or import a record | `403` | |
| MOD-15 | P2 | Sync history | An external module that has synced | `GET /modules/{id}/sync-runs` as Super Admin; as a head | Super Admin: up to 10 runs, newest first, with counts and status, no URL in `message`. Head: `403` | |
| MOD-16 | P2 | Bitrix24 sync, if a test portal is available | An external module with a test Bitrix24 webhook, `BITRIX24_IMPORT_FROM` set, scheduler running | Mark a test deal won in Bitrix24, wait for the sync interval | One record per won deal with `source: "api"`, `external_id` the Bitrix24 ID; a sync run `success`. Without `BITRIX24_IMPORT_FROM` the run is `failed` with that message | |
| MOD-17 | P2 | A failed sync does not skip deals | MOD-16 setup | Break the webhook URL, let a sync fail, fix it, let it sync again | The failed run is `failed`; the next successful run picks up the deals won meanwhile | |

## 4. Pipeline rules, validation and import (PIPE)

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| PIPE-01 | P1 | Save pipeline rules | Super Admin token, a module with `amount` and `status` fields | `PUT /modules/{id}/pipeline-rules` with one rule each of `required`, `min`, `max`, `regex`, `in`, one with a custom `error_message` | `200`; the rules are returned and shown on `GET /modules/{id}` | |
| PIPE-02 | P1 | Dry-run validation | PIPE-01 done | `POST /modules/{id}/pipeline/validate` with 3 valid rows, 2 rows breaking rules and 1 exact duplicate | `200` with `valid_count` 3, `invalid_count` 2, `duplicate_count` 1, `valid_rows`, and `errors` naming row and field (custom message where set). Nothing is saved | |
| PIPE-03 | P1 | Validation rights | A Delivery module | `POST .../pipeline/validate` as `delivery.head`; as `accounting.head` | `200`; `403` | |
| PIPE-04 | P1 | Import a CSV | Super Admin token | `POST /modules/{id}/import` with a CSV of valid and invalid rows | `201` with `imported_count`, `rejected_count`, `duplicate_count`, `errors`. Valid rows saved with `source: "import"`. The original file is kept under `storage/app/private/imports/<module_id>/` with cleaned and rejected copies | |
| PIPE-05 | P1 | Import a JSON array | Super Admin token | `POST /modules/{id}/import` with `records: [...]` | Same as PIPE-04 | |
| PIPE-06 | P1 | Import with no valid row | Super Admin token | Import a file where every row is invalid | `422`; nothing saved | |
| PIPE-07 | P2 | Cleaning: text and empties | A module with a required `text` field | Import values `"  Juan   Dela Cruz "`, `"N/A"`, `"--"`, `"null"` | Saved as `Juan Dela Cruz`; the others become empty, so the required field rejects them with a reason | |
| PIPE-08 | P2 | Cleaning: numbers and money | `int` and `amount` fields | Import `"1,250"`, `"₱1,250.50"`, `"PHP 99"`, `"P 10"`, `"abc"` | Numbers saved as 1250, 1250.50, 99, 10; `abc` rejected | |
| PIPE-09 | P2 | Cleaning: dates | A `date` field | Import `25/12/2026`, `2026-12-25`, `12/25/2026` | First two saved as `2026-12-25`; `12/25/2026` rejected (slash dates are day first) | |
| PIPE-10 | P2 | Cleaning: status spelling | A `status` field with options `Open, Closed` | Import `open`, `OPEN `, `Opne`, `Cloesd`, `Pending` | The first four map to the option; `Pending` is rejected | |
| PIPE-11 | P2 | Cleaning: item lines | An `items` field | Import `2 x Router @ 150.25; 1 x Cable @ 10`, then `some routers` | First saved as two lines with name, quantity and unit price; second rejected | |
| PIPE-12 | P2 | Duplicates within one file | Super Admin token | Import a file with two identical rows | One saved, `duplicate_count` 1. Importing the same file again saves it again (existing records are not compared) | |
| PIPE-13 | P2 | Deal module: re-import updates by deal ID | A `creates_deals` module, Super Admin token | Import a row with `id` `QA-77`, then import it again with a new client name; import a file with `QA-78` twice | `QA-77` is updated, not duplicated. The repeated `QA-78` is rejected with a reason | |
| PIPE-14 | P2 | Import rights | A Delivery module | Import as `delivery.emp1` (`records.create`, same department), as `accounting.emp1` | Delivery employee allowed for a normal module; Accounting employee `403` | |

## 5. Module records (REC)

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| REC-01 | P1 | Employees read every record of their department's module | An Accounting module with records assigned to `accounting.emp1` and to `accounting.emp2` | `GET /modules/{id}/records` as `accounting.emp1` | Both employees' records (ME-01) | |
| REC-02 | P1 | Other departments cannot read | REC-01 setup | Same call as `delivery.emp1` and as `delivery.head` | `403` (ME-03) | |
| REC-03 | P1 | Create a record | Accounting module | `POST /modules/{id}/records` as `accounting.emp1` with a valid payload; then one breaking a pipeline rule | `201`, then `422` with the field error | |
| REC-04 | P1 | Employees edit only their own records | REC-01 setup | As `accounting.emp1`, `PUT` their own record; `PUT` a record assigned to `accounting.emp2`; archive the other's record | Own: `200`. Teammate's: `403` both (ME-02) | |
| REC-05 | P2 | Archive a record | Own record | `PATCH /modules/{id}/records/{record}/archive` | `200`; status `archived` | |
| REC-06 | P2 | Head manages department records | Accounting module | As `accounting.head`, update and archive any record of the module | `200` | |
| REC-07 | P2 | Super Admin manages all records | Any module | As Super Admin, list, update and archive | `200` | |

## 6. Backups (BKP)

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| BKP-01 | P1 | Only Super Admin manages backups | — | `GET /backups` as `accounting.head` and `accounting.emp1` | `403` both | |
| BKP-02 | P1 | Create a backup | Super Admin token | `POST /backups`, then `GET /backups` | `201`; the list shows it with trigger `manual`, record count and size. The file is in `storage/app/private/backups/` | |
| BKP-03 | P1 | Restore a backup | BKP-02 done | Change some data (add a deal, edit a user), then `POST /backups/{backup}/restore` with `confirm: "RESTORE"` | `200` with `safety_backup`. The data is back to the backup state. A `pre-restore` backup exists. Users can still sign in | |
| BKP-04 | P1 | Undo a restore | BKP-03 done | Restore the `safety_backup` | The data is back to the state before BKP-03 | |
| BKP-05 | P1 | Restore needs confirmation | Super Admin token | Restore without `confirm`, or with `confirm: "yes"` | `422`; nothing changes | |
| BKP-06 | P2 | Damaged backup is refused | Edit a copy of a backup file so it is truncated | Restore it | `422`; nothing changes | |
| BKP-07 | P2 | One job at a time | Super Admin token | Start a backup and immediately start another | The second returns `409` | |
| BKP-08 | P2 | Schedule | Super Admin token | `PUT /backups/settings` with `frequency: "daily"`, a `time` 2 minutes from now, `timezone: "Asia/Manila"`, `retention_days: 7`; keep the scheduler running | `200`. A `scheduled` backup appears once at that time. `retention_days` 0 or 366 returns `422` | |
| BKP-09 | P3 | What a backup leaves out | A backup file | Unzip and inspect it | No `personal_access_tokens`, password reset or invitation tokens, sessions or audit logs | |

## 7. Order Tracking: import and failures (OT-IMP)

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| OT-IMP-01 | P1 | Manual import of a won deal | `accounting.head` token | `POST /order-tracking/deals` with the README payload | `201` with the deal: Lead CRM `done`, Accounting `in_progress` with `started_at`, every other stage `not_started`. Timeline has `deal.imported` | |
| OT-IMP-02 | P1 | Only importers may import | — | Same call as `accounting.emp1`, and as `lead_crm.emp1` | `403` | |
| OT-IMP-03 | P1 | Duplicate deal number | OT-IMP-01 done | Import again with the same `deal_number` and a new `bitrix_deal_id` | `422` with `failure.failed_check: "DuplicateDeal"`; an import failure `needs_fixing` (AC-02) | |
| OT-IMP-04 | P2 | Stage name with hidden characters | — | Import with `stage_name: "Deal\u200b won"` | Imported (the name is cleaned first) (AC-01) | |
| OT-IMP-05 | P2 | Wrong stage | — | Import with `stage_name: "New"` | `422`, failed check `DealStage` | |
| OT-IMP-06 | P2 | Bad item lines | — | Import with quantity `0`; with a blank `product_name`; with every `unit_price` `0` | `422`, failed check `ItemLines` each time (AC-04, AC-48, AC-127) | |
| OT-IMP-07 | P2 | Free item in a paid deal | — | Import with one item at price `0` and another above zero | `201` (AC-126) | |
| OT-IMP-08 | P2 | Alias field names are refused | — | Send `client_reference` instead of `bitrix_client_ref`; `price` instead of `unit_price`; `stage` instead of `stage_name` | `422` each, nothing created (AC-45 to AC-47) | |
| OT-IMP-09 | P2 | Field length limits | — | `deal_number` of 101 characters; `bitrix_deal_id` of 51; `product_name` of 256; then the exact maximums (100, 50, 255) | Over the limit: `422` naming the field, nothing created. At the limit: `201` (AC-96) | |
| OT-IMP-10 | P2 | List import failures | Failures from OT-IMP-03 to OT-IMP-06 | `GET /order-tracking/import-failures` as `accounting.head`; as `accounting.emp1` | Head: `200` with each failure, check name and reason. Employee: `403` | |
| OT-IMP-11 | P2 | Retry a failure that cannot be read | A failure from a manual import (no registry record) | `POST /order-tracking/import-failures/{id}/retry` | `503`; status, attempts and last-attempt time unchanged (AC-03b) | |
| OT-IMP-12 | P2 | Retry a fixed registry deal | A deal-supplying module record that failed a check, then corrected | Retry it | The deal is created and the failure becomes `resolved` (AC-03, AC-228) | |

## 8. Order Tracking: reading deals (OT-READ)

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| OT-READ-01 | P1 | List deals | Several deals | `GET /order-tracking/deals` as `accounting.head` | `200`, 15 per page, newest import first, each with `stages` (8 rows, each with `status` and `handler`) | |
| OT-READ-02 | P1 | Filters and search | Deals in different states | `?status=active`, `?status=completed`, `?q=<part of a deal number>`, `?q=<part of a client name>`, `?sort=deal_number`, `?per_page=5&page=2` | Each narrows or orders the list as asked (AC-233) | |
| OT-READ-03 | P1 | Sales employee sees only their deals | A deal with `sales_owner_user_id` = `lead_crm.emp1`, others not | List as `lead_crm.emp1`; open another deal by id | Only their deal; the other returns `403` (AC-19) | |
| OT-READ-04 | P1 | Assigned staff see every deal | `delivery.emp1` assigned | List as `delivery.emp1` | Every deal, read-only (AC-26) | |
| OT-READ-05 | P1 | Unassigned, non-sales employee | `delivery.emp3`, not assigned | List deals | Empty list | |
| OT-READ-06 | P1 | Deal detail | A deal | `GET /order-tracking/deals/{id}` | `200` with client details, sales agent, items (with `suggested_product`), `stages` (each with `started_at`, `completed_at`, `handler`), `accounting_review`, `sales_invoice` (no `gross_profit`) | |
| OT-READ-07 | P2 | Unknown deal | — | `GET /order-tracking/deals/999999` | `404` | |
| OT-READ-08 | P1 | Timeline | A deal with several actions | `GET /order-tracking/deals/{id}/timeline` | Events oldest first, each with `type`, `stage`, `user_id`, `user_name` (null for system), `occurred_at`. Only `review.returned` and `review.held` carry `reason`; handler events carry `from_user_*`, `to_user_*` and `reason` | |
| OT-READ-09 | P2 | Lookups | — | `GET /order-tracking/lookups/payment-modes`, `vat-types`, `withholding-rates`, `brands`, `categories`, `payment-terms?kind=supplier`, `payment-terms?kind=client`, `payment-terms` (no kind), `lookups/nope` | Active rows each. Supplier terms: 8 including PREPAID; client terms: 6 (AC-24). No `kind`: `422`. Unknown type: `404` | |
| OT-READ-10 | P1 | What I can do per stage | Accounting head; `inventory.emp1` assigned; Super Admin | `GET /order-tracking/my-stages` as each | Head: `accounting` with `can_act`, `can_approve`, `can_move` true. Employee: `inventory` with only `can_act`. Super Admin: empty list (AC-329, AC-357) | |
| OT-READ-11 | P2 | History cannot be edited | — | Look for any endpoint that updates or deletes a timeline event | None exists; corrections are new events (AC-20) | |

## 9. Order Tracking: stage team (OT-ASG)

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| OT-ASG-01 | P1 | Head lists their stage team | `delivery.head` token | `GET /order-tracking/stage-assignments` | `{ "stage": "delivery", "data": [...] }` with the three Delivery employees and `assigned` each. No other department (AC-326) | |
| OT-ASG-02 | P1 | Assign employees | Each head token | `PUT /order-tracking/stage-assignments/{user}` with `assigned: true` for `<stage>.emp1` and `<stage>.emp2` of every stage | `200` each; audit `tracking.assignment.updated` (AC-327, AU-12) | |
| OT-ASG-03 | P1 | Cannot assign other departments | `delivery.head` | Assign `accounting.emp1` | `403` | |
| OT-ASG-04 | P2 | Same value again | OT-ASG-02 done | Assign `delivery.emp1` again with `true` | `200`, no change, no second audit entry | |
| OT-ASG-05 | P2 | Department with no stage | A user in a department without a stage | Super Admin assigns them | `422` | |
| OT-ASG-06 | P2 | Super Admin must name the department | Super Admin token | `GET /order-tracking/stage-assignments` without, then with `?department_id=` | `422`, then `200` | |
| OT-ASG-07 | P1 | Employees cannot assign | `delivery.emp1` | `PUT /order-tracking/stage-assignments/{delivery.emp2}` | `403` (AC-27) | |
| OT-ASG-08 | P1 | Department change removes the assignment | `delivery.emp1` assigned | Super Admin moves them to Inventory (`PUT /users/{id}`) | Their Delivery assignment is gone (AC-328), and their open Delivery deals are released (OT-HND-14) | |

## 10. Order Tracking: claiming deals (OT-HND, v7.5)

Endpoint: `PUT /order-tracking/deals/{deal}/stages/{stage}/handler` with body `{ "user_id": <id or null> }`. Use a deal at Delivery `in_progress` unless the case says otherwise (run OT-E2E-01 up to Delivery, or use any stage the same way).

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| OT-HND-01 | P1 | Claim an unclaimed deal | `delivery.emp1` assigned | As `delivery.emp1`, send their own id | `200` `{ data: { deal_id, stage: "delivery", status, handler: { id, name } } }`. Timeline: `stage.claimed` with `from_user_id: null`, `to_user_id` emp1. Stage status unchanged (AC-341) | |
| OT-HND-02 | P1 | Second claim is refused | OT-HND-01 done; `delivery.emp2` assigned | As `delivery.emp2`, claim the same deal | `409` "Delivery Employee 1 is already handling this deal."; handler unchanged; no event (AC-342) | |
| OT-HND-03 | P1 | Work needs a claim | An unclaimed deal at Accounting; `accounting.emp1` assigned | As `accounting.emp1`: `GET /deals/{id}/accounting/unpaid-deals`; claim the deal; call it again | `403` with nothing written; claim `200`; then `200` (AC-343) | |
| OT-HND-04 | P1 | Cannot work someone else's deal | `accounting.emp1` handles the deal | As `accounting.emp2`: unpaid deals; `POST .../accounting/validate` | `403` both; no review created (AC-344) | |
| OT-HND-05 | P1 | The head works without claiming | An unclaimed deal and one handled by `accounting.emp1` | As `accounting.head`, read unpaid deals on each | `200` both; handlers unchanged (AC-345) | |
| OT-HND-06 | P1 | Release rules | `delivery.emp1` handles a deal | As `delivery.emp2`, send `user_id: null`; then as `delivery.emp1` | emp2: `403`, nothing changes. emp1: `200` with `handler: null`; `stage.released` `{ from: emp1, to: null }` (AC-346) | |
| OT-HND-07 | P1 | Head gives a deal to an assigned employee | `delivery.emp1` handles it | As `delivery.head`, send `delivery.emp2`'s id | `200`; handler emp2; `stage.reassigned` `{ from: emp1, to: emp2 }` with the head as actor (AC-347) | |
| OT-HND-08 | P1 | Only to eligible staff | OT-HND-07 setup | As `delivery.head`, give it to `delivery.emp3` (not assigned); to `inventory.emp1` | `422` "Delivery Employee 3 is not assigned to Delivery." and the same for the Inventory employee; nothing written (AC-347) | |
| OT-HND-09 | P1 | Employees cannot give deals away | `delivery.emp1` handles it | As `delivery.emp1`, send `delivery.emp2`'s id | `403` (AC-347) | |
| OT-HND-10 | P1 | Head takes over and releases | `delivery.emp1` handles it | As `delivery.head`, send the head's own id; then `null` | Take over: handler is the head, `stage.reassigned`. Release: `handler: null`, `stage.released` (AC-348) | |
| OT-HND-11 | P1 | Who cannot claim | A Delivery deal | Claim as `inventory.emp1`, `delivery.emp3` (not assigned), `superadmin1`, `lead_crm.emp1` | `403` each; nothing written (AC-349) | |
| OT-HND-12 | P1 | Closed stages cannot change hands | Delivery stages `not_started`, `done`, `not_required`; a cancelled deal | Claim each as `delivery.emp1` | `409` "This stage can change hands only while it is open." (AC-350) | |
| OT-HND-13 | P2 | Open statuses can be claimed | Delivery at `in_progress`, `partial`, `returned` (Accounting only) and `ready` | Claim each | `200` | |
| OT-HND-14 | P2 | Unknown or Lead CRM stage, unknown deal | — | Claim on `stages/lead_crm`, `stages/nope`, and deal `999999` | `404` each | |
| OT-HND-15 | P2 | No-op | emp1 handles deal A; deal B unclaimed | emp1 claims A again; releases B | `200` both, no events (AC-351) | |
| OT-HND-16 | P2 | Bad body | — | Send `{}`, `{ "user_id": "abc" }`, `{ "user_id": 999999 }` | `422` on `user_id` each (AC-352) | |
| OT-HND-17 | P1 | No token | — | Send the request without `Authorization` | `401` | |
| OT-HND-18 | P1 | Unassigning releases open deals | `delivery.emp1` handles an open deal and a finished (`done`) one | As `delivery.head`, unassign emp1 (OT-ASG) | The open deal: `handler: null`, `stage.released` with `reason: "unassigned"`, actor the head. The done deal keeps emp1 (AC-353) | |
| OT-HND-19 | P1 | Department change releases open deals | `delivery.emp1` handles an open deal | Super Admin moves emp1 to Inventory | Released with `reason: "unassigned"` (AC-354) | |
| OT-HND-20 | P1 | Handlers in the reads | A deal claimed, released and reassigned | `GET /deals/{id}`, `GET /deals`, `GET /deals/{id}/timeline` | Each stage row has `handler` `{ id, name }` or `null`. The timeline lists the three events in order with names (AC-355) | |
| OT-HND-21 | P1 | Deal list by handler | Delivery deals: one handled by the caller, one unclaimed, one handled by another, one `ready` | `GET /deals?stage=delivery&handled_by=me`; `...&handled_by=none`; `?handled_by=me`; `?stage=lead_crm&handled_by=none`; `?stage=delivery&handled_by=them` | `me`: only the first. `none`: only the second. The last three: `422` on `handled_by` (AC-356) | |
| OT-HND-22 | P2 | A returned deal keeps its handler | `accounting.emp1` handles a deal at Accounting | Head returns it, emp1 validates again | Handler stays emp1 throughout (AC-360) | |
| OT-HND-23 | P2 | Moving on starts unclaimed | AC-360 setup, Accounting approved | Head moves Accounting | Accounting still shows emp1; Purchasing has `handler: null` | |
| OT-HND-24 | P2 | Race | Two employees ready to claim the same deal | Send both claims at the same moment (two HTTP clients) | One `200`, one `409`; exactly one `stage.claimed` event | |
| OT-HND-25 | P2 | Deleting a user frees their deals | A test user handles an open deal | Super Admin deletes the user | The deal's stage has `handler: null`; no event is written | |

## 11. Order Tracking: Accounting (OT-ACC)

Deal at Accounting `in_progress`. `accounting.emp1` is assigned and handles it (OT-HND-01) unless the case says otherwise. Paths start with `/order-tracking/deals/{deal}/accounting`.

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| OT-ACC-01 | P1 | Unpaid deals of the client | Another deal of the same client with an issued invoice and Collection not `done` | `GET .../unpaid-deals` | `200` listing that deal with `deal_number`, `invoice_number`, `si_date`, `total`. The deal itself is never listed (AC-191, AC-192) | |
| OT-ACC-02 | P1 | Validate | — | `POST .../validate` with `remarks: "Paid in full"` | `200`; review with `validated_by` emp1 and `validated_at`. Stage stays `in_progress` | |
| OT-ACC-03 | P2 | Validate with an unpaid-balance warning | OT-ACC-01 setup | Validate | `200` with an `UnpaidBalance` warning; no `check.failed` written (AC-05, AC-191) | |
| OT-ACC-04 | P2 | Validate again before approval | OT-ACC-02 done | Validate with new remarks | `200`; the same review is overwritten with the new remarks and time (AC-39) | |
| OT-ACC-05 | P1 | Blocking check fails | A deal whose client record or items fail a check | Validate | `422` with `check_name`; no review row; `check.failed` in the timeline (AC-38) | |
| OT-ACC-06 | P1 | Approve | Validated deal | `POST .../approve` as `accounting.head` with no body | `200`; Accounting `ready`; `approved_by` the head; Purchasing unchanged; `review.approved` (AC-08) | |
| OT-ACC-07 | P1 | Approval rules | — | Approve a never-validated deal; approve twice; approve as `accounting.emp1`; approve with `service_only: "yes"` | `422`; `409`; `403`; `422`. Nothing changes each time (AC-41, AC-42, AC-317, AC-203) | |
| OT-ACC-08 | P1 | Validate after approval | OT-ACC-06 done | Validate | `409`; review unchanged (AC-40) | |
| OT-ACC-09 | P1 | Return to sales | `in_progress` deal | As the head, `POST .../return` with `reason` | `200`; Accounting `returned`; `GET /deals/{deal}/timeline` has `review.returned` with the `reason` (the deal page's "Accounting returned this deal" banner reads it from there). A validated deal also gets `return_reason` on its review and its validation cleared; a deal never validated has no review row, so `accounting_review` stays `null` (AC-54). Purchasing unchanged (AC-53, AC-54, AC-57) | |
| OT-ACC-10 | P2 | Return validation | — | Return with no `reason`; a number; 1001 characters; then exactly 1000 characters | `422` three times; `200` for 1000 (AC-52, AC-63) | |
| OT-ACC-11 | P2 | Return from the wrong status | Accounting `ready` or already `returned` | Return | `409`; nothing changes (AC-55, AC-56) | |
| OT-ACC-12 | P1 | Fix a returned deal | OT-ACC-09 done | Approve before validating; then validate; then approve | `422`; validate `200` and the stage is `in_progress` again; approve `200` (AC-59, AC-61) | |
| OT-ACC-13 | P1 | Hold | `in_progress` deal | As the head, `POST .../hold` with `reason` | `200`; hold fields set; stage stays `in_progress`; `review.held` (AC-194) | |
| OT-ACC-14 | P1 | Actions while held | OT-ACC-13 done | Validate, approve, return, hold | `409` each (AC-195) | |
| OT-ACC-15 | P1 | Release the hold | Validated, then held | `POST .../release`, then approve | Release `200`, `review.released`; approve `200` without validating again (AC-196) | |
| OT-ACC-16 | P2 | Hold and release rules | — | Release a deal not on hold; hold a `returned` deal; hold without a reason; hold or release as `accounting.emp1` | `409`; `409`; `422`; `403` (AC-197 to AC-199) | |
| OT-ACC-17 | P1 | Service-only approval | Validated deal with only services | Approve with `service_only: true`, then move Accounting (OT-MOVE-01) | Purchasing, Inventory and Technical `not_required`; Invoicing `in_progress` (AC-200, AC-236) | |
| OT-ACC-18 | P1 | Unassigned or other-department users | — | Validate as `accounting.emp3` (not assigned), `purchasing.emp1`, `superadmin1` | `403` each (AC-18, AC-318, AC-320) | |

## 12. Order Tracking: moving a deal on (OT-MOVE)

`POST /order-tracking/deals/{deal}/stages/{stage}/move`. Only the stage's head moves a deal (v7.2).

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| OT-MOVE-01 | P1 | Move a ready stage | Accounting `ready` | As `accounting.head`, move `accounting` | `200`; Accounting `done` with `completed_at`; Purchasing `in_progress`; `stage.moved` with `{stage, next_stage}` (AC-235) | |
| OT-MOVE-02 | P1 | Stage not ready | Stage `in_progress`, `partial` or `returned` | The head moves it | `422` `StageReady` with that stage's reason; `check.failed` written; no change (AC-240, AC-321) | |
| OT-MOVE-03 | P1 | Inventory needs the routing answer | Inventory `ready` | Move without `technical_required`; with `true` on one deal; with `false` on another | `422`; Technical `in_progress`; Technical `not_required` and Invoicing `in_progress` (AC-238) | |
| OT-MOVE-04 | P1 | Each stage moves to the next | Technical, Invoicing and Delivery `ready` in turn | Move each | Technical to Invoicing, Invoicing to Delivery, Delivery to Collection. Technical gets `duration_seconds` (AC-239) | |
| OT-MOVE-05 | P2 | Done stage, cancelled deal | Stage `done` or `not_required`; a cancelled deal | Move | `409`; nothing written (AC-241) | |
| OT-MOVE-06 | P2 | Stages that cannot move | — | Move `lead_crm`, `nope` | `404` (AC-242) | |
| OT-MOVE-07 | P1 | Only the head | A `ready` stage | Move as the assigned employee, as another department's head, as Super Admin, without a token | `403`, `403`, `403`, `401`; no `check.failed` (AC-315, AC-320, AC-322) | |
| OT-MOVE-08 | P1 | Close the deal | Collection `ready` (paid, no 2307 pending) | As `collection.head`, move `collection` | `200`; Collection `done`; deal `completed`; `collection.completed` and `stage.moved` with `next_stage: null` (AC-324) | |
| OT-MOVE-09 | P2 | Close too early | Collection `in_progress` with a balance or a pending 2307 | Close | `422` `StageReady`; `check.failed` (AC-325) | |

## 13. Order Tracking: Purchasing (OT-PUR)

Deal approved and moved, Purchasing `in_progress`. `purchasing.emp1` handles it.

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| OT-PUR-01 | P1 | Create a product | — | `POST /order-tracking/products` with brand, category, name; twice for the same pair | `201`; `item_code` like `KINRAM-0001`, then `-0002`; `quantity_on_hand` 0 (AC-171) | |
| OT-PUR-02 | P2 | Product code rules | — | Create a bundle; send `item_code` and `quantity_on_hand` in the body; create a near-duplicate name | Bundle code `-B001` series; sent values ignored; near-duplicate `201` with a `warnings` entry (AC-174 to AC-176) | |
| OT-PUR-03 | P2 | Suppliers | — | `POST /order-tracking/suppliers` twice, the second with its own `supplier_code`; `PATCH` one; `GET /suppliers` | Codes `SU00000001`, `SU00000002`, sent code ignored. List and edit work (AC-177) | |
| OT-PUR-04 | P1 | Catalog rights | — | Create a product or supplier as `accounting.emp1`; list products as `lead_crm.emp1` | `403` (AC-178) | |
| OT-PUR-05 | P1 | Draft a PO | Products and a supplier exist | `POST /deals/{deal}/purchase-orders` with `source_type: customer_order`, `po_number`, `supplier_id`, `salesperson_name`, `deal_remark`, items (`deal_item_id`, `product_id`, `quantity_ordered`, `unit_cost`) | `201`; PO `draft`; supplier's default term and EWT copied; `po.drafted`. Purchasing unchanged (AC-67, AC-180) | |
| OT-PUR-06 | P1 | PO checks | — | No items; wrong quantity; item of another deal; `source_type: restock`; no supplier; `unit_cost` 0; item already on a generated PO; missing `salesperson_name` | `422` with `HasItems`, `ItemQuantity`, `ItemQuantity`, `SourceType`, `Supplier`, `ItemPrice`, `DuplicatePo`, then a Laravel `422`. No PO created (AC-68 to AC-73, AC-179) | |
| OT-PUR-07 | P1 | Not approved | A deal validated but not approved | Draft a PO | `422` `DealApproved` (AC-07, AC-66) | |
| OT-PUR-08 | P2 | Edit draft terms | Draft PO | `PATCH /purchase-orders/{po}` with a supplier `payment_term_id` and `ewt`; then send a client term | `200` and `po.terms_updated`; supplier defaults unchanged. Client term: `422` (AC-182, AC-184) | |
| OT-PUR-09 | P1 | Preview and generate | Draft PO covering every item | `GET /purchase-orders/{po}/preview`; `POST /purchase-orders/{po}/generate` | Totals as two-decimal strings; generate `200`; Purchasing `ready`; `po.generated` (AC-74) | |
| OT-PUR-10 | P2 | Split across two POs | Items from two suppliers | Generate the first, then the second | First: Purchasing `partial`; second: `ready` (AC-75) | |
| OT-PUR-11 | P1 | Generated PO is locked | Generated PO | Generate again; `PATCH` it | `422` `PoLocked` both (AC-76, AC-183) | |
| OT-PUR-12 | P2 | List the deal's POs | POs in several statuses | `GET /deals/{deal}/purchase-orders`; a deal with none | All statuses including draft, by `po_id`; empty `data` (AC-134, AC-135) | |
| OT-PUR-13 | P1 | Restock PO (no deal) | — | `POST /purchase-orders/restock` as `purchasing.head`; then as `purchasing.emp1` | Head `201`, `source_type: restock`, no deal fields, no timeline event. Employee `403` (AC-186, AC-187) | |
| OT-PUR-14 | P2 | Generate a restock PO | Draft restock PO | Generate as the head, then as an employee | `200` with `stages: null`; `403` (AC-221) | |
| OT-PUR-15 | P1 | Supplier cheques | Generated PO, total 10,000.00 | `POST /purchase-orders/{po}/cheques` with 6,000.00 then 4,000.00 then 0.01; `GET .../cheques` | `201`, `201`, then `422` `ChequeAmount`. Payee copied from the supplier; `cheque.created` (AC-293) | |
| OT-PUR-16 | P2 | Cheque rules | Draft or cancelled PO; an unassigned user | Record a cheque | `422` `PoChequeable`; `403` (AC-294, AC-295) | |
| OT-PUR-17 | P2 | Print a cheque | A cheque of 12,345.50 | `GET /order-tracking/cheques/{cheque}/print` | `amount_in_words` is "TWELVE THOUSAND THREE HUNDRED FORTY-FIVE PESOS AND 50/100 ONLY" (AC-296) | |

## 14. Order Tracking: Inventory and receiving (OT-INV)

Purchasing moved, Inventory `in_progress`. `inventory.emp1` handles it.

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| OT-INV-01 | P1 | Look up a PO | Generated PO for 10 units | `GET /purchase-orders/lookup/{po_number}` | `200` with open quantities and unit costs; no history (AC-97) | |
| OT-INV-02 | P2 | Lookup errors | — | Unknown number; a draft PO; a cancelled PO; as an unassigned user | `422` `PoExists`; `422` `PoExists`; `422` `PoOpen`; `403` (AC-99 to AC-101, AC-115) | |
| OT-INV-03 | P1 | Partial receipt | OT-INV-01 | `POST /receiving-reports` with `po_number`, `post: true`, 4 units with serials | `201`; RR `partial`; PO `partially_received`; Inventory `partial`; stock +4; `rr.generated` (AC-10, AC-106) | |
| OT-INV-04 | P1 | Final receipt | OT-INV-03 | Receive the other 6 | RR `posted`; PO `received`; Inventory `ready`; stock +6 (AC-107, AC-215) | |
| OT-INV-05 | P1 | Receiving checks | — | 0 or negative quantity; above open; repeated `po_item_id`; an item of another PO; a duplicate serial; more serials than quantity | `422` `Quantity`, `Quantity`, `Quantity`, `ItemOnPo`, `SerialUnique`, `SerialUnique`; `check.failed`; nothing received (AC-103 to AC-105) | |
| OT-INV-06 | P2 | Save without posting | Generated PO | Receive with `post: false`; edit it with `PATCH /receiving-reports/{rr}`; then `POST /receiving-reports/{rr}/post` | `201` RR `active`, no stock change, `rr.started`; edit `200`; post equals a posted receipt (AC-210, AC-212, AC-213) | |
| OT-INV-07 | P2 | One active report per PO | An active RR | Start another; edit a posted RR | `422` `NoActiveReport`; `422` `ReportActive` (AC-211, AC-214) | |
| OT-INV-08 | P2 | Cost mismatch | — | Receive with a `unit_cost` different from the PO | `201` with a `cost_mismatch` warning; `rr.cost_mismatch` on Purchasing; PO cost unchanged (AC-217) | |
| OT-INV-09 | P2 | Deal receiving reports and units | Reports exist | `GET /deals/{deal}/receiving-reports`; `GET /products/{product}/units` | Reports oldest first; one unit row per serial not on an active RR (AC-223, AC-224) | |
| OT-INV-10 | P2 | Restock receiving | Generated restock PO | Receive it as an assigned Inventory employee (no claim needed, no deal) | `201`; stock added; serials have no deal; no history (AC-222) | |
| OT-INV-11 | P2 | Stock available | Stock from a deal and from a restock | `GET /order-tracking/products` | `quantity_on_hand` counts both; `quantity_available` only the restock (AC-220) | |

## 15. Order Tracking: Technical (OT-TEC)

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| OT-TEC-01 | P1 | Technical details | A deal routed to Technical | `GET /deals/{deal}/technical` | `200` with items; `duration_seconds` null until Technical is `done` (AC-149) | |
| OT-TEC-02 | P1 | Approve technical work | Technical `in_progress` | `POST /deals/{deal}/technical/approve` as `technical.head` | `200`; Technical `ready`; `technical.approved`; Invoicing unchanged (AC-146) | |
| OT-TEC-03 | P1 | Approval rules | — | Approve as an assigned Technical employee; approve when `ready`; when `not_started` | `403`; `409`; `403` (AC-147, AC-319) | |

## 16. Order Tracking: Invoicing (OT-INVC)

Invoicing `in_progress`. `invoicing.emp1` handles it. Body selections: `payment_mode_id`, `payment_term_id` (client term), `vat_type_id`, `sale_category` (products or services), `is_government`.

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| OT-INVC-01 | P1 | Preview amounts | Products deal, gross 112.00, VAT-inclusive, private | `POST /deals/{deal}/invoice/preview` | VAT 12.00, net 100.00, withholding 1.00, total 111.00; nothing written (AC-06, AC-151) | |
| OT-INVC-02 | P1 | Tax samples | Services; zero-rated 1,000.00; government 112.00 | Preview each | Services withholding 2.00, total 110.00; zero-rated VAT 0.00, withholding 10.00, total 990.00; government withholding 6.00, total 106.00 (AC-06) | |
| OT-INVC-03 | P1 | Issue a sales invoice | — | `POST .../invoice/issue` with selections, `invoice_number`, `si_date` | `201`; `document_type: si`; a `DR-` number is created; Invoicing `ready`; `invoice.issued` (AC-153, AC-248) | |
| OT-INVC-04 | P1 | Issue a warranty receipt | Another deal | Issue with `document_type: wr` and no number; then with a number | `201` with the next `WR1-` number and no DR; with a number: `422` (AC-249) | |
| OT-INVC-05 | P1 | Issue checks | — | Issue twice; a used `invoice_number`; a missing selection; inventory not done | `422` `NotInvoiced`; Laravel `422`; `PaymentMode`/`PaymentTerms`/`VatType`/`Withholding2307`; `ItemsReceived` (AC-155, AC-156, AC-158, AC-204) | |
| OT-INVC-06 | P2 | Invalid combinations | — | Preview with VAT `exempt`; zero-rated government | `422` `Withholding2307`; `422` `Government` (AC-205) | |
| OT-INVC-07 | P1 | Documents | An SI deal and a WR deal | `GET /deals/{deal}/documents/sales-invoice`, `delivery-receipt`, `warranty-receipt`; ask a WR deal for an SI | Shapes as in Stage 6; DR without prices; WR totals; wrong type `404` (AC-252 to AC-255) | |
| OT-INVC-08 | P2 | Gross profit stays private | Issued invoice | `GET /deals/{deal}` | `sales_invoice` has no `gross_profit` (AC-206) | |

## 17. Order Tracking: Delivery (OT-DEL)

Delivery `in_progress`. `delivery.emp1` handles it.

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| OT-DEL-01 | P1 | Schedule | — | `POST /deals/{deal}/deliveries` with `schedule_date`, `slot: AM`, `address`, `personnel: ["Ana","Ben"]`, `box_count: 3`, `vehicle_type`, `remarks` | `201`; delivery `scheduled`; `has_proof_photo: false`; `delivery.scheduled` (AC-161, AC-258) | |
| OT-DEL-02 | P2 | Schedule validation | — | Missing `address`; `slot: NOON`; `box_count` 0 and 1000; 11 personnel; no `box_count` | `422` each; without `box_count` it is 1 (AC-162, AC-259, AC-260) | |
| OT-DEL-03 | P2 | Second schedule | OT-DEL-01 | Schedule again | `422` `NotScheduled` (AC-163) | |
| OT-DEL-04 | P1 | Confirm a non-COD delivery | OT-DEL-01 | `POST /deliveries/{delivery}/confirm` as multipart with a JPG `proof_photo` | `200`; `delivered`; Delivery `ready`; stock drops; `has_proof_photo: true`, no path in the response (AC-165, AC-219, AC-262) | |
| OT-DEL-05 | P1 | COD needs the amount | COD invoice | Confirm with a photo and no `cod_collected_amount`; then with `0` | `422` `CodAmount` and no file stored; then `200` (AC-166, AC-167, AC-263) | |
| OT-DEL-06 | P2 | Photo and amount rules | — | No photo; a PDF; a 6 MB image; amount `-1` or `1.234` | Laravel `422` each (AC-168, AC-261) | |
| OT-DEL-07 | P2 | Confirm twice | Confirmed delivery | Confirm again | `403` (AC-169) | |
| OT-DEL-08 | P1 | Delivery board | Deliveries on two days | `GET /order-tracking/deliveries?date=YYYY-MM-DD`; `&format=csv`; no date; `format=pdf` | That day only, AM before PM; CSV attachment; `422`; `422` (AC-264, AC-265, AC-290, AC-292) | |
| OT-DEL-09 | P2 | Stickers and photo | Delivery with 3 boxes, confirmed | `GET /deals/{deal}/delivery/stickers`; `GET .../delivery/proof-photo` | Three stickers `1/3` to `3/3`; the image. No delivery: `404` (AC-266 to AC-268) | |
| OT-DEL-10 | P2 | CSV injection | A client name starting with `=` | Download the CSV | The cell starts with `'` (AC-291) | |

## 18. Order Tracking: Collection (OT-COL)

Collection `in_progress`, amount due 10,000.00. `collection.emp1` handles it.

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| OT-COL-01 | P1 | Record a partial payment | — | `POST /deals/{deal}/payments` with `amount: 4000`, `payment_mode_id`, `paid_at` today, `collection_receipt_number`, `reference_no` | `201`; collection `partial`, paid 4,000.00, unpaid 6,000.00; `payment.recorded` (AC-270) | |
| OT-COL-02 | P1 | Overpayment | Unpaid 6,000.00 | Pay 6,000.01 | `422` `AmountLimit`; `check.failed` (AC-16, AC-271) | |
| OT-COL-03 | P2 | Payment validation | — | `amount` 0; `1.234`; inactive mode; `paid_at` tomorrow; missing `paid_at` | Laravel `422` each (AC-272) | |
| OT-COL-04 | P2 | Same reference twice | — | Two payments with the same `reference_no` | Both accepted (AC-274) | |
| OT-COL-05 | P1 | Fully paid without withholding | No withholding | Pay the balance | Collection `ready`; deal stays `active` until the head closes it (AC-323, OT-MOVE-08) | |
| OT-COL-06 | P1 | Withholding needs the 2307 | Invoice with withholding, fully paid | `GET /deals/{deal}/collection`; then `POST /deals/{deal}/collection/2307` with `received_on` | `cert_2307_status: pending`; after: status `paid`, Collection `ready` (AC-275, AC-276 with v7.2) | |
| OT-COL-07 | P2 | 2307 rules | — | Record 2307 without withholding; twice; `received_on` tomorrow | `422` `Certificate2307`; `422`; `422` (AC-277, AC-278) | |
| OT-COL-08 | P2 | No invoice | Deal without an invoice | Pay; read the collection | `422` `InvoiceExists`; `404` (AC-279) | |
| OT-COL-09 | P1 | Due dates and aging | SI date 2026-12-01, 30 DAYS TERMS | Read the collection on 2026-12-21; `GET /reports/unpaid?as_of=2027-01-05` | Due 2026-12-31; "10 DAYS BEFORE DUE", then "5 DAYS OVERDUE" (AC-280) | |
| OT-COL-10 | P1 | Unpaid report | Paid, partial and unpaid invoices; a cancelled deal | `GET /order-tracking/reports/unpaid`; `&format=csv` | Only open, visible, not cancelled; oldest due first; CSV attachment (AC-282, AC-290) | |

## 19. Order Tracking: comments and mentions (OT-COM)

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| OT-COM-01 | P1 | Comment with a mention | `delivery.emp2` assigned | `POST /deals/{deal}/stages/delivery/comments` with `body` and `mentions: [emp2 id]` | `201`; `comment.added`; emp2 sees it in `GET /order-tracking/mentions` (AC-284) | |
| OT-COM-02 | P2 | Comment validation | — | Mention an unassigned user; empty body; 2001 characters; 11 mentions | Laravel `422` each (AC-285) | |
| OT-COM-03 | P2 | Read comments | Comments on two stages | `GET /deals/{deal}/comments`; `?stage=delivery` | Oldest first; filter returns one stage (AC-287) | |
| OT-COM-04 | P2 | Access | — | Comment as a user who cannot view the deal; on stage `nope`; without a token | `403`; `404`; `401` (AC-286) | |
| OT-COM-05 | P2 | Assignees | Two Delivery employees assigned | `GET /deals/{deal}/stages/delivery/assignees` | Both, by name (AC-289) | |

## 20. Order Tracking: dashboards (OT-DASH)

`GET /order-tracking/dashboard`. Open deals at a stage are those `in_progress`, `partial` or `returned` on active deals.

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| OT-DASH-01 | P1 | Head KPIs | Accounting deals `in_progress`, `returned`, `ready`, one cancelled | As `accounting.head` | `kpis` keys `open`, `sign_off`, `cycle_time`, `moved`. `open` counts `in_progress` and `returned`; `sign_off` the `ready` one; cancelled in neither (AC-331) | |
| OT-DASH-02 | P2 | Waiting alert | An open deal started 3 days ago | As `purchasing.head` | `open` detail "Oldest has waited 3 days" and `alert: true` (AC-333) | |
| OT-DASH-03 | P1 | Employee KPIs | `delivery.emp1` handles 2 open deals; 1 unclaimed; 1 handled by emp2 | As `delivery.emp1` | `kpis` keys `mine` (2), `unclaimed` (1), `done`, `mentions`; `workload` null (AC-336, AC-357) | |
| OT-DASH-04 | P1 | Employee needs-action | OT-DASH-03 | Read `needs_action` | Only emp1's and unclaimed deals, oldest first, each with `handler_user_id` and `handler_name` (AC-358) | |
| OT-DASH-05 | P1 | Head workload | OT-DASH-03 | As `delivery.head` | `workload.unclaimed` 1; `people` lists each assigned employee with `open` count, by name (AC-359) | |
| OT-DASH-06 | P2 | Needs-action limit | 7 open deals | As the head | `needs_action` lists 5, oldest first, with `waiting_days` (AC-340) | |
| OT-DASH-07 | P2 | Collection head | Invoices paid, unpaid and overdue | As `collection.head` | `kpis` keys `unpaid`, `overdue`, `collected`, `sign_off` (Ready to close) | |
| OT-DASH-08 | P2 | Lead CRM head and sales employee | Deals owned by `lead_crm.emp1` and others | As `lead_crm.head`; as `lead_crm.emp1` | Head: `active`, `won`, `completed`, `cancelled` across all deals. Employee: `active`, `completed`, `unpaid` for their own deals only | |
| OT-DASH-09 | P2 | Unassigned employee | `delivery.emp3`, not assigned | Read the dashboard | `stage: "delivery"`, `assigned: false`, empty `kpis` and `needs_action` | |
| OT-DASH-10 | P2 | No stage | Super Admin | Read the dashboard | `stage: null`, empty `kpis` and `needs_action` | |
| OT-DASH-11 | P2 | Claiming is not work | `delivery.emp1` claims and releases deals, does nothing else this week | As emp1 | `done` ("Your work this week") stays 0 | |

## 21. Bitrix24 stage mirror (OT-BX)

`POST /api/v1/order-tracking/bitrix24/events`. Needs `BITRIX24_APP_TOKEN` and a queue worker.

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| OT-BX-01 | P1 | Token required | — | Post with no token; a wrong token; while the env token is empty | `401` each; no job (AC-298) | |
| OT-BX-02 | P1 | Queue a deal update | Valid token | `event: ONCRMDEALUPDATE`, deal ID `123`; then `ONCRMDEALADD`; then deal ID `abc` | `200 {queued: true}` and one job; `200` no job; `422` (AC-299) | |
| OT-BX-03 | P2 | Rate limit | — | 61 posts in a minute | 61st `429` (AC-300) | |
| OT-BX-04 | P1 | Mirror a forward move | Deal at Accounting; Bitrix24 at Inventory | Run the job | Accounting and Purchasing `done`, Inventory `in_progress`; `stage.mirrored` with skipped stages; no checks run (AC-302) | |
| OT-BX-05 | P2 | Never backwards, idempotent | Deal at Delivery | Event with Bitrix24 at Purchasing; then the same stage twice | No change (AC-303, AC-304) | |
| OT-BX-06 | P1 | Cancelled in Bitrix24 | Title contains "CANCELLED" | Run the job | Deal `cancelled`; unreceived POs cancelled; `deal.cancelled` (AC-308) | |
| OT-BX-07 | P2 | Won in Bitrix24 | Deal at Delivery; Bitrix24 `C1:WON` | Run the job | Delivery and Collection `done`, deal `completed`; no payment created (AC-306) | |

## 22. End-to-end (OT-E2E)

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| OT-E2E-01 | P1 | One deal through every stage | Employees assigned (OT-ASG-02) | Import (OT-IMP-01). At each stage the employee claims, works, and the head moves: Accounting validate/approve; Purchasing PO and generate; Inventory receive all; Inventory move with `technical_required: true`; Technical approve; Invoicing issue; Delivery schedule and confirm; Collection pay in full; head closes | Deal `completed`. The timeline shows every action in order, a `stage.claimed` per stage, and each stage keeps its handler | |
| OT-E2E-02 | P1 | Route without Technical | — | As OT-E2E-01, moving Inventory with `technical_required: false` | Technical `not_required`; deal completes | |
| OT-E2E-03 | P1 | Service-only deal | — | Approve with `service_only: true`, then continue at Invoicing | Purchasing, Inventory and Technical `not_required`; deal completes | |
| OT-E2E-04 | P2 | Returned and corrected | — | Accounting returns, employee validates again, head approves | Same handler throughout; deal continues | |

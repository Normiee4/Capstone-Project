# Order Tracking Specification - Bitrix24 Stage Mirror

> Part of the [Order Tracking specification](SPEC.md). Section and AC numbers are the same as in the single file.

### Bitrix24 stage mirror (v7.1, slice H)

Section 3A, after the cross-cutting features. While iFixz still moves deals in Bitrix24, Zentra follows the Bitrix24 **Operation Process** pipeline so its deals do not fall behind. This is **inbound**: Bitrix24 tells Zentra, and Zentra reads. "Outbound" in this spec means write-back to Bitrix24, which this slice never does.

**What happens**
- OT-BM-01: When a deal changes in Bitrix24, Bitrix24 calls a Zentra endpoint (event `ONCRMDEALUPDATE`).
- OT-BM-02: Zentra reads the deal from Bitrix24 and moves its own deal forward to the matching stage.
- OT-BM-03: One way only. Zentra never writes to Bitrix24.
- OT-BM-04: Only deals Zentra already imported, and only the Operation Process pipeline (category `1`). A won Sale Process deal lands in Operation Process **Accounting** (confirmed by iFixz), which is where Zentra imports start.
- OT-BM-05: A Bitrix24 title containing the word "cancel" cancels the Zentra deal (v7.6: as a whole word, so a name such as "Cancelo Trading" does not).

*Endpoint* - `POST /api/v1/order-tracking/bitrix24/events`
- Not behind `auth:sanctum`: Bitrix24 cannot log in. Instead the request must carry `auth[application_token]` equal to `BITRIX24_APP_TOKEN` from `.env`, compared in constant time. A missing or wrong token, or an empty `BITRIX24_APP_TOKEN`, returns `401` and nothing is queued or logged beyond the refusal.
- Rate limited to 60 requests a minute per IP; above that, `429`.
- Body as Bitrix24 sends it (`application/x-www-form-urlencoded`): `event`, `data[FIELDS][ID]`, `ts`, `auth[...]`. Only `event = ONCRMDEALUPDATE` is acted on; any other event returns `200` and is ignored. `data[FIELDS][ID]` must be a positive whole number of at most 20 digits, otherwise `422`.
- Success queues `MirrorBitrix24Deal` with the Bitrix24 deal ID only and returns `200` `{ "queued": true }` at once. The request body is not stored, and the token is never logged or returned.
- The webhook URL and the token are secrets: they never appear in the spec, code, tests, logs or commits. Tests use made-up values.

*The job* - `MirrorBitrix24Deal`
1. Find the Zentra deal by `bitrix_deal_id`. None: log `info` with the Bitrix24 deal ID and stop. A deal that is `completed` or `cancelled` is also left alone.
2. Read the deal with `crm.deal.get`, using the Bitrix24 connection of the registry module that holds the deal's record (the same `Bitrix24Client` the registry sync uses). If the read fails, the job is retried 3 times with back-off and then logged as failed; the deal does not change.
3. Sanitize `CATEGORY_ID`, `STAGE_ID` and `TITLE` (Section 7, "Sanitize before comparing"). If `CATEGORY_ID` is not `1`, log and stop.
4. If the title contains the word `cancel`, `cancels`, `canceled`, `cancelled` or `cancellation` in any case, cancel the deal (below) and stop. Since v7.6 it must be a whole word: no letter may come right before or after it, so `Deal # 52837 - CANCELLED` and `CANCELLED-52837` cancel, but `Cancelo Trading` and `Precancel` do not. Digits, spaces and punctuation count as word edges. This works from any Zentra stage and any Bitrix24 stage.
5. Map `STAGE_ID` to a Zentra target with the table below. An ignored or unknown stage: log and stop.
6. Apply the move (below).

The job always acts on the deal's **current** Bitrix24 stage, read in step 2, not on the order events arrive in. Running it twice, or for an old event, gives the same result. Each run locks the deal row (`lockForUpdate`) inside its transaction, so two jobs for one deal cannot both move it.

*Stage map (Operation Process, category 1)*

| Bitrix24 `STAGE_ID` | Bitrix24 name | Zentra target |
| --- | --- | --- |
| `C1:UC_AZF3VY` | Accounting | `accounting` |
| `C1:NEW` | Purchasing | `purchasing` |
| `C1:UC_40MQEY` | Inventory | `inventory` |
| `C1:UC_Z3JZH7` | Technical | `technical` |
| `C1:UC_F9TDRJ` | Invoicing | `invoice` |
| `C1:UC_K19VIP` | Delivery | `delivery` |
| `C1:UC_5WR1O5` | Unpaid/ Terms | `collection` `in_progress` |
| `C1:WON` | Done | Collection `done`, deal `completed` |
| `C1:UC_7UYD8F`, `C1:LOSE`, `C1:UC_BKIJ1G`, `C1:UC_FJBDZW`, `C1:UC_9DIXP0` | (ignored) | none |

The stage IDs are kept in one constant map in the job's service, not in `.env`.

*The move*
- Stage order is `accounting`, `purchasing`, `inventory`, `technical`, `invoice`, `delivery`, `collection`, then "Done". The deal's current stage is the first one that is not `done` or `not_required`.
- **Forward only.** If the current stage is at or past the target, nothing changes and nothing is written. Zentra may run ahead of Bitrix24. A Bitrix24 move backwards is ignored and logged (Open Item 84).
- Otherwise, in one transaction: every stage before the target that is not `done` or `not_required` becomes `done` (Technical: see the next point); the target becomes `in_progress`; for "Done", Collection becomes `done` and the deal `completed`. `completed_at` and `started_at` are set as for a normal move.
- A skipped Technical stage that is still `not_started` becomes `not_required`, like the Inventory -> Invoicing route, because Bitrix24 does not say whether the deal needed Technical. A Technical stage already started becomes `done` (Open Item 87).
- **No checks.** A mirrored move skips every CoR check, the `StageReady` check and the stage's `ready` step. It does not create, change or delete POs, RRs, invoices, deliveries or payments, and it does not clear an Accounting hold or return; it only sets stage and deal statuses.
- **Collection stays as built in slice F:** payments decide `paid`, `partial` or `unpaid`. But because mirrored moves skip checks, mirroring Bitrix24 **Done** completes the deal **even when Zentra has no payments recorded for it**, or no invoice. Collection's own completion rule (paid in full, no 2307 pending) still applies to moves made in Zentra.
- History: one `stage.mirrored` event on the target stage (on `collection` for "Done"), `actor_user_id = null`, payload `{ "bitrix_stage_id", "from_stage", "to_stage", "skipped_stages": [...] }`. `to_stage` is `done` for "Done". No `stage.moved` or `check.failed` is written.
- After commit, dispatch `TrackingActionCompleted` for `stage.mirrored`, and `DealStageCompleted` once for each stage that became `done`, as a normal move does. Their payload carries `source: "bitrix24"`, and `WriteTrackingChangeToBitrix24` must ignore any change with that source, so a write-back added later cannot echo the change back.

*Cancel*
- In one transaction: the deal becomes `cancelled`; each of its POs that is `generated` with nothing received becomes `cancelled` (OT-LC-12). Allocated stock needs no change, because `quantity_available` already leaves out cancelled deals (OT-LC-11). Stage statuses are not changed.
- History: `deal.cancelled` on the deal's current stage, `actor_user_id = null`, payload `{ "source": "bitrix24", "bitrix_stage_id" }`. The title itself is not stored. `TrackingActionCompleted` is dispatched after commit with `source: "bitrix24"`.
- A cancelled deal is never moved again by the mirror, and is not un-cancelled when the title changes back (Open Item 84).

*Timeline* - `GET /deals/{deal}/timeline` returns `stage.mirrored` and `deal.cancelled`. A `stage.mirrored` event also has `bitrix_stage_id`, so the page can show "Moved to Delivery in Bitrix24"; every other event keeps the standard fields only.

*Polling instead of the webhook* - the registry sync already reads `STAGE_ID`: `crm.deal.list` with `select: ["*", "UF_*"]` returns it for every deal it fetches. But it fetches only deals found by `crm.stagehistory.list` with `STAGE_ID = WON`, which is the Sale Process win, so it never sees later Operation Process moves. A poll would need its own call: `crm.deal.list` with `filter: { CATEGORY_ID: 1, ">=DATE_MODIFY": <last poll minus overlap> }` and `select: ["ID", "TITLE", "STAGE_ID", "CATEGORY_ID"]`, 50 per page, calling the same move service for each deal. It is not built in this slice (Open Item 86).

Not in this slice: write-back of any kind, mirroring the Sale Process pipeline, backward moves, un-cancelling, and copying PO, SI or other fields and attached images from Bitrix24 as proof (Open Item 85).

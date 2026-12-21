# Order Tracking Specification - Cross-cutting Features

> Part of the [Order Tracking specification](SPEC.md). Section and AC numbers are the same as in the single file.

### Cross-cutting features (v7.0, slice G)

Features every stage uses. Section 3A, after Stage 8.

**What happens**
- OT-CC-01: Each stage of a deal has comments. A comment can mention staff assigned to that stage.
- OT-CC-02: Every stage move shows its date and time.
- OT-CC-03: Reports can be downloaded.
- OT-CC-04: Supplier cheques are recorded against a PO and printed.

*Comments* - `POST /deals/{deal}/stages/{stage}/comments` and `GET /deals/{deal}/comments`
- `{stage}` is one of the eight stage keys; any other value returns `404`.
- Who: anyone who may view the deal (`tracking.view` on it) may read and add comments (Open Item 80). Otherwise `403`; unauthenticated `401`.
- Request: `body` (required string, 1 to 2000 characters after sanitizing) and `mentions` (optional array of up to 10 distinct user IDs). Each mentioned user must have a `stage_assignments` row for that stage; otherwise Laravel's default `422` and nothing is written.
- Success writes the comment and `comment.added` on that stage with payload `{ "comment_id", "mentioned_user_ids" }`, dispatches `TrackingActionCompleted` after commit, and returns `201` with the comment shape: `comment_id`, `deal_id`, `stage`, `body`, `user` (`{ "id", "name" }`), `mentions` (`[{ "id", "name" }]`), `created_at` (`Y-m-d H:i:s`).
- `GET /deals/{deal}/comments` returns `{ "data": [comment shape] }`, oldest first; optional `stage` filters to one stage.
- Assigned staff for mentions: `GET /deals/{deal}/stages/{stage}/assignees` returns `{ "data": [{ "id", "name" }] }` of users with a `stage_assignments` row for the stage, by name. Same access as comments.

*My mentions* - `GET /mentions`, `can:tracking.view`. Comments that mention the caller, on deals the caller may view, newest first, paginated like `GET /deals` (15 per page). Each row is the comment shape plus `deal_number`. Read and unread state and e-mail notices are deferred (Open Item 81).

*Stage move time (OT-CC-02)* - already met: `stage.moved` events carry `occurred_at` on the timeline (AC-247), and `deal_stages` keeps `started_at` and `completed_at`. Nothing new is built.

*CSV downloads* - the delivery board (`GET /deliveries`) and the unpaid report (`GET /reports/unpaid`) accept `format=csv`.
- The response is `text/csv` with `Content-Disposition: attachment`, file names `delivery-board-<date>.csv` and `unpaid-report-<as_of>.csv`.
- The first row is the JSON row field names; then one row per JSON row, in the same order. Arrays (such as `personnel`) are joined with `"; "`, `null` is empty, and booleans are `yes` or `no`.
- A cell that starts with `=`, `+`, `-` or `@` gets a leading `'`, so spreadsheets do not run it as a formula.
- Any other `format` value returns Laravel's default `422`.

*Supplier cheques* - `POST /purchase-orders/{po}/cheques`, `GET /purchase-orders/{po}/cheques`, `GET /cheques/{cheque}/print`
- Who: writes need `tracking.act` on the Purchasing stage of the PO's deal; for a restock PO, the restock rule of Stage 3 (a manager). Reads need `tracking.view` on the deal, or `tracking.view` for a restock PO. Otherwise `403` (Open Item 82).
- Request: `cheque_number` (required, max 50), `cheque_date` (required, `Y-m-d`), `amount` (required, above 0, two decimals at most), `bank` (optional, max 100). Invalid values return Laravel's default `422`.
- Checks, in order: 1. `PoChequeable` - the PO is `generated`, `partially_received` or `received`. 2. `ChequeAmount` - `amount` is at most the PO total minus the cheques already made for it. A failed check returns `422` with the check-failure body; for a deal PO it also writes `check.failed` on the `purchasing` stage.
- Success creates the cheque with `payee` copied from the supplier name, writes `cheque.created` on the `purchasing` stage for a deal PO with payload `{ "cheque_id", "amount" }`, and returns `201` with the cheque shape: `cheque_id`, `po_id`, `po_number`, `cheque_number`, `cheque_date`, `bank`, `payee`, `amount`, `created_by` (`{ "id", "name" }`), `created_at`.
- The list returns `{ "data": [cheque shape] }`, oldest first.
- Print returns `200` with the cheque shape plus `amount_in_words`: the amount in upper-case English words, `PESOS`, then the centavos as `nn/100`, then `ONLY`, for example `12,345.50` is `"TWELVE THOUSAND THREE HUNDRED FORTY-FIVE PESOS AND 50/100 ONLY"` (format: Open Item 83). Printing on the cheque form is done by the page.

Not in this slice: editing comments and cheques, attachments on comments, cancelling cheques, and reports other than the two CSV downloads.

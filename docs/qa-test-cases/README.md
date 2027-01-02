# Zentra QA test cases

Two test-case documents cover the whole system. They are written to paste into Google Docs.

| File | What it tests | How |
| --- | --- | --- |
| [backend-test-cases.md](backend-test-cases.md) | The Laravel API: sign-in, users, modules, records, backups and every Order Tracking endpoint | An HTTP client such as Postman or Insomnia, against `http://<server>/api/v1` |
| [frontend-test-cases.md](frontend-test-cases.md) | The Next.js screens: what each role sees and can do | A browser, signed in as each test account |

Run the backend cases first. A frontend case often fails because of a backend bug, and the backend case shows the cause faster.

## Pasting into Google Docs

1. Open the `.md` file on GitHub, select the rendered page, and copy it. Or, in Google Docs, turn on **Tools > Preferences > Enable Markdown**, then use **Edit > Paste from Markdown** with the raw file.
2. Each table becomes a Google Docs table. Fill the **Result** column with `Pass`, `Fail` or `Blocked`, and write the bug ticket number next to a failure.

## Test environment

- **Fresh data.** Before a full run, reset and seed the database: `php artisan migrate:fresh --seed`. This creates the accounts below and the Order Tracking lookups (payment modes, terms, VAT types).
- **Servers.** Backend: `php artisan serve`. Frontend: `npm run dev` or a production build. Scheduled jobs, for backups and the Bitrix24 sync: `php artisan schedule:work`. Queued jobs, for the Bitrix24 stage mirror: `php artisan queue:work`. Brands and categories, needed to add a product in Purchasing: `php artisan catalog:import-lookups brands brands.csv` and `php artisan catalog:import-lookups categories categories.csv`, each CSV with a `code,name` header.
- **Email.** With `MAIL_MAILER=log`, invitation and reset emails are written to `storage/logs/laravel.log` instead of sent.
- **Dates.** Some cases need a date in the past or future. Use the dates given in the case, or today's date where it says "today".
- **Never use real client data or a real Bitrix24 webhook URL** in a test environment.

## Test accounts

Every seeded account has the password `Password123!`.

| Account | Role | Department / stage |
| --- | --- | --- |
| `superadmin1@example.com`, `superadmin2@example.com` | Super Admin | none |
| `lead_crm.head@example.com` | Department Head | Lead CRM |
| `accounting.head@example.com` | Department Head | Accounting |
| `purchasing.head@example.com` | Department Head | Purchasing |
| `inventory.head@example.com` | Department Head | Inventory |
| `technical.head@example.com` | Department Head | Technical |
| `invoicing.head@example.com` | Department Head | Invoicing (stage key `invoice`) |
| `delivery.head@example.com` | Department Head | Delivery |
| `collection.head@example.com` | Department Head | Collection |
| `<stage>.emp1@example.com` to `<stage>.emp3@example.com` | Employee | Same as the head, for example `delivery.emp2@example.com` |

- **Sales employees** are `lead_crm.emp1` to `lead_crm.emp3`. They see only deals where they are the sales owner.
- **Seeded employees are not assigned to their stage.** Case **OT-ASG-02** (backend) or **FE-TEAM-03** (frontend) assigns them. Most Order Tracking cases assume `<stage>.emp1` and `<stage>.emp2` are assigned and `<stage>.emp3` is not.
- **Since v7.5 an employee works on a deal only after claiming it.** Where a case says "as the handler", claim the deal first (OT-HND-01 or FE-HND-01).

## Getting a deal to test with

Most Order Tracking cases need a deal at a certain stage. Create one with the manual import, as a Department Head or Super Admin:

```http
POST /api/v1/order-tracking/deals
Authorization: Bearer <token>
Content-Type: application/json

{
  "bitrix_deal_id": "QA-1001",
  "deal_number": "QA Deal 1001",
  "bitrix_client_ref": "QA-CLIENT-1",
  "stage_name": "Deal won",
  "client_exists": true,
  "items": [
    { "product_name": "QA Router", "quantity": 2, "unit_price": 1500.00 },
    { "product_name": "QA Cable", "quantity": 1, "unit_price": 250.00 }
  ]
}
```

Use a new `bitrix_deal_id` and `deal_number` for each deal. The deal starts at Accounting `in_progress`. To reach a later stage, run the stage cases in order: Accounting, Purchasing, Inventory, Technical, Invoicing, Delivery, Collection. **OT-E2E-01** walks a deal through every stage.

## Conventions

- **ID.** A prefix per area plus a number, for example `AUTH-03` or `FE-DEAL-12`. Bug reports should quote it.
- **Priority.** `P1`: blocks the main flow or is a security problem. `P2`: a feature does not work as specified. `P3`: wording, layout or a rare edge case.
- **Spec reference.** `AC-123` points to `backend/spec/OrderTracking/acceptance-criteria.md`, and `AU-07` to `backend/spec/Auth/SPEC.md`. When a case and the spec disagree, the spec wins. Report the difference.
- **"Nothing is written"** means no new row in the affected table, no new entry in the deal's **Order activity** (`stage_events`), and no change to stage statuses. Check it with `GET /deals/{deal}/timeline` and `GET /deals/{deal}`.
- **Not built yet.** Module ETL items ME-04 to ME-17 (Excel import, import modes, file preview) are not in this build. Their APIs that exist are in the backend document; skip any screen that is not there.

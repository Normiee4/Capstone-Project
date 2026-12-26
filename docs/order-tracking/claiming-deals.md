# Claiming deals: who handles each stage

This guide explains how employees and department heads share the deals at their stage. The rules are in [`backend/spec/OrderTracking/deal-handlers.md`](../../backend/spec/OrderTracking/deal-handlers.md) (Order Tracking spec v7.5).

## The idea in one paragraph

A deal moves through Accounting, Purchasing, Inventory, Technical, Invoicing, Delivery and Collection. At each of these stages one person handles the deal. The first employee of that department who claims the deal becomes its handler, and the deal page shows "Delivery handled by Ana Cruz". When the head moves the deal to the next stage, nobody handles it there yet, and someone in that department claims it. The deal keeps every name, so you can see who handled each stage.

## Example

1. Sales wins deal D-1042 in Bitrix24. Zentra imports it, and it waits at Accounting with nobody handling it.
2. Ana, an Accounting employee, opens the deal and presses **Claim deal**. Accounting now shows "handled by Ana Cruz". The other Accounting employees see that Ana has it.
3. Ana validates the deal. Don Don, the Accounting head, approves it and presses **Move to next stage**.
4. The deal waits at Purchasing with nobody handling it. Sarah, a Purchasing employee, claims it and drafts the POs.
5. The same happens at Inventory, Technical (when needed), Invoicing, Delivery and Collection.
6. On the deal page, the Accounting step still shows Ana and the Purchasing step still shows Sarah.

## Who can do what

| Person | Claim an unclaimed deal | Work on the deal | Release the deal | Give the deal to someone else |
| --- | --- | --- | --- | --- |
| Employee assigned to the stage | Yes | Only while they handle it | Only their own | No |
| Department head of the stage | Yes, and **Take over** from someone | Always, claimed or not | Anyone's | Yes, to staff assigned to the stage |
| Employee not assigned, another department, Sales, Super Admin | No | No | No | No |

- **Work** means the stage's actions: validating in Accounting, drafting and generating POs, receiving stock, issuing the invoice, scheduling and confirming the delivery, recording payments and the 2307.
- **Approve** and **Move to next stage** stay with the head, as before.
- Lead CRM has no claim. Its deals belong to the sales agent who won them.

## On the deal page

Above the stage's panel, a bar says who handles the stage:

- "Nobody is handling Delivery yet. Claim this deal to work on it." The employee's buttons for that stage stay disabled until they press **Claim deal**.
- "Delivery handled by Ana Cruz (you)". Ana can work and can press **Release** to give the deal back to the team.
- The head also sees **Take over**, **Release**, and **Give to…**, a list of the stage's assigned staff.

If two people press **Claim deal** at the same moment, only one wins. The other sees "Ana Cruz is already handling this deal." and the page reloads.

Claims, releases and hand-overs appear in **Order activity**, for example "Claimed this deal", "Gave this deal from Ana Cruz to Ben Reyes" or "Took over this deal from Ana Cruz".

## On the Overview

- **Employees** see four numbers: **Your deals**, **Waiting for someone to claim**, **Your work this week** and **Mentions of you**. The first two open the deal list filtered to those deals. **Needs action** lists their deals and the unclaimed ones, oldest first, each marked "Handled by …" or "Unclaimed".
- **Heads** see the same four numbers as before, plus **Who is handling what**: each assigned employee with their count of open deals, and the unclaimed count, in red when above zero.

## Things that happen on their own

- **An employee is unassigned from the stage, or moves to another department.** Their open deals at that stage are released automatically, and the activity reads "Released from Ana Cruz, who is no longer assigned here". Deals they already finished keep their name.
- **A deal is returned in Accounting.** It keeps its handler, so the same person fixes it.
- **A user account is deleted.** Their deals lose the handler and become unclaimed.
- **A user is deactivated.** Their deals stay with them until the head releases them or gives them to someone else.

## For developers

- **Column:** `deal_stages.handler_user_id`, nullable, set to null when the user is deleted.
- **Endpoint:** `PUT /api/v1/order-tracking/deals/{deal}/stages/{stage}/handler` with `{ "user_id": <id> | null }`. Send your own id to claim, `null` to release, and another id to reassign.
- **Permission rule:** the `own` rule of `tracking.act` on a saved `DealStage` also requires `handler_user_id` to be the user. Checks on an unsaved `DealStage`, such as `GET /my-stages`, the catalog guard and restock receiving, ignore the handler.
- **History events:** `stage.claimed`, `stage.released` and `stage.reassigned`, with payload `{ from_user_id, to_user_id }`, plus `reason: "unassigned"` on automatic releases.
- **Deal list filter:** `GET /deals?stage=delivery&handled_by=me|none`.
- **Tests:** `backend/tests/Feature/OrderTracking/DealHandlerTest.php` (AC-341 to AC-360) and `tests/Feature/IAM/TrackingScopeTest.php` (AU-17, AU-18).

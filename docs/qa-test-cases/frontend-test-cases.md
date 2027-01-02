# Zentra frontend (screens) test cases

Read [README.md](README.md) first: it lists the test accounts, how to create test deals, and the conventions.

- **Browsers:** the latest Chrome and Firefox on desktop. Repeat the P1 cases on one phone-sized window (390 px wide).
- **Text in quotes** is the exact text on screen. A different wording is a P3 bug unless it changes the meaning.
- **Every page** should load without errors in the browser console. Note any red console error in the Result column, even when the case passes.

---

## 1. Sign in, password and session (FE-AUTH)

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| FE-AUTH-01 | P1 | Sign in | Signed out | Open `/login`, enter `accounting.head@example.com` and `Password123!`, press Sign in | Toast "Signed in"; the Overview (`/workspace`) opens; the sidebar shows the user's name and role | |
| FE-AUTH-02 | P1 | Wrong password | Signed out | Sign in with a wrong password | "Sign in failed" with the server message; the user stays on `/login`; the password field keeps focus or is easy to retype | |
| FE-AUTH-03 | P2 | Show and hide password | `/login` | Type a password, press "Show password", then "Hide password" | The text toggles between visible and dots; the button's label changes | |
| FE-AUTH-04 | P2 | Required fields | `/login` | Press Sign in with empty fields; with `abc` as email | The form does not submit; each field shows why | |
| FE-AUTH-05 | P2 | Server down | Stop the backend | Try to sign in | "Unable to reach the authentication server." | |
| FE-AUTH-06 | P1 | Protected pages need a session | Signed out | Open `/workspace`, `/order-tracking`, `/order-tracking/1` directly | Each sends the user to sign in, or shows "Your session expired" with "Go to sign in" | |
| FE-AUTH-07 | P1 | Sign out | Signed in | Open the account menu, choose sign out; then press the browser Back button | Toast "Signed out"; `/login` opens; Back does not show private data | |
| FE-AUTH-08 | P2 | Session refresh | Signed in, leave the tab idle for 16 minutes | Click any page | The page loads without asking to sign in again (the token refreshes) | |
| FE-AUTH-09 | P2 | Forgot password | `/forgot-password` | Enter an existing email and submit; repeat with `nobody@example.com` | Both show "Reset request sent" with the same text | |
| FE-AUTH-10 | P1 | Reset password | A reset link from a Super Admin (backend USR-10) | Open the link, enter the new password twice, press "Update password"; sign in with it | "Password updated"; the new password works; the old one fails | |
| FE-AUTH-11 | P2 | Reset password errors | Reset page | Type two different passwords; use a wrong token | "Passwords do not match."; "Couldn't reset password" with the reason | |
| FE-AUTH-12 | P1 | Suspended user | A Super Admin suspends the signed-in user (backend USR-07) | The user clicks any page | They are signed out or shown an error; they cannot keep working | |
| FE-AUTH-13 | P1 | Open an invitation link | Signed out; an invitation link (backend USR-11) | Open the link | "Accept your invitation" with the invited email. Only the form shows, like the login page: no sidebar, header or account icon | |
| FE-AUTH-14 | P1 | Accept an invitation | FE-AUTH-13 | Enter the same new password twice, press "Activate account"; sign in with it | "Account activated"; `/login` opens; the new password works, with the invited role | |
| FE-AUTH-15 | P2 | Invitation password checks | FE-AUTH-13 | Type two different passwords; type a password shorter than 8 characters | "Passwords do not match."; the form does not submit the short one and says why | |
| FE-AUTH-16 | P1 | Used or expired invitation | FE-AUTH-14 done; a link replaced by a newer one (backend USR-13) | Open each link again and submit a valid password | "This invitation link is invalid or has expired. Ask your administrator for a new one."; nothing changes | |
| FE-AUTH-17 | P2 | Incomplete invitation link | Signed out | Open `/accept-invite` without `token` and `email` | "This invitation link is incomplete or invalid. Please ask your administrator to send a new invitation."; "Activate account" is disabled | |
| FE-AUTH-18 | P2 | Invitation email | Real email is set up (not `MAIL_MAILER=log`) | Invite an inbox you can open (backend USR-11) | The email "You have been invited to the iFixz workspace" arrives with the right email and role; "Accept invitation" opens the page | |

## 2. Navigation and access per role (FE-NAV)

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| FE-NAV-01 | P1 | Super Admin sidebar | `superadmin1` | Look at the sidebar | Overview, Order tracking, Data pipeline, Module registry, Integration hub, Backups & restore | |
| FE-NAV-02 | P1 | Department Head sidebar | `delivery.head` | Look at the sidebar | Overview, Order tracking, Data pipeline, Module registry, Integration hub. No Backups & restore | |
| FE-NAV-03 | P1 | Employee sidebar | `delivery.emp1` | Look at the sidebar | Overview and Order tracking only | |
| FE-NAV-04 | P1 | Blocked direct URLs | `delivery.emp1` | Type `/pipeline`, `/workspace/modules`, `/workspace/integrations`, `/backups` in the address bar | Each shows "Access restricted. Your role cannot open this page…" and no data | |
| FE-NAV-05 | P1 | Backups blocked for heads | `delivery.head` | Open `/backups` | "Access restricted" | |
| FE-NAV-06 | P2 | Collapse the sidebar | Any account | Press "Collapse sidebar", then "Expand sidebar"; reload | The sidebar collapses to icons and expands; icons keep their labels as tooltips or accessible names | |
| FE-NAV-07 | P2 | Page titles | Any account | Open each page in the sidebar | The header title and subtitle match the page, for example "Delivery board" on `/order-tracking/deliveries` | |
| FE-NAV-08 | P2 | Root redirect | Signed in | Open `/` | Redirects to `/workspace` | |
| FE-NAV-09 | P3 | Keyboard | Any account | Use Tab and Enter only to move through the sidebar and open a page | Every link is reachable with a visible focus ring | |

## 3. Overview: workspace and stage dashboards (FE-OVR)

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| FE-OVR-01 | P1 | Super Admin overview | `superadmin1` | Open Overview | Module and integration cards (Total modules, Connected systems, …) and Recent modules. No stage dashboard | |
| FE-OVR-02 | P1 | Stage head dashboard | `accounting.head`; Accounting deals open and ready | Open Overview | Four cards: "Deals at your stage", "Waiting for your sign-off", "Average time at your stage", "Moved on". "Needs action" lists up to 5 deals, oldest first, with days waiting. Subtitle "The last 30 days, compared with the 30 days before." | |
| FE-OVR-03 | P1 | Waiting alert | A deal open longer than the target (2 days) | Open Overview as the head | "Deals at your stage" is shown as an alert (red) with "Oldest has waited N days" | |
| FE-OVR-04 | P1 | Who is handling what | `delivery.head`; deals handled by emp1 and emp2, one unclaimed | Open Overview | Panel "Who is handling what", "Open Delivery deals per person.", each assigned employee with "N deals", and "Unclaimed" in red when above 0 | |
| FE-OVR-05 | P1 | Employee dashboard | `delivery.emp1` assigned, handling 2 deals; 1 unclaimed | Open Overview | Cards "Your deals" 2, "Waiting for someone to claim" 1, "Your work this week", "Mentions of you". "Needs action": "Your deals and the unclaimed ones, the oldest first." Each row says "Handled by …" or "Unclaimed" | |
| FE-OVR-06 | P1 | Cards open the filtered list | FE-OVR-05 | Click "Your deals"; go back; click "Waiting for someone to claim" | The deal list opens with "Open Delivery deals you handle" / "Open Delivery deals nobody has claimed" and only those deals | |
| FE-OVR-07 | P2 | Not assigned | `delivery.emp3` | Open Overview | "You are not assigned to Delivery yet" with the explanation; no numbers | |
| FE-OVR-08 | P2 | Collection head | `collection.head` | Open Overview | "Unpaid balance", "Overdue balance", collected amount and "Ready to close" | |
| FE-OVR-09 | P2 | Sales views | `lead_crm.head`; `lead_crm.emp1` | Open Overview as each | Head: Deals in progress, Deals won, Deals completed, Deals cancelled. Employee: "Your deals in progress" and their own numbers | |
| FE-OVR-10 | P2 | Needs-action rows open deals | Any head with deals | Click a "Needs action" row | That deal's page opens | |
| FE-OVR-11 | P2 | Nothing waiting | A head with no open deals | Open Overview | "Nothing is waiting" / "No deal is waiting at <stage>." | |
| FE-OVR-12 | P3 | Trend text | A head with activity in both periods | Read the small text under a card | "Up N from…", "Down N from…" or "Same as…" | |

## 4. Module registry (FE-MOD)

Signed in as `superadmin1` unless the case says otherwise.

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| FE-MOD-01 | P1 | Module list | Modules exist | Open Module registry | Table with Module, Type, Department, Fields, Status, Actions | |
| FE-MOD-02 | P2 | Filters | Native and external, active and inactive modules | Type in "Filter by name, key, or department"; use "Filter by status" and "Filter by type" | The table narrows; "All statuses" / "All types" reset it | |
| FE-MOD-03 | P1 | Register a module | — | Register a native module with one field of each type and a status field with options | Saved; it appears in the list with the right field count | |
| FE-MOD-04 | P1 | Activate and deactivate | A module | Press Deactivate, then Activate | Toasts "Module deactivated" / "Module activated"; the status badge changes | |
| FE-MOD-05 | P1 | Delete a module | A test module | Delete it and confirm | "Module deleted"; it is gone from the list | |
| FE-MOD-06 | P1 | Module page tabs | A module with records | Open it | Tabs "Dashboard", "Records and import", "Schema and details", "Pipeline rules" | |
| FE-MOD-07 | P1 | Edit the schema | Module page | Change the description and a field, save | "Module schema saved" | |
| FE-MOD-08 | P1 | Create a record | Records tab | Create a valid record; then one that breaks a rule | "Record created"; then "Couldn't create record" with the field error | |
| FE-MOD-09 | P1 | Import CSV | Records tab | Import a CSV with good and bad rows | "Records imported" with counts; bad rows listed with reasons | |
| FE-MOD-10 | P2 | Archive a record | Records tab | Archive a record | "Record archived"; its status changes | |
| FE-MOD-11 | P2 | External module secret | An external module | Open "Schema and details" | The endpoint URL is masked (`********`); saving without changes keeps it working | |
| FE-MOD-12 | P1 | Head sees only their department | `accounting.head` | Open Module registry | Only Accounting modules; no Activate, Deactivate or Delete buttons, or they are refused | |
| FE-MOD-13 | P2 | Records page by URL | A module | Open `/module/{id}` and `/module/{id}/records` | Redirect to the module page | |
| FE-MOD-14 | P2 | Not found | — | Open `/workspace/modules/999999` | "Module not found." | |

## 5. Data pipeline and integration hub (FE-PIPE)

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| FE-PIPE-01 | P1 | Add and save rules | `superadmin1`, a module | Open Data pipeline, choose "Target module", add a rule, press save | "Rule added", then "Pipeline rules saved" | |
| FE-PIPE-02 | P2 | Toggle and remove rules | FE-PIPE-01 | Disable a rule, enable it, press "Remove rule" | "Rule disabled", "Rule enabled", "Rule removed", and "Save rules to apply changes." | |
| FE-PIPE-03 | P1 | Validate data | Rules saved | Choose a CSV file, or paste a JSON array, and validate | "Validation complete" with cleaned rows and errors; nothing saved | |
| FE-PIPE-04 | P2 | Nothing to validate | — | Validate with no file and no JSON | "Select a CSV file or enter a JSON array of records." | |
| FE-PIPE-05 | P2 | Bad JSON | — | Paste `[{` and validate | "Validation error" / "Invalid input." | |
| FE-PIPE-06 | P1 | Import from the pipeline | Valid file | Import | "Records imported" | |
| FE-PIPE-07 | P1 | Integration hub list | External modules | Open Integration hub | Cards Connected, Disconnected, Pending; table with Endpoint (masked), Protocol, Sync interval, Last updated | |
| FE-PIPE-08 | P2 | Filter connections | FE-PIPE-07 | Use "Filter by connection status" and the search box | The table narrows | |
| FE-PIPE-09 | P2 | Change connection status | FE-PIPE-07 | Change a connection's status | "Connection status updated" | |

## 6. Backups (FE-BKP)

Signed in as `superadmin1`.

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| FE-BKP-01 | P1 | Empty state | No backups | Open Backups & restore | "No backups yet" / "Select Back up now to create the first one." | |
| FE-BKP-02 | P1 | Back up now | — | Press "Back up now" | The button reads "Backing up…" and is disabled; then "Backup created"; the backup appears in "Backup history", newest first | |
| FE-BKP-03 | P1 | Restore | A backup, then change some data | Press restore on it; "Restore this backup?" opens; type `RESTORE`; confirm | The confirm button stays disabled until `RESTORE` is typed. "Restoring…", then "Database restored". The changed data is back. A "Before a restore" backup appears | |
| FE-BKP-04 | P2 | Cancel a restore | FE-BKP-03 dialog | Press Cancel or Esc | The dialog closes; nothing changes | |
| FE-BKP-05 | P1 | Schedule | — | Choose Daily or Weekly, set "Run at" and "Backups kept", press "Save schedule" | "Backup schedule saved"; the Schedule card shows it | |
| FE-BKP-06 | P2 | Schedule errors | — | Set "Backups kept" to 0 or 366 and save | "Couldn't save the schedule" with the reason | |
| FE-BKP-07 | P2 | Storage label | — | Read the page | "Stored on this server for testing" or "Stored in Amazon S3", matching the server setup | |

## 7. Deal list (FE-LIST)

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| FE-LIST-01 | P1 | List deals | `delivery.head`; deals exist | Open Order tracking | Buttons "Delivery board", "Unpaid report", "My mentions", "Stage team"; the deals table with each deal's progress | |
| FE-LIST-02 | P1 | Search and status | FE-LIST-01 | Type part of a deal number, then of a client name; change the status filter | The table narrows. No match: "No matching deals" / "No deal matches this search and status." with a way to clear | |
| FE-LIST-03 | P2 | Paging | More than 15 deals | Go to page 2 and back | Next and previous pages load | |
| FE-LIST-04 | P1 | Employee buttons | `delivery.emp1` | Open Order tracking | No "Stage team" button; no "Failed imports" panel | |
| FE-LIST-05 | P1 | Failed imports | `accounting.head`; an import failure | Open Order tracking | "Failed imports" lists it with the check and reason; "Retry" shows "Retrying…", then the result | |
| FE-LIST-06 | P1 | Sales employee | `lead_crm.emp1` owns one deal | Open Order tracking | Only their deal | |
| FE-LIST-07 | P1 | Handler filter from the URL | `delivery.emp1` | Open `/order-tracking?stage=delivery&handled_by=me`; then `handled_by=none` | The note "Open Delivery deals you handle" / "…nobody has claimed" and only those deals | |
| FE-LIST-08 | P1 | Clear the handler filter | FE-LIST-07 | Press "Show all deals" | The note disappears; the URL loses `stage` and `handled_by`; every deal shows | |
| FE-LIST-09 | P2 | Bad filter in the URL | — | Open `/order-tracking?stage=lead_crm&handled_by=me` and `?handled_by=x` | No crash; the list shows all deals or an error message, not a blank page | |
| FE-LIST-10 | P2 | No deals | Empty database | Open Order tracking | "No deals yet" / "Deals imported from the CRM will appear here." | |

## 8. Deal page: common parts (FE-DEAL)

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| FE-DEAL-01 | P1 | Open a deal | A deal | Click "Open deal" | Deal number, client, the stage strip with each stage's status, the selected stage's panel, "Order activity" and the comments | |
| FE-DEAL-02 | P1 | Switch stages | FE-DEAL-01 | Click each stage in the strip | The panel below changes to that stage | |
| FE-DEAL-03 | P1 | Lead CRM view | FE-DEAL-01 | Select Lead CRM | "Client details" (contact, phone, email, address, "Sales agent") and the items table; no handler bar | |
| FE-DEAL-04 | P1 | Order activity | A deal with many actions | Read "Order activity" | Newest first; each line has the action, the person and the time; return and hold reasons show | |
| FE-DEAL-05 | P2 | Unknown deal | — | Open `/order-tracking/999999` | "Deal not found" and "Back to deals" | |
| FE-DEAL-06 | P1 | No access | `lead_crm.emp1`; a deal they do not own | Open it by URL | "No access" / "You don't have permission to view this deal." | |
| FE-DEAL-07 | P2 | Expired session | Sign out in another tab | Reload the deal | "Your session expired" with "Go to sign in" | |
| FE-DEAL-08 | P1 | Move to next stage | `delivery.head`; Delivery `ready` | Press "Move to next stage" | "Moving…", then "Deal moved to Collection"; the strip selects Collection | |
| FE-DEAL-09 | P1 | Only the head moves | `delivery.emp1` handling the deal; Delivery `ready` | Look at the move bar | "Waiting for the Delivery head to move the deal on."; no move button | |
| FE-DEAL-10 | P1 | Inventory asks about Technical | `inventory.head`; Inventory `ready` | Press "Move to next stage" | "Does this deal need Technical?" with the explanation; Yes routes to Technical, No to Invoicing | |
| FE-DEAL-11 | P1 | Close the deal | `collection.head`; Collection `ready` | Press "Close deal" | "Closing…", then "Deal closed"; the deal shows Completed | |
| FE-DEAL-12 | P2 | Someone else moved it | Open the deal in two tabs as the head; move in tab 1 | Move in tab 2 | "This deal changed" / "Someone else moved or closed it…"; the page refreshes | |
| FE-DEAL-13 | P2 | Comment with a mention | `delivery.emp1`; `delivery.emp2` assigned | In the Delivery comments, type a note, choose emp2 in "Mention someone", press "Post comment" (or Ctrl+Enter) | The comment appears; emp2 sees it in "My mentions" | |
| FE-DEAL-14 | P2 | Comment errors | — | Post an empty comment; open the mention list on a stage with nobody assigned | The button is disabled or shows "Comment not added"; "Nobody is assigned to this stage" | |

## 9. Deal page: claiming (FE-HND, v7.5)

Use a deal at Delivery `in_progress`. `delivery.emp1` and `delivery.emp2` are assigned, `delivery.emp3` is not.

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| FE-HND-01 | P1 | Claim a deal | `delivery.emp1`; nobody handles it | Open the deal, select Delivery | Bar: "Nobody is handling Delivery yet. Claim this deal to work on it." and "Claim deal". "Schedule delivery" is disabled. Press "Claim deal": "Claiming…", toast "You are handling this deal", bar "Delivery handled by Delivery Employee 1 (you)", "Schedule delivery" enabled | |
| FE-HND-02 | P1 | Someone else has it | FE-HND-01 done; `delivery.emp2` | Open the same deal | "Delivery handled by Delivery Employee 1"; no Claim button; the stage's work buttons are disabled | |
| FE-HND-03 | P1 | Release | FE-HND-01 done; `delivery.emp1` | Press "Release" | Toast "The deal is unclaimed again"; bar back to "Nobody is handling…" | |
| FE-HND-04 | P1 | Head takes over | emp1 handles it; `delivery.head` | Press "Take over" | Toast "You took over this deal"; the head is the handler | |
| FE-HND-05 | P1 | Head gives it to someone | `delivery.head` | Open "Give to…" (label "Give Delivery to someone"), choose emp2 | Toast "Delivery Employee 2 is handling this deal"; the bar names emp2. The list shows only assigned staff | |
| FE-HND-06 | P1 | Head works without claiming | Unclaimed deal; `delivery.head` | Look at the Delivery panel | Work buttons are enabled; bar says "Nobody is handling Delivery yet." without "Claim this deal to work on it." | |
| FE-HND-07 | P1 | Two people claim at once | emp1 and emp2 both have the deal open, unclaimed | emp1 claims; emp2 then presses "Claim deal" without reloading | emp2 sees "Couldn't change who handles this deal" / "Delivery Employee 1 is already handling this deal." and the page refreshes to show emp1 | |
| FE-HND-08 | P1 | No bar for others | `delivery.emp3` (not assigned); `inventory.emp1` | Open the deal, select Delivery | The bar shows who handles it but no buttons | |
| FE-HND-09 | P2 | Closed stage | Delivery `done`, or a cancelled deal | Open the stage | The bar shows the last handler; no buttons | |
| FE-HND-10 | P1 | Activity lines | FE-HND-01 to FE-HND-05 done | Read "Order activity" | "Claimed this deal", "Released this deal", "Took over this deal from Delivery Employee 1", "Gave this deal to Delivery Employee 2" with the actor's name | |
| FE-HND-11 | P1 | Unassigned employee loses deals | emp1 handles an open deal; the head unassigns emp1 on Stage team | Open the deal | Nobody handles it; activity "Released from Delivery Employee 1, who is no longer assigned here" | |
| FE-HND-12 | P2 | Every claimable stage has the bar | Deals at Accounting, Purchasing, Inventory, Technical, Invoicing, Collection | Open each stage as its employee | Each shows the bar; Lead CRM does not | |
| FE-HND-13 | P2 | Returned deal keeps its handler | `accounting.emp1` handles; the head returns it | Open as emp1 | Still "handled by … (you)"; emp1 can validate again | |
| FE-HND-14 | P3 | Keyboard and screen reader | — | Reach Claim, Release and "Give to…" with Tab; read with a screen reader | All reachable; "Give to…" has the label "Give Delivery to someone" | |

## 10. Deal page: Accounting (FE-ACC)

`accounting.emp1` handles the deal unless the case says otherwise.

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| FE-ACC-01 | P1 | Unpaid deals | The client has an unpaid deal | Select Accounting | "Accounting review" lists the client's unpaid deals; none: "None found in Zentra." | |
| FE-ACC-02 | P1 | Validate | — | Press "Validate", enter remarks ("Payment status, or GP for a TPC deal"), press "Validate deal" | "Validating…", then "Deal validated"; the review shows who validated and when | |
| FE-ACC-03 | P2 | Unpaid warning | FE-ACC-01 | Open "Validate deal" | "The client has 1 unpaid deal" with "You can still validate…" | |
| FE-ACC-04 | P1 | Failed check | A deal failing a check | Validate | "Cannot validate" with the check's reason | |
| FE-ACC-05 | P1 | Approve | `accounting.head`; validated | Press "Approve deal", choose Purchasing or Invoicing (service only), confirm | "Approving…", then success; Accounting shows Approved / ready | |
| FE-ACC-06 | P1 | Return | `accounting.head` | Return with a reason | "Deal returned"; status Returned; the reason appears in activity | |
| FE-ACC-07 | P1 | Hold and release | `accounting.head` | "Put on hold" with a reason; then release | "Deal put on hold"; validate and approve are disabled; release shows "Hold released" | |
| FE-ACC-08 | P2 | Reason is required | Return or hold dialog | Submit with an empty reason; with 1001 characters | Not submitted; the field explains why | |
| FE-ACC-09 | P1 | Employee cannot approve | `accounting.emp1` | Look at the panel | No Approve, Return or Hold buttons | |

## 11. Deal page: Purchasing (FE-PUR)

`purchasing.emp1` handles the deal; Purchasing `in_progress`.

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| FE-PUR-01 | P1 | Draft a PO | Products and a supplier exist | Open "New purchase order"; fill PO number, Supplier, Salesperson, Deal remark, a catalog product and unit cost per item; press "Create PO" | "Creating…", then "Purchase order created"; it appears in "Purchase orders" as Draft | |
| FE-PUR-02 | P1 | PO form checks | New PO form | Leave each required field empty; include no item; unit cost 0 | Messages "Enter a PO number", "Choose a supplier", "Enter the salesperson", "Enter the deal remark", "Include at least one item", "Enter a unit cost above zero for every included item" | |
| FE-PUR-03 | P1 | Preview and generate | A draft PO | Press "Preview PO-…", check totals, press "Generate PO" | "Generating…", then "PO PO-… generated"; status Generated | |
| FE-PUR-04 | P2 | Change draft terms | Draft PO preview | Change the payment term and EWT, press "Save terms" | Saved; the PO shows the new term. "Generate PO" is blocked with "Save or cancel the terms first" while unsaved | |
| FE-PUR-05 | P1 | Record a supplier cheque | Generated PO | Open "Cheques for PO-…", enter number, date, amount, bank; press "Record cheque" | "Cheque … recorded"; the remaining amount drops. Above the remainder: "Only ₱… is left to pay on this PO." | |
| FE-PUR-06 | P2 | Print a cheque | A cheque | Press "Print cheque …" | The cheque page opens with payee, amount in figures and in words, date and bank, laid out for the cheque form | |
| FE-PUR-07 | P2 | Not approved yet | Deal still at Accounting | Select Purchasing | "Approve the deal in Accounting first" | |

## 12. Deal page: Inventory (FE-INV)

`inventory.emp1` handles the deal; a generated PO exists.

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| FE-INV-01 | P1 | Look up a PO | — | Type the PO number ("e.g. PO-2026-001") and look up | "Looking…", then "Purchase order found" with open items | |
| FE-INV-02 | P1 | Receive and post | FE-INV-01 | Enter quantities and serials ("Scan or type"), press "Post report" | "Receiving report RR-… posted"; the reports list shows it | |
| FE-INV-03 | P2 | Receiving checks | FE-INV-01 | Quantity 0 for every item; more than open; more serials than quantity; unit cost 0 | "Enter a quantity above zero…", "Quantities must be whole numbers within the open amount", "Serial count can't exceed the received quantity", "Unit costs must be above zero, with at most two decimals" | |
| FE-INV-04 | P2 | Save without posting | FE-INV-01 | Save the report without posting; look up the PO again | "Continuing RR-…"; "This report is saved but not posted, so its items are not in stock yet." | |
| FE-INV-05 | P2 | Cost differs | FE-INV-01 | Enter a unit cost different from the PO and post | "Supplier cost differs from the PO" warning | |
| FE-INV-06 | P2 | Fully received item | Item fully received | Look up the PO | "All N received" for that item | |

## 13. Deal page: Technical (FE-TEC)

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| FE-TEC-01 | P1 | Approve technical work | `technical.head`; Technical `in_progress` | Press "Approve technical work" | "Approving…", then "Technical work approved"; "Approved, ready to move to Invoicing" | |
| FE-TEC-02 | P2 | Skipped | Deal routed without Technical | Select Technical | "No technical work needed" / "Skipped for this deal" | |
| FE-TEC-03 | P2 | Not started | Deal still at Inventory | Select Technical | "Not started yet" / "Waiting for Inventory" | |
| FE-TEC-04 | P2 | Times | Technical done | Select Technical | "Started …" and "Finished …" with the time taken | |

## 14. Deal page: Invoicing and documents (FE-INVC)

`invoicing.emp1` handles the deal; Invoicing `in_progress`.

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| FE-INVC-01 | P1 | Issue a sales invoice | — | "New invoice": choose Sales invoice, payment mode, client payment term, VAT, Products or Services, enter the number and date; check the computed amounts; press "Issue invoice" | "Issuing…", then "Invoice … and DR-… issued"; print buttons appear | |
| FE-INVC-02 | P1 | Issue a warranty receipt | Another deal | Choose Warranty receipt, press "Issue warranty receipt" | "Warranty receipt WR1-… issued" | |
| FE-INVC-03 | P1 | Print documents | FE-INVC-01 | Press "Print sales invoice", then "Print delivery receipt"; for FE-INVC-02 "Print warranty receipt" | Each opens a printable page with items, item codes and serials. The SI has VAT lines; the DR has no prices; the WR has "Grand total", "Less VAT", "Total amount due" | |
| FE-INVC-04 | P2 | Missing document | A deal without an invoice | Open `/order-tracking/{id}/documents/sales-invoice` | "No such document" | |
| FE-INVC-05 | P2 | Earlier steps not done | Invoicing not started | Select Invoicing | "You can invoice this deal once the earlier steps are done." | |

## 15. Deal page: Delivery (FE-DEL)

`delivery.emp1` handles the deal; Delivery `in_progress`.

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| FE-DEL-01 | P1 | Schedule | — | "Schedule delivery": date, AM/PM, address, crew ("Separate names with commas, up to 10."), boxes, vehicle, remarks; submit | "Scheduling…", then "Delivery scheduled for … AM"; "Delivery … is scheduled" | |
| FE-DEL-02 | P1 | Confirm with a photo | FE-DEL-01 | "Confirm delivery", choose a JPG photo, submit | "Confirming…", then "Delivery confirmed"; the photo shows under "Proof of delivery photo" | |
| FE-DEL-03 | P2 | Photo checks | Confirm dialog | Choose a PDF; a 6 MB photo | "Use a JPG, PNG or WebP photo."; "The photo must be 5 MB or smaller." | |
| FE-DEL-04 | P1 | COD cash | COD invoice | Confirm without "Cash collected (₱)" | Not submitted until the amount is entered | |
| FE-DEL-05 | P1 | Stickers | FE-DEL-01 with 3 boxes | Open stickers | Three stickers 1/3, 2/3, 3/3 with client, address, invoice and delivery number | |
| FE-DEL-06 | P1 | Delivery board | Deliveries on two days | Open "Delivery board"; use "Previous day" / "Next day" and the date picker | Only that day's deliveries, AM first; empty day: "No deliveries on this day" | |
| FE-DEL-07 | P2 | Board CSV | FE-DEL-06 | Press "Download CSV" | "Downloading…", then a `.csv` file with one row per delivery | |

## 16. Deal page: Collection and unpaid report (FE-COL)

`collection.emp1` handles the deal; Collection `in_progress`.

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| FE-COL-01 | P1 | Record a payment | — | "Record payment": amount, payment mode, date paid, receipt number; submit | "Recording…", then "Payment of ₱… recorded"; the balance drops; the payment is listed | |
| FE-COL-02 | P1 | Overpayment | Balance 6,000.00 | Enter 6,000.01 | "The amount is more than the balance."; not submitted | |
| FE-COL-03 | P2 | Mode-specific fields | — | Choose Check, then Card | Check shows cheque number, bank and cheque date; Card shows approval code and card term | |
| FE-COL-04 | P1 | Record the 2307 | Withholding invoice, fully paid | "Record 2307", date received, submit | The 2307 shows "Received …"; Collection shows "Ready to close" | |
| FE-COL-05 | P1 | Unpaid report | Open invoices | Open "Unpaid report"; change "Report date" | "Unpaid invoices", oldest due first, with aging such as "5 DAYS OVERDUE"; "As of …" follows the date | |
| FE-COL-06 | P2 | Unpaid CSV | FE-COL-05 | "Download CSV" | A `.csv` file with the same rows | |
| FE-COL-07 | P2 | All paid | No open invoices | Open the report | "Every invoice is paid" | |

## 17. Stage team and mentions (FE-TEAM)

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| FE-TEAM-01 | P1 | Head opens Stage team | `delivery.head` | Press "Stage team" on Order tracking | "Choose which employees work on your department's stage."; the three Delivery employees, each "Works on Delivery" or "Does not work on Delivery" | |
| FE-TEAM-02 | P1 | Super Admin chooses a department | `superadmin1` | Open `/order-tracking/team`, choose a department | "Choose a department" first; then that department's employees | |
| FE-TEAM-03 | P1 | Assign and unassign | `delivery.head` | Turn on emp1 and emp2; turn emp2 off again | "Saving…", then the switch stays; the change survives a reload | |
| FE-TEAM-04 | P2 | Employee blocked | `delivery.emp1` | Open `/order-tracking/team` | "Only department heads and super admins can assign stage work." | |
| FE-TEAM-05 | P2 | Department without a stage | Super Admin chooses one | Look at the page | "This department has no Order Tracking stage" | |
| FE-TEAM-06 | P1 | My mentions | Someone mentioned the user | Open "My mentions" | The comment, deal and stage, newest first; it opens the deal. None: "Nobody has mentioned you yet" | |

## 18. Cross-cutting (FE-X)

| ID | Priority | Title | Preconditions | Steps | Expected result | Result |
| --- | --- | --- | --- | --- | --- | --- |
| FE-X-01 | P1 | Buttons stop double submits | Any form | Double-click the submit button fast | One request; the button shows the "…ing" label and is disabled while saving | |
| FE-X-02 | P1 | Errors are readable | Stop the backend | Press any action | A clear error message, never a blank page or a raw stack trace | |
| FE-X-03 | P2 | Lists refresh after an action | Two tabs on the same deal | Act in one tab, focus the other | The other tab shows the change within a few seconds or after focus | |
| FE-X-04 | P2 | Phone width | 390 px wide window | Open Overview, the deal list, a deal and each dialog | No text cut off; tables scroll; dialogs fit the screen | |
| FE-X-05 | P2 | Dialogs and keyboard | Any dialog | Open it, press Tab repeatedly, then Esc | Focus stays inside the dialog; Esc closes it; focus returns to the button that opened it | |
| FE-X-06 | P2 | Money and dates | Any amounts and dates | Read them | Money as `₱1,234.50`; dates in one format across pages | |
| FE-X-07 | P3 | Print pages | Documents, stickers, cheques | Use the browser's print preview | No sidebar or buttons in the printout; one document per page | |
| FE-X-08 | P1 | No secrets on screen | External module, Bitrix24 settings | Open every page that shows a connection | No full webhook URL or token anywhere, including the page source | |

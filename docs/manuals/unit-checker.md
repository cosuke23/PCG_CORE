# MEPCOM HRMIS user manual: unit checkers and M1 checkers

## Who this is for

This manual is for unit document checkers and M1 checkers. You review members' required documents, residence location and 201 files, decide leave, manage leave credits, and keep the unit's readiness, deployments, duty roster and recalls up to date.

There are two kinds of checker account:

| Account | Signs in at | Sees |
|---|---|---|
| Unit checker (own unit) | `/unit/login` | Only members whose mother unit is your unit |
| M1 checker (all units) | `/unit/loginM1` | Members of every unit, with a unit filter on most pages |

HR creates checker accounts and decides which kind you have. A note on rules: this manual explains how the system works. Leave entitlements, day limits, credit amounts and deadlines come from the PCG directive and HR, not from this manual.

## Contents

1. Sign in with the emailed code
2. Choose your own password
3. The document review queue
4. Review required documents and the residence location
5. Review 201 files
6. Decide leave requests
7. Manage leave credits
8. Import opening balances from a CSV file
9. Readiness
10. Leave summary and CSV export
11. Deployments
12. Duty roster
13. Recall
14. Clearance, certificate and leave cards
15. File a disciplinary action (M1 only)
16. What own-unit and M1 checkers may see
17. Troubleshooting and FAQ
18. Getting help

## 1. Sign in with the emailed code

1. Open `/unit/login` (own-unit checker) or `/unit/loginM1` (M1 checker).
2. Type your email and password and click **Sign in**.
3. The page **Check your email** opens. Type the 6-digit **Sign-in code** from the email and click **Verify**. The code works once and expires after a few minutes (the page says how long).
4. If the email does not arrive within a minute, check your spam folder, then click **Didn't get it? Send a new code**. A new code can be sent once a minute and replaces the old one.
5. To use another account, click **Use a different account**.

Your review page opens: **Document review** (own unit) or **Document review · all units** (M1).

If you see "This account does not have M1 (all units) access", you used the M1 sign-in page with an own-unit account. Use `/unit/login` instead, or ask HR to grant M1 access.

To sign out, click **Sign out** at the top of the page.

## 2. Choose your own password

New checker accounts get a temporary password by email. HR never types or sees it. HR can also email you a new one if you forget yours.

1. Sign in with the temporary password (and the emailed code).
2. The page **Choose your password** opens. No other page opens until you finish.
3. Type a **New password**: at least 12 characters, with letters and numbers, not a common password, not your name, email or serial number, and different from the temporary password.
4. Type it again and click **Save and continue**.

## 3. The document review queue

The review page headline tells you how many records are waiting, for example "5 records are waiting for your review".

- Use the buttons **Waiting**, **Returned**, **Approved** and **All** to filter the list. Each shows its count.
- Type in **Search name or serial number** to find a member.
- The table shows the member, the unit (M1 only), how many documents are in, when they were uploaded, and the status.
- Click **Review** on a row to open the review dialog.

Records with no document and no residence pin are not listed. They appear once the member uploads something.

## 4. Review required documents and the residence location

The dialog lists all 10 required documents plus a **Residence location** card on the left. Click an item to see it on the right. Use **Open in a new tab** to see a file full size. For the residence location, the dialog shows the pin and an **Open in Google Maps** button.

### Approve the record

If every item is acceptable, click **Approve record**. The member is notified that the documents are approved.

### Return items

1. Tick **Return** on every item that must be uploaded again.
2. For each ticked item, write **Why it goes back** (for example "The scan is blurred; upload a clear copy", or for the location "Pin your house, not the barangay hall"). A comment is required.
3. Click **Return N items**. While any item is ticked, **Approve record** is disabled; untick everything to approve instead.

The member is notified with your comments. A returned file is cleared so its box opens for a new upload. A returned residence location clears the pin; it counts as complied once the member pins again.

### What locks and why

These rules make sure you review exactly what the member sent.

- While a record is waiting for you, the member cannot change anything on the Required documents page.
- After your decision, what you accepted stays locked for the member. Only returned items, boxes never filled, and clearances past their valid-until date open again.
- Any new upload sends the record back to **Waiting**.

If an accepted document must change, return it.

## 5. Review 201 files

Open **201 file review** in the menu. The page works like the document review: filters, search, **Review**, and the same dialog with the 11 sections A to K (Latest SOI, Appointment, Leave balance, Awards, Disciplinary action, Performance record, Legal documents, Academic records, Financial record, Retirement record, Whole-body picture). There is no residence location in this dialog.

1. Click **Review** on a row.
2. Check each section.
3. Click **Approve record**, or tick **Return** on sections that need a new file, write the reason, and click **Return N items**.

The same locks apply as for the required documents: while waiting, the member cannot upload; after review only returned and never-filled sections open; every upload goes back to waiting.

## 6. Decide leave requests

Open **Leave approval** in the menu. The number next to the menu item is the count of requests waiting.

1. Under **Waiting for approval**, read each request: member, type, dates and number of days.
2. To approve, click **Approve**.
3. To decline, write a **Note to the member** (required to decline, for example "Ship deploys on these dates"), click **Decline** and confirm.

The member gets a notification and an email. Approved leave appears on the unit calendar on this page and on every unit member's Leave page.

- M1 checkers can choose a **Unit** and click **Show**.
- Types that use credits (ordinary, terminal, RNR, solo parent, VAWC) can be approved only if the member has enough credits.
- Health and personal leave types show to other members only as "On leave". You and the member see the type.
- Checkers are emailed about requests that have waited longer than the number of days HR has set.

Click **Print leave form** on a request to print it.

## 7. Manage leave credits

Open **Leave credits** in the menu. The list shows each member's balance in each pool (Ordinary, RNR, Solo parent, VAWC). Search by **Name or serial number**; M1 checkers can also filter by **Unit**. Click a member to open their credits page with the **History**.

On a member's page:

| Card | What it does |
|---|---|
| **Set the opening balance** (or **Reset the opening balance**) | Enter the ordinary leave credits from the leave card in **Days** and the date in **As of**. From then on the monthly credit is added on the 1st of each month. A new opening balance replaces the old one and everything before its date. |
| **Add RNR days** | Enter **Days earned**, **Earned on** and **For** (what the credit is for, for example the deployment). Click **Add RNR days**. |
| **Adjust credits** | Choose the **Credits** pool, enter **Days (+ or −)**, the **Date** and the **Reason**. Click **Record adjustment**. |

The amounts of the monthly credit and the yearly allowances come from the PCG directive and HR. Approved leave is taken from the pool automatically; cancelled approved leave returns its days.

## 8. Import opening balances from a CSV file

Use this to set many opening balances at once from the leave cards.

1. On **Leave credits**, open the import page (`/unit/leave/credits/import`).
2. Click **Download the template**.
3. Fill in **days** (the ordinary leave credits on the leave card) and **as_of** (the date of that balance, as YYYY-MM-DD or MM/DD/YYYY). Rows you leave empty are not changed. The current_balance column is only there to help you.
4. Choose the file under **CSV file (up to 1 MB)** and click **Check the file**.
5. Read the preview. Each row shows the member, the balance now, the new balance, the date and a check result. Nothing is saved yet.
6. If rows need fixing, click **Upload a corrected file**. Otherwise click **Import** and confirm.

Each imported row replaces that member's earlier opening balance. The file itself is never stored.

## 9. Readiness

Open **Readiness** in the menu. The headline says how many members are available on the chosen day.

1. Choose a **Day** (and, for M1, a **Unit**) and click **Show**.
2. The tiles show **Strength**, **Available**, **On leave**, **Deployed** and **In training** (MEPTDI classes). Click a tile (**See who**) to list those people.
3. M1 checkers also see a table **By unit**. Every number in it links to the people behind it.

Own-unit checkers always stay on their own unit.

## 10. Leave summary and CSV export

Open **Leave summary** in the menu.

1. Choose the **Month** (use the arrows for the previous or next month). M1 checkers can choose a **Unit**. Click **Show**.
2. The page shows members on leave, leave days, waiting and declined requests, a table **By unit** and a table **By leave type (approved)**.
3. To download, under **Download as CSV** choose **From**, **To** and **Status**, then click **Download CSV**. Up to one year at a time.

The CSV never includes the members' reasons. Downloads are recorded in the audit log.

## 11. Deployments

Open **Deployments** in the menu. Deployed members count as away in readiness and cannot be put on the duty roster.

### Record a deployment

1. Under **Record a deployment**, choose the **Member** and the **Kind**: Sea duty, Deployment, or Detail / temporary duty.
2. Type the **Vessel, station or mission**.
3. Enter **From** and, if it has ended, **To** (leave it empty if ongoing).
4. Optionally enter **RNR days to add** (only with an end date) and a **Note**. The page shows the RNR rule HR has set.
5. Click **Record deployment**.

### End a deployment

1. On the deployment's row, enter **Ended on**.
2. Optionally enter **RNR days to add**. They go to the member's RNR credits. Leave it empty for none.
3. Click **Save**.

## 12. Duty roster

Open **Duty roster** in the menu. The page shows one week; choose **Week of** (and, for M1, the **Unit**) and click **Show**.

### Add a duty

1. Under **Add a duty**, choose the **Member** and the **Day**.
2. Choose the **Shift**: Day (0800–1600), Night (1600–0800) or 24 hours.
3. Type the **Duty or post** and an optional **Note**.
4. Click **Add to the roster**.

Members who are deployed, on approved leave or in a MEPTDI class that day cannot be rostered; the page tells you if you try. The member is notified, and sees the duty under **My duties**.

To remove a duty, click the **x** next to it in the week table and confirm. The member is notified.

## 13. Recall

Open **Recall** in the menu. A recall sends one message to every approved member of a unit by email, as a portal notification and as an Android app alert (within 15 minutes). Members answer "On my way" or "Cannot come".

### Send a recall

1. Under **Send a recall**: own-unit checkers send to their unit (the page shows how many members); M1 checkers choose **Who**: a unit or **Every unit**.
2. Type the **Subject**, the **Message** and **Report to** (where to report).
3. Tick **I confirm this recall is authorized.**
4. Click **Send recall** and confirm.

Send a recall only when it is authorized by your command.

### Follow the answers

1. Under **Recent recalls**, open the recall. The headline shows how many have not answered, how many are on the way and how many cannot come.
2. The **Answers** table lists each member's answer, note and time.
3. When the recall is over, click **Close recall** and confirm. Members can no longer answer it.

## 14. Clearance, certificate and leave cards

The document review page shows cards at the top when there is something to act on:

| Card | What it shows |
|---|---|
| Leave | Requests waiting and who is on leave, with buttons to **Leave approval** and **Leave credits** |
| Clearances | NBI, Ombudsman and Sandiganbayan clearances that have expired or expire within 30 days |
| Certificates | Training certificates and 201 documents with an end date coming up |

Members are emailed and notified before these dates and on the day. When a clearance expires, its box opens on the member's page for the new upload; you then review it as usual.

## 15. File a disciplinary action (M1 only)

The M1 review page has a panel **File a disciplinary action**.

1. Type the member's **Serial number** and click **Find**.
2. Check that the right member is shown.
3. Choose the signed copy (PDF, JPG or PNG, up to 5 MB each). Click **Another file** to add more.
4. Click **Upload**.

## 16. What own-unit and M1 checkers may see

| Area | Own-unit checker | M1 checker |
|---|---|---|
| Required documents and residence location | Members whose mother unit is your unit | All members |
| 201 files | Members of your unit (you may open their 201 files) | All members |
| Leave approval, credits, import | Your unit | All units, with a Unit filter |
| Readiness, leave summary | Your unit | All units, by unit |
| Deployments, duty roster | Your unit | All units, with a Unit filter |
| Recall | Your unit | One unit or every unit |
| Disciplinary action | No | Yes |

"Your unit" means the mother unit the member chose at registration. If a member is missing from your lists, their mother unit may be different; ask HR to check it. Every action you take (reviews, leave decisions, credits, downloads) is recorded in the audit log under your account.

## 17. Troubleshooting and FAQ

**The sign-in code does not arrive.**
Check spam, wait a minute and click **Didn't get it? Send a new code**. If the page says the code could not be emailed, ask HR to check the email settings.

**"Invalid email, password, or inactive account."**
Check your email and password. If they are right, your account may be inactive; ask HR.

**A member says they uploaded but the record is not in my list.**
Check the **All** filter and the search. Check that the member's mother unit is your unit. A record with no document and no pin is not listed.

**I cannot approve a leave request because of credits.**
The member does not have enough credits in that pool. Check their credits page; set the opening balance or record a grant if one is missing.

**I approved something by mistake.**
For documents, return the item: the member can then upload again. For leave, the member can cancel approved leave that has not started; otherwise contact HR.

**The member cannot be added to the duty roster.**
They are deployed, on approved leave or in a class that day.

**A page says it needs a database update.**
The feature is installed but not switched on yet. Tell HR or the system administrator.

## 18. Getting help

1. **Help page**: open `/unit/help` for this manual inside the system.
2. **Support ticket**: open `/unit/support` to report a problem or ask for help, and follow the answer there.
3. **HR office**: for policy questions, account access (M1 rights, inactive accounts, new passwords) and members' unit records, contact HR.

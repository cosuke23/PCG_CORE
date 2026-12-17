# MEPCOM HRMIS user manual: HR administrators and records officers

## Who this is for

This manual is for administrators with one of these roles:

- **HR admin** (`hr_admin`): keeps the personnel master, prepares registrations, runs leave, attendance, signing and the HR assistant.
- **Records reviewer** (`records_reviewer`): reviews registrations and verifies documents. Cannot approve.
- **Records approver** (`records_approver`): approves or rejects registrations, verifies documents and may open restricted documents.

What each role may do comes from the capability matrix in the HRMIS. A page or button you do not see is not part of your role.

| Capability | What it allows | HR admin | Records reviewer | Records approver |
|---|---|---|---|---|
| `personnel.view` | Overview, Trends, Personnel, Promotions, Retirement and separation, Expiring certificates, Service certificates, Unit check | Yes | Yes | Yes |
| `personnel.edit` | Edit records, assignments, promotions, separations, positions, unit check fixes | Yes | No | No |
| `registration.create` | Prepare a personnel registration | Yes | No | No |
| `registration.review` | Open and review registrations | Yes | Yes | Yes |
| `registration.approve` | Approve or reject a registration | Yes | No | Yes |
| `documents.view` | 201 documents list and downloads | Yes | Yes | Yes |
| `documents.upload` | Upload 201 documents | Yes | No | No |
| `documents.verify` | Verify or reject a 201 document | Yes | Yes | Yes |
| `documents.restricted` | Open restricted documents (medical and similar) | No | No | Yes |
| `certificates.issue` | Issue or decline service certificates | Yes | No | No |
| `reports.view` | Reports and CSV exports | Yes | Yes | Yes |
| `org.view` | Organization and Positions and vacancies (read) | Yes | Yes | Yes |
| `insights.view` | Workforce insights | Yes | No | Yes |
| `assistant.manage` | Assistant knowledge and Questions for HR | Yes | No | No |
| `signing.view` | Signed documents, Check a signed file | Yes | No | Yes |
| `signing.manage` | Send documents for signing, upload signed files | Yes | No | No |
| `attendance.view` / `attendance.manage` | NUP attendance pages / enrolment, time clocks, imports, punches | Yes | No | No |
| `leave.view`, `leave.approve`, `leave.credits` | Leave requests, credits, readiness, deployments | Yes | No | No |
| `soi.reopen` | SOI submissions: edit or reopen a submitted SOI | Yes | No | No |
| `training_records.view` / `training_records.manage` | HRMIS training records | Yes | No | No |

An HR admin with no unit scope (organisation-wide) also sees the **MEPCOM registrations** section (Self-registrations, HR analytics, Unit accounts, Messages), the **Training** section and the **ETE watchlist**.

Super admins can do everything in this manual. Their extra tasks are in the super admin manual.

## Contents

1. Signing in
2. The admin console
3. Your unit scope (OrgScope)
4. Self-registrations (member sign-ups)
5. Personnel registrations
6. Personnel records
7. Assignments and transfers
8. Promotions
9. Retirement and separation
10. 201 documents and restricted access
11. Organization and positions
12. HRMIS overview and trends
13. Reports and exports
14. Promotion eligibility
15. Expiring certificates
16. Service certificates
17. Leave requests
18. Leave credits
19. Readiness and leave summary
20. Deployments
21. NUP attendance
22. Document signing (PNPKI)
23. Workforce insights
24. HR assistant knowledge articles
25. Questions for HR
26. Unit check
27. SOI submissions: edit and reopen
28. HRMIS training records
29. User manuals and support tickets
30. What is audited, scoped and locked
31. Troubleshooting
32. Getting help

## 1. Signing in

Administrators sign in at `/admin/login` (page title "Administrator sign in").

1. Enter your **Email address** and **Password**, then select **Sign in**.
2. Finish the second step. Which one you get depends on the setting `PCG_ADMIN_2FA`:
   - **Emailed code** (the default). The page "Check your email" asks for the 6-digit **Sign-in code** sent to your address. It works once and expires after the minutes shown on the page. Select **Verify**. If it does not arrive, check your spam folder, then select **Didn't get it? Send a new code**. A new code can be sent once a minute and replaces the old one.
   - **Authenticator app**. The first time, "Set up your authenticator" shows a QR code. Scan it with an authenticator app, type the **6-digit code from the app** and select **Turn on two-factor sign-in**. Save the **recovery codes** shown next: they appear only once. Afterwards, "Enter your code" asks for the current code from the app.
3. If you lost your phone or email is down, type one of your recovery codes (format XXXXX-XXXXX) in the code box. Each works once. Ask a super admin to reset your two-factor sign-in afterwards.

### Choosing your password

New accounts, and accounts given **Email new password**, receive a random temporary password by email. Nobody else sees it.

1. Sign in with the temporary password and finish the second step.
2. The page "Choose your password" opens before any other page.
3. Type a **New password** of at least 12 characters with letters and numbers, not a common password, not your name, email or serial number, and different from the temporary one. Type it again.
4. Select **Save and continue**. The temporary password stops working at once.

### Signing out

Open the account menu (your initials, top right) and select **Sign out**. A session also ends on its own after the number of hours set in `PCG_ADMIN_MAX_SESSION_HOURS`.

## 2. The admin console

- **Sidebar.** Every page you may open is listed on the left, grouped by section (HRMIS, Statement of Information, Leave, NUP attendance, Digital signatures, AI and assistant, Re-enlistment, MEPCOM registrations, Training, Security, Help and support). Select the bars icon to collapse it to an icon rail; the choice is remembered on this computer.
- **Go to a page.** The search box in the top bar finds any sidebar page by name. Press `/` to jump to it, type part of a page name and press Enter.
- **Theme.** The sun or moon button switches between the dark and light themes. The choice is remembered on this computer.
- **Bells.** If you may approve leave, a bell shows how many leave requests are waiting and opens Leave requests. An organisation-wide HR admin also has a bell for pending self-registrations, which opens Self-registrations.
- **Account menu.** Shows your name, email, role and unit scope, and **Sign out**.
- **Headlines.** Each page's headline says the current state, for example "5 leave requests are waiting for approval in MEPCOM".
- **Confirmations.** Actions that change records ask for confirmation in a dialog on the page. Read it before you select the confirm button.

## 3. Your unit scope (OrgScope)

Every admin account has an **access scope**, set by a super admin:

- **All of PCG (organisation-wide):** you see every person.
- **A command or unit (for example MEPCOM):** you see only personnel whose current assignment is in that unit or a unit under it.

What the scope means in practice:

- Lists, counts, reports, exports, insights, leave, attendance, signed documents and SOI submissions all show only people in your scope.
- A record outside your scope answers "not found".
- People with **no current assignment** are visible only to organisation-wide admins. The Personnel list says how many such records exist and offers **Show them**.
- Pages that cover all personnel (Self-registrations, HR analytics, Unit accounts, Messages, ETE watchlist, training tracks) refuse a scoped account with "This page covers all personnel. Your account is limited to one command or unit."

Your scope shows in the account menu next to your role.

## 4. Self-registrations (member sign-ups)

Organisation-wide HR admins only. Sidebar: **MEPCOM registrations > Self-registrations** (`/admin/dashboard`, headline area "Registration CRM").

This page lists members who registered through the public sign-up page.

### Approve or reject a sign-up

1. Open **Self-registrations**. Select **Review N pending**, or a pending row's **Review** (or double-click the row).
2. Check the photo and details.
3. In the dialog "Approve this registration?", select **Approve** or **Reject**.
4. An approved member can sign in. A rejected registration cannot sign in.

Only one approved account may exist per serial number. Pending accounts reserve nothing.

### See details

Select **View** on any row. The details dialog shows serial, rank, course, unit, mother unit and the registration date.

### Email a new password to a member

Use this when an approved member cannot sign in. Super admins and HR admins only.

1. Open the member's details with **View**.
2. Select **Email new password**. No old password is needed.
3. The member receives a random password and must choose their own at their next sign-in.

The password is never shown to you and never written to a log.

## 5. Personnel registrations

Sidebar: **HRMIS > Registrations** (`/admin/registrations`, headline "Personnel registrations"). New personnel enter the master records only through an approved registration. The approver is never the person who prepared or submitted it.

### Prepare a registration (HR admin)

1. Select **New registration**.
2. Fill in **Identity and service** and **Proposed assignment** (unit, position, effective date, order reference).
3. If a record with the same name exists and this is a different person, confirm it is a new person.
4. Select **Save draft** to finish later, or **Save and submit**. From a saved draft, select **Submit for approval**.

### Review (HR admin, records reviewer, records approver)

1. Open the registration from the list.
2. Check **Details** and **History**.
3. Under **Review**, select **Endorse**, or **Return for correction** with **Remarks** saying what must be corrected (required when returning).

### Decide (HR admin, records approver)

1. Under **Decision**, select **Approve** to create the personnel record, or **Reject**. Remarks are required when rejecting.
2. Confirm in the dialog.

If you prepared or submitted the registration, the page says "You prepared or submitted this registration, so another authorised admin must review and decide it."

## 6. Personnel records

Sidebar: **HRMIS > Personnel** (`/admin/personnel`). One record per person, identified by serial number.

### Find a person

1. Type a **Name or serial number**, or choose a **Unit (incl. subordinate units)** or **Classification**.
2. Select **Filter**. Open a person by name.

### Read a record

The page has tabs: **Record**, **Assignments**, **Rank history**, **Training**, **201 documents**. "Personnel record" shows the serial number, rank, classification, dates, contact, service status, the linked member login and the record source.

### Print the service record

Select **Service record** at the top of the person's page. It opens a printable record of everything the
HRMIS holds about their career, in date order: entry into the service, assignments, promotions, positions,
sea duty and deployments, training (including MEPTDI courses), awards, approved leave by year (days only),
separations and issued service certificates, with order references. Select **Print**, or **CSV** for the
chronology. It is not an official certificate; it leaves out disciplinary records, leave reasons and types,
and contact details. Opening and exporting it are audited, and it follows your scope.

### Edit details (HR admin)

1. Select **Edit details**.
2. Change what is wrong. The serial number cannot be changed here. Rank changes are recorded as promotions and unit changes as assignments, so their history is kept. The service status changes only through a separation record.
3. Type the **Reason for the change**. It is kept in the audit log with the previous values.
4. Select **Save changes**.

### Add training or a qualification (HR admin)

1. On the person's page, open **Add training or qualification**.
2. Enter **Title**, **Type** and, if known, **Provider**, dates, **Certificate no.** and **Valid until**.
3. Select **Add**. Entries with a valid-until date appear on Expiring certificates.

The **Add personnel** button exists, but new people normally come in through registrations (section 5).

## 7. Assignments and transfers

HR admin. On the person's page, use the card **Assign** (no current assignment) or **Transfer / reassign**.

1. Open **Record an assignment**.
2. Choose the **New unit** (only active units in your scope are offered).
3. Enter **Position / designation** (optional), **Effective date**, **Order / reference no.** (optional) and **Remarks** (optional).
4. Save. The current assignment ends the day before the new one starts.

Assignments are effective-dated. History is never edited: a transfer closes the current row and adds a new one. A transfer also ends any position the person held in the old unit.

## 8. Promotions

HR admin. On the person's page, use the card **Promotion**.

1. Open **Record a promotion**.
2. Choose the **New rank**, the **Effective date** and the **Promotion order no.** (optional).
3. Select **Record promotion**.
4. Upload the order under 201 documents (section 10).

What happens:

- The rank of record changes, and the step is added to **Rank history**.
- The rank code is also copied to the member's account and to step 1 of their SOI, which members see read-only ("Changed only by a promotion recorded by HR").
- No eligibility rule is applied. The page records the order only.

## 9. Retirement and separation

Record a separation on the person's page (HR admin). Sidebar **HRMIS > Retirement and separation** (`/admin/separations`) lists the records, attrition by year and type, and upcoming compulsory retirements.

### Record a separation

1. On the person's page, open **Record a separation** in the card "Retirement or separation".
2. Choose the **Type**: Retirement, Resignation, Discharge, End of enlistment (not re-enlisted), Death or Other.
3. Enter the **Effective date**, the **Order reference** and any **Remarks**.
4. Select **Record separation**.

This ends the current assignment and any position on the effective date and sets the service status to retired or separated. The member's sign-in account is not changed.

### Correct a mistake

Records are never deleted. Open **Reverse (recorded by mistake)** on the person's page, or **Reverse** on the separations list, type **Why it was a mistake** and select **Reverse record**. Tick **Include reversed records** on the list to see them.

### Upcoming compulsory retirements

The list appears only when `PCG_RETIREMENT_AGE` is set from the PCG directive. The system never assumes an age. `PCG_RETIREMENT_MONTHS_AHEAD` sets how far ahead it looks.

## 10. 201 documents and restricted access

Sidebar **HRMIS > 201 documents** (`/admin/documents`) lists the current versions of documents in your scope. Upload from a person's record.

### Upload a document (HR admin)

1. On the person's page, open **Upload document** in "Upload a 201 document".
2. Choose the **Category**, type a **Title** and choose the **File** (PDF, JPG or PNG, up to the size on the page).
3. Enter **Issued** and **Expires** dates if the document has them.
4. To replace an older document, choose it under **Replaces**. The replacement becomes a new version; the old version is kept.
5. Select **Upload**.

### Verify or reject (HR admin, records reviewer, records approver)

1. Find the document on 201 documents or the person's page.
2. Select **Verify**, or type remarks and select **Reject** (remarks are required to reject).

You cannot verify a document you uploaded. The page shows "Uploaded by you — another admin verifies".

### Restricted documents

Documents in restricted categories open only for roles with `documents.restricted` (records approver and super admin). Other roles see a line such as "2 restricted documents not shown (needs the restricted-documents permission)".

Files are stored encrypted, outside the web folder, and open only through the HRMIS after an access check. Every upload, download and verification is audited. Never save copies to shared folders.

## 11. Organization and positions

### Organization

Sidebar **HRMIS > Organization** (`/admin/organization`). The hierarchy of PCG headquarters, commands and their units. Select a unit to see its name, level, command group, parent, effective dates and subordinate units. Only a super admin can change the structure.

### Positions and vacancies

Sidebar **HRMIS > Positions and vacancies** (`/admin/positions`). Everyone with `org.view` can read it; HR admins change it.

The stats show **Authorized**, **Filled**, **Vacant** and **Actual strength**, and the table "Manpower complement by unit" shows each unit's over or under strength. The system counts only what HR enters; it never assumes a number.

To manage positions (HR admin):

1. **Add a position**: enter the title, unit, rank or classification and the **source reference** from the approved table of organization (required), then select **Add position**.
2. **Fill**: choose the **Person** (only people currently assigned to the unit and not holding another position), **From** date and **Order reference**, then select **Fill position**.
3. **Vacate**: enter the **Last day** and **Reason**, then select **Vacate position**. The holder stays in the position's history.
4. **Edit**: change the details and select **Save**.

A transfer or separation ends the holding automatically.

## 12. HRMIS overview and trends

### Overview

Sidebar **HRMIS > Overview** (`/admin/hrmis`, headline "Personnel overview"). Every figure is counted from the personnel master within your scope. Nothing is sampled or estimated.

1. Select a card or a bar to filter. Selections combine. **Clear all** removes them.
2. Search by name, serial number, rank or unit.
3. **Export** the visible people to CSV (needs `reports.view`). The server applies your scope again and records the export in the audit log.

Birth dates and contact details are never shown here.

### Trends

Sidebar **HRMIS > Trends** (`/admin/trends`). Strength, ending terms of enlistment, leave and deployments over time. Point at a bar for its value, or select **Show as a table** for the numbers.

## 13. Reports and exports

Sidebar **HRMIS > Reports** (`/admin/reports`, headline "HR reports").

1. Choose a **Report**: Personnel roster, Personnel by unit, Personnel by rank, Officer and non-officer distribution, Assignment history, Personnel movements (transfers), Promotions, Registration status, Missing or incomplete information, Document verification status, Training and qualifications, Promotions by year and rank, Attrition (retirement and separation), Training gaps for the next rank.
2. Choose a **Unit** or "All in my scope", and **From** and **To** dates for dated reports (default: the last 12 months).
3. Select **Show report**.
4. Select **Export CSV** (opens in Excel) or **Print**.

Reports read only the records you may see. The header says whether the report is limited to a unit or organisation-wide and when it was generated. "Training gaps for the next rank" uses the course requirements in `PCG_PROMOTION_RANKS`, which must come from the PCG directive.

## 14. Promotion eligibility

Sidebar **HRMIS > Promotions** (`/admin/promotions`, title "Promotion eligibility").

1. Choose the date, a unit and a state (Eligible; Time in grade met, schooling missing; Eligible within 6 months after the date; Not yet; No date of rank recorded; Highest rank).
2. Select **Show**. Select **Download CSV** for the full list (needs `reports.view`; audited).

The page is read-only. Time in grade comes from the date of rank in the personnel master, and schooling from the training records. The years in grade (`PCG_PROMOTION_YEARS_NON_OFFICER`, `PCG_PROMOTION_YEARS_OFFICER`) and required courses (`PCG_PROMOTION_RANKS`) are placeholder defaults until the PCG directive is set. Record an actual promotion on the person's page (section 8).

## 15. Expiring certificates

Sidebar **HRMIS > Expiring certificates** (`/admin/expiring`). Training certificates and 201 documents with an end date.

1. Choose **Within** a number of days and select **Show**.
2. Badges show how soon each one expires, or that it already expired.

Members are emailed and notified 30 days, 7 days and on the day (`PCG_CLEARANCE_REMINDER_DAYS`).

## 16. Service certificates

Sidebar **HRMIS > Service certificates** (`/admin/certificates`). Members request a Certificate of service or a Certificate of present assignment.

1. Find a request with status "Waiting for HR".
2. Select **Issue**, or **Decline** with a note (HR admin, `certificates.issue`).
3. An issued certificate freezes the name, rank, unit and dates from the personnel master and gets a QR code and a code for the public check. The member is notified and prints it from their Certificates page.
4. To withdraw an issued certificate, use the revoke action on its row.

Other roles can view requests but not decide them.

## 17. Leave requests

Sidebar **Leave > Leave requests** (`/admin/leave`). Requests of members in your scope.

1. Filter by unit, month, **Name or serial number** and status (Waiting, Approved, Declined, Cancelled, All).
2. Each request shows the type, dates, number of days, the reason and the member's credit balance for that type.
3. Select **Approve**, or type a **Note to the member** and select **Decline** (a note is needed to decline).
4. Print a leave form from the request when needed. Printing is audited.

Types that use credits need enough available credits to approve. Approving takes the days off the credits; cancelling approved leave puts them back. The member is emailed and notified of the decision; a failed email never undoes it.

The leave rules (`PCG_LEAVE_COUNT` calendar or working days, `PCG_LEAVE_HOLIDAYS`, `PCG_LEAVE_MONTHLY_CREDIT`, per-year pools, `PCG_LEAVE_BACKDATE_DAYS`, `PCG_LEAVE_REMINDER_DAYS`) are owner-set defaults until the PCG leave directive is supplied.

## 18. Leave credits

Sidebar **Leave > Leave credits** (`/admin/leave/credits`). Viewing needs `leave.view`; changing needs `leave.credits`.

### One member

1. Find the member and open them.
2. Use **Set the opening balance** (or **Reset the opening balance**): enter the ordinary leave credits on the date given, for example from the leave card, and select **Set opening balance** (or **Replace opening balance**). A new opening balance replaces the old one and everything before it. Monthly credits are added from that date.
3. Use **Add RNR days**: enter **Days earned** and **Earned on**, then select **Add RNR days**.
4. Use **Adjust credits**: choose the **Credits** pool, enter **Days (+ or −)** and a **Reason**, then select **Record adjustment**.

**Credit history** shows every entry. Nothing is edited or deleted; corrections are new entries.

### Many members from a CSV

1. Select **Import from CSV**.
2. **Download the template**. It lists every member you can manage with their current balance.
3. Fill in `days` and `as_of` (YYYY-MM-DD or MM/DD/YYYY). Rows left empty are not changed.
4. Upload the file and select **Check the file**. Every row is checked and shown first; nothing is saved yet.
5. Select **Import N rows**, or **Upload a corrected file**.

The file is never stored.

## 19. Readiness and leave summary

### Readiness

Sidebar **Leave > Readiness** (`/admin/leave/readiness`). For the day and unit you choose: **Strength**, **Available**, **On leave**, **Deployed** and **In training** (MEPTDI classes). Every tile and every number in the unit table opens the list of those people. Names open the personnel record within your scope.

### Leave summary

Sidebar **Leave > Leave summary** (`/admin/leave/summary`). Members and leave days per month and type. Export it to CSV; the export is audited and never includes leave reasons.

## 20. Deployments

Sidebar **Leave > Deployments** (`/admin/deployments`). Sea duty, deployments and details. Viewing needs `leave.view`; recording needs `leave.credits`.

1. Under **Record a deployment**, choose the **Member**, the kind, the **Vessel, station or mission**, the start date and **To** (empty if ongoing).
2. Enter **RNR days to add** only when there is an end date.
3. Select **Record deployment**.
4. To finish one, select **End**, enter **Ended on** and any **RNR days to add**, and save. The days go to the member's RNR credits.

Deployed members count as deployed in readiness. The suggested RNR days come from `PCG_RNR_DAYS_PER_30`, which must be set from the PCG directive.

## 21. NUP attendance

Sidebar **NUP attendance > Daily attendance** (`/admin/attendance`). For Non-Uniformed Personnel. Viewing needs `attendance.view`; changes need `attendance.manage`.

### Daily attendance and the report

- **Daily attendance**: one day, who timed in, late, absent, on leave or with one punch only. Filter by unit and select **Show**.
- **Attendance report**: per person for up to 93 days: working days, present, absent, on leave, late, undertime and hours worked. Export to CSV (audited).
- Open a person for their month. Select **Print** for the daily time record (audited).

### Enrol people and register time clocks (`attendance.manage`)

1. Open **Enrolment and time clocks**.
2. Under **Enrol a person**, enter the **Serial number**, the **User number on the time clock** and, if needed, **Own start time** and **Own end time**. Select **Enrol**. The person must already be in the personnel records.
3. Under **Add a time clock**, register each device and select **Add time clock**.
4. To stop, select **Stop tracking** with a reason.

Absences count only from the enrolment day.

### Import a time clock log

1. Select **Import time clock log**.
2. Choose the **Log file** (`.dat`, `.txt` or `.csv`, up to 5 MB) and optionally the time clock. Select **Check the file**.
3. Read the preview, then select **Save N punches**.

The file is never stored. Punches already on record are skipped, so the same file can be uploaded again. Punches in the future are refused: check the clock's own time.

### Add or void a punch

On the person's month, use **Add a missing punch** (date, time in or out, reason) and **Add punch**, or **Void** a wrong punch with a reason. Voided punches stay on record under **Voided punches**.

Office hours (`PCG_ATTENDANCE_START`, `_END`, `_BREAK_START`, `_BREAK_END`, `_GRACE`, `_DAYS`) are defaults until the PCG or CSC directive on NUP working hours is supplied.

## 22. Document signing (PNPKI)

Sidebar **Digital signatures > Signed documents** (`/admin/signing`). The HRMIS never signs and never holds anyone's private key. Each signatory signs on their own computer with their PNPKI certificate (Adobe Acrobat Reader, Foxit or DICT PhilSign). Viewing needs `signing.view`; running documents needs `signing.manage`.

### Send a document round its signatories (HR admin)

1. On **Signed documents**, select **New document**.
2. Enter the **Title**, the **Reference number** (optional) and the **Unit**, and choose the final **PDF**.
3. Under **Signatories, in signing order**, choose each signatory and, optionally, what they **Sign as**.
4. Select **Add document**.

Every signatory needs a registered certificate. A super admin registers them.

### Collect each signature

1. Open the document. The page says who is **Next**.
2. Download the current version and give it to that signatory.
3. They sign it and save it, changing nothing else.
4. Upload the signed file under **Signed PDF** and select **Check and accept the signature**.

The HRMIS accepts the file only if it is exactly the previous version plus one valid signature by the registered certificate, which leads to the PNPKI root and was not revoked. Every version is kept.

To stop a document, select **Cancel document** and give a reason.

### Check a signed file

**Digital signatures > Check a signed file** (`/admin/signing/verify`) checks any PDF, or another file with its `.p7s` signature. The file is checked and discarded.

### Public check

Each document has a code. Anyone who receives the signed PDF can check it on the public check page shown on the document. Put the code in the transmittal or the email.

## 23. Workforce insights

Sidebar **AI and assistant > Workforce insights** (`/admin/insights`). HR admin and records approver.

1. Choose a unit or "Everything in my scope" and select **Show**.
2. Each card shows a count or trend, its forecast with confidence, and **Where these numbers come from** (period, filters, sources, freshness).
3. Select **Show as a table** to read the numbers.
4. Use **Check the records** to open the source pages. Correct a wrong record there; the card follows.
5. If a result looks wrong, use **Report a questionable result**, say what looks wrong and select **Send report**.

Insights are advisory only. They never approve, rank or decide. Groups smaller than `PCG_INSIGHTS_MIN_CELL` show as "fewer than N". Nothing is sent to public AI services. Views are audited.

## 24. HR assistant knowledge articles

Sidebar **AI and assistant > Assistant knowledge** (`/admin/assistant/articles`). HR admin.

Members ask the HR assistant questions. It answers only from approved articles, the built-in guide and the member's own record.

### Write an article

1. Select **New article**.
2. Enter the **Title** (the question it answers), **Other ways members ask it**, the **Answer**, the **Source document**, the **Section or paragraph**, the **Effective date** and **Who may see it** (members, admins or all).
3. Copy the rule as the source states it. Do not add numbers, limits or deadlines the source does not give.
4. Select **Save draft**.

### Approve, replace or retire

- Another HR officer opens the draft, checks it against the source and selects **Approve**. The person who drafted it cannot approve it.
- To change an approved article, select **Write a replacement**. When the replacement is approved, the old article is retired at the same moment.
- To stop using an article, enter a reason under **Retire** and select **Retire**.

### Test it

Select **Try a question**, type a question, choose **Answer as for** (A member, or HR and admins) and select **Ask**. The page shows the answer and **What it considered**, with scores. If the right article scores too low, add phrasings to it.

## 25. Questions for HR

Sidebar **AI and assistant > Questions for HR** (`/admin/assistant/escalations`). Questions members sent from the assistant, limited to members in your scope.

1. Read the question.
2. Type your **Answer** and select **Send answer**.
3. The answer appears on the member's assistant page and in their notifications.

If the same question keeps coming, write an article for it.

## 26. Unit check

Sidebar **HRMIS > Unit check** (`/admin/unit-check`). Compares each member's sign-up unit (mother unit) with their current HRMIS assignment.

States: Different units, No current assignment, Not in the personnel master, Sign-up unit not in the org structure, No sign-up unit, Same unit.

Fixes (HR admin):

- **Set sign-up unit to X**: changes the member's sign-up unit to match the assignment.
- **Assign to X**: assigns the person to the sign-up unit from today.

Choose the fix that matches the orders. The sign-up unit decides which unit checker sees the member.

## 27. SOI submissions: edit and reopen

Sidebar **Statement of Information > SOI submissions** (`/admin/soi`). HR admin, within your scope.

When a member submits their Statement of Information (SOI), all six steps become read-only for them.

### Correct it yourself

1. Find the member by **Name or serial number**.
2. Select **Edit SOI**. The member's own form opens, never locked.
3. Save each step. The last step says **Save changes**. The SOI stays submitted.

### Reopen it for the member

1. Type the **Reason for reopening** (at least 5 characters).
2. Select **Reopen SOI** and confirm.
3. The member can edit again and must submit again. They are notified.

Every edit and reopening is audited. Coast Guard awards and schooling recorded by the Adjutant stay managed by the Adjutant.

## 28. HRMIS training records

Sidebar **Help and support > HRMIS training records** (`/admin/training-records`). Viewing needs `training_records.view` (HR admin, auditor, super admin); changes need `training_records.manage` (HR admin, super admin). It records the training sessions given on using the HRMIS (the proposed program is in `docs/SUPPORT_AND_TRAINING.md`).

1. Under **Plan a session**, type the **Title**, choose the **Audience**, the **Date**, **Starts** and **Ends**, the **Venue**, **Trainer**, **Agenda (one topic per line)** and the **Unit holding it**, then select **Add session**. If your account is limited to a unit, you must choose a unit within your scope.
2. Open the session. Under **Add a participant**, type a **Serial number (fills in name, rank and unit)**, or **Or the name of a guest** with the **Guest's office or unit**, and choose **Uses the HRMIS as**. Select **Add**. People outside your scope cannot be added by serial number.
3. Print the attendance sheet (signature lines and blank rows for walk-ins) for people to sign.
4. After the session, tick who attended under **Participants**, add remarks, and select **Save attendance**.
5. Under **Session status**, choose **Mark as** held, or cancelled with a **Reason (when cancelling)**, and select **Save status**. People can be removed only while the session is planned; after that they are marked absent instead.

The list page shows **People trained, by audience (held sessions)** and exports every attendance row in your scope to CSV. Every change is audited.

## 29. User manuals and support tickets

- **User manuals** (`/admin/help`): this manual and the others, inside the app.
- **Support tickets** (`/admin/support`): report a problem or ask for something.

To file a ticket:

1. Open **Support tickets**.
2. Under **File a new ticket**, choose **What is it about?** and **How serious is it?**, then type a **Subject** and **What happened, and what did you expect?**. Add the **Page address** if it helps.
3. Select **File ticket**. You get a reference such as HD-2026-00001.
4. Follow the answer on the ticket. Use **Add information** to write more. When support marks it resolved, select **It is solved: close the ticket**, or write again if it still does not work and the ticket opens again.

Never write a password in a ticket.

## 30. What is audited, scoped and locked

**Audited.** Every change made in the admin area is written to the audit log with your email, the page, the time and the result. Sign-ins and failed attempts, document downloads, exports, prints, SOI edits and reopenings, leave decisions, attendance changes and signing steps are recorded too. Passwords and file contents are never recorded.

**Scoped.** Your unit scope limits every list, count, export and action (section 3).

**Locked, and why:**

- Registrations: the preparer or submitter never decides (separation of duties).
- 201 documents: the uploader never verifies their own upload.
- Assistant articles: the drafter never approves.
- Rank: changes only through a recorded promotion, so the history is kept.
- Service status: changes only through a separation record, reversed with a reason, never deleted.
- Submitted SOI: read-only for the member until reopened.
- Signed documents: a version is never edited; only a new signature may be added.
- Punches, leave credits and separations: corrected by new entries, never edited.

## 31. Troubleshooting

| What you see | What to do |
|---|---|
| The sign-in code does not arrive | Check spam. Wait a minute, then select Didn't get it? Send a new code. Use a recovery code if you have one. Otherwise ask a super admin. |
| "Too many attempts" at sign-in | Wait a few minutes before trying again. |
| You lost your authenticator phone | Sign in with a recovery code, then ask a super admin to select Reset 2FA on your account. |
| You were signed out | Sessions end after the hours in `PCG_ADMIN_MAX_SESSION_HOURS`. Sign in again. |
| "This page covers all personnel. Your account is limited to one command or unit." | The page is for organisation-wide accounts. Ask a super admin if your scope is wrong. |
| A person is "not found" or missing from a list | They are outside your scope or have no current assignment. Check Unit check, or ask an organisation-wide admin. |
| "You prepared or submitted this registration…" | Another authorised admin must review and decide it. |
| "Uploaded by you — another admin verifies" | Ask another admin to verify the document. |
| A leave request cannot be approved | The member lacks available credits for that type. Check Leave credits. |
| "Run pcg:personnel-sync first" on Unit check | Approved registrations are not in the personnel master yet. Ask a super admin. |
| "Needs a database update that has not been applied yet" | Ask a super admin; a migration must be run after a backup. |
| Signing refuses a file ("Something was added to the file after the new signature") | The signatory changed or re-saved the file. Download the current version again and have them sign only. |
| "No PNPKI root certificate is installed" | The server owner must install DICT's certificates. Signatures cannot be confirmed until then. |
| An article cannot be approved | You drafted it. Ask another HR officer. |

## 32. Getting help

1. Open **User manuals** in the sidebar.
2. For a problem or request, file a ticket on **Support tickets**.
3. For accounts, roles, unit scope or two-factor resets, contact a super admin through your HR office.

Never send passwords, codes or recovery codes by email, chat or ticket.

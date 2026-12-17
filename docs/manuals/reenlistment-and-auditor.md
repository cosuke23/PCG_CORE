# MEPCOM HRMIS user manual: re-enlistment administrator and auditor

## Who this is for

This manual is for two admin console roles:

- **Re-enlistment administrator**: follows non-officers whose end of term of enlistment (ETE) is coming up, exports the list and keeps each member's re-enlistment process up to date. This role sees only the re-enlistment pages.
- **Auditor**: reviews records and activity without changing them. The auditor reads personnel, documents, leave and reports, reads the audit log, and oversees the AI features.

A note on rules: this manual explains how the system works. Re-enlistment requirements, terms of enlistment and deadlines come from the PCG directives and HR.

## Contents

Part A: Re-enlistment administrator

1. Sign in (password only)
2. The ETE watchlist
3. Filter and search the list
4. Export or print the list
5. Open a member's details
6. Keep the re-enlistment process up to date
7. Reminders to members

Part B: Auditor

8. Sign in
9. What the auditor can see
10. The audit log
11. AI oversight
12. Workforce insights
13. Other read-only views

Part C: Both roles

14. Troubleshooting and FAQ
15. Getting help

## Part A: Re-enlistment administrator

## 1. Sign in (password only)

1. Open `/reenlistment/login`. The page says "For re-enlistment administrators".
2. Type your email and password and click **Sign in**.
3. The **ETE watchlist** opens.

This role signs in with the password only; there is no emailed code. Keep your password private and never share the account. If your account was created with a temporary password, the page **Choose your password** opens first: type a new password (at least 12 characters, with letters and numbers, not a common password or your name or email), type it again and click **Save and continue**.

To sign out, open the account menu at the top right and click **Sign out**.

## 2. The ETE watchlist

The watchlist lists personnel registered as **non-officers**, sorted by ETE. Dates follow Philippine time.

At the top, four counters link to their lists:

| Counter | Shows |
|---|---|
| Within 3 months | ETE in the next 3 months |
| Within 6 months | ETE in the next 6 months |
| Within 12 months | ETE in the next 12 months |
| ETE passed | ETE already past |

The tabs **Due within 12 months** (the default), **ETE passed**, **No ETE** and **All** switch the list. Each shows its count.

The table shows each person's rank and name, **Command / unit**, **ETE**, **Time to ETE**, **Account** (the registration status), **Form** (whether the member has started the SOI) and **Process** (the re-enlistment status).

## 3. Filter and search the list

1. Choose **ETE within** (number of months), **Command / unit** and **Account** (for example approved only or pending only).
2. Type in **Search**: name, serial number or email.
3. Click **Apply**. Click **Clear** to reset.

## 4. Export or print the list

- Click **Export CSV** to download the list as it is filtered. The file opens in Excel.
- Click **Print** to print it.

Every export is recorded in the audit log. Treat the file as personal information: store it only where your office allows and delete it when you no longer need it.

## 5. Open a member's details

Click a name (or the arrow at the end of the row). The details page shows:

- **Term of enlistment**: date of appointment, ETE, time to ETE, command / unit and unit assignment.
- **Account and re-enlistment form**: account status, email, registration date, and from the SOI the name on the form, contact number, civil status and emergency contact.
- **Re-enlistment process**: the status and the requirements checklist.

Click **Print** to print the page. Click **Back to the ETE watchlist** to return.

## 6. Keep the re-enlistment process up to date

The heading shows the status and how many requirements are done, for example "Gathering requirements · 3 of 8 requirements".

1. Under **Requirements**, tick each requirement the member has completed. The list is the one HR set up.
2. Choose the **Status**:

   | Status | Meaning |
   |---|---|
   | Not started | Nothing done yet |
   | Gathering requirements | The member is completing the requirements |
   | Submitted for approval | The papers are submitted |
   | Re-enlistment approved | Approved |
   | Not re-enlisting | The member will not re-enlist |

3. Optionally write a **Note**.
4. Click **Save the process**.

The member gets a notification when the status changes. The page shows who changed it last and when. Roles that can only view the process see "Your role can view the process but not change it."

## 7. Reminders to members

The system emails approved non-officers and sends a portal notification at set intervals before their ETE (the intervals are set by HR). You do not need to send these yourself.

## Part B: Auditor

## 8. Sign in

1. Open `/admin/login`.
2. Type your email and password and click **Sign in**.
3. Complete the second step: the 6-digit code emailed to you (**Verify**), or the code from your authenticator app if your office uses one. Keep any recovery codes in a safe place.
4. If asked, choose your own password (at least 12 characters, with letters and numbers, not a common password or your name or email).
5. The **Overview** opens.

## 9. What the auditor can see

The auditor role is read-only for HR records. If your account is limited to a command or unit, you see only the people in it, and the audit log and ETE watchlist are not available to you (they need organization-wide access).

| Area | Menu | What you can do |
|---|---|---|
| HRMIS | Overview, Trends, Personnel, Promotions, Retirement and separation, Expiring certificates, Service certificates, Unit check, 201 documents, Reports, Organization, Positions and vacancies | View only |
| Leave | Leave requests, Leave credits, Readiness, Leave summary, Deployments | View only ("view only for your role") |
| NUP attendance | Daily attendance, Attendance report | View only |
| Digital signatures | Signed documents, Check a signed file | View, and check a file |
| AI and assistant | Workforce insights, AI oversight | View, report results, mark reports reviewed |
| Re-enlistment | ETE watchlist | View only (no export, no process changes) |
| Audit log | Audit log | View and filter |

Opening and downloading files is recorded in the audit log, like every other action.

## 10. The audit log

Open **Audit log**. It lists sign-ins (including failed attempts), every change in the admin area, and what unit checkers, members and scheduled jobs did (document reviews, leave, credits, downloads), newest first.

1. Choose **Who**: Everyone, Admins, Unit checkers, Members or System.
2. Optionally type an **Action** prefix (for example "login", "soi" or "leave").
3. Optionally type part of an admin email in **Email contains**.
4. Click **Filter**.

Each entry shows **When**, **Who**, **Action**, **Details**, **Result** and **IP**. Unit checkers appear as "unit:" followed by their email, members as "member:" followed by their email, and scheduled jobs as "system". Details hold record ids and codes, not passwords.

Useful action names include `login.failed`, `soi.reopened`, `soi.edited`, `leave.printed` and `mobile_app.downloaded`.

## 11. AI oversight

Open **AI oversight**. The headline says how many reported AI outputs are waiting for review. The page has:

- **Reported outputs**: answers from the HR assistant and results from workforce insights that a user reported, with the reason and the answer (if the conversation still exists).
- **Assistant answers, last 30 days**: how the assistant answered, by kind, and **Questions it could not answer**. A growing share of unanswered questions means HR should write or rephrase articles.
- **Disclosure**: which model runs, where, how long conversations are kept, and how changes are approved.

To review a report:

1. Read the report and the answer.
2. Write a **Review note** (what was found and done).
3. Click **Mark reviewed**.

The assistant is advisory: it never files, approves or changes anything, it answers only from HR-approved articles, the system guide and the asking member's own record, and no public AI service is used.

## 12. Workforce insights

Open **Workforce insights**. Each card is an analysis worked out from the records in your scope.

1. Optionally choose a **Unit** and click **Show**.
2. On a card, read the headline, open **Show as a table** for the numbers, and open **Where these numbers come from** for the period, filters, sources, freshness, assumptions, uncertainty and limitations.
3. If a result looks wrong, open **Report a questionable result**, say what looks wrong and click **Send report**. It goes to AI oversight.

Groups smaller than a set size show as "fewer than N" so that no one can be identified. The analyses are advisory: check the records before acting on a number.

## 13. Other read-only views

- **Overview**: a cross-filter of the personnel in your scope, without birth dates or contact details.
- **Reports**: standard reports such as promotions, attrition and training gaps.
- **Check a signed file**: upload a PDF (or a file and its .p7s signature) to check its signature. The file is not stored.
- **ETE watchlist**: as described in Part A, view only.

## Part C: Both roles

## 14. Troubleshooting and FAQ

**"Invalid admin credentials."**
Check the email and password. If they are right, your account may be inactive; ask the super admin.

**The re-enlistment administrator sees no other pages.**
That is by design: the role sees only the re-enlistment pages.

**A member is missing from the ETE watchlist.**
The list shows only accounts registered as non-officers. Check the **No ETE** and **All** tabs and the **Account** filter. Officers are not listed.

**The ETE is wrong.**
The ETE comes from the member's registration (by default three years after the date of appointment). Ask HR to correct the record.

**The auditor cannot open the audit log or the ETE watchlist.**
The account is limited to a command or unit. These pages need organization-wide access; ask the super admin.

**A page says it needs a database update.**
The feature is installed but not switched on yet. Tell the system administrator.

**The emailed code does not arrive (auditor).**
Check spam, wait a minute and click **Didn't get it? Send a new code**, or enter a recovery code if you have one.

## 15. Getting help

1. **Help page**: open `/admin/help` for this manual inside the system.
2. **Support ticket**: open `/admin/support` to report a problem or ask for help, and follow the answer there.
3. **HR office**: for re-enlistment requirements, record corrections and account access, contact HR or the super admin.

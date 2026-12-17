# MEPCOM HRMIS user manual: functional units (HRPC, CMC, PMC, GAD, RBAS)

## Who this is for

This manual is for staff of the five functional service units, who sign in with the admin role **Functional unit staff** (`service_unit`, capability `units.access`):

| Code | Unit | What it handles |
|---|---|---|
| HRPC | Human Resource Procurement Center | Recruitment and applicant processing for Officer and Non-Officer categories, including Special Enlistment and Lateral Entry |
| CMC | Career Management Center | Career development, qualifications, assignment history and promotion processing |
| PMC | Personnel Management Center | Personnel administration, leave review and monitoring, absence verification and AWOL case records |
| GAD | Gender and Development | GAD plans, budgets, activities, participation, accomplishment reporting and restricted referrals |
| RBAS | Retirement and Benefits Administration Service (Coast Guard Retirement and Benefits Administration Service, CGRBAS) | Retirement, separation, benefits cases, pensioner records and beneficiary services |

Functional units are a layer of work and roles. They are **not** a reorganization: where a person is assigned still lives in the organizational structure.

A Functional unit staff account sees only the functional units it belongs to. Every other admin page is refused. What you may do inside a unit depends on your **unit roles**, given by a super admin.

Super admins see every unit with read-only oversight, and manage units, staff and policy rules (see the super admin manual).

## Contents

1. Signing in
2. Your unit pages
3. Unit roles
4. Cases and stages
5. Separation of duties: who may never take a step
6. References, dates and evidence
7. Working a case, step by step
8. Attachments, assignment and legal hold
9. Handoffs between units
10. The "How this unit works" page
11. Policy rules: inactive until a verified source
12. HRPC: applications and recruitment cycles
13. CMC: promotion dossiers and career profiles
14. PMC: absence cases and leave checks
15. GAD: plans, reports and restricted referrals
16. RBAS: retirement, separation and claims
17. Exports and reports
18. What is audited, restricted and locked
19. Troubleshooting
20. Getting help

## 1. Signing in

1. Go to `/admin/login` and enter your **Email address** and **Password**. Select **Sign in**.
2. Enter the 6-digit **Sign-in code** sent to your email and select **Verify**. If it does not arrive, check spam and select **Didn't get it? Send a new code** (once a minute).
3. The first time, the page "Choose your password" opens. Type a new password of at least 12 characters with letters and numbers (not a common password or your name or email), type it again and select **Save and continue**.
4. You land on **Functional units**, which lists the units you work in.

Sign out from the account menu (your initials, top right) with **Sign out**.

## 2. Your unit pages

The sidebar has one section per unit you belong to, headed "CODE · Unit name", with:

- **Dashboard**: open cases, cases waiting for you, returned and aging cases, cases assigned to you, cases by stage, scheduled dates in the next 30 days, notifications and handoffs, and the unit's policy rules.
- **All cases**: the case list, with filters and **Export CSV**.
- **New ...** links, one per case type you may file (shown to processors).
- Unit pages: **Recruitment cycles** (HRPC), **Career profiles** (CMC), **Leave monitoring** (PMC), **GAD report** (GAD).
- **Handoffs**: what other units sent you and what you sent.
- **How this unit works**: the steps of every case type and who takes each.

The dashboard headline says the state, for example "12 open cases in PMC, 3 waiting for you". If it shows **Configuration needed**, some role has nobody holding it, and steps that need it are blocked until a super admin assigns it.

Cases that have had no change for the number of days in `PCG_UNITS_AGING_DAYS` count as **Aging**.

## 3. Unit roles

A person can hold several roles in a unit. No role gives legal authority: approver and recorder only **record** a decision that the competent authority made.

| Role | What it allows |
|---|---|
| Head | Assigns cases, sets legal holds, closes cases, manages recruitment cycles. Also acts as processor, reviewer and viewer |
| Processor | Prepares, edits and submits cases; withdraws them |
| Reviewer | Checks completeness, returns for completion, forwards, puts on hold and resumes |
| Approver | Records an approval decision, never on a case they prepared or submitted |
| Recorder | Records external official decisions, orders and outcomes with their references |
| Sensitive handler | Sees restricted cases and sensitive attachments. Designated by a super admin only |
| Viewer | Reads the unit's non-restricted cases |

Every role includes viewer. Approver, recorder and sensitive handler are **never** implied by another role.

A membership may be limited to the personnel of one part of the organization ("Limit to personnel of"). Then you see and work only cases and handoffs about people in that part.

## 4. Cases and stages

Every piece of work is a **case** with a reference number (for example HRPC-..., CMC-..., PMC-ABS-...). A case has a type, a stage and a history.

- A case starts in its first stage (usually Draft).
- **Steps** move it from one stage to the next. Each step names the role that may take it.
- The case page lists under **Next steps** only the steps your roles may take at its current stage.
- Final stages (for example Approved, Appointment / enlistment recorded, Effective, Closed, Outcome recorded) end the workflow.

The stages and steps of every case type are set in the system's configuration and shown on **How this unit works**, so the page always matches what the system enforces.

## 5. Separation of duties: who may never take a step

These rules apply even when you hold the role:

- **The person who prepared or submitted a case never approves it** or records its decision, order or outcome.
- **Some steps exclude whoever took an earlier step.** In CMC, whoever recorded the board recommendation does not record the approval. In PMC leave checks, whoever recorded the discrepancy does not record the correction.
- **Restricted cases** are opened and worked only by sensitive handlers, or the person the case is assigned to.
- **Nobody is given a role automatically.** With only one person in a unit, approval and recording steps stay **Blocked** until a second staff member holds that role.

Two people saving the same case at once: the second save is refused and asks you to reload, so nothing is overwritten.

## 6. References, dates and evidence

Each step says what it needs. The form asks for it and refuses the step without it.

| Need | What to enter |
|---|---|
| Reason | Why you return, hold, withdraw, resolve or decline. Required on those steps |
| Reference | The number of the order, decision or document that authorizes the step |
| Date | The effective or decision date (labelled **Effective date** for appointments and promotion orders) |
| Evidence | An attachment must already be on the case before the step (for example the signed order). Attach it first |

Enter only what the official document says. Never invent a reference or a date.

## 7. Working a case, step by step

### Start a case (processor)

1. On the dashboard select **Start a case**, or a **New ...** link in the sidebar.
2. Fill in the form. Required fields are marked.
3. Select **Save draft**. Nothing is decided until the workflow steps are recorded by the people authorized for them.

### Take a step

1. Open the case from **Waiting for your action**, **All cases** or a notification.
2. Read the **Summary**, **Details**, **Attachments** and **History**.
3. Under **Next steps**, find the step (for example **Submit application**, **Return for completion**, **Record approval**).
4. Enter the **Order, decision or document reference**, the date and the **Reason or note** when asked.
5. Select the step's button.

The case moves to the new stage and the people who can take the next step are notified. Notifications say only "REF is waiting: step", with no personal details.

### Edit details

While a case is open for editing, change the fields under **Details** and select **Save details**.

## 8. Attachments, assignment and legal hold

- **Attach**: under **Attachments**, choose a file (PDF, JPG or PNG, up to 10 MB) and select **Attach**. Every file is encrypted and opens only after an access check. Downloads are audited. Sensitive attachments are shown only to sensitive handlers.
- **Assign** (head): choose the person under **Assign to** and select **Assign**.
- **Legal hold** (head): **Place legal hold** or **Lift legal hold**, with a reason kept in the case history. Nothing in this module is deleted.

## 9. Handoffs between units

A handoff sends the **minimum data** another unit needs, never the originating case file.

| Handoff | From and to |
|---|---|
| New personnel after appointment / enlistment | HRPC to PMC and CMC, sent automatically when HRPC records the appointment |
| Service-history verification | RBAS to PMC or CMC (on an RBAS case, **Ask for service-history verification from** PMC or CMC, then **Forward for verification**) |
| Submission for GAD reporting | Any unit to GAD, with aggregate figures (**Submit counts to GAD**) |

To work a handoff you received:

1. Open **Handoffs**. The list **Received** shows each handoff with its data.
2. Select **Acknowledge**.
3. Write your response and select **Complete**. For service-history requests you may **Attach the service history** (ranks and assignments with dates only).

Acknowledging or completing twice records nothing more. Each step is in the case history and the audit log.

## 10. The "How this unit works" page

Sidebar: **How this unit works** (`/admin/units/CODE/guide`).

It shows, for each case type of the unit:

- how a case starts and all its stages;
- a table of steps: **Step**, **When the case is**, **It becomes**, **Who**, **What it needs**, **Never by**;
- your roles in the unit;
- whether any step cannot be taken with the current staff, and which.

Use it to check who must take the next step before you ask a colleague.

## 11. Policy rules: inactive until a verified source

Rules that would need a number or an official condition (age limits, examination cutoffs, entitlements, AWOL thresholds, promotion requirements, pension formulas) are kept as **policy rules**. Each one is **inactive** until:

- its source document is retrieved and marked *Verified* in the source register;
- a version is written with the text, source, page or section, effective date and owner;
- a super admin **other than the one who drafted it** activates it.

While a rule is inactive, the system applies **no** number for it. Your dashboard lists the unit's rules with "Inactive: policy confirmation required" and what is missing. Each decision stores the rule versions that were in force.

| Rule | Unit | While inactive |
|---|---|---|
| `hrpc.scheme.{officer,non_officer}.{regular,lateral_entry,special_enlistment}` | HRPC | That category and scheme cannot be filed ("Policy confirmation required") |
| `hrpc.eligibility` | HRPC | No age, education, examination or medical rule is applied |
| `cmc.promotion.requirements` | CMC | No eligibility is computed by the dossier |
| `cmc.promotion.authority` | CMC | Board and approving authority are recorded as entered, not checked |
| `pmc.leave.counting` | PMC | The leave module keeps its owner-set defaults (`config('pcg.leave')`), which are not verified |
| `pmc.awol.threshold` | PMC | An absence never becomes AWOL automatically; only a recorded order does |
| `gad.planning` | GAD | No budget share or deadline is enforced |
| `gad.referral.roles` | GAD | Handlers are whoever a super admin designates |
| `rbas.eligibility`, `rbas.benefit.formula` | RBAS | No eligibility or pension computation |

If you have the official issuance for a rule, send it to a super admin through a support ticket.

## 12. HRPC: applications and recruitment cycles

### Recruitment cycles (head)

Sidebar **Recruitment cycles**. Select **New cycle**, choose the **Category** (Officer, Non-Officer / enlisted, Non-Uniformed Personnel), the **Entry scheme** (Regular recruitment, Special Enlistment, Lateral Entry), dates and **Status** (Planned, Open, Closed), and select **Save cycle**.

### File an application (processor)

1. Select **New application**.
2. The card **Which category and entry scheme can be filed** shows each pair as Open or Not open. Only pairs whose policy rule is active can be filed.
3. Enter the applicant (last name, first name and birth date are required). The same person (name and birth date) is never created twice: a repeat application links to the existing applicant.
4. Fill in the application: category, scheme, cycle, submission date, document checklist (mark received items with `[x]`), screening schedule, evaluation result as issued, board record reference, medical clearance status and deficiencies.
5. Select **Save draft**.

### Steps

| Step | From | Who | Needs | Never by |
|---|---|---|---|---|
| Submit application | Draft, Returned | Processor | | |
| Review application | Submitted | Reviewer | | |
| Return for completion | Completeness review, Screening | Reviewer | Reason | |
| Forward to screening | Completeness review | Reviewer | | |
| Forward for review | Screening | Reviewer | | |
| Record approval | For authorized decision | Approver | Reference | The preparer or submitter |
| Record not approved | For authorized decision | Approver | Reference, reason | The preparer or submitter |
| Record appointment / enlistment | Approved | Recorder | Reference, date, evidence | The preparer or submitter |
| Put on hold | Submitted to For authorized decision | Reviewer | Reason | |
| Resume | On hold | Reviewer | | |
| Record withdrawal | Any open stage before decision | Processor | Reason | |

**Record appointment / enlistment** also asks for the **Serial number in the order** and the **Rank in the order (if any)**. An existing personnel record with that serial is linked, never overwritten; otherwise one is created. PMC and CMC each get a handoff.

## 13. CMC: promotion dossiers and career profiles

CMC prepares and records; it does not decide. Recommendation, approval and the order come from the authorized board and approving authority.

### Promotion dossier

1. Select **New promotion dossier**, enter the serial number of the person (only people within your scope can be linked), the category, the **Rank considered for**, the promotion cycle, the consideration checklist, performance records and career-development plan.
2. Select **Save draft**.

| Step | From | Who | Needs | Never by |
|---|---|---|---|---|
| Submit for consideration | Dossier in preparation, Returned | Processor | | |
| Return for completion | For consideration | Reviewer | Reason | |
| Record board recommendation | For consideration | Recorder | Reference | The preparer or submitter |
| Record not recommended | For consideration | Recorder | Reference, reason | The preparer or submitter |
| Record approval by the approving authority | Recommended | Approver | Reference, date | The preparer or submitter; whoever recorded the recommendation |
| Record Promotion Order | Approved | Recorder | Reference, date, evidence | The preparer or submitter |
| Withdraw dossier | Before a decision | Processor | Reason | |

When the Promotion Order is recorded, the rank of record changes on its effective date and the rank history is kept. This is the same promotion record HR uses on the personnel page.

### Career profiles

Sidebar **Career profiles**. Type a **Serial number** and select **Open career profile**: rank history, assignment history, promotion dossiers, awards and decorations, and qualifications, courses and verified MEPTDI completions of one person within your scope.

## 14. PMC: absence cases and leave checks

### Absence case (restricted)

An absence pending verification is **not** AWOL. The HRMIS never declares misconduct, stops salary or imposes a penalty. Formal AWOL status is recorded only from the official order. Absence cases are restricted: only sensitive handlers, or the person assigned, open them.

Fields: absent from, absent until (if known), duty or attendance evidence, leave or movement orders checked, communications and explanations received, reviewing officer.

| Step | From | Who | Needs | Never by |
|---|---|---|---|---|
| Start verification | Absence pending verification | Reviewer | | |
| Forward for review | Under review | Reviewer | | |
| Record resolution (not AWOL) | Pending verification, Under review, For authorized decision | Reviewer | Reason | |
| Record official AWOL order | For authorized decision | Recorder | Reference, date, evidence | The preparer or submitter |
| Record return to duty | AWOL recorded, Under review, For authorized decision | Recorder | Date | |
| Close case | Resolved, Returned to duty | Head | | |

### Leave balance verification

Fields: the leave credits pool, the correction in days (+ or −, only when correcting) and reconciliation notes. The case page shows the member's current balances.

| Step | From | Who | Needs | Never by |
|---|---|---|---|---|
| Verify Leave Balance | Open | Reviewer | | |
| Record discrepancy | Open | Reviewer | Reason | |
| Record authorized correction | Discrepancy found | Approver | Reference, reason | The preparer or submitter; whoever recorded the discrepancy |
| Close | Verified, Correction recorded | Head | | |

A correction is posted as its own entry in the member's leave ledger. Nothing is edited.

### Leave monitoring

Sidebar **Leave monitoring**: ledger discrepancies found from the ledger itself (without any entitlement rule) and pending leave requests, oldest first. Monitoring only: approving leave stays with the unit and command chain. Open a Leave balance verification case to record the review.

## 15. GAD: plans, reports and restricted referrals

### GAD Plan and Budget, GAD Accomplishment Report

Fields: reporting year, office or unit, template used (plan) or approved plan reference (report), and the submission deadline as issued for that year. Add lines under **Programs, activities and projects** (issue, objective, activity, target, indicator, office, schedule, budget, expenditure, participants female, male and other) with **Add line**. Only counts are collected for participation, never names.

| Step | From | Who | Needs | Never by |
|---|---|---|---|---|
| Submit plan / Submit report | Draft, Returned | Processor | | |
| Review plan / Review report | Submitted | Reviewer | | |
| Return for completion | Under review | Reviewer | Reason | |
| Record approval | Under review | Approver | Reference | The preparer or submitter |
| Mark consolidated | Approved | Head | | |
| Record submission | Consolidated | Head | Reference, date | |

### GAD report

Sidebar **GAD report**: aggregate figures for a year (approved budget, expenditure, participants, unit submissions). Groups smaller than `PCG_UNITS_SMALL_CELL` show as "fewer than N" so nobody can be identified. Restricted referrals are never counted or shown.

### Restricted referral (sensitive handlers only)

Only designated sensitive handlers see or file referrals. Fields: referred to (GBSH Desk, Committee on Decorum and Investigation (CODI), disciplinary authority, other designated office), received on, and a restricted summary.

| Step | From | Who | Needs | Never by |
|---|---|---|---|---|
| Record referral | Received | Sensitive handler | Reference | |
| Record acknowledgment by the designated body | Referred | Sensitive handler | | |
| Record the official decision | With the designated body | Sensitive handler | Reference, date | The preparer or submitter |
| Close referral | Decision recorded | Sensitive handler | | |

## 16. RBAS: retirement, separation and claims

Approval here is **not payment**. A benefit counts as paid only when the responsible office's evidenced outcome is recorded. Eligibility and benefit formulas stay inactive until verified.

Case types:

- **Retirement / separation**: category, type (retirement, separation, other), planned date, service-history verification notes, clearance checklist, responsible office, and an estimate only from a validated estimator, labelled as an estimate.
- **Benefits claim / pensioner service**: service requested (benefits claim, pensioner verification, certificate request, pension document request, beneficiary service), pensioner verification status, responsible office and details.

Both use the same steps:

| Step | From | Who | Needs | Never by |
|---|---|---|---|---|
| Submit for document review | Draft, Returned | Processor | | |
| Return for completion | Documents under review, For clearance, For authorized review | Reviewer | Reason | |
| Forward to clearance / verification | Documents under review | Reviewer | | |
| Forward for review | For clearance / verification | Reviewer | | |
| Record approval | For authorized review | Approver | Reference | The preparer or submitter |
| Forward to responsible office | Approved | Processor | Reference | |
| Record outcome from the responsible office | Forwarded | Recorder | Reference, date, evidence, outcome | The preparer or submitter |
| Close case | Outcome recorded | Head | | |

The outcome choices are Paid (per finance record), Document / certificate released, Not paid / not granted, and Other (state in the reason).

### Beneficiaries

Under **Beneficiaries**, select **Add declared beneficiary** with name and relationship. A recorder who did not prepare or submit the case then records **Verified** or **Not verified** with **Record**. Declared is not the same as verified.

## 17. Exports and reports

- **Export CSV** on **All cases** exports the cases you may see with the current filters. The file carries the time (Asia/Manila) and the filters, neutralizes spreadsheet formulas and shows restricted references as "(restricted)".
- Every export and download is audited.
- Lists and counts include only cases you are authorized to see.

## 18. What is audited, restricted and locked

- **Audited:** every step, edit, assignment, legal hold, attachment upload and download, handoff action and export, with your account and the time.
- **Restricted:** PMC absence cases and GAD referrals are worked only by sensitive handlers (or the person assigned). Sensitive attachments follow the same rule.
- **Scoped:** a membership limited to part of the organization sees only cases and handoffs about people there.
- **Locked, and why:**
  - The preparer or submitter never approves or records the decision, so no one decides their own case.
  - Evidence steps refuse to run without an attachment, so every recorded order is backed by the document.
  - Inactive policy rules are never applied, so no unverified number decides anything.
  - Nothing is deleted; cases carry a legal hold and a retention date.

## 19. Troubleshooting

| What you see | What to do |
|---|---|
| A step shows Blocked, or is missing from Next steps | Your roles do not allow it, or you prepared or submitted the case. Check How this unit works and ask a colleague with the role. |
| "Configuration needed: no staff member holds ..." | Ask a super admin to add a staff member with that role. |
| A category and scheme shows "Not open" | Its policy rule is inactive. It opens only when a super admin activates it with a verified source. |
| A step asks for evidence | Attach the signed document first, then take the step. |
| "Reload" or the save was refused | Someone else saved the case first. Reload, check their change, then save again. |
| A case or person cannot be found | It is restricted or outside your scope. |
| Every other admin page says forbidden | Expected: a Functional unit staff account works only in its units. |
| The sign-in code does not arrive | Check spam, wait a minute and resend. Otherwise ask a super admin. |

## 20. Getting help

1. Read **How this unit works** in your unit's sidebar.
2. Open **User manuals** under Help and support if your account shows it.
3. Report a problem or send an official issuance through **Support tickets**, or ask your unit head to contact a super admin.

Never send passwords or sign-in codes by email, chat or ticket.

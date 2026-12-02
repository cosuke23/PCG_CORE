# Functional units: HRPC, CMC, PMC, GAD, RBAS (CGRBAS)

Owner request 2026-12-01. Five **functional service units** inside MEPCOM HRMIS.
They are a layer of work and roles, **not an org restructure**:

| Concept | Where it lives | What it decides |
|---|---|---|
| Operational unit (where a person is assigned) | `org_units`, `personnel_assignments` | Command/unit hierarchy, OrgScope |
| Functional unit (who processes the case) | `functional_units`, `functional_unit_members` | Which staff work a case type, and with which role |
| Record scope (whose records a staff member may see) | `functional_unit_members.scope_org_unit_id` | Optional limit to an org subtree; empty = the unit's whole case load |

Parent office and jurisdiction are settings on each unit (`/admin/units-admin`), changeable without code.

| Code | Name | Official name / alias |
|---|---|---|
| HRPC | Human Resource Procurement Center | Human Resource Procurement Center |
| CMC | Career Management Center | Career Management Center |
| PMC | Personnel Management Center | Personnel Management Center |
| GAD | Gender and Development | Gender and Development |
| RBAS | Retirement and Benefits Administration Service | Coast Guard Retirement and Benefits Administration Service (CGRBAS) |

## Labels used in this document

- **[VERIFIED]** Verified source requirement: rule text retrieved, checked and marked *verified* in the source register.
- **[USER]** User-requested feature: asked for by the owner (2026-12-01 request).
- **[PROP]** Proposed workflow: a reasonable default for review, not taken from an issuance.
- **[CONFIRM]** Policy confirmation required: depends on an issuance not yet retrieved or verified. Stays **inactive**.

As of 2026-12-01, **no rule is [VERIFIED]**. The official sites refused automated access from the build environment (HTTP 403), so every source is registered as *Not retrieved* and every policy rule is inactive. The workflows run without them. Anything that would need a number (age limit, cutoff, entitlement, AWOL threshold, pension percentage) is not implemented, or is refused until the rule is activated.

## What was built

| Area | Label | Where |
|---|---|---|
| Case engine (stages, transitions, roles, reason/reference/date/evidence, separation of duties, optimistic locking, history, notifications, audit) | [USER] + [PROP] | `config/pcg_units.php` `case_types`, `App\Support\Units\UnitCases` |
| Access and isolation (membership, roles, scope, restricted cases, handlers-only types) | [USER] | `App\Support\Units\UnitAccess` (every list, count, export and download starts from `caseQuery`) |
| Policy register (versioned rules, inactive until verified) and source register | [USER] | `App\Support\Units\UnitPolicies`, `policy_rules`, `policy_sources`, `/admin/units-admin` |
| Handoffs between units (minimum data, acknowledge, complete) | [USER] | `App\Support\Units\UnitHandoffs`, `unit_handoffs` |
| HRPC applications, recruitment cycles, applicant dedupe, link to personnel only with the appointment order, handoff to PMC and CMC | [USER] | case type `hrpc_application`, `/admin/units/HRPC/cycles` |
| CMC promotion dossiers; rank changes only with the recorded promotion order (history kept) | [USER] | `cmc_promotion`, `App\Support\Promotions::record` (also used by `PersonnelController::promote`), career profile `/admin/units/CMC/career/{id}` with MEPTDI LMS completions |
| PMC absence cases ("Absence Pending Verification", never automatic AWOL), leave balance verification with authorized corrections, leave monitoring | [USER] | `pmc_absence` (restricted), `pmc_leave_check`, `/admin/units/PMC/leave` |
| GAD Plan and Budget, Accomplishment Report, aggregate report with small-cell suppression, restricted referral register (GBSH Desk / CODI) | [USER] | `gad_plan`, `gad_report`, `gad_referral` (handlers only), `/admin/units/GAD/report` |
| RBAS retirement/separation and claims, beneficiaries declared vs verified, approval is never payment | [USER] | `rbas_retirement`, `rbas_claim`, outcome recorded only from the responsible office with evidence |
| Leave race fixes: no double deduction on concurrent approval, no double restore on cancel | [USER] (verification 6) | `LeaveActions::decide`, `LeaveController::cancel` |
| Provisioning command | [USER] | `php artisan pcg:units-provision [--accounts] [--apply]` |

## Accounts

`pcg:units-provision --accounts` creates, when missing: colminasjulius+hrpc, +cmc, +pmc, +gad and +rbas (gmail.com). These are application accounts only. No mailbox is created and no email is sent.

- Role `service_unit`. Membership in its own unit with `head,processor,reviewer,approver,recorder`. It is **not** a sensitive handler: a super admin designates handlers on `/admin/units-admin`.
- The initial password comes only from the environment variable `PCG_UNIT_INITIAL_PASSWORD` for that one command. It is hashed, and never stored in a file, logged or printed.
- `must_change_password` is set. After the normal second sign-in step (emailed code), the account must choose its own password before any page opens.
- **Idempotent.** A second run creates nothing and never resets a password. An email already used by another account (any other role) is reported as **CONFLICT** and left unchanged, so no account is taken over.
- A `service_unit` account sees only the Functional units section. Every other admin page returns 403.
- Head roles alone cannot approve or record their own case: separation of duties still applies (not the preparer or submitter, not whoever recorded the earlier step). With one account per unit, approval steps show **Blocked** until a second staff member holds that role. Add staff on `/admin/units-admin` (create the admin account first with role "Functional unit staff"). The first card there (staffing readiness) lists, per unit, each step that still needs a person or a second person.

## Roles and permissions matrix

Unit roles (`config('pcg_units.roles')`). Implied roles: head adds processor, reviewer and viewer; every role adds viewer. Approver, recorder and sensitive_handler are never implied.

| Action | viewer | processor | reviewer | approver | recorder | head | sensitive_handler | super_admin (not a member) |
|---|---|---|---|---|---|---|---|---|
| Open unit dashboard, list, export (own scope) | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | read-only oversight |
| Create / edit a case | | ✓ | edit only | | | ✓ | handlers-only types | |
| Review, return, screen, forward, hold/resume | | | ✓ | | | ✓ | | |
| Approve / decide (not own case) | | | | ✓ | | | | |
| Record order / appointment / outcome (evidence, not own case) | | | | | ✓ | | | |
| Assign, legal hold, close, recruitment cycles | | | | | | ✓ | | |
| See restricted cases and sensitive attachments | | (only if assigned) | | | | | ✓ | |
| GAD referral register | | | | | | | ✓ | |
| Staff, roles, unit settings, policy and source registers | | | | | | | | `units.manage` |

Admin capabilities (`AdminPermissions`): `units.access` = super_admin and service_unit. `units.manage` = super_admin.

## Source register (S1–S8)

| Code | Issuer | Document | Date | Used for | Status |
|---|---|---|---|---|---|
| S1 | Philippine Coast Guard | PCG Citizen's Charter 2025 | 2025-03-30 | HRPC inquiry routing; CGRBAS services and official name; leave service | Not retrieved |
| S2 | Congress | RA 9993, Philippine Coast Guard Law of 2009 | 2010-02-12 | Appointment and promotion authorities; benefits; retirement | Not retrieved |
| S3 | DOTr / PCG | IRR of RA 9993 | to confirm | Promotion board and approval roles; personnel status references | Not retrieved |
| S4 | Philippine Coast Guard | SOP 13-24, GAD Focal Point System | 2024-06-14 | GAD planning and reporting workflow | Not retrieved |
| S5 | Philippine Coast Guard | PCG Circular 15-24, Safe Spaces Policy | 2024-06-13 | GBSH Desk, CODI, confidentiality | Not retrieved |
| S6 | PCW | MC 2026-04, FY 2027 GAD Plans and Budget | to confirm | GPB templates and deadlines | Not retrieved |
| S7 | MEPCOM | Leave-audit report (article) | 2024-11-30 | Context only (not an entitlement rule) | Not retrieved |
| S8 | Congress / NPC | RA 10173, Data Privacy Act of 2012 | 2012-08-15 | Data minimization, restricted access, security | Not retrieved |

To verify a source, retrieve the full document, set its status on `/admin/units-admin` to *Verified*, and note any amendments.

## Policy dependencies (all [CONFIRM], inactive)

| Rule key | Unit | Effect while inactive |
|---|---|---|
| `hrpc.scheme.{officer,non_officer}.{regular,lateral_entry,special_enlistment}` (6) | HRPC | That category and scheme cannot be filed ("Policy confirmation required") |
| `hrpc.eligibility` | HRPC | No age, education, exam or medical rule is applied |
| `cmc.promotion.requirements` | CMC | No eligibility computed by the dossier. The older `/admin/promotions` time-in-grade defaults (2 / 3 years) are placeholders. |
| `cmc.promotion.authority` | CMC | Board and approving authority are recorded as entered, not checked |
| `pmc.leave.counting` | PMC | The leave module keeps the owner-set defaults (`config('pcg.leave')`, 2.5 days a month), which are not verified |
| `pmc.awol.threshold` | PMC | Absence never becomes AWOL automatically; only a recorded order does |
| `gad.planning` | GAD | No budget share or deadline is enforced |
| `gad.referral.roles` | GAD | Handlers are whoever a super admin designates |
| `rbas.eligibility`, `rbas.benefit.formula` | RBAS | No eligibility or pension computation |

Activating a rule needs: a new version with text, a source, page or section, effective date and owner; the source marked *Verified*; and a different super admin from the drafter. Activating retires the previous active version. Each decision stores the rule versions in force (`unit_cases.policy_refs`).

## Operating guide (short)

Each unit also has **How this unit works** (`/admin/units/{code}/guide`, in its sidebar): the steps of every case type, who takes each, what it needs and who may never take it, built from `config/pcg_units.php` so it matches what the system enforces.

1. Super admin: `/admin/units-admin`. Set each unit's parent office and jurisdiction, add staff (one role per person where possible), designate sensitive handlers for PMC and GAD.
2. HRPC head: create recruitment cycles. Once a scheme rule is active, processors file applications. Reviewers move them, the approver records the decision with its reference, and the recorder records the appointment with the order attached and the assigned serial number. The person is linked once, and PMC and CMC each get a handoff.
3. CMC: processor builds the dossier, recorder records the board recommendation, a different approver records approval, recorder attaches the promotion order and records it. The rank of record changes on that date, with promotion history kept.
4. PMC: absence cases start as *Absence Pending Verification*. AWOL is recorded only from an official order with evidence. Leave checks: *Verify Leave Balance*; a discrepancy is corrected only by an approver who did not flag it, as its own ledger entry.
5. GAD: plans and reports with lines; the aggregate report hides groups under 5. Referrals are visible to sensitive handlers only.
6. RBAS: cases and beneficiaries (declared, then verified with a reference). Approval forwards the case; *paid* is recorded only from the responsible office's evidenced outcome.

## Data and safety

- Migration `2026_12_02_000001_create_hrpc_applicants_table` adds `hrpc_applicants` (HRPC applicant persons). The name `applicants` belongs to a legacy table in `pcg_core` (face verification) and is never used or changed by the units.
- Migration `2026_12_01_000001_create_functional_units_tables` is additive. It creates only missing tables, and `down()` drops only the tables it created (state in `storage/app/migration-state`).
- Attachments are AES-256-GCM (`SecureFiles`) under `config('pcg.document_root')/unit-cases/{case}`, served after the access check. Downloads are audited.
- Legal hold and retention-until on each case; nothing is deleted by this module.
- Exports carry as-of time (Asia/Manila) and filters, neutralize spreadsheet formulas, show restricted references as "(restricted)", and are audited.
- Handoffs: a member limited to part of the organization sees and works only handoffs whose originating case is about someone in that part; acknowledging or completing twice records nothing more.
- Beneficiary verification is recorded by a recorder who did not prepare or submit the case. Placing or lifting a legal hold needs a reason (kept in the case history).
- The sidebar shows each unit the account belongs to with that unit's pages; super admins also get the units overview and settings.
- Notifications say only "REF is waiting: step", with no personal details.

## Deploy and rollback

```
# 1. backup, pull, deploy with migrations (deploy\deploy.ps1 -Migrate)
# 2. on the server, units, sources and rules (dry run, then apply):
php artisan pcg:units-provision
php artisan pcg:units-provision --apply
# 3. accounts (password only in the environment for this command):
PCG_UNIT_INITIAL_PASSWORD='…' php artisan pcg:units-provision --accounts
PCG_UNIT_INITIAL_PASSWORD='…' php artisan pcg:units-provision --accounts --apply
```

Rollback: `php artisan migrate:rollback --step=1` after a backup removes only the new tables. Accounts created by provisioning stay; deactivate them on `/admin/accounts`.

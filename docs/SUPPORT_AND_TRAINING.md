# Support, user manuals and training (TOR deliverables)

Owner request 2026-12-07. Three TOR deliverables live in the system itself, so they stay current with it:
support ticketing for the SLA, written user manuals, and the user training program with its attendance records.
Migration `2026_12_10_000001` adds `support_tickets`, `support_ticket_events`, `system_trainings` and
`system_training_attendance` (down() refuses while they hold records).

## 1. Support ticketing

| Who | Page | Sees |
|---|---|---|
| Members | `/support` (menu: Help → Support tickets) | their own tickets |
| Unit and M1 checkers | `/unit/support` | their own tickets |
| Every admin role | `/admin/support` | their own tickets |
| Support staff (`support.manage`: super_admin) | `/admin/support`, `/admin/support/report` | every ticket, internal notes, status, assignment, SLA report |

Code: `App\Support\SupportTickets`, `SupportController` (one controller; the audience comes from the route name).

* **Filing:** category (access, error, data, request, question, other), severity, subject, description and
  optional page address. Reference `HD-<year>-<number>`. At most `PCG_SUPPORT_MAX_OPEN` (10) unresolved
  tickets per person. Critical and high tickets email `PCG_ALERT_EMAIL` (or the active super admins)
  through `Monitor::alert`.
* **Statuses:** open → acknowledged → in progress → resolved → closed. Support's first visible reply marks
  the response and acknowledges an open ticket. Resolving needs a note to the person who filed it. If they
  reply to a resolved ticket, it opens again (`reopened_count`). They can close a resolved ticket themselves.
  A closed ticket can be reopened only by support. Internal notes are never shown to the person who filed it.
* **History:** every reply, note, status change and assignment is a row in `support_ticket_events`; nothing
  is edited or deleted. Each action is audited (`support.ticket_*`).
* **Notifications:** members get a bell notification (and the Android app's) on each support reply or status
  change. Checkers and admins follow their tickets on their support page.
* **SLA:** due times are set when the ticket is filed, from `config('pcg.support.sla')`, in calendar hours:

  | Severity | Meaning | Response | Resolution | Settings |
  |---|---|---|---|---|
  | Critical | the system is down or data is at risk | 2 | 8 | `PCG_SLA_CRITICAL_RESPONSE`, `_RESOLUTION` |
  | High | a module does not work for many people | 4 | 24 | `PCG_SLA_HIGH_*` |
  | Normal | one person or one page has a problem | 8 | 72 | `PCG_SLA_NORMAL_*` |
  | Low | a question or a small request | 24 | 240 | `PCG_SLA_LOW_*` |

  **These hours are proposals** until the support agreement (SLA) in the contract fixes them; set them in
  `.env` then. A ticket still waiting after its due time counts as missed ("Overdue" in the list).
* **SLA report** (`/admin/support/report`): per severity, tickets filed, still open, response and resolution
  targets met or missed, and the average hours to resolve, for any date range. A CSV of the tickets is
  available. It leaves out subjects, descriptions and names, which may hold personal data.
* **Privacy:** the form tells people never to write a password. Tickets are kept with the support record;
  set a retention period with the DPO (`docs/PRIVACY_RECORD.md`).

## 2. User manuals

Written manuals in `docs/manuals/` are the handover documents and are also shown in the app, so there is one
copy to maintain:

| Manual | File | Shown at |
|---|---|---|
| Member | `member.md` | `/help` |
| Unit and M1 checker | `unit-checker.md` | `/unit/help` |
| HR administrator (HR admin, records reviewer, records approver) | `hr-admin.md` | `/admin/help` |
| Adjutant | `adjutant.md` | `/admin/help` |
| Functional units (HRPC, CMC, PMC, GAD, RBAS) | `functional-units.md` | `/admin/help` |
| Re-enlistment admin and auditor | `reenlistment-and-auditor.md` | `/admin/help` |
| Super administrator | `super-admin.md` | `/admin/help` |

`HelpController` renders them with `Str::markdown` (raw HTML stripped, unsafe links refused). Each admin role
sees the manuals for its role, and the super admin sees all of them. Each page has a Print button and a print
layout. **Update the manual in the same commit as the feature it describes**, as with the assistant's guides
(`config/pcg_assistant.php`).

## 3. Training program and attendance records

`/admin/training-records` (`training_records.view`: super_admin, hr_admin, auditor; `training_records.manage`:
super_admin, hr_admin). Code: `App\Support\SystemTraining`, `TrainingRecordsController`.

* **Sessions:** title, audience, date, times, venue, trainer, agenda, and the unit holding it. Scoped admins
  see and add sessions only in their units (OrgScope); sessions for all units are for organization-wide
  admins. Statuses: planned → held, or cancelled with a reason.
* **Participants:** added by serial number (name, rank and unit taken from the personnel master within the
  admin's scope), or as a guest by name. Attendance is ticked after the session, with remarks. The list of a
  held or cancelled session is a record: people are marked absent, not removed.
* **Outputs:** a printable attendance sheet with signature lines (blank rows for walk-ins), a CSV of every
  attendance row in scope, and "people trained, by audience" on the list page. Every change is audited
  (`training_records.*`).

### Training program (proposed)

Each audience trains on its manual, hands-on, on the **staging copy** (`INSTANCE=staging`, sample data only),
never on live records. Times are estimates for the trainers to adjust.

| Module | Audience | Topics (from the manual) | Time |
|---|---|---|---|
| T1 Member orientation | members | sign-in and password, Sign-in and devices, SOI and its lock, required documents and 201 files (what locks and why), leave and credits, notifications, certificates, HR assistant, help and support tickets, Android app | 2 h |
| T2 Unit and M1 checkers | unit_checker | emailed code, review queue and dialog, returning items with comments, 201 review, leave approval and credits (CSV import), readiness, deployments, roster, recall, own unit vs M1 | 3 h |
| T3 HR administrators | hr_admin | console, registrations, personnel master and OrgScope, assignments and promotions, positions and separations, reports and exports, leave console, NUP attendance, document signing, insights and assistant knowledge, unit check, SOI reopen | 1 day |
| T4 Adjutants | adjutant | awards and schooling, SOI edit and reopen, leave for the unit | 2 h |
| T5 Functional units | functional_units | unit roles, cases and stages, separation of duties, evidence per step, handoffs, policy register | half day per unit |
| T6 Super administrators and operators | super_admin | accounts and roles, unit checker accounts, API clients, signatory certificates, AI oversight, support queue and SLA, training records, backups and restore drill, monitoring, keys and encryption commands, deployment | 1 day |
| T7 Train-the-trainer | trainers | T1–T4 with how to run a session, the attendance sheet and the support process | 1 day |

Assessment: each participant completes the manual's main task on staging (for example, file and approve a
leave request; review and return a document), and the trainer records it in the remarks. Feedback and
questions are filed as support tickets (category "question") so they reach the same queue.

# NUP attendance

TOR V5 1.6 asks for attendance records and monitoring for the Non-Uniformed Personnel (NUP),
absence and attendance reports, and the ability to work with existing attendance devices.
Built 2026-12-08 (owner request).

## What HR does

| Page | Who | What |
|---|---|---|
| *NUP attendance › Daily attendance* `/admin/attendance` | `attendance.view` (super admin, HR admin, auditor) | One day: who timed in, late, absent, on leave, one punch only; filter by unit |
| *Attendance report* `/admin/attendance/report` | same | Per person for up to 93 days: working days, present, absent, on leave, late (times and minutes), undertime, hours worked; CSV export (audited) |
| Person month `/admin/attendance/person/{id}` | same | Every day with its punches; printable **daily time record** (audited `attendance.dtr_printed`) |
| *Enrolment and time clocks* `/admin/attendance/setup` | `attendance.manage` (super admin, HR admin) | Enrol a person with the user number the time clock knows them by (optional own hours); register time clocks |
| Import `/admin/attendance/import` | same | Upload the time clock's log; every line is checked and shown before anything is saved; the file is never stored |
| Add / void a punch | same | A missing punch (clock down, official business) or a wrong one, always with a reason; voided punches stay on record, crossed out |

Everything is limited by the admin's command or unit (OrgScope). Every change is in the audit log.

## Who is NUP

The personnel master has no NUP classification: ranks are officer or non-officer, and a
registration may be made without a rank. HR enrols the NUP for attendance; enrolment is
what makes a person tracked. Absences count only from the enrolment day.

## How days are worked out

Worked out when a page opens, from the punches, approved leave (`leave_requests`) and
`config('pcg.attendance')`, so a rule change applies to every day at once:

- first punch (or first marked *in*) = time in; last punch (or last marked *out*) = time out;
- **late** = minutes after `work_start` + `grace_minutes`; **undertime** = minutes before `work_end`;
- **hours worked** = time out − time in, less the lunch break (`break_start`–`break_end`);
- a working day (`work_days`, minus `PCG_LEAVE_HOLIDAYS`) with no punch and no approved leave
  is **absent** once office hours are over; one punch only is **one punch only**;
- rest days and holidays are never absences; punches on them still show.

The office hours (08:00–17:00, lunch 12:00–13:00, no grace, Monday to Friday) are **defaults
until the PCG / CSC directive on NUP working hours is supplied**. Set them in `.env`:
`PCG_ATTENDANCE_START`, `_END`, `_BREAK_START`, `_BREAK_END`, `_GRACE`, `_DAYS`. Flexible time,
tardiness deductions and absence thresholds are not built in on purpose: they come from the
directive, not from the system.

## Working with time clocks

Times are Philippine time as the clock shows it (stored as `DATETIME`). A punch is kept once
(SHA-256 of person and second), so the same log can be imported or sent again safely.

1. **File import (any clock).** Export the log from the clock (USB stick or its software) and
   upload it. Read formats: the attendance log of ZKTeco-type clocks (`attlog.dat`: user,
   date time, verify, state; state 0 = in, 1 = out) and CSV with a header row (user number or
   serial, date/time or date and time, optional in/out). Punches in the future are refused
   (check the clock's own clock); older than `PCG_ATTENDANCE_MAX_AGE_DAYS` (400) too.
2. **Push API (clocks or middleware that can send HTTPS).** `POST /api/v1/attendance/punches`
   with an API client that has the `attendance.write` scope and is set on the time clock
   (`docs/API.md`, `docs/api/openapi.yaml`). Up to 500 punches a call; a client limited to a
   unit can send only for people assigned there. The client cannot read anything.
3. **Office PC helper.** `tools/attendance/push-attlog.ps1` sends a clock's exported log through
   the push API; run it from Task Scheduler (token in the `HRMIS_ATTENDANCE_TOKEN` environment
   variable of the account, never in the file). Written for Windows PowerShell 5.1; **not run
   yet** (no PowerShell where it was written): try it against staging first.

A face-recognition kiosk (like the one built for another project) was considered and left out
for now: its browser face engines load from outside CDNs and their licence terms are not
confirmed, which this HRMIS's no-CDN rule and the privacy record do not allow. It can be added
later as one more source of punches through the same API.

## Data

`attendance_enrollments`, `attendance_punches` (append-only), `attendance_devices`; migration
`2026_12_08_000001` (reversible while empty). See `docs/DATA_DICTIONARY.md`.

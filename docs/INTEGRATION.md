# MEPCOM HRMIS: System integration (TOR 1.11)

| | |
|---|---|
| TOR item | 1.11 System integration with the PCG asset, medical and dental systems |
| Status on 2026-12-07 | HRMIS side built (read-only API v1 and attendance push). Asset, medical and dental links **Blocked**: their interfaces are not known to us |
| Related | `docs/API.md`, `docs/api/openapi.yaml`, `docs/SRS.md` 3.11 and open item O-12, `docs/SYSTEM_DESIGN.md` section 6, `docs/PRIVACY_RECORD.md` |

## Contents

1. What the HRMIS offers today
2. Asset management system
3. Medical system
4. Dental system
5. Privacy and data minimisation rules for all partner links
6. Status
7. Onboarding a partner system

---

## 1. What the HRMIS offers today

### 1.1 Endpoints

All endpoints are under `/api/v1` on the same address as the HRMIS. The contract
is `docs/api/openapi.yaml` (OpenAPI 3).

| Scope | Method and path | Returns |
|---|---|---|
| `org.read` | `GET /api/v1/org-units` | Units: code, name, type, parent code, active |
| `personnel.read` | `GET /api/v1/personnel` | Serial number, name parts, rank (code, name), classification, service status, current unit, assigned since, updated at. Filters `unit`, `status`, `classification`, `updated_since`; paging `page`, `per_page` (up to 200, default 100) |
| `personnel.read` | `GET /api/v1/personnel/{serial}` | The same, plus assignment, promotion and position history and any current separation |
| `positions.read` | `GET /api/v1/positions` | Positions from the table of organization with the current holder; filters `unit`, `show=all\|vacant\|filled` |
| `positions.read` | `GET /api/v1/complement` | Authorized, filled, vacant and actual strength per unit |
| `attendance.write` | `POST /api/v1/attendance/punches` | Adds NUP time clock punches for the device that names this client (up to 500 a call, idempotent per punch). Reads nothing. See `docs/NUP_ATTENDANCE.md` |

Keeping a copy in step: read `/api/v1/personnel?updated_since=<date of the last
run>` page by page, then `/api/v1/personnel/{serial}` for the people needed in
detail.

### 1.2 Authentication and limits

| Control | Design |
|---|---|
| Token | One per partner system: `pcgk_` followed by 48 random characters, sent as `Authorization: Bearer`. Shown once at creation; the HRMIS stores only its SHA-256 |
| Scopes | Only those ticked for the client; each route needs one scope (`api.client:<scope>`) |
| Unit limit | Optional: one unit and the units under it. People and positions outside it answer 404 |
| Address allowlist | Optional list of IP addresses; other addresses get 403 `address_not_allowed` |
| Expiry | Optional date; after it the token answers 401 |
| Revocation | With a reason, by a super admin; never deleted |
| Rate | 120 requests a minute per token; then 429 with `Retry-After` |
| Network | Same Tailscale node as the HRMIS. A system outside the tailnet cannot reach it unless the server owner publishes the site |
| Responses | JSON, `Cache-Control: no-store` |

### 1.3 Audit

Every call that passes the token check is written to the audit log as
`api.read` or `api.write` with actor `api: <client name>`, the path, the query
parameter names and the response status. Calls refused for scope or address are
written as `api.refused`. The data returned is never logged. A call with a
missing or unknown token is answered 401 and is not audited, because there is no
client to name. Super admins and auditors read the log at *Admin console › Audit
log*.

### 1.4 Never returned

Birth date, email, contact number, addresses, documents and files, SOI details,
leave reasons, disciplinary records, health information of any kind.

---

## 2. Asset management system

| Item | Proposal |
|---|---|
| Owner | Not known to us. The PCG office that runs the asset system must be named by PCG |
| Likely exchange | Assets issued to a person (firearm, radio, laptop, uniform items, vehicle), keyed by serial number: asset tag, type, date issued, date returned or cleared |
| What the asset system needs from the HRMIS | Who the person is, their rank and current unit, whether they are still in service, transfers and separations (to start clearance of issued items) |
| What the HRMIS could need from the asset system | Only an "items still issued: yes/no" or a count per person, for separation and transfer clearance. Not the asset register |
| Proposed direction | **Pull from the HRMIS API** (`personnel.read`, `org.read`) works today with no HRMIS change. A clearance flag into the HRMIS would need a new push endpoint (scope such as `assets.write`) or the HRMIS reading the asset system's API |
| Data held in the HRMIS | None today. If PCG approves a clearance flag: serial number, outstanding count or flag, date checked, source system |

### Interface questions for the asset system owner

- [ ] Name of the system, its owning office and a technical contact.
- [ ] Does it have an API? Protocol (REST/JSON, SOAP, file drop), authentication, and documentation.
- [ ] Is the person keyed by PCG serial number? If not, which identifier, and how is it matched?
- [ ] Which HRMIS fields does it need, and how fresh (daily sync, on change)?
- [ ] Does it need separations and transfers as events, or is a daily `updated_since` read enough?
- [ ] Should the HRMIS show "items still issued" during separation or transfer clearance? Who owns that decision?
- [ ] Can it reach the HRMIS Tailscale address, or is another network path needed? Fixed source addresses?
- [ ] Test environment available for both sides?
- [ ] Data-sharing agreement: purpose, fields, retention, who signs.

---

## 3. Medical system

| Item | Proposal |
|---|---|
| Owner | Not known to us. PCG medical service (or the office PCG names) |
| Likely exchange | Medical fitness status (for example fit, fit with restrictions, unfit, pending) and the date of the last and next required examination (annual physical examination or as the directive says), keyed by serial number. **Not diagnoses**, findings, test results, medicines or notes |
| Use in the HRMIS | Readiness and deployment planning (a person due or overdue for examination), re-enlistment and promotion requirement checklists, expiry reminders like the clearance reminders |
| What the medical system needs from the HRMIS | Roster: serial number, name, rank, unit, service status (from `personnel.read`) |
| Proposed direction | Medical system **pulls** the roster from the HRMIS API (works today). Fitness status into the HRMIS needs **a push endpoint to be added** (scope such as `medical_status.write`), or the HRMIS pulling the status from the medical system's API, whichever the owner supports |
| Data held in the HRMIS | None today. If PCG approves: serial number, fitness status (from a fixed list agreed with the medical service), status date, next examination due date, source system, received at. Nothing else |
| Who sees it | To be decided by PCG. Proposal: HR roles within OrgScope and the member themself; unit checkers only "due/overdue", not the status category |

### Interface questions for the medical system owner

- [ ] Name of the system, its owning office and a technical contact.
- [ ] Does it have an API or export? Protocol, authentication, documentation.
- [ ] Which identifier does it use for a person? Is the PCG serial number reliable in it?
- [ ] The exact list of fitness status values, and what each means. Who may change the list?
- [ ] Which examination dates are kept (last, next due), and which directive sets the interval? (The HRMIS will not invent an interval.)
- [ ] Is the status itself sensitive under the medical service's rules? Who in HR and in the unit may see it?
- [ ] Push (the medical system calls the HRMIS) or pull (the HRMIS calls it)? How often?
- [ ] Corrections: how is a wrong status withdrawn? (The HRMIS will keep history and add a new row, not edit.)
- [ ] Network path and fixed source addresses; test environment.
- [ ] Data-sharing agreement and privacy impact assessment: purpose, lawful basis, fields, retention, signatories (with the PCG Data Protection Officer).

---

## 4. Dental system

| Item | Proposal |
|---|---|
| Owner | Not known to us. PCG dental service (or the office PCG names) |
| Likely exchange | Dental fitness or readiness class (as the dental service defines it) and the last and next due examination dates, keyed by serial number. **Not** charts, procedures, images or notes |
| Use in the HRMIS | Same as medical: readiness, deployment planning, requirement checklists, due-date reminders |
| What the dental system needs from the HRMIS | Roster from `personnel.read` |
| Proposed direction | Same as medical: roster pull works today; status into the HRMIS needs a push endpoint to be added (scope such as `dental_status.write`) or an HRMIS pull from the dental system |
| Data held in the HRMIS | None today. If PCG approves: serial number, dental status from an agreed fixed list, status date, next due date, source system, received at |

If the medical and dental services use one system, one interface and one scope
pair can serve both; the stored fields stay separate.

### Interface questions for the dental system owner

- [ ] Name of the system, owning office, technical contact. Is it the same system as medical?
- [ ] API or export; protocol; authentication; documentation.
- [ ] Person identifier; reliability of the PCG serial number in it.
- [ ] The list of dental status or readiness classes and their meaning.
- [ ] Examination dates kept, and the directive that sets the interval.
- [ ] Who may see the status in HR and in the unit.
- [ ] Push or pull; frequency; how corrections are sent.
- [ ] Network path, source addresses, test environment.
- [ ] Data-sharing agreement and privacy impact assessment, as for medical.

---

## 5. Privacy and data minimisation rules for all partner links

These follow the Data Privacy Act of 2012 (Republic Act 10173) and the HRMIS
design rules. Health information is sensitive personal information under that
law.

1. **Purpose first.** Each link has a written purpose in a data-sharing agreement
   signed by both offices before any production token is issued. The purpose is
   also entered in the API client's "purpose" field.
2. **Minimum fields.** The HRMIS sends only what `docs/API.md` lists, limited by
   scope and unit. It never sends birth date, contact details, addresses, SOI,
   documents or leave reasons.
3. **No medical or dental details in the HRMIS.** Beyond a fitness status from an
   agreed fixed list and its dates, and only if PCG approves, no diagnosis,
   finding, result, procedure, medicine, image or note is stored, displayed or
   passed on. Free-text fields from medical or dental systems are refused.
4. **Least privilege.** One token per system, only its scopes, optional unit
   limit and address allowlist, expiry date. Write scopes for a partner add rows
   to its own table only; they never change HR records.
5. **History, not overwrite.** Received statuses are kept as new rows with source
   and time; corrections are new rows. Retention is set in the agreement and
   recorded in `docs/PRIVACY_RECORD.md`.
6. **Audit.** Every call is in the audit log by client name, without the data.
7. **Members' rights.** A member can see any status the HRMIS holds about them
   (proposal; PCG to confirm).
8. **Review.** The PCG Data Protection Officer reviews each new link before it
   goes live. The HRMIS team does not decide lawful basis or retention.

---

## 6. Status

| Integration | Status | Waiting on | What we will build once supplied | Rough effort |
|---|---|---|---|---|
| HRMIS read API v1 | **Built** | | Changes only if a partner needs a field the API does not give (each new field checked against section 5) | |
| NUP attendance push | **Built**, not yet run against a real time clock | Clock vendor or office to test on staging | Fixes found in the test | 1 to 2 days |
| Asset system reads HRMIS | **Blocked** | Asset system owner named; interface spec; data-sharing agreement | Nothing in the HRMIS: create the API client (section 7), support their testing on staging | 1 day |
| Asset clearance flag into HRMIS | **Blocked** | Same, plus PCG decision that the HRMIS should show it | Push endpoint or pull job, additive migration, card on the personnel and separation pages, tests, OpenAPI, manual | 5 to 8 days |
| Medical system reads HRMIS | **Blocked** | Medical system owner; interface spec; data-sharing agreement; DPO review | API client and staging support | 1 day |
| Medical fitness status into HRMIS | **Blocked** | Same, plus the status list, the examination interval directive, and who may see it | Push endpoint (or pull job) with a new scope, additive migration (status history table), readiness and checklist use, due-date reminders, member view, tests, OpenAPI, manual | 8 to 12 days |
| Dental system reads HRMIS | **Blocked** | As medical | API client and staging support | 1 day |
| Dental status into HRMIS | **Blocked** | As medical | As medical; 3 to 5 days more if a separate system, about 2 days if it shares the medical interface | 3 to 5 days |

Efforts are developer days for one developer, including tests and documents,
assuming a REST/JSON interface and a working test environment on both sides. They
are estimates to be revised once each specification is supplied. Who must supply
each item: PCG names the owning office; the owning office supplies the interface
specification and test access; the PCG Data Protection Officer and both offices
sign the data-sharing agreement.

---

## 7. Onboarding a partner system

1. **Agreement.** Confirm a signed data-sharing agreement naming the purpose,
   fields, scopes and retention (section 5).
2. **Staging first.** On the staging instance (sample data only), a super admin
   opens *Admin console › Security › API clients* (`/admin/api-clients`,
   capability `api.manage`).
3. **Create the client.** Enter the system name and purpose; tick only the scopes
   it needs (`org.read`, `personnel.read`, `positions.read`; `attendance.write`
   only for a time clock link, which must also be set on the device at
   `/admin/attendance/setup`); choose a unit if it should see only one unit and
   below; enter its fixed source addresses if it has them; set an expiry date.
4. **Hand over the token.** The token is shown once. Pass it to the partner's
   technical contact through a channel agreed with them (not email in plain text,
   not chat); it cannot be shown again. If lost, revoke and create a new one.
5. **Partner tests.** The partner calls the staging endpoints using
   `docs/api/openapi.yaml`, checks paging, the `updated_since` sync, error answers
   (401, 403, 404, 422, 429) and the unit limit.
6. **Check the audit log** on staging: calls appear as `api: <name>`, with
   refusals as `api.refused`.
7. **Production.** Create a separate client on the live instance (tokens never
   move between instances), with the same settings; hand over the token as in
   step 4.
8. **Review.** Revoke the token, with a reason, when the agreement ends or the
   system is retired; review active clients at least yearly (proposal; PCG to
   set the interval).

# MEPCOM HRMIS: Systems Requirements Specification (SRS)

| | |
|---|---|
| System | MEPCOM HRMIS (repository PCG_CORE), human resource information system of the Philippine Coast Guard Maritime Environmental Protection Command |
| Deliverable | Systems Requirements Specification under PCG TOR V5 (III.B items 1.1 to 1.12, IV technical requirements) |
| Structure | Adapted from ISO/IEC/IEEE 29148 |
| Status | Draft for PCG review. Describes the system as built on 2026-12-07, including the support, training records and manuals modules (section 4) |
| Owner of this file | HRMIS project team. Update it when a requirement, route or capability changes |

**How to read this document.** Each requirement has a unique id, a "shall" statement, the role(s) that use it, and where it is implemented (route, class or command), so that it can be traced to code and tests. "Built" requirements describe behaviour that exists in the code today. Section 4 requirements describe modules being built now; they are marked as such. Where a value depends on a PCG directive that has not been supplied, the requirement names the configuration key and says that the current value is a default, not a PCG figure.

---

## Contents

1. Introduction
2. Overall description
3. Functional requirements (TOR III.B 1.1 to 1.12, then modules beyond the TOR)
4. Support, training records and manuals (support ticketing, HRMIS user training records, in-app manuals)
5. Non-functional requirements
6. Data requirements and external interfaces
7. Traceability matrix
8. Open items and decisions waiting on PCG

---

## 1. Introduction

### 1.1 Purpose

This SRS states the requirements that MEPCOM HRMIS meets. It is the reference for PCG acceptance testing, for change control and for the traceability of TOR V5 items to code and tests. It covers functional behaviour, quality attributes, data and interfaces. It does not describe features the system does not have.

### 1.2 Scope

- The system manages personnel records, organization and positions, service history, separations, documents, leave, NUP attendance, training records, reports, AI-assisted analytics and an HR assistant, integration with other PCG systems, and PNPKI document signing.
- **Data loaded today: MEPCOM only.** The MEPCOM unit list (140 units, `database/data/mepcom_units.json`) is imported into `org_units`. The command records NHQ-PCG, MSSC, MEPCOM and MARSLEC exist; MSSC and MARSLEC unit lists are on standby until PCG supplies them.
- **The structure holds every PCG command.** The organization is a database hierarchy (`org_units`, `App\Models\OrgUnit`), not code. Admin access is limited to a command or unit subtree (`admin_users.org_unit_id`, `App\Services\OrgScope`). Adding another command means adding its units and assigning its people; no code change is needed.
- Users: members (personnel), unit checkers, M1 checkers, admin roles, functional-unit staff and API clients (section 2.1).
- Out of scope: payroll, pay computation and benefit payment; signing on behalf of a signatory; any public AI service.

### 1.3 Definitions and acronyms

| Term | Meaning |
|---|---|
| 201 file | The personnel file of a member. Held in two places: member-uploaded 201 sections (`personnel_201_files`) and the HR 201 document repository (`personnel_documents`) |
| Adjutant | Admin role that records Coast Guard awards and decorations and Coast Guard schooling in members' SOI |
| Capability | A named permission (for example `personnel.view`) granted to admin roles in `App\Support\AdminPermissions::MATRIX` |
| Checker | A unit checker account (`unit_users`). Own-unit checkers act on members whose `users.mother_unit` equals their unit; M1 checkers act on all units |
| CMC, GAD, HRPC, PMC, RBAS | Functional service units: Career Management Center, Gender and Development, Human Resource Procurement Center, Personnel Management Center, Retirement and Benefits Administration Service (official alias CGRBAS) |
| CSP | Content Security Policy (browser script policy) |
| DPO | Data Protection Officer |
| DTR | Daily time record |
| ETE | End of term of enlistment (non-officers) |
| M1 | The personnel staff office; M1 checkers review all units |
| Member | A person with a member account (`users`), officer or non-officer |
| NUP | Non-Uniformed Personnel |
| OrgScope | The rule that limits every personnel query to the admin's command or unit subtree, by the person's current assignment (`App\Services\OrgScope`) |
| PNPKI | Philippine National Public Key Infrastructure (DICT) |
| RNR | Rest and recreation leave |
| Serial number | The unique personnel identifier and the join key across tables (`serial_number`) |
| SLA | Service level agreement |
| SOI | Statement of Information: the member's six-step profile form (`reinlist_*` tables) |
| TOR | Terms of Reference, version 5 |
| 2FA | Second sign-in step (emailed one-time code or authenticator app) |

### 1.4 References

| Reference | Content |
|---|---|
| PCG TOR V5, III.B 1.1 to 1.12 and IV | Contract requirements. The TOR text is not kept in the repository. The item titles quoted in this SRS come from the code (section 3 explains which titles are confirmed) |
| `CLAUDE.md` | Authoritative summary of the built features and project rules |
| `routes/web.php`, `routes/api.php` | All routes and their access groups |
| `app/Support/AdminPermissions.php` | Role and capability matrix |
| `docs/HRMIS_ENTERPRISE_PLAN.md` | Organization, personnel master, scope and owner decisions D1 to D9 |
| `docs/FEATURE_INVENTORY.md`, `docs/IMPLEMENTATION_ROADMAP.md` | Feature list, progress and test log |
| `docs/SYSTEM_ARCHITECTURE.md`, `docs/DATABASE_ARCHITECTURE.md`, `docs/DATA_DICTIONARY.md` | Architecture, database and data dictionary with ERDs |
| `docs/SECURITY_AUDIT.md`, `docs/PRIVACY_RECORD.md` | Security findings and the Data Privacy Act record of processing |
| `docs/FILE_ENCRYPTION.md`, `docs/DB_ENCRYPTION.md` | Encryption of uploads and of database tables |
| `docs/PERFORMANCE.md` | Proposed performance targets and measurements |
| `docs/API.md`, `docs/api/openapi.yaml` | API v1 contract |
| `docs/NUP_ATTENDANCE.md`, `docs/DIGITAL_SIGNATURES.md`, `docs/FUNCTIONAL_UNITS.md`, `docs/AI_ANALYTICS_AND_ASSISTANT.md` | Module records |
| `deploy/README.md`, `docs/DEPLOYMENT_GUIDE.md`, `deploy/offsite/README.md` | Deployment, backup and restore drill |
| RA 10173 (Data Privacy Act of 2012), NPC Circular 16-03 | Privacy and breach notification |
| RA 8792, EO 810 s.2009, CSC Res. 2301126 | Electronic signatures and PNPKI (as cited in `docs/DIGITAL_SIGNATURES.md`, some items marked "to confirm" there) |

---

## 2. Overall description

### 2.1 Users and roles

There are four sign-in systems, each with its own access check.

| User class | Account store | Sign-in | Access check |
|---|---|---|---|
| Public visitor | none | none | public routes only |
| Member: officer or non-officer (`users.registration_type`) | `users` | `/login`, password, optional emailed code (`/login/code`) | `auth`, `member.device`, `member.password` |
| Own-unit checker | `unit_users` | `/unit/login`, password, emailed code (`/unit/two-factor`, `PCG_UNIT_2FA`) | `unit.session` |
| M1 checker (role `m1_checker`) | `unit_users` | `/unit/loginM1`, password, emailed code | `unit.session` + `unit.m1` |
| Admin roles (below) | `admin_users` | `/admin/login` (also `/adjutant/login`, `/reenlistment/login`), password, mandatory 2FA except roles in `PCG_ADMIN_PASSWORD_ONLY_ROLES` | `admin.session`, `admin.audit`, `admin.can:<capability>` or `admin.role:<roles>`, OrgScope |
| Functional-unit staff | `admin_users` with role `service_unit`, plus `functional_unit_members` | admin sign-in | `admin.can:units.access` and the unit roles in `App\Support\Units\UnitAccess` |
| API client (another PCG system or a time clock) | `api_clients` | bearer token `pcgk_...` | `api.client:<scope>` |

**Admin roles** (`admin_users.role`). Capabilities come from `App\Support\AdminPermissions::MATRIX`; some older pages use `admin.role:` lists in `routes/web.php`.

| Role | Main capabilities (summary) | Scopable to a command/unit |
|---|---|---|
| `super_admin` | Every capability; organization changes, admin accounts, API clients, signing certificates, functional-unit settings | No (organization-wide) |
| `hr_admin` | Personnel view and edit, registrations, documents (not restricted), certificates, reports, leave, attendance, SOI reopen, re-enlistment, signing workflow, AI insights, assistant articles | Yes |
| `records_reviewer` | Personnel and document view, registration review, document verification, reports | Yes |
| `records_approver` | As reviewer, plus registration approval, restricted documents, AI insights, signing view | Yes |
| `auditor` | Read-only: personnel, documents, reports, audit log (organization-wide auditors only), leave and attendance view, re-enlistment view, AI insights and oversight, signing view | Yes |
| `lms_admin` | Training tracks and applications, MEPTDI courses and students, OSAERT (`admin.role` routes) | No |
| `reenlistment_admin` | Re-enlistment view, export and manage only; signs in with the password only (owner decision 2026-11-03) | No |
| `adjutant` | SOI awards and schooling (`soi.adjutant`), SOI reopen and edit, leave view, approve and credits, for their command/unit | Yes |
| `service_unit` | Functional units only (`units.access`); every other admin page answers 403 | No (record scope set per unit membership) |

Scopable roles are listed in `AdminPermissions::scopableRoles()`.

### 2.2 Operating environment

| Item | Production (Hermes) | Development |
|---|---|---|
| OS | Rocky Linux 9 | Windows PC (scripts in `scripts/windows/`); Linux containers for tests |
| Web | nginx, site on a loopback-only port; PHP-FPM pool of its own (4 workers, `open_basedir` limited to the app folder and `/tmp`) | `php artisan serve` |
| Language and framework | PHP 8.2 or later (verified on 8.3 and 8.5.12), Laravel 12 (Laravel 9 directory structure kept) | same |
| Database | MariaDB, database and user of its own (20 connections live, 10 staging) | MariaDB/MySQL `pcg_core` or `pcg_core_dev`; tests use in-memory SQLite |
| Network | Its own Tailscale node; tailnet only by default, public through Funnel only when the server owner chooses (`PUBLIC=1`) | localhost, optional Tailscale Serve |
| Instances | live and staging (`INSTANCE=staging`), each with its own folder, database, user, pool, node and keys | |
| Client | Current desktop and mobile browsers; the Android app (WebView) for members | |
| Mail | SMTP through `MAIL_*` settings; production refuses the `log` and `array` mailers for temporary passwords | `MAIL_LOG_CHANNEL=mail` writes mail to `storage/logs` |
| Scheduler | cron runs `php artisan schedule:run` every minute | |

Hermes also hosts unrelated applications. The deployment kit (`deploy/`) never edits their files, databases or shared configuration.

### 2.3 Design and implementation constraints

- C-01 Laravel 12 monolith with Blade views; no build step for page scripts (Vite unused).
- C-02 All assets self-hosted; no CDN and no external origin (CSP).
- C-03 Database changes are additive migrations only, reversible, after a backup. `migrate:fresh`, `migrate:refresh`, `migrate:reset` and `db:wipe` are never run against the real database.
- C-04 The organization is never hardcoded; it lives in `org_units`.
- C-05 The application must be served at the root of a host with `public/` as document root (root-absolute links).
- C-06 Uploaded files live outside `public/` and are served only through access-checked controllers.
- C-07 Rank of record changes only through `App\Support\Promotions::record`.
- C-08 No real personnel data outside production: sample data commands run only on `_dev` (local) or `_staging` databases (`App\Support\SampleData::allowed`).
- C-09 Policy numbers (limits, entitlements, ages, thresholds) are never invented in code. Where a directive is missing, the value is a named default in configuration, or the feature is off.

### 2.4 Assumptions

- A-01 PCG issues one permanent serial number per person, for officers and non-officers (owner decision D3).
- A-02 The registration approval chain is one approval by an authorized approver, never the author, until PCG supplies the official chain (D6).
- A-03 There are no civilian ranks in the rank list; the 20 uniformed ranks are loaded (D8). NUP are tracked for attendance by enrolment, not by classification.
- A-04 Users have an email address that receives sign-in codes and notices.
- A-05 The live server has working SMTP and a running scheduler.

### 2.5 Dependencies on PCG directives not yet supplied

| Item | Effect today | Configuration key |
|---|---|---|
| Leave directive: types, day limits, counting, accrual, carry-over, approvers | Defaults set by the owner, not verified against a PCG issuance | `config('pcg.leave')` (`PCG_LEAVE_*`), per-type defaults in `App\Support\LeaveTypes` |
| Compulsory retirement age | No list of upcoming compulsory retirements is produced | `pcg.retirement.compulsory_age` (`PCG_RETIREMENT_AGE`) |
| Promotion rules: years in grade and required courses per rank | Defaults (years per classification) are placeholders; training gaps report lists courses only for ranks configured | `pcg.promotion` (`PCG_PROMOTION_YEARS_*`, `PCG_PROMOTION_RANKS`) |
| NUP office hours, grace, work days | Defaults until the PCG/CSC directive | `pcg.attendance` (`PCG_ATTENDANCE_*`) |
| Holidays | None unless set | `pcg.leave.holidays` (`PCG_LEAVE_HOLIDAYS`) |
| Re-enlistment requirements and reminder days | Defaults | `pcg.reenlistment` (`PCG_REENLIST_REQUIREMENTS`, `PCG_REENLIST_REMINDER_DAYS`) |
| RNR days per deployment | No suggestion (0) unless set | `pcg.deployment.rnr_days_per_30` |
| Functional-unit policy articles (schemes, eligibility, promotion requirements, AWOL threshold, GAD planning, RBAS formulas) | Every rule is inactive; dependent steps refuse or record without checks | `policy_rules`, `policy_sources`, `config/pcg_units.php` |
| PNPKI root and intermediate certificates (DICT) | No signer can be confirmed | `pcg.signing.trust_bundle` (`PCG_PNPKI_CA_BUNDLE`) |
| HR-approved policy articles and FAQs for the assistant | The assistant sends policy questions to HR | `assistant_articles` |
| Retention periods (DPO) | Proposed values; purges and archive removal are manual dry-run commands | `pcg.privacy.retention`, `pcg.ai.assistant.retention_days` |
| SLA response and resolution targets | Proposed values | `pcg.support.sla` (section 4.1) |
| Performance targets | Proposed values | `docs/PERFORMANCE.md` |
| Official registration approval chain per command | One approval, never the author | `RegistrationController` |

---

## 3. Functional requirements

### 3.0 How the TOR items are mapped

The TOR V5 text is not in the repository. These item titles are confirmed by quotations in the code:

| TOR item | Title as quoted in code | Source |
|---|---|---|
| 1.1 | "Contact information and emergency contacts" (a sub-item) | migration `2026_12_07_000001` |
| 1.2 | "Retirement and separation records" | migration `2026_12_07_000003` |
| 1.3 | "Position occupancy and vacancy monitoring" | migration `2026_12_07_000002` |
| 1.6 | "Attendance records and monitoring for the NUP ... integration capability with existing attendance devices"; also the promotion, attrition and training-gap reports | migration `2026_12_08_000001`, `ReportController` |
| 1.7 | "Manpower complement and vacancies" | migration `2026_12_07_000002` |
| 1.9 | AI-assisted workforce analytics | `App\Support\Insights\Insights` |
| 1.10 | HR assistant ("personalized queries") | `App\Support\Assistant\Personal` |
| 1.11 | "System integration" | migration `2026_12_07_000004` |
| 1.12 | PNPKI certificates, signing and verification, PDF and other formats, several signatories, identity, validity and integrity checks | `docs/DIGITAL_SIGNATURES.md` |

The repository does not record the titles of items 1.4, 1.5 and 1.8, or the full headings of 1.1 and 1.2. The modules in sections 3.4, 3.5 and 3.8 are placed under those items **provisionally**, and section headings marked "(heading to confirm)" must be checked against TOR V5 III.B (open item O-01).

Requirement ids: `FR-<TOR item>-<nn>` for TOR modules, `FR-<module code>-<nn>` for modules beyond the TOR and the support modules.

### 3.1 TOR 1.1: Personnel information (heading to confirm)

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-1.1-01 | The system shall keep one personnel master record per person, identified by a serial number that is unique when compared trimmed and case-insensitively. | super_admin, hr_admin | `personnel` (UNIQUE `serial_number`), `App\Models\Personnel` |
| FR-1.1-02 | The system shall list and search personnel with filters, limited to the admin's command/unit by current assignment; a record outside the scope shall answer 404. | personnel.view | `GET /admin/personnel`, `PersonnelController::index`, `OrgScope` |
| FR-1.1-03 | The system shall show a personnel record with rank, classification, service status, current assignment, assignment and promotion history, training records, 201 documents and any separation. | personnel.view | `GET /admin/personnel/{personnel}`, `PersonnelController::show` |
| FR-1.1-04 | The system shall let authorized HR edit personnel data, except the rank of record (promotions only) and the service status (separations only). | personnel.edit | `GET/POST /admin/personnel/{personnel}/edit`, `PersonnelController::update` |
| FR-1.1-05 | The system shall create personnel records from approved registrations, never by free entry on the "create" page; a command shall copy approved older registrations into the master as a dry run by default and skip missing or shared serial numbers. | super_admin, hr_admin; server operator | `/admin/registrations` (FR-REG-05), `php artisan pcg:personnel-sync [--apply]` |
| FR-1.1-06 | The system shall let a member keep their Statement of Information (SOI) in six steps, each saved separately, with the serial number always taken from the signed-in account, never from input. | member | `GET /profile`, `POST /temp-save/step1..6`, `TempRegistrationController::saveStep1..6` |
| FR-1.1-07 | SOI step 2 shall record the member's emergency contact: name, relationship, contact number and address. | member | `reinlist_personal_info.emergency_contact_*`, `TempRegistrationController::saveStep2` |
| FR-1.1-08 | SOI step 1 shall show the rank read-only and the server shall save the rank of record (master rank, else the account rank), never the posted value. | member, SOI editors | `App\Support\RankSync::rankFor`, `saveStep1` |
| FR-1.1-09 | The system shall let a member print their SOI. | member | `GET /generate-soi`, `ProfileController::generateSOI` |
| FR-1.1-10 | The system shall keep an HR 201 document repository per person with configurable categories, versions, verification by someone other than the uploader, expiry dates, a restricted category (medical) and a download log. | documents.upload, documents.verify, documents.view, documents.restricted | `POST /admin/personnel/{id}/documents`, `/admin/documents`, `PersonnelDocumentController`, `personnel_documents`, `document_access_logs` |
| FR-1.1-11 | The system shall provide an interactive HRMIS overview over the admin's scope (counts by classification, unit, rank, recent movements, records needing attention), without birth dates or contact details, and an audited CSV export that re-applies the scope. | personnel.view (+ reports.view to export) | `GET /admin/hrmis`, `POST /admin/hrmis/export`, `HrmisDashboardController` |
| FR-1.1-12 | The system shall report members whose sign-up unit differs from their current assignment and offer two fixes: set the sign-up unit from the assignment, or assign the member to the sign-up unit from today. | personnel.view (report), personnel.edit (fixes) | `/admin/unit-check`, `App\Support\UnitMismatch` |
| FR-1.1-13 | The system shall correct one person's name in every table that keeps it through a command that is a dry run by default and leaves dependents and issued certificates unchanged. | server operator | `php artisan pcg:rename-person` |

### 3.2 TOR 1.2: Service records, retirement and separation (heading to confirm)

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-1.2-01 | The system shall keep effective-dated assignments; a transfer shall close the current row and open a new one, never edit history, and refuse overlaps. | personnel.edit | `POST /admin/personnel/{id}/assignments`, `PersonnelController::assign`, `personnel_assignments` |
| FR-1.2-02 | A command/unit-scoped admin shall assign only to units inside their scope. | personnel.edit (scoped) | `PersonnelController::assign`, `OrgScope` |
| FR-1.2-03 | The system shall record a promotion with its order reference and date, change the rank of record, keep the promotion history, and copy the new rank code to the member account and SOI step 1. | personnel.edit; CMC recorder | `POST /admin/personnel/{id}/promotions`, `App\Support\Promotions::record`, `App\Support\RankSync` |
| FR-1.2-04 | A command shall copy each person's master rank to the account and SOI for earlier promotions, dry run by default. | server operator | `php artisan pcg:rank-sync [--apply]` |
| FR-1.2-05 | The system shall record a retirement or separation with its type (retirement, resignation, discharge, end of enlistment not re-enlisted, death, other), effective date, authorizing order and the unit left. | personnel.edit | `POST /admin/personnel/{id}/separation`, `SeparationController::store`, `App\Support\Separations::TYPES` |
| FR-1.2-06 | Recording a separation shall end the open assignment and any position holding on the effective date and set the service status to retired or separated. The effective date shall not be before the current assignment started, and a second separation shall be refused until the first is reversed. | personnel.edit | `App\Support\Separations` |
| FR-1.2-07 | A separation recorded by mistake shall be reversed with a reason, never edited or deleted; reversal restores the active service status. | personnel.edit | `POST /admin/separations/{id}/reverse` |
| FR-1.2-08 | The system shall list separations with attrition by year and type, in scope by the unit left. | personnel.view | `GET /admin/separations`, `SeparationController::index` |
| FR-1.2-10 | The system shall print a full service record of one person: entry into the service, assignments, promotions, positions, deployments, training and MEPTDI courses, awards, approved leave days per year, separations and issued certificates in date order with order references, and export the chronology as CSV; it shall leave out disciplinary records, leave reasons and types and contact details, follow OrgScope and be audited. | personnel.view | `GET /admin/personnel/{personnel}/service-record`, `App\Support\ServiceRecord` |
| FR-1.2-09 | The system shall list upcoming compulsory retirements only when the compulsory age is configured from the PCG directive, for the configured number of months ahead; it shall never assume an age. | personnel.view | `pcg.retirement.compulsory_age`, `pcg.retirement.months_ahead` |

### 3.3 TOR 1.3: Organization and position occupancy

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-1.3-01 | The system shall hold the PCG organization as a hierarchy of units (headquarters, command, office, unit, section) with codes, effective dates and an active flag. | org.view (view), super_admin (change) | `GET /admin/organization`, `OrganizationController`, `org_units` |
| FR-1.3-02 | A super admin shall add, edit, move, activate and deactivate units; units shall never be deleted; cycles and duplicate codes shall be refused; every change shall be audited. | super_admin | `POST /admin/organization`, `/{unit}`, `/{unit}/status` |
| FR-1.3-03 | A command shall import units from a JSON file, insert-only, as a dry run by default. | server operator | `php artisan pcg:import-org-units [--apply]` |
| FR-1.3-04 | The system shall keep positions (authorized billets) per unit with title, rank, classification and a required source reference to the approved table of organization; positions shall be deactivated, never deleted. | org.view (view), personnel.edit (change) | `/admin/positions`, `PositionController`, `App\Support\Positions`, `positions` |
| FR-1.3-05 | A position shall be filled only by a person currently assigned to its unit, and a person shall hold at most one position; vacating closes the holding row, never edits it. | personnel.edit | `POST /admin/positions/{id}/fill`, `/vacate`, `position_holders` |
| FR-1.3-06 | A transfer or separation shall end the person's position holding. | personnel.edit | `App\Support\Positions::endFor` |
| FR-1.3-07 | The system shall show each position as filled (with its holder) or vacant, in scope, with filters. | org.view | `GET /admin/positions` |

### 3.4 TOR 1.4: Career records and promotion eligibility (placement to confirm)

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-1.4-01 | The system shall list who meets time in grade and the required schooling for the next rank by a chosen date (default 31 December of the current year), from rules in configuration; it shall not record promotions. | personnel.view | `GET /admin/promotions`, `App\Support\PromotionEligibility`, `pcg.promotion` |
| FR-1.4-02 | Promotion eligibility rules shall be configuration defaults until the PCG directive is supplied: years in grade per classification (`PCG_PROMOTION_YEARS_NON_OFFICER`, `PCG_PROMOTION_YEARS_OFFICER`) and per-rank years and course keywords (`PCG_PROMOTION_RANKS`). | super_admin (server configuration) | `config/pcg.php` |
| FR-1.4-03 | The eligibility page shall show at most 500 rows with a note to narrow the list; the CSV export shall contain every row. | personnel.view + reports.view (export) | `GET /admin/promotions/export` |
| FR-1.4-04 | The Adjutant shall record Coast Guard awards and decorations (SOI 1.a) and Coast Guard schooling (SOI 3.a) for approved members currently assigned in the Adjutant's command/unit; award types shall be limited to the defined list; each row shall carry the admin who added it. | soi.adjutant | `/admin/adjutant`, `AdjutantController`, `App\Support\CgAwardTypes`, `reinlist_cg_awards_decorations`, `reinlist_trainings` |
| FR-1.4-05 | Members shall see Adjutant-recorded awards and schooling read-only, and member SOI saves shall never delete or add them. | member | `TempRegistrationController` |
| FR-1.4-06 | The CMC career profile shall show assignments, promotions, training (including MEPTDI completions) and awards, distinguishing Adjutant-recorded from SOI-declared awards. | CMC staff | `/admin/units/CMC/career/{personnel}`, `UnitController::career` |

### 3.5 TOR 1.5: Training and development (placement to confirm)

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-1.5-01 | HR shall record a person's trainings and qualifications with validity dates on the personnel record. | personnel.edit | `POST /admin/personnel/{id}/trainings`, `PersonnelController::addTraining`, `personnel_trainings` |
| FR-1.5-02 | The system shall list administrative and operational training tracks and personnel-versus-training matrices. | super_admin, hr_admin, lms_admin | `/administrative-tracks`, `/operation-tracks`, `/personnel-administrative-training`, `/personnel/operational-training` |
| FR-1.5-03 | Members shall see the tracks that match their rank equivalency and apply to a training; admins shall set the application status. | member; super_admin, hr_admin, lms_admin | `/applicant/administrative-training`, `/applicant/operational-training`, `POST /applicant/training/apply`, `/admin/training-applications` |
| FR-1.5-04 | The system shall manage MEPTDI LMS courses and their students: create, edit and delete courses; add, CSV-import and remove students. | super_admin, lms_admin | `/admin/training-courses`, `/training-courses/{course}/students`, `TrainingCourseController`, `CourseStudentController` |
| FR-1.5-05 | The system shall manage OSAERT trainees by bulk CSV, print certificates with a QR code, and verify certificates publicly by number, throttled. | super_admin, lms_admin; public | `/admin/osaert`, `/osaert/verify`, `/osaert/verify/{trainee}`, `OsaertController` |
| FR-1.5-06 | The system shall remind members by email and notification before a training certificate or a current 201 document expires, on the configured days, list expiring items for admins and show a card to unit checkers. | member, checkers, personnel.view | `php artisan pcg:certificate-reminders` (daily 07:35 Manila), `App\Support\CertificateExpiry`, `/admin/expiring`, `unit/partials/certificate-summary` |

### 3.6 TOR 1.6: NUP attendance and HR reports

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-1.6-01 | HR shall enrol a person for attendance with the user number the time clock knows them by and optional own hours; absences shall count only from the enrolment date; enrolment shall be ended, not deleted. | attendance.manage | `GET /admin/attendance/setup`, `POST /admin/attendance/enrollments`, `/enrollments/{id}/end`, `attendance_enrollments` |
| FR-1.6-02 | HR shall register time clocks with a code and the API client allowed to send their punches. | attendance.manage | `POST /admin/attendance/devices`, `/devices/{id}`, `attendance_devices` |
| FR-1.6-03 | The system shall import a time clock log (ZKTeco-type attendance log or CSV with a header row), check and show every line before saving, and never store the file. | attendance.manage | `/admin/attendance/import`, `AttendanceController::importPreview`, `importConfirm` |
| FR-1.6-04 | The system shall refuse punches in the future and punches older than the configured maximum age, and keep each punch once (fingerprint of person and second), so the same log can be sent again safely. | attendance.manage; API client | `App\Support\Attendance`, `pcg.attendance.max_age_days` |
| FR-1.6-05 | HR shall add a missing punch and void a wrong punch, each with a reason; punches shall be append-only and voided punches shall stay on record. | attendance.manage | `POST /admin/attendance/person/{id}/punch`, `/punches/{id}/void`, `attendance_punches` |
| FR-1.6-06 | The system shall work out each day on read: time in, time out, late, undertime, hours worked less the break, absent (a working day with no punch and no approved leave, after office hours), one punch only, on leave (approved `leave_requests`), rest days and holidays. | attendance.view | `App\Support\Attendance`, `pcg.attendance`, `pcg.leave.holidays` |
| FR-1.6-07 | Office hours, break, grace minutes and work days shall be configuration defaults until the PCG/CSC directive on NUP working hours is supplied. | server configuration | `PCG_ATTENDANCE_START`, `_END`, `_BREAK_START`, `_BREAK_END`, `_GRACE`, `_DAYS` |
| FR-1.6-08 | The system shall show a daily attendance board, a per-person report for up to 93 days with CSV export, a person month and a printable daily time record; exports and DTR prints shall be audited. | attendance.view | `/admin/attendance`, `/report`, `/report/export`, `/person/{id}`, `/person/{id}/dtr` |
| FR-1.6-09 | Every attendance page and action shall be limited by OrgScope. | attendance.view, attendance.manage | `AttendanceController`, `OrgScope` |
| FR-1.6-10 | Time clocks or middleware shall send punches through the push API (FR-1.11-07). | API client with `attendance.write` | `POST /api/v1/attendance/punches` |
| FR-1.6-11 | The system shall provide 14 HR reports, each scoped by OrgScope, with unit and date filters where they apply, pagination, CSV (opens in Excel, formulas neutralized) and a print view: personnel roster, personnel by unit, by rank, officer and non-officer distribution, assignment history, personnel movements, promotions, registration status, missing or incomplete information, document verification status, training and qualifications, promotions by year and rank, attrition (by the unit left), training gaps for the next rank. | reports.view | `GET /admin/reports`, `ReportController::REPORTS` |
| FR-1.6-12 | The training gaps report shall list required courses only for ranks configured in `PCG_PROMOTION_RANKS`. | reports.view | `ReportController`, `PromotionEligibility` |
| FR-1.6-13 | The system shall show command trends (strength by rank and unit, ETE pipeline for 24 months, leave days and deployments per month for 12 months) in scope, each chart with a table view. | personnel.view | `GET /admin/trends`, `App\Support\Trends` |
| FR-1.6-14 | The system shall keep the organization-wide HR analytics page of the original MEPCOM system. | super_admin, hr_admin (organization-wide) | `GET /admin/hr-analytics`, `HRAnalyticsController` |

### 3.7 TOR 1.7: Manpower complement and vacancies

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-1.7-01 | The system shall compute per unit the authorized strength (active positions), filled and vacant positions, and actual strength (people currently assigned), in scope. | org.view | `/admin/positions`, `App\Support\Positions` |
| FR-1.7-02 | The complement shall be available to other PCG systems through the API. | API client with `positions.read` | `GET /api/v1/complement`, `GET /api/v1/positions` |
| FR-1.7-03 | Authorized strength shall come only from positions with a source reference; the system shall not derive or assume an authorized number. | personnel.edit | `PositionController::store` validation |

### 3.8 TOR 1.8: Leave administration (placement to confirm)

Leave credits, readiness and deployments are in section 3.13 (beyond the TOR).

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-1.8-01 | A member shall file leave on a month calendar by choosing the first and last day and the type from the defined list (RNR, ordinary, sick, convalescent, emergency, maternity, paternity, solo parent, VAWC, special leave for women, study, terminal, pass, without pay). | member | `GET/POST /leave`, `LeaveController`, `App\Support\LeaveTypes` |
| FR-1.8-02 | The system shall refuse a request longer than the type's limit, starting further back than the backdate limit, or overlapping another request. The limits and counting (calendar or working days, holidays) shall be defaults until the PCG leave directive is supplied. | member | `LeaveTypes` (default per-type limits), `pcg.leave.max_days`, `pcg.leave.backdate_days`, `pcg.leave.count`, `pcg.leave.holidays` |
| FR-1.8-03 | A member shall cancel a request while it is pending, or approved leave before it starts. | member | `POST /leave/{id}/cancel` |
| FR-1.8-04 | Own-unit checkers shall approve or decline requests of their unit's members (`users.mother_unit`), M1 checkers of all units; a decline shall need a note the member sees. | own-unit checker, M1 checker | `/unit/leave`, `POST /unit/leave/{id}/review`, `UnitLeaveController`, `App\Support\LeaveActions` |
| FR-1.8-05 | Admins shall see, approve and decline requests within OrgScope, through the same decision logic as checkers. | leave.view, leave.approve (super_admin, hr_admin, adjutant; auditor views) | `/admin/leave`, `POST /admin/leave/{id}/review`, `AdminLeaveController`, `LeaveActions` |
| FR-1.8-06 | Approved leave shall show on the calendar of everyone in the unit with a fixed colour and initials per person; sensitive types shall show as "On leave" to everyone except the member and the deciding checker. | member, checkers, admins | `App\Support\LeaveCalendar`, `LeaveTypes::sensitive` |
| FR-1.8-07 | The member shall be emailed when a decision is made (if `pcg.leave.notify_members` is on); a mail failure shall never undo the decision. | member | `App\Mail\LeaveDecided` |
| FR-1.8-08 | Checkers shall be emailed about requests waiting longer than `pcg.leave.reminder_days` by a daily scheduled command. | checkers | `php artisan pcg:leave-reminders [--dry-run]` (daily 08:00 Manila) |
| FR-1.8-09 | Member, checker and admin shall print a leave form; each print shall be audited `leave.printed`. | member, checkers, leave.view | `/leave/{id}/print`, `/unit/leave/{id}/print`, `/admin/leave/{id}/print`, `LeavePrintController` |
| FR-1.8-10 | The system shall produce a leave summary and CSV export for the checker's or admin's scope; reasons shall never be exported; exports shall be audited. | checkers, leave.view | `/unit/leave/summary`, `/unit/leave/export`, `/admin/leave/summary`, `/admin/leave/export`, `App\Support\LeaveReport` |
| FR-1.8-11 | Unit checker dashboards and admin landing pages shall show leave at a glance (waiting, away today, starting soon) and a waiting count on the navigation link. | checkers, leave roles | `App\Support\UnitLeaveSummary`, `App\Support\AdminLeaveSummary` |

### 3.9 TOR 1.9: AI-assisted workforce analytics

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-1.9-01 | The system shall show workforce insight cards: manpower against authorized strength, vacancy trend, attrition and entries into the service, retirement and re-enlistment planning, qualification coverage and training gaps. | insights.view (super_admin, hr_admin, records_approver, auditor) | `GET /admin/insights`, `InsightsController`, `App\Support\Insights\Insights` |
| FR-1.9-02 | Cards shall use aggregated counts inside the viewer's OrgScope, show no names, birth dates or contact details, and show breakdown counts below `PCG_INSIGHTS_MIN_CELL` as "fewer than N". | insights.view | `Insights`, `pcg.ai.insights.min_cell` |
| FR-1.9-03 | Trends shall be forecast by ordinary least squares over monthly counts (history `PCG_INSIGHTS_HISTORY_MONTHS`, horizon `PCG_INSIGHTS_FORECAST_MONTHS`) with an 80% prediction interval, never below zero, and back-tested against a plain average; confidence shall be "low" or "moderate", never "high". | insights.view | `App\Support\Insights\Forecast` |
| FR-1.9-04 | Each card shall show the data period, filters, sources, freshness and time computed, assumptions, uncertainty, material factors, limitations and method, and link to the source records. | insights.view | `admin/insights` view |
| FR-1.9-05 | Users shall report a questionable output; oversight officers shall review reports with a note and see a drift view (share of answers by kind, unanswered questions). | insights.view (report), ai.oversight (super_admin, auditor) | `POST /admin/insights/report`, `/admin/assistant/oversight`, `ai_feedback` |
| FR-1.9-06 | Insights shall be advisory: they shall never approve, rank, score or decide anything about a person. | all | `Insights` |

### 3.10 TOR 1.10: HR assistant

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-1.10-01 | A signed-in member shall ask the HR assistant questions and receive answers from HR-approved articles, built-in guides on using the HRMIS, or the member's own record. | member | `GET/POST /assistant`, `AssistantController`, `App\Support\Assistant\Assistant` |
| FR-1.10-02 | Personal answers shall be read only from the signed-in account (leave credits and requests, required documents, 201 file, SOI submission, ETE, duties); no serial number, name or id in the question shall select a record; questions about another person shall be refused before any lookup. | member | `App\Support\Assistant\Personal` |
| FR-1.10-03 | The assistant shall answer from articles only when the retrieval score reaches `PCG_ASSISTANT_MIN_SCORE` and enough words match; otherwise it shall say it cannot answer reliably and offer "Ask an HR officer". | member | `App\Support\Assistant\Knowledge` |
| FR-1.10-04 | Each answer shall show its source document, section and effective date (or "Your HRMIS record" with the tables read and the time), whether a model worded it, a link to the right page, and "Ask an HR officer" and "Report this answer". The assistant shall not file, submit or approve anything. | member | `assistant` view |
| FR-1.10-05 | A member shall escalate a question to HR; HR shall reply within OrgScope, and the member shall be notified of the reply. | member; assistant.manage | `POST /assistant/{message}/escalate`, `/admin/assistant/escalations`, `/escalations/{id}/reply` |
| FR-1.10-06 | HR shall draft articles; a different named officer shall approve them; approved articles shall never be edited, only retired with a reason or replaced (which retires the old one). Only approved articles for the member's audience shall be searched. | assistant.manage (super_admin, hr_admin) | `/admin/assistant/articles`, `AdminAssistantController`, `assistant_articles` |
| FR-1.10-07 | HR shall try questions on a test page that shows the retrieval scores. | assistant.manage | `/admin/assistant/try` |
| FR-1.10-08 | An optional language model shall be used only when its host is a private or loopback address or listed in `PCG_AI_ALLOWED_HOSTS`; it shall receive only the question and approved passages, never the member's record, and its output shall fall back to the quoted passage on `NO_ANSWER` or any failure. It shall be off by default. | system | `App\Support\Assistant\Generator`, `pcg.ai.generator` |
| FR-1.10-09 | A command shall purge assistant conversations older than the retention period, dry run by default, keeping answers with an open report. | server operator | `php artisan pcg:assistant-purge [--apply]`, `pcg.ai.assistant.retention_days` |

### 3.11 TOR 1.11: System integration

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-1.11-01 | The system shall offer a read-only API v1: `GET /api/v1/org-units` (`org.read`), `GET /api/v1/personnel` and `/personnel/{serial}` (`personnel.read`), `GET /api/v1/positions` and `/complement` (`positions.read`). | API client | `routes/api.php`, `Api\V1Controller` |
| FR-1.11-02 | A super admin shall create an API client with only the scopes it needs, optionally one unit subtree, an address allowlist and an expiry; the token shall be shown once and stored only as SHA-256; clients shall be revoked with a reason, never deleted. | api.manage (super_admin) | `/admin/api-clients`, `ApiClientController`, `App\Support\ApiClients`, `api_clients` |
| FR-1.11-03 | The API shall never return birth date, email, contact number, addresses, documents, SOI details, leave reasons or disciplinary records. | API client | `Api\V1Controller` |
| FR-1.11-04 | Every API call and every refused call shall be audited as `api: <client name>` with path and status, never the data returned. | system | middleware `api.client` |
| FR-1.11-05 | The API shall allow 120 requests a minute per token and answer 429 with `Retry-After` beyond it. | API client | limiter `api`, `RouteServiceProvider` |
| FR-1.11-06 | The API shall answer errors as documented: 401 `invalid_token`, 403 `insufficient_scope` or `address_not_allowed`, 404 outside the token's unit or unknown, 422 invalid parameters or `unknown_device`, 429. | API client | `docs/API.md`, `docs/api/openapi.yaml` |
| FR-1.11-07 | A time clock client with `attendance.write` shall send up to 500 punches a call for the device that names it, only for enrolled people (assigned in its unit when unit-limited), and receive accepted, duplicate and rejected counts; it shall read nothing. | API client | `POST /api/v1/attendance/punches`, `Api\AttendancePushController` |
| FR-1.11-08 | The API contract shall be published as OpenAPI 3. | integrators | `docs/api/openapi.yaml` |

Links that send data from asset, medical or dental systems into the HRMIS are not built; they wait on those systems' interfaces and a data ownership agreement (open item O-12).

### 3.12 TOR 1.12: PNPKI digital signatures

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-1.12-01 | The system shall never sign on anyone's behalf and shall refuse private keys and `.p12` files; signatories sign on their own computer with their PNPKI certificate (Acrobat, Foxit, DICT PhilSign). | all | `DocumentSigningController`, `App\Support\Signing\*` |
| FR-1.12-02 | A super admin shall register signatories' public certificates (.cer, .crt, .pem); CA certificates, expired certificates and, while `PCG_SIGNING_REQUIRE_TRUSTED` is on, certificates that do not lead to the PNPKI bundle shall be refused; certificates shall be deactivated with a reason, never deleted. | signing.certificates (super_admin) | `/admin/signing/certificates`, `signing_certificates` |
| FR-1.12-03 | HR shall create a signing document for a unit with its signatories in order; documents shall follow OrgScope. | signing.manage (super_admin, hr_admin) | `/admin/signing/new`, `POST /admin/signing`, `signing_documents`, `signing_steps` |
| FR-1.12-04 | A signed upload shall be accepted only if it starts with the exact bytes of the current version, adds exactly one signature that covers the whole file, the signature is cryptographically valid (CMS detached), it was made with the certificate registered for that step (SHA-256 fingerprint), the certificate leads to the PNPKI bundle, every certificate in the chain was valid at signing time, and the certificate is not on the revocation list. | signing.manage | `POST /admin/signing/documents/{id}/signed`, `DocumentSigning::addSigned`, `SignatureVerifier`, `Trust` |
| FR-1.12-05 | When the revocation list cannot be reached, the result shall say "revocation not checked". Revocation lists shall be believed only when signed by the issuing CA and cached for a day. | signing.manage | `App\Support\Signing\Trust`, `pcg.signing.check_revocation` |
| FR-1.12-06 | A document shall be cancelled with a reason, never deleted; every version shall be kept. | signing.manage | `POST /admin/signing/documents/{id}/cancel`, `signing_versions` |
| FR-1.12-07 | Authorized staff shall check any PDF, or any other file with its detached `.p7s`, without the file being stored. | signing.view | `/admin/signing/verify` |
| FR-1.12-08 | The public shall see a signed document's title, signatories and signing times by its code, and check their own copy against every stored version (5 checks a minute per address); the uploaded copy shall never be stored. | public | `/verify/document/{code}`, `DocumentSigningController::publicShow`, `publicCheck`, limiter `public-check` |
| FR-1.12-09 | Signed versions shall be stored encrypted; each download and each signing event shall be audited. | signing.view | `PCG_SIGNING_ROOT`, audit events `signing.*`, `file.download` |

### 3.13 Modules beyond the TOR

#### 3.13.1 Public pages, self-registration and approval (REG)

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-REG-01 | The system shall publish the PCG HRMIS landing page, the MEPCOM HRMIS pages (home, about, MEPTDI), the privacy notice, a contact form and a health probe that returns status only. | public | `/`, `/mepcom`, `/about`, `/institutes/meptdi`, `/privacy`, `/contact`, `/health` |
| FR-REG-02 | Contact messages shall be stored and answered from an admin inbox. | public; super_admin, hr_admin | `POST /contact`, `/admin/messages`, `ContactController` |
| FR-REG-03 | A person shall self-register as officer or non-officer with a live selfie and must accept the privacy notice; the consent time and notice version shall be stored; the account shall start as Pending. | public | `/register`, `POST /register.submit`, `RegisterController`, `users.privacy_consent_at`, `users.privacy_notice_version` |
| FR-REG-04 | HR shall approve or reject self-registrations; only one approved account per serial number shall exist (pending accounts reserve nothing). | super_admin, hr_admin (organization-wide) | `/admin/dashboard`, `POST /admin/approve/{id}`, `/admin/reject/{id}`, `User::serialTaken` |
| FR-REG-05 | HR shall prepare registrations through a workflow (draft, submitted, endorsed or returned, approved or rejected) with remarks, history and duplicate checks; nobody shall approve their own registration; approval shall create the personnel record. | registration.create, registration.review, registration.approve | `/admin/registrations`, `RegistrationController` |
| FR-REG-06 | HR shall email an approved member a random new password; the member shall choose their own before any other page opens. The temporary password shall never be shown or logged. | super_admin, hr_admin | `POST /admin/members/{id}/password`, `AdminController::emailMemberPassword`, `member.password`, `/password/new` |

#### 3.13.2 Required documents, 201 files and disciplinary records (DOC)

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-DOC-01 | A member shall upload the 10 required documents and pin their residence location on a map. | member | `/upload-documents`, `POST /documents/upload`, `ApplicantDocumentController::store` |
| FR-DOC-02 | While the record waits for the unit checker (Pending, or no status), every document box, date, the pin and the upload button shall be locked, on the page and on the server. | member | `App\Support\DocumentReview::rowFor` |
| FR-DOC-03 | After the checker's decision, documents with a file shall stay locked ("Accepted"); only returned items, never-filled boxes and clearances past their valid-until date shall open. | member | `DocumentReview` |
| FR-DOC-04 | Uploading an NBI, Ombudsman or Sandiganbayan clearance shall require a valid-until date of today or later. | member | `ApplicantDocumentController::store` |
| FR-DOC-05 | Own-unit and M1 checkers shall review the 10 documents and the residence location, approving or returning each with a comment; returning the location shall clear the pin and add a `Residence Location` return, marked complied when the member pins again. Records with no document and no pin shall be left out of the queue. | own-unit checker (own unit), M1 checker (all) | `/unit/dashboard`, `/unit/dashboardM1`, `POST /unit/documents/review`, `UnitDocumentController::review` |
| FR-DOC-06 | Members shall upload 201 sections under the same lock rules; every upload shall return the file to Pending. | member | `/upload-201`, `ApplicantDocumentController::store_201`, `App\Support\Review201` |
| FR-DOC-07 | Own-unit checkers (their unit's members) and M1 checkers (all) shall review 201 sections and return them with comments (`201: <label>`). | checkers | `/unit/201-files`, `POST /unit/201-files/review`, `UnitDocumentController::review201` |
| FR-DOC-08 | M1 checkers shall search a member by serial number and upload or delete disciplinary records. | M1 checker | `/unit/search-serial/{serial}`, `POST /unit/disciplinary/store`, `DELETE /unit/disciplinary/delete/{id}` |
| FR-DOC-09 | A command shall clear one member's required documents so they upload again, dry run by default, files kept on disk, audited. | server operator | `php artisan pcg:reset-documents SERIAL` |
| FR-DOC-10 | Uploaded files shall be served only after an access check: the owner, an own-unit checker for their unit, an M1 checker, or an admin with `documents.view` (`documents.restricted` for restricted items, selfies and photos follow `documents.view`). | all | `GET /files/{path}`, `FileController` |

#### 3.13.3 SOI submission lock (SOI)

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-SOI-01 | The last SOI step shall ask "Is the data you entered correct?"; Yes shall save step 6 and submit the SOI. | member | `POST /soi/submit`, `SoiController::submit` |
| FR-SOI-02 | After submission, all six steps shall be read-only and the server shall refuse SOI saves and the profile update with 423. | member | middleware `soi.open`, `App\Support\SoiLock`, `public/js/soi-lock.js` |
| FR-SOI-03 | An authorized admin shall reopen a submitted SOI with a reason, within scope; the reopen shall be audited `soi.reopened` and notify the member. | soi.reopen (super_admin, hr_admin, adjutant) | `/admin/soi`, `POST /admin/soi/{user}/reopen`, `SoiSubmissionController` |
| FR-SOI-04 | An authorized admin shall edit a member's SOI steps 1 to 6 with the member's own validation, within scope; each saved step shall be audited `soi.edited`; the submission state shall not change. | soi.reopen | `/admin/soi/{user}/edit`, `POST /admin/soi/{user}/step{1-6}` |

#### 3.13.4 Leave credits (LVC)

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-LVC-01 | The system shall keep a credit ledger per member and pool: annual (unit-set opening balance plus `pcg.leave.monthly_credit` on each 1st, computed on read), RNR (unit grants), solo parent and VAWC (per calendar year, `pcg.leave.per_year`). These values are defaults until the leave directive is supplied. | system | `leave_credit_entries`, `App\Support\LeaveCredits` |
| FR-LVC-02 | Types that draw on a pool shall need enough available credits to file and to approve (pending requests hold their days); approval shall post `used`; cancelling approved leave shall post `restored`; concurrent approvals or cancels shall not deduct or restore twice. | member, checkers, leave.approve | `LeaveActions::decide`, `LeaveController::cancel` |
| FR-LVC-03 | Members shall see their balances and history. | member | `/leave` |
| FR-LVC-04 | Checkers (same scope as leave approval) and admins with `leave.credits` shall set opening balances, grant RNR days and post adjustments with a reason; each entry shall be audited. | checkers, leave.credits | `/unit/leave/credits`, `/admin/leave/credits`, `UnitLeaveCreditController`, `AdminLeaveController` |
| FR-LVC-05 | Opening balances shall be importable from CSV with a preview and a template; the file shall never be stored. | checkers, leave.credits | `/unit/leave/credits/import`, `/admin/leave/credits/import`, `App\Support\LeaveCreditImport` |

#### 3.13.5 Manpower readiness (RDY)

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-RDY-01 | The system shall show readiness for a day per unit: strength (approved members with a serial number), deployed, on approved leave, in a MEPTDI class, and available, counting each person once (deployed first, then leave, then training). | checkers, leave.view | `/unit/leave/readiness`, `/admin/leave/readiness`, `App\Support\Readiness` |
| FR-RDY-02 | Every number shall open the list of those people; own-unit checkers shall stay on their unit; admin names shall open the personnel record within OrgScope. | checkers, leave.view | `ReadinessController` |

#### 3.13.6 Deployments (DEP)

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-DEP-01 | Checkers (own unit; M1 all) and admins with `leave.credits` shall record deployments and sea duty and end them; admins with `leave.view` shall see them. | checkers, leave.view, leave.credits | `/unit/deployments`, `/admin/deployments`, `DeploymentController`, `App\Support\Deployments` |
| FR-DEP-02 | Ending a deployment may grant RNR days; a suggestion shall be shown only when `pcg.deployment.rnr_days_per_30` is set, otherwise the checker types the days. | checkers, leave.credits | `Deployments` |

#### 3.13.7 Duty roster (DUT)

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-DUT-01 | Checkers shall roster members of their unit (M1: any unit) by day and shift, and remove entries; a member away that day per Readiness shall be refused. | checkers | `/unit/roster`, `DutyRosterController`, `App\Support\DutyRoster` |
| FR-DUT-02 | Members shall see their duties and be notified when rostered. | member | `/my-duties` |

#### 3.13.8 Emergency recall (RCL)

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-RCL-01 | Checkers shall send a recall to the approved members of a unit; each member shall get a response row, an email and a portal notification. | checkers | `/unit/recall`, `RecallController`, `App\Support\Recalls` |
| FR-RCL-02 | Members shall answer the recall; checkers shall see responses and close the recall. | member, checkers | `/recall/{id}`, `/unit/recall/{id}`, `/unit/recall/{id}/close` |

#### 3.13.9 Re-enlistment (REN)

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-REN-01 | The system shall list non-officer members by ETE (Asia/Manila dates), by default those with ETE within 12 months (3, 6 or 12 selectable), with tabs for ETE passed, no ETE and all, and filters; views shall be audited. | reenlistment.view (organization-wide) | `/admin/reenlistment`, `ReenlistmentController` |
| FR-REN-02 | The list shall export to CSV with formulas neutralized; exports shall be audited. | reenlistment.export | `/admin/reenlistment/export` |
| FR-REN-03 | Authorized staff shall keep a re-enlistment case per member: status (not started, gathering requirements, submitted, approved, not re-enlisting), a checklist from `pcg.reenlistment.requirements` and a note. Requirements are defaults until the directive. | reenlistment.manage | `POST /admin/reenlistment/{id}/case`, `App\Support\ReenlistmentCases` |
| FR-REN-04 | A daily command shall remind about members whose ETE is the configured number of days away. | system | `php artisan pcg:reenlistment-reminders` (daily 07:45 Manila), `pcg.reenlistment.reminder_days` |
| FR-REN-05 | The re-enlistment office shall have its own sign-in page and land on the module. | reenlistment_admin | `/reenlistment/login` |

#### 3.13.10 Functional units HRPC, CMC, PMC, GAD, RBAS (FU)

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-FU-01 | The system shall run cases for five functional units with the case types, stages and transitions defined in configuration. | unit staff | `config/pcg_units.php`, `App\Support\Units\UnitCases`, `/admin/units/{code}/...` |
| FR-FU-02 | Each step shall record its reason, reference, date and evidence as configured; nobody who prepared or submitted a case, or recorded the earlier step, shall take the next approval or recording step; concurrent edits shall be refused by a lock version. | unit staff | `UnitCases` |
| FR-FU-03 | Every list, count, export and download shall start from the access query: unit membership, unit roles (head, processor, reviewer, approver, recorder, sensitive handler, viewer), optional record scope; restricted cases and handlers-only types only for sensitive handlers. | unit staff | `App\Support\Units\UnitAccess::caseQuery` |
| FR-FU-04 | Policy rules shall be versioned, inactive until their source is marked verified, and activated only by a super admin other than the drafter; each decision shall store the rule versions in force; a step that needs an inactive rule shall say "Policy confirmation required". | units.manage (super_admin) | `App\Support\Units\UnitPolicies`, `policy_rules`, `policy_sources`, `/admin/units-admin` |
| FR-FU-05 | HRPC shall run recruitment cycles and applications in its own applicant table and link an applicant to personnel only with the appointment order, then hand off to PMC and CMC. | HRPC staff | `hrpc_applicants`, `/admin/units/HRPC/cycles` |
| FR-FU-06 | CMC promotion dossiers shall change the rank only when the promotion order is recorded. | CMC staff | `App\Support\Promotions::record` |
| FR-FU-07 | PMC absence cases shall start as "Absence Pending Verification" and never become AWOL automatically; leave balance discrepancies shall be corrected only by an approver who did not flag them. | PMC staff | `pmc_absence`, `pmc_leave_check`, `/admin/units/PMC/leave` |
| FR-FU-08 | GAD shall keep plans, reports and an aggregate report that hides groups under 5, and a referral register visible to sensitive handlers only. | GAD staff | `gad_plan`, `gad_report`, `gad_referral`, `/admin/units/GAD/report` |
| FR-FU-09 | RBAS shall keep retirement and claim cases with beneficiaries declared then verified by someone other than the preparer; approval shall never mean payment; "paid" shall be recorded only from the responsible office's evidenced outcome. | RBAS staff | `rbas_retirement`, `rbas_claim` |
| FR-FU-10 | Handoffs between units shall carry minimum data and be acknowledged and completed once. | unit staff | `App\Support\Units\UnitHandoffs`, `/admin/units/{code}/handoffs` |
| FR-FU-11 | Attachments shall be encrypted and downloads audited; legal hold shall need a reason; nothing shall be deleted by the module. | unit staff | `UnitController::upload`, `download`, `legalHold` |
| FR-FU-12 | Each unit shall have a guide page built from configuration and a staffing readiness view that lists steps nobody can take. | unit staff, units.manage | `/admin/units/{code}/guide`, `UnitAccess::readiness` |
| FR-FU-13 | A command shall provision units, the source register, inactive rules and optional accounts (initial password only from the environment, never reset), dry run by default. | server operator | `php artisan pcg:units-provision [--accounts] [--apply]` |

#### 3.13.11 Member notifications (NTF)

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-NTF-01 | The system shall write in-app notifications for leave decisions, document and 201 reviews, clearance reminders, SOI reopen, duties and recalls, list them with a bell count, and never fail the action that writes them. | member | `/notifications`, `App\Support\MemberNotifications`, `member_notifications` |
| FR-NTF-02 | The system shall email members before a clearance's valid-until date on the configured days and show checkers a clearance card. | member, checkers | `php artisan pcg:clearance-reminders` (daily 07:30 Manila), `App\Support\ClearanceExpiry`, `pcg.clearance.reminder_days` |

#### 3.13.12 Android app (APP)

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-APP-01 | Members whose SOI is submitted shall download the Android app; the APK shall be stored outside `public/` and each download audited `mobile_app.downloaded`. | member | `/mobile-app`, `/mobile-app/download`, `MobileAppController`, `pcg.android_app` |
| FR-APP-02 | The app shall open only the member portal at its configured base address, keep camera, location, file picking, downloads and print working for that host, and offer a "Leave" shortcut. | member | `mobile/android` |
| FR-APP-03 | The app shall poll for notifications without a session using a per-device token sent in the Authorization header (never the web address), tied to the account's password hash and the device's sign-in, revoked when that device is signed out; given only to the app's user agent. | member | `GET /api/app/notifications`, `NotificationController::poll` |

#### 3.13.13 Service certificates (CERT)

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-CERT-01 | Members shall request service certificates; authorized admins shall issue, decline or revoke them within OrgScope. | member; certificates.issue | `/certificates`, `/admin/certificates`, `ServiceCertificateController`, `App\Support\ServiceCertificates` |
| FR-CERT-02 | Issued certificates shall print with a QR code to a public check page that shows name, rank, kind and dates, never the serial number or birth date. | member, personnel.view; public | `/certificates/{id}/print`, `/admin/certificates/{id}/print`, `/verify/certificate/{code}` |

#### 3.13.14 Accounts and sign-in (ACC)

| Id | Requirement | Role(s) | Implemented in |
|---|---|---|---|
| FR-ACC-01 | A super admin shall create admin accounts, change roles and scope, activate and deactivate them, email a new password and reset 2FA; the last super admin shall be protected. | super_admin | `/admin/accounts`, `AdminAccountController` |
| FR-ACC-02 | HR shall create unit checker accounts, grant or remove M1 access, activate and deactivate them, and email a new password; creating accounts or setting passwords shall need `documents.restricted`. | super_admin, hr_admin (with documents.restricted) | `/admin/unit-users`, `UnitAccountController`, `UnitUserController::store` |
| FR-ACC-03 | New admin and checker accounts shall get a random 16-character temporary password by email; if the email fails the account shall not be created; the account shall choose its own password (12 or more characters, letters and numbers) before any other page or file opens. | all staff | `App\Support\TemporaryPassword`, `App\Mail\AccountPassword`, `ChoosePasswordController` |
| FR-ACC-03a | Every password a person chooses (registration, choose-password pages, `pcg:create-admin`) shall follow one rule: 12 or more characters with letters and numbers, not a common password, not the account's own name, email or serial number; a breach check against an outside service only when switched on. | everyone | `App\Support\PasswordPolicy`, `database/data/common-passwords.txt`, `PasswordPolicyTest` |
| FR-ACC-04 | Members shall turn on an optional emailed sign-in code, see their signed-in devices, and sign out one or all other devices. | member | `/security`, `/login/code`, `App\Support\MemberLoginCode`, `App\Support\MemberDevices` |

---

## 4. Support, training records and manuals

These modules were added on 2026-12-07 (migration `2026_12_10_000001`; `SupportController`, `TrainingRecordsController`, `HelpController`; capabilities `support.manage`, `training_records.*`; settings `pcg.support`). Module record: `docs/SUPPORT_AND_TRAINING.md`. Tests: `tests/Feature/SupportAndTrainingTest.php`.

### 4.1 Support ticketing for the SLA (SUP)

| Id | Requirement | Role(s) | Route / location |
|---|---|---|---|
| FR-SUP-01 | Members, unit checkers and admins shall file support tickets with a category, a severity, a subject and a description. | member, checkers, any admin role | `/support`, `/unit/support`, `/admin/support` |
| FR-SUP-02 | Each filer shall see only their own tickets, with status, replies (not internal notes) and the SLA due times. | filer | `SupportController::index`, `show`, `reply` on the same routes |
| FR-SUP-03 | The number of open tickets per person shall be limited by `pcg.support.max_open_per_person` (`PCG_SUPPORT_MAX_OPEN`). | filer | `config/pcg.php` |
| FR-SUP-04 | Staff with `support.manage` shall see and triage every ticket: acknowledge, in progress, resolved, closed, and reopen, and assign it. | support.manage (super_admin) | `/admin/support`, `POST /admin/support/{ticket}/status`, `/assign` |
| FR-SUP-05 | Triage staff shall reply to the filer and add internal notes that the filer never sees. | support.manage | `/admin/support` |
| FR-SUP-06 | Response and resolution targets per severity (critical, high, normal, low) shall be read from `pcg.support.sla`. The values in the file are **proposals until the support contract sets them**; they are changed in configuration, not in code, and counted in calendar hours. | support.manage | `config('pcg.support.sla')` (`PCG_SLA_*_RESPONSE`, `PCG_SLA_*_RESOLUTION`) |
| FR-SUP-07 | Tickets of the severities in `pcg.support.alert_severities` shall be emailed to the alert address (`PCG_ALERT_EMAIL`, else the active super admins) when filed. | system | `config/pcg.php` |
| FR-SUP-08 | The filer shall be notified when a ticket is replied to or changes status. | filer | member bell notifications; checkers and admins see it on their support page |
| FR-SUP-09 | The system shall provide an SLA report: tickets by severity and status, response and resolution times against the targets, and breaches. | support.manage | `GET /admin/support/report` |
| FR-SUP-10 | Filing, every status change, reply and note shall be audited without the description text. | system | `Log::channel('audit')`, `admin_audit_logs` |

### 4.2 HRMIS user training records (TRN)

| Id | Requirement | Role(s) | Route / location |
|---|---|---|---|
| FR-TRN-01 | Authorized admins shall record the HRMIS user training program as sessions with audience role, date, venue, trainer and agenda, and set each session's status. | training_records.manage (super_admin, hr_admin) | `POST /admin/training-records`, `/{training}/status`, `TrainingRecordsController` |
| FR-TRN-02 | Authorized admins shall add and remove participants and record the attendance of each session. | training_records.manage | `POST /admin/training-records/{training}/people`, `/people/{person}/remove`, `/attendance` |
| FR-TRN-03 | The system shall print an attendance sheet per session and export attendance to CSV. | training_records.view (super_admin, hr_admin, auditor) | `GET /admin/training-records/{training}/print`, `/export` |
| FR-TRN-04 | Viewers shall see sessions and attendance read-only. | training_records.view | `GET /admin/training-records`, `/{training}` |

The roles that hold `training_records.view` and `training_records.manage` are set in `App\Support\AdminPermissions`; the split is a proposal to confirm (open item O-16). This module records training on using the HRMIS; it is separate from MEPTDI LMS (FR-1.5-04) and from personnel training records (FR-1.5-01).

### 4.3 In-app user manuals (HLP)

| Id | Requirement | Role(s) | Route / location |
|---|---|---|---|
| FR-HLP-01 | Members, unit checkers and admins shall open user manuals inside the application. | member, checkers, admins | `/help`, `/unit/help`, `/admin/help` and `/{manual}`, `HelpController` |
| FR-HLP-02 | Manuals shall be rendered from Markdown files in `docs/manuals/*.md`, so the manual and the repository stay the same text. | all | `docs/manuals/` |
| FR-HLP-03 | Each audience shall see the manuals meant for it, inside its own layout. | all | layouts `personnel`, `unit`, `admin` |

---

## 5. Non-functional requirements

### 5.1 Security

| Id | Requirement | Implemented in |
|---|---|---|
| NFR-01 | Every non-public route shall be inside the access group of its audience; a test shall fail for a route that points at a missing controller method. | `routes/web.php`, `tests/Feature/AccessControlTest.php` |
| NFR-02 | Admin accounts shall pass a second sign-in step: an emailed one-time code by default (`PCG_ADMIN_2FA=email`) or an authenticator app (`totp`) with recovery codes. Only roles in `PCG_ADMIN_PASSWORD_ONLY_ROLES` sign in without it; `super_admin` never. Unit and M1 checkers shall pass an emailed code (`PCG_UNIT_2FA`). Members may turn one on. | `AdminLoginController`, `App\Support\UnitLoginCode`, `MemberLoginCode` |
| NFR-03 | Sign-in, two-factor, registration, contact, public verification, member writes and member uploads shall each use a named rate limiter (per account and per address where relevant). | `RouteServiceProvider` (`login`, `unit-login`, `admin-login`, `two-factor`, `register`, `contact`, `public-verify`, `public-check`, `member-writes`, `member-uploads`, `api`) |
| NFR-04 | The Content Security Policy shall be enforced with nonces and `'strict-dynamic'`; every script shall carry the nonce; there shall be no inline event handlers and no external origins; `'unsafe-eval'` only on pages that declare it (Alpine), map hosts only on the residence map page. | `App\Http\Middleware\SecurityHeaders`, `ContentSecurityPolicyTest` |
| NFR-05 | Responses shall carry `X-Frame-Options: SAMEORIGIN`, `nosniff`, a strict referrer policy, a permissions policy, and HSTS over HTTPS. | `SecurityHeaders` |
| NFR-06 | Sessions shall be HTTP-only, same-site lax cookies; idle sessions end after `SESSION_LIFETIME`; admin sessions end after `PCG_ADMIN_MAX_SESSION_HOURS` from sign-in; admin and unit sessions shall be re-checked on every request (role, scope, active status). | `config/session.php`, `EnsureAdminSession`, `UnitUser::refreshSession` |
| NFR-07 | Sign-out shall be POST only with the CSRF token; all forms shall carry CSRF tokens. | routes `admin.logout`, `unit.logout`, `logout` |
| NFR-08 | Every admin state-changing request, every file view and download, and unit checker, member and system actions shall be written to the audit log (daily file plus `admin_audit_logs`) with the actor; the Audit log page shall filter by actor. Audit entries shall not contain passwords, tokens, selfies or full request bodies. | `admin.audit`, `App\Logging\AuditDatabaseHandler`, `/admin/accounts/audit-log` |
| NFR-09 | Every personnel query in admin modules shall pass through OrgScope; pages that list everyone shall require organization-wide admins. | `App\Services\OrgScope`, `admin.orgwide` |
| NFR-10 | Separation of duties: nobody approves their own registration, verifies their own document upload, approves their own assistant article, activates a policy rule they drafted, or takes a functional-unit step after preparing, submitting or recording the earlier step. | `RegistrationController`, `PersonnelDocumentController`, `AdminAssistantController`, `UnitPolicies`, `UnitCases` |
| NFR-11 | Applicant writes shall take the serial number from the signed-in account, never from input. | `TempRegistrationController`, `ApplicantDocumentController` |
| NFR-12 | Every request shall be validated; uploads shall check type, size and content, use random stored names, and never keep the original name. | Form validation, `SecureFiles::storedName` |
| NFR-13 | Outside local development the application shall answer only for its own host names (`APP_URL`, `PCG_TRUSTED_HOSTS`). | `TrustHosts` |
| NFR-14 | Confirmation of destructive actions shall use the in-page dialog, never the browser `confirm()`. | `pcg-ui.js` `data-pcg-confirm` |
| NFR-15 | Dependencies shall have no known advisories at release (`composer audit`). | CI and release practice |

### 5.2 Privacy (Data Privacy Act of 2012)

| Id | Requirement | Implemented in |
|---|---|---|
| NFR-16 | The system shall publish a privacy notice with version, date and DPO contact from configuration. | `/privacy`, `config('pcg.privacy')` |
| NFR-17 | Registration shall require consent and store its time and the notice version. | `users.privacy_consent_at`, `privacy_notice_version` |
| NFR-18 | Retention periods shall be configuration values proposed for DPO approval: pending registrations (`PCG_RETAIN_PENDING_DAYS`), audit (`LOG_AUDIT_DAYS`), contact messages (`PCG_RETAIN_CONTACT_DAYS`), declined or cancelled leave (`PCG_RETAIN_LEAVE_DAYS`), assistant conversations (`PCG_ASSISTANT_RETENTION_DAYS`). A read-only report shall print counts only. | `php artisan pcg:retention-report`, `docs/PRIVACY_RECORD.md` |
| NFR-19 | Removal of personal data shall be done only by dry-run-by-default commands after a backup. | `pcg:purge-accounts`, `pcg:assistant-purge` |
| NFR-20 | Sensitive leave types shall be shown as "On leave" to anyone but the member and the deciding checker. | `LeaveTypes::sensitive`, `LeaveCalendar` |
| NFR-21 | Exports, API answers and AI outputs shall carry minimum data: no birth dates or contact details in overview exports, the API or insights; no leave reasons in leave exports; small groups suppressed in insights and GAD aggregates. | `HrmisDashboardController`, `Api\V1Controller`, `LeaveReport`, `Insights` |

### 5.3 Encryption

| Id | Requirement | Implemented in |
|---|---|---|
| NFR-22 | Every uploaded file (required documents, 201 files, disciplinary records, selfies, photos, the HR 201 repository, functional-unit attachments, signed documents) shall be encrypted with AES-256-GCM using a per-file data key wrapped by a master key; files shall be written only through `SecureFiles::store()` / `storeBytes()` and served only through `SecureFiles::respond()` after the access check. | `App\Support\FileCrypto`, `FileKeys`, `SecureFiles`, `docs/FILE_ENCRYPTION.md` |
| NFR-23 | Upload folders and the key ring shall be outside `public/`; the key ring shall be outside upload and backup folders; `pcg:check` shall fail otherwise. | `config/pcg.php`, `pcg:check` |
| NFR-24 | Master keys shall be rotatable without re-encrypting file content, and files verifiable after a restore. | `pcg:file-keys rotate|retire|backup`, `pcg:files rewrap|verify` |
| NFR-25 | Database tables shall be encryptable at rest with MariaDB InnoDB encryption, separate keys for live and staging; once enabled, each release shall encrypt new tables and `pcg:check` shall warn about unencrypted tables. Enabling it needs a restart of the shared MariaDB, which is the server owner's decision (open item O-13). | `deploy/db-encryption.sh`, `pcg:db-encryption`, `App\Support\DbEncryption`, `docs/DB_ENCRYPTION.md` |
| NFR-26 | Traffic shall be encrypted in transit by HTTPS (Tailscale certificates); secure cookies and HSTS over HTTPS. | Tailscale Serve/Funnel, `SecurityHeaders` |
| NFR-27 | Admin second-step secrets shall be encrypted with `APP_KEY`; a key rotation command shall re-encrypt them and back up the environment file. | `pcg:app-key-rotate` |

### 5.4 Availability, monitoring, backup and recovery

| Id | Requirement | Implemented in |
|---|---|---|
| NFR-28 | The system shall expose `/health` (status only) and check itself hourly, emailing alerts to `PCG_ALERT_EMAIL` or the active super admins. | `HealthController`, `pcg:monitor --alert`, `App\Support\Monitor` |
| NFR-29 | Application errors shall be emailed at most once per place per hour and 10 an hour; a scheduled command's exit code shall not be emailed. | exception handler, `Monitor::isScheduledCommandExit` |
| NFR-30 | The database and files shall be backed up daily and kept 14 days; backups shall be verified weekly; an off-site encrypted copy and a monthly restore drill with exact row counts shall be run from the office PC and watched by the monitor. | `deploy/backup.sh`, `pcg:backup-verify --alert` (Mondays 06:30 Manila), `pcg:row-counts`, `deploy/offsite/README.md` |
| NFR-31 | Deployments shall switch releases atomically and switch back automatically when a release fails its probes; a staging instance shall exist with its own keys and sample data only. | `deploy/`, `DeployKitTest` |
| NFR-32 | Proposed targets (awaiting PCG approval, `docs/PERFORMANCE.md`): availability 99.5% a month measured from `/health`; recovery point 24 hours; recovery time 4 hours on the same server. | `docs/PERFORMANCE.md` |

### 5.5 Performance and scalability

All targets below are **proposed in `docs/PERFORMANCE.md` and await PCG approval**; none is a PCG-issued number.

| Id | Proposed target | Measured (2026-12-07, development container) |
|---|---|---|
| NFR-33 | Everyday pages within 1 s for one user and 2 s at the 95th percentile with 25 users at once | 3,000 personnel: 14–56 ms one user; p95 0.3–1.5 s at 25 |
| NFR-34 | Heavy overview pages within 3 s for one user at MEPCOM size | 0.2–0.5 s |
| NFR-35 | A typical save within 50 ms at p95 | p95 1.0 ms (3,000), 1.3 ms (30,000) |
| NFR-36 | Roster report and CSV within 5 s at MEPCOM size and 15 s at PCG size (30,000) | 0.3 s and 4.2 s |
| NFR-37 | 25 users working at the same moment with no errors apart from intended rate limits | met |
| NFR-38 | Works with 30,000 personnel and 200,000 audit entries without a page timing out | met; remediation list for whole-PCG roll-out in `docs/PERFORMANCE.md` |

Personnel queries filtered by unit shall use `whereHas('openAssignment')`, never `whereHas('currentAssignment')` (`PerformanceToolsTest`). Measurement tools: `tools/perf/run.js`, `pcg:perf-db`, `pcg:perf-seed` (sample databases only).

### 5.6 Usability and accessibility

| Id | Requirement | Implemented in |
|---|---|---|
| NFR-39 | Every page shall work at phone width without sideways page scroll; wide tables shall scroll inside their own wrapper. | `pcg-ui.js` (`.pcg-table-wrap`), `tests/e2e/responsive.js` |
| NFR-40 | Every chart shall have a table view with the same numbers; colour shall never be the only signal. | `/admin/trends`, `/admin/insights` |
| NFR-41 | Every form submit shall show a busy state; motion shall stop under reduced-motion settings. | `pcg-ui.js`, `pcg-ui.css` |
| NFR-42 | Headlines shall state the specific state ("5 records are waiting for your review"); one primary action per screen; Font Awesome icons only. | design rules in `pcg-ui.css` |
| NFR-43 | Pages shown in the Android app shall keep working in a WebView (printing is bridged by the app). | `mobile/android` |

### 5.7 Maintainability and portability

| Id | Requirement | Implemented in |
|---|---|---|
| NFR-44 | Feature tests shall run on in-memory SQLite and never touch the real database; each module shall have feature tests (section 7). | `phpunit.xml`, `tests/Feature` |
| NFR-45 | Migrations shall be additive and reversible (`down()` undoes only what `up()` did; tables holding data refuse to drop). | `database/migrations/` |
| NFR-46 | Configuration, paths, URLs and credentials shall come from the environment and `config/pcg.php`, never from code. | `config/pcg.php` |
| NFR-47 | Role and capability rules shall live in one place. | `App\Support\AdminPermissions` |
| NFR-48 | The application shall run on Linux (production) and Windows (development) with the same code; deployment scripts for Rocky Linux 9 and Ubuntu/Debian; read-only health and schema checks. | `deploy/`, `scripts/linux/`, `scripts/windows/`, `pcg:check`, `pcg:schema-report` |
| NFR-49 | The data dictionary and ERD shall be regenerable from the connected database without reading rows. | `pcg:data-dictionary`, `docs/DATA_DICTIONARY.md` |

### 5.8 AI safeguards

| Id | Requirement | Implemented in |
|---|---|---|
| NFR-50 | AI features shall be advisory only and shall never approve leave, change rank, or score or rank people. | `Insights`, `Assistant` |
| NFR-51 | No personnel data, prompt or output shall be sent to a public AI service; the optional model shall be PCG-hosted and receive only approved passages and the question. | `App\Support\Assistant\Generator` |
| NFR-52 | Each AI output shall disclose its model, version and source; models and settings shall be recorded in the model card, and a change shall be tested and approved by the HRMIS owner before deployment. | `docs/AI_ANALYTICS_AND_ASSISTANT.md` |
| NFR-53 | Questions, answers, escalations, reports, reviews and article changes shall be audited (`assistant.*`, `insights.viewed`, `ai.output_*`). | `AssistantController`, `AdminAssistantController`, `InsightsController` |
| NFR-55 | Records past their retention period shall be archivable into encrypted files with a manifest that holds no personal data; copying shall not change the database; removing archived rows shall need a verified archive and an approval reference, delete only archived ids still past the period, and be audited. | `php artisan pcg:archive`, `App\Support\Archiver` |
| NFR-56 | After every data migration or import, a read-only reconciliation shall compare the personnel master with accounts, SOI and units, list disagreements by serial number only and name the fix (docs/DATA_MIGRATION.md). | `php artisan pcg:reconcile`, `App\Support\Reconciliation` |
| NFR-54 | Bias controls: insights shall break down by unit and separation type only, never by sex, age band, religion or ethnicity, and never single out people. | `Insights` |

---

## 6. Data requirements and external interfaces

### 6.1 Data requirements

- The logical data model, tables, columns and relationships are in `docs/DATA_DICTIONARY.md` (generated on 2026-12-07 from the development schema, 93 tables), regenerated with `php artisan pcg:data-dictionary`. Descriptions are kept in `database/data/data_dictionary.php`.
- DR-01 The cross-table join key is `serial_number`. The personnel master (`personnel`, unique serial) links to accounts (`users.personnel_id` or serial).
- DR-02 History tables are append-only or closed, never edited: `personnel_assignments`, `promotions`, `position_holders`, `personnel_separations` (reversed, not deleted), `attendance_punches` (voided), `signing_versions`, `unit_case_events`, `leave_credit_entries`, `admin_audit_logs`.
- DR-03 Status values are mixed-case in older tables and shall be compared case-insensitively.
- DR-04 Business dates and times are Asia/Manila; NUP punches are wall-clock `DATETIME`.
- DR-05 Older tables have no model and are accessed with the query builder; the original migrations that do not match the real schema are kept in `database/migrations/legacy/` and never loaded.
- DR-06 Data classification and retention are in `docs/PRIVACY_RECORD.md`.

### 6.2 External interfaces

| Id | Interface | Description |
|---|---|---|
| IF-01 | API v1 (read) | HTTPS JSON, bearer token, scopes `org.read`, `personnel.read`, `positions.read`; contract `docs/api/openapi.yaml`; rules in FR-1.11-01 to FR-1.11-06 |
| IF-02 | Attendance push API | `POST /api/v1/attendance/punches`, scope `attendance.write`, device-bound client, up to 500 punches a call, idempotent per punch; office PC helper `tools/attendance/push-attlog.ps1` (written, not yet run) |
| IF-03 | Time clock files | ZKTeco-type `attlog.dat` and CSV imported through the admin page (FR-1.6-03) |
| IF-04 | Android app | WebView client of the member portal; notification poll `GET /api/app/notifications` (FR-APP-01 to 03) |
| IF-05 | Email (SMTP) | Sign-in codes, temporary passwords, leave decisions and reminders, clearance, certificate and re-enlistment reminders, recalls, alerts; `MAIL_*`; `php artisan pcg:mail-test` |
| IF-06 | PNPKI | Public certificates and the CA bundle installed by the server owner; revocation lists fetched from the address in each certificate (outbound HTTP) |
| IF-07 | Optional AI model | OpenAI-compatible endpoint hosted by PCG (`PCG_AI_GENERATOR_URL`), off by default |
| IF-08 | Public verification | `/osaert/verify`, `/verify/certificate/{code}`, `/verify/document/{code}` (throttled) |
| IF-09 | User interface | Browser UI for four audiences: `layouts/personnel` (members), `layouts/unit` (checkers), `layouts/admin` (admins), `layouts/auth` and `layouts/landing` (public) |

---

## 7. Traceability matrix

### 7.1 TOR III.B items

| TOR item | FR ids | Tests (`tests/Feature`) |
|---|---|---|
| 1.1 Personnel information | FR-1.1-01 to FR-1.1-13 | `PersonnelTest`, `HrmisWorkflowTest`, `HrmisDashboardTest`, `ProfileSaveTest` (emergency contact, step saves), `SoiLockTest` (rank read-only), `UnitMismatchTest`, `SerialNumberTest`, `FileAccessTest` |
| 1.2 Service records, retirement and separation | FR-1.2-01 to FR-1.2-10 | `PersonnelTest` (transfers keep history), `HrmisWorkflowTest` (promotions), `SeparationsTest`, `ServiceRecordAndDataTest` |
| 1.3 Organization and position occupancy | FR-1.3-01 to FR-1.3-07 | `OrganizationTest`, `ImportOrgUnitsTest`, `PositionsTest` |
| 1.4 Career records and promotion eligibility (placement to confirm) | FR-1.4-01 to FR-1.4-06 | `PromotionEligibilityTest`, `AdjutantTest`, `ReviewNovember8Test`, `FunctionalUnitsTest` (career profile) |
| 1.5 Training and development (placement to confirm) | FR-1.5-01 to FR-1.5-06 | `HrmisWorkflowTest` (training records), `OsaertVerificationTest`, `CertificateExpiryTest`, `AccessControlTest` (LMS routes) |
| 1.6 NUP attendance and HR reports | FR-1.6-01 to FR-1.6-14 | `AttendanceTest`, `GapReportsTest`, `HrmisWorkflowTest` (reports), `TrendsTest` |
| 1.7 Manpower complement and vacancies | FR-1.7-01 to FR-1.7-03 | `PositionsTest`, `ApiV1Test` |
| 1.8 Leave administration (placement to confirm) | FR-1.8-01 to FR-1.8-11 | `LeaveTest`, `AdminLeaveTest`, `LeaveExtrasTest` |
| 1.9 AI-assisted analytics | FR-1.9-01 to FR-1.9-06 | `InsightsTest` |
| 1.10 HR assistant | FR-1.10-01 to FR-1.10-09 | `AiAssistantTest` |
| 1.11 System integration | FR-1.11-01 to FR-1.11-08 | `ApiV1Test`, `AttendanceTest` (push API) |
| 1.12 Digital signatures | FR-1.12-01 to FR-1.12-09 | `DocumentSigningTest` |

### 7.2 Modules beyond the TOR and the support modules

| Module | FR ids | Tests (`tests/Feature`) |
|---|---|---|
| Public pages, registration, approval | FR-REG-01 to 06 | `PublicLandingTest`, `ContactTest`, `AuthenticationTest`, `RegistrationLogTest`, `PrivacyTest`, `HrmisWorkflowTest`, `SerialNumberTest`, `TemporaryPasswordTest`, `MemberSessionTest` |
| Required documents, 201, disciplinary | FR-DOC-01 to 10 | `DocumentUploadModuleTest`, `Review201Test`, `UnitAccessTest`, `ResetDocumentsTest`, `FileAccessTest`, `UploadKeepsFilesTest` |
| SOI lock | FR-SOI-01 to 04 | `SoiLockTest`, `ProfileSaveTest` |
| Leave credits | FR-LVC-01 to 05 | `LeaveCreditsTest`, `LeaveExtrasTest`, `AdminLeaveTest` |
| Readiness | FR-RDY-01 to 02 | `LeaveExtrasTest`, `AdminLeaveTest` |
| Deployments | FR-DEP-01 to 02 | `LeaveExtrasTest`, `AdminLeaveTest`, `TrendsTest` |
| Duty roster | FR-DUT-01 to 02 | `LeaveExtrasTest`, `AccessControlTest` |
| Recall | FR-RCL-01 to 02 | `RecallTest` |
| Re-enlistment | FR-REN-01 to 05 | `ReenlistmentTest` |
| Functional units | FR-FU-01 to 13 | `FunctionalUnitsTest` |
| Notifications and reminders | FR-NTF-01 to 02 | `MemberNotificationsTest`, `ClearanceExpiryTest` |
| Android app | FR-APP-01 to 03 | `MobileAppTest`, `MemberNotificationsTest` |
| Service certificates | FR-CERT-01 to 02 | `ServiceCertificateTest` |
| Accounts and sign-in | FR-ACC-01 to 04 | `AdminAccountsTest`, `UnitAccountCreateTest`, `TemporaryPasswordTest`, `MemberSecurityTest`, `EmailTwoFactorTest`, `UnitTwoFactorTest` |
| Support ticketing | FR-SUP-01 to 10 | `SupportAndTrainingTest` |
| HRMIS user training records | FR-TRN-01 to 04 | `SupportAndTrainingTest` |
| In-app manuals | FR-HLP-01 to 03 | `SupportAndTrainingTest`, `AccessControlTest` |

### 7.3 TOR IV technical requirements

| Area | NFR ids | Tests / evidence |
|---|---|---|
| Security and access control | NFR-01 to NFR-15 | `AccessControlTest`, `SecurityHardeningTest`, `ContentSecurityPolicyTest`, `EmailTwoFactorTest`, `UnitTwoFactorTest`, `AuditTrailTest`, `UnitAccessTest`, `ReverseEngineeringReviewTest`, `docs/SECURITY_AUDIT.md` |
| Privacy | NFR-16 to NFR-21 | `PrivacyTest`, `PurgeAccountsTest`, `AiAssistantTest` (retention), `docs/PRIVACY_RECORD.md` |
| Archiving and data migration | NFR-55, NFR-56 | `ServiceRecordAndDataTest`, `docs/DATA_MIGRATION.md` |
| Encryption | NFR-22 to NFR-27 | `FileEncryptionTest`, `MoveUploadsTest`, `AppKeyRotateTest`, `docs/DB_ENCRYPTION.md` (checked on a development server) |
| Availability, backup, recovery | NFR-28 to NFR-32 | `MonitorTest`, `DeployKitTest`, `SampleDataGuardTest`, `SeederGuardTest` |
| Performance (IV.F) | NFR-33 to NFR-38 | `PerformanceToolsTest`, `docs/PERFORMANCE.md` |
| Usability and accessibility | NFR-39 to NFR-43 | `tests/e2e/responsive.js`, `TrendsTest`, `InsightsTest` |
| Maintainability, portability, documentation | NFR-44 to NFR-49 | `AccessControlTest`, `DataDictionaryTest`, `SchemaReportTest`, `DeployKitTest` |
| AI safeguards | NFR-50 to NFR-54 | `InsightsTest`, `AiAssistantTest` |

---

## 8. Open items and decisions waiting on PCG

| Id | Item | Owner | Effect until decided |
|---|---|---|---|
| O-01 | Confirm the TOR V5 III.B titles of items 1.1, 1.2, 1.4, 1.5 and 1.8 and the placement of sections 3.1, 3.2, 3.4, 3.5 and 3.8 | PCG / project team | Traceability for those items is provisional |
| O-02 | PCG leave directive: types, limits, counting, accrual, carry-over, approvers | PCG | Defaults in `pcg.leave` and `LeaveTypes` |
| O-03 | Compulsory retirement age | PCG | No upcoming-retirement list (`PCG_RETIREMENT_AGE`) |
| O-04 | Promotion rules per rank (years in grade, required courses) | PCG | Placeholder years; training gaps only for configured ranks (`PCG_PROMOTION_RANKS`) |
| O-05 | NUP office hours, grace, work days; holiday list | PCG / CSC | Defaults in `pcg.attendance`; no holidays unless `PCG_LEAVE_HOLIDAYS` is set |
| O-06 | Functional-unit policy articles; verification of sources S1 to S8 | PCG | Every policy rule inactive; dependent steps refuse or record without checks |
| O-07 | PNPKI root and intermediate certificates, with fingerprints confirmed by a second channel; whether Hermes may reach DICT revocation lists; agency seal profile | DICT / server owner | No signer can be confirmed; revocation may read "not checked" |
| O-08 | HR-approved policy articles and FAQs for the assistant; whether to set up a PCG-hosted model | PCG HR | Policy questions go to HR; no model wording |
| O-09 | Retention periods and the purge schedule | DPO | Proposed values; purges manual |
| O-10 | SLA response and resolution targets | Contract | Proposed values in `pcg.support.sla` |
| O-11 | Performance, availability and recovery targets | PCG | Proposed in `docs/PERFORMANCE.md` |
| O-12 | Inbound links from asset, medical and dental systems | PCG system owners | Not built; HRMIS side is the read API |
| O-13 | Turning on database encryption at rest on the shared MariaDB (restart in a maintenance window) | Server owner | Tables not encrypted until done; files are encrypted |
| O-14 | Official registration approval chain per command; who may transfer between commands; roles that see restricted (medical) documents; final role split | PCG | One approval, never the author; transfers by organization-wide admins; matrix in `AdminPermissions` is a proposal |
| O-15 | MSSC and MARSLEC unit lists; other commands | PCG | MEPCOM data only |
| O-16 | Confirm the roles for `training_records.view` (proposed super_admin, hr_admin, auditor), `training_records.manage` (super_admin, hr_admin) and `support.manage` (super_admin) | PCG / project team | Proposed split in `AdminPermissions` |
| O-17 | Re-enlistment requirements and reminder days | PCG | Defaults in `pcg.reenlistment` |
| O-18 | Run against the real `pcg_core` data and compare the real schema with the inferred one | Owner | Verified on the development schema only |

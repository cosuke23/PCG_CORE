# HRMIS API for other PCG systems

TOR V5 1.11 asks the HRMIS to work with other PCG systems (asset management, medical,
dental and others). This read-only API lets those systems take personnel, organization
and position data from the HRMIS, so nobody has to type it twice. The full contract is
[`docs/api/openapi.yaml`](api/openapi.yaml) (OpenAPI 3); open it in any OpenAPI viewer.

## Rules

- **Read-only, with one exception.** No system can change HRMIS records through the API.
  Changes keep going through the HRMIS pages, with their reviews and audit. The exception is
  NUP attendance: a registered time clock may *send* punches (`attendance.write`, below), which
  only add raw punches; it cannot read anything or change any record.
- **One token per system.** A super admin creates it at *Admin console › Security › API clients*,
  with only the scopes the system needs, optionally one unit (and the units under it), fixed
  addresses and an expiry date. The token is shown once; the HRMIS keeps only its SHA-256.
  A token is revoked with a reason, never deleted.
- **Minimum data.** Never returned: birth date, email, contact number, addresses, documents,
  SOI details, leave reasons, disciplinary records.
- **Audited.** Every call, and every refused call, is in the audit log as `api: <system name>`
  (path and status, never the data returned).
- **Limited.** 120 requests a minute per token; a 429 answer says when to try again.
- **Private network.** The API is served on the same Tailscale address as the HRMIS. A system
  outside the tailnet cannot reach it unless the server owner publishes the site.

## Scopes and endpoints

| Scope | Endpoint | Returns |
|---|---|---|
| `org.read` | `GET /api/v1/org-units` | Units: code, name, type, parent code, active |
| `personnel.read` | `GET /api/v1/personnel` | Serial number, name, rank, classification, service status, current unit; filters `unit`, `status`, `classification`, `updated_since`, paging (`per_page` up to 200) |
| `personnel.read` | `GET /api/v1/personnel/{serial}` | The same plus assignment, promotion and position history and any separation |
| `positions.read` | `GET /api/v1/positions` | Positions from the table of organization with the current holder; filters `unit`, `show=all\|vacant\|filled` |
| `positions.read` | `GET /api/v1/complement` | Authorized, filled, vacant and actual strength per unit |
| `attendance.write` | `POST /api/v1/attendance/punches` | Adds time clock punches for enrolled NUP; only for the time clock that names this client (docs/NUP_ATTENDANCE.md). Returns accepted, duplicates and rejected lines |

## Example

```bash
curl -H "Authorization: Bearer pcgk_..." "https://<hrmis address>/api/v1/personnel?unit=MEPLEF&updated_since=2026-12-01"
```

To keep a copy in step, a system reads `/api/v1/personnel?updated_since=<date of its last run>`
page by page, then reads `/api/v1/personnel/{serial}` for the people it needs in detail.

## Errors

| Status | `error` | Meaning |
|---|---|---|
| 401 | `invalid_token` | Missing, unknown, expired or revoked token |
| 403 | `insufficient_scope` | The token does not have the scope of that endpoint |
| 403 | `address_not_allowed` | The token is limited to other addresses |
| 404 | | Unknown serial number or unit, or outside the token's unit |
| 422 | `unknown_device` | (attendance) No active time clock with that code is set to this client |
| 422 | | A parameter is not valid (`errors` lists them) |
| 429 | | Too many requests; wait the seconds in `Retry-After` |

## Not yet

Links that **send** data from the asset, medical and dental systems into the HRMIS need those
systems' own interfaces and an agreement on which system owns which data. They are planned
once the systems and their owners are known; the API above is the HRMIS side.

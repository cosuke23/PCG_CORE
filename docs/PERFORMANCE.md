# Performance targets and measurements

TOR V5 IV.F asks the provider to **propose measurable targets** for page
loading, database transactions, report generation, concurrent users,
availability, backup and recovery, and scalability, **for PCG approval**. This
page proposes them, gives the measurements behind them, and lists the tools to
measure them again (on the staging copy before each large release).

Status: **proposed, waiting for PCG approval.** Nothing here is a PCG-issued number.

## Proposed targets

| Area | Proposed target | Measured (2026-12-07) | Meets? |
|---|---|---|---|
| Page loading | Everyday pages (personnel list and record, positions, separations, member pages, sign-in) answer within **1 s** for one user and **2 s at the 95th percentile with 25 users at once** | 3,000 personnel: 14–56 ms for one user; p95 0.3–1.5 s with 25 at once | Yes |
| Heavy overview pages | Registrations dashboard, HRMIS overview, readiness, promotion eligibility within **3 s** for one user at MEPCOM size | 3,000: 0.2–0.5 s (eligibility after today's fix, about 0.5 s of work) | Yes |
| Database transactions | A typical save (insert, update, read back) within **50 ms at p95** | p95 1.3 ms (30,000) and 1.0 ms (3,000); about 1,000 a second | Yes |
| Report generation | Roster page and CSV within **5 s** at MEPCOM size, **15 s** at PCG size (30,000) | 0.3 s (3,000); 4.2 s (30,000) | Yes |
| Concurrent users | **25 users working at the same moment** (requests in flight together; far more people can be signed in, since most are reading, not waiting on the server) with **no errors** | 0 errors on every page at 25 at once, apart from the intended rate limits (below) | Yes |
| Availability | **99.5 % a month** (about 3.6 hours down), measured from `/health` | `pcg:monitor --alert` checks every hour and emails the super admins on failure; uptime is counted from its log | To be counted from the first month live |
| Backup and recovery | Recovery point **24 hours** (nightly backup, off-site copy); recovery time **4 hours** to restore the database and files on the same server | Nightly backup, `pcg:backup-verify` weekly, monthly restore drill (`deploy/offsite/README.md`) records its own time in `restore-drill-last.json` | Recovery time to be confirmed by the first drill |
| Scalability | Works with **30,000 personnel** (whole-PCG size) and 200,000 audit entries without a page timing out | Every page answers; slowest single requests 4–6 s (see "Heavy at PCG size") | Yes, with the remediation list for full PCG roll-out |

## How it was measured

- **Server:** the development container (4 vCPU), `php artisan serve` with
  `PHP_CLI_SERVER_WORKERS=4` (the same 4 PHP workers as the Hermes pool) and
  MariaDB 10.11. Hermes uses nginx with PHP-FPM and opcache, which is usually
  faster, so treat these numbers as a floor. Measure again on staging.
- **Data:** `pcg:perf-seed` (sample data, `_dev` and `_staging` databases only)
  adds people with two assignments, a promotion and an account each, plus audit
  entries. Two databases: **3,000 personnel / 50,000 audit entries** (MEPCOM
  size) and **30,000 / 200,000** (PCG size).
- **Tools** (read-only on the site; safe to point at staging):

```bash
node tools/perf/run.js --base http://127.0.0.1:8125 --dev-login --levels 1,10,25 --requests 30
PERF_ADMIN_COOKIE=... PERF_API_TOKEN=... node tools/perf/run.js --base https://staging-address --json out.json
php artisan pcg:perf-db --transactions=500 --reads=50   # writes only to a temporary table
php artisan pcg:perf-seed --personnel=3000 --audit=50000   # sample data, _dev / _staging only
```

`--dev-login` signs in as the sample super admin and works only against a local
address. On staging, pass a signed-in admin session cookie (`PERF_ADMIN_COOKIE`)
and an API token with all three scopes (`PERF_API_TOKEN`, from `/admin/api-clients`).

## Load test at MEPCOM size (3,000 personnel)

30 requests per page and level. p50 / p95 in milliseconds.

| Page | 1 user | 10 at once | 25 at once | Requests/s |
|---|---:|---:|---:|---:|
| Landing page | 14 / 22 | 140 / 146 | 190 / 319 | 79 |
| Member sign-in page | 15 / 28 | 174 / 187 | 277 / 441 | 56 |
| Personnel list | 54 / 65 | 567 / 603 | 910 / 1,503 | 17 |
| Positions and complement | 56 / 68 | 480 / 540 | 739 / 1,288 | 20 |
| Separations and attrition | 28 / 39 | 278 / 309 | 474 / 801 | 31 |
| API: personnel (100 a page) | 50 / 56 | 396 / 431 | 619 / 1,043 | 24 |
| Registrations dashboard | 230 / 274 | 2,104 / 2,396 | 2,849 / 4,856 | 5 |
| Readiness | 195 / 241 | 1,926 / 2,017 | 3,031 / 5,145 | 5 |
| Report: roster (page / CSV) | 294 / 386 | 2,927 / 3,082 | 4,424 / 7,200 | 3.5 |
| HRMIS overview | 336 / 440 | 3,659 / 3,885 | 5,203 / 9,459 | 2.7 |
| Promotion eligibility (before the fix) | 1,367 / 1,730 | 14,320 / 15,605 | 19,497 / 31,971 | 0.7 |
| Report: training gaps (before the fix) | 1,155 / 1,281 | 12,123 / 12,711 | 17,444 / 29,481 | 0.9 |

With 4 workers, 25 people asking at the same instant queue behind each other,
so times at 25 are roughly the one-user time × 25 ÷ 4. Everyday pages stay
under 2 s at p95. The heavy overview pages are fine for one person and slow
only when many open them at the same moment, which is rare: they are
management pages.

**Errors in the run were the rate limits working, not failures:** `/health`
allows 60 requests a minute per address and the API 120 a minute per token, so
the later levels got `429 Too Many Requests` as designed.

### Database (pcg:perf-db)

| Operation | 3,000: p50 / p95 ms | 30,000: p50 / p95 ms |
|---|---:|---:|
| Write transaction (insert, update, read back) | 0.9 / 1.0 (about 1,065/s) | 1.0 / 1.3 (about 990/s) |
| Personnel list query (25 with rank and unit) | 8.9 | 13.8 |
| Strength by unit (all active) | 4.8 | 68 |
| Manpower complement | 14 | 76 |
| Audit log latest 50; account by serial | about 0.2 | about 0.2 |

## Found and fixed while measuring

1. **Personnel searches by unit grew with the square of the record count.**
   `whereHas('currentAssignment')` (a `latestOfMany` relation) makes Laravel
   build a grouped subquery for every person. At 30,000 personnel the personnel
   list took more than 71 s and one count query ran for 812 s. Filters now use
   `Personnel::openAssignment` (the assignment with no end date; a person has at
   most one), in OrgScope, the personnel list, reports, the HRMIS overview and the
   API. Personnel list at 30,000: **119 ms**. Rule: use `openAssignment` in
   `whereHas` / `whereDoesntHave`; keep `currentAssignment` for loading and display.
   `PerformanceToolsTest` checks both return the same people.
2. **Promotion eligibility** worked out the next rank and the rule once per
   person and sorted with a slow multi-key sort: now once per rank and a single
   `usort`. 3,000 people: 1.1 s → 0.53 s; 30,000: 15 s page → about 6 s of work.
   The training gaps report uses the same code and gains the same.
3. **Promotion eligibility page size:** the page now lists at most 500 rows (with
   a note to narrow by unit or state; the CSV still has everyone). At 30,000 it
   was a 21 MB page.

## Heavy at PCG size (30,000), remediation before a whole-PCG roll-out

Single requests at 30,000 personnel after the fixes above:

| Page | Time | Size | Remediation |
|---|---:|---:|---|
| Personnel list / positions / separations | 0.04–0.13 s | small | none |
| Readiness | 2.5 s | | cache the per-unit counts for a few minutes |
| Roster report / CSV | 4.1 / 4.2 s | 2.1 MB CSV | page the on-screen report; the CSV is fine |
| HRMIS overview | 4.6 s | 7.3 MB | by design it sends every row (in scope) for the in-browser filters; at PCG size switch to server-side filtering |
| Registrations dashboard | 2.2 s | 46 MB | lists every account: page it and search on the server (the biggest remaining item) |
| Promotion eligibility / training gaps | about 6 s | | cache the computed rows per scope for the day |

At MEPCOM size (3,000) none of these is needed.

## Scalability limits today

- PHP-FPM pool: 4 workers (`deploy/php-fpm`), so 4 requests run at once; more queue.
  Raising it is a pool setting, limited by server memory (each worker holds its own copy of PHP).
- Database user: 20 connections (live), 10 (staging).
- Upload size and rate limits: `deploy/nginx`, `RouteServiceProvider`.
- One server: no load balancer. Availability depends on Hermes; the off-site
  backup and restore drill cover recovery, not failover.

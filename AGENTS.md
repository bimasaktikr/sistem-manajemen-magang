<!-- antislop:start -->

## antislop

For UI, copy, people, mobile layout, or code comments work, read these installed skill files directly (use these paths even if a same-named global skill exists):

- Core filter, always on: `antislop`: `.agents/skills/antislop/SKILL.md`
- UI / visual: `antislop-ui`: `.agents/skills/antislop-ui/SKILL.md`
- Copy & text: `antislop-copywriting`: `.agents/skills/antislop-copywriting/SKILL.md`
- People: `antislop-human`: `.agents/skills/antislop-human/SKILL.md`
- Mobile / responsive: `antislop-layoutmobile`: `.agents/skills/antislop-layoutmobile/SKILL.md`
- Code comments: `antislop-code`: `.agents/skills/antislop-code/SKILL.md`
  Before starting, follow the core's "Two Usage Modes" section in strict order: explicit session instruction first, then global preference, then ask. A session instruction always wins. For a resolved mode, say `antislop active: <mode> (session override).` or `antislop active: <mode> (global preference).` once before presenting findings or making edits, using the actual mode and source. Acknowledging the user's request without naming the source does not replace this notice.
  Only an explicit choice of antislop during or after selects a session mode. A request to review, audit, or avoid file edits does not select a mode; read the global preference in that case. Another skill's mode does not select antislop's mode.
  If the mode is unresolved, ask during/after and end the response; wait for the answer before any UI review, planning, or concept. For read-only tasks, put the active-mode notice only at the start of the final answer, never in progress messages. For editing tasks, announce before the first edit and omit it from the final answer.
  To update antislop later: `npx antislop-ai --update`, or run `npx antislop-ai` and pick Overwrite them.

<!-- antislop:end -->

# AGENTS.md

Guidance for AI coding agents working on this repository. Read this fully before making changes or running any load test.

## Project overview

A Laravel web application for managing student internships. Main features:

- Registration (students, supervisors)
- Student monitoring (supervisor/admin views)
- Student attendance (daily check-in/out)
- Student daily reports (text, possibly file uploads)
- Admin dashboards, lists, filters, and exports

This repo also contains a **stress/load testing suite** (k6) under `tests/load/`. Your work here is usually one of: writing or fixing k6 scripts, seeding test data, interpreting results, or fixing performance bottlenecks in the Laravel code.

- **Stack:** PHP `^8.1` (attendance photo compression requires the GD extension), Laravel `^10.10`, MySQL or PostgreSQL (`.env.example` defaults to MySQL; `docker-compose.yml` uses PostgreSQL 16), cache/session `file` and queue `sync` locally (use Redis on staging), Maatwebsite Excel exports, Docker Compose or shared-hosting deployment.

## Hard safety rules

1. **NEVER run load tests against production.** Only run against local or the staging URL in `.env.loadtest`.
2. **Confirm the target URL** before running any test. If `BASE_URL` is unset or looks like a production domain, stop and ask.
3. **Never commit real credentials, tokens, or real student data.** Test accounts use fake data only.
4. **Never run `migrate:fresh`, `db:wipe`, or seeders against a database that is not explicitly a staging/test database.** Check `DB_DATABASE` and `DB_HOST` first.
5. Do not disable security features (CSRF, auth, validation) in application code just to make a test pass. Handle them in the test script instead.

## Repository layout

```
app/                    Laravel application code
database/seeders/       Includes LoadTestSeeder (creates test users and bulk data)
tests/load/
  ├── README.md         Safety, seeding, and scenario commands
  ├── config.js         Shared options, thresholds, BASE_URL handling
  ├── helpers.js        Login, CSRF extraction, shared utilities
  ├── run.sh            Sources .env.loadtest and invokes k6
  ├── scenarios/
  │   ├── login.js
  │   ├── attendance.js
  │   ├── daily-report.js
  │   ├── dashboard.js
  │   └── registration.js
  └── results/          Output files (gitignored)
```

Adjust this to match the actual structure if it differs.

## Tooling

- **k6** is the primary load testing tool (`k6 run <script>`).
- **Laravel Pulse / Telescope** may be used on staging for diagnosing slow queries. Never enable Telescope in production.
- Optional: `hey` or `wrk` for quick single-endpoint checks.

## Staging environment requirements

The staging environment must mirror production for results to mean anything:

```
APP_ENV=production
APP_DEBUG=false
MAIL_MAILER=log
CACHE_DRIVER=redis     # Laravel 10 uses CACHE_DRIVER; match production
SESSION_DRIVER=redis   # match production
QUEUE_CONNECTION=redis # match production
```

Before testing, run:

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
```

Also confirm OPcache is enabled. Rate limiting (`throttle` middleware) should be raised or disabled on staging only, via environment config, not by editing production code paths.

## Test data

- Seed with `LOAD_TEST_SEED_CONFIRM=true php artisan db:seed --class=LoadTestSeeder --force` (staging only; `--force` is needed because staging uses `APP_ENV=production`). `LoadTestSeeder` refuses to run against `APP_ENV=production` or a database name containing `prod` without that explicit confirmation. Counts and history days can be overridden with `LOAD_TEST_STUDENTS`, `LOAD_TEST_HISTORY_DAYS`, `LOAD_TEST_PEGAWAI`, and `LOAD_TEST_ADMINS`; keep the JS counts in sync.
- Target realistic volume: thousands of students, tens of thousands of attendance rows, tens of thousands of daily reports.
- Create **one account per virtual user** (e.g. `student1@test.com` … `studentN@test.com`, password `password`). Shared accounts cause session conflicts and skew results.
- Include a handful of supervisor and admin accounts for dashboard tests.

## Test scenarios

Model real traffic, not random hits:

| Scenario       | What it simulates                                                     | Priority |
| -------------- | --------------------------------------------------------------------- | -------- |
| `attendance`   | Many students checking in at the same time each morning (write burst) | High     |
| `daily-report` | End-of-day report submissions, possibly with uploads                  | High     |
| `dashboard`    | Supervisor/admin heavy reads: monitoring lists, filters, exports      | High     |
| `login`        | Everyone logging in at once                                           | Medium   |
| `registration` | Sign-up spike during the registration period                          | Medium   |

Test types to run: **load** (expected traffic), **stress** (ramp until failure), **spike** (sudden jump), **soak** (moderate load for hours).

## Writing k6 scripts

- Laravel requires a CSRF token: GET the form page, extract `input[name=_token]`, send it with the POST.
- k6 keeps cookies per virtual user automatically. Do not manually manage session cookies unless needed.
- Use `__VU` to pick a unique test account per virtual user.
- Use `check()` for functional assertions and `thresholds` for pass/fail criteria.
- Add `sleep()` between actions to simulate realistic think time.
- Read the base URL from an environment variable: `const BASE = __ENV.BASE_URL;`. Never hardcode it.
- Keep scenarios small and focused. Compose them in `config.js` when a mixed workload is needed.

### Default thresholds

```javascript
thresholds: {
  http_req_duration: ['p(95)<1000'],  // 95% of requests under 1s
  http_req_failed: ['rate<0.01'],     // under 1% errors
}
```

Tighten or relax these per scenario, and document why in a comment.

## Commands

```bash
# Run one scenario against staging
BASE_URL=https://staging.example.com k6 run tests/load/scenarios/attendance.js

# Save results for comparison
k6 run --out json=tests/load/results/attendance-$(date +%F).json tests/load/scenarios/attendance.js

# Seed staging data
php artisan db:seed --class=LoadTestSeeder

# Clear and rebuild caches
php artisan optimize:clear && php artisan optimize
```

## What to monitor during a test

- k6: p95/p99 latency, error rate, requests per second
- Database: CPU, slow query log, active connections
- PHP-FPM: worker exhaustion (symptoms: 502/504 errors under load)
- Queue backlog (if emails or reports are queued)
- App server CPU and RAM

## Performance fixing guidelines

When a test reveals a bottleneck, fix **one thing at a time** and re-run the same test to measure the effect. Common fixes for this app:

- **N+1 queries**: use `with()` eager loading; use `Model::preventLazyLoading()` in non-production to catch them.
- **Missing indexes**: check columns like `student_id`, `date`, `status`, and foreign keys on attendance and report tables.
- **Heavy dashboards/exports**: paginate, cache results, or move to queued jobs.
- **Drivers**: move sessions and cache off `file`/`database` to Redis.
- **Server limits**: review PHP-FPM `pm.max_children` and database `max_connections`.
- **Unbounded queries**: avoid `->get()` on large tables; use `chunk()`, `cursor()`, or pagination.

Do not make speculative optimizations. Base every change on measured results, and record before/after numbers in the PR description.

## Code conventions

- Follow PSR-12 and the existing project style. Run `./vendor/bin/pint` before committing.
- Run `php artisan test` (or `./vendor/bin/pest`) and make sure existing tests pass before and after changes.
- Database changes go through migrations, never manual edits.
- Keep load-test code in `tests/load/` and out of `app/`.

## Reporting results

When summarizing a test run, include:

1. Scenario, target environment, and date
2. Load profile (virtual users, duration, stages)
3. p95/p99 latency, error rate, throughput
4. Observed bottleneck(s) and evidence (slow query, exhausted workers, etc.)
5. Recommended fix, and results after the fix if applied

Be explicit about uncertainty. If results are noisy or the staging setup differs from production, say so.

## When to ask the human

- The target URL or database is unclear or could be production
- A test would send real emails, SMS, or payments
- A fix requires schema changes on existing data
- Results look implausible (e.g. zero errors at extreme load), which often means a broken script or caching in front of the app

# AGENTS.md (Testing)

Guidance for AI coding agents writing and maintaining automated tests (unit and feature) in this repository. Place this file at `tests/AGENTS.md`. It complements the root `AGENTS.md`, and where the two conflict, this file wins for anything under `tests/`.

Load/stress tests (k6) live in `tests/load/` and are covered by the root `AGENTS.md`. This file is about correctness tests only.

## Project context

A Laravel internship management app (Indonesian UI, timezone WIB / `Asia/Jakarta`). Core features:

- Registration and login (roles: `calon_peserta`, `siswa`, `pegawai`, `admin`; role-based redirects, e.g. students land on `/siswa/absen`)
- Internship applications/registration portal (`/pendaftaran`): participant profile/CV, quota checks, group members, cancellation, resignation (`undur diri`), reschedule acceptance/rejection
- Student attendance: check-in/check-out within building radius, WFH mode, `izin` leave requests, attendance history/photo
- Student daily reports (**Logbook**): create/edit within H/H+1, optional file evidence, supervisor approval/rejection
- Student monthly progress reports: monthly PDF upload, supervisor approve/reject/request revision
- Certificates: staff issue after all internship months' progress is approved; owner/staff/admin view
- Monitoring for `pegawai` (supervisors, scoped to their division) and `admin`: lists, date/range/month filters, activity log, Excel attendance export
- Admin management: users, buildings, divisions/quotas, leave types, late threshold (`jam_telat`), logbook review toggle, application approval/rejection/reschedule/resignation/termination, internship period updates

**Actual stack:** PHP `^8.1` (tested in the project dev shell with PHP 8.3; GD required for attendance photo tests), Laravel `^10.10`, **PHPUnit 10** (Pest is not installed; tests are PHPUnit classes using `test_*` methods and `@dataProvider`), **PostgreSQL** test database `magangbps_test` configured in `phpunit.xml` (`RefreshDatabase` per test class). Controllers live at `app/Http/Controllers/`; domain logic on models in `app/Models/` (`Attendance`, `Logbook`, `StudentProfile`, `StudentMonthlyProgress`, `InternshipApplication`, `Division`, etc.).

## Philosophy

- **Test behavior that matters, not every line.** Do not chase 100% coverage. Coverage is a guide for finding gaps, not a goal.
- **Prefer feature tests** (HTTP requests against a real test database) for controllers, form requests, policies, and middleware. Use **unit tests** only for pure logic (e.g. attendance percentage, late/on-time calculation, report formatting).
- **Every bug fix gets a regression test.** Write the failing test first, then fix the code.
- A test must be able to fail. If you can't explain what bug it would catch, don't write it.

## Safety rules

1. Tests run against a **dedicated test database**, never development, staging, or production. Verify `DB_DATABASE` in `.env.testing` (or `phpunit.xml`) before running.
2. Use `RefreshDatabase` (or `LazilyRefreshDatabase`). Never use `migrate:fresh` against a non-test database.
3. Fake external effects: `Mail::fake()`, `Notification::fake()`, `Queue::fake()`, `Storage::fake('public')`. Tests must never send real emails or write real files.
4. No real student data in factories or fixtures. Use fake data only.
5. Do not edit application code just to make a test pass. If the test exposes a real bug, report it (and fix it in a separate, clearly described change).

## Commands

```bash
php artisan test                       # run everything
php artisan test --filter=Attendance   # run matching tests
php artisan test tests/Feature/Attendance  # run a directory
php artisan test --parallel            # faster on larger suites
php artisan test --coverage            # find untested code (needs Xdebug/PCOV)
./vendor/bin/pint                      # format code before committing
```

Run the full suite before and after your changes. Do not leave the suite red.

## Layout and naming

```
tests/
├── Feature/
│   ├── Auth/            login, registration, logout, role redirects, activity log
│   ├── Attendance/      check-in, check-out, radius/WFH, izin, riwayat, photos
│   ├── Logbook/         daily report create/edit/approve/reject/export
│   ├── Progress/        monthly progress upload/download/approve + certificate
│   ├── Monitoring/      supervisor/admin dashboards, filters, exports, activity log
│   ├── Portal/          internship application, quota/user checks, undur diri, reschedule
│   ├── Certificate/     certificate issue/view authorization
│   ├── Admin/           user/building/division/leave-type/setting mgmt, approvals, WFH
│   └── Authorization/   cross-role and cross-user access checks
├── Unit/                pure logic + model accessors/helpers (DB allowed by existing RefreshDatabase use)
├── TestCase.php         freezes clock at 2026-06-15 08:00 Asia/Jakarta, fakes public storage, fakeAttendancePhoto()
├── CreatesApplication.php  refuses to run unless APP_ENV=testing and DB name contains "test"
└── load/                k6 load tests (separate, see root AGENTS.md)
```

- **PHPUnit style, not Pest:** class per file, `test_*` method names, `@dataProvider` for input matrices. Do not use `it()`/`expect()`.
- Name tests by behavior: `test_rejects_a_second_check_in_on_the_same_day`, not `testCheckIn2`.
- One behavior per test. Keep the arrange / act / assert structure obvious.
- Use factories with named states (`User::factory()->siswa()`, `->pegawai()`, `->admin()`, `->calonPeserta()`; `StudentProfile::factory()->active()`, `Attendance::factory()->late()`, `Logbook::factory()->approved()`, etc.). Add states instead of hand-building models repeatedly.
- Test roles: `calon_peserta` (applicant), `siswa` (student), `pegawai` (supervisor/staff), `admin`. Role middleware redirects unauthorized roles (302) rather than returning 403; validate both redirect/status and unchanged DB state.

## Priority areas (write these first)

### 1. Authorization (highest risk)

- A student cannot view, edit, or delete another student's attendance or reports.
- A student cannot access supervisor or admin routes (expect 403).
- A supervisor only sees students assigned to them.
- Guests are redirected to login on every protected route.
- Test both the HTTP status and that no data changed.

### 2. Attendance

- Check-in succeeds once per day; a second check-in is rejected.
- Check-in outside the allowed time window.
- Check-out before check-in is rejected.
- Late vs on-time status at the boundary minute.
- User with no active internship / not yet approved.
- Midnight and timezone boundaries (use `Carbon::setTestNow()` with `Asia/Jakarta`).

### 3. Daily reports

- Required fields and max lengths (validation errors, using `assertSessionHasErrors` or `assertJsonValidationErrors`).
- File type and size limits for uploads (use `UploadedFile::fake()`).
- One report per day, if that is the rule.
- Editing after the deadline or after approval.

### 4. Registration and login

- Duplicate email, weak password, missing fields, password confirmation mismatch.
- Wrong credentials, throttling behavior.
- Correct redirect per role after login.
- Logout invalidates the session.

### 5. Monitoring and dashboards

- Filters (date range, status, student) return exactly the expected rows.
- Empty states do not crash.
- Pagination limits and ordering.
- Export contents (headers, row count) for a known dataset.

### 6. Edge cases

- Null and empty values, soft-deleted records, very long strings, special characters (including non-ASCII names).
- Deleted or deactivated users.

## Test-writing conventions

- **Time:** never depend on the real clock. Freeze it with `$this->travelTo(...)` or `Carbon::setTestNow(...)` and reset afterward.
- **Assertions:** assert on outcomes (database state, response, dispatched jobs), not on implementation details like which private method ran.
  - Prefer `assertDatabaseHas`, `assertDatabaseMissing`, `assertDatabaseCount`.
  - Check status codes explicitly (`assertForbidden`, `assertRedirect`, `assertUnprocessable`), not just "not 500".
- **Many inputs, one test:** use PHPUnit data providers (`@dataProvider` / `#[DataProvider]`) for invalid-input matrices.
- **Isolation:** tests must not depend on order or on data from another test.
- **Query counts:** for key list pages, assert a sane query count (e.g. with `DB::enableQueryLog()`) to catch N+1 regressions early.
- **No sleeping, no network calls, no randomness** without a fixed seed.
- **Time/date casts:** the app casts dates as Carbon dates; on PostgreSQL the DB stores `YYYY-MM-DD 00:00:00`. Compare via `->toDateString()`. Tests freeze time with `Carbon::setTestNow(2026-06-15 08:00 Asia/Jakarta)` in `tests/TestCase.php`.
- **Uploads:** use `UploadedFile::fake()->create(...)` / `UploadedFile::fake()->image(...)` with `Storage::fake('public')`; never write real files. The public disk is faked globally in `TestCase`.
- **JSON vs form requests:** many validation branches return JSON 422 only when `$request->ajax() || $request->wantsJson()`; otherwise they redirect back with session errors. Use `postJson`/`getJson` or `*Json` assertions for JSON endpoints and `post`/`from(...)->assertSessionHasErrors()` for form behavior.
- **Logging side effects:** controllers write `log_activities` via `App\Helpers\LogHelper` (`success`/`fail`/`invalid`). Assert these when testing audit behavior.

### Example (PHPUnit, matching this repo)

```php
public function test_rejects_a_second_check_in_on_the_same_day(): void
{
    $student = StudentProfile::factory()->active()->create();

    $this->actingAs($student->user)->post('/siswa/absen-masuk', $payload)
        ->assertRedirect(route('siswa.absen.form'))
        ->assertSessionHas('success');

    $this->travelTo(Carbon::create(2026, 6, 15, 8, 30, 0, 'Asia/Jakarta'));
    $this->actingAs($student->user)->from('/siswa/absen')->post('/siswa/absen-masuk', $payload)
        ->assertSessionHas('error');

    $this->assertDatabaseCount('attendances', 1);
    $this->assertDatabaseHas('attendances', [
        'student_id' => $student->id,
        'check_in_time' => '08:00:00',
    ]);
}

public function test_blocks_a_student_from_downloading_another_students_progress(): void
{
    [$a, $b] = StudentProfile::factory()->count(2)->create();
    $progress = StudentMonthlyProgress::factory()->for($b, 'student')->create();

    $this->actingAs($a->user)
        ->get("/siswa/progres/{$progress->id}/download")
        ->assertForbidden();
}
```

Routes, models, and factory states above reflect the current codebase; read the real routes (`php artisan route:list`) and controllers before writing tests.

## Workflow for an agent

1. Read the relevant controller, form request, policy, model, and routes first. Do not guess field names or routes.
2. List the behaviors and edge cases to cover, in priority order above.
3. Write the tests, run them, and confirm they pass.
4. For new tests of existing behavior, sanity-check that a test can fail (temporarily break the logic, or assert the opposite, and see it go red).
5. If a test reveals a real bug, stop and report it with the failing test, expected vs actual behavior, and a suggested fix. Do not silently change business rules.
6. Run `./vendor/bin/pint` and the full suite before finishing.

## Reporting

When finishing a testing task, summarize:

1. What was covered (features and edge cases) and where the tests live
2. Test run result (pass/fail counts)
3. Bugs or suspicious behavior found
4. Known gaps and what to test next

State uncertainty plainly. If a business rule is unclear (e.g. the allowed check-in window or the report deadline), ask rather than assume.

## When to ask the human

- A business rule is ambiguous or undocumented (time windows, deadlines, who may edit what)
- A test would require changing production code or a migration
- The test database configuration is unclear
- A flaky test appears (investigate the cause; do not just add retries or sleeps)

# Latest AGENTS.md

Guidance for AI coding agents working in this repository.

## Project Purpose

This project demonstrates the **secure handling of sensitive credentials in Docker Compose**. The core rule: **never pass secrets through environment variables** — use Docker Compose's `secrets` mechanism (file-mounted to `/run/secrets/<name>`) instead.

## Non-Negotiable Security Rules

1. **Never put real credentials in `docker-compose.yml`**, `environment:` blocks, `Dockerfile` `ENV`/`ARG` instructions, or committed `.env` files.
2. **Never use `environment:` to pass passwords, API keys, tokens, or private keys.** These are visible via `docker inspect` and `docker compose config`.
3. **All sensitive values MUST go through `secrets:`** and be consumed via the `*_FILE` environment variable convention (e.g. `POSTGRES_PASSWORD_FILE`) or by reading `/run/secrets/<name>` in the container entrypoint.
4. **Secret source files must be git-ignored.** The `secrets/` directory (or wherever plaintext secret files live) must be in `.gitignore`.
5. **Set file permissions on secret files to `600`** (`chmod 600`). Never `644` or world-readable.
6. **Do not log secrets.** No `echo`, `printenv`, or debug output that could reveal `/run/secrets/*` contents.
7. **No `docker compose config` output in CI logs** if it could render secret values — though with `secrets:` the values are not rendered, still avoid dumping full config unnecessarily.

## Canonical Pattern

### Directory layout

```
.
├── docker-compose.yml
├── .gitignore              # must ignore secrets/
├── secrets/                # git-ignored, chmod 700
│   └── db_password.txt     # chmod 600, no trailing newline
└── ...
```

### `docker-compose.yml` template

```yaml
services:
  db:
    image: postgres:16
    environment:
      # ONLY the file path — never the secret value itself
      POSTGRES_PASSWORD_FILE: /run/secrets/db_password
    secrets:
      - db_password

secrets:
  db_password:
    file: ./secrets/db_password.txt
```

### `.gitignore` requirement

```
secrets/
.env
.env.*
!.env.example
```

If an `.env.example` exists, it must contain only placeholder values and variable names, never real secrets.

## Creating Secret Files

```bash
mkdir -p secrets && chmod 700 secrets
printf '%s' 'your_strong_password' > secrets/db_password.txt   # no trailing newline
chmod 600 secrets/db_password.txt
```

Use `printf '%s'` (not `echo`) to avoid a trailing newline corrupting passwords.

## Consuming Secrets in Containers

- **Preferred:** official images that support `*_FILE` env vars (`postgres`, `mysql`, `mariadb`, `wordpress`, etc.). Pass `FOO_FILE=/run/secrets/foo`.
- **Custom images:** read `/run/secrets/<name>` in the entrypoint, e.g.:
  ```bash
  export DB_PASSWORD="$(cat /run/secrets/db_password)"
  ```
  Prefer not to re-export into the environment when avoidable; pass via CLI flags or config files instead.

## When Editing This Repo

- Adding a new service that needs a credential? Add a corresponding entry under top-level `secrets:` and mount it; do **not** add a password to `environment:`.
- Reviewing a diff: reject any change that introduces a plaintext secret into a tracked file, `environment:`, or `Dockerfile`.
- Adding documentation: never include real secret values in examples — use placeholders like `<your_password>`.
- Do not "fix" the `_FILE` pattern by switching back to direct environment variables. That is a regression, not an improvement.

## What NOT to Do

| ❌ Do not | ✅ Do instead |
|---|---|
| `environment: { DB_PASSWORD: hunter2 }` | `environment: { DB_PASSWORD_FILE: /run/secrets/db_password }` + `secrets:` |
| Commit `.env` with real values | Git-ignore `.env`; ship `.env.example` with placeholders |
| `chmod 644 secrets/db_password.txt` | `chmod 600 secrets/db_password.txt` |
| `echo "pass" > file` | `printf '%s' "pass" > file` (no newline) |
| Log `cat /run/secrets/*` | Keep secrets out of logs entirely |
| Use Swarm-only `external: true` secrets locally | Use the `file:` driver for local Compose |

## Limitations to Acknowledge

- Docker Compose `secrets` (non-Swarm) mount files into `/run/secrets/` but **do not encrypt at rest** — the host file is the trust boundary. Protect it with filesystem permissions and `.gitignore`.
- Anyone with access to the Docker daemon can exec into a container and read `/run/secrets/*`. Secret isolation requires Swarm/Kubernetes secret managers or external vaults.
- For multi-host or production deployments, consider external secret stores (Vault, AWS Secrets Manager, SOPS) to populate the secret files at deploy time.

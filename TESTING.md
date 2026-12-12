# Testing

This document says what was tested, how, with what result, how to run the tests yourself, and what has **not** been tested.

## Summary of the last full run

**510 automated checks: 509 passed, 0 failed, 1 skipped.**

| Suite | Checks | Passed | Failed | Skipped |
|---|---|---|---|---|
| Main suite (fixture data, controlled clock) | 336 | 336 | 0 | 0 |
| Demo-data verification (the shipped `test_data.sql`) | 70 | 70 | 0 | 0 |
| First-run setup page (empty database) | 46 | 46 | 0 | 0 |
| Apache 2.4 + mod_php | 27 | 27 | 0 | 0 |
| JavaScript behaviour (jsdom) | 31 | 30 | 0 | 1 |

The run was made from a freshly extracted copy of the release ZIP, following the README setup (`config.example.php` copied to `config.php`, `npm install` in `tests/js`).

The one skipped check is the real mobile viewport (sidebar collapsing below 992 px, touch layout). The test tool used here (jsdom) has no layout engine, so this needs a real browser or phone.

## Test environment (what was actually used)

- Linux (Ubuntu 24.04), PHP 8.3.6, MariaDB 10.11.14, Node.js 22, Python 3.12
- PHP's built-in server with 8 workers and a controlled clock (Mon 7 Dec 2026, 08:00 Asia/Manila) via `faketime`
- Apache 2.4 with mod_php 8.3 for the Apache suite

## What is covered

| Area | Examples |
|---|---|
| Authentication and sessions | wrong/unknown credentials, CSRF on login, session ID regeneration, HttpOnly/SameSite, idle timeout, login throttling, forced password change, logout via POST |
| Permissions | student/supervisor/admin access matrix for every page and write, supervisor isolation, admin cannot enter or review attendance, note read-only access |
| Attendance rules | time/break validation, future and invalid dates, net-hour calculations, edge cases, one record per student per date, absence rules |
| Review workflow | submit, approve, return (remarks required), resubmit, locking of submitted/approved entries, stale-state checks |
| Goals and progress | goal validation, completion state and completion date, boundary cases (equal to and just above the goal) |
| Weekly summaries | Monday-Sunday weeks, weekly vs overall totals, previous/next week |
| Notes and calendar | multiple notes per date, edit/delete own notes only, XSS escaping, calendar tags |
| Notifications | each in-app event, absence submissions, mark as read, internal-links-only |
| Reports and CSV | approved-only records, role scope, filters, pagination, UTF-8 BOM, formula-injection protection, export logging |
| Dashboards | admin panels (needs attention, workload, progress, recent activity), supervisor panels (progress, weekly hours, needs attention) |
| Activity log | admin-only access, action/user/date filters, pagination, injection and XSS attempts |
| Accounts | create, edit, assign supervisor, reset password, deactivate/reactivate, safeguards |
| First-run setup | only with zero accounts, validation, CSRF, locked afterwards, 10 simultaneous requests create exactly one admin, missing database/tables messages |
| Concurrency | simultaneous approve/return, duplicate creates, double submit, delete-vs-approve |
| Security | SQL injection and XSS attempts, security headers, HTTPS cookie flags, errors hidden from visitors |
| Apache | `.htaccess` blocks `config/`, `includes/`, `database/` (403), public assets served, end-to-end workflow |
| JavaScript | Present/Absent toggle, confirmation dialogs, role toggle on the account form, mobile menu open/close |
| Demo data | integrity checks and a full approve/return/resubmit workflow on the shipped `test_data.sql` |

Mutation checks were done on the code before packaging to prove the concurrency tests can fail: removing the row lock in `review.php` made two checks fail, and removing the setup lock made two checks fail (five admins were created). The code was restored afterwards. These checks were not repeated on the packaged files; the locking code is unchanged.

## Running the tests

> **Warning:** the tests **drop and recreate the database `ojt_dtr_system`** and temporarily edit `config/config.php` (restored afterwards). Run them only on a development machine or a throwaway database, never on data you want to keep.

Requirements: PHP 8.1+, MariaDB reachable as `mariadb -uroot` (no password), Python 3 with `requests` (`pip install -r tests/requirements.txt`), Node.js with npm, and `faketime` (Linux). The Apache suite also needs Apache with mod_php.

1. Copy `config/config.example.php` to `config/config.php`.
2. `cd tests/js && npm install`
3. Start the test server: `bash tests/start_test_server.sh`
4. Run: `python3 tests/run_all.py` (add `--apache` for the Apache suite, or name suites: `python3 tests/run_all.py setup js`)

For the Apache suite, serve the project at `http://127.0.0.1/ojt-dtr/` with `AllowOverride All`.

The suites need a Linux-style environment (`faketime`, `bash`). They have not been run on Windows.

## Not tested

- **XAMPP on Windows.** Setup and normal use on a Windows XAMPP install have not been tested by me. The project owner ran the interim build locally and reviewed the interface informally; that environment and review were not recorded as a formal test.
- **Real phones and tablets**, and specific browsers (Chrome, Edge, Firefox, Safari).
- **PHP 8.1 and 8.2**, and **MariaDB 10.4** (only PHP 8.3 and MariaDB 10.11 were used).
- **HTTPS deployment** with a real certificate (only the cookie settings were checked).
- **Load and performance** with many users, and long-running sessions.
- **Accessibility** with screen readers (only markup checks such as labels and contrast-aware colors).

### Suggested manual checks on your own machine (not yet done)

1. Fresh XAMPP install: copy the folder, import `schema.sql`, open the app, create the first admin on the setup page.
2. Sign in as each role (or import `test_data.sql` for demo accounts) and walk through: enter attendance, submit, review, return, resubmit, approve, reports and CSV export.
3. Open the app on a phone or a narrow browser window; open and close the menu; check the calendar and tables.
4. Check that `http://localhost/ojt-dtr/config/config.php`, `.../includes/app.php`, `.../database/schema.sql` and `.../tests/full.py` show "Forbidden".

## Security review (final)

Performed on the release source:

- Every page calls an authentication or role guard, except the four intentionally public ones (`index`, `login`, `logout`, `setup`).
- All SQL uses prepared statements. Interpolated SQL fragments are fixed strings or integers; no user input is concatenated.
- Output is escaped with `e()`; no unsafe functions (`eval`, `shell_exec`, `unserialize` and similar) are used.
- Redirects go only to fixed internal pages; notification links are validated.
- PHP errors are hidden from visitors and logged server-side.
- No credentials, API keys, real personal data or local configuration are in the release. The only secrets-like values are bcrypt hashes of the **public demo password** in `database/test_data.sql`; do not import that file on a real installation.

Known security limitations: the Content-Security-Policy allows inline styles (used for progress bars); the per-IP login lockout can affect users sharing an address; the `Secure` cookie flag depends on PHP seeing HTTPS.

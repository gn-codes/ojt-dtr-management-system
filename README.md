# OJT DTR Management System

A locally run Daily Time Record (DTR) system for On-the-Job Training. Students record attendance, assigned supervisors review it, and a Head Supervisor/Admin manages accounts and sees everything.

## Requirements

- **PHP 8.1 or newer** (the code uses PHP 8.1 syntax). Tested on PHP 8.3 only; PHP 8.1 and 8.2 have not been tested.
- **MariaDB 10.4 or newer** (XAMPP's "MySQL"). Tested on MariaDB 10.11 only.
- Apache with `.htaccess` overrides enabled (the XAMPP default for `htdocs`), or any server that blocks web access to `config/`, `includes/`, `database/` and `tests/`.

## Tech stack

- Plain PHP 8.1 or newer (no framework), PDO with prepared statements
- MariaDB (shown as "MySQL" in XAMPP), managed through phpMyAdmin
- HTML, custom CSS, vanilla JavaScript, Bootstrap 5 (bundled in `assets/vendor`, so it works offline)
- Timezone: Asia/Manila
- No AJAX, Node.js, Composer, external APIs, email or SMS

## Setup on XAMPP (Windows)

1. **Copy the project.** Put the folder in `C:\xampp\htdocs\` so you get `C:\xampp\htdocs\ojt-dtr\`.
2. **Start the services.** Open the XAMPP Control Panel and start **Apache** and **MySQL** (this is MariaDB).
3. **Import the database.** Open `http://localhost/phpmyadmin`, go to the **Import** tab, and import `database/schema.sql` (creates the `ojt_dtr_system` database and tables). Then choose one:
   - **Real use (clean install):** import nothing else. See *First-time setup* below.
   - **Trying it out:** also import `database/test_data.sql` for demo accounts and sample data (see *Demo accounts*).
4. **Create your local configuration.** Copy `config/config.example.php` to `config/config.php`. The defaults match XAMPP (user `root`, empty password), so edit the new file only if your setup differs. `config/config.php` is local to your machine and is ignored by Git.
5. **Open the app.** Go to `http://localhost/ojt-dtr/`.

## First-time setup (clean install)

On a database with no accounts, opening the app takes you to a one-time **First-time setup** page. Enter your full name, a username and a password (at least 8 characters, letters and numbers) to create the Head Supervisor/Admin account, then sign in and create supervisors and students under **Accounts**.

- The page works **only while the database has zero accounts**. After the first account exists it redirects to the sign-in page and cannot be used to create another administrator.
- Creating the account is recorded in the Activity log (the password is never logged).
- If you import `test_data.sql`, accounts already exist, so the setup page stays locked.

`schema.sql` never drops anything, so it is safe to import on a server that already has other databases. To reload the demo data from scratch, drop `ojt_dtr_system` in phpMyAdmin first, then repeat step 3.

## Demo accounts

All demo accounts use the password **`Demo@12345`**. This password is public (it is in this repository), so **never import `test_data.sql` on a real or internet-facing installation**; use the first-time setup page instead.

| Username | Name | Role |
|---|---|---|
| `admin` | Alex Admin | Head Supervisor/Admin |
| `sup1` | Sam Supervisor | Assigned Supervisor |
| `stu1` | Ana Student | Student (assigned to `sup1`) |

The demo data gives Ana approved, pending, returned and draft entries, a holiday absence, notes, and notifications. Dates run up to December 7, 2026.

## Roles

| Role | What they can do |
|---|---|
| **Student** | Enter attendance (Time In, Time Out, break, or an absence with a reason), save drafts, submit for review, correct returned entries, set a required-hours goal, write notes per date, view weekly summaries, the calendar, progress, and their own report. |
| **Assigned Supervisor** | See only assigned students. Approve or return submitted attendance (remarks required when returning). Read assigned students' summaries, calendars, daily details and notes (read-only). |
| **Head Supervisor/Admin** | Create and edit accounts, assign students to supervisors, reset passwords, deactivate accounts. Read every student's profile, progress, calendar, daily details, notes and reports. Cannot enter attendance or review it. |

Permissions are checked on the server for every page and every action, not just hidden in the menu.

## How attendance works

- Times are typed in manually. There is no live clock or auto-fill.
- **Net hours = (Time Out − Time In) − break.** Time Out must be later than Time In on the same day, and the break must be shorter than the time worked.
- A day can be **Present** or **Not present / Absent**. Absent days take no times and need a reason (for example, a holiday). The absence form reminds students that absences must be approved by the assigned supervisor and that approved absences do not count toward OJT hours.
- One record per student per date. Future dates are not allowed.
- Life of an entry: **Draft → Submitted (pending) → Approved** or **Returned**. A returned entry is corrected and submitted again.
- Submitted and approved entries are locked from editing. **Approved entries are final**: they cannot be reopened or corrected. Only *returned* entries can be edited and resubmitted.
- **Only approved Present attendance counts** toward OJT hours and completion.
- Weekly summaries run **Monday to Sunday** and show daily approved hours, the weekly total, and the overall total separately.

## Reports and exports

- Reports contain **approved records only**. Drafts, pending and returned entries are excluded.
- Filters: date range, student, supervisor (admin only), and Present/Absent. Lists show 10 records per page.
- The Admin **Activity log** can be filtered by date range, user and action, with pagination.
- CSV export uses a UTF-8 BOM, and cells that start with `=`, `+`, `-` or `@` are neutralized against spreadsheet formula injection. Every export is logged.

## Security features

Password hashing (`password_hash`), PDO prepared statements, session ID regeneration at login, HttpOnly and SameSite cookies, 30-minute idle timeout, CSRF tokens on every form, login throttling (per username and per IP), server-side role and ownership checks with record state re-checked before writes, output escaping, and an activity log that never stores passwords.

Settings you can change in `config/config.php`: idle timeout, failed-login limit, lockout minutes, and page size.

## Folder structure

```
ojt-dtr/
├── *.php              Pages (login, setup, dashboard, entry, attendance, calendar, day, review, reports, ...)
├── includes/          Core helpers and shared layout (blocked from web access)
├── config/            config.example.php (template). Your local config.php is created from it and is not committed
├── database/          schema.sql and test_data.sql (blocked from web access)
├── assets/            CSS, JavaScript, bundled Bootstrap 5 (with its MIT license)
├── tests/             Automated test suites and fixtures (blocked from web access); see TESTING.md
├── README.md
├── TESTING.md
└── .gitignore
```

The `.htaccess` files in `includes/`, `config/`, `database/` and `tests/` deny direct web access (Apache 2.4). PHP errors are never shown to visitors; they go to the server's error log.

## Troubleshooting

| Problem | Fix |
|---|---|
| "Database connection failed" | Make sure MySQL is started in XAMPP, the database was imported, and `config/config.php` matches your credentials. |
| "Missing config/config.php" | Copy `config/config.example.php` to `config/config.php`. |
| Page looks unstyled or old after an update | Hard refresh with Ctrl+F5. |
| Locked out after failed logins | Wait 15 minutes, or in phpMyAdmin run `DELETE FROM login_attempts;`. |
| A user forgot a password | The Head Supervisor/Admin resets it under **Accounts**. The user must pick a new one at next sign-in. |

## Dashboards

- **Student:** goal, progress, completion banner, this week's approved hours, returned entries needing attention.
- **Supervisor:** review queue summary, needs-attention list (pending over 3 days, returned and not resubmitted, no goal), and a progress table with each assigned student's approved hours this week.
- **Admin:** system counts, needs-attention list, supervisor workload, student progress overview, and recent activity.

## Known limitations

- **XAMPP on Windows has not been tested.** The automated tests (see `TESTING.md`) ran on Linux with PHP 8.3, MariaDB 10.11, PHP's built-in server, and Apache 2.4 with mod_php. PHP 8.1/8.2 and MariaDB 10.4 were not tested.
- The look and navigation were accepted by the project owner through informal manual review. No systematic test on real phones or on specific browsers has been recorded; the mobile layout is checked only through markup and a Bootstrap menu test in jsdom.
- The IP-based login lockout (20 failed attempts in 15 minutes) can affect many people sharing one address.
- The session cookie is marked `Secure` only when the site is served over HTTPS (correct for local HTTP XAMPP). Behind a reverse proxy that terminates HTTPS, set up the proxy so PHP sees `HTTPS=on`.
- Approved attendance cannot be changed by design (the Attendance Correction Request workflow is intentionally excluded).

## Testing

See `TESTING.md` for what was tested, the results, how to run the suites, and what has not been tested yet.

## License

- Bootstrap 5.3.3 (bundled in `assets/vendor/bootstrap`) is MIT-licensed; its license is included next to it.
- A license for this project's own code has not been chosen yet. Add a `LICENSE` file before publishing if you want others to be able to reuse it.

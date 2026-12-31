# Cricket Tournament Management System

**CSE370 — Database Systems Lab project**
A complete, working cricket tournament management web application built with **PHP 8 + PDO + raw SQL + MySQL/MariaDB**, with a hand-written responsive HTML/CSS/vanilla-JS interface.

The project implements the full 18-table relational database (all 17 tables from the official updated relational schema plus `app_user` for authentication) and complete UI for **all nine proposed features (Features 0–9)**, with populated sample data for every table.

---

## 1. What is implemented

| Feature | Status | What you can do |
|---|---|---|
| **Feature 0 — Authentication** | Complete | Email/password login with `password_hash()` / `password_verify()`, session regeneration, CSRF-protected POST logout, auth redirects, ADMIN / ORGANIZER roles, clear error messages. |
| **Feature 1 — Tournament Management** | Complete | List + search, create, view details, edit and (ADMIN) delete tournaments with validation of all official `TOURNAMENT` attributes; deletion is blocked while dependent records exist. |
| **Feature 2 — Team Management & Tournament Registration** | Complete | Team CRUD (ADMIN deletes) plus separate `TEAM_ENTRY` tournament registration with manager name and timestamp. A team may enter many tournaments but only once per tournament (`UNIQUE(tournament_id, team_id)`). Registrations grouped per tournament with filter; ADMIN can withdraw a registration. |
| **Feature 3 — Player Management & Squad Management** | Complete | Player CRUD (ADMIN deletes), then assign players to a team entry's squad via `SQUAD_MEMBER` with unique jersey number (1–999) per squad, one-captain-per-squad enforced with a safe transaction, remove players, multi-entry player support and squad display. |
| **Feature 4 — Group, Stage, Venue & Fixture Management** | Complete | Create/update/delete groups and assign teams (one group per entry per tournament), create/update/delete stages (`groups/index.php`); venue CRUD (`venues/index.php`, delete blocked while fixtures reference it); schedule/edit/delete fixtures with stage, group, venue, date/time, status and both sides in one transaction (`matches/`). |
| **Feature 5 — Match Scoring & Results** | Complete | Score both innings with extras (wides, no-balls, byes, leg-byes, penalties), batting and bowling cards, squad-lineup import, auto-determined winner (by runs/wickets/tie) or manual result (WIN/TIE/NO_RESULT/ABANDONED, DLS, walkover…) (`matches/score.php`). ADMIN can clear a result to reopen the match. |
| **Feature 6 — Points Table & Rankings** | Complete | Automatic standings per group (or overall) after every completed match: played, won, lost, tied, no-result, points per tournament rules, runs for/against and ICC Net Run Rate with the all-out full-quota rule (`standings/index.php`, `includes/analytics.php`). |
| **Feature 7 — Player Statistics** | Complete | Live SQL aggregates: matches, innings, runs, balls, highest score, 4s/6s, batting average & strike rate; overs, runs conceded, wickets, bowling average & economy; top-scorer/top-wicket/best-SR/best-economy cards and leaderboards, filterable by tournament, team, role and name (`stats/index.php`). |
| **Feature 8 — Knockout Stage** | Complete | Live qualifiers from group standings (`qualifying_places`), group-rank and match-winner progression rules (`knockout_source`), one-click auto-sync of bracket slots from standings and completed winners, manual side assignment, scorecard links, and champion/runner-up declared from the completed Final (`knockout/index.php`). |
| **Feature 9 — Match History & Reports** | Complete | Search/filter history by tournament, team, player, venue, status and date range over multi-table JOINs; tabs for match history, team performance, player statistics and tournament summaries (with champion/runner-up); KPI totals; CSV export per tab and print-friendly reports (`reports/`). |
| **Dashboard** | Complete | Live SQL statistics, recent tournaments and recent registrations. |
| **Security** | Complete | Prepared statements, CSRF tokens on every POST form, server-side validation, output escaping, role checks on every page/action, backend directory protection. |

No frontend frameworks, CSS libraries, CDNs or ORMs are used. Every query is explicit SQL executed through PDO prepared statements.

---

## 2. Technology stack

- **PHP 8.2** (tested with 8.2.12 from XAMPP) — `pdo_mysql`, sessions
- **MySQL / MariaDB** — tested with MariaDB 10.4.32 (XAMPP); MySQL 5.7+/8.x compatible schema
- **HTML5, hand-written CSS (`assets/css/style.css`), vanilla JavaScript (`assets/js/script.js`)**
- **No frameworks, no ORM, no query builder, no build step**

---

## 3. Quick start

### Option A — XAMPP (recommended for the lab demo)

1. Copy the project folder into XAMPP's web root, e.g. `C:\xampp\htdocs\cricket-management-system` (or `/opt/lampp/htdocs/cricket-management-system`).
2. Start **Apache** and **MySQL** from the XAMPP Control Panel.
3. Import the database **in this order** (the schema creates the `cricket_management` database itself):
   - **phpMyAdmin:** Import → `database/schema.sql`, then Import → `database/seed.sql`, or
   - **Command line (Linux):**
     ```bash
     /opt/lampp/bin/mysql -u root < database/schema.sql
     /opt/lampp/bin/mysql -u root < database/seed.sql
     ```
     **Windows:**
     ```bat
     C:\xampp\mysql\bin\mysql.exe -u root < database\schema.sql
     C:\xampp\mysql\bin\mysql.exe -u root < database\seed.sql
     ```
4. Open **http://localhost/cricket-management-system/** — the app detects its own base path, so all links and assets work inside a subfolder.
5. Sign in with a demo account (Section 4).

Default DB settings in `config/database.php` match a stock XAMPP install:
`127.0.0.1`, port `3306`, database `cricket_management`, user `root`, empty password.

To use different credentials, either edit the `DB_DEFAULT_*` constants in `config/database.php` or set environment variables (they override the defaults):

| Variable | Default | Purpose |
|---|---|---|
| `DB_HOST` | `127.0.0.1` | MySQL host |
| `DB_PORT` | `3306` | MySQL port |
| `DB_NAME` | `cricket_management` | Database name |
| `DB_USER` | `root` | MySQL user |
| `DB_PASS` | *(empty)* | MySQL password |
| `DB_SOCKET` | *(empty)* | Optional Unix socket path (takes precedence over host/port) |
| `APP_TIMEZONE` | `Asia/Dhaka` | PHP timezone |

> **Apache note:** `.htaccess` files in `config/`, `includes/`, `database/` and `scripts/` deny direct web access. XAMPP enables `AllowOverride All` by default; keep it enabled.

### Option B — PHP built-in server (no Apache needed)

From the project root, with MySQL/MariaDB running and the schema + seed imported:

```bash
DB_PORT=3307 /opt/lampp/bin/php -S 127.0.0.1:8000 router.php
```

Open **http://127.0.0.1:8000/**. `router.php` blocks direct requests to `config/`, `includes/`, `database/`, `scripts/` and dotfiles with `403`, and serves the app otherwise. Omit `DB_PORT=3307` when using MySQL on the default port `3306`.

> **Current sandbox state:** a user-owned MariaDB 10.4.32 instance is running on `127.0.0.1:3307` (data in `/tmp/opencode/mysql-data`, MySQL root has no password) and the app was fully tested there. The PHP test server can be started with the command above. For a normal XAMPP setup on port 3306 no `DB_PORT` is needed.

---

## 4. Demo credentials

| Role | Name | Email | Password | Permissions |
|---|---|---|---|---|
| **ADMIN** | Nadia Rahman | `admin@cricket.local` | `Admin@123` | Full access, including all deletions and registration removal |
| **ORGANIZER** | Imran Chowdhury | `organizer@cricket.local` | `Organizer@123` | Create/edit tournaments, teams, players; register teams; manage squads; **cannot delete anything** |

> **Security warning:** these are public demo credentials from `database/seed.sql`. Change the passwords (or delete the demo users) before using the app anywhere other than a local lab demo.

Create a new account or reset a password from the command line (web access to the script is blocked):

```bash
# Usage: php scripts/create_admin.php <email> <password> [name] [ADMIN|ORGANIZER]
DB_PORT=3307 /opt/lampp/bin/php scripts/create_admin.php newadmin@example.com "StrongPass@123" "New Admin" ADMIN
```

(Omit `DB_PORT=3307` on a default XAMPP setup. On Windows use `C:\xampp\php\php.exe`.) Passwords must be at least 8 characters and are stored as bcrypt hashes via `password_hash()`.

---

## 5. Suggested 3-minute demo flow

1. **Login** — open the app; guests are redirected to `auth/login.php`. Sign in as `admin@cricket.local`. The dashboard shows live counts (tournaments, teams, players, registrations, squad members, fixtures, venues, stages), recent tournaments and recent registrations.
2. **Tournaments (Feature 1)** — *Tournaments → New tournament*: try submitting an end date before the start date or a ball limit of `0` to show server-side validation, then create a valid tournament. You return to the list with a success message; search for it. Open **View** on a seeded tournament (e.g. *Winter T20 Cup 2026*) to see details plus registered teams, groups, stages and fixtures read-only. Edit the tournament and save. As ADMIN, delete it (succeeds — no dependants); try deleting a seeded tournament and show the blocked-dependency message instead.
3. **Teams & Registration (Feature 2)** — *Teams → New team*, create a team. Click **Register**, choose a tournament, manager name and timestamp → the team appears in **Team Registrations** (grouped per tournament, filterable). Submit the same team + tournament again → rejected as a duplicate. Try deleting the registered team → blocked with a message; ADMIN can use **Remove** on the registration first.
4. **Players (Feature 3A)** — *Players → New player*: create a player (jersey style optional), edit it. Deleting a seeded player who is used in squads is blocked; deleting an unused player succeeds.
5. **Squad Management (Feature 3B)** — *Squad Management*: select a Team entry. Add a player with a jersey number and optionally tick "Make this player captain". Show:
   - duplicate player in the same squad → rejected (`PK (entry_id, player_id)`);
   - duplicate jersey number in the same squad → rejected (`UNIQUE (entry_id, jersey_number)`);
   - **Make captain** on another player → previous captain is automatically released in one transaction, so the squad always has exactly one captain;
   - remove a player (removing the captain warns that the squad now has no captain);
   - the same player can be added to a different team entry (multi-entry support).
6. **Groups, venues & fixtures (Feature 4)** — *Groups & Stages*: create Group C for the Winter T20 Cup, try assigning a team that is already in Group A (rejected — one group per team), rename a stage inline. *Venues*: add a ground. *Matches → Schedule fixture*: pick a stage, venue, date/time and two registered teams.
7. **Scoring, standings & stats (Features 5–7)** — Open **Score** on a fixture: save both innings (extras, all-out for NRR), add batting/bowling entries, then **Auto-determine & finalize**. The *Points Table* updates immediately (points, NRR, qualifying “Q” badges) and *Player Statistics* leaderboards gain the new runs/wickets.
8. **Knockout & reports (Features 8–9)** — *Knockout Stage → Auto-sync bracket* fills semifinal slots from group ranks; score both semifinals, sync again so the Final receives the winners, score the Final and see the champion/runner-up banner. *History & Reports*: filter by team/player/venue/date, switch tabs, export CSV or print.
9. **Roles & Logout** — log out (POST + CSRF) and sign in as `organizer@cricket.local`: the list pages no longer show Delete/Remove actions; an organizer can still create a tournament, but posting a delete endpoint redirects to the dashboard with *"Only administrators can perform this action."* Logout returns to the login page with a signed-out confirmation.

---

## 6. Database design

### 6.1 Tables (18)

| # | Table | Feature area | Key constraints (highlights) |
|---|---|---|---|
| 18 | `app_user` | Feature 0 (documented addition) | PK `user_id`, UNIQUE `email`, `role ENUM('ADMIN','ORGANIZER')` |
| 01 | `tournament` | Feature 1 | PK `tournament_id`; CHECK `end_date >= start_date`, `default_ball_limit > 0`; `created_by` FK → `app_user` |
| 02 | `team` | Feature 2A | PK `team_id`; optional `department` |
| 03 | `team_entry` | Feature 2B | PK `entry_id`; **UNIQUE `(tournament_id, team_id)`**; FKs to `tournament` and `team` (`RESTRICT`) |
| 04 | `player` | Feature 3A | PK `player_id` |
| 05 | `squad_member` | Feature 3B | **PK `(entry_id, player_id)`**; **UNIQUE `(entry_id, jersey_number)`**; CHECK jersey 1–999 and `is_captain IN (0,1)` |
| 06 | `tournament_group` | Features 4–9 (data only) | PK `group_id`; UNIQUE `(tournament_id, group_name)`; CHECK `qualifying_places >= 1` |
| 07 | `group_membership` | Features 4–9 (data only) | PK `(entry_id, group_id)` |
| 08 | `tournament_stage` | Features 4–9 (data only) | PK `stage_id`; UNIQUE `(tournament_id, stage_order)`; CHECK `stage_order >= 1` |
| 09 | `venue` | Features 4–9 (data only) | PK `venue_id` |
| 10 | `cricket_match` | Features 4–9 (data only) | PK `match_id`; UNIQUE `(stage_id, match_number)`; CHECK `match_number >= 1` |
| 11 | `match_side` | Features 4–9 (data only) | PK `(match_id, side_no)`; UNIQUE `(match_id, entry_id)`; CHECK `side_no IN (1,2)`; `entry_id` nullable = "to be decided" |
| 12 | `knockout_source` | Features 4–9 (data only) | PK `(match_id, side_no)`; UNIQUE `(source_group_id, qualifying_rank)`, UNIQUE `(source_match_id)`; composite FK → `match_side` |
| 13 | `match_result` | Features 4–9 (data only) | PK `match_id`; composite FK `(match_id, winner_side_no)` → `match_side` |
| 14 | `match_lineup` | Features 4–9 (data only) | PK `(match_id, player_id)` |
| 15 | `innings` | Features 4–9 (data only) | PK `(match_id, innings_no)`; UNIQUE `(match_id, batting_side_no)`; composite FK → `match_side`; CHECK `ball_limit > 0`, `all_out IN (0,1)` |
| 16 | `batting_card` | Features 4–9 (data only) | PK `(match_id, innings_no, player_id)`; composite FK → `innings`; UNIQUE `(match_id, innings_no, batting_position)` |
| 17 | `bowling_card` | Features 4–9 (data only) | PK `(match_id, innings_no, player_id)`; composite FK → `innings` |

### 6.2 Official-schema fidelity and documented additions

All 17 tables, columns, primary keys, unique constraints, foreign keys and nullabilities follow `Cricket_Relational_Schema_Updated.pdf`. Two deliberate, documented additions link authentication and the ER model:

1. **`app_user(user_id, name, email, password_hash, role, created_at)`** — not in the relational schema, required for Feature 0 login. Only `ADMIN` and `ORGANIZER` roles are used.
2. **`tournament.created_by` → `app_user(user_id) ON DELETE SET NULL`** — implements the "USER creates TOURNAMENT" relationship shown in the classic ER diagram (the relational schema omitted the user entity). Seed tournaments are created by the admin user.

### 6.3 Referential actions

- **`ON DELETE RESTRICT`** for core business dependencies: `team_entry → tournament/team`, `squad_member → player`, groups/stages → tournament, `cricket_match → stage/group/venue`, `match_side → team_entry`, `knockout_source → group/match`, `match_lineup → player/team_entry`, cards → player, etc.
- **`ON DELETE CASCADE`** for records owned/composed by a parent: `squad_member` and `group_membership` → `team_entry`; `match_side`, `knockout_source`, `match_result`, `match_lineup`, `innings`, `batting_card`, `bowling_card` → `cricket_match`; child cards → `innings`; `knockout_source`/`match_result`/`innings` → `match_side`.
- Application-level checks run first to show friendly messages (e.g. *"Cannot delete … it is still registered in 2 tournaments"*), and PDO exceptions with SQLSTATE `23000` are caught as a safety net.
- Verified against MariaDB 10.4: deleting a `cricket_match` cascades to its result, sides, lineups, innings and cards; deleting an earlier match that a later match references through `knockout_source.source_match_id` is correctly refused by `RESTRICT`.

### 6.4 Deletion rules in the UI

| Action | Who | Rule |
|---|---|---|
| Delete tournament | ADMIN | Blocked while `team_entry`, `tournament_group` or `tournament_stage` rows reference it |
| Delete team | ADMIN | Blocked while `team_entry` rows reference it (withdraw/remove the registration first) |
| Remove team registration (`teams/unregister.php`) | ADMIN | Blocked if `match_side`, `match_lineup` or `knockout_source` reference the entry; squad members and group memberships are cascade-removed with an explicit confirmation warning |
| Delete player | ADMIN | Blocked while `squad_member`, `match_lineup`, `batting_card` or `bowling_card` reference the player |
| Squad add / remove / set captain | ADMIN or ORGANIZER | Transaction + row lock on the `team_entry`; one captain per squad |

---

## 7. Seed data (`database/seed.sql`)

Every one of the 18 tables is populated with consistent demo data:

| Table | Rows | Notes |
|---|---|---|
| `app_user` | 2 | ADMIN + ORGANIZER demo accounts (bcrypt hashes) |
| `tournament` | 3 | Winter T20 Cup 2026 (T20, inter-department), CSE Premier League 2026 (ODI, departmental league), Freshers' Knockout Sixes 2026 (T10, knockout) |
| `team` | 4 | Northern Warriors, Southern Strikers, Eastern Eagles, Western Wolves |
| `team_entry` | 9 | 4 + 3 + 2 registrations across the three tournaments |
| `player` | 12 | Batters, bowlers, all-rounders, wicket-keepers with varied styles |
| `squad_member` | 36 | 4 players per team entry, each squad has exactly one captain and unique jerseys |
| `tournament_group` | 3 | Group A, Group B (Winter T20 Cup), League (CSE Premier League) |
| `group_membership` | 7 | Entries assigned to groups |
| `tournament_stage` | 6 | Group/league stages, semi-finals, finals |
| `venue` | 4 | Real Bangladeshi cricket venues |
| `cricket_match` | 12 | Completed group matches and scheduled knockout/final fixtures |
| `match_side` | 24 | Two sides per match, including "to be decided" knockout sides (NULL entry) |
| `knockout_source` | 8 | Group-rank sources for knockout matches and previous-match sources for the final |
| `match_result` | 5 | Results for the completed matches |
| `match_lineup` | 24 | Playing XIs (selected players) for six matches |
| `innings` | 2 | Both innings of a completed match |
| `batting_card` | 8 | Batting entries for those innings |
| `bowling_card` | 7 | Bowling entries for those innings |

Both SQL scripts are idempotent re-imports: `schema.sql` drops and recreates all tables, then `seed.sql` loads the demo data. Re-import them whenever you want a clean demo state.

---

## 8. Security implementation

- **SQL injection:** every query uses PDO prepared statements with positional placeholders; `PDO::ATTR_EMULATE_PREPARES => false`; no user input is concatenated into SQL.
- **Passwords:** `password_hash(PASSWORD_DEFAULT)` (bcrypt) and `password_verify()`; automatic `password_needs_rehash()` upgrade on login; generic "Invalid email or password" message (no account enumeration); CLI password tool requires ≥ 8 characters; DB password never sent to the browser.
- **Sessions:** `session.use_strict_mode`, `session.use_only_cookies`, `httponly` cookie, `SameSite=Lax`, `secure` flag when served over HTTPS, `session_regenerate_id(true)` on login, full `$_SESSION` clear + `session_destroy()` + cookie expiry on logout; only non-sensitive user fields (`user_id`, `name`, `email`, `role`) stored in the session.
- **CSRF:** 32-byte random token per session (`random_bytes`), included in every POST form and verified with `hash_equals()` before any state change; token rotated on login. Logout, delete, unregister and all squad mutations are POST-only.
- **Access control:** every protected page calls `require_login()`; destructive endpoints call `require_admin()`; the UI hides delete/remove controls for ORGANIZERs, and the server rejects forged requests with a redirect and error message. Guests are redirected to login with a flash message.
- **Input validation:** all form fields are validated server-side (required fields, max lengths, strict integer ranges, valid calendar dates, end ≥ start, DOB not in the future, allowed role/style values, referential-existence checks, duplicate checks) in `includes/validation.php`. Client-side HTML attributes are only a convenience.
- **XSS:** all dynamic output is escaped through `e()` (`htmlspecialchars` with `ENT_QUOTES | ENT_SUBSTITUTE`, UTF-8); attribute values such as confirmation messages are escaped too. Verified with a `<script>` team name.
- **Backend exposure:** `config/`, `includes/`, `database/`, `scripts/` are blocked by `.htaccess` (Apache) and `router.php` (built-in server); `scripts/create_admin.php` also refuses non-CLI execution.
- **Error handling:** database exceptions are logged with `error_log()`; users see generic, friendly messages; no stack traces, SQL or credentials are shown.

---

## 9. Project structure

```text
Cricket Management System/
├── index.php                  # Entry point → dashboard or login
├── dashboard.php              # Live statistics, recent tournaments & registrations
├── router.php                 # PHP built-in server router (blocks backend dirs)
├── config/
│   ├── database.php           # PDO connection + DB_* / APP_TIMEZONE overrides
│   └── .htaccess              # Deny direct web access
├── includes/
│   ├── auth.php               # current_user, login_user, logout_user, require_login, require_admin
│   ├── csrf.php               # csrf_token, csrf_field, csrf_verify
│   ├── helpers.php            # url(), e(), flash(), format_date/datetime, age, initials, redirect
│   ├── validation.php         # Server-side validators for all entities + option lists
│   ├── analytics.php          # SQL aggregates: innings summaries, points/NRR, player & team stats, champion
│   ├── icons.php              # Inline SVG icon helper
│   ├── header.php             # <head>, top bar, flash messages
│   ├── sidebar.php            # Navigation
│   ├── footer.php             # Footer + script include
│   └── .htaccess
├── auth/
│   ├── login.php              # Feature 0 login
│   └── logout.php             # POST + CSRF logout
├── tournaments/               # Feature 1
│   ├── index.php              # List + search
│   ├── create.php             # Create form (uses _form.php)
│   ├── edit.php               # Edit form
│   ├── view.php               # Details, registered teams, groups, stages, fixtures
│   ├── delete.php             # ADMIN POST delete with dependency checks
│   └── _form.php              # Shared create/edit form partial
├── teams/                     # Feature 2
│   ├── index.php              # Team list + search
│   ├── create.php / edit.php  # Team forms (shared _form.php)
│   ├── delete.php             # ADMIN POST delete with dependency checks
│   ├── register.php           # Register a team into a tournament (TEAM_ENTRY)
│   ├── registrations.php      # Registrations grouped by tournament + filter
│   ├── unregister.php         # ADMIN POST remove a registration
│   └── _form.php
├── players/                   # Feature 3
│   ├── index.php              # Player list + search
│   ├── create.php / edit.php  # Player forms (shared _form.php)
│   ├── delete.php             # ADMIN POST delete with dependency checks
│   ├── squad.php              # Squad management incl. transactional captain changes
│   └── _form.php
├── groups/index.php           # Feature 4: groups, memberships, stages (create/update/delete)
├── venues/index.php           # Feature 4: venue directory CRUD
├── matches/                   # Features 4–5
│   ├── index.php              # Fixtures list + filters (tournament/venue/status)
│   ├── create.php / edit.php  # Fixture + match_side forms (shared _form.php)
│   ├── delete.php             # ADMIN POST delete (blocked when a knockout source depends on it)
│   └── score.php              # Innings, extras, batting/bowling cards, lineup import, result finalization
├── standings/index.php        # Feature 6: points table + NRR (computed in includes/analytics.php)
├── stats/index.php            # Feature 7: player statistics & leaderboards
├── knockout/index.php         # Feature 8: qualifiers, progression rules, auto-sync bracket, champion
├── reports/                   # Feature 9
│   ├── index.php              # Filterable history + team/player/tournament reports, print
│   └── export.php             # CSV export (formula-injection safe)
├── assets/
│   ├── css/style.css          # Complete responsive stylesheet
│   └── js/script.js           # Sidebar drawer, alert dismiss/auto-hide, confirm dialogs, password toggle
├── database/
│   ├── schema.sql             # 18-table schema with all constraints
│   ├── seed.sql               # Demo data for every table
│   └── .htaccess
├── scripts/
│   ├── create_admin.php       # CLI-only create/update user account
│   └── .htaccess
├── tests/
│   └── smoke_test.py          # Automated end-to-end HTTP smoke test (112 checks)
└── README.md
```

---

## 10. Testing

### 10.1 Automated smoke test

`tests/smoke_test.py` drives the running application over HTTP with cookie jars and parses CSRF tokens from the real pages, while checking database state directly with the MySQL client.

**Result of the last run:** **112 / 112 checks passed** against PHP 8.2.12 + MariaDB 10.4.32. The checks cover:

- Guest redirects to login; blocked direct access to `config/`, `includes/`, `database/`, `scripts/`; static assets served.
- Login validation: bad CSRF, wrong password, invalid email, empty fields, generic error, success redirect, logged-in redirect away from login.
- **Feature 1:** list renders seed data, search + empty state, invalid create (all range/date errors), bad CSRF, valid create + DB fields + `created_by`, appears after redirect, edit form prefill, invalid edit rejected with old row intact, valid edit saved, missing id redirect, view details (teams/groups/stages/fixtures), dependency-blocked delete, GET delete refused, successful delete of an unregistered tournament.
- **Feature 2:** team list/search, validation, create with and without department (`NULL`), edit, delete blocked while registered, registration page grouping and filter, pre-selection links, validation errors, successful registration stored with manager + timestamp, duplicate same tournament/team rejected, same team in another tournament allowed, nonexistent FK ids rejected, admin-only unregister (success, cascade message, blocked for fixture-referenced entries), XSS-escaped team name, delete unregistered team.
- **Feature 3:** player list/search, validation (future DOB, bad enumerations, missing name), create with/without bowling style, edit, delete blocked when referenced by squads, delete unused player; squad default view and entry view, invalid entry, validation of jersey 0 / 1000, add player, duplicate player rejected, duplicate jersey rejected, set captain (previous captain demoted, exactly one captain in DB), set captain on non-member rejected, add as captain demoting current captain atomically, remove non-captain, remove captain warnings, unknown action, bad CSRF, same player in multiple team entries.
- **Roles & session:** organizer login, no delete/remove buttons rendered, all delete/unregister endpoints redirect with "Only administrators", organizer can still create; logout bad CSRF rejected, valid logout clears session and shows signed-out flash, post-logout access redirects to login.

**Run it yourself** (separate terminal; requires Python 3, the app server running and a *freshly seeded* database — the test mutates data):

```bash
# terminal 1 (from project root, adapt DB_PORT for your setup)
DB_PORT=3307 /opt/lampp/bin/php -S 127.0.0.1:8000 router.php

# terminal 2 (from project root)
python3 tests/smoke_test.py
```

Environment overrides: `APP_URL` (default `http://127.0.0.1:8000`), `MYSQL_BIN` (default `/opt/lampp/bin/mysql`; set to `mysql` if on `PATH`), `DB_HOST`, `DB_PORT` (default `3307`), `DB_USER`, `DB_NAME`.

Afterwards restore clean demo data:

```bash
/opt/lampp/bin/mysql -u root -P 3307 -h 127.0.0.1 < database/schema.sql
/opt/lampp/bin/mysql -u root -P 3307 -h 127.0.0.1 < database/seed.sql
```

### 10.2 Manual test checklist

| # | Scenario | Expected result |
|---|---|---|
| 1 | Open app while logged out | Redirect to login page |
| 2 | Wrong password / bad email | Clear generic error, form keeps email |
| 3 | Login as admin | Dashboard with live counts and recent activity |
| 4 | Create tournament with invalid dates / limits | Field-level messages; nothing saved |
| 5 | Create + edit + view valid tournament | Saved, visible in list/view, flash confirmation |
| 6 | Delete seeded tournament | Blocked with dependency counts |
| 7 | Delete newly created tournament | Deleted; success flash |
| 8 | Create team, register in tournament | New `TEAM_ENTRY` shown in registrations |
| 9 | Register same team in same tournament again | Rejected (already registered) |
| 10 | Register same team in a different tournament | Allowed |
| 11 | Delete a team with registrations | Blocked; message says remove registration first |
| 12 | Remove registration (admin), then delete team | Both succeed |
| 13 | Create/edit player with invalid DOB/role | Validation messages |
| 14 | Add player to squad with jersey | Appears in squad list with jersey and role |
| 15 | Add same player or same jersey again | Rejected with specific message |
| 16 | Make another player captain | Exactly one captain; previous demoted |
| 17 | Remove captain | Removed; squad now has no captain warning |
| 18 | Add same player to a different team entry | Allowed (multi-entry) |
| 19 | Login as organizer | No delete/remove buttons; delete POST still blocked server-side |
| 20 | Logout | POST + CSRF; redirected to login with signed-out message; back button cannot access dashboard |

---

## 11. Implementation notes & design decisions

- **Redirect-after-POST:** all mutating forms redirect (PRG pattern) with one-time flash messages, so refreshing never re-submits data and new rows appear immediately.
- **Squad transactions:** squad add/remove/captain actions run inside `beginTransaction()` … `commit()` with `SELECT … FOR UPDATE` on the parent `team_entry` row; catch blocks `rollBack()`. Captain promotion first demotes the existing captain (`UPDATE … SET is_captain = 0 WHERE entry_id = ? AND is_captain = 1`) then promotes the new one, guaranteeing at most one captain even under concurrent requests. Duplicate checks are done inside the transaction with the unique keys (`uq_squad_member_jersey`, primary key) as the final guard.
- **Two possible captains and concurrency:** the UI flow prevents two captains; the DB does not have a partial unique index (MySQL/MariaDB limitation), so serialization is handled by the row lock on `team_entry` shared by every squad mutation.
- **Player multi-entry:** the squad "available players" dropdown only excludes players already in *that* entry; the same `player_id` can be added to other entries' squads. The player directory shows how many entries and captaincies each player has.
- **Registration withdrawal:** `teams/unregister.php` is an admin-only helper beyond the minimum feature list. Without it, a team registered by mistake could never be deleted (team deletion is correctly blocked by FK); withdrawal removes the `team_entry` row, warns that its squad members are cascade-removed, and is blocked if fixtures or lineups reference it.
- **Uniqueness checks:** registration duplicates are checked before insert and the DB unique key is caught (`error 1062`) as a race-condition safety net.
- **Date/time display:** readable `M j, Y` / `M j, Y, g:i A` formatting via helpers; `datetime-local` inputs converted to MySQL `DATETIME`; timezone default `Asia/Dhaka`.
- **Roles:** both ADMIN and ORGANIZER can create/edit tournaments, teams and players, register teams and manage squads; only ADMIN can delete or withdraw records. New users are not self-registered — use `scripts/create_admin.php`.

---

## 12. Limitations and notes

- **One group per team:** a team entry can belong to at most one group in the same tournament (enforced in `groups/index.php`); remove it from its group before assigning it elsewhere.
- **Scoring conventions:** innings 1 is treated as the side batting first for the auto-determined “won by runs / by wickets” note; the all-out checkbox makes NRR count the full ball quota for that innings. NRR only accumulates innings that have a recorded scorecard.
- **No self-service account management:** there is no signup, password reset or in-app change-password page; use `scripts/create_admin.php`.
- **Demo credentials must be changed** before any real deployment.
- **Admin-only deletion** is intentional (role specification). Organizers get a clear error if they navigate to a delete endpoint directly.
- **XAMPP configuration:** the tested environment was PHP 8.2.12 and MariaDB 10.4.32 (started on a custom port 3307 for the sandbox). Stock XAMPP on ports 80/3306 works with the defaults and requires no changes.

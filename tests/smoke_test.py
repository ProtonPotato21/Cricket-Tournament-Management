#!/usr/bin/env python3
"""End-to-end HTTP smoke tests for the Cricket Tournament Management System.

Runs against a FRESHLY imported schema.sql + seed.sql database and mutates it
(creates/edits/deletes QA records), so use a dedicated test database or reset
the demo data afterwards by re-importing database/schema.sql and database/seed.sql.

Environment overrides:
    APP_URL    default http://127.0.0.1:8000
    MYSQL_BIN  default /opt/lampp/bin/mysql  (use "mysql" if it is on PATH)
    DB_HOST    default 127.0.0.1
    DB_PORT    default 3307
    DB_USER    default root
    DB_NAME    default cricket_management

Run:
    python3 tests/smoke_test.py
"""
import os
import re
import subprocess
import sys
import urllib.error
import urllib.parse
import urllib.request
import http.cookiejar

BASE = os.environ.get("APP_URL", "http://127.0.0.1:8000").rstrip("/")
MYSQL_BIN = os.environ.get("MYSQL_BIN", "/opt/lampp/bin/mysql")
DB_HOST = os.environ.get("DB_HOST", "127.0.0.1")
DB_PORT = os.environ.get("DB_PORT", "3307")
DB_USER = os.environ.get("DB_USER", "root")
DB_NAME = os.environ.get("DB_NAME", "cricket_management")


def db(sql):
    out = subprocess.run(
        [MYSQL_BIN, "-h", DB_HOST, "-P", DB_PORT, "-u", DB_USER, "-N", "-B", DB_NAME, "-e", sql],
        capture_output=True, text=True,
    )
    if out.returncode != 0:
        raise RuntimeError(out.stderr)
    return out.stdout.strip()


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


class Client:
    def __init__(self):
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar), NoRedirect())

    def req(self, method, path, data=None, follow=False):
        url = BASE + path
        body = None
        if data is not None:
            body = urllib.parse.urlencode(data).encode()
        req = urllib.request.Request(url, data=body, method=method)
        try:
            resp = self.opener.open(req)
            code, headers, text = resp.status, resp.headers, resp.read().decode("utf-8", "replace")
        except urllib.error.HTTPError as e:
            code, headers, text = e.code, e.headers, e.read().decode("utf-8", "replace")
        if follow and code in (301, 302, 303, 307, 308):
            loc = headers.get("Location", "")
            return self.req("GET", loc.replace(BASE, ""), follow=True)
        return code, headers, text

    def get(self, path, follow=False):
        return self.req("GET", path, follow=follow)

    def post(self, path, data, follow=False):
        return self.req("POST", path, data=data, follow=follow)

    def csrf(self, path="/dashboard.php"):
        code, h, body = self.get(path)
        m = re.search(r'name="csrf_token" value="([0-9a-f]+)"', body)
        if not m:
            raise AssertionError(f"no csrf token found on {path} (status {code})")
        return m.group(1)


results = []


def check(name, cond, detail=""):
    results.append((name, bool(cond)))
    print(("PASS" if cond else "FAIL") + " - " + name + ("" if cond else f"  ::  {detail}"))
    return bool(cond)


def contains(body, *needles):
    return all(n in body for n in needles)


# --------------------------------------------------------------------------
# 0. Guest access, protected paths, assets
# --------------------------------------------------------------------------
anon = Client()
code, h, _ = anon.get("/")
check("Guest / redirects to login", code == 302 and h.get("Location") == "/auth/login.php", f"{code} {h.get('Location')}")

code, h, body = anon.get("/dashboard.php", follow=True)
check("Guest dashboard redirects to login with flash", code == 200 and contains(body, "Please log in to continue", "Welcome back"), f"{code}")

code, h, body = anon.get("/tournaments/index.php", follow=True)
check("Guest tournaments redirects to login", "Please log in to continue" in body)

for path in ["/config/database.php", "/includes/auth.php", "/includes/validation.php",
             "/database/schema.sql", "/database/seed.sql", "/scripts/create_admin.php"]:
    code, _, _ = anon.get(path)
    check(f"Backend path blocked: {path}", code == 403, f"got {code}")

for path in ["/assets/css/style.css", "/assets/js/script.js"]:
    code, _, body = anon.get(path)
    check(f"Static asset served: {path}", code == 200 and len(body) > 100, f"got {code}")

# --------------------------------------------------------------------------
# 1. Feature 0 - Login
# --------------------------------------------------------------------------
code, _, body = anon.get("/auth/login.php")
check("Login page renders", code == 200 and contains(body, "Welcome back", "Sign in"))
token = re.search(r'name="csrf_token" value="([0-9a-f]+)"', body).group(1)

code, _, body = anon.post("/auth/login.php", {"csrf_token": "bad", "email": "admin@cricket.local", "password": "Admin@123"})
check("Login rejects bad CSRF token", code == 200 and "security token" in body)

code, _, body = anon.post("/auth/login.php", {"csrf_token": token, "email": "admin@cricket.local", "password": "wrong-password"})
check("Login rejects wrong password", code == 200 and "Invalid email or password" in body)

code, _, body = anon.post("/auth/login.php", {"csrf_token": token, "email": "not-an-email", "password": "x"})
check("Login rejects invalid email format", code == 200 and "valid email" in body)

code, _, body = anon.post("/auth/login.php", {"csrf_token": token, "email": "", "password": ""})
check("Login rejects empty credentials", code == 200 and "enter both" in body)

code, h, _ = anon.post("/auth/login.php", {"csrf_token": token, "email": "admin@cricket.local", "password": "Admin@123"})
check("Admin login redirects to dashboard", code == 302 and h.get("Location") == "/dashboard.php", f"{code} {h.get('Location')}")

code, _, body = anon.get("/dashboard.php")
check("Dashboard renders for admin with flash", code == 200 and contains(body, "Welcome back", "Winter T20 Cup 2026", "Tournaments", "ADMIN"))

code, h, _ = anon.get("/auth/login.php")
check("Logged-in user visiting login is redirected", code == 302 and h.get("Location") == "/dashboard.php")

token = anon.csrf("/dashboard.php")

# --------------------------------------------------------------------------
# 2. Feature 1 - Tournaments
# --------------------------------------------------------------------------
code, _, body = anon.get("/tournaments/index.php")
check("Tournament list renders seeded data", code == 200 and contains(body, "Winter T20 Cup 2026", "CSE Premier League 2026", "Freshers&#039; Knockout Sixes 2026"))

code, _, body = anon.get("/tournaments/index.php?search=Premier")
check("Tournament search filters", code == 200 and contains(body, "CSE Premier League 2026") and "Winter T20 Cup 2026" not in body)

code, _, body = anon.get("/tournaments/index.php?search=zzzznomatch")
check("Tournament search empty state", code == 200 and "No tournaments match" in body)

code, _, body = anon.get("/tournaments/create.php")
check("Tournament create form renders", code == 200 and contains(body, 'name="tournament_name"', 'name="default_ball_limit"', 'name="no_result_points"'))

# invalid: end before start, ball limit 0, points 300, missing name
code, _, body = anon.post("/tournaments/create.php", {
    "csrf_token": token, "tournament_name": "", "match_format": "T20", "tournament_type": "League",
    "start_date": "2026-12-20", "end_date": "2026-12-10", "default_ball_limit": "0",
    "win_points": "300", "loss_points": "0", "tie_points": "1", "no_result_points": "1",
})
check("Tournament invalid input shows validation errors",
      code == 200 and contains(body, "Tournament name is required",
                               "End date must be on or after the start date",
                               "Ball limit must be a whole number between 1 and 65535",
                               "Win points must be a whole number between 0 and 255"),
      body[:200])

code, _, body = anon.post("/tournaments/create.php", {
    "csrf_token": "deadbeef", "tournament_name": "Bad CSRF Cup", "match_format": "T20", "tournament_type": "League",
    "start_date": "2026-12-20", "end_date": "2026-12-28", "default_ball_limit": "120",
    "win_points": "2", "loss_points": "0", "tie_points": "1", "no_result_points": "1",
})
check("Tournament create rejects bad CSRF", code == 200 and "security token" in body and db("SELECT COUNT(*) FROM tournament WHERE tournament_name='Bad CSRF Cup'") == "0")

code, h, _ = anon.post("/tournaments/create.php", {
    "csrf_token": token, "tournament_name": "QA Automation Cup 2026", "match_format": "T10", "tournament_type": "Knockout Invitational",
    "start_date": "2027-01-10", "end_date": "2027-01-12", "default_ball_limit": "60",
    "win_points": "2", "loss_points": "0", "tie_points": "1", "no_result_points": "1",
})
check("Create tournament redirects to list", code == 302 and h.get("Location") == "/tournaments/index.php", f"{code} {h.get('Location')}")
tid = db("SELECT tournament_id FROM tournament WHERE tournament_name='QA Automation Cup 2026'")
check("Created tournament stored in DB with created_by", tid != "" and db(f"SELECT CONCAT(match_format,'|',tournament_type,'|',default_ball_limit,'|',win_points,'|',created_by) FROM tournament WHERE tournament_id={tid}") == "T10|Knockout Invitational|60|2|1", tid)

code, _, body = anon.get("/tournaments/index.php")
check("Created tournament appears in list after redirect", code == 200 and "QA Automation Cup 2026" in body and "was created successfully" in body)

# edit
code, _, body = anon.get(f"/tournaments/edit.php?id={tid}")
check("Tournament edit form loads current values", code == 200 and contains(body, 'value="QA Automation Cup 2026"', 'value="60"', 'value="Knockout Invitational"'))

code, _, body = anon.post(f"/tournaments/edit.php?id={tid}", {
    "csrf_token": token, "tournament_name": "QA Automation Cup 2026 (Revised)", "match_format": "T20", "tournament_type": "League",
    "start_date": "2027-01-10", "end_date": "2027-01-05", "default_ball_limit": "120",
    "win_points": "3", "loss_points": "1", "tie_points": "1", "no_result_points": "1",
})
check("Tournament edit rejects end date before start and keeps old row", code == 200 and "End date must be on or after the start date" in body and db(f"SELECT end_date FROM tournament WHERE tournament_id={tid}") == "2027-01-12")

code, _, body = anon.post(f"/tournaments/edit.php?id={tid}", {
    "csrf_token": token, "tournament_name": "QA Automation Cup 2026 (Revised)", "match_format": "T20", "tournament_type": "League",
    "start_date": "2027-01-10", "end_date": "2027-01-20", "default_ball_limit": "120",
    "win_points": "3", "loss_points": "1", "tie_points": "1", "no_result_points": "1",
})
row = db(f"SELECT CONCAT(tournament_name,'|',match_format,'|',default_ball_limit,'|',win_points,'|',loss_points,'|',end_date) FROM tournament WHERE tournament_id={tid}")
check("Tournament edit saved", code == 302 and row == "QA Automation Cup 2026 (Revised)|T20|120|3|1|2027-01-20", f"{code} {row}")

code, h, _ = anon.get("/tournaments/edit.php?id=999999")
check("Tournament edit for missing id redirects with error", code == 302 and h.get("Location") == "/tournaments/index.php")

code, _, body = anon.get(f"/tournaments/view.php?id={tid}")
check("Tournament view renders details", code == 200 and contains(body, "QA Automation Cup 2026 (Revised)", "T20", "League", "120", "balls", "Win points"))

code, _, body = anon.get("/tournaments/view.php?id=1")
check("Seeded tournament view shows teams, groups, stages, fixtures", code == 200 and contains(body, "Northern Warriors", "Eastern Eagles", "Group A", "Group Stage", "Sher-e-Bangla National Cricket Stadium", "Dhaka", "status-completed"))

# Delete tournament with dependencies is blocked
code, h, _ = anon.post("/tournaments/delete.php", {"csrf_token": token, "tournament_id": "1"})
code2, _, body = anon.get(h.get("Location", "/tournaments/index.php"))
check("Delete tournament with dependencies blocked", code == 302 and "Cannot delete" in body and "team registrations" in body and db("SELECT COUNT(*) FROM tournament WHERE tournament_id=1") == "1", body[:300])

# GET delete is not allowed
code, h, _ = anon.get("/tournaments/delete.php?tournament_id=1")
check("GET delete endpoint does not delete", code == 302 and db("SELECT COUNT(*) FROM tournament WHERE tournament_id=1") == "1")

# Delete the QA tournament (no dependencies)
code, h, _ = anon.post("/tournaments/delete.php", {"csrf_token": token, "tournament_id": tid})
code2, _, body = anon.get(h.get("Location", "/tournaments/index.php"))
check("Delete tournament without dependencies succeeds", code == 302 and "was deleted" in body and db(f"SELECT COUNT(*) FROM tournament WHERE tournament_id={tid}") == "0", body[:300])

# --------------------------------------------------------------------------
# 3. Feature 2A - Teams
# --------------------------------------------------------------------------
code, _, body = anon.get("/teams/index.php")
check("Team list renders seeded teams", code == 200 and contains(body, "Northern Warriors", "Southern Strikers", "Eastern Eagles", "Western Wolves"))

code, _, body = anon.get("/teams/index.php?search=Eagles")
check("Team search filters", code == 200 and "Eastern Eagles" in body and "Northern Warriors" not in body)

code, _, body = anon.get("/teams/create.php")
check("Team create form renders", code == 200 and 'name="team_name"' in body and 'name="department"' in body)

code, _, body = anon.post("/teams/create.php", {"csrf_token": token, "team_name": "", "department": "X" * 101})
check("Team create validation", code == 200 and contains(body, "Team name is required", "Department may not exceed 100 characters"))

code, h, _ = anon.post("/teams/create.php", {"csrf_token": token, "team_name": "QA Test XI", "department": "Quality Assurance"})
check("Create team redirects to list", code == 302 and h.get("Location") == "/teams/index.php" and "was created successfully" in anon.get("/teams/index.php")[2], f"{code}")
team_id = db("SELECT team_id FROM team WHERE team_name='QA Test XI'")
check("Created team stored with department", team_id != "" and db(f"SELECT department FROM team WHERE team_id={team_id}") == "Quality Assurance")

# Team with null department
code, h, _ = anon.post("/teams/create.php", {"csrf_token": token, "team_name": "QA No Dept XI", "department": ""})
team_id2 = db("SELECT team_id FROM team WHERE team_name='QA No Dept XI'")
check("Team can be created without department (NULL)", team_id2 != "" and db(f"SELECT department IS NULL FROM team WHERE team_id={team_id2}") == "1", team_id2)

code, _, body = anon.get(f"/teams/edit.php?id={team_id}")
check("Team edit form loads current values", code == 200 and contains(body, 'value="QA Test XI"', 'value="Quality Assurance"'))

code, h, _ = anon.post(f"/teams/edit.php?id={team_id}", {"csrf_token": token, "team_name": "QA Test XI Renamed", "department": "QA Labs"})
check("Team edit saved", code == 302 and db(f"SELECT CONCAT(team_name,'|',department) FROM team WHERE team_id={team_id}") == "QA Test XI Renamed|QA Labs")

# Delete seeded team with registrations -> blocked
code, h, _ = anon.post("/teams/delete.php", {"csrf_token": token, "team_id": "1"})
body = anon.get(h.get("Location", "/teams/index.php"))[2]
check("Delete team with registrations blocked", "Cannot delete" in body and "tournament" in body and db("SELECT COUNT(*) FROM team WHERE team_id=1") == "1", body[:200])

# --------------------------------------------------------------------------
# 4. Feature 2B - Tournament team registration
# --------------------------------------------------------------------------
code, _, body = anon.get("/teams/registrations.php")
check("Registrations page renders grouped by tournament", code == 200 and contains(body, "Winter T20 Cup 2026", "CSE Premier League 2026", "Freshers&#039; Knockout Sixes 2026", "Registered", "Rafiq Ahmed"))

code, _, body = anon.get("/teams/registrations.php?tournament_id=1")
check("Registrations filter by tournament", code == 200 and contains(body, "Showing 4 registrations", "Northern Warriors") and "Freshers&#039; Knockout Sixes 2026" not in body.split("<h2>")[1].split("</h2>")[0])

code, _, body = anon.get(f"/teams/register.php?tournament_id=1&team_id={team_id}")
check("Register page preselects tournament & team", code == 200 and f'value="{team_id}" selected' in body and 'value="1" selected' in body)

code, _, body = anon.post("/teams/register.php", {
    "csrf_token": token, "tournament_id": "1", "team_id": str(team_id),
    "manager_name": "", "registered_at": "not-a-date",
})
check("Registration validation errors", code == 200 and contains(body, "Manager name is required", "valid registration date and time"))

code, h, _ = anon.post("/teams/register.php", {
    "csrf_token": token, "tournament_id": "1", "team_id": str(team_id),
    "manager_name": "QA Manager", "registered_at": "2026-12-16T10:30",
})
check("Register team redirects to filtered registrations", code == 302 and h.get("Location") == "/teams/registrations.php?tournament_id=1", f"{code} {h.get('Location')}")
body = anon.get(h.get("Location"))[2]
check("New registration visible with success flash", "QA Test XI Renamed" in body and "was registered" in body and "QA Manager" in body)
entry_id = db(f"SELECT entry_id FROM team_entry WHERE tournament_id=1 AND team_id={team_id}")
check("Registration stored in TEAM_ENTRY with timestamp", entry_id != "" and db(f"SELECT CONCAT(manager_name,'|',registered_at) FROM team_entry WHERE entry_id={entry_id}") == "QA Manager|2026-12-16 10:30:00", entry_id)

# Duplicate registration (same tournament + team) rejected
code, _, body = anon.post("/teams/register.php", {
    "csrf_token": token, "tournament_id": "1", "team_id": str(team_id),
    "manager_name": "Another Manager", "registered_at": "2026-12-16T11:00",
})
check("Duplicate team registration rejected", code == 200 and "already registered in the selected tournament" in body and db(f"SELECT COUNT(*) FROM team_entry WHERE tournament_id=1 AND team_id={team_id}") == "1")

# Same team in a different tournament is allowed
code, h, _ = anon.post("/teams/register.php", {
    "csrf_token": token, "tournament_id": "3", "team_id": str(team_id),
    "manager_name": "QA Manager", "registered_at": "2026-12-16T12:00",
})
entry_id_t3 = db(f"SELECT entry_id FROM team_entry WHERE tournament_id=3 AND team_id={team_id}")
check("Same team can register in a different tournament", code == 302 and entry_id_t3 != "", f"{code} {entry_id_t3}")

# Seeded duplicate (team 1 already in tournament 1)
code, _, body = anon.post("/teams/register.php", {
    "csrf_token": token, "tournament_id": "1", "team_id": "1",
    "manager_name": "Dup", "registered_at": "2026-12-16T12:00",
})
check("Seeded duplicate registration rejected", code == 200 and "already registered" in body)

# Invalid FK ids
code, _, body = anon.post("/teams/register.php", {
    "csrf_token": token, "tournament_id": "99999", "team_id": "99999",
    "manager_name": "Ghost", "registered_at": "2026-12-16T12:00",
})
check("Registration with nonexistent tournament/team rejected", code == 200 and contains(body, "selected tournament no longer exists", "selected team no longer exists") and db("SELECT COUNT(*) FROM team_entry WHERE manager_name='Ghost'") == "0")

# Delete team while still registered -> blocked
code, h, _ = anon.post("/teams/delete.php", {"csrf_token": token, "team_id": str(team_id)})
body = anon.get(h.get("Location", "/teams/index.php"))[2]
check("Delete registered team blocked", "Cannot delete" in body and db(f"SELECT COUNT(*) FROM team WHERE team_id={team_id}") == "1")

# Unregister (delete registration) - add squad member to check cascade message first
code, _, body = anon.get("/teams/registrations.php?tournament_id=3")
check("Admin sees Remove registration button", "teams/unregister.php" in body and "Remove" in body)

code, _, body = anon.get("/teams/unregister.php")
check("GET unregister blocked", code == 302)

code, h, _ = anon.post("/teams/unregister.php", {"csrf_token": token, "entry_id": entry_id_t3})
body = anon.get(h.get("Location", "/teams/registrations.php"))[2]
check("Unregister succeeds", code == 302 and "was removed" in body and db(f"SELECT COUNT(*) FROM team_entry WHERE entry_id={entry_id_t3}") == "0", body[:300])

# remove registration in tournament 1 as well so team can be deleted later
code, h, _ = anon.post("/teams/unregister.php", {"csrf_token": token, "entry_id": entry_id})
check("Second unregister succeeds", db(f"SELECT COUNT(*) FROM team_entry WHERE entry_id={entry_id}") == "0")

# Seeded entry used by fixtures cannot be removed
code, h, _ = anon.post("/teams/unregister.php", {"csrf_token": token, "entry_id": "1"})
body = anon.get(h.get("Location", "/teams/registrations.php"))[2]
check("Unregister blocked when fixtures reference entry", "Cannot remove" in body and db("SELECT COUNT(*) FROM team_entry WHERE entry_id=1") == "1", body[:250])

# XSS escaping check: team name is escaped in output and confirm contains team name
code, h, _ = anon.post("/teams/create.php", {"csrf_token": token, "team_name": "<script>alert('xss')</script> XI", "department": "<b>dept</b>"})
xss_id = db("SELECT team_id FROM team WHERE team_name LIKE '%alert(%'")
body = anon.get("/teams/index.php?search=alert")[2]
check("Team names are HTML-escaped in list", "<script>alert('xss')</script>" not in body and "&lt;script&gt;alert(&#039;xss&#039;)&lt;/script&gt; XI" in body and "&lt;b&gt;dept&lt;/b&gt;" in body)

# Delete unregistered QA teams
code, h, _ = anon.post("/teams/delete.php", {"csrf_token": token, "team_id": str(team_id)})
body = anon.get(h.get("Location", "/teams/index.php"))[2]
check("Delete team with no registrations succeeds", "was deleted" in body and db(f"SELECT COUNT(*) FROM team WHERE team_id={team_id}") == "0", body[:200])
code, h, _ = anon.post("/teams/delete.php", {"csrf_token": token, "team_id": str(team_id2)})
code, h, _ = anon.post("/teams/delete.php", {"csrf_token": token, "team_id": str(xss_id)})
check("QA teams cleaned up", db("SELECT COUNT(*) FROM team WHERE team_name LIKE 'QA %' OR team_name LIKE '%alert(%'") == "0")

# --------------------------------------------------------------------------
# 5. Feature 3A - Players
# --------------------------------------------------------------------------
code, _, body = anon.get("/players/index.php")
check("Player list renders seeded players", code == 200 and contains(body, "Arif Hossain", "Mahedi Hasan", "Batter", "Bowler"))

code, _, body = anon.get("/players/index.php?search=Hossain")
check("Player search filters", code == 200 and "Arif Hossain" in body and "Mehdi Hasan" not in body)

code, _, body = anon.get("/players/create.php")
check("Player create form renders", code == 200 and contains(body, 'name="player_name"', 'name="date_of_birth"', 'name="playing_role"', 'name="batting_style"', 'name="bowling_style"'))

code, _, body = anon.post("/players/create.php", {
    "csrf_token": token, "player_name": "", "date_of_birth": "2099-01-01",
    "playing_role": "Hacker", "batting_style": "Both", "bowling_style": "Spin",
})
check("Player validation errors", code == 200 and contains(body, "Player name is required", "cannot be in the future", "Please select a valid playing role", "Please select a valid batting style", "Please select a valid bowling style"))

code, _, body = anon.post("/players/create.php", {
    "csrf_token": token, "player_name": "QA Bowler", "date_of_birth": "1998-05-14",
    "playing_role": "Bowler", "batting_style": "Right-handed", "bowling_style": "Right-arm fast",
})
check("Player create redirects to list", code == 302 and "was registered successfully" in anon.get("/players/index.php")[2])
pid = db("SELECT player_id FROM player WHERE player_name='QA Bowler'")
check("Player stored in DB", pid != "" and db(f"SELECT CONCAT(date_of_birth,'|',playing_role,'|',batting_style,'|',bowling_style) FROM player WHERE player_id={pid}") == "1998-05-14|Bowler|Right-handed|Right-arm fast")

# Player with empty bowling style (NULL) - used for squad tests
code, _, body = anon.post("/players/create.php", {
    "csrf_token": token, "player_name": "QA Batter", "date_of_birth": "2000-02-29",
    "playing_role": "Batter", "batting_style": "Left-handed", "bowling_style": "",
})
pid3 = db("SELECT player_id FROM player WHERE player_name='QA Batter'")
check("Player created with NULL bowling style", pid3 != "" and db(f"SELECT bowling_style IS NULL FROM player WHERE player_id={pid3}") == "1")

code, _, body = anon.get(f"/players/edit.php?id={pid}")
check("Player edit form loads values", code == 200 and contains(body, 'value="QA Bowler"', 'value="1998-05-14"') and 'value="Right-arm fast" selected' in body)

code, h, _ = anon.post(f"/players/edit.php?id={pid}", {
    "csrf_token": token, "player_name": "QA All-rounder", "date_of_birth": "1997-03-02",
    "playing_role": "All-rounder", "batting_style": "Right-handed", "bowling_style": "Left-arm orthodox",
})
check("Player edit saved", db(f"SELECT CONCAT(player_name,'|',playing_role,'|',bowling_style) FROM player WHERE player_id={pid}") == "QA All-rounder|All-rounder|Left-arm orthodox")

# Delete seeded player used in squads -> blocked
code, h, _ = anon.post("/players/delete.php", {"csrf_token": token, "player_id": "1"})
body = anon.get(h.get("Location", "/players/index.php"))[2]
check("Delete player used in squads/lineups blocked", "Cannot delete" in body and "squad" in body and db("SELECT COUNT(*) FROM player WHERE player_id=1") == "1", body[:250])

# Create temp player then delete
code, _, _ = anon.post("/players/create.php", {
    "csrf_token": token, "player_name": "QA Temp Player", "date_of_birth": "2002-01-01",
    "playing_role": "Wicket-keeper", "batting_style": "Right-handed", "bowling_style": "",
})
temp_pid = db("SELECT player_id FROM player WHERE player_name='QA Temp Player'")
code, h, _ = anon.post("/players/delete.php", {"csrf_token": token, "player_id": temp_pid})
body = anon.get(h.get("Location", "/players/index.php"))[2]
check("Delete unused player succeeds", "was deleted" in body and db(f"SELECT COUNT(*) FROM player WHERE player_id={temp_pid}") == "0", body[:200])

# --------------------------------------------------------------------------
# 6. Feature 3B - Squad management
# --------------------------------------------------------------------------
code, _, body = anon.get("/players/squad.php")
check("Squad page defaults to first entry", code == 200 and contains(body, "Team squads", "Team entry #", "Squad list", "Add player to squad", "Captain"))

code, _, body = anon.get("/players/squad.php?entry_id=5")
check("Squad page for entry 5 renders", code == 200 and contains(body, "CSE Premier League 2026", "Northern Warriors", "Rafiq Ahmed", "Captain"))

code, h, _ = anon.get("/players/squad.php?entry_id=999999")
check("Squad page invalid entry redirects with flash", code == 302)

# Determine jerseys in entry 5
used5 = set(db("SELECT jersey_number FROM squad_member WHERE entry_id=5").split())
free1 = next(n for n in range(60, 999) if str(n) not in used5)
free2 = next(n for n in range(free1 + 1, 999) if str(n) not in used5)
old_captain = db("SELECT player_id FROM squad_member WHERE entry_id=5 AND is_captain=1")

# Validation errors
code, _, body = anon.post("/players/squad.php?entry_id=5", {
    "csrf_token": token, "action": "add", "entry_id": "5", "player_id": str(pid), "jersey_number": "0",
})
check("Squad add rejects jersey 0", code == 200 and "between 1 and 999" in body)

code, _, body = anon.post("/players/squad.php?entry_id=5", {
    "csrf_token": token, "action": "add", "entry_id": "5", "player_id": "", "jersey_number": "1000",
})
check("Squad add rejects invalid player and jersey 1000", code == 200 and contains(body, "Please select a player", "between 1 and 999"))

# Add QA All-rounder to entry 5
code, h, body = anon.post("/players/squad.php?entry_id=5", {
    "csrf_token": token, "action": "add", "entry_id": "5", "player_id": str(pid), "jersey_number": str(free1),
})
body = anon.get("/players/squad.php?entry_id=5")[2]
check("Add player to squad succeeds", code == 302 and "was added to the squad" in body and db(f"SELECT CONCAT(jersey_number,'|',is_captain) FROM squad_member WHERE entry_id=5 AND player_id={pid}") == f"{free1}|0", f"{code} {body[:300]}")

# Duplicate player in same squad
code, _, body = anon.post("/players/squad.php?entry_id=5", {
    "csrf_token": token, "action": "add", "entry_id": "5", "player_id": str(pid), "jersey_number": str(free2),
})
check("Duplicate player in same squad rejected", code == 200 and "already part of the selected squad" in body and db(f"SELECT COUNT(*) FROM squad_member WHERE entry_id=5 AND player_id={pid}") == "1")

# Duplicate jersey in same squad (use player not yet in this squad)
avail = db("SELECT p.player_id FROM player p WHERE NOT EXISTS (SELECT 1 FROM squad_member sm WHERE sm.entry_id=5 AND sm.player_id=p.player_id) AND p.player_name NOT LIKE 'QA %' LIMIT 1")
code, _, body = anon.post("/players/squad.php?entry_id=5", {
    "csrf_token": token, "action": "add", "entry_id": "5", "player_id": avail, "jersey_number": str(free1),
})
check("Duplicate jersey number in same squad rejected", code == 200 and "is already used in this squad" in body and db(f"SELECT COUNT(*) FROM squad_member WHERE entry_id=5 AND jersey_number={free1}") == "1")

# Set captain, check previous demoted
code, h, body = anon.post("/players/squad.php?entry_id=5", {
    "csrf_token": token, "action": "set_captain", "entry_id": "5", "player_id": str(pid),
})
body = anon.get("/players/squad.php?entry_id=5")[2]
check("Set captain succeeds and releases previous captain", code == 302 and "is now the squad captain" in body and db("SELECT COUNT(*) FROM squad_member WHERE entry_id=5 AND is_captain=1") == "1" and db("SELECT player_id FROM squad_member WHERE entry_id=5 AND is_captain=1") == str(pid) and db(f"SELECT is_captain FROM squad_member WHERE entry_id=5 AND player_id={old_captain}") == "0", f"{code} {body[:300]}")

# Invalid: set captain on non-member
code, _, body = anon.post("/players/squad.php?entry_id=5", {
    "csrf_token": token, "action": "set_captain", "entry_id": "5", "player_id": "999999",
})
check("Set captain on non-member gives error flash", "not part of this squad" in anon.get("/players/squad.php?entry_id=5")[2])

# Add second QA player as captain directly
code, h, body = anon.post("/players/squad.php?entry_id=5", {
    "csrf_token": token, "action": "add", "entry_id": "5", "player_id": str(pid3), "jersey_number": str(free2), "is_captain": "1",
})
body = anon.get("/players/squad.php?entry_id=5")[2]
check("Add player as captain demotes existing captain in same transaction", code == 302 and "as captain" in body and db("SELECT COUNT(*) FROM squad_member WHERE entry_id=5 AND is_captain=1") == "1" and db("SELECT player_id FROM squad_member WHERE entry_id=5 AND is_captain=1") == str(pid3) and db(f"SELECT is_captain FROM squad_member WHERE entry_id=5 AND player_id={pid}") == "0", f"{code} {body[:300]}")

# Removing non-captain
code, h, body = anon.post("/players/squad.php?entry_id=5", {
    "csrf_token": token, "action": "remove", "entry_id": "5", "player_id": str(pid),
})
body = anon.get("/players/squad.php?entry_id=5")[2]
check("Remove non-captain from squad", code == 302 and "was removed from the squad" in body and db(f"SELECT COUNT(*) FROM squad_member WHERE entry_id=5 AND player_id={pid}") == "0", f"{code} {body[:200]}")

# Removing captain warns
code, h, body = anon.post("/players/squad.php?entry_id=5", {
    "csrf_token": token, "action": "remove", "entry_id": "5", "player_id": str(pid3),
})
body = anon.get("/players/squad.php?entry_id=5")[2]
check("Remove captain leaves squad with no captain", code == 302 and "now has no captain" in body and db("SELECT COUNT(*) FROM squad_member WHERE entry_id=5 AND is_captain=1") == "0", f"{code} {body[:200]}")

# Remove non-member
code, _, body = anon.post("/players/squad.php?entry_id=5", {
    "csrf_token": token, "action": "remove", "entry_id": "5", "player_id": str(pid3),
})
check("Remove non-member gives error flash", "not part of this squad" in anon.get("/players/squad.php?entry_id=5")[2])

# Unknown action
code, h, _ = anon.post("/players/squad.php?entry_id=5", {"csrf_token": token, "action": "explode", "entry_id": "5", "player_id": str(pid)})
check("Unknown squad action rejected", code == 302 and "Unknown squad action" in anon.get("/players/squad.php?entry_id=5")[2])

# Bad CSRF on squad action
code, _, body = anon.post("/players/squad.php?entry_id=5", {"csrf_token": "nope", "action": "remove", "entry_id": "5", "player_id": old_captain})
check("Squad action rejects bad CSRF", db(f"SELECT COUNT(*) FROM squad_member WHERE entry_id=5 AND player_id={old_captain}") == "1")

# Multi-entry: same player in a different team entry (player 1 exists in entry 5? pick a player already in entry 5 and ensure absent from entry 8)
multi_pid = db("SELECT sm.player_id FROM squad_member sm WHERE sm.entry_id=5 AND NOT EXISTS (SELECT 1 FROM squad_member s2 WHERE s2.entry_id=8 AND s2.player_id=sm.player_id) LIMIT 1")
if multi_pid:
    code, _, body = anon.post("/players/squad.php?entry_id=8", {
        "csrf_token": token, "action": "add", "entry_id": "8", "player_id": multi_pid, "jersey_number": "55",
    })
    cnt = db(f"SELECT COUNT(*) FROM squad_member WHERE player_id={multi_pid}")
    entries = db(f"SELECT COUNT(DISTINCT entry_id) FROM squad_member WHERE player_id={multi_pid}")
    check("Same player can belong to squads of multiple team entries", code == 302 and int(entries) >= 2, f"{code} {cnt} {entries}")
    # cleanup this multi-entry assignment so seed has no duplicates? keep for now, reset later
else:
    check("Multi-entry test setup found no player", False)

# --------------------------------------------------------------------------
# 7. Organizer role restrictions
# --------------------------------------------------------------------------
org = Client()
code, _, body = org.get("/auth/login.php")
otoken = re.search(r'name="csrf_token" value="([0-9a-f]+)"', body).group(1)
code, h, _ = org.post("/auth/login.php", {"csrf_token": otoken, "email": "organizer@cricket.local", "password": "Organizer@123"})
check("Organizer login succeeds", code == 302 and h.get("Location") == "/dashboard.php")
code, _, body = org.get("/dashboard.php")
check("Organizer dashboard shows ORGANIZER role", code == 200 and "ORGANIZER" in body)

code, _, body = org.get("/tournaments/create.php")
check("Organizer can open create tournament", code == 200)
otoken = re.search(r'name="csrf_token" value="([0-9a-f]+)"', body).group(1)

code, h, _ = org.post("/tournaments/delete.php", {"csrf_token": otoken, "tournament_id": "1"})
body = org.get(h.get("Location", "/dashboard.php"))[2]
check("Organizer cannot delete tournament (redirected with error)", code == 302 and "Only administrators" in body and db("SELECT COUNT(*) FROM tournament WHERE tournament_id=1") == "1", f"{code} {body[:200]}")

for path, field, val in [("/teams/delete.php", "team_id", "4"), ("/players/delete.php", "player_id", "12"),
                         ("/teams/unregister.php", "entry_id", "9")]:
    code, h, _ = org.post(path, {"csrf_token": otoken, field: val})
    check(f"Organizer blocked from {path}", code == 302 and h.get("Location") == "/dashboard.php")

code, _, body = org.get("/teams/index.php")
check("Organizer list pages have no delete buttons", code == 200 and "teams/delete.php" not in body and "Northern Warriors" in body)
code, _, body = org.get("/tournaments/index.php")
check("Organizer tournament list has no delete forms", code == 200 and "tournaments/delete.php" not in body)
code, _, body = org.get("/teams/registrations.php")
check("Organizer registrations page has no remove buttons", code == 200 and "teams/unregister.php" not in body)

# Organizer can create tournament & register team
code, h, _ = org.post("/tournaments/create.php", {
    "csrf_token": otoken, "tournament_name": "Organizer QA Cup", "match_format": "T20", "tournament_type": "Invitational",
    "start_date": "2027-02-01", "end_date": "2027-02-05", "default_ball_limit": "120",
    "win_points": "2", "loss_points": "0", "tie_points": "1", "no_result_points": "1",
})
check("Organizer can create tournament", code == 302 and db("SELECT COUNT(*) FROM tournament WHERE tournament_name='Organizer QA Cup'") == "1", f"{code}")

# Organizer logout
code, _, body = org.get("/dashboard.php")
otoken = re.search(r'name="csrf_token" value="([0-9a-f]+)"', body).group(1)
code, h, _ = org.post("/auth/logout.php", {"csrf_token": "bad"})
check("Logout rejects bad CSRF", code == 302 and h.get("Location") == "/dashboard.php")
code, h, _ = org.post("/auth/logout.php", {"csrf_token": otoken})
check("Logout redirects to login with logged_out flag", code == 302 and h.get("Location") == "/auth/login.php?logged_out=1", f"{code} {h.get('Location')}")
code, _, body = org.get("/auth/login.php?logged_out=1")
check("Logged-out landing shows signed out message", code == 200 and "signed out successfully" in body)
code, h, _ = org.get("/dashboard.php")
check("After logout dashboard redirects to login", code == 302 and h.get("Location") == "/auth/login.php")

# Admin logout
token = anon.csrf("/dashboard.php")
code, h, _ = anon.post("/auth/logout.php", {"csrf_token": token})
check("Admin logout succeeds", code == 302 and h.get("Location") == "/auth/login.php?logged_out=1")
code, h, _ = anon.get("/dashboard.php")
check("Admin session ended", code == 302 and h.get("Location") == "/auth/login.php")

# --------------------------------------------------------------------------
# Summary
# --------------------------------------------------------------------------
failed = [n for n, ok in results if not ok]
print("\n" + "=" * 60)
print(f"TOTAL: {len(results)}  PASSED: {len(results) - len(failed)}  FAILED: {len(failed)}")
if failed:
    print("Failed tests:")
    for n in failed:
        print(" - " + n)
sys.exit(1 if failed else 0)

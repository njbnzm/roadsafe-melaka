# Moving RoadSafe to the lecturer's Live Query Kit

> **Done.** The switch is built: see docs/DEPLOY-EXABYTES.md for the steps to put it online. This file is the original plan and comparison.

This compares the lecturer's **WS2 Live Query Kit** (Hub API + ngrok + PHP gateway) with how RoadSafe works today, and lists every step to switch over. Nothing has been changed in the code yet.

---

## 1. Short answer

Yes, it is different. Today the website runs on **one laptop** and talks **directly** to all five databases. The kit wants the website **online on Exabytes**, with the three laptop databases reached through a **Hub API** on one laptop, published to the internet by **ngrok**.

```
TODAY                                         LECTURER'S KIT
-----                                         --------------
Najib's laptop                                Exabytes server (public URL)
  Laravel website                               Online UI (PHP)  --localhost-->  MySQL (Users, Cases)
   | direct SQL over the network                  | HTTPS + API key
   +--> MySQL Users      (Exabytes)               v
   +--> MySQL Cases      (Exabytes)             ngrok tunnel (fixed https://....ngrok-free.app)
   +--> SQL Server Report (ZeroTier)              |
   +--> PostgreSQL Inspection (ZeroTier)          v
   +--> PostgreSQL Enforcement (ZeroTier)       Host laptop: Hub API (Python FastAPI)
                                                  | direct SQL over ZeroTier
Teammates open http://ZeroTier-IP:8000            +--> SQL Server Report
(only people on ZeroTier can see it)              +--> PostgreSQL Inspection
                                                  +--> PostgreSQL Enforcement
                                                Anyone opens https://your-domain/...
```

---

## 2. How our five databases fit the kit

| Our module | DBMS / where | Kit role | How the website reaches it |
|---|---|---|---|
| User Management | MySQL, Exabytes | "MySQL on the Exabytes server" (Part 3.1) | Directly, `localhost` on the same server |
| Accident Case | MySQL, Exabytes | Same as above | Directly, `localhost` |
| Accident Report | SQL Server, Windows laptop | Hub source `report` (type `mssql`) | Through the Hub API |
| Road Inspection | PostgreSQL, Windows laptop | Hub source `inspection` (type `postgresql`) | Through the Hub API |
| Traffic Enforcement | PostgreSQL, Ubuntu VM | Hub source `enforcement` (type `postgresql`) | Through the Hub API |

The kit's example has `pg, mssql, maria, mysql`. Those are only example names. `SOURCES=` accepts any ids, so ours would be `SOURCES=report,inspection,enforcement`, each with its own `REPORT_*`, `INSPECTION_*`, `ENFORCEMENT_*` block. We have no MariaDB and no "MySQL local", so those parts of the guide do not apply to us.

---

## 3. What stays the same

- **All five databases, tables, columns, dummy data and the ERD alignment.** The kit does not change any schema. The `01/02/03` SQL scripts stay.
- **ZeroTier.** Still used between the Host laptop and the members' databases.
- **The Exabytes MySQL databases (Users, Cases).** The website reads and writes them directly, like now. Only the host changes to `localhost` because the website will sit on the same server.
- **The website itself (Laravel, Blade pages, design, routes, sign-in, roles, audit trail, maps, forms).** Everything the user sees stays.
- **The AI model** (`ai/predict_hotspots.py`). Same logic. Only where it runs and how it connects changes (step 9).
- **Each member's DBeaver setup and firewall rules.** The kit uses the same ports and ZeroTier range.

## 4. What has to change

| Area | Today | With the kit |
|---|---|---|
| Where the website runs | Najib's laptop, `php artisan serve` | Exabytes cPanel hosting, public URL |
| Who can open it | Only people on ZeroTier | Anyone with the link |
| Report / Inspection / Enforcement access | Laravel sends SQL straight to each DB | Laravel calls the Hub API by **query name**; only SQL written in `queries.py` can run |
| SQL for those three DBs | Built in PHP (Laravel query builder) | Written once per query in `queries.py`, in each DB's own dialect, with `?` placeholders |
| PHP drivers needed on the web server | `pdo_mysql`, `pdo_sqlsrv`, `pdo_pgsql` | Only `pdo_mysql` and `curl` (Exabytes has these) |
| Extra software | None | Host laptop: Python 3.11+, ODBC Driver 18 for SQL Server, ngrok |
| Database login for the website | `roadsafe_web` (your own name) | Kit calls it `ws2_api`, with `SELECT, INSERT, UPDATE, DELETE, EXECUTE` only |
| Secrets | `web/.env` on one laptop | Hub `.env` on the Host laptop **and** the website `.env` on Exabytes (hub URL + API key) |
| Daily start-up | Start `php artisan serve` | Host starts the API, then ngrok. The website is always on (Exabytes) |
| Daily automatic backup | `php artisan schedule:work` on the laptop | cPanel **Cron Job** running `php artisan schedule:run` every minute |

---

## 5. Limits of the Hub API that affect our code

These matter because our pages do more than the kit's simple `report` example. The kit says **do not edit `main.py`**, so we work around them in our own code.

1. **Only named queries.** Every SELECT, INSERT, UPDATE on Report, Inspection and Enforcement must be listed in `queries.py`. Today those three databases are used in about **51 places across 9 controllers**, plus the backup feature. Each becomes a named query or action, around 55 to 65 entries in total.
2. **One statement per action, auto-committed.** No transaction across two statements. Where we write two rows together (submitting a report writes `ACCIDENT_REPORT` + `ACCIDENT_LOCATION`; verifying writes `ACCIDENT_VERIFY` + updates `ACCIDENT_REPORT`), we wrap them in a **stored procedure** in that database and call it as one action (`EXEC sp_submit_report ?, ?, ...` on SQL Server, `CALL sp_...(?, ...)` on PostgreSQL). The lecturer's guide already shows this pattern.
3. **Actions do not return data.** An INSERT action returns only "rows affected", not the new ID. Our IDs are `RPT0042`-style, worked out as "highest + 1". So the website first runs a `next_id` query, then the insert action with that ID. If two people insert at the same instant one fails with a duplicate key and the page asks them to try again (very unlikely in a demo).
4. **Every parameter is required.** The API rejects an empty value (`400 Missing parameter`). Optional filters (status, type, search) need a "match all" value, written in SQL as `(? = 'all' OR status = ?)`, or a separate query per filter.
5. **Max rows per call** (`MAX_ROWS`, default 500, changeable in the Hub `.env`). Lists use `LIMIT ? OFFSET ?` (PostgreSQL) or `OFFSET ? ROWS FETCH NEXT ? ROWS ONLY` (SQL Server) plus a `count_...` query for page numbers.
6. **Results come back as JSON.** Dates arrive as text (`2026-11-05T08:14:00`), decimals as numbers. Our pages already parse dates with Carbon, so this is fine once rows are turned back into objects.
7. **Speed.** Every Hub call goes Exabytes → ngrok → Host laptop → ZeroTier → database. Expect about 0.3 to 1 second per call. Pages that read several laptop databases (case details, police dashboard, hotspot map) should combine calls where possible.
8. **ngrok free limits.** About 20,000 requests and 1 GB a month. Normal use is fine; do not auto-refresh pages every few seconds.
9. **The Host laptop is a single point of failure.** If it sleeps or ngrok closes, Report / Inspection / Enforcement panels show "can't be loaded right now", while Users and Cases keep working. The current site already shows per-panel errors, so this keeps working the same way.

---

## 6. Decisions the group must make first

1. **Who is the Host?** One member whose laptop is reliable and can stay on during the showcase (5 January 2027). They also keep their own database. Najib is a natural choice: his laptop already reaches every database over ZeroTier and already has Python for the AI model.
2. **Can Exabytes run Laravel?** Check in cPanel (step 1 below). If yes, we keep the current website and only swap the database layer (recommended, much less work). If not, the website would have to be rebuilt as plain PHP pages like the kit's `demo.php`, which is a much bigger job.
3. **Database maintenance (backup and restore) for the laptop databases.** Backing up through the Hub is fine (one `dump_<table>` query per table). Restoring through the Hub means one call per row, which is slow. Options: (a) restore only the two Exabytes databases from the website, and each laptop member restores theirs from their own backup tool; (b) keep full restore and accept it is slow. Recommended: (a).
4. **Database triggers.** The kit's showcase checklist mentions "a live write (with trigger / audit)". Our audit trail is written by the website into `AUDIT_LOG`. If the lecturer expects a **trigger inside a database**, each laptop member adds one small trigger (for example, Enforcement logs every new violation into an audit table). Ask the lecturer if this is required.

---

## 7. Step-by-step

### Step 1. Check Exabytes (whoever has cPanel)
1. cPanel → **Select PHP Version** (or MultiPHP Manager): choose **PHP 8.3** (what Exabytes offers) with `pdo_mysql`, `curl`, `mbstring`, `openssl`, `fileinfo`, `zip`. `web/composer.json` is pinned to PHP 8.3 (`config.platform.php`), so `composer install` always picks packages that run on 8.3, even on a laptop with PHP 8.4.
2. Check whether cPanel has **Terminal** or SSH access (makes deployment easier; not strictly needed).
3. Check **Cron Jobs** exists (for the daily backup).
4. Find out the website address and folder the group may use (for example `public_html/roadsafe`).
5. Note both full MySQL database names and users (`cpaneluser_...`).

### Step 2. Everyone: ZeroTier and the group sheet (kit Part 2)
1. Everyone stays on the current ZeroTier network. Write each member's ZeroTier IP and the network range in the group sheet (kit 2.2).
2. Agree the Host (decision 1).

### Step 3. Laptop database members: the API login (kit Part 3)
For **Report (SQL Server)**, **Inspection (PostgreSQL)** and **Enforcement (PostgreSQL, Ubuntu)**:
1. Create (or reuse) a login for the Hub, named `ws2_api` as in the kit, with **SELECT, INSERT, UPDATE, DELETE, EXECUTE** on your RoadSafe database only. Your existing RoadSafe database and tables stay. You do **not** create the kit's practice `report` table unless you want to test first.
2. Network and firewall: most of you did this already for the current setup (TEAM-GUIDE Part B). Check: SQL Server TCP/IP on fixed port 1433 + mixed mode; PostgreSQL `listen_addresses='*'` + `pg_hba.conf` line for the ZeroTier range + `ws2_api`; firewall allows the ZeroTier range.
3. PostgreSQL members: after creating new tables or functions, re-run the GRANT lines (kit 3.3).
4. Test from the **Host laptop** with DBeaver using your ZeroTier IP and `ws2_api`. If DBeaver connects, the Hub will too.
5. Send your ZeroTier IP, port, database name and user to the Host; send the password privately.

The two **Exabytes MySQL** owners do nothing here. The website will use `localhost`.

### Step 4. Stored procedures for multi-row writes (laptop members, SQL I will write)
Add to each `03_procedures.sql`:
- **Report (SQL Server):** `sp_submit_report` (report + location in one go), `sp_verify_report` (verify row + report status), `sp_reject_report`. Each starts with `SET NOCOUNT ON;`.
- **Inspection (PostgreSQL):** only if a write needs two statements (most are single inserts or updates).
- **Enforcement (PostgreSQL):** same.
Members re-run their `03_procedures.sql` and the GRANT EXECUTE line.

### Step 5. Host laptop: install the Hub (kit Part 4)
1. Install **Python 3.11+**, **Microsoft ODBC Driver 18 for SQL Server**, and **ngrok**.
2. Put the kit's `host-api` folder in the repo as `hub/` (so the group's `queries.py` is version-controlled; `.env` stays ignored).
3. `python -m venv venv`, `venv\Scripts\activate`, `pip install -r requirements.txt`.
4. Copy `.env.example` to `.env`. Generate the API key (`python -c "import secrets; print(secrets.token_urlsafe(32))"`). Fill:
   ```
   GROUP_NAME=Group 14 - RoadSafe Melaka
   API_KEY=<generated>
   MAX_ROWS=2000
   SOURCES=report,inspection,enforcement

   REPORT_LABEL=Accident Report - SQL Server
   REPORT_TYPE=mssql
   REPORT_HOST=<ZeroTier IP>
   REPORT_PORT=1433
   REPORT_NAME=roadsafe_report
   REPORT_USER=ws2_api
   REPORT_PASSWORD=<private>
   REPORT_DRIVER=ODBC Driver 18 for SQL Server

   INSPECTION_LABEL=Road Inspection - PostgreSQL
   INSPECTION_TYPE=postgresql
   INSPECTION_HOST=<ZeroTier IP>
   ... (same pattern)

   ENFORCEMENT_LABEL=Traffic Enforcement - PostgreSQL (Ubuntu)
   ENFORCEMENT_TYPE=postgresql
   ENFORCEMENT_HOST=<ZeroTier IP of the VM>
   ... (same pattern)
   ```
5. Fill `queries.py` with RoadSafe's named queries (I write this; see step 7).
6. Start `start_api.bat`, open `http://127.0.0.1:8000/health` (all three `db_ok: true`), then `/docs` → Authorize → try a few queries.

### Step 6. Host laptop: the tunnel (kit Part 5)
1. Free ngrok account (Host's own email), `ngrok config add-authtoken ...`.
2. `start_tunnel.bat` → copy the fixed `https://....ngrok-free.app` URL.
3. Test `https://<url>/health` on a phone using mobile data.
4. Send the URL and API key privately to whoever deploys the website.

### Step 7. Website code changes (I do this)
1. **New `App\Support\Hub` class**, the Laravel version of the kit's `gateway.php`: `Hub::query($source, $name, $params)`, `Hub::action(...)`, `Hub::federated(...)`, `Hub::health()`. It sends `X-API-Key` and `ngrok-skip-browser-warning`, turns JSON rows into objects, and returns the same "X can't be loaded right now" messages the site uses today, so pages still degrade one panel at a time.
2. **`config/database.php`:** keep `users` and `cases` (MySQL, `localhost` on Exabytes). Remove the `reports`, `inspections` and `enforcement` connections. Add `HUB_URL`, `HUB_KEY`, `HUB_TIMEOUT` to `.env`.
3. **Rewrite every Report / Inspection / Enforcement call** (about 51 places in `ReportController` (public and police), `HomeController`, `HotspotController`, police `DashboardController`, `CaseController`, `PatrolController`, `ViolationController`, inspector `DashboardController`, `InspectionController`) to `Hub::query` / `Hub::action`, and write the matching entries in `hub/queries.py` for both dialects (T-SQL for Report, PostgreSQL for Inspection and Enforcement). Joins **inside** one database stay in SQL; joins **across** databases stay in PHP as now.
4. **New IDs:** `next_id` query + insert action (section 5, point 3).
5. **Two-database writes** (verify a report: case in MySQL + verification on SQL Server; patrol violation: person in Cases + violation in Enforcement): keep the current "undo the first write if the second fails" logic.
6. **Database maintenance:** back up laptop databases with `dump_<table>` queries; restore as decided in decision 3.
7. **New for the showcase:** an IT page section **"Database status"** built on `/health` (all five databases, online/offline, response time), and one **federated query**, e.g. `activity_by_area` returning `area, total` from Report (accidents), Inspection (hazards) and Enforcement (violations), merged with the same idea from Cases on Exabytes. This is exactly what the lecturer's demo page shows, using our real data.
8. **Tests:** they currently run against real test databases. Add a fake Hub for the three laptop sources (Laravel `Http::fake`) or run the Hub locally against the test databases.

### Step 8. Deploy the website to Exabytes (with cPanel access)
1. On a laptop: `npm run build`, `composer install --no-dev --optimize-autoloader`.
2. Upload the `web` folder **outside** `public_html` (for example `/home/cpaneluser/roadsafe`) and point the domain or subdomain's document root to `roadsafe/public`. If the document root cannot be changed, copy `public/` into `public_html/roadsafe` and fix the two paths in `index.php`.
3. Create `.env` on the server: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<domain>`, `APP_KEY` (new), both MySQL blocks with `localhost` and the cPanel names, `HUB_URL`, `HUB_KEY`. Never upload a laptop `.env`.
4. Make `storage/` and `bootstrap/cache/` writable. Run `php artisan config:cache` and `route:cache` (Terminal), or skip caching if there is no Terminal.
5. cPanel **Cron Jobs**: every minute, `php /home/cpaneluser/roadsafe/artisan schedule:run` (daily backup at 12:00 AM).
6. Photos and evidence uploaded from now on are stored on Exabytes. Old test uploads on Najib's laptop are not moved (they are dummy files).

### Step 9. The AI model
1. It runs on the **Host laptop** (needs Python and data, not the website).
2. Give it its own `ai/.env` (it currently reads `web/.env`, which will no longer be on that laptop).
3. It reads accidents, hazards and patrols: either directly over ZeroTier as now, or through the Hub's `/api/.../query/...` endpoints. Recommended: through the Hub, so the whole group uses one path.
4. It writes `HOTSPOT_PREDICTION` to the Cases MySQL on Exabytes, so the Host's public IP must be in **Remote MySQL** (or the website gets a small "upload predictions" action instead).

### Step 10. Rehearse (kit Part 7)
1. Start-up order: every DB laptop on + ZeroTier → Host `start_api.bat` → `/health` all true → `start_tunnel.bat` → open the website, IT **Database status** all online.
2. Rehearse one federated query and one live write from different networks (not all on one Wi-Fi), with laptops on power, sleep and Windows Update off.

---

## 8. Who does what

| Person | Work |
|---|---|
| Each laptop DB member (Report, Inspection, Enforcement) | Step 3, then re-run updated `03_procedures.sql` (step 4) |
| Exabytes MySQL owners (Users, Cases) | Step 1; nothing else except giving the deployer the DB names and passwords privately |
| Host | Steps 5, 6, 9; runs the API and ngrok on demo days |
| Website deployer (cPanel access) | Step 8 |
| Code (me) | `Hub` class, all query rewrites, `queries.py`, stored procedures, status page, federated query, tests, deployment notes |

## 9. Suggested order

1. Decisions 1 to 4, and step 1 (is Laravel possible on Exabytes?).
2. Steps 3, 5, 6 with **one** database first (Enforcement is the simplest), end to end to `/health` and `/docs`.
3. Step 7 code, tested locally against the Hub before anything goes online.
4. Step 8 deploy, step 9 AI, step 10 rehearsal.

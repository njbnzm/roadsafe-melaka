# Putting RoadSafe online (Exabytes + Hub API)

This follows the lecturer's **WS2 Live Query Kit**. When it is done, every member opens one web address on any phone or laptop, on any network, with no ZeroTier needed just to use the site.

```
 Members' phones / laptops (any network)
            |  https://<your RoadSafe address>
            v
 Exabytes server (cPanel, PHP 8.3)
   RoadSafe website  ---- localhost ---->  MySQL: User Management (Aryanna), Accident Case (Wei Xiang)
            |  HTTPS + API key
            v
 ngrok tunnel  (fixed https://....ngrok-free.app address)
            v
 Host laptop (Aryanna): Hub API  hub/  (Python FastAPI, the kit's main.py + our queries.py)
            |  ZeroTier
   +--------+-----------------+-----------------------+
   v                          v                       v
 SQL Server:                PostgreSQL:              PostgreSQL:
 Accident Report (Izzati)   Road Inspection (Fiqrah) Traffic Enforcement (Najib, Ubuntu VM)
```

What is where in the repo:

| Folder / file | What it is |
|---|---|
| `hub/` | The Hub API for the Host laptop: the kit's `main.py` (unchanged), `queries.py` (every SQL the website may run on the three laptop databases), `.env.example` |
| `hub/.env` | The Host's real settings (database logins and the API key). **Not in Git.** Najib sends it to Aryanna privately. |
| `deploy/build.ps1` | Builds the upload package `deploy/out/roadsafe-exabytes.zip` |
| `deploy/out/roadsafe.env` | The website's real settings for Exabytes. **Not in Git.** Upload it as `roadsafe/.env`. |
| `deploy/out/host/ai.env` | The AI model's real settings for the Host laptop. **Not in Git.** Copy it to `ai/.env` on the Host. |

## Who does what

**Aryanna is the Host and the UI handler.** She runs the Hub API and ngrok on her laptop, uploads the website to Exabytes, and runs the AI model. Her own database (User Management) is on Exabytes, so her laptop has no database to share; it only needs to reach the three laptop databases over ZeroTier.

What Najib sends Aryanna **privately** (not in the group chat, not on GitHub):

| File | What she does with it |
|---|---|
| `deploy/out/roadsafe-exabytes.zip` | Uploads it to Exabytes (Part D) |
| `deploy/out/roadsafe.env` | Uploads it as `roadsafe/.env` on Exabytes (Part D4) |
| `hub/.env` | Saves it in her `hub` folder (Part B) |
| `deploy/out/host/ai.env` | Saves it as `ai/.env` in her copy of the repo (Part F) |

What Aryanna installs on her laptop: ZeroTier (joined to the group network), Git, Python 3.11 or newer, Microsoft ODBC Driver 18 for SQL Server, and ngrok. She does **not** need PHP, Composer or Node.js.

> Passwords live only in those three files. Never send them in the group chat, never upload them to GitHub, never put them in a screenshot.

---

## Part A. Every database member (before anything else)

1. **ZeroTier on and connected.** The Host must reach your database at your ZeroTier IP.
2. **Database service running.** SQL Server / PostgreSQL started.
3. **Run the latest SQL scripts** from `database/` in your own database, in order `01_schema.sql`, `02_dummy_data.sql`, `03_procedures.sql` (the tables changed in November; see `database/README.md`).
4. **Let the Host in.** These are the same steps as TEAM-GUIDE Part B:
   - **Izzati (SQL Server):** TCP/IP on, fixed port 1433, mixed mode (SQL Server and Windows Authentication), firewall rule for port 1433 from the ZeroTier range. The login `roadsafe_izzati` needs `db_datareader`, `db_datawriter` and `GRANT EXECUTE` on the database.
     **Check the database name:** the details say `master`. That is SQL Server's system database. If the RoadSafe tables (`ACCIDENT_REPORT`, ...) really are in `master` it works, but the usual setup is a database of its own (for example `roadsafe_report`). If you move them, tell Aryanna the new name so she changes `REPORTS_NAME` in `hub/.env`.
   - **Fiqrah (PostgreSQL, `road_inspection_db`):** `listen_addresses = '*'`, a `pg_hba.conf` line for the ZeroTier range and user `all_roadsafe`, firewall rule for port 5432, then restart PostgreSQL. Grant the user `SELECT, INSERT, UPDATE, DELETE` on all tables.
   - **Najib (PostgreSQL on the Ubuntu VM, `roadsafe_enforcement`):** same as Fiqrah, with `sudo ufw allow from <ZeroTier range> to any port 5432 proto tcp`.
5. **Test from the Host laptop with DBeaver** using your ZeroTier IP and the login above. If DBeaver connects, the Hub will too.

**Aryanna and Wei Xiang (MySQL on Exabytes):** run your scripts in phpMyAdmin (Import tab). Nothing else: the website reads your databases on the same server.

---

## Part B. Host laptop (Aryanna): start the Hub API

Do this once:

1. Install **Python 3.11 or newer** (tick "Add python.exe to PATH"), **Microsoft ODBC Driver 18 for SQL Server** (x64), and **ngrok** (`winget install ngrok.ngrok`, or download and put `ngrok.exe` in `hub/`).
2. In PowerShell, in the `hub` folder:
   ```powershell
   python -m venv venv
   ```
   ```powershell
   venv\Scripts\activate
   ```
   ```powershell
   pip install -r requirements.txt
   ```
3. Save the `hub/.env` file Najib sent you into the `hub` folder (named exactly `.env`, no `.txt`). Do not change `API_KEY`: it must match `HUB_KEY` in the website's settings.

Every working session:

4. Double-click **`hub/start_api.bat`**. Leave the window open.
5. Open `http://127.0.0.1:8000/health`. All three databases must show `"db_ok": true`. If one is `false`, that member's Part A is not done (or their laptop is off).
6. Optional: open `http://127.0.0.1:8000/docs`, click **Authorize**, paste the API key, and try `GET /api/reports/query/report_counts` with `since` = `2026-01-01`.

> Do not run `php artisan serve` on the Host at the same time: both use port 8000.

---

## Part C. Host laptop: open the tunnel (ngrok)

Once:

1. Sign up free at ngrok.com (the Host's own email). In the dashboard copy **Your Authtoken**, then run:
   ```powershell
   ngrok config add-authtoken PASTE_YOUR_TOKEN_HERE
   ```
2. In the ngrok dashboard open **Domains** and note your free fixed domain (`something.ngrok-free.app`).

Every working session (after Part B is running):

3. Double-click **`hub/start_tunnel.bat`** (or run `ngrok http --url=<your fixed domain> 8000`). Leave the window open.
4. Copy the `https://....ngrok-free.app` address. The first time, put it in `deploy/out/roadsafe.env` as `HUB_URL=` (no slash at the end). With the fixed domain it never changes.
5. Test from a phone on mobile data: `https://<ngrok address>/health` (click **Visit Site** on ngrok's warning page). You should see the same JSON as in step B5.

---

## Part D. Upload the website to Exabytes (whoever has the cPanel login)

### D1. Build the package (Najib builds it and sends it)

Building needs PHP, Composer and Node.js, which are on Najib's laptop, so Najib builds the zip and sends it to Aryanna (the zip has no passwords in it):

```powershell
powershell -ExecutionPolicy Bypass -File deploy\build.ps1
```

This makes `deploy/out/roadsafe-exabytes.zip` (about 10 MB) with two folders:

- `roadsafe/`: the app. It goes **next to** `public_html`, never inside it, so nobody can download the code or `.env`.
- `public_html/`: the public files (`index.php`, `.htaccess`, CSS/JS, images).

### D2. Set PHP to 8.3

cPanel → **Select PHP Version** (or **MultiPHP Manager**) → choose **8.3** for the domain. Under Extensions make sure these are ticked: `pdo_mysql`, `mysqlnd`, `curl`, `mbstring`, `openssl`, `fileinfo`, `tokenizer`, `ctype`, `xml`, `dom`, `zip`.

### D3. Upload and extract

1. cPanel → **File Manager**. Go to your **home folder** (the folder that contains `public_html`, for example `/home/<cpanel-user>`). Not inside `public_html`.
2. **If `public_html` already has files** (a default `index.html`, or another website), decide first:
   - **The whole domain is for RoadSafe:** delete the old files in `public_html` (keep `cgi-bin` and `.well-known`).
   - **The domain is shared:** after extracting, move the contents of the extracted `public_html` into a subfolder such as `public_html/roadsafe`. `index.php` finds the app two levels up automatically. The address is then `https://<domain>/roadsafe`.
3. **Upload** `roadsafe-exabytes.zip` to the home folder, right-click it → **Extract**. You get `/home/<you>/roadsafe/` and the files inside `/home/<you>/public_html/`.
4. In File Manager → **Settings** → tick **Show Hidden Files**, and check `public_html/.htaccess` exists.
5. Delete the zip.

### D4. Upload the settings file

1. Open `deploy/out/roadsafe.env` on the laptop and set:
   - `APP_URL=` the address people will open, for example `https://yourdomain.com` or `https://yourdomain.com/roadsafe`.
   - `HUB_URL=` the ngrok address from Part C.
2. Upload it into `/home/<you>/roadsafe/` and **rename it to `.env`** (right-click → Rename). It must be `roadsafe/.env`, **not** in `public_html`.

The two MySQL logins in it use `localhost`, which is correct on the server.

### D5. Folder permissions

`roadsafe/storage` and `roadsafe/bootstrap/cache` (and everything inside) must be writable: right-click → **Change Permissions** → `755` for folders (cPanel's default usually already works). If pages show "Permission denied", use `775`.

### D6. HTTPS

cPanel → **SSL/TLS Status** → run **AutoSSL** for the domain, so the address works with `https://`.

### D7. Daily automatic backup (12:00 AM)

cPanel → **Cron Jobs** → Common Settings **Once Per Minute**, command (use the PHP 8.3 path that cPanel shows, for example `/opt/cpanel/ea-php83/root/usr/bin/php` or `/usr/local/bin/ea-php83`):

```
/opt/cpanel/ea-php83/root/usr/bin/php /home/<you>/roadsafe/artisan schedule:run > /dev/null 2>&1
```

Laravel itself only runs the backup at 12:00 AM. The Database maintenance page shows "Auto-schedule: Active" after the first one.

### D8. Check it

1. Open the website address. The home page should show the RoadSafe design (if it shows plain text without styles, check D3 step 4).
2. Sign in as the IT officer (`hafiz.it@example.com`, password `RoadSafe#2026`) → **Database maintenance**. **Database status** must show all five databases **Online**:
   - Accounts and Accident cases: Exabytes server.
   - Accident reports, Road inspections, Traffic enforcement: through the Hub. If these are Offline, Parts B and C are not running or `HUB_URL` / `HUB_KEY` in `roadsafe/.env` is wrong.
3. Open **Federated query** under Database status: rows from all three laptop databases.

---

## Part E. Members open the website

1. Share the address (`APP_URL`) in the group. It works on any phone or laptop, on any Wi-Fi or mobile data. **No ZeroTier is needed to use the site.** Only the database owners and the Host need ZeroTier, so the Hub can reach the databases.
2. Sign in with the test accounts in `database/README.md` (password `RoadSafe#2026`), or create a public account with **Create account**.
3. What works when someone is offline:
   - Host laptop or ngrok off → pages still load; panels for accident reports, inspections and enforcement say "can't be loaded right now". Sign-in, cases and accounts keep working.
   - One member's laptop off → only that database's panels show the message.

---

## Part F. The hotspot model (Host laptop)

1. Save the `ai.env` file Najib sent you as `ai/.env` in your copy of the repo.
2. Once, set up the model's Python packages (from the repo folder):
   ```powershell
   python -m venv ai\.venv
   ```
   ```powershell
   ai\.venv\Scripts\pip install -r ai\requirements.txt
   ```
3. The model writes its risk zones to the Accident Case database on Exabytes from outside the server, so add the **Host laptop's public IP** in cPanel → **Remote MySQL** (find it with `curl.exe ifconfig.me`). The IP changes when the Host changes network; add the new one each time.
4. Run it (from the repo folder):
   ```powershell
   ai\.venv\Scripts\python ai\predict_hotspots.py
   ```
   It prints how many zones it wrote. The maps then show them.

---

## Part G. Daily start-up and showcase checklist

1. Every database laptop on, plugged in, ZeroTier connected, database service running.
2. Host: `hub/start_api.bat` → `/health` all true → `hub/start_tunnel.bat`.
3. Open the website → IT → Database maintenance → all five **Online**.
4. To stop: close the ngrok window, then the API window.

Showcase day: laptops on power, sleep and Windows Update off, phone hotspot ready, rehearse one federated query (Database status) and one live write (for example verify a report) from different networks.

## Part H. When something is wrong

Test from the bottom up; the first step that fails is the problem.

| Check | If it fails |
|---|---|
| DBeaver on the Host connects to the member's database | Part A for that member (ZeroTier, service, firewall, `pg_hba.conf`, SQL Server TCP/IP) |
| `http://127.0.0.1:8000/health` on the Host shows `db_ok: true` | Wrong value in `hub/.env` (host, name, user, password), or ODBC Driver 18 missing (SQL Server) |
| `https://<ngrok>/health` from a phone | ngrok window closed, or the API window closed |
| Website: Database status shows the laptop databases Online | `HUB_URL` or `HUB_KEY` in `roadsafe/.env` (then clear the cache, below) |
| Website shows "500" / blank page | `roadsafe/storage/logs/laravel.log` in File Manager; usually `.env` missing or wrong, or storage not writable |

After editing `roadsafe/.env` on the server, delete the files in `roadsafe/bootstrap/cache/` except `.gitignore` if they exist, so the new settings are read.

## Updating the website later

1. Najib pulls the latest code, runs `deploy\build.ps1` again and sends the new zip to Aryanna.
2. In File Manager, extract the new zip in the home folder and choose to **overwrite**. Your `roadsafe/.env` and `roadsafe/storage` (uploads, backups) are not in the zip, so they are kept.
3. If `hub/queries.py` changed, restart the Hub (close `start_api.bat`, open it again).

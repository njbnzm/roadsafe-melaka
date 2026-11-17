# Setting up RoadSafe

## Part 1: The machine that runs the website

Only the laptop that runs the Laravel site needs this part. Members who only host a database can skip to Part 2.

We use **Laravel Herd**, Laravel's official installer for Windows. One install gives PHP, Composer and the Laravel installer, already on the PATH. The free version is enough; nothing here needs Herd Pro.

### 1. Install Herd

1. Download **Herd for Windows** from herd.laravel.com and run the installer. Accept the defaults.
2. When it finishes, Herd sits in the system tray. Open it once so it finishes setting up PHP.
3. Close and reopen VS Code, then check in its terminal:

```bash
php -v
```

```bash
composer -V
```

Both should print a version. `php -v` should say PHP 8.2 or newer.

If you also have XAMPP, make sure the terminal uses Herd's PHP and not XAMPP's:

```bash
where php
```

The first line should be a path inside `.config\herd`. If XAMPP's `C:\xampp\php` comes first, remove it from the PATH (Windows search: **environment variables**).

### 2. Check which extensions are on

```bash
php -m
```

The list must include `pdo_mysql`, `pdo_pgsql`, `intl` and `zip`. Herd turns most of these on already. If one is missing:

1. Find the `php.ini` file Herd uses:

```bash
php --ini
```

2. Open the file shown on the **Loaded Configuration File** line, find the line for the missing extension (for example `;extension=pdo_pgsql`), and delete the `;` at the start.
3. Run `php -m` again.

`pdo_sqlsrv` will not be in the list yet. That is the next step.

### 3. Add the SQL Server driver

PHP has no SQL Server driver built in, so it comes from Microsoft in two parts.

1. Install **Microsoft ODBC Driver 18 for SQL Server** (x64) from Microsoft's site.
2. Download **Microsoft Drivers for PHP for SQL Server** (the newest release) and run it. It asks for a folder to extract to.
3. Check your PHP version and build:

```bash
php -v
```

The first line shows the version (for example `PHP 8.3.x`) and `NTS`. Herd's PHP is the "non thread safe" (NTS) x64 build.

4. In the extracted folder, find the two files for your version and NTS x64. For PHP 8.3 they are:
   - `php_pdo_sqlsrv_83_nts_x64.dll`
   - `php_sqlsrv_83_nts_x64.dll`

   If there is no file for your PHP version, the driver doesn't support it yet. In Herd, open **PHP**, install the newest version that does have a file (8.3 is a safe choice), and set it as the global version. Then run `php -v` again.

5. Find PHP's extension folder:

```bash
php -i | findstr extension_dir
```

6. Copy the two `.dll` files into that folder.
7. Open `php.ini` again (the path from `php --ini`) and add two lines at the end, using your version number:

```ini
extension=pdo_sqlsrv_83_nts_x64
extension=sqlsrv_83_nts_x64
```

8. Check:

```bash
php -m
```

`pdo_sqlsrv` and `sqlsrv` should now be in the list. If they are missing, the `.dll` version or the NTS/TS build does not match `php -v`.

### 4. Node.js

Tailwind CSS uses Node.js to build the styles. It is already installed on Najib's laptop. Other members who want to run the site need Node.js 20 or newer from nodejs.org.

```bash
node -v
```

## Part 2: Each member's database

Follow `database/README.md`: create your module's database, then run `01_schema.sql` and `02_dummy_data.sql`.

Members whose database is reached over ZeroTier also need to allow connections from the other members:

- **PostgreSQL** (Road Inspection, Traffic Enforcement): in `postgresql.conf` set `listen_addresses = '*'`, and in `pg_hba.conf` add a line for the ZeroTier network, for example `host all all 10.147.17.0/24 scram-sha-256` (use your network's range). Restart PostgreSQL.
- **SQL Server** (Accident Report): in SQL Server Configuration Manager, enable **TCP/IP** and set port **1433**, turn on **SQL Server and Windows Authentication mode**, create a SQL login for the website, and allow port 1433 in Windows Firewall.
- **Exabytes MySQL** (User Management, Accident Case): in cPanel, open **Remote MySQL** and add the public IP of the laptop that runs the website.

The website connections themselves are set in the Laravel `.env` file, which comes in the next part of the build.

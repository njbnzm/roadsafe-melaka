# Setting up RoadSafe

## Part 1: The machine that runs the website

Only the laptop that runs the Laravel site needs this part. Members who only host a database can skip to Part 2.

Laravel 12 needs PHP 8.2 or newer, Composer, and Node.js. It also needs one PHP database driver for each DBMS we use.

### 1. Install XAMPP with PHP 8.2

1. Download **XAMPP for Windows** with PHP 8.2 from apachefriends.org.
2. Install it to a new folder, **`C:\xampp82`**, so the old `C:\xampp` and anything in its MySQL stay untouched.
3. In the installer's component list, you only need **PHP**. Apache and MySQL are optional, because Laravel runs its own server with `php artisan serve`, and our MySQL is on Exabytes.

### 2. Put PHP 8.2 on the PATH

1. Press the Windows key, type **environment variables**, and open **Edit the system environment variables**.
2. Click **Environment Variables**, select **Path** under *User variables*, and click **Edit**.
3. Click **New** and add `C:\xampp82\php`. If `C:\xampp\php` is in the list, move the new line above it.
4. Click **OK** on every window, then close and reopen VS Code.

### 3. Turn on the PHP extensions

Open `C:\xampp82\php\php.ini` in VS Code. Find each line below and delete the `;` at the start of it:

```ini
extension=intl
extension=zip
extension=fileinfo
extension=pdo_pgsql
extension=pgsql
```

`pdo_mysql`, `openssl`, `mbstring` and `curl` are on by default in XAMPP.

### 4. Add the SQL Server driver

PHP does not ship with a SQL Server driver, so it comes from Microsoft in two parts.

1. Install **Microsoft ODBC Driver 18 for SQL Server** (x64) from Microsoft's site.
2. Download **Microsoft Drivers for PHP for SQL Server** (version 5.12 or newer) and run it. It asks for a folder to extract to.
3. From the extracted files, copy these two into `C:\xampp82\php\ext\`:
   - `php_pdo_sqlsrv_82_ts_x64.dll`
   - `php_sqlsrv_82_ts_x64.dll`
4. Add these two lines at the end of `C:\xampp82\php\php.ini`:

```ini
extension=pdo_sqlsrv_82_ts_x64
extension=sqlsrv_82_ts_x64
```

XAMPP's PHP is the "thread safe" (`ts`) x64 build, which is why the file names include `82_ts_x64`.

### 5. Check PHP

```bash
php -v
```

It should print `PHP 8.2.x`. Then:

```bash
php -m
```

The list must include `pdo_mysql`, `pdo_pgsql`, `pdo_sqlsrv`, `intl` and `zip`. If one is missing, recheck its line in `php.ini`.

### 6. Install Composer

1. Download **Composer-Setup.exe** from getcomposer.org and run it.
2. When it asks for the PHP executable, choose `C:\xampp82\php\php.exe`.
3. Close and reopen VS Code, then check:

```bash
composer -V
```

### 7. Node.js

Node.js is already installed on Najib's laptop; Tailwind CSS uses it to build the styles. Other members who want to run the site need Node.js 20 or newer from nodejs.org.

## Part 2: Each member's database

Follow `database/README.md`: create your module's database, then run `01_schema.sql` and `02_dummy_data.sql`.

Members whose database is reached over ZeroTier also need to allow connections from the other members:

- **PostgreSQL** (Road Inspection, Traffic Enforcement): in `postgresql.conf` set `listen_addresses = '*'`, and in `pg_hba.conf` add a line for the ZeroTier network, for example `host all all 10.147.17.0/24 scram-sha-256` (use your network's range). Restart PostgreSQL.
- **SQL Server** (Accident Report): in SQL Server Configuration Manager, enable **TCP/IP** and set port **1433**, turn on **SQL Server and Windows Authentication mode**, create a SQL login for the website, and allow port 1433 in Windows Firewall.
- **Exabytes MySQL** (User Management, Accident Case): in cPanel, open **Remote MySQL** and add the public IP of the laptop that runs the website.

The website connections themselves are set in the Laravel `.env` file, which comes in the next part of the build.

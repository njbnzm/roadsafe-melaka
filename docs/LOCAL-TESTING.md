# Testing the website without the team's databases

The real setup needs all five members' machines online. To work on the website alone, run local copies of the databases on your own laptop.

## What runs where in local testing

| Connection | Real setup | Local testing |
|---|---|---|
| `users` | MySQL on Exabytes | MySQL or MariaDB on your laptop, database `rs_user` |
| `cases` | MySQL on Exabytes | MySQL or MariaDB on your laptop, database `rs_case` |
| `reports` | SQL Server | SQL Server if you have it, otherwise MySQL (see below) |
| `inspections` | PostgreSQL on Windows | PostgreSQL on your laptop, `roadsafe_inspection` |
| `enforcement` | PostgreSQL on Ubuntu VM | PostgreSQL on your laptop, `roadsafe_enforcement` |

Load each local database with the same `01_schema.sql` and `02_dummy_data.sql` files from `database/`.

## Without SQL Server

`config/database.php` reads the Report connection's driver from `REPORTS_DB_DRIVER`, which defaults to `sqlsrv`. For local testing only, you can set it to `mysql` and load a MySQL copy of the Report tables. The website code is the same for both, because Laravel writes the SQL for each driver.

To make the MySQL copy from the SQL Server scripts, in Git Bash from the repository root:

```bash
sed -E -e '/^GO$/d' -e "s/^IF OBJECT_ID\('dbo\.([A-Z_]+)', 'U'\) IS NOT NULL DROP TABLE dbo\.[A-Z_]+;/DROP TABLE IF EXISTS \1;/" -e 's/dbo\.//g' -e 's/DATETIME2\(0\)/DATETIME/g' -e 's/NVARCHAR/VARCHAR/g' -e 's/ BIT / TINYINT(1) /g' database/report_sqlserver/01_schema.sql > report_mysql_schema.sql
```

```bash
sed -E -e "s/N'/'/g" -e 's/dbo\.//g' -e '/^SET (NOCOUNT|XACT_ABORT)/d' -e 's/^BEGIN TRANSACTION;/START TRANSACTION;/' -e 's/^COMMIT TRANSACTION;/COMMIT;/' database/report_sqlserver/02_dummy_data.sql > report_mysql_data.sql
```

Load both files into a MySQL database named `rs_report`. Then in `web/.env`:

```ini
REPORTS_DB_DRIVER=mysql
REPORTS_DB_HOST=127.0.0.1
REPORTS_DB_PORT=3306
REPORTS_DB_DATABASE=rs_report
```

Never set `REPORTS_DB_DRIVER` in the real setup. The demo must show SQL Server.

## Automated tests

```bash
cd web
```

```bash
php artisan test
```

The tests sign in as the dummy accounts and send a real report, so they write rows. Run them against local copies, never against the team's live databases.

## The Hub API in local testing

The website reaches the Accident Report, Road Inspection and Traffic Enforcement databases only through the
Hub API (`hub/`), as it does on Exabytes. To test locally, run the Hub on this laptop against the local
databases and point the website at it:

1. Set up `hub/` as in docs/DEPLOY-EXABYTES.md Part B, with `hub/.env` pointing at the local databases
   (for the MySQL copy of the report tables use `REPORTS_TYPE=mysql`; the report queries are written so they
   run on both SQL Server and MySQL).
2. Start it on a free port, for example `python -m uvicorn main:app --port 8090` inside `hub/`.
3. In `web/.env` set `HUB_URL=http://127.0.0.1:8090` and `HUB_KEY` to the Hub's `API_KEY`.

`php artisan test` needs the Hub running: the tests go through it exactly like the real pages do.

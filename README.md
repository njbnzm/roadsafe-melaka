# RoadSafe Melaka

Integrated Road Accident Management System for Melaka. BITU3923 Workshop II, Group 14, UTeM.

The public reports road accidents. Traffic police verify the reports and turn them into cases. Road inspectors record hazards at accident locations, and enforcement plans patrols. A Python model predicts which locations are likely to see repeat accidents.

## Modules and databases

Each module keeps its data in a different DBMS. The PHP site connects to all five.

| Module | DBMS | OS | Connected through |
|---|---|---|---|
| User Management | MySQL (Exabytes hosting) | Windows | Hosting address |
| Road Accident Reporting | SQL Server | Windows | ZeroTier |
| Accident Case Management | MySQL (Exabytes hosting) | Windows | Hosting address |
| Road Inspection | PostgreSQL | Windows | ZeroTier |
| Traffic Enforcement | PostgreSQL | Ubuntu (VM) | ZeroTier |

## Stack

- PHP with PDO (`pdo_mysql`, `pdo_sqlsrv`, `pdo_pgsql`)
- HTML, CSS, plain JavaScript, Leaflet for maps, Chart.js for charts
- Python with scikit-learn for accident recurrence prediction

## Folder layout

```
database/   SQL scripts and dummy data for the five databases (see database/README.md)
design/     Logo, colours and UI rules (see design/MASTER.md)
docs/       Team guide, what each member does (docs/TEAM-GUIDE.md); setup (docs/SETUP.md); local testing (docs/LOCAL-TESTING.md)
web/        The Laravel 12 website
ai/         Python hotspot and recurrence model (see ai/README.md)
```

## What the website does now

| Who | Pages | Databases used |
|---|---|---|
| Public | Home, sign in, create account, report an accident (map pin and photo), My reports, accident hotspot map | Report (SQL Server), Case (MySQL), User (MySQL) |
| Traffic Police | Dashboard; report queue; verify (opens a case) or reject; cases with status, investigation log, officers, people, vehicles, evidence and statements; patrols planned from accident hotspots, with crew, start and complete; violations from patrols or cases, with evidence and outcomes | All five |
| Road Inspector | Dashboard; inspections (schedule for open cases or routine checks, start, complete); hazards with photos; repair orders to agencies and their progress | Inspection (PostgreSQL), Case (MySQL), Report (SQL Server) |
| IT Officer | System audit trail (search, filter by action, export to CSV, compact view); database maintenance (manual backup, daily automatic backup at 12:00 AM with `php artisan schedule:work`, backup history, restore). Staff accounts are added directly in the User database. | User (MySQL) for the audit trail; all five for backups |

Verifying a report writes to two servers in one step: the case in MySQL and the verification in SQL Server.

The hotspot map (public, police and inspector) shows risk zones from the Python model in `ai/`, which reads three databases and writes to a fourth.

Every module in the proposal now has its pages. Next: load the scripts on the team's real servers, fill in `web/.env`, and run the site against them.

## Status

- Design: done
- SQL scripts and dummy data: done, tested on PostgreSQL 18 and MariaDB 10.4. The SQL Server script has not been run yet.
- PHP 8.4, Composer and the SQL Server PHP driver: installed on Najib's laptop (docs/SETUP.md, Part 1)
- Laravel website: first part working (see the table above). Tested on local copies of the databases; not yet run against the team's real servers.


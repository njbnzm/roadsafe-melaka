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
docs/       Setup guide (see docs/SETUP.md)
```

## Status

- Design: done
- SQL scripts and dummy data: done, tested on PostgreSQL 18 and MariaDB 10.4. The SQL Server script has not been run yet.
- PHP 8.4, Composer and the SQL Server PHP driver: installed on Najib's laptop (docs/SETUP.md, Part 1)
- Laravel website: next


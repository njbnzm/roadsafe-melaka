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
design/   Logo, colours and UI rules (see design/MASTER.md)
```

More folders will be added as the modules are built.

## Status

Design is done. The website, SQL scripts and setup guide are in progress.

## Team

| Member | Matric no. |
|---|---|
| Muhammad Najib bin Mohd Nizam | B032410224 |
| Nur Aryanna binti Khairi | B032410215 |
| Syaziatul Izzati binti Mohd Ghazali | B032510263 |
| Nur Fiqrah Syawanie binti Mohamad | B032510302 |
| Ong Wei Xiang | B032410206 |

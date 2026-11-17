# RoadSafe databases

Five databases, one per module. Each member runs two files in their own database: `01_schema.sql` creates the tables, then `02_dummy_data.sql` fills them with test data.

| Module | Folder | DBMS | Runs on | Database name |
|---|---|---|---|---|
| User Management | `user_mysql/` | MySQL (Exabytes) | Hosting | your cPanel name, e.g. `acct_rs_user` |
| Road Accident Reporting | `report_sqlserver/` | SQL Server | Windows | `roadsafe_report` |
| Accident Case Management | `case_mysql/` | MySQL (Exabytes) | Hosting | your cPanel name, e.g. `acct_rs_case` |
| Road Inspection | `inspection_pgsql/` | PostgreSQL | Windows | `roadsafe_inspection` |
| Traffic Enforcement | `enforcement_pgsql/` | PostgreSQL | Ubuntu VM | `roadsafe_enforcement` |

Running `01_schema.sql` again drops and recreates that module's tables, so it also works as a reset.

## How to run them

**MySQL on Exabytes (User Management, Accident Case)**
1. In cPanel, open **MySQL Databases** and create the database and a user, then add the user to the database with **All Privileges**.
2. Open **phpMyAdmin**, select the database, go to the **Import** tab, and import `01_schema.sql`, then `02_dummy_data.sql`.
   DBeaver works too: connect, open the file, and run it with **Execute script** (Alt+X).

**SQL Server (Accident Report)**
1. In SSMS or DBeaver, run `CREATE DATABASE roadsafe_report;`
2. Switch to `roadsafe_report`, open `01_schema.sql` and execute it, then do the same with `02_dummy_data.sql`.

**PostgreSQL on Windows (Road Inspection)**
```bash
psql -U postgres -c "CREATE DATABASE roadsafe_inspection"
```
```bash
psql -U postgres -d roadsafe_inspection -f database/inspection_pgsql/01_schema.sql
```
```bash
psql -U postgres -d roadsafe_inspection -f database/inspection_pgsql/02_dummy_data.sql
```

**PostgreSQL on the Ubuntu VM (Traffic Enforcement)**
```bash
sudo -u postgres createdb roadsafe_enforcement
```
```bash
sudo -u postgres psql -d roadsafe_enforcement -f database/enforcement_pgsql/01_schema.sql
```
```bash
sudo -u postgres psql -d roadsafe_enforcement -f database/enforcement_pgsql/02_dummy_data.sql
```

## Test accounts

All dummy accounts share the password `RoadSafe#2026`. They exist only in the dummy data; delete or change them before any real use.

| Email | Role |
|---|---|
| `hafiz.it@example.com` | IT Officer |
| `aiman.police@example.com` | Traffic Police (Inspector, plans patrols) |
| `farah.police@example.com` | Traffic Police |
| `daniel.police@example.com` | Traffic Police |
| `aisyah.police@example.com` | Traffic Police |
| `kumaran.inspector@example.com` | Road Inspector |
| `huda.inspector@example.com` | Road Inspector |

The 13 public accounts (user IDs 8 to 20) have generated emails; see `user_mysql/02_dummy_data.sql`. User 20 is suspended, to test the blocked-login message.

## Links between databases

A foreign key cannot point at a table on another server, so these columns hold plain IDs and the Laravel app checks that the target exists. They are marked `[cross-DB]` in the schema files.

| Column | Database | Points to |
|---|---|---|
| `accident_report.user_id` | Report | `users.user_id` (User) |
| `accident_verify.case_id` | Report | `accident_case.case_id` (Case) |
| `accident_case.location_id` | Case | `accident_location.location_id` (Report) |
| `case_assignment.officer_id`, `investigation_log.officer_id`, `case_evidence.officer_id`, `case_statement.officer_id` | Case | `users.user_id` (User) |
| `case_evidence.report_id` | Case | `accident_report.report_id` (Report) |
| `inspection_schedule.case_id` | Inspection | `accident_case.case_id` (Case) |
| `inspection_schedule.inspector_id`, `corrective_action.user_id` | Inspection | `users.user_id` (User) |
| `enforcement_activity.assigned_by_traffic_police_id`, `enforcement_assignment.traffic_police_id`, `enforcement_outcome.recorded_by_traffic_police_id` | Enforcement | `users.user_id` (User) |
| `traffic_violation.case_id` | Enforcement | `accident_case.case_id` (Case) |
| `traffic_violation.identity_id` | Enforcement | `involved_person.identity_id` (Case) |

## Differences from the ERD

Update the ERD in the report to match, or tell me to change the scripts back.

| ERD | Scripts | Why |
|---|---|---|
| Table `USER` | `users` | `USER` is a reserved word in SQL Server and PostgreSQL |
| Table names in capitals | lowercase | PostgreSQL folds names to lowercase, and MySQL on Linux hosting is case-sensitive |
| `ACCIDENT_REPORT.logitude` | `longitude` | Spelling |
| `STAFF.employement_status` | `employment_status` | Spelling |
| `INVLOVED_VEHICLE`, `INVLOVED_PERSON` | `involved_vehicle`, `involved_person` | Spelling |
| `LEGAL_STATUS_LOOKUP.person_role_name` | `legal_status_name` | The column holds the legal status, not a role |
| (none) | `users.remember_token` | Needed by Laravel's "remember me" login |
| (none) | `hotspot_prediction` table in the Case database | Stores the AI model's output for the map and dashboards |

One ERD choice to know about: `involved_vehicle` uses the plate number as its key, so the same vehicle cannot appear in two different cases. If that matters, add a `vehicle_id` key instead.

## About the dummy data

`tools/generate_dummy_data.py` writes every `02_dummy_data.sql` file. The data covers November 2024 to November 2026: 150 accident reports at 15 real Melaka roads, 116 cases, 62 inspections and 36 enforcement activities. Some roads get far more accidents than others, so the hotspot model has clusters to find.

All people, phone numbers, plates and statements are made up. The roads and districts are real; the coordinates are approximate.

To change the data, edit the script and run it from the repository root:

```bash
python database/tools/generate_dummy_data.py
```

The output is the same every run, because the random seed is fixed.

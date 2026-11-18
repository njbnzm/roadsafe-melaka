# RoadSafe Melaka website

Laravel 12 app for the RoadSafe project. Setup and running instructions are in `../docs/SETUP.md` (Part 3), and testing without the team's databases is in `../docs/LOCAL-TESTING.md`.

Where things are:

| Path | What |
|---|---|
| `config/database.php` | The five database connections (`users`, `reports`, `cases`, `inspections`, `enforcement`) |
| `app/Support/Databases.php` | Reads one database without letting an offline one break the page |
| `app/Support/NextId.php` | Next VARCHAR ID for a table, e.g. RPT0151 |
| `app/Http/Controllers/` | Public pages, `Police/`, `Inspector/`, `It/` |
| `resources/views/` | Blade pages; layouts are in `components/layouts/` |
| `resources/css/app.css` | Brand colours and shared styles (from `../design/MASTER.md`) |

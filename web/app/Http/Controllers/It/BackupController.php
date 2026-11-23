<?php

namespace App\Http\Controllers\It;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Databases;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Backup and recovery for the five databases. Each backup is one JSON file per database,
 * kept outside the public folder in storage/app/private/backups.
 *
 * This copies the data only. The tables, procedures and functions come from the SQL scripts in database/,
 * so recovery after losing a whole server is: run 01_schema.sql and 03_procedures.sql, then restore here.
 */
class BackupController extends Controller
{
    private const DIR = 'backups';

    /**
     * Tables in the order they were created, so parents come before children.
     * PostgreSQL names are lowercase (see App\Support\Databases).
     */
    public const TABLES = [
        'users' => ['ROLE', 'ORGANIZATION', 'USERS', 'STAFF', 'AUDIT_LOG'],
        'reports' => ['ACCIDENT_VERIFY', 'ACCIDENT_REPORT', 'ACCIDENT_LOCATION'],
        'cases' => ['CASE_STATUS_LOOKUP', 'CASE_EVIDENCE_TYPE_LOOKUP', 'VEHICLE_TYPE_LOOKUP', 'LEGAL_STATUS_LOOKUP',
            'INJURY_STATUS_LOOKUP', 'PERSON_ROLE_LOOKUP', 'ACCIDENT_CASE', 'CASE_ASSIGNMENT', 'INVESTIGATION_LOG',
            'CASE_EVIDENCE', 'INVOLVED_VEHICLE', 'INVOLVED_PERSON', 'CASE_STATEMENT', 'HOTSPOT_PREDICTION'],
        'inspections' => ['inspection_schedule', 'hazard_record', 'corrective_action'],
        'enforcement' => ['violation_type', 'enforcement_activity', 'enforcement_assignment', 'traffic_violation',
            'violation_evidence', 'enforcement_outcome'],
    ];

    /** The audit trail is never overwritten by a restore, so the restore itself stays on record. */
    public const KEEP_ON_RESTORE = ['AUDIT_LOG'];

    public function index(): View
    {
        $files = collect(Storage::disk('local')->files(self::DIR))
            ->filter(fn ($f) => str_ends_with($f, '.json'))
            ->map(function ($path) {
                $name = basename($path);
                // File names look like cases-20261123-104512.json
                [$connection, $date, $time] = array_pad(explode('-', basename($name, '.json')), 3, '');

                return [
                    'name' => $name,
                    'connection' => $connection,
                    'label' => Databases::label($connection),
                    'created' => Carbon::createFromFormat('Ymd His', "{$date} {$time}") ?: null,
                    'size' => Storage::disk('local')->size($path),
                ];
            })
            ->filter(fn ($f) => isset(self::TABLES[$f['connection']]))
            ->sortByDesc('created')->values();

        return view('it.backups', ['files' => $files, 'connections' => array_keys(self::TABLES)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'connections' => ['required', 'array', 'min:1'],
            'connections.*' => [Rule::in(array_keys(self::TABLES))],
        ], ['connections.required' => 'Tick at least one database to back up.']);

        $done = [];
        $failed = [];
        $stamp = now()->format('Ymd-His');
        foreach ($data['connections'] as $connection) {
            [$payload, $error] = Databases::attempt($connection, fn ($db) => [
                'database' => $connection,
                'driver' => $db->getDriverName(),
                'created_at' => now()->toIso8601String(),
                'created_by' => $request->user()->user_id,
                'tables' => collect(self::TABLES[$connection])->mapWithKeys(fn ($t) => [$t => $db->table($t)->get()->map(fn ($r) => (array) $r)])->all(),
            ]);
            if ($error) {
                $failed[] = $error;

                continue;
            }
            $name = "{$connection}-{$stamp}.json";
            Storage::disk('local')->put(self::DIR.'/'.$name, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $rows = collect($payload['tables'])->sum(fn ($t) => count($t));
            Audit::log('Back up database', 'System', $name, Databases::label($connection).", {$rows} rows");
            $done[] = Databases::label($connection)." ({$rows} rows)";
        }

        $redirect = redirect()->route('it.backups');
        if ($done) {
            $redirect->with('success', 'Backed up: '.implode('; ', $done).'.');
        }
        if ($failed) {
            $redirect->with('error', 'Not backed up: '.implode(' ', $failed));
        }

        return $redirect;
    }

    public function download(string $file): StreamedResponse
    {
        $path = $this->path($file);
        Audit::log('Download backup', 'System', $file);

        return Storage::disk('local')->download($path);
    }

    /**
     * Replaces every table in one database with the rows from a backup, in one transaction:
     * if any row fails, nothing changes.
     */
    public function restore(Request $request, string $file): RedirectResponse
    {
        $path = $this->path($file);
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Tick the box to confirm you want to replace the current data.']);

        $payload = json_decode(Storage::disk('local')->get($path), true);
        $connection = $payload['database'] ?? null;
        if (! isset(self::TABLES[$connection]) || ! is_array($payload['tables'] ?? null)) {
            return back()->with('error', "{$file} is not a RoadSafe backup.");
        }

        $tables = array_values(array_diff(self::TABLES[$connection], self::KEEP_ON_RESTORE));
        $db = DB::connection($connection);
        $mysql = $db->getDriverName() === 'mysql';
        $rows = 0;

        try {
            // MySQL: switch off foreign key checks so audit entries for removed accounts do not block the restore.
            if ($mysql) {
                $db->statement('SET FOREIGN_KEY_CHECKS = 0');
            }
            $db->transaction(function () use ($db, $tables, $payload, &$rows) {
                foreach (array_reverse($tables) as $table) {
                    $db->table($table)->delete();
                }
                foreach ($tables as $table) {
                    $records = $payload['tables'][$table] ?? [];
                    if (! $records) {
                        continue;
                    }
                    // SQL Server allows about 2,100 values per statement.
                    $size = max(1, intdiv(2000, max(1, count($records[0]))));
                    foreach (array_chunk($records, $size) as $chunk) {
                        $db->table($table)->insert($chunk);
                    }
                    $rows += count($records);
                }
            });
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'The restore failed and nothing was changed: '.str($e->getMessage())->limit(200));
        } finally {
            if ($mysql) {
                $db->statement('SET FOREIGN_KEY_CHECKS = 1');
            }
        }

        Audit::log('Restore database', 'System', $file, Databases::label($connection).", {$rows} rows restored");

        return redirect()->route('it.backups')->with('success', Databases::label($connection)." restored from {$file}: {$rows} rows. The audit trail was kept as it is.");
    }

    public function destroy(string $file): RedirectResponse
    {
        Storage::disk('local')->delete($this->path($file));
        Audit::log('Delete backup', 'System', $file);

        return redirect()->route('it.backups')->with('success', "{$file} deleted.");
    }

    /** Only plain backup file names are accepted, so a request cannot reach other files. */
    private function path(string $file): string
    {
        abort_unless(preg_match('/^[a-z]+-\d{8}-\d{6}\.json$/', $file), 404);
        $path = self::DIR.'/'.$file;
        abort_unless(Storage::disk('local')->exists($path), 404, 'That backup file is not on this server.');

        return $path;
    }
}

<?php

namespace App\Http\Controllers\It;

use App\Http\Controllers\Controller;
use App\Support\Databases;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * IT officer's system overview and audit trail.
 * The overview calls one stored procedure (or PostgreSQL function) on each of the five databases,
 * so it also shows at a glance which member's database is reachable.
 */
class SystemController extends Controller
{
    /** Flags for accounts that may be misusing public reporting. */
    public const REJECTED_LIMIT = 3;   // rejected reports in 30 days
    public const BURST_LIMIT = 5;      // reports in 24 hours
    public const FAILED_LOGIN_LIMIT = 5; // failed sign-ins for one email or IC in 24 hours

    public function overview(): View
    {
        $procedures = [
            'users' => ['CALL sp_GetUserStatistics()', fn ($db) => $db->select('CALL sp_GetUserStatistics()')],
            'reports' => [config('database.connections.reports.driver') === 'sqlsrv'
                ? 'EXEC dbo.sp_GetReportStatistics @Days = 30'
                : 'Local MySQL copy: the procedure\'s query, run directly', fn ($db) => $this->reportStatistics($db)],
            'cases' => ['CALL sp_GetCaseStatistics()', fn ($db) => $db->select('CALL sp_GetCaseStatistics()')],
            'inspections' => ['SELECT * FROM fn_inspection_summary()', fn ($db) => $db->select('SELECT * FROM fn_inspection_summary()')],
            'enforcement' => ['SELECT * FROM fn_enforcement_summary(30)', fn ($db) => $db->select('SELECT * FROM fn_enforcement_summary(30)')],
        ];

        $panels = [];
        foreach ($procedures as $connection => [$call, $run]) {
            $started = microtime(true);
            [$rows, $error] = Databases::attempt($connection, fn ($db) => collect($run($db))->map(fn ($r) => (array) $r));
            $panels[$connection] = [
                'label' => Databases::label($connection),
                'call' => $call,
                'rows' => $rows ?? collect(),
                'error' => $error,
                'ms' => $error ? null : (int) round((microtime(true) - $started) * 1000),
            ];
        }

        [$activity] = Databases::attempt('users', fn ($db) => collect($db->select('CALL sp_GetAuditActivity(?)', [7]))->map(fn ($r) => (array) $r), collect());

        return view('it.overview', [
            'panels' => $panels,
            'activity' => $activity,
            'flags' => $this->accountsToReview(),
        ]);
    }

    /**
     * SQL Server runs the stored procedure. When a member tests locally with the MySQL copy of the
     * Report database (REPORTS_DB_DRIVER=mysql), the same query runs directly instead.
     */
    private function reportStatistics($db): array
    {
        if ($db->getDriverName() === 'sqlsrv') {
            return $db->select('EXEC dbo.sp_GetReportStatistics @Days = 30');
        }

        return $db->select("SELECT COUNT(*) AS total_reports,
                SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending_reports,
                SUM(CASE WHEN status = 'Verified' THEN 1 ELSE 0 END) AS verified_reports,
                SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) AS rejected_reports
            FROM ACCIDENT_REPORT WHERE date_submitted >= ?", [now()->subDays(30)]);
    }

    /**
     * The IT officer cannot read reports or cases, but can see account-level signals:
     * how often a public account's reports are rejected, bursts of reports, and repeated failed sign-ins.
     */
    private function accountsToReview(): array
    {
        [$reportCounts, $reportsError] = Databases::attempt('reports', fn ($db) => [
            'rejected' => $db->table('ACCIDENT_REPORT')->where('status', 'Rejected')->where('date_submitted', '>=', now()->subDays(30))
                ->groupBy('user_id')->havingRaw('COUNT(*) >= ?', [self::REJECTED_LIMIT])
                ->selectRaw('user_id, COUNT(*) as total')->pluck('total', 'user_id'),
            'burst' => $db->table('ACCIDENT_REPORT')->where('date_submitted', '>=', now()->subDay())
                ->groupBy('user_id')->havingRaw('COUNT(*) >= ?', [self::BURST_LIMIT])
                ->selectRaw('user_id, COUNT(*) as total')->pluck('total', 'user_id'),
        ], ['rejected' => collect(), 'burst' => collect()]);

        [$failed] = Databases::attempt('users', fn ($db) => $db->table('AUDIT_LOG')
            ->where('action', 'Failed sign-in')->where('created_at', '>=', now()->subDay())
            ->groupBy('details')->havingRaw('COUNT(*) >= ?', [self::FAILED_LOGIN_LIMIT])
            ->selectRaw('details, COUNT(*) as total, MAX(created_at) as last_at')->get(), collect());

        $ids = $reportCounts['rejected']->keys()->merge($reportCounts['burst']->keys())->unique();
        [$accounts] = $ids->isEmpty() ? [collect()] : Databases::attempt('users', fn ($db) => $db->table('USERS')
            ->whereIn('user_id', $ids)->get(['user_id', 'full_name', 'email', 'ic_number', 'account_status'])->keyBy('user_id'), collect());

        $reasons = $ids->map(function ($id) use ($reportCounts, $accounts) {
            $why = [];
            if ($n = $reportCounts['rejected'][$id] ?? null) {
                $why[] = "{$n} reports rejected by police in the last 30 days";
            }
            if ($n = $reportCounts['burst'][$id] ?? null) {
                $why[] = "{$n} reports sent in the last 24 hours";
            }

            return ['account' => $accounts[$id] ?? null, 'user_id' => $id, 'why' => $why];
        })->filter(fn ($f) => $f['account'])->values();

        return ['accounts' => $reasons, 'failedLogins' => $failed, 'reportsError' => $reportsError];
    }

    public function audit(Request $request): View
    {
        $module = $request->query('module');
        $action = $request->query('action');
        $who = trim((string) $request->query('who', ''));
        $from = $request->date('from');
        $to = $request->date('to');

        [$data, $error] = Databases::attempt('users', function ($db) use ($module, $action, $who, $from, $to) {
            $query = $db->table('AUDIT_LOG as a')
                ->leftJoin('USERS as u', 'u.user_id', '=', 'a.user_id')
                ->leftJoin('ROLE as r', 'r.role_id', '=', 'u.role_id')
                ->select(['a.*', 'u.full_name', 'u.email', 'r.role_name'])
                ->orderByDesc('a.created_at')->orderByDesc('a.audit_id');

            if ($module) {
                $query->where('a.module', $module);
            }
            if ($action) {
                $query->where('a.action', $action);
            }
            if ($who !== '') {
                $query->where(fn ($q) => $q->where('u.full_name', 'like', "%{$who}%")->orWhere('u.email', 'like', "%{$who}%")
                    ->orWhere('u.ic_number', 'like', "%{$who}%")->orWhere('a.record_id', 'like', "%{$who}%")
                    ->orWhere('a.details', 'like', "%{$who}%"));
            }
            if ($from) {
                $query->where('a.created_at', '>=', $from->startOfDay());
            }
            if ($to) {
                $query->where('a.created_at', '<=', $to->endOfDay());
            }

            return [
                'entries' => $query->paginate(25)->withQueryString(),
                'modules' => $db->table('AUDIT_LOG')->distinct()->orderBy('module')->pluck('module'),
                'actions' => $db->table('AUDIT_LOG')->distinct()->orderBy('action')->pluck('action'),
            ];
        });

        return view('it.audit', [
            'data' => $data,
            'error' => $error,
            'filters' => ['module' => $module, 'action' => $action, 'who' => $who, 'from' => $from?->format('Y-m-d'), 'to' => $to?->format('Y-m-d')],
        ]);
    }
}

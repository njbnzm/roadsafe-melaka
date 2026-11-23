<?php

namespace App\Http\Controllers\Police;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Databases;
use App\Support\NextId;
use App\Support\People;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Traffic police review of public reports (DFD: Report Verification Details, then 3.0 Accident Case Management).
 */
class ReportController extends Controller
{
    public const STATUSES = ['Pending', 'Verified', 'Rejected'];
    public const CASE_OPEN = 'CST0001';

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), [...self::STATUSES, 'All'], true) ? $request->query('status') : 'Pending';
        $search = trim((string) $request->query('q', ''));

        [$reports, $error] = Databases::attempt('reports', function ($db) use ($status, $search) {
            $query = $db->table('ACCIDENT_REPORT as r')
                ->leftJoin('ACCIDENT_LOCATION as l', 'l.report_id', '=', 'r.report_id')
                ->select(['r.report_id', 'r.report_type', 'r.date_submitted', 'r.status', 'r.reporter_name', 'l.location_description']);

            if ($status !== 'All') {
                $query->where('r.status', $status);
            }
            if ($search !== '') {
                $query->where(fn ($q) => $q->where('r.report_id', 'like', "%{$search}%")
                    ->orWhere('l.location_description', 'like', "%{$search}%")
                    ->orWhere('r.reporter_name', 'like', "%{$search}%"));
            }

            // Pending: oldest first, so nothing waits forever. Everything else: newest first.
            $status === 'Pending' ? $query->orderBy('r.date_submitted') : $query->orderByDesc('r.date_submitted');

            return $query->paginate(15)->withQueryString();
        });

        return view('police.reports.index', compact('reports', 'error', 'status', 'search'));
    }

    public function show(string $reportId): View
    {
        $report = DB::connection('reports')->table('ACCIDENT_REPORT as r')
            ->leftJoin('ACCIDENT_LOCATION as l', 'l.report_id', '=', 'r.report_id')
            ->leftJoin('ACCIDENT_VERIFY as v', 'v.verify_id', '=', 'r.verify_id')
            ->where('r.report_id', $reportId)
            ->first(['r.*', 'l.location_id', 'l.location_description', 'l.location_verified', 'v.verification_date', 'v.case_id']);

        abort_if(! $report, 404, "Report {$reportId} does not exist.");

        [$evidence, $evidenceError] = Databases::attempt('cases', fn ($db) => $db->table('CASE_EVIDENCE')
            ->where('report_id', $reportId)->orderBy('upload_date')->get(), collect());

        [$case, $caseError] = $report->case_id
            ? Databases::attempt('cases', fn ($db) => $db->table('ACCIDENT_CASE as c')
                ->join('CASE_STATUS_LOOKUP as s', 's.case_status_id', '=', 'c.case_status_id')
                ->where('c.case_id', $report->case_id)->first(['c.*', 's.case_status_name']))
            : [null, null];

        // The reporter's account (User DB) for the IC number, which officers recognise more easily than an internal ID.
        [$reporterAccount] = Databases::attempt('users', fn ($db) => $db->table('USERS')
            ->where('user_id', $report->user_id)->first(['full_name', 'ic_number']));

        return view('police.reports.show', compact('report', 'evidence', 'evidenceError', 'case', 'caseError', 'reporterAccount'));
    }

    /**
     * Verify a report and open its case. This writes to two servers:
     * the case and assignment in MySQL (Case DB), the verification in SQL Server (Report DB).
     * Both transactions stay open until every write has succeeded, then commit together.
     */
    public function verify(Request $request, string $reportId): RedirectResponse
    {
        $data = $request->validate(['case_name' => ['required', 'string', 'max:200']]);

        $reports = DB::connection('reports');
        $cases = DB::connection('cases');
        $officer = $request->user()->user_id;
        abort_unless($reports->table('ACCIDENT_REPORT')->where('report_id', $reportId)->exists(), 404);

        $reports->beginTransaction();
        $cases->beginTransaction();
        try {
            $report = $reports->table('ACCIDENT_REPORT')->where('report_id', $reportId)->lockForUpdate()->first();
            if ($report->status !== 'Pending') {
                $reports->rollBack();
                $cases->rollBack();

                return back()->with('error', "{$reportId} was already {$report->status} by another officer.");
            }

            $location = $reports->table('ACCIDENT_LOCATION')->where('report_id', $reportId)->first();
            $now = now();

            $caseId = NextId::for($cases, 'ACCIDENT_CASE', 'case_id', 'CAS');
            $cases->table('ACCIDENT_CASE')->insert([
                'case_id' => $caseId,
                'case_name' => $data['case_name'],
                'created_date' => $now,
                'updated_date' => $now,
                'closed_date' => null,
                'location_id' => $location->location_id,
                'case_status_id' => self::CASE_OPEN,
            ]);
            $cases->table('CASE_ASSIGNMENT')->insert([
                'case_assignment_id' => NextId::for($cases, 'CASE_ASSIGNMENT', 'case_assignment_id', 'ASG'),
                'role_in_case' => 'Lead Investigator',
                'assigned_date' => $now,
                'assignment_status' => 'Active',
                'officer_id' => $officer,
                'case_id' => $caseId,
            ]);
            $cases->table('CASE_EVIDENCE')->where('report_id', $reportId)->whereNull('case_id')->update(['case_id' => $caseId]);

            $verifyId = NextId::for($reports, 'ACCIDENT_VERIFY', 'verify_id', 'VER');
            $reports->table('ACCIDENT_VERIFY')->insert([
                'verify_id' => $verifyId,
                'verification_status' => 'Verified',
                'verification_date' => $now,
                'case_id' => $caseId,
            ]);
            $reports->table('ACCIDENT_REPORT')->where('report_id', $reportId)->update(['status' => 'Verified', 'verify_id' => $verifyId]);
            $reports->table('ACCIDENT_LOCATION')->where('report_id', $reportId)->update(['location_verified' => true]);

            $reports->commit();
            $cases->commit();
        } catch (Throwable $e) {
            $reports->rollBack();
            $cases->rollBack();
            report($e);

            return back()->with('error', 'The report was not verified because one of the databases did not respond. Nothing was changed. Try again.');
        }

        Audit::log('Verify report', 'Accident Reporting', $reportId, "Opened case {$caseId}");

        return redirect()->route('police.cases.show', $caseId)
            ->with('success', "{$reportId} verified. Case {$caseId} is open and assigned to you. Start by adding the vehicles and people involved.");
    }

    public function reject(Request $request, string $reportId): RedirectResponse
    {
        $reports = DB::connection('reports');
        abort_unless($reports->table('ACCIDENT_REPORT')->where('report_id', $reportId)->exists(), 404);

        try {
            $result = $reports->transaction(function ($db) use ($reportId) {
                $report = $db->table('ACCIDENT_REPORT')->where('report_id', $reportId)->lockForUpdate()->first();
                if ($report->status !== 'Pending') {
                    return $report->status;
                }

                $verifyId = NextId::for($db, 'ACCIDENT_VERIFY', 'verify_id', 'VER');
                $db->table('ACCIDENT_VERIFY')->insert([
                    'verify_id' => $verifyId,
                    'verification_status' => 'Rejected',
                    'verification_date' => now(),
                    'case_id' => null,
                ]);
                $db->table('ACCIDENT_REPORT')->where('report_id', $reportId)->update(['status' => 'Rejected', 'verify_id' => $verifyId]);

                return 'done';
            });
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'The report was not rejected because the Accident Report database did not respond. Try again.');
        }

        if ($result !== 'done') {
            return back()->with('error', "{$reportId} was already {$result} by another officer.");
        }

        Audit::log('Reject report', 'Accident Reporting', $reportId, 'No case opened');

        return redirect()->route('police.reports.index')->with('success', "{$reportId} rejected. No case was opened.");
    }

    /** Evidence files are kept outside the public folder; only signed-in police can open them. */
    public function evidence(string $evidenceId): StreamedResponse
    {
        $item = DB::connection('cases')->table('CASE_EVIDENCE')->where('evidence_id', $evidenceId)->first();
        abort_if(! $item || ! Storage::disk('local')->exists($item->file_path), 404, 'This evidence file is not on this server.');

        return Storage::disk('local')->response($item->file_path);
    }
}

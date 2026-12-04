<?php

namespace App\Http\Controllers\Police;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Databases;
use App\Support\Hub;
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

        // Pending: oldest first, so nothing waits forever. Everything else: newest first.
        [$reports, $error] = Hub::attempt('reports', fn () => Hub::page('reports', 'report_list', 'report_count', [
            'order' => $status === 'Pending' ? 'asc' : 'desc',
            'status' => $status === 'All' ? Hub::ALL : $status,
            'search' => Hub::like($search),
        ]));

        return view('police.reports.index', compact('reports', 'error', 'status', 'search'));
    }

    public function show(string $reportId): View
    {
        $report = Hub::first('reports', 'report_detail', ['report_id' => $reportId]);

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
            ->where('user_id', $report->user_id)->first(['full_name', 'user_id']));

        return view('police.reports.show', compact('report', 'evidence', 'evidenceError', 'case', 'caseError', 'reporterAccount'));
    }

    /**
     * Verify a report and open its case. This writes to two servers: the case and assignment in the
     * Case database (MySQL, on Exabytes) and the verification in the Accident Report database (through the Hub).
     * The Case transaction stays open until the Hub writes succeed; if they fail it is rolled back and the
     * verification row is removed again, so neither database is left half-done.
     */
    public function verify(Request $request, string $reportId): RedirectResponse
    {
        $data = $request->validate(['case_name' => ['required', 'string', 'max:200']]);

        $report = Hub::first('reports', 'report_status', ['report_id' => $reportId]);
        abort_if(! $report, 404);
        if ($report->status !== 'Pending') {
            return back()->with('error', "{$reportId} was already {$report->status} by another officer.");
        }

        $cases = DB::connection('cases');
        $officer = $request->user()->user_id;
        $verifyId = null;
        $cases->beginTransaction();
        try {
            $now = now();
            $caseId = NextId::for($cases, 'ACCIDENT_CASE', 'case_id', 'CAS');
            $cases->table('ACCIDENT_CASE')->insert([
                'case_id' => $caseId,
                'case_name' => $data['case_name'],
                'created_date' => $now,
                'updated_date' => $now,
                'closed_date' => null,
                'location_id' => $report->location_id,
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

            $verifyId = Hub::nextId('reports', 'max_verify_id', 'VER');
            Hub::run('reports', 'insert_verify', [
                'verify_id' => $verifyId, 'verification_status' => 'Verified', 'verification_date' => $now, 'case_id' => $caseId,
            ]);
            // Only succeeds if the report is still Pending, so two officers cannot both verify it.
            if (! Hub::run('reports', 'claim_report', ['status' => 'Verified', 'verify_id' => $verifyId, 'report_id' => $reportId])) {
                Hub::run('reports', 'delete_verify', ['verify_id' => $verifyId]);
                $cases->rollBack();

                return back()->with('error', "{$reportId} was just decided by another officer.");
            }
            Hub::run('reports', 'verify_location', ['report_id' => $reportId]);

            $cases->commit();
        } catch (Throwable $e) {
            $cases->rollBack();
            report($e);
            if ($verifyId) {
                try {
                    Hub::run('reports', 'delete_verify', ['verify_id' => $verifyId]);
                } catch (Throwable) {
                    // The verification row stays without a report pointing at it; harmless.
                }
            }

            return back()->with('error', 'The report was not verified because one of the databases did not respond. Nothing was changed. Try again.');
        }

        Audit::log('Verify report', 'Accident Reporting', $reportId, "Opened case {$caseId}");

        return redirect()->route('police.cases.show', $caseId)
            ->with('success', "{$reportId} verified. Case {$caseId} is open and assigned to you. Start by adding the vehicles and people involved.");
    }

    public function reject(Request $request, string $reportId): RedirectResponse
    {
        $report = Hub::first('reports', 'report_status', ['report_id' => $reportId]);
        abort_if(! $report, 404);
        if ($report->status !== 'Pending') {
            return back()->with('error', "{$reportId} was already {$report->status} by another officer.");
        }

        try {
            $verifyId = Hub::nextId('reports', 'max_verify_id', 'VER');
            Hub::run('reports', 'insert_verify', [
                'verify_id' => $verifyId, 'verification_status' => 'Rejected', 'verification_date' => now(), 'case_id' => null,
            ]);
            if (! Hub::run('reports', 'claim_report', ['status' => 'Rejected', 'verify_id' => $verifyId, 'report_id' => $reportId])) {
                Hub::run('reports', 'delete_verify', ['verify_id' => $verifyId]);

                return back()->with('error', "{$reportId} was just decided by another officer.");
            }
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'The report was not rejected because the Accident Report database did not respond. Try again.');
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

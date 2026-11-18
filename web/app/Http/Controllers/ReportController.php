<?php

namespace App\Http\Controllers;

use App\Support\Databases;
use App\Support\NextId;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Accident reports from the public (DFD process 2.0, Road Accident Reporting).
 */
class ReportController extends Controller
{
    public const TYPES = [
        'Vehicle collision', 'Motorcycle skid', 'Single vehicle crash', 'Pedestrian knocked down', 'Multi-vehicle collision',
    ];

    /** Rough bounding box of Melaka state, to catch a pin dropped in the wrong place. */
    public const BOUNDS = ['lat' => [2.0, 2.6], 'lng' => [101.95, 102.65]];

    public const EVIDENCE_PHOTO = 'EVT0001';

    public function create(Request $request): View
    {
        return view('reports.create', [
            'user' => $request->user(),
            'types' => self::TYPES,
            'districts' => HomeController::DISTRICTS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'reporter_name' => ['required', 'string', 'max:150'],
            'reporter_contact' => ['required', 'string', 'max:50'],
            'report_type' => ['required', Rule::in(self::TYPES)],
            'road' => ['required', 'string', 'max:150'],
            'district' => ['required', Rule::in(HomeController::DISTRICTS)],
            'latitude' => ['required', 'numeric', 'between:'.implode(',', self::BOUNDS['lat'])],
            'longitude' => ['required', 'numeric', 'between:'.implode(',', self::BOUNDS['lng'])],
            'statement' => ['required', 'string', 'min:20', 'max:2000'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'report_type.required' => 'Choose the type of accident.',
            'road.required' => 'Enter the road where it happened.',
            'district.required' => 'Choose the district.',
            'statement.required' => 'Describe what happened.',
            'latitude.required' => 'Pin the accident on the map, or type its coordinates.',
            'longitude.required' => 'Pin the accident on the map, or type its coordinates.',
            'latitude.between' => 'That point is outside Melaka. Check the pin on the map.',
            'longitude.between' => 'That point is outside Melaka. Check the pin on the map.',
            'statement.min' => 'Describe what happened in at least 20 characters.',
            'photo.max' => 'The photo must be 10 MB or smaller.',
        ]);

        $reports = DB::connection('reports');
        $storedPath = null;

        // The report and its location go to SQL Server; the photo record goes to the Case database (MySQL).
        // Both are written before the SQL Server transaction commits, so a failure leaves neither behind.
        $reports->beginTransaction();
        try {
            $reportId = NextId::for($reports, 'ACCIDENT_REPORT', 'report_id', 'RPT');
            $now = now();

            $reports->table('ACCIDENT_REPORT')->insert([
                'report_id' => $reportId,
                'reporter_name' => $data['reporter_name'],
                'report_type' => $data['report_type'],
                'date_submitted' => $now,
                'reporter_contact' => $data['reporter_contact'],
                'statement' => $data['statement'],
                'status' => 'Pending',
                'latitude' => round($data['latitude'], 7),
                'longitude' => round($data['longitude'], 7),
                'user_id' => $request->user()->user_id,
                'verify_id' => null,
            ]);

            $reports->table('ACCIDENT_LOCATION')->insert([
                'location_id' => NextId::for($reports, 'ACCIDENT_LOCATION', 'location_id', 'LOC'),
                'location_description' => $data['road'].', '.$data['district'],
                'location_verified' => false,
                'report_id' => $reportId,
            ]);

            if ($request->hasFile('photo')) {
                $file = $request->file('photo');
                $storedPath = $file->storeAs("evidence/{$reportId}", 'photo-1.'.$file->extension(), 'local');

                DB::connection('cases')->transaction(function ($cases) use ($storedPath, $reportId, $now) {
                    $cases->table('CASE_EVIDENCE')->insert([
                        'evidence_id' => NextId::for($cases, 'CASE_EVIDENCE', 'evidence_id', 'EVD'),
                        'file_path' => $storedPath,
                        'description' => 'Photo from reporter',
                        'upload_date' => $now,
                        'evidence_stage' => 'Report',
                        'report_id' => $reportId,
                        'case_id' => null,
                        'officer_id' => null,
                        'evidence_type_id' => self::EVIDENCE_PHOTO,
                    ]);
                });
            }

            $reports->commit();
        } catch (Throwable $e) {
            $reports->rollBack();
            if ($storedPath) {
                Storage::disk('local')->delete($storedPath);
            }
            report($e);

            return back()->withInput()->with('error',
                'Your report could not be saved because a RoadSafe database did not respond. Nothing was sent. Please try again in a minute.');
        }

        return redirect()->route('reports.mine')
            ->with('success', "Report {$reportId} sent. Traffic police will review it, and its status will change here.");
    }

    public function mine(Request $request): View
    {
        [$reports, $error] = Databases::attempt('reports', fn ($db) => $db->table('ACCIDENT_REPORT as r')
            ->leftJoin('ACCIDENT_LOCATION as l', 'l.report_id', '=', 'r.report_id')
            ->leftJoin('ACCIDENT_VERIFY as v', 'v.verify_id', '=', 'r.verify_id')
            ->where('r.user_id', $request->user()->user_id)
            ->orderByDesc('r.date_submitted')
            ->get(['r.report_id', 'r.report_type', 'r.date_submitted', 'r.status', 'l.location_description', 'v.case_id', 'v.verification_date']),
            collect());

        // Case progress lives in another database, so fetch it separately and join in PHP.
        $caseIds = $reports->pluck('case_id')->filter()->unique()->values();
        [$cases, $caseError] = $caseIds->isEmpty() ? [collect(), null] : Databases::attempt('cases', fn ($db) => $db->table('ACCIDENT_CASE as c')
            ->join('CASE_STATUS_LOOKUP as s', 's.case_status_id', '=', 'c.case_status_id')
            ->whereIn('c.case_id', $caseIds)
            ->get(['c.case_id', 's.case_status_name', 'c.updated_date'])
            ->keyBy('case_id'), collect());

        return view('reports.mine', compact('reports', 'error', 'cases', 'caseError'));
    }
}

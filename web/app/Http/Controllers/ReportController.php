<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use App\Support\Databases;
use App\Support\Hub;
use App\Support\NextId;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Accident reports from the public (DFD process 2.0, Road Accident Reporting).
 */
class ReportController extends Controller
{
    public const TYPES = [
        'Vehicle collision', 'Motorcycle skid', 'Single vehicle crash', 'Pedestrian knocked down', 'Multi-vehicle collision', 'Others',
    ];

    /** Rough bounding box of Melaka state, to catch a pin dropped in the wrong place. */
    public const BOUNDS = ['lat' => [2.0, 2.6], 'lng' => [101.95, 102.65]];

    public const EVIDENCE_PHOTO = 'EVT0001';
    public const EVIDENCE_VIDEO = 'EVT0007';
    public const MAX_FILES = 3;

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
        $others = $request->input('report_type') === 'Others';
        $data = $request->validate([
            'report_type' => ['required', Rule::in(self::TYPES)],
            'road' => ['required', 'string', 'min:3', 'max:150'],
            'district' => ['required', Rule::in(HomeController::DISTRICTS)],
            'latitude' => ['required', 'numeric', 'between:'.implode(',', self::BOUNDS['lat'])],
            'longitude' => ['required', 'numeric', 'between:'.implode(',', self::BOUNDS['lng'])],
            // "Others" needs a fuller description, since the type alone says nothing.
            'statement' => ['required', 'string', $others ? 'min:40' : 'min:20', 'max:2000'],
            'media' => ['nullable', 'array', 'max:'.self::MAX_FILES],
            'media.*' => ['file', 'mimes:jpg,jpeg,png,webp,mp4,mov,webm', 'max:51200'],
        ], [
            'report_type.required' => 'Choose the type of accident.',
            'road.required' => 'Enter the road where it happened.',
            'district.required' => 'Choose the district.',
            'statement.required' => 'Describe what happened.',
            'latitude.required' => 'Tap the map where the accident happened, or use your current location.',
            'longitude.required' => 'Tap the map where the accident happened, or use your current location.',
            'latitude.between' => 'That point is outside Melaka. Move the pin on the map.',
            'longitude.between' => 'That point is outside Melaka. Move the pin on the map.',
            'statement.min' => $others
                ? 'For "Others", describe what happened in at least 40 characters.'
                : 'Describe what happened in at least 20 characters.',
            'media.max' => 'Attach up to '.self::MAX_FILES.' photos or videos.',
            'media.*.mimes' => 'Photos must be JPG, PNG or WebP; videos must be MP4, MOV or WebM.',
            'media.*.max' => 'Each photo or video must be 50 MB or smaller.',
        ]);

        // The reporter is the signed-in account.
        $user = $request->user();
        $storedPaths = [];
        $reportId = null;

        // The report and its location go to the Accident Report database through the Hub; photo and video
        // records go to the Case database. If anything fails, what was already written is removed again.
        try {
            $reportId = Hub::nextId('reports', 'max_report_id', 'RPT');
            $now = now();

            Hub::run('reports', 'insert_report', [
                'report_id' => $reportId,
                'reporter_name' => $user->full_name,
                'report_type' => $data['report_type'],
                'date_submitted' => $now,
                'reporter_contact' => $user->phone_number ?? $user->email,
                'statement' => $data['statement'],
                'latitude' => round($data['latitude'], 7),
                'longitude' => round($data['longitude'], 7),
                'user_id' => $user->user_id,
            ]);
            Hub::run('reports', 'insert_location', [
                'location_id' => Hub::nextId('reports', 'max_location_id', 'LOC'),
                'location_description' => trim($data['road']).', '.$data['district'],
                'report_id' => $reportId,
            ]);

            $files = $request->file('media', []);
            if ($files) {
                DB::connection('cases')->transaction(function ($cases) use ($files, $reportId, $now, &$storedPaths) {
                    foreach (array_values($files) as $i => $file) {
                        $isVideo = str_starts_with((string) $file->getMimeType(), 'video/');
                        $name = ($isVideo ? 'video-' : 'photo-').($i + 1).'.'.$file->extension();
                        $path = $file->storeAs("evidence/{$reportId}", $name, 'local');
                        $storedPaths[] = $path;
                        $cases->table('CASE_EVIDENCE')->insert([
                            'evidence_id' => NextId::for($cases, 'CASE_EVIDENCE', 'evidence_id', 'EVD'),
                            'file_path' => $path,
                            'description' => $isVideo ? 'Video from reporter' : 'Photo from reporter',
                            'upload_date' => $now,
                            'evidence_stage' => 'Report',
                            'report_id' => $reportId,
                            'case_id' => null,
                            'officer_id' => null,
                            'evidence_type_id' => $isVideo ? self::EVIDENCE_VIDEO : self::EVIDENCE_PHOTO,
                        ]);
                    }
                });
            }
        } catch (Throwable $e) {
            report($e);
            Storage::disk('local')->delete($storedPaths);
            if ($reportId) {
                try {
                    Hub::run('reports', 'delete_location_of_report', ['report_id' => $reportId]);
                    Hub::run('reports', 'delete_report', ['report_id' => $reportId]);
                } catch (Throwable) {
                    // Nothing more can be done here; the report stays Pending and police can reject it.
                }
            }

            return back()->withInput()->with('error',
                'Your report could not be saved because a RoadSafe database did not respond. Nothing was sent. Please try again in a minute.');
        }
        Audit::log('Send report', 'Accident Reporting', $reportId, $data['report_type'].' at '.trim($data['road']));

        return redirect()->route('reports.show', $reportId)
            ->with('success', "Report {$reportId} sent. Traffic police will review it, and its status will change here.");
    }

    /**
     * Public dashboard: how a report moves through RoadSafe, the person's own reports at a glance,
     * and the state-wide numbers that used to sit on the home page.
     */
    public function dashboard(Request $request): View
    {
        $userId = $request->user()->user_id;
        [$stats, $statsError] = Hub::attempt('reports', function () use ($userId) {
            $counts = Hub::first('reports', 'report_counts', ['since' => now()->subDays(30)]);
            // Verified accidents per place in the last year, added up by district (the place ends with the district).
            $places = Hub::rows('reports', 'verified_by_location', ['since' => now()->subYear()]);
            $districts = [];
            foreach (HomeController::DISTRICTS as $district) {
                $districts[$district] = (int) $places->filter(fn ($p) => str_ends_with((string) $p->location_description, $district))->sum('total');
            }

            return [
                'received' => (int) ($counts->received ?? 0),
                'verified' => (int) ($counts->verified ?? 0),
                'pending' => (int) ($counts->pending ?? 0),
                'districts' => $districts,
                'mine' => Hub::rows('reports', 'my_status_counts', ['user_id' => $userId])->pluck('total', 'status')->map(fn ($n) => (int) $n),
            ];
        });

        // The hotspot map used to be its own page; it now sits on the dashboard.
        return view('reports.dashboard', ['stats' => $stats, 'statsError' => $statsError, 'map' => HotspotController::publicMap()]);
    }

    /** One of the person's own reports, read-only: what they sent and how far it has gone. */
    public function show(Request $request, string $reportId): View
    {
        $report = Hub::first('reports', 'my_report', ['report_id' => $reportId, 'user_id' => $request->user()->user_id]);
        abort_if(! $report, 404, "You have no report {$reportId}.");

        [$media, $mediaError] = Databases::attempt('cases', fn ($db) => $db->table('CASE_EVIDENCE')
            ->where('report_id', $reportId)->where('evidence_stage', 'Report')->orderBy('upload_date')->get(), collect());

        [$case] = $report->case_id ? Databases::attempt('cases', fn ($db) => $db->table('ACCIDENT_CASE as c')
            ->join('CASE_STATUS_LOOKUP as s', 's.case_status_id', '=', 'c.case_status_id')
            ->where('c.case_id', $report->case_id)->first(['c.case_id', 's.case_status_name', 'c.updated_date'])) : [null];

        return view('reports.show', compact('report', 'media', 'mediaError', 'case'));
    }

    /** A photo or video the person attached to their own report. */
    public function media(Request $request, string $evidenceId): StreamedResponse
    {
        $item = DB::connection('cases')->table('CASE_EVIDENCE')->where('evidence_id', $evidenceId)->where('evidence_stage', 'Report')->first();
        $owns = $item && Hub::first('reports', 'my_report', ['report_id' => $item->report_id, 'user_id' => $request->user()->user_id]);
        abort_unless($owns && Storage::disk('local')->exists($item->file_path), 404);

        return Storage::disk('local')->response($item->file_path);
    }

    public function mine(Request $request): View
    {
        [$reports, $error] = Hub::attempt('reports', fn () => Hub::rows('reports', 'my_reports', ['user_id' => $request->user()->user_id]), collect());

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

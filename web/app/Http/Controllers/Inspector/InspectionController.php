<?php

namespace App\Http\Controllers\Inspector;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Police\CaseController;
use App\Http\Controllers\ReportController as PublicReports;
use App\Models\User;
use App\Support\Databases;
use App\Support\NextId;
use App\Support\People;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Road inspections, hazards and corrective actions (DFD 4.0 Road Inspection).
 * Stored in the Inspection database: PostgreSQL on Windows, so table names are lowercase in code.
 */
class InspectionController extends Controller
{
    public const HAZARD_TYPES = ['Pothole', 'Faded road markings', 'Damaged guardrail', 'Poor street lighting',
        'Water ponding', 'Overgrown vegetation', 'Missing signage', 'Other'];
    public const SEVERITIES = ['Low', 'Medium', 'High', 'Critical'];
    public const AGENCIES = ['JKR Melaka', 'Majlis Bandaraya Melaka Bersejarah', 'Majlis Perbandaran Hang Tuah Jaya',
        'Majlis Perbandaran Alor Gajah', 'Majlis Perbandaran Jasin', 'PLUS Malaysia'];
    public const ACTION_STATUSES = ['Pending', 'In Progress', 'Completed'];

    /** Which status an inspection can move to from each status. */
    public const NEXT = [
        'Scheduled' => ['In Progress', 'Cancelled'],
        'In Progress' => ['Completed', 'Cancelled'],
        'Completed' => [],
        'Cancelled' => [],
    ];

    public function index(Request $request): View
    {
        $view = in_array($request->query('view'), ['upcoming', 'past', 'all'], true) ? $request->query('view') : 'upcoming';
        $mine = $request->query('who') !== 'all';
        $me = $request->user()->user_id;

        [$items, $error] = Databases::attempt('inspections', function ($db) use ($view, $mine, $me) {
            $query = $db->table('inspection_schedule as s')
                ->leftJoin('hazard_record as h', 'h.schedule_id', '=', 's.schedule_id')
                ->groupBy('s.schedule_id')
                ->select(['s.*', DB::raw('COUNT(h.hazard_id) as hazards')]);

            if ($view === 'upcoming') {
                $query->whereIn('s.status', ['Scheduled', 'In Progress'])->orderBy('s.inspection_date');
            } elseif ($view === 'past') {
                $query->whereIn('s.status', ['Completed', 'Cancelled'])->orderByDesc('s.inspection_date');
            } else {
                $query->orderByDesc('s.inspection_date');
            }
            if ($mine) {
                $query->where('s.inspector_id', $me);
            }

            return $query->paginate(15)->withQueryString();
        });

        $rows = $items ? collect($items->items()) : collect();
        $caseIds = $rows->pluck('case_id')->filter()->unique();
        [$cases] = $caseIds->isEmpty() ? [collect()] : Databases::attempt('cases', fn ($db) => $db->table('ACCIDENT_CASE')
            ->whereIn('case_id', $caseIds)->pluck('case_name', 'case_id'), collect());
        $inspectors = People::names($rows->pluck('inspector_id'));

        return view('inspector.inspections.index', compact('items', 'error', 'view', 'mine', 'cases', 'inspectors'));
    }

    public function create(Request $request): View
    {
        // Open accident cases with no inspection yet (Case DB, MySQL, minus what the Inspection DB already covers).
        [$covered] = Databases::attempt('inspections', fn ($db) => $db->table('inspection_schedule')
            ->whereNotNull('case_id')->where('status', '<>', 'Cancelled')->pluck('case_id'), collect());
        [$openCases, $casesError] = Databases::attempt('cases', fn ($db) => $db->table('ACCIDENT_CASE')
            ->where('case_status_id', '<>', CaseController::CLOSED)
            ->orderByDesc('created_date')
            ->get(['case_id', 'case_name', 'location_id', 'created_date']), collect());

        // Location names for those cases come from the Report DB (SQL Server).
        [$locations] = $openCases->isEmpty() ? [collect()] : Databases::attempt('reports', fn ($db) => $db->table('ACCIDENT_LOCATION')
            ->whereIn('location_id', $openCases->pluck('location_id'))->pluck('location_description', 'location_id'), collect());

        [$inspectors, $inspectorsError] = Databases::attempt('users', fn ($db) => $db->table('USERS')
            ->where('role_id', User::ROLE_INSPECTOR)->where('account_status', 'Active')->orderBy('full_name')->pluck('full_name', 'user_id'), collect());

        $uncovered = $openCases->reject(fn ($c) => $covered->contains($c->case_id))->values();

        return view('inspector.inspections.create', [
            'uncovered' => $uncovered,
            'allOpen' => $openCases,
            'locations' => $locations,
            'casesError' => $casesError,
            'inspectors' => $inspectors,
            'inspectorsError' => $inspectorsError,
            'selectedCase' => $request->query('case'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'inspection_date' => ['required', 'date', 'after_or_equal:today'],
            'location_area' => ['required', 'string', 'max:200'],
            'case_id' => ['nullable', 'string'],
            'inspector_id' => ['required', 'string'],
        ], [
            'inspection_date.after_or_equal' => 'Schedule from today onwards.',
            'location_area.required' => 'Enter the road or area to inspect.',
        ]);

        // The case lives in the Case DB (MySQL) and the inspector in the User DB; check both before writing to PostgreSQL.
        $data['case_id'] = $data['case_id'] ?? null;
        if ($data['case_id'] && ! DB::connection('cases')->table('ACCIDENT_CASE')->where('case_id', $data['case_id'])->exists()) {
            return back()->withInput()->withErrors(['case_id' => 'That case does not exist.']);
        }
        $isInspector = DB::connection('users')->table('USERS')->where('user_id', $data['inspector_id'])
            ->where('role_id', User::ROLE_INSPECTOR)->where('account_status', 'Active')->exists();
        if (! $isInspector) {
            return back()->withInput()->withErrors(['inspector_id' => 'Choose an active road inspector.']);
        }

        $db = DB::connection('inspections');
        $id = $db->transaction(function ($db) use ($data) {
            $id = NextId::for($db, 'inspection_schedule', 'schedule_id', 'SCH');
            $db->table('inspection_schedule')->insert([
                'schedule_id' => $id,
                'inspection_date' => Carbon::parse($data['inspection_date']),
                'location_area' => $data['location_area'],
                'status' => 'Scheduled',
                'case_id' => $data['case_id'] ?: null,
                'inspector_id' => $data['inspector_id'],
            ]);

            return $id;
        });

        return redirect()->route('inspector.inspections.show', $id)->with('success', "{$id} scheduled.");
    }

    public function show(string $scheduleId): View
    {
        $db = DB::connection('inspections');
        $inspection = $db->table('inspection_schedule')->where('schedule_id', $scheduleId)->first();
        abort_if(! $inspection, 404, "Inspection {$scheduleId} does not exist.");

        $hazards = $db->table('hazard_record')->where('schedule_id', $scheduleId)->orderBy('reported_at')->get();
        $actions = $db->table('corrective_action')->whereIn('hazard_id', $hazards->pluck('hazard_id'))->orderBy('action_id')->get()->groupBy('hazard_id');

        // The linked case (MySQL) and the accident spot from its report (SQL Server).
        [$case, $caseError] = $inspection->case_id
            ? Databases::attempt('cases', fn ($c) => $c->table('ACCIDENT_CASE as c')
                ->join('CASE_STATUS_LOOKUP as s', 's.case_status_id', '=', 'c.case_status_id')
                ->where('c.case_id', $inspection->case_id)->first(['c.case_id', 'c.case_name', 'c.location_id', 's.case_status_name']))
            : [null, null];
        [$spot] = $case
            ? Databases::attempt('reports', fn ($r) => $r->table('ACCIDENT_LOCATION as l')
                ->join('ACCIDENT_REPORT as rp', 'rp.report_id', '=', 'l.report_id')
                ->where('l.location_id', $case->location_id)
                ->first(['l.location_description', 'rp.latitude', 'rp.longitude', 'rp.report_type']))
            : [null];

        return view('inspector.inspections.show', [
            'inspection' => $inspection,
            'hazards' => $hazards,
            'actions' => $actions,
            'case' => $case,
            'caseError' => $caseError,
            'spot' => $spot,
            'names' => People::names($actions->flatten(1)->pluck('user_id')->push($inspection->inspector_id)),
            'next' => self::NEXT[$inspection->status] ?? [],
        ]);
    }

    public function updateStatus(Request $request, string $scheduleId): RedirectResponse
    {
        $db = DB::connection('inspections');
        $inspection = $db->table('inspection_schedule')->where('schedule_id', $scheduleId)->first();
        abort_if(! $inspection, 404);
        $data = $request->validate(['status' => ['required', Rule::in(self::NEXT[$inspection->status] ?? [])]],
            ['status.in' => "A {$inspection->status} inspection cannot change to that status."]);

        $db->table('inspection_schedule')->where('schedule_id', $scheduleId)->update($data);

        return back()->with('success', match ($data['status']) {
            'In Progress' => "{$scheduleId} started. Record each hazard you find.",
            'Completed' => "{$scheduleId} completed.",
            default => "{$scheduleId} cancelled.",
        });
    }

    public function addHazard(Request $request, string $scheduleId): RedirectResponse
    {
        $db = DB::connection('inspections');
        $inspection = $db->table('inspection_schedule')->where('schedule_id', $scheduleId)->first();
        abort_if(! $inspection, 404);
        if (! in_array($inspection->status, ['In Progress', 'Completed'], true)) {
            return back()->with('error', "Start {$scheduleId} before recording hazards. It is {$inspection->status} now.");
        }

        $data = $request->validateWithBag('hazard', [
            'hazard_type' => ['required', Rule::in(self::HAZARD_TYPES)],
            'severity_level' => ['required', Rule::in(self::SEVERITIES)],
            'latitude' => ['required', 'numeric', 'between:'.implode(',', PublicReports::BOUNDS['lat'])],
            'longitude' => ['required', 'numeric', 'between:'.implode(',', PublicReports::BOUNDS['lng'])],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'latitude.required' => 'Enter where the hazard is, or use the accident spot.',
            'latitude.between' => 'That point is outside Melaka.',
            'longitude.between' => 'That point is outside Melaka.',
            'photo.max' => 'The photo must be 10 MB or smaller.',
        ]);

        $hazardId = NextId::for($db, 'hazard_record', 'hazard_id', 'HZD');
        $path = $request->hasFile('photo')
            ? $request->file('photo')->storeAs("inspections/{$scheduleId}", $hazardId.'.'.$request->file('photo')->extension(), 'local')
            : null;

        try {
            $db->table('hazard_record')->insert([
                'hazard_id' => $hazardId,
                'hazard_type' => $data['hazard_type'],
                'severity_level' => $data['severity_level'],
                'latitude' => round($data['latitude'], 7),
                'longitude' => round($data['longitude'], 7),
                'image_url' => $path,
                'reported_at' => now(),
                'schedule_id' => $scheduleId,
            ]);
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }

        return back()->with('success', "{$hazardId} recorded: {$data['hazard_type']}, {$data['severity_level']}."
            .($data['severity_level'] === 'Low' ? '' : ' Add a repair order for it below.'));
    }

    public function hazardPhoto(string $hazardId): StreamedResponse
    {
        $path = DB::connection('inspections')->table('hazard_record')->where('hazard_id', $hazardId)->value('image_url');
        abort_if(! $path || ! Storage::disk('local')->exists($path), 404, 'This photo is not on this server.');

        return Storage::disk('local')->response($path);
    }

    public function addAction(Request $request, string $hazardId): RedirectResponse
    {
        $db = DB::connection('inspections');
        abort_unless($db->table('hazard_record')->where('hazard_id', $hazardId)->exists(), 404);
        $data = $request->validateWithBag('action-'.$hazardId, [
            'action_details' => ['required', 'string', 'min:5', 'max:500'],
            'assigned_agency' => ['required', Rule::in(self::AGENCIES)],
        ], ['action_details.required' => 'Describe the repair needed.']);

        $actionId = NextId::for($db, 'corrective_action', 'action_id', 'ACT');
        $db->table('corrective_action')->insert($data + [
            'action_id' => $actionId,
            'action_status' => 'Pending',
            'completed_at' => null,
            'hazard_id' => $hazardId,
            'user_id' => $request->user()->user_id,
        ]);

        return back()->with('success', "Repair order {$actionId} sent to {$data['assigned_agency']}.");
    }

    public function actions(Request $request): View
    {
        $status = in_array($request->query('status'), [...self::ACTION_STATUSES, 'open', 'all'], true) ? $request->query('status') : 'open';
        $agency = in_array($request->query('agency'), self::AGENCIES, true) ? $request->query('agency') : null;

        [$actions, $error] = Databases::attempt('inspections', function ($db) use ($status, $agency) {
            $query = $db->table('corrective_action as a')
                ->join('hazard_record as h', 'h.hazard_id', '=', 'a.hazard_id')
                ->join('inspection_schedule as s', 's.schedule_id', '=', 'h.schedule_id')
                ->select(['a.*', 'h.hazard_type', 'h.severity_level', 'h.reported_at', 's.schedule_id', 's.location_area'])
                ->orderByRaw("CASE h.severity_level WHEN 'Critical' THEN 1 WHEN 'High' THEN 2 WHEN 'Medium' THEN 3 ELSE 4 END")
                ->orderBy('h.reported_at');

            if ($status === 'open') {
                $query->where('a.action_status', '<>', 'Completed');
            } elseif ($status !== 'all') {
                $query->where('a.action_status', $status);
            }
            if ($agency) {
                $query->where('a.assigned_agency', $agency);
            }

            return $query->paginate(15)->withQueryString();
        });

        return view('inspector.actions', compact('actions', 'error', 'status', 'agency'));
    }

    public function updateAction(Request $request, string $actionId): RedirectResponse
    {
        $db = DB::connection('inspections');
        $action = $db->table('corrective_action')->where('action_id', $actionId)->first();
        abort_if(! $action, 404);
        $data = $request->validate(['action_status' => ['required', Rule::in(self::ACTION_STATUSES)]]);

        $db->table('corrective_action')->where('action_id', $actionId)->update([
            'action_status' => $data['action_status'],
            // The schema requires a completion time for Completed, and clears it if the repair is reopened.
            'completed_at' => $data['action_status'] === 'Completed' ? ($action->completed_at ?? now()) : null,
        ]);

        return back()->with('success', "{$actionId} is now {$data['action_status']}.");
    }
}

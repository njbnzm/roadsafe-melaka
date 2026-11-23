<?php

namespace App\Http\Controllers\Inspector;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Police\CaseController;
use App\Http\Controllers\ReportController as PublicReports;
use App\Models\User;
use App\Support\Audit;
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

    /** How long each severity may wait for repair. Critical hazards must be made safe within 24 hours. */
    public const REPAIR_HOURS = ['Critical' => 24, 'High' => 72, 'Medium' => 14 * 24, 'Low' => 30 * 24];

    /** Which status an inspection can move to from each status. A request is accepted with accept(), not here. */
    public const NEXT = [
        'Requested' => ['Cancelled'],
        'Scheduled' => ['In Progress', 'Cancelled'],
        'In Progress' => ['Completed', 'Cancelled'],
        'Completed' => [],
        'Cancelled' => [],
    ];

    public function index(Request $request): View
    {
        $view = in_array($request->query('view'), ['requests', 'upcoming', 'past', 'all'], true) ? $request->query('view') : 'upcoming';
        $mine = $request->query('who') !== 'all';
        $me = $request->user()->user_id;

        [$items, $error] = Databases::attempt('inspections', function ($db) use ($view, $mine, $me) {
            $query = $db->table('inspection_schedule as s')
                ->leftJoin('hazard_record as h', 'h.schedule_id', '=', 's.schedule_id')
                ->groupBy('s.schedule_id')
                ->select(['s.*', DB::raw('COUNT(h.hazard_id) as hazards')]);

            if ($view === 'requests') {
                // Police referrals wait for any inspector to accept them, so "mine" does not apply.
                $query->where('s.status', 'Requested')->orderBy('s.inspection_date');
            } elseif ($view === 'upcoming') {
                $query->whereIn('s.status', ['Scheduled', 'In Progress'])->orderBy('s.inspection_date');
            } elseif ($view === 'past') {
                $query->whereIn('s.status', ['Completed', 'Cancelled'])->orderByDesc('s.inspection_date');
            } else {
                $query->orderByDesc('s.inspection_date');
            }
            if ($mine && $view !== 'requests') {
                $query->where('s.inspector_id', $me);
            }

            return [
                'page' => $query->paginate(15)->withQueryString(),
                'requests' => $db->table('inspection_schedule')->where('status', 'Requested')->count(),
            ];
        });
        $requestCount = $items['requests'] ?? 0;
        $items = $items['page'] ?? null;

        $rows = $items ? collect($items->items()) : collect();
        $caseIds = $rows->pluck('case_id')->filter()->unique();
        [$cases] = $caseIds->isEmpty() ? [collect()] : Databases::attempt('cases', fn ($db) => $db->table('ACCIDENT_CASE')
            ->whereIn('case_id', $caseIds)->pluck('case_name', 'case_id'), collect());
        $inspectors = People::names($rows->pluck('inspector_id')->merge($rows->pluck('requested_by'))->filter());

        return view('inspector.inspections.index', compact('items', 'error', 'view', 'mine', 'cases', 'inspectors', 'requestCount'));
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
            'names' => People::names($actions->flatten(1)->pluck('user_id')->push($inspection->inspector_id)->push($inspection->requested_by)->filter()),
            'next' => self::NEXT[$inspection->status] ?? [],
        ]);
    }

    /** An inspector takes a traffic police referral and books a date for it. */
    public function accept(Request $request, string $scheduleId): RedirectResponse
    {
        $db = DB::connection('inspections');
        $data = $request->validateWithBag('accept', [
            'inspection_date' => ['required', 'date', 'after_or_equal:today'],
        ], ['inspection_date.after_or_equal' => 'Choose today or a later date.']);

        $updated = $db->table('inspection_schedule')->where('schedule_id', $scheduleId)->where('status', 'Requested')->update([
            'status' => 'Scheduled',
            'inspector_id' => $request->user()->user_id,
            'inspection_date' => Carbon::parse($data['inspection_date']),
        ]);
        if (! $updated) {
            return back()->with('error', "{$scheduleId} was already taken by another inspector or cancelled.");
        }
        Audit::log('Accept inspection request', 'Road Inspection', $scheduleId, 'Scheduled for '.Carbon::parse($data['inspection_date'])->format('j M Y, g:i a'));

        return redirect()->route('inspector.inspections.show', $scheduleId)
            ->with('success', "{$scheduleId} is yours, scheduled for ".Carbon::parse($data['inspection_date'])->format('j M Y, g:i a').'.');
    }

    public function updateStatus(Request $request, string $scheduleId): RedirectResponse
    {
        $db = DB::connection('inspections');
        $inspection = $db->table('inspection_schedule')->where('schedule_id', $scheduleId)->first();
        abort_if(! $inspection, 404);
        $data = $request->validate(['status' => ['required', Rule::in(self::NEXT[$inspection->status] ?? [])]],
            ['status.in' => "A {$inspection->status} inspection cannot change to that status."]);

        if ($inspection->status === 'Scheduled' && $inspection->inspector_id !== $request->user()->user_id && $data['status'] === 'In Progress') {
            return back()->with('error', "{$scheduleId} is assigned to another inspector.");
        }

        $db->table('inspection_schedule')->where('schedule_id', $scheduleId)->update($data + match ($data['status']) {
            'In Progress' => ['started_at' => now()],
            'Completed' => ['completed_at' => now()],
            default => [],
        });
        Audit::log('Inspection '.strtolower($data['status']), 'Road Inspection', $scheduleId);

        $logged = $data['status'] === 'Completed' && $inspection->case_id
            ? $this->reportToCase($db, $inspection, $request->user()->user_id)
            : null;

        return back()->with('success', match ($data['status']) {
            'In Progress' => "{$scheduleId} started. Record each hazard you find.",
            'Completed' => "{$scheduleId} completed.".match ($logged) {
                true => " The findings were added to case {$inspection->case_id}'s investigation log.",
                false => " The Case database did not respond, so the findings were not added to case {$inspection->case_id}'s log. Tell the investigating officer.",
                default => '',
            },
            default => "{$scheduleId} cancelled.",
        });
    }

    /**
     * Writes the inspection result into the accident case's investigation log (Case DB, MySQL),
     * so the investigating officers see it next to their own findings.
     */
    private function reportToCase($db, object $inspection, string $inspectorId): bool
    {
        $hazards = $db->table('hazard_record')->where('schedule_id', $inspection->schedule_id)
            ->orderByRaw("CASE severity_level WHEN 'Critical' THEN 1 WHEN 'High' THEN 2 WHEN 'Medium' THEN 3 ELSE 4 END")
            ->get(['hazard_type', 'severity_level', 'location_description']);
        $summary = $hazards->isEmpty()
            ? 'no road hazards were found'
            : $hazards->count().' '.str('hazard')->plural($hazards->count()).' found: '
                .$hazards->map(fn ($h) => "{$h->hazard_type} ({$h->severity_level})".($h->location_description ? " at {$h->location_description}" : ''))->implode('; ');

        [$ok] = Databases::attempt('cases', function ($cases) use ($inspection, $inspectorId, $summary) {
            $cases->transaction(function () use ($cases, $inspection, $inspectorId, $summary) {
                $cases->table('INVESTIGATION_LOG')->insert([
                    'log_id' => NextId::for($cases, 'INVESTIGATION_LOG', 'log_id', 'LOG'),
                    'findings' => str("Road inspection {$inspection->schedule_id} completed at {$inspection->location_area}: {$summary}.")->limit(995)->toString(),
                    'log_date' => now(),
                    'case_id' => $inspection->case_id,
                    'officer_id' => $inspectorId,
                ]);
                $cases->table('ACCIDENT_CASE')->where('case_id', $inspection->case_id)->update(['updated_date' => now()]);
            });

            return true;
        }, false);

        return (bool) $ok;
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
            'location_description' => ['required', 'string', 'min:3', 'max:200'],
            'latitude' => ['required', 'numeric', 'between:'.implode(',', PublicReports::BOUNDS['lat'])],
            'longitude' => ['required', 'numeric', 'between:'.implode(',', PublicReports::BOUNDS['lng'])],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'latitude.required' => 'Tap the map where the hazard is.',
            'location_description.required' => 'Describe where it is, e.g. "Left lane, 50 m before the traffic lights".',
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
                'location_description' => $data['location_description'],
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
            .($data['severity_level'] === 'Low' ? '' : ' Send a maintenance request for it below.'));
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
        $hazard = $db->table('hazard_record')->where('hazard_id', $hazardId)->first();
        abort_if(! $hazard, 404);
        $data = $request->validateWithBag('action-'.$hazardId, [
            'action_details' => ['required', 'string', 'min:5', 'max:500'],
            'assigned_agency' => ['required', Rule::in(self::AGENCIES)],
            'assigned_to' => ['required', 'string', 'min:3', 'max:150'],
            'workers_needed' => ['required', 'integer', 'between:1,50'],
        ], [
            'action_details.required' => 'Describe the repair needed.',
            'assigned_to.required' => 'Say which team or contractor will do the work.',
            'workers_needed.between' => 'Enter between 1 and 50 workers.',
        ]);

        $due = now()->addHours(self::REPAIR_HOURS[$hazard->severity_level] ?? 30 * 24);
        $actionId = NextId::for($db, 'corrective_action', 'action_id', 'ACT');
        $db->table('corrective_action')->insert($data + [
            'action_id' => $actionId,
            'action_status' => 'Pending',
            'completed_at' => null,
            'start_at' => null,
            'due_at' => $due,
            'hazard_id' => $hazardId,
            'user_id' => $request->user()->user_id,
        ]);
        Audit::log('Send maintenance request', 'Road Inspection', $actionId, "{$data['assigned_agency']}, {$data['assigned_to']}");

        return back()->with('success', "Maintenance request {$actionId} sent to {$data['assigned_to']} ({$data['assigned_agency']}). Due by {$due->format('j M, g:i a')}.");
    }

    public function actions(Request $request): View
    {
        $status = in_array($request->query('status'), [...self::ACTION_STATUSES, 'open', 'overdue', 'all'], true) ? $request->query('status') : 'open';
        $agency = in_array($request->query('agency'), self::AGENCIES, true) ? $request->query('agency') : null;

        [$actions, $error] = Databases::attempt('inspections', function ($db) use ($status, $agency) {
            $query = $db->table('corrective_action as a')
                ->join('hazard_record as h', 'h.hazard_id', '=', 'a.hazard_id')
                ->join('inspection_schedule as s', 's.schedule_id', '=', 'h.schedule_id')
                ->select(['a.*', 'h.hazard_type', 'h.severity_level', 'h.reported_at', 'h.location_description', 's.schedule_id', 's.location_area'])
                ->orderByRaw("CASE WHEN a.action_status <> 'Completed' AND a.due_at < NOW() THEN 0 ELSE 1 END")
                ->orderByRaw("CASE h.severity_level WHEN 'Critical' THEN 1 WHEN 'High' THEN 2 WHEN 'Medium' THEN 3 ELSE 4 END")
                ->orderBy('a.due_at');

            if ($status === 'open') {
                $query->where('a.action_status', '<>', 'Completed');
            } elseif ($status === 'overdue') {
                $query->where('a.action_status', '<>', 'Completed')->where('a.due_at', '<', now());
            } elseif ($status !== 'all') {
                $query->where('a.action_status', $status);
            }
            if ($agency) {
                $query->where('a.assigned_agency', $agency);
            }

            return $query->paginate(15)->withQueryString();
        });

        $names = People::names($actions ? collect($actions->items())->pluck('user_id') : []);

        return view('inspector.actions', compact('actions', 'error', 'status', 'agency', 'names'));
    }

    public function updateAction(Request $request, string $actionId): RedirectResponse
    {
        $db = DB::connection('inspections');
        $action = $db->table('corrective_action')->where('action_id', $actionId)->first();
        abort_if(! $action, 404);
        $data = $request->validate(['action_status' => ['required', Rule::in(self::ACTION_STATUSES)]]);

        $db->table('corrective_action')->where('action_id', $actionId)->update([
            'action_status' => $data['action_status'],
            // Work starts the first time it moves off Pending; a reopened repair keeps its start time.
            'start_at' => $data['action_status'] === 'Pending' ? null : ($action->start_at ?? now()),
            // The schema requires a completion time for Completed, and clears it if the repair is reopened.
            'completed_at' => $data['action_status'] === 'Completed' ? ($action->completed_at ?? now()) : null,
        ]);
        Audit::log('Maintenance '.strtolower($data['action_status']), 'Road Inspection', $actionId);

        return back()->with('success', "{$actionId} is now {$data['action_status']}.");
    }
}

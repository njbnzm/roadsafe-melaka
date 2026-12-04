<?php

namespace App\Http\Controllers\Inspector;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Police\CaseController;
use App\Http\Controllers\ReportController as PublicReports;
use App\Models\User;
use App\Support\Audit;
use App\Support\Databases;
use App\Support\Hub;
use App\Support\NextId;
use App\Support\People;
use App\Support\Referrals;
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
 * Stored in the Inspection database (PostgreSQL on Windows), reached through the Hub API (hub/queries.py).
 */
class InspectionController extends Controller
{
    public const HAZARD_TYPES = ['Pothole', 'Faded road markings', 'Damaged guardrail', 'Poor street lighting',
        'Water ponding', 'Overgrown vegetation', 'Missing signage', 'Other'];
    public const SEVERITIES = ['Low', 'Medium', 'High', 'Critical'];
    public const AGENCIES = ['JKR Melaka', 'Majlis Bandaraya Melaka Bersejarah', 'Majlis Perbandaran Hang Tuah Jaya',
        'Majlis Perbandaran Alor Gajah', 'Majlis Perbandaran Jasin', 'PLUS Malaysia'];
    public const ACTION_STATUSES = ['Pending', 'In Progress', 'Completed'];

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
        // One status at a time (or all), picked from a dropdown. Old links with view=requests still land on the requests.
        $status = $request->query('view') === 'requests' ? 'Requested' : $request->query('status');
        $status = in_array($status, array_keys(self::NEXT + ['Completed' => [], 'Cancelled' => []]), true) ? $status : null;
        $view = $status === 'Requested' ? 'requests' : 'list';
        $me = $request->user()->user_id;

        // An inspector sees only their own inspections, plus police referrals that no inspector has taken yet.
        [$items, $error] = Hub::attempt('inspections', fn () => [
            'page' => Hub::page('inspections', 'inspection_list', 'inspection_count', [
                'order' => in_array($status, ['Requested', 'Scheduled', 'In Progress'], true) ? 'asc' : 'desc',
                'status' => $status ?? Hub::ALL,
                'inspector_id' => $me,
            ]),
            'requests' => (int) Hub::value('inspections', 'requested_count'),
        ]);
        $requestCount = $items['requests'] ?? 0;
        $items = $items['page'] ?? null;

        $rows = $items ? collect($items->items()) : collect();
        Referrals::attach($rows);
        $caseIds = $rows->pluck('case_id')->filter()->unique();
        [$cases] = $caseIds->isEmpty() ? [collect()] : Databases::attempt('cases', fn ($db) => $db->table('ACCIDENT_CASE')
            ->whereIn('case_id', $caseIds)->pluck('case_name', 'case_id'), collect());
        $inspectors = People::names($rows->pluck('inspector_id')->merge($rows->pluck('requested_by'))->filter());

        return view('inspector.inspections.index', compact('items', 'error', 'status', 'view', 'cases', 'inspectors', 'requestCount'));
    }

    public function create(Request $request): View
    {
        // Open accident cases with no inspection yet (Case DB, MySQL, minus what the Inspection DB already covers).
        [$covered] = Hub::attempt('inspections', fn () => Hub::rows('inspections', 'covered_case_ids')->pluck('case_id'), collect());
        [$openCases, $casesError] = Databases::attempt('cases', fn ($db) => $db->table('ACCIDENT_CASE')
            ->where('case_status_id', '<>', CaseController::CLOSED)
            ->orderByDesc('created_date')
            ->get(['case_id', 'case_name', 'location_id', 'created_date']), collect());

        // Location names for those cases come from the Report DB (SQL Server).
        [$locations] = $openCases->isEmpty() ? [collect()] : Hub::attempt('reports', fn () => Hub::rows('reports', 'locations_by_ids',
            ['ids' => Hub::list($openCases->pluck('location_id'))])->pluck('location_description', 'location_id'), collect());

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

        $id = Hub::nextId('inspections', 'max_schedule_id', 'SCH');
        Hub::run('inspections', 'insert_schedule', [
            'schedule_id' => $id,
            'inspection_date' => Carbon::parse($data['inspection_date']),
            'location_area' => $data['location_area'],
            'case_id' => $data['case_id'] ?: null,
            'inspector_id' => $data['inspector_id'],
        ]);

        return redirect()->route('inspector.inspections.show', $id)->with('success', "{$id} scheduled.");
    }

    public function show(string $scheduleId): View
    {
        $inspection = Hub::first('inspections', 'inspection_by_id', ['schedule_id' => $scheduleId]);
        abort_if(! $inspection, 404, "Inspection {$scheduleId} does not exist.");
        Referrals::attach([$inspection]);

        $hazards = Hub::rows('inspections', 'hazards_for_schedule', ['schedule_id' => $scheduleId]);
        $actions = Hub::rows('inspections', 'actions_for_schedule', ['schedule_id' => $scheduleId])->groupBy('hazard_id');

        // The linked case (MySQL) and the accident spot from its report (SQL Server).
        [$case, $caseError] = $inspection->case_id
            ? Databases::attempt('cases', fn ($c) => $c->table('ACCIDENT_CASE as c')
                ->join('CASE_STATUS_LOOKUP as s', 's.case_status_id', '=', 'c.case_status_id')
                ->where('c.case_id', $inspection->case_id)->first(['c.case_id', 'c.case_name', 'c.location_id', 's.case_status_name']))
            : [null, null];
        [$spot] = $case
            ? Hub::attempt('reports', fn () => Hub::first('reports', 'origin_by_location', ['location_id' => $case->location_id]))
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
        $data = $request->validateWithBag('accept', [
            'inspection_date' => ['required', 'date', 'after_or_equal:today'],
        ], ['inspection_date.after_or_equal' => 'Choose today or a later date.']);

        $updated = Hub::run('inspections', 'accept_request', [
            'inspector_id' => $request->user()->user_id,
            'inspection_date' => Carbon::parse($data['inspection_date']),
            'schedule_id' => $scheduleId,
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
        $inspection = Hub::first('inspections', 'inspection_by_id', ['schedule_id' => $scheduleId]);
        abort_if(! $inspection, 404);
        $data = $request->validate(['status' => ['required', Rule::in(self::NEXT[$inspection->status] ?? [])]],
            ['status.in' => "A {$inspection->status} inspection cannot change to that status."]);

        if ($inspection->status === 'Scheduled' && $inspection->inspector_id !== $request->user()->user_id && $data['status'] === 'In Progress') {
            return back()->with('error', "{$scheduleId} is assigned to another inspector.");
        }

        Hub::run('inspections', 'set_inspection_status', ['status' => $data['status'], 'schedule_id' => $scheduleId]);
        Audit::log('Inspection '.strtolower($data['status']), 'Road Inspection', $scheduleId);

        $logged = $data['status'] === 'Completed' && $inspection->case_id
            ? $this->reportToCase($inspection, $request->user()->user_id)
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
    private function reportToCase(object $inspection, string $inspectorId): bool
    {
        $hazards = Hub::rows('inspections', 'hazards_summary', ['schedule_id' => $inspection->schedule_id]);
        $summary = $hazards->isEmpty()
            ? 'no road hazards were found'
            : $hazards->count().' '.str('hazard')->plural($hazards->count()).' found: '
                .$hazards->map(fn ($h) => "{$h->hazard_type} ({$h->severity_level})".($h->description ? ", {$h->description}" : ''))->implode('; ');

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
        $inspection = Hub::first('inspections', 'inspection_by_id', ['schedule_id' => $scheduleId]);
        abort_if(! $inspection, 404);
        if (! in_array($inspection->status, ['In Progress', 'Completed'], true)) {
            return back()->with('error', "Start {$scheduleId} before recording hazards. It is {$inspection->status} now.");
        }

        $data = $request->validateWithBag('hazard', [
            'hazard_type' => ['required', Rule::in(self::HAZARD_TYPES)],
            'severity_level' => ['required', Rule::in(self::SEVERITIES)],
            'description' => ['required', 'string', 'min:3', 'max:500'],
            'latitude' => ['required', 'numeric', 'between:'.implode(',', PublicReports::BOUNDS['lat'])],
            'longitude' => ['required', 'numeric', 'between:'.implode(',', PublicReports::BOUNDS['lng'])],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'latitude.required' => 'Tap the map where the hazard is.',
            'description.required' => 'Describe the hazard and where it is, e.g. "Pothole in the left lane, 50 m before the traffic lights".',
            'latitude.between' => 'That point is outside Melaka.',
            'longitude.between' => 'That point is outside Melaka.',
            'photo.max' => 'The photo must be 10 MB or smaller.',
        ]);

        $hazardId = Hub::nextId('inspections', 'max_hazard_id', 'HZD');
        $path = $request->hasFile('photo')
            ? $request->file('photo')->storeAs("inspections/{$scheduleId}", $hazardId.'.'.$request->file('photo')->extension(), 'local')
            : null;

        try {
            Hub::run('inspections', 'insert_hazard', [
                'hazard_id' => $hazardId,
                'hazard_type' => $data['hazard_type'],
                'severity_level' => $data['severity_level'],
                'latitude' => round($data['latitude'], 7),
                'longitude' => round($data['longitude'], 7),
                'description' => $data['description'],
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
        $path = Hub::first('inspections', 'hazard_by_id', ['hazard_id' => $hazardId])?->image_url;
        abort_if(! $path || ! Storage::disk('local')->exists($path), 404, 'This photo is not on this server.');

        return Storage::disk('local')->response($path);
    }

    public function addAction(Request $request, string $hazardId): RedirectResponse
    {
        $hazard = Hub::first('inspections', 'hazard_by_id', ['hazard_id' => $hazardId]);
        abort_if(! $hazard, 404);
        $data = $request->validateWithBag('action-'.$hazardId, [
            'action_details' => ['required', 'string', 'min:5', 'max:500'],
            'assigned_agency' => ['required', Rule::in(self::AGENCIES)],
            'assigned_to' => ['required', 'string', 'min:3', 'max:150'],
        ], [
            'action_details.required' => 'Describe the repair needed.',
            'assigned_to.required' => 'Say which team or contractor will do the work.',
        ]);

        $actionId = Hub::nextId('inspections', 'max_action_id', 'ACT');
        Hub::run('inspections', 'insert_action', $data + [
            'action_id' => $actionId,
            'hazard_id' => $hazardId,
            'user_id' => $request->user()->user_id,
        ]);
        Audit::log('Send maintenance request', 'Road Inspection', $actionId, "{$data['assigned_agency']}, {$data['assigned_to']}");

        return back()->with('success', "Maintenance request {$actionId} sent to {$data['assigned_to']} ({$data['assigned_agency']}).");
    }

    public function actions(Request $request): View
    {
        $status = in_array($request->query('status'), [...self::ACTION_STATUSES, 'open', 'all'], true) ? $request->query('status') : 'open';
        $agency = in_array($request->query('agency'), self::AGENCIES, true) ? $request->query('agency') : null;

        [$actions, $error] = Hub::attempt('inspections', fn () => Hub::page('inspections', 'action_list', 'action_count', [
            'status' => $status,
            'agency' => $agency ?? Hub::ALL,
        ]));

        $names = People::names($actions ? collect($actions->items())->pluck('user_id') : []);

        return view('inspector.actions', compact('actions', 'error', 'status', 'agency', 'names'));
    }

    public function updateAction(Request $request, string $actionId): RedirectResponse
    {
        $action = Hub::first('inspections', 'action_by_id', ['action_id' => $actionId]);
        abort_if(! $action, 404);
        $data = $request->validate(['action_status' => ['required', Rule::in(self::ACTION_STATUSES)]]);

        Hub::run('inspections', 'set_action_status', [
            'action_status' => $data['action_status'],
            // The schema requires a completion time for Completed, and clears it if the repair is reopened.
            'completed_at' => $data['action_status'] === 'Completed' ? Carbon::parse($action->completed_at ?? now()) : null,
            'action_id' => $actionId,
        ]);
        Audit::log('Maintenance '.strtolower($data['action_status']), 'Road Inspection', $actionId);

        return back()->with('success', "{$actionId} is now {$data['action_status']}.");
    }
}

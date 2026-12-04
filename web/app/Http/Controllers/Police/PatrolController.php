<?php

namespace App\Http\Controllers\Police;

use App\Http\Controllers\Controller;
use App\Http\Controllers\HotspotController;
use App\Http\Controllers\ReportController as PublicReports;
use App\Models\User;
use App\Support\Databases;
use App\Support\Hub;
use App\Support\NextId;
use App\Support\Offenders;
use App\Support\People;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Patrol planning and enforcement activities (DFD 5.0 Traffic Enforcement).
 * Stored in the Enforcement database (PostgreSQL on the Ubuntu VM), reached through the Hub API (hub/queries.py).
 */
class PatrolController extends Controller
{
    public const TYPES = ['Patrol', 'Roadblock', 'Speed trap', 'Awareness campaign'];
    public const STATUSES = ['Planned', 'Ongoing', 'Completed', 'Cancelled'];
    public const CREW_ROLES = ['Team leader', 'Officer'];

    /** Which status a patrol can move to from each status. */
    public const NEXT = [
        'Planned' => ['Ongoing', 'Cancelled'],
        'Ongoing' => ['Completed', 'Cancelled'],
        'Completed' => [],
        'Cancelled' => [],
    ];

    public function index(Request $request): View
    {
        // One status at a time, or every status. Planned and Ongoing are listed soonest first; the rest newest first.
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : null;
        $type = in_array($request->query('type'), self::TYPES, true) ? $request->query('type') : null;

        [$patrols, $error] = Hub::attempt('enforcement', fn () => Hub::page('enforcement', 'activity_list', 'activity_count', [
            'order' => in_array($status, ['Planned', 'Ongoing'], true) ? 'asc' : 'desc',
            'status' => $status ?? Hub::ALL,
            'type' => $type ?? Hub::ALL,
        ]));

        $planners = People::names($patrols ? collect($patrols->items())->pluck('assigned_by_traffic_police_id') : []);

        return view('police.patrols.index', compact('patrols', 'error', 'status', 'type', 'planners'));
    }

    public function create(): View
    {
        // Accident hotspot data feeds patrol planning (DFD: D3 to 5.0). Use the AI prediction when it exists,
        // Patrols are planned a week ahead, so this uses the 7-day prediction;
        // otherwise the roads with the most verified accidents in the last 180 days.
        [$predicted] = Databases::attempt('cases', fn ($db) => $db->table('HOTSPOT_PREDICTION')
            ->where('window_days', HotspotController::WINDOW_DAYS)
            ->where('generated_at', $db->table('HOTSPOT_PREDICTION')->where('window_days', HotspotController::WINDOW_DAYS)->max('generated_at'))
            ->orderByDesc('risk_score')->limit(5)
            ->get(['zone_label as label', 'centre_latitude as lat', 'centre_longitude as lng', 'risk_level', 'risk_score']), collect());

        [$busiest, $busiestError] = $predicted->isNotEmpty() ? [collect(), null] : Hub::attempt('reports', fn () => Hub::rows('reports', 'busiest_locations',
            ['since' => now()->subDays(180)]), collect());

        [$officers, $officersError] = Databases::attempt('users', fn ($db) => $db->table('USERS')
            ->where('role_id', User::ROLE_POLICE)->where('account_status', 'Active')
            ->orderBy('full_name')->pluck('full_name', 'user_id'), collect());

        return view('police.patrols.create', [
            'types' => self::TYPES,
            'predicted' => $predicted,
            'busiest' => $busiest,
            'busiestError' => $busiestError,
            'officers' => $officers,
            'officersError' => $officersError,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'activity_type' => ['required', Rule::in(self::TYPES)],
            'road' => ['required', 'string', 'max:120'],
            'start_time' => ['required', 'date', 'after_or_equal:today'],
            'end_time' => ['required', 'date', 'after:start_time'],
            'latitude' => ['required', 'numeric', 'between:'.implode(',', PublicReports::BOUNDS['lat'])],
            'longitude' => ['required', 'numeric', 'between:'.implode(',', PublicReports::BOUNDS['lng'])],
            'description' => ['nullable', 'string', 'max:500'],
            'leader' => ['required', 'string'],
            'crew' => ['nullable', 'array'],
            'crew.*' => ['string'],
        ], [
            'road.required' => 'Enter the road or area for this activity.',
            'start_time.after_or_equal' => 'Plan from today onwards.',
            'end_time.after' => 'The end time must be after the start time.',
            'latitude.required' => 'Pin the location on the map, or pick one of the suggested roads.',
            'longitude.required' => 'Pin the location on the map, or pick one of the suggested roads.',
            'latitude.between' => 'That point is outside Melaka.',
            'longitude.between' => 'That point is outside Melaka.',
            'leader.required' => 'Choose who leads this activity.',
        ]);

        // The leader goes first, then the other officers. All are users in the User database (MySQL),
        // so check them there before writing to PostgreSQL.
        $crew = array_values(array_unique([$data['leader'], ...($data['crew'] ?? [])]));
        $valid = DB::connection('users')->table('USERS')
            ->whereIn('user_id', $crew)->where('role_id', User::ROLE_POLICE)->where('account_status', 'Active')->count();
        if ($valid !== count($crew)) {
            return back()->withInput()->withErrors(['crew' => 'Every crew member must be an active traffic police officer.']);
        }

        // The activity, then its crew (leader first). If a crew row fails, the activity is removed again.
        $activityId = Hub::nextId('enforcement', 'max_activity_id', 'ENF');
        Hub::run('enforcement', 'insert_activity', [
            'activity_id' => $activityId,
            'activity_name' => $data['activity_type'].', '.$data['road'],
            'activity_type' => $data['activity_type'],
            'start_time' => Carbon::parse($data['start_time']),
            'end_time' => Carbon::parse($data['end_time']),
            'latitude' => round($data['latitude'], 7),
            'longitude' => round($data['longitude'], 7),
            'description' => $data['description'] ?? null,
            'assigned_by' => $request->user()->user_id,
        ]);
        try {
            foreach ($crew as $i => $officer) {
                Hub::run('enforcement', 'insert_assignment', [
                    'officer_id' => $officer, 'activity_id' => $activityId, 'assigned_date' => now(), 'role' => $i === 0 ? 'Team leader' : 'Officer',
                ]);
            }
        } catch (\Throwable $e) {
            Hub::run('enforcement', 'delete_assignments', ['activity_id' => $activityId]);
            Hub::run('enforcement', 'delete_activity', ['activity_id' => $activityId]);
            throw $e;
        }

        return redirect()->route('police.patrols.show', $activityId)
            ->with('success', "{$activityId} planned. The crew can see it on their dashboard.");
    }

    public function show(string $activityId): View
    {
        $activity = Hub::first('enforcement', 'activity_by_id', ['activity_id' => $activityId]);
        abort_if(! $activity, 404, "Activity {$activityId} does not exist.");

        $crew = Hub::rows('enforcement', 'crew_for_activity', ['activity_id' => $activityId]);
        $violations = Hub::rows('enforcement', 'violations_for_activity', ['activity_id' => $activityId]);
        Offenders::attach($violations);
        $types = Hub::rows('enforcement', 'violation_types')->pluck('violation_name', 'violation_type_id');

        $names = People::names($crew->pluck('traffic_police_id')->push($activity->assigned_by_traffic_police_id));
        [$available] = Databases::attempt('users', fn ($u) => $u->table('USERS')
            ->where('role_id', User::ROLE_POLICE)->where('account_status', 'Active')
            ->whereNotIn('user_id', $crew->pluck('traffic_police_id'))
            ->orderBy('full_name')->pluck('full_name', 'user_id'), collect());

        return view('police.patrols.show', [
            'activity' => $activity,
            'crew' => $crew,
            'violations' => $violations,
            'types' => $types,
            'names' => $names,
            'available' => $available,
            'next' => self::NEXT[$activity->status] ?? [],
            'outcomeTypes' => ViolationController::OUTCOME_TYPES,
            'vehicleTypes' => Databases::attempt('cases', fn ($c) => $c->table('VEHICLE_TYPE_LOOKUP')->orderBy('vehicle_type_id')->pluck('vehicle_type_name', 'vehicle_type_id'), collect())[0],
        ]);
    }

    public function updateStatus(Request $request, string $activityId): RedirectResponse
    {
        $activity = Hub::first('enforcement', 'activity_by_id', ['activity_id' => $activityId]);
        abort_if(! $activity, 404);
        $data = $request->validate(['status' => ['required', Rule::in(self::NEXT[$activity->status] ?? [])]],
            ['status.in' => "A {$activity->status} activity cannot change to that status."]);

        $changes = ['status' => $data['status'], 'start_time' => Carbon::parse($activity->start_time), 'end_time' => Carbon::parse($activity->end_time)];
        // Starting early or finishing early records the real time, so violation times still fall inside the activity.
        if ($data['status'] === 'Ongoing' && now()->lt(Carbon::parse($activity->start_time))) {
            $changes['start_time'] = now();
            if (now()->gte(Carbon::parse($activity->end_time))) {
                $changes['end_time'] = now()->addHours(3);
            }
        }
        if ($data['status'] === 'Completed' && now()->lt(Carbon::parse($activity->end_time))) {
            $changes['end_time'] = now();
        }
        Hub::run('enforcement', 'set_activity_status', $changes + ['activity_id' => $activityId]);

        return back()->with('success', match ($data['status']) {
            'Ongoing' => "{$activityId} started. Record violations as they happen.",
            'Completed' => "{$activityId} completed.",
            default => "{$activityId} cancelled.",
        });
    }

    public function addCrew(Request $request, string $activityId): RedirectResponse
    {
        abort_unless(Hub::first('enforcement', 'activity_by_id', ['activity_id' => $activityId]), 404);
        $data = $request->validateWithBag('crew', [
            'traffic_police_id' => ['required', 'string'],
            'role' => ['required', Rule::in(self::CREW_ROLES)],
        ]);

        $isPolice = DB::connection('users')->table('USERS')->where('user_id', $data['traffic_police_id'])
            ->where('role_id', User::ROLE_POLICE)->where('account_status', 'Active')->exists();
        if (! $isPolice) {
            return back()->withErrors(['traffic_police_id' => 'Choose an active traffic police officer.'], 'crew');
        }
        if (Hub::first('enforcement', 'crew_member', ['activity_id' => $activityId, 'officer_id' => $data['traffic_police_id']])) {
            return back()->withErrors(['traffic_police_id' => 'That officer is already in the crew.'], 'crew');
        }

        if ($data['role'] === 'Team leader') {
            Hub::run('enforcement', 'demote_leaders', ['activity_id' => $activityId]);
        }
        Hub::run('enforcement', 'insert_assignment', [
            'officer_id' => $data['traffic_police_id'], 'activity_id' => $activityId, 'assigned_date' => now(), 'role' => $data['role'],
        ]);

        $name = People::names([$data['traffic_police_id']])->get($data['traffic_police_id'], $data['traffic_police_id']);

        return back()->with('success', "{$name} joined the crew as {$data['role']}.");
    }

    public function removeCrew(string $activityId, string $officerId): RedirectResponse
    {
        $member = Hub::first('enforcement', 'crew_member', ['activity_id' => $activityId, 'officer_id' => $officerId]);
        abort_if(! $member, 404);

        if ((int) Hub::value('enforcement', 'crew_count', ['activity_id' => $activityId]) <= 1) {
            return back()->with('error', 'An activity needs at least one officer. Add someone else first.');
        }

        Hub::run('enforcement', 'delete_assignment', ['activity_id' => $activityId, 'officer_id' => $officerId]);
        // Keep one team leader: promote the longest-serving remaining officer.
        if ($member->role === 'Team leader') {
            Hub::run('enforcement', 'promote_first', ['activity_id' => $activityId]);
        }

        return back()->with('success', 'Officer removed from the crew.');
    }
}

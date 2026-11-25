<?php

namespace App\Http\Controllers\Police;

use App\Http\Controllers\Controller;
use App\Http\Controllers\HotspotController;
use App\Http\Controllers\ReportController as PublicReports;
use App\Models\User;
use App\Support\Databases;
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
 * Stored in the Enforcement database: PostgreSQL on the Ubuntu VM, so table names are lowercase in code.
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

        [$patrols, $error] = Databases::attempt('enforcement', function ($db) use ($status, $type) {
            $query = $db->table('enforcement_activity as a')
                ->leftJoin('traffic_violation as v', 'v.activity_id', '=', 'a.activity_id')
                ->groupBy('a.activity_id')
                ->select(['a.*', DB::raw('COUNT(v.violation_id) as violations')]);

            if ($status) {
                $query->where('a.status', $status);
            }
            in_array($status, ['Planned', 'Ongoing'], true) ? $query->orderBy('a.start_time') : $query->orderByDesc('a.start_time');
            if ($type) {
                $query->where('a.activity_type', $type);
            }

            return $query->paginate(15)->withQueryString();
        });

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

        [$busiest, $busiestError] = $predicted->isNotEmpty() ? [collect(), null] : Databases::attempt('reports', fn ($db) => $db->table('ACCIDENT_REPORT as r')
            ->join('ACCIDENT_LOCATION as l', 'l.report_id', '=', 'r.report_id')
            ->where('r.status', 'Verified')
            ->where('r.date_submitted', '>=', now()->subDays(180))
            ->groupBy('l.location_description')
            ->orderByDesc(DB::raw('COUNT(*)'))
            ->limit(5)
            ->get([DB::raw('l.location_description as label'), DB::raw('AVG(r.latitude) as lat'), DB::raw('AVG(r.longitude) as lng'), DB::raw('COUNT(*) as accidents')]), collect());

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

        $db = DB::connection('enforcement');
        $activityId = $db->transaction(function ($db) use ($data, $crew, $request) {
            $id = NextId::for($db, 'enforcement_activity', 'activity_id', 'ENF');
            $db->table('enforcement_activity')->insert([
                'activity_id' => $id,
                'activity_name' => $data['activity_type'].', '.$data['road'],
                'activity_type' => $data['activity_type'],
                'start_time' => Carbon::parse($data['start_time']),
                'end_time' => Carbon::parse($data['end_time']),
                'latitude' => round($data['latitude'], 7),
                'longitude' => round($data['longitude'], 7),
                'description' => $data['description'] ?? null,
                'status' => 'Planned',
                'assigned_by_traffic_police_id' => $request->user()->user_id,
            ]);
            foreach ($crew as $i => $officer) {
                $db->table('enforcement_assignment')->insert([
                    'traffic_police_id' => $officer,
                    'activity_id' => $id,
                    'assigned_date' => now(),
                    'role' => $i === 0 ? 'Team leader' : 'Officer',
                ]);
            }

            return $id;
        });

        return redirect()->route('police.patrols.show', $activityId)
            ->with('success', "{$activityId} planned. The crew can see it on their dashboard.");
    }

    public function show(string $activityId): View
    {
        $db = DB::connection('enforcement');
        $activity = $db->table('enforcement_activity')->where('activity_id', $activityId)->first();
        abort_if(! $activity, 404, "Activity {$activityId} does not exist.");

        $crew = $db->table('enforcement_assignment')->where('activity_id', $activityId)
            ->orderByRaw("CASE role WHEN 'Team leader' THEN 0 ELSE 1 END")->orderBy('assigned_date')->get();
        $violations = $db->table('traffic_violation as v')
            ->join('violation_type as t', 't.violation_type_id', '=', 'v.violation_type_id')
            ->leftJoin('enforcement_outcome as o', 'o.violation_id', '=', 'v.violation_id')
            ->where('v.activity_id', $activityId)
            ->orderBy('v.violation_date')
            ->get(['v.violation_id', 'v.violation_date', 'v.description', 'v.identity_id', 't.violation_name', 'o.outcome_type']);
        Offenders::attach($violations);
        $types = $db->table('violation_type')->orderBy('violation_type_id')->pluck('violation_name', 'violation_type_id');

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
        $db = DB::connection('enforcement');
        $activity = $db->table('enforcement_activity')->where('activity_id', $activityId)->first();
        abort_if(! $activity, 404);
        $data = $request->validate(['status' => ['required', Rule::in(self::NEXT[$activity->status] ?? [])]],
            ['status.in' => "A {$activity->status} activity cannot change to that status."]);

        $changes = ['status' => $data['status']];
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
        $db->table('enforcement_activity')->where('activity_id', $activityId)->update($changes);

        return back()->with('success', match ($data['status']) {
            'Ongoing' => "{$activityId} started. Record violations as they happen.",
            'Completed' => "{$activityId} completed.",
            default => "{$activityId} cancelled.",
        });
    }

    public function addCrew(Request $request, string $activityId): RedirectResponse
    {
        $db = DB::connection('enforcement');
        abort_unless($db->table('enforcement_activity')->where('activity_id', $activityId)->exists(), 404);
        $data = $request->validateWithBag('crew', [
            'traffic_police_id' => ['required', 'string'],
            'role' => ['required', Rule::in(self::CREW_ROLES)],
        ]);

        $isPolice = DB::connection('users')->table('USERS')->where('user_id', $data['traffic_police_id'])
            ->where('role_id', User::ROLE_POLICE)->where('account_status', 'Active')->exists();
        if (! $isPolice) {
            return back()->withErrors(['traffic_police_id' => 'Choose an active traffic police officer.'], 'crew');
        }
        if ($db->table('enforcement_assignment')->where('activity_id', $activityId)->where('traffic_police_id', $data['traffic_police_id'])->exists()) {
            return back()->withErrors(['traffic_police_id' => 'That officer is already in the crew.'], 'crew');
        }

        $db->transaction(function ($db) use ($activityId, $data) {
            if ($data['role'] === 'Team leader') {
                $db->table('enforcement_assignment')->where('activity_id', $activityId)->where('role', 'Team leader')->update(['role' => 'Officer']);
            }
            $db->table('enforcement_assignment')->insert($data + ['activity_id' => $activityId, 'assigned_date' => now()]);
        });

        $name = People::names([$data['traffic_police_id']])->get($data['traffic_police_id'], $data['traffic_police_id']);

        return back()->with('success', "{$name} joined the crew as {$data['role']}.");
    }

    public function removeCrew(string $activityId, string $officerId): RedirectResponse
    {
        $db = DB::connection('enforcement');
        $member = $db->table('enforcement_assignment')->where('activity_id', $activityId)->where('traffic_police_id', $officerId)->first();
        abort_if(! $member, 404);

        if ($db->table('enforcement_assignment')->where('activity_id', $activityId)->count() <= 1) {
            return back()->with('error', 'An activity needs at least one officer. Add someone else first.');
        }

        $db->transaction(function ($db) use ($activityId, $officerId, $member) {
            $db->table('enforcement_assignment')->where('activity_id', $activityId)->where('traffic_police_id', $officerId)->delete();
            // Keep one team leader: promote the longest-serving remaining officer.
            if ($member->role === 'Team leader') {
                $next = $db->table('enforcement_assignment')->where('activity_id', $activityId)->orderBy('assigned_date')->value('traffic_police_id');
                $db->table('enforcement_assignment')->where('activity_id', $activityId)->where('traffic_police_id', $next)->update(['role' => 'Team leader']);
            }
        });

        return back()->with('success', 'Officer removed from the crew.');
    }
}

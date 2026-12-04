<?php

namespace App\Http\Controllers\Police;

use App\Http\Controllers\Controller;
use App\Support\Databases;
use App\Support\Hub;
use App\Support\People;
use App\Http\Controllers\HotspotController;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Traffic police home: the hotspot map, accidents by type and upcoming enforcement. Each panel reads a different member's database,
 * so one database being offline only blanks its own panel.
 */
class DashboardController extends Controller
{
    public const CASE_CLOSED = 'CST0004';

    public function __invoke(Request $request): View
    {
        $officer = $request->user()->user_id;

        [$reports, $reportsError] = Hub::attempt('reports', fn () => [
            'pending' => (int) (Hub::first('reports', 'report_counts', ['since' => now()])->pending ?? 0),
            // The chart: what kinds of accident police are dealing with, from verified reports only.
            'byType' => Hub::rows('reports', 'verified_by_type', ['since' => now()->subYear()])
                ->pluck('total', 'report_type')->map(fn ($n) => (int) $n),
        ]);

        // Only the officer's own cases: other officers' cases are not open to them.
        [$cases, $casesError] = Databases::attempt('cases', function ($db) use ($officer) {
            $mine = fn () => $db->table('ACCIDENT_CASE')->whereIn('case_id', $db->table('CASE_ASSIGNMENT')
                ->where('officer_id', $officer)->where('assignment_status', 'Active')->select('case_id'));

            return ['open' => $mine()->where('case_status_id', '<>', self::CASE_CLOSED)->count()];
        });

        [$patrols, $patrolsError] = Hub::attempt('enforcement', fn () => Hub::rows('enforcement', 'upcoming_activities',
            ['until' => now()->addDays(14)]), collect());

        $patrolCount = $patrols->count();
        $patrols = $patrols->take(4);
        $planners = People::names($patrols->pluck('assigned_by_traffic_police_id'));
        $map = HotspotController::staffMap('police');

        return view('police.dashboard', compact(
            'reports', 'reportsError', 'cases', 'casesError', 'patrols', 'patrolCount', 'patrolsError', 'planners', 'map',
        ));
    }
}

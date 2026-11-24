<?php

namespace App\Http\Controllers\Police;

use App\Http\Controllers\Controller;
use App\Support\Databases;
use App\Support\People;
use App\Http\Controllers\HotspotController;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Traffic police home. Each panel reads a different member's database,
 * so one database being offline only blanks its own panel.
 */
class DashboardController extends Controller
{
    public const CASE_CLOSED = 'CST0004';

    public function __invoke(Request $request): View
    {
        $officer = $request->user()->user_id;
        $window = HotspotController::WINDOW_DAYS;

        [$reports, $reportsError] = Databases::attempt('reports', fn ($db) => [
            'pending' => $db->table('ACCIDENT_REPORT')->where('status', 'Pending')->count(),
            'today' => $db->table('ACCIDENT_REPORT')->where('date_submitted', '>=', today())->count(),
            'queue' => $db->table('ACCIDENT_REPORT as r')
                ->leftJoin('ACCIDENT_LOCATION as l', 'l.report_id', '=', 'r.report_id')
                ->where('r.status', 'Pending')
                ->orderBy('r.date_submitted')
                ->limit(6)
                ->get(['r.report_id', 'r.report_type', 'r.date_submitted', 'r.reporter_name', 'l.location_description']),
        ]);

        // Only the officer's own cases: other officers' cases are not open to them.
        [$cases, $casesError] = Databases::attempt('cases', function ($db) use ($officer) {
            $mine = fn () => $db->table('ACCIDENT_CASE')->whereIn('case_id', $db->table('CASE_ASSIGNMENT')
                ->where('officer_id', $officer)->where('assignment_status', 'Active')->select('case_id'));

            return [
                'open' => $mine()->where('case_status_id', '<>', self::CASE_CLOSED)->count(),
                'awaitingEvidence' => $mine()->where('case_status_id', 'CST0003')->count(),
            ];
        });

        [$hotspots, $hotspotsError] = Databases::attempt('cases', fn ($db) => $db->table('HOTSPOT_PREDICTION')
            ->where('window_days', $window)
            ->where('generated_at', $db->table('HOTSPOT_PREDICTION')->where('window_days', $window)->max('generated_at'))
            ->orderByDesc('risk_score')
            ->limit(5)
            ->get(), collect());

        [$patrols, $patrolsError] = Databases::attempt('enforcement', fn ($db) => $db->table('enforcement_activity')
            ->whereIn('status', ['Planned', 'Ongoing'])
            ->where('start_time', '<=', now()->addDays(14))
            ->orderBy('start_time')
            ->limit(5)
            ->get(), collect());

        $planners = People::names($patrols->pluck('assigned_by_traffic_police_id'));

        return view('police.dashboard', compact(
            'reports', 'reportsError', 'cases', 'casesError', 'hotspots', 'hotspotsError', 'patrols', 'patrolsError', 'planners',
        ));
    }
}

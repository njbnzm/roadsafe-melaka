<?php

namespace App\Http\Controllers\Inspector;

use App\Http\Controllers\Controller;
use App\Http\Controllers\HotspotController;
use App\Support\Databases;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Road inspector home (DFD 4.0 Road Inspection): critical hazards, the inspector's own upcoming
 * inspections, open hazards by type and severity, and the hotspot map with scheduled inspections.
 */
class DashboardController extends Controller
{
    public const SEVERITIES = ['Critical', 'High', 'Medium', 'Low'];

    public function __invoke(Request $request): View
    {
        $me = $request->user()->user_id;

        [$data, $error] = Databases::attempt('inspections', function ($db) use ($me) {
            // A hazard is open while any of its repairs is not finished (PostgreSQL: lowercase table names).
            $open = $db->table('hazard_record as h')
                ->whereExists(fn ($q) => $q->from('corrective_action as a')->whereColumn('a.hazard_id', 'h.hazard_id')->where('a.action_status', '<>', 'Completed'))
                ->selectRaw('h.hazard_type, h.severity_level, COUNT(*) as total')
                ->groupBy('h.hazard_type', 'h.severity_level')
                ->get();

            // The chart: type => [severity => count], the types with most open hazards first.
            $byType = $open->groupBy('hazard_type')
                ->map(fn ($rows) => $rows->pluck('total', 'severity_level')->map(fn ($n) => (int) $n)->all())
                ->sortByDesc(fn ($bySeverity) => array_sum($bySeverity));

            return [
                'critical' => (int) $open->where('severity_level', 'Critical')->sum('total'),
                'upcoming' => $db->table('inspection_schedule')->where('inspector_id', $me)
                    ->whereIn('status', ['Scheduled', 'In Progress'])->count(),
                'byType' => $byType->all(),
            ];
        });

        return view('inspector.dashboard', ['data' => $data, 'error' => $error, 'map' => HotspotController::staffMap('inspector')]);
    }
}

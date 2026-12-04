<?php

namespace App\Http\Controllers\Inspector;

use App\Http\Controllers\Controller;
use App\Http\Controllers\HotspotController;
use App\Support\Hub;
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

        [$data, $error] = Hub::attempt('inspections', function () use ($me) {
            // A hazard is open while any of its repairs is not finished.
            $open = Hub::rows('inspections', 'open_hazards_by_type');

            // The chart: type => [severity => count], the types with most open hazards first.
            $byType = $open->groupBy('hazard_type')
                ->map(fn ($rows) => $rows->pluck('total', 'severity_level')->map(fn ($n) => (int) $n)->all())
                ->sortByDesc(fn ($bySeverity) => array_sum($bySeverity));

            return [
                'critical' => (int) $open->where('severity_level', 'Critical')->sum('total'),
                'upcoming' => (int) Hub::value('inspections', 'my_upcoming_count', ['inspector_id' => $me]),
                'byType' => $byType->all(),
            ];
        });

        return view('inspector.dashboard', ['data' => $data, 'error' => $error, 'map' => HotspotController::staffMap('inspector')]);
    }
}

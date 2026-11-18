<?php

namespace App\Http\Controllers\Inspector;

use App\Http\Controllers\Controller;
use App\Support\Databases;
use Illuminate\View\View;

/**
 * Road inspector home: upcoming inspections, open hazards and unfinished repairs (DFD 4.0 Road Inspection).
 */
class DashboardController extends Controller
{
    public function __invoke(): View
    {
        [$data, $error] = Databases::attempt('inspections', fn ($db) => [
            'upcoming' => $db->table('inspection_schedule')
                ->whereIn('status', ['Scheduled', 'In Progress'])
                ->orderBy('inspection_date')
                ->limit(8)
                ->get(),
            'hazardsBySeverity' => $db->table('hazard_record as h')
                ->join('corrective_action as a', 'a.hazard_id', '=', 'h.hazard_id')
                ->where('a.action_status', '<>', 'Completed')
                ->selectRaw('h.severity_level, COUNT(*) as total')
                ->groupBy('h.severity_level')
                ->pluck('total', 'severity_level'),
            'openActions' => $db->table('corrective_action as a')
                ->join('hazard_record as h', 'h.hazard_id', '=', 'a.hazard_id')
                ->where('a.action_status', '<>', 'Completed')
                ->orderByRaw("CASE h.severity_level WHEN 'Critical' THEN 1 WHEN 'High' THEN 2 WHEN 'Medium' THEN 3 ELSE 4 END")
                ->orderBy('h.reported_at')
                ->limit(8)
                ->get(['a.action_id', 'a.action_details', 'a.assigned_agency', 'a.action_status', 'h.hazard_type', 'h.severity_level', 'h.reported_at']),
        ]);

        // Linked accident cases live in the Case database (MySQL).
        $caseIds = $data ? $data['upcoming']->pluck('case_id')->filter()->unique() : collect();
        [$cases] = $caseIds->isEmpty() ? [collect()] : Databases::attempt('cases', fn ($db) => $db->table('ACCIDENT_CASE')
            ->whereIn('case_id', $caseIds)->pluck('case_name', 'case_id'), collect());

        return view('inspector.dashboard', compact('data', 'error', 'cases'));
    }
}

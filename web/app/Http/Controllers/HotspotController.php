<?php

namespace App\Http\Controllers;

use App\Support\Databases;
use App\Support\RiskWindow;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * The Melaka hotspot map. Risk zones come from the AI model's output (HOTSPOT_PREDICTION, Case DB);
 * staff also see accidents (SQL Server), open hazards (Inspection DB) and planned patrols (Enforcement DB).
 */
class HotspotController extends Controller
{
    /** Public page: risk zones only. Individual reports are not shown to the public. */
    public function public(Request $request): View
    {
        $window = RiskWindow::fromRequest($request);
        [$zones, $zonesError] = $this->zones($window);

        return view('hotspots.public', [
            'zones' => $zones,
            'zonesError' => $zonesError,
            'window' => $window,
            'mapData' => ['zones' => $this->zoneMarkers($zones)],
        ]);
    }

    /** Staff map for police and road inspectors, with switchable layers. */
    public function portal(Request $request): View
    {
        $window = RiskWindow::fromRequest($request);
        [$zones, $zonesError] = $this->zones($window);

        [$accidents, $accidentsError] = Databases::attempt('reports', fn ($db) => $db->table('ACCIDENT_REPORT as r')
            ->join('ACCIDENT_LOCATION as l', 'l.report_id', '=', 'r.report_id')
            ->where('r.status', 'Verified')
            ->where('r.date_submitted', '>=', now()->subYear())
            ->orderByDesc('r.date_submitted')
            ->get(['r.report_id', 'r.report_type', 'r.date_submitted', 'r.latitude', 'r.longitude', 'l.location_description']), collect());

        // Hazards with a repair still open (PostgreSQL: lowercase table names).
        [$hazards, $hazardsError] = Databases::attempt('inspections', fn ($db) => $db->table('hazard_record as h')
            ->join('corrective_action as a', 'a.hazard_id', '=', 'h.hazard_id')
            ->where('a.action_status', '<>', 'Completed')
            ->distinct()
            ->get(['h.hazard_id', 'h.hazard_type', 'h.severity_level', 'h.latitude', 'h.longitude']), collect());

        [$patrols, $patrolsError] = Databases::attempt('enforcement', fn ($db) => $db->table('enforcement_activity')
            ->whereIn('status', ['Planned', 'Ongoing'])
            ->orderBy('start_time')
            ->get(['activity_id', 'activity_name', 'start_time', 'status', 'latitude', 'longitude']), collect());

        $layerErrors = array_filter([
            'Accidents' => $accidentsError,
            'Open hazards' => $hazardsError,
            'Planned patrols' => $patrolsError,
        ]);

        return view('hotspots.portal', [
            'zones' => $zones,
            'zonesError' => $zonesError,
            'window' => $window,
            'layerErrors' => $layerErrors,
            'counts' => ['accidents' => $accidents->count(), 'hazards' => $hazards->count(), 'patrols' => $patrols->count()],
            'mapData' => [
                'zones' => $this->zoneMarkers($zones),
                'accidents' => $accidents->map(fn ($a) => [
                    'lat' => (float) $a->latitude, 'lng' => (float) $a->longitude,
                    'title' => "{$a->report_id}: {$a->report_type}",
                    'detail' => $a->location_description.', '.Carbon::parse($a->date_submitted)->format('j M Y'),
                ])->values(),
                'hazards' => $hazards->map(fn ($h) => [
                    'lat' => (float) $h->latitude, 'lng' => (float) $h->longitude,
                    'title' => "{$h->hazard_id}: {$h->hazard_type}",
                    'detail' => "{$h->severity_level} severity, repair not finished",
                ])->values(),
                'patrols' => $patrols->map(fn ($p) => [
                    'lat' => (float) $p->latitude, 'lng' => (float) $p->longitude,
                    'title' => "{$p->activity_id}: {$p->activity_name}",
                    'detail' => $p->status.', '.Carbon::parse($p->start_time)->format('D j M, g:i a'),
                ])->values(),
            ],
        ]);
    }

    /** The latest model run for the chosen window (1, 7 or 30 days), highest risk first. */
    private function zones(int $window): array
    {
        return Databases::attempt('cases', fn ($db) => $db->table('HOTSPOT_PREDICTION')
            ->where('window_days', $window)
            ->where('generated_at', $db->table('HOTSPOT_PREDICTION')->where('window_days', $window)->max('generated_at'))
            ->orderByDesc('risk_score')
            ->get(), collect());
    }

    private function zoneMarkers(Collection $zones): Collection
    {
        return $zones->map(fn ($z) => [
            'lat' => (float) $z->centre_latitude, 'lng' => (float) $z->centre_longitude,
            'radius' => (int) $z->radius_m, 'level' => $z->risk_level,
            'title' => $z->zone_label,
            'detail' => round($z->risk_score * 100).'% chance of another accident '.($z->window_days === 1 ? 'within 24 hours' : 'within '.$z->window_days.' days').' ('.$z->risk_level.')',
        ])->values();
    }
}

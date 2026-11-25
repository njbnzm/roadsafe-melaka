<?php

namespace App\Http\Controllers;

use App\Support\Databases;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * The Melaka hotspot map. Risk zones come from the AI model's output (HOTSPOT_PREDICTION, Case DB);
 * staff also see accidents (SQL Server) and open hazards (Inspection DB), plus their own planned work:
 * police see patrols (Enforcement DB), road inspectors see scheduled inspections (Inspection DB).
 * The same map sits on each portal's dashboard; the full-size page is linked from there.
 */
class HotspotController extends Controller
{
    /** The model predicts the chance of another accident within this many days. */
    public const WINDOW_DAYS = 30;

    /** Guest page: risk zones only. Individual reports are not shown to the public. */
    public function public(): View
    {
        return view('hotspots.public', self::publicMap());
    }

    /** Full-size staff map for police and road inspectors, with switchable layers. */
    public function portal(Request $request): View
    {
        $map = self::staffMap($request->user()->roleKey());

        return view('hotspots.portal', $map + ['map' => $map]);
    }

    /** Zones and their markers, for the guest page and the public dashboard. */
    public static function publicMap(): array
    {
        [$zones, $zonesError] = self::zones();

        return ['zones' => $zones, 'zonesError' => $zonesError, 'mapData' => ['zones' => self::zoneMarkers($zones)]];
    }

    /** Zones plus the staff layers. $role is 'police' or 'inspector'. */
    public static function staffMap(string $role): array
    {
        [$zones, $zonesError] = self::zones();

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

        [$planned, $plannedError, $unplotted] = $role === 'inspector' ? self::scheduledInspections() : [...self::plannedPatrols(), 0];
        $plannedLabel = $role === 'inspector' ? 'Scheduled inspections' : 'Planned patrols';

        return [
            'zones' => $zones,
            'zonesError' => $zonesError,
            'plannedLabel' => $plannedLabel,
            'unplotted' => $unplotted,
            'layerErrors' => array_filter([
                'Accidents' => $accidentsError,
                'Open hazards' => $hazardsError,
                $plannedLabel => $plannedError,
            ]),
            'mapData' => [
                'zones' => self::zoneMarkers($zones),
                'plannedLabel' => $plannedLabel,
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
                'planned' => $planned->values(),
            ],
        ];
    }

    private static function plannedPatrols(): array
    {
        [$patrols, $error] = Databases::attempt('enforcement', fn ($db) => $db->table('enforcement_activity')
            ->whereIn('status', ['Planned', 'Ongoing'])
            ->orderBy('start_time')
            ->get(['activity_id', 'activity_name', 'start_time', 'status', 'latitude', 'longitude']), collect());

        return [$patrols->map(fn ($p) => [
            'lat' => (float) $p->latitude, 'lng' => (float) $p->longitude,
            'title' => "{$p->activity_id}: {$p->activity_name}",
            'detail' => $p->status.', '.Carbon::parse($p->start_time)->format('D j M, g:i a'),
        ]), $error];
    }

    /**
     * Scheduled and in-progress inspections. A schedule stores only a road name, so the pin comes from the
     * accident behind its case (Case DB, then the report's coordinates in SQL Server). Routine inspections
     * have no case and so no point; the count of those is returned so the page can say so.
     */
    private static function scheduledInspections(): array
    {
        [$schedules, $error] = Databases::attempt('inspections', fn ($db) => $db->table('inspection_schedule')
            ->whereIn('status', ['Scheduled', 'In Progress'])
            ->orderBy('inspection_date')
            ->get(['schedule_id', 'inspection_date', 'location_area', 'status', 'case_id']), collect());

        $caseIds = $schedules->pluck('case_id')->filter()->unique();
        [$locations] = $caseIds->isEmpty() ? [collect()] : Databases::attempt('cases', fn ($db) => $db->table('ACCIDENT_CASE')
            ->whereIn('case_id', $caseIds)->pluck('location_id', 'case_id'), collect());
        [$points] = $locations->isEmpty() ? [collect()] : Databases::attempt('reports', fn ($db) => $db->table('ACCIDENT_LOCATION as l')
            ->join('ACCIDENT_REPORT as r', 'r.report_id', '=', 'l.report_id')
            ->whereIn('l.location_id', $locations->values())
            ->get(['l.location_id', 'r.latitude', 'r.longitude'])->keyBy('location_id'), collect());

        $plotted = $schedules->map(function ($s) use ($locations, $points) {
            $point = $points[$locations[$s->case_id] ?? ''] ?? null;

            return $point ? [
                'lat' => (float) $point->latitude, 'lng' => (float) $point->longitude,
                'title' => "{$s->schedule_id}: {$s->location_area}",
                'detail' => $s->status.', '.Carbon::parse($s->inspection_date)->format('D j M, g:i a').", for case {$s->case_id}",
            ] : null;
        })->filter();

        return [$plotted, $error, $schedules->count() - $plotted->count()];
    }

    /** The latest model run, highest risk first. */
    private static function zones(): array
    {
        return Databases::attempt('cases', fn ($db) => $db->table('HOTSPOT_PREDICTION')
            ->where('window_days', self::WINDOW_DAYS)
            ->where('generated_at', $db->table('HOTSPOT_PREDICTION')->where('window_days', self::WINDOW_DAYS)->max('generated_at'))
            ->orderByDesc('risk_score')
            ->get(), collect());
    }

    private static function zoneMarkers(Collection $zones): Collection
    {
        return $zones->map(fn ($z) => [
            'lat' => (float) $z->centre_latitude, 'lng' => (float) $z->centre_longitude,
            'radius' => (int) $z->radius_m, 'level' => $z->risk_level,
            'title' => $z->zone_label,
            'detail' => round($z->risk_score * 100).'% chance of another accident within '.$z->window_days.' days ('.$z->risk_level.')',
        ])->values();
    }
}

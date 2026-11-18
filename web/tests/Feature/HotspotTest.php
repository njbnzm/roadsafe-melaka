<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Hotspot map pages. Needs the prediction model to have run at least once
 * (ai/predict_hotspots.py), so HOTSPOT_PREDICTION has rows.
 */
class HotspotTest extends TestCase
{
    public function test_public_map_shows_zones_but_no_individual_reports(): void
    {
        $zone = DB::connection('cases')->table('HOTSPOT_PREDICTION')->orderByDesc('generated_at')->orderByDesc('risk_score')->first();
        $this->assertNotNull($zone, 'Run ai/predict_hotspots.py before this test.');

        $response = $this->get(route('hotspots'))->assertOk()->assertSee($zone->zone_label)->assertSee('Ranked by risk');
        // The public page carries zones only, never report IDs.
        $this->assertStringNotContainsString('RPT0', $response->getContent());
    }

    public function test_staff_maps_include_layers(): void
    {
        $police = User::where('email', 'aiman.police@example.com')->firstOrFail();
        $inspector = User::where('email', 'kumaran.inspector@example.com')->firstOrFail();

        $this->actingAs($police)->get(route('police.map'))->assertOk()
            ->assertSee('Predicted risk, next 30 days')->assertSee('Planned patrol')->assertSee('RPT0');
        $this->actingAs($inspector)->get(route('inspector.map'))->assertOk()->assertSee('Open hazard');
    }

    public function test_public_user_cannot_open_the_staff_map(): void
    {
        $public = User::where('email', 'deepa.m@example.com')->firstOrFail();
        $this->actingAs($public)->get(route('police.map'))->assertForbidden();
        $this->actingAs($public)->get(route('hotspots'))->assertOk();
    }
}

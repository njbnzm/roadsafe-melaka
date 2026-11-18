<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Road inspection: schedule, record hazards with photos, send repair orders, track them.
 * Inspection DB is PostgreSQL; cases and inspectors are checked in MySQL.
 * Writes real rows: run against test databases only.
 */
class InspectionTest extends TestCase
{
    private function inspector(): User
    {
        return User::where('email', 'kumaran.inspector@example.com')->firstOrFail();
    }

    public function test_schedule_inspect_and_repair(): void
    {
        Storage::fake('local');
        $inspector = $this->inspector();
        $db = DB::connection('inspections');
        $openCase = DB::connection('cases')->table('ACCIDENT_CASE')->where('case_status_id', '<>', 'CST0004')->value('case_id');

        $this->actingAs($inspector)->get(route('inspector.inspections.create'))->assertOk()->assertSee('Open cases with no inspection');

        $this->actingAs($inspector)->post(route('inspector.inspections.store'), [
            'case_id' => $openCase, 'location_area' => 'Jalan Ayer Keroh, near MITC',
            'inspection_date' => now()->addDay()->format('Y-m-d\TH:i'), 'inspector_id' => 'USR0006',
        ])->assertSessionHasNoErrors();
        $id = $db->table('inspection_schedule')->max('schedule_id');
        $this->assertSame($openCase, $db->table('inspection_schedule')->where('schedule_id', $id)->value('case_id'));

        // Hazards wait until the inspection starts.
        $hazard = ['hazard_type' => 'Pothole', 'severity_level' => 'High', 'latitude' => 2.2668, 'longitude' => 102.2797,
            'photo' => UploadedFile::fake()->image('pothole.jpg')];
        $this->actingAs($inspector)->post(route('inspector.inspections.hazards', $id), $hazard)->assertSessionHas('error');

        $this->actingAs($inspector)->post(route('inspector.inspections.status', $id), ['status' => 'In Progress'])->assertSessionHas('success');
        $this->actingAs($inspector)->post(route('inspector.inspections.hazards', $id), $hazard)->assertSessionHasNoErrors();
        $h = $db->table('hazard_record')->where('schedule_id', $id)->first();
        Storage::disk('local')->assertExists($h->image_url);

        $this->actingAs($inspector)->post(route('inspector.hazards.actions', $h->hazard_id), [
            'action_details' => 'Patch and resurface the damaged section', 'assigned_agency' => 'JKR Melaka',
        ])->assertSessionHasNoErrors();
        $actionId = $db->table('corrective_action')->where('hazard_id', $h->hazard_id)->value('action_id');

        // Completing a repair stamps the time; reopening it clears it.
        $this->actingAs($inspector)->patch(route('inspector.actions.update', $actionId), ['action_status' => 'Completed'])->assertSessionHas('success');
        $this->assertNotNull($db->table('corrective_action')->where('action_id', $actionId)->value('completed_at'));
        $this->actingAs($inspector)->patch(route('inspector.actions.update', $actionId), ['action_status' => 'In Progress'])->assertSessionHas('success');
        $this->assertNull($db->table('corrective_action')->where('action_id', $actionId)->value('completed_at'));

        $this->actingAs($inspector)->get(route('inspector.inspections.show', $id))->assertOk()->assertSee('Pothole')->assertSee($actionId);
        $this->actingAs($inspector)->post(route('inspector.inspections.status', $id), ['status' => 'Completed'])->assertSessionHas('success');
        $this->actingAs($inspector)->post(route('inspector.inspections.status', $id), ['status' => 'In Progress'])->assertSessionHasErrors('status');
    }

    public function test_inspector_must_be_a_road_inspector(): void
    {
        $this->actingAs($this->inspector())->post(route('inspector.inspections.store'), [
            'location_area' => 'Lebuh AMJ', 'inspection_date' => now()->addDay()->format('Y-m-d\TH:i'), 'inspector_id' => 'USR0002',
        ])->assertSessionHasErrors('inspector_id');
    }

    public function test_lists(): void
    {
        $inspector = $this->inspector();
        $this->actingAs($inspector)->get(route('inspector.inspections.index', ['view' => 'all', 'who' => 'all']))->assertOk()->assertSee('Show only mine')->assertSee('SCH00');
        $this->actingAs($inspector)->get(route('inspector.actions', ['status' => 'all']))->assertOk()->assertSee('ACT00');
        $this->actingAs($inspector)->get(route('inspector.inspections.show', 'SCH9999'))->assertNotFound();
        $police = User::where('email', 'aiman.police@example.com')->firstOrFail();
        $this->actingAs($police)->get(route('inspector.inspections.index'))->assertForbidden();
    }
}

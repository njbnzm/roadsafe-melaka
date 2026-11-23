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
        $hazard = ['hazard_type' => 'Pothole', 'severity_level' => 'Critical', 'latitude' => 2.2668, 'longitude' => 102.2797,
            'location_description' => 'Left lane, 50 m before the MITC junction',
            'photo' => UploadedFile::fake()->image('pothole.jpg')];
        $this->actingAs($inspector)->post(route('inspector.inspections.hazards', $id), $hazard)->assertSessionHas('error');

        $this->actingAs($inspector)->post(route('inspector.inspections.status', $id), ['status' => 'In Progress'])->assertSessionHas('success');
        $this->assertNotNull($db->table('inspection_schedule')->where('schedule_id', $id)->value('started_at'));
        $this->actingAs($inspector)->post(route('inspector.inspections.hazards', $id), $hazard)->assertSessionHasNoErrors();
        $h = $db->table('hazard_record')->where('schedule_id', $id)->first();
        Storage::disk('local')->assertExists($h->image_url);

        $this->assertSame('Left lane, 50 m before the MITC junction', $h->location_description);

        // A maintenance request names who does the work; a critical hazard is due within 24 hours.
        $request = ['action_details' => 'Patch and resurface the damaged section', 'assigned_agency' => 'JKR Melaka'];
        $this->actingAs($inspector)->post(route('inspector.hazards.actions', $h->hazard_id), $request)
            ->assertSessionHasErrors(['assigned_to', 'workers_needed'], null, 'action-'.$h->hazard_id);
        $this->actingAs($inspector)->post(route('inspector.hazards.actions', $h->hazard_id), $request + ['assigned_to' => 'JKR crew B', 'workers_needed' => 4])
            ->assertSessionHasNoErrors();
        $action = $db->table('corrective_action')->where('hazard_id', $h->hazard_id)->first();
        $this->assertEqualsWithDelta(24 * 60, now()->diffInMinutes(\Illuminate\Support\Carbon::parse($action->due_at)), 2);
        $actionId = $action->action_id;

        // Completing a repair stamps the time; reopening it clears it.
        $this->actingAs($inspector)->patch(route('inspector.actions.update', $actionId), ['action_status' => 'Completed'])->assertSessionHas('success');
        $this->assertNotNull($db->table('corrective_action')->where('action_id', $actionId)->value('completed_at'));
        $this->assertNotNull($db->table('corrective_action')->where('action_id', $actionId)->value('start_at'));
        $this->actingAs($inspector)->patch(route('inspector.actions.update', $actionId), ['action_status' => 'In Progress'])->assertSessionHas('success');
        $this->assertNull($db->table('corrective_action')->where('action_id', $actionId)->value('completed_at'));

        $this->actingAs($inspector)->get(route('inspector.inspections.show', $id))->assertOk()->assertSee('Pothole')->assertSee($actionId);
        $this->actingAs($inspector)->post(route('inspector.inspections.status', $id), ['status' => 'Completed'])->assertSessionHas('success');
        $this->actingAs($inspector)->post(route('inspector.inspections.status', $id), ['status' => 'In Progress'])->assertSessionHasErrors('status');

        // The result goes into the case's investigation log for the police.
        $this->assertTrue(DB::connection('cases')->table('INVESTIGATION_LOG')->where('case_id', $openCase)
            ->where('findings', 'like', "Road inspection {$id} completed%Pothole (Critical)%")->exists());
    }

    public function test_accept_a_police_request(): void
    {
        $inspector = $this->inspector();
        $db = DB::connection('inspections');
        $id = \App\Support\NextId::for($db, 'inspection_schedule', 'schedule_id', 'SCH');
        $db->table('inspection_schedule')->insert([
            'schedule_id' => $id, 'inspection_date' => now(), 'location_area' => 'Jalan Test', 'status' => 'Requested',
            'request_note' => 'Check the drain cover.', 'requested_by' => 'USR0002',
        ]);

        $this->actingAs($inspector)->get(route('inspector.inspections.index', ['view' => 'requests']))->assertOk()->assertSee('Jalan Test');
        $this->actingAs($inspector)->get(route('inspector.inspections.show', $id))->assertOk()->assertSee('Check the drain cover.')->assertSee('Take this request');
        $this->actingAs($inspector)->post(route('inspector.inspections.accept', $id), ['inspection_date' => now()->addDay()->format('Y-m-d\TH:i')])
            ->assertRedirect(route('inspector.inspections.show', $id));
        $row = $db->table('inspection_schedule')->where('schedule_id', $id)->first();
        $this->assertSame(['Scheduled', 'USR0006'], [$row->status, $row->inspector_id]);
        // A second inspector cannot take it again.
        $this->actingAs(User::where('email', 'huda.inspector@example.com')->firstOrFail())
            ->post(route('inspector.inspections.accept', $id), ['inspection_date' => now()->addDay()->format('Y-m-d\TH:i')])->assertSessionHas('error');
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

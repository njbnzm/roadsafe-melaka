<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Patrols, violations and outcomes in the Enforcement database (PostgreSQL),
 * with crew and offenders checked against the User and Case databases (MySQL).
 * Writes real rows: run against test databases only.
 */
class EnforcementTest extends TestCase
{
    private function police(): User
    {
        return User::where('email', 'aiman.police@example.com')->firstOrFail();
    }

    private function planPatrol(array $overrides = []): string
    {
        $this->actingAs($this->police())->post(route('police.patrols.store'), $overrides + [
            'activity_type' => 'Speed trap', 'road' => 'Jalan Ayer Keroh',
            'start_time' => now()->addDay()->setTime(16, 0)->format('Y-m-d\TH:i'),
            'end_time' => now()->addDay()->setTime(19, 0)->format('Y-m-d\TH:i'),
            'latitude' => 2.2668, 'longitude' => 102.2797,
            'leader' => $this->uid('aiman.police'), 'crew' => [$this->uid('farah.police'), $this->uid('daniel.police')],
        ])->assertSessionHasNoErrors();

        return DB::connection('enforcement')->table('enforcement_activity')->max('activity_id');
    }

    public function test_plan_patrol_run_it_and_record_a_violation_with_outcome(): void
    {
        Storage::fake('local');
        $police = $this->police();
        $db = DB::connection('enforcement');

        $plan = $this->actingAs($police)->get(route('police.patrols.create'))->assertOk()->getContent();
        // Suggestions come from the AI prediction when it exists, otherwise from the busiest roads.
        $this->assertTrue(str_contains($plan, 'Highest predicted risk') || str_contains($plan, 'Most accidents, last 180 days'));

        $id = $this->planPatrol();
        $crew = $db->table('enforcement_assignment')->where('activity_id', $id)->pluck('role', 'traffic_police_id');
        $this->assertSame('Team leader', $crew[$this->uid('aiman.police')]);
        $this->assertCount(3, $crew);

        // Violations cannot be recorded until the activity has started.
        $this->actingAs($police)->post(route('police.patrols.violations', $id), [
            'violation_type_id' => 'VLT0001', 'violation_date' => now()->format('Y-m-d\TH:i'), 'offender_name' => 'Ali bin Abu',
        ])->assertSessionHas('error');

        // Completed is not allowed straight from Planned.
        $this->actingAs($police)->post(route('police.patrols.status', $id), ['status' => 'Completed'])->assertSessionHasErrors('status');

        // Start it now (move the start to the past so a violation time fits inside it).
        $db->table('enforcement_activity')->where('activity_id', $id)->update(['start_time' => now()->subHour()]);
        $this->actingAs($police)->post(route('police.patrols.status', $id), ['status' => 'Ongoing'])->assertSessionHas('success');

        // The person stopped must be named; a driver needs a plate, and a plate new to RoadSafe needs the vehicle details.
        $plate = 'ZZT '.random_int(1000, 9999);   // a plate the dummy data never uses, new on every run
        $stop = ['violation_type_id' => 'VLT0001', 'violation_date' => now()->subMinutes(10)->format('Y-m-d\TH:i'), 'description' => '92 km/h in a 60 zone'];
        $this->actingAs($police)->post(route('police.patrols.violations', $id), $stop + ['person_role' => 'Driver'])
            ->assertSessionHasErrors(['offender_name', 'vehicle_plate'], null, 'violation');
        $this->actingAs($police)->post(route('police.patrols.violations', $id), $stop + ['offender_name' => 'Ali bin Abu', 'person_role' => 'Driver', 'vehicle_plate' => strtolower($plate)])
            ->assertSessionHasErrors(['vehicle_model', 'vehicle_type_id'], null, 'violation');
        $this->actingAs($police)->post(route('police.patrols.violations', $id), $stop + [
            'offender_name' => 'Ali bin Abu', 'person_role' => 'Driver', 'contact_info' => '0123456789',
            'vehicle_plate' => strtolower($plate), 'vehicle_model' => 'Perodua Myvi', 'vehicle_type_id' => 'VTY0001',
        ])->assertSessionHasNoErrors();

        // The offender is a new person in the Case database with no case, and the violation points at them.
        $violation = $db->table('traffic_violation')->where('activity_id', $id)->first();
        $cases = DB::connection('cases');
        $person = $cases->table('INVOLVED_PERSON')->where('identity_id', $violation->identity_id)->first();
        $this->assertSame(['Ali bin Abu', '012-3456789', $plate, null], [$person->full_name, $person->contact_info, $person->vehicle_plate_number_id, $person->case_id]);
        $this->assertSame('Perodua Myvi', $cases->table('INVOLVED_VEHICLE')->where('vehicle_plate_number_id', $plate)->whereNull('case_id')->value('vehicle_model'));
        $violationId = $violation->violation_id;

        $this->actingAs($police)->post(route('police.violations.evidence', $violationId), [
            'evidence_type' => 'Speed camera reading', 'file' => UploadedFile::fake()->image('reading.jpg'),
        ])->assertSessionHasNoErrors();
        // The outcome is what was done; payment is not tracked here.
        $this->actingAs($police)->post(route('police.violations.outcomes', $violationId), [
            'outcome_type' => 'Referred to court', 'description' => 'Ayer Keroh Magistrate\'s Court',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Referred to court', $db->table('enforcement_outcome')->where('violation_id', $violationId)->value('outcome_type'));

        $this->actingAs($police)->get(route('police.violations.show', $violationId))->assertOk()
            ->assertSee('Speed camera reading')->assertSee('Ali bin Abu')->assertSee($plate)->assertDontSee('Update status');
        $this->actingAs($police)->get(route('police.patrols.show', $id))->assertOk()->assertSee($violationId);

        $this->actingAs($police)->post(route('police.patrols.status', $id), ['status' => 'Completed'])->assertSessionHas('success');
    }

    public function test_crew_must_be_police_and_leader_is_kept(): void
    {
        $police = $this->police();
        $this->actingAs($police)->post(route('police.patrols.store'), [
            'activity_type' => 'Patrol', 'road' => 'Lebuh AMJ',
            'start_time' => now()->addDays(2)->format('Y-m-d\TH:i'), 'end_time' => now()->addDays(2)->addHours(3)->format('Y-m-d\TH:i'),
            'latitude' => 2.2453, 'longitude' => 102.2556, 'leader' => $this->uid('kumaran.inspector'),
        ])->assertSessionHasErrors('crew');

        $id = $this->planPatrol();
        $db = DB::connection('enforcement');

        // Removing the leader promotes someone else.
        $this->actingAs($police)->delete(route('police.patrols.crew.remove', [$id, $this->uid('aiman.police')]))->assertSessionHas('success');
        $this->assertSame(1, $db->table('enforcement_assignment')->where('activity_id', $id)->where('role', 'Team leader')->count());
    }

    public function test_violation_from_a_case_links_the_offender(): void
    {
        $police = $this->police();
        // A case aiman is working on, with a person and their vehicle.
        $case = DB::connection('cases')->table('INVOLVED_PERSON as p')
            ->join('CASE_ASSIGNMENT as a', 'a.case_id', '=', 'p.case_id')
            ->where('a.officer_id', $this->uid('aiman.police'))->where('a.assignment_status', 'Active')
            ->select('p.case_id', 'p.identity_id', 'p.full_name', 'p.vehicle_plate_number_id')->first();
        $other = DB::connection('cases')->table('INVOLVED_PERSON')->where('case_id', '<>', $case->case_id)->value('identity_id');

        // A person from another case is refused.
        $this->actingAs($police)->post(route('police.cases.violations', $case->case_id), [
            'identity_id' => $other, 'violation_type_id' => 'VLT0006', 'violation_date' => now()->subDay()->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors('identity_id', null, 'caseViolation');

        // "Others" says nothing on its own, so its description is required.
        $others = DB::connection('enforcement')->table('violation_type')->where('violation_name', 'Others')->value('violation_type_id');
        $this->assertNotNull($others, 'Reload the Enforcement database: the Others violation type is missing.');
        $this->actingAs($police)->post(route('police.cases.violations', $case->case_id), [
            'identity_id' => $case->identity_id, 'violation_type_id' => $others, 'violation_date' => now()->subDay()->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors('description', null, 'caseViolation');

        $this->actingAs($police)->post(route('police.cases.violations', $case->case_id), [
            'identity_id' => $case->identity_id, 'violation_type_id' => 'VLT0006', 'violation_date' => now()->subDay()->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();

        $row = DB::connection('enforcement')->table('traffic_violation')->where('case_id', $case->case_id)
            ->where('identity_id', $case->identity_id)->orderByDesc('violation_id')->first();
        $this->assertNotNull($row);
        // Name and plate are read from the person in the case, not copied.
        $this->actingAs($police)->get(route('police.violations.show', $row->violation_id))->assertOk()->assertSee($case->full_name);
        $this->actingAs($police)->get(route('police.cases.show', $case->case_id))->assertOk()->assertSee($row->violation_id);
    }

    public function test_lists_and_filters(): void
    {
        $police = $this->police();
        $this->actingAs($police)->get(route('police.patrols.index', ['type' => 'Roadblock']))->assertOk()->assertSee('Roadblock')->assertSee('Enforcement');
        $this->actingAs($police)->get(route('police.patrols.index', ['status' => 'Completed']))->assertOk()
            ->assertSee('badge-verified', false)->assertDontSee('badge-pending', false);
        $this->actingAs($police)->get(route('police.violations.index', ['source' => 'case']))->assertOk()->assertSee('Case CAS');
        $this->actingAs($police)->get(route('police.violations.index', ['outcome' => 'Referred to court', 'q' => 'zzzz']))->assertOk()->assertSee('No violations match');
        $this->actingAs($police)->get(route('police.violations.show', 'VIO9999'))->assertNotFound();
    }
}

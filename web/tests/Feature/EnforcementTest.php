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
            'leader' => 'USR0002', 'crew' => ['USR0003', 'USR0004'],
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
        $this->assertSame('Team leader', $crew['USR0002']);
        $this->assertCount(3, $crew);

        // Violations cannot be recorded until the activity has started.
        $this->actingAs($police)->post(route('police.patrols.violations', $id), [
            'violation_type_id' => 'VLT0001', 'violation_date' => now()->format('Y-m-d\TH:i'),
        ])->assertSessionHas('error');

        // Completed is not allowed straight from Planned.
        $this->actingAs($police)->post(route('police.patrols.status', $id), ['status' => 'Completed'])->assertSessionHasErrors('status');

        // Start it now (move the start to the past so a violation time fits inside it).
        $db->table('enforcement_activity')->where('activity_id', $id)->update(['start_time' => now()->subHour()]);
        $this->actingAs($police)->post(route('police.patrols.status', $id), ['status' => 'Ongoing'])->assertSessionHas('success');

        $this->actingAs($police)->post(route('police.patrols.violations', $id), [
            'violation_type_id' => 'VLT0001', 'violation_date' => now()->subMinutes(10)->format('Y-m-d\TH:i'),
            'description' => '92 km/h in a 60 zone',
        ])->assertSessionHasNoErrors();
        $violationId = $db->table('traffic_violation')->where('activity_id', $id)->value('violation_id');
        $this->assertNotNull($violationId);

        $this->actingAs($police)->post(route('police.violations.evidence', $violationId), [
            'evidence_type' => 'Speed camera reading', 'file' => UploadedFile::fake()->image('reading.jpg'),
        ])->assertSessionHasNoErrors();
        $this->actingAs($police)->post(route('police.violations.outcomes', $violationId), [
            'outcome_type' => 'Summons issued', 'outcome_status' => 'Unpaid',
        ])->assertSessionHasNoErrors();
        $outcomeId = $db->table('enforcement_outcome')->where('violation_id', $violationId)->value('outcome_id');
        $this->actingAs($police)->patch(route('police.violations.outcomes.update', [$violationId, $outcomeId]), ['outcome_status' => 'Paid'])
            ->assertSessionHas('success');
        $this->assertSame('Paid', $db->table('enforcement_outcome')->where('outcome_id', $outcomeId)->value('outcome_status'));

        $this->actingAs($police)->get(route('police.violations.show', $violationId))->assertOk()->assertSee('Speed camera reading');
        $this->actingAs($police)->get(route('police.patrols.show', $id))->assertOk()->assertSee($violationId);

        $this->actingAs($police)->post(route('police.patrols.status', $id), ['status' => 'Completed'])->assertSessionHas('success');
    }

    public function test_crew_must_be_police_and_leader_is_kept(): void
    {
        $police = $this->police();
        $this->actingAs($police)->post(route('police.patrols.store'), [
            'activity_type' => 'Patrol', 'road' => 'Lebuh AMJ',
            'start_time' => now()->addDays(2)->format('Y-m-d\TH:i'), 'end_time' => now()->addDays(2)->addHours(3)->format('Y-m-d\TH:i'),
            'latitude' => 2.2453, 'longitude' => 102.2556, 'leader' => 'USR0006',
        ])->assertSessionHasErrors('crew');

        $id = $this->planPatrol();
        $db = DB::connection('enforcement');

        // Removing the leader promotes someone else.
        $this->actingAs($police)->delete(route('police.patrols.crew.remove', [$id, 'USR0002']))->assertSessionHas('success');
        $this->assertSame(1, $db->table('enforcement_assignment')->where('activity_id', $id)->where('role', 'Team leader')->count());
    }

    public function test_violation_from_a_case_links_the_offender(): void
    {
        $police = $this->police();
        $case = DB::connection('cases')->table('INVOLVED_PERSON')->select('case_id', 'identity_id')->first();
        $other = DB::connection('cases')->table('INVOLVED_PERSON')->where('case_id', '<>', $case->case_id)->value('identity_id');

        // A person from another case is refused.
        $this->actingAs($police)->post(route('police.cases.violations', $case->case_id), [
            'identity_id' => $other, 'violation_type_id' => 'VLT0006', 'violation_date' => now()->subDay()->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors('identity_id', null, 'caseViolation');

        $this->actingAs($police)->post(route('police.cases.violations', $case->case_id), [
            'identity_id' => $case->identity_id, 'violation_type_id' => 'VLT0006', 'violation_date' => now()->subDay()->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();

        $row = DB::connection('enforcement')->table('traffic_violation')->where('case_id', $case->case_id)
            ->where('identity_id', $case->identity_id)->orderByDesc('violation_id')->first();
        $this->assertNotNull($row);
        $this->actingAs($police)->get(route('police.cases.show', $case->case_id))->assertOk()->assertSee($row->violation_id);
    }

    public function test_lists_and_filters(): void
    {
        $police = $this->police();
        $this->actingAs($police)->get(route('police.patrols.index', ['view' => 'all', 'type' => 'Roadblock']))->assertOk()->assertSee('Roadblock');
        $this->actingAs($police)->get(route('police.violations.index', ['source' => 'case']))->assertOk()->assertSee('Case CAS');
        $this->actingAs($police)->get(route('police.violations.index', ['outcome' => 'Unpaid', 'q' => 'zzzz']))->assertOk()->assertSee('No violations match');
        $this->actingAs($police)->get(route('police.violations.show', 'VIO9999'))->assertNotFound();
    }
}

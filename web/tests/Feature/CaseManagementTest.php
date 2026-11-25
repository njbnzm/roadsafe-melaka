<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Walks one case through the workflow: verify a report, investigate, close, reopen.
 * Needs the five connections in .env to point at test databases loaded with database/ scripts.
 * It writes real rows, so never run it against the team's live databases.
 */
class CaseManagementTest extends TestCase
{
    private function police(string $email = 'aiman.police@example.com'): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    /** Sends a fresh report as a public user and verifies it, returning the new case ID. */
    private function newCase(): string
    {
        $public = User::where('email', 'deepa.m@example.com')->firstOrFail();
        $this->actingAs($public)->post(route('reports.store'), [
            'report_type' => 'Vehicle collision', 'road' => 'Jalan Hang Tuah', 'district' => 'Melaka Tengah',
            'latitude' => 2.199, 'longitude' => 102.249,
            'statement' => 'Two cars collided at the traffic light, one driver hurt his arm.',
        ])->assertRedirectContains('/my-reports/RPT');
        $reportId = DB::connection('reports')->table('ACCIDENT_REPORT')->where('user_id', $public->user_id)->max('report_id');

        $response = $this->actingAs($this->police())->post(route('police.reports.verify', $reportId), ['case_name' => 'Collision at Jalan Hang Tuah']);
        $caseId = DB::connection('reports')->table('ACCIDENT_VERIFY as v')
            ->join('ACCIDENT_REPORT as r', 'r.verify_id', '=', 'v.verify_id')->where('r.report_id', $reportId)->value('v.case_id');
        $response->assertRedirect(route('police.cases.show', $caseId));

        return $caseId;
    }

    public function test_full_case_workflow(): void
    {
        Storage::fake('local');
        $police = $this->police();
        $caseId = $this->newCase();
        $cases = DB::connection('cases');

        $this->actingAs($police)->get(route('police.cases.show', $caseId))->assertOk()
            ->assertSee('Collision at Jalan Hang Tuah')->assertSee('The accident')->assertSee('Lead investigator')->assertDontSee('evidence_stage');

        // First finding moves Open to Under Investigation.
        $this->actingAs($police)->post(route('police.cases.logs', $caseId), ['findings' => 'Visited the junction, took measurements.'])
            ->assertSessionHas('success');
        $this->assertSame('CST0002', $cases->table('ACCIDENT_CASE')->where('case_id', $caseId)->value('case_status_id'));

        // Vehicle, then a driver linked to it, then the driver's statement.
        $plate = 'MZZ '.random_int(1000, 9999);
        $this->actingAs($police)->post(route('police.cases.vehicles', $caseId), [
            'vehicle_plate_number_id' => strtolower($plate), 'vehicle_model' => 'Proton Saga', 'damage_status' => 'Moderate', 'vehicle_type_id' => 'VTY0001',
        ])->assertSessionHasNoErrors();
        $this->assertSame($caseId, $cases->table('INVOLVED_VEHICLE')->where('vehicle_plate_number_id', $plate)->value('case_id'));

        // The same plate cannot go into a second case.
        $this->actingAs($police)->post(route('police.cases.vehicles', $caseId), [
            'vehicle_plate_number_id' => $plate, 'vehicle_model' => 'Proton Saga', 'damage_status' => 'Minor', 'vehicle_type_id' => 'VTY0001',
        ])->assertSessionHasErrors('vehicle_plate_number_id', null, 'vehicle');

        $this->actingAs($police)->post(route('police.cases.people', $caseId), [
            'full_name' => 'Test Driver', 'ic_number' => '850612045511', 'person_role_id' => 'PRL0001', 'injury_status_id' => 'INJ0002',
            'legal_status_id' => 'LGS0001', 'vehicle_plate_number_id' => $plate,
        ])->assertSessionHasNoErrors();
        $personId = $cases->table('INVOLVED_PERSON')->where('case_id', $caseId)->value('identity_id');
        $this->assertSame('850612-04-5511', $cases->table('INVOLVED_PERSON')->where('identity_id', $personId)->value('ic_number'));

        // Edit the person: IC, injury and notes; a bad IC reopens that person's dialog with the error.
        $this->actingAs($police)->patch(route('police.cases.people.update', [$caseId, $personId]), [
            'edited_id' => $personId, 'ic_number' => '12345', 'injury_status_id' => 'INJ0003', 'legal_status_id' => 'LGS0001',
        ])->assertSessionHasErrors('ic_number', null, 'editPerson');
        $this->actingAs($police)->patch(route('police.cases.people.update', [$caseId, $personId]), [
            'edited_id' => $personId, 'ic_number' => '850612-04-5512', 'injury_status_id' => 'INJ0003', 'legal_status_id' => 'LGS0001',
            'description' => 'Taken to Hospital Melaka',
        ])->assertSessionHas('success');
        $edited = $cases->table('INVOLVED_PERSON')->where('identity_id', $personId)->first();
        $this->assertSame(['850612-04-5512', 'INJ0003', 'Taken to Hospital Melaka'], [$edited->ic_number, $edited->injury_status_id, $edited->description]);
        $this->actingAs($police)->get(route('police.cases.show', $caseId))->assertOk()
            ->assertSee('850612-04-5512')->assertSee('Edit<span class="sr-only"> Test Driver', false)->assertSee('id="log-heading"', false)
            // Officers are added from a dropdown, one at a time; statements and evidence open from an Open button.
            ->assertSee('Assigned officers')->assertSee('<select id="add-officer" name="officer_ids[]"', false)->assertDontSee('type="checkbox" name="officer_ids[]"', false);

        $this->actingAs($police)->post(route('police.cases.statements', $caseId), [
            'identity_id' => $personId, 'statement_type' => 'Driver statement',
            'file' => UploadedFile::fake()->create('statement.pdf', 120, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $statement = $cases->table('CASE_STATEMENT')->where('identity_id', $personId)->first();
        Storage::disk('local')->assertExists($statement->file_path);

        $this->actingAs($police)->post(route('police.cases.evidence', $caseId), [
            'evidence_type_id' => 'EVT0001', 'description' => 'Junction photo',
            'file' => UploadedFile::fake()->image('junction.jpg'),
        ])->assertSessionHasNoErrors();
        $this->assertSame('Investigation', $cases->table('CASE_EVIDENCE')->where('case_id', $caseId)->where('description', 'Junction photo')->value('evidence_stage'));

        // Police cannot upload video; that is for the public reporter.
        $this->actingAs($police)->post(route('police.cases.evidence', $caseId), [
            'evidence_type_id' => 'EVT0001', 'file' => UploadedFile::fake()->create('clip.mp4', 500, 'video/mp4'),
        ])->assertSessionHasErrors('file', null, 'evidence');

        // Add an assisting officer, who must be a police user in the User database.
        $this->actingAs($police)->post(route('police.cases.officers', $caseId), ['officer_ids' => ['']])
            ->assertSessionHasErrors('officer_ids', null, 'officer');
        $this->actingAs($police)->post(route('police.cases.officers', $caseId), ['officer_ids' => [$this->uid('kumaran.inspector')]])
            ->assertSessionHasErrors('officer_ids', null, 'officer');
        $this->actingAs($police)->post(route('police.cases.officers', $caseId), ['officer_ids' => [$this->uid('daniel.police'), $this->uid('aisyah.police')]])
            ->assertSessionHas('success');

        // Refer the case to road inspectors: a request in PostgreSQL and a note in the case log.
        $this->actingAs($police)->post(route('police.cases.referral', $caseId), [
            'location_area' => 'Jalan Hang Tuah', 'request_note' => 'Traffic light pole leaning into the lane.',
        ])->assertSessionHas('success');
        $request = DB::connection('inspections')->table('inspection_schedule')->where('case_id', $caseId)->first();
        $this->assertSame('Requested', $request->status);
        $this->assertNull($request->inspector_id);
        $this->assertTrue($cases->table('INVESTIGATION_LOG')->where('case_id', $caseId)->where('findings', 'like', "Referred to road inspection ({$request->schedule_id})%")->exists());
        // Only one open referral per case.
        $this->actingAs($police)->post(route('police.cases.referral', $caseId), [
            'location_area' => 'Jalan Hang Tuah', 'request_note' => 'Second request for the same case.',
        ])->assertSessionHas('error');

        // Close, then reopen.
        $this->actingAs($police)->post(route('police.cases.status', $caseId), ['case_status_id' => 'CST0004'])->assertSessionHas('success');
        $closed = $cases->table('ACCIDENT_CASE')->where('case_id', $caseId)->first();
        $this->assertNotNull($closed->closed_date);
        $this->assertSame(0, $cases->table('CASE_ASSIGNMENT')->where('case_id', $caseId)->where('assignment_status', 'Active')->count());

        $this->actingAs($police)->post(route('police.cases.status', $caseId), ['case_status_id' => 'CST0002'])->assertSessionHas('success');
        $this->assertNull($cases->table('ACCIDENT_CASE')->where('case_id', $caseId)->value('closed_date'));
        $this->assertSame(3, $cases->table('CASE_ASSIGNMENT')->where('case_id', $caseId)->where('assignment_status', 'Active')->count());
    }

    public function test_case_list_filters(): void
    {
        $police = $this->police('farah.police@example.com');

        // Officers see only the cases assigned to them.
        $active = DB::connection('cases')->table('CASE_ASSIGNMENT')->where('assignment_status', 'Active');
        $mine = (clone $active)->where('officer_id', $this->uid('farah.police'))->value('case_id');
        $other = (clone $active)->whereNotIn('case_id', (clone $active)->where('officer_id', $this->uid('farah.police'))->pluck('case_id'))->value('case_id');
        $this->actingAs($police)->get(route('police.cases.index', ['status' => 'all']))->assertOk()
            ->assertSee('My cases')->assertSee($mine)->assertDontSee($other.'<')->assertDontSee('All cases');
        $this->actingAs($police)->get(route('police.cases.show', $mine))->assertOk();
        // The other case belongs to another officer: farah cannot open it or write to it.
        $this->actingAs($police)->get(route('police.cases.show', $other))->assertForbidden();
        $this->actingAs($police)->post(route('police.cases.logs', $other), ['findings' => 'Should not be allowed here.'])->assertForbidden();
        $this->actingAs($police)->get(route('police.cases.show', 'CAS9999'))->assertNotFound();
    }

    public function test_last_officer_cannot_be_removed(): void
    {
        $police = $this->police();
        $caseId = $this->newCase();
        $assignmentId = DB::connection('cases')->table('CASE_ASSIGNMENT')->where('case_id', $caseId)->value('case_assignment_id');

        $this->actingAs($police)->delete(route('police.cases.officers.remove', [$caseId, $assignmentId]))
            ->assertSessionHas('error');
    }
}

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
        $public = User::where('email', 'deepa.muniandy14@example.com')->firstOrFail();
        $this->actingAs($public)->post(route('reports.store'), [
            'reporter_name' => $public->full_name, 'reporter_contact' => $public->phone_number,
            'report_type' => 'Vehicle collision', 'road' => 'Jalan Hang Tuah', 'district' => 'Melaka Tengah',
            'latitude' => 2.199, 'longitude' => 102.249,
            'statement' => 'Two cars collided at the traffic light, one driver hurt his arm.',
        ])->assertRedirect(route('reports.mine'));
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
            ->assertSee('Collision at Jalan Hang Tuah')->assertSee('Original report')->assertSee('Lead Investigator');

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
            'full_name' => 'Test Driver', 'person_role_id' => 'PRL0001', 'injury_status_id' => 'INJ0002',
            'legal_status_id' => 'LGS0001', 'vehicle_plate_number_id' => $plate,
        ])->assertSessionHasNoErrors();
        $personId = $cases->table('INVOLVED_PERSON')->where('case_id', $caseId)->value('identity_id');

        $this->actingAs($police)->post(route('police.cases.statements', $caseId), [
            'identity_id' => $personId, 'statement_type' => 'Driver statement',
            'file' => UploadedFile::fake()->create('statement.pdf', 120, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $statement = $cases->table('CASE_STATEMENT')->where('identity_id', $personId)->first();
        Storage::disk('local')->assertExists($statement->file_path);

        $this->actingAs($police)->post(route('police.cases.evidence', $caseId), [
            'evidence_type_id' => 'EVT0001', 'evidence_stage' => 'Investigation', 'description' => 'Junction photo',
            'file' => UploadedFile::fake()->image('junction.jpg'),
        ])->assertSessionHasNoErrors();

        // Add an assisting officer, who must be a police user in the User database.
        $this->actingAs($police)->post(route('police.cases.officers', $caseId), ['officer_id' => 'USR0006', 'role_in_case' => 'Assisting Officer'])
            ->assertSessionHasErrors('officer_id', null, 'officer');
        $this->actingAs($police)->post(route('police.cases.officers', $caseId), ['officer_id' => 'USR0004', 'role_in_case' => 'Assisting Officer'])
            ->assertSessionHas('success');

        // Close, then reopen.
        $this->actingAs($police)->post(route('police.cases.status', $caseId), ['case_status_id' => 'CST0004'])->assertSessionHas('success');
        $closed = $cases->table('ACCIDENT_CASE')->where('case_id', $caseId)->first();
        $this->assertNotNull($closed->closed_date);
        $this->assertSame(0, $cases->table('CASE_ASSIGNMENT')->where('case_id', $caseId)->where('assignment_status', 'Active')->count());

        $this->actingAs($police)->post(route('police.cases.status', $caseId), ['case_status_id' => 'CST0002'])->assertSessionHas('success');
        $this->assertNull($cases->table('ACCIDENT_CASE')->where('case_id', $caseId)->value('closed_date'));
        $this->assertSame(2, $cases->table('CASE_ASSIGNMENT')->where('case_id', $caseId)->where('assignment_status', 'Active')->count());
    }

    public function test_case_list_filters(): void
    {
        $police = $this->police('farah.police@example.com');

        $this->actingAs($police)->get(route('police.cases.index'))->assertOk()->assertSee('Assigned to me');
        $this->actingAs($police)->get(route('police.cases.index', ['scope' => 'all', 'status' => 'all', 'q' => 'CAS0001']))
            ->assertOk()->assertSee('CAS0001');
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

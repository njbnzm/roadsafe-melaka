<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Sends a report with a photo and checks that it lands in both databases:
 * the report in the Report DB and the photo record in the Case DB.
 *
 * Needs the five connections in .env to point at databases loaded with database/ scripts.
 * It writes real rows, so run it against test databases, not the team's live ones.
 */
class ReportPhotoTest extends TestCase
{
    public function test_report_with_photo_is_written_to_report_and_case_databases(): void
    {
        Storage::fake('local');
        $user = User::where('email', 'deepa.muniandy14@example.com')->firstOrFail();

        $response = $this->actingAs($user)->post(route('reports.store'), [
            'reporter_name' => $user->full_name,
            'reporter_contact' => $user->phone_number,
            'report_type' => 'Motorcycle skid',
            'road' => 'Jalan Tengkera, near the mosque',
            'district' => 'Melaka Tengah',
            'latitude' => 2.2051,
            'longitude' => 102.2331,
            'statement' => 'Motorcycle skidded on loose gravel at the bend, rider has minor injuries.',
            'photo' => UploadedFile::fake()->image('scene.jpg', 800, 600),
        ]);

        $response->assertRedirect(route('reports.mine'));
        $reportId = DB::connection('reports')->table('ACCIDENT_REPORT')->where('user_id', $user->user_id)->max('report_id');

        $evidence = DB::connection('cases')->table('CASE_EVIDENCE')->where('report_id', $reportId)->first();
        $this->assertNotNull($evidence, 'Photo record missing from CASE_EVIDENCE');
        $this->assertSame('Report', $evidence->evidence_stage);
        Storage::disk('local')->assertExists($evidence->file_path);
    }

    public function test_point_outside_melaka_is_rejected(): void
    {
        $user = User::where('email', 'deepa.muniandy14@example.com')->firstOrFail();

        $this->actingAs($user)->post(route('reports.store'), [
            'reporter_name' => 'Test', 'reporter_contact' => '012-345 6789', 'report_type' => 'Motorcycle skid',
            'road' => 'Jalan Ampang', 'district' => 'Melaka Tengah', 'latitude' => 3.159, 'longitude' => 101.71,
            'statement' => 'This point is in Kuala Lumpur, not Melaka, so it must be refused.',
        ])->assertSessionHasErrors(['latitude', 'longitude']);
    }
}

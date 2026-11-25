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
        $user = User::where('email', 'deepa.m@example.com')->firstOrFail();

        $response = $this->actingAs($user)->post(route('reports.store'), [
            'report_type' => 'Motorcycle skid',
            'road' => 'Jalan Tengkera, near the mosque',
            'district' => 'Melaka Tengah',
            'latitude' => 2.2051,
            'longitude' => 102.2331,
            'statement' => 'Motorcycle skidded on loose gravel at the bend, rider has minor injuries.',
            'media' => [
                UploadedFile::fake()->image('scene.jpg', 800, 600),
                UploadedFile::fake()->create('dashcam.mp4', 2048, 'video/mp4'),
            ],
        ]);

        $report = DB::connection('reports')->table('ACCIDENT_REPORT')->where('user_id', $user->user_id)->orderByDesc('report_id')->first();
        // After sending, the person lands on their new report, read-only.
        $response->assertRedirect(route('reports.show', $report->report_id));
        // The reporter's name and phone come from the signed-in account, not the form.
        $this->assertSame($user->full_name, $report->reporter_name);

        $evidence = DB::connection('cases')->table('CASE_EVIDENCE')->where('report_id', $report->report_id)->orderBy('evidence_id')->get();
        $this->assertCount(2, $evidence, 'Photo and video records missing from CASE_EVIDENCE');
        $this->assertSame(['EVT0001', 'EVT0007'], $evidence->pluck('evidence_type_id')->sort()->values()->all());
        $this->assertSame('Report', $evidence[0]->evidence_stage);
        $evidence->each(fn ($e) => Storage::disk('local')->assertExists($e->file_path));
    }

    public function test_point_outside_melaka_is_rejected(): void
    {
        $user = User::where('email', 'deepa.m@example.com')->firstOrFail();

        $this->actingAs($user)->post(route('reports.store'), [
            'report_type' => 'Motorcycle skid',
            'road' => 'Jalan Ampang', 'district' => 'Melaka Tengah', 'latitude' => 3.159, 'longitude' => 101.71,
            'statement' => 'This point is in Kuala Lumpur, not Melaka, so it must be refused.',
        ])->assertSessionHasErrors(['latitude', 'longitude']);
    }

    public function test_others_needs_a_longer_description(): void
    {
        $user = User::where('email', 'deepa.m@example.com')->firstOrFail();

        $this->actingAs($user)->post(route('reports.store'), [
            'report_type' => 'Others', 'road' => 'Jalan Tengkera', 'district' => 'Melaka Tengah',
            'latitude' => 2.2051, 'longitude' => 102.2331, 'statement' => 'A lorry lost its load.',
        ])->assertSessionHasErrors('statement');
    }
}

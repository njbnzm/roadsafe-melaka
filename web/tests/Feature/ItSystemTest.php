<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * IT officer: the system audit trail and database maintenance (backup and restore).
 * Restores real databases: run against test databases only.
 */
class ItSystemTest extends TestCase
{
    private function it(): User
    {
        return User::where('email', 'hafiz.it@example.com')->firstOrFail();
    }

    public function test_audit_trail_records_searches_and_exports(): void
    {
        $it = $this->it();
        $this->post(route('login'), ['login' => 'nobody.here@example.com', 'password' => 'wrong']);

        $this->actingAs($it)->get(route('it.audit', ['action' => 'Failed sign-in', 'q' => 'nobody.here']))->assertOk()
            ->assertSee('nobody.here@example.com')->assertSeeText('Monitoring: Failed sign-in');
        $csv = $this->actingAs($it)->get(route('it.audit.export', ['q' => 'nobody.here']));
        $csv->assertOk();
        $this->assertStringContainsString('nobody.here@example.com', $csv->streamedContent());

        $this->actingAs(User::where('email', 'aiman.police@example.com')->firstOrFail())->get(route('it.audit'))->assertForbidden();
    }

    public function test_pages_do_not_name_the_database_software(): void
    {
        $it = $this->it();
        foreach ([route('it.audit'), route('it.backups')] as $url) {
            $this->actingAs($it)->get($url)->assertOk()
                ->assertDontSee('MySQL')->assertDontSee('PostgreSQL')->assertDontSee('SQL Server')->assertDontSee('ZeroTier');
        }
    }

    public function test_backup_then_restore(): void
    {
        Storage::fake('local');
        $it = $this->it();
        $db = DB::connection('cases');
        $caseId = $db->table('ACCIDENT_CASE')->max('case_id');
        $name = $db->table('ACCIDENT_CASE')->where('case_id', $caseId)->value('case_name');

        $this->actingAs($it)->post(route('it.backups.store'))->assertSessionHas('success')->assertSessionMissing('error');
        $file = basename(collect(Storage::disk('local')->files('backups'))->first());
        $this->assertMatchesRegularExpression('/^roadsafe-\d{8}-\d{6}-manual\.json$/', $file);
        $this->actingAs($it)->get(route('it.backups'))->assertOk()->assertSee($file)->assertSee('Manual')
            ->assertSee('Database status')->assertSee('Road inspections');

        // All five databases are in the file: the laptop ones read through the Hub.
        $payload = json_decode(Storage::disk('local')->get('backups/'.$file), true);
        $this->assertEqualsCanonicalizing(['users', 'reports', 'cases', 'inspections', 'enforcement'], array_keys($payload['databases']));
        $this->assertSame(DB::connection('inspections')->table('hazard_record')->count(), count($payload['databases']['inspections']['hazard_record']));

        // Change the data, then put the backup back (the Exabytes databases are restored from this page).
        $db->table('ACCIDENT_CASE')->where('case_id', $caseId)->update(['case_name' => 'CHANGED BY TEST']);
        $this->actingAs($it)->post(route('it.backups.restore'), ['file' => $file])->assertSessionHasErrors('confirm');
        $this->actingAs($it)->post(route('it.backups.restore'), ['file' => $file, 'confirm' => '1'])->assertSessionHas('success');

        $this->assertSame($name, $db->table('ACCIDENT_CASE')->where('case_id', $caseId)->value('case_name'));
        $this->assertTrue(DB::connection('users')->table('AUDIT_LOG')->where('action', 'Restore backup')->where('record_id', $file)->exists());

        // Only backup file names are served.
        $this->actingAs($it)->get(route('it.backups.download', '..%2F.env'))->assertNotFound();
        $this->actingAs($it)->get(route('it.backups.download', $file))->assertOk();
    }
}

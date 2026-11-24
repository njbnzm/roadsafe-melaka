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
        $db = DB::connection('inspections');
        $before = $db->table('hazard_record')->count();

        $this->actingAs($it)->post(route('it.backups.store'))->assertSessionHas('success');
        $file = basename(collect(Storage::disk('local')->files('backups'))->first());
        $this->assertMatchesRegularExpression('/^roadsafe-\d{8}-\d{6}-manual\.json$/', $file);
        $this->actingAs($it)->get(route('it.backups'))->assertOk()->assertSee($file)->assertSee('Manual');

        // Change the data, then put the backup back.
        $db->table('hazard_record')->where('hazard_id', $db->table('hazard_record')->max('hazard_id'))->update(['location_description' => 'CHANGED BY TEST']);
        $this->actingAs($it)->post(route('it.backups.restore'), ['file' => $file])->assertSessionHasErrors('confirm');
        $this->actingAs($it)->post(route('it.backups.restore'), ['file' => $file, 'confirm' => '1'])->assertSessionHas('success');

        $this->assertSame($before, $db->table('hazard_record')->count());
        $this->assertFalse($db->table('hazard_record')->where('location_description', 'CHANGED BY TEST')->exists());
        $this->assertTrue(DB::connection('users')->table('AUDIT_LOG')->where('action', 'Restore backup')->where('record_id', $file)->exists());

        // Only backup file names are served.
        $this->actingAs($it)->get(route('it.backups.download', '..%2F.env'))->assertNotFound();
        $this->actingAs($it)->get(route('it.backups.download', $file))->assertOk();
    }
}

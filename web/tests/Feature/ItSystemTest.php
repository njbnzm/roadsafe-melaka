<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * IT officer: stored procedures on all five databases, the audit trail, and backup and recovery.
 * Restores a real database: run against test databases only.
 */
class ItSystemTest extends TestCase
{
    private function it(): User
    {
        return User::where('email', 'hafiz.it@example.com')->firstOrFail();
    }

    public function test_overview_calls_a_procedure_on_every_database(): void
    {
        $this->actingAs($this->it())->get(route('it.overview'))->assertOk()
            ->assertSee('CALL sp_GetUserStatistics()')->assertSee('CALL sp_GetCaseStatistics()')
            ->assertSee('fn_inspection_summary()')->assertSee('fn_enforcement_summary(30)')
            ->assertSee('Accounts to review')->assertDontSee('Not reachable');
    }

    public function test_audit_trail_records_and_filters(): void
    {
        $it = $this->it();
        $this->post(route('login'), ['login' => 'nobody.here@example.com', 'password' => 'wrong']);

        $this->actingAs($it)->get(route('it.audit', ['action' => 'Failed sign-in', 'who' => 'nobody.here']))->assertOk()
            ->assertSee('nobody.here@example.com');
        $this->actingAs(User::where('email', 'aiman.police@example.com')->firstOrFail())->get(route('it.audit'))->assertForbidden();
    }

    public function test_backup_then_restore_one_database(): void
    {
        Storage::fake('local');
        $it = $this->it();
        $db = DB::connection('inspections');
        $before = $db->table('hazard_record')->count();

        $this->actingAs($it)->post(route('it.backups.store'), ['connections' => ['inspections']])->assertSessionHas('success');
        $file = basename(collect(Storage::disk('local')->files('backups'))->first());
        $this->assertMatchesRegularExpression('/^inspections-\d{8}-\d{6}\.json$/', $file);

        // Change the data, then put the backup back.
        $db->table('hazard_record')->where('hazard_id', $db->table('hazard_record')->max('hazard_id'))->update(['location_description' => 'CHANGED BY TEST']);
        $this->actingAs($it)->post(route('it.backups.restore', $file))->assertSessionHasErrors('confirm');
        $this->actingAs($it)->post(route('it.backups.restore', $file), ['confirm' => '1'])->assertSessionHas('success');

        $this->assertSame($before, $db->table('hazard_record')->count());
        $this->assertFalse($db->table('hazard_record')->where('location_description', 'CHANGED BY TEST')->exists());
        $this->assertTrue(DB::connection('users')->table('AUDIT_LOG')->where('action', 'Restore database')->where('record_id', $file)->exists());

        // Only backup file names are served.
        $this->actingAs($it)->get(route('it.backups.download', '..%2F.env'))->assertNotFound();
        $this->actingAs($it)->get(route('it.backups.download', $file))->assertOk();
    }
}

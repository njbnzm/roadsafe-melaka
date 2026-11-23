<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * IT officer account management in the User database (MySQL).
 * Writes real rows: run against test databases only.
 */
class UserManagementTest extends TestCase
{
    private function it(): User
    {
        return User::where('email', 'hafiz.it@example.com')->firstOrFail();
    }

    public function test_create_staff_account_then_change_role_to_public(): void
    {
        $it = $this->it();
        $email = 'new.officer'.random_int(1000, 9999).'@example.com';
        $ic = '880315-04-'.random_int(1000, 9999);

        // Staff roles need a job title and an agency.
        $this->actingAs($it)->post(route('it.users.store'), [
            'full_name' => 'Test Officer', 'email' => $email, 'role_id' => User::ROLE_POLICE,
            'password' => 'Patrol#2026', 'password_confirmation' => 'Patrol#2026',
        ])->assertSessionHasErrors(['job_title', 'organization_id']);

        $this->actingAs($it)->post(route('it.users.store'), [
            'full_name' => 'Test Officer', 'email' => $email, 'ic_number' => $ic, 'phone_number' => '012-345 6789', 'role_id' => User::ROLE_POLICE,
            'job_title' => 'Constable', 'organization_id' => 'ORG0001', 'employment_status' => 'Active',
            'password' => 'Patrol#2026', 'password_confirmation' => 'Patrol#2026',
        ])->assertSessionHasNoErrors();

        $user = User::where('email', $email)->firstOrFail();
        $this->assertTrue(Hash::check('Patrol#2026', $user->password));
        $this->assertSame('Constable', DB::connection('users')->table('STAFF')->where('user_id', $user->user_id)->value('job_title'));

        // The new officer can sign in and lands on the police portal.
        \Illuminate\Support\Facades\Auth::logout();
        $this->post(route('login'), ['login' => str_replace('-', '', $ic), 'password' => 'Patrol#2026'])->assertRedirect(route('police.dashboard'));
        $this->post(route('logout'));

        $this->actingAs($it)->get(route('it.users.show', $user->user_id))->assertOk()->assertSee('Active case assignments');

        // Changing to a public account removes the staff row.
        $this->actingAs($it)->patch(route('it.users.update', $user->user_id), [
            'full_name' => 'Test Officer', 'email' => $email, 'ic_number' => $ic, 'role_id' => User::ROLE_PUBLIC,
        ])->assertSessionHasNoErrors();
        $this->assertFalse(DB::connection('users')->table('STAFF')->where('user_id', $user->user_id)->exists());
    }

    public function test_suspended_user_is_signed_out_on_next_click(): void
    {
        $it = $this->it();
        $public = User::where('email', 'tan.meiling@example.com')->firstOrFail();

        $this->actingAs($public)->get(route('reports.mine'))->assertOk();

        // A suspension needs a reason, which goes into the audit trail.
        $this->actingAs($it)->post(route('it.users.status', $public->user_id), ['account_status' => 'Suspended'])
            ->assertSessionHasErrors('reason', null, 'suspend');
        $this->actingAs($it)->post(route('it.users.status', $public->user_id), ['account_status' => 'Suspended', 'reason' => 'Test: repeated false reports'])
            ->assertSessionHas('success');
        $this->assertTrue(DB::connection('users')->table('AUDIT_LOG')->where('action', 'Suspend account')
            ->where('record_id', $public->user_id)->where('details', 'Test: repeated false reports')->exists());
        $this->actingAs($public->fresh())->get(route('reports.mine'))->assertRedirect(route('login'));

        $this->actingAs($it)->post(route('it.users.status', $public->user_id), ['account_status' => 'Active'])->assertSessionHas('success');
        $this->assertSame('Active', $public->fresh()->account_status);
    }

    public function test_password_reset_and_email_must_be_unique(): void
    {
        $it = $this->it();
        $target = User::where('email', 'lim.weijie@example.com')->firstOrFail();

        $this->actingAs($it)->post(route('it.users.password', $target->user_id), ['password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password', null, 'password');
        $this->actingAs($it)->post(route('it.users.password', $target->user_id), ['password' => 'NewPass#2026', 'password_confirmation' => 'NewPass#2026'])
            ->assertSessionHas('success');
        $this->assertTrue(Hash::check('NewPass#2026', $target->fresh()->password));
        $target->forceFill(['password' => 'RoadSafe#2026'])->save();

        $this->actingAs($it)->patch(route('it.users.update', $target->user_id), [
            'full_name' => $target->full_name, 'email' => 'aiman.police@example.com', 'ic_number' => $target->ic_number, 'role_id' => User::ROLE_PUBLIC,
        ])->assertSessionHasErrors('email');
    }

    public function test_it_officer_cannot_lock_themselves_out(): void
    {
        $it = $this->it();

        $this->actingAs($it)->post(route('it.users.status', $it->user_id), ['account_status' => 'Suspended', 'reason' => 'Test'])->assertSessionHas('error');
        $this->actingAs($it)->patch(route('it.users.update', $it->user_id), [
            'full_name' => $it->full_name, 'email' => $it->email, 'ic_number' => $it->ic_number, 'role_id' => User::ROLE_POLICE,
            'job_title' => 'IT Officer', 'organization_id' => 'ORG0003',
        ])->assertSessionHasErrors('role_id');
        $this->assertSame(User::ROLE_IT, $it->fresh()->role_id);
    }

    public function test_list_filters(): void
    {
        $it = $this->it();
        $this->actingAs($it)->get(route('it.users', ['status' => 'Suspended']))->assertOk()->assertSee('Kavitha Salleh')->assertDontSee('Aiman Rashid');
        $this->actingAs($it)->get(route('it.users.show', 'USR9999'))->assertNotFound();
        $this->actingAs(User::where('email', 'aiman.police@example.com')->firstOrFail())->get(route('it.users.create'))->assertForbidden();
    }
}

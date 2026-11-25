<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Every role reaches its own pages and is kept out of the others.
 * Needs the five connections in .env to point at databases loaded with database/ scripts.
 */
class PortalPagesTest extends TestCase
{
    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get(route('police.dashboard'))->assertRedirect(route('login'));
        $this->get(route('reports.create'))->assertRedirect(route('login'));
    }

    public function test_sign_in_and_sign_up_share_one_page(): void
    {
        foreach ([route('login'), route('register')] as $url) {
            $this->get($url)->assertOk()->assertSee('data-auth-panel="login"', false)->assertSee('data-auth-panel="register"', false)
                ->assertSee('placeholder="012-3456789"', false)->assertSee('maxlength="16"', false)
                ->assertSee('At least 8 characters')->assertSee('One special character')
                ->assertDontSee('Keep me signed in')->assertDontSee('accounts are set up by');
        }
        $this->assertMatchesRegularExpression('/data-auth-panel="login"\s+hidden/', $this->get(route('register'))->getContent());
    }

    public function test_sign_up_uses_the_ic_number_as_user_id(): void
    {
        // A fresh, valid IC each run (born 1 Jan 1990, Melaka) so the test can run again.
        $n = random_int(1000, 9999);
        $ic = "900101-04-{$n}";
        $this->post(route('register'), [
            'full_name' => 'Test Pengguna', 'ic_number' => "90010104{$n}", 'email' => "test{$n}.".uniqid().'@gmail.com',
            'phone_number' => '0123456789', 'password' => 'RoadSafe#2026', 'password_confirmation' => 'RoadSafe#2026',
        ])->assertRedirect(route('reports.create'));

        $user = User::find($ic);
        $this->assertNotNull($user);
        $this->assertSame('012-3456789', $user->phone_number);
        // No email confirmation step: the new account can report straight away, and sign in with its IC.
        $this->actingAs($user)->get(route('reports.create'))->assertOk();
        auth()->logout();
        $this->post(route('login'), ['login' => $ic, 'password' => 'RoadSafe#2026'])->assertRedirect(route('reports.dashboard'));
    }

    public function test_sign_up_rules(): void
    {
        $n = random_int(1000, 9999);
        $form = ['full_name' => 'Test Pengguna', 'ic_number' => "90010204{$n}", 'email' => "rules{$n}.".uniqid().'@gmail.com',
            'password' => 'RoadSafe2026', 'password_confirmation' => 'RoadSafe2026'];
        // No special character: refused, like the checklist says.
        $this->post(route('register'), $form + ['phone_number' => '0123456789'])->assertSessionHasErrors('password');
        // Up to 15 digits are accepted; 16 are not.
        $this->post(route('register'), $form + ['phone_number' => '0123456789012345'])->assertSessionHasErrors('phone_number');
        $form['password'] = $form['password_confirmation'] = 'RoadSafe#2026';
        $this->post(route('register'), $form + ['phone_number' => '012345678901234'])->assertSessionHasNoErrors();
        $this->assertSame('012-345678901234', User::find("900102-04-{$n}")->phone_number);
    }

    public function test_sign_in_ignores_a_page_the_role_cannot_open(): void
    {
        // A guest clicks "Report an accident", is sent to sign in, then signs in as police.
        $this->get(route('reports.create'))->assertRedirect(route('login'));
        $this->post(route('login'), ['login' => 'aiman.police@example.com', 'password' => 'RoadSafe#2026'])
            ->assertRedirect(route('police.dashboard'));
    }

    public function test_sign_in_returns_to_an_allowed_page(): void
    {
        $this->get(route('police.cases.index'));
        $this->post(route('login'), ['login' => 'aiman.police@example.com', 'password' => 'RoadSafe#2026'])
            ->assertRedirect(route('police.cases.index'));
    }

    public function test_police_pages(): void
    {
        $police = $this->user('aiman.police@example.com');

        // The dashboard carries the hotspot map (with patrols) and the accidents-by-type chart; the queue lives under Accident reports.
        $this->actingAs($police)->get(route('police.dashboard'))->assertOk()->assertSee('Accidents by type')->assertSee('Planned patrol')
            ->assertSee('Full map')->assertDontSee('Waiting for verification')->assertDontSee('sent today');
        $this->actingAs($police)->get(route('police.reports.index', ['status' => 'All', 'q' => 'RPT0001']))->assertOk()->assertSee('RPT0001');
        $this->actingAs($police)->get(route('police.reports.show', 'RPT0001'))->assertOk()->assertSee('Outcome');
        $this->actingAs($police)->get(route('police.reports.show', 'RPT9999'))->assertNotFound();
        $this->actingAs($police)->get(route('it.audit'))->assertForbidden();
    }

    public function test_inspector_dashboard(): void
    {
        $inspector = $this->user('kumaran.inspector@example.com');

        // Inspectors plan inspections, not patrols, so their map shows scheduled inspections instead.
        $this->actingAs($inspector)->get(route('inspector.dashboard'))->assertOk()->assertSee('Critical hazards')->assertSee('Open hazards by type')
            ->assertSee('Scheduled inspection')->assertDontSee('Planned patrol')->assertDontSee('Requests from traffic police');
        $this->actingAs($inspector)->get(route('police.dashboard'))->assertForbidden();
    }


    public function test_public_user_sees_own_reports_only(): void
    {
        $public = $this->user('deepa.m@example.com');

        $this->actingAs($public)->get(route('reports.dashboard'))->assertOk()->assertSee('What happens to your report')->assertSee('Reports across Melaka')
            ->assertSee('Accident hotspots')->assertSee('hotspot-data', false)->assertDontSee('999');
        // New report sits on My reports, not in the sidebar; a signed-in visit to the home page goes to the dashboard.
        $this->actingAs($public)->get(route('home'))->assertRedirect(route('reports.dashboard'));
        $mine = DB::connection('reports')->table('ACCIDENT_REPORT')->where('user_id', $public->user_id)->value('report_id');
        $this->actingAs($public)->get(route('reports.mine'))->assertOk()->assertSee('My reports')->assertSee($mine)->assertSee('New report');
        // A report opens read-only: no form on the page that changes it.
        $this->actingAs($public)->get(route('reports.show', $mine))->assertOk()->assertSee('Progress')->assertDontSee('method="POST" action="'.route('reports.store'), false);
        $other = DB::connection('reports')->table('ACCIDENT_REPORT')->where('user_id', '<>', $public->user_id)->value('report_id');
        $this->actingAs($public)->get(route('reports.show', $other))->assertNotFound();
        $this->actingAs($public)->get(route('reports.create'))->assertOk()->assertSee('Pin the exact spot');
        $this->actingAs($public)->get(route('police.reports.index'))->assertForbidden();
        // The home page is one screen: the dashboard sections moved out of it.
        auth()->logout();
        $this->get(route('home'))->assertOk()->assertDontSee('Reports across Melaka')->assertDontSee('What happens to your report')->assertDontSee('999');
    }
}

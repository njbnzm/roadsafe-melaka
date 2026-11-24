<?php

namespace Tests\Feature;

use App\Models\User;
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
                ->assertSee('placeholder="012-3456789"', false)->assertDontSee('characters');
        }
        $this->assertMatchesRegularExpression('/data-auth-tab="register"\s+aria-current="page"/', $this->get(route('register'))->getContent());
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

        $this->actingAs($police)->get(route('police.dashboard'))->assertOk()->assertSee('Waiting for verification');
        $this->actingAs($police)->get(route('police.reports.index', ['status' => 'All', 'q' => 'RPT0001']))->assertOk()->assertSee('RPT0001');
        $this->actingAs($police)->get(route('police.reports.show', 'RPT0001'))->assertOk()->assertSee('Outcome');
        $this->actingAs($police)->get(route('police.reports.show', 'RPT9999'))->assertNotFound();
        $this->actingAs($police)->get(route('it.audit'))->assertForbidden();
    }

    public function test_inspector_dashboard(): void
    {
        $inspector = $this->user('kumaran.inspector@example.com');

        $this->actingAs($inspector)->get(route('inspector.dashboard'))->assertOk()->assertSee('Inspections today and coming up');
        $this->actingAs($inspector)->get(route('police.dashboard'))->assertForbidden();
    }


    public function test_public_user_sees_own_reports_only(): void
    {
        $public = $this->user('deepa.m@example.com');

        $this->actingAs($public)->get(route('reports.mine'))->assertOk()->assertSee('My reports');
        $this->actingAs($public)->get(route('reports.create'))->assertOk()->assertSee('Pin the exact spot');
        $this->actingAs($public)->get(route('police.reports.index'))->assertForbidden();
    }
}

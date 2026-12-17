<?php

namespace Tests\Feature;

use App\Models\Invitation;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SaasFoundationTest extends TestCase
{
    use RefreshDatabase;

    private function register(array $over = []): array
    {
        return $this->postJson('/auth/register', $over + [
            'company_name' => 'Sri Builders', 'name' => 'Ravi', 'email' => 'ravi@example.com',
            'phone' => '9876543210', 'country' => 'IN', 'password' => 'secret123',
        ])->assertCreated()->json();
    }

    public function test_owner_signs_up_into_a_14_day_trial(): void
    {
        $res = $this->register();
        $this->assertSame('owner', $res['user']['role']);
        $this->assertSame('trial', $res['organisation']['status']);
        $this->assertSame('INR', $res['organisation']['currency']);
        $this->assertSame(10, $res['organisation']['user_limit']);
        $this->assertContains('manage_team', $res['permissions']);
        $this->withToken($res['token'])->getJson('/me')->assertOk()->assertJsonPath('user.email', 'ravi@example.com');
    }

    public function test_login_and_wrong_password(): void
    {
        $this->register();
        $this->postJson('/auth/login', ['email' => 'ravi@example.com', 'password' => 'nope'])->assertStatus(422);
        $this->postJson('/auth/login', ['email' => 'RAVI@example.com', 'password' => 'secret123'])->assertOk()->assertJsonStructure(['token']);
    }

    public function test_invite_accept_and_role_permissions(): void
    {
        $owner = $this->register();
        $inv = $this->withToken($owner['token'])->postJson('/team/invitations', ['email' => 'eng@example.com', 'role' => 'site_engineer'])
            ->assertCreated()->json();
        $token = Invitation::find($inv['id'])->token;
        $this->assertStringContainsString($token, $inv['link']);

        $this->getJson("/invitations/$token")->assertOk()->assertJsonPath('company', 'Sri Builders');
        $eng = $this->postJson("/invitations/$token/accept", ['name' => 'Kumar', 'password' => 'secret123'])->assertCreated()->json();
        $this->assertSame('site_engineer', $eng['user']['role']);
        $this->assertSame($owner['organisation']['id'], $eng['organisation']['id']);
        $this->getJson("/invitations/$token")->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->withToken($eng['token'])->postJson('/team/invitations', ['email' => 'x@example.com', 'role' => 'viewer'])->assertForbidden();
    }

    public function test_companies_cannot_see_each_other(): void
    {
        $a = $this->register();
        $b = $this->register(['email' => 'b@example.com', 'company_name' => 'Other']);
        $this->withToken($a['token'])->postJson('/team/invitations', ['email' => 'a-eng@example.com', 'role' => 'viewer'])->assertCreated();
        $this->app['auth']->forgetGuards();
        $team = $this->withToken($b['token'])->getJson('/team')->assertOk()->json();
        $this->assertCount(1, $team['users']);
        $this->assertCount(0, $team['invitations']);
    }

    public function test_user_limit_is_enforced(): void
    {
        $owner = $this->register();
        for ($i = 1; $i <= 9; $i++) {
            $this->withToken($owner['token'])->postJson('/team/invitations', ['email' => "u$i@example.com", 'role' => 'viewer'])->assertCreated();
        }
        $this->withToken($owner['token'])->postJson('/team/invitations', ['email' => 'u10@example.com', 'role' => 'viewer'])
            ->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_trial_expiry_goes_read_only_then_locked(): void
    {
        $owner = $this->register();
        $org = Organisation::first();

        $this->travelTo($org->trial_ends_at->copy()->addDay());
        $this->withToken($owner['token'])->getJson('/team')->assertOk();
        $this->withToken($owner['token'])->getJson('/me')->assertJsonPath('organisation.status', 'trial_expired');
        $this->withToken($owner['token'])->postJson('/team/invitations', ['email' => 'late@example.com', 'role' => 'viewer'])
            ->assertStatus(402)->assertJsonPath('code', 'read_only');

        $this->travelTo($org->trial_ends_at->copy()->addDays(8));
        $this->withToken($owner['token'])->getJson('/team')->assertStatus(402)->assertJsonPath('code', 'org_locked');
        $this->withToken($owner['token'])->getJson('/billing')->assertOk();
        $this->withToken($owner['token'])->getJson('/me')->assertJsonPath('organisation.status', 'locked');
    }

    public function test_super_admin_extends_trial_and_marks_paid(): void
    {
        config(['mrarch.superadmin_emails' => ['boss@example.com']]);
        $owner = $this->register();
        $admin = User::create(['name' => 'Boss', 'email' => 'boss@example.com', 'password' => 'secret123', 'role' => 'viewer']);
        $org = Organisation::first();

        $this->withToken($owner['token'])->getJson('/admin/organisations')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $adminToken = $admin->createToken('t')->plainTextToken;
        $this->withToken($adminToken)->getJson('/admin/organisations')->assertOk()->assertJsonCount(1);

        $this->travelTo($org->trial_ends_at->copy()->addDays(10));
        $this->withToken($adminToken)->postJson("/admin/organisations/{$org->id}/extend-trial", ['days' => 7])
            ->assertOk()->assertJsonPath('status', 'trial');
        $this->withToken($adminToken)->postJson("/admin/organisations/{$org->id}/mark-paid", ['plan' => 'starter', 'billing_cycle' => 'monthly'])
            ->assertOk()->assertJsonPath('status', 'active')->assertJsonPath('user_limit', 5);
    }

    public function test_deploy_migrate_endpoint_needs_key(): void
    {
        config(['mrarch.deploy_key' => 'k1']);
        $this->post('/system/migrate')->assertNotFound();
        $this->post('/system/migrate', [], ['X-Deploy-Key' => 'k1'])->assertOk();
    }
}

<?php

namespace Tests\Feature;

use App\Models\Organisation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_company_is_filled_with_sample_data_and_cleaned_up(): void
    {
        $res = $this->postJson('/auth/demo')->assertCreated()->json();
        $this->assertTrue($res['organisation']['is_demo']);
        $this->assertSame('owner', $res['user']['role']);
        $t = $res['token'];

        $projects = $this->withToken($t)->getJson('/projects')->assertOk()->json();
        $this->assertCount(3, $projects);
        $villa = collect($projects)->firstWhere('code', 'AN-01');
        $boq = $this->withToken($t)->getJson("/projects/{$villa['id']}/boq")->json();
        $this->assertCount(12, $boq['items']);
        $this->assertGreaterThan(0, $boq['executed_amount']);
        $this->assertGreaterThan(10, count($this->withToken($t)->getJson('/reports')->json()));
        $this->assertSame(2, $this->withToken($t)->getJson('/dashboard')->json('projects'));

        // See the app as the site engineer.
        $eng = collect($this->withToken($t)->getJson('/team')->json('users'))->firstWhere('role', 'site_engineer');
        $this->app['auth']->forgetGuards();
        $sw = $this->withToken($t)->postJson('/auth/demo/switch', ['user_id' => $eng['id']])->assertOk()->json();
        $this->assertSame('site_engineer', $sw['user']['role']);
        $this->app['auth']->forgetGuards();
        $this->withToken($sw['token'])->getJson("/projects/{$villa['id']}/boq")->assertJsonPath('with_rates', false);

        // A real company cannot use the switch, and old demos are removed.
        $real = $this->postJson('/auth/register', ['company_name' => 'R', 'name' => 'R', 'email' => 'r@example.com', 'phone' => '1', 'country' => 'IN', 'password' => 'secret123'])->json('token');
        $this->app['auth']->forgetGuards();
        $this->withToken($real)->postJson('/auth/demo/switch', ['user_id' => $eng['id']])->assertNotFound();
        $this->travel(3)->days();
        $this->postJson('/auth/demo')->assertCreated();
        $this->assertSame(1, Organisation::where('is_demo', true)->count());
        $this->assertSame(1, Organisation::where('is_demo', false)->count());
    }
}

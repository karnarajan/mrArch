<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ModulesTest extends TestCase
{
    use RefreshDatabase;

    private function owner(string $email = 'r@example.com'): string
    {
        return $this->postJson('/auth/register', [
            'company_name' => 'Ramesh Constructions', 'name' => 'Ramesh', 'email' => $email,
            'phone' => '1', 'country' => 'IN', 'password' => 'secret123',
        ])->json('token');
    }

    private function as(string $token)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_modules_start_off_and_the_owner_switches_them_on(): void
    {
        $t = $this->owner();
        $cat = $this->as($t)->getJson('/modules')->assertOk()->json();
        $this->assertTrue($cat['can_manage']);
        $this->assertCount(10, $cat['modules']);
        $this->assertFalse(collect($cat['modules'])->firstWhere('key', 'labour')['enabled']);
        $this->assertNotEmpty($cat['planned']);

        $this->as($t)->getJson('/m/labour/worker')->assertForbidden()->assertJsonPath('code', 'module_off');
        $this->as($t)->putJson('/modules/labour', ['enabled' => true])->assertOk();
        $this->as($t)->getJson('/m/labour/worker')->assertOk();
        $this->assertContains('labour', $this->as($t)->getJson('/me')->json('organisation.modules'));

        // Only owners and admins can switch modules.
        User::where('email', 'r@example.com')->update(['role' => 'site_engineer']);
        $this->as($t)->putJson('/modules/expenses', ['enabled' => true])->assertForbidden();
    }

    public function test_attendance_gives_wage_cost_and_refs_are_checked(): void
    {
        $t = $this->owner();
        $this->as($t)->putJson('/modules/labour', ['enabled' => true]);
        $p = $this->as($t)->postJson('/projects', ['name' => 'Trichy Residence', 'status' => 'active'])->json('id');

        $w = $this->as($t)->postJson('/m/labour/worker', ['name' => 'Selvam', 'trade' => 'Mason', 'daily_wage' => 900])->assertCreated()->json('id');
        $this->as($t)->postJson('/m/labour/attendance', ['project_id' => $p, 'date' => now()->toDateString(), 'worker' => $w, 'status' => 'Present', 'ot_hours' => 2])
            ->assertCreated()->assertJsonPath('title', 'Selvam')->assertJsonPath('display.worker', 'Selvam');
        $this->as($t)->postJson('/m/labour/attendance', ['project_id' => $p, 'date' => now()->toDateString(), 'worker' => $w, 'status' => 'Maybe'])
            ->assertJsonValidationErrors('status');

        $sum = $this->as($t)->getJson("/modules/labour/summary?project_id=$p")->assertOk()->json();
        $cards = collect($sum['cards'])->keyBy('label');
        $this->assertEquals(1, $cards['Present today']['value']);
        $this->assertEquals(1125, $cards['Wage cost this month']['value']); // 900 + 2h × 900/8

        // A worker in use cannot be deleted.
        $this->as($t)->deleteJson("/records/$w")->assertUnprocessable();

        // Another company cannot point at this company's worker.
        $other = $this->owner('other@example.com');
        $this->as($other)->putJson('/modules/labour', ['enabled' => true]);
        $p2 = $this->as($other)->postJson('/projects', ['name' => 'Other site', 'status' => 'active'])->json('id');
        $this->as($other)->postJson('/m/labour/attendance', ['project_id' => $p2, 'date' => now()->toDateString(), 'worker' => $w, 'status' => 'Present'])
            ->assertJsonValidationErrors('worker');
        $this->assertSame([], $this->as($other)->getJson('/m/labour/worker')->json('records'));
    }

    public function test_stock_balance_and_low_stock(): void
    {
        $t = $this->owner();
        $this->as($t)->putJson('/modules/materials', ['enabled' => true]);
        $p = $this->as($t)->postJson('/projects', ['name' => 'Site', 'status' => 'active'])->json('id');
        $m = $this->as($t)->postJson('/m/materials/material', ['name' => 'Cement OPC 53', 'unit' => 'bag', 'min_stock' => 50, 'rate' => 400])->json('id');
        foreach ([['Received', 100], ['Issued', 70]] as [$dir, $qty]) {
            $this->as($t)->postJson('/m/materials/stock_move', ['project_id' => $p, 'date' => now()->toDateString(), 'material' => $m, 'direction' => $dir, 'qty' => $qty])->assertCreated();
        }
        $sum = $this->as($t)->getJson('/modules/materials/summary')->json();
        $this->assertEquals(30, $sum['tables'][0]['rows'][0][5]);
        $this->assertSame('Low', $sum['tables'][0]['rows'][0][6]);
        $this->assertEquals(1, collect($sum['cards'])->firstWhere('label', 'Below reorder level')['value']);
    }

    public function test_expense_with_bill_photo_and_approval(): void
    {
        Storage::fake();
        $t = $this->owner();
        $this->as($t)->putJson('/modules/expenses', ['enabled' => true]);
        $p = $this->as($t)->postJson('/projects', ['name' => 'Site', 'status' => 'active'])->json('id');
        $e = $this->as($t)->post('/m/expenses/expense', [
            'project_id' => $p, 'date' => now()->toDateString(), 'category' => 'Fuel', 'description' => 'Diesel for mixer',
            'amount' => 2500, 'bill' => UploadedFile::fake()->image('bill.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('status', 'Pending')->assertJsonPath('display.bill', 'bill.jpg')->json('id');

        $url = $this->as($t)->getJson("/records/$e/files/bill/link")->assertOk()->json('url');
        $this->get($url)->assertOk();

        $this->as($t)->patchJson("/records/$e/status", ['status' => 'Approved'])->assertOk()->assertJsonPath('status', 'Approved');
        $this->as($t)->patchJson("/records/$e/status", ['status' => 'Lost'])->assertJsonValidationErrors('status');

        // Edit keeps the bill when no new file is sent.
        $this->as($t)->post("/m/expenses/expense/$e", ['amount' => 2600, 'description' => 'Diesel', 'date' => now()->toDateString(), 'category' => 'Fuel'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('display.bill', 'bill.jpg')->assertJsonPath('amount', '2600.00');
    }

    public function test_client_billing_outstanding(): void
    {
        $t = $this->owner();
        $this->as($t)->putJson('/modules/client_billing', ['enabled' => true]);
        $p = $this->as($t)->postJson('/projects', ['name' => 'Site', 'status' => 'active'])->json('id');
        $b = $this->as($t)->postJson('/m/client_billing/client_bill', ['project_id' => $p, 'bill_no' => 'RA-1', 'date' => now()->toDateString(), 'amount' => 100000, 'tax_pct' => 18, 'retention_pct' => 5])->json('id');
        $this->as($t)->patchJson("/records/$b/status", ['status' => 'Sent']);
        $this->as($t)->postJson('/m/client_billing/payment', ['project_id' => $p, 'date' => now()->toDateString(), 'amount' => 50000, 'against' => $b])->assertCreated();
        $cards = collect($this->as($t)->getJson('/modules/client_billing/summary')->json('cards'))->keyBy('label');
        $this->assertEquals(113000, $cards['Billed (net of retention)']['value']);
        $this->assertEquals(63000, $cards['Outstanding']['value']);
    }

    public function test_demo_company_has_every_module_with_data(): void
    {
        Storage::fake();
        $t = $this->postJson('/auth/demo')->assertCreated()->json('token');
        $plan = collect($this->as($t)->getJson('/m/documents/document')->json('records'))->firstWhere('title', 'Ground floor plan');
        $this->get($this->as($t)->getJson("/records/{$plan['id']}/files/file/link")->json('url'))->assertOk();
        $this->assertNotEmpty(collect($this->as($t)->getJson('/m/expenses/expense')->json('records'))->whereNotNull('display.bill'));
        $cat = $this->as($t)->getJson('/modules')->json();
        $this->assertTrue(collect($cat['modules'])->every(fn ($m) => $m['enabled']));
        foreach ($cat['modules'] as $m) {
            foreach ($m['types'] as $type) {
                $this->assertNotEmpty($this->as($t)->getJson("/m/{$m['key']}/{$type['key']}")->json('records'), "{$m['key']}.{$type['key']} has no demo data");
            }
            $this->as($t)->getJson("/modules/{$m['key']}/summary")->assertOk();
        }
    }
}

<?php

namespace Tests\Feature;

use App\Models\Invitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SiteWorkTest extends TestCase
{
    use RefreshDatabase;

    private function owner(string $email = 'o@example.com'): string
    {
        return $this->postJson('/auth/register', [
            'company_name' => 'Co '.$email, 'name' => 'Owner', 'email' => $email,
            'phone' => '1', 'country' => 'IN', 'password' => 'secret123',
        ])->json('token');
    }

    private function member(string $ownerToken, string $role, string $email): string
    {
        $id = $this->withToken($ownerToken)->postJson('/team/invitations', ['email' => $email, 'role' => $role])->json('id');
        $this->app['auth']->forgetGuards();

        return $this->postJson('/invitations/'.Invitation::find($id)->token.'/accept', ['name' => $role, 'password' => 'secret123'])->json('token');
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_sites_dpr_photos_boq_and_progress(): void
    {
        Storage::fake('local');
        $owner = $this->owner();
        $eng = $this->member($owner, 'site_engineer', 'eng@example.com');
        $viewer = $this->member($owner, 'viewer', 'v@example.com');

        $project = $this->as($owner)->postJson('/projects', ['name' => 'Anna Nagar Villa', 'status' => 'active', 'contract_value' => 5000000])
            ->assertCreated()->json('id');
        $this->as($eng)->postJson('/projects', ['name' => 'X', 'status' => 'active'])->assertForbidden();

        // BOQ by CSV, with Indian number formatting and a BOM.
        $csv = "\xEF\xBB\xBFS.No,Section,Description,Unit,Qty,Rate\n1.1,Earthwork,Excavation for footing,cum,120,\"450\"\n2.1,Concrete,PCC 1:4:8,cum,\"1,200.5\",\"5,600\"\n";
        $this->as($owner)->post("/projects/$project/boq/import", ['file' => UploadedFile::fake()->createWithContent('boq.csv', $csv), 'mode' => 'append'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('imported', 2);
        $boq = $this->as($owner)->getJson("/projects/$project/boq")->assertOk()->json();
        $this->assertCount(2, $boq['items']);
        $this->assertEquals(120 * 450 + 1200.5 * 5600, $boq['total_amount']);
        $this->assertCount(2, $boq['sections']);
        $this->as($eng)->getJson("/projects/$project/boq")->assertOk()->assertJsonMissingPath('items.0.rate')->assertJsonPath('with_rates', false);
        $exc = $boq['items'][0]['id'];

        // Engineer writes a DPR with labour and BOQ progress, adds a photo, submits.
        $r = $this->as($eng)->postJson('/reports', [
            'project_id' => $project, 'report_date' => today()->toDateString(), 'weather' => 'sunny',
            'work_done' => 'Excavation grid A-C', 'labour' => [['trade' => 'Mason', 'count' => 4], ['trade' => 'Helper', 'count' => 6]],
            'progress' => [['boq_item_id' => $exc, 'quantity' => 30]],
        ])->assertCreated()->json();
        $this->assertSame(10, $r['labour_total']);
        $this->as($eng)->postJson('/reports', ['project_id' => $project, 'report_date' => today()->toDateString()])->assertStatus(422);
        $this->as($viewer)->postJson('/reports', ['project_id' => $project, 'report_date' => today()->subDay()->toDateString()])->assertForbidden();

        $photo = $this->as($eng)->post("/reports/{$r['id']}/photos", ['photo' => UploadedFile::fake()->image('site.jpg'), 'caption' => 'Grid A'], ['Accept' => 'application/json'])
            ->assertCreated()->json();
        $this->get($photo['url'])->assertOk();
        $this->get(preg_replace('/signature=\w+/', 'signature=bad', $photo['url']))->assertForbidden();

        // Drafts do not count towards BOQ progress; submitted ones do.
        $this->assertEquals(0, $this->as($owner)->getJson("/projects/$project/boq")->json('items.0.executed_qty'));
        $this->as($eng)->postJson("/reports/{$r['id']}/submit")->assertOk()->assertJsonPath('status', 'submitted');
        $this->as($eng)->putJson("/reports/{$r['id']}", ['work_done' => 'changed'])->assertStatus(422);
        $this->as($eng)->postJson("/reports/{$r['id']}/review", ['action' => 'approve'])->assertForbidden();
        $b = $this->as($owner)->getJson("/projects/$project/boq")->json();
        $this->assertEquals(30, $b['items'][0]['executed_qty']);
        $this->assertEquals(25.0, $b['items'][0]['percent']);

        $this->as($owner)->postJson("/reports/{$r['id']}/review", ['action' => 'return'])->assertStatus(422);
        $this->as($owner)->postJson("/reports/{$r['id']}/review", ['action' => 'approve'])->assertOk()->assertJsonPath('status', 'approved');
        $this->as($owner)->deleteJson("/boq/$exc")->assertStatus(422);

        $d = $this->as($owner)->getJson('/dashboard')->assertOk()->json();
        $this->assertSame(1, $d['projects']);
        $this->assertSame(1, $d['reports_today']);

        // CSV export through a signed link.
        $url = $this->as($owner)->getJson("/projects/$project/boq/export-link")->json('url');
        $this->app['auth']->forgetGuards();
        $res = $this->withHeaders(['Authorization' => ''])->get($url)->assertOk();
        $this->assertStringContainsString('Excavation for footing', $res->getContent());
        $this->assertStringContainsString('Executed Qty', $res->getContent());
    }

    public function test_other_companies_cannot_reach_sites_or_reports(): void
    {
        $a = $this->owner('a@example.com');
        $b = $this->owner('b@example.com');
        $project = $this->as($a)->postJson('/projects', ['name' => 'Secret', 'status' => 'active'])->json('id');
        $report = $this->as($a)->postJson('/reports', ['project_id' => $project, 'report_date' => today()->toDateString()])->json('id');

        $this->as($b)->getJson("/projects/$project")->assertNotFound();
        $this->as($b)->getJson("/projects/$project/boq")->assertNotFound();
        $this->as($b)->getJson("/reports/$report")->assertNotFound();
        $this->as($b)->postJson('/reports', ['project_id' => $project, 'report_date' => today()->toDateString()])->assertNotFound();
        $this->assertCount(0, $this->as($b)->getJson('/projects')->json());
    }
}

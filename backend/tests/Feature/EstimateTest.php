<?php

namespace Tests\Feature;

use App\Services\XlsxReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class EstimateTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): string
    {
        return $this->postJson('/auth/register', [
            'company_name' => 'Ramesh Constructions', 'name' => 'Ramesh', 'email' => 'r@example.com',
            'phone' => '1', 'country' => 'IN', 'password' => 'secret123',
        ])->json('token');
    }

    private function importFixture(string $t, int $project): array
    {
        $file = new UploadedFile(base_path('tests/fixtures/boq-sample.xlsx'), 'Ramesh BOQ.xlsx', null, null, true);

        return $this->withToken($t)->post("/projects/$project/boq/import", ['file' => $file, 'mode' => 'append'], ['Accept' => 'application/json'])
            ->assertOk()->json();
    }

    public function test_excel_boq_import_finds_headings_sections_and_formula_quantities(): void
    {
        $t = $this->owner();
        $p = $this->withToken($t)->postJson('/projects', ['name' => 'Trichy Residence', 'status' => 'active'])->json('id');
        $res = $this->importFixture($t, $p);
        $this->assertSame(12, $res['imported']);
        $this->assertSame('Detailed', $res['sheet']);

        $items = collect($this->withToken($t)->getJson("/projects/$p/boq")->json('items'));
        $pcc = $items->firstWhere('item_no', '3');
        $this->assertEquals(7.2, $pcc['quantity']); // =12*0.6 in the sheet
        $this->assertSame('Concrete Works', $pcc['section']);
        $this->assertSame('kg', $items->firstWhere('item_no', '7')['unit']);
        $this->assertSame(['Earthwork', 'Concrete Works', 'Masonry & Finishes'], $items->pluck('section')->unique()->values()->all());
    }

    public function test_excel_reader_works_without_the_zip_extension(): void
    {
        XlsxReader::$withoutZipExtension = true;
        try {
            $sheets = (new XlsxReader(base_path('tests/fixtures/boq-sample.xlsx')))->sheets();
        } finally {
            XlsxReader::$withoutZipExtension = false;
        }
        $this->assertSame(['Abstract', 'Detailed'], array_keys($sheets));
    }

    public function test_bad_files_get_a_clear_message(): void
    {
        $t = $this->owner();
        $p = $this->withToken($t)->postJson('/projects', ['name' => 'X', 'status' => 'active'])->json('id');
        $this->withToken($t)->post("/projects/$p/boq/import", ['file' => UploadedFile::fake()->create('old.xls', 10), 'mode' => 'append'], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('errors.file.0', fn ($m) => str_contains($m, '.xlsx'));
        $this->withToken($t)->post("/projects/$p/boq/import", ['file' => UploadedFile::fake()->createWithContent('notes.csv', "hello,world\n1,2"), 'mode' => 'append'], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    public function test_estimate_splits_items_into_materials_and_labour(): void
    {
        $t = $this->owner();
        $p = $this->withToken($t)->postJson('/projects', ['name' => 'Trichy Residence', 'status' => 'active'])->json('id');
        $this->importFixture($t, $p);

        $est = $this->withToken($t)->getJson("/projects/$p/estimate")->assertOk()->json();
        $items = collect($est['items'])->keyBy('item_no');
        $this->assertSame('excavation_manual', $items['1']['analysis_key']);
        $this->assertSame('backfill', $items['2']['analysis_key']);
        $this->assertSame('pcc_148', $items['3']['analysis_key']);
        $this->assertSame('rcc_footing', $items['4']['analysis_key']);
        $this->assertSame('rcc_column', $items['5']['analysis_key']);
        $this->assertSame('rcc_slab', $items['6']['analysis_key']);
        $this->assertSame('steel', $items['7']['analysis_key']);
        $this->assertSame('brick_230', $items['8']['analysis_key']);
        $this->assertSame('plaster_12', $items['9']['analysis_key']);
        $this->assertSame('tiling', $items['10']['analysis_key']);
        $this->assertSame('painting', $items['11']['analysis_key']);
        $this->assertNull($items['12']['analysis_key']); // electrical lump sum

        // Steel in kg against an analysis per MT: 6200 kg -> 6.51 t of bars incl. wastage.
        $steel = collect($items['7']['resources'])->firstWhere('key', 'steel');
        $this->assertEqualsWithDelta(6510, $steel['qty'], 0.01);
        // M25 uses 8.5 bags per cum: 22 cum of footings -> 187 bags.
        $this->assertEqualsWithDelta(187, collect($items['4']['resources'])->firstWhere('key', 'cement')['qty'], 0.01);

        $this->assertSame(11, $est['totals']['analysed']);
        $this->assertSame(1, $est['totals']['not_analysed']);
        $this->assertGreaterThan(0, $est['totals']['material']);
        $this->assertGreaterThan(0, $est['totals']['labour']);
        $this->assertEqualsWithDelta($est['totals']['material'] + $est['totals']['labour'] + $est['totals']['equipment'], $est['totals']['total'], 0.05);
        $cement = collect($est['resources'])->firstWhere('key', 'cement');
        $this->assertSame('bag', $cement['unit']);
        $this->assertGreaterThan(500, $cement['qty']);

        // Changing a price changes the estimate; null puts the default back.
        $before = $est['totals']['material'];
        $this->withToken($t)->putJson('/rates', ['rates' => ['cement' => 500]])->assertOk();
        $after = $this->withToken($t)->getJson("/projects/$p/estimate")->json('totals.material');
        $this->assertEqualsWithDelta($before + $cement['qty'] * 100, $after, 1);
        $this->withToken($t)->putJson('/rates', ['rates' => ['cement' => null]])->assertOk()
            ->assertJsonPath('resources.0.rate', 400);

        // Choosing an analysis by hand, and switching one off.
        $id = $items['12']['id'];
        $this->withToken($t)->putJson("/boq/$id/analysis", ['analysis_key' => 'rcc_plain'])->assertOk()
            ->assertJsonPath('analysis_problem', 'This analysis is per cum, but the item is in ls.');
        $this->withToken($t)->putJson("/boq/{$items['1']['id']}/analysis", ['analysis_key' => 'excavation_machine'])->assertOk()
            ->assertJsonPath('analysis_key', 'excavation_machine');
        $this->withToken($t)->putJson("/boq/{$items['11']['id']}/analysis", ['analysis_key' => 'none'])->assertOk()
            ->assertJsonPath('analysis_key', null);

        // CSV export and the company-wide view.
        $url = $this->withToken($t)->getJson("/projects/$p/estimate/export-link")->json('url');
        $csv = $this->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('Cement (50 kg bag)', $csv);
        $this->assertStringContainsString('ITEM-WISE ESTIMATE', $csv);
        $this->withToken($t)->getJson('/estimate')->assertOk()->assertJsonPath('sites', 1);
    }

    public function test_site_engineers_see_quantities_but_not_costs(): void
    {
        $t = $this->owner();
        $p = $this->withToken($t)->postJson('/projects', ['name' => 'T', 'status' => 'active'])->json('id');
        $this->importFixture($t, $p);
        $inv = $this->withToken($t)->postJson('/team/invitations', ['email' => 'e@example.com', 'role' => 'site_engineer'])->json('id');
        $this->app['auth']->forgetGuards();
        $eng = $this->postJson('/invitations/'.\App\Models\Invitation::find($inv)->token.'/accept', ['name' => 'E', 'password' => 'secret123'])->json('token');
        $this->app['auth']->forgetGuards();

        $est = $this->withToken($eng)->getJson("/projects/$p/estimate")->assertOk()->json();
        $this->assertFalse($est['with_costs']);
        $this->assertArrayNotHasKey('total_cost', $est['items'][0]);
        $this->assertArrayNotHasKey('cost', $est['resources'][0]);
        $this->assertArrayHasKey('qty', $est['resources'][0]);
        $this->withToken($eng)->getJson('/rates')->assertForbidden();
        $this->withToken($eng)->putJson('/rates', ['rates' => ['cement' => 1]])->assertForbidden();
    }

    public function test_owner_can_load_sample_data_into_an_empty_company(): void
    {
        $t = $this->owner();
        $this->withToken($t)->postJson('/sample-data')->assertOk()->assertJsonPath('projects', 3);
        $this->assertGreaterThan(0, $this->withToken($t)->getJson('/estimate')->json('totals.total'));
        $this->withToken($t)->postJson('/sample-data')->assertStatus(422);
    }
}

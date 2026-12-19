<?php

namespace App\Http\Controllers;

use App\Models\BoqItem;
use App\Models\Project;
use App\Models\ResourceRate;
use App\Services\Estimator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class EstimateController extends Controller
{
    private function items(Project $project)
    {
        return BoqItem::withoutGlobalScopes()->where('project_id', $project->id)->orderBy('sort_order')->orderBy('id')->get();
    }

    public function show(Request $request, Project $project)
    {
        $est = (new Estimator($request->user()->organisation))->project($this->items($project), $request->user()->hasPermission('view_rates'));

        return response()->json(['project' => $project->toApi()] + $est);
    }

    /** Estimate across all open sites: total materials and labour the company needs. */
    public function company(Request $request)
    {
        $projects = Project::whereIn('status', ['planning', 'active', 'on_hold'])->pluck('id');
        $items = BoqItem::whereIn('project_id', $projects)->orderBy('project_id')->orderBy('sort_order')->get();
        $est = (new Estimator($request->user()->organisation))->project($items, $request->user()->hasPermission('view_rates'));
        unset($est['items']);

        return response()->json($est + ['sites' => $projects->count()]);
    }

    public function setAnalysis(Request $request, BoqItem $item)
    {
        $data = $request->validate([
            'analysis_key' => ['nullable', Rule::in(array_merge(['none'], array_keys(config('rate_analysis.templates'))))],
        ]);
        $item->update(['analysis_key' => $data['analysis_key'] ?? null]);

        return response()->json((new Estimator($request->user()->organisation))->item($item->fresh()));
    }

    public function rates(Request $request)
    {
        return response()->json(['currency' => $request->user()->organisation->currency, 'resources' => (new Estimator($request->user()->organisation))->priceList()]);
    }

    public function updateRates(Request $request)
    {
        $keys = array_keys(config('rate_analysis.resources'));
        $data = $request->validate([
            'rates' => ['required', 'array'],
            'rates.*' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
        ]);
        foreach ($data['rates'] as $key => $rate) {
            if (! in_array($key, $keys, true)) {
                continue;
            }
            if ($rate === null) {
                ResourceRate::where('resource_key', $key)->delete(); // back to the default
            } else {
                ResourceRate::updateOrCreate(['organisation_id' => $request->user()->organisation_id, 'resource_key' => $key], ['rate' => $rate]);
            }
        }

        return $this->rates($request);
    }

    public function exportLink(Request $request, Project $project)
    {
        return response()->json(['url' => URL::temporarySignedRoute('estimate.export', now()->addMinutes(10), [
            'project' => $project->id, 'costs' => $request->user()->hasPermission('view_rates') ? 1 : 0,
        ])]);
    }

    public function export(Request $request, int $project)
    {
        $project = Project::withoutGlobalScopes()->findOrFail($project);
        $costs = $request->boolean('costs');
        $est = (new Estimator($project->organisation))->project($this->items($project), $costs);
        $names = $est['resource_names'];

        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ["Estimate: {$project->name}", now()->format('d M Y')]);
        fputcsv($out, []);
        fputcsv($out, ['MATERIALS, LABOUR AND EQUIPMENT NEEDED']);
        fputcsv($out, $costs ? ['Type', 'Resource', 'Unit', 'Quantity', 'Rate', 'Cost'] : ['Type', 'Resource', 'Unit', 'Quantity']);
        foreach ($est['resources'] as $r) {
            fputcsv($out, $costs ? [ucfirst($r['type']), $r['name'], $r['unit'], $r['qty'], $r['rate'], $r['cost']] : [ucfirst($r['type']), $r['name'], $r['unit'], $r['qty']]);
        }
        if ($costs) {
            $t = $est['totals'];
            fputcsv($out, []);
            fputcsv($out, ['', 'Material cost', '', '', '', $t['material']]);
            fputcsv($out, ['', 'Labour cost', '', '', '', $t['labour']]);
            fputcsv($out, ['', 'Equipment cost', '', '', '', $t['equipment']]);
            fputcsv($out, ['', 'Estimated cost', '', '', '', $t['total']]);
            fputcsv($out, ['', 'BOQ value of these items', '', '', '', $t['boq_amount_analysed']]);
            fputcsv($out, ['', 'Margin %', '', '', '', $t['margin_pct']]);
        }
        fputcsv($out, []);
        fputcsv($out, ['ITEM-WISE ESTIMATE']);
        fputcsv($out, $costs
            ? ['Item No', 'Section', 'Description', 'Unit', 'Quantity', 'Analysis', 'Material', 'Labour', 'Equipment', 'Total cost', 'Cost per unit', 'BOQ rate', 'Margin %', 'Materials needed']
            : ['Item No', 'Section', 'Description', 'Unit', 'Quantity', 'Analysis', 'Materials needed']);
        foreach ($est['items'] as $i) {
            $needs = implode('; ', array_map(fn ($r) => $names[$r['key']]['name'].' '.round($r['qty'], 2).' '.$names[$r['key']]['unit'], $i['resources']));
            $analysis = $i['analysis_name'] ?? ($i['analysis_problem'] ?? 'Not estimated');
            fputcsv($out, $costs
                ? [$i['item_no'], $i['section'], $i['description'], $i['unit'], $i['quantity'], $analysis, $i['material_cost'], $i['labour_cost'], $i['equipment_cost'], $i['total_cost'], $i['cost_per_unit'], $i['rate'], $i['margin_pct'], $needs]
                : [$i['item_no'], $i['section'], $i['description'], $i['unit'], $i['quantity'], $analysis, $needs]);
        }
        rewind($out);

        return response(stream_get_contents($out), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.Str::slug($project->name).'-estimate-'.now()->format('Y-m-d').'.csv"',
        ]);
    }
}

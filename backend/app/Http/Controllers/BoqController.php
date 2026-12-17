<?php

namespace App\Http\Controllers;

use App\Models\BoqItem;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BoqController extends Controller
{
    public function index(Request $request, Project $project)
    {
        $withRates = $request->user()->hasPermission('view_rates');
        $items = BoqItem::where('project_id', $project->id)->select('boq_items.*')->withExecuted()
            ->orderBy('sort_order')->orderBy('id')->get();

        $rows = $items->map(fn ($i) => $i->toApi($withRates));
        $sections = $rows->groupBy(fn ($r) => $r['section'] ?: 'General')->map(fn ($g, $name) => [
            'name' => $name,
            'items' => $g->count(),
            'amount' => $withRates ? round($g->sum('amount'), 2) : null,
            'executed_amount' => $withRates ? round($g->sum('executed_amount'), 2) : null,
        ])->values();
        $total = $withRates ? round($rows->sum('amount'), 2) : null;
        $done = $withRates ? round($rows->sum('executed_amount'), 2) : null;

        return response()->json([
            'project' => $project->toApi(),
            'items' => $rows->values(),
            'sections' => $sections,
            'with_rates' => $withRates,
            'total_amount' => $total,
            'executed_amount' => $done,
            'percent' => $total ? round($done / $total * 100, 1) : null,
        ]);
    }

    public function store(Request $request, Project $project)
    {
        $data = $this->validated($request);
        $data['sort_order'] ??= (int) BoqItem::where('project_id', $project->id)->max('sort_order') + 1;
        $item = BoqItem::create($data + ['project_id' => $project->id]);

        return response()->json($item->toApi(), 201);
    }

    public function update(Request $request, BoqItem $item)
    {
        $item->update($this->validated($request));

        return response()->json(BoqItem::whereKey($item->id)->select('boq_items.*')->withExecuted()->first()->toApi());
    }

    public function destroy(BoqItem $item)
    {
        if ($item->progress()->exists()) {
            throw ValidationException::withMessages(['item' => 'Daily reports already record work on this item, so it cannot be deleted. Set its quantity to 0 instead.']);
        }
        $item->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * CSV with a header row. Recognised columns (any order, case-insensitive):
     * item no, section, description, unit, quantity, rate.
     */
    public function import(Request $request, Project $project)
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:5120'],
            'mode' => ['required', 'in:append,replace'],
        ]);
        $rows = $this->parseCsv(file_get_contents($data['file']->getRealPath()));
        if (! $rows) {
            throw ValidationException::withMessages(['file' => 'No BOQ rows found. The first row must be headings like: Item No, Section, Description, Unit, Quantity, Rate.']);
        }

        $count = DB::transaction(function () use ($project, $rows, $data) {
            if ($data['mode'] === 'replace') {
                if (BoqItem::where('project_id', $project->id)->whereHas('progress')->exists()) {
                    throw ValidationException::withMessages(['mode' => 'Daily reports already record work against this BOQ, so it cannot be replaced. Use "Add to BOQ" instead.']);
                }
                BoqItem::where('project_id', $project->id)->delete();
            }
            $order = (int) BoqItem::where('project_id', $project->id)->max('sort_order');
            foreach ($rows as $r) {
                BoqItem::create($r + ['project_id' => $project->id, 'sort_order' => ++$order]);
            }

            return count($rows);
        });

        return response()->json(['imported' => $count]);
    }

    /** A link that downloads the BOQ as CSV without a login header (for browsers). */
    public function exportLink(Request $request, Project $project)
    {
        return response()->json([
            'url' => URL::temporarySignedRoute('boq.export', now()->addMinutes(10), [
                'project' => $project->id,
                'rates' => $request->user()->hasPermission('view_rates') ? 1 : 0,
            ]),
        ]);
    }

    public function export(Request $request, int $project)
    {
        $project = Project::withoutGlobalScopes()->findOrFail($project);
        $withRates = $request->boolean('rates');
        $items = BoqItem::withoutGlobalScopes()->where('project_id', $project->id)->select('boq_items.*')->withExecuted()
            ->orderBy('sort_order')->orderBy('id')->get();

        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF"); // so Excel reads ₹ and Tamil text correctly
        $head = ['Item No', 'Section', 'Description', 'Unit', 'Quantity'];
        if ($withRates) {
            array_push($head, 'Rate', 'Amount');
        }
        array_push($head, 'Executed Qty', '% Done');
        if ($withRates) {
            $head[] = 'Executed Amount';
        }
        fputcsv($out, $head);
        foreach ($items as $i) {
            $a = $i->toApi($withRates);
            $row = [$a['item_no'], $a['section'], $a['description'], $a['unit'], $a['quantity']];
            if ($withRates) {
                array_push($row, $a['rate'], $a['amount']);
            }
            array_push($row, $a['executed_qty'], $a['percent']);
            if ($withRates) {
                $row[] = $a['executed_amount'];
            }
            fputcsv($out, $row);
        }
        rewind($out);
        $name = Str::slug($project->name ?: 'project').'-boq-'.now()->format('Y-m-d').'.csv';

        return response(stream_get_contents($out), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"$name\"",
        ]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'item_no' => ['nullable', 'string', 'max:40'],
            'section' => ['nullable', 'string', 'max:160'],
            'description' => ['required', 'string', 'max:5000'],
            'unit' => ['required', 'string', 'max:20'],
            'quantity' => ['required', 'numeric', 'min:0'],
            'rate' => ['nullable', 'numeric', 'min:0'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);
    }

    private function parseCsv(string $text): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        $lines = preg_split('/\r\n|\n|\r/', trim($text));
        $delim = substr_count($lines[0] ?? '', ';') > substr_count($lines[0] ?? '', ',') ? ';' : ',';
        $header = array_map(fn ($h) => preg_replace('/[^a-z]/', '', strtolower($h)), str_getcsv(array_shift($lines) ?? '', $delim));
        $aliases = [
            'item_no' => ['itemno', 'item', 'no', 'sno', 'slno', 'code'],
            'section' => ['section', 'group', 'head', 'category', 'trade'],
            'description' => ['description', 'desc', 'particulars', 'itemdescription', 'work'],
            'unit' => ['unit', 'uom', 'units'],
            'quantity' => ['quantity', 'qty', 'quantities'],
            'rate' => ['rate', 'unitrate', 'price', 'unitprice'],
        ];
        $col = [];
        foreach ($aliases as $field => $names) {
            foreach ($names as $n) {
                if (($idx = array_search($n, $header, true)) !== false) {
                    $col[$field] = $idx;
                    break;
                }
            }
        }
        if (! isset($col['description'], $col['unit'], $col['quantity'])) {
            throw ValidationException::withMessages(['file' => 'The CSV needs at least Description, Unit and Quantity columns.']);
        }
        $num = fn ($v) => (float) preg_replace('/[^0-9.\-]/', '', (string) $v);
        $rows = [];
        foreach ($lines as $n => $line) {
            if (trim($line) === '') {
                continue;
            }
            $c = str_getcsv($line, $delim);
            $desc = trim($c[$col['description']] ?? '');
            if ($desc === '') {
                continue;
            }
            $unit = trim($c[$col['unit']] ?? '');
            if ($unit === '') {
                throw ValidationException::withMessages(['file' => 'Row '.($n + 2).' has no unit.']);
            }
            $rows[] = [
                'item_no' => isset($col['item_no']) ? Str::limit(trim($c[$col['item_no']] ?? ''), 40, '') ?: null : null,
                'section' => isset($col['section']) ? (trim($c[$col['section']] ?? '') ?: null) : null,
                'description' => $desc,
                'unit' => Str::limit($unit, 20, ''),
                'quantity' => $num($c[$col['quantity']] ?? 0),
                'rate' => isset($col['rate']) ? $num($c[$col['rate']] ?? 0) : 0,
            ];
        }

        return $rows;
    }
}

<?php

namespace App\Services;

use App\Models\BoqItem;
use App\Models\Organisation;
use App\Models\ResourceRate;

/**
 * Breaks BOQ items into materials, labour and equipment using the rate-analysis library in
 * config/rate_analysis.php and the company's own prices.
 */
class Estimator
{
    private array $resources;

    private array $templates;

    /** @var array<string,float> */
    private array $prices = [];

    public function __construct(private Organisation $org)
    {
        $cfg = config('rate_analysis');
        $this->resources = $cfg['resources'];
        $this->templates = $cfg['templates'];
        $col = $org->currency === 'USD' ? 4 : 3;
        foreach ($this->resources as $key => $r) {
            $this->prices[$key] = (float) $r[$col];
        }
        foreach (ResourceRate::withoutGlobalScopes()->where('organisation_id', $org->id)->get() as $rr) {
            if (isset($this->prices[$rr->resource_key])) {
                $this->prices[$rr->resource_key] = (float) $rr->rate;
            }
        }
    }

    /** All resources with default and current price, for the rates screen. */
    public function priceList(): array
    {
        $col = $this->org->currency === 'USD' ? 4 : 3;

        return collect($this->resources)->map(fn ($r, $key) => [
            'key' => $key, 'name' => $r[0], 'unit' => $r[1], 'type' => $r[2],
            'default_rate' => (float) $r[$col], 'rate' => $this->prices[$key],
        ])->values()->all();
    }

    public function templateList(): array
    {
        return collect($this->templates)->map(fn ($t, $key) => ['key' => $key, 'name' => $t[0], 'unit' => $t[1]])->values()->all();
    }

    /** Which analysis fits a BOQ item, judged from its description and unit. */
    public function guess(BoqItem $item): ?string
    {
        $d = ' '.strtolower(preg_replace('/\s+/', ' ', $item->description)).' ';
        $has = fn (...$words) => collect($words)->contains(fn ($w) => str_contains($d, $w));

        $key = match (true) {
            $has('waterproof', 'water proof', 'crystalline', 'membrane') && ! $has('plaster') => 'waterproofing',
            $has('fill', 'backfill', 'back fill', 'refill') && ! $has('concrete') => 'backfill',
            $has('excavat', 'earthwork', 'earth work', 'digging', 'trench') => $has('machine', 'jcb', 'excavator', 'bulk', 'mechanical', 'poclain') ? 'excavation_machine' : 'excavation_manual',
            $has('pcc', 'plain cement concrete', 'lean concrete', '1:4:8', '1:3:6', '1:5:10', 'levelling course', 'leveling course') => $has('1:2:4', 'm15', 'm 15', 'm10', 'levelling', 'leveling') ? 'pcc_124' : 'pcc_148',
            $has('aac', 'siporex', 'aerocon', 'solid block', 'concrete block', 'block work', 'blockwork') => 'aac_block',
            $has('rcc', 'r.c.c', 'reinforced cement concrete', 'reinforced concrete', ' m20', ' m25', ' m30', ' m35', ' m 20', ' m 25', ' m 30', 'concrete') => match (true) {
                $has('column', 'shear wall', 'retaining wall', 'lift wall', 'staircase', 'stair') => 'rcc_column',
                $has('slab', 'beam', 'roof', 'lintel', 'sunshade', 'chajja', 'loft') && ! $has('plinth beam', 'grade beam', 'tie beam') => 'rcc_slab',
                $has('footing', 'raft', 'foundation', 'pedestal', 'pile cap', 'plinth beam', 'grade beam', 'tie beam') => 'rcc_footing',
                default => 'rcc_plain',
            },
            $has('steel', 'tmt', 'reinforcement', 'rebar', 'fe 500', 'fe500', 'fe 550', 'fe550', 'tor ') => 'steel',
            $has('plaster', 'rendering') => $has('external', 'outer', 'outside', 'exterior', '18mm', '18 mm', '20mm', '20 mm') ? 'plaster_18' : 'plaster_12',
            $has('brick') => ($has('115', 'half brick', 'partition', '4.5', '4 1/2', '4½') || $item->unit === 'sqm') ? 'brick_115' : 'brick_230',
            $has('tile', 'vitrified', 'ceramic', 'granite', 'marble', 'kota', 'dado', 'skirting') => 'tiling',
            $has('paint', 'emulsion', 'putty', 'primer', 'distemper', 'enamel') => 'painting',
            default => null,
        };

        return $key && $this->factor($item->unit, $this->templates[$key][1]) !== null ? $key : null;
    }

    /** Multiplier from the BOQ unit to the template unit, or null when they do not match. */
    public function factor(string $unit, string $templateUnit): ?float
    {
        $u = strtolower(trim($unit));
        foreach (config('rate_analysis.unit_conversions') as $base => $map) {
            if (strtolower($base) === strtolower($templateUnit)) {
                foreach ($map as $name => $f) {
                    if (strtolower($name) === $u) {
                        return (float) $f;
                    }
                }
            }
        }

        return strtolower($templateUnit) === $u ? 1.0 : null;
    }

    /** Estimate for one item: chosen analysis, resource quantities and costs. */
    public function item(BoqItem $item): array
    {
        $auto = $item->analysis_key === null;
        $key = $auto ? $this->guess($item) : ($item->analysis_key === 'none' ? null : $item->analysis_key);
        $tpl = $key ? ($this->templates[$key] ?? null) : null;
        $factor = $tpl ? $this->factor($item->unit, $tpl[1]) : null;

        $out = [
            'analysis_key' => $tpl ? $key : null,
            'analysis_name' => $tpl[0] ?? null,
            'analysis_auto' => $auto,
            'analysis_problem' => null,
            'material_cost' => 0.0, 'labour_cost' => 0.0, 'equipment_cost' => 0.0, 'total_cost' => 0.0,
            'cost_per_unit' => null, 'margin_pct' => null,
            'resources' => [],
        ];
        if ($tpl && $factor === null) {
            $out['analysis_problem'] = "This analysis is per {$tpl[1]}, but the item is in {$item->unit}.";

            return $out;
        }
        if (! $tpl) {
            return $out;
        }

        $baseQty = (float) $item->quantity * $factor;
        foreach ($tpl[2] as $res => $coef) {
            if ($res === 'cement' && ! empty($tpl['cement_by_grade']) && preg_match('/\bm\s?(10|15|20|25|30|35|40)\b/i', $item->description, $m)) {
                $coef = config('rate_analysis.cement_bags_per_cum')['M'.$m[1]] ?? $coef;
            }
            $qty = $baseQty * $coef;
            $cost = $qty * $this->prices[$res];
            $type = $this->resources[$res][2];
            $out[$type.'_cost'] += $cost;
            $out['resources'][] = ['key' => $res, 'qty' => round($qty, 3), 'cost' => round($cost, 2)];
        }
        foreach (['material_cost', 'labour_cost', 'equipment_cost'] as $k) {
            $out[$k] = round($out[$k], 2);
        }
        $out['total_cost'] = round($out['material_cost'] + $out['labour_cost'] + $out['equipment_cost'], 2);
        if ((float) $item->quantity > 0) {
            $out['cost_per_unit'] = round($out['total_cost'] / (float) $item->quantity, 2);
            if ((float) $item->rate > 0) {
                $out['margin_pct'] = round(((float) $item->rate - $out['cost_per_unit']) / (float) $item->rate * 100, 1);
            }
        }

        return $out;
    }

    /** Estimate for a list of items, with totals by section and by resource. */
    public function project(iterable $items, bool $withCosts = true): array
    {
        $rows = [];
        $res = [];
        $sections = [];
        $tot = ['material' => 0, 'labour' => 0, 'equipment' => 0, 'total' => 0, 'boq_amount' => 0, 'boq_amount_analysed' => 0, 'analysed' => 0, 'not_analysed' => 0];
        foreach ($items as $item) {
            $e = $this->item($item);
            $amount = round((float) $item->quantity * (float) $item->rate, 2);
            $sec = $item->section ?: 'General';
            $sections[$sec] ??= ['name' => $sec, 'material' => 0, 'labour' => 0, 'equipment' => 0, 'total' => 0, 'boq_amount' => 0];
            $sections[$sec]['boq_amount'] += $amount;
            $tot['boq_amount'] += $amount;
            if ($e['analysis_key'] && ! $e['analysis_problem']) {
                $tot['analysed']++;
                $tot['boq_amount_analysed'] += $amount;
                foreach (['material', 'labour', 'equipment'] as $t) {
                    $sections[$sec][$t] += $e[$t.'_cost'];
                    $tot[$t] += $e[$t.'_cost'];
                }
                $sections[$sec]['total'] += $e['total_cost'];
                $tot['total'] += $e['total_cost'];
                foreach ($e['resources'] as $r) {
                    $res[$r['key']] ??= ['qty' => 0, 'cost' => 0];
                    $res[$r['key']]['qty'] += $r['qty'];
                    $res[$r['key']]['cost'] += $r['cost'];
                }
            } else {
                $tot['not_analysed']++;
            }
            $row = [
                'id' => $item->id, 'item_no' => $item->item_no, 'section' => $item->section, 'description' => $item->description,
                'unit' => $item->unit, 'quantity' => (float) $item->quantity,
            ] + $e;
            if ($withCosts) {
                $row['rate'] = (float) $item->rate;
                $row['amount'] = $amount;
            } else {
                $row = $this->stripCosts($row);
            }
            $rows[] = $row;
        }

        $resources = collect($res)->map(fn ($v, $key) => [
            'key' => $key, 'name' => $this->resources[$key][0], 'unit' => $this->resources[$key][1], 'type' => $this->resources[$key][2],
            'qty' => round($v['qty'], 2), 'rate' => $this->prices[$key], 'cost' => round($v['cost'], 2),
        ])->sortBy(fn ($r) => [array_search($r['type'], ['material', 'labour', 'equipment']), -$r['cost']])->values()->all();

        $round = fn ($a) => array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $a);
        $tot = $round($tot);
        $tot['margin_pct'] = $tot['boq_amount_analysed'] > 0 ? round(($tot['boq_amount_analysed'] - $tot['total']) / $tot['boq_amount_analysed'] * 100, 1) : null;

        $result = [
            'items' => $rows,
            'sections' => array_values(array_map($round, $sections)),
            'resources' => $resources,
            'totals' => $tot,
            'templates' => $this->templateList(),
            'resource_names' => collect($this->resources)->map(fn ($r) => ['name' => $r[0], 'unit' => $r[1], 'type' => $r[2]])->all(),
            'with_costs' => $withCosts,
        ];
        if (! $withCosts) {
            $result['sections'] = array_map(fn ($s) => ['name' => $s['name']], $result['sections']);
            $result['resources'] = array_map(fn ($r) => array_diff_key($r, ['rate' => 1, 'cost' => 1]), $resources);
            $result['totals'] = ['analysed' => $tot['analysed'], 'not_analysed' => $tot['not_analysed']];
        }

        return $result;
    }

    private function stripCosts(array $row): array
    {
        foreach (['material_cost', 'labour_cost', 'equipment_cost', 'total_cost', 'cost_per_unit', 'margin_pct'] as $k) {
            unset($row[$k]);
        }
        $row['resources'] = array_map(fn ($r) => ['key' => $r['key'], 'qty' => $r['qty']], $row['resources']);

        return $row;
    }
}

<?php

namespace App\Services;

use App\Models\ModuleRecord;
use App\Models\Organisation;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;

/** Reads the module catalogue (config/modules.php) and builds each module's summary. */
class Modules
{
    public static function module(string $module): ?array
    {
        return config("modules.modules.$module");
    }

    public static function type(string $module, string $type): ?array
    {
        $t = config("modules.modules.$module.types.$type");
        if ($t) {
            $t['statuses'] = $t['statuses'] ?? [];
            $t['approve'] = $t['approve'] ?? $t['write'];
        }

        return $t;
    }

    public static function field(array $type, string $key): ?array
    {
        foreach ($type['fields'] as $f) {
            if ($f['key'] === $key) {
                return $f;
            }
        }

        return null;
    }

    /** Title, date and amount columns kept beside the JSON data, for lists, sorting and totals. */
    public static function derive(array $type, array $data): array
    {
        $titleField = self::field($type, $type['title']);
        $title = $data[$type['title']] ?? null;
        if ($titleField && $titleField['type'] === 'ref' && $title) {
            $title = ModuleRecord::find($title)?->title;
        } elseif (is_array($title)) {
            $title = $title['name'] ?? null;
        }
        $dateKey = $type['date'] ?? null;
        $amountKey = collect(['amount', 'value', 'daily_wage'])->first(fn ($k) => self::field($type, $k));

        return [
            'title' => $title !== null && $title !== '' ? mb_substr((string) $title, 0, 255) : null,
            'record_date' => $dateKey ? ($data[$dateKey] ?? null) : null,
            'amount' => $amountKey ? ($data[$amountKey] ?? null) : null,
        ];
    }

    /** The catalogue as the app sees it, with what this user may do. */
    public static function catalog(Organisation $org, User $user): array
    {
        $modules = [];
        foreach (config('modules.modules') as $key => $m) {
            $types = [];
            foreach ($m['types'] as $tk => $t) {
                $t = self::type($key, $tk);
                $types[] = [
                    'key' => $tk,
                    'name' => $t['name'],
                    'plural' => $t['plural'],
                    'title' => $t['title'],
                    'project' => (bool) $t['project'],
                    'statuses' => $t['statuses'],
                    'fields' => $t['fields'],
                    'can_write' => in_array($user->role, $t['write'], true),
                    'can_approve' => in_array($user->role, $t['approve'], true),
                ];
            }
            $modules[] = [
                'key' => $key,
                'name' => $m['name'],
                'icon' => $m['icon'],
                'description' => $m['description'],
                'enabled' => $org->hasModule($key),
                'types' => $types,
            ];
        }
        $simple = fn ($list) => collect($list)->map(fn ($m, $k) => ['key' => $k] + $m)->values();

        return [
            'core' => $simple(config('modules.core')),
            'modules' => $modules,
            'planned' => $simple(config('modules.planned')),
            'can_manage' => $user->hasPermission('manage_modules'),
        ];
    }

    /** Titles of referenced records and names of users, for display. */
    public static function present(Collection $records, array $type): array
    {
        $refIds = [];
        $userIds = [];
        foreach ($type['fields'] as $f) {
            foreach ($records as $r) {
                $v = $r->data[$f['key']] ?? null;
                if ($v && $f['type'] === 'ref') {
                    $refIds[] = (int) $v;
                } elseif ($v && $f['type'] === 'user') {
                    $userIds[] = (int) $v;
                }
            }
        }
        $refs = $refIds ? ModuleRecord::whereIn('id', array_unique($refIds))->pluck('title', 'id') : collect();
        $users = $userIds ? User::whereIn('id', array_unique($userIds))->where('organisation_id', auth()->user()->organisation_id)->pluck('name', 'id') : collect();
        $projects = Project::pluck('name', 'id');

        return $records->map(function (ModuleRecord $r) use ($type, $refs, $users, $projects) {
            $display = [];
            foreach ($type['fields'] as $f) {
                $v = $r->data[$f['key']] ?? null;
                $display[$f['key']] = match ($f['type']) {
                    'ref' => $v ? ($refs[(int) $v] ?? '(deleted)') : null,
                    'user' => $v ? ($users[(int) $v] ?? '(removed)') : null,
                    'file' => is_array($v) ? ($v['name'] ?? 'file') : null,
                    default => $v,
                };
            }

            return [
                'id' => $r->id,
                'project_id' => $r->project_id,
                'project_name' => $r->project_id ? ($projects[$r->project_id] ?? null) : null,
                'title' => $r->title,
                'status' => $r->status,
                'date' => $r->record_date?->toDateString(),
                'amount' => $r->amount,
                'data' => collect($r->data)->map(fn ($v) => is_array($v) ? ($v['name'] ?? null) : $v),
                'display' => $display,
                'created_by' => $r->created_by,
                'created_at' => $r->created_at?->toIso8601String(),
            ];
        })->values()->all();
    }

    // ---- Summaries: cards and tables per module, optionally for one site ----

    public static function summary(string $module, ?int $projectId): array
    {
        $q = fn (string $type) => ModuleRecord::where('module', $module)->where('type', $type)
            ->when($projectId, fn ($x) => $x->where('project_id', $projectId))->get();
        $master = fn (string $type) => ModuleRecord::where('module', $module)->where('type', $type)->get()->keyBy('id');
        $projects = Project::pluck('name', 'id');
        $site = fn ($id) => $projects[$id] ?? '—';
        $monthStart = now()->startOfMonth()->toDateString();

        return match ($module) {
            'labour' => self::labour($q('attendance'), $master('worker'), $site, $monthStart),
            'materials' => self::materials($q('stock_move'), $master('material'), $site),
            'purchase' => self::byStatus($q('purchase_order'), 'Purchase orders', ['Requested', 'Approved', 'Ordered'], 'Open orders'),
            'expenses' => self::expenses($q('expense'), $monthStart),
            'documents' => self::countBy($q('document'), 'category', 'Documents by type', 'Documents'),
            'planning' => self::planning($q('task'), $site),
            'quality' => self::quality($q('inspection'), $q('issue')),
            'client_billing' => self::billing($q('client_bill'), $q('payment'), $site),
            'subcontract' => self::subcontract($q('work_order'), $q('sub_bill'), $master('subcontractor')),
            'equipment' => self::equipment($q('usage'), $master('machine'), $monthStart),
            default => ['cards' => [], 'tables' => []],
        };
    }

    private static function card(string $label, $value, string $format = 'number', ?string $tone = null): array
    {
        return ['label' => $label, 'value' => $value, 'format' => $format, 'tone' => $tone];
    }

    private static function labour($att, $workers, $site, $monthStart): array
    {
        $rows = [];
        $today = now()->toDateString();
        $todayCount = 0;
        $monthDays = 0;
        $monthCost = 0;
        foreach ($att as $a) {
            $w = $workers[(int) $a->val('worker')] ?? null;
            $day = ['Present' => 1, 'Half day' => 0.5][$a->val('status')] ?? 0;
            $wage = $w ? $w->num('daily_wage') : 0;
            $cost = $day * $wage + $a->num('ot_hours') * $wage / 8;
            $d = $a->record_date?->toDateString();
            if ($d === $today && $day > 0) {
                $todayCount++;
            }
            if ($d >= $monthStart) {
                $monthDays += $day;
                $monthCost += $cost;
                $key = $a->project_id.'|'.($w ? $w->val('trade', 'Other') : 'Other');
                $rows[$key] ??= [$site($a->project_id), $w ? $w->val('trade', 'Other') : 'Other', 0, 0];
                $rows[$key][2] += $day;
                $rows[$key][3] += $cost;
            }
        }

        return [
            'cards' => [
                self::card('Present today', $todayCount),
                self::card('Man-days this month', $monthDays),
                self::card('Wage cost this month', round($monthCost), 'money'),
                self::card('Workers on roll', $workers->count()),
            ],
            'tables' => [[
                'title' => 'This month by site and trade',
                'columns' => ['Site', 'Trade', 'Man-days', 'Wages'],
                'formats' => ['text', 'text', 'number', 'money'],
                'rows' => array_values($rows),
            ]],
        ];
    }

    private static function materials($moves, $materials, $site): array
    {
        $stock = [];
        $value = 0;
        foreach ($moves as $m) {
            $mat = $materials[(int) $m->val('material')] ?? null;
            if (! $mat) {
                continue;
            }
            $sign = $m->val('direction') === 'Issued' ? -1 : 1;
            $key = $m->project_id.'|'.$mat->id;
            $stock[$key] ??= ['site' => $site($m->project_id), 'mat' => $mat, 'in' => 0, 'out' => 0];
            $stock[$key][$sign > 0 ? 'in' : 'out'] += $m->num('qty');
        }
        $rows = [];
        $low = 0;
        foreach ($stock as $s) {
            $bal = $s['in'] - $s['out'];
            $min = $s['mat']->num('min_stock');
            $isLow = $min > 0 && $bal < $min;
            $low += $isLow ? 1 : 0;
            $value += max(0, $bal) * $s['mat']->num('rate');
            $rows[] = [$s['site'], $s['mat']->title, $s['mat']->val('unit'), $s['in'], $s['out'], $bal, $isLow ? 'Low' : 'OK'];
        }
        usort($rows, fn ($a, $b) => [$a[6] === 'OK', $a[0], $a[1]] <=> [$b[6] === 'OK', $b[0], $b[1]]);

        return [
            'cards' => [
                self::card('Materials tracked', $materials->count()),
                self::card('Below reorder level', $low, 'number', $low ? 'bad' : 'good'),
                self::card('Stock value (usual rates)', round($value), 'money'),
            ],
            'tables' => [[
                'title' => 'Stock in hand',
                'columns' => ['Site', 'Material', 'Unit', 'In', 'Out', 'Balance', ''],
                'formats' => ['text', 'text', 'text', 'number', 'number', 'number', 'flag'],
                'rows' => $rows,
            ]],
        ];
    }

    private static function byStatus($recs, string $title, array $open, string $openLabel): array
    {
        $by = [];
        foreach ($recs as $r) {
            $s = $r->status ?? '—';
            $by[$s] ??= [$s, 0, 0];
            $by[$s][1]++;
            $by[$s][2] += (float) $r->amount;
        }
        $openRecs = $recs->filter(fn ($r) => in_array($r->status, $open, true));

        return [
            'cards' => [
                self::card($openLabel, $openRecs->count()),
                self::card('Open value', round($openRecs->sum('amount')), 'money'),
                self::card('All orders', $recs->count()),
            ],
            'tables' => [['title' => "$title by status", 'columns' => ['Status', 'Count', 'Value'], 'formats' => ['text', 'number', 'money'], 'rows' => array_values($by)]],
        ];
    }

    private static function expenses($recs, $monthStart): array
    {
        $by = [];
        foreach ($recs as $r) {
            if ($r->status === 'Rejected') {
                continue;
            }
            $c = $r->val('category', 'Other');
            $by[$c] ??= [$c, 0, 0];
            $by[$c][1]++;
            $by[$c][2] += (float) $r->amount;
        }
        usort($by, fn ($a, $b) => $b[2] <=> $a[2]);
        $pending = $recs->where('status', 'Pending');
        $month = $recs->filter(fn ($r) => $r->status !== 'Rejected' && $r->record_date?->toDateString() >= $monthStart);

        return [
            'cards' => [
                self::card('This month', round($month->sum('amount')), 'money'),
                self::card('Waiting for approval', round($pending->sum('amount')), 'money', $pending->count() ? 'warn' : null),
                self::card('Total spent', round(collect($by)->sum(2)), 'money'),
            ],
            'tables' => [['title' => 'By category', 'columns' => ['Category', 'Entries', 'Amount'], 'formats' => ['text', 'number', 'money'], 'rows' => array_values($by)]],
        ];
    }

    private static function countBy($recs, string $key, string $title, string $label): array
    {
        $by = $recs->groupBy(fn ($r) => $r->val($key, 'Other'))->map(fn ($g, $k) => [$k, $g->count()])->values()->all();

        return [
            'cards' => [self::card($label, $recs->count())],
            'tables' => [['title' => $title, 'columns' => ['Type', 'Count'], 'formats' => ['text', 'number'], 'rows' => $by]],
        ];
    }

    private static function planning($tasks, $site): array
    {
        $today = now()->toDateString();
        $overdue = $tasks->filter(fn ($t) => $t->val('finish') && $t->val('finish') < $today && $t->num('progress') < 100);
        $rows = $overdue->map(fn ($t) => [$site($t->project_id), $t->title, $t->val('finish'), $t->num('progress')])->values()->all();

        return [
            'cards' => [
                self::card('Activities', $tasks->count()),
                self::card('Average progress', $tasks->count() ? round($tasks->avg(fn ($t) => $t->num('progress'))) : 0, 'percent'),
                self::card('Behind schedule', $overdue->count(), 'number', $overdue->count() ? 'bad' : 'good'),
            ],
            'tables' => [['title' => 'Behind schedule', 'columns' => ['Site', 'Activity', 'Due', 'Progress %'], 'formats' => ['text', 'text', 'text', 'number'], 'rows' => $rows]],
            'timeline' => true,
        ];
    }

    private static function quality($insp, $issues): array
    {
        $open = $issues->where('status', '!=', 'Closed');
        $rows = $open->groupBy(fn ($i) => $i->val('kind', 'Other').'|'.$i->val('severity', '—'))
            ->map(fn ($g, $k) => array_merge(explode('|', $k), [$g->count()]))->values()->all();
        $failed = $insp->filter(fn ($i) => $i->val('result') === 'Failed')->count();

        return [
            'cards' => [
                self::card('Open issues', $open->count(), 'number', $open->count() ? 'warn' : 'good'),
                self::card('High severity open', $open->filter(fn ($i) => $i->val('severity') === 'High')->count(), 'number', 'bad'),
                self::card('Inspections', $insp->count()),
                self::card('Failed inspections', $failed, 'number', $failed ? 'bad' : 'good'),
            ],
            'tables' => [['title' => 'Open issues', 'columns' => ['Type', 'Severity', 'Count'], 'formats' => ['text', 'text', 'number'], 'rows' => $rows]],
        ];
    }

    private static function billing($bills, $payments, $site): array
    {
        $rows = [];
        foreach ($bills as $b) {
            if ($b->status === 'Draft') {
                continue;
            }
            $gross = (float) $b->amount * (1 + $b->num('tax_pct') / 100);
            $net = $gross - (float) $b->amount * $b->num('retention_pct') / 100;
            $rows[$b->project_id] ??= [$site($b->project_id), 0, 0, 0];
            $rows[$b->project_id][1] += $net;
        }
        foreach ($payments as $p) {
            $rows[$p->project_id] ??= [$site($p->project_id), 0, 0, 0];
            $rows[$p->project_id][2] += (float) $p->amount;
        }
        foreach ($rows as &$r) {
            $r[3] = $r[1] - $r[2];
        }
        unset($r);
        $billed = array_sum(array_column($rows, 1));
        $received = array_sum(array_column($rows, 2));

        return [
            'cards' => [
                self::card('Billed (net of retention)', round($billed), 'money'),
                self::card('Received', round($received), 'money', 'good'),
                self::card('Outstanding', round($billed - $received), 'money', $billed - $received > 0 ? 'warn' : null),
            ],
            'tables' => [['title' => 'By site', 'columns' => ['Site', 'Billed', 'Received', 'Outstanding'], 'formats' => ['text', 'money', 'money', 'money'], 'rows' => array_values($rows)]],
        ];
    }

    private static function subcontract($orders, $bills, $subs): array
    {
        $byOrder = [];
        foreach ($bills as $b) {
            if ($b->status === 'Submitted') {
                continue;
            }
            $byOrder[(int) $b->val('work_order')] = ($byOrder[(int) $b->val('work_order')] ?? 0) + (float) $b->amount;
        }
        $rows = [];
        foreach ($orders as $o) {
            $sub = $subs[(int) $o->val('subcontractor')] ?? null;
            $billed = $byOrder[$o->id] ?? 0;
            $rows[] = [$o->title, $sub?->title ?? '—', (float) $o->amount, $billed, (float) $o->amount - $billed];
        }

        return [
            'cards' => [
                self::card('Work orders', $orders->count()),
                self::card('Order value', round($orders->sum('amount')), 'money'),
                self::card('Billed (approved)', round(array_sum($byOrder)), 'money'),
                self::card('Bills to approve', $bills->where('status', 'Submitted')->count(), 'number', 'warn'),
            ],
            'tables' => [['title' => 'Work orders', 'columns' => ['Order', 'Subcontractor', 'Value', 'Billed', 'Balance'], 'formats' => ['text', 'text', 'money', 'money', 'money'], 'rows' => $rows]],
        ];
    }

    private static function equipment($usage, $machines, $monthStart): array
    {
        $rows = [];
        foreach ($usage as $u) {
            if ($u->record_date?->toDateString() < $monthStart) {
                continue;
            }
            $m = $machines[(int) $u->val('machine')] ?? null;
            if (! $m) {
                continue;
            }
            $rows[$m->id] ??= [$m->title, $m->val('ownership', '—'), 0, 0, 0];
            $rows[$m->id][2] += $u->num('hours');
            $rows[$m->id][3] += $u->num('fuel');
            $rows[$m->id][4] += $u->num('hours') * $m->num('rate_hour');
        }

        return [
            'cards' => [
                self::card('Machines', $machines->count()),
                self::card('Hours this month', array_sum(array_column($rows, 2))),
                self::card('Fuel this month (L)', array_sum(array_column($rows, 3))),
                self::card('Cost this month', round(array_sum(array_column($rows, 4))), 'money'),
            ],
            'tables' => [['title' => 'This month by machine', 'columns' => ['Machine', 'Owned/hired', 'Hours', 'Fuel (L)', 'Cost'], 'formats' => ['text', 'text', 'number', 'number', 'money'], 'rows' => array_values($rows)]],
        ];
    }
}

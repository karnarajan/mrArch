<?php

namespace App\Services;

use App\Models\DailyReport;
use App\Models\DailyReportPhoto;
use App\Models\ModuleRecord;
use App\Models\Organisation;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Sample records for every optional module, so each one can be tried in the demo. */
class DemoModules
{
    private static Organisation $org;

    private static User $by;

    public static function fill(Organisation $org, array $projects, User $owner, User $pm, array $engineers): void
    {
        self::$org = $org;
        self::$by = $owner;
        [$villa, $complex, $omr] = $projects + [2 => null];
        $eng = $engineers[0];
        $eng2 = $engineers[1] ?? $eng;
        $d = fn (int $daysAgo) => now()->subDays($daysAgo)->toDateString();

        // ---- Labour & attendance ----
        $workers = [];
        foreach ([
            ['Selvam R', 'Mason', 950, 'Raja Labour Supply'], ['Muthu K', 'Mason', 950, 'Raja Labour Supply'],
            ['Ganesan P', 'Carpenter', 1000, 'Raja Labour Supply'], ['Ravi S', 'Bar bender', 900, 'Kumar Steel Gang'],
            ['Manikandan V', 'Bar bender', 900, 'Kumar Steel Gang'], ['Saravanan M', 'Helper', 650, 'Raja Labour Supply'],
            ['Pandi A', 'Helper', 650, 'Raja Labour Supply'], ['Vasanthi L', 'Helper', 600, 'Raja Labour Supply'],
            ['Kannan T', 'Electrician', 1100, ''], ['Babu J', 'Operator', 1200, ''],
        ] as [$name, $trade, $wage, $contractor]) {
            $workers[] = self::rec('labour', 'worker', null, ['name' => $name, 'trade' => $trade, 'daily_wage' => $wage, 'contractor' => $contractor ?: null, 'phone' => '9'.rand(100000000, 999999999)]);
        }
        for ($day = 20; $day >= 0; $day--) {
            foreach ($workers as $i => $w) {
                if ($i >= 9) {
                    continue;
                }
                $status = ($i + $day) % 9 === 0 ? 'Absent' : (($i + $day) % 7 === 0 ? 'Half day' : 'Present');
                self::rec('labour', 'attendance', $i < 6 ? $villa : $complex, [
                    'date' => $d($day), 'worker' => $w->id, 'status' => $status, 'ot_hours' => $status === 'Present' && $i % 3 === 0 ? 2 : null,
                ], null, $i < 6 ? $eng : $eng2);
            }
        }

        // ---- Materials & stock ----
        $mat = [];
        foreach ([
            'cement' => ['Cement OPC 53 grade', 'bag', 80, 420], 'steel' => ['TMT steel Fe550D', 'kg', 1500, 68],
            'sand' => ['M-sand', 'cum', 6, 2400], 'agg' => ['20 mm aggregate', 'cum', 6, 1900],
            'brick' => ['Wire-cut bricks', 'nos', 3000, 9], 'aac' => ['AAC blocks 200 mm', 'cum', 5, 4300],
        ] as $k => [$name, $unit, $min, $rate]) {
            $mat[$k] = self::rec('materials', 'material', null, ['name' => $name, 'unit' => $unit, 'min_stock' => $min, 'rate' => $rate]);
        }
        foreach ([
            [$villa, 12, 'cement', 'Received', 380, 415, 'Sri Balaji Cements'], [$villa, 7, 'cement', 'Issued', 152, null, 'Footings F1–F6'],
            [$villa, 5, 'cement', 'Issued', 95, null, 'Footings F7–F12'], [$villa, 9, 'steel', 'Received', 6000, 67, 'Kovai Steels'],
            [$villa, 6, 'steel', 'Issued', 4100, null, 'Footing and column steel'], [$villa, 10, 'sand', 'Received', 24, 2350, 'Local supplier'],
            [$villa, 4, 'sand', 'Issued', 20, null, 'PCC and footings'], [$villa, 3, 'brick', 'Received', 8000, 9, 'Chengalpet Bricks'],
            [$complex, 6, 'cement', 'Received', 400, 418, 'Sri Balaji Cements'], [$complex, 3, 'cement', 'Issued', 350, null, 'PCC levelling'],
            [$complex, 2, 'steel', 'Received', 20000, 66.5, 'Kovai Steels'], [$complex, 1, 'steel', 'Issued', 12000, null, 'Raft bottom mesh'],
            [$complex, 4, 'agg', 'Received', 48, 1850, 'Local supplier'], [$complex, 3, 'agg', 'Issued', 36, null, 'PCC levelling'],
        ] as [$p, $ago, $m, $dir, $qty, $rate, $who]) {
            self::rec('materials', 'stock_move', $p, ['date' => $d($ago), 'material' => $mat[$m]->id, 'direction' => $dir, 'qty' => $qty, 'rate' => $rate, 'supplier' => $who]);
        }

        // ---- Purchase & vendors ----
        $v = [];
        foreach ([
            'cem' => ['Sri Balaji Cements', 'Cement', '33AABCS1234F1Z5'], 'steel' => ['Kovai Steels', 'Steel', '33AAECK5678G1Z2'],
            'agg' => ['Ambattur Blue Metals', 'Aggregates', ''], 'elec' => ['Lakshmi Electricals', 'Electrical', '33AAFFL9012H1Z9'],
            'hire' => ['Velan Earthmovers', 'Equipment hire', ''],
        ] as $k => [$name, $cat, $gst]) {
            $v[$k] = self::rec('purchase', 'vendor', null, ['name' => $name, 'category' => $cat, 'phone' => '044 '.rand(2000, 2999).' '.rand(1000, 9999), 'gstin' => $gst ?: null]);
        }
        foreach ([
            [$villa, 'PO-0141', 12, 'cem', 'OPC 53 cement – 300 bags', 124500, 'Delivered'],
            [$villa, 'PO-0142', 9, 'steel', 'Fe550D TMT 8, 12, 16 mm – 6 t', 402000, 'Delivered'],
            [$villa, 'PO-0150', 1, 'cem', 'OPC 53 cement – 200 bags', 84000, 'Requested'],
            [$complex, 'PO-0147', 3, 'steel', 'Fe550D TMT 12–25 mm – 20 t', 1330000, 'Ordered'],
            [$complex, 'PO-0149', 2, 'elec', 'Conduits, boxes and earthing material for basement', 68500, 'Approved'],
        ] as [$p, $no, $ago, $vk, $items, $amt, $status]) {
            self::rec('purchase', 'purchase_order', $p, ['po_no' => $no, 'date' => $d($ago), 'vendor' => $v[$vk]->id, 'items' => $items, 'amount' => $amt, 'needed_by' => $d($ago - 4)], $status);
        }

        // ---- Expenses ----
        foreach ([
            [$villa, 19, 'Transport', 'Lorry hire for shuttering material', 4500, 'Murugan Transport', 'UPI', 'Paid', $eng],
            [$villa, 16, 'Food & tea', 'Tea and snacks, excavation gang', 720, 'Site canteen', 'Cash', 'Paid', $eng],
            [$complex, 18, 'Rent', 'Site office container rent, this month', 9000, 'Kovai Cabins', 'Bank', 'Paid', $eng2],
            [$complex, 14, 'Fuel', 'Diesel for dewatering pumps', 5600, 'Velu Fuels', 'Cash', 'Approved', $eng2],
            [$complex, 11, 'Tools', 'Safety helmets and reflective jackets (20)', 7400, 'Safe Site Supplies', 'UPI', 'Approved', $eng2],
            [$villa, 9, 'Repairs', 'Vibrator needle repair', 1800, 'Kovai Motor Works', 'Cash', 'Rejected', $eng],
            [$villa, 6, 'Fuel', 'Diesel for concrete mixer', 2800, 'Velu Fuels', 'Cash', 'Approved', $eng],
            [$villa, 5, 'Food & tea', 'Tea and snacks for concrete gang', 950, 'Site canteen', 'Cash', 'Paid', $eng],
            [$villa, 3, 'Transport', 'Tractor hire to shift excavated earth', 3500, 'Murugan Transport', 'UPI', 'Approved', $eng],
            [$villa, 1, 'Tools', 'Spirit level, plumb bob and mason tools', 2150, 'Sakthi Hardware', 'UPI', 'Pending', $eng],
            [$complex, 4, 'Repairs', 'Dewatering pump motor rewinding', 6800, 'Kovai Motor Works', 'Bank', 'Approved', $eng2],
            [$complex, 2, 'Local purchase', 'Binding wire 2 bundles', 3900, 'Kovai Steels', 'Cash', 'Pending', $eng2],
            [$complex, 0, 'Labour advance', 'Advance to steel gang', 10000, 'Kumar Steel Gang', 'Cash', 'Pending', $eng2],
        ] as [$p, $ago, $cat, $desc, $amt, $to, $mode, $status, $who]) {
            $bill = match ($desc) {
                'Diesel for concrete mixer' => self::file('expenses', 'bill-fuel.jpg', 'diesel-bill.jpg'),
                'Spirit level, plumb bob and mason tools' => self::file('expenses', 'bill-hardware.jpg', 'hardware-bill.jpg'),
                default => null,
            };
            self::rec('expenses', 'expense', $p, ['date' => $d($ago), 'category' => $cat, 'description' => $desc, 'amount' => $amt, 'paid_to' => $to, 'mode' => $mode, 'bill' => $bill], $status, $who);
        }

        // ---- Documents (records without files; upload real drawings to try it) ----
        foreach ([
            [$villa, 'Ground floor plan', 'Architectural drawing', 'R2'], [$villa, 'Foundation layout and footing schedule', 'Structural drawing', 'R1'],
            [$villa, 'Building plan approval – CMDA', 'Approval / permit', ''], [$villa, 'Construction agreement with client', 'Contract', ''],
            [$complex, 'Raft reinforcement details', 'Structural drawing', 'R3'], [$complex, 'Soil investigation report', 'Report', ''],
            [$omr, 'Tender drawings set (architectural)', 'Architectural drawing', 'T1'], [$omr, 'Tender BOQ from client', 'Quotation', ''],
        ] as [$p, $title, $cat, $rev]) {
            $file = match ($title) {
                'Ground floor plan' => self::file('documents', 'ground-floor-plan.pdf', 'AN-01 Ground floor plan R2.pdf'),
                'Foundation layout and footing schedule' => self::file('documents', 'foundation-layout.pdf', 'AN-01 Foundation layout R1.pdf'),
                default => null,
            };
            self::rec('documents', 'document', $p, ['title' => $title, 'category' => $cat, 'revision' => $rev ?: null, 'file' => $file,
                'notes' => $file ? null : 'Sample entry: open it and attach the file.']);
        }

        // ---- Planning ----
        $start = fn (Project $p, int $off) => $p->start_date->copy()->addDays($off)->toDateString();
        foreach ([
            [$villa, 'Excavation and PCC', 0, 30, 100, 'Done', $eng], [$villa, 'Footings and plinth', 25, 50, 70, 'In progress', $eng],
            [$villa, 'Ground floor columns and slab', 48, 80, 0, 'Not started', $eng], [$villa, 'First floor frame', 80, 105, 0, 'Not started', $pm],
            [$villa, 'Brickwork and plastering', 95, 125, 0, 'Not started', $pm], [$villa, 'Flooring, painting and handover', 120, 140, 0, 'Not started', $pm],
            [$complex, 'Excavation and dewatering', 0, 60, 100, 'Done', $eng2], [$complex, 'Raft foundation', 55, 85, 35, 'Delayed', $eng2],
            [$complex, 'Basement walls and columns', 85, 130, 0, 'Not started', $pm], [$complex, 'Floors 1–3 frame', 125, 220, 0, 'Not started', $pm],
            [$omr, 'Tender submission and award', -20, 15, 60, 'In progress', $pm], [$omr, 'Mobilisation and site office', 15, 35, 0, 'Not started', $pm],
            [$omr, 'Piling and pile caps', 35, 110, 0, 'Not started', $eng2], [$omr, 'Stilt and podium frame', 110, 190, 0, 'Not started', $pm],
        ] as [$p, $name, $s, $f, $prog, $status, $who]) {
            self::rec('planning', 'task', $p, ['name' => $name, 'start' => $start($p, $s), 'finish' => $start($p, $f), 'progress' => $prog, 'owner' => $who->id], $status);
        }

        // ---- Quality & safety ----
        foreach ([
            [$villa, 8, 'Pre-concrete (shuttering & steel)', 'Footings F1–F6', 'Passed', 'Cover blocks added at two places.'],
            [$villa, 7, 'Concrete pour', 'Footings F1–F6', 'Passed', 'Slump 100 mm. 6 cubes taken.'],
            [$villa, 4, 'Pre-concrete (shuttering & steel)', 'Columns C1–C8', 'Passed with remarks', 'C5 shuttering out of plumb by 8 mm; corrected before pour.'],
            [$complex, 2, 'Site safety walk', 'Whole site', 'Failed', 'Excavation edge without barricade on the east side.'],
        ] as [$p, $ago, $check, $loc, $res, $rem]) {
            $photo = match ($loc) {
                'Footings F1–F6' => $check === 'Concrete pour' ? null : self::file('quality', 'footing.jpg', 'footing-steel-F1-F6.jpg'),
                'Columns C1–C8' => self::file('quality', 'columns.jpg', 'columns-C1-C8.jpg'),
                default => null,
            };
            self::rec('quality', 'inspection', $p, ['date' => $d($ago), 'checklist' => $check, 'location' => $loc, 'result' => $res, 'remarks' => $rem, 'photo' => $photo], null, $eng);
        }
        foreach ([
            [$villa, 5, 'Quality snag', 'Medium', 'Honeycombing at footing F9 edge', $eng, 'In progress'],
            [$villa, 2, 'Safety observation', 'Low', 'Workers without helmets near mixer', $eng, 'Closed'],
            [$complex, 2, 'Safety observation', 'High', 'No barricade at excavation edge, east side', $eng2, 'Open'],
            [$complex, 1, 'Near miss', 'High', 'Steel bundle slipped from crane sling', $pm, 'Open'],
        ] as [$p, $ago, $kind, $sev, $desc, $who, $status]) {
            $photo = $kind === 'Near miss' ? self::file('quality', 'raft.jpg', 'raft-area.jpg') : null;
            self::rec('quality', 'issue', $p, ['date' => $d($ago), 'kind' => $kind, 'severity' => $sev, 'description' => $desc, 'assigned_to' => $who->id, 'due' => $d($ago - 3), 'photo' => $photo], $status);
        }

        // ---- Client billing ----
        $b1 = self::rec('client_billing', 'client_bill', $villa, ['bill_no' => 'AN-RA-01', 'date' => $d(30), 'stage' => 'Advance on signing (10%)', 'amount' => 685000, 'tax_pct' => 18, 'retention_pct' => 0], 'Paid');
        $b2 = self::rec('client_billing', 'client_bill', $villa, ['bill_no' => 'AN-RA-02', 'date' => $d(3), 'stage' => 'Foundation complete (15%)', 'amount' => 1027500, 'tax_pct' => 18, 'retention_pct' => 5], 'Sent');
        $b3 = self::rec('client_billing', 'client_bill', $complex, ['bill_no' => 'GP-RA-01', 'date' => $d(20), 'stage' => 'Mobilisation advance', 'amount' => 2450000, 'tax_pct' => 18, 'retention_pct' => 0], 'Certified');
        self::rec('client_billing', 'payment', $villa, ['date' => $d(26), 'amount' => 808300, 'mode' => 'Bank transfer', 'reference' => 'NEFT HDFC 4471', 'against' => $b1->id]);
        self::rec('client_billing', 'payment', $complex, ['date' => $d(12), 'amount' => 2000000, 'mode' => 'Cheque', 'reference' => 'Cheque 118204', 'against' => $b3->id]);

        // ---- Subcontractors ----
        $s1 = self::rec('subcontract', 'subcontractor', null, ['name' => 'Kumar Steel Gang', 'trade' => 'Steel fixing', 'phone' => '98940 11223']);
        $s2 = self::rec('subcontract', 'subcontractor', null, ['name' => 'Aqua Seal Waterproofing', 'trade' => 'Waterproofing', 'phone' => '98940 44556']);
        $s3 = self::rec('subcontract', 'subcontractor', null, ['name' => 'Sri Vinayaga Electricals', 'trade' => 'Electrical', 'phone' => '98940 77889']);
        $w1 = self::rec('subcontract', 'work_order', $complex, ['wo_no' => 'WO-GP-01', 'date' => $d(10), 'subcontractor' => $s1->id, 'scope' => 'Cutting, bending and fixing of raft and column steel at ₹6.5 per kg, approx. 96 t', 'value' => 624000], 'Open');
        $w2 = self::rec('subcontract', 'work_order', $complex, ['wo_no' => 'WO-GP-02', 'date' => $d(5), 'subcontractor' => $s2->id, 'scope' => 'Crystalline waterproofing to raft and retaining walls, 980 sqm', 'value' => 245000], 'Open');
        self::rec('subcontract', 'work_order', $villa, ['wo_no' => 'WO-AN-01', 'date' => $d(4), 'subcontractor' => $s3->id, 'scope' => 'Concealed electrical conduits and wiring for G+1 villa', 'value' => 385000], 'Open');
        self::rec('subcontract', 'sub_bill', $complex, ['bill_no' => 'KSG-07', 'date' => $d(2), 'work_order' => $w1->id, 'amount' => 130000], 'Approved');
        self::rec('subcontract', 'sub_bill', $complex, ['bill_no' => 'AQS-112', 'date' => $d(1), 'work_order' => $w2->id, 'amount' => 98000], 'Submitted');

        // ---- Equipment ----
        $m1 = self::rec('equipment', 'machine', null, ['name' => 'JCB 3DX', 'kind' => 'Excavator / JCB', 'ownership' => 'Hired', 'rate_hour' => 1100]);
        $m2 = self::rec('equipment', 'machine', null, ['name' => 'Concrete mixer 10/7', 'kind' => 'Concrete mixer', 'ownership' => 'Owned', 'rate_hour' => 150]);
        $m3 = self::rec('equipment', 'machine', null, ['name' => 'Kirloskar 62.5 kVA DG', 'kind' => 'Generator', 'ownership' => 'Owned', 'rate_hour' => 220]);
        foreach ([
            [$complex, 6, $m1, 9, 38, 'Raft excavation'], [$complex, 5, $m1, 10, 42, 'Raft excavation'], [$complex, 4, $m1, 6, 25, 'Levelling'],
            [$villa, 7, $m2, 7, 12, 'Footing concrete F1–F6'], [$villa, 5, $m2, 7, 12, 'Footing concrete F7–F12'], [$villa, 2, $m2, 4, 7, 'Column concrete'],
            [$complex, 3, $m3, 8, 30, 'Dewatering pumps'], [$complex, 2, $m3, 8, 29, 'Dewatering and lighting'],
        ] as [$p, $ago, $m, $h, $fuel, $work]) {
            self::rec('equipment', 'usage', $p, ['date' => $d($ago), 'machine' => $m->id, 'hours' => $h, 'fuel' => $fuel, 'work' => $work]);
        }
    }

    /** Puts some site photos on recent daily reports. */
    public static function reportPhotos(Organisation $org, Project $villa, Project $complex, User $by): void
    {
        self::$org = $org;
        foreach ([
            [$villa, 8, 'footing.jpg', 'Footing reinforcement F1–F6 checked before pour'],
            [$villa, 2, 'columns.jpg', 'Columns C1–C8 concreted up to plinth'],
            [$complex, 1, 'raft.jpg', 'Raft bottom mesh, 40% tied'],
        ] as [$p, $ago, $src, $caption]) {
            $report = DailyReport::where('project_id', $p->id)->whereDate('report_date', now()->subDays($ago)->toDateString())->first();
            if (! $report) {
                continue;
            }
            $path = "orgs/{$org->id}/dpr/{$report->id}/".Str::random(20).'.jpg';
            Storage::put($path, file_get_contents(resource_path("demo/$src")));
            DailyReportPhoto::create([
                'organisation_id' => $org->id, 'daily_report_id' => $report->id, 'path' => $path,
                'caption' => $caption, 'size' => Storage::size($path), 'uploaded_by' => $by->id,
            ]);
        }
    }

    /** Copies a bundled sample file into this company's storage, as a file field value. */
    private static function file(string $module, string $src, string $name): array
    {
        $ext = pathinfo($src, PATHINFO_EXTENSION);
        $path = 'orgs/'.self::$org->id."/modules/$module/".Str::random(32).".$ext";
        Storage::put($path, file_get_contents(resource_path("demo/$src")));

        return ['path' => $path, 'name' => $name, 'size' => Storage::size($path)];
    }

    private static function rec(string $module, string $type, ?Project $project, array $data, ?string $status = null, ?User $by = null): ModuleRecord
    {
        $t = Modules::type($module, $type);
        $data = array_filter($data, fn ($v) => $v !== null);

        return ModuleRecord::create(Modules::derive($t, $data) + [
            'organisation_id' => self::$org->id,
            'project_id' => $project?->id,
            'module' => $module,
            'type' => $type,
            'status' => $status ?? ($t['statuses'][0] ?? null),
            'data' => $data,
            'created_by' => ($by ?? self::$by)->id,
        ]);
    }
}

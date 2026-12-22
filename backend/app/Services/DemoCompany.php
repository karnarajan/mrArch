<?php

namespace App\Services;

use App\Models\BoqItem;
use App\Models\DailyReport;
use App\Models\DailyReportProgress;
use App\Models\Organisation;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Builds a throw-away sample company so people can explore Mr. Arch with real-looking data.
 * Each visitor gets their own copy; copies older than two days are removed.
 */
class DemoCompany
{
    public const KEEP_DAYS = 2;

    public static function purgeOld(): void
    {
        Organisation::where('is_demo', true)->where('created_at', '<', now()->subDays(self::KEEP_DAYS))->get()
            ->each(function ($o) {
                Storage::deleteDirectory("orgs/{$o->id}");
                $o->delete();
            });
    }

    public static function create(): User
    {
        return DB::transaction(function () {
            $org = Organisation::create([
                'name' => 'Sri Murugan Builders (demo)',
                'country' => 'IN',
                'currency' => 'INR',
                'plan' => 'growth',
                'trial_ends_at' => now()->addDays(10),
            ]);
            $org->forceFill(['is_demo' => true, 'modules' => array_keys(config('modules.modules'))])->save();
            $tag = Str::lower(Str::random(6));
            $mk = fn ($name, $role, $phone) => User::create([
                'organisation_id' => $org->id,
                'name' => $name,
                'email' => Str::slug($name, '.').".$tag@demo.mrarch.app",
                'phone' => $phone,
                'role' => $role,
                'password' => Str::random(32),
                'last_login_at' => now()->subHours(rand(1, 30)),
            ]);
            $owner = $mk('Murugan K', 'owner', '98400 12345');
            $pm = $mk('Priya Raman', 'project_manager', '98400 22334');
            $eng = $mk('Karthik S', 'site_engineer', '98400 55667');
            $eng2 = $mk('Arun Prakash', 'site_engineer', '98400 77889');
            $mk('Lakshmi N', 'accountant', '98400 99001');

            self::fill($org, $owner, $pm, [$eng, $eng2]);

            return $owner;
        });
    }

    /**
     * Adds the sample sites, BOQs and two weeks of daily reports to a company.
     * Reports are written by the given engineers and reviewed by the project manager.
     */
    public static function fill(Organisation $org, User $owner, User $pm, array $engineers): void
    {
        $eng = $engineers[0];
        $eng2 = $engineers[1] ?? $engineers[0];
        $villa = self::project($org, $owner, 'Anna Nagar Villa', 'AN-01', 'Mr. Senthil Kumar', 'Anna Nagar West, Chennai', -40, 140, 'active', 6850000,
            'G+1 independent villa, 2,850 sq ft built-up. RCC framed structure with isolated footings.');
        $complex = self::project($org, $owner, 'Gandhipuram Commercial Complex', 'GP-02', 'Kovai Traders Pvt Ltd', 'Gandhipuram, Coimbatore', -75, 290, 'active', 24500000,
            'G+3 shops and offices, 14,200 sq ft. Raft foundation, flat-slab floors.');
        $omr = self::project($org, $owner, 'OMR Apartments Block B', 'OMR-B', 'Sunrise Homes', 'Thoraipakkam, OMR, Chennai', 20, 540, 'planning', 52000000,
            'Stilt + 5, 24 flats. Tender stage; BOQ under preparation.');

        // Tender stage: a first-cut BOQ for estimating, no work yet.
        self::boq($org, $omr, [
            ['1.1', 'Earthwork', 'Excavation for pile caps and plinth beams by machine', 'cum', 2400, 300],
            ['2.1', 'Substructure', 'RCC M30 pile caps and plinth beams incl. shuttering', 'cum', 520, 10600],
            ['2.2', 'Superstructure', 'RCC M30 columns and lift walls incl. shuttering', 'cum', 610, 13200],
            ['2.3', 'Superstructure', 'RCC M25 slabs and beams incl. shuttering', 'cum', 1850, 12000],
            ['2.4', 'Superstructure', 'Fe550D TMT reinforcement, cut, bent and tied', 'MT', 330, 84000],
            ['3.1', 'Masonry', 'AAC block work 200 mm for external walls', 'cum', 980, 6400],
            ['3.2', 'Masonry', 'AAC block work 100 mm partitions', 'cum', 310, 6600],
            ['4.1', 'Finishes', 'Internal plaster 12 mm in CM 1:5 on walls and ceilings', 'sqm', 21500, 290],
            ['4.2', 'Finishes', 'External plaster 20 mm in CM 1:4 with waterproofing', 'sqm', 6800, 380],
            ['4.3', 'Finishes', 'Vitrified tile flooring 800x800 mm', 'sqm', 5200, 1500],
            ['4.4', 'Finishes', 'Interior emulsion paint with putty and primer', 'sqm', 21500, 280],
            ['5.1', 'Services', 'Electrical works for 24 flats complete', 'ls', 1, 4200000],
        ]);

        $villaItems = self::boq($org, $villa, [
            ['1.1', 'Earthwork', 'Excavation for foundation in all soils incl. disposal within 50 m', 'cum', 185, 420],
            ['1.2', 'Earthwork', 'Filling with excavated earth in layers, watered and rammed', 'cum', 95, 220],
            ['2.1', 'Concrete', 'PCC 1:4:8 using 40 mm aggregate below footings', 'cum', 14.5, 6300],
            ['2.2', 'Concrete', 'RCC M25 for footings and pedestals incl. shuttering', 'cum', 38, 10200],
            ['2.3', 'Concrete', 'RCC M25 for columns incl. shuttering', 'cum', 22, 12800],
            ['2.4', 'Concrete', 'RCC M25 for roof slab and beams incl. shuttering', 'cum', 64, 11900],
            ['3.1', 'Steel', 'Fe550D TMT reinforcement, cut, bent and tied', 'MT', 11.8, 84000],
            ['4.1', 'Masonry', 'Brickwork in CM 1:6 for superstructure, 230 mm', 'cum', 118, 8300],
            ['4.2', 'Masonry', 'Brickwork in CM 1:4, 115 mm partition walls', 'sqm', 210, 1080],
            ['5.1', 'Plastering', 'Internal plaster 12 mm in CM 1:5', 'sqm', 920, 285],
            ['5.2', 'Plastering', 'External plaster 18 mm in CM 1:4 with waterproofing', 'sqm', 410, 360],
            ['6.1', 'Flooring', 'Vitrified tiles 600x600 mm on CM 1:4 bed', 'sqm', 265, 1450],
        ]);
        $complexItems = self::boq($org, $complex, [
            ['1.1', 'Earthwork', 'Bulk excavation for raft by machine incl. dewatering', 'cum', 1650, 310],
            ['2.1', 'Concrete', 'PCC M10 levelling course below raft, 100 mm', 'cum', 62, 7000],
            ['2.2', 'Concrete', 'RCC M30 raft foundation incl. shuttering', 'cum', 420, 10400],
            ['2.3', 'Concrete', 'RCC M30 columns and shear walls', 'cum', 185, 13000],
            ['2.4', 'Concrete', 'RCC M30 flat slabs incl. drop panels', 'cum', 610, 12100],
            ['3.1', 'Steel', 'Fe550D TMT reinforcement', 'MT', 96, 83500],
            ['4.1', 'Waterproofing', 'Crystalline waterproofing to raft and retaining walls', 'sqm', 980, 520],
            ['5.1', 'Masonry', 'AAC block work 200 mm in thin-bed mortar', 'cum', 340, 6400],
        ]);

        // Villa: 12 days of reports, footings and columns under way.
        $villaPlan = [
            [12, 'sunny', 'Excavation for footings F1–F6 completed and levels checked.', ['Mason' => 2, 'Helper' => 8], [['1.1', 62]], 'approved'],
            [11, 'sunny', 'Excavation F7–F12. Soil found firm at 1.8 m as per design.', ['Mason' => 2, 'Helper' => 9], [['1.1', 70]], 'approved'],
            [10, 'cloudy', 'Remaining excavation and PCC below F1–F6.', ['Mason' => 3, 'Helper' => 8], [['1.1', 53], ['2.1', 7]], 'approved'],
            [9, 'rain', 'Rain from 2 pm. PCC below F7–F12 completed in the morning.', ['Mason' => 3, 'Helper' => 6], [['2.1', 7.5]], 'approved'],
            [8, 'sunny', 'Footing reinforcement F1–F6 tied and checked by engineer.', ['Bar bender' => 6, 'Helper' => 4], [['3.1', 2.1]], 'approved'],
            [7, 'sunny', 'Footing concrete F1–F6 poured, 19 cum, RMC M25. Cubes taken.', ['Mason' => 4, 'Helper' => 10, 'Carpenter' => 3], [['2.2', 19]], 'approved'],
            [6, 'sunny', 'Curing footings. Reinforcement for F7–F12 in progress.', ['Bar bender' => 6, 'Helper' => 3], [['3.1', 1.9]], 'approved'],
            [5, 'cloudy', 'Footing concrete F7–F12 poured, 19 cum. Column starters fixed.', ['Mason' => 4, 'Helper' => 10, 'Carpenter' => 3], [['2.2', 19]], 'approved'],
            [4, 'sunny', 'Column reinforcement and shuttering, ground floor C1–C8.', ['Bar bender' => 5, 'Carpenter' => 4, 'Helper' => 4], [['3.1', 1.6]], 'approved'],
            [3, 'heavy_rain', 'Heavy rain, work stopped at 11 am. Site dewatered.', ['Helper' => 4], [], 'returned'],
            [2, 'sunny', 'Columns C1–C8 concreted up to plinth, 6 cum. Backfilling started.', ['Mason' => 3, 'Helper' => 8, 'Carpenter' => 2], [['2.3', 6], ['1.2', 30]], 'submitted'],
            [1, 'sunny', 'Backfilling around footings and plinth beam shuttering.', ['Mason' => 2, 'Helper' => 7, 'Carpenter' => 4], [['1.2', 28]], 'submitted'],
            [0, 'sunny', 'Plinth beam reinforcement in progress.', ['Bar bender' => 5, 'Helper' => 3], [['3.1', 1.2]], 'draft'],
        ];
        self::reports($org, $villa, $villaItems, $villaPlan, [$eng, $eng2], $pm);

        $complexPlan = [
            [6, 'sunny', 'Raft excavation by two excavators, dewatering pumps running.', ['Operator' => 2, 'Helper' => 6], [['1.1', 420]], 'approved'],
            [5, 'sunny', 'Excavation continued, 60% done. Shoring on the east side.', ['Operator' => 2, 'Helper' => 8], [['1.1', 510]], 'approved'],
            [4, 'cloudy', 'Excavation complete. Levelling and compaction of base.', ['Operator' => 1, 'Helper' => 10], [['1.1', 380]], 'approved'],
            [3, 'sunny', 'PCC levelling course poured, 62 cum.', ['Mason' => 5, 'Helper' => 12], [['2.1', 62]], 'approved'],
            [2, 'sunny', 'Waterproofing to raft base started. Steel stacking for raft.', ['Applicator' => 4, 'Bar bender' => 8, 'Helper' => 6], [['4.1', 420], ['3.1', 8]], 'submitted'],
            [1, 'windy', 'Raft bottom mesh tying, 40% complete.', ['Bar bender' => 14, 'Helper' => 6], [['3.1', 12]], 'submitted'],
        ];
        self::reports($org, $complex, $complexItems, $complexPlan, [$eng2], $pm);

        DemoModules::fill($org, [$villa, $complex, $omr], $owner, $pm, $engineers);
        DemoModules::reportPhotos($org, $villa, $complex, $eng);
    }

    private static function project(Organisation $org, User $owner, $name, $code, $client, $location, $startOffset, $days, $status, $value, $desc): Project
    {
        return Project::create([
            'organisation_id' => $org->id, 'name' => $name, 'code' => $code, 'client_name' => $client, 'location' => $location,
            'start_date' => today()->addDays($startOffset), 'end_date' => today()->addDays($startOffset + $days),
            'status' => $status, 'contract_value' => $value, 'description' => $desc, 'created_by' => $owner->id,
        ]);
    }

    /** @return array<string,int> item_no => id */
    private static function boq(Organisation $org, Project $project, array $rows): array
    {
        $ids = [];
        foreach ($rows as $i => [$no, $section, $desc, $unit, $qty, $rate]) {
            $ids[$no] = BoqItem::create([
                'organisation_id' => $org->id, 'project_id' => $project->id, 'sort_order' => $i + 1,
                'item_no' => $no, 'section' => $section, 'description' => $desc, 'unit' => $unit, 'quantity' => $qty, 'rate' => $rate,
            ])->id;
        }

        return $ids;
    }

    private static function reports(Organisation $org, Project $project, array $items, array $plan, array $engineers, User $pm): void
    {
        foreach ($plan as $n => [$daysAgo, $weather, $work, $labour, $progress, $status]) {
            $date = today()->subDays($daysAgo);
            $author = $engineers[$n % count($engineers)];
            $report = DailyReport::create([
                'organisation_id' => $org->id, 'project_id' => $project->id, 'report_date' => $date, 'weather' => $weather,
                'work_done' => $work,
                'labour' => collect($labour)->map(fn ($c, $t) => ['trade' => $t, 'count' => $c])->values()->all(),
                'materials' => $n % 3 === 0 ? 'Cement 120 bags (UltraTech PPC), 20 mm aggregate 2 loads received.' : null,
                'equipment' => $n % 2 === 0 ? 'Concrete mixer, needle vibrator x2, water pump' : null,
                'issues' => $weather === 'heavy_rain' ? 'Lost half a day to rain. Need tarpaulins for steel yard.' : null,
                'status' => $status,
                'review_note' => $status === 'returned' ? 'Please add the dewatering hours and pump details.' : ($status === 'approved' && $n % 4 === 0 ? 'Good progress.' : null),
                'created_by' => $author->id,
                'reviewed_by' => in_array($status, ['approved', 'returned']) ? $pm->id : null,
                'submitted_at' => $status === 'draft' ? null : $date->copy()->setTime(18, 30),
                'reviewed_at' => in_array($status, ['approved', 'returned']) ? $date->copy()->addDay()->setTime(10, 0) : null,
            ]);
            foreach ($progress as [$no, $qty]) {
                DailyReportProgress::create([
                    'organisation_id' => $org->id, 'daily_report_id' => $report->id, 'boq_item_id' => $items[$no], 'quantity' => $qty,
                ]);
            }
        }
    }
}

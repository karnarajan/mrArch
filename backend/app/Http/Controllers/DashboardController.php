<?php

namespace App\Http\Controllers;

use App\Models\BoqItem;
use App\Models\DailyReport;
use App\Models\Project;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $withRates = $request->user()->hasPermission('view_rates');

        return response()->json([
            'projects' => Project::where('status', 'active')->count(),
            'reports_today' => DailyReport::whereDate('report_date', today())->count(),
            'waiting_review' => DailyReport::where('status', 'submitted')->count(),
            'boq_value' => $withRates ? round((float) BoqItem::selectRaw('coalesce(sum(quantity * rate), 0) as v')->value('v'), 2) : null,
            'recent_reports' => DailyReport::with(['project:id,name', 'author:id,name'])->orderByDesc('report_date')->orderByDesc('id')
                ->limit(6)->get()->map->toApi(),
        ]);
    }
}

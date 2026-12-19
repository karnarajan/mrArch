<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\User;
use App\Services\DemoCompany;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProjectController extends Controller
{
    public function index(Request $request)
    {
        $q = Project::withCount('dailyReports')
            ->withMax('dailyReports as last_report_date', 'report_date')
            ->orderByRaw("case status when 'active' then 0 when 'planning' then 1 when 'on_hold' then 2 else 3 end")
            ->orderBy('name');
        if ($s = $request->query('status')) {
            $q->where('status', $s);
        }

        return response()->json($q->get()->map->toApi());
    }

    public function show(Project $project)
    {
        $project->loadCount('dailyReports')->loadMax('dailyReports as last_report_date', 'report_date');

        return response()->json($project->toApi());
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $org = $request->user()->organisation;
        $limit = $org->projectLimit();
        if ($limit !== null && Project::whereIn('status', ['planning', 'active', 'on_hold'])->count() >= $limit) {
            throw ValidationException::withMessages(['name' => "Your plan allows $limit open sites. Complete a site or upgrade your plan."]);
        }
        $project = Project::create($data + ['created_by' => $request->user()->id]);

        return response()->json($project->toApi(), 201);
    }

    public function update(Request $request, Project $project)
    {
        $project->update($this->validated($request));

        return response()->json($project->fresh()->toApi());
    }

    /** Fills an empty company with the sample sites, BOQs and reports, to try things out. */
    public function loadSample(Request $request)
    {
        if (Project::exists()) {
            throw ValidationException::withMessages(['sample' => 'Sample data can only be added while your company has no sites.']);
        }
        $me = $request->user();
        $users = User::where('organisation_id', $me->organisation_id)->where('is_active', true)->get();
        $pm = $users->firstWhere('role', 'project_manager') ?? $me;
        $engineers = $users->where('role', 'site_engineer')->values()->all() ?: [$me];
        DemoCompany::fill($me->organisation, $me, $pm, $engineers);

        return response()->json(['ok' => true, 'projects' => Project::count()]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'code' => ['nullable', 'string', 'max:40'],
            'client_name' => ['nullable', 'string', 'max:160'],
            'location' => ['nullable', 'string', 'max:255'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'status' => ['required', Rule::in(array_keys(Project::STATUSES))],
            'contract_value' => ['nullable', 'numeric', 'min:0'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);
    }
}

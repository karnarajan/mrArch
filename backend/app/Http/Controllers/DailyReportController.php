<?php

namespace App\Http\Controllers;

use App\Models\BoqItem;
use App\Models\DailyReport;
use App\Models\DailyReportPhoto;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DailyReportController extends Controller
{
    public function index(Request $request)
    {
        $q = DailyReport::with(['project:id,name', 'author:id,name'])->withCount('photos')
            ->orderByDesc('report_date')->orderByDesc('id');
        foreach (['project_id', 'status'] as $f) {
            if ($v = $request->query($f)) {
                $q->where($f, $v);
            }
        }
        if ($v = $request->query('from')) {
            $q->whereDate('report_date', '>=', $v);
        }
        if ($v = $request->query('to')) {
            $q->whereDate('report_date', '<=', $v);
        }

        return response()->json($q->limit(200)->get()->map->toApi());
    }

    public function show(DailyReport $report)
    {
        return response()->json($this->full($report));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, true);
        Project::findOrFail($data['project_id']);
        if (DailyReport::where('project_id', $data['project_id'])->whereDate('report_date', $data['report_date'])->exists()) {
            throw ValidationException::withMessages(['report_date' => 'This site already has a report for that date. Open it to add to it.']);
        }
        $report = DB::transaction(function () use ($data, $request) {
            $report = DailyReport::create(collect($data)->except('progress')->all() + ['created_by' => $request->user()->id, 'status' => 'draft']);
            $this->syncProgress($report, $data['progress'] ?? []);

            return $report;
        });

        return response()->json($this->full($report), 201);
    }

    public function update(Request $request, DailyReport $report)
    {
        $this->ensureCanEdit($request, $report);
        $data = $this->validated($request, false);
        DB::transaction(function () use ($report, $data) {
            $report->update(collect($data)->except('progress')->all());
            if (array_key_exists('progress', $data)) {
                $this->syncProgress($report, $data['progress'] ?? []);
            }
        });

        return response()->json($this->full($report));
    }

    public function destroy(Request $request, DailyReport $report)
    {
        $this->ensureCanEdit($request, $report);
        abort_unless($report->status === 'draft', 422, 'Only draft reports can be deleted.');
        foreach ($report->photos as $p) {
            Storage::delete($p->path);
        }
        $report->delete();

        return response()->json(['ok' => true]);
    }

    public function submit(Request $request, DailyReport $report)
    {
        $this->ensureCanEdit($request, $report);
        $report->update(['status' => 'submitted', 'submitted_at' => now()]);

        return response()->json($this->full($report));
    }

    public function review(Request $request, DailyReport $report)
    {
        $data = $request->validate(['action' => ['required', 'in:approve,return'], 'note' => ['nullable', 'string', 'max:2000']]);
        if ($report->status !== 'submitted') {
            throw ValidationException::withMessages(['action' => 'Only submitted reports can be reviewed.']);
        }
        if ($data['action'] === 'return' && empty($data['note'])) {
            throw ValidationException::withMessages(['note' => 'Say what needs fixing.']);
        }
        $report->update([
            'status' => $data['action'] === 'approve' ? 'approved' : 'returned',
            'review_note' => $data['note'] ?? null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        return response()->json($this->full($report));
    }

    public function addPhoto(Request $request, DailyReport $report)
    {
        $this->ensureCanEdit($request, $report);
        $data = $request->validate([
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,heic', 'max:10240'],
            'caption' => ['nullable', 'string', 'max:255'],
        ]);
        if ($report->photos()->count() >= 30) {
            throw ValidationException::withMessages(['photo' => 'A report can have up to 30 photos.']);
        }
        $file = $data['photo'];
        $path = $file->store("orgs/{$report->organisation_id}/dpr/{$report->id}");
        $photo = $report->photos()->create([
            'organisation_id' => $report->organisation_id,
            'path' => $path,
            'caption' => $data['caption'] ?? null,
            'size' => $file->getSize(),
            'uploaded_by' => $request->user()->id,
        ]);

        return response()->json($photo->toApi(), 201);
    }

    public function deletePhoto(Request $request, DailyReportPhoto $photo)
    {
        $report = DailyReport::findOrFail($photo->daily_report_id);
        $this->ensureCanEdit($request, $report);
        Storage::delete($photo->path);
        $photo->delete();

        return response()->json(['ok' => true]);
    }

    /** Signed link, no login: lets image tags load private photos. */
    public function photoFile(int $photo)
    {
        $p = DailyReportPhoto::withoutGlobalScopes()->findOrFail($photo);
        abort_unless(Storage::exists($p->path), 404);

        return Storage::response($p->path, null, ['Cache-Control' => 'private, max-age=7200']);
    }

    private function ensureCanEdit(Request $request, DailyReport $report): void
    {
        $user = $request->user();
        $isAuthor = $report->created_by === $user->id && $user->hasPermission('write_dpr');
        if (! $isAuthor && ! $user->hasPermission('approve_dpr')) {
            abort(response()->json(['message' => 'Only the author or a project manager can change this report.', 'code' => 'forbidden'], 403));
        }
        if (! $report->isEditable()) {
            throw ValidationException::withMessages(['status' => 'This report is '.strtolower(DailyReport::STATUSES[$report->status]).' and can no longer be changed.']);
        }
    }

    private function syncProgress(DailyReport $report, array $rows): void
    {
        $report->progress()->delete();
        foreach ($rows as $row) {
            if ((float) $row['quantity'] == 0.0) {
                continue;
            }
            $item = BoqItem::findOrFail($row['boq_item_id']);
            if ($item->project_id !== $report->project_id) {
                throw ValidationException::withMessages(['progress' => 'A BOQ item belongs to another site.']);
            }
            $report->progress()->create([
                'organisation_id' => $report->organisation_id,
                'boq_item_id' => $item->id,
                'quantity' => $row['quantity'],
                'note' => $row['note'] ?? null,
            ]);
        }
    }

    private function validated(Request $request, bool $creating): array
    {
        return $request->validate([
            'project_id' => [$creating ? 'required' : 'prohibited', 'integer'],
            'report_date' => [$creating ? 'required' : 'sometimes', 'date', 'before_or_equal:today'],
            'weather' => ['nullable', Rule::in(['sunny', 'cloudy', 'rain', 'heavy_rain', 'windy'])],
            'work_done' => ['nullable', 'string', 'max:10000'],
            'labour' => ['nullable', 'array', 'max:40'],
            'labour.*.trade' => ['required', 'string', 'max:60'],
            'labour.*.count' => ['required', 'integer', 'min:0', 'max:10000'],
            'materials' => ['nullable', 'string', 'max:5000'],
            'equipment' => ['nullable', 'string', 'max:5000'],
            'issues' => ['nullable', 'string', 'max:5000'],
            'progress' => ['nullable', 'array', 'max:300'],
            'progress.*.boq_item_id' => ['required', 'integer'],
            'progress.*.quantity' => ['required', 'numeric', 'min:0'],
            'progress.*.note' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function full(DailyReport $report): array
    {
        return $report->fresh(['project', 'author', 'reviewer', 'photos'])->toApi(true);
    }
}

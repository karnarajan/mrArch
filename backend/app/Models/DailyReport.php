<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DailyReport extends Model
{
    use BelongsToOrganisation;

    public const STATUSES = ['draft' => 'Draft', 'submitted' => 'Submitted', 'approved' => 'Approved', 'returned' => 'Returned'];

    protected $fillable = ['organisation_id', 'project_id', 'report_date', 'weather', 'work_done', 'labour', 'materials', 'equipment', 'issues',
        'status', 'review_note', 'created_by', 'reviewed_by', 'submitted_at', 'reviewed_at'];

    protected function casts(): array
    {
        return ['report_date' => 'date', 'labour' => 'array', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(DailyReportPhoto::class);
    }

    public function progress(): HasMany
    {
        return $this->hasMany(DailyReportProgress::class);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'returned'], true);
    }

    public function labourTotal(): int
    {
        return (int) collect($this->labour ?? [])->sum(fn ($l) => (int) ($l['count'] ?? 0));
    }

    public function toApi(bool $full = false): array
    {
        $data = [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'project_name' => $this->project?->name,
            'report_date' => $this->report_date->toDateString(),
            'weather' => $this->weather,
            'work_done' => $this->work_done,
            'labour_total' => $this->labourTotal(),
            'status' => $this->status,
            'status_name' => self::STATUSES[$this->status] ?? $this->status,
            'created_by' => $this->created_by,
            'created_by_name' => $this->author?->name,
            'photos_count' => $this->photos_count ?? null,
        ];
        if ($full) {
            $data += [
                'labour' => $this->labour ?? [],
                'materials' => $this->materials,
                'equipment' => $this->equipment,
                'issues' => $this->issues,
                'review_note' => $this->review_note,
                'reviewed_by_name' => $this->reviewer?->name,
                'reviewed_at' => $this->reviewed_at?->toIso8601String(),
                'submitted_at' => $this->submitted_at?->toIso8601String(),
                'photos' => $this->photos->map->toApi()->values(),
                'progress' => $this->progress()->with('boqItem')->get()->map->toApi()->values(),
            ];
        }

        return $data;
    }
}

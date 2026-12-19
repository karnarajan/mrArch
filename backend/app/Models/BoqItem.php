<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganisation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BoqItem extends Model
{
    use BelongsToOrganisation;

    protected $fillable = ['organisation_id', 'project_id', 'sort_order', 'item_no', 'section', 'description', 'unit', 'quantity', 'rate', 'analysis_key'];

    protected function casts(): array
    {
        return ['quantity' => 'float', 'rate' => 'float'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function progress(): HasMany
    {
        return $this->hasMany(DailyReportProgress::class);
    }

    /** Adds executed_qty: work reported in submitted or approved daily reports. */
    public function scopeWithExecuted(Builder $q): Builder
    {
        return $q->addSelect(['executed_qty' => DailyReportProgress::withoutGlobalScopes()
            ->selectRaw('coalesce(sum(daily_report_progress.quantity), 0)')
            ->join('daily_reports', 'daily_reports.id', '=', 'daily_report_progress.daily_report_id')
            ->whereColumn('daily_report_progress.boq_item_id', 'boq_items.id')
            ->whereIn('daily_reports.status', ['submitted', 'approved']),
        ]);
    }

    public function toApi(bool $withRates = true): array
    {
        $qty = (float) $this->quantity;
        $done = (float) ($this->executed_qty ?? 0);
        $data = [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'sort_order' => $this->sort_order,
            'item_no' => $this->item_no,
            'section' => $this->section,
            'description' => $this->description,
            'unit' => $this->unit,
            'quantity' => $qty,
            'executed_qty' => $done,
            'percent' => $qty > 0 ? round(min(100, $done / $qty * 100), 1) : 0,
        ];
        if ($withRates) {
            $data += [
                'rate' => (float) $this->rate,
                'amount' => round($qty * $this->rate, 2),
                'executed_amount' => round(min($done, $qty) * $this->rate, 2),
            ];
        }

        return $data;
    }
}

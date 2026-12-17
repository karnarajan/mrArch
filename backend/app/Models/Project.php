<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    use BelongsToOrganisation;

    public const STATUSES = ['planning' => 'Planning', 'active' => 'Active', 'on_hold' => 'On hold', 'completed' => 'Completed'];

    protected $fillable = ['organisation_id', 'name', 'code', 'client_name', 'location', 'start_date', 'end_date', 'status', 'contract_value', 'description', 'created_by'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'contract_value' => 'decimal:2'];
    }

    public function dailyReports(): HasMany
    {
        return $this->hasMany(DailyReport::class);
    }

    public function boqItems(): HasMany
    {
        return $this->hasMany(BoqItem::class);
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'client_name' => $this->client_name,
            'location' => $this->location,
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'status' => $this->status,
            'status_name' => self::STATUSES[$this->status] ?? $this->status,
            'contract_value' => $this->contract_value,
            'description' => $this->description,
            'reports_count' => $this->daily_reports_count ?? null,
            'last_report_date' => $this->last_report_date ?? null,
        ];
    }
}

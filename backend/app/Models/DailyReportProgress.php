<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyReportProgress extends Model
{
    use BelongsToOrganisation;

    protected $table = 'daily_report_progress';

    protected $fillable = ['organisation_id', 'daily_report_id', 'boq_item_id', 'quantity', 'note'];

    protected function casts(): array
    {
        return ['quantity' => 'float'];
    }

    public function boqItem(): BelongsTo
    {
        return $this->belongsTo(BoqItem::class);
    }

    public function toApi(): array
    {
        return [
            'boq_item_id' => $this->boq_item_id,
            'item_no' => $this->boqItem?->item_no,
            'description' => $this->boqItem?->description,
            'unit' => $this->boqItem?->unit,
            'quantity' => (float) $this->quantity,
            'note' => $this->note,
        ];
    }
}

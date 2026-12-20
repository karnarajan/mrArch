<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModuleRecord extends Model
{
    use BelongsToOrganisation;

    protected $fillable = ['organisation_id', 'project_id', 'module', 'type', 'title', 'status', 'record_date', 'amount', 'data', 'created_by'];

    protected function casts(): array
    {
        return ['data' => 'array', 'record_date' => 'date', 'amount' => 'decimal:2'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function val(string $key, $default = null)
    {
        return $this->data[$key] ?? $default;
    }

    public function num(string $key): float
    {
        return (float) ($this->data[$key] ?? 0);
    }
}

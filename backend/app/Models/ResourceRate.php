<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganisation;
use Illuminate\Database\Eloquent\Model;

class ResourceRate extends Model
{
    use BelongsToOrganisation;

    protected $fillable = ['organisation_id', 'resource_key', 'rate'];

    protected function casts(): array
    {
        return ['rate' => 'float'];
    }
}

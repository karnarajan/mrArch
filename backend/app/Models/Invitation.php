<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganisation;
use Illuminate\Database\Eloquent\Model;

class Invitation extends Model
{
    use BelongsToOrganisation;

    protected $fillable = ['organisation_id', 'invited_by', 'email', 'name', 'role', 'token', 'expires_at', 'accepted_at'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'accepted_at' => 'datetime'];
    }

    public function isUsable(): bool
    {
        return ! $this->accepted_at && $this->expires_at->isFuture();
    }
}

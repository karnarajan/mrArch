<?php

namespace App\Models\Concerns;

use App\Models\Organisation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Every row carries organisation_id. Queries made while a user is signed in only
 * ever see that user's organisation, and new rows are stamped with it.
 */
trait BelongsToOrganisation
{
    public static function bootBelongsToOrganisation(): void
    {
        static::addGlobalScope('organisation', function (Builder $query) {
            $user = auth()->user();
            if ($user && $user->organisation_id) {
                $query->where($query->getModel()->getTable().'.organisation_id', $user->organisation_id);
            }
        });

        static::creating(function ($model) {
            $user = auth()->user();
            if (! $model->organisation_id && $user) {
                $model->organisation_id = $user->organisation_id;
            }
        });
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }
}

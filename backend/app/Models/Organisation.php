<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Organisation extends Model
{
    protected $fillable = ['name', 'country', 'currency', 'plan', 'billing_cycle', 'trial_ends_at', 'paid_until', 'modules'];

    protected function casts(): array
    {
        return ['trial_ends_at' => 'datetime', 'paid_until' => 'datetime', 'is_demo' => 'boolean', 'modules' => 'array'];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }

    /**
     * trial → trial_expired (read-only) → locked, or active → past_due (grace) → locked.
     */
    public function status(?Carbon $now = null): string
    {
        $now ??= now();
        if ($this->paid_until) {
            if ($now->lte($this->paid_until)) {
                return 'active';
            }

            return $now->lte($this->paid_until->copy()->addDays(config('mrarch.grace_days'))) ? 'past_due' : 'locked';
        }
        if ($this->trial_ends_at && $now->lte($this->trial_ends_at)) {
            return 'trial';
        }
        if ($this->trial_ends_at && $now->lte($this->trial_ends_at->copy()->addDays(config('mrarch.read_only_days')))) {
            return 'trial_expired';
        }

        return 'locked';
    }

    public function canWrite(): bool
    {
        return in_array($this->status(), ['trial', 'active', 'past_due'], true);
    }

    public function isOnTrial(): bool
    {
        return in_array($this->status(), ['trial', 'trial_expired'], true) && ! $this->paid_until;
    }

    public function userLimit(): int
    {
        if (! $this->paid_until) {
            return config('mrarch.trial_user_limit');
        }

        return config("mrarch.plans.{$this->plan}.users", config('mrarch.trial_user_limit'));
    }

    public function projectLimit(): ?int
    {
        return $this->paid_until ? config("mrarch.plans.{$this->plan}.projects") : null;
    }

    /** Active users plus invitations still waiting. */
    public function seatsUsed(): int
    {
        return $this->users()->where('is_active', true)->count()
            + $this->invitations()->whereNull('accepted_at')->where('expires_at', '>', now())->count();
    }

    /** Core modules are always on; the others only when switched on for this company. */
    public function hasModule(string $key): bool
    {
        if (array_key_exists($key, config('modules.core'))) {
            return true;
        }

        return array_key_exists($key, config('modules.modules')) && in_array($key, $this->modules ?? [], true);
    }

    public function enabledModules(): array
    {
        return array_values(array_filter(array_keys(config('modules.modules')), fn ($k) => $this->hasModule($k)));
    }

    public function summary(): array
    {
        $status = $this->status();
        $deadline = match ($status) {
            'trial' => $this->trial_ends_at,
            'trial_expired' => $this->trial_ends_at?->copy()->addDays(config('mrarch.read_only_days')),
            'active' => $this->paid_until,
            'past_due' => $this->paid_until?->copy()->addDays(config('mrarch.grace_days')),
            default => null,
        };

        return [
            'id' => $this->id,
            'name' => $this->name,
            'is_demo' => (bool) $this->is_demo,
            'country' => $this->country,
            'currency' => $this->currency,
            'plan' => $this->plan,
            'plan_name' => $this->paid_until ? config("mrarch.plans.{$this->plan}.name") : 'Trial',
            'billing_cycle' => $this->billing_cycle,
            'status' => $status,
            'can_write' => $this->canWrite(),
            'trial_ends_at' => $this->trial_ends_at?->toIso8601String(),
            'paid_until' => $this->paid_until?->toIso8601String(),
            'status_until' => $deadline?->toIso8601String(),
            'days_left' => $deadline ? max(0, (int) ceil(now()->diffInHours($deadline, false) / 24)) : 0,
            'user_limit' => $this->userLimit(),
            'seats_used' => $this->seatsUsed(),
            'modules' => $this->enabledModules(),
        ];
    }
}

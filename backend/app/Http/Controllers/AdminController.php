<?php

namespace App\Http\Controllers;

use App\Models\Organisation;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    public function organisations(Request $request)
    {
        $q = Organisation::withCount('users')->where('is_demo', false)->latest();
        if ($s = $request->query('search')) {
            $q->where('name', 'like', "%$s%");
        }

        return response()->json($q->limit(200)->get()->map(fn ($o) => $o->summary() + [
            'users_count' => $o->users_count,
            'owner' => $o->users()->where('role', 'owner')->first()?->only(['name', 'email', 'phone']),
            'created_at' => $o->created_at->toIso8601String(),
        ]));
    }

    public function extendTrial(Request $request, Organisation $organisation)
    {
        $data = $request->validate(['days' => ['required', 'integer', 'min:1', 'max:90']]);
        $base = $organisation->trial_ends_at && $organisation->trial_ends_at->isFuture() ? $organisation->trial_ends_at : now();
        $organisation->update(['trial_ends_at' => $base->copy()->addDays($data['days'])->endOfDay()]);

        return response()->json($organisation->fresh()->summary());
    }

    /** Records a payment taken outside the app until Razorpay/Stripe are connected. */
    public function markPaid(Request $request, Organisation $organisation)
    {
        $data = $request->validate([
            'plan' => ['required', Rule::in(array_keys(config('mrarch.plans')))],
            'billing_cycle' => ['required', 'in:monthly,annual'],
        ]);
        $base = $organisation->paid_until && $organisation->paid_until->isFuture() ? $organisation->paid_until : now();
        $organisation->update([
            'plan' => $data['plan'],
            'billing_cycle' => $data['billing_cycle'],
            'paid_until' => $base->copy()->addMonths($data['billing_cycle'] === 'annual' ? 12 : 1)->endOfDay(),
        ]);

        return response()->json($organisation->fresh()->summary());
    }
}

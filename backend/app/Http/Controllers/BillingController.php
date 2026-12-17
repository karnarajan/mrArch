<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class BillingController extends Controller
{
    public function show(Request $request)
    {
        $org = $request->user()->organisation;
        $plans = collect(config('mrarch.plans'))->map(fn ($p, $key) => [
            'key' => $key,
            'name' => $p['name'],
            'users' => $p['users'],
            'projects' => $p['projects'],
            'monthly' => $p['price'][$org->currency],
            'annual' => $p['price'][$org->currency] * config('mrarch.annual_months_charged'),
        ])->values();

        return response()->json([
            'organisation' => $org->summary(),
            'plans' => $plans,
            'currency' => $org->currency,
            // Razorpay (India) and Stripe (US) are connected in the paid-launch phase.
            'online_payment' => false,
        ]);
    }
}

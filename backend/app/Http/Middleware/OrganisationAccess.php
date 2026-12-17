<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies the subscription state to every API call:
 * locked → only account and billing; trial expired → read-only (plus exports).
 */
class OrganisationAccess
{
    /** Route names always reachable while signed in. */
    private const ALWAYS = ['me', 'logout', 'billing.show', 'password.change', 'demo.switch'];

    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $user = $request->user();
        if (! $user || ! $user->is_active) {
            return response()->json(['message' => 'Your account is disabled.', 'code' => 'user_disabled'], 403);
        }
        $org = $user->organisation;
        if (! $org) {
            return response()->json(['message' => 'No company for this account.', 'code' => 'no_organisation'], 403);
        }
        if (in_array($request->route()?->getName(), self::ALWAYS, true)) {
            return $next($request);
        }

        $status = $org->status();
        if ($status === 'locked') {
            return response()->json([
                'message' => 'Your subscription has ended. Pay to unlock your company. Your data is kept for 90 days.',
                'code' => 'org_locked',
            ], 402);
        }
        $isRead = $request->isMethodSafe() || $mode === 'export';
        if (! $org->canWrite() && ! $isRead) {
            return response()->json([
                'message' => 'Your trial has ended, so the app is read-only. Choose a plan to keep working.',
                'code' => 'read_only',
            ], 402);
        }

        return $next($request);
    }
}

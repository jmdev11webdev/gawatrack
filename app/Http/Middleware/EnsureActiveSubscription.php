<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveSubscription
{
    /**
     * Allow read-only requests and /billing routes when past_due/canceled;
     * block mutating requests unless the organization has an active subscription.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe() || $request->is('billing', 'billing/*') || $request->routeIs('billing', 'billing.*')) {
            return $next($request);
        }

        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $organization = $user->organization;

        if ($organization === null || ! $organization->hasActiveSubscription()) {
            abort(403, 'Your shop subscription is inactive. Please update your billing to create or modify records.');
        }

        return $next($request);
    }
}

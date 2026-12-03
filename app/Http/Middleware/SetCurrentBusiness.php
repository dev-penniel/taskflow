<?php

namespace App\Http\Middleware;

use App\Models\Business;
use App\Support\BusinessContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class SetCurrentBusiness
{
    /**
     * Resolve the business context for the authenticated user.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $context = app(BusinessContext::class);
        $requestedId = session('current_business_id');
        $business = null;

        if ($requestedId !== null) {
            $business = Business::query()
                ->accessibleBy($user)
                ->whereKey($requestedId)
                ->first();

            if ($business === null) {
                session()->forget('current_business_id');
            }
        }

        if ($business === null) {
            $business = Business::query()
                ->accessibleBy($user)
                ->where('status', 'active')
                ->orderBy('name')
                ->first();
        }

        if ($business === null) {
            $business = Business::query()
                ->accessibleBy($user)
                ->orderBy('name')
                ->first();
        }

        if ($business !== null) {
            session(['current_business_id' => $business->id]);
        }

        $context->set($business);

        View::share('currentBusiness', $business);
        View::share('availableBusinesses', Business::query()
            ->accessibleBy($user)
            ->where('status', 'active')
            ->orderBy('name')
            ->get());

        return $next($request);
    }
}

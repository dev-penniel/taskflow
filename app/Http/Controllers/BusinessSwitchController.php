<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Support\BusinessContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BusinessSwitchController extends Controller
{
    /**
     * Switch the authenticated user's active business.
     */
    public function __invoke(Request $request, Business $business, BusinessContext $context): RedirectResponse
    {
        Gate::authorize('switch', $business);

        $request->session()->put('current_business_id', $business->id);
        $context->set($business);

        return redirect()
            ->back(fallback: route('dashboard'))
            ->with('status', __('You are now working in :business.', ['business' => $business->name]));
    }
}

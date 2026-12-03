<?php

namespace App\Http\Controllers;

use App\Models\Tutorial;
use App\Support\LearningSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TutorialLaunchController extends Controller
{
    /**
     * Start a tutorial and redirect to the page where it makes most sense.
     */
    public function __invoke(Request $request, Tutorial $tutorial): RedirectResponse
    {
        Gate::authorize('view', $tutorial);

        abort_unless(
            LearningSettings::tutorialsEnabled() || $request->user()->can('manage-learning'),
            404,
        );

        $this->rememberTutorial($request, $tutorial, false);

        return redirect()->route($tutorial->startRouteName($request->user()));
    }

    /**
     * Preview a tutorial without storing completion progress.
     */
    public function preview(Request $request, Tutorial $tutorial): RedirectResponse
    {
        Gate::authorize('preview', $tutorial);

        $this->rememberTutorial($request, $tutorial, true);

        return redirect()->route($tutorial->startRouteName($request->user()));
    }

    /**
     * Store the tutorial the player should open on the next page.
     */
    protected function rememberTutorial(Request $request, Tutorial $tutorial, bool $preview): void
    {
        $request->session()->put('tutorial.active_id', $tutorial->id);
        $request->session()->put('tutorial.preview', $preview);
    }
}

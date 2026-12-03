<?php

namespace App\Http\Middleware;

use App\Support\LearningSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureLearningEnabled
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! LearningSettings::knowledgeBaseEnabled() && ! $user?->can('manage-learning')) {
            abort(404);
        }

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use App\Models\BakerySetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOnboardingCompleted
{
    /**
     * Redirect authenticated users to the guided onboarding until completed.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (BakerySetting::current()->onboarding_completed_at === null) {
            return redirect()->route('onboarding');
        }

        return $next($request);
    }
}

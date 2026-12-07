<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class RateLimitApiKey
{
    /**
     * Apply the per-key rate limit (5/min free, 20/min with an active paid
     * period). Must run after AuthenticateApiKey.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $limiterKey = 'api-key:'.$user->id;
        $maxRequests = $user->maxRequestsPerMinute();

        $allowed = RateLimiter::attempt($limiterKey, $maxRequests, fn () => true);

        if (! $allowed) {
            return response()->json(
                ['message' => 'Too many requests'],
                429,
                ['Retry-After' => RateLimiter::availableIn($limiterKey)],
            );
        }

        return $next($request);
    }
}

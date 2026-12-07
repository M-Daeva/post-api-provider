<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiKey
{
    /**
     * Authenticate the request using the X-API-Key header and resolve the
     * owning user onto the request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $plainKey = $request->header('X-API-Key');

        if (! is_string($plainKey) || $plainKey === '') {
            return $this->unauthorized();
        }

        $apiKey = ApiKey::findByPlainKey($plainKey);

        if ($apiKey === null) {
            return $this->unauthorized();
        }

        $user = $apiKey->user;

        /*
         * Record API activity for the 24h inactivity cleanup. Throttled to one
         * write per 30 seconds to avoid hammering the database.
         */
        if ($user->last_api_request_at === null || $user->last_api_request_at->diffInSeconds(now()) > 30) {
            $user->forceFill(['last_api_request_at' => now()])->save();
        }

        $request->setUserResolver(fn () => $user);

        return $next($request);
    }

    private function unauthorized(): JsonResponse
    {
        return response()->json(['message' => 'Unauthorized'], 401);
    }
}

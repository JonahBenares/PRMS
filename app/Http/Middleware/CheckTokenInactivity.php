<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class CheckTokenInactivity
{
    // Inactivity timeout in minutes
    private const TIMEOUT_MINUTES = 120;

    public function handle(Request $request, Closure $next): Response
    {
        $user  = $request->user();
        $token = $user?->currentAccessToken();

        if (!$user || !$token) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $key = 'token_activity_' . $token->getKey();
        $lastActivity = Cache::get($key);

        if ($lastActivity && (time() - $lastActivity) > (self::TIMEOUT_MINUTES * 60)) {
            Cache::forget($key);
            $token->delete();

            return response()->json([
                'message' => 'Session expired due to inactivity.',
            ], 401);
        }

        // Refresh last activity; the TTL cleans up abandoned tokens' entries
        Cache::put($key, time(), now()->addMinutes(self::TIMEOUT_MINUTES));

        return $next($request);
    }
}
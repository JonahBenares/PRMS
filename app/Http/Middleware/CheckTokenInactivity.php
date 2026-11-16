<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class CheckTokenInactivity
{
    private const SESSION_TIMEOUT = 120;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $lastActivity = $request->session()->get('last_activity');

        // Check 30-minute inactivity
        if ($lastActivity && (time() - $lastActivity) > (self::SESSION_TIMEOUT * 60)) {

            auth()->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return response()->json([
                'message' => 'Session expired due to inactivity.',
            ], 401);
        }

        // Update last activity
        $request->session()->put('last_activity', time());

        return $next($request);
    }
}

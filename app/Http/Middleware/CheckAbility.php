<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckAbility
{
    /**
     * Check if the authenticated token has the required ability.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @param  string  ...$abilities
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function handle(Request $request, Closure $next, string ...$abilities): Response
    {
        if (! $request->user() || ! $request->user()->currentAccessToken()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $token = $request->user()->currentAccessToken();

        // If token has '*' ability, it can do everything
        if (in_array('*', $token->abilities)) {
            return $next($request);
        }

        foreach ($abilities as $ability) {
            if (! in_array($ability, $token->abilities)) {
                return response()->json([
                    'success' => false,
                    'message' => "Forbidden. Token lacks required ability: {$ability}.",
                ], 403);
            }
        }

        if ($request->user()->isSuspended()) {
            return response()->json([
                'success' => false,
                'message' => 'Your account has been suspended. Please contact support.',
            ], 403);
        }

        return $next($request);
    }
}
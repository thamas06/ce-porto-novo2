<?php

namespace App\Http\Middleware;

use App\Models\AccessToken;
use Closure;
use Illuminate\Http\Request;

class AuthenticateToken
{
    /** `token:optional` laisse passer un visiteur sans compte. */
    public function handle(Request $request, Closure $next, string $mode = 'required')
    {
        $plain = $request->bearerToken();
        $token = $plain ? AccessToken::with('user.member')->where('token', hash('sha256', $plain))->where('expires_at', '>', now())->first() : null;

        if (! $token || $token->user->status === 'suspended') {
            // Un jeton périmé est toujours refusé, pour que l'application propose de se reconnecter.
            if ($mode === 'optional' && ! $plain) {
                return $next($request);
            }

            return response()->json(['message' => 'Session expirée. Reconnectez-vous.'], 401);
        }

        if (! $token->last_used_at || $token->last_used_at->lt(now()->subMinutes(10))) {
            $token->update(['last_used_at' => now(), 'ip' => $request->ip(), 'expires_at' => now()->addDays(config('eglise.token_days'))]);
        }
        auth()->setUser($token->user);
        $request->attributes->set('access_token', $token);

        return $next($request);
    }
}

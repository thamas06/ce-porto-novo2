<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequireRole
{
    public function handle(Request $request, Closure $next, string $level)
    {
        $user = $request->user();
        $allowed = ['active' => $user->isActive(), 'leader' => $user->isLeader(), 'admin' => $user->isAdmin(), 'super' => $user->isSuper()][$level];
        abort_unless($allowed, 403, $user->status === 'pending' ? 'Votre inscription doit d\'abord être validée par l\'église.' : 'Vous n\'avez pas le droit de faire cela.');

        return $next($request);
    }
}

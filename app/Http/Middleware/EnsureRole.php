<?php

namespace App\Http\Middleware;

use App\Support\RolePermissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if (!$user) {
            abort(403);
        }

        if (!$permissions) {
            return $next($request);
        }

        foreach ($permissions as $permission) {
            foreach (explode('|', $permission) as $candidate) {
                if (RolePermissions::can($user->role, trim($candidate))) {
                    return $next($request);
                }
            }
        }

        abort(403);
    }
}

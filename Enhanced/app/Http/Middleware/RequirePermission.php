<?php

namespace App\Http\Middleware;

use App\Security\AuditLog;
use Closure;
use Illuminate\Http\Request;

/** Use on a route as permission:users.manage. The permissions of each role are in config/security.php. */
class RequirePermission
{
    public function handle(Request $request, Closure $next, string $permission)
    {
        if (!$request->user()?->may($permission)) {
            AuditLog::record('access.denied', ['permission' => $permission, 'path' => $request->path()]);
            abort(403);
        }
        return $next($request);
    }
}

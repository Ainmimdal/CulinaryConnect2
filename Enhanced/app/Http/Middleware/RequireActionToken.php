<?php

namespace App\Http\Middleware;

use App\Security\ActionToken;
use App\Security\AuditLog;
use Closure;
use Illuminate\Http\Request;

/** Use on a route as action:recipe.delete,recipe where "recipe" is the route parameter with the record id. */
class RequireActionToken
{
    public function handle(Request $request, Closure $next, string $action, string $parameter)
    {
        $subject = (string) $request->route()->originalParameter($parameter);
        $token = $request->input('action_token');
        if (!ActionToken::consume(is_string($token) ? $token : null, $action, $subject)) {
            AuditLog::record('csrf.bad_action_token', ['action' => $action, 'subject' => $subject]);
            abort(419);
        }
        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use App\Security\QueryFirewall;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Turns the query firewall on for web requests only. Artisan commands such as migrate still need CREATE and ALTER. */
class AttachQueryFirewall
{
    public function __construct(private QueryFirewall $firewall)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        $this->firewall->attach(DB::connection());
        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use App\Security\AuditLog;
use Closure;
use Illuminate\Http\Request;

/**
 * Extra CSRF check that does not depend on a token. The browser itself says where a request comes from
 * (Sec-Fetch-Site, Origin, Referer) and another web page cannot fake these headers.
 */
class VerifyRequestSource
{
    public function handle(Request $request, Closure $next)
    {
        if (!$request->isMethodSafe() && !$this->fromOurSite($request)) {
            AuditLog::record('csrf.foreign_request', [
                'path' => $request->path(),
                'origin' => $request->headers->get('Origin'),
                'site' => $request->headers->get('Sec-Fetch-Site'),
            ]);
            abort(403);
        }
        return $next($request);
    }

    private function fromOurSite(Request $request): bool
    {
        $site = $request->headers->get('Sec-Fetch-Site');
        if ($site !== null && $site !== 'same-origin') {
            return false;
        }
        $source = $request->headers->get('Origin') ?? $request->headers->get('Referer');
        if (!$source) {
            return $site === 'same-origin'; // no header at all: refuse
        }
        $parts = parse_url($source);
        if (!isset($parts['scheme'], $parts['host'])) {
            return false; // for example "Origin: null" from a sandboxed frame
        }
        $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        return hash_equals($request->getSchemeAndHttpHost(), $origin);
    }
}

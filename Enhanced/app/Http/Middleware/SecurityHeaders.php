<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Vite;

/**
 * Sends a Content Security Policy with a new random nonce on every page. The browser only runs scripts that
 * carry this nonce or come from our own server, so injected <script> and onclick="" code does not run.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $nonce = Vite::useCspNonce(bin2hex(random_bytes(16)));
        $response = $next($request);

        $headers = [
            'Content-Security-Policy' => implode('; ', [
                "default-src 'none'",
                "script-src 'self' 'nonce-$nonce'",
                "style-src 'self' 'nonce-$nonce'",
                "img-src 'self' data:",
                "font-src 'self'",
                "connect-src 'self'",
                "form-action 'self'",
                "base-uri 'none'",
                "frame-ancestors 'none'",
            ]),
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ];
        if ($request->secure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000';
        }
        if (Auth::check()) {
            // The back button must not show private pages after logout.
            $headers['Cache-Control'] = 'no-store, private';
        }
        foreach ($headers as $name => $value) {
            // PictureController already sets a stricter policy for pictures.
            if ($name !== 'Content-Security-Policy' || !$response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }
        header_remove('X-Powered-By');
        return $response;
    }
}

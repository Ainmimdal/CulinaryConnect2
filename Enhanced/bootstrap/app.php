<?php

use App\Http\Middleware\AttachQueryFirewall;
use App\Http\Middleware\GuardSession;
use App\Http\Middleware\RequireActionToken;
use App\Http\Middleware\RequirePermission;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\VerifyRequestSource;
use App\Security\AuditLog;
use App\Security\QueryBlocked;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Our own middleware. It runs on every page.
        $middleware->web(
            prepend: [SecurityHeaders::class, AttachQueryFirewall::class, VerifyRequestSource::class],
            append: [GuardSession::class],
        );
        $middleware->alias([
            'permission' => RequirePermission::class,
            'action' => RequireActionToken::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Never put passwords or codes back into the session after a failed form.
        $exceptions->dontFlash(['old', 'new', 'new_confirmation', 'current_password', 'code']);

        $exceptions->render(function (QueryBlocked $e, Request $request) {
            AuditLog::record('sql.blocked', ['reason' => $e->getMessage(), 'path' => $request->path()]);
            return response()->view('errors.500', [], 500);
        });
        // Never show SQL or driver messages: log them and show a general page.
        $exceptions->render(function (QueryException $e, Request $request) {
            Log::error('Database error', ['message' => $e->getMessage(), 'path' => $request->path()]);
            return response()->view('errors.500', [], 500);
        });
    })->create();

<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Requests reach PHP through the nginx container and, in production, through
        // a Cloudflare tunnel. Both terminate TLS upstream, so without trusted proxies
        // Laravel would see "http", breaking the HMAC signed URLs and secure cookies.
        //
        // Only the dedicated compose subnet is trusted (see networks.app-net in
        // compose.yaml): nginx is the sole peer that reaches PHP, so no other
        // internal host can assert X-Forwarded-* values. Keep both ranges in sync.
        $middleware->trustProxies(
            at: ['172.28.0.0/16'],
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_PROTO,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

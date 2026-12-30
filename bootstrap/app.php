<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\VerifyShopifyWebhook;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(AddSecurityHeaders::class);

        $middleware->alias([
            'shopify.hmac' => VerifyShopifyWebhook::class,
        ]);

        // ログイン画面は Filament のものだけで `login` という名前のルートは無い。既定のままだと、
        // JSON を要求する未ログインのアクセスが RouteNotFoundException で 500 になる
        $middleware->redirectGuestsTo(fn () => route('filament.admin.auth.login'));

        $middleware->validateCsrfTokens(except: [
            'webhooks/shopify/*',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();

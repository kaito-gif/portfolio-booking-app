<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * NFR 5.1「応答ヘッダ」。Filament のパネルは web グループを使わないため、全体のミドルウェアとして掛ける。
 *
 * script-src は指定しない。Livewire / Alpine が eval を必要とし、許可すると制限の意味が薄れるため。
 */
class AddSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        // 予約画面の URL は署名を含むため、外部サイトへはパスとクエリを渡さない
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Content-Security-Policy', "base-uri 'self'; frame-ancestors 'self'; object-src 'none'");

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}

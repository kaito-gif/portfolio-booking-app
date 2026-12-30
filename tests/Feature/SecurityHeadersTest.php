<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** NFR 5.1「応答ヘッダ」。 */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function paths(): array
    {
        return [
            'お客様の照会画面' => ['/r/lookup'],
            '管理画面のログイン' => ['/admin/login'],
            'リダイレクト' => ['/admin/reservations'],
            '存在しないページ' => ['/no-such-page'],
        ];
    }

    #[DataProvider('paths')]
    public function test_security_headers_are_sent(string $path): void
    {
        $this->get($path)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Content-Security-Policy', "base-uri 'self'; frame-ancestors 'self'; object-src 'none'");
    }

    public function test_hsts_is_sent_only_over_https(): void
    {
        $this->get('https://localhost/r/lookup')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
        $this->get('http://localhost/r/lookup')->assertHeaderMissing('Strict-Transport-Security');
    }
}

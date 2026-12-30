<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Admin\Auth\Login;
use App\Models\AuditLog;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * NFR 5.1・設計8.4。IP ごとの制限（1分5回）に当たらないよう、試行ごとに IP を変えて確かめる。
 */
class LoginRateLimitTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct-pass-1234';

    private int $ipSuffix = 0;

    private string $ip = '192.0.2.1';

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // 応答時間を揃えるための待ち（1回0.2秒）は、回数の検証には不要なので省く
        config(['auth.timebox_duration' => 0]);

        // Livewire のテストは接続元を指定できず常に 127.0.0.1 になるため、リクエストごとに差し替える
        $this->app->rebinding('request', fn ($app, Request $request) => $request->server->set('REMOTE_ADDR', $this->ip));
    }

    private function user(string $email, bool $isDemo = false): User
    {
        $user = User::factory()->create(['email' => $email, 'password' => self::PASSWORD, 'role' => UserRole::Staff]);
        $user->is_demo = $isDemo;
        $user->save();

        return $user;
    }

    private function attempt(string $email, string $password = 'wrong-pass-9999', ?string $ip = null): void
    {
        $this->ipSuffix++;
        $this->ip = $ip ?? "192.0.2.{$this->ipSuffix}";

        Livewire::test(Login::class)
            ->fillForm(['email' => $email, 'password' => $password])
            ->call('authenticate');
    }

    private function failures(): int
    {
        return AuditLog::query()->where('action', 'auth.login_failed')->count();
    }

    public function test_account_is_locked_after_five_failures_from_different_ips(): void
    {
        $this->user('staff@example.com');

        foreach (range(1, 5) as $ignored) {
            $this->attempt('staff@example.com');
        }
        $this->attempt('staff@example.com', self::PASSWORD);

        $this->assertGuest();
        $this->assertSame(5, $this->failures());
        $this->assertSame(5, AuditLog::query()->distinct()->count('ip_address'));
    }

    public function test_lock_is_released_after_ten_minutes(): void
    {
        $user = $this->user('staff@example.com');
        foreach (range(1, 5) as $ignored) {
            $this->attempt('staff@example.com');
        }

        $this->travel(9)->minutes();
        $this->attempt('staff@example.com', self::PASSWORD);
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->attempt('staff@example.com', self::PASSWORD);
        $this->assertAuthenticatedAs($user);
    }

    public function test_demo_account_allows_thirty_failures(): void
    {
        $user = $this->user('demo@example.com', isDemo: true);

        foreach (range(1, 29) as $ignored) {
            $this->attempt('demo@example.com');
        }
        $this->attempt('demo@example.com', self::PASSWORD);
        $this->assertAuthenticatedAs($user);
        auth()->logout();

        foreach (range(1, 30) as $ignored) {
            $this->attempt('demo@example.com');
        }
        $this->attempt('demo@example.com', self::PASSWORD);
        $this->assertGuest();
    }

    public function test_spelling_variants_of_the_same_account_share_one_counter(): void
    {
        $this->user('staff@example.com');

        // DB の照合順序は大文字小文字とアクセント記号を区別しないため、どれも同じ利用者に当たる
        foreach (['Staff@example.com', 'stáff@example.com', 'STAFF@example.com', 'stäff@example.com', 'staff@EXAMPLE.com'] as $email) {
            $this->attempt($email);
        }
        $this->attempt('staff@example.com', self::PASSWORD);

        $this->assertGuest();
    }

    public function test_other_accounts_are_not_affected_and_unknown_emails_are_limited_alike(): void
    {
        $user = $this->user('staff@example.com');

        foreach (range(1, 7) as $ignored) {
            $this->attempt('nobody@example.com');
        }
        $this->assertSame(5, $this->failures());

        $this->attempt('staff@example.com', self::PASSWORD);
        $this->assertAuthenticatedAs($user);
    }

    public function test_ip_limit_still_applies_across_accounts(): void
    {
        $user = $this->user('staff@example.com');

        foreach (range(1, 5) as $i) {
            $this->attempt("nobody{$i}@example.com", ip: '198.51.100.7');
        }
        $this->attempt('staff@example.com', self::PASSWORD, ip: '198.51.100.7');
        $this->assertGuest();

        $this->attempt('staff@example.com', self::PASSWORD, ip: '198.51.100.8');
        $this->assertAuthenticatedAs($user);
    }
}

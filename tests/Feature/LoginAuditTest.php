<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Admin\Auth\Login;
use App\Models\AuditLog;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 要件7.4・NFR 5.1「監査ログにログインの成功・失敗の別を記録」。
 */
class LoginAuditTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct-pass-1234';

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function user(): User
    {
        return User::factory()->create([
            'name' => '見本 管理者',
            'email' => 'Audit-Admin@example.com',
            'password' => self::PASSWORD,
            'role' => UserRole::Admin,
        ]);
    }

    private function attempt(string $email, string $password): void
    {
        Livewire::test(Login::class)
            ->fillForm(['email' => $email, 'password' => $password])
            ->call('authenticate');
    }

    public function test_successful_login_is_recorded_once(): void
    {
        $user = $this->user();

        $this->attempt('Audit-Admin@example.com', self::PASSWORD);

        $this->assertAuthenticatedAs($user);
        $log = AuditLog::query()->where('action', 'like', 'auth.%')->sole();
        $this->assertSame('auth.login_succeeded', $log->action);
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame('見本 管理者（管理者）', $log->actor_label);
        $this->assertSame(['email_hash' => hash('sha256', 'audit-admin@example.com')], $log->changes);
        $this->assertSame('127.0.0.1', $log->ip_address);
    }

    public function test_wrong_password_is_recorded_as_failure(): void
    {
        $this->user();

        $this->attempt('Audit-Admin@example.com', 'wrong-pass-9999');

        $this->assertGuest();
        $log = AuditLog::query()->where('action', 'like', 'auth.%')->sole();
        $this->assertSame('auth.login_failed', $log->action);
        $this->assertNull($log->user_id);
        $this->assertSame('guest', $log->actor_label);
        $this->assertSame(['email_hash' => hash('sha256', 'audit-admin@example.com')], $log->changes);
    }

    public function test_unknown_email_is_recorded_as_failure_in_the_same_form(): void
    {
        $this->attempt('nobody@example.com', 'wrong-pass-9999');

        $log = AuditLog::query()->where('action', 'like', 'auth.%')->sole();
        $this->assertSame('auth.login_failed', $log->action);
        $this->assertNull($log->user_id);
        $this->assertSame('guest', $log->actor_label);
    }

    public function test_email_and_password_are_never_stored(): void
    {
        $this->user();

        $this->attempt('Audit-Admin@example.com', 'wrong-pass-9999');
        $this->attempt('Audit-Admin@example.com', self::PASSWORD);

        $this->assertSame(
            ['auth.login_failed', 'auth.login_succeeded'],
            AuditLog::query()->orderBy('id')->pluck('action')->all(),
        );
        $stored = AuditLog::query()->get()->map(fn (AuditLog $log) => $log->getAttributes())->toJson();
        $this->assertStringNotContainsStringIgnoringCase('audit-admin@example.com', $stored);
        $this->assertStringNotContainsString('wrong-pass-9999', $stored);
        $this->assertStringNotContainsString(self::PASSWORD, $stored);
    }

    public function test_session_restored_by_remember_cookie_is_not_recorded_as_login(): void
    {
        $user = $this->user();
        $user->setRememberToken('remember-token-for-test');
        $user->save();

        $guard = Auth::guard('web');
        $cookie = $guard->getRecallerName();

        $this->withCookie($cookie, $user->id.'|remember-token-for-test|'.$guard->hashPasswordForCookie($user->getAuthPassword()))
            ->get('/admin/reservations')
            ->assertOk();

        $this->assertSame(0, AuditLog::query()->where('action', 'like', 'auth.%')->count());
    }
}

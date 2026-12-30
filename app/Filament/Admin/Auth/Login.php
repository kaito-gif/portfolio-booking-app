<?php

namespace App\Filament\Admin\Auth;

use App\Models\User;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Support\Components\Attributes\Exposed;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Support\Facades\RateLimiter;
use SensitiveParameter;

/**
 * NFR 5.1・設計8.4。Filament 標準の IP ごとの制限（1分5回）に、アカウントごとの制限を重ねる。
 * 数えるのは失敗だけにする。公開したデモアカウントは全閲覧者が共有するため、
 * 成功まで数えると普通に見に来た人だけで上限に達してしまう。
 */
class Login extends BaseLogin
{
    private const DECAY_SECONDS = 600;

    private const MAX_FAILURES = 5;

    private const MAX_FAILURES_DEMO = 30;

    #[Exposed]
    public function authenticate(): ?LoginResponse
    {
        $email = $this->data['email'] ?? null;
        $user = is_string($email) ? $this->findUser($email) : null;
        $key = $this->failureKey($user, $email);

        if (RateLimiter::tooManyAttempts($key, $user?->isDemo() ? self::MAX_FAILURES_DEMO : self::MAX_FAILURES)) {
            $this->getRateLimitedNotification(new TooManyRequestsException(
                static::class,
                'authenticate',
                request()->ip(),
                RateLimiter::availableIn($key),
            ))?->send();

            return null;
        }

        $response = parent::authenticate();

        if ($response !== null) {
            RateLimiter::clear($key);
        }

        return $response;
    }

    protected function fireFailedEvent(Guard $guard, ?Authenticatable $user, #[SensitiveParameter] array $credentials): void
    {
        parent::fireFailedEvent($guard, $user, $credentials);

        RateLimiter::hit(
            $this->failureKey($user instanceof User ? $user : null, $credentials['email'] ?? null),
            self::DECAY_SECONDS,
        );
    }

    private function findUser(string $email): ?User
    {
        return User::query()->where('email', $email)->first();
    }

    /**
     * 該当ユーザーがいれば登録済みのメールアドレスで数える。DB の照合順序は大文字小文字や
     * アクセント記号を区別しないため、入力値で数えると表記を変えるだけで制限を逃れられる。
     */
    private function failureKey(?User $user, mixed $email): string
    {
        $email = $user->email ?? (is_string($email) ? $email : '');

        return 'login-email:'.hash('sha256', mb_strtolower($email));
    }
}

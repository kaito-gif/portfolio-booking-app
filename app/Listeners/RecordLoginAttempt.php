<?php

namespace App\Listeners;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;

/**
 * ログイン試行の成功・失敗を監査ログに残す（要件7.4・NFR 5.1・詳細設計5.6）。
 * audit_logs に個人情報を保存しない方針のため、メールアドレスはハッシュ値で記録する。
 */
class RecordLoginAttempt
{
    public function handleLogin(Login $event): void
    {
        // 「ログインしたままにする」による復帰でも Login は発火するが、試行ではないため除く
        if (Auth::guard($event->guard)->viaRemember()) {
            return;
        }

        /** @var User $user */
        $user = $event->user;

        AuditLog::record(
            action: 'auth.login_succeeded',
            actorLabel: "{$user->name}（{$user->role->label()}）",
            changes: ['email_hash' => $this->hashEmail($user->email)],
            userId: $user->id,
        );
    }

    public function handleFailed(Failed $event): void
    {
        // 本人とは確認できていないため、該当ユーザーがいても user_id には入れない
        AuditLog::record(
            action: 'auth.login_failed',
            actorLabel: 'guest',
            changes: ['email_hash' => $this->hashEmail((string) ($event->credentials['email'] ?? ''))],
        );
    }

    private function hashEmail(string $email): string
    {
        return hash('sha256', mb_strtolower($email));
    }
}

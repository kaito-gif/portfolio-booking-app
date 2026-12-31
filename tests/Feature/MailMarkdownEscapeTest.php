<?php

namespace Tests\Feature;

use App\Mail\AdminAlertMail;
use App\Mail\ReservationCancelledMail;
use App\Mail\ReservationConfirmedMail;
use App\Mail\ReservationReminderMail;
use App\Models\Reservation;
use App\Models\Slot;
use App\Models\Workshop;
use Closure;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * メール本文は Markdown で組み立てるため、管理画面で入力した講座名などに書かれた
 * リンクの書式が、本物のリンクとして届かないことを確かめる（設計7章）。
 */
class MailMarkdownEscapeTest extends TestCase
{
    private const INPUT = '[確認はこちら](https://attacker.example/x) ![画像](https://attacker.example/i.png)';

    /** @return array<string, array{Closure(): Mailable}> */
    public static function mailables(): array
    {
        return [
            '予約確定' => [fn () => new ReservationConfirmedMail(new Collection([self::reservation()]))],
            'リマインド' => [fn () => new ReservationReminderMail(self::reservation())],
            'キャンセル完了' => [fn () => new ReservationCancelledMail(self::reservation())],
            '管理者通知' => [fn () => new AdminAlertMail('件名', self::INPUT, 'https://admin.example/')],
        ];
    }

    #[DataProvider('mailables')]
    public function test_markdown_in_input_is_shown_as_plain_text(Closure $mailable): void
    {
        $mail = $mailable();
        $html = $mail->render();

        $this->assertDoesNotMatchRegularExpression('/(href|src)="[^"]*attacker\.example/', $html);
        $mail->assertSeeInHtml(self::INPUT);
        $mail->assertSeeInText(self::INPUT);
    }

    private static function reservation(): Reservation
    {
        $slot = new Slot(['starts_at' => '2026-08-20 10:00:00', 'capacity' => 5]);
        $slot->setRelation('workshop', new Workshop(['name' => self::INPUT, 'duration_minutes' => 90]));

        $reservation = new Reservation(['code' => 'CHK-AAAAA-BBBBB', 'name' => '見本 太郎', 'email' => 'sample+01@example.com']);
        $reservation->setRelation('slot', $slot);

        return $reservation;
    }
}

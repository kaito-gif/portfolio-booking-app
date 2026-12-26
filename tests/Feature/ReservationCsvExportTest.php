<?php

namespace Tests\Feature;

use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Filament\Admin\Resources\Reservations\Pages\ListReservations;
use App\Models\Reservation;
use App\Models\Slot;
use App\Models\User;
use App\Models\Workshop;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** 予約一覧の CSV 出力（詳細設計11.2） */
class ReservationCsvExportTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = '予約番号,講座名,開催日時,氏名,メールアドレス,電話番号,状態,経路,予約日時,チェックイン日時';

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('admin');
        $this->actingAs(User::factory()->create(['role' => UserRole::Staff]));
    }

    public function test_csv_has_bom_header_and_crlf_rows(): void
    {
        $this->reservation('CHK-AAAAA-AAAAA', '山田 太郎');

        $csv = $this->export(Livewire::test(ListReservations::class));

        $this->assertStringStartsWith("\xEF\xBB\xBF".self::HEADER."\r\n", $csv);
        $this->assertStringEndsWith("\r\n", $csv);
        $this->assertSame(0, preg_match('/(?<!\r)\n/', $csv), '改行は CRLF に統一する');

        $rows = $this->rows($csv);
        $this->assertCount(1, $rows);
        $this->assertCount(10, $rows[0]);
        $this->assertSame('CHK-AAAAA-AAAAA', $rows[0][0]);
        $this->assertSame('2026-08-10 10:00', $rows[0][2]);
        $this->assertSame('山田 太郎', $rows[0][3]);
        $this->assertSame(ReservationStatus::Confirmed->label(), $rows[0][6]);
    }

    public function test_csv_escapes_leading_formula_characters(): void
    {
        $this->reservation('CHK-AAAAA-AAAAA', '=1+1');

        $rows = $this->rows($this->export(Livewire::test(ListReservations::class)));

        $this->assertSame("'=1+1", $rows[0][3]);
    }

    public function test_csv_inherits_status_filter(): void
    {
        $this->reservation('CHK-AAAAA-AAAAA', '確定の人');
        $this->reservation('CHK-BBBBB-BBBBB', '取消の人', ReservationStatus::Cancelled);

        $rows = $this->rows($this->export(
            Livewire::test(ListReservations::class)->filterTable('status', [ReservationStatus::Cancelled->value])
        ));

        $this->assertSame(['CHK-BBBBB-BBBBB'], array_column($rows, 0));
    }

    public function test_csv_inherits_search(): void
    {
        $this->reservation('CHK-AAAAA-AAAAA', '山田 太郎');
        $this->reservation('CHK-BBBBB-BBBBB', '佐藤 花子');

        $rows = $this->rows($this->export(
            Livewire::test(ListReservations::class)->searchTable('佐藤')
        ));

        $this->assertSame(['CHK-BBBBB-BBBBB'], array_column($rows, 0));
    }

    private function export(Testable $component): string
    {
        $component->callAction(TestAction::make('exportCsv')->table())->assertFileDownloaded();

        return base64_decode($component->effects['download']['content']);
    }

    /** @return list<list<string>> ヘッダ行を除いたデータ行 */
    private function rows(string $csv): array
    {
        $lines = explode("\r\n", rtrim($csv, "\r\n"));

        return array_map(fn (string $line) => str_getcsv($line, escape: ''), array_slice($lines, 1));
    }

    private function reservation(
        string $code,
        string $name,
        ReservationStatus $status = ReservationStatus::Confirmed,
    ): Reservation {
        $slot = Slot::create([
            'workshop_id' => Workshop::factory()->create()->id,
            'starts_at' => '2026-08-10 10:00:00',
            'capacity' => 5,
        ]);

        // status は $fillable に含めない設計のため forceFill で用意する
        $reservation = (new Reservation)->forceFill([
            'slot_id' => $slot->id,
            'code' => $code,
            'name' => $name,
            'email' => 'test@example.com',
            'phone' => '09011112222',
            'status' => $status,
            'source' => ReservationSource::Manual,
        ]);
        $reservation->save();

        return $reservation;
    }
}

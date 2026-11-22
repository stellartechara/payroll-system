<?php

declare(strict_types=1);

namespace Tests\Unit\Payroll;

use App\Payroll\ProrationCalculator;
use App\Payroll\WorkPattern;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

final class ProrationCalculatorTest extends TestCase
{
    private function month(int $year, int $month): array
    {
        $first = Carbon::create($year, $month, 1)->startOfDay();

        return [$first, $first->copy()->endOfMonth()];
    }

    private function date(?string $date): ?Carbon
    {
        return $date === null ? null : Carbon::parse($date)->startOfDay();
    }

    private function forMonth(string $method, WorkPattern $pattern, ?string $join, ?string $end, int $year = 2026, int $month = 1)
    {
        [$first, $last] = $this->month($year, $month);

        return (new ProrationCalculator($method, $pattern))->forMonth($first, $last, $this->date($join), $this->date($end));
    }

    public function test_bulan_penuh_tidak_diproporsikan(): void
    {
        foreach ([ProrationCalculator::CALENDAR, ProrationCalculator::WORKING_DAYS] as $method) {
            $this->assertTrue($this->forMonth($method, WorkPattern::FiveDay, '2025-03-10', null)->isFull());
            $this->assertTrue($this->forMonth($method, WorkPattern::FiveDay, '2026-01-01', '2026-01-31')->isFull()); // awal dan akhir bulan
            $this->assertTrue($this->forMonth($method, WorkPattern::FiveDay, '2025-06-01', '2026-06-30')->isFull());
        }
    }

    public function test_kalender_masuk_di_tengah_bulan(): void
    {
        $p = $this->forMonth(ProrationCalculator::CALENDAR, WorkPattern::FiveDay, '2026-01-15', null);

        $this->assertSame([17, 31, 17], [$p->numerator, $p->denominator, $p->units]);
        $this->assertSame('17 dari 31 hari kalender', $p->describe());
        $this->assertSame(5_483_871, $p->apply(10_000_000));
    }

    public function test_kalender_berhenti_di_tengah_bulan_dan_masuk_serta_berhenti_di_bulan_yang_sama(): void
    {
        $this->assertSame(10, $this->forMonth(ProrationCalculator::CALENDAR, WorkPattern::FiveDay, '2025-01-01', '2026-01-10')->numerator);
        $this->assertSame(16, $this->forMonth(ProrationCalculator::CALENDAR, WorkPattern::FiveDay, '2026-01-05', '2026-01-20')->numerator);
        $this->assertSame(1, $this->forMonth(ProrationCalculator::CALENDAR, WorkPattern::FiveDay, '2026-01-31', null)->numerator);
    }

    public function test_hari_kerja_pola_5_hari_pembagi_21(): void
    {
        // 15-31 Januari 2026: Kamis 15 sampai Sabtu 31 = 12 hari Senin-Jumat.
        $p = $this->forMonth(ProrationCalculator::WORKING_DAYS, WorkPattern::FiveDay, '2026-01-15', null);

        $this->assertSame([12, 21, 12], [$p->numerator, $p->denominator, $p->units]);
        $this->assertSame('12 hari kerja dari pembagi 21', $p->describe());
        $this->assertSame(5_714_286, $p->apply(10_000_000));
    }

    public function test_hari_kerja_pola_6_hari_pembagi_25(): void
    {
        $p = $this->forMonth(ProrationCalculator::WORKING_DAYS, WorkPattern::SixDay, '2026-01-15', null);

        $this->assertSame([15, 25, 15], [$p->numerator, $p->denominator, $p->units]);
        $this->assertSame(6_000_000, $p->apply(10_000_000));   // tepat 60%
    }

    public function test_hari_kerja_dibatasi_pembagi_sehingga_tidak_melebihi_gaji_penuh(): void
    {
        // Juli 2026 punya 23 hari Senin-Jumat. Masuk 2 Juli = 22 hari kerja, lebih dari pembagi 21.
        $p = $this->forMonth(ProrationCalculator::WORKING_DAYS, WorkPattern::FiveDay, '2026-07-02', null, 2026, 7);

        $this->assertSame(22, $p->units);
        $this->assertSame([21, 21], [$p->numerator, $p->denominator]);
        $this->assertTrue($p->isFull());
        $this->assertSame(10_000_000, $p->apply(10_000_000));
    }

    public function test_hari_kerja_nol_pada_akhir_pekan(): void
    {
        // 31 Januari 2026 adalah hari Sabtu.
        $five = $this->forMonth(ProrationCalculator::WORKING_DAYS, WorkPattern::FiveDay, '2026-01-31', null);
        $six = $this->forMonth(ProrationCalculator::WORKING_DAYS, WorkPattern::SixDay, '2026-01-31', null);

        $this->assertSame(0, $five->numerator);
        $this->assertSame(0, $five->apply(10_000_000));
        $this->assertSame(1, $six->numerator);
    }

    public function test_tanggal_berhenti_sebelum_tanggal_masuk_menghasilkan_nol(): void
    {
        $p = $this->forMonth(ProrationCalculator::CALENDAR, WorkPattern::FiveDay, '2026-01-20', '2026-01-10');

        $this->assertSame(0, $p->numerator);
        $this->assertSame(0, $p->apply(10_000_000));
    }

    public function test_metode_tidak_dikenal_ditolak_dan_hasil_dapat_dicatat(): void
    {
        $p = $this->forMonth(ProrationCalculator::CALENDAR, WorkPattern::FiveDay, '2026-01-15', null);
        $this->assertSame('17 dari 31 hari kalender', $p->toArray()['description']);

        $this->expectException(\InvalidArgumentException::class);
        new ProrationCalculator('ngawur', WorkPattern::FiveDay);
    }
}

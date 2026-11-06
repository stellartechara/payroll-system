<?php

declare(strict_types=1);

namespace Tests\Unit\Payroll;

use App\Payroll\OvertimeCalculator;
use App\Payroll\OvertimeDayType;
use App\Payroll\OvertimeRules;
use App\Payroll\WorkPattern;
use PHPUnit\Framework\TestCase;

final class OvertimeCalculatorTest extends TestCase
{
    // 17.300.000 / 173 = tepat Rp100.000 per jam, supaya angka mudah dicek.
    private const WAGE = 17_300_000;

    private function calc(): OvertimeCalculator
    {
        return new OvertimeCalculator(OvertimeRules::default());
    }

    public function test_tcpay_06_hari_kerja_3_jam_gaji_6_juta(): void
    {
        // 6.000.000 / 173 x (1,5 + 2 + 2) = 190.751 (cocok dengan contoh Online Pajak)
        $this->assertSame(190_751, $this->calc()->calculate(
            6_000_000, OvertimeDayType::Weekday, WorkPattern::FiveDay, 180
        ));
    }

    public function test_hari_kerja_4_jam(): void
    {
        $this->assertSame(750_000, $this->calc()->calculate(
            self::WAGE, OvertimeDayType::Weekday, WorkPattern::SixDay, 240
        )); // 1,5 + 2 + 2 + 2 = 7,5 jam setara
    }

    public function test_hari_kerja_1_jam_30_menit(): void
    {
        $this->assertSame(250_000, $this->calc()->calculate(
            self::WAGE, OvertimeDayType::Weekday, WorkPattern::FiveDay, 90
        )); // 1 jam x 1,5 + 30 menit x 2
    }

    public function test_hari_libur_6_hari_kerja_9_jam(): void
    {
        $this->assertSame(2_100_000, $this->calc()->calculate(
            self::WAGE, OvertimeDayType::Holiday, WorkPattern::SixDay, 540
        )); // 7x2 + 1x3 + 1x4 = 21
    }

    public function test_hari_libur_5_hari_kerja_9_jam(): void
    {
        $this->assertSame(1_900_000, $this->calc()->calculate(
            self::WAGE, OvertimeDayType::Holiday, WorkPattern::FiveDay, 540
        )); // 8x2 + 1x3 = 19
    }

    public function test_tanpa_lembur_hasilnya_nol(): void
    {
        $this->assertSame(0, $this->calc()->calculate(
            self::WAGE, OvertimeDayType::Weekday, WorkPattern::FiveDay, 0
        ));
    }

    public function test_lembur_hari_kerja_melebihi_4_jam_ditolak(): void
    {
        $this->expectException(\DomainException::class);
        $this->calc()->calculate(self::WAGE, OvertimeDayType::Weekday, WorkPattern::FiveDay, 300);
    }
}
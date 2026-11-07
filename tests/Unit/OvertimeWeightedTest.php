<?php

namespace Tests\Unit;

use App\Payroll\OvertimeCalculator;
use App\Payroll\OvertimeDayType;
use App\Payroll\OvertimeRules;
use App\Payroll\WorkPattern;
use PHPUnit\Framework\TestCase;

class OvertimeWeightedTest extends TestCase
{
    private function calc(): OvertimeCalculator
    {
        return new OvertimeCalculator(OvertimeRules::default());
    }

    public function test_akumulasi_10_hari_x_1_jam_adalah_15_jam_setara(): void
    {
        $perDay = $this->calc()->weightedMinutes(OvertimeDayType::Weekday, WorkPattern::FiveDay, 60);
        $this->assertSame(9_000, $perDay); // 60 menit x 150

        // 17.300.000 / 173 = Rp100.000 per jam x 15 jam setara
        $this->assertSame(1_500_000, $this->calc()->payFromWeighted(17_300_000, $perDay * 10));
    }

    public function test_calculate_sama_dengan_weighted_lalu_pay(): void
    {
        $calc = $this->calc();
        $weighted = $calc->weightedMinutes(OvertimeDayType::Holiday, WorkPattern::SixDay, 540);

        $this->assertSame(
            $calc->calculate(17_300_000, OvertimeDayType::Holiday, WorkPattern::SixDay, 540),
            $calc->payFromWeighted(17_300_000, $weighted),
        );
    }

    public function test_batas_harian_berlaku_per_hari(): void
    {
        $this->expectException(\DomainException::class);

        $this->calc()->weightedMinutes(OvertimeDayType::Weekday, WorkPattern::FiveDay, 241);
    }
}

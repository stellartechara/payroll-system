<?php

declare(strict_types=1);

namespace App\Payroll;

final class OvertimeCalculator
{
    private const HOURLY_DIVISOR = 173;

    public function __construct(
        private readonly OvertimeRules $rules,
        private readonly ?int $maxWeekdayMinutes = 240, // batas 4 jam/hari, null = tanpa batas
    ) {
    }

    /** @return int upah lembur dalam rupiah, dibulatkan half-up sekali di akhir */
    public function calculate(int $monthlyWage, OvertimeDayType $day, WorkPattern $pattern, int $minutes): int
    {
        if ($monthlyWage < 0 || $minutes < 0) {
            throw new \InvalidArgumentException('Upah dan durasi lembur tidak boleh negatif.');
        }

        if ($day === OvertimeDayType::Weekday
            && $this->maxWeekdayMinutes !== null
            && $minutes > $this->maxWeekdayMinutes) {
            throw new \DomainException('Lembur hari kerja melebihi batas harian.');
        }

        $remaining = $minutes;
        $weighted = 0; // jumlah (menit x pengali x100)

        foreach ($this->rules->tiersFor($day, $pattern) as $tier) {
            if ($remaining === 0) {
                break;
            }
            $take = $tier['minutes'] === null ? $remaining : min($remaining, $tier['minutes']);
            $weighted += $take * $tier['multiplier_x100'];
            $remaining -= $take;
        }

        // upah = upah bulanan x weighted / (173 jam x 60 menit x 100)
        $denominator = self::HOURLY_DIVISOR * 60 * 100;

        return intdiv($monthlyWage * $weighted + intdiv($denominator, 2), $denominator);
    }
}
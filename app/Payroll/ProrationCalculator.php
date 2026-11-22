<?php

declare(strict_types=1);

namespace App\Payroll;

use Carbon\CarbonInterface;

final class ProrationCalculator
{
    public const CALENDAR = 'calendar';
    public const WORKING_DAYS = 'working_days';

    /** Pembagi upah harian menurut PP 36/2021 Pasal 17. */
    private const DIVISOR_FIVE_DAY = 21;
    private const DIVISOR_SIX_DAY = 25;

    public function __construct(private readonly string $method, private readonly WorkPattern $pattern)
    {
        if (! in_array($method, [self::CALENDAR, self::WORKING_DAYS], true)) {
            throw new \InvalidArgumentException("Metode pro-rata tidak dikenal: {$method}. Pilihan: calendar, working_days.");
        }
    }

    /**
     * @param CarbonInterface $first   hari pertama bulan payroll
     * @param CarbonInterface $last    hari terakhir bulan payroll
     */
    public function forMonth(CarbonInterface $first, CarbonInterface $last, ?CarbonInterface $joinDate, ?CarbonInterface $endDate): Proration
    {
        $monthDays = (int) $first->daysInMonth;
        $yearMonth = $first->format('Y-m');

        $startDay = ($joinDate !== null && $joinDate->format('Y-m') === $yearMonth) ? (int) $joinDate->format('j') : 1;
        $endDay = ($endDate !== null && $endDate->format('Y-m') === $yearMonth) ? (int) $endDate->format('j') : $monthDays;

        if ($startDay === 1 && $endDay === $monthDays) {
            return new Proration($this->method, 1, 1, $monthDays); // bulan penuh
        }

        $employedDays = max(0, $endDay - $startDay + 1);

        if ($this->method === self::CALENDAR) {
            return new Proration(self::CALENDAR, $employedDays, $monthDays, $employedDays);
        }

        $maxWeekday = $this->pattern === WorkPattern::SixDay ? 6 : 5;
        $divisor = $this->pattern === WorkPattern::SixDay ? self::DIVISOR_SIX_DAY : self::DIVISOR_FIVE_DAY;
        $workDays = 0;

        for ($day = $startDay; $day <= $endDay; $day++) {
            if ((int) $first->copy()->day($day)->isoWeekday() <= $maxWeekday) {
                $workDays++;
            }
        }

        return new Proration(self::WORKING_DAYS, min($workDays, $divisor), $divisor, $workDays);
    }
}

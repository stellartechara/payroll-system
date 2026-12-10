<?php

declare(strict_types=1);

namespace App\Payroll;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * THR keagamaan menurut Permenaker 6/2016 untuk pekerja bulanan:
 * masa kerja 12 bulan atau lebih mendapat 1 bulan upah; 1 sampai kurang dari 12 bulan mendapat
 * (masa kerja / 12) x 1 bulan upah; kurang dari 1 bulan tidak berhak. Upah = gaji pokok + tunjangan tetap.
 * Masa kerja dihitung dalam bulan penuh (sisa hari tidak dibulatkan), dan itu pilihan sistem ini.
 */
final class ThrCalculator
{
    public const FULL_MONTHS = 12;
    private const DAYS_AFTER_LEAVING = 30;

    /** Bulan penuh dari tanggal masuk sampai tanggal hari raya. Tanggal 31 dihitung ke akhir bulan yang lebih pendek. */
    public function completedMonths(DateTimeInterface $joinDate, DateTimeInterface $holiday): int
    {
        $join = new DateTimeImmutable($joinDate->format('Y-m-d'));
        $on = new DateTimeImmutable($holiday->format('Y-m-d'));

        if ($on < $join) {
            return 0;
        }

        $months = ((int) $on->format('Y') - (int) $join->format('Y')) * 12 + ((int) $on->format('n') - (int) $join->format('n'));

        if ($this->anniversary($join, $months) > $on) {
            $months--;
        }

        return max(0, $months);
    }

    /**
     * Pekerja yang hubungan kerjanya berakhir dalam 30 hari sebelum hari raya (atau sesudahnya) tetap berhak (Pasal 7).
     * Verifikasi ke teks peraturan sebelum dipakai untuk kasus PHK.
     */
    public function eligible(?DateTimeInterface $endDate, DateTimeInterface $holiday): bool
    {
        if ($endDate === null) {
            return true;
        }

        $limit = (new DateTimeImmutable($holiday->format('Y-m-d')))->modify('-' . self::DAYS_AFTER_LEAVING . ' days');

        return new DateTimeImmutable($endDate->format('Y-m-d')) >= $limit;
    }

    public function amount(int $monthlyWage, int $months): int
    {
        if ($monthlyWage < 0) {
            throw new \InvalidArgumentException('Upah tidak boleh negatif.');
        }

        if ($months < 1) {
            return 0;
        }

        return Money::fraction($monthlyWage, min($months, self::FULL_MONTHS), self::FULL_MONTHS);
    }

    private function anniversary(DateTimeImmutable $join, int $months): DateTimeImmutable
    {
        $firstOfTarget = $join->modify('first day of this month')->modify("+{$months} months");
        $day = min((int) $join->format('j'), (int) $firstOfTarget->format('t'));

        return $firstOfTarget->setDate((int) $firstOfTarget->format('Y'), (int) $firstOfTarget->format('n'), $day);
    }
}

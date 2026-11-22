<?php

declare(strict_types=1);

namespace App\Payroll;

final class Money
{
    /** Persen dalam basis poin (1% = 100). Dibulatkan half-up ke rupiah. */
    public static function percentOf(int $amount, int $basisPoints): int
    {
        if ($amount < 0 || $basisPoints < 0) {
            throw new \InvalidArgumentException('Nilai tidak boleh negatif.');
        }

        return intdiv($amount * $basisPoints + 5000, 10000);
    }

        /** Jumlah x pembilang / penyebut, dibulatkan half-up. */
    public static function fraction(int $amount, int $numerator, int $denominator): int
    {
        if ($amount < 0 || $numerator < 0 || $denominator <= 0) {
            throw new \InvalidArgumentException('Jumlah dan pembilang tidak boleh negatif, penyebut harus positif.');
        }

        return intdiv($amount * $numerator * 2 + $denominator, $denominator * 2);
    }

    /** Jumlah x tarif (bps) x pengali (bps, 10000 = 1x), dibulatkan half-up. */
    public static function rate(int $amount, int $rateBps, int $multiplierBps = 10000): int
    {
        $denominator = 100_000_000;

        return intdiv($amount * $rateBps * $multiplierBps + intdiv($denominator, 2), $denominator);
    }
}
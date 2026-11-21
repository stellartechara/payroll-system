<?php

declare(strict_types=1);

namespace App\Payroll;

/** Biaya jabatan: persen dari bruto, dengan batas per bulan dan per tahun. */
final readonly class JobCostParams
{
    public function __construct(
        public int $rateBps,
        public int $monthlyCap,
        public int $yearlyCap,
    ) {
    }

    public function amount(int $grossYear, int $months): int
    {
        $cap = min($this->yearlyCap, $this->monthlyCap * $months);

        return min(Money::percentOf($grossYear, $this->rateBps), $cap);
    }
}

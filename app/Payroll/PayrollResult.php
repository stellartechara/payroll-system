<?php

declare(strict_types=1);

namespace App\Payroll;

final readonly class PayrollResult
{
    public function __construct(
        public int $grossCash,
        public int $grossTax,
        public int $jht,
        public int $jp,
        public int $health,
        public int $bpjsEmployeeTotal,
        public int $jkk,
        public int $jkm,
        public TerCategory $terCategory,
        public int $terRateBps,
        public int $pph21,
        public int $takeHomePay,
        public bool $noTaxIdPenaltyApplied = false,
    ) {
    }
}
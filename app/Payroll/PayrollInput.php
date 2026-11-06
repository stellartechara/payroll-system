<?php

declare(strict_types=1);

namespace App\Payroll;

final readonly class PayrollInput
{
    public function __construct(
        public string $ptkpStatus,
        public int $grossCash,
        public int $bpjsWageBase,
        public int $jkkJkmWageBase,
        public int $otherDeductions = 0,
        public bool $hasTaxId = true,   // NPWP atau NIK yang valid sebagai identitas pajak
    ) {
    }
}
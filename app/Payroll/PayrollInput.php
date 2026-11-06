<?php

declare(strict_types=1);

namespace App\Payroll;

final readonly class PayrollInput
{
    public function __construct(
        public string $ptkpStatus,
        public int $grossCash,        // penghasilan tunai yang diterima karyawan
        public int $bpjsWageBase,     // basis iuran BPJS karyawan
        public int $jkkJkmWageBase,   // basis JKK/JKM (perlu diverifikasi, lihat catatan)
        public int $otherDeductions = 0,
    ) {
    }
}
<?php

declare(strict_types=1);

namespace App\Payroll;

final readonly class LastPeriodInput
{
    public function __construct(
        public string $ptkpStatus,
        public int $grossYear,        // bruto pajak setahun, sudah termasuk bulan ini
        public int $pensionYear,      // JHT + JP karyawan setahun, sudah termasuk bulan ini
        public int $zakatYear,        // zakat/sumbangan keagamaan wajib (opsional)
        public int $months,           // jumlah masa pajak yang ada penghasilannya, termasuk bulan ini
        public int $withheldBefore,   // PPh 21 yang sudah dipotong pada masa pajak sebelumnya
        public bool $hasTaxId,
    ) {
    }
}

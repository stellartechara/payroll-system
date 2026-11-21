<?php

declare(strict_types=1);

namespace App\Payroll;

final readonly class LastPeriodResult
{
    public function __construct(
        public int $grossYear,
        public int $months,
        public int $jobCost,
        public int $pension,
        public int $zakat,
        public int $netIncome,
        public int $ptkp,
        public int $taxable,           // PKP, dibulatkan ke bawah ke ribuan
        public int $annualTax,
        public int $withheldBefore,
        public int $taxThisPeriod,     // negatif = kelebihan dipotong, dikembalikan kepada karyawan
        public bool $noTaxIdPenaltyApplied,
    ) {
    }

    /** @return array<string, int|bool> */
    public function toArray(): array
    {
        return [
            'gross_year' => $this->grossYear,
            'months' => $this->months,
            'job_cost' => $this->jobCost,
            'pension' => $this->pension,
            'zakat' => $this->zakat,
            'net_income' => $this->netIncome,
            'ptkp' => $this->ptkp,
            'pkp' => $this->taxable,
            'annual_tax' => $this->annualTax,
            'withheld_before' => $this->withheldBefore,
            'tax_this_period' => $this->taxThisPeriod,
            'no_tax_id_penalty' => $this->noTaxIdPenaltyApplied,
        ];
    }
}

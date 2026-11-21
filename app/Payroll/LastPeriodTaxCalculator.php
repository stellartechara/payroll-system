<?php

declare(strict_types=1);

namespace App\Payroll;

/**
 * PPh 21 masa pajak terakhir (PMK 168/2023 Pasal 8, 10, dan 15):
 * pajak setahun dengan tarif Pasal 17 dikurangi pajak yang sudah dipotong sebelumnya.
 * Tidak mencakup penyetahunan bagi kewajiban pajak subjektif yang mulai atau berakhir di tengah tahun.
 */
final class LastPeriodTaxCalculator
{
    public function __construct(
        private readonly ProgressiveTaxTable $table,
        private readonly PtkpParams $ptkp,
        private readonly JobCostParams $jobCost,
        private readonly int $noTaxIdMultiplierBps = 12000,
    ) {
    }

    public function calculate(LastPeriodInput $in): LastPeriodResult
    {
        if ($in->months < 1) {
            throw new \InvalidArgumentException('Jumlah masa pajak minimal 1.');
        }
        if (min($in->grossYear, $in->pensionYear, $in->zakatYear, $in->withheldBefore) < 0) {
            throw new \InvalidArgumentException('Nilai penghasilan, pengurang, dan pajak tidak boleh negatif.');
        }

        $jobCost = $this->jobCost->amount($in->grossYear, $in->months);
        $net = $in->grossYear - $jobCost - $in->pensionYear - $in->zakatYear;
        $ptkp = $this->ptkp->forStatus($in->ptkpStatus);

        // PKP dibulatkan ke bawah sampai ribuan rupiah penuh (Pasal 8 ayat 4).
        $taxable = intdiv(max(0, $net - $ptkp), 1000) * 1000;

        $annual = $this->table->tax($taxable);

        if (! $in->hasTaxId) {
            $annual = Money::rate($annual, 10000, $this->noTaxIdMultiplierBps);
        }

        return new LastPeriodResult(
            grossYear: $in->grossYear,
            months: $in->months,
            jobCost: $jobCost,
            pension: $in->pensionYear,
            zakat: $in->zakatYear,
            netIncome: $net,
            ptkp: $ptkp,
            taxable: $taxable,
            annualTax: $annual,
            withheldBefore: $in->withheldBefore,
            taxThisPeriod: $annual - $in->withheldBefore,
            noTaxIdPenaltyApplied: ! $in->hasTaxId,
        );
    }
}

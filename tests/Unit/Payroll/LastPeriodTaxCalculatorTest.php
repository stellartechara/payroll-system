<?php

declare(strict_types=1);

namespace Tests\Unit\Payroll;

use App\Payroll\JobCostParams;
use App\Payroll\LastPeriodInput;
use App\Payroll\LastPeriodTaxCalculator;
use App\Payroll\ProgressiveTaxTable;
use App\Payroll\PtkpParams;
use PHPUnit\Framework\TestCase;

final class LastPeriodTaxCalculatorTest extends TestCase
{
    private function layers(): array
    {
        return [
            ['upper' => 60_000_000, 'rate_bps' => 500],
            ['upper' => 250_000_000, 'rate_bps' => 1500],
            ['upper' => 500_000_000, 'rate_bps' => 2500],
            ['upper' => 5_000_000_000, 'rate_bps' => 3000],
            ['upper' => null, 'rate_bps' => 3500],
        ];
    }

    private function calculator(int $noTaxIdMultiplierBps = 12000): LastPeriodTaxCalculator
    {
        return new LastPeriodTaxCalculator(
            new ProgressiveTaxTable($this->layers()),
            new PtkpParams(54_000_000, 4_500_000, 4_500_000),
            new JobCostParams(500, 500_000, 6_000_000),
            $noTaxIdMultiplierBps,
        );
    }

    private function input(string $status, int $gross, int $pension, int $months, int $withheld, int $zakat = 0, bool $hasTaxId = true): LastPeriodInput
    {
        return new LastPeriodInput($status, $gross, $pension, $zakat, $months, $withheld, $hasTaxId);
    }

    public function test_contoh_resmi_pmk_168_2023_tuan_a_bekerja_setahun_penuh(): void
    {
        // K/0, bruto setahun Rp450.960.000, iuran pensiun Rp1.200.000, zakat Rp2.400.000,
        // PPh Januari-November Rp50.120.000. Hasil resmi: PPh Desember Rp14.595.000.
        $r = $this->calculator()->calculate($this->input('K/0', 450_960_000, 1_200_000, 12, 50_120_000, 2_400_000));

        $this->assertSame(6_000_000, $r->jobCost);
        $this->assertSame(441_360_000, $r->netIncome);
        $this->assertSame(58_500_000, $r->ptkp);
        $this->assertSame(382_860_000, $r->taxable);
        $this->assertSame(64_715_000, $r->annualTax);
        $this->assertSame(14_595_000, $r->taxThisPeriod);
        $this->assertFalse($r->noTaxIdPenaltyApplied);
    }

    public function test_contoh_resmi_tuan_b_mulai_bekerja_september_lebih_potong(): void
    {
        // TK/0, 4 bulan, bruto Rp62.000.000, iuran pensiun Rp400.000, sudah dipotong Rp3.255.000.
        $r = $this->calculator()->calculate($this->input('TK/0', 62_000_000, 400_000, 4, 3_255_000));

        $this->assertSame(2_000_000, $r->jobCost);   // dibatasi 4 x Rp500.000, bukan 5% x bruto
        $this->assertSame(59_600_000, $r->netIncome);
        $this->assertSame(5_600_000, $r->taxable);
        $this->assertSame(280_000, $r->annualTax);
        $this->assertSame(-2_975_000, $r->taxThisPeriod);
    }

    public function test_contoh_resmi_tuan_d_berhenti_di_tengah_tahun_lebih_potong(): void
    {
        // TK/0, bekerja Januari-Agustus (8 bulan), bruto Rp140.000.000, iuran pensiun Rp800.000, sudah dipotong Rp9.800.000.
        $r = $this->calculator()->calculate($this->input('TK/0', 140_000_000, 800_000, 8, 9_800_000));

        $this->assertSame(4_000_000, $r->jobCost);   // 8 x Rp500.000
        $this->assertSame(135_200_000, $r->netIncome);
        $this->assertSame(81_200_000, $r->taxable);
        $this->assertSame(6_180_000, $r->annualTax);  // 5% x 60 juta + 15% x 21,2 juta
        $this->assertSame(-3_620_000, $r->taxThisPeriod);
    }

    public function test_tanpa_npwp_pajak_setahun_dikali_pengali(): void
    {
        $r = $this->calculator()->calculate($this->input('K/0', 450_960_000, 1_200_000, 12, 50_120_000, 2_400_000, false));

        $this->assertTrue($r->noTaxIdPenaltyApplied);
        $this->assertSame(77_658_000, $r->annualTax);        // 64.715.000 x 120%
        $this->assertSame(27_538_000, $r->taxThisPeriod);
    }

    public function test_batas_lapisan_tarif(): void
    {
        $table = new ProgressiveTaxTable($this->layers());

        $this->assertSame(0, $table->tax(0));
        $this->assertSame(3_000_000, $table->tax(60_000_000));
        $this->assertSame(3_000_150, $table->tax(60_001_000));
        $this->assertSame(31_500_000, $table->tax(250_000_000));
        $this->assertSame(94_000_000, $table->tax(500_000_000));
        $this->assertSame(1_479_000_000, $table->tax(5_100_000_000)); // 5/15/25/30/35%
    }

    public function test_pkp_dibulatkan_ke_bawah_ke_ribuan(): void
    {
        $r = $this->calculator()->calculate($this->input('TK/0', 70_001_234, 0, 12, 0));

        $this->assertSame(3_500_062, $r->jobCost);
        $this->assertSame(12_501_000, $r->taxable);   // 12.501.172 dibulatkan ke bawah
        $this->assertSame(625_050, $r->annualTax);
    }

    public function test_biaya_jabatan_dibatasi_per_bulan_bekerja(): void
    {
        $this->assertSame(500_000, $this->calculator()->calculate($this->input('TK/0', 20_000_000, 0, 1, 0))->jobCost);
        $this->assertSame(3_500_000, $this->calculator()->calculate($this->input('TK/0', 70_000_000, 0, 12, 0))->jobCost); // 5% x 70 juta, di bawah batas
        $this->assertSame(6_000_000, $this->calculator()->calculate($this->input('TK/0', 500_000_000, 0, 12, 0))->jobCost);
    }

    public function test_penghasilan_di_bawah_ptkp_tidak_dikenai_pajak_dan_pajak_dipotong_dikembalikan(): void
    {
        $r = $this->calculator()->calculate($this->input('K/3', 60_000_000, 0, 12, 1_000_000));

        $this->assertSame(0, $r->taxable);
        $this->assertSame(0, $r->annualTax);
        $this->assertSame(-1_000_000, $r->taxThisPeriod);
    }

    public function test_ptkp_per_status(): void
    {
        $ptkp = new PtkpParams(54_000_000, 4_500_000, 4_500_000);

        $this->assertSame(54_000_000, $ptkp->forStatus('TK/0'));
        $this->assertSame(58_500_000, $ptkp->forStatus('TK/1'));
        $this->assertSame(67_500_000, $ptkp->forStatus('TK/3'));
        $this->assertSame(58_500_000, $ptkp->forStatus('K/0'));
        $this->assertSame(63_000_000, $ptkp->forStatus('K/1'));
        $this->assertSame(67_500_000, $ptkp->forStatus('K/2'));
        $this->assertSame(72_000_000, $ptkp->forStatus('k/3'));
    }

    public function test_masukan_tidak_valid_ditolak(): void
    {
        foreach ([
            fn () => (new PtkpParams(1, 1, 1))->forStatus('XYZ'),
            fn () => (new PtkpParams(1, 1, 1))->forStatus('K/4'),
            fn () => $this->calculator()->calculate($this->input('TK/0', 1_000_000, 0, 0, 0)),
            fn () => $this->calculator()->calculate($this->input('TK/0', -1, 0, 1, 0)),
            fn () => new ProgressiveTaxTable([]),
            fn () => new ProgressiveTaxTable([['upper' => 10, 'rate_bps' => 100]]),
            fn () => new ProgressiveTaxTable([['upper' => 10, 'rate_bps' => 100], ['upper' => 5, 'rate_bps' => 200], ['upper' => null, 'rate_bps' => 300]]),
            fn () => (new ProgressiveTaxTable($this->layers()))->tax(-1),
        ] as $i => $action) {
            try {
                $action();
                $this->fail("Kasus #{$i} seharusnya ditolak.");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}

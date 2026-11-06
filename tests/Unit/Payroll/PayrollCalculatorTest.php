<?php

declare(strict_types=1);

namespace Tests\Unit\Payroll;

use App\Payroll\BpjsParams;
use App\Payroll\PayrollCalculator;
use App\Payroll\PayrollInput;
use App\Payroll\TerCategory;
use App\Payroll\TerRateTable;
use PHPUnit\Framework\TestCase;

final class PayrollCalculatorTest extends TestCase
{
    private function bpjsParams(): BpjsParams
    {
        // Angka ilustrasi, wajib diverifikasi ke sumber resmi (lihat SRS bab 10).
        return new BpjsParams(
            jhtEmployeeBps: 200,
            jpEmployeeBps: 100,
            healthEmployeeBps: 100,
            jpWageCap: 10_547_400,
            healthWageCap: 12_000_000,
            jkkBps: 50,
            jkmBps: 30,
        );
    }

    public function test_tcpay_11_kasus_acuan_k0(): void
    {
        // FIXTURE UJI, BUKAN tabel resmi PP 58/2023: hanya satu rentang
        // yang berisi bruto 30.160.000 dengan tarif 13% sesuai contoh DDTCNews.
        $ter = new TerRateTable([
            ['category' => 'A', 'min' => 30_000_000, 'max' => 32_000_000, 'rate_bps' => 1300],
        ]);

        $result = (new PayrollCalculator($this->bpjsParams(), $ter))->calculate(
            new PayrollInput(
                ptkpStatus: 'K/0',
                grossCash: 30_000_000,
                bpjsWageBase: 30_000_000,
                jkkJkmWageBase: 20_000_000,
            )
        );

        $this->assertSame(160_000, $result->jkk + $result->jkm);
        $this->assertSame(30_160_000, $result->grossTax);
        $this->assertSame(TerCategory::A, $result->terCategory);
        $this->assertSame(3_920_800, $result->pph21);
        $this->assertSame(600_000, $result->jht);
        $this->assertSame(105_474, $result->jp);
        $this->assertSame(120_000, $result->health);
        $this->assertSame(25_253_726, $result->takeHomePay);
    }

    public function test_tcpay_01_plafon_bpjs_kesehatan(): void
    {
        $ter = new TerRateTable([
            ['category' => 'A', 'min' => 0, 'max' => null, 'rate_bps' => 500],
        ]);

        $result = (new PayrollCalculator($this->bpjsParams(), $ter))->calculate(
            new PayrollInput('TK/0', 15_000_000, 15_000_000, 15_000_000)
        );

        $this->assertSame(120_000, $result->health); // bukan 150.000
    }

    public function test_tcpay_03_pemetaan_kategori_ter(): void
    {
        $this->assertSame(TerCategory::A, TerCategory::fromPtkp('TK/1'));
        $this->assertSame(TerCategory::B, TerCategory::fromPtkp('K/1'));
        $this->assertSame(TerCategory::C, TerCategory::fromPtkp('K/3'));
    }

    public function test_status_ptkp_tidak_dikenal_ditolak(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TerCategory::fromPtkp('XYZ');
    }
}
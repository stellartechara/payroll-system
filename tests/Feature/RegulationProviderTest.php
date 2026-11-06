<?php

namespace Tests\Feature;

use App\Payroll\OvertimeCalculator;
use App\Payroll\OvertimeDayType;
use App\Payroll\PayrollInput;
use App\Payroll\RegulationProvider;
use App\Payroll\WorkPattern;
use Database\Seeders\RegulationSeeder;
use Database\Seeders\TerRatesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RegulationProviderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (! is_file(database_path('data/ter_rates.csv'))) {
            $this->markTestSkipped('database/data/ter_rates.csv belum ada.');
        }

        $this->seed(RegulationSeeder::class);
        $this->seed(TerRatesSeeder::class); // tabel TER resmi PP 58/2023
    }

    private function calculator()
    {
        return (new RegulationProvider())->calculator(Carbon::parse('2026-01-31'));
    }

    public function test_tcpay_11_dihitung_dari_parameter_dan_tabel_ter_resmi(): void
    {
        $result = $this->calculator()->calculate(
            new PayrollInput('K/0', 30_000_000, 30_000_000, 20_000_000)
        );

        $this->assertSame(1300, $result->terRateBps);
        $this->assertSame(3_920_800, $result->pph21);
        $this->assertSame(25_253_726, $result->takeHomePay);
    }

    public function test_contoh_resmi_penjelasan_pp_58_2023(): void
    {
        // Penjelasan Pasal 2 ayat (1): K/0, penghasilan bruto Rp10.000.000
        // dipotong TER kategori A 2% = Rp200.000.
        $result = $this->calculator()->calculate(
            new PayrollInput('K/0', 10_000_000, 10_000_000, 0)
        );

        $this->assertSame(200, $result->terRateBps);
        $this->assertSame(200_000, $result->pph21);
    }

    public function test_tarif_berbeda_per_kategori_ter_pada_bruto_yang_sama(): void
    {
        // Bruto Rp12.000.000: kategori A 4%, kategori B 3%, kategori C 2% (Lampiran A, B, C).
        $calc = $this->calculator();

        $this->assertSame(400, $calc->calculate(new PayrollInput('TK/0', 12_000_000, 12_000_000, 0))->terRateBps);
        $this->assertSame(300, $calc->calculate(new PayrollInput('K/1', 12_000_000, 12_000_000, 0))->terRateBps);
        $this->assertSame(200, $calc->calculate(new PayrollInput('K/3', 12_000_000, 12_000_000, 0))->terRateBps);
    }

    public function test_batas_rentang_di_atas_x_sampai_dengan_y(): void
    {
        $calc = $this->calculator();

        // Kategori A: sampai dengan Rp5.400.000 = 0%; di atasnya 0,25%.
        $this->assertSame(0, $calc->calculate(new PayrollInput('TK/0', 5_400_000, 5_400_000, 0))->terRateBps);
        $this->assertSame(25, $calc->calculate(new PayrollInput('TK/0', 5_400_001, 5_400_001, 0))->terRateBps);
    }

    public function test_tcpay_10_parameter_berversi_mengikuti_tanggal_berlaku(): void
    {
        DB::table('regulation_parameters')->insert([
            'key' => 'bpjs.health_wage_cap', 'value' => '15000000',
            'effective_from' => '2026-07-01', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $provider = new RegulationProvider();

        $this->assertSame(12_000_000, $provider->bpjsParams(Carbon::parse('2026-06-30'))->healthWageCap);
        $this->assertSame(15_000_000, $provider->bpjsParams(Carbon::parse('2026-07-31'))->healthWageCap);
    }
        public function test_aturan_lembur_dibaca_dari_database(): void
    {
        $rules = (new RegulationProvider())->overtimeRules(Carbon::parse('2026-03-01'));

        $pay = (new OvertimeCalculator($rules))->calculate(
            17_300_000, OvertimeDayType::Holiday, WorkPattern::SixDay, 540
        );

        $this->assertSame(2_100_000, $pay);
    }

    public function test_tanggal_sebelum_aturan_berlaku_ditolak(): void
    {
        $this->expectException(\RuntimeException::class);

        (new RegulationProvider())->bpjsParams(Carbon::parse('2025-12-31'));
    }
}
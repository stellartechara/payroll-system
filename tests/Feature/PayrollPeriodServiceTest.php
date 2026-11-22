<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use App\Payroll\PayrollPeriodService;
use Database\Seeders\RegulationSeeder;
use Database\Seeders\TerRatesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PayrollPeriodServiceTest extends TestCase
{
    use RefreshDatabase;

    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();

        if (! is_file(database_path('data/ter_rates.csv'))) {
            $this->markTestSkipped('database/data/ter_rates.csv belum ada.');
        }

        $this->seed(RegulationSeeder::class);
        $this->seed(TerRatesSeeder::class);
        $this->userId = User::factory()->create()->id;
    }

    private function position(int $base, int $allowance): Position
    {
        return Position::create(['name' => "Pos-{$base}", 'base_salary' => $base, 'fixed_allowance' => $allowance]);
    }

    private function employee(Position $position, string $nik, array $overrides = []): Employee
    {
        return Employee::create(array_merge([
            'position_id' => $position->id,
            'employee_number' => 'EMP-' . $nik,
            'name' => 'Karyawan ' . $nik,
            'join_date' => '2025-01-05',
            'ptkp_status' => 'K/0',
            'nik_ktp' => $nik,
            'npwp' => '12.345.678.9-012.000',
            'bank_name' => 'BCA',
            'bank_account' => '1234567890',
            'bank_holder' => 'Pemilik',
        ], $overrides));
    }

    private function period(string $status = 'draft'): int
    {
        return DB::table('payroll_periods')->insertGetId([
            'year' => 2026, 'month' => 1, 'status' => $status,
            'created_by' => $this->userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function overtime(int $periodId, Employee $employee, string $date, string $type, int $minutes): void
    {
        DB::table('overtime_entries')->insert([
            'period_id' => $periodId, 'employee_id' => $employee->id,
            'work_date' => $date, 'day_type' => $type, 'minutes' => $minutes,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function item(int $periodId, Employee $employee): object
    {
        return DB::table('payroll_items')
            ->where('period_id', $periodId)->where('employee_id', $employee->id)->first();
    }

    public function test_tcpay_11_end_to_end_dari_database(): void
    {
        $employee = $this->employee($this->position(20_000_000, 10_000_000), '3301000000000001');
        $periodId = $this->period();

        $warnings = app(PayrollPeriodService::class)->run($periodId);

        $item = $this->item($periodId, $employee);
        $this->assertSame([], $warnings);
        $this->assertEquals(30_000_000, $item->gross_cash);
        $this->assertEquals(30_160_000, $item->gross_tax);
        $this->assertEquals(825_474, $item->bpjs_employee);
        $this->assertEquals(160_000, $item->bpjs_company);
        $this->assertEquals(3_920_800, $item->pph21);
        $this->assertEquals(25_253_726, $item->take_home_pay);
    }

    public function test_lembur_bonus_dan_potongan_masuk_perhitungan(): void
    {
        // 17.300.000 / 173 = Rp100.000 per jam. Lembur hari kerja 90 menit = Rp250.000.
        $employee = $this->employee($this->position(17_300_000, 0), '3301000000000002', ['ptkp_status' => 'TK/0']);
        $periodId = $this->period();

        DB::table('monthly_variables')->insert([
            'period_id' => $periodId, 'employee_id' => $employee->id,
            'bonus' => 500_000, 'penalty' => 50_000, 'cash_advance' => 300_000,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->overtime($periodId, $employee, '2026-01-12', 'weekday', 90);

        app(PayrollPeriodService::class)->run($periodId);

        $item = $this->item($periodId, $employee);
        // gross_cash = 17.300.000 + 250.000 + 500.000
        $this->assertEquals(18_050_000, $item->gross_cash);
        // + JKK 86.500 + JKM 51.900
        $this->assertEquals(18_188_400, $item->gross_tax);
        // kategori A, 16.950.000 < bruto <= 19.750.000 = 8%
        $this->assertEquals(1_455_072, $item->pph21);
        // JHT 346.000 + JP 105.474 + Kesehatan 120.000
        $this->assertEquals(571_474, $item->bpjs_employee);
        $this->assertEquals(15_673_454, $item->take_home_pay);
    }

    public function test_lembur_dihitung_per_hari_bukan_dijumlah_sebulan(): void
    {
        // 10 hari kerja x 1 jam. Per hari: 1 jam x 1,5 = Rp150.000, jadi total Rp1.500.000.
        // (Jika salah dijumlah sebulan: 1,5 + 9 x 2 jam = Rp1.950.000.)
        $employee = $this->employee($this->position(17_300_000, 0), '3301000000000006');
        $periodId = $this->period();

        foreach (['12', '13', '14', '15', '16', '19', '20', '21', '22', '23'] as $day) {
            $this->overtime($periodId, $employee, "2026-01-{$day}", 'weekday', 60);
        }

        $warnings = app(PayrollPeriodService::class)->run($periodId);

        $this->assertSame([], $warnings);
        $this->assertEquals(18_800_000, $this->item($periodId, $employee)->gross_cash);
    }

    public function test_lembur_hari_libur_pola_6_hari_kerja(): void
    {
        config(['payroll.work_pattern' => '6']);

        $employee = $this->employee($this->position(17_300_000, 0), '3301000000000007');
        $periodId = $this->period();
        $this->overtime($periodId, $employee, '2026-01-18', 'holiday', 540); // 7x2 + 1x3 + 1x4 = 21 jam setara

        app(PayrollPeriodService::class)->run($periodId);

        $this->assertEquals(19_400_000, $this->item($periodId, $employee)->gross_cash); // 17.300.000 + 2.100.000
    }

    public function test_lembur_hari_kerja_lebih_dari_4_jam_sehari_ditolak(): void
    {
        $employee = $this->employee($this->position(17_300_000, 0), '3301000000000008');
        $periodId = $this->period();
        $this->overtime($periodId, $employee, '2026-01-12', 'weekday', 300);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('melebihi batas harian');

        app(PayrollPeriodService::class)->run($periodId);
    }

    public function test_tanggal_lembur_di_luar_periode_ditolak(): void
    {
        $employee = $this->employee($this->position(17_300_000, 0), '3301000000000009');
        $periodId = $this->period();
        $this->overtime($periodId, $employee, '2026-02-03', 'weekday', 60);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('di luar periode');

        app(PayrollPeriodService::class)->run($periodId);
    }

    public function test_lembur_lebih_dari_18_jam_seminggu_diberi_peringatan(): void
    {
        $employee = $this->employee($this->position(17_300_000, 0), '3301000000000010');
        $periodId = $this->period();

        foreach (['05', '06', '07', '08', '09'] as $day) { // Senin-Jumat, 5 x 4 jam = 20 jam
            $this->overtime($periodId, $employee, "2026-01-{$day}", 'weekday', 240);
        }

        $warnings = app(PayrollPeriodService::class)->run($periodId);

        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('18 jam', $warnings[0]);
    }

    public function test_hanya_status_draft_yang_boleh_dihitung(): void
    {
        $this->employee($this->position(10_000_000, 0), '3301000000000003');

        $this->expectException(\DomainException::class);
        app(PayrollPeriodService::class)->run($this->period('verified'));
    }

    public function test_hitung_ulang_menggantikan_hasil_lama(): void
    {
        $this->employee($this->position(10_000_000, 0), '3301000000000004');
        $periodId = $this->period();

        app(PayrollPeriodService::class)->run($periodId);
        app(PayrollPeriodService::class)->run($periodId);

        $this->assertSame(1, DB::table('payroll_items')->where('period_id', $periodId)->count());
    }

    public function test_karyawan_masuk_tengah_bulan_diberi_peringatan(): void
    {
        $this->employee($this->position(10_000_000, 0), '3301000000000005', ['join_date' => '2026-01-15']);

        $warnings = app(PayrollPeriodService::class)->run($this->period());

        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('proporsional', $warnings[0]);
    }
}

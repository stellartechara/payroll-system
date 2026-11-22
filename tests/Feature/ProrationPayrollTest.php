<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use App\Payroll\PayrollInputsFingerprint;
use App\Payroll\PayrollPeriodService;
use Database\Seeders\RegulationSeeder;
use Database\Seeders\TaxLastPeriodSeeder;
use Database\Seeders\TerRatesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProrationPayrollTest extends TestCase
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
        $this->seed(TaxLastPeriodSeeder::class);
        $this->userId = User::factory()->create()->id;
    }

    private function employee(array $overrides = []): Employee
    {
        $position = Position::firstOrCreate(['name' => 'Staff'], ['base_salary' => 10_000_000, 'fixed_allowance' => 2_000_000]);

        return Employee::create(array_merge([
            'position_id' => $position->id, 'employee_number' => 'EMP-1', 'name' => 'Karyawan Satu',
            'join_date' => '2026-01-15', 'ptkp_status' => 'TK/0', 'nik_ktp' => '3301000000000001',
            'npwp' => '123456789012000', 'bank_name' => 'BCA', 'bank_account' => '1234567890', 'bank_holder' => 'Pemilik',
        ], $overrides));
    }

    private function newPeriod(): int
    {
        return DB::table('payroll_periods')->insertGetId([
            'year' => 2026, 'month' => 1, 'status' => 'draft',
            'created_by' => $this->userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function run_(int $periodId): array
    {
        return app(PayrollPeriodService::class)->run($periodId);
    }

    private function item(int $periodId, int $employeeId): object
    {
        return DB::table('payroll_items')->where('period_id', $periodId)->where('employee_id', $employeeId)->first();
    }

    private function lines(object $item): array
    {
        return DB::table('payroll_item_lines')->where('item_id', $item->id)->pluck('amount', 'label')->map(fn ($v) => (int) $v)->all();
    }

    private function hasWarning(array $warnings, string $needle): bool
    {
        foreach ($warnings as $warning) {
            if (str_contains($warning, $needle)) {
                return true;
            }
        }

        return false;
    }

    public function test_metode_kalender_masuk_15_januari(): void
    {
        $employee = $this->employee();
        $periodId = $this->newPeriod();

        $warnings = $this->run_($periodId);
        $item = $this->item($periodId, $employee->id);
        $lines = $this->lines($item);

        $this->assertTrue($this->hasWarning($warnings, 'proporsional (17 dari 31 hari kalender)'));
        $this->assertSame(5_483_871, $lines['Gaji pokok (proporsional 17 dari 31 hari kalender)']);
        $this->assertSame(1_096_774, $lines['Tunjangan tetap (proporsional 17 dari 31 hari kalender)']);

        $this->assertEquals(6_580_645, $item->gross_cash);
        $this->assertEquals(6_624_516, $item->gross_tax);        // + JKK 27.419 + JKM 16.452 dari gaji pokok proporsional
        $this->assertEquals(263_225, $item->bpjs_employee);      // JHT 131.613 + JP 65.806 + Kesehatan 65.806
        $this->assertEquals(66_245, $item->pph21);               // TER A 1%
        $this->assertEquals(6_251_175, $item->take_home_pay);

        $snapshot = json_decode($item->params_snapshot, true);
        $this->assertSame(17, $snapshot['proration']['numerator']);
        $this->assertSame('calendar', $snapshot['proration']['method']);
    }

    public function test_metode_hari_kerja_pola_5_hari(): void
    {
        config(['payroll.prorate_method' => 'working_days']);
        $employee = $this->employee();
        $periodId = $this->newPeriod();

        $warnings = $this->run_($periodId);
        $item = $this->item($periodId, $employee->id);

        $this->assertTrue($this->hasWarning($warnings, '12 hari kerja dari pembagi 21'));
        $this->assertEquals(6_857_143, $item->gross_cash);
        $this->assertEquals(86_286, $item->pph21);                // TER A 1,25%
        $this->assertEquals(6_496_572, $item->take_home_pay);
    }

    public function test_metode_hari_kerja_pola_6_hari(): void
    {
        config(['payroll.prorate_method' => 'working_days', 'payroll.work_pattern' => '6']);
        $employee = $this->employee();
        $periodId = $this->newPeriod();

        $this->run_($periodId);
        $item = $this->item($periodId, $employee->id);

        $this->assertEquals(7_200_000, $item->gross_cash);        // 15/25 = 60% dari 12.000.000
        $this->assertEquals(90_600, $item->pph21);
        $this->assertEquals(6_821_400, $item->take_home_pay);
    }

    public function test_karyawan_berhenti_di_tengah_bulan_dihitung_proporsional(): void
    {
        $employee = $this->employee(['join_date' => '2025-01-06', 'end_date' => '2026-01-10']);
        $periodId = $this->newPeriod();

        $warnings = $this->run_($periodId);
        $item = $this->item($periodId, $employee->id);

        $this->assertTrue($this->hasWarning($warnings, 'proporsional (10 dari 31 hari kalender)'));
        $this->assertEquals(3_870_967, $item->gross_cash);        // 3.225.806 + 645.161
        $this->assertSame(10, json_decode($item->params_snapshot, true)['proration']['numerator']);
    }

    public function test_lembur_tetap_memakai_upah_penuh_sebulan(): void
    {
        $employee = $this->employee();
        $periodId = $this->newPeriod();

        DB::table('overtime_entries')->insert([
            'period_id' => $periodId, 'employee_id' => $employee->id, 'work_date' => '2026-01-20',
            'day_type' => 'weekday', 'minutes' => 90, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->run_($periodId);
        $item = $this->item($periodId, $employee->id);

        // 12.000.000 / 173 x 2,5 jam setara = 173.410 (jika memakai upah proporsional hasilnya hanya 95.096).
        $this->assertSame(173_410, $this->lines($item)['Lembur']);
        $this->assertEquals(6_580_645 + 173_410, $item->gross_cash);
    }

    public function test_bulan_penuh_tidak_berubah_dan_tidak_diberi_peringatan(): void
    {
        $employee = $this->employee(['join_date' => '2025-03-10']);
        $periodId = $this->newPeriod();

        $warnings = $this->run_($periodId);
        $item = $this->item($periodId, $employee->id);
        $lines = $this->lines($item);

        $this->assertSame([], $warnings);
        $this->assertSame(10_000_000, $lines['Gaji pokok']);
        $this->assertSame(2_000_000, $lines['Tunjangan tetap']);
        $this->assertEquals(12_000_000, $item->gross_cash);
        $this->assertArrayNotHasKey('proration', json_decode($item->params_snapshot, true));
    }

    public function test_metode_tidak_dikenal_menggagalkan_perhitungan_tanpa_meninggalkan_data(): void
    {
        $this->employee();
        $periodId = $this->newPeriod();

        config(['payroll.prorate_method' => 'ngawur']);

        try {
            $this->run_($periodId);
            $this->fail('Seharusnya ditolak.');
        } catch (\InvalidArgumentException) {
            $this->assertSame(0, DB::table('payroll_items')->where('period_id', $periodId)->count());
        }
    }

    public function test_mengganti_metode_membuat_payroll_draft_perlu_dihitung_ulang(): void
    {
        $this->employee();
        $periodId = $this->newPeriod();
        $fingerprint = app(PayrollInputsFingerprint::class);

        $before = $fingerprint->forPeriod($periodId);
        config(['payroll.prorate_method' => 'working_days']);

        $this->assertNotSame($before, $fingerprint->forPeriod($periodId));
    }
}

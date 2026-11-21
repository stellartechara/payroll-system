<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use App\Payroll\PayrollPeriodService;
use App\Payroll\PayslipBuilder;
use Database\Seeders\RegulationSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\TaxLastPeriodSeeder;
use Database\Seeders\TerRatesSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LastPeriodPayrollTest extends TestCase
{
    use RefreshDatabase;

    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();

        if (! is_file(database_path('data/ter_rates.csv'))) {
            $this->markTestSkipped('database/data/ter_rates.csv belum ada.');
        }

        $this->seed(RolesSeeder::class);
        $this->seed(RegulationSeeder::class);
        $this->seed(TerRatesSeeder::class);
        $this->seed(TaxLastPeriodSeeder::class);
        $this->userId = User::factory()->create()->id;
    }

    private function employee(int $base, int $allowance, string $nik, array $overrides = []): Employee
    {
        $position = Position::firstOrCreate(['name' => "Pos-{$base}-{$allowance}"], ['base_salary' => $base, 'fixed_allowance' => $allowance]);

        return Employee::create(array_merge([
            'position_id' => $position->id, 'employee_number' => 'EMP-' . $nik, 'name' => 'Karyawan ' . substr($nik, -2),
            'join_date' => '2025-01-06', 'ptkp_status' => 'K/0', 'nik_ktp' => $nik,
            'npwp' => '123456789012000', 'bank_name' => 'BCA', 'bank_account' => '1234567890', 'bank_holder' => 'Pemilik',
        ], $overrides));
    }

    /** Hasil payroll bulan sebelumnya. Item diisi saat periode masih draft (trigger), baru status dinaikkan. */
    private function priorMonth(int $month, int $employeeId, int $grossTax, int $pph, int $pension, string $status = 'paid'): void
    {
        $periodId = DB::table('payroll_periods')->insertGetId([
            'year' => 2026, 'month' => $month, 'status' => 'draft',
            'created_by' => $this->userId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('payroll_items')->insert([
            'period_id' => $periodId, 'employee_id' => $employeeId,
            'gross_cash' => $grossTax, 'gross_tax' => $grossTax, 'bpjs_employee' => 0, 'bpjs_company' => 0,
            'pension_employee' => $pension, 'pph21' => $pph, 'other_deductions' => 0, 'take_home_pay' => $grossTax - $pph,
            'params_snapshot' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);

        if ($status !== 'draft') {
            DB::table('payroll_periods')->where('id', $periodId)->update(['status' => $status]);
        }
    }

    /** Januari sampai November pada contoh resmi PMK 168/2023 (bruto dan PPh TER per bulan). */
    private function officialYear(int $employeeId): void
    {
        $gross = [30_080_000, 35_080_000, 30_080_000, 30_080_000, 35_080_000, 30_080_000, 50_080_000, 30_080_000, 30_080_000, 30_080_000, 30_080_000];
        $pph = [3_910_400, 4_911_200, 3_910_400, 3_910_400, 4_911_200, 3_910_400, 9_014_400, 3_910_400, 3_910_400, 3_910_400, 3_910_400];

        foreach ($gross as $i => $g) {
            $this->priorMonth($i + 1, $employeeId, $g, $pph[$i], 100_000);
        }

        $this->assertSame(50_120_000, array_sum($pph));
    }

    private function newPeriod(int $month): int
    {
        return DB::table('payroll_periods')->insertGetId([
            'year' => 2026, 'month' => $month, 'status' => 'draft',
            'created_by' => $this->userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function bonus(int $periodId, int $employeeId, int $amount): void
    {
        DB::table('monthly_variables')->insert([
            'period_id' => $periodId, 'employee_id' => $employeeId, 'bonus' => $amount,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function item(int $periodId, int $employeeId): object
    {
        return DB::table('payroll_items')->where('period_id', $periodId)->where('employee_id', $employeeId)->first();
    }

    private function assertBlockedByTrigger(callable $action): void
    {
        try {
            $action();
        } catch (QueryException $e) {
            $this->assertStringContainsString('terkunci', $e->getMessage());

            return;
        }

        $this->fail('Seharusnya ditolak oleh trigger database.');
    }

    public function test_desember_setahun_penuh_dari_database(): void
    {
        // Bruto, bonus, dan PPh Januari-November sama dengan contoh resmi. Iuran BPJS memakai tarif sistem ini,
        // jadi angka akhirnya berbeda dari contoh resmi (yang memakai iuran pensiun Rp100.000/bulan).
        $employee = $this->employee(10_000_000, 20_000_000, '3301000000000001');
        $this->officialYear($employee->id);

        $periodId = $this->newPeriod(12);
        $this->bonus($periodId, $employee->id, 60_000_000);

        $warnings = app(PayrollPeriodService::class)->run($periodId);

        $item = $this->item($periodId, $employee->id);
        $snapshot = json_decode($item->params_snapshot, true);

        $this->assertSame([], $warnings);
        $this->assertEquals(90_000_000, $item->gross_cash);
        $this->assertEquals(90_080_000, $item->gross_tax);          // sama dengan contoh resmi
        $this->assertEquals(705_474, $item->pension_employee);      // JHT 600.000 + JP 105.474
        $this->assertEquals(15_043_500, $item->pph21);
        $this->assertEquals(74_131_026, $item->take_home_pay);      // 90.000.000 - 825.474 - 15.043.500

        $this->assertSame('annual', $snapshot['pph21_method']);
        $this->assertSame(12, $snapshot['last_period']['months']);
        $this->assertSame(6_000_000, $snapshot['last_period']['job_cost']);
        $this->assertSame(443_154_526, $snapshot['last_period']['net_income']);
        $this->assertSame(384_654_000, $snapshot['last_period']['pkp']);
        $this->assertSame(65_163_500, $snapshot['last_period']['annual_tax']);
        $this->assertSame(50_120_000, $snapshot['last_period']['withheld_before']);

        $labels = DB::table('payroll_item_lines')->where('item_id', $item->id)->pluck('amount', 'label')->all();
        $this->assertSame(-15_043_500, (int) $labels['PPh 21 (masa pajak terakhir)']);
    }

    public function test_tanpa_npwp_pajak_setahun_dikali_120_persen(): void
    {
        $employee = $this->employee(10_000_000, 20_000_000, '3301000000000002', ['npwp' => null]);
        $this->officialYear($employee->id);

        $periodId = $this->newPeriod(12);
        $this->bonus($periodId, $employee->id, 60_000_000);
        app(PayrollPeriodService::class)->run($periodId);

        $this->assertEquals(28_076_200, $this->item($periodId, $employee->id)->pph21); // 65.163.500 x 1,2 - 50.120.000
    }

    public function test_karyawan_berhenti_di_tengah_tahun_dihitung_di_bulan_terakhirnya_dan_kelebihan_dikembalikan(): void
    {
        $employee = $this->employee(17_000_000, 0, '3301000000000003', ['ptkp_status' => 'TK/0', 'end_date' => '2026-08-31']);

        foreach (range(1, 7) as $month) {
            $this->priorMonth($month, $employee->id, 17_500_000, 1_400_000, 100_000);
        }

        $periodId = $this->newPeriod(8);
        $warnings = app(PayrollPeriodService::class)->run($periodId);

        $item = $this->item($periodId, $employee->id);
        $snapshot = json_decode($item->params_snapshot, true);

        $this->assertEquals(-3_726_500, $item->pph21);
        $this->assertEquals(20_161_026, $item->take_home_pay);       // 17.000.000 - 565.474 + 3.726.500
        $this->assertSame(8, $snapshot['last_period']['months']);
        $this->assertSame(4_000_000, $snapshot['last_period']['job_cost']);  // 8 x Rp500.000
        $this->assertSame(80_490_000, $snapshot['last_period']['pkp']);
        $this->assertSame(6_073_500, $snapshot['last_period']['annual_tax']);

        $labels = DB::table('payroll_item_lines')->where('item_id', $item->id)->pluck('amount', 'label')->all();
        $this->assertSame(3_726_500, (int) $labels['Pengembalian kelebihan PPh 21']);

        // Berhenti tepat di hari terakhir bulan bukan "di tengah bulan", tetapi lebih potong wajib diberi tahu.
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('dikembalikan', $warnings[0]);
    }

    public function test_bulan_biasa_tetap_memakai_ter(): void
    {
        $employee = $this->employee(10_000_000, 20_000_000, '3301000000000004');
        $periodId = $this->newPeriod(11);

        app(PayrollPeriodService::class)->run($periodId);

        $snapshot = json_decode($this->item($periodId, $employee->id)->params_snapshot, true);
        $this->assertSame('ter', $snapshot['pph21_method']);
        $this->assertArrayNotHasKey('last_period', $snapshot);
    }

    public function test_bulan_sebelumnya_yang_belum_disetujui_menghalangi_perhitungan(): void
    {
        $employee = $this->employee(10_000_000, 20_000_000, '3301000000000005');
        $this->priorMonth(11, $employee->id, 30_080_000, 3_910_400, 100_000, 'draft');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('belum disetujui');

        app(PayrollPeriodService::class)->run($this->newPeriod(12));
    }

    public function test_bulan_yang_datanya_tidak_ada_diberi_peringatan_dan_tetap_dihitung(): void
    {
        $employee = $this->employee(10_000_000, 20_000_000, '3301000000000006');
        $this->priorMonth(11, $employee->id, 30_080_000, 3_910_400, 100_000); // hanya November yang ada

        $periodId = $this->newPeriod(12);
        $this->bonus($periodId, $employee->id, 5_000_000);
        $warnings = app(PayrollPeriodService::class)->run($periodId);

        $this->assertStringContainsString('10 bulan sebelumnya tidak ditemukan', $warnings[0]);
        $this->assertStringContainsString('Januari 2026 sampai Oktober 2026', $warnings[0]);

        $item = $this->item($periodId, $employee->id);
        $this->assertEquals(-3_667_700, $item->pph21);   // 2 bulan: biaya jabatan dibatasi Rp1.000.000
        $this->assertStringContainsString('dikembalikan', $warnings[1]);
    }

    public function test_karyawan_masuk_di_tahun_berjalan_tidak_dianggap_kehilangan_data(): void
    {
        // Masuk 1 Oktober: bulan sebelumnya hanya Oktober dan November, tidak ada "bulan hilang".
        $employee = $this->employee(10_000_000, 20_000_000, '3301000000000007', ['join_date' => '2026-10-01']);
        $this->priorMonth(10, $employee->id, 30_080_000, 3_910_400, 100_000);
        $this->priorMonth(11, $employee->id, 30_080_000, 3_910_400, 100_000);

        $periodId = $this->newPeriod(12);
        $warnings = app(PayrollPeriodService::class)->run($periodId);

        foreach ($warnings as $warning) {
            $this->assertStringNotContainsString('tidak ditemukan', $warning);
        }

        $this->assertSame(3, json_decode($this->item($periodId, $employee->id)->params_snapshot, true)['last_period']['months']);
    }

    public function test_slip_desember_memuat_ringkasan_pajak_setahun(): void
    {
        $employee = $this->employee(10_000_000, 20_000_000, '3301000000000008');
        $this->officialYear($employee->id);

        $periodId = $this->newPeriod(12);
        $this->bonus($periodId, $employee->id, 60_000_000);
        app(PayrollPeriodService::class)->run($periodId);

        DB::table('payroll_periods')->where('id', $periodId)->update(['status' => 'paid']);

        $slip = app(PayslipBuilder::class)->build($periodId, $employee->id);
        $html = view('slips.pdf', ['slip' => $slip])->render();

        $this->assertSame(65_163_500, $slip['annual']['annual_tax']);
        $this->assertStringContainsString('Perhitungan PPh 21 setahun', $html);
        $this->assertStringContainsString('65.163.500', $html);
        $this->assertStringContainsString('384.654.000', $html);
        $this->assertStringNotContainsString('Kategori TER', $html);
    }

    public function test_slip_bulan_biasa_tidak_memuat_ringkasan_setahun(): void
    {
        $employee = $this->employee(10_000_000, 20_000_000, '3301000000000009');
        $periodId = $this->newPeriod(11);
        app(PayrollPeriodService::class)->run($periodId);
        DB::table('payroll_periods')->where('id', $periodId)->update(['status' => 'paid']);

        $slip = app(PayslipBuilder::class)->build($periodId, $employee->id);
        $html = view('slips.pdf', ['slip' => $slip])->render();

        $this->assertNull($slip['annual']);
        $this->assertStringContainsString('Kategori TER', $html);
        $this->assertStringNotContainsString('Perhitungan PPh 21 setahun', $html);
    }

    public function test_semua_parameter_katalog_terisi_oleh_seeder(): void
    {
        foreach (array_keys(config('regulation.parameters')) as $key) {
            $this->assertTrue(DB::table('regulation_parameters')->where('key', $key)->exists(), "Parameter {$key} belum ada nilainya.");
        }

        $this->assertSame(5, DB::table('tax_brackets')->count());
    }

    public function test_seeder_memakai_tanggal_berlaku_setelah_periode_terkunci_dan_tidak_menggandakan(): void
    {
        DB::table('regulation_parameters')->where('key', 'like', 'tax.ptkp%')->delete();
        DB::table('regulation_parameters')->where('key', 'like', 'tax.job_cost%')->delete();
        DB::table('tax_brackets')->delete();

        $periodId = $this->newPeriod(3);
        DB::table('payroll_periods')->where('id', $periodId)->update(['status' => 'approved']);

        $this->seed(TaxLastPeriodSeeder::class);
        $this->seed(TaxLastPeriodSeeder::class); // dijalankan ulang: tidak menggandakan

        $this->assertSame(['2026-04-01'], DB::table('regulation_parameters')->where('key', 'tax.ptkp_self')->pluck('effective_from')->map(fn ($d) => substr((string) $d, 0, 10))->all());
        $this->assertSame(5, DB::table('tax_brackets')->count());
        $this->assertSame('2026-04-01', substr((string) DB::table('tax_brackets')->value('effective_from'), 0, 10));
        $this->assertSame(1, DB::table('regulation_parameters')->where('key', 'tax.job_cost_bps')->count());
    }

    public function test_tarif_progresif_dijaga_trigger_untuk_periode_terkunci(): void
    {
        $periodId = $this->newPeriod(3);
        DB::table('payroll_periods')->where('id', $periodId)->update(['status' => 'approved']);

        $this->assertBlockedByTrigger(fn () => DB::table('tax_brackets')->where('layer_order', 1)->update(['rate_bps' => 999]));
        $this->assertBlockedByTrigger(fn () => DB::table('tax_brackets')->delete());
        $this->assertBlockedByTrigger(fn () => DB::table('tax_brackets')->insert([
            'layer_order' => 9, 'upper_limit' => null, 'rate_bps' => 1, 'effective_from' => '2026-01-01',
            'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    public function test_sidik_jari_berubah_bila_tarif_progresif_berubah(): void
    {
        $periodId = $this->newPeriod(8);
        $fingerprint = app(\App\Payroll\PayrollInputsFingerprint::class);
        $before = $fingerprint->forPeriod($periodId);

        DB::table('tax_brackets')->where('layer_order', 1)->update(['rate_bps' => 600]);

        $this->assertNotSame($before, $fingerprint->forPeriod($periodId));
    }

    public function test_slip_dengan_pengembalian_pph_menjumlah_dengan_benar(): void
    {
        $employee = $this->employee(17_000_000, 0, '3301000000000010', ['ptkp_status' => 'TK/0', 'end_date' => '2026-08-31']);

        foreach (range(1, 7) as $month) {
            $this->priorMonth($month, $employee->id, 17_500_000, 1_400_000, 100_000);
        }

        $periodId = $this->newPeriod(8);
        app(PayrollPeriodService::class)->run($periodId);
        DB::table('payroll_periods')->where('id', $periodId)->update(['status' => 'paid']);

        $slip = app(PayslipBuilder::class)->build($periodId, $employee->id);

        $this->assertSame(20_726_500, $slip['gross_cash']);          // 17.000.000 + pengembalian 3.726.500
        $this->assertSame(565_474, $slip['total_deductions']);       // hanya BPJS karyawan
        $this->assertSame(20_161_026, $slip['take_home_pay']);
        $this->assertSame($slip['gross_cash'] - $slip['total_deductions'], $slip['take_home_pay']);

        $html = view('slips.pdf', ['slip' => $slip])->render();
        $this->assertStringContainsString('Pengembalian kelebihan PPh 21', $html);
        $this->assertStringNotContainsString('Rp -', $html);
    }
}

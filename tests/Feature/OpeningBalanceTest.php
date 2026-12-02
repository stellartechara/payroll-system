<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Position;
use App\Models\TaxOpeningBalance;
use App\Models\User;
use App\Payroll\OpeningBalanceService;
use App\Payroll\PayrollInputsFingerprint;
use App\Payroll\PayrollPeriodService;
use Database\Seeders\RegulationSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\TaxLastPeriodSeeder;
use Database\Seeders\TerRatesSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OpeningBalanceTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();

        if (! is_file(database_path('data/ter_rates.csv'))) {
            $this->markTestSkipped('database/data/ter_rates.csv belum ada.');
        }

        $this->withoutVite();
        $this->seed(RolesSeeder::class);
        $this->seed(RegulationSeeder::class);
        $this->seed(TerRatesSeeder::class);
        $this->seed(TaxLastPeriodSeeder::class);
        $this->hr = $this->userWithRole('hr_admin');
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function employee(string $nik = '3301000000000001', array $overrides = []): Employee
    {
        $position = Position::firstOrCreate(['name' => 'Staff'], ['base_salary' => 10_000_000, 'fixed_allowance' => 20_000_000]);

        return Employee::create(array_merge([
            'position_id' => $position->id, 'employee_number' => 'EMP-' . substr($nik, -2), 'name' => 'Karyawan ' . substr($nik, -2),
            'join_date' => '2025-01-06', 'ptkp_status' => 'K/0', 'nik_ktp' => $nik,
            'npwp' => '123456789012000', 'bank_name' => 'BCA', 'bank_account' => '1234567890', 'bank_holder' => 'Pemilik',
        ], $overrides));
    }

    private function row(string $through, string $gross, string $pension, string $pph, string $months = ''): array
    {
        return ['through_month' => $through, 'months' => $months, 'gross_tax_total' => $gross, 'pension_total' => $pension, 'pph21_withheld_total' => $pph];
    }

    private function saveRows(array $rows, int $year = 2026)
    {
        return $this->actingAs($this->hr)->post(route('opening.save'), ['year' => $year, 'rows' => $rows]);
    }

    /** Saldo awal Januari-November pada contoh resmi PMK 168/2023 (setara 11 bulan data). */
    private function saveElevenMonths(Employee $employee): void
    {
        $this->saveRows([$employee->id => $this->row('11', '360.880.000', '1.100.000', '50.120.000', '11')])->assertSessionHasNoErrors();
    }

    private function newPeriod(int $month): int
    {
        return DB::table('payroll_periods')->insertGetId([
            'year' => 2026, 'month' => $month, 'status' => 'draft',
            'created_by' => $this->hr->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function priorMonth(int $month, int $employeeId, int $grossTax, int $pph, int $pension, string $status = 'paid'): int
    {
        $periodId = $this->newPeriod($month);

        DB::table('payroll_items')->insert([
            'period_id' => $periodId, 'employee_id' => $employeeId,
            'gross_cash' => $grossTax, 'gross_tax' => $grossTax, 'bpjs_employee' => 0, 'bpjs_company' => 0,
            'pension_employee' => $pension, 'pph21' => $pph, 'other_deductions' => 0, 'take_home_pay' => $grossTax - $pph,
            'params_snapshot' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);

        if ($status !== 'draft') {
            DB::table('payroll_periods')->where('id', $periodId)->update(['status' => $status]);
        }

        return $periodId;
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

    public function test_hanya_hr_admin_yang_boleh_mengelola_saldo_awal(): void
    {
        foreach (['manager', 'director', 'super_admin', 'employee'] as $role) {
            $user = $this->userWithRole($role);

            $this->actingAs($user)->get(route('opening.index'))->assertForbidden();
            $this->actingAs($user)->post(route('opening.save'), ['year' => 2026])->assertForbidden();
            $this->actingAs($user)->get(route('opening.template'))->assertForbidden();
            $this->actingAs($user)->post(route('opening.import'), ['year' => 2026])->assertForbidden();
        }

        $this->actingAs($this->hr)->get(route('opening.index', ['year' => 2026]))->assertOk();

        auth()->logout();
        $this->get(route('opening.index'))->assertRedirect(route('login'));
    }

    public function test_menu_dasbor_hr_menuju_saldo_awal(): void
    {
        $this->actingAs($this->hr)->get('/dashboard')->assertSee(route('opening.index'));
    }

    public function test_halaman_hanya_memuat_karyawan_yang_bekerja_pada_tahun_itu(): void
    {
        $this->employee('3301000000000001', ['name' => 'Ani Aktif']);
        $this->employee('3301000000000002', ['name' => 'Rini Resign', 'join_date' => '2024-01-01', 'end_date' => '2025-12-31']);
        $this->employee('3301000000000003', ['name' => 'Budi Baru', 'join_date' => '2027-02-01']);

        $this->actingAs($this->hr)->get(route('opening.index', ['year' => 2026]))
            ->assertOk()->assertSee('Ani Aktif')->assertDontSee('Rini Resign')->assertDontSee('Budi Baru');
    }

    public function test_menyimpan_saldo_awal_menghitung_jumlah_bulan_otomatis_dan_tercatat_di_audit_log(): void
    {
        $employee = $this->employee();

        $this->saveRows([$employee->id => $this->row('9', '300.720.000', '900000', '42.299.200')])
            ->assertSessionHasNoErrors()->assertRedirect(route('opening.index', ['year' => 2026]));

        $balance = TaxOpeningBalance::firstOrFail();
        $this->assertEquals(9, $balance->months);                       // Januari sampai September
        $this->assertEquals(300_720_000, $balance->gross_tax_total);    // titik ribuan dibuang
        $this->assertEquals(42_299_200, $balance->pph21_withheld_total);
        $this->assertSame($this->hr->id, (int) $balance->created_by);

        $created = DB::table('audit_logs')->where('action', 'tax_opening_balance.created')->first();
        $this->assertSame($this->hr->id, (int) $created->user_id);
        $this->assertSame((string) $balance->id, $created->entity_id);

        $this->saveRows([$employee->id => $this->row('9', '310.000.000', '900000', '42.299.200')])->assertSessionHasNoErrors();

        $updated = DB::table('audit_logs')->where('action', 'tax_opening_balance.updated')->first();
        $this->assertEquals(300_720_000, json_decode($updated->old_value, true)['gross_tax_total']);
        $this->assertEquals(310_000_000, json_decode($updated->new_value, true)['gross_tax_total']);
    }

    public function test_jumlah_bulan_karyawan_yang_masuk_di_tengah_tahun_dihitung_dari_tanggal_masuk(): void
    {
        $employee = $this->employee('3301000000000001', ['join_date' => '2026-03-10']);

        $this->saveRows([$employee->id => $this->row('9', '70.000.000', '1.000.000', '2.000.000')])->assertSessionHasNoErrors();

        $this->assertEquals(7, TaxOpeningBalance::firstOrFail()->months);    // Maret sampai September
    }

    public function test_isian_yang_salah_ditolak_dan_tidak_ada_yang_tersimpan(): void
    {
        $employee = $this->employee();
        $newcomer = $this->employee('3301000000000002', ['join_date' => '2026-06-01']);

        $cases = [
            'sampai Desember' => [$employee->id => $this->row('12', '1.000.000', '100', '100')],
            'sampai bulan kosong' => [$employee->id => $this->row('', '1.000.000', '100', '100')],
            'jumlah bulan melebihi rentang' => [$employee->id => $this->row('3', '1.000.000', '100', '100', '5')],
            'nominal desimal' => [$employee->id => $this->row('9', '1234.56', '100', '100')],
            'nominal negatif' => [$employee->id => $this->row('9', '-5', '100', '100')],
            'nominal bukan angka' => [$employee->id => $this->row('9', 'abc', '100', '100')],
            'iuran melebihi bruto' => [$employee->id => $this->row('9', '1.000.000', '2.000.000', '100')],
            'PPh melebihi bruto' => [$employee->id => $this->row('9', '1.000.000', '100', '2.000.000')],
            'isian belum lengkap' => [$employee->id => $this->row('9', '1.000.000', '', '100')],
            'sebelum tanggal masuk' => [$newcomer->id => $this->row('5', '1.000.000', '100', '100')],
        ];

        foreach ($cases as $name => $rows) {
            $this->saveRows($rows)->assertSessionHasErrors('saldo');
            $this->assertSame(0, TaxOpeningBalance::count(), "Kasus '{$name}' seharusnya tidak menyimpan apa pun.");
        }
    }

    public function test_satu_baris_salah_membatalkan_penyimpanan_baris_lain(): void
    {
        $good = $this->employee('3301000000000001');
        $bad = $this->employee('3301000000000002');

        $this->saveRows([
            $good->id => $this->row('9', '300.000.000', '900.000', '40.000.000'),
            $bad->id => $this->row('12', '1.000.000', '100', '100'),
        ])->assertSessionHasErrors('saldo');

        $this->assertSame(0, TaxOpeningBalance::count());
    }

    public function test_bulan_yang_sudah_punya_payroll_di_aplikasi_tidak_boleh_dicakup(): void
    {
        $employee = $this->employee();
        $this->priorMonth(10, $employee->id, 30_080_000, 3_910_400, 100_000);

        $this->followingRedirects()
            ->actingAs($this->hr)->post(route('opening.save'), ['year' => 2026, 'rows' => [$employee->id => $this->row('10', '300.000.000', '900.000', '40.000.000')]])
            ->assertSee('sudah punya payroll di aplikasi ini untuk bulan Oktober');

        $this->assertSame(0, TaxOpeningBalance::count());

        // Sampai September (sebelum bulan yang sudah ada payroll-nya) boleh.
        $this->saveRows([$employee->id => $this->row('9', '300.000.000', '900.000', '40.000.000')])->assertSessionHasNoErrors();
        $this->assertSame(1, TaxOpeningBalance::count());
    }

    public function test_mengosongkan_seluruh_isian_menghapus_saldo_dan_tercatat(): void
    {
        $employee = $this->employee();
        $this->saveRows([$employee->id => $this->row('9', '300.720.000', '900.000', '42.299.200')])->assertSessionHasNoErrors();

        $this->saveRows([$employee->id => $this->row('', '', '', '')])->assertSessionHasNoErrors();

        $this->assertSame(0, TaxOpeningBalance::count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'tax_opening_balance.deleted')->count());
    }

    public function test_desember_dengan_saldo_awal_11_bulan_hasilnya_sama_dengan_data_11_bulan_di_sistem(): void
    {
        $employee = $this->employee();
        $this->saveElevenMonths($employee);

        $periodId = $this->newPeriod(12);
        $this->bonus($periodId, $employee->id, 60_000_000);

        $warnings = app(PayrollPeriodService::class)->run($periodId);

        $item = $this->item($periodId, $employee->id);
        $snapshot = json_decode($item->params_snapshot, true);

        $this->assertSame([], $warnings);
        $this->assertEquals(90_080_000, $item->gross_tax);
        $this->assertEquals(15_043_500, $item->pph21);
        $this->assertEquals(74_131_026, $item->take_home_pay);
        $this->assertSame(12, $snapshot['last_period']['months']);
        $this->assertSame(384_654_000, $snapshot['last_period']['pkp']);
        $this->assertSame(65_163_500, $snapshot['last_period']['annual_tax']);
        $this->assertSame(11, $snapshot['last_period']['opening_balance']['through_month']);
    }

    public function test_desember_dengan_saldo_sampai_september_dan_oktober_november_dari_sistem(): void
    {
        $employee = $this->employee();
        $this->saveRows([$employee->id => $this->row('9', '300.720.000', '900.000', '42.299.200', '9')])->assertSessionHasNoErrors();
        $this->priorMonth(10, $employee->id, 30_080_000, 3_910_400, 100_000);
        $this->priorMonth(11, $employee->id, 30_080_000, 3_910_400, 100_000);

        $periodId = $this->newPeriod(12);
        $this->bonus($periodId, $employee->id, 60_000_000);

        $warnings = app(PayrollPeriodService::class)->run($periodId);

        $item = $this->item($periodId, $employee->id);
        $this->assertSame([], $warnings);
        $this->assertEquals(15_043_500, $item->pph21);               // sama persis dengan skenario 11 bulan
        $this->assertEquals(74_131_026, $item->take_home_pay);
        $this->assertSame(12, json_decode($item->params_snapshot, true)['last_period']['months']);
    }

    public function test_peringatan_bulan_hilang_hanya_untuk_bulan_yang_benar_benar_kosong(): void
    {
        $employee = $this->employee();
        $this->saveRows([$employee->id => $this->row('9', '300.720.000', '900.000', '42.299.200')])->assertSessionHasNoErrors();
        $this->priorMonth(11, $employee->id, 30_080_000, 3_910_400, 100_000);   // Oktober tidak ada

        $periodId = $this->newPeriod(12);
        $warnings = app(PayrollPeriodService::class)->run($periodId);

        $this->assertStringContainsString('1 bulan sebelumnya tidak ditemukan', $warnings[0]);
        $this->assertStringContainsString('Oktober 2026 sampai Oktober 2026', $warnings[0]);
    }

    public function test_saldo_awal_yang_tumpang_tindih_dengan_payroll_menggagalkan_perhitungan(): void
    {
        $employee = $this->employee();

        // Disisipkan langsung (melewati validasi layar) untuk memastikan perhitungan tetap menolak data ganda.
        DB::table('tax_opening_balances')->insert([
            'employee_id' => $employee->id, 'year' => 2026, 'through_month' => 10, 'months' => 10,
            'gross_tax_total' => 300_000_000, 'pension_total' => 900_000, 'pph21_withheld_total' => 40_000_000,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->priorMonth(10, $employee->id, 30_080_000, 3_910_400, 100_000);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('terhitung ganda');

        app(PayrollPeriodService::class)->run($this->newPeriod(12));
    }

    public function test_saldo_awal_yang_mencakup_masa_pajak_terakhir_itu_sendiri_ditolak(): void
    {
        $employee = $this->employee('3301000000000001', ['end_date' => '2026-08-31']);

        DB::table('tax_opening_balances')->insert([
            'employee_id' => $employee->id, 'year' => 2026, 'through_month' => 11, 'months' => 11,
            'gross_tax_total' => 300_000_000, 'pension_total' => 900_000, 'pph21_withheld_total' => 40_000_000,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('tidak konsisten');

        app(PayrollPeriodService::class)->run($this->newPeriod(8));
    }

    public function test_sidik_jari_berubah_bila_saldo_awal_berubah(): void
    {
        $employee = $this->employee();
        $periodId = $this->newPeriod(12);
        $fingerprint = app(PayrollInputsFingerprint::class);

        $before = $fingerprint->forPeriod($periodId);
        $this->saveRows([$employee->id => $this->row('9', '300.720.000', '900.000', '42.299.200')])->assertSessionHasNoErrors();
        $afterCreate = $fingerprint->forPeriod($periodId);
        $this->saveRows([$employee->id => $this->row('9', '300.720.001', '900.000', '42.299.200')])->assertSessionHasNoErrors();

        $this->assertNotSame($before, $afterCreate);
        $this->assertNotSame($afterCreate, $fingerprint->forPeriod($periodId));
    }

    public function test_saldo_terkunci_setelah_pph_21_masa_pajak_terakhir_disetujui(): void
    {
        $employee = $this->employee();
        $this->saveElevenMonths($employee);

        $periodId = $this->newPeriod(12);
        app(PayrollPeriodService::class)->run($periodId);

        $service = app(OpeningBalanceService::class);
        $this->assertFalse($service->isUsed($employee->id, 2026), 'Selama masih Draft, saldo boleh diubah.');

        DB::table('payroll_periods')->where('id', $periodId)->update(['status' => 'approved']);
        $this->assertTrue($service->isUsed($employee->id, 2026));

        // Database menolak, termasuk lewat SQL langsung.
        $this->assertBlockedByTrigger(fn () => DB::table('tax_opening_balances')->update(['gross_tax_total' => 1]));
        $this->assertBlockedByTrigger(fn () => DB::table('tax_opening_balances')->delete());

        // Layar: baris terkunci tidak ikut diubah atau dihapus.
        $this->saveRows([$employee->id => $this->row('', '', '', '')])->assertSessionHasNoErrors();
        $this->assertSame(1, TaxOpeningBalance::count());
        $this->actingAs($this->hr)->get(route('opening.index', ['year' => 2026]))->assertSee('Terkunci');

        // Validasi layanan dan impor CSV juga menolak.
        $errors = $service->validate($employee, 2026, ['through_month' => 11, 'months' => 11, 'gross_tax_total' => 1, 'pension_total' => 0, 'pph21_withheld_total' => 0]);
        $this->assertStringContainsString('sudah dipakai oleh periode terkunci', implode(' ', $errors));

        $csv = "employee_number,through_month,gross_tax_total,pension_total,pph21_withheld_total\n{$employee->employee_number},11,1,0,0\n";
        $this->followingRedirects()->actingAs($this->hr)->post(route('opening.import'), [
            'year' => 2026, 'csv' => UploadedFile::fake()->createWithContent('saldo.csv', $csv),
        ])->assertSee('sudah dipakai oleh periode terkunci');
        $this->assertEquals(360_880_000, TaxOpeningBalance::firstOrFail()->gross_tax_total);
    }

    public function test_templat_csv_berisi_karyawan_dan_saldo_yang_sudah_ada(): void
    {
        $employee = $this->employee('3301000000000001', ['name' => 'Ani Aktif', 'employee_number' => 'EMP-A']);
        $this->employee('3301000000000002', ['name' => 'Rini Resign', 'employee_number' => 'EMP-R', 'join_date' => '2024-01-01', 'end_date' => '2025-12-31']);
        $this->saveRows([$employee->id => $this->row('9', '300.720.000', '900.000', '42.299.200')])->assertSessionHasNoErrors();

        $response = $this->actingAs($this->hr)->get(route('opening.template', ['year' => 2026]));
        $content = $response->getContent();

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('saldo-awal-pajak-2026.csv', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('employee_number,name,through_month,months,gross_tax_total,pension_total,pph21_withheld_total', $content);
        $this->assertStringContainsString('EMP-A,"Ani Aktif",9,9,300720000,900000,42299200', $content);
        $this->assertStringNotContainsString('EMP-R', $content);
    }

    public function test_impor_csv_titik_koma_dan_koma(): void
    {
        $a = $this->employee('3301000000000001', ['employee_number' => 'EMP-A']);
        $b = $this->employee('3301000000000002', ['employee_number' => 'EMP-B']);

        $semicolon = "employee_number;through_month;gross_tax_total;pension_total;pph21_withheld_total\r\nEMP-A;9;300.720.000;900.000;42.299.200\r\n";
        $this->actingAs($this->hr)->post(route('opening.import'), [
            'year' => 2026, 'csv' => UploadedFile::fake()->createWithContent('saldo.csv', $semicolon),
        ])->assertSessionHasNoErrors()->assertSessionHas('status');

        $comma = "employee_number,name,through_month,months,gross_tax_total,pension_total,pph21_withheld_total\n"
            . "EMP-A,Ani,9,9,310000000,900000,42299200\nEMP-B,Budi,6,5,150000000,450000,20000000\nEMP-C,,,,,,\n";
        $this->actingAs($this->hr)->post(route('opening.import'), [
            'year' => 2026, 'csv' => UploadedFile::fake()->createWithContent('saldo2.csv', $comma),
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, TaxOpeningBalance::count());
        $this->assertEquals(310_000_000, TaxOpeningBalance::where('employee_id', $a->id)->value('gross_tax_total'));
        $this->assertEquals(5, TaxOpeningBalance::where('employee_id', $b->id)->value('months'));
    }

    public function test_impor_dengan_baris_salah_tidak_menyimpan_apa_pun(): void
    {
        $this->employee('3301000000000001', ['employee_number' => 'EMP-A']);

        $csv = "employee_number,through_month,gross_tax_total,pension_total,pph21_withheld_total\n"
            . "EMP-A,9,300000000,900000,40000000\n"
            . "EMP-X,9,300000000,900000,40000000\n";

        $this->followingRedirects()->actingAs($this->hr)->post(route('opening.import'), [
            'year' => 2026, 'csv' => UploadedFile::fake()->createWithContent('saldo.csv', $csv),
        ])->assertSee('Baris 3')->assertSee('EMP-X tidak ditemukan');

        $this->assertSame(0, TaxOpeningBalance::count());
    }

    public function test_impor_berkas_tanpa_isian_atau_tanpa_berkas_ditolak(): void
    {
        $this->employee('3301000000000001', ['employee_number' => 'EMP-A']);
        $headerOnly = "employee_number,through_month,gross_tax_total,pension_total,pph21_withheld_total\nEMP-A,,,,\n";

        $this->followingRedirects()->actingAs($this->hr)->post(route('opening.import'), [
            'year' => 2026, 'csv' => UploadedFile::fake()->createWithContent('saldo.csv', $headerOnly),
        ])->assertSee('Tidak ada baris yang terisi');

        $this->actingAs($this->hr)->post(route('opening.import'), ['year' => 2026])->assertSessionHasErrors('csv');
    }
}

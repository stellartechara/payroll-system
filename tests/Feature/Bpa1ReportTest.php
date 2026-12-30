<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use App\Payroll\Bpa1Report;
use App\Payroll\PayrollPeriodService;
use Database\Seeders\RegulationSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\TaxLastPeriodSeeder;
use Database\Seeders\TerRatesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Bpa1ReportTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    private int $nikSequence = 0;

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

        config(['payroll.company' => ['name' => 'PT Contoh Demo', 'npwp' => '0123456789012345', 'nitku' => '0123456789012345000000', 'signer' => 'Pak Direktur']]);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function employee(string $number, array $overrides = []): Employee
    {
        $position = Position::firstOrCreate(['name' => 'Staff'], ['base_salary' => 10_000_000, 'fixed_allowance' => 2_000_000]);

        return Employee::create(array_merge([
            'position_id' => $position->id, 'employee_number' => $number, 'name' => 'Karyawan ' . $number,
            'join_date' => '2025-01-06', 'ptkp_status' => 'TK/0', 'nik_ktp' => sprintf('3301%012d', ++$this->nikSequence),
            'npwp' => '123456789012000', 'bank_name' => 'BCA', 'bank_account' => '1234567890', 'bank_holder' => 'Pemilik',
        ], $overrides));
    }

    /** Menghitung periode lewat mesin payroll, lalu mengunci (Disetujui). */
    private function runMonths(int $from, int $to, string $lastStatus = 'approved'): void
    {
        foreach (range($from, $to) as $month) {
            $periodId = DB::table('payroll_periods')->insertGetId([
                'year' => 2026, 'month' => $month, 'status' => 'draft',
                'created_by' => $this->hr->id, 'created_at' => now(), 'updated_at' => now(),
            ]);

            app(PayrollPeriodService::class)->run($periodId);

            if ($month < $to || $lastStatus !== 'draft') {
                DB::table('payroll_periods')->where('id', $periodId)->update(['status' => $month < $to ? 'approved' : $lastStatus]);
            }
        }
    }

    public function test_hanya_hr_admin_yang_boleh_membuka_rekap(): void
    {
        $employee = $this->employee('EMP-A');
        $this->runMonths(1, 12);

        foreach (['manager', 'director', 'super_admin', 'employee'] as $role) {
            $user = $this->userWithRole($role);

            $this->actingAs($user)->get(route('bpa1.index'))->assertForbidden();
            $this->actingAs($user)->get(route('bpa1.csv'))->assertForbidden();
            $this->actingAs($user)->get(route('bpa1.worksheet', ['employee' => $employee->id, 'year' => 2026]))->assertForbidden();
        }

        $this->actingAs($this->hr)->get(route('bpa1.index'))->assertOk();
        $this->actingAs($this->hr)->get('/dashboard')->assertSee(route('bpa1.index'));

        auth()->logout();
        $this->get(route('bpa1.index'))->assertRedirect(route('login'));
    }

    public function test_setahun_penuh_dari_dua_belas_periode_cocok_dengan_perhitungan_desember(): void
    {
        $employee = $this->employee('EMP-A');
        $this->runMonths(1, 12);

        $row = app(Bpa1Report::class)->forEmployee($employee, 2026);

        $this->assertSame('Setahun Penuh', $row['kind']);
        $this->assertSame(12, $row['months']);
        $this->assertSame(12, $row['last_month']);

        $this->assertSame(144_960_000, $row['gross_year']);
        $this->assertSame(6_000_000, $row['job_cost']);           // 5% x 144.960.000 melebihi batas Rp6.000.000
        $this->assertSame(4_145_688, $row['pension']);
        $this->assertSame(10_145_688, $row['total_deductions']);
        $this->assertSame(134_814_312, $row['net_income']);
        $this->assertSame(54_000_000, $row['ptkp']);
        $this->assertSame(80_814_000, $row['pkp']);               // dibulatkan ke bawah ribuan
        $this->assertSame(6_122_100, $row['annual_tax']);
        $this->assertSame(5_315_200, $row['withheld_before']);    // 11 x Rp483.200
        $this->assertSame(806_900, $row['tax_this_period']);

        // Rincian cocok dengan total bruto: 120.000.000 + 24.000.000 + 960.000.
        $this->assertSame(120_000_000, $row['breakdown']['gaji']);
        $this->assertSame(24_000_000, $row['breakdown']['tunjangan']);
        $this->assertSame(960_000, $row['breakdown']['premi']);
        $this->assertSame(0, $row['breakdown']['lembur'] + $row['breakdown']['bonus'] + $row['breakdown']['thr'] + $row['breakdown']['koreksi'] + $row['breakdown']['saldo_awal']);
        $this->assertSame($row['gross_year'], array_sum($row['breakdown']));
        $this->assertSame([], $row['warnings']);
    }

    public function test_saldo_awal_menghasilkan_angka_formulir_yang_sama_dengan_dua_belas_periode_mesin(): void
    {
        $employee = $this->employee('EMP-A');

        // Januari sampai September berasal dari sistem lama: 9 x (12.080.000, 345.474, 483.200).
        DB::table('tax_opening_balances')->insert([
            'employee_id' => $employee->id, 'year' => 2026, 'through_month' => 9, 'months' => 9,
            'gross_tax_total' => 108_720_000, 'pension_total' => 3_109_266, 'pph21_withheld_total' => 4_348_800,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->runMonths(10, 12);

        $row = app(Bpa1Report::class)->forEmployee($employee, 2026);

        $this->assertSame('Setahun Penuh', $row['kind']);
        $this->assertSame(12, $row['months']);
        $this->assertSame(144_960_000, $row['gross_year']);
        $this->assertSame(6_122_100, $row['annual_tax']);
        $this->assertSame(5_315_200, $row['withheld_before']);
        $this->assertSame(806_900, $row['tax_this_period']);

        $this->assertSame(30_000_000, $row['breakdown']['gaji']);        // hanya Oktober sampai Desember
        $this->assertSame(6_000_000, $row['breakdown']['tunjangan']);
        $this->assertSame(240_000, $row['breakdown']['premi']);
        $this->assertSame(108_720_000, $row['breakdown']['saldo_awal']);
        $this->assertSame($row['gross_year'], array_sum($row['breakdown']));
        $this->assertStringContainsString('saldo awal', implode(' ', $row['warnings']));
    }

    public function test_bekerja_kurang_dari_setahun_dan_kelebihan_potong_diberi_catatan(): void
    {
        $employee = $this->employee('EMP-A', ['join_date' => '2026-10-01']);
        $this->runMonths(10, 12);

        $row = app(Bpa1Report::class)->forEmployee($employee, 2026);

        $this->assertSame('Kurang dari Setahun', $row['kind']);
        $this->assertSame(3, $row['months']);
        $this->assertSame(36_240_000, $row['gross_year']);
        $this->assertSame(1_500_000, $row['job_cost']);                  // 3 x Rp500.000
        $this->assertSame(33_703_578, $row['net_income']);
        $this->assertSame(0, $row['pkp']);
        $this->assertSame(0, $row['annual_tax']);
        $this->assertSame(966_400, $row['withheld_before']);
        $this->assertSame(-966_400, $row['tax_this_period']);

        $warnings = implode(' ', $row['warnings']);
        $this->assertStringContainsString('lebih potong', $warnings);
        $this->assertStringContainsString('kurang dari setahun', mb_strtolower($warnings));
    }

    public function test_karyawan_tanpa_npwp_diberi_catatan(): void
    {
        $employee = $this->employee('EMP-A', ['join_date' => '2026-10-01', 'npwp' => null]);
        $this->runMonths(10, 12);

        $row = app(Bpa1Report::class)->forEmployee($employee, 2026);

        $this->assertStringContainsString('tanpa NPWP', implode(' ', $row['warnings']));
    }

    public function test_hanya_periode_yang_sudah_terkunci_dimasukkan(): void
    {
        $this->employee('EMP-A');
        $this->runMonths(1, 12, 'draft');      // Desember masih Draft

        $report = app(Bpa1Report::class);

        $this->assertCount(0, $report->forYear(2026));
        $this->actingAs($this->hr)->get(route('bpa1.index'))->assertOk()->assertSee('Belum ada karyawan dengan masa pajak terakhir');

        DB::table('payroll_periods')->where('year', 2026)->where('month', 12)->update(['status' => 'approved']);

        $this->assertCount(1, $report->forYear(2026));
    }

    public function test_halaman_daftar_menampilkan_angka_dan_pernyataan_bukan_bukti_resmi(): void
    {
        $this->employee('EMP-A');
        $this->runMonths(1, 12);

        $this->actingAs($this->hr)->get(route('bpa1.index', ['year' => 2026]))
            ->assertOk()
            ->assertSee('bukan bukti potong resmi')
            ->assertSee('Setahun Penuh')
            ->assertSee('Rp 6.122.100')
            ->assertSee('Rp 806.900')
            ->assertSee('Desember 2026');
    }

    public function test_csv_memuat_angka_formulir_dan_tercatat_di_audit_log(): void
    {
        $this->employee('EMP-A', ['name' => '=CMD|calc']);       // nama berawalan rumus tidak boleh dijalankan Excel
        $this->runMonths(1, 12);

        $response = $this->actingAs($this->hr)->get(route('bpa1.csv', ['year' => 2026]));
        $content = $response->getContent();

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('rekap-bpa1-2026.csv', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('angka_23_pph_masa_terakhir', $content);
        $this->assertStringContainsString("EMP-A,'=CMD|calc,TK/0,", $content);
        $this->assertStringContainsString(',144960000,6000000,4145688,0,10145688,134814312,134814312,54000000,80814000,6122100,6122100,6122100,5315200,806900', $content);

        $this->assertSame(1, DB::table('audit_logs')->where('action', 'bpa1.csv_downloaded')->count());
    }

    public function test_lembar_kerja_pdf_diunduh_tercatat_dan_hanya_untuk_yang_punya_masa_terakhir(): void
    {
        $employee = $this->employee('EMP-A');
        $this->runMonths(1, 12);
        $newcomer = $this->employee('EMP-B', ['join_date' => '2026-12-15']);   // dibuat sesudah payroll: tidak punya hasil di tahun itu

        $response = $this->actingAs($this->hr)->get(route('bpa1.worksheet', ['employee' => $employee->id, 'year' => 2026]));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'bpa1.worksheet_downloaded')->count());

        $this->actingAs($this->hr)->get(route('bpa1.worksheet', ['employee' => $newcomer->id, 'year' => 2026]))->assertNotFound();
    }

    public function test_lembar_kerja_menyamarkan_identitas_dan_memuat_semua_angka_formulir(): void
    {
        $employee = $this->employee('EMP-A', ['nik_ktp' => '3301012345678901', 'npwp' => '123456789012000']);
        $this->runMonths(1, 12);

        $report = app(Bpa1Report::class);
        $html = view('bpa1.worksheet', [
            'row' => $report->forEmployee($employee, 2026),
            'year' => 2026,
            'company' => config('payroll.company'),
            'report' => $report,
        ])->render();

        $this->assertStringNotContainsString('3301012345678901', $html);
        $this->assertStringNotContainsString('123456789012000', $html);
        $this->assertStringContainsString('33' . str_repeat('•', 11) . '901', $html);           // NIK 16 digit
        $this->assertStringContainsString('12' . str_repeat('•', 10) . '000', $html);           // NPWP 15 digit
        $this->assertStringContainsString('Bukan bukti potong resmi', $html);

        foreach (['Rp 144.960.000', 'Rp 6.000.000', 'Rp 4.145.688', 'Rp 134.814.312', 'Rp 80.814.000', 'Rp 6.122.100', 'Rp 5.315.200', 'Rp 806.900'] as $amount) {
            $this->assertStringContainsString($amount, $html, "Angka {$amount} tidak ada di lembar kerja");
        }

        $this->assertStringContainsString('PT Contoh Demo', $html);
        $this->assertStringContainsString('Pak Direktur', $html);
    }

    public function test_identitas_perusahaan_yang_belum_diisi_ditandai(): void
    {
        $employee = $this->employee('EMP-A');
        $this->runMonths(1, 12);
        config(['payroll.company' => []]);

        $report = app(Bpa1Report::class);
        $html = view('bpa1.worksheet', ['row' => $report->forEmployee($employee, 2026), 'year' => 2026, 'company' => [], 'report' => $report])->render();

        $this->assertStringContainsString('isi di .env atau Coretax', $html);
    }
}

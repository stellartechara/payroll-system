<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\PayrollPeriod;
use App\Models\Position;
use App\Models\User;
use App\Payroll\PayrollWorkflowService;
use App\Payroll\PayslipBuilder;
use Database\Seeders\RegulationSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\TerRatesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PayslipTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;
    private User $manager;
    private User $director;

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

        $this->hr = $this->userWithRole('hr_admin');
        $this->manager = $this->userWithRole('manager');
        $this->director = $this->userWithRole('director');
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function employee(string $nik, string $number, array $overrides = []): Employee
    {
        $position = Position::firstOrCreate(['name' => 'Staff'], ['base_salary' => 20_000_000, 'fixed_allowance' => 10_000_000]);

        return Employee::create(array_merge([
            'position_id' => $position->id, 'employee_number' => $number, 'name' => 'Budi Santoso',
            'join_date' => '2025-01-05', 'ptkp_status' => 'K/0', 'nik_ktp' => $nik,
            'npwp' => '123456789012000', 'bank_name' => 'BCA', 'bank_account' => '1234567890', 'bank_holder' => 'Budi',
        ], $overrides));
    }

    private function accountFor(Employee $employee): User
    {
        $user = $this->userWithRole('employee');
        $user->employee_id = $employee->id;
        $user->save();

        return $user;
    }

    /** @return PayrollPeriod periode berstatus approved atau paid */
    private function period(int $year, int $month, bool $paid): PayrollPeriod
    {
        $wf = app(PayrollWorkflowService::class);

        $id = $wf->createPeriod($this->hr, $year, $month);
        $wf->calculate($this->hr, $id);
        $wf->verify($this->manager, $id);
        $wf->approve($this->director, $id);

        if ($paid) {
            $wf->markPaid($this->director, $id);
        }

        return PayrollPeriod::findOrFail($id);
    }

    public function test_karyawan_hanya_melihat_periode_yang_sudah_paid(): void
    {
        $budi = $this->employee('3301000000000001', 'EMP-1');
        $this->period(2026, 1, true);
        $this->period(2026, 2, false); // approved, belum dibayar

        $this->actingAs($this->accountFor($budi))->get(route('slips.index'))
            ->assertOk()
            ->assertSee('Januari 2026')
            ->assertSee('25.253.726')
            ->assertDontSee('Februari 2026');
    }

    public function test_unduh_pdf_berhasil_aman_dan_tercatat_di_audit_log(): void
    {
        $budi = $this->employee('3301000000000001', 'EMP-1');
        $period = $this->period(2026, 1, true);
        $user = $this->accountFor($budi);

        $response = $this->actingAs($user)->get(route('slips.download', $period->id));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('slip-gaji-2026-01-EMP-1.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());

        $log = DB::table('audit_logs')->where('action', 'slip.download')->first();
        $this->assertSame($user->id, (int) $log->user_id);
    }

    public function test_isi_slip_benar_dan_tidak_membocorkan_data_pribadi(): void
    {
        $budi = $this->employee('3301000000000001', 'EMP-1');
        $period = $this->period(2026, 1, true);

        $slip = app(PayslipBuilder::class)->build($period->id, $budi->id);
        $html = view('slips.pdf', ['slip' => $slip])->render();

        foreach (['25.253.726', '3.920.800', '30.000.000', '600.000', '105.474', '120.000', '4.746.274', 'Gaji pokok', 'Tunjangan tetap', 'Januari 2026', '13%', 'EMP-1'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }

        foreach (['3301000000000001', '123456789012000', '1234567890'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
    }

    public function test_nama_berisi_html_dihindarkan_dari_injeksi(): void
    {
        $budi = $this->employee('3301000000000001', 'EMP-1', ['name' => '<script>alert(1)</script>']);
        $period = $this->period(2026, 1, true);

        $slip = app(PayslipBuilder::class)->build($period->id, $budi->id);
        $html = view('slips.pdf', ['slip' => $slip])->render();

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_tcsec_05_karyawan_tidak_dapat_membuka_slip_orang_lain(): void
    {
        $budi = $this->employee('3301000000000001', 'EMP-1');
        // Sari baru masuk Februari, jadi tidak punya baris payroll di periode Januari.
        $sari = $this->employee('3301000000000002', 'EMP-2', ['name' => 'Sari Dewi', 'join_date' => '2026-02-10']);
        $period = $this->period(2026, 1, true);

        $this->actingAs($this->accountFor($sari));

        $this->get(route('slips.download', $period->id))->assertNotFound();
        // Menyisipkan ID karyawan lain lewat input tidak berpengaruh.
        $this->get(route('slips.download', $period->id) . '?employee_id=' . $budi->id)->assertNotFound();
        $this->post(route('slips.download', $period->id), ['employee_id' => $budi->id])->assertStatus(405);

        $this->assertSame(0, DB::table('audit_logs')->where('action', 'slip.download')->count());
    }

    public function test_periode_yang_belum_paid_tidak_dapat_diunduh(): void
    {
        $budi = $this->employee('3301000000000001', 'EMP-1');
        $approved = $this->period(2026, 1, false);

        $this->actingAs($this->accountFor($budi))->get(route('slips.download', $approved->id))->assertNotFound();
        $this->get(route('slips.download', 9999))->assertNotFound();
    }

    public function test_peran_selain_karyawan_dan_tamu_ditolak(): void
    {
        $budi = $this->employee('3301000000000001', 'EMP-1');
        $period = $this->period(2026, 1, true);

        foreach (['hr_admin', 'manager', 'director', 'super_admin'] as $role) {
            $user = $this->userWithRole($role);
            $this->actingAs($user)->get(route('slips.index'))->assertForbidden();
            $this->actingAs($user)->get(route('slips.download', $period->id))->assertForbidden();
        }

        auth()->logout();
        $this->get(route('slips.index'))->assertRedirect(route('login'));
        $this->get(route('slips.download', $period->id))->assertRedirect(route('login'));
    }

    public function test_akun_karyawan_yang_belum_tertaut(): void
    {
        $this->employee('3301000000000001', 'EMP-1');
        $period = $this->period(2026, 1, true);
        $orphan = $this->userWithRole('employee');

        $this->actingAs($orphan)->get(route('slips.index'))->assertOk()->assertSee('belum tertaut');
        $this->get(route('slips.download', $period->id))->assertNotFound();
    }

    public function test_menu_dasbor_karyawan_menuju_slip_gaji(): void
    {
        $budi = $this->employee('3301000000000001', 'EMP-1');

        $this->actingAs($this->accountFor($budi))->get('/dashboard')
            ->assertSee('Slip Gaji Saya')
            ->assertSee(route('slips.index'));
    }

    public function test_perintah_membuat_akun_karyawan_tertaut_ke_data_karyawan(): void
    {
        $budi = $this->employee('3301000000000001', 'EMP-1');

        $this->artisan('payroll:create-user', ['email' => 'budi@contoh.test', 'role' => 'employee', '--employee-number' => 'EMP-1'])
            ->expectsQuestion('Kata sandi (min. 12 karakter)', 'KataSandiKuat123!')
            ->expectsQuestion('Ulangi kata sandi', 'KataSandiKuat123!')
            ->assertSuccessful();

        $user = User::where('email', 'budi@contoh.test')->firstOrFail();
        $this->assertSame($budi->id, (int) $user->employee_id);
        $this->assertTrue($user->hasRole('employee'));
        $this->assertSame('Budi Santoso', $user->name);
    }

    public function test_perintah_menolak_tautan_yang_tidak_valid(): void
    {
        $budi = $this->employee('3301000000000001', 'EMP-1');
        $this->accountFor($budi);

        $this->artisan('payroll:create-user', ['email' => 'a@contoh.test', 'role' => 'employee'])->assertFailed();
        $this->artisan('payroll:create-user', ['email' => 'b@contoh.test', 'role' => 'employee', '--employee-number' => 'EMP-99'])->assertFailed();
        $this->artisan('payroll:create-user', ['email' => 'c@contoh.test', 'role' => 'employee', '--employee-number' => 'EMP-1'])->assertFailed();
        $this->artisan('payroll:create-user', ['email' => 'd@contoh.test', 'role' => 'manager', '--employee-number' => 'EMP-1'])->assertFailed();

        $this->assertSame(0, User::whereIn('email', ['a@contoh.test', 'b@contoh.test', 'c@contoh.test', 'd@contoh.test'])->count());
    }
}

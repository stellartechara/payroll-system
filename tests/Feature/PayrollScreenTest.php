<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\MonthlyVariable;
use App\Models\OvertimeEntry;
use App\Models\PayrollPeriod;
use App\Models\Position;
use App\Models\User;
use App\Payroll\PayrollInputsFingerprint;
use Database\Seeders\RegulationSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\TerRatesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PayrollScreenTest extends TestCase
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

        $this->hr = $this->user('hr_admin');
        $this->manager = $this->user('manager');
        $this->director = $this->user('director');
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function employee(int $base = 20_000_000, int $allowance = 10_000_000, string $nik = '3301000000000001', array $overrides = []): Employee
    {
        $position = Position::firstOrCreate(['name' => "Pos-{$base}-{$allowance}"], ['base_salary' => $base, 'fixed_allowance' => $allowance]);

        return Employee::create(array_merge([
            'position_id' => $position->id, 'employee_number' => 'EMP-' . $nik, 'name' => 'Karyawan ' . substr($nik, -2),
            'join_date' => '2025-01-05', 'ptkp_status' => 'K/0', 'nik_ktp' => $nik,
            'npwp' => '123456789012000', 'bank_name' => 'BCA', 'bank_account' => '1234567890', 'bank_holder' => 'Pemilik',
        ], $overrides));
    }

    private function createPeriod(): PayrollPeriod
    {
        $this->actingAs($this->hr)->post(route('payroll.store'), ['year' => 2026, 'month' => 1])->assertSessionHasNoErrors();

        return PayrollPeriod::firstOrFail();
    }

    public function test_alur_lengkap_lewat_layar_dari_buat_periode_sampai_dibayar(): void
    {
        $this->employee();
        $period = $this->createPeriod();

        $this->actingAs($this->hr)->post(route('payroll.calculate', $period))->assertSessionHas('status');

        $this->actingAs($this->hr)->get(route('payroll.show', $period))
            ->assertOk()->assertSee('25.253.726')->assertSee('Hitung ulang payroll');

        $this->actingAs($this->manager)->post(route('payroll.verify', $period))->assertSessionHas('status');
        $this->assertSame('verified', $period->fresh()->status);

        $this->actingAs($this->director)->post(route('payroll.approve', $period))->assertSessionHas('status');
        $this->assertSame('approved', $period->fresh()->status);

        $this->actingAs($this->director)->post(route('payroll.paid', $period))->assertSessionHas('status');
        $this->assertSame('paid', $period->fresh()->status);

        $this->actingAs($this->director)->get(route('payroll.show', $period))->assertOk()->assertSee('Dibayar');
    }

    public function test_periode_ganda_ditolak_dan_validasi_input(): void
    {
        $this->createPeriod();

        $this->actingAs($this->hr)->post(route('payroll.store'), ['year' => 2026, 'month' => 1])->assertSessionHas('error');
        $this->actingAs($this->hr)->post(route('payroll.store'), ['year' => 2026, 'month' => 13])->assertSessionHasErrors('month');
        $this->actingAs($this->hr)->post(route('payroll.store'), ['year' => 1999, 'month' => 5])->assertSessionHasErrors('year');

        $this->assertSame(1, PayrollPeriod::count());
    }

    public function test_pembatasan_peran_pada_aksi_payroll(): void
    {
        $this->employee();
        $period = $this->createPeriod();

        $this->actingAs($this->user('employee'))->get(route('payroll.index'))->assertForbidden();
        $this->actingAs($this->user('super_admin'))->get(route('payroll.index'))->assertForbidden();

        $this->actingAs($this->manager)->post(route('payroll.store'), ['year' => 2026, 'month' => 2])->assertForbidden();
        $this->actingAs($this->manager)->post(route('payroll.calculate', $period))->assertForbidden();
        $this->actingAs($this->hr)->post(route('payroll.verify', $period))->assertForbidden();
        $this->actingAs($this->hr)->post(route('payroll.approve', $period))->assertForbidden();

        $this->actingAs($this->manager)->get(route('payroll.variables', $period))->assertForbidden();
        $this->actingAs($this->director)->get(route('payroll.overtime', $period))->assertForbidden();
    }

    public function test_tombol_aksi_hanya_tampil_sesuai_peran_dan_status(): void
    {
        $this->employee();
        $period = $this->createPeriod();
        $this->actingAs($this->hr)->post(route('payroll.calculate', $period));

        $this->actingAs($this->hr)->get(route('payroll.show', $period))
            ->assertSee('Hitung ulang payroll')->assertDontSee('Verifikasi')->assertDontSee('Setujui');

        $this->actingAs($this->manager)->get(route('payroll.show', $period))
            ->assertSee('Verifikasi')->assertDontSee('Hitung ulang payroll')->assertDontSee('Setujui');

        $this->actingAs($this->director)->get(route('payroll.show', $period))
            ->assertDontSee('Verifikasi')->assertDontSee('Hitung ulang payroll');
    }

    public function test_variabel_bulanan_tersimpan_dan_masuk_audit_log(): void
    {
        $employee = $this->employee();
        $period = $this->createPeriod();

        $this->actingAs($this->hr)->put(route('payroll.variables.save', $period), [
            'bonus' => [$employee->id => '500000'],
            'penalty' => [$employee->id => ''],
            'cash_advance' => [$employee->id => '300000'],
        ])->assertSessionHasNoErrors();

        $row = MonthlyVariable::firstOrFail();
        $this->assertSame(500_000, (int) $row->bonus);
        $this->assertSame(0, (int) $row->penalty);
        $this->assertSame(300_000, (int) $row->cash_advance);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'monthly_variable.created')->count());

        $this->actingAs($this->hr)->put(route('payroll.variables.save', $period), [
            'bonus' => [$employee->id => '750000'], 'penalty' => [$employee->id => '0'], 'cash_advance' => [$employee->id => '300000'],
        ]);

        $log = DB::table('audit_logs')->where('action', 'monthly_variable.updated')->first();
        $this->assertEquals(500_000, json_decode($log->old_value, true)['bonus']);
        $this->assertEquals(750_000, json_decode($log->new_value, true)['bonus']);
    }

    public function test_variabel_negatif_atau_bukan_angka_ditolak(): void
    {
        $employee = $this->employee();
        $period = $this->createPeriod();

        $this->actingAs($this->hr)->put(route('payroll.variables.save', $period), ['bonus' => [$employee->id => '-1']])
            ->assertSessionHasErrors("bonus.{$employee->id}");
        $this->actingAs($this->hr)->put(route('payroll.variables.save', $period), ['bonus' => [$employee->id => 'abc']])
            ->assertSessionHasErrors("bonus.{$employee->id}");

        $this->assertSame(0, MonthlyVariable::count());
    }

    public function test_lembur_per_hari_valid_dan_validasinya(): void
    {
        $employee = $this->employee();
        $period = $this->createPeriod();
        $valid = ['employee_id' => $employee->id, 'work_date' => '2026-01-12', 'day_type' => 'weekday', 'minutes' => 90];

        $this->actingAs($this->hr)->post(route('payroll.overtime.store', $period), $valid)->assertSessionHasNoErrors();
        $this->assertSame(1, OvertimeEntry::count());

        $post = fn (array $o) => $this->actingAs($this->hr)->post(route('payroll.overtime.store', $period), array_merge($valid, $o));

        $post(['work_date' => '2026-02-03'])->assertSessionHasErrors('work_date');                  // di luar periode
        $post([])->assertSessionHasErrors('work_date');                                             // duplikat hari
        $post(['work_date' => '2026-01-13', 'minutes' => 300])->assertSessionHasErrors('minutes');  // > 4 jam hari kerja
        $post(['work_date' => '2026-01-14', 'day_type' => 'xx'])->assertSessionHasErrors('day_type');
        $post(['work_date' => '2026-01-15', 'employee_id' => 9999])->assertSessionHasErrors('employee_id');
        $post(['work_date' => '2026-01-17', 'day_type' => 'holiday', 'minutes' => 540])->assertSessionHasNoErrors(); // libur boleh > 4 jam

        $this->assertSame(2, OvertimeEntry::count());
    }

    public function test_lembur_dapat_dihapus_dan_tercatat(): void
    {
        $employee = $this->employee();
        $period = $this->createPeriod();
        $this->actingAs($this->hr)->post(route('payroll.overtime.store', $period), [
            'employee_id' => $employee->id, 'work_date' => '2026-01-12', 'day_type' => 'weekday', 'minutes' => 60,
        ]);
        $entry = OvertimeEntry::firstOrFail();

        $this->actingAs($this->hr)->delete(route('payroll.overtime.destroy', [$period, $entry]))->assertSessionHas('status');

        $this->assertSame(0, OvertimeEntry::count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'overtime_entry.deleted')->count());
    }

    public function test_variabel_dan_lembur_tidak_dapat_diubah_setelah_draft(): void
    {
        $employee = $this->employee();
        $period = $this->createPeriod();
        DB::table('payroll_periods')->where('id', $period->id)->update(['status' => 'verified']);

        $this->actingAs($this->hr)->put(route('payroll.variables.save', $period), ['bonus' => [$employee->id => '1000']])
            ->assertSessionHas('error');
        $this->actingAs($this->hr)->post(route('payroll.overtime.store', $period), [
            'employee_id' => $employee->id, 'work_date' => '2026-01-12', 'day_type' => 'weekday', 'minutes' => 60,
        ])->assertSessionHas('error');

        $this->assertSame(0, MonthlyVariable::count());
        $this->assertSame(0, OvertimeEntry::count());
    }

    public function test_hasil_hitung_memakai_variabel_dan_lembur_dari_layar(): void
    {
        $employee = $this->employee(17_300_000, 0, '3301000000000002', ['ptkp_status' => 'TK/0']);
        $period = $this->createPeriod();

        $this->actingAs($this->hr)->put(route('payroll.variables.save', $period), [
            'bonus' => [$employee->id => '500000'], 'penalty' => [$employee->id => '50000'], 'cash_advance' => [$employee->id => '300000'],
        ]);
        $this->actingAs($this->hr)->post(route('payroll.overtime.store', $period), [
            'employee_id' => $employee->id, 'work_date' => '2026-01-12', 'day_type' => 'weekday', 'minutes' => 90,
        ]);
        $this->actingAs($this->hr)->post(route('payroll.calculate', $period));

        // Angka yang sama dengan PayrollPeriodServiceTest: THP Rp15.673.454.
        $this->actingAs($this->hr)->get(route('payroll.show', $period))->assertSee('15.673.454');
    }

    public function test_data_berubah_setelah_dihitung_menghalangi_verifikasi_sampai_dihitung_ulang(): void
    {
        $employee = $this->employee();
        $period = $this->createPeriod();
        $this->actingAs($this->hr)->post(route('payroll.calculate', $period));

        $employee->update(['ptkp_status' => 'K/1']); // masukan berubah setelah perhitungan

        $this->actingAs($this->manager)->post(route('payroll.verify', $period))
            ->assertSessionHas('error');
        $this->assertStringContainsString('berubah sejak perhitungan terakhir', session('error'));
        $this->assertSame('draft', $period->fresh()->status);

        $this->actingAs($this->manager)->get(route('payroll.show', $period))
            ->assertSee('berubah sejak perhitungan terakhir');

        $this->actingAs($this->hr)->post(route('payroll.calculate', $period));
        $this->actingAs($this->manager)->post(route('payroll.verify', $period))->assertSessionHas('status');
        $this->assertSame('verified', $period->fresh()->status);
    }

    public function test_data_master_berubah_setelah_verifikasi_menghalangi_persetujuan(): void
    {
        $employee = $this->employee();
        $period = $this->createPeriod();
        $this->actingAs($this->hr)->post(route('payroll.calculate', $period));
        $this->actingAs($this->manager)->post(route('payroll.verify', $period));

        $employee->position->update(['base_salary' => 25_000_000]);

        $this->actingAs($this->director)->post(route('payroll.approve', $period))->assertSessionHas('error');
        $this->assertSame('verified', $period->fresh()->status);
    }

    public function test_reject_wajib_alasan_dan_mengembalikan_ke_draft(): void
    {
        $this->employee();
        $period = $this->createPeriod();
        $this->actingAs($this->hr)->post(route('payroll.calculate', $period));
        $this->actingAs($this->manager)->post(route('payroll.verify', $period));

        $this->actingAs($this->director)->post(route('payroll.reject', $period), ['reason' => ''])
            ->assertSessionHasErrors('reason');
        $this->assertSame('verified', $period->fresh()->status);

        $this->actingAs($this->director)->post(route('payroll.reject', $period), ['reason' => 'Lembur belum sesuai absensi'])
            ->assertSessionHas('status');
        $this->assertSame('draft', $period->fresh()->status);

        $this->actingAs($this->hr)->get(route('payroll.show', $period))->assertSee('Lembur belum sesuai absensi');
    }

    public function test_sidik_jari_stabil_dan_berubah_bila_masukan_berubah(): void
    {
        $employee = $this->employee();
        $period = $this->createPeriod();
        $fp = app(PayrollInputsFingerprint::class);

        $a = $fp->forPeriod($period->id);
        $this->assertSame($a, $fp->forPeriod($period->id));

        MonthlyVariable::create(['period_id' => $period->id, 'employee_id' => $employee->id, 'bonus' => 1000]);
        $b = $fp->forPeriod($period->id);
        $this->assertNotSame($a, $b);

        OvertimeEntry::create(['period_id' => $period->id, 'employee_id' => $employee->id, 'work_date' => '2026-01-12', 'day_type' => 'weekday', 'minutes' => 60]);
        $this->assertNotSame($b, $fp->forPeriod($period->id));
    }

    public function test_daftar_periode_menampilkan_status_dan_total(): void
    {
        $this->employee();
        $period = $this->createPeriod();
        $this->actingAs($this->hr)->post(route('payroll.calculate', $period));

        $this->actingAs($this->manager)->get(route('payroll.index'))
            ->assertOk()->assertSee('Januari 2026')->assertSee('Draft')->assertSee('25.253.726');
    }
}

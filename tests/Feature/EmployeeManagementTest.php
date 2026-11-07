<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EmployeeManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(RolesSeeder::class);

        $this->hr = User::factory()->create();
        $this->hr->assignRole('hr_admin');
        $this->actingAs($this->hr);
    }

    private function position(): Position
    {
        return Position::firstOrCreate(['name' => 'Staff'], ['base_salary' => 10_000_000, 'fixed_allowance' => 2_000_000]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'position_id' => $this->position()->id,
            'employee_number' => 'EMP-001',
            'name' => 'Budi Santoso',
            'join_date' => '2026-01-05',
            'ptkp_status' => 'K/0',
            'nik_ktp' => '3301012345670001',
            'npwp' => '123456789012000',
            'bank_name' => 'BCA',
            'bank_account' => '1234567890',
            'bank_holder' => 'Budi Santoso',
        ], $overrides);
    }

    private function createEmployee(array $overrides = []): Employee
    {
        return Employee::create($this->payload($overrides));
    }

    public function test_hr_admin_menambah_karyawan_dan_data_sensitif_terenkripsi(): void
    {
        $this->post(route('employees.store'), $this->payload())->assertRedirect(route('employees.index'));

        $raw = DB::table('employees')->first();
        $this->assertNotSame('3301012345670001', $raw->nik_ktp);
        $this->assertNotSame('1234567890', $raw->bank_account);
        $this->assertSame(Employee::hashNik('3301012345670001'), $raw->nik_ktp_hash);

        $employee = Employee::firstOrFail();
        $this->assertSame('3301012345670001', $employee->nik_ktp);
        $this->assertTrue($employee->hasTaxId());
    }

    public function test_nik_npwp_dan_rekening_dengan_tanda_baca_dinormalkan(): void
    {
        $this->post(route('employees.store'), $this->payload([
            'nik_ktp' => '3301 0123 4567 0001',
            'npwp' => '12.345.678.9-012.000',
            'bank_account' => '123-456-7890',
        ]))->assertSessionHasNoErrors();

        $employee = Employee::firstOrFail();
        $this->assertSame('3301012345670001', $employee->nik_ktp);
        $this->assertSame('123456789012000', $employee->npwp);
        $this->assertSame('1234567890', $employee->bank_account);
    }

    public function test_npwp_boleh_kosong_dan_karyawan_dianggap_tanpa_identitas_pajak(): void
    {
        $this->post(route('employees.store'), $this->payload(['npwp' => '']))->assertSessionHasNoErrors();

        $this->assertFalse(Employee::firstOrFail()->hasTaxId());
    }

    public function test_validasi_data_tidak_valid_ditolak(): void
    {
        $cases = [
            'nik_ktp' => ['nik_ktp' => '123'],
            'npwp' => ['npwp' => '12345'],
            'ptkp_status' => ['ptkp_status' => 'XX'],
            'end_date' => ['end_date' => '2025-12-31'], // sebelum tanggal masuk
            'bank_account' => ['bank_account' => '12'],
            'position_id' => ['position_id' => 9999],
            'name' => ['name' => ''],
        ];

        foreach ($cases as $field => $override) {
            $this->post(route('employees.store'), $this->payload($override))->assertSessionHasErrors($field);
        }

        $this->assertSame(0, Employee::count());
    }

    public function test_nik_ganda_ditolak(): void
    {
        $this->createEmployee();

        $this->post(route('employees.store'), $this->payload(['employee_number' => 'EMP-002']))
            ->assertSessionHasErrors('nik_ktp');

        $this->assertSame(1, Employee::count());
    }

    public function test_daftar_menyamarkan_data_pribadi(): void
    {
        $this->createEmployee();

        $this->get(route('employees.index'))
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertSee('3301••••••••0001')
            ->assertDontSee('3301012345670001')
            ->assertDontSee('123456789012000');
    }

    public function test_form_ubah_tidak_mengirim_data_sensitif_lengkap_ke_browser(): void
    {
        $employee = $this->createEmployee();

        $this->get(route('employees.edit', $employee))
            ->assertOk()
            ->assertSee('3301••••••••0001')
            ->assertDontSee('3301012345670001')
            ->assertDontSee('123456789012000');
    }

    public function test_ubah_tanpa_mengisi_data_sensitif_tidak_mengubahnya(): void
    {
        $employee = $this->createEmployee();

        $this->put(route('employees.update', $employee), $this->payload([
            'name' => 'Budi S.', 'nik_ktp' => '', 'npwp' => '', 'bank_account' => '',
        ]))->assertSessionHasNoErrors();

        $fresh = Employee::findOrFail($employee->id);
        $this->assertSame('Budi S.', $fresh->name);
        $this->assertSame('3301012345670001', $fresh->nik_ktp);
        $this->assertSame('123456789012000', $fresh->npwp);
        $this->assertSame('1234567890', $fresh->bank_account);
    }

    public function test_ubah_rekening_berhasil_dan_tidak_bocor_ke_audit_log(): void
    {
        $employee = $this->createEmployee();

        $this->put(route('employees.update', $employee), $this->payload([
            'nik_ktp' => '', 'npwp' => '', 'bank_account' => '9876543210',
        ]))->assertSessionHasNoErrors();

        $this->assertSame('9876543210', Employee::findOrFail($employee->id)->bank_account);

        $logs = DB::table('audit_logs')->get()->map(fn ($l) => $l->old_value . $l->new_value)->implode('');
        $this->assertStringNotContainsString('9876543210', $logs);
        $this->assertStringNotContainsString('1234567890', $logs);
        $this->assertStringNotContainsString('3301012345670001', $logs);

        $log = DB::table('audit_logs')->where('action', 'employee.updated')->orderByDesc('id')->first();
        $this->assertSame($this->hr->id, (int) $log->user_id);
        $this->assertSame('***', json_decode($log->new_value, true)['bank_account']);
    }

    public function test_npwp_dapat_dihapus_lewat_checkbox(): void
    {
        $employee = $this->createEmployee();

        $this->put(route('employees.update', $employee), $this->payload([
            'nik_ktp' => '', 'npwp' => '', 'bank_account' => '', 'clear_npwp' => '1',
        ]))->assertSessionHasNoErrors();

        $this->assertFalse(Employee::findOrFail($employee->id)->hasTaxId());
    }

    public function test_nik_ganda_saat_mengubah_ditolak_tetapi_nik_sendiri_boleh(): void
    {
        $this->createEmployee();
        $other = $this->createEmployee(['employee_number' => 'EMP-002', 'nik_ktp' => '3301012345670002']);

        $this->put(route('employees.update', $other), $this->payload([
            'employee_number' => 'EMP-002', 'nik_ktp' => '3301012345670001', 'npwp' => '', 'bank_account' => '',
        ]))->assertSessionHasErrors('nik_ktp');

        $this->put(route('employees.update', $other), $this->payload([
            'employee_number' => 'EMP-002', 'nik_ktp' => '3301012345670002', 'npwp' => '', 'bank_account' => '',
        ]))->assertSessionHasNoErrors();
    }

    public function test_cari_berdasarkan_nama_dan_nik(): void
    {
        $this->createEmployee();
        $this->createEmployee(['employee_number' => 'EMP-002', 'name' => 'Sari Dewi', 'nik_ktp' => '3301012345670002']);

        $this->get(route('employees.index', ['q' => 'Sari']))->assertSee('Sari Dewi')->assertDontSee('Budi Santoso');
        $this->get(route('employees.index', ['q' => '3301012345670001']))->assertSee('Budi Santoso')->assertDontSee('Sari Dewi');
        $this->get(route('employees.index', ['q' => 'EMP-002']))->assertSee('Sari Dewi')->assertDontSee('Budi Santoso');
    }

    public function test_hapus_karyawan_tanpa_riwayat_payroll_adalah_soft_delete(): void
    {
        $employee = $this->createEmployee();

        $this->delete(route('employees.destroy', $employee))->assertRedirect(route('employees.index'));

        $this->assertSoftDeleted('employees', ['id' => $employee->id]);
    }

    public function test_karyawan_dengan_riwayat_payroll_tidak_dapat_dihapus(): void
    {
        $employee = $this->createEmployee();

        $periodId = DB::table('payroll_periods')->insertGetId([
            'year' => 2026, 'month' => 1, 'status' => 'draft',
            'created_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('payroll_items')->insert([
            'period_id' => $periodId, 'employee_id' => $employee->id,
            'gross_cash' => 1, 'gross_tax' => 1, 'bpjs_employee' => 0, 'bpjs_company' => 0,
            'pph21' => 0, 'take_home_pay' => 1, 'params_snapshot' => '{}',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->delete(route('employees.destroy', $employee))->assertSessionHas('error');

        $this->assertNotSoftDeleted('employees', ['id' => $employee->id]);
    }

    public function test_peran_selain_hr_admin_dan_tamu_ditolak(): void
    {
        foreach (['manager', 'director', 'super_admin', 'employee'] as $role) {
            $user = User::factory()->create();
            $user->assignRole($role);

            $this->actingAs($user)->get(route('employees.index'))->assertForbidden();
            $this->actingAs($user)->post(route('employees.store'), $this->payload())->assertForbidden();
        }

        $this->assertSame(0, Employee::count());

        auth()->logout();
        $this->get(route('employees.index'))->assertRedirect(route('login'));
    }

    public function test_menu_dasbor_hr_admin_menuju_modul_yang_sudah_dibangun(): void
    {
        $this->get('/dashboard')
            ->assertSee(route('employees.index'))
            ->assertSee(route('positions.index'));
    }
}

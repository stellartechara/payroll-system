<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Position;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EmployeeEncryptionTest extends TestCase
{
    use RefreshDatabase;

    private function makeEmployee(array $overrides = []): Employee
    {
        $position = Position::firstOrCreate(
            ['name' => 'Staff'],
            ['base_salary' => 10_000_000, 'fixed_allowance' => 2_000_000],
        );

        return Employee::create(array_merge([
            'position_id' => $position->id,
            'employee_number' => 'EMP-001',
            'name' => 'Budi Santoso',
            'join_date' => '2026-01-05',
            'ptkp_status' => 'K/0',
            'nik_ktp' => '3301012345670001',
            'npwp' => '12.345.678.9-012.000',
            'bank_name' => 'BCA',
            'bank_account' => '1234567890',
            'bank_holder' => 'Budi Santoso',
        ], $overrides));
    }

    public function test_data_sensitif_tersimpan_terenkripsi_di_database(): void
    {
        $employee = $this->makeEmployee();

        $raw = DB::table('employees')->where('id', $employee->id)->first();

        $this->assertNotSame('3301012345670001', $raw->nik_ktp);
        $this->assertNotSame('12.345.678.9-012.000', $raw->npwp);
        $this->assertNotSame('1234567890', $raw->bank_account);
    }

    public function test_data_terbaca_normal_lewat_model(): void
    {
        $employee = $this->makeEmployee();

        $fresh = Employee::find($employee->id);

        $this->assertSame('3301012345670001', $fresh->nik_ktp);
        $this->assertSame('1234567890', $fresh->bank_account);
        $this->assertTrue($fresh->hasTaxId());
    }

    public function test_hash_nik_terisi_dan_mencegah_duplikat(): void
    {
        $employee = $this->makeEmployee();
        $this->assertSame(Employee::hashNik('3301012345670001'), $employee->nik_ktp_hash);

        $this->expectException(QueryException::class);
        $this->makeEmployee(['employee_number' => 'EMP-002']); // NIK sama
    }

    public function test_tanpa_npwp_tidak_punya_identitas_pajak(): void
    {
        $employee = $this->makeEmployee(['npwp' => null]);

        $this->assertFalse($employee->hasTaxId());
    }
}
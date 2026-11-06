<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\MonthlyVariable;
use App\Models\Position;
use App\Models\RegulationParameter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditTrailTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actor = User::factory()->create();
        $this->actingAs($this->actor);
    }

    private function employee(): Employee
    {
        $position = Position::create(['name' => 'Staff', 'base_salary' => 10_000_000, 'fixed_allowance' => 2_000_000]);

        return Employee::create([
            'position_id' => $position->id, 'employee_number' => 'EMP-1', 'name' => 'Budi Santoso',
            'join_date' => '2026-01-05', 'ptkp_status' => 'K/0',
            'nik_ktp' => '3301012345670001', 'npwp' => '12.345.678.9-012.000',
            'bank_name' => 'BCA', 'bank_account' => '1234567890', 'bank_holder' => 'Budi Santoso',
        ]);
    }

    private function lastLog(string $action): object
    {
        $log = DB::table('audit_logs')->where('action', $action)->orderByDesc('id')->first();
        $this->assertNotNull($log, "Log '{$action}' tidak ditemukan.");

        return $log;
    }

    public function test_perubahan_gaji_pokok_mencatat_aktor_nilai_lama_dan_baru(): void
    {
        $position = Position::create(['name' => 'Staff', 'base_salary' => 10_000_000, 'fixed_allowance' => 2_000_000]);
        $position->update(['base_salary' => 12_000_000]);

        $log = $this->lastLog('position.updated');

        $this->assertSame($this->actor->id, (int) $log->user_id);
        $this->assertSame((string) $position->id, $log->entity_id);
        $this->assertEquals(10_000_000, json_decode($log->old_value, true)['base_salary']);
        $this->assertEquals(12_000_000, json_decode($log->new_value, true)['base_salary']);
    }

    public function test_data_sensitif_tidak_pernah_masuk_audit_log(): void
    {
        $employee = $this->employee();
        $employee->update(['nik_ktp' => '3301019999990002', 'bank_account' => '9876543210', 'npwp' => null]);

        $all = DB::table('audit_logs')->get()
            ->map(fn ($r) => $r->old_value . $r->new_value)->implode('');

        foreach (['3301012345670001', '3301019999990002', '1234567890', '9876543210', '12.345.678.9-012.000'] as $secret) {
            $this->assertStringNotContainsString($secret, $all);
        }

        // Namun perubahan kolom tersebut tetap tercatat (dengan nilai disamarkan).
        $new = json_decode($this->lastLog('employee.updated')->new_value, true);
        $this->assertSame('***', $new['nik_ktp']);
        $this->assertSame('***', $new['bank_account']);
    }

    public function test_pembuatan_dan_penghapusan_karyawan_tercatat(): void
    {
        $employee = $this->employee();
        $this->lastLog('employee.created');

        $employee->delete();
        $this->lastLog('employee.deleted');

        $employee->restore();
        $this->lastLog('employee.restored');
    }

    public function test_perubahan_parameter_regulasi_tercatat(): void
    {
        $param = RegulationParameter::create([
            'key' => 'bpjs.health_wage_cap', 'value' => '12000000', 'effective_from' => '2026-01-01',
        ]);
        $param->update(['value' => '15000000']);

        $log = $this->lastLog('regulation_parameter.updated');

        $this->assertSame('12000000', json_decode($log->old_value, true)['value']);
        $this->assertSame('15000000', json_decode($log->new_value, true)['value']);
    }

    public function test_perubahan_variabel_lembur_dan_bonus_tercatat(): void
    {
        $employee = $this->employee();
        $periodId = DB::table('payroll_periods')->insertGetId([
            'year' => 2026, 'month' => 1, 'status' => 'draft',
            'created_by' => $this->actor->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $variable = MonthlyVariable::create([
            'period_id' => $periodId, 'employee_id' => $employee->id,
            'overtime_weekday_minutes' => 60, 'bonus' => 0,
        ]);
        $variable->update(['overtime_weekday_minutes' => 180, 'bonus' => 500_000]);

        $log = $this->lastLog('monthly_variable.updated');

        $this->assertEquals(60, json_decode($log->old_value, true)['overtime_weekday_minutes']);
        $this->assertEquals(180, json_decode($log->new_value, true)['overtime_weekday_minutes']);
        $this->assertEquals(500_000, json_decode($log->new_value, true)['bonus']);
    }

    public function test_save_tanpa_perubahan_tidak_membuat_log(): void
    {
        $position = Position::create(['name' => 'Staff', 'base_salary' => 10_000_000, 'fixed_allowance' => 0]);
        $before = DB::table('audit_logs')->count();

        $position->save();

        $this->assertSame($before, DB::table('audit_logs')->count());
    }
}

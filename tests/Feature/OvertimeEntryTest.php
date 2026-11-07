<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\OvertimeEntry;
use App\Models\Position;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OvertimeEntryTest extends TestCase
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
        $position = Position::create(['name' => 'Staff', 'base_salary' => 10_000_000, 'fixed_allowance' => 0]);

        return Employee::create([
            'position_id' => $position->id, 'employee_number' => 'EMP-1', 'name' => 'Budi',
            'join_date' => '2025-01-05', 'ptkp_status' => 'K/0', 'nik_ktp' => '3301000000000001',
            'bank_name' => 'BCA', 'bank_account' => '1234567890', 'bank_holder' => 'Budi',
        ]);
    }

    private function period(string $status): int
    {
        return DB::table('payroll_periods')->insertGetId([
            'year' => 2026, 'month' => 1, 'status' => $status,
            'created_by' => $this->actor->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function entry(int $periodId, int $employeeId, string $date = '2026-01-12'): OvertimeEntry
    {
        return OvertimeEntry::create([
            'period_id' => $periodId, 'employee_id' => $employeeId,
            'work_date' => $date, 'day_type' => 'weekday', 'minutes' => 60,
        ]);
    }

    public function test_perubahan_lembur_tercatat_di_audit_log(): void
    {
        $entry = $this->entry($this->period('draft'), $this->employee()->id);
        $entry->update(['minutes' => 120]);

        $this->assertSame(1, DB::table('audit_logs')->where('action', 'overtime_entry.created')->count());

        $log = DB::table('audit_logs')->where('action', 'overtime_entry.updated')->first();
        $this->assertEquals(60, json_decode($log->old_value, true)['minutes']);
        $this->assertEquals(120, json_decode($log->new_value, true)['minutes']);
        $this->assertSame($this->actor->id, (int) $log->user_id);
    }

    public function test_satu_catatan_per_karyawan_per_hari(): void
    {
        $periodId = $this->period('draft');
        $employeeId = $this->employee()->id;
        $this->entry($periodId, $employeeId);

        $this->expectException(QueryException::class);
        $this->entry($periodId, $employeeId);
    }

    public function test_periode_terkunci_menolak_lembur_baru_ubah_dan_hapus(): void
    {
        $employeeId = $this->employee()->id;
        $draftId = $this->period('draft');
        $entry = $this->entry($draftId, $employeeId);

        DB::table('payroll_periods')->where('id', $draftId)->update(['status' => 'verified']);
        $entry->update(['minutes' => 90]); // verified masih boleh diubah di level database

        DB::table('payroll_periods')->where('id', $draftId)->update(['status' => 'approved']);

        foreach ([
            fn () => $entry->update(['minutes' => 30]),
            fn () => $entry->delete(),
            fn () => $this->entry($draftId, $employeeId, '2026-01-13'),
        ] as $action) {
            try {
                $action();
                $this->fail('Seharusnya ditolak oleh trigger database.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('terkunci', $e->getMessage());
            }
        }

        $this->assertEquals(90, DB::table('overtime_entries')->where('id', $entry->id)->value('minutes'));
    }
}

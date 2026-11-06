<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use App\Payroll\PayrollWorkflowService;
use Database\Seeders\RegulationSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\TerRatesSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PayrollWorkflowServiceTest extends TestCase
{
    use RefreshDatabase;

    private PayrollWorkflowService $wf;

    protected function setUp(): void
    {
        parent::setUp();

        if (! is_file(database_path('data/ter_rates.csv'))) {
            $this->markTestSkipped('database/data/ter_rates.csv belum ada.');
        }

        $this->seed(RolesSeeder::class);
        $this->seed(RegulationSeeder::class);
        $this->seed(TerRatesSeeder::class);
        $this->wf = app(PayrollWorkflowService::class);
    }

    private function user(string ...$roles): User
    {
        $user = User::factory()->create();
        $user->assignRole(...$roles);

        return $user;
    }

    private function newPeriod(User $creator): int
    {
        $position = Position::create(['name' => 'Staff', 'base_salary' => 20_000_000, 'fixed_allowance' => 10_000_000]);
        Employee::create([
            'position_id' => $position->id, 'employee_number' => 'EMP-1', 'name' => 'Budi',
            'join_date' => '2025-01-05', 'ptkp_status' => 'K/0', 'nik_ktp' => '3301000000000001',
            'npwp' => '12.345.678.9-012.000', 'bank_name' => 'BCA',
            'bank_account' => '1234567890', 'bank_holder' => 'Budi',
        ]);

        return DB::table('payroll_periods')->insertGetId([
            'year' => 2026, 'month' => 1, 'status' => 'draft',
            'created_by' => $creator->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function periodStatus(int $periodId): string
    {
        return DB::table('payroll_periods')->where('id', $periodId)->value('status');
    }

    private function assertBlocked(string $exceptionClass, callable $action): void
    {
        try {
            $action();
        } catch (\Throwable $e) {
            $this->assertInstanceOf($exceptionClass, $e);

            return;
        }

        $this->fail("Seharusnya ditolak dengan {$exceptionClass}, tetapi berhasil.");
    }

    private function approvedPeriod(): array
    {
        $hr = $this->user('hr_admin');
        $mgr = $this->user('manager');
        $dir = $this->user('director');
        $id = $this->newPeriod($hr);

        $this->wf->calculate($hr, $id);
        $this->wf->verify($mgr, $id);
        $this->wf->approve($dir, $id);

        return [$id, $hr, $mgr, $dir];
    }

    public function test_alur_lengkap_draft_sampai_paid(): void
    {
        $hr = $this->user('hr_admin');
        $mgr = $this->user('manager');
        $dir = $this->user('director');
        $id = $this->newPeriod($hr);

        $this->wf->calculate($hr, $id);
        $this->assertSame('draft', $this->periodStatus($id));

        $this->wf->verify($mgr, $id);
        $this->assertSame('verified', $this->periodStatus($id));

        $this->wf->approve($dir, $id);
        $this->assertSame('approved', $this->periodStatus($id));
        $this->assertNotNull(DB::table('payroll_periods')->where('id', $id)->value('locked_at'));

        $this->wf->markPaid($dir, $id);
        $this->assertSame('paid', $this->periodStatus($id));
        $this->assertNotNull(DB::table('payroll_periods')->where('id', $id)->value('paid_at'));

        $this->assertSame(4, DB::table('audit_logs')->where('entity', 'payroll_period')->count());
    }

    public function test_tcsec_01_peran_yang_tidak_sesuai_ditolak(): void
    {
        $hr = $this->user('hr_admin');
        $mgr = $this->user('manager');
        $admin = $this->user('super_admin');
        $id = $this->newPeriod($hr);

        $this->assertBlocked(AuthorizationException::class, fn () => $this->wf->calculate($mgr, $id));
        $this->assertBlocked(AuthorizationException::class, fn () => $this->wf->calculate($admin, $id));

        $this->wf->calculate($hr, $id);
        $this->assertBlocked(AuthorizationException::class, fn () => $this->wf->verify($hr, $id));
        $this->assertBlocked(AuthorizationException::class, fn () => $this->wf->approve($mgr, $id));
        $this->assertBlocked(AuthorizationException::class, fn () => $this->wf->markPaid($hr, $id));
    }

    public function test_tcsec_04_pemisahan_tugas_penghitung_tidak_boleh_memverifikasi(): void
    {
        $both = $this->user('hr_admin', 'manager');
        $id = $this->newPeriod($both);
        $this->wf->calculate($both, $id);

        $this->assertBlocked(AuthorizationException::class, fn () => $this->wf->verify($both, $id));
        $this->assertSame('draft', $this->periodStatus($id));
    }

    public function test_pembuat_periode_tidak_boleh_memverifikasi(): void
    {
        $creator = $this->user('manager');
        $hr = $this->user('hr_admin');
        $id = $this->newPeriod($creator);
        $this->wf->calculate($hr, $id);

        $this->assertBlocked(AuthorizationException::class, fn () => $this->wf->verify($creator, $id));
    }

    public function test_verifikator_tidak_boleh_menyetujui_kecuali_dimatikan_lewat_config(): void
    {
        $hr = $this->user('hr_admin');
        $both = $this->user('manager', 'director');
        $id = $this->newPeriod($hr);

        $this->wf->calculate($hr, $id);
        $this->wf->verify($both, $id);

        $this->assertBlocked(AuthorizationException::class, fn () => $this->wf->approve($both, $id));

        config(['payroll.require_distinct_approver' => false]);
        $this->wf->approve($both, $id);
        $this->assertSame('approved', $this->periodStatus($id));
    }

    public function test_tidak_bisa_diverifikasi_sebelum_dihitung(): void
    {
        $hr = $this->user('hr_admin');
        $mgr = $this->user('manager');
        $id = $this->newPeriod($hr);

        $this->assertBlocked(\DomainException::class, fn () => $this->wf->verify($mgr, $id));
    }

    public function test_tcsec_02_reject_kembali_ke_draft_dengan_alasan(): void
    {
        $hr = $this->user('hr_admin');
        $mgr = $this->user('manager');
        $dir = $this->user('director');
        $id = $this->newPeriod($hr);

        $this->wf->calculate($hr, $id);
        $this->wf->verify($mgr, $id);

        $this->assertBlocked(\InvalidArgumentException::class, fn () => $this->wf->reject($dir, $id, '   '));

        $this->wf->reject($dir, $id, 'Lembur Budi belum sesuai absensi');

        $row = DB::table('payroll_periods')->where('id', $id)->first();
        $this->assertSame('draft', $row->status);
        $this->assertNull($row->verified_by);
        $this->assertSame('Lembur Budi belum sesuai absensi', $row->reject_reason);

        // HR Admin boleh menghitung ulang setelah reject.
        $this->wf->calculate($hr, $id);
        $this->assertSame('draft', $this->periodStatus($id));
    }

    public function test_tcsec_03_periode_terkunci_menolak_semua_perubahan(): void
    {
        [$id, $hr] = $this->approvedPeriod();
        $employeeId = DB::table('employees')->value('id');

        // Lewat service
        $this->assertBlocked(\DomainException::class, fn () => $this->wf->calculate($hr, $id));

        // Lewat SQL langsung: ditolak oleh trigger database
        $this->assertBlocked(QueryException::class, fn () => DB::table('payroll_items')->where('period_id', $id)->update(['pph21' => 0]));
        $this->assertBlocked(QueryException::class, fn () => DB::table('payroll_items')->where('period_id', $id)->delete());
        $this->assertBlocked(QueryException::class, fn () => DB::table('payroll_item_lines')->update(['amount' => 1]));
        $this->assertBlocked(QueryException::class, fn () => DB::table('monthly_variables')->insert([
            'period_id' => $id, 'employee_id' => $employeeId, 'bonus' => 1_000_000,
            'created_at' => now(), 'updated_at' => now(),
        ]));
        $this->assertBlocked(QueryException::class, fn () => DB::table('payroll_periods')->where('id', $id)->update(['status' => 'draft']));
        $this->assertBlocked(QueryException::class, fn () => DB::table('payroll_periods')->where('id', $id)->delete());

        // Koreksi tetap dimungkinkan lewat penyesuaian (FR-16)
        DB::table('payroll_adjustments')->insert([
            'period_id' => $id, 'employee_id' => $employeeId, 'reason' => 'Koreksi lembur',
            'amount' => 250_000, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertSame(1, DB::table('payroll_adjustments')->count());
    }

    public function test_audit_log_bersifat_append_only(): void
    {
        $hr = $this->user('hr_admin');
        $id = $this->newPeriod($hr);
        $this->wf->calculate($hr, $id);

        $this->assertGreaterThan(0, DB::table('audit_logs')->count());
        $this->assertBlocked(QueryException::class, fn () => DB::table('audit_logs')->update(['action' => 'x']));
        $this->assertBlocked(QueryException::class, fn () => DB::table('audit_logs')->delete());
    }
}
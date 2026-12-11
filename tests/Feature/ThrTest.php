<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Position;
use App\Models\ThrPayment;
use App\Models\User;
use App\Payroll\PayrollInputsFingerprint;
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

class ThrTest extends TestCase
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

    private function employee(string $nik, array $overrides = [], int $base = 10_000_000, int $allowance = 2_000_000): Employee
    {
        $position = Position::firstOrCreate(['name' => "Pos-{$base}-{$allowance}"], ['base_salary' => $base, 'fixed_allowance' => $allowance]);

        return Employee::create(array_merge([
            'position_id' => $position->id, 'employee_number' => 'EMP-' . substr($nik, -2), 'name' => 'Karyawan ' . substr($nik, -2),
            'join_date' => '2025-01-06', 'ptkp_status' => 'TK/0', 'nik_ktp' => $nik,
            'npwp' => '123456789012000', 'bank_name' => 'BCA', 'bank_account' => '1234567890', 'bank_holder' => 'Pemilik',
        ], $overrides));
    }

    private function newPeriod(int $month, string $status = 'draft'): int
    {
        return DB::table('payroll_periods')->insertGetId([
            'year' => 2026, 'month' => $month, 'status' => $status,
            'created_by' => $this->hr->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function saveThr(int $periodId, string $holiday, array $amounts)
    {
        return $this->actingAs($this->hr)->post(route('thr.save'), ['period' => $periodId, 'holiday' => $holiday, 'amounts' => $amounts]);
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

    public function test_hanya_hr_admin_yang_boleh_mengelola_thr(): void
    {
        $periodId = $this->newPeriod(3);

        foreach (['manager', 'director', 'super_admin', 'employee'] as $role) {
            $user = $this->userWithRole($role);

            $this->actingAs($user)->get(route('thr.index'))->assertForbidden();
            $this->actingAs($user)->post(route('thr.save'), ['period' => $periodId, 'holiday' => '2026-03-20'])->assertForbidden();
        }

        $this->actingAs($this->hr)->get(route('thr.index'))->assertOk();
        $this->actingAs($this->hr)->get('/dashboard')->assertSee(route('thr.index'));

        auth()->logout();
        $this->get(route('thr.index'))->assertRedirect(route('login'));
    }

    public function test_hanya_periode_draft_yang_ditawarkan(): void
    {
        $this->newPeriod(1);
        $this->newPeriod(2, 'approved');

        $this->actingAs($this->hr)->get(route('thr.index'))->assertOk()->assertSee('Januari 2026')->assertDontSee('Februari 2026');
    }

    public function test_usulan_thr_mengikuti_masa_kerja_sampai_tanggal_hari_raya(): void
    {
        $periodId = $this->newPeriod(3);
        $this->employee('3301000000000001', ['name' => 'Ani Lama']);                                  // 14 bulan: 12.000.000
        $this->employee('3301000000000002', ['name' => 'Budi Setengah', 'join_date' => '2025-10-15']); // 5 bulan: 5.000.000
        $this->employee('3301000000000003', ['name' => 'Cici Baru', 'join_date' => '2026-03-01']);     // belum 1 bulan

        $this->actingAs($this->hr)->get(route('thr.index', ['period' => $periodId, 'holiday' => '2026-03-20']))
            ->assertOk()
            ->assertSee('Rp 12.000.000')
            ->assertSee('Rp 5.000.000')
            ->assertSee('14 bulan')
            ->assertSee('5 bulan')
            ->assertSee('Masa kerja kurang dari 1 bulan');
    }

    public function test_karyawan_yang_berhenti_lebih_dari_30_hari_sebelum_hari_raya_tidak_diusulkan(): void
    {
        $periodId = $this->newPeriod(3);
        $this->employee('3301000000000001', ['name' => 'Eko Keluar', 'end_date' => '2026-03-05']);

        $this->actingAs($this->hr)->get(route('thr.index', ['period' => $periodId, 'holiday' => '2026-04-20']))
            ->assertOk()->assertSee('berakhir lebih dari 30 hari sebelum hari raya');

        $this->actingAs($this->hr)->get(route('thr.index', ['period' => $periodId, 'holiday' => '2026-03-20']))
            ->assertOk()->assertDontSee('berakhir lebih dari 30 hari');
    }

    public function test_menyimpan_thr_tercatat_di_audit_log_dan_menyimpan_usulan_sistem(): void
    {
        $periodId = $this->newPeriod(3);
        $a = $this->employee('3301000000000001');
        $b = $this->employee('3301000000000002', ['join_date' => '2025-10-15']);

        $this->saveThr($periodId, '2026-03-20', [$a->id => '12.000.000', $b->id => '6000000'])
            ->assertSessionHasNoErrors()->assertSessionHas('status');

        $thrA = ThrPayment::where('employee_id', $a->id)->firstOrFail();
        $this->assertEquals(12_000_000, $thrA->amount);
        $this->assertEquals(12_000_000, $thrA->computed_amount);
        $this->assertEquals(14, $thrA->service_months);
        $this->assertEquals(12_000_000, $thrA->wage_basis);

        // HR boleh menyimpang dari usulan: nilai usulan tetap tersimpan sebagai pembanding.
        $thrB = ThrPayment::where('employee_id', $b->id)->firstOrFail();
        $this->assertEquals(6_000_000, $thrB->amount);
        $this->assertEquals(5_000_000, $thrB->computed_amount);

        $this->assertSame(2, DB::table('audit_logs')->where('action', 'thr_payment.created')->count());

        $this->actingAs($this->hr)->get(route('thr.index', ['period' => $periodId, 'holiday' => '2026-03-20']))
            ->assertSee('Berbeda dari usulan sistem');
    }

    public function test_thr_masuk_bruto_pajak_bulan_itu_tetapi_tidak_mengubah_iuran_bpjs(): void
    {
        $periodId = $this->newPeriod(3);
        $withThr = $this->employee('3301000000000001');
        $without = $this->employee('3301000000000002');

        $this->saveThr($periodId, '2026-03-20', [$withThr->id => '12.000.000'])->assertSessionHasNoErrors();
        app(PayrollPeriodService::class)->run($periodId);

        $a = $this->item($periodId, $withThr->id);
        $b = $this->item($periodId, $without->id);

        // Tanpa THR: bruto pajak 12.080.000, TER A 4%.
        $this->assertEquals(12_000_000, $b->gross_cash);
        $this->assertEquals(12_080_000, $b->gross_tax);
        $this->assertEquals(483_200, $b->pph21);
        $this->assertEquals(11_051_326, $b->take_home_pay);

        // Dengan THR 12.000.000: bruto pajak 24.080.000, tarif TER naik ke 9%, iuran BPJS tidak berubah.
        $this->assertEquals(24_000_000, $a->gross_cash);
        $this->assertEquals(24_080_000, $a->gross_tax);
        $this->assertEquals(2_167_200, $a->pph21);
        $this->assertEquals(21_367_326, $a->take_home_pay);
        $this->assertEquals(465_474, $a->bpjs_employee);
        $this->assertEquals($b->bpjs_employee, $a->bpjs_employee);

        $labels = DB::table('payroll_item_lines')->where('item_id', $a->id)->pluck('amount', 'label')->map(fn ($v) => (int) $v)->all();
        $this->assertSame(12_000_000, $labels['THR']);
        $this->assertArrayNotHasKey('THR', DB::table('payroll_item_lines')->where('item_id', $b->id)->pluck('amount', 'label')->all());
    }

    public function test_slip_memuat_baris_thr(): void
    {
        $periodId = $this->newPeriod(3);
        $employee = $this->employee('3301000000000001');

        $this->saveThr($periodId, '2026-03-20', [$employee->id => '12.000.000'])->assertSessionHasNoErrors();
        app(PayrollPeriodService::class)->run($periodId);
        DB::table('payroll_periods')->where('id', $periodId)->update(['status' => 'paid']);

        $slip = app(PayslipBuilder::class)->build($periodId, $employee->id);
        $html = view('slips.pdf', ['slip' => $slip])->render();

        $this->assertStringContainsString('THR', $html);
        $this->assertStringContainsString('Rp 12.000.000', $html);
    }

    public function test_bonus_tahunan_masuk_bruto_bulan_itu_dan_menaikkan_tarif_ter(): void
    {
        // Bonus tahunan diisi sebagai bonus di variabel bulanan: tidak perlu fitur terpisah.
        $periodId = $this->newPeriod(7);
        $bonus = $this->employee('3301000000000001', [], 10_000_000, 20_000_000);
        $regular = $this->employee('3301000000000002', [], 10_000_000, 20_000_000);

        DB::table('monthly_variables')->insert([
            'period_id' => $periodId, 'employee_id' => $bonus->id, 'bonus' => 60_000_000,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        app(PayrollPeriodService::class)->run($periodId);

        $this->assertEquals(30_080_000, $this->item($periodId, $regular->id)->gross_tax);
        $this->assertEquals(3_910_400, $this->item($periodId, $regular->id)->pph21);      // TER A 13%

        $this->assertEquals(90_080_000, $this->item($periodId, $bonus->id)->gross_tax);
        $this->assertEquals(21_619_200, $this->item($periodId, $bonus->id)->pph21);       // TER A 24% dari total bruto
    }

    public function test_mengosongkan_thr_menghapusnya_dan_tercatat(): void
    {
        $periodId = $this->newPeriod(3);
        $employee = $this->employee('3301000000000001');

        $this->saveThr($periodId, '2026-03-20', [$employee->id => '12.000.000'])->assertSessionHasNoErrors();
        $this->saveThr($periodId, '2026-03-20', [$employee->id => ''])->assertSessionHasNoErrors();

        $this->assertSame(0, ThrPayment::count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'thr_payment.deleted')->count());
    }

    public function test_isian_yang_salah_ditolak_dan_tidak_ada_yang_tersimpan(): void
    {
        $periodId = $this->newPeriod(3);
        $good = $this->employee('3301000000000001');
        $bad = $this->employee('3301000000000002');

        foreach (['abc', '12.5', '-100', '1234.56'] as $value) {
            $this->saveThr($periodId, '2026-03-20', [$good->id => '12.000.000', $bad->id => $value])->assertSessionHasErrors('thr');
            $this->assertSame(0, ThrPayment::count(), "Isian '{$value}' seharusnya membatalkan semuanya.");
        }

        $this->saveThr($periodId, '20-03-2026', [$good->id => '1000'])->assertSessionHasErrors('thr');
        $this->saveThr($periodId, '2027-03-20', [$good->id => '1000'])->assertSessionHasErrors('thr');   // terlalu jauh dari periode
        $this->assertSame(0, ThrPayment::count());
    }

    public function test_karyawan_di_luar_periode_tidak_dapat_diberi_thr(): void
    {
        $periodId = $this->newPeriod(3);
        $late = $this->employee('3301000000000001', ['join_date' => '2026-05-01']);

        $this->saveThr($periodId, '2026-03-20', [$late->id => '1.000.000'])->assertSessionHasNoErrors();

        $this->assertSame(0, ThrPayment::count());
    }

    public function test_periode_terkunci_menolak_perubahan_thr_termasuk_lewat_sql_langsung(): void
    {
        $periodId = $this->newPeriod(3);
        $employee = $this->employee('3301000000000001');
        $this->saveThr($periodId, '2026-03-20', [$employee->id => '12.000.000'])->assertSessionHasNoErrors();

        DB::table('payroll_periods')->where('id', $periodId)->update(['status' => 'approved']);

        $this->saveThr($periodId, '2026-03-20', [$employee->id => '1.000.000'])->assertSessionHasErrors('thr');
        $this->assertEquals(12_000_000, ThrPayment::firstOrFail()->amount);

        $this->assertBlockedByTrigger(fn () => DB::table('thr_payments')->update(['amount' => 1]));
        $this->assertBlockedByTrigger(fn () => DB::table('thr_payments')->delete());
        $this->assertBlockedByTrigger(fn () => DB::table('thr_payments')->insert([
            'period_id' => $periodId, 'employee_id' => $employee->id + 100, 'holiday_date' => '2026-03-20',
            'service_months' => 1, 'wage_basis' => 1, 'computed_amount' => 1, 'amount' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    public function test_sidik_jari_berubah_bila_thr_berubah(): void
    {
        $periodId = $this->newPeriod(3);
        $employee = $this->employee('3301000000000001');
        $fingerprint = app(PayrollInputsFingerprint::class);

        $before = $fingerprint->forPeriod($periodId);
        $this->saveThr($periodId, '2026-03-20', [$employee->id => '12.000.000'])->assertSessionHasNoErrors();
        $afterCreate = $fingerprint->forPeriod($periodId);
        $this->saveThr($periodId, '2026-03-20', [$employee->id => '11.000.000'])->assertSessionHasNoErrors();

        $this->assertNotSame($before, $afterCreate);
        $this->assertNotSame($afterCreate, $fingerprint->forPeriod($periodId));
    }
}

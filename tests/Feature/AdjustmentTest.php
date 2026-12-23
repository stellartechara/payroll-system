<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\PayrollAdjustment;
use App\Models\Position;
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

class AdjustmentTest extends TestCase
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

    private function newPeriod(int $month, string $status = 'draft'): int
    {
        return DB::table('payroll_periods')->insertGetId([
            'year' => 2026, 'month' => $month, 'status' => $status,
            'created_by' => $this->hr->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Periode yang benar-benar dihitung oleh mesin payroll, lalu dikunci. Karyawan harus sudah ada sebelum ini dipanggil. */
    private function lockedPeriod(int $month, string $status = 'approved'): int
    {
        $periodId = $this->newPeriod($month);
        app(PayrollPeriodService::class)->run($periodId);
        DB::table('payroll_periods')->where('id', $periodId)->update(['status' => $status]);

        return $periodId;
    }

    private function correct(int $source, int $target, int $employeeId, string $kind, string $amount, string $reason = 'Lembur akhir bulan belum terinput')
    {
        return $this->actingAs($this->hr)->post(route('adjustments.store'), [
            'source' => $source, 'target' => $target, 'employee' => $employeeId, 'kind' => $kind, 'amount' => $amount, 'reason' => $reason,
        ]);
    }

    private function item(int $periodId, int $employeeId): object
    {
        return DB::table('payroll_items')->where('period_id', $periodId)->where('employee_id', $employeeId)->first();
    }

    private function lines(object $item): array
    {
        return DB::table('payroll_item_lines')->where('item_id', $item->id)->pluck('amount', 'label')->map(fn ($v) => (int) $v)->all();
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

    public function test_hanya_hr_admin_yang_boleh_mengelola_koreksi(): void
    {
        $source = $this->lockedPeriodWithEmployee();

        foreach (['manager', 'director', 'super_admin', 'employee'] as $role) {
            $user = $this->userWithRole($role);

            $this->actingAs($user)->get(route('adjustments.index'))->assertForbidden();
            $this->actingAs($user)->post(route('adjustments.store'), ['source' => $source])->assertForbidden();
        }

        $this->actingAs($this->hr)->get(route('adjustments.index'))->assertOk();
        $this->actingAs($this->hr)->get('/dashboard')->assertSee(route('adjustments.index'));

        auth()->logout();
        $this->get(route('adjustments.index'))->assertRedirect(route('login'));
    }

    private function lockedPeriodWithEmployee(): int
    {
        $this->employee('EMP-SEED');

        return $this->lockedPeriod(3);
    }

    public function test_hanya_periode_terkunci_jadi_asal_dan_hanya_draft_yang_lebih_baru_jadi_tujuan(): void
    {
        $this->employee('EMP-A');
        $this->lockedPeriod(1);
        $march = $this->lockedPeriod(3, 'paid');
        $this->newPeriod(2);   // Draft, tetapi lebih lama dari Maret
        $this->newPeriod(4);
        $this->newPeriod(5);

        $page = $this->actingAs($this->hr)->get(route('adjustments.index', ['source' => $march]));

        $page->assertOk()->assertSee('Januari 2026')->assertSee('Maret 2026')->assertSee('April 2026')->assertSee('Mei 2026');
        $page->assertDontSee('Februari 2026');
        $page->assertSee('Karyawan EMP-A');
    }

    public function test_koreksi_kurang_bayar_dicatat_dan_masuk_gaji_bulan_tujuan(): void
    {
        $employee = $this->employee('EMP-A');
        $source = $this->lockedPeriod(3);
        $target = $this->newPeriod(4);

        $this->correct($source, $target, $employee->id, 'kurang', '500.000')->assertSessionHasNoErrors()->assertSessionHas('status');

        $adjustment = PayrollAdjustment::firstOrFail();
        $this->assertEquals(500_000, $adjustment->amount);
        $this->assertSame($source, (int) $adjustment->period_id);
        $this->assertSame($target, (int) $adjustment->target_period_id);
        $this->assertSame($this->hr->id, (int) $adjustment->created_by);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'payroll_adjustment.created')->count());

        $warnings = app(PayrollPeriodService::class)->run($target);
        $item = $this->item($target, $employee->id);

        // 12.000.000 + 500.000: bruto pajak 12.580.000 naik ke tarif TER 5%, iuran BPJS tidak berubah.
        $this->assertEquals(12_500_000, $item->gross_cash);
        $this->assertEquals(12_580_000, $item->gross_tax);
        $this->assertEquals(629_000, $item->pph21);
        $this->assertEquals(465_474, $item->bpjs_employee);
        $this->assertEquals(11_405_526, $item->take_home_pay);
        $this->assertSame(500_000, $this->lines($item)['Koreksi gaji Maret 2026']);
        $this->assertStringContainsString('koreksi periode Maret 2026 kurang bayar Rp500.000', implode(' | ', $warnings));
    }

    public function test_koreksi_lebih_bayar_memotong_take_home_pay_tanpa_mengubah_pajak(): void
    {
        $employee = $this->employee('EMP-A');
        $source = $this->lockedPeriod(3);
        $target = $this->newPeriod(4);

        $this->correct($source, $target, $employee->id, 'lebih', '300.000', 'Bonus Maret terbayar dua kali')->assertSessionHasNoErrors();

        $this->assertEquals(-300_000, PayrollAdjustment::firstOrFail()->amount);

        app(PayrollPeriodService::class)->run($target);
        $item = $this->item($target, $employee->id);

        $this->assertEquals(12_000_000, $item->gross_cash);
        $this->assertEquals(12_080_000, $item->gross_tax);
        $this->assertEquals(483_200, $item->pph21);                  // sama seperti tanpa koreksi
        $this->assertEquals(300_000, $item->other_deductions);
        $this->assertEquals(10_751_326, $item->take_home_pay);
        $this->assertSame(-300_000, $this->lines($item)['Pengembalian kelebihan bayar Maret 2026']);
    }

    public function test_beberapa_koreksi_pada_satu_karyawan_dijumlahkan_per_jenis(): void
    {
        $employee = $this->employee('EMP-A');
        $source = $this->lockedPeriod(3);
        $target = $this->newPeriod(4);

        $this->correct($source, $target, $employee->id, 'kurang', '500.000')->assertSessionHasNoErrors();
        $this->correct($source, $target, $employee->id, 'kurang', '250000', 'Selisih tunjangan tetap Maret')->assertSessionHasNoErrors();
        $this->correct($source, $target, $employee->id, 'lebih', '100.000', 'Potongan kasbon salah hitung')->assertSessionHasNoErrors();

        app(PayrollPeriodService::class)->run($target);
        $item = $this->item($target, $employee->id);

        $this->assertEquals(12_750_000, $item->gross_cash);          // +750.000
        $this->assertEquals(12_830_000, $item->gross_tax);
        $this->assertEquals(641_500, $item->pph21);                  // TER A 5%
        $this->assertEquals(100_000, $item->other_deductions);
        $this->assertEquals(11_543_026, $item->take_home_pay);
    }

    public function test_koreksi_hanya_berlaku_pada_periode_tujuannya(): void
    {
        $employee = $this->employee('EMP-A');
        $source = $this->lockedPeriod(3);
        $target = $this->newPeriod(4);
        $other = $this->newPeriod(5);

        $this->correct($source, $target, $employee->id, 'kurang', '500.000')->assertSessionHasNoErrors();

        app(PayrollPeriodService::class)->run($other);

        $this->assertEquals(12_000_000, $this->item($other, $employee->id)->gross_cash);
        $this->assertArrayNotHasKey('Koreksi gaji Maret 2026', $this->lines($this->item($other, $employee->id)));
    }

    public function test_isian_yang_salah_ditolak_dan_tidak_ada_yang_tersimpan(): void
    {
        $employee = $this->employee('EMP-A');
        $leaver = $this->employee('EMP-L', ['end_date' => '2026-03-31']);   // masih ada di Maret, tidak di April
        $source = $this->lockedPeriod(3);
        $newcomer = $this->employee('EMP-N', ['join_date' => '2026-04-01']); // tidak punya hasil payroll di Maret
        $draftSource = $this->newPeriod(2);
        $target = $this->newPeriod(4);
        $lockedTarget = $this->newPeriod(6, 'approved');

        $cases = [
            'jumlah nol' => [$source, $target, $employee->id, 'kurang', '0', 'Alasan yang cukup panjang'],
            'jumlah bukan angka' => [$source, $target, $employee->id, 'kurang', 'abc', 'Alasan yang cukup panjang'],
            'jumlah desimal' => [$source, $target, $employee->id, 'kurang', '1234.56', 'Alasan yang cukup panjang'],
            'jumlah melebihi batas' => [$source, $target, $employee->id, 'kurang', '2.000.000.000', 'Alasan yang cukup panjang'],
            'alasan terlalu pendek' => [$source, $target, $employee->id, 'kurang', '500.000', 'pendek'],
            'jenis tidak dikenal' => [$source, $target, $employee->id, 'lainnya', '500.000', 'Alasan yang cukup panjang'],
            'periode asal masih draft' => [$draftSource, $target, $employee->id, 'kurang', '500.000', 'Alasan yang cukup panjang'],
            'periode tujuan sudah terkunci' => [$source, $lockedTarget, $employee->id, 'kurang', '500.000', 'Alasan yang cukup panjang'],
            'periode tujuan lebih lama dari asal' => [$source, $draftSource, $employee->id, 'kurang', '500.000', 'Alasan yang cukup panjang'],
            'karyawan tanpa hasil di periode asal' => [$source, $target, $newcomer->id, 'kurang', '500.000', 'Alasan yang cukup panjang'],
            'karyawan tidak aktif di periode tujuan' => [$source, $target, $leaver->id, 'kurang', '500.000', 'Alasan yang cukup panjang'],
        ];

        foreach ($cases as $name => [$src, $tgt, $emp, $kind, $amount, $reason]) {
            $this->correct($src, $tgt, $emp, $kind, $amount, $reason)->assertSessionHasErrors('koreksi');
            $this->assertSame(0, PayrollAdjustment::count(), "Kasus '{$name}' seharusnya tidak menyimpan apa pun.");
        }
    }

    public function test_koreksi_dapat_dihapus_selama_periode_tujuan_draft_dan_tercatat(): void
    {
        $employee = $this->employee('EMP-A');
        $source = $this->lockedPeriod(3);
        $target = $this->newPeriod(4);
        $this->correct($source, $target, $employee->id, 'kurang', '500.000')->assertSessionHasNoErrors();

        $adjustment = PayrollAdjustment::firstOrFail();
        $this->actingAs($this->hr)->delete(route('adjustments.destroy', $adjustment))->assertSessionHasNoErrors()->assertSessionHas('status');

        $this->assertSame(0, PayrollAdjustment::count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'payroll_adjustment.deleted')->count());
    }

    public function test_koreksi_terkunci_setelah_periode_tujuan_disetujui_termasuk_lewat_sql_langsung(): void
    {
        $employee = $this->employee('EMP-A');
        $source = $this->lockedPeriod(3);
        $target = $this->newPeriod(4);
        $this->correct($source, $target, $employee->id, 'kurang', '500.000')->assertSessionHasNoErrors();
        app(PayrollPeriodService::class)->run($target);
        DB::table('payroll_periods')->where('id', $target)->update(['status' => 'approved']);

        $adjustment = PayrollAdjustment::firstOrFail();

        $this->actingAs($this->hr)->delete(route('adjustments.destroy', $adjustment))->assertSessionHasErrors('koreksi');
        $this->assertSame(1, PayrollAdjustment::count());

        $this->assertBlockedByTrigger(fn () => DB::table('payroll_adjustments')->update(['amount' => 1]));
        $this->assertBlockedByTrigger(fn () => DB::table('payroll_adjustments')->delete());
        $this->assertBlockedByTrigger(fn () => DB::table('payroll_adjustments')->insert([
            'period_id' => $source, 'target_period_id' => $target, 'employee_id' => $employee->id,
            'reason' => 'Disisipkan langsung', 'amount' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    public function test_koreksi_lama_tanpa_periode_tujuan_tetap_dapat_dicatat_di_periode_terkunci(): void
    {
        // Perilaku bawaan (TCSEC-06): penyesuaian tanpa periode tujuan tidak dikunci trigger dan tidak ikut perhitungan.
        $employee = $this->employee('EMP-A');
        $source = $this->lockedPeriod(3);

        DB::table('payroll_adjustments')->insert([
            'period_id' => $source, 'employee_id' => $employee->id, 'reason' => 'Catatan lama', 'amount' => 1000,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame(1, DB::table('payroll_adjustments')->count());

        $adjustment = PayrollAdjustment::firstOrFail();
        $this->actingAs($this->hr)->delete(route('adjustments.destroy', $adjustment))->assertSessionHasErrors('koreksi');
    }

    public function test_koreksi_menandai_periode_draft_perlu_dihitung_ulang(): void
    {
        $employee = $this->employee('EMP-A');
        $source = $this->lockedPeriod(3);
        $target = $this->newPeriod(4);
        $fingerprint = app(PayrollInputsFingerprint::class);

        $before = $fingerprint->forPeriod($target);
        $this->correct($source, $target, $employee->id, 'kurang', '500.000')->assertSessionHasNoErrors();
        $afterCreate = $fingerprint->forPeriod($target);
        $this->actingAs($this->hr)->delete(route('adjustments.destroy', PayrollAdjustment::firstOrFail()));

        $this->assertNotSame($before, $afterCreate);
        $this->assertSame($before, $fingerprint->forPeriod($target));      // kembali ke semula setelah dihapus
    }

    public function test_slip_memuat_baris_koreksi(): void
    {
        $employee = $this->employee('EMP-A');
        $source = $this->lockedPeriod(3);
        $target = $this->newPeriod(4);
        $this->correct($source, $target, $employee->id, 'kurang', '500.000')->assertSessionHasNoErrors();

        app(PayrollPeriodService::class)->run($target);
        DB::table('payroll_periods')->where('id', $target)->update(['status' => 'paid']);

        $slip = app(PayslipBuilder::class)->build($target, $employee->id);
        $html = view('slips.pdf', ['slip' => $slip])->render();

        $this->assertStringContainsString('Koreksi gaji Maret 2026', $html);
        $this->assertStringContainsString('Rp 500.000', $html);
        $this->assertSame($slip['gross_cash'] - $slip['total_deductions'], $slip['take_home_pay']);
    }
}

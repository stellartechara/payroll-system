<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\OvertimeEntry;
use App\Models\Position;
use App\Models\User;
use App\Payroll\PayrollInputsFingerprint;
use App\Payroll\PayrollPeriodService;
use Database\Seeders\RegulationSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\TaxLastPeriodSeeder;
use Database\Seeders\TerRatesSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OvertimeImportTest extends TestCase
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
        $nik = sprintf('3301%012d', ++$this->nikSequence);   // NIK fiktif, unik per karyawan

        return Employee::create(array_merge([
            'position_id' => $position->id, 'employee_number' => $number, 'name' => 'Karyawan ' . $number,
            'join_date' => '2025-01-06', 'ptkp_status' => 'TK/0', 'nik_ktp' => $nik,
            'npwp' => '123456789012000', 'bank_name' => 'BCA', 'bank_account' => '1234567890', 'bank_holder' => 'Pemilik',
        ], $overrides));
    }

    private function newPeriod(int $month = 3, string $status = 'draft'): int
    {
        return DB::table('payroll_periods')->insertGetId([
            'year' => 2026, 'month' => $month, 'status' => $status,
            'created_by' => $this->hr->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function csv(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('lembur.csv', $content);
    }

    private function import(int $periodId, string $content)
    {
        return $this->actingAs($this->hr)->post(route('overtime-import.import'), ['period' => $periodId, 'csv' => $this->csv($content)]);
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

    public function test_hanya_hr_admin_yang_boleh_mengimpor_lembur(): void
    {
        $periodId = $this->newPeriod();

        foreach (['manager', 'director', 'super_admin', 'employee'] as $role) {
            $user = $this->userWithRole($role);

            $this->actingAs($user)->get(route('overtime-import.index'))->assertForbidden();
            $this->actingAs($user)->get(route('overtime-import.template', ['period' => $periodId]))->assertForbidden();
            $this->actingAs($user)->post(route('overtime-import.import'), ['period' => $periodId])->assertForbidden();
        }

        $this->actingAs($this->hr)->get(route('overtime-import.index'))->assertOk();
        $this->actingAs($this->hr)->get('/dashboard')->assertSee(route('overtime-import.index'));

        auth()->logout();
        $this->get(route('overtime-import.index'))->assertRedirect(route('login'));
    }

    public function test_hanya_periode_draft_yang_ditawarkan(): void
    {
        $this->newPeriod(1);
        $this->newPeriod(2, 'approved');

        $this->actingAs($this->hr)->get(route('overtime-import.index'))->assertOk()->assertSee('Januari 2026')->assertDontSee('Februari 2026');
    }

    public function test_templat_berisi_karyawan_periode_itu_tanpa_baris_contoh(): void
    {
        $periodId = $this->newPeriod(3);
        $this->employee('EMP-A', ['name' => 'Ani Aktif']);
        $this->employee('EMP-R', ['name' => 'Rini Resign', 'join_date' => '2024-01-01', 'end_date' => '2026-01-31']);

        $response = $this->actingAs($this->hr)->get(route('overtime-import.template', ['period' => $periodId]));
        $content = $response->getContent();

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('templat-lembur-2026-03.csv', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('employee_number,name,work_date,day_type,minutes', $content);
        $this->assertStringContainsString('EMP-A,"Ani Aktif",,,', $content);
        $this->assertStringNotContainsString('EMP-R', $content);

        $this->actingAs($this->hr)->get(route('overtime-import.template'))->assertRedirect(route('overtime-import.index'));
    }

    public function test_templat_ditolak_untuk_periode_yang_sudah_terkunci(): void
    {
        $periodId = $this->newPeriod(3, 'approved');

        $this->actingAs($this->hr)->get(route('overtime-import.template', ['period' => $periodId]))->assertRedirect(route('overtime-import.index'));
    }

    public function test_impor_titik_koma_dengan_format_indonesia_tersimpan_dan_tercatat(): void
    {
        $periodId = $this->newPeriod(3);
        $a = $this->employee('EMP-A');
        $this->employee('EMP-B');
        $this->employee('EMP-C');

        $content = "employee_number;name;tanggal;jenis_hari;menit\r\n"
            . "EMP-A;Ani;10/03/2026;hari_kerja;90\r\n"
            . "EMP-A;Ani;15/03/2026;libur;300\r\n"
            . "EMP-B;;2026-03-20;weekday;60\r\n"
            . "EMP-C;Cici;;;\r\n";

        $this->import($periodId, $content)->assertSessionHasNoErrors()->assertSessionHas('status');

        $this->assertSame(3, OvertimeEntry::count());

        $holiday = OvertimeEntry::where('employee_id', $a->id)->whereDate('work_date', '2026-03-15')->firstOrFail();
        $this->assertSame('holiday', $holiday->day_type);
        $this->assertEquals(300, $holiday->minutes);

        $this->assertSame(3, DB::table('audit_logs')->where('action', 'overtime_entry.created')->count());
    }

    public function test_lembur_hasil_impor_masuk_ke_perhitungan_gaji(): void
    {
        $periodId = $this->newPeriod(3);
        $employee = $this->employee('EMP-A');

        $this->import($periodId, "employee_number,work_date,day_type,minutes\nEMP-A,2026-03-10,weekday,90\nEMP-A,2026-03-15,libur,300\n")
            ->assertSessionHasNoErrors();

        app(PayrollPeriodService::class)->run($periodId);

        $item = DB::table('payroll_items')->where('period_id', $periodId)->where('employee_id', $employee->id)->first();
        $lines = DB::table('payroll_item_lines')->where('item_id', $item->id)->pluck('amount', 'label')->map(fn ($v) => (int) $v)->all();

        // Upah 12.000.000: 90 menit hari kerja (15.000 berbobot) + 300 menit hari libur pola 5 hari (60.000 berbobot).
        $this->assertSame(867_052, $lines['Lembur']);
        $this->assertEquals(12_000_000 + 867_052, $item->gross_cash);
    }

    public function test_mengunggah_ulang_memperbarui_catatan_yang_sama_dan_mencatat_perubahannya(): void
    {
        $periodId = $this->newPeriod(3);
        $this->employee('EMP-A');

        $first = "employee_number,work_date,day_type,minutes\nEMP-A,2026-03-10,weekday,90\nEMP-A,2026-03-11,weekday,60\n";
        $this->import($periodId, $first)->assertSessionHasNoErrors();

        $second = "employee_number,work_date,day_type,minutes\nEMP-A,2026-03-10,weekday,90\nEMP-A,2026-03-11,weekday,120\n";
        $this->import($periodId, $second)->assertSessionHas('status', fn ($status) => str_contains($status, '0 baru, 1 diperbarui, 1 tanpa perubahan'));

        $this->assertSame(2, OvertimeEntry::count());       // tidak menggandakan
        $this->assertEquals(120, OvertimeEntry::whereDate('work_date', '2026-03-11')->value('minutes'));

        $log = DB::table('audit_logs')->where('action', 'overtime_entry.updated')->first();
        $this->assertEquals(60, json_decode($log->old_value, true)['minutes']);
        $this->assertEquals(120, json_decode($log->new_value, true)['minutes']);
    }

    public function test_satu_baris_salah_membatalkan_seluruh_impor_dengan_pesan_per_baris(): void
    {
        $periodId = $this->newPeriod(3);
        $this->employee('EMP-A');
        $this->employee('EMP-N', ['join_date' => '2026-03-12']);

        $content = "employee_number,work_date,day_type,minutes\n"
            . "EMP-A,2026-03-10,weekday,90\n"       // baris 2: sah
            . "EMP-X,2026-03-10,weekday,90\n"       // baris 3: karyawan tidak ada
            . "EMP-A,2026-04-02,weekday,90\n"       // baris 4: di luar periode
            . "EMP-N,2026-03-05,weekday,90\n"       // baris 5: sebelum tanggal masuk
            . "EMP-A,2026-03-11,weekday,300\n";     // baris 6: lebih dari 4 jam di hari kerja

        $this->followingRedirects()->actingAs($this->hr)
            ->post(route('overtime-import.import'), ['period' => $periodId, 'csv' => $this->csv($content)])
            ->assertSee('Baris 3')->assertSee('EMP-X tidak ditemukan')
            ->assertSee('Baris 4')->assertSee('di luar periode')
            ->assertSee('Baris 5')->assertSee('di luar masa kerja')
            ->assertSee('Baris 6');

        $this->assertSame(0, OvertimeEntry::count());
    }

    public function test_baris_ganda_dalam_berkas_ditolak(): void
    {
        $periodId = $this->newPeriod(3);
        $this->employee('EMP-A');

        $content = "employee_number,work_date,day_type,minutes\nEMP-A,2026-03-10,weekday,90\nEMP-A,10/03/2026,weekday,60\n";

        $this->followingRedirects()->actingAs($this->hr)
            ->post(route('overtime-import.import'), ['period' => $periodId, 'csv' => $this->csv($content)])
            ->assertSee('lebih dari sekali');

        $this->assertSame(0, OvertimeEntry::count());
    }

    public function test_periode_terkunci_menolak_impor_termasuk_lewat_sql_langsung(): void
    {
        $periodId = $this->newPeriod(3);
        $employee = $this->employee('EMP-A');
        $this->import($periodId, "employee_number,work_date,day_type,minutes\nEMP-A,2026-03-10,weekday,90\n")->assertSessionHasNoErrors();

        DB::table('payroll_periods')->where('id', $periodId)->update(['status' => 'approved']);

        $this->followingRedirects()->actingAs($this->hr)
            ->post(route('overtime-import.import'), ['period' => $periodId, 'csv' => $this->csv("employee_number,work_date,day_type,minutes\nEMP-A,2026-03-11,weekday,60\n")])
            ->assertSee('sudah terkunci');

        $this->assertSame(1, OvertimeEntry::count());
        $this->assertBlockedByTrigger(fn () => DB::table('overtime_entries')->where('employee_id', $employee->id)->update(['minutes' => 1]));
    }

    public function test_impor_menandai_periode_draft_perlu_dihitung_ulang(): void
    {
        $periodId = $this->newPeriod(3);
        $this->employee('EMP-A');
        $fingerprint = app(PayrollInputsFingerprint::class);

        $before = $fingerprint->forPeriod($periodId);
        $this->import($periodId, "employee_number,work_date,day_type,minutes\nEMP-A,2026-03-10,weekday,90\n")->assertSessionHasNoErrors();

        $this->assertNotSame($before, $fingerprint->forPeriod($periodId));
    }

    public function test_berkas_tanpa_isian_tanpa_berkas_atau_kolom_salah_ditolak(): void
    {
        $periodId = $this->newPeriod(3);
        $this->employee('EMP-A');

        $this->followingRedirects()->actingAs($this->hr)
            ->post(route('overtime-import.import'), ['period' => $periodId, 'csv' => $this->csv("employee_number,work_date,day_type,minutes\nEMP-A,,,\n")])
            ->assertSee('Tidak ada baris yang terisi');

        $this->followingRedirects()->actingAs($this->hr)
            ->post(route('overtime-import.import'), ['period' => $periodId, 'csv' => $this->csv("nik,tanggal\n1,2026-03-10\n")])
            ->assertSee("Kolom 'employee_number' tidak ada");

        $this->actingAs($this->hr)->post(route('overtime-import.import'), ['period' => $periodId])->assertSessionHasErrors('csv');
        $this->actingAs($this->hr)->post(route('overtime-import.import'), [])->assertSessionHasErrors('lembur');

        $this->assertSame(0, OvertimeEntry::count());
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use App\Payroll\PayrollInputsFingerprint;
use App\Payroll\RegulationProvider;
use Database\Seeders\RegulationSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RegulationScreenTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(RolesSeeder::class);
        $this->seed(RegulationSeeder::class);
        $this->insertTerVersion('2026-01-01', 50);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('super_admin');
    }

    private function insertTerVersion(string $date, int $middleRate): void
    {
        $rows = [];
        foreach (['A' => [5_000_000, 10_000_000], 'B' => [6_000_000, 12_000_000], 'C' => [7_000_000, 14_000_000]] as $cat => [$first, $second]) {
            $rows[] = ['category' => $cat, 'min_gross' => 0, 'max_gross' => $first, 'rate_bps' => 0];
            $rows[] = ['category' => $cat, 'min_gross' => $first + 1, 'max_gross' => $second, 'rate_bps' => $middleRate];
            $rows[] = ['category' => $cat, 'min_gross' => $second + 1, 'max_gross' => null, 'rate_bps' => 200];
        }
        foreach ($rows as $row) {
            DB::table('ter_rates')->insert($row + ['effective_from' => $date, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function csv(int $middleRate = 100): string
    {
        return "category,min_gross,max_gross,rate_bps\n" . implode("\n", [
            'A,0,5000000,0', "A,5000001,10000000,{$middleRate}", 'A,10000001,,200',
            'B,0,6000000,0', "B,6000001,12000000,{$middleRate}", 'B,12000001,,200',
            'C,0,7000000,0', "C,7000001,14000000,{$middleRate}", 'C,14000001,,200',
        ]);
    }

    private function upload(string $content, string $date)
    {
        return $this->actingAs($this->admin)->post(route('regulation.ter.preview'), [
            'effective_from' => $date,
            'csv' => UploadedFile::fake()->createWithContent('ter.csv', $content),
        ]);
    }

    private function lockPeriod(int $year, int $month, string $status = 'approved'): void
    {
        DB::table('payroll_periods')->insert([
            'year' => $year, 'month' => $month, 'status' => $status,
            'created_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function addParam(string $key, string $value, string $date)
    {
        return $this->actingAs($this->admin)->post(route('regulation.store'), ['key' => $key, 'value' => $value, 'effective_from' => $date]);
    }

    private function paramId(string $key, string $date): int
    {
        return (int) DB::table('regulation_parameters')->where('key', $key)->where('effective_from', $date)->value('id');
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

    public function test_hanya_super_admin_yang_boleh_membuka(): void
    {
        foreach (['hr_admin', 'manager', 'director', 'employee'] as $role) {
            $user = User::factory()->create();
            $user->assignRole($role);

            $this->actingAs($user)->get(route('regulation.index'))->assertForbidden();
            $this->actingAs($user)->post(route('regulation.store'), ['key' => 'bpjs.jkk_bps', 'value' => '1', 'effective_from' => '2026-07-01'])->assertForbidden();
            $this->actingAs($user)->post(route('regulation.ter.store'), ['confirmed' => 1])->assertForbidden();
        }

        $this->actingAs($this->admin)->get(route('regulation.index'))->assertOk();

        auth()->logout();
        $this->get(route('regulation.index'))->assertRedirect(route('login'));
    }

    public function test_halaman_menampilkan_nilai_yang_berlaku_dan_menunya_ada_di_dasbor(): void
    {
        $this->actingAs($this->admin)->get(route('regulation.index'))
            ->assertOk()
            ->assertSee('JHT, porsi karyawan')
            ->assertSee('2%')
            ->assertSee('Rp 12.000.000')
            ->assertSee('120%')
            ->assertSee('Berlaku')
            ->assertSee('3 rentang');

        $this->get('/dashboard')->assertSee(route('regulation.index'));
    }

    public function test_menambah_versi_baru_tercatat_dan_dipakai_mulai_tanggalnya(): void
    {
        $this->addParam('bpjs.health_wage_cap', '15.000.000', '2026-07-01')
            ->assertSessionHasNoErrors()->assertRedirect(route('regulation.index'));

        $provider = new RegulationProvider();
        $this->assertSame(12_000_000, $provider->bpjsParams(Carbon::parse('2026-06-01'))->healthWageCap);
        $this->assertSame(15_000_000, $provider->bpjsParams(Carbon::parse('2026-07-01'))->healthWageCap);

        $log = DB::table('audit_logs')->where('action', 'regulation_parameter.created')->orderByDesc('id')->first();
        $this->assertSame($this->admin->id, (int) $log->user_id);
        $new = json_decode($log->new_value, true);
        $this->assertSame('bpjs.health_wage_cap', $new['key']);
        $this->assertSame('15000000', $new['value']);
        $this->assertSame('2026-07-01', $new['effective_from']);

        // Versi lama tidak berubah.
        $this->assertSame('12000000', DB::table('regulation_parameters')
            ->where('key', 'bpjs.health_wage_cap')->where('effective_from', '2026-01-01')->value('value'));
    }

    public function test_persen_diubah_ke_basis_poin_dengan_benar(): void
    {
        $cases = ['2,5' => '250', '0,24' => '24', '0,05' => '5', '3' => '300', '1.5' => '150'];
        $month = 2;

        foreach ($cases as $input => $stored) {
            $this->addParam('bpjs.jht_employee_bps', (string) $input, sprintf('2027-%02d-01', $month))->assertSessionHasNoErrors();
            $this->assertSame($stored, DB::table('regulation_parameters')
                ->where('key', 'bpjs.jht_employee_bps')->where('effective_from', sprintf('2027-%02d-01', $month))->value('value'), "Input {$input}");
            $month++;
        }
    }

    public function test_validasi_nilai_parameter(): void
    {
        $before = DB::table('regulation_parameters')->count();

        $cases = [
            'persen terlalu banyak desimal' => ['bpjs.jht_employee_bps', '2,555'],
            'bukan angka' => ['bpjs.jht_employee_bps', 'abc'],
            'negatif' => ['bpjs.jht_employee_bps', '-1'],
            'di atas batas' => ['bpjs.jht_employee_bps', '50'],
            'pengali di bawah 100%' => ['tax.no_tax_id_multiplier_bps', '90'],
            'rupiah di bawah batas' => ['bpjs.health_wage_cap', '500'],
            'rupiah bukan angka' => ['bpjs.health_wage_cap', '12 juta'],
            'rupiah memakai desimal' => ['bpjs.health_wage_cap', '12000000,5'],
        ];

        foreach ($cases as $name => [$key, $value]) {
            $this->addParam($key, $value, '2026-07-01')->assertSessionHasErrors('value');
        }

        $this->addParam('tidak.ada', '1', '2026-07-01')->assertSessionHasErrors('key');
        $this->addParam('', '1', '2026-07-01')->assertSessionHasErrors('key');
        $this->assertSame($before, DB::table('regulation_parameters')->count());
    }

    public function test_validasi_tanggal_berlaku(): void
    {
        $before = DB::table('regulation_parameters')->count();

        $this->addParam('bpjs.jkk_bps', '1', '2026-07-15')->assertSessionHasErrors('effective_from');   // bukan tanggal 1
        $this->addParam('bpjs.jkk_bps', '1', '2023-01-01')->assertSessionHasErrors('effective_from');   // sebelum 2024
        $this->addParam('bpjs.jkk_bps', '1', '2026-01-01')->assertSessionHasErrors('effective_from');   // sudah ada versinya
        $this->addParam('bpjs.jkk_bps', '1', now()->addYears(5)->startOfYear()->toDateString())->assertSessionHasErrors('effective_from');
        $this->addParam('bpjs.jkk_bps', '1', '2026-02-30')->assertSessionHasErrors('effective_from');
        $this->addParam('bpjs.jkk_bps', '1', 'besok')->assertSessionHasErrors('effective_from');

        $this->assertSame($before, DB::table('regulation_parameters')->count());
    }

    public function test_tidak_boleh_berlaku_surut_ke_periode_yang_sudah_terkunci(): void
    {
        $this->lockPeriod(2026, 3);

        $this->addParam('bpjs.jkk_bps', '0,6', '2026-02-01')->assertSessionHasErrors('effective_from');
        $this->addParam('bpjs.jkk_bps', '0,6', '2026-03-01')->assertSessionHasErrors('effective_from');
        $this->addParam('bpjs.jkk_bps', '0,6', '2026-03-15')->assertSessionHasErrors('effective_from');

        $this->addParam('bpjs.jkk_bps', '0,6', '2026-04-01')->assertSessionHasNoErrors();
    }

    public function test_menghapus_versi_mendatang_diperbolehkan_dan_tercatat(): void
    {
        $this->addParam('bpjs.jkk_bps', '0,6', '2026-07-01');
        $id = $this->paramId('bpjs.jkk_bps', '2026-07-01');

        $this->actingAs($this->admin)->delete(route('regulation.destroy', $id))->assertSessionHas('status');

        $this->assertSame(0, DB::table('regulation_parameters')->where('id', $id)->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'regulation_parameter.deleted')->count());
    }

    public function test_versi_paling_awal_dan_versi_terkunci_tidak_dapat_dihapus(): void
    {
        $first = $this->paramId('bpjs.jkk_bps', '2026-01-01');
        $this->actingAs($this->admin)->delete(route('regulation.destroy', $first))->assertSessionHas('error');
        $this->assertNotSame(0, DB::table('regulation_parameters')->where('id', $first)->count());

        $this->addParam('bpjs.jkk_bps', '0,6', '2026-07-01');
        $july = $this->paramId('bpjs.jkk_bps', '2026-07-01');
        $this->lockPeriod(2026, 7);

        $this->actingAs($this->admin)->delete(route('regulation.destroy', $july))->assertSessionHas('error');
        $this->assertNotSame(0, DB::table('regulation_parameters')->where('id', $july)->count());
    }

    public function test_trigger_database_menjaga_parameter_milik_periode_terkunci(): void
    {
        $this->lockPeriod(2026, 1);

        // regulation_parameters
        $this->assertBlockedByTrigger(fn () => DB::table('regulation_parameters')->where('key', 'bpjs.jht_employee_bps')->update(['value' => '999']));
        $this->assertBlockedByTrigger(fn () => DB::table('regulation_parameters')->where('key', 'bpjs.jht_employee_bps')->delete());
        $this->assertBlockedByTrigger(fn () => DB::table('regulation_parameters')->insert([
            'key' => 'x.baru', 'value' => '1', 'effective_from' => '2026-01-01', 'created_at' => now(), 'updated_at' => now(),
        ]));

        // ter_rates
        $this->assertBlockedByTrigger(fn () => DB::table('ter_rates')->where('category', 'A')->update(['rate_bps' => 999]));
        $this->assertBlockedByTrigger(fn () => DB::table('ter_rates')->delete());

        // overtime_multipliers (tidak bisa diubah lewat layar, tetap dilindungi)
        $this->assertBlockedByTrigger(fn () => DB::table('overtime_multipliers')->update(['multiplier_x100' => 1]));
        $this->assertBlockedByTrigger(fn () => DB::table('overtime_multipliers')->delete());

        // Pembaruan tanpa perubahan nilai (mis. seeder dijalankan ulang) tetap boleh.
        DB::table('regulation_parameters')->where('key', 'bpjs.jht_employee_bps')->update(['value' => '200', 'updated_at' => now()]);
        $this->seed(RegulationSeeder::class);
        $this->assertSame('200', DB::table('regulation_parameters')->where('key', 'bpjs.jht_employee_bps')->value('value'));

        // Versi sesudah periode terkunci tetap bisa ditambah lewat database.
        DB::table('regulation_parameters')->insert([
            'key' => 'bpjs.jkk_bps', 'value' => '60', 'effective_from' => '2026-02-01', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertSame(1, DB::table('regulation_parameters')->where('effective_from', '2026-02-01')->count());
    }

    public function test_unggah_ter_valid_pratinjau_lalu_simpan(): void
    {
        $this->upload($this->csv(100), '2026-07-01')->assertRedirect(route('regulation.ter.preview.show'));
        $this->assertSame(9, DB::table('ter_rates')->count(), 'Pratinjau tidak boleh menyimpan apa pun.');

        $this->get(route('regulation.ter.preview.show'))
            ->assertOk()->assertSee('Pratinjau Tabel TER')->assertSee('3 baris tarif berubah')->assertSee('Simpan versi');

        $this->post(route('regulation.ter.store'), ['confirmed' => 1])->assertRedirect(route('regulation.index'))->assertSessionHas('status');

        $this->assertSame(18, DB::table('ter_rates')->count());
        $this->assertSame(9, DB::table('ter_rates')->where('effective_from', '2026-07-01')->count());

        $log = DB::table('audit_logs')->where('action', 'regulation.ter_version_added')->first();
        $new = json_decode($log->new_value, true);
        $this->assertSame($this->admin->id, (int) $log->user_id);
        $this->assertSame(9, $new['rows']);
        $this->assertSame('2026-01-01', $new['replaces']);
        $this->assertSame(64, strlen($new['sha256']));

        $provider = new RegulationProvider();
        $this->assertSame(50, $provider->terRates(Carbon::parse('2026-06-01'))->rateBps(\App\Payroll\TerCategory::A, 6_000_000));
        $this->assertSame(100, $provider->terRates(Carbon::parse('2026-07-01'))->rateBps(\App\Payroll\TerCategory::A, 6_000_000));

        // Pratinjau habis dipakai.
        $this->post(route('regulation.ter.store'), ['confirmed' => 1])->assertSessionHas('error');
        $this->assertSame(18, DB::table('ter_rates')->count());
    }

    public function test_menyimpan_wajib_mencentang_pernyataan(): void
    {
        $this->upload($this->csv(100), '2026-07-01');

        $this->post(route('regulation.ter.store'), [])->assertSessionHasErrors('confirmed');

        $this->assertSame(9, DB::table('ter_rates')->count());
    }

    public function test_berkas_tidak_valid_ditolak_dan_tidak_bisa_disimpan(): void
    {
        $broken = str_replace('A,5000001,10000000,100', 'A,5000005,10000000,100', $this->csv(100));

        $this->upload($broken, '2026-07-01')->assertRedirect(route('regulation.ter.preview.show'));

        $this->get(route('regulation.ter.preview.show'))
            ->assertOk()->assertSee('Berkas ditolak')->assertSee('celah')->assertDontSee('Simpan versi');

        $this->post(route('regulation.ter.store'), ['confirmed' => 1])->assertSessionHas('error');
        $this->assertSame(9, DB::table('ter_rates')->count());
    }

    public function test_validasi_unggahan_dan_tanggal(): void
    {
        $actingAs = $this->actingAs($this->admin);

        $actingAs->post(route('regulation.ter.preview'), ['effective_from' => '2026-07-01'])->assertSessionHasErrors('csv');
        $this->upload($this->csv(), '2026-07-15')->assertSessionHasErrors('effective_from');
        $this->upload($this->csv(), '2026-01-01')->assertSessionHasErrors('effective_from'); // sudah ada versinya

        $this->lockPeriod(2026, 3);
        $this->upload($this->csv(), '2026-03-01')->assertSessionHasErrors('effective_from');

        $this->actingAs($this->admin)->post(route('regulation.ter.preview'), [
            'effective_from' => '2026-07-01',
            'csv' => UploadedFile::fake()->create('ter.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('csv');
    }

    public function test_isi_sama_persis_dengan_versi_sebelumnya_diberi_peringatan(): void
    {
        $this->upload($this->csv(50), '2026-07-01');

        $this->get(route('regulation.ter.preview.show'))->assertSee('Isinya sama persis');
    }

    public function test_pratinjau_tanpa_unggahan_dialihkan(): void
    {
        $this->actingAs($this->admin)->get(route('regulation.ter.preview.show'))
            ->assertRedirect(route('regulation.index'));
    }

    public function test_menghapus_versi_ter(): void
    {
        $this->upload($this->csv(100), '2026-07-01');
        $this->post(route('regulation.ter.store'), ['confirmed' => 1]);

        $this->delete(route('regulation.ter.destroy', '2026-07-01'))->assertSessionHas('status');
        $this->assertSame(9, DB::table('ter_rates')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'regulation.ter_version_deleted')->count());

        $this->delete(route('regulation.ter.destroy', '2026-01-01'))->assertSessionHas('error'); // paling awal
        $this->delete(route('regulation.ter.destroy', '2030-01-01'))->assertNotFound();
        $this->assertSame(9, DB::table('ter_rates')->count());
    }

    public function test_versi_ter_yang_sudah_terkunci_tidak_dapat_dihapus(): void
    {
        $this->upload($this->csv(100), '2026-07-01');
        $this->post(route('regulation.ter.store'), ['confirmed' => 1]);
        $this->lockPeriod(2026, 7);

        $this->delete(route('regulation.ter.destroy', '2026-07-01'))->assertSessionHas('error');
        $this->assertSame(18, DB::table('ter_rates')->count());
    }

    public function test_perubahan_regulasi_membuat_payroll_draft_perlu_dihitung_ulang(): void
    {
        $periodId = DB::table('payroll_periods')->insertGetId([
            'year' => 2026, 'month' => 8, 'status' => 'draft',
            'created_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $fingerprint = app(PayrollInputsFingerprint::class);
        $before = $fingerprint->forPeriod($periodId);

        $this->addParam('bpjs.health_wage_cap', '15000000', '2026-07-01');

        $this->assertNotSame($before, $fingerprint->forPeriod($periodId));
    }
}

<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Payroll\PayslipBuilder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (! is_file(database_path('data/ter_rates.csv'))) {
            $this->markTestSkipped('database/data/ter_rates.csv belum ada.');
        }

        $this->withoutVite();
    }

    private function seedDemo(): DemoSeeder
    {
        $seeder = $this->app->make(DemoSeeder::class);
        $seeder->run();

        return $seeder;
    }

    private function credential(DemoSeeder $seeder, string $email): array
    {
        foreach ($seeder->credentials as $c) {
            if ($c['email'] === $email) {
                return $c;
            }
        }

        $this->fail("Akun {$email} tidak ditemukan.");
    }

    public function test_membuat_data_demo_lengkap_dengan_alur_payroll_nyata(): void
    {
        $this->seedDemo();

        $this->assertSame(['paid', 'paid', 'draft'], DB::table('payroll_periods')
            ->orderBy('year')->orderBy('month')->pluck('status')->all());

        $this->assertSame(4, DB::table('positions')->count());
        $this->assertSame(8, Employee::count());
        $this->assertSame(2, DB::table('employees')->whereNull('npwp')->count());

        foreach (DB::table('payroll_periods')->pluck('id') as $periodId) {
            $this->assertSame(8, DB::table('payroll_items')->where('period_id', $periodId)->count());
        }

        $this->assertSame(6, User::count());
        $this->assertSame(
            ['director' => 1, 'employee' => 2, 'hr_admin' => 1, 'manager' => 1, 'super_admin' => 1],
            DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->selectRaw('roles.name as name, COUNT(*) as total')->groupBy('roles.name')->orderBy('roles.name')
                ->pluck('total', 'name')->map(fn ($n) => (int) $n)->all()
        );
    }

    public function test_kata_sandi_acak_bukan_bawaan_dan_tidak_masuk_audit_log(): void
    {
        $seeder = $this->seedDemo();

        $this->assertCount(6, $seeder->credentials);
        $password = $seeder->credentials[0]['password'];

        $this->assertSame(16, strlen($password));
        $this->assertNotSame('password', $password);
        $this->assertSame(1, collect($seeder->credentials)->pluck('password')->unique()->count());

        $audit = DB::table('audit_logs')->get()->map(fn ($l) => $l->old_value . $l->new_value)->implode('');
        $this->assertStringNotContainsString($password, $audit);
        $this->assertStringNotContainsString('3301100000000001', $audit);
        $this->assertStringNotContainsString('contoh.test', $audit);
    }

    public function test_akun_demo_dapat_login_dan_karyawan_dapat_mengunduh_slip(): void
    {
        $seeder = $this->seedDemo();

        $hr = $this->credential($seeder, 'demo.hr@contoh.test');
        $this->post('/login', ['email' => $hr['email'], 'password' => $hr['password']])->assertRedirect(route('dashboard'));
        $this->post('/logout');

        $worker = $this->credential($seeder, 'demo.karyawan1@contoh.test');
        $this->post('/login', ['email' => $worker['email'], 'password' => $worker['password']])->assertRedirect(route('dashboard'));

        $this->get(route('slips.index'))->assertOk()->assertSee('Unduh PDF');

        $paid = DB::table('payroll_periods')->where('status', 'paid')->pluck('id');
        $draft = DB::table('payroll_periods')->where('status', 'draft')->value('id');
        $employeeId = User::where('email', $worker['email'])->value('employee_id');

        $this->assertNotNull(app(PayslipBuilder::class)->build($paid->first(), (int) $employeeId));
        $this->assertNull(app(PayslipBuilder::class)->build($draft, (int) $employeeId));
        $this->get(route('slips.download', $paid->first()))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_periode_draft_siap_dicoba_sampai_dibayar_oleh_pengunjung(): void
    {
        $seeder = $this->seedDemo();
        $draft = DB::table('payroll_periods')->where('status', 'draft')->first();

        $this->assertNotNull($draft->calculated_at);
        $this->assertNull($draft->verified_by);

        $manager = User::where('email', 'demo.manager@contoh.test')->firstOrFail();
        $director = User::where('email', 'demo.direktur@contoh.test')->firstOrFail();

        $this->actingAs($manager)->post(route('payroll.verify', $draft->id))->assertSessionHas('status');
        $this->actingAs($director)->post(route('payroll.approve', $draft->id))->assertSessionHas('status');
        $this->actingAs($director)->post(route('payroll.paid', $draft->id))->assertSessionHas('status');

        $this->assertSame('paid', DB::table('payroll_periods')->where('id', $draft->id)->value('status'));
    }

    public function test_menolak_dijalankan_di_produksi(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('produksi');

        $this->app->make(DemoSeeder::class)->run();
    }

    public function test_menolak_database_yang_sudah_berisi_data(): void
    {
        User::factory()->create();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('database kosong');

        $this->app->make(DemoSeeder::class)->run();
    }

    public function test_dijalankan_dua_kali_ditolak_tanpa_menduplikasi_data(): void
    {
        $this->seedDemo();

        try {
            $this->app->make(DemoSeeder::class)->run();
            $this->fail('Seharusnya ditolak.');
        } catch (\RuntimeException) {
            $this->assertSame(8, Employee::count());
            $this->assertSame(3, DB::table('payroll_periods')->count());
        }
    }

    public function test_akun_karyawan_demo_kedua_tanpa_npwp_dan_slipnya_memperlihatkan_penalti(): void
    {
        $seeder = $this->seedDemo();
        $worker = $this->credential($seeder, 'demo.karyawan2@contoh.test');
        $employee = Employee::findOrFail(User::where('email', $worker['email'])->value('employee_id'));

        $this->assertSame('Dimas Wicaksono', $employee->name);
        $this->assertFalse($employee->hasTaxId());

        $paid = DB::table('payroll_periods')->where('status', 'paid')->value('id');
        $slip = app(PayslipBuilder::class)->build($paid, $employee->id);

        $this->assertTrue($slip['tax']['no_tax_id_penalty']);
        $this->assertNull($slip['employee']['npwp']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditLogScreenTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;
    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(RolesSeeder::class);

        $this->hr = $this->userWithRole('hr_admin', 'Sari HR');
        $this->manager = $this->userWithRole('manager', 'Dewi Manager');
    }

    private function userWithRole(string $role, string $name = 'Pengguna'): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->assignRole($role);

        return $user;
    }

    private function log(string $action, string $entity, ?int $userId, string $createdAt, ?string $entityId = '1'): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => $userId, 'action' => $action, 'entity' => $entity, 'entity_id' => $entityId,
            'old_value' => null, 'new_value' => null, 'ip' => '127.0.0.1', 'created_at' => $createdAt,
        ]);
    }

    /** Aksi yang benar-benar tampil di tabel (bukan teks dropdown filter). */
    private function shownActions(array $query): array
    {
        return $this->get(route('audit-log.index', $query))
            ->viewData('logs')->getCollection()->pluck('action')->all();
    }

    public function test_hanya_manager_dan_super_admin_yang_boleh_membuka(): void
    {
        foreach (['hr_admin', 'director', 'employee'] as $role) {
            $this->actingAs($this->userWithRole($role))->get(route('audit-log.index'))->assertForbidden();
        }

        $this->actingAs($this->manager)->get(route('audit-log.index'))->assertOk();
        $this->actingAs($this->userWithRole('super_admin'))->get(route('audit-log.index'))->assertOk();

        auth()->logout();
        $this->get(route('audit-log.index'))->assertRedirect(route('login'));
    }

    public function test_halaman_hanya_baca(): void
    {
        $this->actingAs($this->manager);

        $this->post('/audit-log')->assertStatus(405);
        $this->put('/audit-log')->assertStatus(405);
        $this->delete('/audit-log')->assertStatus(405);
    }

    public function test_perubahan_gaji_tampil_dengan_pelaku_nilai_lama_dan_baru(): void
    {
        $position = Position::create(['name' => 'Staff', 'base_salary' => 10_000_000, 'fixed_allowance' => 0]);
        $this->actingAs($this->hr);
        $position->update(['base_salary' => 12_000_000]);

        $this->actingAs($this->manager)->get(route('audit-log.index'))
            ->assertOk()
            ->assertSee('position.updated')
            ->assertSee('Sari HR')
            ->assertSee('base_salary')
            ->assertSee('10000000')
            ->assertSee('12000000');
    }

    public function test_data_sensitif_tidak_tampil_di_layar(): void
    {
        $this->actingAs($this->hr);
        $position = Position::create(['name' => 'Staff', 'base_salary' => 1, 'fixed_allowance' => 0]);
        $employee = Employee::create([
            'position_id' => $position->id, 'employee_number' => 'EMP-1', 'name' => 'Budi',
            'join_date' => '2026-01-05', 'ptkp_status' => 'K/0', 'nik_ktp' => '3301012345670001',
            'npwp' => '123456789012000', 'bank_name' => 'BCA', 'bank_account' => '1234567890', 'bank_holder' => 'Budi',
        ]);
        $employee->update(['bank_account' => '9876543210']);

        $this->actingAs($this->manager)->get(route('audit-log.index'))
            ->assertOk()
            ->assertSee('employee.updated')
            ->assertSee('***')
            ->assertDontSee('3301012345670001')
            ->assertDontSee('123456789012000')
            ->assertDontSee('1234567890')
            ->assertDontSee('9876543210');
    }

    public function test_isi_log_di_escape_dari_injeksi_html(): void
    {
        $this->actingAs($this->hr);
        Position::create(['name' => '<script>alert(1)</script>', 'base_salary' => 1, 'fixed_allowance' => 0]);

        $this->actingAs($this->manager)->get(route('audit-log.index'))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;', false);
    }

    public function test_filter_aksi_pengguna_objek_dan_id_objek(): void
    {
        $this->log('position.created', 'position', $this->hr->id, '2026-01-10 09:00:00', '5');
        $this->log('payroll.verify', 'payroll_period', $this->manager->id, '2026-01-11 09:00:00', '7');
        $this->log('auth.login', 'user', $this->hr->id, '2026-01-12 09:00:00', '9');

        $this->actingAs($this->manager);

        $this->assertSame(['payroll.verify'], $this->shownActions(['action' => 'payroll.verify']));
        $this->assertEqualsCanonicalizing(['position.created', 'auth.login'], $this->shownActions(['user_id' => $this->hr->id]));
        $this->assertSame(['payroll.verify'], $this->shownActions(['entity' => 'payroll_period']));
        $this->assertSame(['position.created'], $this->shownActions(['entity' => 'position', 'entity_id' => '5']));
        $this->assertSame([], $this->shownActions(['entity' => 'position', 'entity_id' => '999']));

        $this->get(route('audit-log.index', ['entity' => 'position', 'entity_id' => '999']))->assertSee('Tidak ada catatan');
    }

    public function test_filter_rentang_tanggal_inklusif(): void
    {
        $this->log('aksi.awal', 'x', null, '2026-01-10 00:00:05');
        $this->log('aksi.tengah', 'x', null, '2026-01-15 12:00:00');
        $this->log('aksi.akhir', 'x', null, '2026-01-20 23:59:50');
        $this->log('aksi.luar', 'x', null, '2026-01-21 00:00:05');

        $this->actingAs($this->manager);

        $this->assertEqualsCanonicalizing(
            ['aksi.awal', 'aksi.tengah', 'aksi.akhir'],
            $this->shownActions(['from' => '2026-01-10', 'to' => '2026-01-20'])
        );
    }

    public function test_filter_tidak_valid_menampilkan_pesan_tanpa_error_server(): void
    {
        $this->log('aksi.ada', 'x', null, '2026-01-10 09:00:00');
        $this->actingAs($this->manager);

        $cases = [
            'tanggal terbalik' => [['from' => '2026-01-20', 'to' => '2026-01-10'], 'tidak boleh sebelum tanggal awal'],
            'format tanggal' => [['from' => 'kemarin'], 'harus berformat'],
            'pengguna bukan angka' => [['user_id' => 'abc'], 'Pengguna tidak valid'],
            'aksi terlalu panjang' => [['action' => str_repeat('a', 100)], 'terlalu panjang'],
        ];

        foreach ($cases as $name => [$query, $message]) {
            $response = $this->get(route('audit-log.index', $query))->assertOk()->assertSee($message);
            $this->assertSame(0, $response->viewData('logs')->count(), $name);
        }
    }

    public function test_filter_berisi_karakter_sql_tidak_berbahaya(): void
    {
        $this->log('aksi.ada', 'x', null, '2026-01-10 09:00:00');

        $this->actingAs($this->manager)
            ->get(route('audit-log.index', ['action' => "x' OR '1'='1", 'entity_id' => "1; DROP TABLE users"]))
            ->assertOk()->assertSee('Tidak ada catatan');

        $this->assertSame(1, DB::table('audit_logs')->where('action', 'aksi.ada')->count());
    }

    public function test_paginasi_50_per_halaman(): void
    {
        $now = now()->format('Y-m-d H:i:s');
        $rows = [];
        for ($i = 1; $i <= 120; $i++) {
            $rows[] = ['user_id' => null, 'action' => 'aksi.massal', 'entity' => 'x', 'entity_id' => (string) $i,
                'old_value' => null, 'new_value' => null, 'ip' => '127.0.0.1', 'created_at' => $now];
        }
        DB::table('audit_logs')->insert($rows);

        $this->actingAs($this->manager);

        $this->assertSame(50, $this->get(route('audit-log.index'))->viewData('logs')->count());
        $this->assertSame(50, $this->get(route('audit-log.index', ['page' => 2]))->viewData('logs')->count());
        $this->assertSame(20, $this->get(route('audit-log.index', ['page' => 3]))->viewData('logs')->count());
        $this->assertSame(120, $this->get(route('audit-log.index'))->viewData('logs')->total());
    }

    public function test_urutan_terbaru_di_atas(): void
    {
        $this->log('aksi.lama', 'x', null, '2026-01-01 09:00:00');
        $this->log('aksi.baru', 'x', null, '2026-01-02 09:00:00');

        $this->actingAs($this->manager)->get(route('audit-log.index'))
            ->assertSeeInOrder(['aksi.baru', 'aksi.lama']);
    }

    public function test_menu_dasbor_manager_menuju_audit_log(): void
    {
        $this->actingAs($this->manager)->get('/dashboard')
            ->assertSee('Audit Log')->assertSee(route('audit-log.index'));

        $this->actingAs($this->hr)->get('/dashboard')->assertDontSee('Audit Log');
    }
}

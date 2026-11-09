<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(RolesSeeder::class);
        $this->admin = $this->userWithRole('super_admin', 'Admin Utama');
    }

    private function userWithRole(string $role, string $name = 'Pengguna', array $attributes = []): User
    {
        $user = User::factory()->create(array_merge(['name' => $name], $attributes)); // kata sandi factory: "password"
        $user->assignRole($role);

        return $user;
    }

    private function employee(string $nik, string $number): Employee
    {
        $position = Position::firstOrCreate(['name' => 'Staff'], ['base_salary' => 10_000_000, 'fixed_allowance' => 0]);

        return Employee::create([
            'position_id' => $position->id, 'employee_number' => $number, 'name' => 'Anto ' . $number,
            'join_date' => '2025-01-05', 'ptkp_status' => 'K/0', 'nik_ktp' => $nik,
            'bank_name' => 'BCA', 'bank_account' => '1234567890', 'bank_holder' => 'Anto',
        ]);
    }

    private function linkedEmployeeUser(string $nik = '3301000000000001', string $number = 'EMP-1'): User
    {
        $employee = $this->employee($nik, $number);

        return $this->userWithRole('employee', 'Anto', ['employee_id' => $employee->id]);
    }

    /** Memastikan respons menghasilkan error validasi pada kolom tertentu, dengan nama kasus di pesan gagal. */
    private function assertErrorOn(\Illuminate\Testing\TestResponse $response, string $field, string $case): void
    {
        try {
            $response->assertSessionHasErrors($field);
        } catch (\PHPUnit\Framework\AssertionFailedError $e) {
            $this->fail("Kasus '{$case}' seharusnya menghasilkan error pada '{$field}'.");
        }
    }

    private function insertSession(int $userId, string $id = 'sesi-lama'): void
    {
        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $userId, 'ip_address' => '127.0.0.1',
            'user_agent' => 'test', 'payload' => 'x', 'last_activity' => time(),
        ]);
    }

    private function auditText(): string
    {
        return DB::table('audit_logs')->get()->map(fn ($l) => $l->old_value . $l->new_value)->implode('');
    }

    public function test_hanya_super_admin_yang_boleh_mengelola_pengguna(): void
    {
        foreach (['hr_admin', 'manager', 'director', 'employee'] as $role) {
            $user = $this->userWithRole($role);

            $this->actingAs($user)->get(route('users.index'))->assertForbidden();
            $this->actingAs($user)->post(route('users.store'), ['name' => 'X', 'email' => 'x@contoh.test', 'role' => 'manager'])->assertForbidden();
            $this->actingAs($user)->post(route('users.reset-password', $this->admin))->assertForbidden();
        }

        $this->actingAs($this->admin)->get(route('users.index'))->assertOk();

        auth()->logout();
        $this->get(route('users.index'))->assertRedirect(route('login'));
    }

    public function test_membuat_akun_karyawan_dengan_kata_sandi_sementara_yang_tampil_sekali(): void
    {
        $employee = $this->employee('3301000000000001', 'EMP-1');

        $response = $this->actingAs($this->admin)->post(route('users.store'), [
            'name' => 'Anto', 'email' => 'Anto@Contoh.Test', 'role' => 'employee', 'employee_id' => $employee->id,
        ]);

        $response->assertOk();
        $password = $response->viewData('temporaryPassword');
        $this->assertSame(16, strlen($password));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $user = User::where('email', 'anto@contoh.test')->firstOrFail();
        $this->assertSame(['employee'], $user->getRoleNames()->all());
        $this->assertSame($employee->id, (int) $user->employee_id);
        $this->assertEquals(1, $user->must_change_password);
        $this->assertTrue(Hash::check($password, $user->password));

        // Kata sandi dan email tidak masuk audit log.
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'user.created')->count());
        $this->assertStringNotContainsString($password, $this->auditText());
        $this->assertStringNotContainsString('anto@contoh.test', $this->auditText());

        // Kata sandi sementara dapat dipakai login, tetapi langsung diarahkan ke ganti sandi.
        Auth::logout();
        $this->post('/login', ['email' => 'anto@contoh.test', 'password' => $password])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->get('/dashboard')->assertRedirect(route('password.edit'));
    }

    public function test_validasi_pembuatan_akun(): void
    {
        $employee = $this->employee('3301000000000001', 'EMP-1');
        $linked = $this->employee('3301000000000002', 'EMP-2');
        $this->userWithRole('employee', 'Sudah Punya Akun', ['employee_id' => $linked->id]);
        $trashed = $this->employee('3301000000000003', 'EMP-3');
        $trashed->delete();
        $before = User::count();

        $base = ['name' => 'Anto', 'email' => 'anto@contoh.test', 'role' => 'employee', 'employee_id' => $employee->id];

        $cases = [
            'email ganda' => [['email' => $this->admin->email], 'email'],
            'email tidak valid' => [['email' => 'bukan-email'], 'email'],
            'peran tidak valid' => [['role' => 'root'], 'role'],
            'nama kosong' => [['name' => ''], 'name'],
            'karyawan wajib untuk peran employee' => [['employee_id' => ''], 'employee_id'],
            'karyawan sudah punya akun' => [['employee_id' => $linked->id], 'employee_id'],
            'karyawan sudah dihapus' => [['employee_id' => $trashed->id], 'employee_id'],
            'karyawan tidak ada' => [['employee_id' => 9999], 'employee_id'],
            'tautan pada peran non-karyawan' => [['role' => 'manager'], 'employee_id'],
        ];

        foreach ($cases as $name => [$override, $field]) {
            $response = $this->actingAs($this->admin)->post(route('users.store'), array_merge($base, $override));
            $this->assertErrorOn($response, $field, $name);
        }

        $this->assertSame($before, User::count());
    }

    public function test_ubah_peran_dan_tautan_tercatat_tanpa_membocorkan_email(): void
    {
        $user = $this->linkedEmployeeUser();

        $this->actingAs($this->admin)->put(route('users.update', $user), [
            'name' => 'Anto B', 'email' => 'anto.b@contoh.test', 'role' => 'manager',
        ])->assertSessionHasNoErrors()->assertRedirect(route('users.index'));

        $fresh = $user->fresh();
        $this->assertSame(['manager'], $fresh->getRoleNames()->all()); // satu peran saja
        $this->assertNull($fresh->employee_id);                         // tautan dilepas
        $this->assertSame('anto.b@contoh.test', $fresh->email);

        $log = DB::table('audit_logs')->where('action', 'user.updated')->first();
        $old = json_decode($log->old_value, true);
        $new = json_decode($log->new_value, true);
        $this->assertSame('employee', $old['role']);
        $this->assertSame('manager', $new['role']);
        $this->assertSame('***', $new['email']);
        $this->assertStringNotContainsString('anto.b@contoh.test', $this->auditText());
    }

    public function test_tidak_dapat_mengubah_peran_akun_sendiri(): void
    {
        $this->actingAs($this->admin)->put(route('users.update', $this->admin), [
            'name' => 'Admin Utama', 'email' => $this->admin->email, 'role' => 'manager',
        ])->assertSessionHasErrors('role');

        $this->assertSame(['super_admin'], $this->admin->fresh()->getRoleNames()->all());

        // Mengubah nama sendiri tetap boleh.
        $this->put(route('users.update', $this->admin), [
            'name' => 'Admin Baru', 'email' => $this->admin->email, 'role' => 'super_admin',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Admin Baru', $this->admin->fresh()->name);
    }

    public function test_menonaktifkan_akun_mengakhiri_sesi_dan_menolak_login(): void
    {
        $user = $this->linkedEmployeeUser();
        $this->insertSession($user->id);

        $this->actingAs($this->admin)->post(route('users.status', $user), ['active' => 0])->assertSessionHas('status');

        $this->assertEquals(0, $user->fresh()->is_active);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'user.deactivated')->count());

        // Login ditolak. Kata sandi benar: diberi tahu akunnya nonaktif. Kata sandi salah: pesan seragam.
        Auth::logout();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Akun Anda dinonaktifkan. Hubungi administrator.']);
        $this->assertGuest();
        $this->post('/login', ['email' => $user->email, 'password' => 'salah-sandi'])
            ->assertSessionHasErrors(['email' => 'Email atau kata sandi salah.']);
        $this->assertGuest();

        // Sesi yang masih terbuka juga ditutup pada permintaan berikutnya.
        $this->actingAs($user->fresh())->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();

        // Diaktifkan kembali: dapat login lagi.
        $this->actingAs($this->admin)->post(route('users.status', $user), ['active' => 1])->assertSessionHas('status');
        Auth::logout();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'user.activated')->count());
    }

    public function test_tidak_dapat_menonaktifkan_atau_mereset_akun_sendiri(): void
    {
        $this->actingAs($this->admin);

        $this->post(route('users.status', $this->admin), ['active' => 0])->assertSessionHas('error');
        $this->post(route('users.reset-password', $this->admin))->assertSessionHas('error');

        $this->assertEquals(1, $this->admin->fresh()->is_active);
        $this->assertTrue(Hash::check('password', $this->admin->fresh()->password));
    }

    public function test_status_dengan_input_tidak_valid_ditolak(): void
    {
        $user = $this->linkedEmployeeUser();

        $this->actingAs($this->admin)->post(route('users.status', $user), ['active' => 'mungkin'])->assertSessionHasErrors('active');
        $this->post(route('users.status', $user), [])->assertSessionHasErrors('active');
        $this->assertEquals(1, $user->fresh()->is_active);
    }

    public function test_reset_kata_sandi_oleh_admin(): void
    {
        $user = $this->linkedEmployeeUser();
        $this->insertSession($user->id);

        $response = $this->actingAs($this->admin)->post(route('users.reset-password', $user));

        $response->assertOk();
        $password = $response->viewData('temporaryPassword');
        $this->assertSame(16, strlen($password));

        $fresh = $user->fresh();
        $this->assertFalse(Hash::check('password', $fresh->password));
        $this->assertTrue(Hash::check($password, $fresh->password));
        $this->assertEquals(1, $fresh->must_change_password);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());

        $this->assertSame(1, DB::table('audit_logs')->where('action', 'user.password_reset')->count());
        $this->assertStringNotContainsString($password, $this->auditText());
    }

    public function test_login_pertama_wajib_ganti_sandi_lalu_bebas(): void
    {
        $user = $this->userWithRole('employee', 'Anto', ['must_change_password' => true]);
        $this->insertSession($user->id, 'sesi-di-perangkat-lain');

        $this->actingAs($user);
        $this->get('/dashboard')->assertRedirect(route('password.edit'));
        $this->get(route('slips.index'))->assertRedirect(route('password.edit'));
        $this->get(route('password.edit'))->assertOk();

        $this->put(route('password.update'), [
            'current_password' => 'password',
            'password' => 'SandiBaruKuat123!',
            'password_confirmation' => 'SandiBaruKuat123!',
        ])->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));

        $fresh = $user->fresh();
        $this->assertEquals(0, $fresh->must_change_password);
        $this->assertNotNull($fresh->password_changed_at);
        $this->assertTrue(Hash::check('SandiBaruKuat123!', $fresh->password));
        $this->assertSame(0, DB::table('sessions')->where('id', 'sesi-di-perangkat-lain')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'auth.password_changed')->count());
        $this->assertStringNotContainsString('SandiBaruKuat123!', $this->auditText());

        $this->get('/dashboard')->assertOk();
    }

    public function test_keluar_tetap_boleh_saat_wajib_ganti_sandi(): void
    {
        $user = $this->userWithRole('employee', 'Anto', ['must_change_password' => true]);

        $this->actingAs($user)->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_validasi_ganti_kata_sandi(): void
    {
        $user = $this->userWithRole('employee', 'Anto', ['password' => Hash::make('SandiLamaKuat123!')]);
        $this->actingAs($user);

        $cases = [
            'sandi saat ini salah' => [['current_password' => 'salah', 'password' => 'SandiBaruKuat123!', 'password_confirmation' => 'SandiBaruKuat123!'], 'current_password'],
            'terlalu pendek' => [['current_password' => 'SandiLamaKuat123!', 'password' => 'pendek', 'password_confirmation' => 'pendek'], 'password'],
            'konfirmasi tidak sama' => [['current_password' => 'SandiLamaKuat123!', 'password' => 'SandiBaruKuat123!', 'password_confirmation' => 'LainLagi12345!'], 'password'],
            'sama dengan yang lama' => [['current_password' => 'SandiLamaKuat123!', 'password' => 'SandiLamaKuat123!', 'password_confirmation' => 'SandiLamaKuat123!'], 'password'],
        ];

        foreach ($cases as $name => [$payload, $field]) {
            $response = $this->put(route('password.update'), $payload);
            $this->assertErrorOn($response, $field, $name);
        }

        $this->assertTrue(Hash::check('SandiLamaKuat123!', $user->fresh()->password));
    }

    public function test_ganti_kata_sandi_dibatasi_5_percobaan_per_menit(): void
    {
        $user = $this->userWithRole('employee');
        $this->actingAs($user);

        for ($i = 0; $i < 5; $i++) {
            $this->put(route('password.update'), ['current_password' => 'salah']);
        }

        $this->put(route('password.update'), [
            'current_password' => 'password', 'password' => 'SandiBaruKuat123!', 'password_confirmation' => 'SandiBaruKuat123!',
        ])->assertStatus(429);

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_daftar_pengguna_menampilkan_status_dan_menu_dasbor_super_admin(): void
    {
        $user = $this->linkedEmployeeUser();
        $user->forceFill(['is_active' => false, 'must_change_password' => true])->save();

        $this->actingAs($this->admin)->get(route('users.index'))
            ->assertOk()->assertSee('Anto')->assertSee('EMP-1')->assertSee('Nonaktif')->assertSee('Sandi sementara')->assertSee('(Anda)');

        $this->get('/dashboard')->assertSee(route('users.index'));
        $this->actingAs($this->userWithRole('hr_admin'))->get('/dashboard')->assertDontSee(route('users.index'));
    }

    public function test_formulir_ubah_hanya_menawarkan_karyawan_yang_belum_punya_akun(): void
    {
        $user = $this->linkedEmployeeUser('3301000000000001', 'EMP-1');
        $this->linkedEmployeeUser('3301000000000002', 'EMP-2');   // sudah tertaut ke akun lain
        $this->employee('3301000000000003', 'EMP-3');             // masih bebas

        $this->actingAs($this->admin)->get(route('users.edit', $user))
            ->assertOk()->assertSee('EMP-1')->assertSee('EMP-3')->assertDontSee('EMP-2');
    }
}

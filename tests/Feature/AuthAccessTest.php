<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(RolesSeeder::class);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(); // kata sandi factory: "password"
        $user->assignRole($role);

        return $user;
    }

    private function loginAs(User $user, string $password = 'password')
    {
        return $this->post('/login', ['email' => $user->email, 'password' => $password]);
    }

    public function test_tamu_diarahkan_ke_halaman_login(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->get('/')->assertRedirect('/dashboard');
        $this->get('/login')->assertOk();
    }

    public function test_login_berhasil_dicatat_di_audit_log(): void
    {
        $user = $this->userWithRole('hr_admin');

        $this->loginAs($user)->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'auth.login')->count());
    }

    public function test_login_gagal_pesan_seragam_dan_tidak_menyimpan_email(): void
    {
        $user = $this->userWithRole('hr_admin');

        $this->loginAs($user, 'salah-sandi')
            ->assertSessionHasErrors(['email' => 'Email atau kata sandi salah.']);
        $this->post('/login', ['email' => 'tidak.ada@contoh.test', 'password' => 'apa-saja'])
            ->assertSessionHasErrors(['email' => 'Email atau kata sandi salah.']);

        $this->assertGuest();

        $logs = DB::table('audit_logs')->where('action', 'auth.login_failed')->get();
        $this->assertCount(2, $logs);
        $this->assertStringNotContainsString($user->email, $logs->map(fn ($l) => json_encode($l))->implode(''));
    }

    public function test_tcnet_02_lebih_dari_5_kegagalan_per_menit_diblokir(): void
    {
        $user = $this->userWithRole('hr_admin');

        for ($i = 0; $i < 5; $i++) {
            $this->loginAs($user, 'salah-sandi');
        }

        // Percobaan ke-6 memakai kata sandi yang BENAR, tetap harus ditolak.
        $this->loginAs($user)->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertGreaterThan(0, DB::table('audit_logs')->where('action', 'auth.lockout')->count());
    }

    public function test_logout_mengakhiri_sesi(): void
    {
        $user = $this->userWithRole('hr_admin');
        $this->loginAs($user);

        $this->post('/logout')->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'auth.logout')->count());
    }

    public function test_tcsec_01_peran_tidak_berwenang_mendapat_403(): void
    {
        $this->actingAs($this->userWithRole('hr_admin'));

        $this->get('/modules/parameter-regulasi')->assertForbidden();
        $this->get('/modules/berkas-bank')->assertForbidden();
        $this->get('/modules/pengguna')->assertForbidden();
        $this->get('/modules/karyawan')->assertOk();
    }

    public function test_karyawan_hanya_boleh_membuka_slip_gaji(): void
    {
        $this->actingAs($this->userWithRole('employee'));

        $this->get('/modules/slip-gaji')->assertOk();
        $this->get('/modules/payroll')->assertForbidden();
        $this->get('/modules/karyawan')->assertForbidden();
    }

    public function test_hanya_direksi_yang_boleh_membuka_berkas_bank(): void
    {
        $this->actingAs($this->userWithRole('manager'))->get('/modules/berkas-bank')->assertForbidden();
        $this->actingAs($this->userWithRole('director'))->get('/modules/berkas-bank')->assertOk();
    }

    public function test_dasbor_hanya_menampilkan_menu_sesuai_peran(): void
    {
        $this->actingAs($this->userWithRole('hr_admin'));

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Data Karyawan')
            ->assertSee('Payroll Bulanan')
            ->assertDontSee('Parameter Regulasi')
            ->assertDontSee('Berkas Pembayaran Bank');
    }

    public function test_perintah_membuat_akun_dengan_kata_sandi_interaktif(): void
    {
        $this->artisan('payroll:create-user', ['email' => 'Sari@Contoh.Test', 'role' => 'hr_admin', '--name' => 'Sari'])
            ->expectsQuestion('Kata sandi (min. 12 karakter)', 'KataSandiKuat123!')
            ->expectsQuestion('Ulangi kata sandi', 'KataSandiKuat123!')
            ->assertSuccessful();

        $user = User::where('email', 'sari@contoh.test')->firstOrFail();
        $this->assertTrue($user->hasRole('hr_admin'));
        $this->assertTrue(Hash::check('KataSandiKuat123!', $user->password));
    }

    public function test_perintah_menolak_kata_sandi_pendek(): void
    {
        $this->artisan('payroll:create-user', ['email' => 'a@contoh.test', 'role' => 'manager'])
            ->expectsQuestion('Kata sandi (min. 12 karakter)', 'pendek')
            ->expectsQuestion('Ulangi kata sandi', 'pendek')
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'a@contoh.test']);
    }
}

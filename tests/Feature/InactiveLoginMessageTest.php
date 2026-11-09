<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InactiveLoginMessageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(RolesSeeder::class);
    }

    public function test_akun_nonaktif_dengan_sandi_benar_diberi_tahu_dan_tercatat(): void
    {
        $user = User::factory()->create(['is_active' => false]); // kata sandi factory: "password"

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Akun Anda dinonaktifkan. Hubungi administrator.']);
        $this->assertGuest();

        $log = DB::table('audit_logs')->where('action', 'auth.login_blocked_inactive')->first();
        $this->assertSame($user->id, (int) $log->user_id);
    }

    public function test_akun_nonaktif_dengan_sandi_salah_tidak_membocorkan_status(): void
    {
        $inactive = User::factory()->create(['is_active' => false]);

        $this->post('/login', ['email' => $inactive->email, 'password' => 'salah'])
            ->assertSessionHasErrors(['email' => 'Email atau kata sandi salah.']);
        $this->post('/login', ['email' => 'tidak.ada@contoh.test', 'password' => 'salah'])
            ->assertSessionHasErrors(['email' => 'Email atau kata sandi salah.']);

        $this->assertSame(0, DB::table('audit_logs')->where('action', 'auth.login_blocked_inactive')->count());
    }

    public function test_percobaan_login_akun_nonaktif_tetap_dibatasi_rate_limit(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGreaterThan(0, DB::table('audit_logs')->where('action', 'auth.lockout')->count());
    }
}

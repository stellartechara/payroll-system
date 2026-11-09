<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TemporaryPasswordTest extends TestCase
{
    use RefreshDatabase;

    private const TEMP = 'TempPass2345abcd';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(RolesSeeder::class);
    }

    private function user(string $password, bool $pending): User
    {
        $user = User::factory()->create(['password' => Hash::make($password), 'must_change_password' => $pending]);
        $user->assignRole('employee');

        return $user;
    }

    public function test_sandi_sementara_dengan_spasi_atau_baris_baru_di_ujung_tetap_dapat_dipakai_login(): void
    {
        $user = $this->user(self::TEMP, true);

        foreach ([self::TEMP . ' ', ' ' . self::TEMP, self::TEMP . "\n", self::TEMP . " \r\n"] as $typed) {
            $this->post('/login', ['email' => $user->email, 'password' => $typed])->assertRedirect(route('dashboard'));
            $this->assertAuthenticatedAs($user);
            Auth::logout();
        }
    }

    public function test_sandi_sementara_yang_salah_tetap_ditolak(): void
    {
        $user = $this->user(self::TEMP, true);

        $this->post('/login', ['email' => $user->email, 'password' => 'TempPass2345abcX '])
            ->assertSessionHasErrors(['email' => 'Email atau kata sandi salah.']);
        $this->assertGuest();
    }

    public function test_akun_biasa_tetap_ketat_terhadap_spasi(): void
    {
        $user = $this->user('SandiPribadi12345!', false);

        $this->post('/login', ['email' => $user->email, 'password' => 'SandiPribadi12345! '])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => $user->email, 'password' => 'SandiPribadi12345!'])
            ->assertRedirect(route('dashboard'));
    }

    public function test_form_ganti_sandi_menerima_sandi_sementara_dengan_spasi_sisa_salin(): void
    {
        $user = $this->user(self::TEMP, true);

        $this->actingAs($user)->put(route('password.update'), [
            'current_password' => self::TEMP . "\n",
            'password' => 'SandiBaruKuat123!',
            'password_confirmation' => 'SandiBaruKuat123!',
        ])->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));

        $this->assertTrue(Hash::check('SandiBaruKuat123!', $user->fresh()->password));
    }

    public function test_form_ganti_sandi_akun_biasa_tetap_ketat(): void
    {
        $user = $this->user('SandiPribadi12345!', false);

        $this->actingAs($user)->put(route('password.update'), [
            'current_password' => 'SandiPribadi12345! ',
            'password' => 'SandiBaruKuat123!',
            'password_confirmation' => 'SandiBaruKuat123!',
        ])->assertSessionHasErrors('current_password');
    }

    public function test_sandi_sementara_dari_reset_tidak_memuat_karakter_yang_mirip(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $target = $this->user('SandiPribadi12345!', false);

        $passwords = [];
        for ($i = 0; $i < 20; $i++) {
            $passwords[] = $this->actingAs($admin)->post(route('users.reset-password', $target))->viewData('temporaryPassword');
        }

        foreach ($passwords as $password) {
            $this->assertMatchesRegularExpression('/^[A-HJ-NP-Za-km-z2-9]{16}$/', $password);
        }
    }
}

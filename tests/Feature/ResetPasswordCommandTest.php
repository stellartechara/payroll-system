<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ResetPasswordCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_kata_sandi_diganti_sesi_diakhiri_dan_tercatat_tanpa_kata_sandi(): void
    {
        $user = User::factory()->create(['email' => 'anto@contoh.test']); // kata sandi lama: "password"
        DB::table('sessions')->insert([
            'id' => 'sesi-lama', 'user_id' => $user->id, 'ip_address' => '127.0.0.1',
            'user_agent' => 'test', 'payload' => 'x', 'last_activity' => time(),
        ]);

        $this->artisan('payroll:reset-password', ['email' => 'Anto@Contoh.Test'])
            ->expectsQuestion('Kata sandi baru (min. 12 karakter)', 'SandiBaruKuat123!')
            ->expectsQuestion('Ulangi kata sandi baru', 'SandiBaruKuat123!')
            ->assertSuccessful();

        $fresh = $user->fresh();
        $this->assertTrue(Hash::check('SandiBaruKuat123!', $fresh->password));
        $this->assertFalse(Hash::check('password', $fresh->password));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());

        $log = DB::table('audit_logs')->where('action', 'user.password_reset')->first();
        $this->assertSame((string) $user->id, $log->entity_id);
        $this->assertStringNotContainsString('SandiBaruKuat123!', json_encode($log));
    }

    public function test_kata_sandi_pendek_atau_tidak_sama_ditolak(): void
    {
        $user = User::factory()->create(['email' => 'anto@contoh.test']);
        $old = $user->password;

        $this->artisan('payroll:reset-password', ['email' => 'anto@contoh.test'])
            ->expectsQuestion('Kata sandi baru (min. 12 karakter)', 'pendek')
            ->expectsQuestion('Ulangi kata sandi baru', 'pendek')
            ->assertFailed();

        $this->artisan('payroll:reset-password', ['email' => 'anto@contoh.test'])
            ->expectsQuestion('Kata sandi baru (min. 12 karakter)', 'SandiBaruKuat123!')
            ->expectsQuestion('Ulangi kata sandi baru', 'SandiLainKuat1234!')
            ->assertFailed();

        $this->assertSame($old, $user->fresh()->password);
    }

    public function test_email_tidak_dikenal_ditolak(): void
    {
        $this->artisan('payroll:reset-password', ['email' => 'tidak.ada@contoh.test'])->assertFailed();
    }
}

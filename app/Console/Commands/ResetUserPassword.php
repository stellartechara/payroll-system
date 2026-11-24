<?php

namespace App\Console\Commands;

use App\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ResetUserPassword extends Command
{
    protected $signature = 'payroll:reset-password {email}';

    protected $description = 'Mengganti kata sandi pengguna (diminta interaktif), mengakhiri semua sesinya, dan mencatat ke audit log.';

    public function handle(AuditLogger $audit): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $user = User::where('email', $email)->first();

        if ($user === null) {
            $this->error('Pengguna dengan email tersebut tidak ditemukan.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Kata sandi baru (min. 12 karakter)');
        $confirm = (string) $this->secret('Ulangi kata sandi baru');

        if ($password !== $confirm) {
            $this->error('Kata sandi tidak sama.');

            return self::FAILURE;
        }

        if (mb_strlen($password) < 12) {
            $this->error('Kata sandi minimal 12 karakter.');

            return self::FAILURE;
        }

        $user->password = Hash::make($password);
        $user->setRememberToken(Str::random(60));
        $user->save();

        // Akhiri sesi yang masih aktif dan bersihkan blokir login akibat salah sandi berulang.
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }
        RateLimiter::clear('login-email:' . sha1($email));

        // Kata sandi tidak pernah dicatat.
        $audit->log(null, 'user.password_reset', 'user', $user->id, null, ['via' => 'console']);

        $this->info("Kata sandi {$email} diganti. Semua sesi aktif akun ini diakhiri.");

        return self::SUCCESS;
    }
}

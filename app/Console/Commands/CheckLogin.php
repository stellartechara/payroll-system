<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class CheckLogin extends Command
{
    protected $signature = 'payroll:check-login {email}';

    protected $description = 'Diagnosis login: memeriksa akun dan kata sandi terhadap database yang sedang dipakai (kata sandi diminta interaktif).';

    public function handle(): int
    {
        $database = config('database.connections.' . config('database.default') . '.database');
        $this->line("Database yang dipakai: {$database}");

        $user = User::where('email', strtolower(trim((string) $this->argument('email'))))->first();

        if ($user === null) {
            $this->error('Akun TIDAK ditemukan di database ini.');
            $this->line('Jumlah pengguna di database ini: ' . User::count());

            return self::FAILURE;
        }

        $this->line('Akun ditemukan. Aktif: ' . ($user->is_active ? 'ya' : 'TIDAK')
            . '. Wajib ganti sandi: ' . ($user->must_change_password ? 'ya' : 'tidak') . '.');

        $password = (string) $this->secret('Kata sandi yang ingin diuji');
        $this->line('Panjang yang terbaca: ' . strlen($password) . ' karakter (sandi sementara dan demo: 16).');

        if (Hash::check($password, $user->password)) {
            $this->info($user->is_active
                ? 'COCOK. Kata sandi ini benar untuk database di atas.'
                : 'COCOK, tetapi akun NONAKTIF sehingga login tetap ditolak.');

            return self::SUCCESS;
        }

        if (Hash::check(trim($password), $user->password)) {
            $this->warn('COCOK hanya setelah spasi/baris baru di ujung dibuang. Kata sandi yang diketik membawa spasi tambahan.');

            return self::FAILURE;
        }

        $this->error('TIDAK cocok dengan akun ini di database ini.');

        return self::FAILURE;
    }
}

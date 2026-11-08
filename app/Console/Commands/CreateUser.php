<?php

namespace App\Console\Commands;

use App\Audit\AuditLogger;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Role;

class CreateUser extends Command
{
    protected $signature = 'payroll:create-user {email} {role} {--name=} {--employee-number=}';

    protected $description = 'Membuat akun pengguna dengan satu peran. Peran employee wajib ditautkan ke data karyawan. Kata sandi diminta secara interaktif.';

    public function handle(AuditLogger $audit): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $role = (string) $this->argument('role');
        $employeeNumber = trim((string) $this->option('employee-number'));

        if (Validator::make(['email' => $email], ['email' => 'required|email'])->fails()) {
            $this->error('Format email tidak valid.');

            return self::FAILURE;
        }

        if (! Role::where('name', $role)->where('guard_name', 'web')->exists()) {
            $this->error("Peran '{$role}' tidak ada. Pilihan: super_admin, hr_admin, manager, director, employee.");

            return self::FAILURE;
        }

        $employee = null;

        if ($role === 'employee') {
            if ($employeeNumber === '') {
                $this->error('Peran employee wajib memakai --employee-number=<no. karyawan>.');

                return self::FAILURE;
            }

            $employee = Employee::where('employee_number', $employeeNumber)->first();

            if ($employee === null) {
                $this->error("Karyawan dengan no. '{$employeeNumber}' tidak ditemukan.");

                return self::FAILURE;
            }

            if (User::where('employee_id', $employee->id)->exists()) {
                $this->error('Karyawan tersebut sudah memiliki akun.');

                return self::FAILURE;
            }
        } elseif ($employeeNumber !== '') {
            $this->error('--employee-number hanya untuk peran employee.');

            return self::FAILURE;
        }

        if (User::where('email', $email)->exists()) {
            $this->error('Email sudah terdaftar.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Kata sandi (min. 12 karakter)');
        $confirm = (string) $this->secret('Ulangi kata sandi');

        if ($password !== $confirm) {
            $this->error('Kata sandi tidak sama.');

            return self::FAILURE;
        }

        if (mb_strlen($password) < 12) {
            $this->error('Kata sandi minimal 12 karakter.');

            return self::FAILURE;
        }

        $user = User::create([
            'name' => $this->option('name') ?: ($employee?->name ?? $email),
            'email' => $email,
            'password' => Hash::make($password),
        ]);
        $user->assignRole($role);

        if ($employee !== null) {
            $user->employee_id = $employee->id;
            $user->save();
        }

        $audit->log(null, 'user.created', 'user', $user->id, null, [
            'email' => $email, 'role' => $role, 'employee_id' => $employee?->id,
        ]);

        $this->info("Akun {$email} dibuat dengan peran {$role}.");

        return self::SUCCESS;
    }
}

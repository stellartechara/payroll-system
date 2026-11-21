<?php

namespace Database\Seeders;

use App\Audit\AuditLogger;
use App\Models\Employee;
use App\Models\MonthlyVariable;
use App\Models\OvertimeEntry;
use App\Models\PayrollPeriod;
use App\Models\Position;
use App\Models\User;
use App\Payroll\PayrollWorkflowService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Data demo FIKTIF. Hanya untuk database kosong di lingkungan non-produksi.
 * Kata sandi dibuat acak saat dijalankan dan ditampilkan satu kali; tidak ada kata sandi bawaan di kode.
 */
class DemoSeeder extends Seeder
{
    /** @var array<int, array{role: string, email: string, password: string}> */
    public array $credentials = [];

    private string $password = '';

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new \RuntimeException('Seeder demo tidak boleh dijalankan di lingkungan produksi.');
        }

        if (User::query()->exists() || Employee::withTrashed()->exists() || PayrollPeriod::query()->exists()) {
            throw new \RuntimeException(
                'Seeder demo hanya untuk database kosong. Pakai database terpisah, lalu jalankan: '
                . 'php artisan migrate:fresh && php artisan db:seed --class=DemoSeeder'
            );
        }

        $this->call([RolesSeeder::class, RegulationSeeder::class, TerRatesSeeder::class, TaxLastPeriodSeeder::class]);

        if (! DB::table('ter_rates')->exists()) {
            throw new \RuntimeException('Tabel TER kosong. Pastikan database/data/ter_rates.csv ada, lalu jalankan ulang.');
        }

        $this->password = $this->randomPassword();

        $superAdmin = $this->makeUser('Admin Demo', 'demo.admin@contoh.test', 'super_admin');
        $hr = $this->makeUser('Sari HR (Demo)', 'demo.hr@contoh.test', 'hr_admin');
        $manager = $this->makeUser('Dewi Manager (Demo)', 'demo.manager@contoh.test', 'manager');
        $director = $this->makeUser('Pak Direktur (Demo)', 'demo.direktur@contoh.test', 'director');

        // Perubahan data master tercatat atas nama HR di audit log.
        Auth::setUser($hr);

        $positions = $this->createPositions();
        $employees = $this->createEmployees($positions);

        $this->makeUser($employees[1]->name, 'demo.karyawan1@contoh.test', 'employee', $employees[1]->id);
        $this->makeUser($employees[4]->name, 'demo.karyawan2@contoh.test', 'employee', $employees[4]->id);

        $workflow = app(PayrollWorkflowService::class);
        $current = now()->startOfMonth();

        foreach ([$current->copy()->subMonths(2), $current->copy()->subMonth(), $current] as $i => $month) {
            Auth::setUser($hr);

            $periodId = $workflow->createPeriod($hr, $month->year, $month->month);
            $this->createInputs($periodId, $month, $employees);
            $workflow->calculate($hr, $periodId);

            if ($i < 2) { // dua periode lalu dibawa sampai Dibayar; bulan ini dibiarkan Draft
                $workflow->verify($manager, $periodId);
                $workflow->approve($director, $periodId);
                $workflow->markPaid($director, $periodId);
            }
        }

        Auth::forgetUser();

        $this->report();
    }

    /** @return array<string, Position> */
    private function createPositions(): array
    {
        $positions = [];

        foreach ([
            'Staf Administrasi' => [6_000_000, 1_000_000],
            'Staf Keuangan' => [8_500_000, 1_500_000],
            'Supervisor' => [12_000_000, 2_500_000],
            'Manajer Divisi' => [20_000_000, 5_000_000],
        ] as $name => [$base, $allowance]) {
            $positions[$name] = Position::create(['name' => $name, 'base_salary' => $base, 'fixed_allowance' => $allowance]);
        }

        return $positions;
    }

    /**
     * @param array<string, Position> $positions
     * @return array<int, Employee> berindeks nomor urut 1..8
     */
    private function createEmployees(array $positions): array
    {
        $people = [
            [1, 'Ayu Lestari', 'Staf Administrasi', 'TK/0', true, 'Bank Contoh A'],
            [2, 'Bagas Pratama', 'Staf Administrasi', 'K/0', true, 'Bank Contoh A'],
            [3, 'Citra Maharani', 'Staf Keuangan', 'K/1', true, 'Bank Contoh B'],
            [4, 'Dimas Wicaksono', 'Staf Keuangan', 'TK/1', false, 'Bank Contoh A'],
            [5, 'Eka Putri', 'Supervisor', 'K/2', true, 'Bank Contoh B'],
            [6, 'Fajar Nugroho', 'Supervisor', 'K/0', true, 'Bank Contoh A'],
            [7, 'Gita Anggraini', 'Manajer Divisi', 'K/3', true, 'Bank Contoh B'],
            [8, 'Hendra Saputra', 'Manajer Divisi', 'K/1', false, 'Bank Contoh A'],
        ];

        $employees = [];

        foreach ($people as [$no, $name, $position, $ptkp, $hasNpwp, $bank]) {
            $employees[$no] = Employee::create([
                'position_id' => $positions[$position]->id,
                'employee_number' => sprintf('DEMO-%03d', $no),
                'name' => $name,
                'join_date' => now()->startOfMonth()->subMonths(2)->toDateString(), // awal periode demo, supaya tidak ada bulan yang "hilang"
                'ptkp_status' => $ptkp,
                // Angka fiktif yang dihitung saat dijalankan, bukan data orang sungguhan.
                'nik_ktp' => sprintf('3301%012d', 100_000_000_000 + $no),
                'npwp' => $hasNpwp ? sprintf('%015d', 900_000_000_000_000 + $no) : null,
                'bank_name' => $bank,
                'bank_account' => sprintf('99%08d', $no),
                'bank_holder' => $name,
            ]);
        }

        return $employees;
    }

    /** @param array<int, Employee> $employees */
    private function createInputs(int $periodId, Carbon $month, array $employees): void
    {
        $overtime = [
            1 => [[6, 'weekday', 90], [13, 'weekday', 120], [15, 'holiday', 300]],
            2 => [[7, 'weekday', 180]],
            4 => [[14, 'holiday', 480]],
            6 => [[8, 'weekday', 60], [9, 'weekday', 60]],
        ];

        foreach ($overtime as $no => $entries) {
            foreach ($entries as [$day, $type, $minutes]) {
                OvertimeEntry::create([
                    'period_id' => $periodId,
                    'employee_id' => $employees[$no]->id,
                    'work_date' => $month->copy()->day($day)->toDateString(),
                    'day_type' => $type,
                    'minutes' => $minutes,
                ]);
            }
        }

        $variables = [
            2 => ['bonus' => 750_000],
            3 => ['cash_advance' => 500_000],
            5 => ['penalty' => 100_000],
            7 => ['bonus' => 1_000_000, 'cash_advance' => 250_000],
        ];

        foreach ($variables as $no => $values) {
            MonthlyVariable::create($values + ['period_id' => $periodId, 'employee_id' => $employees[$no]->id]);
        }
    }

    private function makeUser(string $name, string $email, string $role, ?int $employeeId = null): User
    {
        $user = new User();
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($this->password),
            'employee_id' => $employeeId,
            'must_change_password' => false,
        ])->save();
        $user->assignRole($role);

        app(AuditLogger::class)->log(null, 'user.created', 'user', $user->id, null, [
            'email' => '***', 'role' => $role, 'employee_id' => $employeeId,
        ]);

        $this->credentials[] = ['role' => $role, 'email' => $email, 'password' => $this->password];

        return $user;
    }

    private function randomPassword(): string
    {
        // Tanpa karakter yang mudah tertukar: I, l, 1, O, 0.
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
        $last = strlen($alphabet) - 1;
        $password = '';

        for ($i = 0; $i < 16; $i++) {
            $password .= $alphabet[random_int(0, $last)];
        }

        return $password;
    }

    private function report(): void
    {
        if ($this->command === null) {
            return;
        }

        $this->command->newLine();
        $this->command->info('Data demo (fiktif) dibuat: 4 jabatan, 8 karyawan, 3 periode payroll (2 Dibayar, 1 Draft).');
        $this->command->table(
            ['Peran', 'Email', 'Kata sandi'],
            array_map(fn ($c) => [$c['role'], $c['email'], $c['password']], $this->credentials),
        );
        $this->command->warn('Kata sandi hanya ditampilkan SEKALI ini dan sama untuk semua akun demo. Catat sekarang.');
    }
}

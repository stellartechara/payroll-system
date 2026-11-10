<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\PayrollPeriod;
use App\Models\Position;
use App\Models\User;
use Database\Seeders\RegulationSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\TerRatesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManagerReturnDraftTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (! is_file(database_path('data/ter_rates.csv'))) {
            $this->markTestSkipped('database/data/ter_rates.csv belum ada.');
        }

        $this->withoutVite();
        $this->seed(RolesSeeder::class);
        $this->seed(RegulationSeeder::class);
        $this->seed(TerRatesSeeder::class);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_manager_dapat_mengembalikan_draf_ke_hr_dengan_catatan(): void
    {
        $hr = $this->user('hr_admin');
        $manager = $this->user('manager');
        $director = $this->user('director');

        $position = Position::create(['name' => 'Staff', 'base_salary' => 10_000_000, 'fixed_allowance' => 0]);
        Employee::create([
            'position_id' => $position->id, 'employee_number' => 'EMP-1', 'name' => 'Budi', 'join_date' => '2025-01-05',
            'ptkp_status' => 'K/0', 'nik_ktp' => '3301000000000001', 'bank_name' => 'BCA', 'bank_account' => '1234567890', 'bank_holder' => 'Budi',
        ]);

        $this->actingAs($hr)->post(route('payroll.store'), ['year' => 2026, 'month' => 1]);
        $period = PayrollPeriod::firstOrFail();

        // Belum dihitung: tidak ada yang bisa dikembalikan.
        $this->actingAs($manager)->get(route('payroll.show', $period))->assertDontSee('Kembalikan ke HR dengan catatan');

        $this->actingAs($hr)->post(route('payroll.calculate', $period));

        $this->actingAs($manager)->get(route('payroll.show', $period))->assertSee('Kembalikan ke HR dengan catatan');
        $this->actingAs($hr)->get(route('payroll.show', $period))->assertDontSee('Kembalikan ke HR dengan catatan');
        $this->actingAs($director)->get(route('payroll.show', $period))->assertDontSee('Kembalikan ke HR dengan catatan');

        $this->actingAs($manager)->post(route('payroll.reject', $period), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($manager)->post(route('payroll.reject', $period), ['reason' => 'Bonus Budi belum diisi'])->assertSessionHas('status');

        $this->actingAs($hr)->get(route('payroll.show', $period))->assertSee('Bonus Budi belum diisi');
    }
}

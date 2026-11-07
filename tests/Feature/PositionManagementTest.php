<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PositionManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(RolesSeeder::class);

        $this->hr = User::factory()->create();
        $this->hr->assignRole('hr_admin');
        $this->actingAs($this->hr);
    }

    public function test_hr_admin_menambah_jabatan_dan_tercatat_di_audit_log(): void
    {
        $this->post(route('positions.store'), [
            'name' => 'Staff', 'base_salary' => 10_000_000, 'fixed_allowance' => 2_000_000,
        ])->assertRedirect(route('positions.index'));

        $position = Position::where('name', 'Staff')->firstOrFail();
        $log = DB::table('audit_logs')->where('action', 'position.created')->first();

        $this->assertSame($this->hr->id, (int) $log->user_id);
        $this->assertSame((string) $position->id, $log->entity_id);
    }

    public function test_perubahan_gaji_pokok_lewat_form_tercatat_nilai_lama_dan_baru(): void
    {
        $position = Position::create(['name' => 'Staff', 'base_salary' => 10_000_000, 'fixed_allowance' => 0]);

        $this->put(route('positions.update', $position), [
            'name' => 'Staff', 'base_salary' => 12_000_000, 'fixed_allowance' => 0,
        ])->assertRedirect(route('positions.index'));

        $log = DB::table('audit_logs')->where('action', 'position.updated')->first();

        $this->assertEquals(10_000_000, json_decode($log->old_value, true)['base_salary']);
        $this->assertEquals(12_000_000, json_decode($log->new_value, true)['base_salary']);
    }

    public function test_validasi_jabatan(): void
    {
        Position::create(['name' => 'Staff', 'base_salary' => 1, 'fixed_allowance' => 0]);

        $this->post(route('positions.store'), ['name' => '', 'base_salary' => 1, 'fixed_allowance' => 0])
            ->assertSessionHasErrors('name');
        $this->post(route('positions.store'), ['name' => 'Staff', 'base_salary' => 1, 'fixed_allowance' => 0])
            ->assertSessionHasErrors('name'); // duplikat
        $this->post(route('positions.store'), ['name' => 'Baru', 'base_salary' => -5, 'fixed_allowance' => 0])
            ->assertSessionHasErrors('base_salary');
        $this->post(route('positions.store'), ['name' => 'Baru', 'base_salary' => 'abc', 'fixed_allowance' => 0])
            ->assertSessionHasErrors('base_salary');

        $this->assertSame(1, Position::count());
    }

    public function test_jabatan_yang_dipakai_karyawan_tidak_dapat_dihapus(): void
    {
        $position = Position::create(['name' => 'Staff', 'base_salary' => 1, 'fixed_allowance' => 0]);
        Employee::create([
            'position_id' => $position->id, 'employee_number' => 'EMP-1', 'name' => 'Budi',
            'join_date' => '2026-01-05', 'ptkp_status' => 'K/0', 'nik_ktp' => '3301012345670001',
            'bank_name' => 'BCA', 'bank_account' => '1234567890', 'bank_holder' => 'Budi',
        ]);

        $this->delete(route('positions.destroy', $position))->assertSessionHas('error');

        $this->assertDatabaseHas('positions', ['id' => $position->id]);
    }

    public function test_jabatan_tanpa_karyawan_dapat_dihapus(): void
    {
        $position = Position::create(['name' => 'Staff', 'base_salary' => 1, 'fixed_allowance' => 0]);

        $this->delete(route('positions.destroy', $position))->assertRedirect(route('positions.index'));

        $this->assertDatabaseMissing('positions', ['id' => $position->id]);
    }

    public function test_peran_selain_hr_admin_ditolak(): void
    {
        foreach (['manager', 'director', 'super_admin', 'employee'] as $role) {
            $user = User::factory()->create();
            $user->assignRole($role);

            $this->actingAs($user)->get(route('positions.index'))->assertForbidden();
            $this->actingAs($user)->post(route('positions.store'), [
                'name' => 'X', 'base_salary' => 1, 'fixed_allowance' => 0,
            ])->assertForbidden();
        }

        $this->assertSame(0, Position::count());
    }
}

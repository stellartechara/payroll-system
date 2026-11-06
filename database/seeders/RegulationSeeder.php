<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RegulationSeeder extends Seeder
{
    public function run(): void
    {
        $from = '2026-01-01';

        // NILAI ILUSTRASI: wajib diverifikasi ke sumber resmi (SRS bab 10).
        // Plafon JP Rp10.547.400 tercantum di surat BPJS TK untuk Maret 2025.
        $parameters = [
            'bpjs.jht_employee_bps' => 200,
            'bpjs.jp_employee_bps' => 100,
            'bpjs.health_employee_bps' => 100,
            'bpjs.jp_wage_cap' => 10_547_400,
            'bpjs.health_wage_cap' => 12_000_000,
            'bpjs.jkk_bps' => 50,
            'bpjs.jkm_bps' => 30,
            'tax.no_tax_id_multiplier_bps' => 12000,
        ];

        foreach ($parameters as $key => $value) {
            DB::table('regulation_parameters')->updateOrInsert(
                ['key' => $key, 'effective_from' => $from],
                ['value' => (string) $value, 'created_at' => now(), 'updated_at' => now()],
            );
        }

        // Pengali lembur PP 35/2021 (verifikasi ke Pasal 31). work_pattern '*' = semua pola.
        $tiers = [
            ['weekday', '*', 1, 60, 150],
            ['weekday', '*', 2, null, 200],
            ['holiday', '6', 1, 420, 200],
            ['holiday', '6', 2, 60, 300],
            ['holiday', '6', 3, null, 400],
            ['holiday', '5', 1, 480, 200],
            ['holiday', '5', 2, 60, 300],
            ['holiday', '5', 3, null, 400],
        ];

        foreach ($tiers as [$day, $pattern, $order, $minutes, $x100]) {
            DB::table('overtime_multipliers')->updateOrInsert(
                ['day_type' => $day, 'work_pattern' => $pattern, 'tier_order' => $order, 'effective_from' => $from],
                ['tier_minutes' => $minutes, 'multiplier_x100' => $x100, 'created_at' => now(), 'updated_at' => now()],
            );
        }
    }
}
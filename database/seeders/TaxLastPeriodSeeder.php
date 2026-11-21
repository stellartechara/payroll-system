<?php

namespace Database\Seeders;

use App\Payroll\RegulationGuard;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Parameter untuk PPh 21 masa pajak terakhir. Hanya mengisi yang belum ada, dan memakai tanggal berlaku
 * paling awal yang masih diizinkan, supaya aman dijalankan pada database yang sudah memiliki periode terkunci.
 * Nilai ini harus dicocokkan dengan ketentuan yang berlaku (UU PPh, PMK 168/2023).
 */
class TaxLastPeriodSeeder extends Seeder
{
    public function run(): void
    {
        $from = app(RegulationGuard::class)->earliestAllowed()->toDateString();
        $now = now();

        $parameters = [
            'tax.ptkp_self' => 54_000_000,
            'tax.ptkp_married_add' => 4_500_000,
            'tax.ptkp_dependent_add' => 4_500_000,
            'tax.job_cost_bps' => 500,
            'tax.job_cost_monthly_cap' => 500_000,
            'tax.job_cost_yearly_cap' => 6_000_000,
        ];

        foreach ($parameters as $key => $value) {
            if (DB::table('regulation_parameters')->where('key', $key)->exists()) {
                continue;
            }

            DB::table('regulation_parameters')->insert([
                'key' => $key, 'value' => (string) $value, 'effective_from' => $from,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        if (! DB::table('tax_brackets')->exists()) {
            foreach ([
                [1, 60_000_000, 500],
                [2, 250_000_000, 1500],
                [3, 500_000_000, 2500],
                [4, 5_000_000_000, 3000],
                [5, null, 3500],
            ] as [$order, $upper, $rate]) {
                DB::table('tax_brackets')->insert([
                    'layer_order' => $order, 'upper_limit' => $upper, 'rate_bps' => $rate,
                    'effective_from' => $from, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }
}

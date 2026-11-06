<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TerRatesSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('data/ter_rates.csv');

        if (! is_file($path)) {
            $this->command?->warn('database/data/ter_rates.csv belum ada: tabel TER tidak diisi. ' .
                'Isi dari lampiran resmi PP 58/2023 (lihat ter_rates.csv.example).');

            return;
        }

        $handle = fopen($path, 'r');
        $header = fgetcsv($handle);
        $count = 0;

        while (($line = fgetcsv($handle)) !== false) {
            if ($line === [null] || count($line) !== count($header)) {
                continue;
            }
            $row = array_combine($header, $line);

            DB::table('ter_rates')->updateOrInsert(
                [
                    'category' => $row['category'],
                    'min_gross' => (int) $row['min_gross'],
                    'effective_from' => $row['effective_from'],
                ],
                [
                    'max_gross' => $row['max_gross'] === '' ? null : (int) $row['max_gross'],
                    'rate_bps' => (int) $row['rate_bps'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
            $count++;
        }

        fclose($handle);
        $this->command?->info("Tabel TER: {$count} baris diimpor.");
    }
}
<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolesSeeder::class);
        $this->call(RegulationSeeder::class);
        $this->call(TerRatesSeeder::class);
        $this->call(TaxLastPeriodSeeder::class);
    }
}
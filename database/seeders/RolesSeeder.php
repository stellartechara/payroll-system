<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class RolesSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['super_admin', 'hr_admin', 'manager', 'director', 'employee'] as $name) {
            Role::findOrCreate($name, 'web');
        }
        $this->call(RolesSeeder::class);
    }
}
<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed system authentication, hierarchical roles, screen/operation permissions,
     * and reference master data.
     */
    public function run(): void
    {
        $this->call([
            PersonnelRecordsMasterSeeder::class,
            SystemAuthSeeder::class,
        ]);
    }
}

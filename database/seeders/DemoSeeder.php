<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $this->call([
                RolSeeder::class,
                PersonalSeeder::class,
                UsuarioSeeder::class,
                CatalogosSeeder::class,
            ]);
        });
    }
}

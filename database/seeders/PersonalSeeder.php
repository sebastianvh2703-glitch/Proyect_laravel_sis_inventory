<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Personal;

class PersonalSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Personal::firstOrCreate(
            ['dni' => '00000000'],
            [
                'apellido' => 'Sistema',
                'nombre' => 'Administrador',
                'email' => 'admin@institucion.edu.pe',
                'pcTerminalCrea' => 'SEEDER',
            ]
        );
    }
}

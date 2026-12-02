<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Personal;
use RuntimeException;

class PersonalSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $coincidencias = Personal::withTrashed()
            ->where('apellido', 'Sistema')
            ->where('nombre', 'Administrador')
            ->get();

        if ($coincidencias->count() > 1) {
            throw new RuntimeException('Hay más de un Personal de sistema; se requiere revisión manual.');
        }

        if ($coincidencias->isNotEmpty()) {
            return;
        }

        Personal::create([
            'apellido' => 'Sistema',
            'nombre' => 'Administrador',
            'email' => 'admin@institucion.edu.pe',
            'pcTerminalCrea' => 'SEEDER',
        ]);
    }
}

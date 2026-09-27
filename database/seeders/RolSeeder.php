<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Rol;

class RolSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $roles = [
            ['nombreRol' => 'Administrador',     'descripcion' => 'Acceso total al sistema'],
            ['nombreRol' => 'Coordinador', 'descripcion' => 'Gestiona bienes e inventarios de su carrera'],
            ['nombreRol' => 'Asistente',  'descripcion' => 'Gestiona bienes e inventarios de su(s) sala(s) asignada(s)'],
            ['nombreRol' => 'Consulta',           'descripcion' => 'Solo lectura, sin permisos de edición'],
        ];

        foreach ($roles as $rol) {
            Rol::firstOrCreate(
                ['nombreRol' => $rol['nombreRol']],
                array_merge($rol, [
                    'pcTerminalCrea' => 'SEEDER',
                ])
            );
        }
    }
}

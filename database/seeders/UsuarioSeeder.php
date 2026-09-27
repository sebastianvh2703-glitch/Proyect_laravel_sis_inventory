<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Personal;
use App\Models\Rol;
use App\Models\Usuario;

class UsuarioSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    { 
        // 1. Registro de Personal para el administrador semilla
        $personal = Personal::firstOrCreate(
            ['dni' => '00000000'],
            [
                'apellido' => 'Sistema',
                'nombre' => 'Administrador',
                'email' => 'admin@institucion.edu.pe',
                'pcTerminalCrea' => 'SEEDER',
            ]
        );

        // 2. Rol Administrador (ya sembrado por RolSeeder)
        $rolAdmin = Rol::where('nombreRol', 'Administrador')->firstOrFail();

        // 3. Usuario administrador semilla
        Usuario::firstOrCreate(
            ['nickname' => 'admin'],
            [
                'password' => 'CAMBIAR_ESTA_CLAVE_123', // se hashea solo por el cast 'password' => 'hashed'
                'idPersonal' => $personal->idPersonal,
                'idRol' => $rolAdmin->idRol,
                'pcTerminalCrea' => 'SEEDER',
            ]
        );
    }
}

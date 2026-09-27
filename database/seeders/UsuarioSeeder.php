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
        $personal = Personal::where('dni', '00000000')->firstOrFail();
        $rolAdmin = Rol::where('nombreRol', 'Administrador')->firstOrFail();

        Usuario::firstOrCreate(
            ['nickname' => 'admin'],
            [
                'password' => 'admin123',
                'idPersonal' => $personal->idPersonal,
                'idRol' => $rolAdmin->idRol,
                'pcTerminalCrea' => 'SEEDER',
            ]
        );
    }
}

<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Personal;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class UsuarioSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $usuarioExistente = Usuario::withTrashed()->where('nickname', 'admin')->first();
        if ($usuarioExistente) {
            $this->command?->warn('La cuenta de demostración ya existe; no se modificó.');

            return;
        }

        if (!$this->command) {
            throw new RuntimeException('Ejecute este seeder mediante Artisan para introducir la contraseña de forma oculta.');
        }

        $password = (string) $this->command->secret('Contraseña para admin de demostración (mínimo 12 caracteres)');
        $confirmacion = (string) $this->command->secret('Repita la contraseña de demostración');
        if (mb_strlen($password) < 12 || !hash_equals($password, $confirmacion)) {
            $this->command->error('La contraseña es demasiado corta o la confirmación no coincide. No se creó la cuenta.');

            throw new RuntimeException('Preparación de la cuenta demo cancelada.');
        }

        $coincidencias = Personal::query()
            ->where('apellido', 'Sistema')
            ->where('nombre', 'Administrador')
            ->get();

        if ($coincidencias->count() !== 1) {
            throw new RuntimeException('Prepare exactamente un Personal de sistema mediante PersonalSeeder antes de crear admin.');
        }

        $personal = $coincidencias->first();
        $rolAdmin = Rol::where('nombreRol', 'Administrador')->firstOrFail();

        Usuario::create([
            'nickname' => 'admin',
            'password' => Hash::make($password),
            'idPersonal' => $personal->idPersonal,
            'idRol' => $rolAdmin->idRol,
            'pcTerminalCrea' => 'SEEDER',
        ]);

        $this->command->info('Cuenta admin de demostración creada; la contraseña no se mostró ni se guardó en texto plano.');
    }
}

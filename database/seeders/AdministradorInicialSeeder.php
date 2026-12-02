<?php

namespace Database\Seeders;

use App\Services\AdministradorInicialService;
use Illuminate\Database\Seeder;
use RuntimeException;

class AdministradorInicialSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local')) {
            return;
        }

        $administradores = app(AdministradorInicialService::class);

        if ($administradores->hayAdministradorActivo()) {
            $this->command?->info('Ya existe un Administrador activo; no se solicitaron datos ni se realizaron cambios.');

            return;
        }

        if ($administradores->hayCuentaAdministrador()) {
            throw new RuntimeException('Existe una cuenta Administrador inactiva o eliminada. Revísela antes de crear otra.');
        }

        if (!$administradores->rolAdministradorActivoDisponible()) {
            throw new RuntimeException('No existe un rol Administrador activo. No se creó ninguna cuenta. Revise el seeder institucional.');
        }

        if (!$this->command || $this->command->option('no-interaction')) {
            $mensaje = 'La creación inicial requiere una sesión Artisan interactiva. Ejecute migrate:fresh --seed desde una terminal.';
            if ($this->command) {
                $this->command->fail($mensaje);
            }
            throw new RuntimeException($mensaje);
        }

        $datos = [
            'nombre' => trim((string) $this->command->ask('Nombre real del Administrador')),
            'apellido' => trim((string) $this->command->ask('Apellido real del Administrador')),
            'dni' => trim((string) $this->command->ask('DNI real (8 dígitos)')),
            'nickname' => trim((string) $this->command->ask('Nombre de usuario (máximo 20 caracteres)')),
        ];
        $errores = $administradores->erroresDatosBasicos($datos);
        if ($errores !== []) {
            foreach ($errores as $error) {
                $this->command->error($error);
            }
            $this->command->fail('No se creó el Administrador inicial debido a datos inválidos.');
        }

        $password = (string) $this->command->secret('Contraseña nueva (mínimo 12 caracteres)');
        $confirmacion = (string) $this->command->secret('Repita la contraseña');
        if ($administradores->erroresContrasena($password, $confirmacion) !== []) {
            $this->command->error('La contraseña no cumple el mínimo o la confirmación no coincide. No se realizaron cambios.');
            $this->command->fail('No se creó el Administrador inicial.');
        }

        if (!$this->command->confirm('¿Crear esta cuenta inicial de Administrador?', false)) {
            $this->command->warn('Operación cancelada. No se realizaron cambios.');
            $this->command->fail('Creación del Administrador inicial cancelada.');
        }

        $administradores->crear(array_merge($datos, [
            'password' => $password,
            'confirmacion' => $confirmacion,
        ]));

        $this->command->info('Cuenta inicial de Administrador creada. La contraseña no se mostró ni se guardó en texto plano.');
    }
}

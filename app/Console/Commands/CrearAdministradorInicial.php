<?php

namespace App\Console\Commands;

use App\Services\AdministradorInicialService;
use Illuminate\Console\Command;
use Throwable;

class CrearAdministradorInicial extends Command
{
    protected $signature = 'inventra:crear-administrador';

    protected $description = 'Crea el primer Administrador solicitando sus datos sin credenciales fijas.';

    public function handle(): int
    {
        $administradores = app(AdministradorInicialService::class);

        if ($administradores->hayCuentaAdministrador()) {
            $this->error('Ya existe una cuenta Administrador. No se realizaron cambios.');

            return self::FAILURE;
        }

        if (!$this->input->isInteractive()) {
            $this->error('Esta operación requiere una terminal interactiva para solicitar los datos y la contraseña de forma segura.');
            $this->line('Ejecute php artisan inventra:crear-administrador desde una terminal interactiva.');

            return self::FAILURE;
        }

        $nombre = trim((string) $this->ask('Nombre real del Administrador'));
        $apellido = trim((string) $this->ask('Apellido real del Administrador'));
        $dni = trim((string) $this->ask('DNI real (8 dígitos)'));
        $nickname = trim((string) $this->ask('Nombre de usuario (máximo 20 caracteres)'));

        $datos = compact('nombre', 'apellido', 'dni', 'nickname');
        $errores = $administradores->erroresDatosBasicos($datos);

        if ($errores !== []) {
            foreach ($errores as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $password = (string) $this->secret('Contraseña nueva (mínimo 12 caracteres)');
        $confirmacion = (string) $this->secret('Repita la contraseña');
        if ($administradores->erroresContrasena($password, $confirmacion) !== []) {
            $this->error('La contraseña no cumple el mínimo o la confirmación no coincide. No se realizaron cambios.');

            return self::FAILURE;
        }

        if (!$this->confirm('¿Crear esta cuenta inicial de Administrador?', false)) {
            $this->warn('Operación cancelada. No se realizaron cambios.');

            return self::SUCCESS;
        }

        try {
            $administradores->crear(array_merge($datos, [
                'password' => $password,
                'confirmacion' => $confirmacion,
            ]));
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (Throwable) {
            $this->error('No se pudo crear la cuenta inicial. No se guardó la contraseña en texto plano; revise el conflicto y vuelva a intentarlo.');

            return self::FAILURE;
        }

        $this->info('Cuenta inicial de Administrador creada. La contraseña no se mostró ni se guardó en texto plano.');

        return self::SUCCESS;
    }
}

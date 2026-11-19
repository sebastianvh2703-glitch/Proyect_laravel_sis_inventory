<?php

namespace App\Console\Commands;

use App\Models\Personal;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Throwable;

class CrearAdministradorInicial extends Command
{
    protected $signature = 'inventra:crear-administrador';

    protected $description = 'Crea el primer Administrador solicitando sus datos sin credenciales fijas.';

    public function handle(): int
    {
        if (DB::table('usuarios')
            ->join('roles', 'usuarios.idRol', '=', 'roles.idRol')
            ->where('roles.nombreRol', 'Administrador')
            ->exists()) {
            $this->error('Ya existe una cuenta Administrador. No se realizaron cambios.');

            return self::FAILURE;
        }

        $nombre = trim((string) $this->ask('Nombre real del Administrador'));
        $apellido = trim((string) $this->ask('Apellido real del Administrador'));
        $dni = trim((string) $this->ask('DNI real (8 dígitos)'));
        $nickname = trim((string) $this->ask('Nombre de usuario (máximo 20 caracteres)'));

        $errores = Validator::make(compact('nombre', 'apellido', 'dni', 'nickname'), [
            'nombre' => ['required', 'string', 'max:60'],
            'apellido' => ['required', 'string', 'max:60'],
            'dni' => ['required', 'regex:/^\d{8}$/'],
            'nickname' => ['required', 'string', 'max:20'],
        ])->errors()->all();

        if ($errores !== []) {
            foreach ($errores as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $password = (string) $this->secret('Contraseña nueva (mínimo 12 caracteres)');
        $confirmacion = (string) $this->secret('Repita la contraseña');
        if (mb_strlen($password) < 12 || !hash_equals($password, $confirmacion)) {
            $this->error('La contraseña no cumple el mínimo o la confirmación no coincide. No se realizaron cambios.');

            return self::FAILURE;
        }

        if (!$this->confirm('¿Crear esta cuenta inicial de Administrador?', false)) {
            $this->warn('Operación cancelada. No se realizaron cambios.');

            return self::SUCCESS;
        }

        try {
            DB::transaction(function () use ($nombre, $apellido, $dni, $nickname, $password): void {
                if (DB::table('usuarios')
                    ->join('roles', 'usuarios.idRol', '=', 'roles.idRol')
                    ->lockForUpdate()
                    ->where('roles.nombreRol', 'Administrador')
                    ->exists()) {
                    throw new RuntimeException('Ya existe una cuenta Administrador.');
                }

                $rol = Rol::query()->where('nombreRol', 'Administrador')->where('st_registro', true)->first();
                if (!$rol) {
                    throw new RuntimeException('No existe un rol Administrador activo. Ejecute primero el seeder institucional.');
                }

                $personales = Personal::withTrashed()->where('dni', $dni)->lockForUpdate()->get();
                if ($personales->count() > 1) {
                    throw new RuntimeException('El DNI aparece más de una vez en Personal.');
                }

                $personal = $personales->first();
                if ($personal) {
                    if ($personal->trashed() || !$personal->st_registro
                        || $personal->nombre !== $nombre || $personal->apellido !== $apellido) {
                        throw new RuntimeException('El Personal asociado al DNI no coincide o está inactivo; no se modificó.');
                    }
                    if (Usuario::withTrashed()->where('idPersonal', $personal->idPersonal)->exists()) {
                        throw new RuntimeException('Ese Personal ya está vinculado a una cuenta; no se modificó.');
                    }
                } else {
                    $personal = Personal::create([
                        'nombre' => $nombre,
                        'apellido' => $apellido,
                        'dni' => $dni,
                        'st_registro' => true,
                        'pcTerminalCrea' => 'CLI-ADMIN-SETUP',
                    ]);
                }

                if (Usuario::withTrashed()->where('nickname', $nickname)->exists()) {
                    throw new RuntimeException('El nombre de usuario ya está ocupado; no se modificó.');
                }

                Usuario::create([
                    'nickname' => $nickname,
                    'password' => Hash::make($password),
                    'idPersonal' => $personal->idPersonal,
                    'idRol' => $rol->idRol,
                    'st_registro' => true,
                    'pcTerminalCrea' => 'CLI-ADMIN-SETUP',
                ]);
            });
        } catch (RuntimeException $e) {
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

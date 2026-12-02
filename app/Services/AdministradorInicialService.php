<?php

namespace App\Services;

use App\Models\Personal;
use App\Models\DocumentoPersonal;
use App\Models\Rol;
use App\Models\TipoDocumento;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class AdministradorInicialService
{
    public function hayCuentaAdministrador(): bool
    {
        return DB::table('usuarios')
            ->join('roles', 'usuarios.idRol', '=', 'roles.idRol')
            ->where('roles.nombreRol', 'Administrador')
            ->exists();
    }

    public function hayAdministradorActivo(): bool
    {
        return DB::table('usuarios')
            ->join('roles', 'usuarios.idRol', '=', 'roles.idRol')
            ->join('personales', 'usuarios.idPersonal', '=', 'personales.idPersonal')
            ->where('roles.nombreRol', 'Administrador')
            ->where('usuarios.st_registro', true)
            ->whereNull('usuarios.deleted_at')
            ->where('roles.st_registro', true)
            ->whereNull('roles.deleted_at')
            ->where('personales.st_registro', true)
            ->whereNull('personales.deleted_at')
            ->exists();
    }

    public function rolAdministradorActivoDisponible(): bool
    {
        return Rol::query()
            ->where('nombreRol', 'Administrador')
            ->where('st_registro', true)
            ->exists();
    }

    public function erroresDatosBasicos(array $datos): array
    {
        return Validator::make($datos, [
            'nombre' => ['required', 'string', 'max:60'],
            'apellido' => ['required', 'string', 'max:60'],
            'dni' => ['required', 'regex:/^\d{8}$/'],
            'nickname' => ['required', 'string', 'max:20'],
        ])->errors()->all();
    }

    public function erroresContrasena(string $password, string $confirmacion): array
    {
        $errores = [];

        if (mb_strlen($password) < 12) {
            $errores[] = 'La contraseña debe tener al menos 12 caracteres.';
        }

        if (!hash_equals($password, $confirmacion)) {
            $errores[] = 'La confirmación de contraseña no coincide.';
        }

        return $errores;
    }

    public function crear(array $datos): Usuario
    {
        $errores = array_merge(
            $this->erroresDatosBasicos($datos),
            $this->erroresContrasena((string) ($datos['password'] ?? ''), (string) ($datos['confirmacion'] ?? ''))
        );

        if ($errores !== []) {
            throw new RuntimeException(implode(' ', $errores));
        }

        return DB::transaction(function () use ($datos): Usuario {
            // Esta fila estable serializa la provisión del primer Administrador.
            $rol = Rol::query()
                ->where('nombreRol', 'Administrador')
                ->where('st_registro', true)
                ->lockForUpdate()
                ->first();

            if (!$rol) {
                throw new RuntimeException('No existe un rol Administrador activo. Ejecute primero el seeder institucional.');
            }

            if ($this->hayCuentaAdministrador()) {
                throw new RuntimeException('Ya existe una cuenta Administrador. No se realizaron cambios.');
            }

            $tipoDni = TipoDocumento::query()->where('codigo', 'DNI')->where('st_registro', true)->first();
            if (!$tipoDni) {
                throw new RuntimeException('No existe el tipo documental DNI activo. Ejecute primero la migración de documentos personales.');
            }

            $idsConEseDni = DocumentoPersonal::query()
                ->where('idTipoDocumento', $tipoDni->idTipoDocumento)
                ->where('numeroDocumento', $datos['dni'])
                ->lockForUpdate()
                ->pluck('idPersonal');

            $personales = Personal::withTrashed()->whereIn('idPersonal', $idsConEseDni)->lockForUpdate()->get();

            if ($personales->count() > 1) {
                throw new RuntimeException('El DNI aparece más de una vez en Personal.');
            }

            $personal = $personales->first();
            if ($personal) {
                if ($personal->trashed() || !$personal->st_registro
                    || $personal->nombre !== $datos['nombre'] || $personal->apellido !== $datos['apellido']) {
                    throw new RuntimeException('El Personal asociado al DNI no coincide o está inactivo; no se modificó.');
                }

                if (Usuario::withTrashed()->where('idPersonal', $personal->idPersonal)->exists()) {
                    throw new RuntimeException('Ese Personal ya está vinculado a una cuenta; no se modificó.');
                }
            } else {
                $personal = Personal::create([
                    'nombre' => $datos['nombre'],
                    'apellido' => $datos['apellido'],
                    'dni' => $datos['dni'],
                    'st_registro' => true,
                    'pcTerminalCrea' => 'CLI-ADMIN-SETUP',
                ]);
            }

            if (Usuario::withTrashed()->where('nickname', $datos['nickname'])->exists()) {
                throw new RuntimeException('El nombre de usuario ya está ocupado; no se modificó.');
            }

            return Usuario::create([
                'nickname' => $datos['nickname'],
                'password' => Hash::make($datos['password']),
                'idPersonal' => $personal->idPersonal,
                'idRol' => $rol->idRol,
                'st_registro' => true,
                'pcTerminalCrea' => 'CLI-ADMIN-SETUP',
            ]);
        });
    }
}

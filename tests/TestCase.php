<?php

namespace Tests;

use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Rol;
use App\Models\Usuario;
use App\Models\Usuario_Programaestudio;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    /**
     * Authenticate a real test user through the application's login endpoint.
     *
     * Session identity fields are populated by UsuarioController::iniciarSesion;
     * only non-identity values supplied by the test are added afterward.
     */
    protected function withAuthenticatedSession(array $session = []): static
    {
        $usuario = isset($session['idUsuario'])
            ? Usuario::with(['personal', 'rol'])->find((int) $session['idUsuario'])
            : null;

        if (!$usuario || !$usuario->st_registro || !$usuario->personal?->st_registro || !$usuario->rol?->st_registro) {
            $nombreRol = $session['nomRol'] ?? $session['rol'] ?? $session['nombreRol'] ?? 'Administrador';
            $rol = Rol::firstOrCreate(
                ['nombreRol' => $nombreRol],
                ['descripcion' => 'Rol para pruebas', 'st_registro' => true]
            );

            if (!$rol->st_registro) {
                $rol->update(['st_registro' => true]);
            }

            $personal = Personal::create([
                'apellido' => 'Pruebas',
                'nombre' => 'Usuario',
                'dni' => (string) random_int(10000000, 99999999),
                'st_registro' => true,
            ]);

            $usuario = Usuario::create([
                'nickname' => Str::lower(Str::random(16)),
                'password' => Str::random(24),
                'idPersonal' => $personal->idPersonal,
                'idRol' => $rol->idRol,
                'st_registro' => true,
            ]);
        }

        $password = Str::random(24);
        $usuario->update(['password' => $password]);

        $this->postJson('/login-usuario', [
            'nickname' => $usuario->nickname,
            'password' => $password,
        ])
            ->assertOk()
            ->assertJsonPath('success', 'exito');

        $session = array_diff_key($session, array_flip([
            'usuario',
            'idRol',
            'rol',
            'nomRol',
            'nombreRol',
            'idUsuario',
            'id_usuario',
            'idPersonal',
        ]));

        if ($session !== []) {
            $this->withSession($session);
        }

        foreach ($session['programas'] ?? [] as $idPrograma) {
            if (Programa_Estudio::whereKey((int) $idPrograma)->exists()) {
                Usuario_Programaestudio::firstOrCreate([
                    'idUsuario' => $usuario->idUsuario,
                    'idProgramaEstudio' => (int) $idPrograma,
                ], ['acceso' => true]);
            }
        }

        return $this;
    }

    protected function createUserForPersonal(Personal $personal, string $nombreRol, array $idsProgramas): Usuario
    {
        $rol = Rol::firstOrCreate(
            ['nombreRol' => $nombreRol],
            ['descripcion' => 'Rol para pruebas', 'st_registro' => true]
        );

        $usuario = Usuario::create([
            'nickname' => Str::lower(Str::random(16)),
            'password' => Str::random(24),
            'idPersonal' => $personal->idPersonal,
            'idRol' => $rol->idRol,
            'st_registro' => true,
        ]);

        foreach ($idsProgramas as $idPrograma) {
            Usuario_Programaestudio::create([
                'idUsuario' => $usuario->idUsuario,
                'idProgramaEstudio' => $idPrograma,
                'acceso' => true,
            ]);
        }

        return $usuario;
    }
}

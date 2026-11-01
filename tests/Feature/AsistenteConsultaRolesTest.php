<?php

namespace Tests\\Feature;

use App\\Models\\Personal;
use App\\Models\\Rol;
use App\\Models\\Usuario;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\Hash;
use Tests\\TestCase;

class AsistenteConsultaRolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_asistente_puede_consultar_roles_desde_catalogos(): void
    {
        $rol = Rol::create(['nombreRol' => 'Asistente de Sala']);
        $personal = Personal::create([
            'apellido' => 'Prueba',
            'nombre' => 'Asistente',
            'dni' => '87654321',
        ]);
        $usuario = Usuario::create([
            'nickname' => 'asistente-lectura',
            'password' => Hash::make('clave-segura'),
            'idPersonal' => $personal->idPersonal,
            'idRol' => $rol->idRol,
        ]);

        $sesion = $this->withSession([
            'usuario' => $usuario->nickname,
            'idUsuario' => $usuario->idUsuario,
            'nomRol' => 'Asistente de Sala',
        ]);

        $sesion->get('/modulo/catalogos')->assertOk();

        $sesion->getJson('/rol/listar')
            ->assertOk()
            ->assertJsonFragment(['nombreRol' => 'Asistente de Sala']);
    }

    public function test_un_asistente_no_puede_modificar_roles(): void
    {
        $rol = Rol::create(['nombreRol' => 'Asistente de Sala']);
        $personal = Personal::create([
            'apellido' => 'Prueba',
            'nombre' => 'Asistente',
            'dni' => '87654322',
        ]);
        $usuario = Usuario::create([
            'nickname' => 'asistente-sin-edicion',
            'password' => Hash::make('clave-segura'),
            'idPersonal' => $personal->idPersonal,
            'idRol' => $rol->idRol,
        ]);

        $this->withSession([
            'usuario' => $usuario->nickname,
            'idUsuario' => $usuario->idUsuario,
            'nomRol' => 'Asistente de Sala',
        ])->postJson('/rol/agregar', [
            'nombreRol' => 'Rol no permitido',
            'descripcion' => 'No debe registrarse',
        ])->assertForbidden();

        $this->assertDatabaseMissing('rols', [
            'nombreRol' => 'Rol no permitido',
        ]);
    }
}

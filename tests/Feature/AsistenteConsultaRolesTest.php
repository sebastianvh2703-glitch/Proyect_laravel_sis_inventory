<?php

namespace Tests\Feature;

use App\Models\Personal;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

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

        $this->assertDatabaseMissing('roles', [
            'nombreRol' => 'Rol no permitido',
        ]);
    }

    public function test_consulta_puede_listar_roles_en_modo_solo_lectura(): void
    {
        $rolConsulta = Rol::create(['nombreRol' => 'Consulta']);
        $personal = Personal::create([
            'apellido' => 'Prueba',
            'nombre' => 'Consulta',
            'dni' => '87654323',
        ]);
        $usuario = Usuario::create([
            'nickname' => 'consulta-roles',
            'password' => Hash::make('clave-segura'),
            'idPersonal' => $personal->idPersonal,
            'idRol' => $rolConsulta->idRol,
        ]);

        $this->withSession([
            'usuario' => $usuario->nickname,
            'idUsuario' => $usuario->idUsuario,
            'nomRol' => 'Consulta',
        ])->getJson('/rol/listar')
            ->assertOk()
            ->assertJsonFragment(['nombreRol' => 'Consulta']);
    }
}

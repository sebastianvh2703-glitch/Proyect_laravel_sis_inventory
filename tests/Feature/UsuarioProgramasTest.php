<?php

namespace Tests\Feature;

use App\Models\Institucion;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Rol;
use App\Models\Usuario;
use App\Models\Usuario_Programaestudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UsuarioProgramasTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_pagina_de_usuarios_carga_el_selector_y_los_programas(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678901',
            'nombre' => 'Institución de prueba',
        ]);

        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa de prueba',
        ]);

        $this->withSession(['usuario' => 'admin'])
            ->get('/modulo/usuarios')
            ->assertOk()
            ->assertSee('id="programasUsuario"', false);

        $this->withSession(['usuario' => 'admin'])
            ->getJson('/programaestudio/listar')
            ->assertOk()
            ->assertJsonPath('listar.0.idProgramaEstudio', $programa->idProgramaEstudio)
            ->assertJsonPath('listar.0.nombre', 'Programa de prueba');
    }

    public function test_se_puede_registrar_un_usuario_con_los_campos_del_formulario(): void
    {
        $rol = Rol::create(['nombreRol' => 'Administrador']);
        $personal = Personal::create([
            'apellido' => 'Prueba',
            'nombre' => 'Usuario',
            'dni' => '12345678',
        ]);

        $this->withSession(['usuario' => 'admin'])
            ->postJson('/usuario/agregar', [
                'nickname' => 'usuario-prueba',
                'password' => 'clave-segura',
                'idPersonal' => $personal->idPersonal,
                'idRol' => $rol->idRol,
            ])
            ->assertOk()
            ->assertJsonPath('men', 'Usuario registrado con éxito.')
            ->assertJsonPath('usuario.nickname', 'usuario-prueba');
    }

    public function test_se_puede_quitar_y_volver_a_asignar_un_programa_a_un_usuario(): void
    {
        $rol = Rol::create(['nombreRol' => 'Administrador']);
        $personal = Personal::create([
            'apellido' => 'Prueba',
            'nombre' => 'Usuario',
            'dni' => '12345678',
        ]);
        $usuario = Usuario::create([
            'nickname' => 'prueba',
            'password' => Hash::make('clave-segura'),
            'idPersonal' => $personal->idPersonal,
            'idRol' => $rol->idRol,
        ]);
        $institucion = Institucion::create([
            'ruc' => '12345678902',
            'nombre' => 'Institución de prueba',
        ]);
        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa de prueba',
        ]);
        $sesion = $this->withSession(['usuario' => 'admin']);

        $sesion->postJson('/usuario-programa/asignar', [
            'id_usuario' => $usuario->idUsuario,
            'programas' => [
                ['id_programa_estudio' => $programa->idProgramaEstudio, 'acceso' => true],
            ],
        ])->assertOk();

        $sesion->postJson('/usuario-programa/asignar', [
            'id_usuario' => $usuario->idUsuario,
            'programas' => [],
        ])->assertOk();

        $this->assertSoftDeleted('usuario_programaestudios', [
            'idUsuario' => $usuario->idUsuario,
            'idProgramaEstudio' => $programa->idProgramaEstudio,
        ]);

        $sesion->postJson('/usuario-programa/asignar', [
            'id_usuario' => $usuario->idUsuario,
            'programas' => [
                ['id_programa_estudio' => $programa->idProgramaEstudio, 'acceso' => true],
            ],
        ])->assertOk();

        $this->assertDatabaseHas('usuario_programaestudios', [
            'idUsuario' => $usuario->idUsuario,
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'acceso' => true,
            'deleted_at' => null,
        ]);
    }
}

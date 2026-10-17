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
            ->assertJsonPath('listar.0.nombre', 'Programa de prueba')
            ->assertJsonPath('listar.0.institucion.nombre', 'Institución de prueba');
    }

    public function test_se_puede_registrar_un_usuario_con_los_campos_del_formulario(): void
    {
        $rol = Rol::create(['nombreRol' => 'Administrador']);
        $personal = Personal::create([
            'apellido' => 'Prueba',
            'nombre' => 'Usuario',
            'dni' => '12345678',
        ]);
        $institucion = Institucion::create([
            'ruc' => '12345678909',
            'nombre' => 'Institución de prueba 2',
        ]);
        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa de prueba 2',
        ]);

        $this->withSession(['usuario' => 'admin'])
            ->postJson('/usuario/agregar', [
                'nickname' => 'usuario-prueba',
                'password' => 'clave-segura',
                'idPersonal' => $personal->idPersonal,
                'idRol' => $rol->idRol,
                'programas' => [$programa->idProgramaEstudio],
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

    public function test_un_coordinador_puede_acceder_a_los_modulos_con_el_rol_real_del_sistema(): void
    {
        $rol = Rol::create(['nombreRol' => 'Coordinador']);
        $personal = Personal::create([
            'apellido' => 'Coordinador',
            'nombre' => 'Area',
            'dni' => '12345680',
        ]);

        Usuario::create([
            'nickname' => 'coordinador-prueba',
            'password' => Hash::make('clave-segura'),
            'idPersonal' => $personal->idPersonal,
            'idRol' => $rol->idRol,
        ]);

        $this->withSession([
            'usuario' => 'coordinador',
            'idUsuario' => 1,
            'nomRol' => 'Coordinador',
            'programas' => [1],
        ])
            ->get('/modulo/usuarios')
            ->assertOk();
    }

    public function test_un_asistente_no_puede_acceder_a_los_modulos_de_programas(): void
    {
        $this->withSession([
            'usuario' => 'asistente',
            'idUsuario' => 1,
            'nomRol' => 'Asistente de Sala',
            'programas' => [1],
        ])
            ->get('/modulo/programas')
            ->assertStatus(403);
    }

    public function test_un_asistente_de_sala_solo_ve_los_programas_que_tiene_asignados(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678903',
            'nombre' => 'Institución de prueba 3',
        ]);

        $programaPermitido = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa permitido',
        ]);

        $programaNoPermitido = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa no permitido',
        ]);

        $rol = Rol::create(['nombreRol' => 'Asistente de Sala']);
        $personal = Personal::create([
            'apellido' => 'Asistente',
            'nombre' => 'Sala',
            'dni' => '12345679',
        ]);
        $usuario = Usuario::create([
            'nickname' => 'asistente-prueba',
            'password' => Hash::make('clave-segura'),
            'idPersonal' => $personal->idPersonal,
            'idRol' => $rol->idRol,
        ]);

        Usuario_Programaestudio::create([
            'idUsuario' => $usuario->idUsuario,
            'idProgramaEstudio' => $programaPermitido->idProgramaEstudio,
            'acceso' => true,
        ]);

        $this->withSession([
            'usuario' => 'asistente',
            'idUsuario' => $usuario->idUsuario,
            'nomRol' => 'Asistente de Sala',
        ])
            ->getJson('/programaestudio/listar')
            ->assertOk()
            ->assertJsonCount(1, 'listar')
            ->assertJsonPath('listar.0.idProgramaEstudio', $programaPermitido->idProgramaEstudio)
            ->assertJsonPath('listar.0.nombre', 'Programa permitido');

        $this->assertDatabaseMissing('usuario_programaestudios', [
            'idUsuario' => $usuario->idUsuario,
            'idProgramaEstudio' => $programaNoPermitido->idProgramaEstudio,
        ]);
    }

    public function test_un_asistente_de_sala_solo_ve_las_salas_permitidas_en_reportes(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678905',
            'nombre' => 'Institución de reportes',
        ]);

        $programaPermitido = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa permitido para reportes',
        ]);

        $programaNoPermitido = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa no permitido para reportes',
        ]);

        \App\Models\Sala::create([
            'idProgramaEstudio' => $programaPermitido->idProgramaEstudio,
            'nombre' => 'Sala permitida',
            'ubicacion' => 'Piso 1',
        ]);

        \App\Models\Sala::create([
            'idProgramaEstudio' => $programaNoPermitido->idProgramaEstudio,
            'nombre' => 'Sala no permitida',
            'ubicacion' => 'Piso 2',
        ]);

        $rol = Rol::create(['nombreRol' => 'Asistente de Sala']);
        $personal = Personal::create([
            'apellido' => 'Asistente',
            'nombre' => 'Reportes',
            'dni' => '12345681',
        ]);
        $usuario = Usuario::create([
            'nickname' => 'asistente-reportes',
            'password' => Hash::make('clave-segura'),
            'idPersonal' => $personal->idPersonal,
            'idRol' => $rol->idRol,
        ]);

        Usuario_Programaestudio::create([
            'idUsuario' => $usuario->idUsuario,
            'idProgramaEstudio' => $programaPermitido->idProgramaEstudio,
            'acceso' => true,
        ]);

        $this->withSession([
            'usuario' => 'asistente',
            'idUsuario' => $usuario->idUsuario,
            'nomRol' => 'Asistente de Sala',
        ])
            ->getJson('/reporte/salas')
            ->assertOk()
            ->assertJsonCount(1, 'listar')
            ->assertJsonPath('listar.0.idProgramaEstudio', $programaPermitido->idProgramaEstudio)
            ->assertJsonPath('listar.0.nombre', 'Sala permitida');
    }

    public function test_un_asistente_no_puede_agregar_detalles_a_un_inventario(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678906',
            'nombre' => 'Institución de detalle',
        ]);

        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa detalle',
        ]);

        $sala = \App\Models\Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => 'Sala detalle',
            'ubicacion' => 'Piso 3',
        ]);

        $coordinador = Personal::create([
            'apellido' => 'Coordinador',
            'nombre' => 'Detalle',
            'dni' => '12345682',
        ]);

        $asistente = Personal::create([
            'apellido' => 'Asistente',
            'nombre' => 'Detalle',
            'dni' => '12345683',
        ]);

        $inventario = \App\Models\Inventario::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idSala' => $sala->idSala,
            'serie' => '2026-I',
            'numero' => '00000001',
            'inventarioDRELM' => false,
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'fechaEntrega' => now()->toDateString(),
            'observacion' => 'Inventario de prueba',
            'st_inventario' => 'ABIERTO',
            'st_registro' => true,
        ]);

        $bien = \App\Models\Bien::create([
            'idSala' => $sala->idSala,
            'idGrupo' => null,
            'idTipo' => \App\Models\Tipo::first()?->idTipo ?? \App\Models\Tipo::create(['nombre' => 'Tipo detalle', 'st_registro' => true])->idTipo,
            'idEstado' => \App\Models\Estado::first()?->idEstado ?? \App\Models\Estado::create(['nombre' => 'Bueno', 'st_registro' => true])->idEstado,
            'idMarca' => null,
            'idModelo' => null,
            'cbi' => 'CBI-DETALLE',
            'descripcion' => 'Bien detalle',
            'serieMedida' => 'S-001',
            'otrasEspecificaciones' => 'Prueba',
            'st_registro' => true,
        ]);

        $rol = Rol::create(['nombreRol' => 'Asistente de Sala']);
        $usuario = Usuario::create([
            'nickname' => 'asistente-detalle',
            'password' => Hash::make('clave-segura'),
            'idPersonal' => $asistente->idPersonal,
            'idRol' => $rol->idRol,
        ]);

        Usuario_Programaestudio::create([
            'idUsuario' => $usuario->idUsuario,
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'acceso' => true,
        ]);

        $this->withSession([
            'usuario' => 'asistente',
            'idUsuario' => $usuario->idUsuario,
            'nomRol' => 'Asistente de Sala',
        ])
            ->postJson('/detalleinventario/agregar', [
                'idInventario' => $inventario->idInventario,
                'idBien' => $bien->idBien,
            ])
            ->assertStatus(403);
    }

    public function test_se_calcula_el_siguiente_correlativo_por_programa_y_sala(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678903',
            'nombre' => 'Institución de prueba 3',
        ]);

        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa correlativo',
        ]);

        $sala = \App\Models\Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => 'Sala correlativo',
            'ubicacion' => 'Piso 1',
        ]);

        $serieEsperada = sprintf('%s-%s', date('Y'), date('n') <= 6 ? 'I' : 'II');

        $this->withSession(['usuario' => 'admin'])
            ->postJson('/inventario/correlativo', [
                'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idSala' => $sala->idSala,
            ])
            ->assertOk()
            ->assertJsonPath('serie', $serieEsperada)
            ->assertJsonPath('numero', '00000001');
    }

    public function test_se_puede_actualizar_un_programa_sin_errores_de_validacion_por_clave_primaria(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678904',
            'nombre' => 'Institución de prueba 4',
        ]);

        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Ingeniería de Sistemas',
        ]);

        $this->withSession(['usuario' => 'admin'])
            ->postJson('/programaestudio/editar', [
                'id' => $programa->idProgramaEstudio,
                'idInstitucion' => $institucion->idInstitucion,
                'nombre' => 'Ingeniería de Sistemas',
            ])
            ->assertOk()
            ->assertJsonPath('men', 'Programa de estudio actualizado con éxito.');

        $this->assertDatabaseHas('programa_estudios', [
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => 'Ingeniería de Sistemas',
        ]);
    }

    public function test_se_puede_crear_un_inventario_con_serie_por_semestre(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678905',
            'nombre' => 'Institución de prueba 5',
        ]);

        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa inventario',
        ]);

        $sala = \App\Models\Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => 'Sala inventario',
            'ubicacion' => 'Piso 2',
        ]);

        $coordinador = \App\Models\Personal::create([
            'apellido' => 'Coordinador',
            'nombre' => 'Inventario',
            'dni' => '10000003',
        ]);

        $asistente = \App\Models\Personal::create([
            'apellido' => 'Asistente',
            'nombre' => 'Inventario',
            'dni' => '10000004',
        ]);

        $this->withSession(['usuario' => 'admin'])
            ->postJson('/inventario/agregar', [
                'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idSala' => $sala->idSala,
                'serie' => sprintf('%s-%s', date('Y'), date('n') <= 6 ? 'I' : 'II'),
                'numero' => '00000001',
                'inventarioDRELM' => false,
                'idCoordinadorArea' => $coordinador->idPersonal,
                'idAsistenteAreaT1' => $asistente->idPersonal,
                'idAsistenteAreaT2' => null,
                'fechaEntrega' => now()->toDateString(),
                'observacion' => 'Inventario de prueba',
                'st_inventario' => 'ABIERTO',
            ])
            ->assertOk()
            ->assertJsonPath('men', 'Inventario registrado con éxito.');

        $this->assertDatabaseHas('inventarios', [
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idSala' => $sala->idSala,
            'serie' => sprintf('%s-%s', date('Y'), date('n') <= 6 ? 'I' : 'II'),
            'numero' => '00000001',
            'st_inventario' => 'ABIERTO',
        ]);
    }

    public function test_se_puede_actualizar_un_tipo_cuando_el_formulario_envia_su_id_real(): void
    {
        $tipo = \App\Models\Tipo::create([
            'nombre' => 'Laptop',
            'st_registro' => true,
        ]);

        $this->withSession(['usuario' => 'admin'])
            ->postJson('/tipo/editar', [
                'idTipo' => $tipo->idTipo,
                'nombre' => 'Laptop Actualizada',
            ])
            ->assertOk()
            ->assertJsonPath('men', 'Tipo actualizado con éxito.');

        $this->assertDatabaseHas('tipos', [
            'idTipo' => $tipo->idTipo,
            'nombre' => 'Laptop Actualizada',
        ]);
    }
}

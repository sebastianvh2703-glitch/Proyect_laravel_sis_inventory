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

    public function test_un_asistente_de_sala_solo_ve_los_inventarios_permitidos_en_reportes(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678906',
            'nombre' => 'Institución de reportes inventarios',
        ]);

        $programaPermitido = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa de reporte permitido',
        ]);

        $programaNoPermitido = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa de reporte no permitido',
        ]);

        $salaPermitida = \App\Models\Sala::create([
            'idProgramaEstudio' => $programaPermitido->idProgramaEstudio,
            'nombre' => 'Sala de reporte permitida',
            'ubicacion' => 'Piso 1',
        ]);

        $salaNoPermitida = \App\Models\Sala::create([
            'idProgramaEstudio' => $programaNoPermitido->idProgramaEstudio,
            'nombre' => 'Sala de reporte no permitida',
            'ubicacion' => 'Piso 2',
        ]);

        $coordinador = Personal::create([
            'apellido' => 'Coordinador',
            'nombre' => 'Reporte',
            'dni' => '12345686',
        ]);

        $asistente = Personal::create([
            'apellido' => 'Asistente',
            'nombre' => 'Reporte',
            'dni' => '12345687',
        ]);

        $rol = Rol::create(['nombreRol' => 'Asistente de Sala']);
        $usuario = Usuario::create([
            'nickname' => 'asistente-reporte',
            'password' => Hash::make('clave-segura'),
            'idPersonal' => $asistente->idPersonal,
            'idRol' => $rol->idRol,
        ]);

        Usuario_Programaestudio::create([
            'idUsuario' => $usuario->idUsuario,
            'idProgramaEstudio' => $programaPermitido->idProgramaEstudio,
            'acceso' => true,
        ]);

        \App\Models\Inventario::create([
            'idProgramaEstudio' => $programaPermitido->idProgramaEstudio,
            'idSala' => $salaPermitida->idSala,
            'serie' => '2026-I',
            'numero' => '00000001',
            'inventarioDRELM' => false,
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'fechaEntrega' => now()->toDateString(),
            'observacion' => 'Inventario visible en reportes',
            'st_inventario' => 'ABIERTO',
            'st_registro' => true,
        ]);

        \App\Models\Inventario::create([
            'idProgramaEstudio' => $programaNoPermitido->idProgramaEstudio,
            'idSala' => $salaNoPermitida->idSala,
            'serie' => '2026-I',
            'numero' => '00000002',
            'inventarioDRELM' => false,
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'fechaEntrega' => now()->toDateString(),
            'observacion' => 'Inventario oculto en reportes',
            'st_inventario' => 'ABIERTO',
            'st_registro' => true,
        ]);

        $this->withSession([
            'usuario' => 'asistente',
            'idUsuario' => $usuario->idUsuario,
            'nomRol' => 'Asistente de Sala',
        ])
            ->getJson('/reporte/inventarios')
            ->assertOk()
            ->assertJsonCount(1, 'listar')
            ->assertJsonPath('listar.0.idProgramaEstudio', $programaPermitido->idProgramaEstudio)
            ->assertJsonPath('listar.0.observacion', 'Inventario visible en reportes');
    }

    public function test_un_reporte_exporta_un_archivo_xlsx_valido_con_datos_del_inventario(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678928',
            'nombre' => 'Institución de exportación',
        ]);

        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa de exportación',
        ]);

        $sala = \App\Models\Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => 'Sala de exportación',
            'ubicacion' => 'Piso 1',
        ]);

        $coordinador = Personal::create([
            'apellido' => 'Coordinador',
            'nombre' => 'Exportación',
            'dni' => '12345691',
        ]);

        $asistente = Personal::create([
            'apellido' => 'Asistente',
            'nombre' => 'Exportación',
            'dni' => '12345692',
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
            'observacion' => 'Inventario exportable',
            'st_inventario' => 'ABIERTO',
            'st_registro' => true,
        ]);

        $response = $this->withSession(['usuario' => 'admin'])
            ->get('/reporte/excel?id_inventario=' . $inventario->idInventario);

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->assertTrue(str_starts_with($response->getContent(), 'PK'));
    }

    public function test_un_reporte_puede_exportar_un_inventario_seleccionado_en_excel(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678928',
            'nombre' => 'Institución de exportación',
        ]);

        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa de exportación',
        ]);

        $sala = \App\Models\Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => 'Sala de exportación',
            'ubicacion' => 'Piso 1',
        ]);

        $coordinador = Personal::create([
            'apellido' => 'Coordinador',
            'nombre' => 'Exportación',
            'dni' => '12345691',
        ]);

        $asistente = Personal::create([
            'apellido' => 'Asistente',
            'nombre' => 'Exportación',
            'dni' => '12345692',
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
            'observacion' => 'Inventario exportable',
            'st_inventario' => 'ABIERTO',
            'st_registro' => true,
        ]);

        $this->withSession(['usuario' => 'admin'])
            ->get('/reporte/excel?id_inventario=' . $inventario->idInventario)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_un_asistente_no_ve_el_boton_de_nuevo_inventario_en_la_pagina(): void
    {
        $this->withSession([
            'usuario' => 'asistente',
            'idUsuario' => 1,
            'nomRol' => 'Asistente de Sala',
            'programas' => [1],
        ])
            ->get('/modulo/inventarios')
            ->assertOk()
            ->assertDontSee('Nuevo inventario');
    }

    public function test_el_formulario_de_inventario_lista_solo_el_personal_del_programa_seleccionado(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678929',
            'nombre' => 'Institución de personal',
        ]);

        $coordinador = Personal::create([
            'apellido' => 'Coordinador',
            'nombre' => 'Programa',
            'dni' => '12345693',
        ]);

        $asistenteT1 = Personal::create([
            'apellido' => 'Asistente',
            'nombre' => 'T1',
            'dni' => '12345694',
        ]);

        $asistenteT2 = Personal::create([
            'apellido' => 'Asistente',
            'nombre' => 'T2',
            'dni' => '12345695',
        ]);

        $otroPersonal = Personal::create([
            'apellido' => 'Fuera',
            'nombre' => 'Programa',
            'dni' => '12345696',
        ]);

        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa de personal',
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistenteT1->idPersonal,
            'idAsistenteAreaT2' => $asistenteT2->idPersonal,
        ]);

        $this->withSession(['usuario' => 'admin'])
            ->getJson('/inventario/personal?id_programa_estudio=' . $programa->idProgramaEstudio)
            ->assertOk()
            ->assertJsonFragment(['idPersonal' => $coordinador->idPersonal])
            ->assertJsonFragment(['idPersonal' => $asistenteT1->idPersonal])
            ->assertJsonFragment(['idPersonal' => $asistenteT2->idPersonal])
            ->assertJsonMissing(['idPersonal' => $otroPersonal->idPersonal]);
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

    public function test_un_asistente_solo_ve_los_inventarios_de_los_programas_que_tiene_asignados(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678907',
            'nombre' => 'Institución de inventarios',
        ]);

        $programaPermitido = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa inventario permitido',
        ]);

        $programaNoPermitido = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa inventario no permitido',
        ]);

        $salaPermitida = \App\Models\Sala::create([
            'idProgramaEstudio' => $programaPermitido->idProgramaEstudio,
            'nombre' => 'Sala permitida',
            'ubicacion' => 'Piso 1',
        ]);

        $salaNoPermitida = \App\Models\Sala::create([
            'idProgramaEstudio' => $programaNoPermitido->idProgramaEstudio,
            'nombre' => 'Sala no permitida',
            'ubicacion' => 'Piso 2',
        ]);

        $coordinador = Personal::create([
            'apellido' => 'Coordinador',
            'nombre' => 'Inventario',
            'dni' => '12345684',
        ]);

        $asistente = Personal::create([
            'apellido' => 'Asistente',
            'nombre' => 'Inventario',
            'dni' => '12345685',
        ]);

        $rol = Rol::create(['nombreRol' => 'Asistente de Sala']);
        $usuario = Usuario::create([
            'nickname' => 'asistente-inventario',
            'password' => Hash::make('clave-segura'),
            'idPersonal' => $asistente->idPersonal,
            'idRol' => $rol->idRol,
        ]);

        Usuario_Programaestudio::create([
            'idUsuario' => $usuario->idUsuario,
            'idProgramaEstudio' => $programaPermitido->idProgramaEstudio,
            'acceso' => true,
        ]);

        \App\Models\Inventario::create([
            'idProgramaEstudio' => $programaPermitido->idProgramaEstudio,
            'idSala' => $salaPermitida->idSala,
            'serie' => '2026-I',
            'numero' => '00000001',
            'inventarioDRELM' => false,
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'fechaEntrega' => now()->toDateString(),
            'observacion' => 'Inventario permitido',
            'st_inventario' => 'ABIERTO',
            'st_registro' => true,
        ]);

        \App\Models\Inventario::create([
            'idProgramaEstudio' => $programaNoPermitido->idProgramaEstudio,
            'idSala' => $salaNoPermitida->idSala,
            'serie' => '2026-I',
            'numero' => '00000002',
            'inventarioDRELM' => false,
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'fechaEntrega' => now()->toDateString(),
            'observacion' => 'Inventario no permitido',
            'st_inventario' => 'ABIERTO',
            'st_registro' => true,
        ]);

        $this->withSession([
            'usuario' => 'asistente',
            'idUsuario' => $usuario->idUsuario,
            'nomRol' => 'Asistente de Sala',
        ])
            ->getJson('/inventario/listar')
            ->assertOk()
            ->assertJsonCount(1, 'listar')
            ->assertJsonPath('listar.0.idProgramaEstudio', $programaPermitido->idProgramaEstudio)
            ->assertJsonPath('listar.0.observacion', 'Inventario permitido');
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

    public function test_un_asistente_no_puede_acceder_a_los_modulos_de_personal_roles_y_modelos(): void
    {
        $this->withSession([
            'usuario' => 'asistente',
            'idUsuario' => 1,
            'nomRol' => 'Asistente de Sala',
            'programas' => [1],
        ])
            ->get('/modulo/personales')
            ->assertStatus(403);

        $this->withSession([
            'usuario' => 'asistente',
            'idUsuario' => 1,
            'nomRol' => 'Asistente de Sala',
            'programas' => [1],
        ])
            ->get('/modulo/roles')
            ->assertStatus(403);

        $this->withSession([
            'usuario' => 'asistente',
            'idUsuario' => 1,
            'nomRol' => 'Asistente de Sala',
            'programas' => [1],
        ])
            ->get('/modulo/modelos')
            ->assertStatus(403);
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

    public function test_un_reporte_puede_exportar_un_solo_inventario_seleccionado(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678999',
            'nombre' => 'Institución reportes',
        ]);

        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa de reportes',
        ]);

        $sala = \App\Models\Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => 'Sala de reportes',
            'ubicacion' => 'Piso 3',
        ]);

        $coordinador = Personal::create([
            'apellido' => 'Responsable',
            'nombre' => 'Coordinador',
            'dni' => '20000001',
        ]);

        $asistente = Personal::create([
            'apellido' => 'Responsable',
            'nombre' => 'Asistente',
            'dni' => '20000002',
        ]);

        $inventarioSeleccionado = \App\Models\Inventario::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idSala' => $sala->idSala,
            'serie' => '2026-I',
            'numero' => '00000001',
            'inventarioDRELM' => false,
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'fechaEntrega' => now()->toDateString(),
            'observacion' => 'inventario-seleccionado',
            'st_inventario' => 'ABIERTO',
            'st_registro' => true,
        ]);

        $inventarioNoSeleccionado = \App\Models\Inventario::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idSala' => $sala->idSala,
            'serie' => '2026-I',
            'numero' => '00000002',
            'inventarioDRELM' => false,
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'fechaEntrega' => now()->toDateString(),
            'observacion' => 'inventario-no-seleccionado',
            'st_inventario' => 'ABIERTO',
            'st_registro' => true,
        ]);

        $response = $this->withSession([
            'usuario' => 'admin',
            'nomRol' => 'Administrador',
            'idUsuario' => 1,
            'programas' => [$programa->idProgramaEstudio],
        ])
            ->get('/reporte/excel?id_inventario=' . $inventarioSeleccionado->idInventario);

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringStartsWith('PK', $response->getContent());

        $zip = new \ZipArchive();
        $tempFile = tempnam(sys_get_temp_dir(), 'excel_');
        file_put_contents($tempFile, $response->getContent());

        $this->assertTrue($zip->open($tempFile) === true, 'El archivo exportado no es un XLSX válido.');

        $sharedStrings = $zip->getFromName('xl/sharedStrings.xml');
        $this->assertNotFalse($sharedStrings, 'No se encontró sharedStrings.xml en el archivo XLSX.');
        $this->assertStringContainsString('inventario-seleccionado', $sharedStrings);
        $this->assertStringNotContainsString('inventario-no-seleccionado', $sharedStrings);

        $zip->close();
        unlink($tempFile);
    }

    public function test_un_asistente_solo_ve_los_grupos_de_los_programas_autorizados(): void
    {
        $institucion = Institucion::create([
            'ruc' => '22222222222',
            'nombre' => 'Institución grupos',
        ]);

        $programaAutorizado = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa autorizado',
        ]);

        $programaNoAutorizado = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa no autorizado',
        ]);

        $salaAutorizada = \App\Models\Sala::create([
            'idProgramaEstudio' => $programaAutorizado->idProgramaEstudio,
            'nombre' => 'Sala autorizada',
            'ubicacion' => 'Piso 1',
        ]);

        $salaNoAutorizada = \App\Models\Sala::create([
            'idProgramaEstudio' => $programaNoAutorizado->idProgramaEstudio,
            'nombre' => 'Sala no autorizada',
            'ubicacion' => 'Piso 2',
        ]);

        $grupoAutorizado = \App\Models\Grupo::create([
            'idSala' => $salaAutorizada->idSala,
            'nombre' => 'Grupo autorizado',
            'observacion' => 'visible',
            'st_registro' => true,
        ]);

        \App\Models\Grupo::create([
            'idSala' => $salaNoAutorizada->idSala,
            'nombre' => 'Grupo no autorizado',
            'observacion' => 'oculto',
            'st_registro' => true,
        ]);

        $response = $this->withSession([
            'usuario' => 'asistente',
            'idUsuario' => 1,
            'nomRol' => 'Asistente de Sala',
            'programas' => [$programaAutorizado->idProgramaEstudio],
        ])->getJson('/grupo/listar');

        $response->assertOk()
            ->assertJsonPath('listar.0.nombre', 'Grupo autorizado');

        $this->assertStringNotContainsString('Grupo no autorizado', json_encode($response->json('listar')));
    }

    public function test_el_detalle_del_grupo_devuelve_los_bienes_con_sus_relaciones(): void
    {
        $institucion = Institucion::create([
            'ruc' => '33333333333',
            'nombre' => 'Institución detalle grupo',
        ]);

        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa detalle grupo',
        ]);

        $sala = \App\Models\Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => 'Sala detalle grupo',
            'ubicacion' => 'Piso 3',
        ]);

        $grupo = \App\Models\Grupo::create([
            'idSala' => $sala->idSala,
            'nombre' => 'Grupo detalle',
            'observacion' => 'Grupo con bienes',
            'st_registro' => true,
        ]);

        $tipo = \App\Models\Tipo::create([
            'nombre' => 'Equipo',
            'st_registro' => true,
        ]);

        $estado = \App\Models\Estado::create([
            'nombre' => 'Bueno',
            'st_registro' => true,
        ]);

        $marca = \App\Models\Marca::create([
            'nombre' => 'Dell',
            'st_registro' => true,
        ]);

        $modelo = \App\Models\Modelo::create([
            'idMarca' => $marca->idMarca,
            'nombre' => 'OptiPlex',
            'st_registro' => true,
        ]);

        \App\Models\Bien::create([
            'idSala' => $sala->idSala,
            'idGrupo' => $grupo->idGrupo,
            'idTipo' => $tipo->idTipo,
            'idEstado' => $estado->idEstado,
            'idMarca' => $marca->idMarca,
            'idModelo' => $modelo->idModelo,
            'cbi' => 'CBI-001',
            'descripcion' => 'Equipo de prueba',
            'serieMedida' => 'ABC-123',
            'otrasEspecificaciones' => 'Especificación',
            'st_registro' => true,
        ]);

        $response = $this->withSession([
            'usuario' => 'asistente',
            'idUsuario' => 1,
            'nomRol' => 'Asistente de Sala',
            'programas' => [$programa->idProgramaEstudio],
        ])->getJson('/grupo/obtener?id_grupo=' . $grupo->idGrupo);

        $response->assertOk()
            ->assertJsonPath('grupo.nombre', 'Grupo detalle')
            ->assertJsonPath('grupo.bienes.0.cbi', 'CBI-001')
            ->assertJsonPath('grupo.bienes.0.descripcion', 'Equipo de prueba')
            ->assertJsonPath('grupo.bienes.0.estado.nombre', 'Bueno')
            ->assertJsonPath('grupo.bienes.0.marca.nombre', 'Dell');
    }

    public function test_un_inventario_no_permite_que_el_asistente_t1_y_t2_sean_la_misma_persona(): void
    {
        $institucion = Institucion::create([
            'ruc' => '33333333333',
            'nombre' => 'Institución asistentes',
        ]);

        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa asistentes',
        ]);

        $sala = \App\Models\Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => 'Sala asistentes',
            'ubicacion' => 'Piso 4',
        ]);

        $coordinador = Personal::create([
            'apellido' => 'Coordinador',
            'nombre' => 'Responsable',
            'dni' => '30000001',
        ]);

        $asistente = Personal::create([
            'apellido' => 'Asistente',
            'nombre' => 'Unico',
            'dni' => '30000002',
        ]);

        $this->withSession([
            'usuario' => 'admin',
            'nomRol' => 'Administrador',
            'idUsuario' => 1,
            'programas' => [$programa->idProgramaEstudio],
        ])
            ->postJson('/inventario/agregar', [
                'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idSala' => $sala->idSala,
                'serie' => '2026-I',
                'numero' => '00000003',
                'inventarioDRELM' => false,
                'idCoordinadorArea' => $coordinador->idPersonal,
                'idAsistenteAreaT1' => $asistente->idPersonal,
                'idAsistenteAreaT2' => $asistente->idPersonal,
                'fechaEntrega' => now()->toDateString(),
                'observacion' => 'mismo asistente',
                'st_inventario' => 'ABIERTO',
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'El asistente T1 y T2 deben ser personas distintas.');
    }

    public function test_un_usuario_de_consulta_tiene_acceso_solo_de_lectura_a_los_modulos_de_catalogo_e_inventario(): void
    {
        $this->withSession([
            'usuario' => 'consulta',
            'idUsuario' => 1,
            'nomRol' => 'Consulta',
            'programas' => [1],
        ])
            ->get('/modulo/catalogos')
            ->assertOk();

        $this->withSession([
            'usuario' => 'consulta',
            'idUsuario' => 1,
            'nomRol' => 'Consulta',
            'programas' => [1],
        ])
            ->get('/modulo/inventarios')
            ->assertOk();

        $this->withSession([
            'usuario' => 'consulta',
            'idUsuario' => 1,
            'nomRol' => 'Consulta',
            'programas' => [1],
        ])
            ->get('/modulo/programas')
            ->assertOk();

        $this->withSession([
            'usuario' => 'consulta',
            'idUsuario' => 1,
            'nomRol' => 'Consulta',
            'programas' => [1],
        ])
            ->postJson('/inventario/agregar', [
                'idProgramaEstudio' => 1,
                'idSala' => 1,
                'serie' => '2026-I',
                'numero' => '00000001',
                'inventarioDRELM' => false,
                'idCoordinadorArea' => 1,
                'idAsistenteAreaT1' => null,
                'idAsistenteAreaT2' => null,
                'fechaEntrega' => now()->toDateString(),
                'observacion' => 'No permitido',
                'st_inventario' => 'ABIERTO',
            ])
            ->assertStatus(403);
    }

    public function test_un_asistente_no_puede_modificar_roles_de_catalogo(): void
    {
        $this->withSession([
            'usuario' => 'asistente',
            'idUsuario' => 1,
            'nomRol' => 'Asistente de Sala',
            'programas' => [1],
        ])
            ->get('/rol/listar')
            ->assertStatus(403);

        $this->withSession([
            'usuario' => 'asistente',
            'idUsuario' => 1,
            'nomRol' => 'Asistente de Sala',
            'programas' => [1],
        ])
            ->postJson('/rol/agregar', [
                'nombreRol' => 'Rol nuevo',
                'descripcion' => 'Intento no autorizado',
            ])
            ->assertStatus(403);
    }
}

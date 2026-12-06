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

        $this->withAuthenticatedSession(['usuario' => 'admin'])
            ->get('/modulo/usuarios')
            ->assertOk()
            ->assertSee('id="permisosUsuarioProgramas"', false)
            ->assertDontSee('id="programasUsuario"', false);

        $this->withAuthenticatedSession(['usuario' => 'admin'])
            ->getJson('/programaestudio/listar')
            ->assertOk()
            ->assertJsonPath('listar.0.idProgramaEstudio', $programa->idProgramaEstudio)
            ->assertJsonPath('listar.0.nombre', 'Programa de prueba')
            ->assertJsonPath('listar.0.institucion.nombre', 'Institución de prueba');
    }

    public function test_administrador_puede_consultar_un_programa_sin_asignacion_y_los_ids_inexistentes_siguen_en_404(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678913',
            'nombre' => 'Institución de consulta por ID',
        ]);
        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa sin asignación individual',
        ]);

        $administrador = $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $administrador->getJson('/programaestudio/obtener?id_programa_estudio=' . $programa->idProgramaEstudio)
            ->assertOk()
            ->assertJsonPath('programa.idProgramaEstudio', $programa->idProgramaEstudio);

        $administrador->getJson('/programaestudio/obtener?id_programa_estudio=999999')
            ->assertNotFound();
    }

    public function test_coordinador_asistente_y_consulta_solo_consultan_programas_con_acceso_habilitado(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678914',
            'nombre' => 'Institución de alcance por ID',
        ]);
        $programaAsignado = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa asignado por ID',
        ]);
        $programaAjeno = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa ajeno por ID',
        ]);

        foreach (['Coordinador de Area', 'Asistente de Sala', 'Consulta'] as $indice => $nombreRol) {
            $personal = Personal::create([
                'apellido' => 'Prueba',
                'nombre' => $nombreRol,
                'dni' => (string) (12345679 + $indice),
            ]);
            $usuario = $this->createUserForPersonal(
                $personal,
                $nombreRol,
                [$programaAsignado->idProgramaEstudio]
            );
            Usuario_Programaestudio::create([
                'idUsuario' => $usuario->idUsuario,
                'idProgramaEstudio' => $programaAjeno->idProgramaEstudio,
                'acceso' => false,
            ]);

            $sesion = $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario]);

            $sesion->getJson('/programaestudio/obtener?id_programa_estudio=' . $programaAsignado->idProgramaEstudio)
                ->assertOk()
                ->assertJsonPath('programa.idProgramaEstudio', $programaAsignado->idProgramaEstudio);

            $sesion->getJson('/programaestudio/obtener?id_programa_estudio=' . $programaAjeno->idProgramaEstudio)
                ->assertForbidden();
        }
    }

    public function test_desactivar_y_reactivar_programa_conserva_los_estados_de_asignacion(): void
    {
        $institucion = Institucion::create(['ruc' => '12345678915', 'nombre' => 'Institución conservación']);
        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa conservación de accesos',
        ]);
        $usuarioActivo = $this->crearUsuarioConAsignacion('Asistente de Sala', $programa->idProgramaEstudio, true, '12345710');
        $usuarioDeshabilitado = $this->crearUsuarioConAsignacion('Consulta', $programa->idProgramaEstudio, false, '12345711');

        $admin = $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $admin->postJson('/programaestudio/eliminar', ['id_programa_estudio' => $programa->idProgramaEstudio])
            ->assertOk();

        $this->assertDatabaseHas('programa_estudios', ['idProgramaEstudio' => $programa->idProgramaEstudio, 'st_registro' => false]);
        $this->assertDatabaseHas('usuario_programaestudios', ['idUsuario' => $usuarioActivo->idUsuario, 'idProgramaEstudio' => $programa->idProgramaEstudio, 'acceso' => true]);
        $this->assertDatabaseHas('usuario_programaestudios', ['idUsuario' => $usuarioDeshabilitado->idUsuario, 'idProgramaEstudio' => $programa->idProgramaEstudio, 'acceso' => false]);

        $admin->postJson('/programaestudio/eliminar', ['id_programa_estudio' => $programa->idProgramaEstudio])
            ->assertOk();

        $this->assertDatabaseHas('programa_estudios', ['idProgramaEstudio' => $programa->idProgramaEstudio, 'st_registro' => true]);
        $this->assertDatabaseHas('usuario_programaestudios', ['idUsuario' => $usuarioActivo->idUsuario, 'idProgramaEstudio' => $programa->idProgramaEstudio, 'acceso' => true]);
        $this->assertDatabaseHas('usuario_programaestudios', ['idUsuario' => $usuarioDeshabilitado->idUsuario, 'idProgramaEstudio' => $programa->idProgramaEstudio, 'acceso' => false]);
    }

    public function test_no_se_puede_desactivar_un_programa_con_inventario_abierto(): void
    {
        $institucion = Institucion::create(['ruc' => '12345678916', 'nombre' => 'Institución inventario abierto']);
        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa con inventario abierto',
        ]);
        $sala = \App\Models\Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => 'Sala inventario abierto',
        ]);
        $coordinador = Personal::create(['apellido' => 'Coord', 'nombre' => 'Inventario', 'dni' => '12345712']);
        $asistente = Personal::create(['apellido' => 'Asist', 'nombre' => 'Inventario', 'dni' => '12345713']);
        \App\Models\Inventario::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idSala' => $sala->idSala,
            'serie' => '2026-I',
            'numero' => '00000991',
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'st_inventario' => 'ABIERTO',
            'st_registro' => true,
        ]);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/programaestudio/eliminar', ['id_programa_estudio' => $programa->idProgramaEstudio])
            ->assertStatus(409)
            ->assertJsonPath('men', 'No se puede desactivar el programa porque tiene inventarios abiertos. Cierra o anula esos inventarios primero.');

        $this->assertDatabaseHas('programa_estudios', ['idProgramaEstudio' => $programa->idProgramaEstudio, 'st_registro' => true]);
    }

    public function test_programa_inactivo_no_aparece_en_selectores_operativos_ni_permite_escrituras_por_id(): void
    {
        $institucion = Institucion::create(['ruc' => '12345678917', 'nombre' => 'Institución programa inactivo']);
        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa inactivo para operaciones',
        ]);
        $admin = $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $admin->postJson('/programaestudio/eliminar', ['id_programa_estudio' => $programa->idProgramaEstudio])->assertOk();

        // Simula registros heredados que aún estén activos dentro de un programa ya suspendido.
        $sala = \App\Models\Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => 'Sala heredada activa',
        ]);
        $admin->getJson('/programaestudio/listar?operativos=1')->assertOk()
            ->assertJsonMissing(['idProgramaEstudio' => $programa->idProgramaEstudio]);
        $admin->getJson('/sala/listar?operativas=1')->assertOk()
            ->assertJsonMissing(['idSala' => $sala->idSala]);

        $admin->postJson('/sala/agregar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => 'Sala manipulada',
        ])->assertStatus(422);
        $admin->postJson('/grupo/agregar', [
            'idSala' => $sala->idSala,
            'nombre' => 'Grupo manipulado',
        ])->assertStatus(422);

        $tipo = \App\Models\Tipo::create(['nombre' => 'Tipo programa inactivo']);
        $estado = \App\Models\Estado::create(['nombre' => 'Estado programa inactivo']);
        $admin->postJson('/bien/agregar', [
            'idSala' => $sala->idSala,
            'idTipo' => $tipo->idTipo,
            'idEstado' => $estado->idEstado,
            'descripcion' => 'Bien manipulado',
        ])->assertOk();
        $this->assertDatabaseHas('bienes', ['idSala' => $sala->idSala, 'descripcion' => 'Bien manipulado']);

        $personal = Personal::create(['apellido' => 'Coord', 'nombre' => 'Inventario', 'dni' => '12345720']);
        $admin->postJson('/inventario/agregar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idSala' => $sala->idSala,
            'serie' => '2026-I',
            'idCoordinadorArea' => $personal->idPersonal,
        ])->assertStatus(422)->assertJsonValidationErrors('idProgramaEstudio');
    }

    public function test_usuarios_asignados_consultan_historial_inactivo_en_solo_lectura_y_los_ajenos_no(): void
    {
        $institucion = Institucion::create(['ruc' => '12345678918', 'nombre' => 'Institución historial inactivo']);
        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa historial inactivo',
            'st_registro' => false,
        ]);
        $sala = \App\Models\Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => 'Sala historial',
        ]);
        $coordinador = Personal::create(['apellido' => 'Coord', 'nombre' => 'Historial', 'dni' => '12345714']);
        $asistente = Personal::create(['apellido' => 'Asist', 'nombre' => 'Historial', 'dni' => '12345715']);
        $inventario = \App\Models\Inventario::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idSala' => $sala->idSala,
            'serie' => '2026-I',
            'numero' => '00000992',
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'st_inventario' => 'CERRADO',
            'st_registro' => true,
        ]);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->getJson('/inventario/obtener?id_inventario=' . $inventario->idInventario)
            ->assertOk()
            ->assertJsonPath('inventario.idProgramaEstudio', $programa->idProgramaEstudio);

        foreach (['Coordinador de Area', 'Asistente de Sala', 'Consulta'] as $indice => $nombreRol) {
            $usuario = $this->crearUsuarioConAsignacion($nombreRol, $programa->idProgramaEstudio, true, (string) (12345716 + $indice));
            $sesion = $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario]);

            $sesion->getJson('/inventario/obtener?id_inventario=' . $inventario->idInventario)
                ->assertOk()
                ->assertJsonPath('inventario.idProgramaEstudio', $programa->idProgramaEstudio);
            $respuestaEdicion = $sesion->postJson('/inventario/estado', [
                'id_inventario' => $inventario->idInventario,
                'st_inventario' => 'ABIERTO',
                'motivo_reapertura' => 'Reapertura histórica de prueba',
            ]);

            if ($nombreRol === 'Consulta') {
                $respuestaEdicion->assertForbidden();
            } else {
                $respuestaEdicion->assertStatus(422);
            }
        }

        $usuarioAjeno = $this->crearUsuarioConAsignacion('Consulta', $programa->idProgramaEstudio, false, '12345719');
        $this->withAuthenticatedSession(['idUsuario' => $usuarioAjeno->idUsuario])
            ->getJson('/inventario/obtener?id_inventario=' . $inventario->idInventario)
            ->assertNotFound();
    }

    private function crearUsuarioConAsignacion(string $nombreRol, int $idPrograma, bool $acceso, string $dni): Usuario
    {
        $personal = Personal::create([
            'apellido' => 'Prueba',
            'nombre' => $nombreRol,
            'dni' => $dni,
        ]);
        $usuario = $this->createUserForPersonal($personal, $nombreRol, []);
        Usuario_Programaestudio::create([
            'idUsuario' => $usuario->idUsuario,
            'idProgramaEstudio' => $idPrograma,
            'acceso' => $acceso,
        ]);

        return $usuario;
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

        $this->withAuthenticatedSession(['usuario' => 'admin'])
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

    public function test_un_coordinador_no_puede_asignar_roles_privilegiados_al_crear_o_editar_usuarios(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678911',
            'nombre' => 'Institución de permisos de usuario',
        ]);
        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa de permisos de usuario',
        ]);
        $rolAdministrador = Rol::create(['nombreRol' => 'Administrador']);
        $rolCoordinador = Rol::create(['nombreRol' => 'Coordinador de Area']);
        $rolAsistente = Rol::create(['nombreRol' => 'Asistente de Sala']);
        $rolConsulta = Rol::create(['nombreRol' => 'Consulta']);

        $personalDestino = Personal::create([
            'apellido' => 'Destino',
            'nombre' => 'Asistente',
            'dni' => '12345673',
        ]);
        $usuarioDestino = Usuario::create([
            'nickname' => 'asistente-editable',
            'password' => Hash::make('clave-segura'),
            'idPersonal' => $personalDestino->idPersonal,
            'idRol' => $rolAsistente->idRol,
            'st_registro' => true,
        ]);
        Usuario_Programaestudio::create([
            'idUsuario' => $usuarioDestino->idUsuario,
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'acceso' => true,
        ]);

        $personalNuevoAdministrador = Personal::create([
            'apellido' => 'Nuevo', 'nombre' => 'Administrador', 'dni' => '12345674',
        ]);
        $personalNuevoCoordinador = Personal::create([
            'apellido' => 'Nuevo', 'nombre' => 'Coordinador', 'dni' => '12345675',
        ]);
        $personalNuevoAsistente = Personal::create([
            'apellido' => 'Nuevo', 'nombre' => 'Asistente', 'dni' => '12345678',
        ]);

        $coordinador = $this->withAuthenticatedSession([
            'nomRol' => 'Coordinador de Area',
            'programas' => [$programa->idProgramaEstudio],
        ]);

        $coordinador->postJson('/usuario/agregar', [
            'nickname' => 'nuevo-administrador',
            'password' => 'clave-segura',
            'idPersonal' => $personalNuevoAdministrador->idPersonal,
            'idRol' => $rolAdministrador->idRol,
            'programas' => [$programa->idProgramaEstudio],
        ])->assertStatus(422)->assertJsonValidationErrors('idRol');

        $coordinador->postJson('/usuario/agregar', [
            'nickname' => 'nuevo-coordinador',
            'password' => 'clave-segura',
            'idPersonal' => $personalNuevoCoordinador->idPersonal,
            'idRol' => $rolCoordinador->idRol,
            'programas' => [$programa->idProgramaEstudio],
        ])->assertStatus(422)->assertJsonValidationErrors('idRol');

        $coordinador->postJson('/usuario/editar', [
            'id' => $usuarioDestino->idUsuario,
            'nickname' => $usuarioDestino->nickname,
            'idPersonal' => $personalDestino->idPersonal,
            'idRol' => $rolAdministrador->idRol,
            'programas' => [$programa->idProgramaEstudio],
        ])->assertStatus(422)->assertJsonValidationErrors('idRol');

        $this->assertDatabaseHas('usuarios', [
            'idUsuario' => $usuarioDestino->idUsuario,
            'idRol' => $rolAsistente->idRol,
        ]);

        $coordinador->postJson('/usuario/agregar', [
            'nickname' => 'nuevo-asistente',
            'password' => 'clave-segura',
            'idPersonal' => $personalNuevoAsistente->idPersonal,
            'idRol' => $rolAsistente->idRol,
            'programas' => [$programa->idProgramaEstudio],
        ])->assertOk();

        $coordinador->postJson('/usuario/editar', [
            'id' => $usuarioDestino->idUsuario,
            'nickname' => $usuarioDestino->nickname,
            'idPersonal' => $personalDestino->idPersonal,
            'idRol' => $rolConsulta->idRol,
            'programas' => [$programa->idProgramaEstudio],
        ])->assertOk();

        $this->assertDatabaseHas('usuarios', [
            'idUsuario' => $usuarioDestino->idUsuario,
            'idRol' => $rolConsulta->idRol,
        ]);
    }

    public function test_un_administrador_puede_asignar_cualquier_rol_al_crear_usuarios(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678912',
            'nombre' => 'Institución de creación administrativa',
        ]);
        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa de creación administrativa',
        ]);
        $rolAdministrador = Rol::create(['nombreRol' => 'Administrador']);
        $rolCoordinador = Rol::create(['nombreRol' => 'Coordinador']);

        foreach ([
            ['nickname' => 'admin-creado', 'nombre' => 'Administrador', 'dni' => '12345676', 'idRol' => $rolAdministrador->idRol],
            ['nickname' => 'coord-creado', 'nombre' => 'Coordinador', 'dni' => '12345677', 'idRol' => $rolCoordinador->idRol],
        ] as $datos) {
            $personal = Personal::create([
                'apellido' => 'Nuevo',
                'nombre' => $datos['nombre'],
                'dni' => $datos['dni'],
            ]);

            $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
                ->postJson('/usuario/agregar', [
                    'nickname' => $datos['nickname'],
                    'password' => 'clave-segura',
                    'idPersonal' => $personal->idPersonal,
                    'idRol' => $datos['idRol'],
                    'programas' => [$programa->idProgramaEstudio],
                ])
                ->assertOk();
        }
    }

    public function test_administrador_puede_cambiar_el_estado_de_cualquier_usuario_y_no_desactivar_al_ultimo_administrador(): void
    {
        $personalAdministrador = Personal::create([
            'apellido' => 'Administrador', 'nombre' => 'Principal', 'dni' => '12345683',
        ]);
        $personalCoordinador = Personal::create([
            'apellido' => 'Coordinador', 'nombre' => 'Destino', 'dni' => '12345684',
        ]);
        $personalAsistente = Personal::create([
            'apellido' => 'Asistente', 'nombre' => 'Destino', 'dni' => '12345685',
        ]);

        $administrador = $this->createUserForPersonal($personalAdministrador, 'Administrador', []);
        $coordinador = $this->createUserForPersonal($personalCoordinador, 'Coordinador', []);
        $asistente = $this->createUserForPersonal($personalAsistente, 'Asistente de Sala', []);
        $sesion = $this->withAuthenticatedSession(['idUsuario' => $administrador->idUsuario]);

        $sesion->postJson('/usuario/eliminar', ['id_usuario' => $coordinador->idUsuario])
            ->assertOk()
            ->assertJsonPath('activo', false);
        $this->assertDatabaseHas('usuarios', [
            'idUsuario' => $coordinador->idUsuario,
            'st_registro' => false,
        ]);

        $sesion->postJson('/usuario/eliminar', ['id_usuario' => $coordinador->idUsuario])
            ->assertOk()
            ->assertJsonPath('activo', true);
        $sesion->postJson('/usuario/eliminar', ['id_usuario' => $asistente->idUsuario])
            ->assertOk()
            ->assertJsonPath('activo', false);

        $sesion->postJson('/usuario/eliminar', ['id_usuario' => $administrador->idUsuario])
            ->assertStatus(422)
            ->assertJsonPath('message', 'No se puede desactivar el último Administrador activo.');

        $this->assertDatabaseHas('usuarios', [
            'idUsuario' => $administrador->idUsuario,
            'st_registro' => true,
        ]);
        $this->assertDatabaseHas('usuarios', [
            'idUsuario' => $asistente->idUsuario,
            'st_registro' => false,
        ]);
    }

    public function test_coordinador_solo_desactiva_asistentes_y_consulta_de_su_ambito(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678994',
            'nombre' => 'Institución para estado de cuentas',
        ]);
        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa para estado de cuentas',
        ]);
        $personalCoordinador = Personal::create([
            'apellido' => 'Coordinador', 'nombre' => 'Actual', 'dni' => '12345686',
        ]);
        $personalOtroCoordinador = Personal::create([
            'apellido' => 'Coordinador', 'nombre' => 'Protegido', 'dni' => '12345687',
        ]);
        $personalAdministrador = Personal::create([
            'apellido' => 'Administrador', 'nombre' => 'Protegido', 'dni' => '12345688',
        ]);
        $personalAsistente = Personal::create([
            'apellido' => 'Asistente', 'nombre' => 'Permitido', 'dni' => '12345689',
        ]);
        $personalConsulta = Personal::create([
            'apellido' => 'Consulta', 'nombre' => 'Permitido', 'dni' => '12345690',
        ]);

        $coordinador = $this->createUserForPersonal($personalCoordinador, 'Coordinador', [$programa->idProgramaEstudio]);
        $otroCoordinador = $this->createUserForPersonal($personalOtroCoordinador, 'Coordinador', []);
        $administrador = $this->createUserForPersonal($personalAdministrador, 'Administrador', []);
        $asistente = $this->createUserForPersonal($personalAsistente, 'Asistente de Sala', [$programa->idProgramaEstudio]);
        $consulta = $this->createUserForPersonal($personalConsulta, 'Consulta', [$programa->idProgramaEstudio]);
        $sesion = $this->withAuthenticatedSession([
            'idUsuario' => $coordinador->idUsuario,
            'programas' => [$programa->idProgramaEstudio],
        ]);

        $sesion->get('/modulo/usuarios')
            ->assertOk()
            ->assertSee('window.usuarioPuedeAsignarRolesPrivilegiados = false;', false);

        foreach ([$asistente, $consulta] as $usuarioPermitido) {
            $sesion->postJson('/usuario/eliminar', ['id_usuario' => $usuarioPermitido->idUsuario])
                ->assertOk();
            $this->assertDatabaseHas('usuarios', [
                'idUsuario' => $usuarioPermitido->idUsuario,
                'st_registro' => false,
            ]);
        }

        foreach ([$coordinador, $administrador, $otroCoordinador] as $usuarioPrivilegiado) {
            $sesion->postJson('/usuario/eliminar', ['id_usuario' => $usuarioPrivilegiado->idUsuario])
                ->assertForbidden();
            $this->assertDatabaseHas('usuarios', [
                'idUsuario' => $usuarioPrivilegiado->idUsuario,
                'st_registro' => true,
            ]);
        }
    }

    public function test_coordinador_solo_lista_y_consulta_usuarios_con_acceso_activo_a_su_programa(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678995',
            'nombre' => 'Institución para alcance de usuarios',
        ]);
        $programaPermitido = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa permitido de usuarios',
        ]);
        $programaAjeno = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa ajeno de usuarios',
        ]);
        $coordinador = $this->createUserForPersonal(Personal::create([
            'apellido' => 'Coordinador', 'nombre' => 'Ámbito', 'dni' => '12345694',
        ]), 'Coordinador', [$programaPermitido->idProgramaEstudio]);
        $asistentePermitido = $this->createUserForPersonal(Personal::create([
            'apellido' => 'Asistente', 'nombre' => 'Permitido', 'dni' => '12345695',
        ]), 'Asistente de Sala', [$programaPermitido->idProgramaEstudio]);
        $asistenteAjeno = $this->createUserForPersonal(Personal::create([
            'apellido' => 'Asistente', 'nombre' => 'Ajeno', 'dni' => '12345696',
        ]), 'Asistente de Sala', [$programaAjeno->idProgramaEstudio]);
        $asistenteMixto = $this->createUserForPersonal(Personal::create([
            'apellido' => 'Asistente', 'nombre' => 'Mixto', 'dni' => '12345697',
        ]), 'Asistente de Sala', [$programaPermitido->idProgramaEstudio, $programaAjeno->idProgramaEstudio]);
        $administrador = $this->createUserForPersonal(Personal::create([
            'apellido' => 'Administrador', 'nombre' => 'Protegido', 'dni' => '12345698',
        ]), 'Administrador', [$programaPermitido->idProgramaEstudio]);
        $otroCoordinador = $this->createUserForPersonal(Personal::create([
            'apellido' => 'Coordinador', 'nombre' => 'Protegido', 'dni' => '12345699',
        ]), 'Coordinador', [$programaPermitido->idProgramaEstudio]);

        $sesion = $this->withAuthenticatedSession([
            'idUsuario' => $coordinador->idUsuario,
            'programas' => [$programaPermitido->idProgramaEstudio],
        ]);

        $sesion->getJson('/usuario/listar')
            ->assertOk()
            ->assertJsonFragment(['nickname' => $asistentePermitido->nickname])
            ->assertJsonFragment(['nickname' => $asistenteMixto->nickname])
            ->assertJsonMissing(['nickname' => $asistenteAjeno->nickname])
            ->assertJsonMissing(['nickname' => $administrador->nickname])
            ->assertJsonMissing(['nickname' => $otroCoordinador->nickname]);

        $sesion->getJson('/usuario/obtener?id_usuario=' . $asistenteAjeno->idUsuario)->assertForbidden();
        $sesion->getJson('/usuario/obtener?id_usuario=' . $administrador->idUsuario)->assertForbidden();
        $sesion->getJson('/usuario/obtener?id_usuario=' . $otroCoordinador->idUsuario)->assertForbidden();

        $sesion->getJson('/usuario/obtener?id_usuario=' . $asistenteMixto->idUsuario)
            ->assertOk()
            ->assertJsonCount(1, 'usuario.usuario_programa_estudios')
            ->assertJsonPath('usuario.usuario_programa_estudios.0.idProgramaEstudio', $programaPermitido->idProgramaEstudio);

        $sesion->getJson('/usuario-programa/listar?id_usuario=' . $asistenteAjeno->idUsuario)->assertForbidden();
        $sesion->getJson('/usuario-programa/listar?id_usuario=' . $asistenteMixto->idUsuario)
            ->assertOk()
            ->assertJsonCount(1, 'usuario.usuario_programa_estudios')
            ->assertJsonPath('usuario.usuario_programa_estudios.0.idProgramaEstudio', $programaPermitido->idProgramaEstudio)
            ->assertJsonCount(1, 'programas');

        $sesion->postJson('/usuario/editar', [
            'id' => $asistenteAjeno->idUsuario,
            'nickname' => $asistenteAjeno->nickname,
            'idPersonal' => $asistenteAjeno->idPersonal,
            'idRol' => $asistenteAjeno->idRol,
            'programas' => [$programaPermitido->idProgramaEstudio],
        ])->assertForbidden();
        $sesion->postJson('/usuario/eliminar', ['id_usuario' => $asistenteAjeno->idUsuario])->assertForbidden();
        $sesion->postJson('/usuario-programa/asignar', [
            'id_usuario' => $asistenteAjeno->idUsuario,
            'programas' => [[
                'id_programa_estudio' => $programaPermitido->idProgramaEstudio,
                'acceso' => true,
            ]],
        ])->assertForbidden();

        $this->assertDatabaseHas('usuarios', [
            'idUsuario' => $asistenteAjeno->idUsuario,
            'st_registro' => true,
            'idPersonal' => $asistenteAjeno->idPersonal,
        ]);
        $this->assertDatabaseMissing('usuario_programaestudios', [
            'idUsuario' => $asistenteAjeno->idUsuario,
            'idProgramaEstudio' => $programaPermitido->idProgramaEstudio,
        ]);
    }

    public function test_asistente_y_consulta_no_pueden_cambiar_el_estado_de_usuarios(): void
    {
        $personalAdministrador = Personal::create([
            'apellido' => 'Administrador', 'nombre' => 'Objetivo', 'dni' => '12345691',
        ]);
        $personalAsistente = Personal::create([
            'apellido' => 'Asistente', 'nombre' => 'Actor', 'dni' => '12345692',
        ]);
        $personalConsulta = Personal::create([
            'apellido' => 'Consulta', 'nombre' => 'Actor', 'dni' => '12345693',
        ]);

        $administrador = $this->createUserForPersonal($personalAdministrador, 'Administrador', []);
        $asistente = $this->createUserForPersonal($personalAsistente, 'Asistente de Sala', []);
        $consulta = $this->createUserForPersonal($personalConsulta, 'Consulta', []);

        foreach ([$asistente, $consulta] as $usuarioActual) {
            $this->withAuthenticatedSession(['idUsuario' => $usuarioActual->idUsuario])
                ->postJson('/usuario/eliminar', ['id_usuario' => $administrador->idUsuario])
                ->assertForbidden();
        }

        $this->assertDatabaseHas('usuarios', [
            'idUsuario' => $administrador->idUsuario,
            'st_registro' => true,
        ]);
    }

    public function test_el_panel_y_el_contador_del_menu_respetan_los_programas_del_asistente(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678913',
            'nombre' => 'Institución del panel',
        ]);
        $programaPermitido = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa del panel permitido',
        ]);
        $programaAjeno = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa del panel ajeno',
        ]);
        $salaPermitida = \App\Models\Sala::create([
            'idProgramaEstudio' => $programaPermitido->idProgramaEstudio,
            'nombre' => 'Sala del panel permitida',
            'ubicacion' => 'Piso 1',
        ]);
        $salaAjena = \App\Models\Sala::create([
            'idProgramaEstudio' => $programaAjeno->idProgramaEstudio,
            'nombre' => 'Sala del panel ajena',
            'ubicacion' => 'Piso 2',
        ]);
        $tipo = \App\Models\Tipo::create(['nombre' => 'Equipo del panel']);
        $estado = \App\Models\Estado::create(['nombre' => 'Bueno del panel']);

        \App\Models\Bien::create([
            'idSala' => $salaPermitida->idSala,
            'idTipo' => $tipo->idTipo,
            'idEstado' => $estado->idEstado,
            'descripcion' => 'Bien del panel permitido',
        ]);
        \App\Models\Bien::create([
            'idSala' => $salaAjena->idSala,
            'idTipo' => $tipo->idTipo,
            'idEstado' => $estado->idEstado,
            'descripcion' => 'Bien del panel ajeno',
        ]);

        $coordinador = Personal::create([
            'apellido' => 'Coordinador', 'nombre' => 'Panel', 'dni' => '12345678',
        ]);
        $asistente = Personal::create([
            'apellido' => 'Asistente', 'nombre' => 'Panel', 'dni' => '12345679',
        ]);

        \App\Models\Inventario::create([
            'idProgramaEstudio' => $programaPermitido->idProgramaEstudio,
            'idSala' => $salaPermitida->idSala,
            'serie' => '2026-II',
            'numero' => '00000001',
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'fechaEntrega' => now()->toDateString(),
            'observacion' => 'Inventario visible en panel',
            'st_inventario' => 'ABIERTO',
            'st_registro' => true,
        ]);
        \App\Models\Inventario::create([
            'idProgramaEstudio' => $programaAjeno->idProgramaEstudio,
            'idSala' => $salaAjena->idSala,
            'serie' => '2026-II',
            'numero' => '00000002',
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'fechaEntrega' => now()->toDateString(),
            'observacion' => 'Inventario ajeno al panel',
            'st_inventario' => 'ABIERTO',
            'st_registro' => true,
        ]);

        $usuario = $this->createUserForPersonal($asistente, 'ASISTENTE DE SALA', [$programaPermitido->idProgramaEstudio]);
        $response = $this->withAuthenticatedSession([
            'idUsuario' => $usuario->idUsuario,
            'programas' => [$programaPermitido->idProgramaEstudio],
        ])->get('/home?id_programa_estudio=' . $programaAjeno->idProgramaEstudio)->assertOk();

        $response->assertSee('Programa del panel permitido')
            ->assertSee('Sala del panel permitida')
            ->assertSee('2026-II-00000001')
            ->assertDontSee('Programa del panel ajeno')
            ->assertDontSee('Sala del panel ajena')
            ->assertDontSee('Inventario ajeno al panel')
            ->assertDontSee('Bien del panel ajeno');

        preg_match_all('/<h3>([^<]*)<\/h3>/', $response->getContent(), $totalesVisibles);
        $this->assertSame(['1', '1', '1', '1'], $totalesVisibles[1]);

        preg_match('/<span class="stat-pill__label">Bienes<\/span>\s*<strong>(.*?)<\/strong>/s', $response->getContent(), $contadorMenu);
        $this->assertSame('1', strip_tags($contadorMenu[1] ?? ''));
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
        $otroPrograma = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Otro programa de prueba',
        ]);
        $sesion = $this->withAuthenticatedSession(['usuario' => 'admin']);

        $sesion->postJson('/usuario-programa/asignar', [
            'id_usuario' => $usuario->idUsuario,
            'programas' => [
                ['id_programa_estudio' => $programa->idProgramaEstudio, 'acceso' => true],
                ['id_programa_estudio' => $otroPrograma->idProgramaEstudio, 'acceso' => true],
            ],
        ])->assertOk();

        $sesion->postJson('/usuario-programa/asignar', [
            'id_usuario' => $usuario->idUsuario,
            'programas' => [],
        ])->assertStatus(422);

        $sesion->postJson('/usuario-programa/asignar', [
            'id_usuario' => $usuario->idUsuario,
            'programas' => [
                ['id_programa_estudio' => $programa->idProgramaEstudio, 'acceso' => false],
                ['id_programa_estudio' => $otroPrograma->idProgramaEstudio, 'acceso' => false],
            ],
        ])->assertStatus(422);

        $this->assertDatabaseHas('usuario_programaestudios', [
            'idUsuario' => $usuario->idUsuario,
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'acceso' => true,
        ]);

        $sesion->postJson('/usuario-programa/asignar', [
            'id_usuario' => $usuario->idUsuario,
            'programas' => [
                ['id_programa_estudio' => $programa->idProgramaEstudio, 'acceso' => true],
            ],
        ])->assertOk();

        $this->assertSoftDeleted('usuario_programaestudios', [
            'idUsuario' => $usuario->idUsuario,
            'idProgramaEstudio' => $otroPrograma->idProgramaEstudio,
        ]);

        $sesion->postJson('/usuario-programa/asignar', [
            'id_usuario' => $usuario->idUsuario,
            'programas' => [
                ['id_programa_estudio' => $programa->idProgramaEstudio, 'acceso' => true],
                ['id_programa_estudio' => $otroPrograma->idProgramaEstudio, 'acceso' => true],
            ],
        ])->assertOk();

        $this->assertDatabaseHas('usuario_programaestudios', [
            'idUsuario' => $usuario->idUsuario,
            'idProgramaEstudio' => $otroPrograma->idProgramaEstudio,
            'acceso' => true,
            'deleted_at' => null,
        ]);
    }

    public function test_rechaza_programas_duplicados_y_preserva_asignaciones_hasta_una_lista_valida(): void
    {
        $rol = Rol::create(['nombreRol' => 'Consulta']);
        $personal = Personal::create([
            'apellido' => 'Prueba',
            'nombre' => 'Asignaciones duplicadas',
            'dni' => '12345682',
        ]);
        $usuario = Usuario::create([
            'nickname' => 'asignaciones-duplicadas',
            'password' => Hash::make('clave-segura'),
            'idPersonal' => $personal->idPersonal,
            'idRol' => $rol->idRol,
        ]);
        $institucion = Institucion::create([
            'ruc' => '12345678915',
            'nombre' => 'Institución para duplicados',
        ]);
        $programaUno = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa duplicado uno',
        ]);
        $programaDos = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa duplicado dos',
        ]);

        foreach ([$programaUno, $programaDos] as $programa) {
            Usuario_Programaestudio::create([
                'idUsuario' => $usuario->idUsuario,
                'idProgramaEstudio' => $programa->idProgramaEstudio,
                'acceso' => true,
            ]);
        }

        $sesion = $this->withAuthenticatedSession(['usuario' => 'admin']);
        $comprobarAsignacionesOriginales = function () use ($usuario, $programaUno, $programaDos): void {
            foreach ([$programaUno, $programaDos] as $programa) {
                $this->assertDatabaseHas('usuario_programaestudios', [
                    'idUsuario' => $usuario->idUsuario,
                    'idProgramaEstudio' => $programa->idProgramaEstudio,
                    'acceso' => true,
                    'deleted_at' => null,
                ]);
            }
        };

        $sesion->postJson('/usuario-programa/asignar', [
            'id_usuario' => $usuario->idUsuario,
            'programas' => [
                ['id_programa_estudio' => $programaUno->idProgramaEstudio, 'acceso' => true],
                ['id_programa_estudio' => $programaUno->idProgramaEstudio, 'acceso' => false],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('programas.1.id_programa_estudio');
        $comprobarAsignacionesOriginales();

        $sesion->postJson('/usuario-programa/asignar', [
            'id_usuario' => $usuario->idUsuario,
            'programas' => [
                ['id_programa_estudio' => $programaUno->idProgramaEstudio, 'acceso' => false],
                ['id_programa_estudio' => $programaUno->idProgramaEstudio, 'acceso' => true],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('programas.1.id_programa_estudio');
        $comprobarAsignacionesOriginales();

        $sesion->postJson('/usuario-programa/asignar', [
            'id_usuario' => $usuario->idUsuario,
            'programas' => [
                ['id_programa_estudio' => $programaUno->idProgramaEstudio, 'acceso' => false],
                ['id_programa_estudio' => $programaDos->idProgramaEstudio, 'acceso' => false],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('programas');
        $comprobarAsignacionesOriginales();

        $sesion->postJson('/usuario-programa/asignar', [
            'id_usuario' => $usuario->idUsuario,
            'programas' => [
                ['id_programa_estudio' => $programaUno->idProgramaEstudio, 'acceso' => true],
                ['id_programa_estudio' => $programaDos->idProgramaEstudio, 'acceso' => false],
            ],
        ])->assertOk();

        $this->assertDatabaseHas('usuario_programaestudios', [
            'idUsuario' => $usuario->idUsuario,
            'idProgramaEstudio' => $programaUno->idProgramaEstudio,
            'acceso' => true,
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('usuario_programaestudios', [
            'idUsuario' => $usuario->idUsuario,
            'idProgramaEstudio' => $programaDos->idProgramaEstudio,
            'acceso' => false,
            'deleted_at' => null,
        ]);
    }

    public function test_un_coordinador_solo_gestiona_asignaciones_de_asistentes_y_consulta(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678914',
            'nombre' => 'Institución para asignaciones',
        ]);
        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa para asignaciones',
        ]);
        $personalAsistente = Personal::create([
            'apellido' => 'Asistente', 'nombre' => 'Asignable', 'dni' => '12345680',
        ]);
        $personalAdministrador = Personal::create([
            'apellido' => 'Administrador', 'nombre' => 'Protegido', 'dni' => '12345681',
        ]);
        $usuarioAsistente = $this->createUserForPersonal(
            $personalAsistente,
            'ASISTENTE DE SALA',
            [$programa->idProgramaEstudio]
        );
        $usuarioAdministrador = $this->createUserForPersonal(
            $personalAdministrador,
            'Administrador',
            [$programa->idProgramaEstudio]
        );

        $coordinador = $this->withAuthenticatedSession([
            'nomRol' => 'Coordinador',
            'programas' => [$programa->idProgramaEstudio],
        ]);

        $coordinador->postJson('/usuario-programa/asignar', [
            'id_usuario' => $usuarioAsistente->idUsuario,
            'programas' => [
                ['id_programa_estudio' => $programa->idProgramaEstudio, 'acceso' => true],
            ],
        ])->assertOk();

        $coordinador->postJson('/usuario-programa/asignar', [
            'id_usuario' => $usuarioAdministrador->idUsuario,
            'programas' => [
                ['id_programa_estudio' => $programa->idProgramaEstudio, 'acceso' => true],
            ],
        ])->assertForbidden();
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

        $this->withAuthenticatedSession([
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
        $this->withAuthenticatedSession([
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

        $this->withAuthenticatedSession([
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

        $salaNoPermitida = \App\Models\Sala::create([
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

        $this->withAuthenticatedSession([
            'usuario' => 'asistente',
            'idUsuario' => $usuario->idUsuario,
            'nomRol' => 'Asistente de Sala',
        ])
            ->getJson('/reporte/salas')
            ->assertOk()
            ->assertJsonCount(1, 'listar')
            ->assertJsonPath('listar.0.idProgramaEstudio', $programaPermitido->idProgramaEstudio)
            ->assertJsonPath('listar.0.nombre', 'Sala permitida');

        $this->withAuthenticatedSession([
            'idUsuario' => $usuario->idUsuario,
            'programas' => [$programaPermitido->idProgramaEstudio],
        ])->getJson('/sala/obtener?id_sala=' . $salaNoPermitida->idSala)->assertNotFound();

        $this->withAuthenticatedSession([
            'idUsuario' => $usuario->idUsuario,
            'programas' => [$programaPermitido->idProgramaEstudio],
        ])->getJson('/reporte/salas?id_programa_estudio=' . $programaNoPermitido->idProgramaEstudio)
            ->assertNotFound();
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

        $inventarioPermitido = \App\Models\Inventario::create([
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

        $inventarioNoPermitido = \App\Models\Inventario::create([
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

        $this->withAuthenticatedSession([
            'usuario' => 'asistente',
            'idUsuario' => $usuario->idUsuario,
            'nomRol' => 'Asistente de Sala',
        ])
            ->getJson('/reporte/inventarios')
            ->assertOk()
            ->assertJsonCount(1, 'listar')
            ->assertJsonPath('listar.0.idProgramaEstudio', $programaPermitido->idProgramaEstudio)
            ->assertJsonPath('listar.0.observacion', 'Inventario visible en reportes');

        $this->withAuthenticatedSession([
            'idUsuario' => $usuario->idUsuario,
            'programas' => [$programaPermitido->idProgramaEstudio],
        ])->getJson('/reporte/inventarios?id_inventario=' . $inventarioNoPermitido->idInventario)
            ->assertOk()
            ->assertJsonCount(0, 'listar');

        $this->withAuthenticatedSession([
            'idUsuario' => $usuario->idUsuario,
            'programas' => [$programaPermitido->idProgramaEstudio],
        ])->get('/reporte/excel?id_inventario=' . $inventarioNoPermitido->idInventario)->assertNotFound();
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

        $response = $this->withAuthenticatedSession(['usuario' => 'admin'])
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

        $this->withAuthenticatedSession(['usuario' => 'admin'])
            ->get('/reporte/excel?id_inventario=' . $inventario->idInventario)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_un_asistente_puede_iniciar_inventarios_pero_solo_en_programas_autorizados(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678910',
            'nombre' => 'Institución para alcance de inventarios',
        ]);

        $programaAutorizado = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa autorizado',
        ]);
        $programaNoAutorizado = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa no autorizado',
        ]);

        $coordinador = Personal::create([
            'apellido' => 'Responsable',
            'nombre' => 'Coordinador',
            'dni' => '12345671',
        ]);
        $asistenteResponsable = Personal::create([
            'apellido' => 'Responsable',
            'nombre' => 'Asistente',
            'dni' => '12345672',
        ]);
        $this->createUserForPersonal($coordinador, 'COORDINADOR', [$programaNoAutorizado->idProgramaEstudio]);
        $this->createUserForPersonal($asistenteResponsable, 'ASISTENTE DE SALA', [$programaNoAutorizado->idProgramaEstudio]);

        $salaNoAutorizada = \App\Models\Sala::create([
            'idProgramaEstudio' => $programaNoAutorizado->idProgramaEstudio,
            'nombre' => 'Sala no autorizada',
            'ubicacion' => 'Piso 1',
        ]);

        $this->withAuthenticatedSession([
            'nomRol' => 'Asistente de Sala',
            'programas' => [$programaAutorizado->idProgramaEstudio],
        ])
            ->get('/modulo/inventarios')
            ->assertOk()
            ->assertSee('Nuevo inventario');

        $this->withAuthenticatedSession([
            'nomRol' => 'Asistente de Sala',
            'programas' => [$programaAutorizado->idProgramaEstudio],
        ])
            ->postJson('/inventario/agregar', [
                'idProgramaEstudio' => $programaNoAutorizado->idProgramaEstudio,
                'idSala' => $salaNoAutorizada->idSala,
                'serie' => sprintf('%s-%s', now()->format('Y'), now()->month <= 6 ? 'I' : 'II'),
                'idCoordinadorArea' => $coordinador->idPersonal,
                'idAsistenteAreaT1' => $asistenteResponsable->idPersonal,
                'st_inventario' => 'ABIERTO',
            ])
            ->assertForbidden();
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

        $this->createUserForPersonal($coordinador, 'Coordinador', [$programa->idProgramaEstudio]);
        $this->createUserForPersonal($asistenteT1, 'Asistente de Sala', [$programa->idProgramaEstudio]);
        $this->createUserForPersonal($asistenteT2, 'Asistente de Sala', [$programa->idProgramaEstudio]);

        $this->withAuthenticatedSession(['usuario' => 'admin'])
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

        $this->withAuthenticatedSession([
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

        $inventarioPermitido = \App\Models\Inventario::create([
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

        $inventarioNoPermitido = \App\Models\Inventario::create([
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

        $this->withAuthenticatedSession([
            'usuario' => 'asistente',
            'idUsuario' => $usuario->idUsuario,
            'nomRol' => 'Asistente de Sala',
        ])
            ->getJson('/inventario/listar')
            ->assertOk()
            ->assertJsonCount(1, 'listar')
            ->assertJsonPath('listar.0.idProgramaEstudio', $programaPermitido->idProgramaEstudio)
            ->assertJsonPath('listar.0.observacion', 'Inventario permitido');

        $this->withAuthenticatedSession([
            'idUsuario' => $usuario->idUsuario,
            'programas' => [$programaPermitido->idProgramaEstudio],
        ])->getJson('/inventario/obtener?idInventario=' . $inventarioNoPermitido->idInventario)->assertNotFound();

        $this->withAuthenticatedSession([
            'idUsuario' => $usuario->idUsuario,
            'programas' => [$programaPermitido->idProgramaEstudio],
        ])->getJson('/reporte/inventarios?id_inventario=' . $inventarioNoPermitido->idInventario)
            ->assertOk()
            ->assertJsonCount(0, 'listar');

        $this->withAuthenticatedSession([
            'idUsuario' => $usuario->idUsuario,
            'programas' => [$programaPermitido->idProgramaEstudio],
        ])->get('/reporte/excel?id_inventario=' . $inventarioNoPermitido->idInventario)->assertNotFound();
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

        $this->withAuthenticatedSession(['usuario' => 'admin'])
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

        $this->withAuthenticatedSession(['usuario' => 'admin'])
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

        $this->createUserForPersonal($coordinador, 'COORDINADOR', [$programa->idProgramaEstudio]);
        $this->createUserForPersonal($asistente, 'ASISTENTE DE SALA', [$programa->idProgramaEstudio]);

        $this->assertDatabaseHas('usuarios', ['idPersonal' => $coordinador->idPersonal, 'st_registro' => true]);
        $this->assertDatabaseHas('usuario_programaestudios', ['idProgramaEstudio' => $programa->idProgramaEstudio, 'acceso' => true]);

        $this->withAuthenticatedSession(['usuario' => 'admin'])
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
        $this->withAuthenticatedSession([
            'usuario' => 'asistente',
            'idUsuario' => 1,
            'nomRol' => 'Asistente de Sala',
            'programas' => [1],
        ])
            ->get('/modulo/personales')
            ->assertOk()
            ->assertDontSee('Nuevo personal');

        $this->withAuthenticatedSession([
            'usuario' => 'asistente',
            'idUsuario' => 1,
            'nomRol' => 'Asistente de Sala',
            'programas' => [1],
        ])
            ->get('/modulo/roles')
            ->assertStatus(403);

        $this->withAuthenticatedSession([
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

        $this->withAuthenticatedSession(['usuario' => 'admin'])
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

        $response = $this->withAuthenticatedSession([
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

        $grupoNoAutorizado = \App\Models\Grupo::create([
            'idSala' => $salaNoAutorizada->idSala,
            'nombre' => 'Grupo no autorizado',
            'observacion' => 'oculto',
            'st_registro' => true,
        ]);

        $tipo = \App\Models\Tipo::create(['nombre' => 'Tipo para prueba IDOR']);
        $estado = \App\Models\Estado::create(['nombre' => 'Estado para prueba IDOR']);
        $bienNoAutorizado = \App\Models\Bien::create([
            'idSala' => $salaNoAutorizada->idSala,
            'idGrupo' => $grupoNoAutorizado->idGrupo,
            'idTipo' => $tipo->idTipo,
            'idEstado' => $estado->idEstado,
            'descripcion' => 'Bien fuera del programa autorizado',
        ]);

        $response = $this->withAuthenticatedSession([
            'usuario' => 'asistente',
            'idUsuario' => 1,
            'nomRol' => 'Asistente de Sala',
            'programas' => [$programaAutorizado->idProgramaEstudio],
        ])->getJson('/grupo/listar');

        $response->assertOk()
            ->assertJsonPath('listar.0.nombre', 'Grupo autorizado');

        $this->assertStringNotContainsString('Grupo no autorizado', json_encode($response->json('listar')));

        $this->withAuthenticatedSession([
            'nomRol' => 'Asistente de Sala',
            'programas' => [$programaAutorizado->idProgramaEstudio],
        ])->getJson('/sala/obtener?id_sala=' . $salaNoAutorizada->idSala)->assertNotFound();

        $this->withAuthenticatedSession([
            'nomRol' => 'Asistente de Sala',
            'programas' => [$programaAutorizado->idProgramaEstudio],
        ])->getJson('/grupo/obtener?id_grupo=' . $grupoNoAutorizado->idGrupo)->assertForbidden();

        $this->withAuthenticatedSession([
            'nomRol' => 'Asistente de Sala',
            'programas' => [$programaAutorizado->idProgramaEstudio],
        ])->getJson('/bien/obtener?id_bien=' . $bienNoAutorizado->idBien)->assertForbidden();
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

        $response = $this->withAuthenticatedSession([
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

        $this->withAuthenticatedSession([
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
        $this->withAuthenticatedSession([
            'usuario' => 'consulta',
            'idUsuario' => 1,
            'nomRol' => 'Consulta',
            'programas' => [1],
        ])
            ->get('/modulo/catalogos')
            ->assertOk();

        $this->withAuthenticatedSession([
            'usuario' => 'consulta',
            'idUsuario' => 1,
            'nomRol' => 'Consulta',
            'programas' => [1],
        ])
            ->get('/modulo/inventarios')
            ->assertOk();

        $this->withAuthenticatedSession([
            'usuario' => 'consulta',
            'idUsuario' => 1,
            'nomRol' => 'Consulta',
            'programas' => [1],
        ])
            ->get('/modulo/programas')
            ->assertOk();

        $this->withAuthenticatedSession([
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
        $this->withAuthenticatedSession([
            'usuario' => 'asistente',
            'idUsuario' => 1,
            'nomRol' => 'Asistente de Sala',
            'programas' => [1],
        ])
            ->get('/rol/listar')
            ->assertOk();

        $this->withAuthenticatedSession([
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

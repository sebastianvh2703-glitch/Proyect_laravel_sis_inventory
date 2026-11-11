<?php

namespace Tests\Feature;

use App\Models\Institucion;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProgramaEstudioResponsablesTest extends TestCase
{
    use RefreshDatabase;

    public function test_se_puede_crear_programa_sin_responsables_y_con_coordinador_valido(): void
    {
        $institucion = $this->crearInstitucion();
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/programaestudio/agregar', $this->datosPrograma($institucion, 'Sin responsables'))
            ->assertOk();

        $coordinador = $this->crearResponsable('Coordinador');
        $respuesta = $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/programaestudio/agregar', $this->datosPrograma($institucion, 'Con coordinador', [
                'idCoordinadorArea' => $coordinador->idPersonal,
            ]));

        $respuesta->assertOk();
        $this->assertDatabaseHas('programa_estudios', [
            'nombre' => 'Con coordinador',
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => null,
            'idAsistenteAreaT2' => null,
        ]);
    }

    public function test_rechaza_coordinadores_inactivos_sin_cuenta_o_con_rol_incorrecto_o_inactivo(): void
    {
        $institucion = $this->crearInstitucion();
        $sinCuenta = $this->crearPersonal();
        $inactivo = $this->crearResponsable('Coordinador', personalActivo: false);
        $cuentaInactiva = $this->crearResponsable('Coordinador', usuarioActivo: false);
        $rolIncorrecto = $this->crearResponsable('Asistente de Sala');
        $rolInactivo = $this->crearResponsable('Coordinador', rolActivo: false);

        foreach ([$sinCuenta, $inactivo, $cuentaInactiva, $rolIncorrecto, $rolInactivo] as $indice => $personal) {
            $nombre = 'Coordinador inválido ' . $indice;
            $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
                ->postJson('/programaestudio/agregar', $this->datosPrograma($institucion, $nombre, [
                    'idCoordinadorArea' => $personal->idPersonal,
                ]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('idCoordinadorArea');
            $this->assertDatabaseMissing('programa_estudios', ['nombre' => $nombre]);
        }
    }

    public function test_valida_asistentes_permite_cualquiera_solo_y_rechaza_duplicados(): void
    {
        $institucion = $this->crearInstitucion();
        $asistente = $this->crearResponsable('Asistente de Sala');
        $otroAsistente = $this->crearResponsable('Asistente de Sala');

        foreach ([
            ['idAsistenteAreaT1' => $asistente->idPersonal],
            ['idAsistenteAreaT2' => $asistente->idPersonal],
            ['idAsistenteAreaT1' => $asistente->idPersonal, 'idAsistenteAreaT2' => null],
            ['idAsistenteAreaT1' => $asistente->idPersonal, 'idAsistenteAreaT2' => $otroAsistente->idPersonal],
        ] as $indice => $asignaciones) {
            $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
                ->postJson('/programaestudio/agregar', $this->datosPrograma($institucion, 'Asistente válido ' . $indice, $asignaciones))
                ->assertOk();
        }

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/programaestudio/agregar', $this->datosPrograma($institucion, 'Asistentes duplicados', [
                'idAsistenteAreaT1' => $asistente->idPersonal,
                'idAsistenteAreaT2' => $asistente->idPersonal,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('idAsistenteAreaT2');
    }

    public function test_rechaza_asistentes_inactivos_sin_cuenta_o_con_rol_incorrecto_o_inactivo(): void
    {
        $institucion = $this->crearInstitucion();
        $sinCuenta = $this->crearPersonal();
        $inactivo = $this->crearResponsable('Asistente de Sala', personalActivo: false);
        $cuentaInactiva = $this->crearResponsable('Asistente de Sala', usuarioActivo: false);
        $rolIncorrecto = $this->crearResponsable('Coordinador');
        $rolInactivo = $this->crearResponsable('Asistente de Sala', rolActivo: false);

        foreach ([$sinCuenta, $inactivo, $cuentaInactiva, $rolIncorrecto, $rolInactivo] as $indice => $personal) {
            $nombre = 'Asistente inválido ' . $indice;
            $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
                ->postJson('/programaestudio/agregar', $this->datosPrograma($institucion, $nombre, [
                    'idAsistenteAreaT1' => $personal->idPersonal,
                ]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('idAsistenteAreaT1');
            $this->assertDatabaseMissing('programa_estudios', ['nombre' => $nombre]);
        }
    }

    public function test_editar_preserva_responsables_historicos_inactivos_y_permite_reemplazos_validos(): void
    {
        $institucion = $this->crearInstitucion();
        $coordinador = $this->crearResponsable('Coordinador', personalActivo: false);
        $asistente = $this->crearResponsable('Asistente de Sala', usuarioActivo: false);
        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa histórico',
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'st_registro' => true,
        ]);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/programaestudio/editar', [
                'id' => $programa->idProgramaEstudio,
                'idInstitucion' => $institucion->idInstitucion,
                'nombre' => 'Programa histórico editado',
            ])
            ->assertOk();

        $this->assertDatabaseHas('programa_estudios', [
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
        ]);

        $nuevoCoordinador = $this->crearResponsable('Coordinador');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/programaestudio/editar', [
                'id' => $programa->idProgramaEstudio,
                'idInstitucion' => $institucion->idInstitucion,
                'nombre' => 'Programa con reemplazo inválido',
                'idCoordinadorArea' => $this->crearPersonal()->idPersonal,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('idCoordinadorArea');

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/programaestudio/editar', [
                'id' => $programa->idProgramaEstudio,
                'idInstitucion' => $institucion->idInstitucion,
                'nombre' => 'Programa con reemplazo válido',
                'idCoordinadorArea' => $nuevoCoordinador->idPersonal,
            ])
            ->assertOk();

        $this->assertDatabaseHas('programa_estudios', [
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idCoordinadorArea' => $nuevoCoordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
        ]);
    }

    public function test_editar_no_bloquea_duplicidad_historica_de_asistentes_si_no_cambia_esos_campos(): void
    {
        $institucion = $this->crearInstitucion();
        $asistente = $this->crearPersonal();
        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa con duplicidad histórica',
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'idAsistenteAreaT2' => $asistente->idPersonal,
            'st_registro' => true,
        ]);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/programaestudio/editar', [
                'id' => $programa->idProgramaEstudio,
                'idInstitucion' => $institucion->idInstitucion,
                'nombre' => 'Programa histórico conservado',
            ])
            ->assertOk();

        $this->assertDatabaseHas('programa_estudios', [
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'idAsistenteAreaT2' => $asistente->idPersonal,
        ]);
    }

    public function test_editar_permite_quitar_responsable_historico_con_null_y_cadena_vacia(): void
    {
        $institucion = $this->crearInstitucion();
        $coordinador = $this->crearResponsable('Coordinador', personalActivo: false);
        $asistente = $this->crearResponsable('Asistente de Sala', usuarioActivo: false);
        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa de responsables opcionales',
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'st_registro' => true,
        ]);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/programaestudio/editar', [
                'id' => $programa->idProgramaEstudio,
                'idInstitucion' => $institucion->idInstitucion,
                'nombre' => 'Responsable quitado con null',
                'idCoordinadorArea' => null,
            ])
            ->assertOk();

        $this->assertDatabaseHas('programa_estudios', [
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idCoordinadorArea' => null,
            'idAsistenteAreaT1' => $asistente->idPersonal,
        ]);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/programaestudio/editar', [
                'id' => $programa->idProgramaEstudio,
                'idInstitucion' => $institucion->idInstitucion,
                'nombre' => 'Responsable quitado con cadena vacia',
                'idAsistenteAreaT1' => '',
            ])
            ->assertOk();

        $this->assertDatabaseHas('programa_estudios', [
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idCoordinadorArea' => null,
            'idAsistenteAreaT1' => null,
        ]);
    }

    public function test_editar_reemplaza_asistente_historico_por_uno_valido_y_rechaza_uno_invalido(): void
    {
        $institucion = $this->crearInstitucion();
        $historico = $this->crearResponsable('Asistente de Sala', personalActivo: false);
        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa con asistente histórico',
            'idAsistenteAreaT1' => $historico->idPersonal,
            'st_registro' => true,
        ]);
        $sinCuenta = $this->crearPersonal();

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/programaestudio/editar', [
                'id' => $programa->idProgramaEstudio,
                'idInstitucion' => $institucion->idInstitucion,
                'nombre' => 'Reemplazo inválido rechazado',
                'idAsistenteAreaT1' => $sinCuenta->idPersonal,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('idAsistenteAreaT1');

        $this->assertDatabaseHas('programa_estudios', [
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idAsistenteAreaT1' => $historico->idPersonal,
        ]);

        $nuevoAsistente = $this->crearResponsable('Asistente de Sala');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/programaestudio/editar', [
                'id' => $programa->idProgramaEstudio,
                'idInstitucion' => $institucion->idInstitucion,
                'nombre' => 'Reemplazo válido guardado',
                'idAsistenteAreaT1' => $nuevoAsistente->idPersonal,
            ])
            ->assertOk();

        $this->assertDatabaseHas('programa_estudios', [
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idAsistenteAreaT1' => $nuevoAsistente->idPersonal,
        ]);
    }

    public function test_no_acepta_una_cuenta_que_pertenece_a_otro_personal(): void
    {
        $institucion = $this->crearInstitucion();
        $personalSeleccionado = $this->crearPersonal();
        $personalConCuenta = $this->crearResponsable('Coordinador');
        $nombre = 'Personal sin cuenta seleccionada';

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/programaestudio/agregar', $this->datosPrograma($institucion, $nombre, [
                'idCoordinadorArea' => $personalSeleccionado->idPersonal,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('idCoordinadorArea');

        $this->assertDatabaseMissing('programa_estudios', ['nombre' => $nombre]);
        $this->assertDatabaseHas('usuarios', ['idPersonal' => $personalConCuenta->idPersonal]);
        $this->assertDatabaseMissing('usuarios', ['idPersonal' => $personalSeleccionado->idPersonal]);
    }

    public function test_consultar_programa_no_expone_relaciones_de_cuenta_de_sus_responsables(): void
    {
        $institucion = $this->crearInstitucion();
        $coordinador = $this->crearResponsable('Coordinador');
        $usuario = $coordinador->usuario;
        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa sin datos internos de cuenta',
            'idCoordinadorArea' => $coordinador->idPersonal,
            'st_registro' => true,
        ]);

        $respuesta = $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->getJson('/programaestudio/obtener?id_programa_estudio=' . $programa->idProgramaEstudio)
            ->assertOk()
            ->assertJsonPath('programa.idCoordinadorArea', $coordinador->idPersonal)
            ->assertJsonPath('programa.coordinador_area.idPersonal', $coordinador->idPersonal)
            ->assertJsonMissingPath('programa.coordinador_area.usuario')
            ->assertJsonMissingPath('programa.coordinador_area.rol');

        $respuesta->assertJsonMissing(['nickname' => $usuario->nickname]);
        $respuesta->assertJsonMissing(['idUsuario' => $usuario->idUsuario]);
    }

    public function test_listado_de_responsables_solo_devuelve_candidatos_elegibles(): void
    {
        $coordinador = $this->crearResponsable('Coordinador');
        $this->crearResponsable('Asistente de Sala');
        $this->crearResponsable('Coordinador', personalActivo: false);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->getJson('/personal/listar?tipo_responsable=coordinador')
            ->assertOk()
            ->assertJsonCount(1, 'listar')
            ->assertJsonPath('listar.0.idPersonal', $coordinador->idPersonal);
    }

    private function crearInstitucion(): Institucion
    {
        return Institucion::create([
            'ruc' => (string) random_int(10000000000, 99999999999),
            'nombre' => 'Institución ' . Str::random(8),
        ]);
    }

    private function crearPersonal(bool $activo = true): Personal
    {
        return Personal::create([
            'apellido' => 'Prueba',
            'nombre' => 'Responsable',
            'dni' => (string) random_int(10000000, 99999999),
            'st_registro' => $activo,
        ]);
    }

    private function crearResponsable(
        string $rolNombre,
        bool $personalActivo = true,
        bool $usuarioActivo = true,
        bool $rolActivo = true
    ): Personal {
        $personal = $this->crearPersonal($personalActivo);
        $rol = Rol::firstOrCreate(['nombreRol' => $rolNombre], ['st_registro' => $rolActivo]);
        $rol->update(['st_registro' => $rolActivo]);
        Usuario::create([
            'nickname' => Str::lower(Str::random(16)),
            'password' => Str::random(24),
            'idPersonal' => $personal->idPersonal,
            'idRol' => $rol->idRol,
            'st_registro' => $usuarioActivo,
        ]);

        return $personal;
    }

    private function datosPrograma(Institucion $institucion, string $nombre, array $responsables = []): array
    {
        return array_merge([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => $nombre,
        ], $responsables);
    }
}

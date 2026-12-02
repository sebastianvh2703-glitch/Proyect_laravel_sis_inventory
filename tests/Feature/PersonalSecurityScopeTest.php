<?php

namespace Tests\Feature;

use App\Models\Institucion;
use App\Models\Inventario;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\TipoDocumento;
use App\Models\Sala;
use App\Models\Usuario_Programaestudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PersonalSecurityScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_coordinador_puede_listar_y_consultar_personal_de_sus_programas_pero_no_editarlo(): void
    {
        $programa = $this->crearPrograma('Programa autorizado');
        $personal = $this->crearPersonal();
        $programa->update(['idCoordinadorArea' => $personal->idPersonal]);
        $usuarioPersonal = $this->createUserForPersonal($personal, 'Asistente de Sala', [
            $programa->idProgramaEstudio,
        ]);
        $this->autenticarCoordinador($programa);

        $this->getJson('/personal/listar')
            ->assertOk()
            ->assertJsonFragment(['idPersonal' => $personal->idPersonal, 'puede_editar' => false, 'puede_desactivar' => false]);

        $this->getJson('/personal/obtener?id_personal=' . $personal->idPersonal)
            ->assertOk()
            ->assertJsonPath('personal.idPersonal', $personal->idPersonal);

        $this->postJson('/personal/editar', $this->datosEdicion($personal, 'Editado por coordinador'))
            ->assertForbidden();

        $this->assertDatabaseHas('personales', [
            'idPersonal' => $personal->idPersonal,
            'nombre' => $personal->nombre,
        ]);

        $this->postJson('/personal/eliminar', ['id_personal' => $personal->idPersonal])
            ->assertForbidden();

        $this->assertDatabaseHas('usuarios', [
            'idUsuario' => $usuarioPersonal->idUsuario,
            'st_registro' => true,
        ]);
    }

    public function test_coordinador_consulta_personal_compartido_pero_no_puede_editarlo(): void
    {
        $autorizado = $this->crearPrograma('Programa autorizado');
        $ajeno = $this->crearPrograma('Programa ajeno');
        $personal = $this->crearPersonal();
        $this->createUserForPersonal($personal, 'Asistente de Sala', [
            $autorizado->idProgramaEstudio,
            $ajeno->idProgramaEstudio,
        ]);
        $this->autenticarCoordinador($autorizado);

        $this->getJson('/personal/listar')
            ->assertOk()
            ->assertJsonFragment(['idPersonal' => $personal->idPersonal, 'puede_editar' => false]);

        $this->getJson('/personal/obtener?id_personal=' . $personal->idPersonal)
            ->assertOk()
            ->assertJsonPath('personal.idPersonal', $personal->idPersonal);

        $this->postJson('/personal/editar', $this->datosEdicion($personal, 'No debe cambiar'))
            ->assertForbidden();

        $this->assertDatabaseMissing('personales', [
            'idPersonal' => $personal->idPersonal,
            'nombre' => 'No debe cambiar',
        ]);
    }

    public function test_inventario_historico_inactivo_y_eliminado_logicamente_mantiene_el_personal_compartido(): void
    {
        $autorizado = $this->crearPrograma('Programa autorizado');
        $ajeno = $this->crearPrograma('Programa ajeno');
        $personal = $this->crearPersonal();
        $otroResponsable = $this->crearPersonal();
        $autorizado->update(['idCoordinadorArea' => $personal->idPersonal]);
        $salaAjena = Sala::create([
            'idProgramaEstudio' => $ajeno->idProgramaEstudio,
            'nombre' => 'Sala histórica',
            'st_registro' => true,
        ]);
        $inventario = Inventario::create([
            'idProgramaEstudio' => $ajeno->idProgramaEstudio,
            'idSala' => $salaAjena->idSala,
            'serie' => '2026-I',
            'numero' => '00000001',
            'idCoordinadorArea' => $personal->idPersonal,
            'idAsistenteAreaT1' => $otroResponsable->idPersonal,
            'st_inventario' => 'CERRADO',
            'st_registro' => false,
        ]);
        $inventario->delete();
        $this->autenticarCoordinador($autorizado);

        $this->getJson('/personal/listar')
            ->assertOk()
            ->assertJsonFragment(['idPersonal' => $personal->idPersonal, 'puede_editar' => false]);
        $this->getJson('/personal/obtener?id_personal=' . $personal->idPersonal)->assertOk();
        $this->postJson('/personal/editar', $this->datosEdicion($personal, 'No debe editarse'))
            ->assertForbidden();
    }

    public function test_programa_inactivo_y_eliminado_logicamente_sigue_limitando_la_edicion(): void
    {
        $autorizado = $this->crearPrograma('Programa autorizado');
        $ajeno = $this->crearPrograma('Programa ajeno');
        $personal = $this->crearPersonal();
        $autorizado->update(['idAsistenteAreaT1' => $personal->idPersonal]);
        $ajeno->update([
            'idCoordinadorArea' => $personal->idPersonal,
            'st_registro' => false,
        ]);
        $ajeno->delete();
        $this->autenticarCoordinador($autorizado);

        $this->getJson('/personal/listar')
            ->assertOk()
            ->assertJsonFragment(['idPersonal' => $personal->idPersonal, 'puede_editar' => false]);
        $this->getJson('/personal/obtener?id_personal=' . $personal->idPersonal)->assertOk();
        $this->postJson('/personal/editar', $this->datosEdicion($personal, 'No debe editarse'))
            ->assertForbidden();
    }

    public function test_asignaciones_inactivas_y_eliminadas_logicamente_siguen_contando_como_vinculos(): void
    {
        $autorizado = $this->crearPrograma('Programa autorizado');
        $ajenoSinAcceso = $this->crearPrograma('Programa ajeno sin acceso');
        $ajenoEliminado = $this->crearPrograma('Programa ajeno eliminado');
        $personal = $this->crearPersonal();
        $usuario = $this->createUserForPersonal($personal, 'Asistente de Sala', [
            $autorizado->idProgramaEstudio,
        ]);
        Usuario_Programaestudio::create([
            'idUsuario' => $usuario->idUsuario,
            'idProgramaEstudio' => $ajenoSinAcceso->idProgramaEstudio,
            'acceso' => false,
        ]);
        $asignacionEliminada = Usuario_Programaestudio::create([
            'idUsuario' => $usuario->idUsuario,
            'idProgramaEstudio' => $ajenoEliminado->idProgramaEstudio,
            'acceso' => true,
        ]);
        $asignacionEliminada->delete();
        $this->autenticarCoordinador($autorizado);

        $this->getJson('/personal/listar')
            ->assertOk()
            ->assertJsonFragment(['idPersonal' => $personal->idPersonal, 'puede_editar' => false]);
        $this->getJson('/personal/obtener?id_personal=' . $personal->idPersonal)->assertOk();
        $this->postJson('/personal/editar', $this->datosEdicion($personal, 'No debe editarse'))
            ->assertForbidden();
    }

    public function test_coordinador_no_puede_consultar_ni_editar_personal_de_programa_ajeno_por_id(): void
    {
        $autorizado = $this->crearPrograma('Programa autorizado');
        $ajeno = $this->crearPrograma('Programa ajeno');
        $personal = $this->crearPersonal();
        $ajeno->update(['idAsistenteAreaT1' => $personal->idPersonal]);
        $this->autenticarCoordinador($autorizado);

        $this->getJson('/personal/listar')
            ->assertOk()
            ->assertJsonMissing(['idPersonal' => $personal->idPersonal]);

        $this->getJson('/personal/obtener?id_personal=' . $personal->idPersonal)
            ->assertNotFound();

        $this->postJson('/personal/editar', $this->datosEdicion($personal, 'Intento ajeno'))
            ->assertForbidden();

        $this->assertDatabaseMissing('personales', [
            'idPersonal' => $personal->idPersonal,
            'nombre' => 'Intento ajeno',
        ]);
    }

    public function test_coordinador_puede_consultar_personal_sin_vinculo_pero_no_editarlo(): void
    {
        $programa = $this->crearPrograma('Programa autorizado');
        $personal = $this->crearPersonal();
        $this->autenticarCoordinador($programa);

        $this->getJson('/personal/listar')
            ->assertOk()
            ->assertJsonFragment(['idPersonal' => $personal->idPersonal, 'puede_editar' => false, 'puede_desactivar' => false]);

        $this->getJson('/personal/obtener?id_personal=' . $personal->idPersonal)
            ->assertOk();

        $this->postJson('/personal/editar', $this->datosEdicion($personal, 'Intento de edicion'))
            ->assertForbidden();
        $this->postJson('/personal/eliminar', ['id_personal' => $personal->idPersonal])
            ->assertForbidden();

        $this->assertDatabaseHas('personales', [
            'idPersonal' => $personal->idPersonal,
            'nombre' => $personal->nombre,
            'st_registro' => true,
        ]);
    }
    public function test_coordinador_no_puede_desactivar_personal_vinculado_a_roles_privilegiados(): void
    {
        $programa = $this->crearPrograma('Programa autorizado');
        $personalAdmin = $this->crearPersonal();
        $personalCoordinador = $this->crearPersonal();
        $programa->update([
            'idCoordinadorArea' => $personalAdmin->idPersonal,
            'idAsistenteAreaT1' => $personalCoordinador->idPersonal,
        ]);
        $usuarioAdmin = $this->createUserForPersonal($personalAdmin, 'Administrador', []);
        $usuarioCoordinador = $this->createUserForPersonal($personalCoordinador, 'Coordinador de Area', [
            $programa->idProgramaEstudio,
        ]);
        $this->autenticarCoordinador($programa);

        foreach ([$personalAdmin, $personalCoordinador] as $personal) {
            $this->postJson('/personal/eliminar', ['id_personal' => $personal->idPersonal])
                ->assertForbidden();

            $this->assertDatabaseHas('personales', [
                'idPersonal' => $personal->idPersonal,
                'st_registro' => true,
            ]);
        }

        $this->assertDatabaseHas('usuarios', ['idUsuario' => $usuarioAdmin->idUsuario, 'st_registro' => true]);
        $this->assertDatabaseHas('usuarios', ['idUsuario' => $usuarioCoordinador->idUsuario, 'st_registro' => true]);
    }

    public function test_coordinador_no_puede_desactivar_por_peticion_directa_personal_de_programa_ajeno(): void
    {
        $autorizado = $this->crearPrograma('Programa autorizado');
        $ajeno = $this->crearPrograma('Programa ajeno');
        $personal = $this->crearPersonal();
        $usuario = $this->createUserForPersonal($personal, 'Asistente de Sala', [$ajeno->idProgramaEstudio]);
        $this->autenticarCoordinador($autorizado);

        $this->postJson('/personal/eliminar', ['id_personal' => $personal->idPersonal])->assertForbidden();

        $this->assertDatabaseHas('personales', ['idPersonal' => $personal->idPersonal, 'st_registro' => true]);
        $this->assertDatabaseHas('usuarios', ['idUsuario' => $usuario->idUsuario, 'st_registro' => true]);
    }

    public function test_coordinador_no_puede_desactivar_por_peticion_directa_personal_compartido(): void
    {
        $autorizado = $this->crearPrograma('Programa autorizado');
        $ajeno = $this->crearPrograma('Programa ajeno');
        $personal = $this->crearPersonal();
        $usuario = $this->createUserForPersonal($personal, 'Asistente de Sala', [
            $autorizado->idProgramaEstudio,
            $ajeno->idProgramaEstudio,
        ]);
        $this->autenticarCoordinador($autorizado);

        $this->postJson('/personal/eliminar', ['id_personal' => $personal->idPersonal])->assertForbidden();

        $this->assertDatabaseHas('personales', ['idPersonal' => $personal->idPersonal, 'st_registro' => true]);
        $this->assertDatabaseHas('usuarios', ['idUsuario' => $usuario->idUsuario, 'st_registro' => true]);
    }

    public function test_administrador_conserva_acceso_global_para_consultar_editar_y_desactivar(): void
    {
        $ajeno = $this->crearPrograma('Programa ajeno');
        $personal = $this->crearPersonal();
        $ajeno->update(['idCoordinadorArea' => $personal->idPersonal]);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $this->getJson('/personal/listar')
            ->assertOk()
            ->assertJsonFragment(['idPersonal' => $personal->idPersonal, 'puede_editar' => true]);

        $this->getJson('/personal/obtener?id_personal=' . $personal->idPersonal)
            ->assertOk();

        $this->postJson('/personal/editar', $this->datosEdicion($personal, 'Editado por administrador'))
            ->assertOk();

        $this->postJson('/personal/eliminar', ['id_personal' => $personal->idPersonal])
            ->assertOk()
            ->assertJsonPath('activo', false);

        $this->assertDatabaseHas('personales', [
            'idPersonal' => $personal->idPersonal,
            'nombre' => 'Editado por administrador',
            'st_registro' => false,
        ]);
    }

    public function test_administrador_recibe_el_documento_completo_en_el_listado(): void
    {
        $personal = $this->crearPersonalConDni('12345678');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $respuesta = $this->getJson('/personal/listar?incluir_documento=1')->assertOk();
        $documentoListado = collect($respuesta->json('listar'))
            ->firstWhere('idPersonal', $personal->idPersonal)['documento'];

        $this->assertSame('12345678', $documentoListado['numero']);
        $this->getJson('/personal/obtener?id_personal=' . $personal->idPersonal)
            ->assertOk()
            ->assertJsonPath('personal.documento.numero', '12345678');
    }

    public function test_coordinador_recibe_documento_enmascarado_y_no_se_expone_en_json(): void
    {
        $programa = $this->crearPrograma('Programa autorizado');
        $personal = $this->crearPersonalConDni('12345678');
        $programa->update(['idAsistenteAreaT1' => $personal->idPersonal]);
        $this->autenticarCoordinador($programa);

        $respuesta = $this->getJson('/personal/listar?incluir_documento=1')->assertOk();

        $documentoListado = collect($respuesta->json('listar'))
            ->firstWhere('idPersonal', $personal->idPersonal)['documento'];

        $this->assertSame('****5678', $documentoListado['numero']);
        $this->assertStringNotContainsString('12345678', $respuesta->getContent());
        $this->assertDatabaseHas('personales', [
            'idPersonal' => $personal->idPersonal,
            'dni' => '12345678',
        ]);
        $this->assertDatabaseHas('documentos_personal', [
            'idPersonal' => $personal->idPersonal,
            'numeroDocumento' => '12345678',
        ]);
    }

    public function test_exportacion_cliente_del_listado_de_coordinador_solo_recibe_el_documento_enmascarado(): void
    {
        $programa = $this->crearPrograma('Programa autorizado');
        $personal = $this->crearPersonalConDni('87654321');
        $programa->update(['idCoordinadorArea' => $personal->idPersonal]);
        $this->autenticarCoordinador($programa);

        $respuesta = $this->getJson('/personal/listar?incluir_documento=1')->assertOk();
        $documentoListado = collect($respuesta->json('listar'))
            ->firstWhere('idPersonal', $personal->idPersonal)['documento'];

        // DataTables exporta el valor recibido en documento.numero; la API no entrega el original.
        $this->assertSame('****4321', $documentoListado['numero']);
        $this->assertStringNotContainsString('87654321', $respuesta->getContent());
    }

    public function test_coordinador_conserva_documento_completo_en_consulta_individual_autorizada(): void
    {
        $programa = $this->crearPrograma('Programa autorizado');
        $personal = $this->crearPersonalConDni('23456789');
        $programa->update(['idAsistenteAreaT1' => $personal->idPersonal]);
        $this->autenticarCoordinador($programa);

        $this->getJson('/personal/obtener?id_personal=' . $personal->idPersonal)
            ->assertOk()
            ->assertJsonPath('personal.documento.numero', '23456789');
    }

    public function test_coordinador_no_recibe_documento_de_personal_fuera_de_su_ambito(): void
    {
        $autorizado = $this->crearPrograma('Programa autorizado');
        $ajeno = $this->crearPrograma('Programa ajeno');
        $personal = $this->crearPersonalConDni('34567890');
        $ajeno->update(['idAsistenteAreaT2' => $personal->idPersonal]);
        $this->autenticarCoordinador($autorizado);

        $this->getJson('/personal/listar?incluir_documento=1')
            ->assertOk()
            ->assertJsonMissing(['idPersonal' => $personal->idPersonal]);
        $this->getJson('/personal/obtener?id_personal=' . $personal->idPersonal)
            ->assertNotFound();
    }

    public function test_asistente_y_consulta_no_acceden_a_endpoints_de_personal(): void
    {
        $personal = $this->crearPersonalConDni('45678901');

        foreach (['Asistente de Sala', 'Consulta'] as $rol) {
            $this->withAuthenticatedSession(['nomRol' => $rol]);

            $this->getJson('/personal/listar?incluir_documento=1')->assertForbidden();
            $this->getJson('/personal/obtener?id_personal=' . $personal->idPersonal)->assertForbidden();
        }
    }

    private function crearPrograma(string $nombre): Programa_Estudio
    {
        $institucion = Institucion::create([
            'ruc' => (string) random_int(10000000000, 99999999999),
            'nombre' => 'Institución ' . Str::random(8),
        ]);

        return Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => $nombre . ' ' . Str::random(6),
            'st_registro' => true,
        ]);
    }

    private function crearPersonal(): Personal
    {
        return Personal::create([
            'apellido' => 'Prueba',
            'nombre' => 'Persona',
            'dni' => (string) random_int(10000000, 99999999),
            'st_registro' => true,
        ]);
    }

    private function crearPersonalConDni(string $dni): Personal
    {
        return Personal::create([
            'apellido' => 'Prueba',
            'nombre' => 'Persona documental',
            'dni' => $dni,
            'st_registro' => true,
        ]);
    }

    private function autenticarCoordinador(Programa_Estudio $programa): void
    {
        $this->withAuthenticatedSession([
            'nomRol' => 'Coordinador de Area',
            'programas' => [$programa->idProgramaEstudio],
        ]);
    }

    private function datosEdicion(Personal $personal, string $nombre): array
    {
        return [
            'id' => $personal->idPersonal,
            'apellido' => $personal->apellido,
            'nombre' => $nombre,
            'idTipoDocumento' => TipoDocumento::query()->where('codigo', 'DNI')->value('idTipoDocumento'),
            'numeroDocumento' => $personal->dni,
            'email' => $personal->email,
            'telefono' => $personal->telefono,
            'direccion' => $personal->direccion,
        ];
    }
}

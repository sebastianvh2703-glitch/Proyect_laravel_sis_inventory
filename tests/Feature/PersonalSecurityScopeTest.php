<?php

namespace Tests\Feature;

use App\Models\Institucion;
use App\Models\Inventario;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Sala;
use App\Models\Usuario_Programaestudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PersonalSecurityScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_coordinador_puede_listar_consultar_y_editar_personal_de_sus_programas(): void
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
            ->assertJsonFragment(['idPersonal' => $personal->idPersonal, 'puede_editar' => true]);

        $this->getJson('/personal/obtener?id_personal=' . $personal->idPersonal)
            ->assertOk()
            ->assertJsonPath('personal.idPersonal', $personal->idPersonal);

        $this->postJson('/personal/editar', $this->datosEdicion($personal, 'Editado por coordinador'))
            ->assertOk();

        $this->assertDatabaseHas('personales', [
            'idPersonal' => $personal->idPersonal,
            'nombre' => 'Editado por coordinador',
        ]);

        $this->postJson('/personal/eliminar', ['id_personal' => $personal->idPersonal])
            ->assertOk()
            ->assertJsonPath('activo', false);

        $this->assertDatabaseHas('usuarios', [
            'idUsuario' => $usuarioPersonal->idUsuario,
            'st_registro' => false,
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
            ->assertNotFound();

        $this->assertDatabaseMissing('personales', [
            'idPersonal' => $personal->idPersonal,
            'nombre' => 'Intento ajeno',
        ]);
    }

    public function test_coordinador_puede_consultar_y_editar_personal_sin_vinculo(): void
    {
        $programa = $this->crearPrograma('Programa autorizado');
        $personal = $this->crearPersonal();
        $this->autenticarCoordinador($programa);

        $this->getJson('/personal/listar')
            ->assertOk()
            ->assertJsonFragment(['idPersonal' => $personal->idPersonal, 'puede_editar' => true]);

        $this->getJson('/personal/obtener?id_personal=' . $personal->idPersonal)
            ->assertOk();

        $this->postJson('/personal/editar', $this->datosEdicion($personal, 'Personal sin vínculo'))
            ->assertOk();

        $this->assertDatabaseHas('personales', [
            'idPersonal' => $personal->idPersonal,
            'nombre' => 'Personal sin vínculo',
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

        $this->postJson('/personal/eliminar', ['id_personal' => $personal->idPersonal])->assertNotFound();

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
            'dni' => $personal->dni,
            'email' => $personal->email,
            'telefono' => $personal->telefono,
            'direccion' => $personal->direccion,
        ];
    }
}

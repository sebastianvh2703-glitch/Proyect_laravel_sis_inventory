<?php

namespace Tests\Feature;

use App\Models\Institucion;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PersonalCoordinadorRestriccionesTest extends TestCase
{
    use RefreshDatabase;

    public function test_coordinador_no_puede_editar_ni_desactivar_su_propio_personal_y_el_listado_oculta_acciones(): void
    {
        $programa = $this->crearPrograma();
        $coordinador = $this->crearUsuario('Coordinador de Area', [$programa->idProgramaEstudio]);
        $this->autenticar($coordinador, $programa);

        $fila = collect($this->getJson('/personal/listar')->assertOk()->json('listar'))
            ->firstWhere('idPersonal', $coordinador->idPersonal);

        $this->assertSame(false, $fila['puede_editar']);
        $this->assertSame(false, $fila['puede_desactivar']);

        $this->postJson('/personal/editar', $this->datosEdicion($coordinador->personal))
            ->assertForbidden();
        $this->postJson('/personal/eliminar', ['id_personal' => $coordinador->idPersonal])
            ->assertForbidden();

        $this->assertDatabaseHas('personales', [
            'idPersonal' => $coordinador->idPersonal,
            'st_registro' => true,
            'nombre' => $coordinador->personal->nombre,
        ]);
        $this->assertDatabaseHas('usuarios', [
            'idUsuario' => $coordinador->idUsuario,
            'st_registro' => true,
        ]);
    }

    public function test_sesion_de_coordinador_con_personal_inactivo_no_puede_reactivarlo(): void
    {
        $programa = $this->crearPrograma();
        $coordinador = $this->crearUsuario('Coordinador de Area', [$programa->idProgramaEstudio]);
        $this->autenticar($coordinador, $programa);

        $coordinador->personal->update(['st_registro' => false]);

        $this->postJson('/personal/eliminar', ['id_personal' => $coordinador->idPersonal])
            ->assertRedirect(route('acceso.index'));

        $this->assertDatabaseHas('personales', [
            'idPersonal' => $coordinador->idPersonal,
            'st_registro' => false,
        ]);
    }

    public function test_coordinador_no_puede_editar_desactivar_ni_reactivar_personal_privilegiado(): void
    {
        $programa = $this->crearPrograma();
        $coordinador = $this->crearUsuario('Coordinador de Area', [$programa->idProgramaEstudio]);
        $this->autenticar($coordinador, $programa);

        foreach (['Administrador', 'Coordinador de Area'] as $rolPrivilegiado) {
            $objetivo = $this->crearUsuario($rolPrivilegiado, [$programa->idProgramaEstudio]);
            $fila = collect($this->getJson('/personal/listar')->assertOk()->json('listar'))
                ->firstWhere('idPersonal', $objetivo->idPersonal);

            $this->assertSame(false, $fila['puede_editar']);
            $this->assertSame(false, $fila['puede_desactivar']);

            $this->postJson('/personal/editar', $this->datosEdicion($objetivo->personal))
                ->assertForbidden();
            $this->postJson('/personal/eliminar', ['id_personal' => $objetivo->idPersonal])
                ->assertForbidden();
            $this->assertDatabaseHas('personales', [
                'idPersonal' => $objetivo->idPersonal,
                'st_registro' => true,
                'nombre' => $objetivo->personal->nombre,
            ]);

            $objetivo->personal->update(['st_registro' => false]);
            $this->postJson('/personal/eliminar', ['id_personal' => $objetivo->idPersonal])
                ->assertForbidden();

            $this->assertDatabaseHas('personales', [
                'idPersonal' => $objetivo->idPersonal,
                'st_registro' => false,
            ]);
            $objetivo->personal->update(['st_registro' => true]);
        }
    }

    public function test_coordinador_consulta_asistente_y_consulta_de_su_programa_pero_no_los_modifica(): void
    {
        $programa = $this->crearPrograma();
        $coordinador = $this->crearUsuario('Coordinador de Area', [$programa->idProgramaEstudio]);
        $this->autenticar($coordinador, $programa);

        foreach (['Asistente de Sala', 'Consulta'] as $rolGestionable) {
            $objetivo = $this->crearUsuario($rolGestionable, [$programa->idProgramaEstudio]);
            $fila = collect($this->getJson('/personal/listar')->assertOk()->json('listar'))
                ->firstWhere('idPersonal', $objetivo->idPersonal);

            $this->assertSame(false, $fila['puede_editar']);
            $this->assertSame(false, $fila['puede_desactivar']);
            $this->getJson('/personal/obtener?id_personal=' . $objetivo->idPersonal)->assertOk();
            $this->postJson('/personal/editar', $this->datosEdicion($objetivo->personal))->assertForbidden();
            $this->postJson('/personal/eliminar', ['id_personal' => $objetivo->idPersonal])->assertForbidden();

            $this->assertDatabaseHas('personales', [
                'idPersonal' => $objetivo->idPersonal,
                'st_registro' => true,
                'nombre' => $objetivo->personal->nombre,
            ]);
            $this->assertDatabaseHas('usuarios', [
                'idUsuario' => $objetivo->idUsuario,
                'st_registro' => true,
            ]);
        }
    }
    public function test_coordinador_no_puede_reactivar_personal_ajeno_ni_compartido(): void
    {
        $autorizado = $this->crearPrograma();
        $ajeno = $this->crearPrograma();
        $coordinador = $this->crearUsuario('Coordinador de Area', [$autorizado->idProgramaEstudio]);
        $this->autenticar($coordinador, $autorizado);

        $personalAjeno = $this->crearUsuario('Asistente de Sala', [$ajeno->idProgramaEstudio]);
        $personalAjeno->personal->update(['st_registro' => false]);
        $personalAjeno->update(['st_registro' => false]);

        $this->postJson('/personal/eliminar', ['id_personal' => $personalAjeno->idPersonal])
            ->assertForbidden();
        $this->assertDatabaseHas('personales', ['idPersonal' => $personalAjeno->idPersonal, 'st_registro' => false]);
        $this->assertDatabaseHas('usuarios', ['idUsuario' => $personalAjeno->idUsuario, 'st_registro' => false]);

        $personalCompartido = $this->crearUsuario('Consulta', [
            $autorizado->idProgramaEstudio,
            $ajeno->idProgramaEstudio,
        ]);
        $personalCompartido->personal->update(['st_registro' => false]);
        $personalCompartido->update(['st_registro' => false]);

        $fila = collect($this->getJson('/personal/listar')->assertOk()->json('listar'))
            ->firstWhere('idPersonal', $personalCompartido->idPersonal);
        $this->assertSame(false, $fila['puede_editar']);
        $this->assertSame(false, $fila['puede_desactivar']);

        $this->postJson('/personal/eliminar', ['id_personal' => $personalCompartido->idPersonal])
            ->assertForbidden();
        $this->assertDatabaseHas('personales', ['idPersonal' => $personalCompartido->idPersonal, 'st_registro' => false]);
        $this->assertDatabaseHas('usuarios', ['idUsuario' => $personalCompartido->idUsuario, 'st_registro' => false]);
    }

    public function test_coordinador_puede_crear_personal_general_sin_asignacion_inmediata(): void
    {
        $programa = $this->crearPrograma();
        $programaAjeno = $this->crearPrograma();
        $coordinador = $this->crearUsuario('Coordinador de Area', [$programa->idProgramaEstudio]);
        $administrador = $this->crearUsuario('Administrador', []);
        $this->autenticar($coordinador, $programa);

        $this->postJson('/personal/agregar', [
            'apellido' => 'Registro general',
            'nombre' => 'Sin asignación inmediata',
            'idTipoDocumento' => null,
            'numeroDocumento' => null,
            'idUsuario' => $administrador->idUsuario,
            'idPersonal' => $administrador->idPersonal,
            'idRol' => $administrador->idRol,
            'programas' => [$programaAjeno->idProgramaEstudio],
        ])->assertOk();

        $personal = Personal::query()->where('nombre', 'Sin asignación inmediata')->firstOrFail();
        $this->assertNull($personal->usuario);
        $this->assertDatabaseMissing('documentos_personal', ['idPersonal' => $personal->idPersonal]);
        $this->assertDatabaseHas('usuarios', [
            'idUsuario' => $administrador->idUsuario,
            'idPersonal' => $administrador->idPersonal,
            'idRol' => $administrador->idRol,
        ]);
    }

    private function crearUsuario(string $rol, array $idsProgramas): Usuario
    {
        $personal = Personal::create([
            'apellido' => 'Prueba',
            'nombre' => 'Personal ' . Str::random(7),
            'st_registro' => true,
        ]);

        return $this->createUserForPersonal($personal, $rol, $idsProgramas);
    }

    private function crearPrograma(): Programa_Estudio
    {
        $institucion = Institucion::create([
            'ruc' => (string) random_int(10000000000, 99999999999),
            'nombre' => 'Institución de prueba ' . Str::random(7),
        ]);

        return Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa de prueba ' . Str::random(7),
            'st_registro' => true,
        ]);
    }

    private function autenticar(Usuario $usuario, Programa_Estudio $programa): void
    {
        $this->withAuthenticatedSession([
            'idUsuario' => $usuario->idUsuario,
            'programas' => [$programa->idProgramaEstudio],
        ]);
    }

    private function datosEdicion(Personal $personal): array
    {
        return [
            'id' => $personal->idPersonal,
            'apellido' => 'Apellido editado',
            'nombre' => 'Nombre editado',
            'idTipoDocumento' => null,
            'numeroDocumento' => null,
        ];
    }
}

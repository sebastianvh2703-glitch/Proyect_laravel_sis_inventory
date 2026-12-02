<?php

namespace Tests\Feature;

use App\Models\Bien;
use App\Models\Detalle_Inventario;
use App\Models\Estado;
use App\Models\Grupo;
use App\Models\Institucion;
use App\Models\Inventario;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Sala;
use App\Models\Tipo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GrupoFlowTest extends TestCase
{
    use RefreshDatabase;

    private Programa_Estudio $programa;
    private Programa_Estudio $otroPrograma;
    private Programa_Estudio $programaInactivo;
    private Sala $sala;
    private Sala $otraSala;
    private Sala $salaInactiva;
    private Sala $salaProgramaInactivo;
    private Grupo $grupo;

    protected function setUp(): void
    {
        parent::setUp();

        $institucion = Institucion::create([
            'ruc' => '20260000001',
            'nombre' => 'Institución para pruebas de grupos',
        ]);

        $this->programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa autorizado',
        ]);
        $this->otroPrograma = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa ajeno',
        ]);
        $this->programaInactivo = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa inactivo',
            'st_registro' => false,
        ]);

        $this->sala = $this->crearSala($this->programa, 'Sala autorizada');
        $this->otraSala = $this->crearSala($this->otroPrograma, 'Sala ajena');
        $this->salaInactiva = $this->crearSala($this->programa, 'Sala inactiva', false);
        $this->salaProgramaInactivo = $this->crearSala($this->programaInactivo, 'Sala de programa inactivo');
        $this->grupo = Grupo::create([
            'idSala' => $this->sala->idSala,
            'nombre' => 'Grupo original',
            'observacion' => 'Grupo para pruebas',
            'st_registro' => true,
        ]);
    }

    public function test_crear_grupo_exige_sala_operativa_y_programa_autorizado(): void
    {
        $this->autenticar('Asistente de Sala', [$this->programa->idProgramaEstudio]);
        $this->postJson('/grupo/agregar', [
            'idSala' => $this->sala->idSala,
            'nombre' => 'Grupo autorizado nuevo',
        ])->assertOk();

        $this->assertDatabaseHas('grupos', [
            'idSala' => $this->sala->idSala,
            'nombre' => 'Grupo autorizado nuevo',
            'st_registro' => true,
        ]);

        $this->postJson('/grupo/agregar', [
            'idSala' => $this->otraSala->idSala,
            'nombre' => 'Grupo en programa ajeno',
        ])->assertForbidden();

        $this->postJson('/grupo/agregar', [
            'idSala' => $this->salaInactiva->idSala,
            'nombre' => 'Grupo en sala inactiva',
        ])->assertUnprocessable();

        $this->autenticar('Administrador');
        $this->postJson('/grupo/agregar', [
            'idSala' => $this->salaProgramaInactivo->idSala,
            'nombre' => 'Grupo en programa inactivo',
        ])->assertStatus(422);

        $this->assertDatabaseMissing('grupos', ['nombre' => 'Grupo en programa ajeno']);
        $this->assertDatabaseMissing('grupos', ['nombre' => 'Grupo en sala inactiva']);
        $this->assertDatabaseMissing('grupos', ['nombre' => 'Grupo en programa inactivo']);
    }

    public function test_solo_administrador_puede_crear_grupo_sin_sala(): void
    {
        $this->autenticar('Asistente de Sala', [$this->programa->idProgramaEstudio]);
        $this->postJson('/grupo/agregar', ['nombre' => 'Grupo sin sala asistente'])->assertForbidden();
        $this->assertDatabaseMissing('grupos', ['nombre' => 'Grupo sin sala asistente']);

        $this->autenticar('Administrador');
        $this->postJson('/grupo/agregar', ['nombre' => 'Grupo sin sala administrador'])->assertOk();
        $this->assertDatabaseHas('grupos', [
            'idSala' => null,
            'nombre' => 'Grupo sin sala administrador',
            'st_registro' => true,
        ]);
    }

    public function test_editar_grupo_conserva_o_cambia_sala_solo_dentro_del_alcance_operativo(): void
    {
        $this->autenticar('Coordinador de Area', [
            $this->programa->idProgramaEstudio,
            $this->otroPrograma->idProgramaEstudio,
        ]);

        $this->postJson('/grupo/editar', [
            'id' => $this->grupo->idGrupo,
            'idSala' => $this->sala->idSala,
            'nombre' => 'Grupo editado',
        ])->assertOk();
        $this->assertDatabaseHas('grupos', ['idGrupo' => $this->grupo->idGrupo, 'idSala' => $this->sala->idSala]);

        $this->postJson('/grupo/editar', [
            'id' => $this->grupo->idGrupo,
            'idSala' => $this->otraSala->idSala,
            'nombre' => 'Grupo movido',
        ])->assertOk();
        $this->assertDatabaseHas('grupos', ['idGrupo' => $this->grupo->idGrupo, 'idSala' => $this->otraSala->idSala]);

        $this->autenticar('Administrador');
        $this->postJson('/grupo/editar', [
            'id' => $this->grupo->idGrupo,
            'idSala' => $this->salaProgramaInactivo->idSala,
            'nombre' => 'Grupo en programa inactivo',
        ])->assertStatus(422);
        $this->assertDatabaseHas('grupos', ['idGrupo' => $this->grupo->idGrupo, 'idSala' => $this->otraSala->idSala]);

        $this->postJson('/grupo/editar', [
            'id' => $this->grupo->idGrupo,
            'idSala' => $this->salaInactiva->idSala,
            'nombre' => 'Grupo en sala inactiva',
        ])->assertUnprocessable();
        $this->assertDatabaseHas('grupos', ['idGrupo' => $this->grupo->idGrupo, 'idSala' => $this->otraSala->idSala]);

        $this->postJson('/grupo/editar', [
            'id' => $this->grupo->idGrupo,
            'idSala' => $this->sala->idSala,
            'nombre' => 'Grupo de vuelta',
        ])->assertOk();

        $this->autenticar('Asistente de Sala', [$this->programa->idProgramaEstudio]);
        $this->postJson('/grupo/editar', [
            'id' => $this->grupo->idGrupo,
            'idSala' => $this->otraSala->idSala,
            'nombre' => 'Mover a programa ajeno',
        ])->assertForbidden();
        $this->assertDatabaseHas('grupos', ['idGrupo' => $this->grupo->idGrupo, 'idSala' => $this->sala->idSala]);
    }

    public function test_usuario_no_puede_editar_un_grupo_ajeno_con_peticion_directa(): void
    {
        $this->autenticar('Asistente de Sala', [$this->programa->idProgramaEstudio]);

        $this->postJson('/grupo/editar', [
            'id' => $this->grupo->idGrupo,
            'idSala' => $this->sala->idSala,
            'nombre' => 'Cambio directo',
        ])->assertOk();

        $grupoAjeno = Grupo::create([
            'idSala' => $this->otraSala->idSala,
            'nombre' => 'Grupo ajeno',
            'st_registro' => true,
        ]);

        $this->postJson('/grupo/editar', [
            'id' => $grupoAjeno->idGrupo,
            'idSala' => $this->sala->idSala,
            'nombre' => 'Intento IDOR',
        ])->assertForbidden();

        $this->assertDatabaseHas('grupos', [
            'idGrupo' => $grupoAjeno->idGrupo,
            'idSala' => $this->otraSala->idSala,
            'nombre' => 'Grupo ajeno',
        ]);
    }

    public function test_selector_operativo_mantiene_el_alcance_y_excluye_salidas_no_operativas(): void
    {
        $this->autenticar('Asistente de Sala', [$this->programa->idProgramaEstudio]);

        $response = $this->getJson('/sala/listar?operativas=1')->assertOk();
        $response->assertJsonFragment(['idSala' => $this->sala->idSala]);
        $response->assertJsonMissing(['idSala' => $this->otraSala->idSala]);
        $response->assertJsonMissing(['idSala' => $this->salaInactiva->idSala]);
        $response->assertJsonMissing(['idSala' => $this->salaProgramaInactivo->idSala]);
    }

    public function test_listados_de_salas_y_grupos_conservan_inactivos_y_el_orden_del_servidor(): void
    {
        $grupoInactivo = Grupo::create([
            'idSala' => $this->sala->idSala,
            'nombre' => 'Grupo inactivo alfabéticamente primero',
            'st_registro' => false,
        ]);
        $grupoActivo = Grupo::create([
            'idSala' => $this->sala->idSala,
            'nombre' => 'Grupo activo alfabéticamente último',
            'st_registro' => true,
        ]);

        $this->autenticar('Administrador');

        $salas = $this->getJson('/sala/listar?incluir_inactivos=1')->assertOk()->json('listar');
        $idsSalas = array_column($salas, 'idSala');
        $this->assertContains($this->sala->idSala, $idsSalas);
        $this->assertContains($this->salaInactiva->idSala, $idsSalas);

        $grupos = $this->getJson('/grupo/listar')->assertOk()->json('listar');
        $idsGrupos = array_column($grupos, 'idGrupo');
        $this->assertContains($grupoActivo->idGrupo, $idsGrupos);
        $this->assertContains($grupoInactivo->idGrupo, $idsGrupos);
        $this->assertLessThan(
            array_search($grupoInactivo->idGrupo, $idsGrupos, true),
            array_search($grupoActivo->idGrupo, $idsGrupos, true)
        );
    }

    public function test_desactivar_grupo_sin_bienes_relacionados_no_solicita_confirmacion(): void
    {
        $this->autenticar('Administrador');

        $this->postJson('/grupo/eliminar', ['id_grupo' => $this->grupo->idGrupo])
            ->assertOk()
            ->assertJsonPath('requiere_confirmacion', false);

        $this->assertDatabaseHas('grupos', ['idGrupo' => $this->grupo->idGrupo, 'st_registro' => false]);
    }

    public function test_desactivar_desvincula_bienes_no_eliminados_y_preserva_sala_y_snapshot(): void
    {
        $this->autenticar('Administrador');

        $estadoBueno = Estado::create(['nombre' => 'Bueno']);
        $estadoInusable = Estado::create(['nombre' => 'Inusable']);
        $bienActivo = $this->crearBien($this->grupo, $estadoBueno, true, 'CBI-ACTIVO');
        $bienInactivo = $this->crearBien($this->grupo, $estadoBueno, false, 'CBI-INACTIVO');
        $bienInusable = $this->crearBien($this->grupo, $estadoInusable, true, 'CBI-INUSABLE');
        $bienEliminado = $this->crearBien($this->grupo, $estadoBueno, true, 'CBI-ELIMINADO');
        $bienEliminado->delete();

        $tipo = Tipo::create(['nombre' => 'Tipo para snapshot']);
        $coordinador = Personal::create(['apellido' => 'Coord', 'nombre' => 'Snapshot', 'dni' => '88000001']);
        $asistente = Personal::create(['apellido' => 'Asist', 'nombre' => 'Snapshot', 'dni' => '88000002']);
        $inventario = Inventario::create([
            'idProgramaEstudio' => $this->programa->idProgramaEstudio,
            'idSala' => $this->sala->idSala,
            'serie' => '2026-II',
            'numero' => '00008881',
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'st_inventario' => 'CERRADO',
            'st_registro' => true,
        ]);
        $snapshot = Detalle_Inventario::create([
            'idInventario' => $inventario->idInventario,
            'idBien' => $bienActivo->idBien,
            'idGrupo' => $this->grupo->idGrupo,
            'nombreGrupo' => $this->grupo->nombre,
            'idTipo' => $tipo->idTipo,
            'nombreTipo' => $tipo->nombre,
            'cbi' => $bienActivo->cbi,
            'descripcion' => $bienActivo->descripcion,
            'idEstado' => $estadoBueno->idEstado,
            'nombreEstado' => $estadoBueno->nombre,
            'st_registro' => true,
        ]);

        $this->postJson('/grupo/eliminar', ['id_grupo' => $this->grupo->idGrupo])
            ->assertStatus(409)
            ->assertJsonPath('requiere_confirmacion', true)
            ->assertJsonPath('cantidad_bienes', 3);

        foreach ([$bienActivo, $bienInactivo, $bienInusable] as $bien) {
            $this->assertDatabaseHas('bienes', [
                'idBien' => $bien->idBien,
                'idGrupo' => $this->grupo->idGrupo,
                'idSala' => $this->sala->idSala,
            ]);
        }
        $this->assertDatabaseHas('grupos', ['idGrupo' => $this->grupo->idGrupo, 'st_registro' => true]);

        $this->postJson('/grupo/eliminar', [
            'id_grupo' => $this->grupo->idGrupo,
            'confirmar' => true,
        ])->assertOk()->assertJsonPath('requiere_confirmacion', false);

        foreach ([$bienActivo, $bienInactivo, $bienInusable] as $bien) {
            $this->assertDatabaseHas('bienes', [
                'idBien' => $bien->idBien,
                'idGrupo' => null,
                'idSala' => $this->sala->idSala,
            ]);
        }
        $this->assertDatabaseHas('grupos', ['idGrupo' => $this->grupo->idGrupo, 'st_registro' => false]);
        $this->assertDatabaseHas('bienes', ['idBien' => $bienActivo->idBien]);
        $this->assertDatabaseHas('bienes', [
            'idBien' => $bienEliminado->idBien,
            'idGrupo' => $this->grupo->idGrupo,
            'idSala' => $this->sala->idSala,
        ]);

        $this->assertDatabaseHas('detalle_inventarios', [
            'idInventarioDetalle' => $snapshot->idInventarioDetalle,
            'idGrupo' => $this->grupo->idGrupo,
            'nombreGrupo' => 'Grupo original',
        ]);

        $this->postJson('/grupo/eliminar', ['id_grupo' => $this->grupo->idGrupo])->assertOk();

        $this->assertDatabaseHas('grupos', ['idGrupo' => $this->grupo->idGrupo, 'st_registro' => true]);
        foreach ([$bienActivo, $bienInactivo, $bienInusable] as $bien) {
            $this->assertDatabaseHas('bienes', ['idBien' => $bien->idBien, 'idGrupo' => null]);
        }
        $this->assertDatabaseHas('detalle_inventarios', [
            'idInventarioDetalle' => $snapshot->idInventarioDetalle,
            'idGrupo' => $this->grupo->idGrupo,
            'nombreGrupo' => 'Grupo original',
        ]);
    }

    public function test_consulta_y_usuario_sin_acceso_no_pueden_cambiar_estado_por_peticion_directa(): void
    {
        $this->autenticar('Consulta', [$this->programa->idProgramaEstudio]);
        $this->postJson('/grupo/eliminar', ['id_grupo' => $this->grupo->idGrupo])->assertForbidden();
        $this->assertDatabaseHas('grupos', ['idGrupo' => $this->grupo->idGrupo, 'st_registro' => true]);

        $this->autenticar('Asistente de Sala', []);
        $this->postJson('/grupo/eliminar', ['id_grupo' => $this->grupo->idGrupo])->assertForbidden();
        $this->assertDatabaseHas('grupos', ['idGrupo' => $this->grupo->idGrupo, 'st_registro' => true]);
    }

    private function crearSala(Programa_Estudio $programa, string $nombre, bool $activa = true): Sala
    {
        return Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => $nombre,
            'st_registro' => $activa,
        ]);
    }

    private function crearBien(Grupo $grupo, Estado $estado, bool $activo, string $cbi): Bien
    {
        $tipo = Tipo::firstOrCreate(['nombre' => 'Tipo de prueba de grupo']);

        return Bien::create([
            'idSala' => $this->sala->idSala,
            'idGrupo' => $grupo->idGrupo,
            'idTipo' => $tipo->idTipo,
            'idEstado' => $estado->idEstado,
            'cbi' => $cbi,
            'descripcion' => 'Bien ' . $cbi,
            'st_registro' => $activo,
        ]);
    }

    private function autenticar(string $rol, array $programas = []): void
    {
        $personal = Personal::create([
            'apellido' => 'Pruebas',
            'nombre' => $rol,
            'dni' => (string) random_int(10000000, 99999999),
        ]);
        $usuario = $this->createUserForPersonal($personal, $rol, $programas);

        $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario]);
    }
}

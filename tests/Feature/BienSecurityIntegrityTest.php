<?php

namespace Tests\Feature;

use App\Models\Bien;
use App\Models\Detalle_Inventario;
use App\Models\Estado;
use App\Models\Grupo;
use App\Models\Institucion;
use App\Models\Inventario;
use App\Models\Marca;
use App\Models\Modelo;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Sala;
use App\Models\Tipo;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BienSecurityIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private Programa_Estudio $programa;
    private Programa_Estudio $otroPrograma;
    private Programa_Estudio $programaAdicional;
    private Programa_Estudio $programaInactivo;
    private Sala $sala;
    private Sala $otraSala;
    private Sala $salaProgramaInactivo;
    private Grupo $grupo;
    private Tipo $tipo;
    private Estado $estado;
    private Marca $marca;
    private Modelo $modelo;

    protected function setUp(): void
    {
        parent::setUp();

        $institucion = Institucion::create([
            'ruc' => '20440000001',
            'nombre' => 'Institución pruebas Bienes',
        ]);
        $this->programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa Bienes',
        ]);
        $this->otroPrograma = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa Bienes ajeno',
        ]);
        $this->programaAdicional = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa Bienes adicional',
        ]);
        $this->programaInactivo = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa Bienes inactivo',
            'st_registro' => false,
        ]);

        $this->sala = $this->crearSala($this->programa, 'Sala Bienes');
        $this->otraSala = $this->crearSala($this->otroPrograma, 'Sala Bienes ajena');
        $this->salaProgramaInactivo = $this->crearSala($this->programaInactivo, 'Sala programa inactivo');
        $this->grupo = Grupo::create([
            'idSala' => $this->sala->idSala,
            'nombre' => 'Grupo Bienes',
            'st_registro' => true,
        ]);
        $this->tipo = Tipo::create(['nombre' => 'Tipo Bienes']);
        $this->estado = Estado::create(['nombre' => 'Bueno']);
        $this->marca = Marca::create(['nombre' => 'Marca Bienes']);
        $this->modelo = Modelo::create([
            'idMarca' => $this->marca->idMarca,
            'nombre' => 'Modelo Bienes',
        ]);
    }

    public function test_selectores_de_bienes_solo_ofrecen_opciones_activas_y_dentro_del_alcance(): void
    {
        $salaInactiva = $this->crearSala($this->programa, 'Sala inactiva');
        $salaInactiva->update(['st_registro' => false]);
        $salaEliminada = $this->crearSala($this->programa, 'Sala eliminada');
        $salaEliminada->delete();
        $grupoInactivo = Grupo::create([
            'idSala' => $this->sala->idSala,
            'nombre' => 'Grupo inactivo',
            'st_registro' => false,
        ]);
        $grupoAjeno = Grupo::create([
            'idSala' => $this->otraSala->idSala,
            'nombre' => 'Grupo ajeno',
            'st_registro' => true,
        ]);
        $grupoEliminado = Grupo::create([
            'idSala' => $this->sala->idSala,
            'nombre' => 'Grupo eliminado',
            'st_registro' => true,
        ]);
        $grupoEliminado->delete();
        $tipoInactivo = Tipo::create(['nombre' => 'Tipo inactivo selector', 'st_registro' => false]);
        $estadoInactivo = Estado::create(['nombre' => 'Estado inactivo selector', 'st_registro' => false]);
        $marcaInactiva = Marca::create(['nombre' => 'Marca inactiva selector', 'st_registro' => false]);
        $tipoEliminado = Tipo::create(['nombre' => 'Tipo eliminado selector']);
        $estadoEliminado = Estado::create(['nombre' => 'Estado eliminado selector']);
        $marcaEliminada = Marca::create(['nombre' => 'Marca eliminada selector']);
        $tipoEliminado->delete();
        $estadoEliminado->delete();
        $marcaEliminada->delete();
        $marcaAlterna = Marca::create(['nombre' => 'Marca alterna selector', 'st_registro' => true]);
        $modeloInactivo = Modelo::create([
            'idMarca' => $this->marca->idMarca,
            'nombre' => 'Modelo inactivo selector',
            'st_registro' => false,
        ]);
        $modeloOtraMarca = Modelo::create([
            'idMarca' => $marcaAlterna->idMarca,
            'nombre' => 'Modelo de otra marca',
            'st_registro' => true,
        ]);
        $modeloEliminado = Modelo::create([
            'idMarca' => $this->marca->idMarca,
            'nombre' => 'Modelo eliminado selector',
        ]);
        $modeloMarcaEliminada = Modelo::create([
            'idMarca' => $marcaEliminada->idMarca,
            'nombre' => 'Modelo con marca eliminada',
        ]);
        $modeloEliminado->delete();

        $this->autenticar('Asistente de Sala', [$this->programa->idProgramaEstudio]);

        $salas = $this->getJson('/sala/listar?operativas=1')->assertOk()->json('listar');
        $this->assertSame([$this->sala->idSala], array_column($salas, 'idSala'));
        $this->assertNotContains($salaEliminada->idSala, array_column($salas, 'idSala'));

        $grupos = $this->getJson('/grupo/listar?selector=1&id_sala=' . $this->sala->idSala)
            ->assertOk()->json('listar');
        $this->assertSame([$this->grupo->idGrupo], array_column($grupos, 'idGrupo'));
        $this->assertNotContains($grupoInactivo->idGrupo, array_column($grupos, 'idGrupo'));
        $this->assertNotContains($grupoAjeno->idGrupo, array_column($grupos, 'idGrupo'));
        $this->assertNotContains($grupoEliminado->idGrupo, array_column($grupos, 'idGrupo'));

        $tipos = $this->getJson('/tipo/listar?selector=1')->assertOk()->json('listar');
        $this->assertNotContains($tipoInactivo->idTipo, array_column($tipos, 'idTipo'));
        $this->assertNotContains($tipoEliminado->idTipo, array_column($tipos, 'idTipo'));
        $estados = $this->getJson('/estado/listar?selector=1')->assertOk()->json('listar');
        $this->assertNotContains($estadoInactivo->idEstado, array_column($estados, 'idEstado'));
        $this->assertNotContains($estadoEliminado->idEstado, array_column($estados, 'idEstado'));

        $marcas = $this->getJson('/marca/listar?selector=1')->assertOk()->json('listar');
        $this->assertNotContains($marcaInactiva->idMarca, array_column($marcas, 'idMarca'));
        $this->assertNotContains($marcaEliminada->idMarca, array_column($marcas, 'idMarca'));
        $modelos = $this->getJson('/modelo/listar?selector=1&id_marca=' . $this->marca->idMarca)
            ->assertOk()->json('listar');
        $this->assertSame([$this->modelo->idModelo], array_column($modelos, 'idModelo'));
        $this->assertNotContains($modeloInactivo->idModelo, array_column($modelos, 'idModelo'));
        $this->assertNotContains($modeloOtraMarca->idModelo, array_column($modelos, 'idModelo'));
        $this->assertNotContains($modeloEliminado->idModelo, array_column($modelos, 'idModelo'));
        $this->assertNotContains($modeloMarcaEliminada->idModelo, array_column($modelos, 'idModelo'));
    }

    public function test_bien_admite_varios_grupos_de_la_misma_sala_y_los_devuelve_en_ficha(): void
    {
        $segundoGrupo = Grupo::create([
            'idSala' => $this->sala->idSala,
            'nombre' => 'Grupo Bienes adicional',
            'st_registro' => true,
        ]);

        $this->autenticar('ADMINISTRADOR');
        $this->postJson('/bien/agregar', $this->datosBien([
            'idGrupos' => [$this->grupo->idGrupo, $segundoGrupo->idGrupo],
            'cbi' => 'BIEN-MULTIGRUPO',
        ]))->assertOk();

        $bien = Bien::query()->where('cbi', 'BIEN-MULTIGRUPO')->firstOrFail();
        $this->assertSame([$this->grupo->idGrupo, $segundoGrupo->idGrupo], $bien->grupos()->orderBy('grupos.idGrupo')->pluck('grupos.idGrupo')->all());
        $this->assertNull($bien->idGrupo, 'La columna heredada no debe fingir que representa todas las asociaciones.');

        $this->getJson('/bien/obtener?id_bien=' . $bien->idBien)
            ->assertOk()
            ->assertJsonCount(2, 'bien.grupos');
    }

    public function test_edicion_reemplaza_asociaciones_y_rechaza_grupo_de_otra_sala(): void
    {
        $otroGrupo = Grupo::create([
            'idSala' => $this->sala->idSala,
            'nombre' => 'Grupo Bienes destino',
            'st_registro' => true,
        ]);
        $bien = $this->crearBien(['cbi' => 'BIEN-GRUPOS-EDICION']);

        $this->autenticar('ADMINISTRADOR');
        $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'idGrupos' => [$this->grupo->idGrupo, $otroGrupo->idGrupo],
            'cbi' => $bien->cbi,
        ]))->assertOk();
        $this->assertSame(2, $bien->fresh()->grupos()->count());

        $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'idSala' => $this->sala->idSala,
            'idGrupos' => [Grupo::create(['idSala' => $this->otraSala->idSala, 'nombre' => 'Grupo cruzado'])->idGrupo],
            'cbi' => $bien->cbi,
        ]))->assertStatus(422);
        $this->assertSame(2, $bien->fresh()->grupos()->count());
    }

    public function test_edicion_con_ubicacion_y_grupos_obsoletos_no_revierte_un_traslado_confirmado(): void
    {
        $bien = $this->crearBien(['cbi' => 'BIEN-EDICION-OBSOLETA']);
        $grupoDestino = Grupo::create([
            'idSala' => $this->otraSala->idSala,
            'nombre' => 'Grupo destino edición obsoleta',
            'st_registro' => true,
        ]);
        $this->autenticar('Administrador');

        $this->postJson('/movimientos-bienes/registrar', [
            'tipo' => 'TRASLADO',
            'bienes' => [$bien->idBien],
            'idSalaDestino' => $this->otraSala->idSala,
            'idGruposDestino' => [$grupoDestino->idGrupo],
        ])->assertOk();

        $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'idSala' => $this->sala->idSala,
            'idGrupo' => $this->grupo->idGrupo,
            'idGrupos' => [$this->grupo->idGrupo],
            'cbi' => 'BIEN-OBS',
        ]))->assertStatus(409);

        $bienActual = $bien->fresh();
        $this->assertSame((int) $this->otraSala->idSala, (int) $bienActual->idSala);
        $this->assertSame([(int) $grupoDestino->idGrupo], $bienActual->grupos()->pluck('grupos.idGrupo')->map(fn ($id) => (int) $id)->all());
        $this->assertDatabaseCount('movimientos_bien', 1);
    }

    public function test_editar_no_cambia_la_sala_y_orienta_hacia_trasladar(): void
    {
        $bien = $this->crearBien(['cbi' => 'BIEN-SIN-CAMBIO-SALA']);
        $this->autenticar('Administrador');

        $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'idSala' => $this->otraSala->idSala,
            'cbi' => 'BIEN-SIN-CAMBIO-SALA',
        ]))->assertStatus(409)->assertJsonFragment(['message' => 'La sala de un bien no se cambia al editar. Si el bien se movió, recargue el registro; para cambiarlo de sala use Trasladar en Movimientos.']);

        $this->assertSame((int) $this->sala->idSala, (int) $bien->fresh()->idSala);
    }

    public function test_migraciones_conservan_asociaciones_legacy_de_bienes_y_snapshots(): void
    {
        $bien = $this->crearBien(['cbi' => 'LEGACY-GRUPO-MIGRACION']);
        $personalCoordinador = Personal::create(['apellido' => 'Prueba', 'nombre' => 'Coordinador', 'dni' => '88770001']);
        $personalAsistente = Personal::create(['apellido' => 'Prueba', 'nombre' => 'Asistente', 'dni' => '88770002']);
        $inventario = Inventario::create([
            'idProgramaEstudio' => $this->programa->idProgramaEstudio,
            'idSala' => $this->sala->idSala,
            'serie' => '2026-II', 'numero' => '00998877',
            'idCoordinadorArea' => $personalCoordinador->idPersonal,
            'idAsistenteAreaT1' => $personalAsistente->idPersonal,
            'st_inventario' => 'CERRADO', 'st_registro' => true,
        ]);
        $detalle = Detalle_Inventario::create([
            'idInventario' => $inventario->idInventario,
            'idBien' => $bien->idBien,
            'idGrupo' => $this->grupo->idGrupo,
            'nombreGrupo' => $this->grupo->nombre,
            'idTipo' => $this->tipo->idTipo,
            'nombreTipo' => $this->tipo->nombre,
            'cbi' => $bien->cbi,
            'descripcion' => $bien->descripcion,
            'idEstado' => $this->estado->idEstado,
            'nombreEstado' => $this->estado->nombre,
            'st_registro' => true,
        ]);

        Schema::drop('bien_grupo');
        $bienGrupoMigration = require base_path('database/migrations/2026_11_21_000001_create_bien_grupo_table.php');
        $bienGrupoMigration->up();
        $this->assertDatabaseHas('bien_grupo', ['idBien' => $bien->idBien, 'idGrupo' => $this->grupo->idGrupo]);

        Schema::drop('detalle_inventario_grupos');
        $snapshotMigration = require base_path('database/migrations/2026_11_21_000002_create_detalle_inventario_grupos_table.php');
        $snapshotMigration->up();
        $this->assertDatabaseHas('detalle_inventario_grupos', [
            'idInventarioDetalle' => $detalle->idInventarioDetalle,
            'idGrupo' => $this->grupo->idGrupo,
            'nombreGrupo' => $this->grupo->nombre,
        ]);
    }

    public function test_clave_compuesta_impide_repetir_una_asociacion_bien_grupo(): void
    {
        $bien = $this->crearBien(['cbi' => 'ASOCIACION-UNICA']);
        $this->expectException(QueryException::class);
        \Illuminate\Support\Facades\DB::table('bien_grupo')->insert([
            'idBien' => $bien->idBien,
            'idGrupo' => $this->grupo->idGrupo,
        ]);
    }

    public function test_consulta_de_bien_entrega_relaciones_historicas_inactivas_para_conservarlas_al_editar(): void
    {
        $this->sala->update(['st_registro' => false]);
        $this->grupo->update(['st_registro' => false]);
        $this->tipo->update(['st_registro' => false]);
        $this->estado->update(['st_registro' => false]);
        $this->marca->update(['st_registro' => false]);
        $this->modelo->update(['st_registro' => false]);
        $bien = $this->crearBien(['cbi' => 'RELACIONES-HISTORICAS-SELECTOR']);

        $this->autenticar('Administrador');

        $this->getJson('/bien/obtener?id_bien=' . $bien->idBien)
            ->assertOk()
            ->assertJsonPath('bien.sala.idSala', $this->sala->idSala)
            ->assertJsonPath('bien.grupo.idGrupo', $this->grupo->idGrupo)
            ->assertJsonPath('bien.tipo.idTipo', $this->tipo->idTipo)
            ->assertJsonPath('bien.estado.idEstado', $this->estado->idEstado)
            ->assertJsonPath('bien.marca.idMarca', $this->marca->idMarca)
            ->assertJsonPath('bien.modelo.idModelo', $this->modelo->idModelo);
    }

    public function test_administrador_puede_crear_editar_y_cambiar_estado_de_un_bien(): void
    {
        $this->autenticar('Administrador');

        $this->postJson('/bien/agregar', $this->datosBien(['cbi' => 'BIEN-ADMIN']))->assertOk();
        $bien = Bien::where('cbi', 'BIEN-ADMIN')->firstOrFail();

        $this->assertDatabaseHas('bienes', [
            'idBien' => $bien->idBien,
            'idSala' => $this->sala->idSala,
            'idGrupo' => $this->grupo->idGrupo,
            'cbi' => 'BIEN-ADMIN',
            'st_registro' => true,
        ]);

        $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'cbi' => 'BIEN-ADMIN',
            'descripcion' => 'Descripción actualizada',
        ]))->assertOk();
        $this->assertDatabaseHas('bienes', [
            'idBien' => $bien->idBien,
            'cbi' => 'BIEN-ADMIN',
            'descripcion' => 'Descripción actualizada',
        ]);

        $this->postJson('/bien/eliminar', ['id_bien' => $bien->idBien, 'motivoBaja' => 'DETERIORO'])
            ->assertOk()->assertJsonPath('activo', false);
        $this->assertDatabaseHas('bienes', [
            'idBien' => $bien->idBien,
            'idSala' => $this->sala->idSala,
            'idGrupo' => $this->grupo->idGrupo,
            'st_registro' => false,
        ]);

        $this->postJson('/bien/eliminar', ['id_bien' => $bien->idBien])
            ->assertOk()->assertJsonPath('activo', true);
        $this->assertDatabaseHas('bienes', ['idBien' => $bien->idBien, 'st_registro' => true]);
    }

    public function test_baja_exige_motivo_guarda_trazabilidad_y_se_revierte_si_no_fue_enviada(): void
    {
        $this->autenticar('Administrador');
        $bien = $this->crearBien(['cbi' => 'BAJA-01']);

        $this->postJson('/bien/eliminar', ['id_bien' => $bien->idBien])->assertUnprocessable()->assertJsonValidationErrors('motivoBaja');
        $this->postJson('/bien/eliminar', ['id_bien' => $bien->idBien, 'motivoBaja' => 'OTRO'])->assertUnprocessable()->assertJsonValidationErrors('detalleBaja');
        $this->assertTrue($bien->fresh()->st_registro);

        $this->postJson('/bien/eliminar', ['id_bien' => $bien->idBien, 'motivoBaja' => 'OBSOLESCENCIA'])->assertOk()->assertJsonPath('activo', false);
        $baja = $bien->fresh();
        $this->assertFalse($baja->st_registro);
        $this->assertSame('OBSOLESCENCIA', $baja->motivoBaja);
        $this->assertSame('PENDIENTE', $baja->tramiteBaja);
        $this->assertNotNull($baja->fechaBaja);

        $this->postJson('/bien/eliminar', ['id_bien' => $bien->idBien])->assertOk()->assertJsonPath('activo', true);
        $this->assertNull($bien->fresh()->motivoBaja);

        $this->postJson('/bien/eliminar', ['id_bien' => $bien->idBien, 'motivoBaja' => 'ROBO'])->assertOk();
        $bien->fresh()->update(['tramiteBaja' => 'ENVIADO', 'oficioBaja' => 'OF-123']);
        $this->postJson('/bien/eliminar', ['id_bien' => $bien->idBien])->assertStatus(409);
        $this->assertFalse($bien->fresh()->st_registro);
    }

    public function test_baja_se_rechaza_con_inventario_abierto_en_la_sala(): void
    {
        $this->autenticar('Administrador');
        $bien = $this->crearBien(['cbi' => 'BAJA-02']);
        $this->crearInventario($this->programa, $this->sala, 'ABIERTO');

        $this->postJson('/bien/eliminar', ['id_bien' => $bien->idBien, 'motivoBaja' => 'DETERIORO'])->assertStatus(409);
        $this->assertTrue($bien->fresh()->st_registro);
    }

    public function test_coordinador_y_asistente_pueden_operar_en_sus_programas_asignados(): void
    {
        foreach (['Coordinador de Area', 'Asistente de Sala'] as $indice => $rol) {
            $this->autenticar($rol, [$this->programa->idProgramaEstudio]);
            $cbi = 'BIEN-ROL-' . $indice;

            $this->postJson('/bien/agregar', $this->datosBien(['cbi' => $cbi]))->assertOk();
            $bien = Bien::where('cbi', $cbi)->firstOrFail();
            $this->getJson('/bien/obtener?id_bien=' . $bien->idBien)->assertOk()
                ->assertJsonPath('bien.idBien', $bien->idBien);

            $this->postJson('/bien/editar', $this->datosBien([
                'id' => $bien->idBien,
                'cbi' => $cbi,
                'descripcion' => 'Editado por ' . $rol,
            ]))->assertOk();
            $this->assertDatabaseHas('bienes', [
                'idBien' => $bien->idBien,
                'descripcion' => 'Editado por ' . $rol,
            ]);
        }
    }

    public function test_consulta_solo_lee_y_las_tres_escrituras_directas_quedan_bloqueadas(): void
    {
        $bien = $this->crearBien(['cbi' => 'BIEN-CONSULTA']);
        $this->autenticar('Consulta', [$this->programa->idProgramaEstudio]);

        $this->getJson('/bien/listar')->assertOk()
            ->assertJsonFragment(['idBien' => $bien->idBien]);
        $this->getJson('/bien/obtener?id_bien=' . $bien->idBien)->assertOk();

        $this->postJson('/bien/agregar', $this->datosBien(['cbi' => 'CONSULTA-ADD']))->assertForbidden();
        $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'cbi' => 'BIEN-CONSULTA',
            'descripcion' => 'Intento de edición',
        ]))->assertForbidden();
        $this->postJson('/bien/eliminar', ['id_bien' => $bien->idBien])->assertForbidden();

        $this->assertDatabaseHas('bienes', [
            'idBien' => $bien->idBien,
            'descripcion' => 'Bien de prueba',
            'st_registro' => true,
        ]);
        $this->assertDatabaseMissing('bienes', ['cbi' => 'CONSULTA-ADD']);
    }

    public function test_usuario_con_varios_programas_no_consulta_edita_ni_desactiva_bien_de_otro_programa(): void
    {
        $bienAjeno = $this->crearBien([
            'idSala' => $this->otraSala->idSala,
            'idGrupo' => null,
            'cbi' => 'BIEN-IDOR',
        ]);
        $this->autenticar('Coordinador de Area', [
            $this->programa->idProgramaEstudio,
            $this->programaAdicional->idProgramaEstudio,
        ]);

        $this->getJson('/bien/obtener?id_bien=' . $bienAjeno->idBien)->assertForbidden();
        $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bienAjeno->idBien,
            'idSala' => $this->sala->idSala,
            'idGrupo' => $this->grupo->idGrupo,
            'cbi' => 'BIEN-IDOR',
            'descripcion' => 'Intento IDOR',
        ]))->assertForbidden();
        $this->postJson('/bien/eliminar', ['id_bien' => $bienAjeno->idBien])->assertForbidden();

        $this->assertDatabaseHas('bienes', [
            'idBien' => $bienAjeno->idBien,
            'idSala' => $this->otraSala->idSala,
            'descripcion' => 'Bien de prueba',
            'st_registro' => true,
        ]);
    }

    public function test_no_admite_sala_ajena_o_de_programa_inactivo_en_nuevas_operaciones(): void
    {
        $this->autenticar('Asistente de Sala', [$this->programa->idProgramaEstudio]);

        $this->postJson('/bien/agregar', $this->datosBien([
            'idSala' => $this->otraSala->idSala,
            'idGrupo' => null,
            'cbi' => 'SALA-AJENA',
        ]))->assertForbidden();

        $this->postJson('/bien/agregar', $this->datosBien([
            'idSala' => $this->salaProgramaInactivo->idSala,
            'idGrupo' => null,
            'cbi' => 'SALA-INACTIVA',
        ]))->assertForbidden();

        $this->assertDatabaseMissing('bienes', ['cbi' => 'SALA-AJENA']);
        $this->assertDatabaseMissing('bienes', ['cbi' => 'SALA-INACTIVA']);
    }

    public function test_solo_administrador_puede_editar_un_bien_de_programa_inactivo(): void
    {
        $bien = $this->crearBien([
            'idSala' => $this->salaProgramaInactivo->idSala,
            'idGrupo' => null,
            'cbi' => 'PROG-INACT-01',
        ]);

        $this->autenticar('Administrador');
        $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'idSala' => $this->salaProgramaInactivo->idSala,
            'idGrupo' => null,
            'cbi' => 'PROG-INACT-01',
            'descripcion' => 'Editado por Administrador',
        ]))->assertOk();

        $this->assertDatabaseHas('bienes', [
            'idBien' => $bien->idBien,
            'idSala' => $this->salaProgramaInactivo->idSala,
            'descripcion' => 'Editado por Administrador',
        ]);

        foreach (['Coordinador de Area', 'Asistente de Sala'] as $rol) {
            $this->autenticar($rol, [$this->programaInactivo->idProgramaEstudio]);

            $this->postJson('/bien/editar', $this->datosBien([
                'id' => $bien->idBien,
                'idSala' => $this->salaProgramaInactivo->idSala,
                'idGrupo' => null,
                'cbi' => 'PROG-INACT-01',
                'descripcion' => 'No debe cambiar por ' . $rol,
            ]))->assertUnprocessable()
                ->assertJsonPath('message', 'No se permiten operaciones sobre bienes de un programa inactivo.');

            $this->assertDatabaseHas('bienes', [
                'idBien' => $bien->idBien,
                'idSala' => $this->salaProgramaInactivo->idSala,
                'descripcion' => 'Editado por Administrador',
            ]);
        }

        $this->autenticar('Consulta', [$this->programaInactivo->idProgramaEstudio]);
        $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'idSala' => $this->salaProgramaInactivo->idSala,
            'idGrupo' => null,
            'cbi' => 'PROG-INACT-01',
            'descripcion' => 'No debe cambiar por Consulta',
        ]))->assertForbidden();

        $this->assertDatabaseHas('bienes', [
            'idBien' => $bien->idBien,
            'idSala' => $this->salaProgramaInactivo->idSala,
            'descripcion' => 'Editado por Administrador',
        ]);
    }

    public function test_solo_administrador_puede_crear_bien_sin_sala(): void
    {
        $this->autenticar('Asistente de Sala', [$this->programa->idProgramaEstudio]);
        $this->postJson('/bien/agregar', $this->datosBien([
            'idSala' => null,
            'idGrupo' => null,
            'cbi' => 'SIN-SALA-ASISTENTE',
        ]))->assertForbidden();
        $this->assertDatabaseMissing('bienes', ['cbi' => 'SIN-SALA-ASISTENTE']);

        $this->autenticar('Administrador');
        $this->postJson('/bien/agregar', $this->datosBien([
            'idSala' => null,
            'idGrupo' => null,
            'cbi' => 'SIN-SALA-ADMIN',
        ]))->assertOk();
        $this->assertDatabaseHas('bienes', ['cbi' => 'SIN-SALA-ADMIN', 'idSala' => null, 'idGrupo' => null]);
    }

    public function test_grupo_de_otra_sala_o_inactivo_no_se_acepta(): void
    {
        $grupoAjeno = Grupo::create([
            'idSala' => $this->otraSala->idSala,
            'nombre' => 'Grupo sala ajena',
            'st_registro' => true,
        ]);
        $grupoInactivo = Grupo::create([
            'idSala' => $this->sala->idSala,
            'nombre' => 'Grupo inactivo',
            'st_registro' => false,
        ]);
        $this->autenticar('Administrador');

        $this->postJson('/bien/agregar', $this->datosBien([
            'idGrupo' => $grupoAjeno->idGrupo,
            'cbi' => 'GRUPO-AJENO',
        ]))->assertStatus(422);
        $this->postJson('/bien/agregar', $this->datosBien([
            'idGrupo' => $grupoInactivo->idGrupo,
            'cbi' => 'GRUPO-INACTIVO',
        ]))->assertUnprocessable();

        $this->assertDatabaseMissing('bienes', ['cbi' => 'GRUPO-AJENO']);
        $this->assertDatabaseMissing('bienes', ['cbi' => 'GRUPO-INACTIVO']);
    }

    public function test_editar_bien_no_traslada_la_sala_y_rechaza_sala_ajena(): void
    {
        $grupoDestino = Grupo::create([
            'idSala' => $this->otraSala->idSala,
            'nombre' => 'Grupo destino',
            'st_registro' => true,
        ]);
        $bien = $this->crearBien(['cbi' => 'BIEN-MOVER']);
        $this->autenticar('Coordinador de Area', [
            $this->programa->idProgramaEstudio,
            $this->otroPrograma->idProgramaEstudio,
        ]);

        $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'idSala' => $this->otraSala->idSala,
            'idGrupo' => $grupoDestino->idGrupo,
            'cbi' => 'BIEN-MOVER',
        ]))->assertStatus(409);
        $this->assertDatabaseHas('bienes', [
            'idBien' => $bien->idBien,
            'idSala' => $this->sala->idSala,
            'idGrupo' => $this->grupo->idGrupo,
        ]);

        $this->autenticar('Asistente de Sala', [$this->programa->idProgramaEstudio]);
        $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'idSala' => $this->otraSala->idSala,
            'idGrupo' => $grupoDestino->idGrupo,
            'cbi' => 'BIEN-MOVER',
            'descripcion' => 'Cambio sin acceso al programa actual',
        ]))->assertStatus(409);
        $this->assertDatabaseHas('bienes', [
            'idBien' => $bien->idBien,
            'idSala' => $this->sala->idSala,
            'descripcion' => 'Bien de prueba',
        ]);
    }

    public function test_tipo_y_estado_inactivos_o_inexistentes_no_se_aceptan_como_nuevas_relaciones(): void
    {
        $tipoInactivo = Tipo::create(['nombre' => 'Tipo inactivo', 'st_registro' => false]);
        $estadoInactivo = Estado::create(['nombre' => 'Estado inactivo', 'st_registro' => false]);
        $this->autenticar('Administrador');

        $this->postJson('/bien/agregar', $this->datosBien([
            'idTipo' => $tipoInactivo->idTipo,
            'cbi' => 'TIPO-INACTIVO-NUEVO',
        ]))->assertUnprocessable();
        $this->postJson('/bien/agregar', $this->datosBien([
            'idEstado' => $estadoInactivo->idEstado,
            'cbi' => 'ESTADO-INACTIVO-NUEVO',
        ]))->assertUnprocessable();
        $this->postJson('/bien/agregar', $this->datosBien([
            'idTipo' => 999991,
            'cbi' => 'TIPO-INEXISTENTE',
        ]))->assertUnprocessable();
        $this->postJson('/bien/agregar', $this->datosBien([
            'idEstado' => 999992,
            'cbi' => 'ESTADO-INEXISTENTE',
        ]))->assertUnprocessable();

        $this->assertDatabaseMissing('bienes', ['cbi' => 'TIPO-INACTIVO-NUEVO']);
        $this->assertDatabaseMissing('bienes', ['cbi' => 'ESTADO-INACTIVO-NUEVO']);
        $this->assertDatabaseMissing('bienes', ['cbi' => 'TIPO-INEXISTENTE']);
        $this->assertDatabaseMissing('bienes', ['cbi' => 'ESTADO-INEXISTENTE']);
    }

    public function test_catalogos_eliminados_logicamente_no_se_aceptan_como_relaciones_nuevas(): void
    {
        $tipoEliminado = Tipo::create(['nombre' => 'Tipo eliminado', 'st_registro' => true]);
        $estadoEliminado = Estado::create(['nombre' => 'Estado eliminado', 'st_registro' => true]);
        $marcaEliminada = Marca::create(['nombre' => 'Marca eliminada', 'st_registro' => true]);
        $modeloEliminado = Modelo::create([
            'idMarca' => $this->marca->idMarca,
            'nombre' => 'Modelo eliminado',
            'st_registro' => true,
        ]);
        $tipoEliminado->delete();
        $estadoEliminado->delete();
        $marcaEliminada->delete();
        $modeloEliminado->delete();
        $this->autenticar('Administrador');

        $this->postJson('/bien/agregar', $this->datosBien([
            'idTipo' => $tipoEliminado->idTipo,
            'cbi' => 'TIPO-SOFT-DELETED',
        ]))->assertUnprocessable();
        $this->postJson('/bien/agregar', $this->datosBien([
            'idEstado' => $estadoEliminado->idEstado,
            'cbi' => 'ESTADO-SOFT-DELETED',
        ]))->assertUnprocessable();
        $this->postJson('/bien/agregar', $this->datosBien([
            'idMarca' => $marcaEliminada->idMarca,
            'idModelo' => null,
            'cbi' => 'MARCA-SOFT-DELETED',
        ]))->assertUnprocessable();
        $this->postJson('/bien/agregar', $this->datosBien([
            'idModelo' => $modeloEliminado->idModelo,
            'cbi' => 'MODELO-SOFT-DELETED',
        ]))->assertUnprocessable();

        $bien = $this->crearBien(['cbi' => 'SOFT-DELETED-UPDATE']);
        $intentosEdicion = [
            ['idTipo' => $tipoEliminado->idTipo],
            ['idEstado' => $estadoEliminado->idEstado],
            ['idMarca' => $marcaEliminada->idMarca, 'idModelo' => null],
            ['idModelo' => $modeloEliminado->idModelo],
        ];

        foreach ($intentosEdicion as $cambios) {
            $this->postJson('/bien/editar', $this->datosBien(array_merge([
                'id' => $bien->idBien,
                'cbi' => 'SOFT-DELETED-UPDATE',
            ], $cambios)))->assertUnprocessable();
        }

        $this->assertDatabaseMissing('bienes', ['cbi' => 'TIPO-SOFT-DELETED']);
        $this->assertDatabaseMissing('bienes', ['cbi' => 'ESTADO-SOFT-DELETED']);
        $this->assertDatabaseMissing('bienes', ['cbi' => 'MARCA-SOFT-DELETED']);
        $this->assertDatabaseMissing('bienes', ['cbi' => 'MODELO-SOFT-DELETED']);
        $this->assertDatabaseHas('bienes', [
            'idBien' => $bien->idBien,
            'idTipo' => $this->tipo->idTipo,
            'idEstado' => $this->estado->idEstado,
            'idMarca' => $this->marca->idMarca,
            'idModelo' => $this->modelo->idModelo,
        ]);
    }

    public function test_modelo_debe_corresponder_a_marca_y_ser_activo(): void
    {
        $otraMarca = Marca::create(['nombre' => 'Otra marca']);
        $modeloAjeno = Modelo::create([
            'idMarca' => $otraMarca->idMarca,
            'nombre' => 'Modelo de otra marca',
        ]);
        $modeloInactivo = Modelo::create([
            'idMarca' => $this->marca->idMarca,
            'nombre' => 'Modelo inactivo',
            'st_registro' => false,
        ]);
        $this->autenticar('Administrador');

        $this->postJson('/bien/agregar', $this->datosBien([
            'idModelo' => $modeloAjeno->idModelo,
            'cbi' => 'MODELO-OTRA-MARCA',
        ]))->assertStatus(422);
        $this->postJson('/bien/agregar', $this->datosBien([
            'idModelo' => $modeloInactivo->idModelo,
            'cbi' => 'MODELO-INACTIVO',
        ]))->assertUnprocessable();
        $this->postJson('/bien/agregar', $this->datosBien([
            'idMarca' => null,
            'idModelo' => $this->modelo->idModelo,
            'cbi' => 'MODELO-SIN-MARCA',
        ]))->assertStatus(422);

        $this->assertDatabaseMissing('bienes', ['cbi' => 'MODELO-OTRA-MARCA']);
        $this->assertDatabaseMissing('bienes', ['cbi' => 'MODELO-INACTIVO']);
        $this->assertDatabaseMissing('bienes', ['cbi' => 'MODELO-SIN-MARCA']);
    }

    public function test_marca_y_modelo_pueden_quedar_vacios(): void
    {
        $this->autenticar('Administrador');

        $this->postJson('/bien/agregar', $this->datosBien([
            'idMarca' => null,
            'idModelo' => null,
            'cbi' => 'SIN-MARCA-MODELO',
        ]))->assertOk();

        $this->assertDatabaseHas('bienes', [
            'cbi' => 'SIN-MARCA-MODELO',
            'idMarca' => null,
            'idModelo' => null,
        ]);
    }

    public function test_cbi_duplicado_se_rechaza_y_se_puede_conservar_al_editar(): void
    {
        $bien = $this->crearBien(['cbi' => 'CBI-UNICO']);
        $this->autenticar('Administrador');

        $this->postJson('/bien/agregar', $this->datosBien(['cbi' => 'CBI-UNICO']))
            ->assertUnprocessable()->assertJsonValidationErrors('cbi');
        $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'cbi' => 'CBI-UNICO',
            'descripcion' => 'Actualización conservando CBI',
        ]))->assertOk();

        $this->assertDatabaseHas('bienes', [
            'idBien' => $bien->idBien,
            'cbi' => 'CBI-UNICO',
            'descripcion' => 'Actualización conservando CBI',
        ]);
        $this->assertDatabaseCount('bienes', 1);
    }

    public function test_cbi_vacio_o_null_se_guarda_como_null(): void
    {
        $this->autenticar('Administrador');

        $this->postJson('/bien/agregar', $this->datosBien(['cbi' => null]))->assertOk();
        $this->postJson('/bien/agregar', $this->datosBien(['cbi' => '']))->assertOk();

        $this->assertDatabaseCount('bienes', 2);
        $this->assertDatabaseHas('bienes', ['cbi' => null, 'descripcion' => 'Bien de prueba']);
    }

    public function test_cbi_s_n_se_normaliza_a_null_y_permite_varios_bienes(): void
    {
        $this->autenticar('Administrador');

        foreach (['S/N', ' s/n ', ' S/N '] as $indice => $cbi) {
            $this->postJson('/bien/agregar', $this->datosBien([
                'cbi' => $cbi,
                'descripcion' => 'Bien sin CBI ' . $indice,
            ]))->assertOk();
        }

        $this->assertDatabaseCount('bienes', 3);
        $this->assertSame(3, Bien::query()->whereNull('cbi')->count());
    }

    public function test_editar_cbi_a_s_n_lo_normaliza_y_conserva_un_cbi_real_sin_falso_duplicado(): void
    {
        $bien = $this->crearBien(['cbi' => 'CBI-REAL-UNO']);
        $this->autenticar('Administrador');

        $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'cbi' => '  s/n ',
        ]))->assertOk();
        $this->assertDatabaseHas('bienes', ['idBien' => $bien->idBien, 'cbi' => null]);

        $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'cbi' => 'CBI-REAL-UNO',
        ]))->assertOk();
        $this->assertDatabaseHas('bienes', ['idBien' => $bien->idBien, 'cbi' => 'CBI-REAL-UNO']);
    }

    public function test_cbi_real_de_otro_bien_se_rechaza_y_los_marcadores_no_aprobados_no_se_normalizan(): void
    {
        $existente = $this->crearBien(['cbi' => 'CBI-OCUPADO']);
        $otro = $this->crearBien(['descripcion' => 'Segundo bien']);
        $this->autenticar('Administrador');

        $this->postJson('/bien/editar', $this->datosBien([
            'id' => $otro->idBien,
            'cbi' => 'CBI-OCUPADO',
        ]))->assertUnprocessable()->assertJsonValidationErrors('cbi');

        foreach (['SN', 'S-N'] as $indice => $marcador) {
            $this->postJson('/bien/agregar', $this->datosBien([
                'cbi' => $marcador,
                'descripcion' => 'Marcador literal ' . $indice,
            ]))->assertOk();
            $this->assertDatabaseHas('bienes', ['cbi' => $marcador]);
        }

        $this->assertDatabaseHas('bienes', ['idBien' => $existente->idBien, 'cbi' => 'CBI-OCUPADO']);
    }

    public function test_codigo_patrimonial_s_n_y_vacio_se_guardan_como_ausencia_y_las_otras_formas_se_conservan(): void
    {
        $this->autenticar('Administrador');

        foreach ([' S/N ', '', '   '] as $indice => $codigo) {
            $this->postJson('/bien/agregar', $this->datosBien([
                'codigoPatrimonial' => $codigo,
                'descripcion' => 'Bien sin código patrimonial ' . $indice,
            ]))->assertOk();
        }
        foreach (['SN', 'S-N'] as $indice => $codigo) {
            $this->postJson('/bien/agregar', $this->datosBien([
                'codigoPatrimonial' => $codigo,
                'descripcion' => 'Código literal ' . $indice,
            ]))->assertOk();
            $this->assertDatabaseHas('bienes', ['codigoPatrimonial' => $codigo]);
        }

        $this->assertSame(3, Bien::query()->whereNull('codigoPatrimonial')->count());
        $this->get('/bien/listar')->assertOk()->assertJsonFragment(['codigoPatrimonial' => null]);
    }

    public function test_editar_codigo_patrimonial_a_s_n_lo_normaliza_y_conserva_codigo_real(): void
    {
        $bien = $this->crearBien(['codigoPatrimonial' => 'PATRIMONIAL-001']);
        $this->autenticar('Administrador');

        $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'codigoPatrimonial' => '  s/n ',
        ]))->assertOk();
        $this->assertDatabaseHas('bienes', ['idBien' => $bien->idBien, 'codigoPatrimonial' => null]);

        $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'codigoPatrimonial' => 'PATRIMONIAL-001',
        ]))->assertOk();
        $this->assertDatabaseHas('bienes', ['idBien' => $bien->idBien, 'codigoPatrimonial' => 'PATRIMONIAL-001']);
    }

    public function test_cbi_de_bien_eliminado_logicamente_sigue_reservado(): void
    {
        $bien = $this->crearBien(['cbi' => 'CBI-RESERVADO']);
        $bien->delete();
        $this->autenticar('Administrador');

        $this->postJson('/bien/agregar', $this->datosBien(['cbi' => 'CBI-RESERVADO']))
            ->assertUnprocessable()->assertJsonValidationErrors('cbi');

        $this->assertDatabaseCount('bienes', 1);
        $this->assertSoftDeleted('bienes', ['idBien' => $bien->idBien, 'cbi' => 'CBI-RESERVADO']);
    }

    public function test_editar_otro_campo_conserva_tipo_historico_inactivo(): void
    {
        $this->tipo->update(['st_registro' => false]);
        $bien = $this->crearBien(['idTipo' => $this->tipo->idTipo, 'cbi' => 'TIPO-HISTORICO']);
        $this->autenticar('Administrador');

        $response = $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'idTipo' => $this->tipo->idTipo,
            'cbi' => 'TIPO-HISTORICO',
            'descripcion' => 'Editar sin reemplazar tipo histórico',
        ]));

        $actualizado = Bien::find($bien->idBien);
        $this->assertTrue(
            $response->status() === 200 && $actualizado?->descripcion === 'Editar sin reemplazar tipo histórico',
            'Se esperaba HTTP 200 y persistir el cambio; se recibió HTTP ' . $response->status() . ' y descripción: ' . ($actualizado?->descripcion ?? 'bien no encontrado')
        );

        $this->assertDatabaseHas('bienes', [
            'idBien' => $bien->idBien,
            'idTipo' => $this->tipo->idTipo,
            'descripcion' => 'Editar sin reemplazar tipo histórico',
        ]);
    }

    public function test_editar_otro_campo_conserva_estado_historico_inactivo(): void
    {
        $this->estado->update(['st_registro' => false]);
        $bien = $this->crearBien(['idEstado' => $this->estado->idEstado, 'cbi' => 'ESTADO-HISTORICO']);
        $this->autenticar('Administrador');

        $response = $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'idEstado' => $this->estado->idEstado,
            'cbi' => 'ESTADO-HISTORICO',
            'descripcion' => 'Editar sin reemplazar estado histórico',
        ]));

        $actualizado = Bien::find($bien->idBien);
        $this->assertTrue(
            $response->status() === 200 && $actualizado?->descripcion === 'Editar sin reemplazar estado histórico',
            'Se esperaba HTTP 200 y persistir el cambio; se recibió HTTP ' . $response->status() . ' y descripción: ' . ($actualizado?->descripcion ?? 'bien no encontrado')
        );

        $this->assertDatabaseHas('bienes', [
            'idBien' => $bien->idBien,
            'idEstado' => $this->estado->idEstado,
            'descripcion' => 'Editar sin reemplazar estado histórico',
        ]);
    }

    public function test_editar_otro_campo_conserva_marca_y_modelo_historicos_inactivos(): void
    {
        $this->marca->update(['st_registro' => false]);
        $this->modelo->update(['st_registro' => false]);
        $bien = $this->crearBien([
            'idMarca' => $this->marca->idMarca,
            'idModelo' => $this->modelo->idModelo,
            'cbi' => 'MARCA-MOD-HIST',
        ]);
        $this->autenticar('Administrador');

        $response = $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'idMarca' => $this->marca->idMarca,
            'idModelo' => $this->modelo->idModelo,
            'cbi' => 'MARCA-MOD-HIST',
            'descripcion' => 'Editar sin reemplazar marca y modelo históricos',
        ]));

        $actualizado = Bien::find($bien->idBien);
        $this->assertTrue(
            $response->status() === 200 && $actualizado?->descripcion === 'Editar sin reemplazar marca y modelo históricos',
            'Se esperaba HTTP 200 y persistir el cambio; se recibió HTTP ' . $response->status() . ' y descripción: ' . ($actualizado?->descripcion ?? 'bien no encontrado')
        );

        $this->assertDatabaseHas('bienes', [
            'idBien' => $bien->idBien,
            'idMarca' => $this->marca->idMarca,
            'idModelo' => $this->modelo->idModelo,
            'descripcion' => 'Editar sin reemplazar marca y modelo históricos',
        ]);
    }

    public function test_actualizar_rechaza_cambiar_cualquier_relacion_a_un_catalogo_inactivo(): void
    {
        $bien = $this->crearBien(['cbi' => 'RELACIONES-ACTIVAS']);
        $tipoInactivo = Tipo::create(['nombre' => 'Tipo nuevo inactivo', 'st_registro' => false]);
        $estadoInactivo = Estado::create(['nombre' => 'Estado nuevo inactivo', 'st_registro' => false]);
        $marcaInactiva = Marca::create(['nombre' => 'Marca nueva inactiva', 'st_registro' => false]);
        $modeloParaMarcaInactiva = Modelo::create([
            'idMarca' => $marcaInactiva->idMarca,
            'nombre' => 'Modelo de marca inactiva',
        ]);
        $modeloInactivo = Modelo::create([
            'idMarca' => $this->marca->idMarca,
            'nombre' => 'Modelo nuevo inactivo',
            'st_registro' => false,
        ]);
        $this->autenticar('Administrador');

        $intentos = [
            ['idTipo' => $tipoInactivo->idTipo],
            ['idEstado' => $estadoInactivo->idEstado],
            ['idMarca' => $marcaInactiva->idMarca, 'idModelo' => $modeloParaMarcaInactiva->idModelo],
            ['idModelo' => $modeloInactivo->idModelo],
        ];

        foreach ($intentos as $cambios) {
            $this->postJson('/bien/editar', $this->datosBien(array_merge([
                'id' => $bien->idBien,
                'cbi' => 'RELACIONES-ACTIVAS',
                'descripcion' => 'No debe guardar catálogo inactivo',
            ], $cambios)))->assertUnprocessable();
        }

        $this->assertDatabaseHas('bienes', [
            'idBien' => $bien->idBien,
            'idTipo' => $this->tipo->idTipo,
            'idEstado' => $this->estado->idEstado,
            'idMarca' => $this->marca->idMarca,
            'idModelo' => $this->modelo->idModelo,
            'descripcion' => 'Bien de prueba',
        ]);
    }

    public function test_actualizar_permite_nuevas_relaciones_activas_y_rechaza_modelo_de_otra_marca(): void
    {
        $bien = $this->crearBien(['cbi' => 'RELACIONES-REEMPLAZO']);
        $tipoNuevo = Tipo::create(['nombre' => 'Tipo nuevo activo']);
        $estadoNuevo = Estado::create(['nombre' => 'Estado nuevo activo']);
        $marcaNueva = Marca::create(['nombre' => 'Marca nueva activa']);
        $modeloNuevo = Modelo::create([
            'idMarca' => $marcaNueva->idMarca,
            'nombre' => 'Modelo nuevo activo',
        ]);
        $this->autenticar('Administrador');

        $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'idTipo' => $tipoNuevo->idTipo,
            'idEstado' => $estadoNuevo->idEstado,
            'idMarca' => $marcaNueva->idMarca,
            'idModelo' => $modeloNuevo->idModelo,
            'cbi' => 'RELACIONES-REEMPLAZO',
        ]))->assertOk();

        $this->assertDatabaseHas('bienes', [
            'idBien' => $bien->idBien,
            'idTipo' => $tipoNuevo->idTipo,
            'idEstado' => $estadoNuevo->idEstado,
            'idMarca' => $marcaNueva->idMarca,
            'idModelo' => $modeloNuevo->idModelo,
        ]);

        $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'idTipo' => $tipoNuevo->idTipo,
            'idEstado' => $estadoNuevo->idEstado,
            'idMarca' => $this->marca->idMarca,
            'idModelo' => $modeloNuevo->idModelo,
            'cbi' => 'RELACIONES-REEMPLAZO',
        ]))->assertStatus(422);

        $this->assertDatabaseHas('bienes', [
            'idBien' => $bien->idBien,
            'idMarca' => $marcaNueva->idMarca,
            'idModelo' => $modeloNuevo->idModelo,
        ]);
    }

    public function test_actualizar_permita_quitar_marca_y_modelo_con_null_explicito(): void
    {
        $bien = $this->crearBien(['cbi' => 'RELACIONES-QUITAR']);
        $this->autenticar('Administrador');

        $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'idMarca' => null,
            'idModelo' => null,
            'cbi' => 'RELACIONES-QUITAR',
        ]))->assertOk();

        $this->assertDatabaseHas('bienes', [
            'idBien' => $bien->idBien,
            'idMarca' => null,
            'idModelo' => null,
        ]);
    }

    public function test_actualizar_preserva_marca_y_modelo_historicos_si_los_campos_se_omiten(): void
    {
        $this->marca->update(['st_registro' => false]);
        $this->modelo->update(['st_registro' => false]);
        $bien = $this->crearBien(['cbi' => 'RELACIONES-OMITIDAS']);
        $this->autenticar('Administrador');
        $datos = $this->datosBien([
            'id' => $bien->idBien,
            'cbi' => 'RELACIONES-OMITIDAS',
            'descripcion' => 'Edición con relaciones omitidas',
        ]);
        unset($datos['idMarca'], $datos['idModelo']);

        $this->postJson('/bien/editar', $datos)->assertOk();

        $this->assertDatabaseHas('bienes', [
            'idBien' => $bien->idBien,
            'idMarca' => $this->marca->idMarca,
            'idModelo' => $this->modelo->idModelo,
            'descripcion' => 'Edición con relaciones omitidas',
        ]);
    }

    public function test_actualizar_conserva_relaciones_soft_deleted_historicas_sin_reactivarlas(): void
    {
        $bien = $this->crearBien(['cbi' => 'SOFT-HIST-01']);
        $this->tipo->delete();
        $this->estado->delete();
        $this->marca->delete();
        $this->modelo->delete();
        $this->autenticar('Administrador');

        $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'cbi' => 'SOFT-HIST-01',
            'descripcion' => 'Se conservan las relaciones históricas',
        ]))->assertOk();

        $this->assertDatabaseHas('bienes', [
            'idBien' => $bien->idBien,
            'idTipo' => $this->tipo->idTipo,
            'idEstado' => $this->estado->idEstado,
            'idMarca' => $this->marca->idMarca,
            'idModelo' => $this->modelo->idModelo,
            'descripcion' => 'Se conservan las relaciones históricas',
        ]);
        $this->assertSoftDeleted('tipos', ['idTipo' => $this->tipo->idTipo]);
        $this->assertSoftDeleted('estados', ['idEstado' => $this->estado->idEstado]);
        $this->assertSoftDeleted('marcas', ['idMarca' => $this->marca->idMarca]);
        $this->assertSoftDeleted('modelos', ['idModelo' => $this->modelo->idModelo]);
    }

    public function test_editar_otros_campos_conserva_sala_y_grupo_historicos_inactivos_y_soft_deleted(): void
    {
        $bien = $this->crearBien(['cbi' => 'SALA-GRUPO-HISTORICO']);
        $this->sala->update(['st_registro' => false]);
        $this->grupo->update(['st_registro' => false]);
        $this->autenticar('Administrador');

        $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'cbi' => 'SALA-GRUPO-HISTORICO',
            'descripcion' => 'Conserva sala y grupo inactivos',
        ]))->assertOk();

        $this->sala->delete();
        $this->grupo->delete();

        $this->getJson('/bien/obtener?id_bien=' . $bien->idBien)
            ->assertOk()
            ->assertJsonPath('bien.sala.idSala', $this->sala->idSala)
            ->assertJsonPath('bien.grupo.idGrupo', $this->grupo->idGrupo);

        $this->postJson('/bien/editar', $this->datosBien([
            'id' => $bien->idBien,
            'cbi' => 'SALA-GRUPO-HISTORICO',
            'descripcion' => 'Conserva sala y grupo eliminados',
        ]))->assertOk();

        $this->assertDatabaseHas('bienes', [
            'idBien' => $bien->idBien,
            'idSala' => $this->sala->idSala,
            'idGrupo' => $this->grupo->idGrupo,
            'descripcion' => 'Conserva sala y grupo eliminados',
        ]);
        $this->assertSoftDeleted('salas', ['idSala' => $this->sala->idSala]);
        $this->assertSoftDeleted('grupos', ['idGrupo' => $this->grupo->idGrupo]);
    }

    public function test_estado_inusable_no_desactiva_ni_elimina_el_bien(): void
    {
        $estadoInusable = Estado::create(['nombre' => 'Inusable']);
        $this->autenticar('Administrador');

        $this->postJson('/bien/agregar', $this->datosBien([
            'idEstado' => $estadoInusable->idEstado,
            'cbi' => 'BIEN-INUSABLE',
        ]))->assertOk();

        $this->assertDatabaseHas('bienes', [
            'cbi' => 'BIEN-INUSABLE',
            'idEstado' => $estadoInusable->idEstado,
            'st_registro' => true,
            'deleted_at' => null,
        ]);
    }

    public function test_inventario_lee_los_snapshots_aunque_el_bien_actual_cambie(): void
    {
        $bien = $this->crearBien(['cbi' => 'BIEN-SNAPSHOT']);
        $inventarios = [];
        foreach (['CERRADO', 'ANULADO'] as $indice => $estadoInventario) {
            $inventario = $this->crearInventario($this->programa, $this->sala, $estadoInventario);
            $this->crearDetalleSnapshot($inventario, $bien, [
                'cbi' => 'CBI-SNAPSHOT-' . $indice,
                'descripcion' => 'Snapshot ' . $estadoInventario,
                'nombreTipo' => 'Tipo al inventariar',
                'nombreEstado' => 'Bueno al inventariar',
                'codigoPatrimonial' => 'PATRIMONIAL-SNAPSHOT-' . $indice,
                'color' => 'COLOR-SNAPSHOT-' . $indice,
            ]);
            $inventarios[] = $inventario;
        }
        $bien->update([
            'cbi' => 'CBI-ACTUAL',
            'codigoPatrimonial' => 'PATRIMONIAL-ACTUAL',
            'color' => 'COLOR-ACTUAL',
            'descripcion' => 'Descripción actual del bien',
            'idEstado' => Estado::create(['nombre' => 'Malo actual'])->idEstado,
        ]);
        $this->autenticar('Consulta', [$this->programa->idProgramaEstudio]);

        $this->get('/reporte/imprimir?id_inventario=' . $inventarios[0]->idInventario)
            ->assertOk()
            ->assertSee('Snapshot CERRADO')
            ->assertSee('PATRIMONIAL-SNAPSHOT-0')
            ->assertSee('COLOR-SNAPSHOT-0')
            ->assertDontSee('PATRIMONIAL-ACTUAL')
            ->assertDontSee('COLOR-ACTUAL')
            ->assertDontSee('Descripción actual del bien');

        $excel = $this->get('/reporte/excel?id_inventario=' . $inventarios[0]->idInventario)->assertOk();
        $archivo = tempnam(sys_get_temp_dir(), 'inventario_snapshot_excel_');
        file_put_contents($archivo, $excel->getContent());
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($archivo) === true);
        $strings = $zip->getFromName('xl/sharedStrings.xml');
        $zip->close();
        unlink($archivo);
        $this->assertStringContainsString('PATRIMONIAL-SNAPSHOT-0', (string) $strings);
        $this->assertStringContainsString('COLOR-SNAPSHOT-0', (string) $strings);
        $this->assertStringNotContainsString('PATRIMONIAL-ACTUAL', (string) $strings);
        $this->assertStringNotContainsString('COLOR-ACTUAL', (string) $strings);

        foreach ($inventarios as $indice => $inventario) {
            $response = $this->getJson('/detalleinventario/listar?id_inventario=' . $inventario->idInventario)
                ->assertOk()
                ->assertJsonPath('listar.0.cbi', 'CBI-SNAPSHOT-' . $indice)
                ->assertJsonPath('listar.0.descripcion', 'Snapshot ' . $inventario->st_inventario)
                ->assertJsonPath('listar.0.nombreTipo', 'Tipo al inventariar')
                ->assertJsonPath('listar.0.nombreEstado', 'Bueno al inventariar');

            $this->assertSame('Descripción actual del bien', $response->json('listar.0.bien.descripcion'));
        }
    }

    public function test_usuario_autorizado_puede_consultar_actualizar_y_eliminar_detalle_por_id(): void
    {
        $bien = $this->crearBien(['cbi' => 'DETALLE-ID-AUTORIZADO']);
        $inventario = $this->crearInventario($this->programa, $this->sala, 'ABIERTO');
        $detalle = $this->crearDetalleSnapshot($inventario, $bien, ['nroDRELM' => 'DRELM-ORIGINAL']);
        $this->autenticar('Coordinador de Area', [$this->programa->idProgramaEstudio]);
        \Illuminate\Support\Facades\DB::table('usuario_permisos_bienes')->insert([
            'idUsuario' => (int) session('idUsuario'),
            'accion' => 'inventariar',
            'permitido' => true,
        ]);

        $this->getJson('/detalleinventario/obtener?id_detalle_inventario=' . $detalle->idInventarioDetalle)
            ->assertOk()
            ->assertJsonPath('detalle.idInventarioDetalle', $detalle->idInventarioDetalle);
        $this->postJson('/detalleinventario/editar', [
            'id' => $detalle->idInventarioDetalle,
            'nroDRELM' => 'DRELM-ACTUALIZADO',
        ])->assertOk();
        $this->postJson('/detalleinventario/eliminar', [
            'id_detalle_inventario' => $detalle->idInventarioDetalle,
        ])->assertOk();

        $this->assertDatabaseHas('detalle_inventarios', [
            'idInventarioDetalle' => $detalle->idInventarioDetalle,
            'nroDRELM' => 'DRELM-ACTUALIZADO',
            'st_registro' => false,
        ]);
    }

    public function test_ids_ajenos_e_inexistentes_responden_404_sin_modificar_detalles(): void
    {
        $bien = $this->crearBien(['cbi' => 'DETALLE-ID-AJENO']);
        $inventario = $this->crearInventario($this->programa, $this->sala, 'ABIERTO');
        $detalle = $this->crearDetalleSnapshot($inventario, $bien, ['nroDRELM' => 'DRELM-ORIGINAL']);
        $this->autenticar('Coordinador de Area', [$this->otroPrograma->idProgramaEstudio]);

        $this->getJson('/detalleinventario/obtener?id_detalle_inventario=' . $detalle->idInventarioDetalle)->assertNotFound();
        $this->postJson('/detalleinventario/editar', [
            'id' => $detalle->idInventarioDetalle,
            'nroDRELM' => 'DRELM-AJENO',
        ])->assertNotFound();
        $this->postJson('/detalleinventario/eliminar', [
            'id_detalle_inventario' => $detalle->idInventarioDetalle,
        ])->assertNotFound();

        $this->getJson('/detalleinventario/obtener?id_detalle_inventario=999999')->assertNotFound();
        $this->postJson('/detalleinventario/editar', ['id' => 999999])->assertNotFound();
        $this->postJson('/detalleinventario/eliminar', ['id_detalle_inventario' => 999999])->assertNotFound();

        $this->assertDatabaseHas('detalle_inventarios', [
            'idInventarioDetalle' => $detalle->idInventarioDetalle,
            'nroDRELM' => 'DRELM-ORIGINAL',
            'st_registro' => true,
        ]);
    }

    public function test_consulta_sigue_sin_permisos_para_obtener_actualizar_o_eliminar_detalles(): void
    {
        $bien = $this->crearBien(['cbi' => 'DETALLE-ID-CONSULTA']);
        $inventario = $this->crearInventario($this->programa, $this->sala, 'ABIERTO');
        $detalle = $this->crearDetalleSnapshot($inventario, $bien, ['nroDRELM' => 'DRELM-ORIGINAL']);
        $this->autenticar('Consulta', [$this->programa->idProgramaEstudio]);

        $this->getJson('/detalleinventario/obtener?id_detalle_inventario=' . $detalle->idInventarioDetalle)->assertForbidden();
        $this->postJson('/detalleinventario/editar', [
            'id' => $detalle->idInventarioDetalle,
            'nroDRELM' => 'DRELM-CONSULTA',
        ])->assertForbidden();
        $this->postJson('/detalleinventario/eliminar', [
            'id_detalle_inventario' => $detalle->idInventarioDetalle,
        ])->assertForbidden();
    }

    public function test_agregar_detalle_rechaza_inventario_con_programa_distinto_al_de_sala_y_bien(): void
    {
        $bienPrevio = $this->crearBien([
            'idSala' => $this->otraSala->idSala,
            'idGrupo' => null,
            'cbi' => 'BIEN-SNAPSHOT-PREVIO',
        ]);
        $bien = $this->crearBien([
            'idSala' => $this->otraSala->idSala,
            'idGrupo' => null,
            'cbi' => 'BIEN-PROGRAMA-AJENO',
        ]);
        $inventario = $this->crearInventario($this->programa, $this->otraSala, 'ABIERTO');
        $snapshot = $this->crearDetalleSnapshot($inventario, $bienPrevio, [
            'idGrupo' => null,
            'nombreGrupo' => null,
            'cbi' => 'CBI-SNAPSHOT-PREVIO',
            'descripcion' => 'Snapshot histórico preservado',
        ]);
        $this->autenticar('Coordinador de Area', [$this->programa->idProgramaEstudio]);

        $response = $this->postJson('/detalleinventario/agregar', [
            'idInventario' => $inventario->idInventario,
            'idBien' => $bien->idBien,
        ]);

        $this->assertSame(403, $response->status());
        $this->assertDatabaseCount('detalle_inventarios', 1);
        $this->assertDatabaseMissing('detalle_inventarios', [
            'idInventario' => $inventario->idInventario,
            'idBien' => $bien->idBien,
        ]);
        $this->assertDatabaseHas('detalle_inventarios', [
            'idInventarioDetalle' => $snapshot->idInventarioDetalle,
            'idInventario' => $inventario->idInventario,
            'idBien' => $bienPrevio->idBien,
            'cbi' => 'CBI-SNAPSHOT-PREVIO',
            'descripcion' => 'Snapshot histórico preservado',
        ]);
        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventario->idInventario,
            'idProgramaEstudio' => $this->programa->idProgramaEstudio,
            'idSala' => $this->otraSala->idSala,
        ]);
    }

    public function test_usuario_sin_acceso_al_programa_del_inventario_no_puede_agregar_detalles(): void
    {
        $bien = $this->crearBien([
            'cbi' => 'BIEN-SIN-ACCESO',
        ]);
        $inventario = $this->crearInventario($this->programa, $this->sala, 'ABIERTO');
        $this->autenticar('Coordinador de Area', [$this->otroPrograma->idProgramaEstudio]);

        $this->postJson('/detalleinventario/agregar', [
            'idInventario' => $inventario->idInventario,
            'idBien' => $bien->idBien,
        ])->assertForbidden();

        $this->assertDatabaseCount('detalle_inventarios', 0);
        $this->assertDatabaseMissing('detalle_inventarios', [
            'idInventario' => $inventario->idInventario,
            'idBien' => $bien->idBien,
        ]);
    }

    public function test_agregar_detalle_rechaza_bien_de_una_sala_distinta_a_la_del_inventario(): void
    {
        $bien = $this->crearBien(['cbi' => 'BIEN-OTRA-SALA']);
        $inventario = $this->crearInventario($this->otroPrograma, $this->otraSala, 'ABIERTO');
        $this->autenticar('Coordinador de Area', [$this->otroPrograma->idProgramaEstudio]);
        \Illuminate\Support\Facades\DB::table('usuario_permisos_bienes')->insert([
            'idUsuario' => (int) session('idUsuario'),
            'accion' => 'inventariar',
            'permitido' => true,
        ]);

        $this->postJson('/detalleinventario/agregar', [
            'idInventario' => $inventario->idInventario,
            'idBien' => $bien->idBien,
        ])->assertStatus(422);

        $this->assertDatabaseMissing('detalle_inventarios', [
            'idInventario' => $inventario->idInventario,
            'idBien' => $bien->idBien,
        ]);
    }

    private function crearSala(Programa_Estudio $programa, string $nombre): Sala
    {
        return Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => $nombre,
            'st_registro' => true,
        ]);
    }

    private function crearBien(array $cambios = []): Bien
    {
        return Bien::create(array_merge([
            'idSala' => $this->sala->idSala,
            'idGrupo' => $this->grupo->idGrupo,
            'idTipo' => $this->tipo->idTipo,
            'idEstado' => $this->estado->idEstado,
            'idMarca' => $this->marca->idMarca,
            'idModelo' => $this->modelo->idModelo,
            'cbi' => null,
            'descripcion' => 'Bien de prueba',
            'serieMedida' => null,
            'otrasEspecificaciones' => null,
            'st_registro' => true,
        ], $cambios));
    }

    private function datosBien(array $cambios = []): array
    {
        return array_merge([
            'idSala' => $this->sala->idSala,
            'idGrupo' => $this->grupo->idGrupo,
            'idTipo' => $this->tipo->idTipo,
            'idEstado' => $this->estado->idEstado,
            'idMarca' => $this->marca->idMarca,
            'idModelo' => $this->modelo->idModelo,
            'cbi' => null,
            'descripcion' => 'Bien de prueba',
            'serieMedida' => null,
            'otrasEspecificaciones' => null,
        ], $cambios);
    }

    private function crearInventario(Programa_Estudio $programa, Sala $sala, string $estado): Inventario
    {
        $coordinador = Personal::create([
            'apellido' => 'Coordinador',
            'nombre' => 'Inventario',
            'dni' => (string) random_int(10000000, 99999999),
        ]);
        $asistente = Personal::create([
            'apellido' => 'Asistente',
            'nombre' => 'Inventario',
            'dni' => (string) random_int(10000000, 99999999),
        ]);

        return Inventario::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idSala' => $sala->idSala,
            'serie' => '2026-II',
            'numero' => (string) random_int(10000000, 99999999),
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'st_inventario' => $estado,
            'st_registro' => true,
        ]);
    }

    private function crearDetalleSnapshot(Inventario $inventario, Bien $bien, array $snapshot): Detalle_Inventario
    {
        return Detalle_Inventario::create(array_merge([
            'idInventario' => $inventario->idInventario,
            'idBien' => $bien->idBien,
            'idGrupo' => $bien->idGrupo,
            'nombreGrupo' => $this->grupo->nombre,
            'idTipo' => $bien->idTipo,
            'nombreTipo' => $this->tipo->nombre,
            'cbi' => $bien->cbi,
            'descripcion' => $bien->descripcion,
            'idMarca' => $bien->idMarca,
            'nombreMarca' => $this->marca->nombre,
            'idModelo' => $bien->idModelo,
            'nombreModelo' => $this->modelo->nombre,
            'serieMedida' => $bien->serieMedida,
            'idEstado' => $bien->idEstado,
            'nombreEstado' => $this->estado->nombre,
            'otrasEspecificaciones' => $bien->otrasEspecificaciones,
            'st_registro' => true,
        ], $snapshot));
    }

    private function autenticar(string $rol, array $programas = []): void
    {
        $this->withAuthenticatedSession([
            'nomRol' => $rol,
            'programas' => $programas,
        ]);
    }
}

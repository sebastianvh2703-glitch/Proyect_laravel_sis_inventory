<?php

namespace Tests\Feature;

use App\Models\Bien;
use App\Models\Detalle_Inventario;
use App\Models\Dependencia;
use App\Models\Estado;
use App\Models\Grupo;
use App\Models\Institucion;
use App\Models\Inventario;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Rol;
use App\Models\Sala;
use App\Models\Tipo;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class InventarioEncabezadoSeguridadTest extends TestCase
{
    use RefreshDatabase;

    private Programa_Estudio $programa;
    private Programa_Estudio $programaInactivo;
    private Sala $sala;
    private Sala $otraSala;
    private Sala $salaInactiva;
    private Personal $coordinador;
    private Personal $asistente;
    private Personal $coordinadorInactivo;
    private Personal $asistenteInactivo;
    private Usuario $usuarioCoordinadorInactivo;

    protected function setUp(): void
    {
        parent::setUp();

        $institucion = Institucion::create([
            'ruc' => (string) random_int(10000000000, 99999999999),
            'nombre' => 'Institución pruebas encabezado inventario',
            'direccion' => 'Dirección de prueba',
            'telefono' => '999999999',
            'email' => 'inventarios@example.test',
        ]);

        $this->coordinador = $this->crearPersonal('Coordinador');
        $this->asistente = $this->crearPersonal('Asistente');
        $this->coordinadorInactivo = $this->crearPersonal('Coordinador inactivo');
        $this->asistenteInactivo = $this->crearPersonal('Asistente inactivo');

        $this->programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa activo encabezado',
            'st_registro' => true,
        ]);
        $this->programaInactivo = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa inactivo encabezado',
            'st_registro' => false,
        ]);

        $this->sala = $this->crearSala($this->programa, 'Sala principal');
        $this->otraSala = $this->crearSala($this->programa, 'Sala secundaria');
        $this->salaInactiva = $this->crearSala($this->programaInactivo, 'Sala programa inactivo');

        $this->crearUsuarioResponsable($this->coordinador, 'COORDINADOR DE AREA', $this->programa);
        $this->crearUsuarioResponsable($this->asistente, 'ASISTENTE DE SALA', $this->programa);
        $this->usuarioCoordinadorInactivo = $this->crearUsuarioResponsable(
            $this->coordinadorInactivo,
            'COORDINADOR DE AREA',
            $this->programaInactivo
        );
        $this->crearUsuarioResponsable($this->asistenteInactivo, 'ASISTENTE DE SALA', $this->programaInactivo);
    }

    public function test_actualizar_ignora_serie_y_numero_del_cliente_y_conserva_el_correlativo(): void
    {
        $inventario = $this->crearInventario($this->programa, $this->sala, 'ABIERTO', '00000017');
        $this->crearInventario($this->programa, $this->otraSala, 'CERRADO', '00000088', '2025-I');

        $response = $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/inventario/editar', $this->datosActualizacion($inventario, [
                'serie' => '2025-I',
                'numero' => '00000088',
                'observacion' => 'Actualización permitida sin cambiar correlativo',
            ]));

        $response->assertOk();
        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventario->idInventario,
            'serie' => '2026-II',
            'numero' => '00000017',
            'observacion' => 'Actualización permitida sin cambiar correlativo',
            'st_inventario' => 'ABIERTO',
        ]);
    }

    public function test_actualizar_permite_cambiar_sala_de_inventario_vacio_en_el_mismo_programa(): void
    {
        $inventario = $this->crearInventario($this->programa, $this->sala, 'ABIERTO', '00000018');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/inventario/editar', $this->datosActualizacion($inventario, [
                'idSala' => $this->otraSala->idSala,
            ]))->assertOk();

        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventario->idInventario,
            'idProgramaEstudio' => $this->programa->idProgramaEstudio,
            'idSala' => $this->otraSala->idSala,
        ]);
        $this->assertDatabaseCount('detalle_inventarios', 0);
    }

    public function test_actualizar_rechaza_sala_ocupada_sin_alterar_datos_ni_historial(): void
    {
        $inventario = $this->crearInventario($this->programa, $this->sala, 'ABIERTO', '00000181');
        $inventario->update([
            'nombreCoordinadorArea' => 'Snapshot coordinador original',
            'nombreAsistenteAreaT1' => 'Snapshot asistente original',
            'fechaCierre' => null,
            'fechaAnulacion' => null,
        ]);
        $this->crearInventario($this->programa, $this->otraSala, 'ABIERTO', '00000182');

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/inventario/editar', $this->datosActualizacion($inventario, [
                'idSala' => $this->otraSala->idSala,
            ]))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Ya existe un inventario abierto en esta sala.');

        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventario->idInventario,
            'idSala' => $this->sala->idSala,
            'serie' => '2026-II',
            'numero' => '00000181',
            'st_inventario' => 'ABIERTO',
            'nombreCoordinadorArea' => 'Snapshot coordinador original',
            'nombreAsistenteAreaT1' => 'Snapshot asistente original',
            'fechaCierre' => null,
            'fechaAnulacion' => null,
        ]);
        $this->assertDatabaseCount('inventarios', 2);
        $this->assertDatabaseCount('inventario_reaperturas', 0);
    }

    public function test_actualizar_permite_cambiar_programa_y_sala_de_inventario_vacio_autorizado(): void
    {
        $programaDestino = Programa_Estudio::create([
            'idInstitucion' => Institucion::query()->firstOrFail()->idInstitucion,
            'nombre' => 'Programa destino de inventario',
            'st_registro' => true,
        ]);
        $salaDestino = $this->crearSala($programaDestino, 'Sala destino de inventario');
        $inventario = $this->crearInventario($this->programa, $this->sala, 'ABIERTO', '00000019');

        $this->withAuthenticatedSession([
            'nomRol' => 'Coordinador de Area',
            'programas' => [$this->programa->idProgramaEstudio, $programaDestino->idProgramaEstudio],
        ]);
        $this->permitirInventariar((int) session('idUsuario'));
        $this->postJson('/inventario/editar', $this->datosActualizacion($inventario, [
                'idProgramaEstudio' => $programaDestino->idProgramaEstudio,
                'idSala' => $salaDestino->idSala,
            ]))->assertOk();

        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventario->idInventario,
            'idProgramaEstudio' => $programaDestino->idProgramaEstudio,
            'idSala' => $salaDestino->idSala,
        ]);
        $this->assertDatabaseCount('detalle_inventarios', 0);
    }

    public function test_actualizar_rechaza_sala_que_no_pertenece_al_programa_seleccionado(): void
    {
        $inventario = $this->crearInventario($this->programa, $this->sala, 'ABIERTO', '00000020');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/inventario/editar', $this->datosActualizacion($inventario, [
                'idSala' => $this->salaInactiva->idSala,
            ]))->assertUnprocessable();

        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventario->idInventario,
            'idProgramaEstudio' => $this->programa->idProgramaEstudio,
            'idSala' => $this->sala->idSala,
        ]);
    }

    public function test_actualizar_rechaza_programa_destino_sin_acceso(): void
    {
        $programaDestino = Programa_Estudio::create([
            'idInstitucion' => Institucion::query()->firstOrFail()->idInstitucion,
            'nombre' => 'Programa destino no autorizado',
            'st_registro' => true,
        ]);
        $salaDestino = $this->crearSala($programaDestino, 'Sala destino no autorizada');
        $inventario = $this->crearInventario($this->programa, $this->sala, 'ABIERTO', '00000021');

        $this->withAuthenticatedSession([
            'nomRol' => 'Coordinador de Area',
            'programas' => [$this->programa->idProgramaEstudio],
        ])->postJson('/inventario/editar', $this->datosActualizacion($inventario, [
            'idProgramaEstudio' => $programaDestino->idProgramaEstudio,
            'idSala' => $salaDestino->idSala,
        ]))->assertForbidden();

        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventario->idInventario,
            'idProgramaEstudio' => $this->programa->idProgramaEstudio,
            'idSala' => $this->sala->idSala,
        ]);
    }

    public function test_actualizar_rechaza_cambiar_ubicacion_si_hay_cualquier_detalle(): void
    {
        $programaDestino = Programa_Estudio::create([
            'idInstitucion' => Institucion::query()->firstOrFail()->idInstitucion,
            'nombre' => 'Programa destino con detalle',
            'st_registro' => true,
        ]);
        $salaDestino = $this->crearSala($programaDestino, 'Sala destino con detalle');

        foreach (['activo', 'inactivo', 'eliminado'] as $indice => $tipoDetalle) {
            $inventario = $this->crearInventario(
                $this->programa,
                $this->sala,
                'ABIERTO',
                sprintf('%08d', 22 + $indice)
            );
            $this->crearDetalle($inventario);
            $detalle = Detalle_Inventario::where('idInventario', $inventario->idInventario)->firstOrFail();

            if ($tipoDetalle === 'inactivo') {
                $detalle->update(['st_registro' => false]);
            } elseif ($tipoDetalle === 'eliminado') {
                $detalle->delete();
            }
            $detalleAntes = [
                'idInventarioDetalle' => $detalle->idInventarioDetalle,
                'idInventario' => $inventario->idInventario,
                'idBien' => $detalle->idBien,
                'descripcion' => 'Bien del detalle',
                'st_registro' => $detalle->st_registro,
            ];

            $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
                ->postJson('/inventario/editar', $this->datosActualizacion($inventario, [
                    'idSala' => $this->otraSala->idSala,
                ]))->assertUnprocessable()
                ->assertJsonPath('message', 'No se puede cambiar el programa o la sala porque el inventario ya tiene detalles asociados.');
            $this->postJson('/inventario/editar', $this->datosActualizacion($inventario, [
                'idProgramaEstudio' => $programaDestino->idProgramaEstudio,
                'idSala' => $salaDestino->idSala,
            ]))->assertUnprocessable()
                ->assertJsonPath('message', 'No se puede cambiar el programa o la sala porque el inventario ya tiene detalles asociados.');

            $this->assertDatabaseHas('inventarios', [
                'idInventario' => $inventario->idInventario,
                'idProgramaEstudio' => $this->programa->idProgramaEstudio,
                'idSala' => $this->sala->idSala,
            ]);
            $this->assertSame(1, $inventario->detalles()->withTrashed()->count());
            $this->assertDatabaseHas('detalle_inventarios', $detalleAntes);
            if ($tipoDetalle === 'eliminado') {
                $this->assertSoftDeleted('detalle_inventarios', [
                    'idInventarioDetalle' => $detalle->idInventarioDetalle,
                ]);
            }
        }
    }

    public function test_actualizar_rechaza_cambiar_ubicacion_en_inventarios_cerrados_o_anulados(): void
    {
        foreach (['CERRADO', 'ANULADO'] as $indice => $estado) {
            $inventario = $this->crearInventario(
                $this->programa,
                $this->sala,
                $estado,
                sprintf('%08d', 25 + $indice)
            );

            $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
                ->postJson('/inventario/editar', $this->datosActualizacion($inventario, [
                    'idSala' => $this->otraSala->idSala,
                ]))->assertUnprocessable();

            $this->assertDatabaseHas('inventarios', [
                'idInventario' => $inventario->idInventario,
                'idProgramaEstudio' => $this->programa->idProgramaEstudio,
                'idSala' => $this->sala->idSala,
                'st_inventario' => $estado,
            ]);
        }
    }

    public function test_actualizar_sigue_respetando_permisos_de_rol_en_inventario_vacio(): void
    {
        foreach (['Administrador', 'Coordinador de Area', 'Asistente de Sala'] as $indice => $rol) {
            $inventario = $this->crearInventario(
                $this->programa,
                $this->sala,
                'ABIERTO',
                sprintf('%08d', 27 + $indice)
            );
            $salaDestino = $this->crearSala($this->programa, 'Sala destino rol ' . $rol);
            $this->withAuthenticatedSession([
                'nomRol' => $rol,
                'programas' => [$this->programa->idProgramaEstudio],
            ]);
            if ($rol !== 'Administrador') {
                $this->permitirInventariar((int) session('idUsuario'));
            }
            $this->postJson('/inventario/editar', $this->datosActualizacion($inventario, [
                'idSala' => $salaDestino->idSala,
            ]))->assertOk();

            $this->assertDatabaseHas('inventarios', [
                'idInventario' => $inventario->idInventario,
                'idSala' => $salaDestino->idSala,
            ]);
        }

        $inventarioConsulta = $this->crearInventario($this->programa, $this->sala, 'ABIERTO', '00000030');
        $salaDestinoConsulta = $this->crearSala($this->programa, 'Sala destino consulta');
        $this->withAuthenticatedSession([
            'nomRol' => 'Consulta',
            'programas' => [$this->programa->idProgramaEstudio],
        ])->postJson('/inventario/editar', $this->datosActualizacion($inventarioConsulta, [
            'idSala' => $salaDestinoConsulta->idSala,
        ]))->assertForbidden();
    }

    public function test_inventario_anulado_no_puede_editarse_desactivarse_reabrirse_ni_cambiar_estado(): void
    {
        $inventario = $this->crearInventario($this->programa, $this->sala, 'ANULADO', '00000021');
        $inventario->update(['motivo_anulacion' => 'Motivo histórico de anulación']);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $this->postJson('/inventario/editar', $this->datosActualizacion($inventario, [
            'serie' => '2025-I',
            'numero' => '00000999',
            'observacion' => 'No debe reemplazar la observación histórica',
        ]))->assertUnprocessable();

        $this->postJson('/inventario/eliminar', ['id_inventario' => $inventario->idInventario])
            ->assertUnprocessable();

        foreach (['ABIERTO', 'CERRADO', 'ANULADO'] as $estado) {
            $datos = [
                'id_inventario' => $inventario->idInventario,
                'st_inventario' => $estado,
            ];

            if ($estado === 'ABIERTO') {
                $datos['motivo_reapertura'] = 'Intento de reapertura no permitido';
            }
            if ($estado === 'ANULADO') {
                $datos['motivo_anulacion'] = 'Otro motivo';
            }

            $this->postJson('/inventario/estado', $datos)->assertUnprocessable();
        }

        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventario->idInventario,
            'serie' => '2026-II',
            'numero' => '00000021',
            'observacion' => 'Observación inicial',
            'motivo_anulacion' => 'Motivo histórico de anulación',
            'st_inventario' => 'ANULADO',
            'st_registro' => true,
            'deleted_at' => null,
        ]);
    }

    public function test_coordinador_no_puede_cerrar_ni_anular_inventario_de_programa_inactivo(): void
    {
        $inventario = $this->crearInventario($this->programaInactivo, $this->salaInactiva, 'ABIERTO', '00000031');

        $this->withAuthenticatedSession(['idUsuario' => $this->usuarioCoordinadorInactivo->idUsuario]);

        $this->postJson('/inventario/estado', [
            'id_inventario' => $inventario->idInventario,
            'st_inventario' => 'CERRADO',
        ])->assertUnprocessable();

        $this->postJson('/inventario/estado', [
            'id_inventario' => $inventario->idInventario,
            'st_inventario' => 'ANULADO',
            'motivo_anulacion' => 'Motivo válido para prueba',
        ])->assertUnprocessable();

        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventario->idInventario,
            'serie' => '2026-II',
            'numero' => '00000031',
            'st_inventario' => 'ABIERTO',
            'motivo_anulacion' => null,
            'fechaCierre' => null,
            'fechaAnulacion' => null,
            'st_registro' => true,
        ]);
    }

    public function test_operaciones_permitidas_en_programa_activo_siguen_funcionando(): void
    {
        $inventarioCierre = $this->crearInventario($this->programa, $this->sala, 'ABIERTO', '00000041');
        $inventarioAnulacion = $this->crearInventario($this->programa, $this->otraSala, 'ABIERTO', '00000042');
        $this->crearDetalle($inventarioCierre);

        $usuario = $this->crearUsuarioResponsable($this->crearPersonal('Coordinador autorizado'), 'COORDINADOR DE AREA', $this->programa);
        $this->permitirInventariar($usuario->idUsuario);
        $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario]);

        $this->postJson('/inventario/estado', [
            'id_inventario' => $inventarioCierre->idInventario,
            'st_inventario' => 'CERRADO',
        ])->assertOk();

        $this->postJson('/inventario/estado', [
            'id_inventario' => $inventarioAnulacion->idInventario,
            'st_inventario' => 'ANULADO',
            'motivo_anulacion' => 'Anulación autorizada por prueba',
        ])->assertOk();

        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventarioCierre->idInventario,
            'st_inventario' => 'CERRADO',
        ]);
        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventarioAnulacion->idInventario,
            'st_inventario' => 'ANULADO',
            'motivo_anulacion' => 'Anulación autorizada por prueba',
        ]);
    }

    public function test_no_se_pueden_agregar_detalles_a_inventarios_cerrados_o_anulados(): void
    {
        $cerrado = $this->crearInventario($this->programa, $this->sala, 'CERRADO', '00000043');
        $anulado = $this->crearInventario($this->programa, $this->otraSala, 'ANULADO', '00000044');
        $bienCerrado = $this->crearBienSinDetalle($cerrado);
        $bienAnulado = $this->crearBienSinDetalle($anulado);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        foreach ([[$cerrado, $bienCerrado], [$anulado, $bienAnulado]] as [$inventario, $bien]) {
            $this->postJson('/detalleinventario/agregar', [
                'idInventario' => $inventario->idInventario,
                'idBien' => $bien->idBien,
            ])->assertUnprocessable();

            $this->assertDatabaseMissing('detalle_inventarios', [
                'idInventario' => $inventario->idInventario,
                'idBien' => $bien->idBien,
            ]);
        }
    }

    public function test_switch_de_anulados_inicia_apagado_y_guarda_la_preferencia_en_la_sesion(): void
    {
        $anulado = $this->crearInventario($this->programa, $this->sala, 'ANULADO', '00000045');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $paginaInicial = $this->get('/modulo/inventarios')->assertOk();
        $paginaInicial->assertSee('window.mostrarAnuladosInventario = false', false)
            ->assertDontSee('id="mostrarAnuladosInventario" checked', false);
        $this->getJson('/inventario/listar')->assertOk()->assertJsonFragment([
            'idInventario' => $anulado->idInventario,
            'st_inventario' => 'ANULADO',
        ]);

        $this->postJson('/inventario/preferencia-anulados', ['mostrar_anulados' => true])
            ->assertOk()->assertJsonPath('mostrar_anulados', true)
            ->assertSessionHas('inventarios.mostrar_anulados', true);
        $this->get('/modulo/inventarios')->assertOk()
            ->assertSee('window.mostrarAnuladosInventario = true', false)
            ->assertSee('id="mostrarAnuladosInventario" checked', false);
        $this->getJson('/inventario/listar')->assertOk()->assertJsonFragment([
            'idInventario' => $anulado->idInventario,
            'st_inventario' => 'ANULADO',
        ]);

        $this->postJson('/inventario/preferencia-anulados', ['mostrar_anulados' => false])
            ->assertOk()->assertJsonPath('mostrar_anulados', false)
            ->assertSessionHas('inventarios.mostrar_anulados', false);
        $this->get('/modulo/inventarios')->assertOk()
            ->assertSee('window.mostrarAnuladosInventario = false', false)
            ->assertDontSee('id="mostrarAnuladosInventario" checked', false);
    }

    public function test_sesion_nueva_inicia_switch_de_anulados_apagado(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->get('/modulo/inventarios')->assertOk()
            ->assertSee('window.mostrarAnuladosInventario = false', false)
            ->assertDontSee('id="mostrarAnuladosInventario" checked', false);
    }

    public function test_preferencia_no_cambia_alcance_por_programa_y_excel_omite_anulados(): void
    {
        $autorizado = $this->crearInventario($this->programa, $this->sala, 'ANULADO', '00000046');
        $ajeno = $this->crearInventario($this->programaInactivo, $this->salaInactiva, 'ANULADO', '00000047');
        $abierto = $this->crearInventario($this->programa, $this->otraSala, 'ABIERTO', '00000048');
        $coordinador = $this->crearUsuarioResponsable(
            $this->crearPersonal('Coordinador de alcance'),
            'COORDINADOR DE AREA',
            $this->programa
        );
        $this->withAuthenticatedSession(['idUsuario' => $coordinador->idUsuario]);

        foreach ([false, true] as $mostrarAnulados) {
            $this->postJson('/inventario/preferencia-anulados', [
                'mostrar_anulados' => $mostrarAnulados,
            ])->assertOk();

            $respuesta = $this->getJson('/inventario/listar')->assertOk();
            $respuesta->assertJsonFragment(['idInventario' => $autorizado->idInventario]);
            $respuesta->assertJsonMissing(['idInventario' => $ajeno->idInventario]);
            $this->get('/reporte/excel?id_inventario=' . $autorizado->idInventario)->assertNotFound();
            $this->get('/reporte/excel?id_inventario=' . $ajeno->idInventario)->assertNotFound();
            $excel = $this->get('/reporte/excel?id_inventario=' . $abierto->idInventario)
                ->assertOk()
                ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            $archivo = tempnam(sys_get_temp_dir(), 'inventario_switch_excel_');
            file_put_contents($archivo, $excel->getContent());
            $zip = new \ZipArchive();
            $this->assertTrue($zip->open($archivo) === true);
            $sharedStrings = $zip->getFromName('xl/sharedStrings.xml');
            $zip->close();
            unlink($archivo);
            $this->assertStringContainsString('Sala secundaria', (string) $sharedStrings);
        }

        $javascript = file_get_contents(public_path('js/modulos/inventario.js'));
        $this->assertStringContainsString("return data?.st_inventario !== 'ANULADO';", $javascript);
        $this->assertStringContainsString("settings.aoData[dataIndex]?._aData?.st_inventario !== 'ANULADO'", $javascript);
    }

    public function test_listado_aplica_filtros_de_inventario_individuales_y_combinados(): void
    {
        $internoAbierto = $this->crearInventario($this->programa, $this->sala, 'ABIERTO', '12345678', '2026-I');
        $drelmCerrado = $this->crearInventario($this->programa, $this->otraSala, 'CERRADO', '87654321', '2026-II');
        $drelmCerrado->update(['inventarioDRELM' => true]);
        $anuladoOtroPeriodo = $this->crearInventario($this->programa, $this->sala, 'ANULADO', '00000009', '2025-I');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $casos = [
            [['id_programa_estudio' => $this->programa->idProgramaEstudio], [$internoAbierto, $drelmCerrado, $anuladoOtroPeriodo]],
            [['id_sala' => $this->sala->idSala], [$internoAbierto, $anuladoOtroPeriodo]],
            [['estado' => 'CERRADO'], [$drelmCerrado]],
            [['tipo' => 'INTERNO'], [$internoAbierto, $anuladoOtroPeriodo]],
            [['tipo' => 'DRELM'], [$drelmCerrado]],
            [['periodo' => '2026'], [$internoAbierto, $drelmCerrado]],
            [['periodo' => '2026-I'], [$internoAbierto]],
            [['serie' => '2026-I'], [$internoAbierto, $drelmCerrado]],
            [['numero' => '7654'], [$drelmCerrado]],
            [[
                'id_programa_estudio' => $this->programa->idProgramaEstudio,
                'id_sala' => $this->otraSala->idSala,
                'estado' => 'CERRADO',
                'tipo' => 'DRELM',
                'periodo' => '2026',
                'serie' => '2026-II',
                'numero' => '8765',
            ], [$drelmCerrado]],
        ];

        foreach ($casos as [$filtros, $esperados]) {
            $respuesta = $this->getJson('/inventario/listar?' . http_build_query($filtros))->assertOk();
            $ids = collect($respuesta->json('listar'))->pluck('idInventario')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $esperadosIds = collect($esperados)->pluck('idInventario')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $this->assertSame($esperadosIds, $ids, 'Filtros: ' . json_encode($filtros));
        }

        $limpio = $this->getJson('/inventario/listar')->assertOk();
        $this->assertCount(3, $limpio->json('listar'));
    }

    public function test_listado_no_incrementa_consultas_sql_por_cada_inventario(): void
    {
        $this->crearInventario($this->programa, $this->sala, 'ABIERTO', '00000981');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $medir = false;
        $consultas = 0;
        DB::listen(function (QueryExecuted $consulta) use (&$medir, &$consultas): void {
            if ($medir) $consultas++;
        });

        $medir = true;
        $this->getJson('/inventario/listar')->assertOk()->assertJsonCount(1, 'listar');
        $medir = false;
        $consultasUnaFila = $consultas;

        $this->crearInventario($this->programa, $this->otraSala, 'CERRADO', '00000982');
        $this->crearInventario($this->programa, $this->salaInactiva, 'CERRADO', '00000983');
        $consultas = 0;
        $medir = true;
        $this->getJson('/inventario/listar')->assertOk()->assertJsonCount(3, 'listar');
        $medir = false;

        $this->assertSame($consultasUnaFila, $consultas, 'El número de consultas SQL debe permanecer fijo al crecer de uno a tres registros.');
    }

    public function test_filtros_de_programa_y_sala_respetan_acceso_y_relacion(): void
    {
        $autorizado = $this->crearInventario($this->programa, $this->sala, 'ABIERTO', '00001001');
        $ajeno = $this->crearInventario($this->programaInactivo, $this->salaInactiva, 'ABIERTO', '00001002');
        $coordinadorAutorizado = $this->crearUsuarioResponsable(
            $this->crearPersonal('Coordinador filtro autorizado'),
            'COORDINADOR DE AREA',
            $this->programa
        );
        $this->withAuthenticatedSession(['idUsuario' => $coordinadorAutorizado->idUsuario]);

        $this->getJson('/inventario/listar?id_programa_estudio=' . $this->programaInactivo->idProgramaEstudio)
            ->assertForbidden();
        $this->getJson('/inventario/listar?id_sala=' . $this->salaInactiva->idSala)
            ->assertForbidden();

        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $this->getJson('/inventario/listar?id_programa_estudio=' . $this->programa->idProgramaEstudio . '&id_sala=' . $this->salaInactiva->idSala)
            ->assertUnprocessable();

        $this->withAuthenticatedSession(['idUsuario' => $coordinadorAutorizado->idUsuario]);
        $respuesta = $this->getJson('/inventario/listar')->assertOk();
        $ids = collect($respuesta->json('listar'))->pluck('idInventario')->map(fn ($id) => (int) $id)->all();
        $this->assertContains((int) $autorizado->idInventario, $ids);
        $this->assertNotContains((int) $ajeno->idInventario, $ids);
    }

    public function test_interfaz_combina_filtros_y_conserva_busqueda_paginacion_orden_y_switch(): void
    {
        $javascript = file_get_contents(public_path('js/modulos/inventario.js'));

        foreach ([
            'id_programa_estudio: filterPrograma.val()',
            'id_sala: filterSala.val()',
            'estado: filterEstado.val()',
            'tipo: filterTipo.val()',
            'periodo: filterPeriodo.val()',
            'serie: filterSerie.val()',
            'numero: filterNumero.val()',
            'filterSala.val(\'\');',
            'llenarFiltroSalas($(this).val()).always(listarInventarios)',
            'paging: true',
            'searching: true',
            'ordering: true',
            "mostrarAnuladosSwitch.on('change'",
        ] as $fragmento) {
            $this->assertStringContainsString($fragmento, $javascript);
        }

        $inicioLimpieza = strpos($javascript, 'function volverAlListadoCompleto() {');
        $finLimpieza = strpos($javascript, "$('#btnLimpiarFiltrosInventario').on('click', volverAlListadoCompleto);", $inicioLimpieza);
        $this->assertNotFalse($inicioLimpieza);
        $this->assertNotFalse($finLimpieza);
        $this->assertStringNotContainsString('table.search(', substr($javascript, $inicioLimpieza, $finLimpieza - $inicioLimpieza));
    }

    public function test_creacion_permite_responsables_opcionales_mientras_haya_uno(): void
    {
        $asistenteT2 = $this->crearUsuarioResponsable(
            $this->crearPersonal('Segundo asistente'),
            'ASISTENTE DE SALA',
            $this->programa
        );
        $casos = [
            ['idCoordinadorArea' => $this->coordinador->idPersonal],
            ['idAsistenteAreaT1' => $this->asistente->idPersonal],
            ['idAsistenteAreaT2' => $asistenteT2->idPersonal],
            ['idCoordinadorArea' => $this->coordinador->idPersonal, 'idAsistenteAreaT1' => $this->asistente->idPersonal],
        ];
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        foreach ($casos as $responsables) {
            $sala = $this->crearSala($this->programa, 'Sala ' . Str::random(8));
            $this->postJson('/inventario/agregar', array_merge([
                'idProgramaEstudio' => $this->programa->idProgramaEstudio,
                'idSala' => $sala->idSala,
                'serie' => '2026-II',
                'fechaEntrega' => now()->toDateString(),
            ], $responsables))->assertOk();

            $inventario = Inventario::where('idSala', $sala->idSala)->firstOrFail();
            foreach ([
                'idCoordinadorArea' => 'nombreCoordinadorArea',
                'idAsistenteAreaT1' => 'nombreAsistenteAreaT1',
                'idAsistenteAreaT2' => 'nombreAsistenteAreaT2',
            ] as $campoId => $campoNombre) {
                $this->assertSame(isset($responsables[$campoId]) ? (int) $responsables[$campoId] : null,
                    $inventario->{$campoId} === null ? null : (int) $inventario->{$campoId});
                $this->assertSame(isset($responsables[$campoId]) ? trim((string) $inventario->{$campoNombre}) : null,
                    $inventario->{$campoNombre});
            }
        }
    }

    public function test_creacion_rechaza_inventario_sin_responsables_y_responsable_no_elegible(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $base = [
            'idProgramaEstudio' => $this->programa->idProgramaEstudio,
            'serie' => '2026-II',
            'fechaEntrega' => now()->toDateString(),
        ];
        $salaVacia = $this->crearSala($this->programa, 'Sala vacía');
        $this->postJson('/inventario/agregar', $base + ['idSala' => $salaVacia->idSala])->assertUnprocessable();
        $this->assertDatabaseMissing('inventarios', ['idSala' => $salaVacia->idSala]);

        $personalSinCuenta = $this->crearPersonal('Sin cuenta');
        $salaInvalida = $this->crearSala($this->programa, 'Sala sin cuenta');
        $this->postJson('/inventario/agregar', $base + [
            'idSala' => $salaInvalida->idSala,
            'idCoordinadorArea' => $personalSinCuenta->idPersonal,
        ])->assertUnprocessable();
        $this->assertDatabaseMissing('inventarios', ['idSala' => $salaInvalida->idSala]);

        $cuentaConsulta = $this->crearUsuarioResponsable($this->crearPersonal('Consulta'), 'CONSULTA', $this->programa);
        $salaRol = $this->crearSala($this->programa, 'Sala con rol no válido');
        $this->postJson('/inventario/agregar', $base + [
            'idSala' => $salaRol->idSala,
            'idCoordinadorArea' => $cuentaConsulta->idPersonal,
        ])->assertUnprocessable();
        $this->assertDatabaseMissing('inventarios', ['idSala' => $salaRol->idSala]);

        $usuarioInactivo = $this->crearUsuarioResponsable(
            $this->crearPersonal('Cuenta inactiva'),
            'COORDINADOR DE AREA',
            $this->programa
        );
        $usuarioInactivo->update(['st_registro' => false]);
        $salaCuentaInactiva = $this->crearSala($this->programa, 'Sala cuenta inactiva');
        $this->postJson('/inventario/agregar', $base + [
            'idSala' => $salaCuentaInactiva->idSala,
            'idCoordinadorArea' => $usuarioInactivo->idPersonal,
        ])->assertUnprocessable();
        $this->assertDatabaseMissing('inventarios', ['idSala' => $salaCuentaInactiva->idSala]);

        $salaInactiva = $this->crearSala($this->programa, 'Sala inactiva no crea inventario');
        $salaInactiva->update(['st_registro' => false]);
        $this->postJson('/inventario/agregar', $base + [
            'idSala' => $salaInactiva->idSala,
            'idCoordinadorArea' => $this->coordinador->idPersonal,
        ])->assertUnprocessable();
        $this->assertDatabaseMissing('inventarios', ['idSala' => $salaInactiva->idSala]);
    }

    public function test_actualizar_otros_campos_conserva_responsables_y_snapshots(): void
    {
        $inventario = $this->crearInventario($this->programa, $this->sala, 'ABIERTO', '00000051');
        $inventario->update([
            'nombreCoordinadorArea' => 'Snapshot Coordinador original',
            'nombreAsistenteAreaT1' => 'Snapshot Asistente original',
        ]);
        $this->coordinador->update(['nombre' => 'Nombre actual cambiado']);
        $datos = $this->datosActualizacion($inventario, ['observacion' => 'Solo actualización de observación']);
        unset($datos['idCoordinadorArea'], $datos['idAsistenteAreaT1'], $datos['idAsistenteAreaT2']);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/inventario/editar', $datos)->assertOk();

        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventario->idInventario,
            'idCoordinadorArea' => $this->coordinador->idPersonal,
            'idAsistenteAreaT1' => $this->asistente->idPersonal,
            'nombreCoordinadorArea' => 'Snapshot Coordinador original',
            'nombreAsistenteAreaT1' => 'Snapshot Asistente original',
            'observacion' => 'Solo actualización de observación',
        ]);
    }

    public function test_actualizar_otros_campos_conserva_coordinador_historico_inactivo(): void
    {
        $inventario = $this->crearInventario($this->programa, $this->sala, 'ABIERTO', '00000053');
        $inventario->update(['nombreCoordinadorArea' => 'Snapshot Coordinador histórico']);
        $this->coordinador->update(['st_registro' => false]);
        $datos = $this->datosActualizacion($inventario, ['observacion' => 'Edición sin validar coordinador histórico']);
        unset($datos['idCoordinadorArea'], $datos['idAsistenteAreaT1'], $datos['idAsistenteAreaT2']);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/inventario/editar', $datos)->assertOk();

        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventario->idInventario,
            'idCoordinadorArea' => $this->coordinador->idPersonal,
            'nombreCoordinadorArea' => 'Snapshot Coordinador histórico',
            'observacion' => 'Edición sin validar coordinador histórico',
        ]);
    }

    public function test_actualizar_otros_campos_conserva_asistente_historico_sin_acceso(): void
    {
        $inventario = $this->crearInventario($this->programa, $this->sala, 'ABIERTO', '00000054');
        $inventario->update(['nombreAsistenteAreaT1' => 'Snapshot Asistente histórico']);
        $usuarioAsistente = Usuario::where('idPersonal', $this->asistente->idPersonal)->firstOrFail();
        $usuarioAsistente->usuarioProgramaEstudios()
            ->where('idProgramaEstudio', $this->programa->idProgramaEstudio)
            ->update(['acceso' => false]);
        $datos = $this->datosActualizacion($inventario, ['observacion' => 'Edición sin validar asistente histórico']);
        unset($datos['idCoordinadorArea'], $datos['idAsistenteAreaT1'], $datos['idAsistenteAreaT2']);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/inventario/editar', $datos)->assertOk();

        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventario->idInventario,
            'idAsistenteAreaT1' => $this->asistente->idPersonal,
            'nombreAsistenteAreaT1' => 'Snapshot Asistente histórico',
            'observacion' => 'Edición sin validar asistente histórico',
        ]);
    }

    public function test_reemplazar_responsable_por_personal_no_elegible_es_rechazado(): void
    {
        $inventario = $this->crearInventario($this->programa, $this->sala, 'ABIERTO', '00000055');
        $noElegible = $this->crearPersonal('Personal no elegible');
        $noElegible->update(['st_registro' => false]);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/inventario/editar', $this->datosActualizacion($inventario, [
                'idCoordinadorArea' => $noElegible->idPersonal,
            ]))->assertUnprocessable();

        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventario->idInventario,
            'idCoordinadorArea' => $this->coordinador->idPersonal,
        ]);
    }

    public function test_actualizar_responsable_actualiza_snapshot_y_no_permite_quitar_el_ultimo(): void
    {
        $inventario = $this->crearInventario($this->programa, $this->sala, 'ABIERTO', '00000052');
        $nuevo = $this->crearPersonal('Nuevo Coordinador');
        $this->crearUsuarioResponsable($nuevo, 'COORDINADOR DE AREA', $this->programa);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $this->postJson('/inventario/editar', $this->datosActualizacion($inventario, [
            'idCoordinadorArea' => $nuevo->idPersonal,
        ]))->assertOk();
        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventario->idInventario,
            'idCoordinadorArea' => $nuevo->idPersonal,
            'nombreCoordinadorArea' => 'Nuevo Coordinador Prueba',
            'nombreAsistenteAreaT1' => $inventario->nombreAsistenteAreaT1,
        ]);

        $antes = Inventario::findOrFail($inventario->idInventario)->only([
            'idCoordinadorArea', 'idAsistenteAreaT1', 'idAsistenteAreaT2',
            'nombreCoordinadorArea', 'nombreAsistenteAreaT1', 'nombreAsistenteAreaT2',
        ]);
        $this->postJson('/inventario/editar', $this->datosActualizacion($inventario, [
            'idCoordinadorArea' => null,
            'idAsistenteAreaT1' => null,
            'idAsistenteAreaT2' => null,
        ]))->assertUnprocessable();
        $this->assertDatabaseHas('inventarios', array_merge(['idInventario' => $inventario->idInventario], $antes));
    }

    public function test_consultas_y_reportes_utilizan_snapshots_y_aceptan_inventarios_legacy(): void
    {
        $inventario = $this->crearInventario($this->programa, $this->sala, 'CERRADO', '00000061');
        $inventario->update([
            'nombreCoordinadorArea' => 'Snapshot Coordinador',
            'nombreAsistenteAreaT1' => 'Snapshot Asistente',
        ]);
        $this->coordinador->update(['nombre' => 'Nombre actual que no debe mostrarse']);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        foreach (['/inventario/listar', '/inventario/obtener?id_inventario=' . $inventario->idInventario] as $url) {
            $response = $this->getJson($url)->assertOk();
            $this->assertStringContainsString('Snapshot Coordinador', $response->getContent());
            $this->assertStringNotContainsString('Nombre actual que no debe mostrarse', $response->getContent());
            $this->assertStringNotContainsString('"personal"', $response->getContent());
        }

        $this->get('/reporte/imprimir?id_inventario=' . $inventario->idInventario)
            ->assertOk()->assertSee('Snapshot Coordinador')
            ->assertDontSee('Nombre actual que no debe mostrarse');

        $legacy = $this->crearInventario($this->programa, $this->otraSala, 'CERRADO', '00000062');
        $legacy->update(['nombreCoordinadorArea' => null, 'nombreAsistenteAreaT1' => null]);
        $legacyJson = $this->getJson('/inventario/obtener?id_inventario=' . $legacy->idInventario)->assertOk();
        $this->assertStringNotContainsString('Nombre actual que no debe mostrarse', $legacyJson->getContent());
        $this->get('/reporte/imprimir?id_inventario=' . $legacy->idInventario)
            ->assertOk()->assertSee('No registrado');

        $legacyExcel = $this->get('/reporte/excel?id_inventario=' . $legacy->idInventario)->assertOk();
        $archivoLegacy = tempnam(sys_get_temp_dir(), 'inventario_snapshot_legacy_');
        file_put_contents($archivoLegacy, $legacyExcel->getContent());
        $zipLegacy = new \ZipArchive();
        $this->assertTrue($zipLegacy->open($archivoLegacy) === true);
        $stringsLegacy = $zipLegacy->getFromName('xl/sharedStrings.xml');
        $zipLegacy->close();
        unlink($archivoLegacy);
        $this->assertStringContainsString('No registrado', (string) $stringsLegacy);

        $excel = $this->get('/reporte/excel?id_inventario=' . $inventario->idInventario)->assertOk();
        $archivo = tempnam(sys_get_temp_dir(), 'inventario_snapshot_');
        file_put_contents($archivo, $excel->getContent());
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($archivo) === true);
        $strings = $zip->getFromName('xl/sharedStrings.xml');
        $zip->close();
        unlink($archivo);
        $this->assertStringContainsString('Snapshot Coordinador', (string) $strings);
        $this->assertStringNotContainsString('Nombre actual que no debe mostrarse', (string) $strings);
    }

    public function test_reportes_muestran_varios_grupos_del_snapshot_sin_repetir_el_bien(): void
    {
        $inventario = $this->crearInventario($this->programa, $this->sala, 'CERRADO', '00000991');
        $tipo = Tipo::create(['nombre' => 'Tipo multigrupo reporte']);
        $estado = Estado::create(['nombre' => 'Bueno multigrupo reporte']);
        $grupoUno = Grupo::create(['idSala' => $this->sala->idSala, 'nombre' => 'Grupo reporte uno', 'st_registro' => true]);
        $grupoDos = Grupo::create(['idSala' => $this->sala->idSala, 'nombre' => 'Grupo reporte dos', 'st_registro' => true]);
        $bien = Bien::create([
            'idSala' => $this->sala->idSala,
            'idTipo' => $tipo->idTipo,
            'idEstado' => $estado->idEstado,
            'cbi' => 'REPORTE-MULTIGRUPO-01',
            'descripcion' => 'Bien compartido de reporte',
            'st_registro' => true,
        ]);
        $detalle = Detalle_Inventario::create([
            'idInventario' => $inventario->idInventario,
            'idBien' => $bien->idBien,
            'idTipo' => $tipo->idTipo,
            'nombreTipo' => $tipo->nombre,
            'cbi' => $bien->cbi,
            'descripcion' => $bien->descripcion,
            'idEstado' => $estado->idEstado,
            'nombreEstado' => $estado->nombre,
            'st_registro' => true,
        ]);
        foreach ([$grupoUno, $grupoDos] as $grupo) {
            $detalle->gruposSnapshot()->create(['idGrupo' => $grupo->idGrupo, 'nombreGrupo' => $grupo->nombre]);
        }
        $this->assertSame(1, Detalle_Inventario::where('idInventario', $inventario->idInventario)->where('idBien', $bien->idBien)->count());
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $this->get('/reporte/imprimir?id_inventario=' . $inventario->idInventario)
            ->assertOk()->assertSee('GRUPO REPORTE UNO, GRUPO REPORTE DOS');

        $respuesta = $this->get('/reporte/excel?id_inventario=' . $inventario->idInventario)->assertOk();
        $archivo = tempnam(sys_get_temp_dir(), 'inventario_grupos_snapshot_');
        file_put_contents($archivo, $respuesta->getContent());
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($archivo) === true);
        $strings = $zip->getFromName('xl/sharedStrings.xml');
        $zip->close();
        unlink($archivo);
        $this->assertStringContainsString('GRUPO REPORTE UNO, GRUPO REPORTE DOS', (string) $strings);
        $this->assertSame(1, Detalle_Inventario::where('idInventario', $inventario->idInventario)->where('idBien', $bien->idBien)->count());
    }

    public function test_cierre_y_anulacion_registran_hora_del_servidor_e_ignoran_fechas_cliente(): void
    {
        $cierre = $this->crearInventario($this->programa, $this->sala, 'ABIERTO', '00000071');
        $this->crearDetalle($cierre);
        $anulacion = $this->crearInventario($this->programa, $this->otraSala, 'ABIERTO', '00000072');
        $fechaServidor = \Carbon\Carbon::parse('2026-11-11 10:15:30');
        \Carbon\Carbon::setTestNow($fechaServidor);

        try {
            $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
            $this->postJson('/inventario/estado', [
                'id_inventario' => $cierre->idInventario,
                'st_inventario' => 'CERRADO',
                'fechaCierre' => '2001-01-01 00:00:00',
                'fechaAnulacion' => '2001-01-01 00:00:00',
            ])->assertOk();
            $this->postJson('/inventario/estado', [
                'id_inventario' => $anulacion->idInventario,
                'st_inventario' => 'ANULADO',
                'motivo_anulacion' => 'Motivo válido',
                'fechaCierre' => '2001-01-01 00:00:00',
                'fechaAnulacion' => '2001-01-01 00:00:00',
            ])->assertOk();
        } finally {
            \Carbon\Carbon::setTestNow();
        }

        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $cierre->idInventario,
            'st_inventario' => 'CERRADO',
            'fechaCierre' => '2026-11-11 10:15:30',
            'fechaAnulacion' => null,
        ]);
        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $anulacion->idInventario,
            'st_inventario' => 'ANULADO',
            'fechaCierre' => null,
            'fechaAnulacion' => '2026-11-11 10:15:30',
            'motivo_anulacion' => 'Motivo válido',
        ]);
        $this->get('/reporte/imprimir?id_inventario=' . $cierre->idInventario)
            ->assertOk()->assertSee('11/11/2026');
        $this->get('/reporte/imprimir?id_inventario=' . $anulacion->idInventario)
            ->assertOk()->assertSee('11/11/2026');
        $this->getJson('/reporte/inventarios?id_inventario=' . $anulacion->idInventario)
            ->assertOk()->assertJsonFragment(['st_inventario' => 'ANULADO']);
        $this->get('/reporte/excel?id_inventario=' . $anulacion->idInventario)->assertNotFound();
        $excel = $this->get('/reporte/excel?id_inventario=' . $cierre->idInventario)->assertOk();
        $archivo = tempnam(sys_get_temp_dir(), 'inventario_fechas_');
        file_put_contents($archivo, $excel->getContent());
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($archivo) === true);
        $contenidoStrings = $zip->getFromName('xl/sharedStrings.xml');
        $zip->close();
        unlink($archivo);
        $this->assertStringContainsString('11/11/2026', (string) $contenidoStrings);
    }

    public function test_operaciones_fallidas_no_registran_fechas_de_estado(): void
    {
        $sinDetalles = $this->crearInventario($this->programa, $this->sala, 'ABIERTO', '00000073');
        $sinMotivo = $this->crearInventario($this->programa, $this->otraSala, 'ABIERTO', '00000074');
        $this->crearDetalle($sinMotivo);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $this->postJson('/inventario/estado', [
            'id_inventario' => $sinDetalles->idInventario,
            'st_inventario' => 'CERRADO',
            'fechaCierre' => '2001-01-01 00:00:00',
        ])->assertUnprocessable();
        $this->postJson('/inventario/estado', [
            'id_inventario' => $sinMotivo->idInventario,
            'st_inventario' => 'ANULADO',
            'motivo_anulacion' => 'x',
            'fechaAnulacion' => '2001-01-01 00:00:00',
        ])->assertUnprocessable();

        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $sinDetalles->idInventario,
            'st_inventario' => 'ABIERTO',
            'fechaCierre' => null,
            'fechaAnulacion' => null,
        ]);
        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $sinMotivo->idInventario,
            'st_inventario' => 'ABIERTO',
            'fechaCierre' => null,
            'fechaAnulacion' => null,
        ]);
        $this->assertDatabaseHas('detalle_inventarios', [
            'idInventario' => $sinMotivo->idInventario,
            'st_registro' => true,
        ]);
    }

    public function test_reapertura_conserva_fecha_de_cierre_y_anulado_permanece_inmutable(): void
    {
        $cerrado = $this->crearInventario($this->programa, $this->sala, 'CERRADO', '00000075');
        $cerrado->update(['fechaCierre' => '2026-10-03 08:45:00']);
        $this->crearDetalle($cerrado);
        $anulado = $this->crearInventario($this->programa, $this->otraSala, 'ANULADO', '00000076');
        $anulado->update([
            'fechaCierre' => '2026-10-02 08:00:00',
            'fechaAnulacion' => '2026-10-02 09:00:00',
        ]);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $this->postJson('/inventario/estado', [
            'id_inventario' => $cerrado->idInventario,
            'st_inventario' => 'ABIERTO',
            'motivo_reapertura' => 'Reapertura solicitada con justificación',
        ])->assertOk();
        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $cerrado->idInventario,
            'st_inventario' => 'ABIERTO',
            'fechaCierre' => '2026-10-03 08:45:00',
            'serie' => $cerrado->serie,
            'numero' => $cerrado->numero,
        ]);
        $this->assertDatabaseHas('detalle_inventarios', [
            'idInventario' => $cerrado->idInventario,
            'st_registro' => true,
        ]);

        $this->postJson('/inventario/estado', [
            'id_inventario' => $anulado->idInventario,
            'st_inventario' => 'ABIERTO',
            'motivo_reapertura' => 'Intento inválido de reapertura',
        ])->assertUnprocessable();
        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $anulado->idInventario,
            'st_inventario' => 'ANULADO',
            'fechaCierre' => '2026-10-02 08:00:00',
            'fechaAnulacion' => '2026-10-02 09:00:00',
        ]);
    }

    public function test_reapertura_se_rechaza_si_la_sala_ya_tiene_otro_inventario_abierto(): void
    {
        $cerrado = $this->crearInventario($this->programa, $this->sala, 'CERRADO', '00000183');
        $cerrado->update([
            'fechaCierre' => '2026-11-01 09:30:00',
            'nombreCoordinadorArea' => 'Snapshot coordinador cerrado',
            'nombreAsistenteAreaT1' => 'Snapshot asistente cerrado',
        ]);
        $this->crearInventario($this->programa, $this->sala, 'ABIERTO', '00000184');

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/inventario/estado', [
                'id_inventario' => $cerrado->idInventario,
                'st_inventario' => 'ABIERTO',
                'motivo_reapertura' => 'Reapertura solicitada con justificación',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Ya existe un inventario abierto en esta sala.');

        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $cerrado->idInventario,
            'idSala' => $this->sala->idSala,
            'serie' => '2026-II',
            'numero' => '00000183',
            'st_inventario' => 'CERRADO',
            'nombreCoordinadorArea' => 'Snapshot coordinador cerrado',
            'nombreAsistenteAreaT1' => 'Snapshot asistente cerrado',
            'fechaCierre' => '2026-11-01 09:30:00',
            'fechaAnulacion' => null,
        ]);
        $this->assertDatabaseCount('inventarios', 2);
        $this->assertDatabaseCount('inventario_reaperturas', 0);
    }

    public function test_administrador_puede_reabrir_inventario_de_programa_inactivo(): void
    {
        $inventario = $this->crearInventario($this->programaInactivo, $this->salaInactiva, 'CERRADO', '00000079');
        $administrador = $this->crearUsuarioResponsable(
            $this->crearPersonal('Administrador reabre'),
            'ADMINISTRADOR',
            $this->programa
        );

        $this->withAuthenticatedSession(['idUsuario' => $administrador->idUsuario])
            ->postJson('/inventario/estado', [
                'id_inventario' => $inventario->idInventario,
                'st_inventario' => 'ABIERTO',
                'motivo_reapertura' => 'Reapertura administrativa autorizada',
            ])->assertOk();

        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventario->idInventario,
            'st_inventario' => 'ABIERTO',
        ]);
    }

    public function test_administrador_reabre_inventario_cerrado_de_sala_inactiva_con_trazabilidad_sin_alterar_sala(): void
    {
        $sala = $this->crearSala($this->programa, 'Sala histórica inactiva');
        $sala->update(['st_registro' => false]);
        $inventario = $this->crearInventario($this->programa, $sala, 'CERRADO', '00000191');
        $inventario->update(['fechaCierre' => '2026-11-10 10:15:00']);
        $this->crearDetalle($inventario);
        $otro = $this->crearInventario($this->programa, $this->otraSala, 'CERRADO', '00000192');
        $administrador = $this->crearUsuarioResponsable(
            $this->crearPersonal('Administrador excepción sala inactiva'),
            'ADMINISTRADOR',
            $this->programa
        );
        $motivo = 'Revisión administrativa de inventario histórico';
        $fecha = \Carbon\Carbon::parse('2026-12-03 09:30:00');
        \Carbon\Carbon::setTestNow($fecha);

        try {
            $this->withAuthenticatedSession(['idUsuario' => $administrador->idUsuario])
                ->postJson('/inventario/estado', [
                    'id_inventario' => $inventario->idInventario,
                    'st_inventario' => 'ABIERTO',
                    'motivo_reapertura' => $motivo,
                ])->assertOk();
        } finally {
            \Carbon\Carbon::setTestNow();
        }

        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventario->idInventario,
            'st_inventario' => 'ABIERTO',
            'fechaCierre' => '2026-11-10 10:15:00',
            'idSala' => $sala->idSala,
        ]);
        $this->assertDatabaseHas('salas', [
            'idSala' => $sala->idSala,
            'st_registro' => false,
            'idProgramaEstudio' => $this->programa->idProgramaEstudio,
            'idDependencia' => null,
        ]);
        $this->assertDatabaseHas('inventario_reaperturas', [
            'idInventario' => $inventario->idInventario,
            'idUsuario' => $administrador->idUsuario,
            'estadoAnterior' => 'CERRADO',
            'motivo' => $motivo,
            'fechaReapertura' => '2026-12-03 09:30:00',
        ]);
        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $otro->idInventario,
            'st_inventario' => 'CERRADO',
        ]);
        $this->assertDatabaseCount('inventario_reaperturas', 1);
        $this->assertDatabaseHas('detalle_inventarios', [
            'idInventario' => $inventario->idInventario,
            'st_registro' => true,
        ]);
    }

    public function test_reapertura_de_sala_inactiva_rechaza_roles_no_administradores_y_admin_sin_cuenta_vigente(): void
    {
        $sala = $this->crearSala($this->programa, 'Sala inactiva no autorizada');
        $sala->update(['st_registro' => false]);
        $inventario = $this->crearInventario($this->programa, $sala, 'CERRADO', '00000193');
        $usuarios = [
            $this->crearUsuarioResponsable($this->crearPersonal('Coordinador sala inactiva'), 'COORDINADOR DE AREA', $this->programa),
            $this->crearUsuarioResponsable($this->crearPersonal('Asistente sala inactiva'), 'ASISTENTE DE SALA', $this->programa),
            $this->crearUsuarioResponsable($this->crearPersonal('Consulta sala inactiva'), 'CONSULTA', $this->programa),
        ];

        foreach ($usuarios as $usuario) {
            $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario])
                ->postJson('/inventario/estado', [
                    'id_inventario' => $inventario->idInventario,
                    'st_inventario' => 'ABIERTO',
                    'motivo_reapertura' => 'Intento de reapertura no autorizado',
                ])->assertForbidden();
        }

        $administrador = $this->crearUsuarioResponsable(
            $this->crearPersonal('Administrador cuenta inactiva'),
            'ADMINISTRADOR',
            $this->programa
        );
        $this->withAuthenticatedSession(['idUsuario' => $administrador->idUsuario]);
        $administrador->update(['st_registro' => false]);
        $respuestaInhabilitado = $this->postJson('/inventario/estado', [
            'id_inventario' => $inventario->idInventario,
            'st_inventario' => 'ABIERTO',
            'motivo_reapertura' => 'Intento de administrador inhabilitado',
        ]);
        $this->assertContains($respuestaInhabilitado->getStatusCode(), [302, 403]);

        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventario->idInventario,
            'st_inventario' => 'CERRADO',
        ]);
        $this->assertDatabaseCount('inventario_reaperturas', 0);
    }

    public function test_reapertura_administrativa_rechaza_adscripcion_doble_o_ausente(): void
    {
        $administrador = $this->crearUsuarioResponsable(
            $this->crearPersonal('Administrador adscripción inválida'),
            'ADMINISTRADOR',
            $this->programa
        );
        $doble = $this->crearSala($this->programa, 'Sala doble adscripción');
        $dependencia = Dependencia::create(['nombre' => 'Dependencia sintética', 'st_registro' => true]);
        $doble->update(['idDependencia' => $dependencia->idDependencia, 'st_registro' => false]);
        $sinAdscripcion = $this->crearSala($this->programa, 'Sala sin adscripción');
        $sinAdscripcion->update(['idProgramaEstudio' => null, 'st_registro' => false]);
        $inventarios = [
            $this->crearInventario($this->programa, $doble, 'CERRADO', '00000194'),
            $this->crearInventario($this->programa, $sinAdscripcion, 'CERRADO', '00000195'),
        ];
        $inventarios[1]->update(['idProgramaEstudio' => null]);

        foreach ($inventarios as $inventario) {
            $this->withAuthenticatedSession(['idUsuario' => $administrador->idUsuario])
                ->postJson('/inventario/estado', [
                    'id_inventario' => $inventario->idInventario,
                    'st_inventario' => 'ABIERTO',
                    'motivo_reapertura' => 'Reapertura con adscripción no verificable',
                ])->assertUnprocessable();
            $this->assertDatabaseHas('inventarios', [
                'idInventario' => $inventario->idInventario,
                'st_inventario' => 'CERRADO',
            ]);
        }

        $this->assertDatabaseCount('inventario_reaperturas', 0);
    }

    public function test_administrador_no_puede_cambiar_otro_estado_de_inventario_en_sala_inactiva(): void
    {
        $sala = $this->crearSala($this->programa, 'Sala inactiva sin excepción general');
        $sala->update(['st_registro' => false]);
        $inventario = $this->crearInventario($this->programa, $sala, 'ABIERTO', '00000196');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/inventario/estado', [
                'id_inventario' => $inventario->idInventario,
                'st_inventario' => 'CERRADO',
            ])->assertForbidden();

        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventario->idInventario,
            'st_inventario' => 'ABIERTO',
        ]);
        $this->assertDatabaseCount('inventario_reaperturas', 0);
    }

    public function test_administrador_no_puede_reabrir_un_inventario_inexistente(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/inventario/estado', [
                'id_inventario' => 99999999,
                'st_inventario' => 'ABIERTO',
                'motivo_reapertura' => 'Inventario inexistente para prueba',
            ])->assertUnprocessable();

        $this->assertDatabaseCount('inventario_reaperturas', 0);
    }

    public function test_coordinador_autorizado_reabre_y_queda_registrado_como_actor(): void
    {
        $inventario = $this->crearInventario($this->programa, $this->sala, 'CERRADO', '00000080');
        $inventario->update(['fechaCierre' => '2026-10-04 08:45:00']);
        $coordinador = $this->crearUsuarioResponsable(
            $this->crearPersonal('Coordinador reabre'),
            'COORDINADOR DE AREA',
            $this->programa
        );
        $this->permitirInventariar($coordinador->idUsuario);
        $fechaReapertura = \Carbon\Carbon::parse('2026-11-11 12:30:00');
        \Carbon\Carbon::setTestNow($fechaReapertura);

        try {
            $this->withAuthenticatedSession(['idUsuario' => $coordinador->idUsuario])
                ->postJson('/inventario/estado', [
                    'id_inventario' => $inventario->idInventario,
                    'st_inventario' => 'ABIERTO',
                    'motivo_reapertura' => 'Reapertura por coordinador autorizado',
                ])->assertOk();
        } finally {
            \Carbon\Carbon::setTestNow();
        }

        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventario->idInventario,
            'st_inventario' => 'ABIERTO',
            'fechaCierre' => '2026-10-04 08:45:00',
        ]);
        $this->assertDatabaseHas('inventario_reaperturas', [
            'idInventario' => $inventario->idInventario,
            'idUsuario' => $coordinador->idUsuario,
            'motivo' => 'Reapertura por coordinador autorizado',
            'fechaReapertura' => '2026-11-11 12:30:00',
        ]);
    }

    public function test_coordinador_sin_acceso_asistente_y_consulta_no_pueden_reabrir(): void
    {
        $inventario = $this->crearInventario($this->programa, $this->sala, 'CERRADO', '00000081');
        $coordinadorAjeno = $this->crearUsuarioResponsable(
            $this->crearPersonal('Coordinador ajeno'),
            'COORDINADOR DE AREA',
            $this->programaInactivo
        );
        $asistente = $this->crearUsuarioResponsable(
            $this->crearPersonal('Asistente sin reapertura'),
            'ASISTENTE DE SALA',
            $this->programa
        );
        $consulta = $this->crearUsuarioResponsable(
            $this->crearPersonal('Consulta sin reapertura'),
            'CONSULTA',
            $this->programa
        );

        foreach ([$coordinadorAjeno, $asistente, $consulta] as $usuario) {
            $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario])
                ->postJson('/inventario/estado', [
                    'id_inventario' => $inventario->idInventario,
                    'st_inventario' => 'ABIERTO',
                    'motivo_reapertura' => 'Intento de reapertura no autorizado',
                ])->assertForbidden();
        }

        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventario->idInventario,
            'st_inventario' => 'CERRADO',
        ]);
        $this->assertDatabaseMissing('inventario_reaperturas', [
            'idInventario' => $inventario->idInventario,
        ]);
    }

    public function test_reapertura_rechaza_motivo_vacio_y_no_registra_evento(): void
    {
        $inventario = $this->crearInventario($this->programa, $this->sala, 'CERRADO', '00000082');

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/inventario/estado', [
                'id_inventario' => $inventario->idInventario,
                'st_inventario' => 'ABIERTO',
                'motivo_reapertura' => '',
            ])->assertUnprocessable();

        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventario->idInventario,
            'st_inventario' => 'CERRADO',
        ]);
        $this->assertDatabaseMissing('inventario_reaperturas', [
            'idInventario' => $inventario->idInventario,
        ]);
    }

    public function test_consulta_de_inventario_antiguo_sin_fechas_y_reporte_muestran_estado_neutral(): void
    {
        $inventario = $this->crearInventario($this->programa, $this->sala, 'CERRADO', '00000077');
        $this->crearDetalle($inventario);
        $detalle = Detalle_Inventario::where('idInventario', $inventario->idInventario)->firstOrFail();
        $detalle->bien->update([
            'codigoPatrimonial' => 'PATRIMONIAL-ACTUAL-NO-SNAPSHOT',
            'color' => 'COLOR-ACTUAL-NO-SNAPSHOT',
        ]);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $this->getJson('/inventario/listar')->assertOk()->assertJsonFragment([
            'fechaCierre' => null,
            'fechaAnulacion' => null,
        ]);
        $this->getJson('/inventario/obtener?id_inventario=' . $inventario->idInventario)
            ->assertOk()->assertJsonPath('inventario.fechaCierre', null)
            ->assertJsonPath('inventario.fechaAnulacion', null);
        $this->get('/reporte/imprimir?id_inventario=' . $inventario->idInventario)
            ->assertOk()->assertSee('No registrada')
            ->assertDontSee('PATRIMONIAL-ACTUAL-NO-SNAPSHOT')
            ->assertDontSee('COLOR-ACTUAL-NO-SNAPSHOT');
        $excel = $this->get('/reporte/excel?id_inventario=' . $inventario->idInventario)->assertOk();
        $archivo = tempnam(sys_get_temp_dir(), 'inventario_snapshot_nulo_');
        file_put_contents($archivo, $excel->getContent());
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($archivo) === true);
        $strings = $zip->getFromName('xl/sharedStrings.xml');
        $zip->close();
        unlink($archivo);
        $this->assertStringNotContainsString('PATRIMONIAL-ACTUAL-NO-SNAPSHOT', (string) $strings);
        $this->assertStringNotContainsString('COLOR-ACTUAL-NO-SNAPSHOT', (string) $strings);
    }

    public function test_usuario_sin_permiso_no_puede_registrar_fechas_por_peticion_directa(): void
    {
        $inventario = $this->crearInventario($this->programa, $this->sala, 'ABIERTO', '00000078');
        $this->crearDetalle($inventario);
        $this->withAuthenticatedSession(['nomRol' => 'Consulta'])
            ->postJson('/inventario/estado', [
                'id_inventario' => $inventario->idInventario,
                'st_inventario' => 'CERRADO',
                'fechaCierre' => '2001-01-01 00:00:00',
            ])->assertForbidden();

        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $inventario->idInventario,
            'st_inventario' => 'ABIERTO',
            'fechaCierre' => null,
            'fechaAnulacion' => null,
        ]);
    }

    private function crearPersonal(string $nombre): Personal
    {
        return Personal::create([
            'apellido' => 'Prueba',
            'nombre' => $nombre,
            'dni' => (string) random_int(10000000, 99999999),
            'st_registro' => true,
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

    private function crearUsuarioResponsable(Personal $personal, string $rolNombre, Programa_Estudio $programa): Usuario
    {
        $rol = Rol::firstOrCreate(
            ['nombreRol' => $rolNombre],
            ['descripcion' => 'Rol de pruebas', 'st_registro' => true]
        );

        $usuario = Usuario::create([
            'nickname' => Str::lower(Str::random(16)),
            'password' => Str::random(24),
            'idPersonal' => $personal->idPersonal,
            'idRol' => $rol->idRol,
            'st_registro' => true,
        ]);

        $usuario->usuarioProgramaEstudios()->create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'acceso' => true,
        ]);

        return $usuario;
    }

    private function permitirInventariar(int $idUsuario): void
    {
        DB::table('usuario_permisos_bienes')->insert([
            'idUsuario' => $idUsuario,
            'accion' => 'inventariar',
            'permitido' => true,
        ]);
    }

    private function crearInventario(
        Programa_Estudio $programa,
        Sala $sala,
        string $estado,
        string $numero,
        string $serie = '2026-II'
    ): Inventario {
        $coordinador = $programa->idProgramaEstudio === $this->programaInactivo->idProgramaEstudio
            ? $this->coordinadorInactivo
            : $this->coordinador;
        $asistente = $programa->idProgramaEstudio === $this->programaInactivo->idProgramaEstudio
            ? $this->asistenteInactivo
            : $this->asistente;

        return Inventario::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idSala' => $sala->idSala,
            'serie' => $serie,
            'numero' => $numero,
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'fechaEntrega' => now()->toDateString(),
            'observacion' => 'Observación inicial',
            'st_inventario' => $estado,
            'st_registro' => true,
        ]);
    }

    private function datosActualizacion(Inventario $inventario, array $cambios = []): array
    {
        return array_merge([
            'idInventario' => $inventario->idInventario,
            'idProgramaEstudio' => $inventario->idProgramaEstudio,
            'idSala' => $inventario->idSala,
            'serie' => $inventario->serie,
            'numero' => $inventario->numero,
            'idCoordinadorArea' => $inventario->idCoordinadorArea,
            'idAsistenteAreaT1' => $inventario->idAsistenteAreaT1,
            'idAsistenteAreaT2' => null,
            'fechaEntrega' => $inventario->fechaEntrega?->format('Y-m-d'),
            'observacion' => $inventario->observacion,
            'st_inventario' => 'ABIERTO',
        ], $cambios);
    }

    private function crearDetalle(Inventario $inventario): void
    {
        $tipo = Tipo::create(['nombre' => 'Tipo para cierre ' . Str::random(8)]);
        $estado = Estado::create(['nombre' => 'Bueno ' . Str::random(8)]);
        $bien = Bien::create([
            'idSala' => $inventario->idSala,
            'idTipo' => $tipo->idTipo,
            'idEstado' => $estado->idEstado,
            'descripcion' => 'Bien del detalle',
            'st_registro' => true,
        ]);

        Detalle_Inventario::create([
            'idInventario' => $inventario->idInventario,
            'idBien' => $bien->idBien,
            'idTipo' => $tipo->idTipo,
            'nombreTipo' => $tipo->nombre,
            'descripcion' => $bien->descripcion,
            'idEstado' => $estado->idEstado,
            'nombreEstado' => $estado->nombre,
            'st_registro' => true,
        ]);
    }

    private function crearBienSinDetalle(Inventario $inventario): Bien
    {
        $tipo = Tipo::create(['nombre' => 'Tipo para alta bloqueada ' . Str::random(8)]);
        $estado = Estado::create(['nombre' => 'Bueno ' . Str::random(8)]);

        return Bien::create([
            'idSala' => $inventario->idSala,
            'idTipo' => $tipo->idTipo,
            'idEstado' => $estado->idEstado,
            'descripcion' => 'Bien que no debe agregarse',
            'st_registro' => true,
        ]);
    }
}

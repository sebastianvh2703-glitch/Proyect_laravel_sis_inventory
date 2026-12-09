<?php

namespace Tests\Feature;

use App\Models\Bien;
use App\Models\Dependencia;
use App\Models\Estado;
use App\Models\EstadoOperativoBien;
use App\Models\Grupo;
use App\Models\Institucion;
use App\Models\Inventario;
use App\Models\Marca;
use App\Models\Modelo;
use App\Models\Personal;
use App\Models\PrestamoBien;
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

class CustodiaMovimientosTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;
    private Dependencia $dependenciaAjena;
    private Sala $sala;
    private Sala $salaDestino;
    private Bien $bien;
    private Personal $personal;

    protected function setUp(): void
    {
        parent::setUp();

        $institucion = Institucion::create(['ruc' => '20999999001', 'nombre' => 'Institución sintética de movimientos']);
        Programa_Estudio::create(['idInstitucion' => $institucion->idInstitucion, 'nombre' => 'Programa sintético de prueba', 'st_registro' => true]);
        $this->dependencia = Dependencia::create(['nombre' => 'Dependencia sintética A', 'st_registro' => true]);
        $this->dependenciaAjena = Dependencia::create(['nombre' => 'Dependencia sintética B', 'st_registro' => true]);
        $this->sala = Sala::create(['idDependencia' => $this->dependencia->idDependencia, 'nombre' => 'Ambiente sintético A', 'st_registro' => true]);
        $this->salaDestino = Sala::create(['idDependencia' => $this->dependencia->idDependencia, 'nombre' => 'Ambiente sintético A2', 'st_registro' => true]);
        $tipo = Tipo::create(['nombre' => 'Tipo sintético movimientos']);
        $estado = Estado::create(['nombre' => 'BUENO']);
        $estadoOperativo = EstadoOperativoBien::query()->where('codigo', 'DISPONIBLE')->firstOrFail();
        $this->bien = Bien::create(['idSala' => $this->sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado, 'idEstadoOperativo' => $estadoOperativo->idEstadoOperativo, 'descripcion' => 'Bien sintético para pruebas de custodia']);
        $this->personal = Personal::create(['nombre' => 'Persona', 'apellido' => 'Sintética', 'st_registro' => true]);
    }

    public function test_pantallas_de_custodia_y_unidades_cargan_para_administrador(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        foreach ([
            '/modulo/dependencias',
            '/modulo/movimientos-bienes',
            '/modulo/reportes',
        ] as $ruta) {
            $this->get($ruta)->assertOk();
        }

        $movimientos = $this->get('/modulo/movimientos-bienes')->assertOk();
        $movimientos->assertSee('vendor/datatables/dataTables.bootstrap5.min.css');
        foreach (['tabOperar', 'tabSolicitudes', 'tabSeguimiento', 'tabHistorial', 'areaOperar', 'areaSolicitudes', 'areaSeguimiento', 'areaHistorial', 'modalOperacion'] as $id) {
            $movimientos->assertSee('id="' . $id . '"', false);
        }
        foreach (['frmMovimientoBien', 'frmPrestamoBien', 'detalleAlertasBienes', 'frmFiltroMovimientosBien', 'dtMovimientosBien', 'dtPrestamosBien', 'frmIncidenciaBien', 'frmEstadoOperativoBien', 'frmReactivarBien', 'frmRevertirMovimiento'] as $id) {
            $movimientos->assertSee('id="' . $id . '"', false);
        }
        $movimientos->assertSee('role="tablist"', false)->assertSee('data-bs-toggle="tab"', false);
    }

    public function test_navegacion_de_movimientos_no_expone_controles_de_escritura_a_consulta(): void
    {
        $respuesta = $this->withAuthenticatedSession(['nomRol' => 'Consulta'])
            ->get('/modulo/movimientos-bienes')
            ->assertOk();

        $respuesta->assertSee('id="tabSeguimiento"', false)
            ->assertSee('id="tabHistorial"', false)
            ->assertSee('No tiene operaciones de movimiento o préstamo disponibles.')
            ->assertDontSee('data-abrir-operacion', false)
            ->assertDontSee('id="modalOperacion"', false)
            ->assertDontSee('id="frmMovimientoBien"', false)
            ->assertDontSee('id="frmPrestamoBien"', false)
            ->assertDontSee('id="frmIncidenciaBien"', false)
            ->assertDontSee('id="frmRevertirMovimiento"', false)
            ->assertDontSee('id="frmEstadoOperativoBien"', false)
            ->assertDontSee('id="frmReactivarBien"', false);
    }

    public function test_consulta_conserva_lectura_de_movimientos_y_no_puede_escribir(): void
    {
        foreach ([
            '/movimientos-bienes/opciones',
            '/movimientos-bienes/listar',
            '/movimientos-bienes/prestamos',
            '/movimientos-bienes/alertas',
        ] as $ruta) {
            $this->withAuthenticatedSession(['nomRol' => 'Consulta'])
                ->getJson($ruta)
                ->assertOk();
        }

        $this->withAuthenticatedSession(['nomRol' => 'Consulta'])
            ->postJson('/movimientos-bienes/registrar', [])
            ->assertForbidden();
    }

    public function test_opciones_de_movimientos_incluyen_datos_de_busqueda_de_bienes_con_relaciones_cargadas(): void
    {
        $marca = Marca::create(['nombre' => 'Marca sintética del selector']);
        $modelo = Modelo::create([
            'idMarca' => $marca->idMarca,
            'nombre' => 'Modelo sintético del selector',
        ]);
        $this->bien->update([
            'idMarca' => $marca->idMarca,
            'idModelo' => $modelo->idModelo,
            'cbi' => 'CBI-SELECTOR-01',
            'codigoPatrimonial' => 'PAT-SELECTOR-01',
        ]);

        $respuesta = $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->getJson('/movimientos-bienes/opciones')
            ->assertOk();

        $bien = collect($respuesta->json('bienes'))->firstWhere('idBien', $this->bien->idBien);
        $this->assertNotNull($bien);
        $this->assertSame([
            'idBien', 'etiqueta', 'cbi', 'codigoPatrimonial', 'descripcion', 'marca',
            'modelo', 'idSala', 'nombreSalaActual', 'gruposActuales', 'estadoCodigo', 'enPrestamo', 'idResponsable', 'responsable', 'unidad', 'estadoNombre', 'salaEnInventario',
        ], array_keys($bien));
        $this->assertArrayNotHasKey('estados', $respuesta->json());
        $this->assertSame('CBI-SELECTOR-01', $bien['cbi']);
        $this->assertSame('PAT-SELECTOR-01', $bien['codigoPatrimonial']);
        $this->assertSame('Bien sintético para pruebas de custodia', $bien['descripcion']);
        $this->assertSame('Marca sintética del selector', $bien['marca']);
        $this->assertSame('Modelo sintético del selector', $bien['modelo']);
        $this->assertSame((int) $this->sala->idSala, (int) $bien['idSala']);
        $this->assertArrayHasKey('gruposActuales', $bien);
    }

    public function test_historial_de_movimientos_devuelve_solo_campos_consumidos_por_la_tabla(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/custodio', [
                'idBien' => $this->bien->idBien,
                'idPersonal' => $this->personal->idPersonal,
            ])->assertOk();

        $respuesta = $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->getJson('/movimientos-bienes/listar')
            ->assertOk();
        $movimiento = collect($respuesta->json('listar'))->firstWhere('tipo', 'ENTREGA');

        $this->assertNotNull($movimiento);
        $this->assertSame([
            'idMovimientoBien', 'fechaMovimiento', 'tipo', 'nombreUsuario',
            'referenciaDocumental', 'detalles',
        ], array_keys($movimiento));
        $this->assertArrayNotHasKey('observaciones', $movimiento);
        $this->assertArrayNotHasKey('idUsuario', $movimiento);
        $this->assertArrayNotHasKey('relacionado', $movimiento);

        $detalle = $movimiento['detalles'][0];
        $this->assertSame([
            'idBien', 'bien', 'nombreSalaOrigen', 'nombreSalaDestino',
            'nombrePersonalAnterior', 'nombrePersonalNuevo', 'grupos_snapshot_completo', 'grupos_snapshot',
        ], array_keys($detalle));
        $this->assertSame(['descripcion'], array_keys($detalle['bien']));
        $this->assertSame([], $detalle['grupos_snapshot']);
    }

    public function test_opciones_avisan_de_prestamo_vigente_responsable_y_sala_con_inventario_abierto(): void
    {
        $sesion = $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $antes = collect($sesion->getJson('/movimientos-bienes/opciones')->json('bienes'))->firstWhere('idBien', $this->bien->idBien);
        $this->assertFalse($antes['enPrestamo']);
        $this->assertFalse($antes['salaEnInventario']);
        $this->assertSame('Dependencia sintética A', $antes['unidad']);

        $sesion->postJson('/movimientos-bienes/prestar', [
            'tipoDestinatario' => 'EXTERNO',
            'nombreDestinatarioExterno' => 'Destinatario sintético',
            'entidadExterna' => 'Entidad sintética',
            'fechaPrevistaRetorno' => now()->addDays(2)->toDateString(),
            'bienes' => [$this->bien->idBien],
        ])->assertOk();
        Inventario::create([
            'idProgramaEstudio' => null, 'idDependencia' => $this->dependencia->idDependencia, 'idSala' => $this->sala->idSala,
            'tipoUnidadSnapshot' => 'DEPENDENCIA', 'nombreUnidadSnapshot' => $this->dependencia->nombre,
            'nombreSalaSnapshot' => $this->sala->nombre, 'serie' => '2026-ABIERTO', 'numero' => '90000002',
            'fechaEntrega' => now()->toDateString(), 'st_inventario' => 'ABIERTO', 'st_registro' => true,
        ]);

        $despues = collect($sesion->getJson('/movimientos-bienes/opciones')->json('bienes'))->firstWhere('idBien', $this->bien->idBien);
        $this->assertTrue($despues['enPrestamo']);
        $this->assertTrue($despues['salaEnInventario']);
    }

    public function test_prestamos_y_alertas_devuelven_proyecciones_minimas_para_la_interfaz(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/prestar', [
                'tipoDestinatario' => 'EXTERNO',
                'nombreDestinatarioExterno' => 'Destinatario sintético',
                'entidadExterna' => 'Entidad sintética',
                'fechaPrevistaRetorno' => now()->addDays(2)->toDateString(),
                'bienes' => [$this->bien->idBien],
                'observaciones' => 'Dato que no necesita la tabla.',
            ])->assertOk();

        $bienInvestigacion = Bien::create([
            'idSala' => $this->sala->idSala,
            'idTipo' => $this->bien->idTipo,
            'idEstado' => $this->bien->idEstado,
            'idEstadoOperativo' => EstadoOperativoBien::where('codigo', 'DISPONIBLE')->value('idEstadoOperativo'),
            'descripcion' => 'Bien sintético para alerta de investigación',
            'cbi' => 'CBI-ALERTA-INV-01',
        ]);
        $this->postJson('/movimientos-bienes/incidencia', [
                'idBien' => $bienInvestigacion->idBien,
                'tipo' => 'PERDIDA',
                'descripcion' => 'Incidencia sintética de prueba para alerta.',
            ])->assertOk();
        $incidenciasPaginadas = [];
        for ($i = 0; $i < 100; $i++) {
            $incidenciasPaginadas[] = [
                'idBien' => $bienInvestigacion->idBien,
                'tipo' => 'ROBO',
                'estado' => 'INVESTIGACION',
                'descripcion' => 'Incidencia sintética paginada.',
                'fechaRegistro' => now()->subMinutes(100 - $i)->format('Y-m-d H:i:s'),
            ];
        }
        DB::table('incidencias_bien')->insert($incidenciasPaginadas);

        $bienRevision = Bien::create([
            'idSala' => $this->sala->idSala,
            'idTipo' => $this->bien->idTipo,
            'idEstado' => $this->bien->idEstado,
            'idEstadoOperativo' => EstadoOperativoBien::where('codigo', 'EN_MANTENIMIENTO')->value('idEstadoOperativo'),
            'descripcion' => 'Bien sintético en mantenimiento',
            'cbi' => 'CBI-ALERTA-REV-01',
        ]);

        $prestamo = $this->getJson('/movimientos-bienes/prestamos')
            ->assertOk();
        $filaPrestamo = $prestamo->json('listar.0');
        $this->assertNotNull($filaPrestamo);
        $this->assertSame([
            'idPrestamoBien', 'tipoDestinatario', 'nombreDestinatarioExterno', 'entidadExterna',
            'destinatario_personal', 'fechaPrestamo', 'fechaPrevistaRetorno', 'estado', 'detalles',
        ], array_keys($filaPrestamo));
        $this->assertArrayNotHasKey('observaciones', $filaPrestamo);
        $this->assertArrayNotHasKey('idUsuario', $filaPrestamo);
        $this->assertNull($filaPrestamo['destinatario_personal']);
        $this->assertSame([
            'idPrestamoBienDetalle', 'idBien', 'bien', 'devolucion',
        ], array_keys($filaPrestamo['detalles'][0]));
        $this->assertSame(['cbi', 'descripcion'], array_keys($filaPrestamo['detalles'][0]['bien']));
        $this->assertFalse($filaPrestamo['detalles'][0]['devolucion']);

        $alertas = $this->getJson('/movimientos-bienes/alertas')
            ->assertOk();
        $this->assertSame([
            'porVencer', 'vencidos', 'investigacion', 'revision', 'conteos', 'mas', 'siguientes',
        ], array_keys($alertas->json()));
        $filaPorVencer = $alertas->json('porVencer.0');
        $this->assertSame(['idPrestamoBien', 'fechaPrevistaRetorno', 'estado', 'bienes'], array_keys($filaPorVencer));
        $this->assertSame(['idBien', 'cbi', 'descripcion'], array_keys($filaPorVencer['bienes'][0]));
        $this->assertSame($this->bien->idBien, $filaPorVencer['bienes'][0]['idBien']);
        $alertaPorVencerExacta = $this->getJson('/movimientos-bienes/alertas?' . http_build_query([
                'categoria' => 'porVencer',
                'id' => $filaPrestamo['idPrestamoBien'],
            ]))->assertOk();
        $this->assertSame([$filaPrestamo['idPrestamoBien']], collect($alertaPorVencerExacta->json('porVencer'))->pluck('idPrestamoBien')->all());
        $this->assertSame([], $alertaPorVencerExacta->json('vencidos'));
        $filaIncidencia = $alertas->json('investigacion.0');
        $this->assertSame(['idIncidenciaBien', 'tipo', 'idBien', 'fechaRegistro', 'bien'], array_keys($filaIncidencia));
        $this->assertSame(['idBien', 'cbi', 'descripcion'], array_keys($filaIncidencia['bien']));
        $filaRevision = collect($alertas->json('revision'))->firstWhere('cbi', $bienRevision->cbi);
        $this->assertNotNull($filaRevision);
        $this->assertSame(['idBien', 'cbi', 'descripcion', 'estado_operativo'], array_keys($filaRevision));
        $this->assertSame(['nombre'], array_keys($filaRevision['estado_operativo']));
        $this->assertSame($bienRevision->idBien, $filaRevision['idBien']);
        $this->assertSame(101, $alertas->json('conteos.investigacion'));
        $this->assertCount(100, $alertas->json('investigacion'));
        $this->assertSame(1, $alertas->json('conteos.revision'));
        $paginaIncidencias = $this->getJson('/movimientos-bienes/alertas?' . http_build_query([
                'categoria' => 'investigacion',
                'cursorId' => $alertas->json('siguientes.investigacion.id'),
            ]))
            ->assertOk();
        $this->assertSame(1, count($paginaIncidencias->json('investigacion')));
        $this->assertFalse($paginaIncidencias->json('mas.investigacion'));
        $this->assertSame([], $paginaIncidencias->json('porVencer'));
        $this->assertNull($paginaIncidencias->json('conteos'));

        $alertaRevisionExacta = $this->getJson('/movimientos-bienes/alertas?' . http_build_query([
                'categoria' => 'revision',
                'id' => $bienRevision->idBien,
            ]))->assertOk();
        $this->assertSame([$bienRevision->idBien], collect($alertaRevisionExacta->json('revision'))->pluck('idBien')->all());
        $this->assertSame([], $alertaRevisionExacta->json('porVencer'));
        $this->assertSame([], $alertaRevisionExacta->json('investigacion'));

        $alertaExacta = $this->getJson('/movimientos-bienes/alertas?' . http_build_query([
                'categoria' => 'investigacion',
                'id' => $filaIncidencia['idIncidenciaBien'],
            ]))->assertOk();
        $this->assertCount(1, $alertaExacta->json('investigacion'));
        $this->assertSame($filaIncidencia['idIncidenciaBien'], $alertaExacta->json('investigacion.0.idIncidenciaBien'));

        $prestamoExacto = $this->getJson('/movimientos-bienes/prestamos?idPrestamoBien=' . $filaPrestamo['idPrestamoBien'])
            ->assertOk();
        $this->assertCount(1, $prestamoExacto->json('listar'));
        $this->assertSame($filaPrestamo['idPrestamoBien'], $prestamoExacto->json('listar.0.idPrestamoBien'));
    }

    public function test_respuestas_auxiliares_ocultan_personal_de_otros_ambitos_sin_alterar_snapshots(): void
    {
        $usuarioAjeno = $this->crearUsuarioConDependencias('COORDINADOR DE AREA', [$this->dependenciaAjena->idDependencia]);
        $personalAjeno = $usuarioAjeno->personal;
        $usuarioAutorizado = $this->crearUsuarioConDependencias('COORDINADOR DE AREA', [$this->dependencia->idDependencia]);
        $personalAutorizado = $usuarioAutorizado->personal;

        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $idPrestamoAjeno = $this->registrarPrestamoSintetico([$this->bien]);
        DB::table('prestamos_bien')->where('idPrestamoBien', $idPrestamoAjeno)->update([
            'tipoDestinatario' => 'INTERNO',
            'idPersonalDestinatario' => $personalAjeno->idPersonal,
            'nombreDestinatarioExterno' => null,
        ]);
        $bienAutorizado = $this->crearBienParaAmbito($this->salaDestino);
        $idPrestamoAutorizado = $this->registrarPrestamoSintetico([$bienAutorizado]);
        DB::table('prestamos_bien')->where('idPrestamoBien', $idPrestamoAutorizado)->update([
            'tipoDestinatario' => 'INTERNO',
            'idPersonalDestinatario' => $personalAutorizado->idPersonal,
            'nombreDestinatarioExterno' => null,
        ]);

        $inventario = Inventario::create([
            'idProgramaEstudio' => null,
            'idDependencia' => $this->dependencia->idDependencia,
            'idSala' => $this->sala->idSala,
            'tipoUnidadSnapshot' => 'DEPENDENCIA',
            'nombreUnidadSnapshot' => $this->dependencia->nombre,
            'nombreSalaSnapshot' => $this->sala->nombre,
            'serie' => '2026-PRIVACIDAD',
            'numero' => '90000001',
            'fechaEntrega' => now()->toDateString(),
            'st_inventario' => 'CERRADO',
            'st_registro' => true,
        ]);
        $detalle = \App\Models\Detalle_Inventario::create([
            'idInventario' => $inventario->idInventario,
            'idBien' => $this->bien->idBien,
            'idTipo' => $this->bien->idTipo,
            'nombreTipo' => Tipo::findOrFail($this->bien->idTipo)->nombre,
            'idEstado' => $this->bien->idEstado,
            'nombreEstado' => Estado::findOrFail($this->bien->idEstado)->nombre,
            'descripcion' => $this->bien->descripcion,
            'idCustodioSnapshot' => $personalAjeno->idPersonal,
            'nombreCustodioSnapshot' => 'PERSONAL EXTERNO PRIVADO',
            'st_registro' => true,
            'pcTerminalCrea' => 'TEST',
        ]);

        $bienCustodiaAjena = $this->crearBienParaAmbito($this->sala);
        $this->postJson('/movimientos-bienes/custodio', [
            'idBien' => $bienCustodiaAjena->idBien,
            'idPersonal' => $personalAjeno->idPersonal,
        ])->assertOk();

        $this->withSession(['idUsuario' => $usuarioAutorizado->idUsuario]);
        $bienes = $this->getJson('/bien/listar')->assertOk()->json('listar');
        $bienConCustodiaAjena = collect($bienes)->firstWhere('idBien', $bienCustodiaAjena->idBien);
        $this->assertNull($bienConCustodiaAjena['custodia_vigente']);
        $this->assertStringNotContainsString('PERSONAL EXTERNO PRIVADO', json_encode($bienConCustodiaAjena, JSON_THROW_ON_ERROR));

        $prestamos = $this->getJson('/movimientos-bienes/prestamos')->assertOk()->json('listar');
        $prestamoAjeno = collect($prestamos)->firstWhere('idPrestamoBien', $idPrestamoAjeno);
        $prestamoVisible = collect($prestamos)->firstWhere('idPrestamoBien', $idPrestamoAutorizado);
        $this->assertNotNull($prestamoAjeno);
        $this->assertNull($prestamoAjeno['destinatario_personal']);
        $this->assertSame('Usuario sintético', $prestamoVisible['destinatario_personal']['nombre']);
        $this->assertStringNotContainsString('PERSONAL EXTERNO PRIVADO', json_encode($prestamos, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('idPersonalDestinatario', json_encode($prestamos, JSON_THROW_ON_ERROR));

        $respuestaDetalle = $this->getJson('/detalleinventario/listar?id_inventario=' . $inventario->idInventario)->assertOk();
        $detalleJson = collect($respuestaDetalle->json('listar'))->firstWhere('idInventarioDetalle', $detalle->idInventarioDetalle);
        $this->assertNull($detalleJson['idCustodioSnapshot']);
        $this->assertNull($detalleJson['nombreCustodioSnapshot']);
        $this->assertDatabaseHas('detalle_inventarios', [
            'idInventarioDetalle' => $detalle->idInventarioDetalle,
            'idCustodioSnapshot' => $personalAjeno->idPersonal,
            'nombreCustodioSnapshot' => 'PERSONAL EXTERNO PRIVADO',
        ]);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $prestamosAdmin = $this->getJson('/movimientos-bienes/prestamos')->assertOk()->json('listar');
        $this->assertSame('Usuario sintético', collect($prestamosAdmin)->firstWhere('idPrestamoBien', $idPrestamoAjeno)['destinatario_personal']['nombre']);
        $detalleAdmin = $this->getJson('/detalleinventario/listar?id_inventario=' . $inventario->idInventario)
            ->assertOk()->json('listar.0');
        $this->assertSame($personalAjeno->idPersonal, $detalleAdmin['idCustodioSnapshot']);
        $this->assertSame('PERSONAL EXTERNO PRIVADO', $detalleAdmin['nombreCustodioSnapshot']);
    }

    public function test_devolucion_rechaza_personal_receptor_fuera_del_ambito(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $idPrestamo = $this->registrarPrestamoSintetico([$this->bien]);
        $detalle = \App\Models\PrestamoBienDetalle::query()->where('idPrestamoBien', $idPrestamo)->firstOrFail();
        $usuarioAjeno = $this->crearUsuarioConDependencias('COORDINADOR DE AREA', [$this->dependenciaAjena->idDependencia]);
        $operador = $this->crearUsuarioConDependencias('COORDINADOR DE AREA', [$this->dependencia->idDependencia]);
        DB::table('usuario_permisos_bienes')->insert([
            'idUsuario' => $operador->idUsuario,
            'accion' => 'devolver',
            'permitido' => true,
        ]);

        $this->withSession(['idUsuario' => $operador->idUsuario])
            ->postJson('/movimientos-bienes/devolver', [
                'idPrestamoBienDetalle' => $detalle->idPrestamoBienDetalle,
                'condicionFisica' => 'BUENO',
                'idPersonalRecibe' => $usuarioAjeno->idPersonal,
            ])->assertForbidden();

        $this->assertDatabaseMissing('devoluciones_prestamo_bien', [
            'idPrestamoBienDetalle' => $detalle->idPrestamoBienDetalle,
        ]);
        $this->assertDatabaseHas('prestamos_bien', [
            'idPrestamoBien' => $idPrestamo,
            'estado' => 'VIGENTE',
        ]);
    }

    public function test_seguimiento_filtra_alertas_por_ambito_y_no_se_resuelve_al_leer_una_notificacion(): void
    {
        $administrador = $this->createUserForPersonal(
            Personal::create(['nombre' => 'Admin', 'apellido' => 'Prueba', 'st_registro' => true]),
            'ADMINISTRADOR', []
        );
        $coordinadorPermitido = $this->createUserForPersonal(
            Personal::create(['nombre' => 'Coord', 'apellido' => 'Permitido', 'st_registro' => true]),
            'COORDINADOR DE AREA', []
        );
        $coordinadorAjeno = $this->createUserForPersonal(
            Personal::create(['nombre' => 'Coord', 'apellido' => 'Ajeno', 'st_registro' => true]),
            'COORDINADOR DE AREA', []
        );
        $asistente = $this->createUserForPersonal(
            Personal::create(['nombre' => 'Asistente', 'apellido' => 'Permitido', 'st_registro' => true]),
            'ASISTENTE DE SALA', []
        );
        DB::table('usuario_dependencias')->insert([
            ['idUsuario' => $coordinadorPermitido->idUsuario, 'idDependencia' => $this->dependencia->idDependencia, 'acceso' => true],
            ['idUsuario' => $coordinadorAjeno->idUsuario, 'idDependencia' => $this->dependenciaAjena->idDependencia, 'acceso' => true],
            ['idUsuario' => $asistente->idUsuario, 'idDependencia' => $this->dependencia->idDependencia, 'acceso' => true],
        ]);

        $programa = Programa_Estudio::query()->firstOrFail();
        $coordinadorPrograma = $this->createUserForPersonal(
            Personal::create(['nombre' => 'Coord', 'apellido' => 'Programa', 'st_registro' => true]),
            'COORDINADOR DE AREA', [$programa->idProgramaEstudio]
        );
        $salaPrograma = Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => 'Sala programática de alertas', 'st_registro' => true,
        ]);
        $bienPrograma = Bien::create([
            'idSala' => $salaPrograma->idSala, 'idTipo' => $this->bien->idTipo, 'idEstado' => $this->bien->idEstado,
            'idEstadoOperativo' => EstadoOperativoBien::where('codigo', 'DISPONIBLE')->value('idEstadoOperativo'),
            'descripcion' => 'Bien de programa para alerta',
        ]);
        $incidenciaPrograma = \App\Models\IncidenciaBien::create([
            'idBien' => $bienPrograma->idBien, 'tipo' => 'PERDIDA', 'estado' => 'INVESTIGACION',
            'descripcion' => 'Incidencia sintética de seguimiento.', 'fechaRegistro' => now(),
        ]);
        $incidenciaDependencia = \App\Models\IncidenciaBien::create([
            'idBien' => $this->bien->idBien, 'tipo' => 'ROBO', 'estado' => 'INVESTIGACION',
            'descripcion' => 'Incidencia sintética de seguimiento.', 'fechaRegistro' => now(),
        ]);

        $bienRevision = Bien::create([
            'idSala' => $this->sala->idSala, 'idTipo' => $this->bien->idTipo, 'idEstado' => $this->bien->idEstado,
            'idEstadoOperativo' => EstadoOperativoBien::where('codigo', 'EN_REVISION')->value('idEstadoOperativo'),
            'descripcion' => 'Bien en revisión para seguimiento',
        ]);

        $prestamo = $this->withSession(['idUsuario' => $administrador->idUsuario])
            ->postJson('/movimientos-bienes/prestar', [
                'tipoDestinatario' => 'EXTERNO', 'nombreDestinatarioExterno' => 'Préstamo sintético',
                'fechaPrevistaRetorno' => now()->addDays(2)->toDateString(), 'bienes' => [$bienPrograma->idBien],
            ])->assertOk()->json('idPrestamoBien');

        $admin = $this->withSession(['idUsuario' => $administrador->idUsuario])
            ->getJson('/movimientos-bienes/alertas')->assertOk();
        $this->assertSame($prestamo, $admin->json('porVencer.0.idPrestamoBien'));
        $this->assertEqualsCanonicalizing(
            [$incidenciaPrograma->idIncidenciaBien, $incidenciaDependencia->idIncidenciaBien],
            collect($admin->json('investigacion'))->pluck('idIncidenciaBien')->all()
        );

        $consultasAmbito = ['programas' => 0, 'dependencias' => 0];
        $contarConsultasAmbito = true;
        DB::listen(function (QueryExecuted $consulta) use (&$consultasAmbito, &$contarConsultasAmbito): void {
            if (!$contarConsultasAmbito) return;
            $sql = strtolower($consulta->sql);
            if (str_contains($sql, 'usuario_programaestudios')) $consultasAmbito['programas']++;
            if (str_contains($sql, 'usuario_dependencias')) $consultasAmbito['dependencias']++;
        });
        $coordinadorRespuesta = $this->withSession(['idUsuario' => $coordinadorPermitido->idUsuario])
            ->getJson('/movimientos-bienes/alertas')->assertOk();
        $contarConsultasAmbito = false;
        $this->assertSame(['programas' => 1, 'dependencias' => 1], $consultasAmbito);
        $this->assertSame([], $coordinadorRespuesta->json('porVencer'));
        $this->assertSame([$incidenciaDependencia->idIncidenciaBien], collect($coordinadorRespuesta->json('investigacion'))->pluck('idIncidenciaBien')->all());
        $coordinadorRespuesta->assertJsonCount(1, 'revision');

        $respuestaPrograma = $this->withSession(['idUsuario' => $coordinadorPrograma->idUsuario])
            ->getJson('/movimientos-bienes/alertas')->assertOk();
        $this->assertSame($prestamo, $respuestaPrograma->json('porVencer.0.idPrestamoBien'));
        $this->assertSame([$incidenciaPrograma->idIncidenciaBien], collect($respuestaPrograma->json('investigacion'))->pluck('idIncidenciaBien')->all());
        $respuestaPrograma->assertJsonCount(0, 'revision');

        $this->withSession(['idUsuario' => $coordinadorPermitido->idUsuario])
            ->getJson('/movimientos-bienes/alertas?' . http_build_query(['categoria' => 'investigacion', 'id' => $incidenciaPrograma->idIncidenciaBien]))
            ->assertOk()->assertJsonCount(0, 'investigacion');
        $this->withSession(['idUsuario' => $coordinadorAjeno->idUsuario])
            ->getJson('/movimientos-bienes/alertas')->assertOk()
            ->assertJsonCount(0, 'porVencer')->assertJsonCount(0, 'investigacion')->assertJsonCount(0, 'revision');
        $this->withSession(['idUsuario' => $asistente->idUsuario])
            ->getJson('/movimientos-bienes/alertas')->assertOk()
            ->assertJsonCount(1, 'revision')->assertJsonCount(1, 'investigacion');

        $consultaUsuario = $this->createUserForPersonal(
            Personal::create(['nombre' => 'Consulta', 'apellido' => 'Prueba', 'st_registro' => true]),
            'CONSULTA', []
        );
        $consulta = $this->withSession(['idUsuario' => $consultaUsuario->idUsuario])
            ->getJson('/movimientos-bienes/alertas')->assertOk();
        $consulta->assertJsonCount(0, 'porVencer')->assertJsonCount(0, 'investigacion')->assertJsonCount(0, 'revision');
        $this->withSession(['idUsuario' => $consultaUsuario->idUsuario])
            ->postJson('/movimientos-bienes/registrar', [])->assertForbidden();

        $evento = app(\App\Services\NotificacionService::class)->publicar([
            'tipo' => 'prueba', 'claveUnica' => 'seguimiento.lectura.' . Str::uuid(),
            'titulo' => '[PRUEBA] Separación entre bandeja y seguimiento',
            'descripcion' => 'Aviso sintético de prueba.', 'fechaEvento' => now(),
        ], [$coordinadorPermitido->idUsuario]);
        $entrega = \App\Models\NotificacionEntrega::query()
            ->where('idNotificacionEvento', $evento->idNotificacionEvento)
            ->where('idUsuario', $coordinadorPermitido->idUsuario)->firstOrFail();
        $this->withSession(['idUsuario' => $coordinadorPermitido->idUsuario])
            ->postJson(route('notificaciones.leer', $entrega->idNotificacionEntrega))->assertOk();
        $this->withSession(['idUsuario' => $coordinadorPermitido->idUsuario])
            ->getJson('/movimientos-bienes/alertas')->assertOk()->assertJsonCount(1, 'revision');
    }

    public function test_historial_y_prestamos_se_pueden_recorrer_en_paginas_sin_duplicar_filas(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $fecha = now()->subDays(2)->format('Y-m-d H:i:s');
        $eventos = [];
        $prestamos = [];
        for ($i = 0; $i < 101; $i++) {
            $eventos[] = [
                'lote' => (string) Str::uuid(), 'tipo' => 'TRASLADO', 'fechaMovimiento' => $fecha,
                'nombreUsuario' => 'Prueba', 'fechaRegistro' => $fecha,
            ];
            $prestamos[] = [
                'tipoDestinatario' => 'EXTERNO', 'nombreDestinatarioExterno' => 'Destinatario sintético',
                'fechaPrestamo' => $fecha, 'fechaPrevistaRetorno' => now()->addDay()->toDateString(),
                'estado' => 'VIGENTE', 'fechaRegistro' => $fecha,
            ];
        }
        DB::table('movimientos_bien')->insert($eventos);
        DB::table('prestamos_bien')->insert($prestamos);

        $primeraPaginaMovimientos = $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->getJson('/movimientos-bienes/listar')->assertOk();
        $this->assertCount(100, $primeraPaginaMovimientos->json('listar'));
        $this->assertTrue($primeraPaginaMovimientos->json('paginacion.hayMas'));
        $cursorMovimientos = $primeraPaginaMovimientos->json('paginacion.siguiente');
        $segundaPaginaMovimientos = $this->getJson('/movimientos-bienes/listar?' . http_build_query([
            'cursorFecha' => $cursorMovimientos['fecha'], 'cursorId' => $cursorMovimientos['id'],
        ]))->assertOk();
        $this->assertCount(1, $segundaPaginaMovimientos->json('listar'));
        $this->assertFalse($segundaPaginaMovimientos->json('paginacion.hayMas'));
        $this->assertNotSame(
            $primeraPaginaMovimientos->json('listar.99.idMovimientoBien'),
            $segundaPaginaMovimientos->json('listar.0.idMovimientoBien')
        );

        $primeraPaginaPrestamos = $this->getJson('/movimientos-bienes/prestamos')->assertOk();
        $this->assertCount(100, $primeraPaginaPrestamos->json('listar'));
        $this->assertTrue($primeraPaginaPrestamos->json('paginacion.hayMas'));
        $cursorPrestamos = $primeraPaginaPrestamos->json('paginacion.siguiente');
        $segundaPaginaPrestamos = $this->getJson('/movimientos-bienes/prestamos?' . http_build_query([
            'cursorFecha' => $cursorPrestamos['fecha'], 'cursorId' => $cursorPrestamos['id'],
        ]))->assertOk();
        $this->assertCount(1, $segundaPaginaPrestamos->json('listar'));
        $this->assertFalse($segundaPaginaPrestamos->json('paginacion.hayMas'));
        $this->assertNotSame(
            $primeraPaginaPrestamos->json('listar.99.idPrestamoBien'),
            $segundaPaginaPrestamos->json('listar.0.idPrestamoBien')
        );
    }

    public function test_filtro_de_fecha_del_historial_incluye_el_dia_completo_y_excluye_la_medianoche_siguiente(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $dia = now()->toDateString();
        $marcas = [
            now()->subDay()->endOfDay()->format('Y-m-d H:i:s'),
            $dia . ' 00:00:00',
            $dia . ' 23:59:59',
            now()->addDay()->startOfDay()->format('Y-m-d H:i:s'),
        ];
        foreach ($marcas as $fecha) {
            DB::table('movimientos_bien')->insert([
                'lote' => (string) Str::uuid(),
                'tipo' => 'CORRECCION',
                'fechaMovimiento' => $fecha,
                'fechaRegistro' => now(),
            ]);
        }

        $respuesta = $this->getJson('/movimientos-bienes/listar?' . http_build_query(['desde' => $dia, 'hasta' => $dia]))->assertOk();
        $idsDevueltos = collect($respuesta->json('listar'))->pluck('idMovimientoBien')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $idsEsperados = DB::table('movimientos_bien')->whereBetween('fechaMovimiento', [$dia . ' 00:00:00', $dia . ' 23:59:59'])
            ->pluck('idMovimientoBien')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $this->assertCount(2, $idsDevueltos);
        $this->assertSame($idsEsperados, $idsDevueltos);
    }

    public function test_listados_de_movimientos_prestamos_y_alertas_no_agregan_consultas_por_fila(): void
    {
        $segundoBien = Bien::create([
            'idSala' => $this->sala->idSala,
            'idTipo' => $this->bien->idTipo,
            'idEstado' => $this->bien->idEstado,
            'idEstadoOperativo' => EstadoOperativoBien::where('codigo', 'DISPONIBLE')->value('idEstadoOperativo'),
            'descripcion' => 'Segundo bien sintético para conteo de consultas',
        ]);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $this->postJson('/movimientos-bienes/custodio', ['idBien' => $this->bien->idBien, 'idPersonal' => $this->personal->idPersonal])->assertOk();
        $connection = DB::connection();
        $connection->enableQueryLog();
        $consultasSelect = function (string $ruta) use ($connection): int {
            $connection->flushQueryLog();
            $this->getJson($ruta)->assertOk();
            return collect($connection->getQueryLog())
                ->filter(fn ($consulta) => preg_match('/^\s*select\b/i', $consulta['query']) === 1)
                ->count();
        };

        $movimientosConUno = $consultasSelect('/movimientos-bienes/listar');
        $this->postJson('/movimientos-bienes/custodio', ['idBien' => $segundoBien->idBien, 'idPersonal' => $this->personal->idPersonal])->assertOk();
        $movimientosConDos = $consultasSelect('/movimientos-bienes/listar');
        $this->assertSame($movimientosConUno, $movimientosConDos, 'El historial no debe consultar una vez por movimiento o detalle.');

        $fechaRetorno = now()->addDays(2)->toDateString();
        foreach ([$this->bien, $segundoBien] as $indice => $bien) {
            $this->postJson('/movimientos-bienes/prestar', [
                'tipoDestinatario' => 'EXTERNO',
                'nombreDestinatarioExterno' => 'Destinatario sintético ' . ($indice + 1),
                'fechaPrevistaRetorno' => $fechaRetorno,
                'bienes' => [$bien->idBien],
            ])->assertOk();
            if ($indice === 0) {
                $prestamosConUno = $consultasSelect('/movimientos-bienes/prestamos');
                $alertasConUno = $consultasSelect('/movimientos-bienes/alertas');
            }
        }

        $this->assertSame($prestamosConUno, $consultasSelect('/movimientos-bienes/prestamos'), 'El historial de préstamos no debe consultar relaciones por fila.');
        $this->assertSame($alertasConUno, $consultasSelect('/movimientos-bienes/alertas'), 'Las alertas no deben consultar relaciones por registro.');
        $connection->disableQueryLog();
    }

    public function test_sala_administrativa_se_crea_con_adscripcion_exclusiva_y_historial(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/sala/agregar', [
                'idDependencia' => $this->dependencia->idDependencia,
                'nombre' => 'Ambiente nuevo sintético',
            ])->assertOk();

        $nueva = Sala::query()->where('nombre', 'Ambiente nuevo sintético')->firstOrFail();
        $this->assertNull($nueva->idProgramaEstudio);
        $this->assertSame((int) $this->dependencia->idDependencia, (int) $nueva->idDependencia);
        $this->assertDatabaseHas('historial_adscripciones_sala', [
            'idSala' => $nueva->idSala,
            'tipoUnidad' => 'DEPENDENCIA',
            'idDependencia' => $this->dependencia->idDependencia,
        ]);

        $this->postJson('/sala/agregar', [
            'idProgramaEstudio' => Programa_Estudio::first()->idProgramaEstudio,
            'idDependencia' => $this->dependencia->idDependencia,
            'nombre' => 'Sala con adscripción ambigua',
        ])->assertUnprocessable();
    }

    public function test_cambio_de_custodio_conserva_historial_y_solo_uno_vigente(): void
    {
        $segundo = Personal::create(['nombre' => 'Segunda', 'apellido' => 'Persona sintética', 'st_registro' => true]);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/custodio', ['idBien' => $this->bien->idBien, 'idPersonal' => $this->personal->idPersonal])
            ->assertOk();
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/custodio', ['idBien' => $this->bien->idBien, 'idPersonal' => $segundo->idPersonal])
            ->assertOk();

        $this->assertSame(2, $this->bien->custodias()->count());
        $this->assertSame(1, $this->bien->custodias()->where('vigente', true)->count());
        $this->assertSame((int) $segundo->idPersonal, (int) $this->bien->custodiaVigente()->value('idPersonal'));
        $this->assertDatabaseCount('movimientos_bien', 2);
    }

    public function test_prestamo_externo_conserva_ubicacion_y_no_se_cierra_automaticamente_al_vencer(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/prestar', [
                'tipoDestinatario' => 'EXTERNO',
                'nombreDestinatarioExterno' => 'Destinatario sintético',
                'entidadExterna' => 'Entidad sintética de prueba',
                'fechaPrevistaRetorno' => now()->addDay()->toDateString(),
                'bienes' => [$this->bien->idBien],
            ])->assertOk();

        $this->assertSame((int) $this->sala->idSala, (int) $this->bien->fresh()->idSala);
        $this->assertSame('PRESTAMO_EXTERNO', $this->bien->fresh()->estadoOperativo->codigo);
        $this->assertDatabaseHas('prestamos_bien', ['tipoDestinatario' => 'EXTERNO', 'idPersonalDestinatario' => null]);

        $this->travelTo(now()->addDays(3));
        $alertas = $this->withAuthenticatedSession(['nomRol' => 'Administrador'])->getJson('/movimientos-bienes/alertas')->assertOk();
        $alertas->assertJsonCount(1, 'vencidos');
        $prestamo = \App\Models\PrestamoBien::query()->latest('idPrestamoBien')->firstOrFail();
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->getJson('/movimientos-bienes/alertas?' . http_build_query([
                'categoria' => 'vencidos',
                'id' => $prestamo->idPrestamoBien,
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'vencidos')
            ->assertJsonPath('vencidos.0.idPrestamoBien', $prestamo->idPrestamoBien)
            ->assertJsonCount(0, 'porVencer');
        $this->assertDatabaseHas('prestamos_bien', ['estado' => 'VIGENTE']);
        $this->assertSame((int) $this->sala->idSala, (int) $this->bien->fresh()->idSala);
    }

    public function test_prestamo_vigente_bloquea_traslado_y_devolucion_danada_envia_a_revision(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/prestar', [
                'tipoDestinatario' => 'EXTERNO',
                'nombreDestinatarioExterno' => 'Destinatario sintético',
                'fechaPrevistaRetorno' => now()->addDays(2)->toDateString(),
                'bienes' => [$this->bien->idBien],
            ])->assertOk();

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/registrar', [
                'tipo' => 'TRASLADO', 'bienes' => [$this->bien->idBien], 'idSalaDestino' => $this->salaDestino->idSala,
            ])->assertStatus(409);
        $this->assertSame((int) $this->sala->idSala, (int) $this->bien->fresh()->idSala);

        $detalleId = \App\Models\PrestamoBienDetalle::query()->value('idPrestamoBienDetalle');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/devolver', [
                'idPrestamoBienDetalle' => $detalleId,
                'condicionFisica' => 'DAÑADO',
                'danios' => 'Daño sintético documentado para la prueba.',
            ])->assertOk();
        $this->assertSame('EN_REVISION', $this->bien->fresh()->estadoOperativo->codigo);
        $this->assertDatabaseHas('devoluciones_prestamo_bien', ['idPrestamoBienDetalle' => $detalleId, 'requiereRevision' => true]);
        $this->assertDatabaseMissing('prestamos_bien_vigentes', ['idBien' => $this->bien->idBien]);
    }

    public function test_coordinador_no_consulta_ni_mueve_bienes_de_otra_dependencia(): void
    {
        $personal = Personal::create(['nombre' => 'Coordinador', 'apellido' => 'Sintético', 'st_registro' => true]);
        $rol = Rol::firstOrCreate(['nombreRol' => 'COORDINADOR DE AREA'], ['descripcion' => 'Prueba', 'st_registro' => true]);
        $usuario = Usuario::create(['nickname' => Str::lower(Str::random(16)), 'password' => Str::random(24), 'idPersonal' => $personal->idPersonal, 'idRol' => $rol->idRol, 'st_registro' => true]);
        \Illuminate\Support\Facades\DB::table('usuario_dependencias')->insert(['idUsuario' => $usuario->idUsuario, 'idDependencia' => $this->dependencia->idDependencia, 'acceso' => true]);
        \Illuminate\Support\Facades\DB::table('usuario_permisos_bienes')->insert(['idUsuario' => $usuario->idUsuario, 'accion' => 'trasladar', 'permitido' => true]);
        $salaAjena = Sala::create(['idDependencia' => $this->dependenciaAjena->idDependencia, 'nombre' => 'Ambiente ajeno sintético']);
        $bienAjeno = Bien::create([
            'idSala' => $salaAjena->idSala,
            'idTipo' => $this->bien->idTipo,
            'idEstado' => $this->bien->idEstado,
            'idEstadoOperativo' => EstadoOperativoBien::where('codigo', 'DISPONIBLE')->value('idEstadoOperativo'),
            'descripcion' => 'Bien ajeno sintético',
        ]);
        $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario])
            ->postJson('/movimientos-bienes/registrar', ['tipo' => 'TRASLADO', 'bienes' => [$bienAjeno->idBien], 'idSalaDestino' => $this->sala->idSala])
            ->assertForbidden();

        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $this->postJson('/movimientos-bienes/custodio', ['idBien' => $bienAjeno->idBien])->assertOk();
        $prestamoAjeno = $this->postJson('/movimientos-bienes/prestar', [
            'tipoDestinatario' => 'EXTERNO',
            'nombreDestinatarioExterno' => 'Destinatario ajeno sintético',
            'fechaPrevistaRetorno' => now()->addDay()->toDateString(),
            'bienes' => [$bienAjeno->idBien],
        ])->assertOk()->json('idPrestamoBien');
        $this->postJson('/movimientos-bienes/incidencia', [
            'idBien' => $bienAjeno->idBien,
            'tipo' => 'ROBO',
            'descripcion' => 'Incidencia sintética fuera del alcance.',
        ])->assertOk();
        $idIncidenciaAjena = \App\Models\IncidenciaBien::query()->value('idIncidenciaBien');

        $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario]);
        $this->getJson('/movimientos-bienes/opciones')->assertOk()->assertJsonMissing(['idBien' => $bienAjeno->idBien]);
        $this->getJson('/movimientos-bienes/listar')->assertOk()->assertJsonMissing(['idBien' => $bienAjeno->idBien]);
        $this->getJson('/movimientos-bienes/prestamos')->assertOk()->assertJsonMissing(['idPrestamoBien' => $prestamoAjeno]);
        $respuestaAlertas = $this->getJson('/movimientos-bienes/alertas')->assertOk();
        $respuestaAlertas->assertJsonMissing(['idIncidenciaBien' => $idIncidenciaAjena]);
        $respuestaAlertas->assertJsonMissing(['idPrestamoBien' => $prestamoAjeno]);
        $this->assertSame((int) $bienAjeno->idSala, (int) $bienAjeno->fresh()->idSala);
    }

    public function test_movimientos_prestamos_y_alertas_excluyen_padres_con_detalles_mixtos_fuera_del_ambito(): void
    {
        $salaB = Sala::create([
            'idDependencia' => $this->dependenciaAjena->idDependencia,
            'nombre' => 'Sala B sintética para padres mixtos',
            'st_registro' => true,
        ]);
        $programa = Programa_Estudio::query()->firstOrFail();
        $salaPrograma = Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => 'Sala programa sintética para padres mixtos',
            'st_registro' => true,
        ]);
        $bienesMovimiento = [
            'A' => $this->crearBienParaAmbito($this->sala),
            'A2' => $this->crearBienParaAmbito($this->sala),
            'B' => $this->crearBienParaAmbito($salaB),
            'B2' => $this->crearBienParaAmbito($salaB),
        ];

        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $idAdministrador = (int) Usuario::query()
            ->whereHas('rol', fn ($query) => $query->where('nombreRol', 'Administrador'))
            ->orderByDesc('idUsuario')
            ->value('idUsuario');
        $idMovimientoA = $this->registrarMovimientoSintetico([$bienesMovimiento['A']]);
        $idMovimientoMixto = $this->registrarMovimientoSintetico([$bienesMovimiento['A2'], $bienesMovimiento['B']]);
        $idMovimientoB = $this->registrarMovimientoSintetico([$bienesMovimiento['B2']]);
        $bienPrograma = $this->crearBienParaAmbito($salaPrograma);
        $bienProgramaMixto = $this->crearBienParaAmbito($salaPrograma);
        $bienProgramaConDependencia = $this->crearBienParaAmbito($this->sala);
        $bienDependenciaMixto = $this->crearBienParaAmbito($salaB);
        $bienDependenciaEnAmbosAmbitos = $this->crearBienParaAmbito($this->sala);
        $idMovimientoPrograma = $this->registrarMovimientoSintetico([$bienPrograma]);
        $idMovimientoProgramaMixto = $this->registrarMovimientoSintetico([$bienProgramaMixto, $bienDependenciaMixto]);
        $idMovimientoProgramaDependencia = $this->registrarMovimientoSintetico([$bienProgramaConDependencia, $bienDependenciaEnAmbosAmbitos]);

        $bienesPrestamo = [
            'A' => $this->crearBienParaAmbito($this->sala),
            'A2' => $this->crearBienParaAmbito($this->sala),
            'B' => $this->crearBienParaAmbito($salaB),
            'B2' => $this->crearBienParaAmbito($salaB),
        ];
        $idPrestamoA = $this->registrarPrestamoSintetico([$bienesPrestamo['A']]);
        $idPrestamoMixto = $this->registrarPrestamoSintetico([$bienesPrestamo['A2'], $bienesPrestamo['B']]);
        $idPrestamoB = $this->registrarPrestamoSintetico([$bienesPrestamo['B2']]);
        $bienPrestamoPrograma = $this->crearBienParaAmbito($salaPrograma);
        $bienPrestamoProgramaMixto = $this->crearBienParaAmbito($salaPrograma);
        $bienPrestamoProgramaConDependencia = $this->crearBienParaAmbito($this->sala);
        $bienPrestamoDependenciaMixto = $this->crearBienParaAmbito($salaB);
        $bienPrestamoDependenciaEnAmbosAmbitos = $this->crearBienParaAmbito($this->sala);
        $idPrestamoPrograma = $this->registrarPrestamoSintetico([$bienPrestamoPrograma]);
        $idPrestamoProgramaMixto = $this->registrarPrestamoSintetico([$bienPrestamoProgramaMixto, $bienPrestamoDependenciaMixto]);
        $idPrestamoProgramaDependencia = $this->registrarPrestamoSintetico([$bienPrestamoProgramaConDependencia, $bienPrestamoDependenciaEnAmbosAmbitos]);

        $usuarioCoordinadorA = $this->crearUsuarioConDependencias('COORDINADOR DE AREA', [$this->dependencia->idDependencia]);
        $usuarioAsistenteA = $this->crearUsuarioConDependencias('ASISTENTE DE SALA', [$this->dependencia->idDependencia]);
        $usuarioConsultaA = $this->crearUsuarioConDependencias('CONSULTA', [$this->dependencia->idDependencia]);
        $usuarioCoordinadorAB = $this->crearUsuarioConDependencias('COORDINADOR DE AREA', [
            $this->dependencia->idDependencia,
            $this->dependenciaAjena->idDependencia,
        ]);
        $usuarioCoordinadorPrograma = $this->crearUsuarioConProgramas([$programa->idProgramaEstudio]);
        $usuarioCoordinadorProgramaYDependencias = $this->crearUsuarioConProgramas(
            [$programa->idProgramaEstudio],
            [$this->dependencia->idDependencia, $this->dependenciaAjena->idDependencia]
        );

        foreach ([$usuarioCoordinadorA, $usuarioAsistenteA, $usuarioConsultaA] as $usuario) {
            $this->withSession(['idUsuario' => $usuario->idUsuario]);
            $movimientos = $this->getJson('/movimientos-bienes/listar')->assertOk()->json('listar');
            $this->assertContains($idMovimientoA, array_column($movimientos, 'idMovimientoBien'));
            $this->assertNotContains($idMovimientoMixto, array_column($movimientos, 'idMovimientoBien'));
            $this->assertNotContains($idMovimientoB, array_column($movimientos, 'idMovimientoBien'));
            $this->assertNotContains($idMovimientoProgramaMixto, array_column($movimientos, 'idMovimientoBien'));
            $idsBienesVisibles = collect($movimientos)->flatMap(fn ($movimiento) => $movimiento['detalles'])
                ->pluck('idBien')->all();
            $this->assertNotContains($bienesMovimiento['B']->idBien, $idsBienesVisibles);
            $this->getJson('/movimientos-bienes/listar?idBien=' . $bienesMovimiento['B']->idBien)
                ->assertOk()->assertJsonCount(0, 'listar');

            $prestamos = $this->getJson('/movimientos-bienes/prestamos')->assertOk()->json('listar');
            $this->assertContains($idPrestamoA, array_column($prestamos, 'idPrestamoBien'));
            $this->assertNotContains($idPrestamoMixto, array_column($prestamos, 'idPrestamoBien'));
            $this->assertNotContains($idPrestamoB, array_column($prestamos, 'idPrestamoBien'));
            $this->assertNotContains($idPrestamoProgramaMixto, array_column($prestamos, 'idPrestamoBien'));

            $this->getJson('/movimientos-bienes/prestamos?idPrestamoBien=' . $idPrestamoMixto)
                ->assertOk()->assertExactJson(['listar' => [], 'paginacion' => ['hayMas' => false, 'siguiente' => null]]);
            $alertas = $this->getJson('/movimientos-bienes/alertas?' . http_build_query([
                'categoria' => 'porVencer',
                'id' => $idPrestamoMixto,
            ]))->assertOk();
            $this->assertNotContains($idPrestamoMixto, array_column($alertas->json('porVencer'), 'idPrestamoBien'));
        }

        $this->withSession(['idUsuario' => $usuarioCoordinadorAB->idUsuario]);
        $movimientosAmbos = $this->getJson('/movimientos-bienes/listar')->assertOk()->json('listar');
        $this->assertContains($idMovimientoMixto, array_column($movimientosAmbos, 'idMovimientoBien'));
        $prestamosAmbos = $this->getJson('/movimientos-bienes/prestamos')->assertOk()->json('listar');
        $this->assertContains($idPrestamoMixto, array_column($prestamosAmbos, 'idPrestamoBien'));

        $this->withSession(['idUsuario' => $usuarioCoordinadorPrograma->idUsuario]);
        $movimientosPrograma = $this->getJson('/movimientos-bienes/listar')->assertOk()->json('listar');
        $this->assertContains($idMovimientoPrograma, array_column($movimientosPrograma, 'idMovimientoBien'));
        $this->assertNotContains($idMovimientoProgramaMixto, array_column($movimientosPrograma, 'idMovimientoBien'));
        $this->assertNotContains($idMovimientoProgramaDependencia, array_column($movimientosPrograma, 'idMovimientoBien'));
        $prestamosPrograma = $this->getJson('/movimientos-bienes/prestamos')->assertOk()->json('listar');
        $this->assertContains($idPrestamoPrograma, array_column($prestamosPrograma, 'idPrestamoBien'));
        $this->assertNotContains($idPrestamoProgramaMixto, array_column($prestamosPrograma, 'idPrestamoBien'));
        $this->assertNotContains($idPrestamoProgramaDependencia, array_column($prestamosPrograma, 'idPrestamoBien'));

        $this->withSession(['idUsuario' => $usuarioCoordinadorProgramaYDependencias->idUsuario]);
        $movimientosAmbosTipos = $this->getJson('/movimientos-bienes/listar')->assertOk()->json('listar');
        $this->assertContains($idMovimientoProgramaDependencia, array_column($movimientosAmbosTipos, 'idMovimientoBien'));
        $prestamosAmbosTipos = $this->getJson('/movimientos-bienes/prestamos')->assertOk()->json('listar');
        $this->assertContains($idPrestamoProgramaDependencia, array_column($prestamosAmbosTipos, 'idPrestamoBien'));

        $this->withSession(['idUsuario' => $idAdministrador]);
        $movimientosAdmin = $this->getJson('/movimientos-bienes/listar')->assertOk()->json('listar');
        $this->assertContains($idMovimientoMixto, array_column($movimientosAdmin, 'idMovimientoBien'));
        $prestamosAdmin = $this->getJson('/movimientos-bienes/prestamos')->assertOk()->json('listar');
        $this->assertContains($idPrestamoMixto, array_column($prestamosAdmin, 'idPrestamoBien'));
    }

    public function test_padres_sin_detalles_o_con_sala_ambigua_se_excluyen_para_usuarios_no_admin(): void
    {
        $programa = Programa_Estudio::query()->firstOrFail();
        $salaAmbigua = Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idDependencia' => $this->dependencia->idDependencia,
            'nombre' => 'Sala ambigua sintética',
            'st_registro' => true,
        ]);
        $bienAmbiguo = $this->crearBienParaAmbito($salaAmbigua);

        $movimientoAmbiguo = \App\Models\MovimientoBien::create([
            'tipo' => 'ENTREGA',
            'fechaMovimiento' => now(),
            'nombreUsuario' => 'Prueba sintética',
        ]);
        \App\Models\MovimientoBienDetalle::create([
            'idMovimientoBien' => $movimientoAmbiguo->idMovimientoBien,
            'idBien' => $bienAmbiguo->idBien,
        ]);
        $movimientoVacio = \App\Models\MovimientoBien::create([
            'tipo' => 'ENTREGA',
            'fechaMovimiento' => now(),
            'nombreUsuario' => 'Prueba sintética',
        ]);

        $prestamoAmbiguo = PrestamoBien::create([
            'tipoDestinatario' => 'EXTERNO',
            'nombreDestinatarioExterno' => 'Destinatario sintético',
            'fechaPrestamo' => now(),
            'fechaPrevistaRetorno' => now()->addDay()->toDateString(),
            'estado' => 'VIGENTE',
        ]);
        \App\Models\PrestamoBienDetalle::create([
            'idPrestamoBien' => $prestamoAmbiguo->idPrestamoBien,
            'idBien' => $bienAmbiguo->idBien,
        ]);
        $prestamoVacio = PrestamoBien::create([
            'tipoDestinatario' => 'EXTERNO',
            'nombreDestinatarioExterno' => 'Destinatario sintético',
            'fechaPrestamo' => now(),
            'fechaPrevistaRetorno' => now()->addDay()->toDateString(),
            'estado' => 'VIGENTE',
        ]);

        $usuario = $this->crearUsuarioConDependencias('COORDINADOR DE AREA', [$this->dependencia->idDependencia]);
        $this->withSession(['idUsuario' => $usuario->idUsuario]);
        $movimientos = $this->getJson('/movimientos-bienes/listar')->assertOk()->json('listar');
        $this->assertNotContains($movimientoAmbiguo->idMovimientoBien, array_column($movimientos, 'idMovimientoBien'));
        $this->assertNotContains($movimientoVacio->idMovimientoBien, array_column($movimientos, 'idMovimientoBien'));
        $prestamos = $this->getJson('/movimientos-bienes/prestamos')->assertOk()->json('listar');
        $this->assertNotContains($prestamoAmbiguo->idPrestamoBien, array_column($prestamos, 'idPrestamoBien'));
        $this->assertNotContains($prestamoVacio->idPrestamoBien, array_column($prestamos, 'idPrestamoBien'));

        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $movimientosAdmin = $this->getJson('/movimientos-bienes/listar')->assertOk()->json('listar');
        $this->assertContains($movimientoAmbiguo->idMovimientoBien, array_column($movimientosAdmin, 'idMovimientoBien'));
        $this->assertContains($movimientoVacio->idMovimientoBien, array_column($movimientosAdmin, 'idMovimientoBien'));
        $prestamosAdmin = $this->getJson('/movimientos-bienes/prestamos')->assertOk()->json('listar');
        $this->assertContains($prestamoAmbiguo->idPrestamoBien, array_column($prestamosAdmin, 'idPrestamoBien'));
        $this->assertContains($prestamoVacio->idPrestamoBien, array_column($prestamosAdmin, 'idPrestamoBien'));
    }

    public function test_snapshots_del_historial_se_filtran_por_adscripcion_historica_verificable_sin_alterar_el_movimiento(): void
    {
        $institucion = Institucion::query()->firstOrFail();
        $programaA = Programa_Estudio::query()->firstOrFail();
        $programaB = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa histórico B ' . Str::random(6),
            'st_registro' => true,
        ]);
        $salaProgramaA = Sala::create([
            'idProgramaEstudio' => $programaA->idProgramaEstudio,
            'nombre' => 'Sala histórica programa A', 'st_registro' => true,
        ]);
        $salaProgramaB = Sala::create([
            'idProgramaEstudio' => $programaB->idProgramaEstudio,
            'nombre' => 'Sala histórica programa B', 'st_registro' => true,
        ]);
        $salaDependenciaA = $this->sala;
        $salaDependenciaB = Sala::create([
            'idDependencia' => $this->dependenciaAjena->idDependencia,
            'nombre' => 'Sala histórica dependencia B', 'st_registro' => true,
        ]);
        $salaAmbigua = Sala::create([
            'idProgramaEstudio' => $programaA->idProgramaEstudio,
            'nombre' => 'Sala histórica ambigua', 'st_registro' => true,
        ]);
        $salaLegacy = Sala::create([
            'idProgramaEstudio' => $programaA->idProgramaEstudio,
            'nombre' => 'Sala histórica migrada sin fecha', 'st_registro' => true,
        ]);

        $inicio = now()->subYears(2)->format('Y-m-d H:i:s');
        $registrarAdscripcion = function (Sala $sala, ?int $idPrograma, ?int $idDependencia, string $tipo) use ($inicio): void {
            DB::table('historial_adscripciones_sala')->insert([
                'idSala' => $sala->idSala,
                'idProgramaEstudio' => $idPrograma,
                'idDependencia' => $idDependencia,
                'tipoUnidad' => $tipo,
                'nombreUnidad' => 'Unidad histórica sintética',
                'fechaInicio' => $inicio,
                'fechaFin' => null,
                'motivo' => 'Fixture de autorización histórica',
                'fechaRegistro' => now(),
            ]);
        };
        $registrarAdscripcion($salaProgramaA, $programaA->idProgramaEstudio, null, 'PROGRAMA');
        $registrarAdscripcion($salaProgramaB, $programaB->idProgramaEstudio, null, 'PROGRAMA');
        $registrarAdscripcion($salaDependenciaA, null, $this->dependencia->idDependencia, 'DEPENDENCIA');
        $registrarAdscripcion($salaDependenciaB, null, $this->dependenciaAjena->idDependencia, 'DEPENDENCIA');
        $registrarAdscripcion($salaAmbigua, $programaA->idProgramaEstudio, null, 'PROGRAMA');
        $registrarAdscripcion($salaAmbigua, $programaA->idProgramaEstudio, null, 'PROGRAMA');
        DB::table('historial_adscripciones_sala')->insert([
            'idSala' => $salaLegacy->idSala,
            'idProgramaEstudio' => $programaA->idProgramaEstudio,
            'idDependencia' => null,
            'tipoUnidad' => 'PROGRAMA',
            'nombreUnidad' => 'Programa histórico migrado',
            'fechaInicio' => null,
            'fechaFin' => null,
            'motivo' => 'Fixture de adscripción migrada sin fecha exacta',
            'fechaRegistro' => now(),
        ]);

        $grupoA = Grupo::create(['idSala' => $salaProgramaA->idSala, 'nombre' => 'Grupo A histórico privado', 'st_registro' => true]);
        $grupoB = Grupo::create(['idSala' => $salaProgramaB->idSala, 'nombre' => 'Grupo B histórico privado', 'st_registro' => true]);
        $gruposPorSala = [
            (int) $salaProgramaA->idSala => $grupoA,
            (int) $salaProgramaB->idSala => $grupoB,
        ];
        $bien = $this->crearBienParaAmbito($salaProgramaA);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $crearMovimiento = function (?Sala $origen, ?Sala $destino, string $nombreOrigen, string $nombreDestino, bool $conGrupos = true) use ($bien, $gruposPorSala): int {
            $idMovimiento = $this->registrarMovimientoSintetico([$bien]);
            $fecha = now()->subDay()->format('Y-m-d H:i:s');
            DB::table('movimientos_bien')->where('idMovimientoBien', $idMovimiento)->update(['fechaMovimiento' => $fecha]);
            $idDetalle = DB::table('movimiento_bien_detalles')->where('idMovimientoBien', $idMovimiento)->value('idMovimientoBienDetalle');
            DB::table('movimiento_bien_detalles')->where('idMovimientoBienDetalle', $idDetalle)->update([
                'idSalaOrigen' => $origen?->idSala,
                'nombreSalaOrigen' => $nombreOrigen,
                'idSalaDestino' => $destino?->idSala,
                'nombreSalaDestino' => $nombreDestino,
                'idPersonalAnterior' => $this->personal->idPersonal,
                'idPersonalNuevo' => $this->personal->idPersonal,
                'nombrePersonalAnterior' => 'Responsable origen privado',
                'nombrePersonalNuevo' => 'Responsable destino privado',
                'gruposSnapshotCompleto' => true,
            ]);
            if ($conGrupos) {
                $filasGrupos = [];
                foreach (['origen' => $origen, 'destino' => $destino] as $lado => $sala) {
                    $grupo = $sala ? ($gruposPorSala[(int) $sala->idSala] ?? null) : null;
                    if ($grupo) {
                        $filasGrupos[] = [
                            'idMovimientoBienDetalle' => $idDetalle,
                            'lado' => $lado,
                            'idGrupo' => $grupo->idGrupo,
                            'nombreGrupo' => $grupo->nombre,
                        ];
                    }
                }
                if ($filasGrupos !== []) DB::table('movimiento_bien_detalle_grupos')->insert($filasGrupos);
            }
            return (int) $idMovimiento;
        };

        $idMismoAmbito = $crearMovimiento($salaProgramaA, $salaProgramaA, 'Sala A origen', 'Sala A destino');
        $idDosAmbitos = $crearMovimiento($salaDependenciaA, $salaProgramaA, 'Sala dependencia A origen', 'Sala programa A destino');
        $idProgramaAjeno = $crearMovimiento($salaProgramaB, $salaProgramaA, 'Sala programa B privada', 'Sala A destino');
        $idDependenciaAjena = $crearMovimiento($salaDependenciaB, $salaProgramaA, 'Sala dependencia B privada', 'Sala A destino');
        $idDestinoAjeno = $crearMovimiento($salaProgramaA, $salaProgramaB, 'Sala A origen', 'Sala programa B privada');
        $idNoVerificable = $crearMovimiento(null, $salaProgramaA, 'Sala histórica sin ID privada', 'Sala A destino');
        $idAmbiguo = $crearMovimiento($salaAmbigua, $salaProgramaA, 'Sala ambigua privada', 'Sala A destino');
        $idLegacy = $crearMovimiento($salaLegacy, $salaProgramaA, 'Sala migrada sin fecha privada', 'Sala A destino');
        $idResponsableSoloEnOrigen = $crearMovimiento($salaProgramaB, $salaProgramaA, 'Sala programa B privada', 'Sala A destino');
        $idDetalleResponsable = DB::table('movimiento_bien_detalles')->where('idMovimientoBien', $idResponsableSoloEnOrigen)->value('idMovimientoBienDetalle');
        DB::table('movimiento_bien_detalles')->where('idMovimientoBienDetalle', $idDetalleResponsable)->update([
            'idPersonalNuevo' => null,
            'nombrePersonalNuevo' => null,
        ]);

        $coordinador = $this->crearUsuarioConProgramas([$programaA->idProgramaEstudio], [$this->dependencia->idDependencia]);
        $asistente = $this->crearUsuarioConDependencias('ASISTENTE DE SALA', [$this->dependencia->idDependencia]);
        DB::table('usuario_programaestudios')->insert([
            'idUsuario' => $asistente->idUsuario, 'idProgramaEstudio' => $programaA->idProgramaEstudio,
            'acceso' => true, 'pcTerminalCrea' => 'TEST',
        ]);
        $consulta = $this->crearUsuarioConDependencias('CONSULTA', [$this->dependencia->idDependencia]);
        DB::table('usuario_programaestudios')->insert([
            'idUsuario' => $consulta->idUsuario, 'idProgramaEstudio' => $programaA->idProgramaEstudio,
            'acceso' => true, 'pcTerminalCrea' => 'TEST',
        ]);

        foreach ([$coordinador, $asistente, $consulta] as $usuario) {
            $this->withSession(['idUsuario' => $usuario->idUsuario]);
            $respuesta = $this->getJson('/movimientos-bienes/listar')->assertOk();
            $porId = collect($respuesta->json('listar'))->keyBy('idMovimientoBien');
            foreach ([$idMismoAmbito, $idDosAmbitos, $idProgramaAjeno, $idDependenciaAjena, $idDestinoAjeno, $idNoVerificable, $idAmbiguo, $idLegacy, $idResponsableSoloEnOrigen] as $id) {
                $this->assertTrue($porId->has($id), 'El movimiento autorizado por la sala actual debe conservarse.');
            }
            $mismo = $porId[$idMismoAmbito]['detalles'][0];
            $this->assertSame('Sala A origen', $mismo['nombreSalaOrigen']);
            $this->assertSame('Sala A destino', $mismo['nombreSalaDestino']);
            $this->assertSame('Responsable origen privado', $mismo['nombrePersonalAnterior']);
            $this->assertSame('Responsable destino privado', $mismo['nombrePersonalNuevo']);
            $this->assertTrue($mismo['grupos_snapshot_completo']);
            $this->assertSame(['origen', 'destino'], $mismo['grupos_snapshot_lados_visibles']);
            $this->assertEqualsCanonicalizing(['Grupo A histórico privado', 'Grupo A histórico privado'], collect($mismo['grupos_snapshot'])->pluck('nombreGrupo')->all());
            $dosAmbitos = $porId[$idDosAmbitos]['detalles'][0];
            $this->assertSame('Sala dependencia A origen', $dosAmbitos['nombreSalaOrigen']);
            $this->assertSame('Sala programa A destino', $dosAmbitos['nombreSalaDestino']);
            $this->assertSame(['origen', 'destino'], $dosAmbitos['grupos_snapshot_lados_visibles']);

            foreach ([$idProgramaAjeno, $idDependenciaAjena] as $id) {
                $detalle = $porId[$id]['detalles'][0];
                $this->assertNull($detalle['nombreSalaOrigen']);
                $this->assertNull($detalle['nombrePersonalAnterior']);
                $this->assertSame('Sala A destino', $detalle['nombreSalaDestino']);
                $this->assertSame('Responsable destino privado', $detalle['nombrePersonalNuevo']);
                $this->assertFalse($detalle['grupos_snapshot_completo']);
                $this->assertSame(['destino'], $detalle['grupos_snapshot_lados_visibles']);
                $this->assertSame(['Grupo A histórico privado'], collect($detalle['grupos_snapshot'])->pluck('nombreGrupo')->all());
            }
            $destinoAjeno = $porId[$idDestinoAjeno]['detalles'][0];
            $this->assertSame('Sala A origen', $destinoAjeno['nombreSalaOrigen']);
            $this->assertNull($destinoAjeno['nombreSalaDestino']);
            $this->assertNull($destinoAjeno['nombrePersonalNuevo']);
            $this->assertSame(['origen'], $destinoAjeno['grupos_snapshot_lados_visibles']);
            $this->assertSame(['Grupo A histórico privado'], collect($destinoAjeno['grupos_snapshot'])->pluck('nombreGrupo')->all());
            $this->assertNull($porId[$idNoVerificable]['detalles'][0]['nombreSalaOrigen']);
            $this->assertNull($porId[$idAmbiguo]['detalles'][0]['nombreSalaOrigen']);
            $this->assertNull($porId[$idLegacy]['detalles'][0]['nombreSalaOrigen']);
            $this->assertSame(['destino'], $porId[$idNoVerificable]['detalles'][0]['grupos_snapshot_lados_visibles']);
            $this->assertSame(['destino'], $porId[$idAmbiguo]['detalles'][0]['grupos_snapshot_lados_visibles']);
            $this->assertSame(['destino'], $porId[$idLegacy]['detalles'][0]['grupos_snapshot_lados_visibles']);

            $json = json_encode($respuesta->json('listar'), JSON_THROW_ON_ERROR);
            foreach (['Sala programa B privada', 'Sala dependencia B privada', 'Sala histórica sin ID privada', 'Sala ambigua privada', 'Sala migrada sin fecha privada', 'Grupo origen privado', 'Grupo destino privado'] as $secreto) {
                $this->assertStringNotContainsString($secreto, $json);
            }
            foreach (['idSalaOrigen', 'idSalaDestino', 'idGrupo', 'idPersonalAnterior', 'idPersonalNuevo'] as $campo) {
                $this->assertStringNotContainsString('"' . $campo . '"', $json);
            }
            $this->assertStringNotContainsString("Grupo B hist\u{00f3}rico privado", $json);
            $resultadoFiltroPersonal = $this->getJson('/movimientos-bienes/listar?idPersonal=' . $this->personal->idPersonal)->assertOk();
            $this->assertNotContains($idResponsableSoloEnOrigen, array_column($resultadoFiltroPersonal->json('listar'), 'idMovimientoBien'));
        }

        $usuarioDosAmbitos = $this->crearUsuarioConProgramas([$programaA->idProgramaEstudio, $programaB->idProgramaEstudio]);
        $this->withSession(['idUsuario' => $usuarioDosAmbitos->idUsuario]);
        $detalleDosAmbitos = collect($this->getJson('/movimientos-bienes/listar')->assertOk()->json('listar'))
            ->firstWhere('idMovimientoBien', $idProgramaAjeno)['detalles'][0];
        $this->assertSame('Sala programa B privada', $detalleDosAmbitos['nombreSalaOrigen']);
        $this->assertSame('Sala A destino', $detalleDosAmbitos['nombreSalaDestino']);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $admin = collect($this->getJson('/movimientos-bienes/listar')->assertOk()->json('listar'))
            ->firstWhere('idMovimientoBien', $idProgramaAjeno)['detalles'][0];
        $this->assertSame('Sala programa B privada', $admin['nombreSalaOrigen']);
        $this->assertSame('Responsable origen privado', $admin['nombrePersonalAnterior']);
        $this->assertTrue($admin['grupos_snapshot_completo']);
        $this->assertEqualsCanonicalizing(["Grupo B hist\u{00f3}rico privado", "Grupo A hist\u{00f3}rico privado"], collect($admin['grupos_snapshot'])->pluck('nombreGrupo')->all());
        $this->assertDatabaseHas('movimiento_bien_detalles', [
            'nombreSalaOrigen' => 'Sala programa B privada',
            'nombrePersonalAnterior' => 'Responsable origen privado',
        ]);
    }

    private function crearBienParaAmbito(Sala $sala): Bien
    {
        return Bien::create([
            'idSala' => $sala->idSala,
            'idTipo' => $this->bien->idTipo,
            'idEstado' => $this->bien->idEstado,
            'idEstadoOperativo' => EstadoOperativoBien::where('codigo', 'DISPONIBLE')->value('idEstadoOperativo'),
            'descripcion' => 'Bien sintético de autorización mixta ' . Str::random(8),
        ]);
    }

    public function test_entregar_y_cambiar_responsable_tienen_cada_uno_su_proposito(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $bien = $this->crearBienParaAmbito($this->sala);
        $otra = Personal::create(['nombre' => 'Otra', 'apellido' => 'Persona', 'st_registro' => true]);

        // Cambiar exige que el bien ya tenga responsable.
        $this->postJson('/movimientos-bienes/registrar', ['tipo' => 'CAMBIO_RESPONSABLE', 'bienes' => [$bien->idBien], 'idPersonalNuevo' => $this->personal->idPersonal])
            ->assertStatus(409)->assertJsonFragment(['message' => 'Bien #' . $bien->idBien . ' no tiene responsable. Use «Entregar» para asignarle el primero.']);
        // Entregar asigna al primer responsable.
        $this->postJson('/movimientos-bienes/registrar', ['tipo' => 'ENTREGA', 'bienes' => [$bien->idBien], 'idPersonalNuevo' => $this->personal->idPersonal])->assertOk();
        // Entregar de nuevo no vale: ya tiene responsable.
        $this->postJson('/movimientos-bienes/registrar', ['tipo' => 'ENTREGA', 'bienes' => [$bien->idBien], 'idPersonalNuevo' => $otra->idPersonal])->assertStatus(409);
        // Cambiar al mismo responsable tampoco.
        $this->postJson('/movimientos-bienes/registrar', ['tipo' => 'CAMBIO_RESPONSABLE', 'bienes' => [$bien->idBien], 'idPersonalNuevo' => $this->personal->idPersonal])->assertStatus(409);
        // Cambiar a otra persona sí.
        $this->postJson('/movimientos-bienes/registrar', ['tipo' => 'CAMBIO_RESPONSABLE', 'bienes' => [$bien->idBien], 'idPersonalNuevo' => $otra->idPersonal])->assertOk();
    }

    private function registrarMovimientoSintetico(array $bienes): int
    {
        // Entregar solo admite bienes sin responsable y Cambiar solo bienes con responsable:
        // el ayudante elige la operación que corresponde y usa una persona nueva cada vez.
        $ids = array_map(fn (Bien $bien) => $bien->idBien, $bienes);
        $conResponsable = DB::table('custodias_bien')->whereIn('idBien', $ids)->where('vigente', true)->exists();
        $nuevo = Personal::create(['nombre' => 'Responsable', 'apellido' => 'Sintético ' . Str::random(6), 'st_registro' => true]);
        return $this->postJson('/movimientos-bienes/registrar', [
                'tipo' => $conResponsable ? 'CAMBIO_RESPONSABLE' : 'ENTREGA',
                'bienes' => $ids,
                'idPersonalNuevo' => $nuevo->idPersonal,
            ])->assertOk()->json('idMovimientoBien');
    }

    private function registrarPrestamoSintetico(array $bienes): int
    {
        return $this->postJson('/movimientos-bienes/prestar', [
                'tipoDestinatario' => 'EXTERNO',
                'nombreDestinatarioExterno' => 'Destinatario sintético de prueba',
                'fechaPrevistaRetorno' => now()->addDays(2)->toDateString(),
                'bienes' => array_map(fn (Bien $bien) => $bien->idBien, $bienes),
            ])->assertOk()->json('idPrestamoBien');
    }

    private function crearUsuarioConDependencias(string $nombreRol, array $idsDependencias): Usuario
    {
        $rol = Rol::firstOrCreate(['nombreRol' => $nombreRol], ['descripcion' => 'Rol sintético', 'st_registro' => true]);
        $personal = Personal::create([
            'nombre' => 'Usuario sintético',
            'apellido' => 'Ámbito mixto',
            'dni' => (string) random_int(10000000, 99999999),
            'st_registro' => true,
        ]);
        $usuario = Usuario::create([
            'nickname' => Str::lower(Str::random(16)),
            'password' => Str::random(24),
            'idPersonal' => $personal->idPersonal,
            'idRol' => $rol->idRol,
            'st_registro' => true,
        ]);
        foreach ($idsDependencias as $idDependencia) {
            DB::table('usuario_dependencias')->insert([
                'idUsuario' => $usuario->idUsuario,
                'idDependencia' => $idDependencia,
                'acceso' => true,
            ]);
        }

        return $usuario;
    }

    private function crearUsuarioConProgramas(array $idsProgramas, array $idsDependencias = []): Usuario
    {
        $usuario = $this->crearUsuarioConDependencias('COORDINADOR DE AREA', $idsDependencias);
        foreach ($idsProgramas as $idPrograma) {
            DB::table('usuario_programaestudios')->insert([
                'idUsuario' => $usuario->idUsuario,
                'idProgramaEstudio' => $idPrograma,
                'acceso' => true,
                'pcTerminalCrea' => 'TEST',
            ]);
        }

        return $usuario;
    }

    public function test_coordinador_de_dependencia_necesita_permiso_explicito_para_inventariar(): void
    {
        $rol = Rol::firstOrCreate(['nombreRol' => 'COORDINADOR DE AREA'], ['descripcion' => 'Prueba', 'st_registro' => true]);
        $personal = Personal::create(['nombre' => 'Coordinador', 'apellido' => 'Dependencia', 'st_registro' => true]);
        $usuario = Usuario::create(['nickname' => Str::lower(Str::random(16)), 'password' => Str::random(24), 'idPersonal' => $personal->idPersonal, 'idRol' => $rol->idRol, 'st_registro' => true]);
        \Illuminate\Support\Facades\DB::table('usuario_dependencias')->insert(['idUsuario' => $usuario->idUsuario, 'idDependencia' => $this->dependencia->idDependencia, 'acceso' => true]);
        $payload = [
            'idSala' => $this->sala->idSala,
            'serie' => '2026-II',
            'idCoordinadorArea' => $personal->idPersonal,
            'fechaEntrega' => now()->toDateString(),
        ];

        $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario])
            ->postJson('/inventario/agregar', $payload)->assertForbidden();
        $this->assertDatabaseCount('inventarios', 0);

        \Illuminate\Support\Facades\DB::table('usuario_permisos_bienes')->insert([
            'idUsuario' => $usuario->idUsuario,
            'accion' => 'inventariar',
            'permitido' => true,
        ]);
        $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario])
            ->postJson('/inventario/agregar', $payload)->assertOk();
        $this->assertDatabaseCount('inventarios', 1);
    }

    public function test_detalle_manual_conserva_snapshot_de_unidad_custodio_estado_y_condicion(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $idUsuario = (int) session('idUsuario');
        $this->postJson('/movimientos-bienes/custodio', [
            'idBien' => $this->bien->idBien,
            'idPersonal' => $this->personal->idPersonal,
        ])->assertOk();

        $inventario = Inventario::create([
            'idProgramaEstudio' => null,
            'idDependencia' => $this->dependencia->idDependencia,
            'idSala' => $this->sala->idSala,
            'tipoUnidadSnapshot' => 'DEPENDENCIA',
            'nombreUnidadSnapshot' => $this->dependencia->nombre,
            'nombreSalaSnapshot' => $this->sala->nombre,
            'serie' => '2026-II',
            'numero' => '00000001',
            'idCoordinadorArea' => null,
            'idAsistenteAreaT1' => null,
            'fechaEntrega' => now()->toDateString(),
            'st_inventario' => 'ABIERTO',
            'st_registro' => true,
            'idUsuarioCrea' => $idUsuario,
            'pcTerminalCrea' => 'prueba-local',
        ]);

        $this->postJson('/detalleinventario/agregar', [
            'idInventario' => $inventario->idInventario,
            'idBien' => $this->bien->idBien,
        ])->assertOk();

        $this->assertDatabaseHas('detalle_inventarios', [
            'idInventario' => $inventario->idInventario,
            'idBien' => $this->bien->idBien,
            'idSalaSnapshot' => $this->sala->idSala,
            'nombreSalaSnapshot' => $this->sala->nombre,
            'tipoUnidadSnapshot' => 'DEPENDENCIA',
            'nombreUnidadSnapshot' => $this->dependencia->nombre,
            'idCustodioSnapshot' => $this->personal->idPersonal,
            'nombreCustodioSnapshot' => 'Persona Sintética',
            'idEstadoOperativoSnapshot' => $this->bien->fresh()->idEstadoOperativo,
            'nombreEstadoOperativoSnapshot' => 'Asignado',
            'condicionFisicaSnapshot' => 'BUENO',
        ]);

        $this->getJson('/reporte/inventarios?id_dependencia=' . $this->dependencia->idDependencia)
            ->assertOk()
            ->assertJsonPath('listar.0.tipoUnidadSnapshot', 'DEPENDENCIA')
            ->assertJsonPath('listar.0.nombreSalaSnapshot', $this->sala->nombre)
            ->assertJsonPath('listar.0.nombreUnidadSnapshot', $this->dependencia->nombre);
        $this->getJson('/reporte/dependencias')
            ->assertOk()
            ->assertJsonFragment(['idDependencia' => $this->dependencia->idDependencia, 'nombre' => $this->dependencia->nombre]);
    }

    public function test_traslado_no_cambia_custodio_y_correccion_se_registra_como_evento_nuevo(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/custodio', ['idBien' => $this->bien->idBien, 'idPersonal' => $this->personal->idPersonal])
            ->assertOk();

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/registrar', [
                'tipo' => 'TRASLADO', 'bienes' => [$this->bien->idBien], 'idSalaDestino' => $this->salaDestino->idSala,
            ])->assertOk();

        $original = \App\Models\MovimientoBien::query()->where('tipo', 'TRASLADO')->firstOrFail();
        $this->assertSame((int) $this->salaDestino->idSala, (int) $this->bien->fresh()->idSala);
        $this->assertSame((int) $this->personal->idPersonal, (int) $this->bien->custodiaVigente()->value('idPersonal'));

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/revertir', ['idMovimientoBien' => $original->idMovimientoBien, 'motivo' => 'Corrección sintética del traslado'])
            ->assertOk();

        $this->assertSame((int) $this->sala->idSala, (int) $this->bien->fresh()->idSala);
        $this->assertDatabaseHas('movimientos_bien', [
            'tipo' => 'CORRECCION', 'idMovimientoRelacionado' => $original->idMovimientoBien,
            'motivoCorreccion' => 'Corrección sintética del traslado',
        ]);
        $this->assertDatabaseHas('movimientos_bien', ['idMovimientoBien' => $original->idMovimientoBien, 'tipo' => 'TRASLADO']);
    }

    public function test_prestamo_interno_admite_extension_y_devolucion_sin_cambiar_custodio(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/custodio', ['idBien' => $this->bien->idBien, 'idPersonal' => $this->personal->idPersonal])
            ->assertOk();
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/prestar', [
                'tipoDestinatario' => 'INTERNO', 'idPersonalDestinatario' => $this->personal->idPersonal,
                'fechaPrevistaRetorno' => now()->addDay()->toDateString(), 'bienes' => [$this->bien->idBien],
            ])->assertOk();

        $prestamo = PrestamoBien::query()->firstOrFail();
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/extender', [
                'idPrestamoBien' => $prestamo->idPrestamoBien,
                'fechaNueva' => now()->addDays(4)->toDateString(), 'motivo' => 'Extensión sintética autorizada',
            ])->assertOk();
        $detalle = \App\Models\PrestamoBienDetalle::query()->firstOrFail();
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/devolver', [
                'idPrestamoBienDetalle' => $detalle->idPrestamoBienDetalle,
                'condicionFisica' => 'REGULAR', 'idPersonalRecibe' => $this->personal->idPersonal,
            ])->assertOk();

        $this->assertDatabaseHas('prestamos_bien', ['idPrestamoBien' => $prestamo->idPrestamoBien, 'estado' => 'DEVUELTO']);
        $this->assertDatabaseHas('extensiones_prestamo_bien', ['idPrestamoBien' => $prestamo->idPrestamoBien, 'motivo' => 'Extensión sintética autorizada']);
        $this->assertDatabaseHas('devoluciones_prestamo_bien', ['idPrestamoBienDetalle' => $detalle->idPrestamoBienDetalle, 'idPersonalRecibe' => $this->personal->idPersonal]);
        $this->assertSame((int) $this->personal->idPersonal, (int) $this->bien->custodiaVigente()->value('idPersonal'));
        $this->assertSame('REGULAR', $this->bien->fresh()->condicionFisicaActual);
        $this->assertSame('ASIGNADO', $this->bien->fresh()->estadoOperativo->codigo);
    }

    public function test_prestamo_con_varios_bienes_se_cierra_al_devolver_el_ultimo_detalle(): void
    {
        $segundoBien = Bien::create([
            'idSala' => $this->sala->idSala,
            'idTipo' => $this->bien->idTipo,
            'idEstado' => $this->bien->idEstado,
            'idEstadoOperativo' => $this->bien->idEstadoOperativo,
            'descripcion' => 'Segundo bien sintético para devolución concurrente',
            'cbi' => 'CBI-DEVOLUCION-SINTETICO-02',
        ]);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/prestar', [
                'tipoDestinatario' => 'EXTERNO',
                'nombreDestinatarioExterno' => 'Destinatario sintético de prueba',
                'fechaPrevistaRetorno' => now()->addDay()->toDateString(),
                'bienes' => [$this->bien->idBien, $segundoBien->idBien],
            ])
            ->assertOk();

        $prestamo = PrestamoBien::query()->firstOrFail();
        $detalles = $prestamo->detalles()->orderBy('idPrestamoBienDetalle')->get();
        $this->assertCount(2, $detalles);

        foreach ($detalles as $indice => $detalle) {
            $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
                ->postJson('/movimientos-bienes/devolver', [
                    'idPrestamoBienDetalle' => $detalle->idPrestamoBienDetalle,
                    'condicionFisica' => 'BUENO',
                    'observaciones' => 'Devolución sintética ' . ($indice + 1),
                ])
                ->assertOk();

            if ($indice === 0) {
                $this->assertSame('VIGENTE', $prestamo->fresh()->estado);
            }
        }

        $this->assertSame('DEVUELTO', $prestamo->fresh()->estado);
        $this->assertSame(2, DB::table('devoluciones_prestamo_bien')
            ->whereIn('idPrestamoBienDetalle', $detalles->pluck('idPrestamoBienDetalle'))
            ->count());
        $this->assertSame(0, DB::table('prestamos_bien_vigentes')
            ->where('idPrestamoBien', $prestamo->idPrestamoBien)
            ->count());
    }

    public function test_prestamo_en_orden_descendente_bloquea_de_forma_determinista_y_conserva_el_orden_recibido(): void
    {
        $segundoBien = Bien::create([
            'idSala' => $this->sala->idSala,
            'idTipo' => $this->bien->idTipo,
            'idEstado' => $this->bien->idEstado,
            'idEstadoOperativo' => $this->bien->idEstadoOperativo,
            'descripcion' => 'Segundo bien sintético para orden de bloqueo',
            'cbi' => 'CBI-PRESTAMO-ORDEN-02',
        ]);

        $idsEnviados = [$segundoBien->idBien, $this->bien->idBien];
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/prestar', [
                'tipoDestinatario' => 'EXTERNO',
                'nombreDestinatarioExterno' => 'Destinatario sintético de orden',
                'fechaPrevistaRetorno' => now()->addDay()->toDateString(),
                'bienes' => $idsEnviados,
            ])->assertOk();

        $prestamo = PrestamoBien::query()->firstOrFail();
        $this->assertSame($idsEnviados, $prestamo->detalles()->orderBy('idPrestamoBienDetalle')->pluck('idBien')->all());
        $this->assertSame(2, DB::table('prestamos_bien_vigentes')->where('idPrestamoBien', $prestamo->idPrestamoBien)->count());
    }

    public function test_prestamo_rechaza_ids_repetidos_o_inexistentes_sin_crear_registros(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/prestar', [
                'tipoDestinatario' => 'EXTERNO',
                'nombreDestinatarioExterno' => 'Destinatario sintético inválido',
                'fechaPrevistaRetorno' => now()->addDay()->toDateString(),
                'bienes' => [$this->bien->idBien, $this->bien->idBien],
            ])->assertStatus(422);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/prestar', [
                'tipoDestinatario' => 'EXTERNO',
                'nombreDestinatarioExterno' => 'Destinatario sintético inexistente',
                'fechaPrevistaRetorno' => now()->addDay()->toDateString(),
                'bienes' => [999999999],
            ])->assertStatus(422);

        $this->assertDatabaseCount('prestamos_bien', 0);
        $this->assertDatabaseCount('prestamos_bien_vigentes', 0);
    }

    public function test_incidencia_bloquea_operaciones_y_su_descarte_restituye_estado_anterior(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/incidencia', ['idBien' => $this->bien->idBien, 'tipo' => 'PERDIDA', 'descripcion' => 'Incidencia sintética de prueba'])
            ->assertOk();
        $incidencia = \App\Models\IncidenciaBien::query()->firstOrFail();
        $this->assertSame('EN_INVESTIGACION', $this->bien->fresh()->estadoOperativo->codigo);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/incidencia', ['idBien' => $this->bien->idBien, 'tipo' => 'ROBO', 'descripcion' => 'Segunda investigación sintética'])
            ->assertStatus(409);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/custodio', ['idBien' => $this->bien->idBien, 'idPersonal' => $this->personal->idPersonal])
            ->assertStatus(409);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/incidencia/confirmar', [
                'idIncidenciaBien' => $incidencia->idIncidenciaBien,
                'resultadoInvestigacion' => 'Reporte descartado tras revisión sintética.', 'confirmado' => false,
            ])->assertOk();
        $this->assertDatabaseHas('incidencias_bien', ['idIncidenciaBien' => $incidencia->idIncidenciaBien, 'estado' => 'DESCARTADA']);
        $this->assertSame('DISPONIBLE', $this->bien->fresh()->estadoOperativo->codigo);
    }

    public function test_reactivacion_requiere_accion_y_motivo_y_no_se_salta_con_cambio_generico(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/estado-operativo', [
                'idBien' => $this->bien->idBien, 'codigo' => 'EN_MANTENIMIENTO', 'motivo' => 'Mantenimiento sintético iniciado',
            ])->assertOk();
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/estado-operativo', [
                'idBien' => $this->bien->idBien, 'codigo' => 'DISPONIBLE', 'motivo' => 'Intento de liberación directa',
            ])->assertStatus(409);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/reactivar', ['idBien' => $this->bien->idBien, 'motivo' => 'Revisión sintética completada'])
            ->assertOk();

        $this->assertSame('DISPONIBLE', $this->bien->fresh()->estadoOperativo->codigo);
        $this->assertDatabaseHas('movimientos_bien', ['tipo' => 'REACTIVACION', 'observaciones' => 'Revisión sintética completada']);
    }

    public function test_traslado_guarda_grupos_de_ambos_lados_y_reversion_restablece_sala_y_grupos(): void
    {
        $grupoOrigenA = Grupo::create(['idSala' => $this->sala->idSala, 'nombre' => 'Grupo origen A', 'st_registro' => true]);
        $grupoOrigenB = Grupo::create(['idSala' => $this->sala->idSala, 'nombre' => 'Grupo origen B', 'st_registro' => true]);
        $grupoDestinoA = Grupo::create(['idSala' => $this->salaDestino->idSala, 'nombre' => 'Grupo destino A', 'st_registro' => true]);
        $grupoDestinoB = Grupo::create(['idSala' => $this->salaDestino->idSala, 'nombre' => 'Grupo destino B', 'st_registro' => true]);
        $this->bien->grupos()->sync([$grupoOrigenA->idGrupo, $grupoOrigenB->idGrupo]);
        $this->bien->update(['idGrupo' => null]);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/custodio', ['idBien' => $this->bien->idBien, 'idPersonal' => $this->personal->idPersonal])
            ->assertOk();

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/registrar', [
                'tipo' => 'TRASLADO', 'bienes' => [$this->bien->idBien],
                'idSalaDestino' => $this->salaDestino->idSala,
                'idGruposDestino' => [$grupoDestinoA->idGrupo, $grupoDestinoB->idGrupo],
            ])->assertOk();

        $traslado = \App\Models\MovimientoBien::query()->where('tipo', 'TRASLADO')->firstOrFail();
        $detalle = $traslado->detalles()->with('gruposSnapshot')->firstOrFail();
        $this->assertTrue($detalle->gruposSnapshotCompleto);
        $this->assertSame([$grupoDestinoA->idGrupo, $grupoDestinoB->idGrupo], $this->bien->fresh()->grupos()->orderBy('grupos.idGrupo')->pluck('grupos.idGrupo')->all());
        $this->assertNull($this->bien->fresh()->idGrupo);
        $this->assertSame((int) $this->personal->idPersonal, (int) $this->bien->custodiaVigente()->value('idPersonal'));
        $this->assertSame(
            ['destino:Grupo destino A', 'destino:Grupo destino B', 'origen:Grupo origen A', 'origen:Grupo origen B'],
            $detalle->gruposSnapshot->map(fn ($grupo) => $grupo->lado . ':' . $grupo->nombreGrupo)->all()
        );

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/revertir', [
                'idMovimientoBien' => $traslado->idMovimientoBien,
                'motivo' => 'Restauración sintética de grupos',
            ])->assertOk();

        $this->assertSame((int) $this->sala->idSala, (int) $this->bien->fresh()->idSala);
        $this->assertSame([$grupoOrigenA->idGrupo, $grupoOrigenB->idGrupo], $this->bien->fresh()->grupos()->orderBy('grupos.idGrupo')->pluck('grupos.idGrupo')->all());
        $this->assertDatabaseHas('movimientos_bien', ['tipo' => 'CORRECCION', 'idMovimientoRelacionado' => $traslado->idMovimientoBien]);
        $correccion = \App\Models\MovimientoBien::query()->where('idMovimientoRelacionado', $traslado->idMovimientoBien)->firstOrFail();
        $this->assertSame(4, $correccion->detalles()->firstOrFail()->gruposSnapshot()->count());
    }

    public function test_traslado_acepta_bien_sin_grupo_y_destino_sin_grupos_sin_inventar_asociaciones(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/registrar', [
                'tipo' => 'TRASLADO', 'bienes' => [$this->bien->idBien],
                'idSalaDestino' => $this->salaDestino->idSala,
                'idGruposDestino' => [],
            ])->assertOk();

        $movimiento = \App\Models\MovimientoBien::query()->where('tipo', 'TRASLADO')->firstOrFail();
        $detalle = $movimiento->detalles()->with('gruposSnapshot')->firstOrFail();
        $this->assertSame([], $this->bien->fresh()->grupos()->pluck('grupos.idGrupo')->all());
        $this->assertNull($this->bien->fresh()->idGrupo);
        $this->assertTrue($detalle->gruposSnapshotCompleto);
        $this->assertCount(0, $detalle->gruposSnapshot);
    }

    public function test_traslado_de_varios_bienes_asigna_el_conjunto_explicito_y_crea_un_snapshot_por_bien(): void
    {
        $salaSegundoOrigen = Sala::create(['idDependencia' => $this->dependencia->idDependencia, 'nombre' => 'Sala segundo bien', 'st_registro' => true]);
        $bienSegundo = Bien::create([
            'idSala' => $salaSegundoOrigen->idSala,
            'idTipo' => $this->bien->idTipo,
            'idEstado' => $this->bien->idEstado,
            'descripcion' => 'Segundo bien de traslado sintético',
        ]);
        $grupoOrigenUno = Grupo::create(['idSala' => $this->sala->idSala, 'nombre' => 'Origen bien uno', 'st_registro' => true]);
        $grupoOrigenDos = Grupo::create(['idSala' => $salaSegundoOrigen->idSala, 'nombre' => 'Origen bien dos', 'st_registro' => true]);
        $grupoDestino = Grupo::create(['idSala' => $this->salaDestino->idSala, 'nombre' => 'Destino compartido', 'st_registro' => true]);
        $this->bien->grupos()->sync([$grupoOrigenUno->idGrupo]);
        $bienSegundo->grupos()->sync([$grupoOrigenDos->idGrupo]);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/registrar', [
                'tipo' => 'TRASLADO', 'bienes' => [$bienSegundo->idBien, $this->bien->idBien],
                'idSalaDestino' => $this->salaDestino->idSala,
                'idGruposDestino' => [$grupoDestino->idGrupo],
            ])->assertOk();

        foreach ([$this->bien->fresh(), $bienSegundo->fresh()] as $bien) {
            $this->assertSame((int) $this->salaDestino->idSala, (int) $bien->idSala);
            $this->assertSame([(int) $grupoDestino->idGrupo], $bien->grupos()->pluck('grupos.idGrupo')->map(fn ($id) => (int) $id)->all());
            $this->assertSame((int) $grupoDestino->idGrupo, (int) $bien->idGrupo);
        }
        $this->assertDatabaseCount('movimiento_bien_detalle_grupos', 4);
    }

    public function test_traslado_en_lote_agrupa_validaciones_lecturas_y_escrituras_repetidas(): void
    {
        $grupoOrigen = Grupo::create(['idSala' => $this->sala->idSala, 'nombre' => 'Grupo lote origen', 'st_registro' => true]);
        $grupoDestinoA = Grupo::create(['idSala' => $this->salaDestino->idSala, 'nombre' => 'Grupo lote destino A', 'st_registro' => true]);
        $grupoDestinoB = Grupo::create(['idSala' => $this->salaDestino->idSala, 'nombre' => 'Grupo lote destino B', 'st_registro' => true]);
        $bienes = collect([$this->bien]);
        for ($i = 0; $i < 3; $i++) {
            $bienes->push(Bien::create([
                'idSala' => $this->sala->idSala,
                'idTipo' => $this->bien->idTipo,
                'idEstado' => $this->bien->idEstado,
                'idEstadoOperativo' => EstadoOperativoBien::where('codigo', 'DISPONIBLE')->value('idEstadoOperativo'),
                'descripcion' => 'Bien sintético de lote ' . $i,
            ]));
        }
        foreach ($bienes as $bien) $bien->grupos()->sync([$grupoOrigen->idGrupo]);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $sqlObservado = [];
        DB::listen(function (QueryExecuted $consulta) use (&$sqlObservado): void {
            $sqlObservado[] = strtolower($consulta->sql);
        });
        $respuesta = $this->postJson('/movimientos-bienes/registrar', [
            'tipo' => 'TRASLADO',
            'bienes' => $bienes->pluck('idBien')->all(),
            'idSalaDestino' => $this->salaDestino->idSala,
            'idGruposDestino' => [$grupoDestinoA->idGrupo, $grupoDestinoB->idGrupo],
        ])->assertOk();

        $this->assertSame(1, collect($sqlObservado)->filter(fn ($sql) => str_contains($sql, 'from "prestamos_bien_vigentes"'))->count());
        $this->assertSame(1, collect($sqlObservado)->filter(fn ($sql) => str_contains($sql, 'from "dependencias"'))->count(), 'Las dependencias de las salas se cargan en una consulta de lote, no una por autorización.');
        $this->assertSame(0, collect($sqlObservado)->filter(fn ($sql) => str_contains($sql, 'from "estados_operativos_bien"'))->count(), 'Un traslado no consulta estado operativo porque no cambia responsable.');
        $this->assertSame(2, collect($sqlObservado)->filter(fn ($sql) => str_contains($sql, 'from "inventarios"'))->count(), 'Se revisan una sola vez las salas de origen y destino.');
        $this->assertSame(1, collect($sqlObservado)->filter(fn ($sql) => preg_match('/^delete\s+from\s+"bien_grupo"/', $sql) === 1)->count());
        $this->assertSame(1, collect($sqlObservado)->filter(fn ($sql) => str_starts_with($sql, 'insert into "bien_grupo"'))->count());
        $this->assertSame(1, collect($sqlObservado)->filter(fn ($sql) => str_starts_with($sql, 'insert into "movimiento_bien_detalles"'))->count());
        $this->assertSame(1, collect($sqlObservado)->filter(fn ($sql) => str_contains($sql, 'from "movimiento_bien_detalles"') && str_contains($sql, 'where "idmovimientobien"'))->count());
        $this->assertSame(4, DB::table('movimiento_bien_detalles')->where('idMovimientoBien', $respuesta->json('idMovimientoBien'))->count());
        $this->assertSame(12, DB::table('movimiento_bien_detalle_grupos')
            ->whereIn('idMovimientoBienDetalle', DB::table('movimiento_bien_detalles')->where('idMovimientoBien', $respuesta->json('idMovimientoBien'))->select('idMovimientoBienDetalle'))
            ->count());
        foreach (DB::table('movimiento_bien_detalles')->where('idMovimientoBien', $respuesta->json('idMovimientoBien'))->get(['idMovimientoBienDetalle', 'idBien']) as $detalle) {
            $snapshots = DB::table('movimiento_bien_detalle_grupos')->where('idMovimientoBienDetalle', $detalle->idMovimientoBienDetalle)->get(['lado', 'idGrupo']);
            $origen = $snapshots->where('lado', 'origen')->pluck('idGrupo')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $destino = $snapshots->where('lado', 'destino')->pluck('idGrupo')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $this->assertSame([(int) $grupoOrigen->idGrupo], $origen, 'Cada detalle conserva su grupo de origen.');
            $this->assertSame([(int) $grupoDestinoA->idGrupo, (int) $grupoDestinoB->idGrupo], $destino, 'Cada detalle queda enlazado a sus snapshots de destino.');
        }
        $this->assertSame(8, DB::table('bien_grupo')->whereIn('idBien', $bienes->pluck('idBien'))
            ->whereIn('idGrupo', [$grupoDestinoA->idGrupo, $grupoDestinoB->idGrupo])->count());
    }

    public function test_traslado_no_modifica_los_snapshots_de_grupos_de_inventarios_cerrados(): void
    {
        $grupoOrigen = Grupo::create(['idSala' => $this->sala->idSala, 'nombre' => 'Grupo histórico de inventario', 'st_registro' => true]);
        $grupoDestino = Grupo::create(['idSala' => $this->salaDestino->idSala, 'nombre' => 'Grupo nuevo de destino', 'st_registro' => true]);
        $this->bien->grupos()->sync([$grupoOrigen->idGrupo]);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $idUsuario = (int) session('idUsuario');
        $inventario = Inventario::create([
            'idProgramaEstudio' => null,
            'idDependencia' => $this->dependencia->idDependencia,
            'idSala' => $this->sala->idSala,
            'tipoUnidadSnapshot' => 'DEPENDENCIA',
            'nombreUnidadSnapshot' => $this->dependencia->nombre,
            'nombreSalaSnapshot' => $this->sala->nombre,
            'serie' => '2026-II',
            'numero' => '00000129',
            'idCoordinadorArea' => null,
            'idAsistenteAreaT1' => null,
            'fechaEntrega' => now()->toDateString(),
            'st_inventario' => 'ABIERTO',
            'st_registro' => true,
            'idUsuarioCrea' => $idUsuario,
            'pcTerminalCrea' => 'prueba-local',
        ]);

        $this->postJson('/detalleinventario/agregar', ['idInventario' => $inventario->idInventario, 'idBien' => $this->bien->idBien])->assertOk();
        $detalleInventario = $inventario->detalles()->firstOrFail();
        $this->assertDatabaseHas('detalle_inventario_grupos', [
            'idInventarioDetalle' => $detalleInventario->idInventarioDetalle,
            'idGrupo' => $grupoOrigen->idGrupo,
            'nombreGrupo' => 'Grupo histórico de inventario',
        ]);
        $inventario->update(['st_inventario' => 'CERRADO']);

        $this->postJson('/movimientos-bienes/registrar', [
            'tipo' => 'TRASLADO', 'bienes' => [$this->bien->idBien],
            'idSalaDestino' => $this->salaDestino->idSala,
            'idGruposDestino' => [$grupoDestino->idGrupo],
        ])->assertOk();

        $this->assertDatabaseHas('detalle_inventario_grupos', [
            'idInventarioDetalle' => $detalleInventario->idInventarioDetalle,
            'idGrupo' => $grupoOrigen->idGrupo,
            'nombreGrupo' => 'Grupo histórico de inventario',
        ]);
        $this->assertDatabaseCount('detalle_inventario_grupos', 1);
    }

    public function test_traslado_rechaza_grupos_de_otra_sala_inactivos_o_inexistentes_sin_cambios(): void
    {
        $grupoOrigen = Grupo::create(['idSala' => $this->sala->idSala, 'nombre' => 'Grupo que permanece', 'st_registro' => true]);
        $grupoAjeno = Grupo::create(['idSala' => $this->sala->idSala, 'nombre' => 'Grupo de otra sala', 'st_registro' => true]);
        $grupoDestinoInactivo = Grupo::create(['idSala' => $this->salaDestino->idSala, 'nombre' => 'Grupo inactivo', 'st_registro' => false]);
        $salaAjena = Sala::create(['idDependencia' => $this->dependenciaAjena->idDependencia, 'nombre' => 'Sala externa sintética', 'st_registro' => true]);
        $grupoEnSalaAjena = Grupo::create(['idSala' => $salaAjena->idSala, 'nombre' => 'Grupo fuera de destino', 'st_registro' => true]);
        $this->bien->grupos()->sync([$grupoOrigen->idGrupo]);

        foreach ([$grupoAjeno, $grupoDestinoInactivo, $grupoEnSalaAjena] as $grupoInvalido) {
            $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
                ->postJson('/movimientos-bienes/registrar', [
                    'tipo' => 'TRASLADO', 'bienes' => [$this->bien->idBien],
                    'idSalaDestino' => $this->salaDestino->idSala,
                    'idGruposDestino' => [$grupoInvalido->idGrupo],
                ])->assertStatus(422);
            $this->assertSame((int) $this->sala->idSala, (int) $this->bien->fresh()->idSala);
            $this->assertSame([$grupoOrigen->idGrupo], $this->bien->fresh()->grupos()->pluck('grupos.idGrupo')->all());
        }

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/registrar', [
                'tipo' => 'TRASLADO', 'bienes' => [$this->bien->idBien],
                'idSalaDestino' => $this->salaDestino->idSala,
                'idGruposDestino' => [99999999],
            ])->assertUnprocessable();

        $this->assertDatabaseCount('movimientos_bien', 0);
    }

    public function test_lote_de_traslado_no_deja_cambios_parciales_si_un_bien_tiene_grupos_incoherentes(): void
    {
        $grupoValido = Grupo::create(['idSala' => $this->sala->idSala, 'nombre' => 'Grupo válido de origen', 'st_registro' => true]);
        $grupoIncoherente = Grupo::create(['idSala' => $this->salaDestino->idSala, 'nombre' => 'Asociación heredada incoherente', 'st_registro' => true]);
        $salaSegundoOrigen = Sala::create(['idDependencia' => $this->dependencia->idDependencia, 'nombre' => 'Segunda sala de origen', 'st_registro' => true]);
        $bienSegundo = Bien::create([
            'idSala' => $salaSegundoOrigen->idSala,
            'idTipo' => $this->bien->idTipo,
            'idEstado' => $this->bien->idEstado,
            'descripcion' => 'Segundo bien sintético',
        ]);
        $this->bien->grupos()->sync([$grupoValido->idGrupo]);
        $bienSegundo->grupos()->attach($grupoIncoherente->idGrupo);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/registrar', [
                'tipo' => 'TRASLADO', 'bienes' => [$this->bien->idBien, $bienSegundo->idBien],
                'idSalaDestino' => $this->salaDestino->idSala,
                'idGruposDestino' => [],
            ])->assertStatus(409);

        $this->assertSame((int) $this->sala->idSala, (int) $this->bien->fresh()->idSala);
        $this->assertSame([$grupoValido->idGrupo], $this->bien->fresh()->grupos()->pluck('grupos.idGrupo')->all());
        $this->assertSame((int) $salaSegundoOrigen->idSala, (int) $bienSegundo->fresh()->idSala);
        $this->assertSame([$grupoIncoherente->idGrupo], $bienSegundo->fresh()->grupos()->pluck('grupos.idGrupo')->all());
        $this->assertDatabaseCount('movimientos_bien', 0);
    }

    public function test_reversion_no_sobrescribe_grupos_modificados_y_bloquea_grupos_originales_inactivos(): void
    {
        $grupoOrigen = Grupo::create(['idSala' => $this->sala->idSala, 'nombre' => 'Grupo original', 'st_registro' => true]);
        $grupoDestino = Grupo::create(['idSala' => $this->salaDestino->idSala, 'nombre' => 'Grupo destino', 'st_registro' => true]);
        $otroGrupoDestino = Grupo::create(['idSala' => $this->salaDestino->idSala, 'nombre' => 'Grupo añadido después', 'st_registro' => true]);
        $this->bien->grupos()->sync([$grupoOrigen->idGrupo]);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/registrar', [
                'tipo' => 'TRASLADO', 'bienes' => [$this->bien->idBien],
                'idSalaDestino' => $this->salaDestino->idSala,
                'idGruposDestino' => [$grupoDestino->idGrupo],
            ])->assertOk();
        $traslado = \App\Models\MovimientoBien::query()->where('tipo', 'TRASLADO')->firstOrFail();

        $this->bien->grupos()->sync([$grupoDestino->idGrupo, $otroGrupoDestino->idGrupo]);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/revertir', ['idMovimientoBien' => $traslado->idMovimientoBien, 'motivo' => 'No sobrescribir cambios posteriores'])
            ->assertStatus(409);
        $this->assertSame([$grupoDestino->idGrupo, $otroGrupoDestino->idGrupo], $this->bien->fresh()->grupos()->orderBy('grupos.idGrupo')->pluck('grupos.idGrupo')->all());
        $this->assertSame((int) $this->salaDestino->idSala, (int) $this->bien->fresh()->idSala);
        $this->assertDatabaseMissing('movimientos_bien', ['idMovimientoRelacionado' => $traslado->idMovimientoBien]);

        $this->bien->grupos()->sync([$grupoDestino->idGrupo]);
        $grupoOrigen->update(['st_registro' => false]);
        $grupoOrigen->delete();
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/revertir', ['idMovimientoBien' => $traslado->idMovimientoBien, 'motivo' => 'El grupo fuente ya no está activo'])
            ->assertStatus(409);
        $this->assertSame((int) $this->salaDestino->idSala, (int) $this->bien->fresh()->idSala);
        $this->assertSame([$grupoDestino->idGrupo], $this->bien->fresh()->grupos()->pluck('grupos.idGrupo')->all());
    }

    public function test_reversion_se_bloquea_si_hubo_un_traslado_posterior(): void
    {
        $grupoDestinoUno = Grupo::create(['idSala' => $this->salaDestino->idSala, 'nombre' => 'Primera sala grupo', 'st_registro' => true]);
        $salaFinal = Sala::create(['idDependencia' => $this->dependencia->idDependencia, 'nombre' => 'Sala posterior', 'st_registro' => true]);
        $grupoDestinoDos = Grupo::create(['idSala' => $salaFinal->idSala, 'nombre' => 'Segundo destino', 'st_registro' => true]);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/registrar', [
                'tipo' => 'TRASLADO', 'bienes' => [$this->bien->idBien],
                'idSalaDestino' => $this->salaDestino->idSala,
                'idGruposDestino' => [$grupoDestinoUno->idGrupo],
            ])->assertOk();
        $original = \App\Models\MovimientoBien::query()->where('tipo', 'TRASLADO')->orderBy('idMovimientoBien')->firstOrFail();

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/registrar', [
                'tipo' => 'TRASLADO', 'bienes' => [$this->bien->idBien],
                'idSalaDestino' => $salaFinal->idSala,
                'idGruposDestino' => [$grupoDestinoDos->idGrupo],
            ])->assertOk();

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/revertir', [
                'idMovimientoBien' => $original->idMovimientoBien,
                'motivo' => 'No revertir sobre un traslado posterior',
            ])->assertStatus(409);
        $this->assertSame((int) $salaFinal->idSala, (int) $this->bien->fresh()->idSala);
        $this->assertSame([(int) $grupoDestinoDos->idGrupo], $this->bien->fresh()->grupos()->pluck('grupos.idGrupo')->map(fn ($id) => (int) $id)->all());
        $this->assertDatabaseMissing('movimientos_bien', ['idMovimientoRelacionado' => $original->idMovimientoBien]);
    }

    public function test_reversion_de_traslado_historico_sin_snapshot_de_grupos_se_rechaza(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $usuario = Usuario::query()->findOrFail((int) session('idUsuario'));
        $evento = \App\Models\MovimientoBien::create([
            'tipo' => 'TRASLADO', 'fechaMovimiento' => now(), 'idUsuario' => $usuario->idUsuario,
            'nombreUsuario' => $usuario->nickname, 'fechaRegistro' => now(),
        ]);
        \App\Models\MovimientoBienDetalle::create([
            'idMovimientoBien' => $evento->idMovimientoBien,
            'idBien' => $this->bien->idBien,
            'idSalaOrigen' => $this->sala->idSala,
            'nombreSalaOrigen' => $this->sala->nombre,
            'idSalaDestino' => $this->salaDestino->idSala,
            'nombreSalaDestino' => $this->salaDestino->nombre,
            'gruposSnapshotCompleto' => false,
        ]);
        $this->bien->update(['idSala' => $this->salaDestino->idSala]);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/revertir', [
                'idMovimientoBien' => $evento->idMovimientoBien,
                'motivo' => 'No inventar grupos históricos',
            ])->assertStatus(409);
        $this->assertSame((int) $this->salaDestino->idSala, (int) $this->bien->fresh()->idSala);
        $this->assertDatabaseMissing('movimientos_bien', ['idMovimientoRelacionado' => $evento->idMovimientoBien]);
    }

    public function test_consulta_de_grupos_de_sala_respeta_ambito_y_devuelve_solo_grupos_activos(): void
    {
        $activo = Grupo::create(['idSala' => $this->salaDestino->idSala, 'nombre' => 'Visible en destino', 'st_registro' => true]);
        Grupo::create(['idSala' => $this->salaDestino->idSala, 'nombre' => 'Inactivo en destino', 'st_registro' => false]);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->getJson('/movimientos-bienes/salas/' . $this->salaDestino->idSala . '/grupos')
            ->assertOk()
            ->assertJsonPath('grupos.0.idGrupo', $activo->idGrupo)
            ->assertJsonCount(1, 'grupos');

        $personalCoordinador = Personal::create(['nombre' => 'Coordinador', 'apellido' => 'Sintético', 'st_registro' => true]);
        $usuario = $this->createUserForPersonal($personalCoordinador, 'COORDINADOR DE AREA', []);
        \Illuminate\Support\Facades\DB::table('usuario_dependencias')->insert([
            'idUsuario' => $usuario->idUsuario,
            'idDependencia' => $this->dependencia->idDependencia,
            'acceso' => true,
        ]);
        $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario])
            ->getJson('/movimientos-bienes/salas/' . $this->salaDestino->idSala . '/grupos')
            ->assertForbidden();
        \Illuminate\Support\Facades\DB::table('usuario_permisos_bienes')->insert([
            'idUsuario' => $usuario->idUsuario,
            'accion' => 'trasladar',
            'permitido' => true,
        ]);
        $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario])
            ->getJson('/movimientos-bienes/salas/' . $this->salaDestino->idSala . '/grupos')
            ->assertOk();
        $salaAjena = Sala::create(['idDependencia' => $this->dependenciaAjena->idDependencia, 'nombre' => 'Sala fuera de ámbito', 'st_registro' => true]);
        $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario])
            ->getJson('/movimientos-bienes/salas/' . $salaAjena->idSala . '/grupos')
            ->assertForbidden();
    }

    public function test_traslado_revalida_sala_y_grupos_si_cambian_antes_de_adquirir_bloqueos(): void
    {
        $grupoOrigen = Grupo::create(['idSala' => $this->sala->idSala, 'nombre' => 'Grupo origen concurrencia', 'st_registro' => true]);
        $dependenciaConcurrente = Dependencia::create(['nombre' => 'Dependencia concurrente sintética', 'st_registro' => true]);
        $salaConcurrente = Sala::create(['idDependencia' => $dependenciaConcurrente->idDependencia, 'nombre' => 'Sala concurrente sintética', 'st_registro' => true]);
        $grupoConcurrente = Grupo::create(['idSala' => $salaConcurrente->idSala, 'nombre' => 'Grupo concurrente sintético', 'st_registro' => true]);
        $this->bien->grupos()->sync([$grupoOrigen->idGrupo]);

        $intercalado = false;
        DB::listen(function (QueryExecuted $consulta) use (&$intercalado, $salaConcurrente, $grupoConcurrente): void {
            $sql = strtolower($consulta->sql);
            if ($intercalado || !str_contains($sql, 'from "bienes"') || !str_contains($sql, 'idsala') || !str_contains($sql, 'idbien')) return;
            $intercalado = true;
            $bienId = (int) $consulta->bindings[0];
            // Simula otra transacción que confirma ubicación y pivot después del mapa preliminar.
            DB::table('bien_grupo')->where('idBien', $bienId)->delete();
            DB::table('bien_grupo')->insert(['idBien' => $bienId, 'idGrupo' => $grupoConcurrente->idGrupo]);
            DB::table('bienes')->where('idBien', $bienId)->update([
                'idSala' => $salaConcurrente->idSala,
                'idGrupo' => $grupoConcurrente->idGrupo,
            ]);
        });

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/registrar', [
                'tipo' => 'TRASLADO',
                'bienes' => [$this->bien->idBien],
                'idSalaDestino' => $this->salaDestino->idSala,
                'idGruposDestino' => [],
            ])->assertStatus(409);

        $this->assertTrue($intercalado, 'La prueba debe haber intercalado el cambio entre la lectura preliminar y los bloqueos.');
        $this->assertSame((int) $salaConcurrente->idSala, (int) $this->bien->fresh()->idSala);
        $this->assertSame([(int) $grupoConcurrente->idGrupo], $this->bien->fresh()->grupos()->pluck('grupos.idGrupo')->map(fn ($id) => (int) $id)->all());
        $this->assertDatabaseCount('movimientos_bien', 0);
    }

    public function test_traslado_revalida_ambito_de_la_sala_destino_bajo_bloqueo(): void
    {
        $personalCoordinador = Personal::create(['nombre' => 'Coordinador', 'apellido' => 'Concurrencia', 'st_registro' => true]);
        $usuario = $this->createUserForPersonal($personalCoordinador, 'COORDINADOR DE AREA', []);
        DB::table('usuario_dependencias')->insert([
            'idUsuario' => $usuario->idUsuario,
            'idDependencia' => $this->dependencia->idDependencia,
            'acceso' => true,
        ]);
        DB::table('usuario_permisos_bienes')->insert([
            'idUsuario' => $usuario->idUsuario,
            'accion' => 'trasladar',
            'permitido' => true,
        ]);
        $dependenciaConcurrente = Dependencia::create(['nombre' => 'Destino reasignado', 'st_registro' => true]);

        $intercalado = false;
        DB::listen(function (QueryExecuted $consulta) use (&$intercalado, $dependenciaConcurrente): void {
            $sql = strtolower($consulta->sql);
            if ($intercalado || !str_contains($sql, 'from "bienes"') || !str_contains($sql, 'idsala') || !str_contains($sql, 'idbien')) return;
            $intercalado = true;
            // Simula el cambio de adscripción confirmado antes de que el traslado bloquee sus salas.
            DB::table('salas')->where('idSala', $this->salaDestino->idSala)->update([
                'idDependencia' => $dependenciaConcurrente->idDependencia,
                'idProgramaEstudio' => null,
            ]);
        });

        $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario])
            ->postJson('/movimientos-bienes/registrar', [
                'tipo' => 'TRASLADO',
                'bienes' => [$this->bien->idBien],
                'idSalaDestino' => $this->salaDestino->idSala,
                'idGruposDestino' => [],
            ])->assertForbidden();

        $this->assertTrue($intercalado, 'La prueba debe haber cambiado la adscripción antes de bloquear las salas.');
        $this->assertSame((int) $this->dependencia->idDependencia, (int) $this->bien->fresh()->sala->idDependencia);
        $this->assertSame((int) $dependenciaConcurrente->idDependencia, (int) $this->salaDestino->fresh()->idDependencia);
        $this->assertDatabaseCount('movimientos_bien', 0);
    }

    public function test_fallo_despues_de_actualizar_las_pivots_revierte_todo_el_lote(): void
    {
        $grupoOrigen = Grupo::create(['idSala' => $this->sala->idSala, 'nombre' => 'Grupo origen rollback', 'st_registro' => true]);
        $grupoDestino = Grupo::create(['idSala' => $this->salaDestino->idSala, 'nombre' => 'Grupo destino rollback', 'st_registro' => true]);
        $this->bien->grupos()->sync([$grupoOrigen->idGrupo]);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/custodio', ['idBien' => $this->bien->idBien, 'idPersonal' => $this->personal->idPersonal])
            ->assertOk();

        $falloInyectado = false;
        DB::listen(function (QueryExecuted $consulta) use (&$falloInyectado): void {
            if (!$falloInyectado && str_contains(strtolower($consulta->sql), 'insert into "movimiento_bien_detalle_grupos"')) {
                $falloInyectado = true;
                throw new \RuntimeException('Fallo de prueba después de aplicar el cambio de sala y pivot.');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
                ->postJson('/movimientos-bienes/registrar', [
                    'tipo' => 'TRASLADO',
                    'bienes' => [$this->bien->idBien],
                    'idSalaDestino' => $this->salaDestino->idSala,
                    'idGruposDestino' => [$grupoDestino->idGrupo],
                ]);
            $this->fail('Se esperaba la falla inyectada durante el registro de snapshots.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Fallo de prueba después de aplicar el cambio de sala y pivot.', $error->getMessage());
        }

        $this->assertTrue($falloInyectado);
        $this->assertSame((int) $this->sala->idSala, (int) $this->bien->fresh()->idSala);
        $this->assertSame([(int) $grupoOrigen->idGrupo], $this->bien->fresh()->grupos()->pluck('grupos.idGrupo')->map(fn ($id) => (int) $id)->all());
        $this->assertSame((int) $this->personal->idPersonal, (int) $this->bien->fresh()->custodiaVigente()->value('idPersonal'));
        $this->assertDatabaseCount('movimientos_bien', 1);
        $this->assertDatabaseCount('movimiento_bien_detalle_grupos', 0);
    }

    public function test_devolucion_rechaza_prestamo_no_vigente_sin_cambios(): void
    {
        [$prestamoId, $detalleIds] = $this->crearPrestamoInternoParaDevolucion([$this->bien]);
        DB::table('prestamos_bien')->where('idPrestamoBien', $prestamoId)->update(['estado' => 'DEVUELTO']);
        $movimientosAntes = DB::table('movimientos_bien')->count();
        $bienAntes = [$this->bien->idSala, $this->bien->idEstadoOperativo, $this->bien->condicionFisicaActual];

        $this->postJson('/movimientos-bienes/devolver', [
            'idPrestamoBienDetalle' => $detalleIds[0],
            'condicionFisica' => 'BUENO',
        ])->assertStatus(409);

        $this->assertDatabaseHas('prestamos_bien', ['idPrestamoBien' => $prestamoId, 'estado' => 'DEVUELTO']);
        $this->assertDatabaseHas('prestamos_bien_vigentes', ['idBien' => $this->bien->idBien, 'idPrestamoBien' => $prestamoId]);
        $this->assertDatabaseMissing('devoluciones_prestamo_bien', ['idPrestamoBienDetalle' => $detalleIds[0]]);
        $this->assertSame($movimientosAntes, DB::table('movimientos_bien')->count());
        $this->assertSame($bienAntes, [$this->bien->fresh()->idSala, $this->bien->fresh()->idEstadoOperativo, $this->bien->fresh()->condicionFisicaActual]);
    }

    public function test_devolucion_rechaza_vinculo_vigente_ausente_sin_escrituras(): void
    {
        [$prestamoId, $detalleIds] = $this->crearPrestamoInternoParaDevolucion([$this->bien]);
        DB::table('prestamos_bien_vigentes')->where('idBien', $this->bien->idBien)->delete();
        $movimientosAntes = DB::table('movimientos_bien')->count();
        $bienAntes = [$this->bien->idSala, $this->bien->idEstadoOperativo, $this->bien->condicionFisicaActual];

        $this->postJson('/movimientos-bienes/devolver', [
            'idPrestamoBienDetalle' => $detalleIds[0],
            'condicionFisica' => 'BUENO',
        ])->assertStatus(409);

        $this->assertDatabaseHas('prestamos_bien', ['idPrestamoBien' => $prestamoId, 'estado' => 'VIGENTE']);
        $this->assertDatabaseMissing('prestamos_bien_vigentes', ['idBien' => $this->bien->idBien]);
        $this->assertDatabaseMissing('devoluciones_prestamo_bien', ['idPrestamoBienDetalle' => $detalleIds[0]]);
        $this->assertSame($movimientosAntes, DB::table('movimientos_bien')->count());
        $this->assertSame($bienAntes, [$this->bien->fresh()->idSala, $this->bien->fresh()->idEstadoOperativo, $this->bien->fresh()->condicionFisicaActual]);
    }

    public function test_devolucion_rechaza_vinculo_de_otro_prestamo_y_no_lo_elimina(): void
    {
        $otroBien = $this->crearBienParaAmbito($this->sala);
        [$prestamoId, $detalleIds] = $this->crearPrestamoInternoParaDevolucion([$this->bien]);
        [$otroPrestamoId] = $this->crearPrestamoInternoParaDevolucion([$otroBien]);
        DB::table('prestamos_bien_vigentes')
            ->where('idBien', $this->bien->idBien)
            ->update(['idPrestamoBien' => $otroPrestamoId]);
        $movimientosAntes = DB::table('movimientos_bien')->count();
        $bienAntes = [$this->bien->idSala, $this->bien->idEstadoOperativo, $this->bien->condicionFisicaActual];

        $this->postJson('/movimientos-bienes/devolver', [
            'idPrestamoBienDetalle' => $detalleIds[0],
            'condicionFisica' => 'BUENO',
        ])->assertStatus(409);

        $this->assertDatabaseHas('prestamos_bien_vigentes', ['idBien' => $this->bien->idBien, 'idPrestamoBien' => $otroPrestamoId]);
        $this->assertDatabaseHas('prestamos_bien_vigentes', ['idBien' => $otroBien->idBien, 'idPrestamoBien' => $otroPrestamoId]);
        $this->assertDatabaseHas('prestamos_bien', ['idPrestamoBien' => $prestamoId, 'estado' => 'VIGENTE']);
        $this->assertDatabaseHas('prestamos_bien', ['idPrestamoBien' => $otroPrestamoId, 'estado' => 'VIGENTE']);
        $this->assertDatabaseMissing('devoluciones_prestamo_bien', ['idPrestamoBienDetalle' => $detalleIds[0]]);
        $this->assertSame($movimientosAntes, DB::table('movimientos_bien')->count());
        $this->assertSame($bienAntes, [$this->bien->fresh()->idSala, $this->bien->fresh()->idEstadoOperativo, $this->bien->fresh()->condicionFisicaActual]);
    }

    public function test_devolucion_duplicada_se_rechaza_y_preserva_el_prestamo_parcialmente_vigente(): void
    {
        $otroBien = $this->crearBienParaAmbito($this->sala);
        [$prestamoId, $detalleIds] = $this->crearPrestamoInternoParaDevolucion([$this->bien, $otroBien]);
        $payload = ['idPrestamoBienDetalle' => $detalleIds[0], 'condicionFisica' => 'BUENO'];

        $this->postJson('/movimientos-bienes/devolver', $payload)->assertOk();
        $movimientosDespuesPrimera = DB::table('movimientos_bien')->count();
        $devolucionesDespuesPrimera = DB::table('devoluciones_prestamo_bien')->count();
        $estadoDespuesPrimera = $this->bien->fresh()->idEstadoOperativo;

        $this->postJson('/movimientos-bienes/devolver', $payload)->assertStatus(409);

        $this->assertDatabaseHas('prestamos_bien', ['idPrestamoBien' => $prestamoId, 'estado' => 'VIGENTE']);
        $this->assertDatabaseHas('prestamos_bien_vigentes', ['idBien' => $otroBien->idBien, 'idPrestamoBien' => $prestamoId]);
        $this->assertSame($movimientosDespuesPrimera, DB::table('movimientos_bien')->count());
        $this->assertSame($devolucionesDespuesPrimera, DB::table('devoluciones_prestamo_bien')->count());
        $this->assertSame($estadoDespuesPrimera, $this->bien->fresh()->idEstadoOperativo);
    }

    public function test_devolucion_rechaza_inventario_abierto_en_sala_actual(): void
    {
        [$prestamoId, $detalleIds] = $this->crearPrestamoInternoParaDevolucion([$this->bien]);
        $this->crearInventarioAbiertoParaSala($this->sala);
        $movimientosAntes = DB::table('movimientos_bien')->count();

        $this->postJson('/movimientos-bienes/devolver', [
            'idPrestamoBienDetalle' => $detalleIds[0],
            'condicionFisica' => 'BUENO',
        ])->assertStatus(409);

        $this->assertDatabaseHas('prestamos_bien', ['idPrestamoBien' => $prestamoId, 'estado' => 'VIGENTE']);
        $this->assertDatabaseHas('prestamos_bien_vigentes', ['idBien' => $this->bien->idBien, 'idPrestamoBien' => $prestamoId]);
        $this->assertDatabaseMissing('devoluciones_prestamo_bien', ['idPrestamoBienDetalle' => $detalleIds[0]]);
        $this->assertSame($movimientosAntes, DB::table('movimientos_bien')->count());
        $this->assertSame((int) $this->sala->idSala, (int) $this->bien->fresh()->idSala);
    }

    public function test_devolucion_rechaza_inventario_abierto_en_sala_de_retorno_distinta(): void
    {
        [$prestamoId, $detalleIds] = $this->crearPrestamoInternoParaDevolucion([$this->bien]);
        $this->crearInventarioAbiertoParaSala($this->salaDestino);
        $movimientosAntes = DB::table('movimientos_bien')->count();

        $this->postJson('/movimientos-bienes/devolver', [
            'idPrestamoBienDetalle' => $detalleIds[0],
            'idSalaRetorno' => $this->salaDestino->idSala,
            'condicionFisica' => 'BUENO',
        ])->assertStatus(409);

        $this->assertDatabaseHas('prestamos_bien', ['idPrestamoBien' => $prestamoId, 'estado' => 'VIGENTE']);
        $this->assertDatabaseHas('prestamos_bien_vigentes', ['idBien' => $this->bien->idBien, 'idPrestamoBien' => $prestamoId]);
        $this->assertDatabaseMissing('devoluciones_prestamo_bien', ['idPrestamoBienDetalle' => $detalleIds[0]]);
        $this->assertSame($movimientosAntes, DB::table('movimientos_bien')->count());
        $this->assertSame((int) $this->sala->idSala, (int) $this->bien->fresh()->idSala);
    }

    public function test_devolucion_acepta_retorno_a_la_misma_sala_sin_inventario_abierto(): void
    {
        [, $detalleIds] = $this->crearPrestamoInternoParaDevolucion([$this->bien]);

        $respuesta = $this->postJson('/movimientos-bienes/devolver', [
            'idPrestamoBienDetalle' => $detalleIds[0],
            'idSalaRetorno' => $this->sala->idSala,
            'condicionFisica' => 'REGULAR',
        ])->assertOk();

        $devolucion = DB::table('devoluciones_prestamo_bien')->where('idPrestamoBienDetalle', $detalleIds[0])->first();
        $movimiento = DB::table('movimientos_bien')->where('idMovimientoBien', $respuesta->json('idMovimientoBien'))->first();
        $detalleMovimiento = DB::table('movimiento_bien_detalles')->where('idMovimientoBien', $respuesta->json('idMovimientoBien'))->first();
        $this->assertSame((int) $this->sala->idSala, (int) $devolucion->idSalaRetorno);
        $this->assertSame('DEVOLUCION', $movimiento->tipo);
        $this->assertSame((int) $this->sala->idSala, (int) $detalleMovimiento->idSalaOrigen);
        $this->assertSame((int) $this->sala->idSala, (int) $detalleMovimiento->idSalaDestino);
    }

    public function test_devolucion_acepta_otra_sala_sin_inventario_abierto(): void
    {
        [, $detalleIds] = $this->crearPrestamoInternoParaDevolucion([$this->bien]);

        $respuesta = $this->postJson('/movimientos-bienes/devolver', [
            'idPrestamoBienDetalle' => $detalleIds[0],
            'idSalaRetorno' => $this->salaDestino->idSala,
            'condicionFisica' => 'BUENO',
        ])->assertOk();

        $devolucion = DB::table('devoluciones_prestamo_bien')->where('idPrestamoBienDetalle', $detalleIds[0])->first();
        $detalleMovimiento = DB::table('movimiento_bien_detalles')->where('idMovimientoBien', $respuesta->json('idMovimientoBien'))->first();
        $this->assertSame((int) $this->salaDestino->idSala, (int) $devolucion->idSalaRetorno);
        $this->assertSame((int) $this->sala->idSala, (int) $detalleMovimiento->idSalaOrigen);
        $this->assertSame((int) $this->salaDestino->idSala, (int) $detalleMovimiento->idSalaDestino);
        $this->assertSame((int) $this->salaDestino->idSala, (int) $this->bien->fresh()->idSala);
    }

    private function crearPrestamoInternoParaDevolucion(array $bienes): array
    {
        $prestamoId = $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/movimientos-bienes/prestar', [
                'tipoDestinatario' => 'INTERNO',
                'idPersonalDestinatario' => $this->personal->idPersonal,
                'fechaPrevistaRetorno' => now()->addDays(2)->toDateString(),
                'bienes' => array_map(static fn (Bien $bien): int => (int) $bien->idBien, $bienes),
            ])->assertOk()->json('idPrestamoBien');

        $detalleIds = DB::table('prestamo_bien_detalles')
            ->where('idPrestamoBien', $prestamoId)
            ->orderBy('idPrestamoBienDetalle')
            ->pluck('idPrestamoBienDetalle')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        return [(int) $prestamoId, $detalleIds];
    }

    private function crearInventarioAbiertoParaSala(Sala $sala): Inventario
    {
        return Inventario::create([
            'idProgramaEstudio' => $sala->idProgramaEstudio,
            'idDependencia' => $sala->idDependencia,
            'idSala' => $sala->idSala,
            'tipoUnidadSnapshot' => $sala->idDependencia ? 'DEPENDENCIA' : 'PROGRAMA',
            'nombreUnidadSnapshot' => $sala->idDependencia ? $this->dependencia->nombre : 'Programa sintético de prueba',
            'nombreSalaSnapshot' => $sala->nombre,
            'serie' => '2026-DEV-' . Str::upper(Str::random(6)),
            'numero' => (string) random_int(10000000, 99999999),
            'fechaEntrega' => now()->toDateString(),
            'st_inventario' => 'ABIERTO',
            'st_registro' => true,
        ]);
    }

}

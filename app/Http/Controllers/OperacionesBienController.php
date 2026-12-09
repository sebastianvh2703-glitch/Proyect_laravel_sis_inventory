<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Models\Bien;
use App\Models\Dependencia;
use App\Models\DevolucionPrestamoBien;
use App\Models\EstadoOperativoBien;
use App\Models\ExtensionPrestamoBien;
use App\Models\IncidenciaBien;
use App\Models\Inventario;
use App\Models\Grupo;
use App\Models\HistorialAdscripcionSala;
use App\Models\MovimientoBien;
use App\Models\Personal;
use App\Models\PrestamoBien;
use App\Models\PrestamoBienDetalle;
use App\Models\Programa_Estudio;
use App\Models\Sala;
use App\Models\Usuario;
use App\Services\AlcanceOrganizacional;
use App\Services\BloqueoIntegridadBienes;
use App\Services\OperacionesBienService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OperacionesBienController extends Controller
{
    /** Solo lo activa una solicitud ya aprobada; nunca proviene de la petición HTTP. */
    private bool $solicitudAprobada = false;

    public function conSolicitudAprobada(): static
    {
        $this->solicitudAprobada = true;

        return $this;
    }

    public function index(AlcanceOrganizacional $alcance)
    {
        $usuario = $alcance->usuarioActual();
        $acciones = $alcance->esAdministrador($usuario)
            ? ['entregar', 'trasladar', 'asignar_responsable', 'prestar', 'extender_prestamo', 'devolver', 'reactivar', 'cambiar_estado_operativo', 'registrar_incidencia', 'corregir']
            : DB::table('usuario_permisos_bienes')->where('idUsuario', $usuario->idUsuario)->where('permitido', true)->pluck('accion')->all();
        return view('paginas.Mmovimientos', [
            'acciones' => $acciones,
            'rol' => Permisos::normalizarRol($usuario->rol?->nombreRol),
        ]);
    }

    public function opciones(AlcanceOrganizacional $alcance)
    {
        $usuario = $alcance->usuarioActual();
        $bienes = Bien::with(['sala.dependencia', 'sala.programaEstudio', 'estadoOperativo', 'marca:idMarca,nombre', 'modelo:idModelo,nombre', 'custodiaVigente.personal', 'grupos' => fn ($grupos) => $grupos->withTrashed()])
            ->where('st_registro', true)->whereHas('sala', function ($q) use ($usuario, $alcance) {
                $q->where('st_registro', true);
                $q->where(function ($unidad) {
                    $unidad->where(function ($academica) {
                        $academica->whereNotNull('idProgramaEstudio')->whereNull('idDependencia')
                            ->whereHas('programaEstudio', fn ($p) => $p->where('st_registro', true));
                    })->orWhere(function ($administrativa) {
                        $administrativa->whereNotNull('idDependencia')->whereNull('idProgramaEstudio')
                            ->whereHas('dependencia', fn ($d) => $d->where('st_registro', true));
                    });
                });
                if (!$alcance->esAdministrador($usuario)) {
                    $q->where(function ($ambito) use ($usuario, $alcance) {
                        $ambito->whereIn('idProgramaEstudio', $alcance->idsProgramas($usuario) ?: [0])
                            ->orWhereIn('idDependencia', $alcance->idsDependencias($usuario) ?: [0]);
                    });
                }
            })->orderBy('descripcion')->get(['idBien', 'idSala', 'idMarca', 'idModelo', 'descripcion', 'cbi', 'codigoPatrimonial', 'idEstadoOperativo']);

        $salas = Sala::with(['programaEstudio', 'dependencia'])->where('st_registro', true)
            ->where(function ($unidad) {
                $unidad->where(function ($academica) {
                    $academica->whereNotNull('idProgramaEstudio')->whereNull('idDependencia')
                        ->whereHas('programaEstudio', fn ($p) => $p->where('st_registro', true));
                })->orWhere(function ($administrativa) {
                    $administrativa->whereNotNull('idDependencia')->whereNull('idProgramaEstudio')
                        ->whereHas('dependencia', fn ($d) => $d->where('st_registro', true));
                });
            });
        if (!$alcance->esAdministrador($usuario)) {
            $salas->where(function ($q) use ($usuario, $alcance) {
                $q->whereIn('idProgramaEstudio', Usuario::idsProgramasOperativosParaSesion((int) $usuario->idUsuario) ?: [0])
                    ->orWhere(function ($q) use ($usuario, $alcance) {
                        $q->whereIn('idDependencia', $alcance->idsDependencias($usuario) ?: [0])
                            ->whereHas('dependencia', fn ($d) => $d->where('st_registro', true));
                    });
            });
        }

        $personal = Personal::query()->where('st_registro', true)->orderBy('apellido')->orderBy('nombre');
        $alcance->aplicarAmbitoPersonal($personal, $usuario);

        $idsEnPrestamo = DB::table('prestamos_bien_vigentes')
            ->whereIn('idBien', $bienes->pluck('idBien'))->pluck('idBien')->flip();

        $salasEnInventario = DB::table((new \App\Models\Inventario)->getTable())
            ->where('st_registro', true)->where('st_inventario', 'ABIERTO')
            ->whereIn('idSala', $bienes->pluck('idSala')->unique())->pluck('idSala')->flip();

        return response()->json([
            'bienes' => $bienes->map(fn ($bien) => [
                'idBien' => $bien->idBien,
                'etiqueta' => trim(($bien->cbi ?: 'S/N') . ' · ' . $bien->descripcion),
                'cbi' => $bien->cbi,
                'codigoPatrimonial' => $bien->codigoPatrimonial,
                'descripcion' => $bien->descripcion,
                'marca' => $bien->marca?->nombre,
                'modelo' => $bien->modelo?->nombre,
                'idSala' => $bien->idSala,
                'nombreSalaActual' => $bien->sala?->nombre,
                'gruposActuales' => $bien->grupos->map(fn ($grupo) => [
                    'idGrupo' => (int) $grupo->idGrupo,
                    'nombre' => $grupo->nombre,
                ])->values(),
                'estadoCodigo' => $bien->estadoOperativo?->codigo,
                'enPrestamo' => $idsEnPrestamo->has($bien->idBien),
                'idResponsable' => $bien->custodiaVigente?->idPersonal,
                'responsable' => $bien->custodiaVigente?->personal
                    ? trim($bien->custodiaVigente->personal->nombre . ' ' . $bien->custodiaVigente->personal->apellido)
                    : null,
                'unidad' => $bien->sala?->programaEstudio?->nombre ?? $bien->sala?->dependencia?->nombre,
                'estadoNombre' => $bien->estadoOperativo?->nombre,
                'salaEnInventario' => $salasEnInventario->has($bien->idSala),
            ]),
            'salas' => $salas->orderBy('nombre')->get(['idSala', 'nombre', 'idDependencia']),
            'dependencias' => (function () use ($usuario, $alcance) {
                $query = Dependencia::query()->where('st_registro', true)->orderBy('nombre');
                if (!$alcance->esAdministrador($usuario)) $query->whereIn('idDependencia', $alcance->idsDependencias($usuario) ?: [0]);
                return $query->get(['idDependencia', 'nombre']);
            })(),
            'personal' => $personal->get(['idPersonal', 'nombre', 'apellido'])->map(fn ($p) => ['idPersonal' => $p->idPersonal, 'nombre' => trim($p->nombre . ' ' . $p->apellido)]),
        ]);
    }

    public function gruposSala(Request $request, AlcanceOrganizacional $alcance)
    {
        $usuario = $alcance->usuarioActual();
        $idSala = (int) $request->route('idSala');
        $sala = Sala::query()->with(['programaEstudio', 'dependencia'])
            ->where('st_registro', true)->findOrFail($idSala);
        $alcance->autorizar($usuario, 'trasladar', $sala, true);

        $grupos = Grupo::query()->where('idSala', $sala->idSala)
            ->where('st_registro', true)->orderBy('nombre')
            ->get(['idGrupo', 'nombre']);

        return response()->json([
            'idSala' => (int) $sala->idSala,
            'nombreSala' => $sala->nombre,
            'grupos' => $grupos,
        ]);
    }

    public function listar(Request $request, AlcanceOrganizacional $alcance)
    {
        $request->validate([
            'desde' => ['nullable', 'date'], 'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'tipo' => ['nullable', 'string', 'max:32'], 'idBien' => ['nullable', 'integer'],
            'idSala' => ['nullable', 'integer'], 'idDependencia' => ['nullable', 'integer'], 'idPersonal' => ['nullable', 'integer'],
            'cursorFecha' => ['nullable', 'date'], 'cursorId' => ['nullable', 'integer', 'min:1'],
        ]);
        abort_if($request->filled('cursorFecha') !== $request->filled('cursorId'), 422, 'El cursor del historial está incompleto.');
        $usuario = $alcance->usuarioActual();
        $esAdministrador = $alcance->esAdministrador($usuario);
        $relaciones = [
            'detalles:idMovimientoBienDetalle,idMovimientoBien,idBien,idSalaOrigen,idSalaDestino,gruposSnapshotCompleto,nombreSalaOrigen,nombreSalaDestino,nombrePersonalAnterior,nombrePersonalNuevo',
            'detalles.bien:idBien,descripcion',
            'detalles.gruposSnapshot:idMovimientoBienDetalle,lado,nombreGrupo',
        ];
        $query = MovimientoBien::query()
            ->select(['idMovimientoBien', 'fechaMovimiento', 'tipo', 'nombreUsuario', 'referenciaDocumental'])
            ->with($relaciones)
            ->orderByDesc('fechaMovimiento')->orderByDesc('idMovimientoBien');
        if (!$alcance->esAdministrador($usuario)) {
            $this->restringirPadresATodosLosDetallesEnAmbito($query, $alcance, $usuario);
        }
        if ($request->filled('desde')) {
            $desde = \Carbon\Carbon::parse($request->input('desde'))->startOfDay()->format('Y-m-d H:i:s');
            $query->where('fechaMovimiento', '>=', $desde);
        }
        if ($request->filled('hasta')) {
            $diaSiguiente = \Carbon\Carbon::parse($request->input('hasta'))->addDay()->startOfDay()->format('Y-m-d H:i:s');
            $query->where('fechaMovimiento', '<', $diaSiguiente);
        }
        if ($request->filled('tipo')) $query->where('tipo', $request->input('tipo'));
        if ($request->filled('idBien')) $query->whereHas('detalles', fn ($d) => $d->where('idBien', (int) $request->input('idBien')));
        if ($request->filled('idSala')) {
            $sala = Sala::query()->findOrFail((int) $request->input('idSala'));
            abort_unless($alcance->puede($usuario, 'consultar', $sala), 404);
            $query->whereHas('detalles.bien', fn ($b) => $b->where('idSala', $sala->idSala));
        }
        if ($request->filled('idDependencia')) {
            $dependencia = Dependencia::query()->findOrFail((int) $request->input('idDependencia'));
            abort_unless($alcance->esAdministrador($usuario) || in_array((int) $dependencia->idDependencia, $alcance->idsDependencias($usuario), true), 404);
            $query->whereHas('detalles.bien.sala', fn ($s) => $s->where('idDependencia', $dependencia->idDependencia));
        }
        if ($request->filled('idPersonal')) {
            $idPersonal = (int) $request->input('idPersonal');
            if ($alcance->esAdministrador($usuario)) {
                $query->whereHas('detalles', fn ($d) => $d->where('idPersonalAnterior', $idPersonal)->orWhere('idPersonalNuevo', $idPersonal));
            } else {
                $programasPermitidos = $alcance->idsProgramas($usuario);
                $dependenciasPermitidas = $alcance->idsDependencias($usuario);
                $query->whereHas('detalles', function (Builder $detalle) use ($idPersonal, $programasPermitidos, $dependenciasPermitidas): void {
                    $detalle->where(function (Builder $lados) use ($idPersonal, $programasPermitidos, $dependenciasPermitidas): void {
                        foreach ([
                            ['idPersonalAnterior', 'idSalaOrigen'],
                            ['idPersonalNuevo', 'idSalaDestino'],
                        ] as [$campoPersonal, $campoSala]) {
                            $lados->orWhere(function (Builder $lado) use ($idPersonal, $campoPersonal, $campoSala, $programasPermitidos, $dependenciasPermitidas): void {
                                $lado->where("movimiento_bien_detalles.$campoPersonal", $idPersonal)
                                    ->whereExists(function ($adscripciones) use ($campoSala, $programasPermitidos, $dependenciasPermitidas): void {
                                        $adscripciones->selectRaw('1')->from('historial_adscripciones_sala as ha')
                                            ->whereColumn('ha.idSala', "movimiento_bien_detalles.$campoSala")
                                            ->whereNotNull('ha.fechaInicio')
                                            ->whereColumn('ha.fechaInicio', '<=', 'movimientos_bien.fechaMovimiento')
                                            ->where(function ($intervalo): void {
                                                $intervalo->whereNull('ha.fechaFin')
                                                    ->orWhereColumn('ha.fechaFin', '>', 'movimientos_bien.fechaMovimiento');
                                            })
                                            ->where(function ($ambito) use ($programasPermitidos, $dependenciasPermitidas): void {
                                                $ambito->where(function ($programa) use ($programasPermitidos): void {
                                                    $programa->where('ha.tipoUnidad', 'PROGRAMA')
                                                        ->whereNotNull('ha.idProgramaEstudio')->whereNull('ha.idDependencia')
                                                        ->whereIn('ha.idProgramaEstudio', $programasPermitidos ?: [0]);
                                                })->orWhere(function ($dependencia) use ($dependenciasPermitidas): void {
                                                    $dependencia->where('ha.tipoUnidad', 'DEPENDENCIA')
                                                        ->whereNotNull('ha.idDependencia')->whereNull('ha.idProgramaEstudio')
                                                        ->whereIn('ha.idDependencia', $dependenciasPermitidas ?: [0]);
                                                });
                                            })
                                            // Any second interval covering the event makes its historical scope ambiguous.
                                            ->whereNotExists(function ($solapada): void {
                                                $solapada->selectRaw('1')->from('historial_adscripciones_sala as hx')
                                                    ->whereColumn('hx.idSala', 'ha.idSala')
                                                    ->where(function ($inicio): void {
                                                        $inicio->whereNull('hx.fechaInicio')
                                                            ->orWhereColumn('hx.fechaInicio', '<=', 'movimientos_bien.fechaMovimiento');
                                                    })
                                                    ->where(function ($intervalo): void {
                                                        $intervalo->whereNull('hx.fechaFin')
                                                            ->orWhereColumn('hx.fechaFin', '>', 'movimientos_bien.fechaMovimiento');
                                                    })
                                                    ->whereColumn('hx.idAdscripcionSala', '<>', 'ha.idAdscripcionSala');
                                            });
                                    });
                            });
                        }
                    });
                });
            }
        }
        if ($request->filled('cursorFecha')) {
            $query->where(function ($cursor) use ($request) {
                $cursor->where('fechaMovimiento', '<', $request->input('cursorFecha'))
                    ->orWhere(function ($tie) use ($request) {
                        $tie->where('fechaMovimiento', '=', $request->input('cursorFecha'))
                            ->where('idMovimientoBien', '<', (int) $request->input('cursorId'));
                    });
            });
        }
        $pagina = $query->limit(101)->get();
        $hayMas = $pagina->count() > 100;
        if ($hayMas) $pagina->pop();
        $ultimo = $pagina->last();
        $snapshotVisible = $esAdministrador ? [] : $this->determinarSalasSnapshotVisibles($pagina, $alcance, $usuario);
        $filas = $pagina->map(fn (MovimientoBien $movimiento) => [
            'idMovimientoBien' => $movimiento->idMovimientoBien,
            'fechaMovimiento' => $movimiento->fechaMovimiento,
            'tipo' => $movimiento->tipo,
            'nombreUsuario' => $movimiento->nombreUsuario,
            'referenciaDocumental' => $movimiento->referenciaDocumental,
            'detalles' => $movimiento->detalles->map(fn ($detalle) => [
                'idBien' => $detalle->idBien,
                'bien' => $detalle->bien ? ['descripcion' => $detalle->bien->descripcion] : null,
                'nombreSalaOrigen' => $esAdministrador || ($snapshotVisible[$detalle->idMovimientoBienDetalle]['origen'] ?? false)
                    ? $detalle->nombreSalaOrigen : null,
                'nombreSalaDestino' => $esAdministrador || ($snapshotVisible[$detalle->idMovimientoBienDetalle]['destino'] ?? false)
                    ? $detalle->nombreSalaDestino : null,
                'nombrePersonalAnterior' => $esAdministrador || ($snapshotVisible[$detalle->idMovimientoBienDetalle]['origen'] ?? false)
                    ? $detalle->nombrePersonalAnterior : null,
                'nombrePersonalNuevo' => $esAdministrador || ($snapshotVisible[$detalle->idMovimientoBienDetalle]['destino'] ?? false)
                    ? $detalle->nombrePersonalNuevo : null,
                // Group names are filtered by the independently verified historical room side.
                ...$this->presentarGruposSnapshot($detalle, $esAdministrador, $snapshotVisible[(int) $detalle->idMovimientoBienDetalle] ?? []),
            ])->values(),
        ])->values();

        return response()->json([
            'listar' => $filas,
            'paginacion' => [
                'hayMas' => $hayMas,
                'siguiente' => $hayMas && $ultimo ? [
                    'fecha' => $ultimo->fechaMovimiento?->format('Y-m-d H:i:s'),
                    'id' => (int) $ultimo->idMovimientoBien,
                ] : null,
            ],
        ]);
    }

    /**
     * Group snapshots are recorded only by the transfer flow, after it validates
     * that origin groups belong to the source room and destination groups to
     * the target room. A non-admin can receive a side only when that room's
     * historical organizational scope was independently verified.
     */
    private function presentarGruposSnapshot($detalle, bool $esAdministrador, array $salasVisibles): array
    {
        $completo = (bool) $detalle->gruposSnapshotCompleto;
        if ($esAdministrador) {
            return [
                'grupos_snapshot_completo' => $detalle->gruposSnapshotCompleto,
                'grupos_snapshot' => $detalle->gruposSnapshot->map(fn ($grupo) => [
                    'lado' => $grupo->lado,
                    'nombreGrupo' => $grupo->nombreGrupo,
                ])->values(),
            ];
        }

        $ladosVisibles = $completo
            ? array_values(array_filter(['origen', 'destino'], fn ($lado) => $salasVisibles[$lado] ?? false))
            : [];
        $grupos = $completo
            ? $detalle->gruposSnapshot->filter(fn ($grupo) => in_array($grupo->lado, $ladosVisibles, true))
            : collect();

        return [
            'grupos_snapshot_completo' => $completo && count($ladosVisibles) === 2,
            'grupos_snapshot' => $grupos->map(fn ($grupo) => [
                'lado' => $grupo->lado,
                'nombreGrupo' => $grupo->nombreGrupo,
            ])->values(),
            'grupos_snapshot_lados_visibles' => $ladosVisibles,
        ];
    }

    /**
     * A snapshot room is visible to a non-admin only when exactly one explicit
     * historical adscription interval proves its scope at the movement time.
     * Legacy rows with an unknown start date and overlapping/invalid intervals
     * are intentionally treated as unverifiable. Current room ownership is
     * never used as a substitute for historical evidence.
     */
    private function determinarSalasSnapshotVisibles($movimientos, AlcanceOrganizacional $alcance, Usuario $usuario): array
    {
        $referencias = [];
        foreach ($movimientos as $movimiento) {
            foreach ($movimiento->detalles as $detalle) {
                foreach (['origen' => $detalle->idSalaOrigen, 'destino' => $detalle->idSalaDestino] as $lado => $idSala) {
                    if ($idSala !== null) {
                        $referencias[(int) $detalle->idMovimientoBienDetalle][$lado] = (int) $idSala;
                    }
                }
            }
        }

        $idsSalas = collect($referencias)->flatten()->unique()->values();
        if ($idsSalas->isEmpty()) return [];

        $adscripciones = HistorialAdscripcionSala::query()
            ->whereIn('idSala', $idsSalas)
            ->get(['idSala', 'idProgramaEstudio', 'idDependencia', 'tipoUnidad', 'fechaInicio', 'fechaFin'])
            ->groupBy('idSala');
        $programas = $alcance->idsProgramas($usuario);
        $dependencias = $alcance->idsDependencias($usuario);
        $resultado = [];

        foreach ($movimientos as $movimiento) {
            $fecha = $movimiento->fechaMovimiento;
            if (!$fecha) continue;
            foreach ($movimiento->detalles as $detalle) {
                foreach ($referencias[(int) $detalle->idMovimientoBienDetalle] ?? [] as $lado => $idSala) {
                    $coincidencias = ($adscripciones->get($idSala, collect()))->filter(function ($adscripcion) use ($fecha): bool {
                        $fin = $adscripcion->fechaFin !== null ? \Carbon\Carbon::parse($adscripcion->fechaFin) : null;
                        if ($adscripcion->fechaInicio === null) return $fin === null || $fin->gt($fecha);
                        $inicio = \Carbon\Carbon::parse($adscripcion->fechaInicio);
                        return $inicio->lte($fecha) && ($fin === null || $fin->gt($fecha));
                    });
                    if ($coincidencias->count() !== 1) continue;

                    $adscripcion = $coincidencias->first();
                    if ($adscripcion->fechaInicio === null) continue;
                    $idPrograma = (int) ($adscripcion->idProgramaEstudio ?? 0);
                    $idDependencia = (int) ($adscripcion->idDependencia ?? 0);
                    $coherente = $adscripcion->tipoUnidad === 'PROGRAMA'
                        ? $idPrograma > 0 && $idDependencia === 0
                        : ($adscripcion->tipoUnidad === 'DEPENDENCIA' && $idDependencia > 0 && $idPrograma === 0);
                    $autorizado = $coherente && ($idPrograma > 0
                        ? in_array($idPrograma, $programas, true)
                        : in_array($idDependencia, $dependencias, true));
                    if ($autorizado) $resultado[(int) $detalle->idMovimientoBienDetalle][$lado] = true;
                }
            }
        }

        return $resultado;
    }

    public function custodio(Request $request, AlcanceOrganizacional $alcance, OperacionesBienService $operaciones)
    {
        $datos = $request->validate(['idBien' => ['required', 'integer', 'exists:bienes,idBien'], 'idPersonal' => ['nullable', 'integer', 'exists:personales,idPersonal'], 'observaciones' => ['nullable', 'string', 'max:500']]);
        $usuario = $alcance->usuarioActual();
        return DB::transaction(function () use ($datos, $usuario, $alcance, $operaciones) {
            $bien = Bien::query()->where('st_registro', true)->lockForUpdate()->findOrFail($datos['idBien']);
            $bien->load('sala.programaEstudio', 'sala.dependencia', 'estadoOperativo');
            $alcance->autorizar($usuario, 'asignar_responsable', $bien->sala, true);
            $operaciones->bloquearSiInventarioAbierto($bien->sala);
            if (!$bien->estadoOperativo || !in_array($bien->estadoOperativo->codigo, ['DISPONIBLE', 'ASIGNADO'], true)) {
                abort(409, 'El estado operativo del bien no permite cambiar el custodio.');
            }
            if (DB::table('prestamos_bien_vigentes')->where('idBien', $bien->idBien)->exists()) abort(409, 'No se puede cambiar el custodio durante un préstamo vigente.');
            $personal = null;
            if (!empty($datos['idPersonal'])) {
                $personal = Personal::query()->where('st_registro', true)->findOrFail($datos['idPersonal']);
                $this->asegurarPersonalDentroDelAlcance($personal, $usuario, $alcance);
            }
            $anterior = $operaciones->custodioActual($bien)?->personal;
            [, $actual] = $operaciones->cambiarCustodio($bien, $personal, $usuario, $datos['observaciones'] ?? null);
            $operaciones->registrarEvento($personal ? ($anterior ? 'CAMBIO_RESPONSABLE' : 'ENTREGA') : 'CAMBIO_RESPONSABLE', $usuario, [$bien], [[
                'origen' => $bien->sala,
                'destino' => $bien->sala,
                'anterior' => $anterior,
                'nuevo' => $personal,
            ]], $datos['observaciones'] ?? null);
            return response()->json(['men' => $personal ? 'Responsable institucional actualizado.' : 'Responsable institucional retirado.']);
        }, 3);
    }

    public function movimiento(Request $request, AlcanceOrganizacional $alcance, OperacionesBienService $operaciones, BloqueoIntegridadBienes $bloqueos)
    {
        $datos = $request->validate([
            'tipo' => ['required', 'in:ENTREGA,TRASLADO,CAMBIO_RESPONSABLE'],
            // Laravel valida `exists` sobre el array con una sola consulta `whereIn`.
            // Se conservan las reglas de forma y unicidad de cada elemento.
            'bienes' => ['required', 'array', 'min:1', 'max:100', 'exists:bienes,idBien'],
            'bienes.*' => ['required', 'integer', 'distinct'],
            'idSalaDestino' => ['nullable', 'integer', 'exists:salas,idSala'],
            'idPersonalNuevo' => ['nullable', 'integer', 'exists:personales,idPersonal'],
            'idGruposDestino' => ['sometimes', 'array', 'max:100', 'exists:grupos,idGrupo'],
            'idGruposDestino.*' => ['required', 'integer', 'distinct'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
            'referenciaDocumental' => ['nullable', 'string', 'max:120'],
        ]);
        if ($datos['tipo'] === 'TRASLADO' && empty($datos['idSalaDestino'])) abort(422, 'Seleccione la sala de destino.');
        if ($datos['tipo'] === 'TRASLADO' && !empty($datos['idPersonalNuevo'])) {
            abort(422, 'El traslado de ubicación no modifica al responsable. Registre esa operación por separado.');
        }
        if ($datos['tipo'] !== 'TRASLADO'
            && (!empty($datos['idSalaDestino']) || !empty($datos['idGruposDestino']))) {
            abort(422, 'La sala y los grupos de destino solo se aceptan en un traslado.');
        }
        if (in_array($datos['tipo'], ['ENTREGA', 'CAMBIO_RESPONSABLE'], true) && empty($datos['idPersonalNuevo'])) abort(422, 'Seleccione el nuevo responsable.');
        $idsBienesSolicitados = array_map('intval', $datos['bienes']);
        sort($idsBienesSolicitados, SORT_NUMERIC);
        $salasPreliminares = $bloqueos->mapaSalasDeBienes($idsBienesSolicitados);

        return DB::transaction(function () use ($datos, $alcance, $operaciones, $bloqueos, $idsBienesSolicitados, $salasPreliminares) {
            // Orden común: salas -> bienes -> grupos -> pivot. Si una sala o ubicación cambió
            // desde la lectura preliminar, se aborta antes de validar o escribir el lote.
            $idsSalasBloqueadas = array_values(array_filter(array_merge(
                array_values($salasPreliminares),
                $datos['tipo'] === 'TRASLADO' ? [(int) $datos['idSalaDestino']] : []
            )));
            $salasBloqueadas = $bloqueos->bloquearSalas($idsSalasBloqueadas);
            $bienes = $bloqueos->bloquearBienes($idsBienesSolicitados);
            foreach ($bienes as $bienBloqueado) {
                if (($salasPreliminares[(int) $bienBloqueado->idBien] ?? null) !== ($bienBloqueado->idSala === null ? null : (int) $bienBloqueado->idSala)) {
                    abort(409, 'La ubicación de uno o más bienes cambió mientras se preparaba la operación. Vuelva a cargar la selección.');
                }
                $bienBloqueado->setRelation('sala', $bienBloqueado->idSala === null ? null : $salasBloqueadas->get((int) $bienBloqueado->idSala));
            }
            $bienes = $bienes->values();
            $destino = $datos['tipo'] === 'TRASLADO' ? $salasBloqueadas->get((int) $datos['idSalaDestino']) : null;
            if ($destino && (!$destino->st_registro || $destino->trashed())) {
                abort(409, 'La sala de destino dejó de estar operativa.');
            }
            $nuevoPersonal = !empty($datos['idPersonalNuevo']) ? Personal::query()->where('st_registro', true)->findOrFail($datos['idPersonalNuevo']) : null;
            $accion = $datos['tipo'] === 'TRASLADO' ? 'trasladar' : ($datos['tipo'] === 'ENTREGA' ? 'entregar' : 'asignar_responsable');
            $gruposDestino = collect();
            $gruposBloqueados = collect();
            $gruposActualesPorBien = [];
            if ($datos['tipo'] === 'TRASLADO') {
                $idsGruposDestino = array_map('intval', $datos['idGruposDestino'] ?? []);
                $hayGruposDisponibles = Grupo::query()->where('idSala', $destino->idSala)->where('st_registro', true)->exists();
                if (!array_key_exists('idGruposDestino', $datos) && $hayGruposDisponibles) {
                    abort(422, 'Seleccione grupos de destino o indique que el bien quedará sin grupo.');
                }
                $gruposActualesAntes = $bloqueos->idsGruposPorBien($idsBienesSolicitados);
                $idsTodosGrupos = array_merge($idsGruposDestino, ...array_values($gruposActualesAntes));
                $gruposBloqueados = $bloqueos->bloquearGrupos($idsTodosGrupos);
                $bloqueos->bloquearAsociaciones($idsBienesSolicitados);
                $gruposActualesPorBien = $bloqueos->idsGruposPorBien($idsBienesSolicitados);
                if ($gruposActualesAntes !== $gruposActualesPorBien) {
                    abort(409, 'Las asociaciones de grupo cambiaron durante la operación. Vuelva a cargar la selección.');
                }
                $gruposDestino = collect($idsGruposDestino)->map(fn ($id) => $gruposBloqueados->get((int) $id));
                if ($gruposDestino->contains(fn ($grupo) => !$grupo || !$grupo->st_registro || $grupo->trashed())) {
                    abort(422, 'Uno o más grupos de destino no existen o están inactivos.');
                }
                if ($gruposDestino->contains(fn ($grupo) => (int) $grupo->idSala !== (int) $destino->idSala)) {
                    abort(422, 'Todos los grupos deben pertenecer a la sala de destino seleccionada.');
                }
            }
            $usuario = $alcance->usuarioActual();
            $detalles = [];
            $detallesPorBien = [];
            $estadosTraslado = [];
            $idsBienesConPrestamo = DB::table('prestamos_bien_vigentes')
                ->whereIn('idBien', $idsBienesSolicitados)->pluck('idBien')->map(fn ($id) => (int) $id)->all();
            if ($idsBienesConPrestamo !== []) {
                abort(409, 'No se puede cambiar un bien mientras tenga un préstamo vigente.');
            }

            // Las relaciones se cargan por lote; el estado solo es necesario si
            // esta operación asignará un responsable nuevo.
            if ($nuevoPersonal) {
                $bienes->load('estadoOperativo');
            }

            // La transferencia necesita capturar el custodio vigente en cada
            // snapshot aunque no cambie la custodia. Las operaciones con
            // responsable nuevo reutilizan los mismos bloqueos y relaciones.
            $estadoCustodiaDestino = $nuevoPersonal ? $operaciones->estado('ASIGNADO') : null;

            // Los bienes ya están bloqueados. Valida cada sala implicada una sola
            // vez, manteniendo la autorización por bien y el orden de bloqueos.
            $salasInventarioComprobadas = [];
            $validarInventarioUnaVez = function (?Sala $sala) use (&$salasInventarioComprobadas, $operaciones): void {
                if (!$sala) return;
                $idSala = (int) $sala->idSala;
                if (isset($salasInventarioComprobadas[$idSala])) return;
                $operaciones->bloquearSiInventarioAbierto($sala);
                $salasInventarioComprobadas[$idSala] = true;
            };
            $gruposOrigenPorBien = [];
            foreach ($bienes as $bien) {
                if ($nuevoPersonal && (!$bien->estadoOperativo || !in_array($bien->estadoOperativo->codigo, ['DISPONIBLE', 'ASIGNADO'], true))) {
                    abort(409, 'El estado operativo del bien no permite asignar un responsable.');
                }
                $alcance->autorizar($usuario, $accion, $bien->sala, true, true);
                $validarInventarioUnaVez($bien->sala);
                // El destino lo pidió quien tiene ese ámbito; aquí basta con el origen.
                if ($destino && !$this->solicitudAprobada) $alcance->autorizar($usuario, 'trasladar', $destino, true, true);
                if ($destino) $validarInventarioUnaVez($destino);
                if ($datos['tipo'] === 'TRASLADO') {
                    if ((int) $destino->idSala === (int) $bien->idSala) {
                        abort(422, 'La sala de destino debe ser distinta de la sala actual de todos los bienes seleccionados.');
                    }
                    $gruposOrigen = collect($gruposActualesPorBien[(int) $bien->idBien] ?? [])
                        ->map(fn ($idGrupo) => $gruposBloqueados->get((int) $idGrupo))->values();
                    if ($gruposOrigen->contains(fn ($grupo) => (int) $grupo->idSala !== (int) $bien->idSala)) {
                        abort(409, 'El bien tiene una asociación de grupo que no corresponde a su sala actual. No se realizó el traslado.');
                    }
                    $gruposOrigenPorBien[(int) $bien->idBien] = $gruposOrigen;
                }
                if ($nuevoPersonal) {
                    $this->asegurarPersonalDentroDelAlcance($nuevoPersonal, $usuario, $alcance);
                }
            }

            // Custodias del lote en un único orden estable, después de salas,
            // bienes, grupos y pivots. Evita lecturas y bloqueos por bien.
            $custodiasActuales = $operaciones->bloquearCustodiasActuales($idsBienesSolicitados);
            // Cada operación tiene su propósito: Entregar asigna al primer responsable de un bien
            // sin custodio; Cambiar responsable pasa la custodia de una persona a otra distinta.
            // La aprobación de una solicitud entre salas conserva su regla propia.
            if (!$this->solicitudAprobada && in_array($datos['tipo'], ['ENTREGA', 'CAMBIO_RESPONSABLE'], true)) {
                foreach ($bienes as $bien) {
                    $actual = $custodiasActuales->get((int) $bien->idBien)?->personal;
                    $etiqueta = $bien->cbi ?: ($bien->codigoPatrimonial ?: 'Bien #' . $bien->idBien);
                    if ($datos['tipo'] === 'ENTREGA' && $actual) {
                        abort(409, "{$etiqueta} ya tiene responsable ({$actual->nombre} {$actual->apellido}). Use «Cambiar responsable» para pasarlo a otra persona.");
                    }
                    if ($datos['tipo'] === 'CAMBIO_RESPONSABLE' && !$actual) {
                        abort(409, "{$etiqueta} no tiene responsable. Use «Entregar» para asignarle el primero.");
                    }
                    if ($datos['tipo'] === 'CAMBIO_RESPONSABLE' && (int) $actual->idPersonal === (int) $nuevoPersonal->idPersonal) {
                        abort(409, "{$etiqueta} ya está a cargo de esa persona. Elija un responsable distinto.");
                    }
                }
            }
            foreach ($bienes as $bien) {
                $custodiaActual = $custodiasActuales->get((int) $bien->idBien);
                $anterior = $custodiaActual?->personal;
                $unidadAnterior = $bien->sala;
                $gruposOrigen = $gruposOrigenPorBien[(int) $bien->idBien] ?? collect();
                if ($nuevoPersonal) {
                    $operaciones->cambiarCustodio(
                        $bien,
                        $nuevoPersonal,
                        $usuario,
                        $datos['observaciones'] ?? null,
                        $custodiaActual,
                        true,
                        $estadoCustodiaDestino
                    );
                }
                if ($datos['tipo'] === 'TRASLADO') {
                    $estadosTraslado[$bien->idBien] = [
                        'bien' => $bien,
                        'salaOrigen' => $unidadAnterior,
                        'gruposOrigen' => $gruposOrigen,
                        'custodio' => $anterior,
                    ];
                }
                $detallesPorBien[$bien->idBien] = [
                    'origen' => $unidadAnterior,
                    'destino' => $destino ?? $unidadAnterior,
                    'anterior' => $anterior,
                    'nuevo' => $nuevoPersonal ?? $anterior,
                ];
                if ($datos['tipo'] === 'TRASLADO') {
                    $detallesPorBien[$bien->idBien]['gruposOrigen'] = $gruposOrigen;
                    $detallesPorBien[$bien->idBien]['gruposDestino'] = $gruposDestino;
                }
            }

            $filasPivotDestino = [];
            $idsBienesTrasladados = [];
            foreach ($bienes as $bien) {
                $estadoTraslado = $estadosTraslado[$bien->idBien] ?? null;
                if ($estadoTraslado) {
                    $bien->update([
                        'idSala' => $destino->idSala,
                        'idGrupo' => $gruposDestino->count() === 1 ? $gruposDestino->first()->idGrupo : null,
                    ]);
                    $idsBienesTrasladados[] = (int) $bien->idBien;
                    foreach ($gruposDestino as $grupoDestino) {
                        $filasPivotDestino[] = [
                            'idBien' => (int) $bien->idBien,
                            'idGrupo' => (int) $grupoDestino->idGrupo,
                        ];
                    }
                }
            }
            if ($idsBienesTrasladados !== []) {
                // Las pivots fueron bloqueadas y comparadas arriba. Una sola
                // sustitución conserva la asignación exacta del lote.
                DB::table('bien_grupo')->whereIn('idBien', $idsBienesTrasladados)->delete();
                foreach (array_chunk($filasPivotDestino, 500) as $lotePivot) {
                    DB::table('bien_grupo')->insert($lotePivot);
                }
            }
            $detalles = array_values($detallesPorBien);
            $evento = $operaciones->registrarEvento($datos['tipo'], $usuario, $bienes->all(), $detalles, $datos['observaciones'] ?? null, $datos['referenciaDocumental'] ?? null);
            return response()->json(['men' => 'Movimiento institucional registrado.', 'idMovimientoBien' => $evento->idMovimientoBien]);
        }, 3);
    }

    public function prestar(Request $request, AlcanceOrganizacional $alcance, OperacionesBienService $operaciones)
    {
        $datos = $request->validate([
            'tipoDestinatario' => ['required', 'in:INTERNO,EXTERNO'],
            'idPersonalDestinatario' => ['nullable', 'integer', 'exists:personales,idPersonal', 'required_if:tipoDestinatario,INTERNO'],
            'nombreDestinatarioExterno' => ['nullable', 'string', 'max:120', 'required_if:tipoDestinatario,EXTERNO'],
            'entidadExterna' => ['nullable', 'string', 'max:120'],
            'fechaPrevistaRetorno' => ['required', 'date', 'after_or_equal:today'],
            'bienes' => ['required', 'array', 'min:1', 'max:100'],
            'bienes.*' => ['required', 'integer', 'distinct', 'exists:bienes,idBien'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
            'referenciaDocumental' => ['nullable', 'string', 'max:120'],
        ]);
        $usuario = $alcance->usuarioActual();

        return DB::transaction(function () use ($datos, $usuario, $alcance, $operaciones) {
            $personal = !empty($datos['idPersonalDestinatario']) ? Personal::query()->where('st_registro', true)->findOrFail($datos['idPersonalDestinatario']) : null;

            // Bloquea siempre los bienes en orden numérico para evitar ciclos
            // de espera cuando dos lotes iguales llegan en órdenes opuestos.
            // La colección se reordena después según la petición original,
            // conservando el orden visible de los detalles y eventos.
            $idsSolicitados = collect($datos['bienes'])->map(fn ($id) => (int) $id)->values();
            $idsOrdenados = $idsSolicitados->sort()->values();
            $bienesBloqueados = $idsOrdenados->map(fn ($id) => Bien::query()
                ->where('st_registro', true)
                ->lockForUpdate()
                ->with(['sala.programaEstudio', 'sala.dependencia', 'estadoOperativo'])
                ->findOrFail($id));
            $bienesPorId = $bienesBloqueados->keyBy('idBien');
            $bienes = $idsSolicitados->map(fn ($id) => $bienesPorId->get($id));
            foreach ($bienes as $bien) {
                $alcance->autorizar($usuario, 'prestar', $bien->sala, true);
                if ($personal) $this->asegurarPersonalDentroDelAlcance($personal, $usuario, $alcance);
                if (!$bien->estadoOperativo || !in_array($bien->estadoOperativo->codigo, ['DISPONIBLE', 'ASIGNADO'], true)) abort(409, 'El bien no está disponible para préstamo.');
                if (DB::table('prestamos_bien_vigentes')->where('idBien', $bien->idBien)->exists()) abort(409, 'Uno de los bienes ya tiene un préstamo vigente.');
                $operaciones->bloquearSiInventarioAbierto($bien->sala);
                if ($personal && $datos['tipoDestinatario'] === 'EXTERNO') abort(422, 'El préstamo externo no puede asociarse a Personal.');
            }
            $prestamo = PrestamoBien::create([
                'tipoDestinatario' => $datos['tipoDestinatario'],
                'idPersonalDestinatario' => $personal?->idPersonal,
                'nombreDestinatarioExterno' => $datos['nombreDestinatarioExterno'] ?? null,
                'entidadExterna' => $datos['entidadExterna'] ?? null,
                'fechaPrestamo' => now(),
                'fechaPrevistaRetorno' => $datos['fechaPrevistaRetorno'],
                'estado' => 'VIGENTE',
                'idUsuario' => $usuario->idUsuario,
                'nombreUsuario' => $usuario->nickname,
                'observaciones' => $datos['observaciones'] ?? null,
                'referenciaDocumental' => $datos['referenciaDocumental'] ?? null,
                'fechaRegistro' => now(),
            ]);
            foreach ($bienes as $bien) {
                $origen = $bien->sala;
                $detalle = PrestamoBienDetalle::create([
                    'idPrestamoBien' => $prestamo->idPrestamoBien,
                    'idBien' => $bien->idBien,
                    'idSalaOrigen' => $origen?->idSala,
                    'nombreSalaOrigen' => $origen?->nombre,
                ]);
                DB::table('prestamos_bien_vigentes')->insert(['idBien' => $bien->idBien, 'idPrestamoBien' => $prestamo->idPrestamoBien]);
                if ($datos['tipoDestinatario'] === 'EXTERNO') $bien->update(['idEstadoOperativo' => $operaciones->estado('PRESTAMO_EXTERNO')->idEstadoOperativo]);
                $operaciones->registrarEvento('PRESTAMO', $usuario, [$bien], [['origen' => $origen, 'destino' => $origen]], $datos['observaciones'] ?? null, $datos['referenciaDocumental'] ?? null);
            }
            return response()->json(['men' => 'Préstamo registrado.', 'idPrestamoBien' => $prestamo->idPrestamoBien]);
        }, 3);
    }

    public function extenderPrestamo(Request $request, AlcanceOrganizacional $alcance)
    {
        $datos = $request->validate(['idPrestamoBien' => ['required', 'integer', 'exists:prestamos_bien,idPrestamoBien'], 'fechaNueva' => ['required', 'date', 'after:today'], 'motivo' => ['required', 'string', 'min:5', 'max:500']]);
        $usuario = $alcance->usuarioActual();
        return DB::transaction(function () use ($datos, $usuario, $alcance) {
            $prestamo = PrestamoBien::query()->where('estado', 'VIGENTE')->lockForUpdate()->findOrFail($datos['idPrestamoBien']);
            $bienes = $prestamo->detalles()->with('bien.sala')->get();
            foreach ($bienes as $detalle) $alcance->autorizar($usuario, 'extender_prestamo', $detalle->bien?->sala, true);
            $anterior = $prestamo->fechaPrevistaRetorno->format('Y-m-d');
            $nueva = $datos['fechaNueva'];
            if ($nueva <= $anterior) abort(422, 'La nueva fecha debe ser posterior a la fecha vigente.');
            ExtensionPrestamoBien::create(['idPrestamoBien' => $prestamo->idPrestamoBien, 'fechaAnterior' => $anterior, 'fechaNueva' => $nueva, 'motivo' => trim($datos['motivo']), 'idUsuario' => $usuario->idUsuario, 'nombreUsuario' => $usuario->nickname, 'fechaRegistro' => now()]);
            $prestamo->update(['fechaPrevistaRetorno' => $nueva]);
            return response()->json(['men' => 'Plazo de préstamo extendido.']);
        }, 3);
    }

    public function devolverPrestamo(
        Request $request,
        AlcanceOrganizacional $alcance,
        OperacionesBienService $operaciones,
        BloqueoIntegridadBienes $bloqueos
    )
    {
        $datos = $request->validate([
            'idPrestamoBienDetalle' => ['required', 'integer', 'exists:prestamo_bien_detalles,idPrestamoBienDetalle'],
            'idSalaRetorno' => ['nullable', 'integer', 'exists:salas,idSala'],
            'condicionFisica' => ['required', 'in:NUEVO,BUENO,REGULAR,MALO,DAÑADO'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
            'danios' => ['nullable', 'string', 'max:2000'],
            'requiereRevision' => ['nullable', 'boolean'],
            'idPersonalRecibe' => ['nullable', 'integer', 'exists:personales,idPersonal'],
        ]);
        $usuario = $alcance->usuarioActual();
        $idPrestamoBien = PrestamoBienDetalle::query()
            ->whereKey($datos['idPrestamoBienDetalle'])
            ->value('idPrestamoBien');
        abort_unless($idPrestamoBien !== null, 404);

        return DB::transaction(function () use ($datos, $usuario, $alcance, $operaciones, $bloqueos, $idPrestamoBien) {
            // Serializa devoluciones de bienes distintos del mismo préstamo.
            // El bloqueo del préstamo padre precede a detalle y bien, igual que
            // en extenderPrestamo(), para que solo una transacción decida si
            // corresponde cerrar el préstamo.
            $prestamo = PrestamoBien::query()->lockForUpdate()->findOrFail($idPrestamoBien);
            $detalle = PrestamoBienDetalle::query()
                ->lockForUpdate()
                ->findOrFail($datos['idPrestamoBienDetalle']);
            if ((int) $detalle->idPrestamoBien !== (int) $prestamo->idPrestamoBien) {
                abort(409, 'El detalle del préstamo cambió durante la devolución.');
            }

            if ($prestamo->estado !== 'VIGENTE') {
                abort(409, 'El préstamo ya no está vigente.');
            }

            // Read the current room, then lock all involved rooms in ID order
            // before locking the asset, matching transfer and inventory flows.
            $bienPreliminar = Bien::query()->findOrFail($detalle->idBien);
            $idSalaActualEsperada = $bienPreliminar->idSala === null ? null : (int) $bienPreliminar->idSala;
            $idSalaRetorno = !empty($datos['idSalaRetorno'])
                ? (int) $datos['idSalaRetorno']
                : ($detalle->idSalaOrigen === null ? null : (int) $detalle->idSalaOrigen);
            $idsSalasBloqueadas = array_values(array_unique(array_filter([
                $idSalaActualEsperada,
                $idSalaRetorno,
            ], static fn (?int $idSala): bool => $idSala !== null && $idSala > 0)));
            $salasBloqueadas = $bloqueos->bloquearSalas($idsSalasBloqueadas);

            $bien = Bien::query()->lockForUpdate()->findOrFail($detalle->idBien);
            $idSalaActual = $bien->idSala === null ? null : (int) $bien->idSala;
            if ($idSalaActual !== $idSalaActualEsperada) {
                abort(409, 'La ubicación del bien cambió durante la devolución. Vuelva a cargar el préstamo.');
            }

            $salaActual = $idSalaActual === null ? null : $salasBloqueadas->get($idSalaActual);
            $bien->setRelation('sala', $salaActual);
            $detalle->setRelation('bien', $bien);
            $alcance->autorizar($usuario, 'devolver', $salaActual, true, true);

            $sala = $idSalaRetorno === null ? null : $salasBloqueadas->get($idSalaRetorno);
            abort_unless($sala && $sala->st_registro && !$sala->trashed(), 404);
            abort_unless($sala && $alcance->estaEnAmbito($usuario, $sala, true), 403);

            if (DevolucionPrestamoBien::where('idPrestamoBienDetalle', $detalle->idPrestamoBienDetalle)->exists()) {
                abort(409, 'Este bien ya tiene una devolución registrada.');
            }

            $vinculoVigente = DB::table('prestamos_bien_vigentes')
                ->where('idBien', $detalle->idBien)
                ->lockForUpdate()
                ->first();
            if (!$vinculoVigente || (int) $vinculoVigente->idPrestamoBien !== (int) $prestamo->idPrestamoBien) {
                abort(409, 'El bien no tiene un vínculo vigente con este préstamo.');
            }

            foreach ($salasBloqueadas->unique('idSala') as $salaBloqueada) {
                $operaciones->bloquearSiInventarioAbierto($salaBloqueada);
            }

            $requiereRevision = (bool) ($datos['requiereRevision'] ?? false);
            if ($datos['condicionFisica'] === 'DAÑADO') $requiereRevision = true;
            $personalRecibe = !empty($datos['idPersonalRecibe']) ? Personal::query()->where('st_registro', true)->findOrFail($datos['idPersonalRecibe']) : null;
            if ($personalRecibe) $this->asegurarPersonalDentroDelAlcance($personalRecibe, $usuario, $alcance);
            DevolucionPrestamoBien::create([
                'idPrestamoBienDetalle' => $detalle->idPrestamoBienDetalle,
                'idSalaRetorno' => $sala->idSala,
                'nombreSalaRetorno' => $sala->nombre,
                'condicionFisica' => $datos['condicionFisica'],
                'observaciones' => $datos['observaciones'] ?? null,
                'danios' => $datos['danios'] ?? null,
                'requiereRevision' => $requiereRevision,
                'idPersonalRecibe' => $personalRecibe?->idPersonal,
                'nombrePersonalRecibe' => $personalRecibe ? trim($personalRecibe->nombre . ' ' . $personalRecibe->apellido) : null,
                'idUsuario' => $usuario->idUsuario,
                'nombreUsuario' => $usuario->nickname,
                'fechaDevolucion' => now(),
            ]);
            $custodio = $bien->custodias()->where('vigente', true)->first();
            $estado = $requiereRevision ? 'EN_REVISION' : ($custodio ? 'ASIGNADO' : 'DISPONIBLE');
            $bien->update([
                'idSala' => $sala->idSala,
                'condicionFisicaActual' => $datos['condicionFisica'],
                'idEstadoOperativo' => $operaciones->estado($estado)->idEstadoOperativo,
            ]);
            $vinculosEliminados = DB::table('prestamos_bien_vigentes')
                ->where('idBien', $bien->idBien)
                ->where('idPrestamoBien', $prestamo->idPrestamoBien)
                ->delete();
            if ($vinculosEliminados !== 1) {
                abort(409, 'El vínculo vigente cambió durante la devolución.');
            }
            $evento = $operaciones->registrarEvento('DEVOLUCION', $usuario, [$bien], [['origen' => $detalle->bien->sala, 'destino' => $sala]], $datos['observaciones'] ?? null);
            $restantes = DB::table('prestamos_bien_vigentes')->where('idPrestamoBien', $detalle->idPrestamoBien)->exists();
            if (!$restantes) $prestamo->update(['estado' => 'DEVUELTO']);
            return response()->json(['men' => 'Devolución registrada.', 'idMovimientoBien' => $evento->idMovimientoBien]);
        }, 3);
    }

    public function registrarIncidencia(Request $request, AlcanceOrganizacional $alcance, OperacionesBienService $operaciones)
    {
        $datos = $request->validate(['idBien' => ['required', 'integer', 'exists:bienes,idBien'], 'tipo' => ['required', 'in:PERDIDA,ROBO'], 'descripcion' => ['required', 'string', 'min:5', 'max:3000']]);
        $usuario = $alcance->usuarioActual();
        return DB::transaction(function () use ($datos, $usuario, $alcance, $operaciones) {
            $bien = Bien::with(['sala.programaEstudio', 'sala.dependencia'])->where('st_registro', true)->lockForUpdate()->findOrFail($datos['idBien']);
            $alcance->autorizar($usuario, 'registrar_incidencia', $bien->sala, true);
            $operaciones->bloquearSiInventarioAbierto($bien->sala);
            if (IncidenciaBien::query()->where('idBien', $bien->idBien)->where('estado', 'INVESTIGACION')->exists()) {
                abort(409, 'El bien ya tiene una investigación abierta.');
            }
            IncidenciaBien::create(['idBien' => $bien->idBien, 'tipo' => $datos['tipo'], 'estado' => 'INVESTIGACION', 'descripcion' => trim($datos['descripcion']), 'idUsuarioRegistro' => $usuario->idUsuario, 'nombreUsuarioRegistro' => $usuario->nickname, 'fechaRegistro' => now(), 'created_at' => now()]);
            $bien->update(['idEstadoOperativo' => $operaciones->estado('EN_INVESTIGACION')->idEstadoOperativo]);
            $operaciones->registrarEvento('INCIDENCIA_' . $datos['tipo'], $usuario, [$bien], [['origen' => $bien->sala, 'destino' => $bien->sala]], $datos['descripcion']);
            return response()->json(['men' => 'Incidencia registrada y bien puesto en investigación.']);
        }, 3);
    }

    public function confirmarIncidencia(Request $request, AlcanceOrganizacional $alcance, OperacionesBienService $operaciones)
    {
        $datos = $request->validate(['idIncidenciaBien' => ['required', 'integer', 'exists:incidencias_bien,idIncidenciaBien'], 'resultadoInvestigacion' => ['required', 'string', 'min:5', 'max:3000'], 'confirmado' => ['required', 'boolean']]);
        $usuario = $alcance->usuarioActual();
        return DB::transaction(function () use ($datos, $usuario, $alcance, $operaciones) {
            $incidencia = IncidenciaBien::with('bien.sala')->lockForUpdate()->findOrFail($datos['idIncidenciaBien']);
            $alcance->autorizar($usuario, 'registrar_incidencia', $incidencia->bien?->sala, true);
            $operaciones->bloquearSiInventarioAbierto($incidencia->bien?->sala);
            if ($incidencia->estado !== 'INVESTIGACION') abort(409, 'La incidencia ya fue resuelta.');
            $estado = $datos['confirmado'] ? 'CONFIRMADA' : 'DESCARTADA';
            $incidencia->update(['estado' => $estado, 'resultadoInvestigacion' => trim($datos['resultadoInvestigacion']), 'idUsuarioConfirmacion' => $usuario->idUsuario, 'nombreUsuarioConfirmacion' => $usuario->nickname, 'fechaConfirmacion' => now()]);
            if ($datos['confirmado']) {
                $codigo = $incidencia->tipo === 'PERDIDA' ? 'PERDIDA_CONFIRMADA' : 'ROBO_CONFIRMADO';
                $incidencia->bien->update(['idEstadoOperativo' => $operaciones->estado($codigo)->idEstadoOperativo]);
            } else {
                $custodio = $incidencia->bien->custodias()->where('vigente', true)->exists();
                $prestamoExternoVigente = PrestamoBien::query()->where('estado', 'VIGENTE')
                    ->where('tipoDestinatario', 'EXTERNO')
                    ->whereHas('detalles', fn ($q) => $q->where('idBien', $incidencia->bien->idBien))
                    ->exists();
                $codigo = $prestamoExternoVigente ? 'PRESTAMO_EXTERNO' : ($custodio ? 'ASIGNADO' : 'DISPONIBLE');
                $incidencia->bien->update(['idEstadoOperativo' => $operaciones->estado($codigo)->idEstadoOperativo]);
            }
            $operaciones->registrarEvento('RESOLUCION_INCIDENCIA', $usuario, [$incidencia->bien], [['origen' => $incidencia->bien->sala, 'destino' => $incidencia->bien->sala]], $datos['resultadoInvestigacion']);
            return response()->json(['men' => 'Resultado de investigación registrado.']);
        }, 3);
    }

    public function reactivar(Request $request, AlcanceOrganizacional $alcance, OperacionesBienService $operaciones)
    {
        $datos = $request->validate(['idBien' => ['required', 'integer', 'exists:bienes,idBien'], 'motivo' => ['required', 'string', 'min:5', 'max:500']]);
        $usuario = $alcance->usuarioActual();
        return DB::transaction(function () use ($datos, $usuario, $alcance, $operaciones) {
            $bien = Bien::with(['sala.programaEstudio', 'sala.dependencia', 'estadoOperativo'])->lockForUpdate()->findOrFail($datos['idBien']);
            $alcance->autorizar($usuario, 'reactivar', $bien->sala, true);
            $operaciones->bloquearSiInventarioAbierto($bien->sala);
            if (DB::table('prestamos_bien_vigentes')->where('idBien', $bien->idBien)->exists()) abort(409, 'No se puede reactivar un bien con préstamo vigente.');
            abort_unless(in_array($bien->estadoOperativo?->codigo, ['EN_REVISION', 'EN_MANTENIMIENTO'], true), 409, 'Solo bienes en revisión o mantenimiento pueden reactivarse por esta acción.');
            $custodio = $bien->custodias()->where('vigente', true)->exists();
            $bien->update(['idEstadoOperativo' => $operaciones->estado($custodio ? 'ASIGNADO' : 'DISPONIBLE')->idEstadoOperativo]);
            $operaciones->registrarEvento('REACTIVACION', $usuario, [$bien], [['origen' => $bien->sala, 'destino' => $bien->sala]], $datos['motivo']);
            return response()->json(['men' => 'Bien reactivado.']);
        }, 3);
    }

    public function revertirMovimiento(Request $request, AlcanceOrganizacional $alcance, OperacionesBienService $operaciones, BloqueoIntegridadBienes $bloqueos)
    {
        $datos = $request->validate([
            'idMovimientoBien' => ['required', 'integer', 'exists:movimientos_bien,idMovimientoBien'],
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        return DB::transaction(function () use ($datos, $alcance, $operaciones, $bloqueos) {
            $original = MovimientoBien::with(['detalles.gruposSnapshot'])->lockForUpdate()->findOrFail($datos['idMovimientoBien']);
            if (!in_array($original->tipo, ['TRASLADO', 'ENTREGA', 'CAMBIO_RESPONSABLE'], true)) abort(409, 'Este tipo de evento no admite reversión directa.');
            if (MovimientoBien::query()->where('idMovimientoRelacionado', $original->idMovimientoBien)->exists()) abort(409, 'El evento ya tiene una corrección asociada.');

            $detallesOriginales = $original->detalles->sortBy('idBien')->values();
            $idsBienesOriginales = $detallesOriginales->pluck('idBien')->map(fn ($id) => (int) $id)->all();
            $salasActualesAntes = $bloqueos->mapaSalasDeBienes($idsBienesOriginales);
            $idsSalasBloqueadas = [];
            foreach ($detallesOriginales as $detalleOriginal) {
                $idsSalasBloqueadas[] = $detalleOriginal->idSalaOrigen;
                $idsSalasBloqueadas[] = $detalleOriginal->idSalaDestino;
            }
            $idsSalasBloqueadas = array_merge($idsSalasBloqueadas, array_values($salasActualesAntes));
            $salasBloqueadas = $bloqueos->bloquearSalas($idsSalasBloqueadas);
            $bienesBloqueados = $bloqueos->bloquearBienes($idsBienesOriginales, false);
            foreach ($bienesBloqueados as $bienBloqueado) {
                if (($salasActualesAntes[(int) $bienBloqueado->idBien] ?? null) !== ($bienBloqueado->idSala === null ? null : (int) $bienBloqueado->idSala)) {
                    abort(409, 'La ubicación de un bien cambió durante la corrección. Vuelva a cargar el movimiento.');
                }
                $bienBloqueado->setRelation('sala', $bienBloqueado->idSala === null ? null : $salasBloqueadas->get((int) $bienBloqueado->idSala));
            }

            $gruposBloqueados = collect();
            $gruposActualesPorBien = [];
            if ($original->tipo === 'TRASLADO') {
                $gruposActualesAntes = $bloqueos->idsGruposPorBien($idsBienesOriginales);
                $idsGruposSnapshot = $detallesOriginales->flatMap(fn ($detalle) => $detalle->gruposSnapshot->pluck('idGrupo'))
                    ->filter()->map(fn ($id) => (int) $id)->all();
                $idsGruposActuales = array_merge([], ...array_values($gruposActualesAntes));
                $gruposBloqueados = $bloqueos->bloquearGrupos(array_merge($idsGruposSnapshot, $idsGruposActuales));
                $bloqueos->bloquearAsociaciones($idsBienesOriginales);
                $gruposActualesPorBien = $bloqueos->idsGruposPorBien($idsBienesOriginales);
                if ($gruposActualesAntes !== $gruposActualesPorBien) {
                    abort(409, 'Las asociaciones de grupo cambiaron durante la corrección. Vuelva a cargar el movimiento.');
                }
            }

            $usuario = $alcance->usuarioActual();
            $planes = [];
            foreach ($detallesOriginales as $detalle) {
                $bien = $bienesBloqueados->get((int) $detalle->idBien);
                if (!$bien) abort(409, 'Uno o más bienes del movimiento ya no están disponibles.');
                $bien->load('estadoOperativo');
                $alcance->autorizar($usuario, 'corregir', $bien->sala, true);
                if (DB::table('prestamos_bien_vigentes')->where('idBien', $bien->idBien)->exists()) abort(409, 'No se puede corregir un movimiento mientras el bien tenga un préstamo vigente.');
                $salaActual = $bien->sala;
                $salaEsperada = $detalle->idSalaDestino;
                if ($salaEsperada !== null && (int) $bien->idSala !== (int) $salaEsperada) abort(409, 'El bien cambió de ubicación después del evento. No se aplicó la corrección.');
                $cambiaUbicacion = $detalle->idSalaOrigen !== null && $detalle->idSalaDestino !== null
                    && (int) $detalle->idSalaOrigen !== (int) $detalle->idSalaDestino;
                $idsGruposOrigen = [];
                $gruposActuales = collect();
                if ($original->tipo === 'TRASLADO') {
                    if (!$detalle->gruposSnapshotCompleto) {
                        abort(409, 'El movimiento histórico no contiene snapshots de grupos; no se puede revertir con seguridad.');
                    }
                    $hayTrasladoPosterior = DB::table('movimiento_bien_detalles as md')
                        ->join('movimientos_bien as m', 'm.idMovimientoBien', '=', 'md.idMovimientoBien')
                        ->where('md.idBien', $bien->idBien)
                        ->where('m.idMovimientoBien', '>', $original->idMovimientoBien)
                        ->whereIn('m.tipo', ['TRASLADO', 'CORRECCION'])
                        ->exists();
                    if ($hayTrasladoPosterior) {
                        abort(409, 'Existe un movimiento posterior del bien. No se sobrescribieron su sala ni sus grupos.');
                    }

                    $filasGruposOrigen = $detalle->gruposSnapshot->where('lado', 'origen')->values();
                    $filasGruposDestino = $detalle->gruposSnapshot->where('lado', 'destino')->values();
                    if ($filasGruposOrigen->contains(fn ($fila) => $fila->idGrupo === null)
                        || $filasGruposDestino->contains(fn ($fila) => $fila->idGrupo === null)) {
                        abort(409, 'Un grupo del snapshot fue eliminado físicamente y ya no puede restaurarse.');
                    }
                    $idsGruposOrigen = $filasGruposOrigen->pluck('idGrupo')->map(fn ($id) => (int) $id)->all();
                    $idsGruposDestinoEsperados = $filasGruposDestino->pluck('idGrupo')->map(fn ($id) => (int) $id)->all();
                    sort($idsGruposOrigen, SORT_NUMERIC);
                    sort($idsGruposDestinoEsperados, SORT_NUMERIC);

                    if (count($idsGruposOrigen) !== count(array_unique($idsGruposOrigen))
                        || count($idsGruposDestinoEsperados) !== count(array_unique($idsGruposDestinoEsperados))) {
                        abort(409, 'Los snapshots de grupos del movimiento no son consistentes.');
                    }

                    $gruposOrigen = collect($idsGruposOrigen)->map(fn ($id) => $gruposBloqueados->get((int) $id))->filter()->values();
                    if ($gruposOrigen->count() !== count($idsGruposOrigen)
                        || $gruposOrigen->contains(fn ($grupo) => !$grupo->st_registro || $grupo->trashed() || (int) $grupo->idSala !== (int) $detalle->idSalaOrigen)) {
                        abort(409, 'Uno o más grupos originales ya no están activos en la sala de origen; no se aplicó la corrección.');
                    }

                    $gruposDestinoOriginal = collect($idsGruposDestinoEsperados)->map(fn ($id) => $gruposBloqueados->get((int) $id))->filter()->values();
                    $idsDestinoVigentes = $gruposActualesPorBien[(int) $bien->idBien] ?? [];
                    sort($idsDestinoVigentes, SORT_NUMERIC);
                    if ($idsDestinoVigentes !== $idsGruposDestinoEsperados
                        || $gruposDestinoOriginal->count() !== count($idsGruposDestinoEsperados)
                        || $gruposDestinoOriginal->contains(fn ($grupo) => !$grupo->st_registro || $grupo->trashed() || (int) $grupo->idSala !== (int) $detalle->idSalaDestino)) {
                        abort(409, 'La asociación de grupos cambió o dejó de ser válida después del traslado. No se aplicó la corrección.');
                    }

                    $gruposActuales = collect($idsDestinoVigentes)->map(fn ($id) => $gruposBloqueados->get((int) $id))->filter()->values();
                }

                $cambiaCustodia = (int) ($detalle->idPersonalNuevo ?? 0) !== (int) ($detalle->idPersonalAnterior ?? 0);
                if ($bien->estadoOperativo?->bloqueaAsignacion && ($cambiaUbicacion || $cambiaCustodia)) {
                    abort(409, 'El estado operativo bloquea la corrección del bien.');
                }
                $salaOrigen = $salaActual;
                if ($detalle->idSalaOrigen !== null && $detalle->idSalaDestino !== null && (int) $detalle->idSalaOrigen !== (int) $detalle->idSalaDestino) {
                    $salaOrigen = Sala::with(['programaEstudio', 'dependencia'])->where('st_registro', true)->findOrFail($detalle->idSalaOrigen);
                    $alcance->autorizar($usuario, 'corregir', $salaOrigen, true);
                    $operaciones->bloquearSiInventarioAbierto($salaActual);
                    $operaciones->bloquearSiInventarioAbierto($salaOrigen);
                }

                $custodioActual = $bien->custodias()->where('vigente', true)->first();
                $nuevoId = $detalle->idPersonalNuevo;
                $anteriorId = $detalle->idPersonalAnterior;
                if ($nuevoId && (int) ($custodioActual?->idPersonal ?? 0) !== (int) $nuevoId) abort(409, 'El custodio cambió después del evento. No se aplicó la corrección.');
                $personaOrigen = null;
                if ($nuevoId !== $anteriorId) {
                    $personaOrigen = $anteriorId ? Personal::query()->where('st_registro', true)->find($anteriorId) : null;
                    if ($anteriorId && !$personaOrigen) abort(409, 'El responsable anterior no está activo. No se aplicó una reasignación automática.');
                }
                $planes[] = [
                    'bien' => $bien,
                    'detalle' => $detalle,
                    'salaActual' => $salaActual,
                    'salaOrigen' => $salaOrigen,
                    'gruposOrigen' => collect($idsGruposOrigen)->map(fn ($id) => $gruposBloqueados->get((int) $id))->filter()->values(),
                    'gruposDestino' => $gruposActuales,
                    'personaActual' => $nuevoId ? Personal::withTrashed()->find($nuevoId) : null,
                    'personaOrigen' => $anteriorId ? Personal::query()->find($anteriorId) : null,
                    'cambiaCustodia' => $nuevoId !== $anteriorId,
                ];
            }

            $bienes = [];
            $detallesInversos = [];
            foreach ($planes as $plan) {
                $bien = $plan['bien'];
                $detalle = $plan['detalle'];
                $salaActual = $plan['salaActual'];
                $salaOrigen = $plan['salaOrigen'];
                if ($original->tipo === 'TRASLADO') {
                    $bien->update([
                        'idSala' => $salaOrigen->idSala,
                        'idGrupo' => $plan['gruposOrigen']->count() === 1 ? $plan['gruposOrigen']->first()->idGrupo : null,
                    ]);
                    $bien->grupos()->sync($plan['gruposOrigen']->pluck('idGrupo')->all());
                }
                if ($plan['cambiaCustodia']) {
                    $operaciones->cambiarCustodio($bien, $plan['personaOrigen'], $usuario, $datos['motivo']);
                }
                $detalleInverso = [
                    'origen' => $salaActual,
                    'destino' => $salaOrigen,
                    'anterior' => $plan['personaActual'],
                    'nuevo' => $plan['personaOrigen'],
                ];
                if ($original->tipo === 'TRASLADO') {
                    $detalleInverso['gruposOrigen'] = $plan['gruposDestino'];
                    $detalleInverso['gruposDestino'] = $plan['gruposOrigen'];
                }
                $bienes[] = $bien;
                $detallesInversos[] = $detalleInverso;
            }
            $evento = $operaciones->registrarEvento('CORRECCION', $usuario, $bienes, $detallesInversos, null, null, $original->idMovimientoBien, $datos['motivo']);
            return response()->json(['men' => 'Corrección registrada como nuevo evento.', 'idMovimientoBien' => $evento->idMovimientoBien]);
        }, 3);
    }

    public function cambiarEstadoOperativo(Request $request, AlcanceOrganizacional $alcance, OperacionesBienService $operaciones)
    {
        $datos = $request->validate([
            'idBien' => ['required', 'integer', 'exists:bienes,idBien'],
            'codigo' => ['required', 'in:DISPONIBLE,EN_REVISION,EN_MANTENIMIENTO'],
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $usuario = $alcance->usuarioActual();
        return DB::transaction(function () use ($datos, $usuario, $alcance, $operaciones) {
            $bien = Bien::with(['sala.programaEstudio', 'sala.dependencia', 'custodiaVigente.personal'])->where('st_registro', true)->lockForUpdate()->findOrFail($datos['idBien']);
            $alcance->autorizar($usuario, 'cambiar_estado_operativo', $bien->sala, true);
            $operaciones->bloquearSiInventarioAbierto($bien->sala);
            if (DB::table('prestamos_bien_vigentes')->where('idBien', $bien->idBien)->exists()) abort(409, 'El estado operativo no puede cambiar durante un préstamo vigente.');
            if (in_array($bien->estadoOperativo?->codigo, ['EN_INVESTIGACION', 'PERDIDA_CONFIRMADA', 'ROBO_CONFIRMADO'], true)) {
                abort(409, 'Resuelva primero la incidencia; no se puede cambiar manualmente el estado operativo.');
            }
            if ($datos['codigo'] === 'DISPONIBLE' && in_array($bien->estadoOperativo?->codigo, ['EN_REVISION', 'EN_MANTENIMIENTO'], true)) {
                abort(409, 'Use la acción de reactivación autorizada para liberar un bien en revisión o mantenimiento.');
            }
            $codigo = $datos['codigo'] === 'DISPONIBLE' && $bien->custodiaVigente ? 'ASIGNADO' : $datos['codigo'];
            $bien->update(['idEstadoOperativo' => $operaciones->estado($codigo)->idEstadoOperativo]);
            $operaciones->registrarEvento('CAMBIO_ESTADO_OPERATIVO', $usuario, [$bien], [['origen' => $bien->sala, 'destino' => $bien->sala]], $datos['motivo']);
            return response()->json(['men' => 'Estado operativo actualizado.']);
        }, 3);
    }

    public function alertas(Request $request, AlcanceOrganizacional $alcance)
    {
        $request->validate([
            'categoria' => ['nullable', 'in:porVencer,vencidos,investigacion,revision'],
            'id' => ['nullable', 'integer', 'min:1'],
            'cursorFecha' => ['nullable', 'date'], 'cursorId' => ['nullable', 'integer', 'min:1'],
        ]);
        $categoriaSolicitada = $request->input('categoria');
        $idSolicitado = $request->filled('id') ? (int) $request->input('id') : null;
        abort_if($idSolicitado !== null && $categoriaSolicitada === null, 422, 'El identificador de alerta requiere una categoría.');
        abort_if($idSolicitado !== null && ($request->filled('cursorFecha') || $request->filled('cursorId')), 422, 'El identificador de alerta no admite cursor.');
        if ($categoriaSolicitada === null) {
            abort_if($request->filled('cursorFecha') || $request->filled('cursorId'), 422, 'El cursor de alertas requiere una categoría.');
        } elseif ($idSolicitado === null) {
            abort_if($request->filled('cursorFecha') || !$request->filled('cursorId'), 422, 'El cursor de alertas está incompleto.');
        }

        $usuario = $alcance->usuarioActual();
        $esAdministrador = $alcance->esAdministrador($usuario);
        $programasPermitidos = $esAdministrador ? [] : $alcance->idsProgramas($usuario);
        $dependenciasPermitidas = $esAdministrador ? [] : $alcance->idsDependencias($usuario);
        $hoy = now()->toDateString();
        $limite = now()->addDays(7)->toDateString();
        $prestamosEnAmbito = fn () => $this->consultaPrestamosEnAmbito($alcance, $usuario, $programasPermitidos, $dependenciasPermitidas)->where('estado', 'VIGENTE');
        $consultar = fn (string $categoria) => $categoriaSolicitada === null || $categoriaSolicitada === $categoria;
        $paginar = function (Builder $query, string $categoria) use ($request, $categoriaSolicitada, $idSolicitado): array {
            $idColumn = match ($categoria) {
                'porVencer', 'vencidos' => 'idPrestamoBien',
                'investigacion' => 'idIncidenciaBien',
                default => 'idBien',
            };
            if ($categoriaSolicitada === $categoria && $idSolicitado !== null) {
                $query->where($idColumn, $idSolicitado);
            } elseif ($categoriaSolicitada === $categoria) {
                $idColumn = match ($categoria) {
                    'porVencer', 'vencidos' => 'idPrestamoBien',
                    'investigacion' => 'idIncidenciaBien',
                    default => 'idBien',
                };
                $query->where($idColumn, '>', (int) $request->input('cursorId'));
            }
            $idColumn = match ($categoria) {
                'porVencer', 'vencidos' => 'idPrestamoBien',
                'investigacion' => 'idIncidenciaBien',
                default => 'idBien',
            };
            $query->orderBy($idColumn);
            $filas = $query->limit(101)->get();
            $hayMas = $filas->count() > 100;
            if ($hayMas) $filas->pop();
            $ultimo = $filas->last();
            return [
                'filas' => $filas,
                'hayMas' => $hayMas,
                'siguiente' => $hayMas && $ultimo ? [
                    'id' => (int) ($ultimo->idPrestamoBien ?? $ultimo->idIncidenciaBien ?? $ultimo->idBien),
                ] : null,
            ];
        };

        $detallesPrestamoEnAmbito = function ($query) use ($esAdministrador, $alcance, $usuario, $programasPermitidos, $dependenciasPermitidas) {
            $query->whereDoesntHave('devolucion');
            if ($esAdministrador) return;
            $query->whereHas('bien.sala', fn ($sala) => $alcance->aplicarAmbitoSalas(
                $sala,
                $usuario,
                false,
                $programasPermitidos,
                $dependenciasPermitidas
            ));
        };
        $porVencerConsulta = $prestamosEnAmbito()->with([
            'detalles' => $detallesPrestamoEnAmbito,
            'detalles.bien:idBien,cbi,descripcion',
        ])->whereBetween('fechaPrevistaRetorno', [$hoy, $limite]);
        $vencidosConsulta = $prestamosEnAmbito()->with([
            'detalles' => $detallesPrestamoEnAmbito,
            'detalles.bien:idBien,cbi,descripcion',
        ])->where('fechaPrevistaRetorno', '<', $hoy);
        if ($idSolicitado !== null && $categoriaSolicitada === 'porVencer') {
            $porVencerConsulta->where('idPrestamoBien', $idSolicitado);
        } elseif ($idSolicitado !== null && $categoriaSolicitada === 'vencidos') {
            $vencidosConsulta->where('idPrestamoBien', $idSolicitado);
        }
        $porVencerTotal = $consultar('porVencer') && $categoriaSolicitada === null ? (clone $porVencerConsulta)->count() : null;
        $vencidosTotal = $consultar('vencidos') && $categoriaSolicitada === null ? (clone $vencidosConsulta)->count() : null;
        $porVencerPagina = $consultar('porVencer') ? $paginar($porVencerConsulta, 'porVencer') : ['filas' => collect(), 'hayMas' => false, 'siguiente' => null];
        $vencidosPagina = $consultar('vencidos') ? $paginar($vencidosConsulta, 'vencidos') : ['filas' => collect(), 'hayMas' => false, 'siguiente' => null];
        $porVencer = $porVencerPagina['filas']->map(fn (PrestamoBien $prestamo) => [
            'idPrestamoBien' => $prestamo->idPrestamoBien,
            'fechaPrevistaRetorno' => $prestamo->fechaPrevistaRetorno?->toDateString(),
            'estado' => $prestamo->estado,
            'bienes' => $prestamo->detalles->map(fn ($detalle) => [
                'idBien' => (int) $detalle->idBien,
                'cbi' => $detalle->bien?->cbi,
                'descripcion' => $detalle->bien?->descripcion,
            ])->values(),
        ])->values();
        $vencidos = $vencidosPagina['filas']->map(fn (PrestamoBien $prestamo) => [
            'idPrestamoBien' => $prestamo->idPrestamoBien,
            'fechaPrevistaRetorno' => $prestamo->fechaPrevistaRetorno?->toDateString(),
            'estado' => $prestamo->estado,
            'bienes' => $prestamo->detalles->map(fn ($detalle) => [
                'idBien' => (int) $detalle->idBien,
                'cbi' => $detalle->bien?->cbi,
                'descripcion' => $detalle->bien?->descripcion,
            ])->values(),
        ])->values();

        $incidenciasQuery = IncidenciaBien::with('bien:idBien,descripcion,cbi')
            ->where('estado', 'INVESTIGACION');
        $incidenciasQuery->select(['idIncidenciaBien', 'tipo', 'idBien', 'fechaRegistro']);
        $revisionQuery = Bien::with(['estadoOperativo:idEstadoOperativo,nombre'])
            ->whereHas('estadoOperativo', fn ($q) => $q->whereIn('codigo', ['EN_REVISION', 'EN_MANTENIMIENTO']));
        $revisionQuery->select(['idBien', 'cbi', 'descripcion', 'idEstadoOperativo']);
        if ($idSolicitado !== null && $categoriaSolicitada === 'investigacion') {
            $incidenciasQuery->where('idIncidenciaBien', $idSolicitado);
        } elseif ($idSolicitado !== null && $categoriaSolicitada === 'revision') {
            $revisionQuery->where('idBien', $idSolicitado);
        }
        if (!$esAdministrador) {
            $filtrarSala = function ($q) use ($alcance, $usuario, $programasPermitidos, $dependenciasPermitidas): void {
                $alcance->aplicarAmbitoSalas($q, $usuario, false, $programasPermitidos, $dependenciasPermitidas);
            };
            $incidenciasQuery->whereHas('bien.sala', $filtrarSala);
            $revisionQuery->whereHas('sala', $filtrarSala);
        }
        $incidenciasTotal = $categoriaSolicitada === null ? (clone $incidenciasQuery)->count() : null;
        $revisionTotal = $categoriaSolicitada === null ? (clone $revisionQuery)->count() : null;
        $incidenciasPagina = $consultar('investigacion') ? $paginar($incidenciasQuery, 'investigacion') : ['filas' => collect(), 'hayMas' => false, 'siguiente' => null];
        $revisionPagina = $consultar('revision') ? $paginar($revisionQuery, 'revision') : ['filas' => collect(), 'hayMas' => false, 'siguiente' => null];
        $incidencias = $incidenciasPagina['filas'];
        $revision = $revisionPagina['filas'];
        return response()->json([
            'porVencer' => $porVencer,
            'vencidos' => $vencidos,
            'investigacion' => $incidencias->map(fn (IncidenciaBien $incidencia) => [
                'idIncidenciaBien' => $incidencia->idIncidenciaBien,
                'tipo' => $incidencia->tipo,
                'idBien' => (int) $incidencia->idBien,
                'fechaRegistro' => $incidencia->fechaRegistro?->toDateString(),
                'bien' => $incidencia->bien ? [
                    'idBien' => (int) $incidencia->bien->idBien,
                    'cbi' => $incidencia->bien->cbi,
                    'descripcion' => $incidencia->bien->descripcion,
                ] : null,
            ])->values(),
            'revision' => $revision->map(fn (Bien $bien) => [
                'idBien' => (int) $bien->idBien,
                'cbi' => $bien->cbi,
                'descripcion' => $bien->descripcion,
                'estado_operativo' => $bien->estadoOperativo ? ['nombre' => $bien->estadoOperativo->nombre] : null,
            ])->values(),
            'conteos' => $categoriaSolicitada === null ? [
                'porVencer' => $porVencerTotal,
                'vencidos' => $vencidosTotal,
                'investigacion' => $incidenciasTotal,
                'revision' => $revisionTotal,
            ] : null,
            'mas' => [
                'porVencer' => $porVencerPagina['hayMas'],
                'vencidos' => $vencidosPagina['hayMas'],
                'investigacion' => $incidenciasPagina['hayMas'],
                'revision' => $revisionPagina['hayMas'],
            ],
            'siguientes' => [
                'porVencer' => $porVencerPagina['siguiente'],
                'vencidos' => $vencidosPagina['siguiente'],
                'investigacion' => $incidenciasPagina['siguiente'],
                'revision' => $revisionPagina['siguiente'],
            ],
        ]);
    }

    public function prestamos(Request $request, AlcanceOrganizacional $alcance)
    {
        $request->validate([
            'idPrestamoBien' => ['nullable', 'integer', 'min:1'],
            'cursorFecha' => ['nullable', 'date'], 'cursorId' => ['nullable', 'integer', 'min:1'],
        ]);
        abort_if($request->filled('idPrestamoBien') && ($request->filled('cursorFecha') || $request->filled('cursorId')), 422, 'La consulta exacta de préstamo no admite cursor.');
        abort_if($request->filled('cursorFecha') !== $request->filled('cursorId'), 422, 'El cursor de préstamos está incompleto.');
        $usuario = $alcance->usuarioActual();
        $query = $this->consultaPrestamosEnAmbito($alcance, $usuario)
            ->select([
                'idPrestamoBien', 'tipoDestinatario', 'nombreDestinatarioExterno', 'entidadExterna',
                'idPersonalDestinatario', 'fechaPrestamo', 'fechaPrevistaRetorno', 'estado',
            ])
            ->with([
                'detalles:idPrestamoBienDetalle,idPrestamoBien,idBien',
                'detalles.bien:idBien,cbi,descripcion',
                'detalles.devolucion:idDevolucionPrestamoBien,idPrestamoBienDetalle',
                'destinatarioPersonal' => function ($relacion) use ($alcance, $usuario): void {
                    $personal = $relacion->getQuery();
                    $personal->select(['idPersonal', 'nombre', 'apellido']);
                    $alcance->aplicarAmbitoPersonal($personal, $usuario);
                },
            ])
            ->orderByDesc('fechaPrestamo');

        if ($request->filled('idPrestamoBien')) {
            $query->where('idPrestamoBien', (int) $request->input('idPrestamoBien'));
        }

        if ($request->filled('cursorFecha')) {
            $query->where(function ($cursor) use ($request) {
                $cursor->where('fechaPrestamo', '<', $request->input('cursorFecha'))
                    ->orWhere(function ($tie) use ($request) {
                        $tie->where('fechaPrestamo', '=', $request->input('cursorFecha'))
                            ->where('idPrestamoBien', '<', (int) $request->input('cursorId'));
                    });
            });
        }
        $pagina = $query->orderByDesc('idPrestamoBien')->limit(101)->get();
        $hayMas = $pagina->count() > 100;
        if ($hayMas) $pagina->pop();
        $ultimo = $pagina->last();
        $filas = $pagina->map(fn (PrestamoBien $prestamo) => [
            'idPrestamoBien' => $prestamo->idPrestamoBien,
            'tipoDestinatario' => $prestamo->tipoDestinatario,
            'nombreDestinatarioExterno' => $prestamo->nombreDestinatarioExterno,
            'entidadExterna' => $prestamo->entidadExterna,
            'destinatario_personal' => $prestamo->destinatarioPersonal ? [
                'nombre' => $prestamo->destinatarioPersonal->nombre,
                'apellido' => $prestamo->destinatarioPersonal->apellido,
            ] : null,
            'fechaPrestamo' => $prestamo->fechaPrestamo,
            'fechaPrevistaRetorno' => $prestamo->fechaPrevistaRetorno?->toDateString(),
            'estado' => $prestamo->estado,
            'detalles' => $prestamo->detalles->map(fn ($detalle) => [
                'idPrestamoBienDetalle' => $detalle->idPrestamoBienDetalle,
                'idBien' => $detalle->idBien,
                'bien' => $detalle->bien ? [
                    'cbi' => $detalle->bien->cbi,
                    'descripcion' => $detalle->bien->descripcion,
                ] : null,
                'devolucion' => $detalle->devolucion !== null,
            ])->values(),
        ])->values();

        return response()->json([
            'listar' => $filas,
            'paginacion' => [
                'hayMas' => $hayMas,
                'siguiente' => $hayMas && $ultimo ? [
                    'fecha' => $ultimo->fechaPrestamo?->format('Y-m-d H:i:s'),
                    'id' => (int) $ultimo->idPrestamoBien,
                ] : null,
            ],
        ]);
    }

    private function consultaPrestamosEnAmbito(
        AlcanceOrganizacional $alcance,
        Usuario $usuario,
        ?array $programasPermitidos = null,
        ?array $dependenciasPermitidas = null
    ): Builder
    {
        $query = PrestamoBien::query();
        if (!$alcance->esAdministrador($usuario)) {
            $this->restringirPadresATodosLosDetallesEnAmbito(
                $query,
                $alcance,
                $usuario,
                $programasPermitidos,
                $dependenciasPermitidas
            );
        }

        return $query;
    }

    /**
     * A non-admin user may see a movement/loan parent only when it has details
     * and every detail resolves to a sala in one of that user's exact scopes.
     * A missing bien/sala or an ambiguously assigned sala is treated as outside
     * scope, preventing orphan/invalid details from leaking through a parent.
     */
    private function restringirPadresATodosLosDetallesEnAmbito(
        Builder $query,
        AlcanceOrganizacional $alcance,
        Usuario $usuario,
        ?array $programasPermitidos = null,
        ?array $dependenciasPermitidas = null
    ): void {
        $programas = $programasPermitidos ?? $alcance->idsProgramas($usuario);
        $dependencias = $dependenciasPermitidas ?? $alcance->idsDependencias($usuario);

        $query->whereHas('detalles')
            ->whereDoesntHave('detalles', function (Builder $detalle) use (
                $alcance,
                $usuario,
                $programas,
                $dependencias
            ): void {
                $detalle->whereDoesntHave('bien.sala', fn (Builder $salas) => $alcance->aplicarAmbitoSalas(
                    $salas,
                    $usuario,
                    false,
                    $programas,
                    $dependencias
                ));
            });
    }

    private function asegurarPersonalDentroDelAlcance(Personal $personal, Usuario $usuario, AlcanceOrganizacional $alcance): void
    {
        if ($this->solicitudAprobada || $alcance->esAdministrador($usuario)) return;

        $consulta = Personal::query()->whereKey($personal->idPersonal);
        $alcance->aplicarAmbitoPersonal($consulta, $usuario);
        abort_unless($consulta->exists(), 403, 'El Personal seleccionado no pertenece a un ámbito organizacional autorizado.');
    }
}

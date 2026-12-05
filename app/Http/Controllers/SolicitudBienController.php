<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Models\Bien;
use App\Models\Sala;
use App\Models\SolicitudBien;
use App\Models\Usuario;
use App\Services\AlcanceOrganizacional;
use App\Services\BloqueoIntegridadBienes;
use App\Services\NotificacionService;
use App\Services\OperacionesBienService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Pedido de un bien entre unidades: se solicita desde la sala que lo necesita
 * y lo resuelve quien tiene permiso sobre la sala donde está el bien.
 */
class SolicitudBienController extends Controller
{
    private const ACCIONES = ['TRASLADO' => 'trasladar', 'ENTREGA' => 'entregar', 'PRESTAMO' => 'prestar'];

    public function opciones(AlcanceOrganizacional $alcance)
    {
        $usuario = $alcance->usuarioActual();
        if ($this->esConsulta($usuario)) {
            return response()->json(['bienes' => [], 'salas' => []]);
        }

        $salas = Sala::query()->with(['programaEstudio', 'dependencia']);
        $alcance->aplicarAmbitoSalas($salas, $usuario, true);

        // Catálogo mínimo: solo lo necesario para identificar qué se pide.
        $bienes = Bien::query()->with(['sala.programaEstudio', 'sala.dependencia'])
            ->where('st_registro', true)
            ->whereHas('sala', fn ($sala) => $sala->where('st_registro', true))
            ->whereHas('estadoOperativo', fn ($estado) => $estado->whereIn('codigo', ['DISPONIBLE', 'ASIGNADO']))
            ->whereNotIn('idBien', DB::table('prestamos_bien_vigentes')->select('idBien'))
            ->whereNotIn('idBien', SolicitudBien::query()->where('estado', 'PENDIENTE')->select('idBien'))
            ->orderBy('descripcion')->limit(500)->get();

        return response()->json([
            'bienes' => $bienes->map(fn (Bien $bien) => [
                'idBien' => (int) $bien->idBien,
                'etiqueta' => $this->etiqueta($bien),
                'idSala' => (int) $bien->idSala,
                'sala' => $bien->sala->nombre,
                'unidad' => $this->unidad($bien->sala),
            ]),
            'salas' => $salas->orderBy('nombre')->get()->map(fn (Sala $sala) => [
                'idSala' => (int) $sala->idSala,
                'sala' => $sala->nombre,
                'unidad' => $this->unidad($sala),
            ]),
        ]);
    }

    public function listar(AlcanceOrganizacional $alcance)
    {
        $usuario = $alcance->usuarioActual();
        $esAdmin = $alcance->esAdministrador($usuario);
        $solicitudes = SolicitudBien::query()
            ->orderByRaw("CASE WHEN estado = 'PENDIENTE' THEN 0 ELSE 1 END")
            ->orderByDesc('idSolicitud')->limit(200)->get();
        $origenes = Sala::query()->with(['programaEstudio', 'dependencia'])
            ->whereIn('idSala', $solicitudes->pluck('idSalaOrigen'))->get()->keyBy('idSala');
        $nombres = Usuario::withTrashed()->with('personal')
            ->whereIn('idUsuario', $solicitudes->pluck('idSolicitante')->merge($solicitudes->pluck('idResolutor'))->filter())
            ->get()->mapWithKeys(fn (Usuario $u) => [$u->idUsuario => trim(($u->personal?->nombre ?? '') . ' ' . ($u->personal?->apellido ?? '')) ?: $u->nickname]);

        $filas = $solicitudes->map(function (SolicitudBien $s) use ($usuario, $alcance, $esAdmin, $origenes, $nombres) {
            $propia = (int) $s->idSolicitante === (int) $usuario->idUsuario;
            $puedeResolver = !$propia && $alcance->puede($usuario, self::ACCIONES[$s->tipo], $origenes->get($s->idSalaOrigen), true);
            if (!$esAdmin && !$propia && !$puedeResolver && (int) $s->idResolutor !== (int) $usuario->idUsuario) {
                return null;
            }
            $pendiente = $s->estado === 'PENDIENTE';

            return [
                'id' => (int) $s->idSolicitud,
                'tipo' => $s->tipo,
                'estado' => $s->estado,
                'bien' => $s->bienSnapshot,
                'origen' => $s->salaOrigenSnapshot,
                'destino' => $s->salaDestinoSnapshot,
                'motivo' => $s->motivo,
                'respuesta' => $s->respuesta,
                'fecha' => $s->created_at?->format('d/m/Y H:i'),
                'fechaRetorno' => $s->fechaRetorno?->format('d/m/Y'),
                'solicitante' => $nombres[$s->idSolicitante] ?? 'Usuario',
                'resolutor' => $s->idResolutor ? ($nombres[$s->idResolutor] ?? 'Usuario') : null,
                'puedeResolver' => $pendiente && $puedeResolver,
                'puedeCancelar' => $pendiente && $propia,
            ];
        })->filter()->values();

        return response()->json(['solicitudes' => $filas]);
    }

    public function crear(Request $request, AlcanceOrganizacional $alcance, NotificacionService $notificaciones)
    {
        $datos = $request->validate([
            'tipo' => ['required', 'in:TRASLADO,ENTREGA,PRESTAMO'],
            'idBien' => ['required', 'integer'],
            'idSalaDestino' => ['required', 'integer'],
            'fechaRetorno' => ['nullable', 'required_if:tipo,PRESTAMO', 'date', 'after_or_equal:today'],
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'fechaRetorno.required_if' => 'Indique la fecha de devolución del préstamo.',
            'fechaRetorno.after_or_equal' => 'La fecha de devolución no puede estar en el pasado.',
            'motivo.required' => 'Explique para qué necesita el bien.',
            'motivo.min' => 'El motivo es demasiado corto.',
        ]);
        $usuario = $alcance->usuarioActual();
        abort_if($this->esConsulta($usuario), 403, 'El rol Consulta no puede solicitar bienes.');

        return DB::transaction(function () use ($datos, $usuario, $alcance, $notificaciones) {
            $bien = Bien::query()->where('st_registro', true)->lockForUpdate()->findOrFail($datos['idBien']);
            $bien->load(['sala.programaEstudio', 'sala.dependencia', 'estadoOperativo']);
            $destino = Sala::query()->with(['programaEstudio', 'dependencia'])->findOrFail($datos['idSalaDestino']);

            abort_unless($alcance->estaEnAmbito($usuario, $destino, true), 403, 'Solo puede solicitar bienes para una sala de su ámbito.');
            abort_unless($bien->sala && $bien->sala->st_registro, 409, 'El bien no tiene una sala operativa.');
            abort_if((int) $bien->idSala === (int) $destino->idSala, 422, 'El bien ya está en esa sala.');
            abort_unless(in_array($bien->estadoOperativo?->codigo, ['DISPONIBLE', 'ASIGNADO'], true), 409, 'El bien no está disponible.');
            abort_if(DB::table('prestamos_bien_vigentes')->where('idBien', $bien->idBien)->exists(), 409, 'El bien tiene un préstamo vigente.');
            abort_if(SolicitudBien::query()->where('idBien', $bien->idBien)->where('estado', 'PENDIENTE')->exists(), 409, 'Ya existe una solicitud pendiente para este bien.');

            $aprobadores = Usuario::query()->with(['rol', 'personal'])
                ->where('idUsuario', '!=', $usuario->idUsuario)->get()
                ->filter(fn (Usuario $u) => $alcance->puede($u, self::ACCIONES[$datos['tipo']], $bien->sala, true))
                ->pluck('idUsuario')->all();
            abort_if($aprobadores === [], 409, 'Nadie tiene permiso para aprobar este pedido. Pida al administrador que lo configure en Usuarios y roles (botón de la tuerca).');

            $solicitud = SolicitudBien::create([
                'tipo' => $datos['tipo'],
                'idBien' => $bien->idBien,
                'idSalaOrigen' => $bien->idSala,
                'idSalaDestino' => $destino->idSala,
                'idSolicitante' => $usuario->idUsuario,
                'fechaRetorno' => $datos['tipo'] === 'PRESTAMO' ? $datos['fechaRetorno'] : null,
                'motivo' => $datos['motivo'],
                'estado' => 'PENDIENTE',
                'bienSnapshot' => mb_substr($this->etiqueta($bien), 0, 255),
                'salaOrigenSnapshot' => mb_substr($bien->sala->nombre . ' · ' . $this->unidad($bien->sala), 0, 191),
                'salaDestinoSnapshot' => mb_substr($destino->nombre . ' · ' . $this->unidad($destino), 0, 191),
            ]);
            $this->avisar($notificaciones, $solicitud, 'nueva', 'Solicitud de bien por revisar',
                'Piden ' . mb_strtolower($datos['tipo']) . ' de ' . $solicitud->bienSnapshot . ' para ' . $solicitud->salaDestinoSnapshot . '.', $aprobadores);

            return response()->json(['men' => 'Solicitud enviada al encargado.', 'idSolicitud' => $solicitud->idSolicitud]);
        }, 3);
    }

    public function resolver(
        Request $request,
        int $id,
        AlcanceOrganizacional $alcance,
        OperacionesBienService $operaciones,
        BloqueoIntegridadBienes $bloqueos,
        NotificacionService $notificaciones
    ) {
        $datos = $request->validate([
            'decision' => ['required', 'in:APROBAR,RECHAZAR,CANCELAR'],
            'respuesta' => ['nullable', 'required_if:decision,RECHAZAR', 'string', 'max:500'],
        ], ['respuesta.required_if' => 'Indique el motivo del rechazo.']);
        $usuario = $alcance->usuarioActual();

        return DB::transaction(function () use ($datos, $id, $usuario, $alcance, $operaciones, $bloqueos, $notificaciones) {
            $solicitud = SolicitudBien::query()->lockForUpdate()->findOrFail($id);
            abort_unless($solicitud->estado === 'PENDIENTE', 409, 'La solicitud ya fue atendida.');
            $propia = (int) $solicitud->idSolicitante === (int) $usuario->idUsuario;

            if ($datos['decision'] === 'CANCELAR') {
                abort_unless($propia, 403, 'Solo quien la pidió puede cancelarla.');
                $solicitud->update(['estado' => 'CANCELADA', 'fechaResolucion' => now()]);

                return response()->json(['men' => 'Solicitud cancelada.']);
            }

            $origen = Sala::query()->with(['programaEstudio', 'dependencia'])->findOrFail($solicitud->idSalaOrigen);
            abort_if($propia, 403, 'No puede aprobar ni rechazar su propia solicitud.');
            $alcance->autorizar($usuario, self::ACCIONES[$solicitud->tipo], $origen, true);

            if ($datos['decision'] === 'APROBAR') {
                $this->ejecutar($solicitud, $alcance, $operaciones, $bloqueos);
            }
            $estado = $datos['decision'] === 'APROBAR' ? 'APROBADA' : 'RECHAZADA';
            $solicitud->update([
                'estado' => $estado,
                'idResolutor' => $usuario->idUsuario,
                'respuesta' => $datos['respuesta'] ?? null,
                'fechaResolucion' => now(),
            ]);
            $this->avisar($notificaciones, $solicitud, 'resuelta', 'Solicitud ' . mb_strtolower($estado),
                'Tu pedido de ' . $solicitud->bienSnapshot . ' fue ' . mb_strtolower($estado) . '.', [$solicitud->idSolicitante]);

            return response()->json(['men' => 'Solicitud ' . mb_strtolower($estado) . '.']);
        }, 3);
    }

    /** Reutiliza las mismas reglas de movimientos y préstamos ya probadas. */
    private function ejecutar(SolicitudBien $solicitud, AlcanceOrganizacional $alcance, OperacionesBienService $operaciones, BloqueoIntegridadBienes $bloqueos): void
    {
        $bien = Bien::query()->findOrFail($solicitud->idBien);
        abort_unless((int) $bien->idSala === (int) $solicitud->idSalaOrigen, 409, 'El bien cambió de sala después de la solicitud. Rechácela y pida una nueva.');
        $destino = Sala::query()->with(['programaEstudio', 'dependencia'])->findOrFail($solicitud->idSalaDestino);
        $solicitante = Usuario::query()->with(['rol', 'personal'])->findOrFail($solicitud->idSolicitante);
        abort_unless($solicitante->cuentaHabilitada() && $alcance->estaEnAmbito($solicitante, $destino, true), 409, 'El solicitante o la sala de destino ya no están habilitados.');

        $comun = ['bienes' => [(int) $bien->idBien], 'observaciones' => 'Solicitud #' . $solicitud->idSolicitud . ': ' . $solicitud->motivo, 'referenciaDocumental' => 'SOL-' . $solicitud->idSolicitud];
        $controlador = app(OperacionesBienController::class)->conSolicitudAprobada();

        if ($solicitud->tipo === 'PRESTAMO') {
            abort_if($solicitud->fechaRetorno->lt(today()), 409, 'La fecha de devolución pedida ya venció.');
            $controlador->prestar(Request::create('/', 'POST', $comun + [
                'tipoDestinatario' => 'INTERNO',
                'idPersonalDestinatario' => $solicitante->idPersonal,
                'fechaPrevistaRetorno' => $solicitud->fechaRetorno->toDateString(),
            ]), $alcance, $operaciones);

            return;
        }

        $extra = $solicitud->tipo === 'TRASLADO'
            ? ['tipo' => 'TRASLADO', 'idSalaDestino' => (int) $destino->idSala, 'idGruposDestino' => []]
            : ['tipo' => 'ENTREGA', 'idPersonalNuevo' => (int) $solicitante->idPersonal];
        $controlador->movimiento(Request::create('/', 'POST', $comun + $extra), $alcance, $operaciones, $bloqueos);
    }

    private function avisar(NotificacionService $notificaciones, SolicitudBien $solicitud, string $momento, string $titulo, string $descripcion, array $ids): void
    {
        $notificaciones->publicar([
            'tipo' => 'solicitud_' . $momento,
            'claveUnica' => 'solicitud.' . $momento . ':' . $solicitud->idSolicitud . ':' . $solicitud->created_at->format('YmdHis'),
            'titulo' => $titulo,
            'descripcion' => $descripcion,
            'tipoObjetivo' => 'solicitud_bien',
            'idObjetivo' => (int) $solicitud->idSolicitud,
        ], $ids);
    }

    private function esConsulta(Usuario $usuario): bool
    {
        return Permisos::normalizarRol($usuario->rol?->nombreRol) === 'CONSULTA';
    }

    private function etiqueta(Bien $bien): string
    {
        return ($bien->cbi ?: 'S/N') . ' · ' . $bien->descripcion;
    }

    private function unidad(Sala $sala): string
    {
        return (string) ($sala->dependencia?->nombre ?? $sala->programaEstudio?->nombre ?? 'Sin unidad');
    }
}

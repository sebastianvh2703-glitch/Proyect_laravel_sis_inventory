<?php

namespace App\Http\Controllers;

use App\Models\Bien;
use App\Models\Detalle_Inventario;
use App\Models\Inventario;
use App\Models\Sala;
use App\Models\Usuario;
use App\Services\AlcanceOrganizacional;
use App\Helpers\Permisos;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Detalle_InventarioController extends Controller
{

    private function protegerSnapshotsCustodio(Collection $detalles): void
    {
        if ($detalles->isEmpty()) {
            return;
        }

        $alcance = app(AlcanceOrganizacional::class);
        $usuario = $alcance->usuarioActual();
        if ($alcance->esAdministrador($usuario)) {
            return;
        }

        $ids = $detalles->pluck('idCustodioSnapshot')->filter()->unique()->values()->all();
        $autorizados = array_flip($alcance->idsPersonalesEnAmbito($usuario, $ids));
        foreach ($detalles as $detalle) {
            $idPersonal = (int) ($detalle->idCustodioSnapshot ?? 0);
            if ($idPersonal <= 0 || !isset($autorizados[$idPersonal])) {
                $detalle->setAttribute('idCustodioSnapshot', null);
                $detalle->setAttribute('nombreCustodioSnapshot', null);
            }
        }
    }

    private function asegurarAccesoInventario(Inventario $inventario): void
    {
        $alcance = app(\App\Services\AlcanceOrganizacional::class);
        $usuario = $alcance->usuarioActual();
        $sala = Sala::with(['programaEstudio', 'dependencia'])->findOrFail((int) $inventario->idSala);
        abort_unless($alcance->estaEnAmbito($usuario, $sala), 403, 'No tienes permisos para acceder a este inventario.');
    }

    private function obtenerInventarioAutorizado(int $idInventario): Inventario
    {
        $alcance = app(\App\Services\AlcanceOrganizacional::class);
        $usuario = $alcance->usuarioActual();
        $query = Inventario::query()->where('st_registro', true);

        if (!$alcance->esAdministrador($usuario)) {
            $query->whereHas('sala', fn ($sala) => $alcance->aplicarAmbitoSalas($sala, $usuario));
        }

        $inventario = $query->findOrFail($idInventario);
        $this->asegurarAccesoInventario($inventario);

        return $inventario;
    }

    private function obtenerInventarioAutorizadoSinRevelar(int $idInventario, bool $bloquear = false): Inventario
    {
        $idUsuario = (int) session('idUsuario', 0);
        $usuario = $idUsuario > 0 ? Usuario::with('rol')->find($idUsuario) : null;

        if (!$usuario || !$usuario->st_registro || !$usuario->rol || !$usuario->rol->st_registro) {
            abort(403, 'La sesiÃ³n no es vÃ¡lida.');
        }

        $query = Inventario::query()->where('st_registro', true);
        $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);

        if ($rol !== 'ADMINISTRADOR') {
            $alcance = app(\App\Services\AlcanceOrganizacional::class);
            $query->whereHas('sala', fn ($sala) => $alcance->aplicarAmbitoSalas($sala, $usuario));
        }

        if ($bloquear) {
            $query->lockForUpdate();
        }

        $inventario = $query->findOrFail($idInventario);
        $this->asegurarAccesoInventario($inventario);
        return $inventario;
    }

    private function obtenerIdInventarioDeDetalle($idDetalle): int
    {
        $idInventario = Detalle_Inventario::query()
            ->where('st_registro', true)
            ->whereKey($idDetalle)
            ->value('idInventario');

        if ($idInventario === null) {
            abort(404);
        }

        return (int) $idInventario;
    }

    private function asegurarProgramaActivo(Inventario $inventario): void
    {
        $alcance = app(\App\Services\AlcanceOrganizacional::class);
        $usuario = $alcance->usuarioActual();
        $sala = Sala::with(['programaEstudio', 'dependencia'])->findOrFail((int) $inventario->idSala);
        abort_unless($alcance->estaEnAmbito($usuario, $sala, true), 422, 'No se permiten operaciones en una sala o unidad inactiva.');
        $alcance->autorizar($usuario, 'inventariar', $sala, true);
    }

    private function asegurarSalaDelPrograma(Inventario $inventario): void
    {
        $sala = Sala::query()->findOrFail((int) $inventario->idSala);
        $mismaUnidad = $sala->idDependencia
            ? (int) $inventario->idDependencia === (int) $sala->idDependencia && $inventario->idProgramaEstudio === null
            : (int) $inventario->idProgramaEstudio === (int) $sala->idProgramaEstudio && $inventario->idDependencia === null;
        abort_unless($mismaUnidad, 422, 'La sala seleccionada no corresponde a la unidad del inventario.');
    }

    public function listarDetallesInventario(Request $request)
    {
        $idInventario = $request->input('id_inventario', $request->input('idInventario'));
        $this->obtenerInventarioAutorizado((int) $idInventario);

        $detalles = Detalle_Inventario::with(['bien', 'grupo', 'gruposSnapshot', 'tipo', 'marca', 'modelo', 'estado'])
            ->where('idInventario', $idInventario)
            ->where('st_registro', true)
            ->orderBy('idInventarioDetalle', 'desc')
            ->get();
        $this->protegerSnapshotsCustodio($detalles);

        return response()->json(['listar' => $detalles]);
    }

    public function guardarDetalleInventario(Request $request)
    {
        $request->validate([
            'idInventario' => 'required|exists:inventarios,idInventario',
            'idBien' => 'required|exists:bienes,idBien',
        ]);

        return DB::transaction(function () use ($request) {
            // Serializar altas del mismo inventario evita que dos solicitudes agreguen el mismo bien simultáneamente.
            $inventario = Inventario::query()
                ->where('st_registro', true)
                ->lockForUpdate()
                ->findOrFail((int) $request->idInventario);
            $this->asegurarAccesoInventario($inventario);
            $this->asegurarSalaDelPrograma($inventario);

            if ($inventario->st_inventario !== 'ABIERTO') {
                return response()->json(['message' => 'Solo se pueden agregar bienes a inventarios abiertos.'], 422);
            }
            $this->asegurarProgramaActivo($inventario);

            $bien = Bien::with(['grupos', 'tipo', 'estado', 'marca', 'modelo', 'sala.programaEstudio', 'sala.dependencia', 'estadoOperativo', 'custodiaVigente.personal'])
                ->where('st_registro', true)
                ->findOrFail($request->idBien);

            if ((int) $bien->idSala !== (int) $inventario->idSala) {
                return response()->json(['message' => 'El bien seleccionado no pertenece a la sala de este inventario.'], 422);
            }

            $yaExiste = Detalle_Inventario::where('idInventario', $inventario->idInventario)
                ->where('idBien', $bien->idBien)
                ->where('st_registro', true)
                ->exists();

            if ($yaExiste) {
                return response()->json(['men' => 'Este bien ya fue agregado al inventario.'], 422);
            }

            $gruposBien = $bien->grupos;
            $detalle = Detalle_Inventario::create([
                'idInventario' => $inventario->idInventario,
                'idBien' => $bien->idBien,
                'idGrupo' => $gruposBien->count() === 1 ? $gruposBien->first()->idGrupo : null,
                'nombreGrupo' => $gruposBien->count() === 1 ? $gruposBien->first()->nombre : null,
                'idTipo' => $bien->idTipo,
                'nombreTipo' => $bien->tipo?->nombre,
                'cbi' => $bien->cbi,
                'codigoPatrimonial' => $bien->codigoPatrimonial,
                'color' => $bien->color,
                'nroDRELM' => $request->nroDRELM ?: null,
                'descripcion' => $bien->descripcion,
                'idMarca' => $bien->idMarca,
                'nombreMarca' => $bien->marca?->nombre,
                'idModelo' => $bien->idModelo,
                'nombreModelo' => $bien->modelo?->nombre,
                'serieMedida' => $bien->serieMedida,
                'idEstado' => $bien->idEstado,
                'nombreEstado' => $bien->estado?->nombre,
                'otrasEspecificaciones' => $request->otrasEspecificaciones ?: $bien->otrasEspecificaciones,
                'idSalaSnapshot' => $bien->idSala,
                'nombreSalaSnapshot' => $bien->sala?->nombre,
                'tipoUnidadSnapshot' => $bien->sala?->idDependencia ? 'DEPENDENCIA' : ($bien->sala?->idProgramaEstudio ? 'PROGRAMA' : null),
                'nombreUnidadSnapshot' => $bien->sala?->dependencia?->nombre ?? $bien->sala?->programaEstudio?->nombre,
                'idCustodioSnapshot' => $bien->custodiaVigente?->idPersonal,
                'nombreCustodioSnapshot' => $bien->custodiaVigente?->personal
                    ? trim($bien->custodiaVigente->personal->nombre . ' ' . $bien->custodiaVigente->personal->apellido)
                    : null,
                'idEstadoOperativoSnapshot' => $bien->idEstadoOperativo,
                'nombreEstadoOperativoSnapshot' => $bien->estadoOperativo?->nombre,
                'condicionFisicaSnapshot' => $bien->condicionFisicaActual ?: $bien->estado?->nombre,
                'st_registro' => true,
            ]);

            foreach ($gruposBien as $grupo) {
                $detalle->gruposSnapshot()->create([
                    'idGrupo' => $grupo->idGrupo,
                    'nombreGrupo' => $grupo->nombre,
                ]);
            }

            $this->protegerSnapshotsCustodio(collect([$detalle]));

            return response()->json([
                'men' => 'Detalle de inventario registrado con éxito.',
                'detalle' => $detalle,
            ]);
        });
    }

    public function obtenerDetalleInventarioPorId(Request $request)
    {
        $idInventario = $this->obtenerIdInventarioDeDetalle($request->id_detalle_inventario);
        $inventario = $this->obtenerInventarioAutorizadoSinRevelar($idInventario);
        $detalle = Detalle_Inventario::with(['bien', 'grupo', 'gruposSnapshot', 'tipo', 'marca', 'modelo', 'estado'])
            ->where('idInventario', $inventario->idInventario)
            ->where('st_registro', true)
            ->findOrFail($request->id_detalle_inventario);
        $this->protegerSnapshotsCustodio(collect([$detalle]));

        return response()->json(['detalle' => $detalle]);
    }

    public function actualizarDetalleInventario(Request $request)
    {
        $request->validate([
            'id' => 'required|integer',
        ]);

        $idInventario = $this->obtenerIdInventarioDeDetalle($request->id);

        return DB::transaction(function () use ($request, $idInventario) {
            $inventario = $this->obtenerInventarioAutorizadoSinRevelar($idInventario, true);
            $detalle = Detalle_Inventario::query()
                ->where('idInventario', $inventario->idInventario)
                ->where('st_registro', true)
                ->lockForUpdate()
                ->findOrFail($request->id);
            if ($inventario->st_inventario !== 'ABIERTO') {
                return response()->json(['message' => 'Solo se pueden modificar detalles de inventarios abiertos.'], 422);
            }
            $this->asegurarProgramaActivo($inventario);

            $detalle->update([
                'nroDRELM' => $request->nroDRELM ?: $detalle->nroDRELM,
                'otrasEspecificaciones' => $request->otrasEspecificaciones ?: $detalle->otrasEspecificaciones,
            ]);

            return response()->json(['men' => 'Detalle de inventario actualizado con éxito.']);
        });
    }

    public function eliminarDetalleInventario(Request $request)
    {
        $idInventario = $this->obtenerIdInventarioDeDetalle($request->id_detalle_inventario);

        return DB::transaction(function () use ($request, $idInventario) {
            $inventario = $this->obtenerInventarioAutorizadoSinRevelar($idInventario, true);
            $detalle = Detalle_Inventario::query()
                ->where('idInventario', $inventario->idInventario)
                ->where('st_registro', true)
                ->lockForUpdate()
                ->findOrFail($request->id_detalle_inventario);
            if ($inventario->st_inventario !== 'ABIERTO') {
                return response()->json(['message' => 'Solo se pueden eliminar detalles de inventarios abiertos.'], 422);
            }
            $this->asegurarProgramaActivo($inventario);

            $detalle->update(['st_registro' => false]);

            return response()->json(['men' => 'Detalle de inventario eliminado con ' . chr(195) . chr(169) . 'xito.']);
        });
    }
}

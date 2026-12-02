<?php

namespace App\Http\Controllers;

use App\Http\Requests\Sala\StoreSalaRequest;
use App\Http\Requests\Sala\UpdateSalaRequest;
use App\Models\Sala;
use App\Models\Usuario;
use App\Models\Dependencia;
use App\Models\HistorialAdscripcionSala;
use App\Services\AlcanceOrganizacional;
use App\Services\BloqueoIntegridadBienes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SalaController extends Controller
{
    private function usuarioAutorizado(): Usuario
    {
        $idUsuario = (int) session('idUsuario', 0);
        $usuario = $idUsuario > 0 ? Usuario::with('rol')->find($idUsuario) : null;

        if (!$usuario || !$usuario->st_registro || !$usuario->rol || !$usuario->rol->st_registro) {
            abort(403, 'La sesión no es válida.');
        }

        return $usuario;
    }

    private function esAdministrador(Usuario $usuario): bool
    {
        $rol = \App\Helpers\Permisos::normalizarRol((string) $usuario->rol->nombreRol);
        return $rol === 'ADMINISTRADOR';
    }

    private function asegurarProgramaDestinoAutorizado(int $idPrograma): void
    {
        if (!in_array($idPrograma, Usuario::idsProgramasOperativosParaSesion((int) session('idUsuario')), true)) {
            abort(422, 'No se permiten operaciones en un programa inactivo o no autorizado.');
        }
    }

    private function asegurarAccesoSala(Sala $sala, bool $operacion = false): void
    {
        $usuario = $this->usuarioAutorizado();
        $alcance = app(AlcanceOrganizacional::class);
        abort_unless($this->esAdministrador($usuario) || $alcance->estaEnAmbito($usuario, $sala, $operacion), 403, 'No tienes permisos para acceder a esta sala.');
    }

    public function listarSalas(Request $request, AlcanceOrganizacional $alcance)
    {
        $filtros = $request->validate([
            'id_programa_estudio' => ['sometimes', 'nullable', 'integer', 'min:1', 'exists:programa_estudios,idProgramaEstudio'],
            'idProgramaEstudio' => ['sometimes', 'nullable', 'integer', 'min:1', 'exists:programa_estudios,idProgramaEstudio'],
            'id_dependencia' => ['sometimes', 'nullable', 'integer', 'min:1', 'exists:dependencias,idDependencia'],
            'idDependencia' => ['sometimes', 'nullable', 'integer', 'min:1', 'exists:dependencias,idDependencia'],
        ]);
        $usuario = $this->usuarioAutorizado();
        $query = Sala::with(['programaEstudio', 'dependencia'])
            ->withCount([
                'bienes' => fn ($bienes) => $bienes->where('bienes.st_registro', true),
                'grupos' => fn ($grupos) => $grupos->where('grupos.st_registro', true),
            ]);

        if (!$request->boolean('incluir_inactivos')) {
            $query->where('salas.st_registro', true);
        }

        $query->orderBy('salas.st_registro', 'desc')->orderBy('nombre');

        $idPrograma = $filtros['id_programa_estudio'] ?? $filtros['idProgramaEstudio'] ?? null;

        if (!$this->esAdministrador($usuario)) {
            $idsPermitidos = $alcance->idsProgramas($usuario);
            $idsDependencias = $alcance->idsDependencias($usuario);
            $query->where(function ($q) use ($idsPermitidos, $idsDependencias) {
                $q->whereIn('idProgramaEstudio', $idsPermitidos ?: [0])
                    ->orWhereIn('idDependencia', $idsDependencias ?: [0]);
            });
        }

        if ($idPrograma !== null && $idPrograma !== '') {
            $programa = \App\Models\Programa_Estudio::query()->findOrFail((int) $idPrograma);
            abort_unless($this->esAdministrador($usuario)
                || in_array((int) $programa->idProgramaEstudio, $alcance->idsProgramas($usuario), true), 404);
            $query->where('idProgramaEstudio', $programa->idProgramaEstudio);
        }
        $idDependencia = $filtros['id_dependencia'] ?? $filtros['idDependencia'] ?? null;
        if ($idDependencia !== null && $idDependencia !== '') {
            $dependencia = Dependencia::query()->findOrFail((int) $idDependencia);
            abort_unless($this->esAdministrador($usuario) || in_array((int) $dependencia->idDependencia, $alcance->idsDependencias($usuario), true), 403);
            $query->where('idDependencia', $dependencia->idDependencia);
        }

        if ($request->boolean('operativas')) {
            $query->where('salas.st_registro', true);
            if ($this->esAdministrador($usuario)) {
                $query->where(function ($q) {
                    $q->whereHas('programaEstudio', fn ($p) => $p->where('st_registro', true))
                        ->orWhereHas('dependencia', fn ($d) => $d->where('st_registro', true));
                });
            } else {
                $idsProgramas = Usuario::idsProgramasOperativosParaSesion((int) $usuario->idUsuario);
                $idsDependencias = $alcance->idsDependencias($usuario);
                $query->where(function ($q) use ($idsProgramas, $idsDependencias) {
                    $q->whereIn('idProgramaEstudio', $idsProgramas ?: [0])
                        ->orWhereHas('dependencia', fn ($dep) => $dep->where('st_registro', true)->whereIn('idDependencia', $idsDependencias ?: [0]));
                });
            }
        }

        return response()->json(['listar' => $query->get()]);
    }

    public function guardarSala(StoreSalaRequest $request, AlcanceOrganizacional $alcance)
    {
        $usuario = $this->usuarioAutorizado();
        $idPrograma = $request->filled('idProgramaEstudio') ? (int) $request->idProgramaEstudio : null;
        $idDependencia = $request->filled('idDependencia') ? (int) $request->idDependencia : null;
        $this->asegurarUnidadDestino($usuario, $idPrograma, $idDependencia, $alcance);
        $this->validarNombreUnico($request->nombre, $idPrograma, $idDependencia);

        DB::transaction(function () use ($request, $idPrograma, $idDependencia) {
            $sala = Sala::create([
            'idProgramaEstudio' => $idPrograma,
            'idDependencia' => $idDependencia,
            'nombre' => trim($request->nombre),
            'ubicacion' => trim($request->ubicacion ?? ''),
            'observacion' => trim($request->observacion ?? ''),
            'st_registro' => true,
        ]);
            if ($idPrograma || $idDependencia) $this->registrarAdscripcion($sala, $idPrograma, $idDependencia, 'Adscripción inicial registrada.');
        });

        return response()->json(['men' => 'Sala registrada con éxito.']);
    }

    public function obtenerSalaPorId(Request $request)
    {
        $sala = Sala::with(['programaEstudio', 'dependencia', 'historialAdscripciones'])->findOrFail($request->id_sala);
        $usuario = $this->usuarioAutorizado();
        abort_unless($this->esAdministrador($usuario) || app(AlcanceOrganizacional::class)->estaEnAmbito($usuario, $sala), 404);

        $sala->load(['bienes' => function ($bienes): void {
            $bienes->where('bienes.st_registro', true)
                ->with(['tipo', 'estado', 'marca', 'modelo'])
                ->orderBy('bienes.descripcion');
        }]);
        $sala->load(['grupos' => function ($grupos): void {
            $grupos->where('grupos.st_registro', true)->withCount([
                'bienes' => fn ($bienes) => $bienes->where('bienes.st_registro', true),
            ])->orderBy('grupos.nombre');
        }]);

        return response()->json(['sala' => $sala]);
    }

    public function actualizarSala(UpdateSalaRequest $request, AlcanceOrganizacional $alcance, BloqueoIntegridadBienes $bloqueos)
    {
        $idSala = (int) $request->id;
        DB::transaction(function () use ($idSala, $request, $alcance, $bloqueos): void {
            // Las salas se bloquean antes que cualquier bien o grupo que dependa de ellas.
            $sala = $bloqueos->bloquearSalas([$idSala])->get($idSala);
            if (!$sala || !$sala->st_registro || $sala->trashed()) {
                abort(404, 'La sala ya no está disponible.');
            }

            $usuario = $this->usuarioAutorizado();
            abort_unless($this->esAdministrador($usuario) || $alcance->estaEnAmbito($usuario, $sala, true), 403, 'No tienes permisos para editar esta sala.');
            $idProgramaDestino = $request->filled('idProgramaEstudio') ? (int) $request->idProgramaEstudio : null;
            $idDependenciaDestino = $request->filled('idDependencia') ? (int) $request->idDependencia : null;
            $this->asegurarUnidadDestino($usuario, $idProgramaDestino, $idDependenciaDestino, $alcance);
            $idProgramaActual = $sala->idProgramaEstudio !== null ? (int) $sala->idProgramaEstudio : null;
            $idDependenciaActual = $sala->idDependencia !== null ? (int) $sala->idDependencia : null;
            $cambioAdscripcion = $idProgramaDestino !== $idProgramaActual || $idDependenciaDestino !== $idDependenciaActual;
            if ($cambioAdscripcion && $sala->inventarios()->where('st_registro', true)->where('st_inventario', 'ABIERTO')->exists()) {
                abort(409, 'No se puede cambiar la adscripción mientras haya un inventario abierto en la sala.');
            }
            $this->validarNombreUnico($request->nombre, $idProgramaDestino, $idDependenciaDestino, (int) $sala->idSala);

            if ($cambioAdscripcion) {
                HistorialAdscripcionSala::query()->where('idSala', $sala->idSala)->whereNull('fechaFin')
                    ->update(['fechaFin' => now()]);
                if ($idProgramaDestino || $idDependenciaDestino) {
                    $this->registrarAdscripcion($sala, $idProgramaDestino, $idDependenciaDestino, 'Cambio de adscripción registrado.');
                }
            }
            $sala->update([
            'idProgramaEstudio' => $idProgramaDestino,
            'idDependencia' => $idDependenciaDestino,
            'nombre' => trim($request->nombre),
            'ubicacion' => trim($request->ubicacion ?? ''),
            'observacion' => trim($request->observacion ?? ''),
        ]);
        });

        return response()->json(['men' => 'Sala actualizada con éxito.']);
    }

    private function asegurarUnidadDestino(Usuario $usuario, ?int $idPrograma, ?int $idDependencia, AlcanceOrganizacional $alcance): void
    {
        abort_if($idPrograma && $idDependencia, 422, 'Una sala no puede pertenecer simultáneamente a un programa y a una dependencia.');
        if (!$idPrograma && !$idDependencia) {
            abort_unless($this->esAdministrador($usuario), 403, 'Asigna la sala a un ámbito autorizado.');
            return;
        }
        if ($idPrograma) {
            $programa = \App\Models\Programa_Estudio::query()->where('st_registro', true)->findOrFail($idPrograma);
            abort_unless($this->esAdministrador($usuario) || in_array($idPrograma, $alcance->idsProgramas($usuario), true), 403);
        } else {
            $dependencia = Dependencia::query()->where('st_registro', true)->findOrFail($idDependencia);
            abort_unless($this->esAdministrador($usuario) || in_array($idDependencia, $alcance->idsDependencias($usuario), true), 403);
        }
    }

    private function validarNombreUnico(string $nombre, ?int $idPrograma, ?int $idDependencia, ?int $excepto = null): void
    {
        $query = Sala::query()->where('nombre', trim($nombre));
        if ($excepto) $query->where('idSala', '<>', $excepto);
        if ($idPrograma) $query->where('idProgramaEstudio', $idPrograma);
        elseif ($idDependencia) $query->where('idDependencia', $idDependencia);
        else $query->whereNull('idProgramaEstudio')->whereNull('idDependencia');
        abort_if($query->exists(), 422, 'Ya existe una sala con ese nombre en la unidad seleccionada.');
    }

    private function registrarAdscripcion(Sala $sala, ?int $idPrograma, ?int $idDependencia, string $motivo): void
    {
        $unidad = $idPrograma
            ? \App\Models\Programa_Estudio::query()->findOrFail($idPrograma)
            : Dependencia::query()->findOrFail((int) $idDependencia);
        HistorialAdscripcionSala::create([
            'idSala' => $sala->idSala,
            'idProgramaEstudio' => $idPrograma,
            'idDependencia' => $idDependencia,
            'tipoUnidad' => $idPrograma ? 'PROGRAMA' : 'DEPENDENCIA',
            'nombreUnidad' => $unidad->nombre,
            'fechaInicio' => now(),
            'fechaFin' => null,
            'motivo' => $motivo,
            'idUsuarioRegistro' => session('idUsuario'),
            'nombreUsuarioRegistro' => (string) (Usuario::find(session('idUsuario'))?->nickname ?? 'Sistema'),
            'fechaRegistro' => now(),
        ]);
    }

    public function eliminarSala(Request $request, AlcanceOrganizacional $alcance)
    {
        $request->validate([
            'id_sala' => ['required', 'integer', 'exists:salas,idSala'],
        ]);

        $sala = Sala::query()->findOrFail($request->id_sala);
        $usuario = $this->usuarioAutorizado();
        abort_unless($this->esAdministrador($usuario) || $alcance->estaEnAmbito($usuario, $sala, true), 403, 'No tienes permisos para cambiar esta sala.');

        if (!$sala->st_registro) {
            $sala->update(['st_registro' => true]);
            return response()->json(['men' => 'Sala reactivada con éxito.']);
        }

        if ($sala->inventarios()->where('st_registro', true)->where('st_inventario', 'ABIERTO')->exists()) {
            return response()->json(['men' => 'No se puede desactivar la sala mientras tenga un inventario abierto.'], 409);
        }

        $tieneBienesActivos = \App\Models\Bien::query()
            ->where('idSala', $sala->idSala)
            ->where('st_registro', true)
            ->exists();

        if ($tieneBienesActivos) {
            return response()->json([
                'men' => 'No se puede desactivar esta sala porque tiene bienes activos registrados. Traslada o da de baja los bienes antes de continuar.',
            ], 409);
        }

        $sala->update(['st_registro' => false]);

        return response()->json(['men' => 'Sala desactivada con éxito.']);
    }
}

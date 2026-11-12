<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Http\Requests\Bien\StoreBienRequest;
use App\Http\Requests\Bien\UpdateBienRequest;
use App\Models\Bien;
use App\Models\Grupo;
use App\Models\Modelo;
use App\Models\Sala;
use App\Models\Usuario;
use Illuminate\Http\Request;

class BienController extends Controller
{
    private function usuarioAutorizado(): ?Usuario
    {
        $idUsuario = (int) session('idUsuario', 0);
        $usuario = $idUsuario > 0 ? Usuario::with('rol')->find($idUsuario) : null;

        if (!$usuario || !$usuario->st_registro || !$usuario->rol || !$usuario->rol->st_registro) {
            abort(403, 'La sesión no es válida.');
        }

        return $usuario;
    }

    private function esAdministradorOCoordinador(Usuario $usuario): bool
    {
        $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);

        return $rol === 'ADMINISTRADOR';
    }

    private function asegurarAccesoSala(?int $idSala, bool $operacion = false, bool $incluirEliminada = false): void
    {
        $usuario = $this->usuarioAutorizado();

        // Los bienes sin sala solo pueden administrarlos los administradores.
        if (!$idSala) {
            if (!$this->esAdministradorOCoordinador($usuario)) {
                abort(403, 'Debes tener permisos de administrador para gestionar bienes sin sala.');
            }

            return;
        }

        $consultaSala = $incluirEliminada ? Sala::withTrashed() : Sala::query();
        $sala = $consultaSala->findOrFail($idSala);

        $idsPermitidos = Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);

        if (!$this->esAdministradorOCoordinador($usuario) && !in_array((int) $sala->idProgramaEstudio, $idsPermitidos, true)) {
            abort(403, 'No tienes permisos para acceder a los bienes de esta sala.');
        }

        if ($operacion && (!$sala->st_registro || !in_array((int) $sala->idProgramaEstudio, Usuario::idsProgramasOperativosParaSesion((int) $usuario->idUsuario), true))) {
            abort(422, 'No se permiten operaciones sobre bienes de un programa inactivo o una sala inactiva.');
        }
    }

    private function obtenerBienAutorizado(int $idBien): Bien
    {
        $bien = Bien::query()->findOrFail($idBien);
        $this->asegurarAccesoSala($bien->idSala ? (int) $bien->idSala : null, false, true);

        return $bien;
    }

    private function asegurarGrupoDeSala(?int $idGrupo, ?int $idSala, ?int $idGrupoHistorico = null): void
    {
        if (!$idGrupo) {
            return;
        }

        $consultaGrupo = $idGrupoHistorico === $idGrupo ? Grupo::withTrashed() : Grupo::query()->where('st_registro', true);
        $grupo = $consultaGrupo->findOrFail($idGrupo);

        if ((int) ($grupo->idSala ?? 0) !== (int) ($idSala ?? 0)) {
            abort(422, 'El grupo seleccionado no pertenece a la sala indicada.');
        }
    }

    private function asegurarModeloDeMarca(?int $idModelo, ?int $idMarca, ?int $idModeloHistorico = null): void
    {
        if (!$idModelo) {
            return;
        }

        $modelo = $idModeloHistorico === $idModelo
            ? Modelo::withTrashed()->findOrFail($idModelo)
            : Modelo::query()->where('st_registro', true)->findOrFail($idModelo);

        if (!$idMarca || (int) $modelo->idMarca !== $idMarca) {
            abort(422, 'El modelo seleccionado no pertenece a la marca indicada.');
        }
    }

    public function listarBienes(Request $request)
    {
        $usuario = $this->usuarioAutorizado();
        $query = Bien::with([
            'sala' => fn ($relacion) => $relacion->withTrashed(),
            'grupo' => fn ($relacion) => $relacion->withTrashed(),
            'tipo' => fn ($relacion) => $relacion->withTrashed(),
            'estado' => fn ($relacion) => $relacion->withTrashed(),
            'marca' => fn ($relacion) => $relacion->withTrashed(),
            'modelo' => fn ($relacion) => $relacion->withTrashed(),
        ]);

        if (!$this->esAdministradorOCoordinador($usuario)) {
            $idsPermitidos = Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);
            $query->whereHas('sala', function ($salaQuery) use ($idsPermitidos) {
                $salaQuery->withTrashed();
                $salaQuery->whereIn('idProgramaEstudio', $idsPermitidos ?: [0]);
            });
        }

        $bienes = $query->orderByRaw('CASE WHEN bienes.st_registro = 1 THEN 0 ELSE 1 END')
            ->orderBy('descripcion')
            ->get();

        return response()->json(['listar' => $bienes]);
    }

    public function guardarBien(StoreBienRequest $request)
    {
        $idSala = $request->filled('idSala') ? (int) $request->idSala : null;
        $idGrupo = $request->filled('idGrupo') ? (int) $request->idGrupo : null;

        $idMarca = $request->filled('idMarca') ? (int) $request->idMarca : null;
        $idModelo = $request->filled('idModelo') ? (int) $request->idModelo : null;

        $this->asegurarAccesoSala($idSala, true);
        $this->asegurarGrupoDeSala($idGrupo, $idSala);
        $this->asegurarModeloDeMarca($idModelo, $idMarca);

        Bien::create([
            'idSala' => $idSala,
            'idGrupo' => $idGrupo,
            'idTipo' => $request->idTipo,
            'idEstado' => $request->idEstado,
            'idMarca' => $idMarca,
            'idModelo' => $idModelo,
            'cbi' => $request->cbi ?: null,
            'codigoPatrimonial' => $request->input('codigoPatrimonial'),
            'descripcion' => trim($request->descripcion),
            'serieMedida' => $request->serieMedida ?: null,
            'color' => $request->input('color'),
            'otrasEspecificaciones' => $request->otrasEspecificaciones ?: null,
            'st_registro' => true,
        ]);

        return response()->json(['men' => 'Bien registrado con éxito.']);
    }

    public function obtenerBienPorId(Request $request)
    {
        $bien = $this->obtenerBienAutorizado((int) $request->id_bien);
        $bien->load([
            'sala' => fn ($relacion) => $relacion->withTrashed(),
            'grupo' => fn ($relacion) => $relacion->withTrashed(),
            'tipo' => fn ($relacion) => $relacion->withTrashed(),
            'estado' => fn ($relacion) => $relacion->withTrashed(),
            'marca' => fn ($relacion) => $relacion->withTrashed(),
            'modelo' => fn ($relacion) => $relacion->withTrashed(),
            'referenciasHistoricas' => fn ($relacion) => $relacion->orderBy('anioReferencia')->orderBy('idReferenciaHistoricaBien'),
        ]);

        return response()->json(['bien' => $bien]);
    }

    public function guardarReferenciaHistorica(Request $request)
    {
        $datos = $request->validate([
            'idBien' => ['required', 'integer'],
            'anioReferencia' => ['required', 'integer', 'min:1', 'max:65535'],
            'valorOriginal' => ['required', 'string', 'max:255'],
            'hojaOrigen' => ['nullable', 'string', 'max:100'],
            'filaOrigen' => ['nullable', 'integer', 'min:1', 'max:4294967295'],
        ]);

        $bien = $this->obtenerBienAutorizado((int) $datos['idBien']);
        $usuario = $this->usuarioAutorizado();

        if (!$this->esAdministradorOCoordinador($usuario) && $bien->idSala !== null) {
            $sala = Sala::withTrashed()->findOrFail((int) $bien->idSala);
            if (!in_array((int) $sala->idProgramaEstudio, Usuario::idsProgramasOperativosParaSesion((int) $usuario->idUsuario), true)) {
                abort(422, 'No se permiten operaciones sobre bienes de un programa inactivo.');
            }
        }

        $referencia = $bien->referenciasHistoricas()->create([
            'anioReferencia' => $datos['anioReferencia'],
            'valorOriginal' => $datos['valorOriginal'],
            'hojaOrigen' => $datos['hojaOrigen'] ?? null,
            'filaOrigen' => $datos['filaOrigen'] ?? null,
        ]);

        return response()->json([
            'men' => 'Referencia histórica registrada con éxito.',
            'referencia' => $referencia,
        ]);
    }

    public function actualizarBien(UpdateBienRequest $request)
    {
        $bien = $this->obtenerBienAutorizado((int) $request->id);
        $idSala = $request->filled('idSala') ? (int) $request->idSala : null;
        $idGrupo = $request->filled('idGrupo') ? (int) $request->idGrupo : null;

        $datosEnviados = $request->all();
        $idMarca = array_key_exists('idMarca', $datosEnviados)
            ? ($request->filled('idMarca') ? (int) $request->idMarca : null)
            : ($bien->idMarca !== null ? (int) $bien->idMarca : null);
        $idModelo = array_key_exists('idModelo', $datosEnviados)
            ? ($request->filled('idModelo') ? (int) $request->idModelo : null)
            : ($bien->idModelo !== null ? (int) $bien->idModelo : null);

        $idSalaActual = $bien->idSala !== null ? (int) $bien->idSala : null;
        $idGrupoActual = $bien->idGrupo !== null ? (int) $bien->idGrupo : null;
        $salaSinCambios = $idSala === $idSalaActual;
        $grupoSinCambios = $idGrupo === $idGrupoActual;

        $usuario = $this->usuarioAutorizado();
        if (!$this->esAdministradorOCoordinador($usuario) && $idSalaActual !== null) {
            $salaActual = Sala::withTrashed()->findOrFail($idSalaActual);
            if (!in_array((int) $salaActual->idProgramaEstudio, Usuario::idsProgramasOperativosParaSesion((int) $usuario->idUsuario), true)) {
                abort(422, 'No se permiten operaciones sobre bienes de un programa inactivo.');
            }
        }

        if ($salaSinCambios && $grupoSinCambios) {
            $this->asegurarAccesoSala($idSalaActual, false, true);
        } else {
            $this->asegurarAccesoSala($idSalaActual, true, false);
            $this->asegurarAccesoSala($idSala, true);
        }

        $this->asegurarGrupoDeSala($idGrupo, $idSala, $idGrupoActual);
        $this->asegurarModeloDeMarca(
            $idModelo,
            $idMarca,
            $bien->idModelo !== null ? (int) $bien->idModelo : null
        );

        $bien->update([
            'idSala' => $idSala,
            'idGrupo' => $idGrupo,
            'idTipo' => $request->idTipo,
            'idEstado' => $request->idEstado,
            'idMarca' => $idMarca,
            'idModelo' => $idModelo,
            'cbi' => $request->cbi ?: null,
            'codigoPatrimonial' => $request->input('codigoPatrimonial', $bien->codigoPatrimonial),
            'descripcion' => trim($request->descripcion),
            'serieMedida' => $request->serieMedida ?: null,
            'color' => $request->input('color', $bien->color),
            'otrasEspecificaciones' => $request->otrasEspecificaciones ?: null,
        ]);

        return response()->json(['men' => 'Bien actualizado con éxito.']);
    }

    public function eliminarBien(Request $request)
    {
        $bien = $this->obtenerBienAutorizado((int) $request->id_bien);
        $this->asegurarAccesoSala($bien->idSala ? (int) $bien->idSala : null, true);
        $nuevoEstado = !$bien->st_registro;
        $bien->update(['st_registro' => $nuevoEstado]);

        return response()->json(['men' => $nuevoEstado ? 'Bien activado con éxito.' : 'Bien desactivado con éxito.', 'activo' => $nuevoEstado]);
    }
}

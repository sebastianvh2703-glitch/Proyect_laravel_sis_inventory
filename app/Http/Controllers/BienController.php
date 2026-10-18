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

        return in_array($rol, ['ADMINISTRADOR', 'COORDINADOR'], true);
    }

    private function asegurarAccesoSala(?int $idSala): void
    {
        $usuario = $this->usuarioAutorizado();

        // Los bienes sin sala solo pueden administrarlos los roles globales.
        if (!$idSala) {
            if (!$this->esAdministradorOCoordinador($usuario)) {
                abort(403, 'Debes tener permisos globales para gestionar bienes sin sala.');
            }

            return;
        }

        $sala = Sala::query()->where('st_registro', true)->findOrFail($idSala);

        if ($this->esAdministradorOCoordinador($usuario)) {
            return;
        }

        $idsPermitidos = Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);

        if (!in_array((int) $sala->idProgramaEstudio, $idsPermitidos, true)) {
            abort(403, 'No tienes permisos para acceder a los bienes de esta sala.');
        }
    }

    private function obtenerBienAutorizado(int $idBien): Bien
    {
        $bien = Bien::query()->findOrFail($idBien);
        $this->asegurarAccesoSala($bien->idSala ? (int) $bien->idSala : null);

        return $bien;
    }

    private function asegurarGrupoDeSala(?int $idGrupo, ?int $idSala): void
    {
        if (!$idGrupo) {
            return;
        }

        $grupo = Grupo::query()->where('st_registro', true)->findOrFail($idGrupo);

        if ((int) ($grupo->idSala ?? 0) !== (int) ($idSala ?? 0)) {
            abort(422, 'El grupo seleccionado no pertenece a la sala indicada.');
        }
    }

    private function asegurarModeloDeMarca(?int $idModelo, ?int $idMarca): void
    {
        if (!$idModelo) {
            return;
        }

        $modelo = Modelo::query()->where('st_registro', true)->findOrFail($idModelo);

        if (!$idMarca || (int) $modelo->idMarca !== $idMarca) {
            abort(422, 'El modelo seleccionado no pertenece a la marca indicada.');
        }
    }

    public function listarBienes(Request $request)
    {
        $usuario = $this->usuarioAutorizado();
        $query = Bien::with(['sala', 'grupo', 'tipo', 'estado', 'marca', 'modelo']);

        if (!$this->esAdministradorOCoordinador($usuario)) {
            $idsPermitidos = Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);
            $query->whereHas('sala', function ($salaQuery) use ($idsPermitidos) {
                $salaQuery->where('st_registro', true)
                    ->whereIn('idProgramaEstudio', $idsPermitidos ?: [0]);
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

        $this->asegurarAccesoSala($idSala);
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
            'descripcion' => trim($request->descripcion),
            'serieMedida' => $request->serieMedida ?: null,
            'otrasEspecificaciones' => $request->otrasEspecificaciones ?: null,
            'st_registro' => true,
        ]);

        return response()->json(['men' => 'Bien registrado con éxito.']);
    }

    public function obtenerBienPorId(Request $request)
    {
        $bien = $this->obtenerBienAutorizado((int) $request->id_bien);
        $bien->load(['sala', 'grupo', 'tipo', 'estado', 'marca', 'modelo']);

        return response()->json(['bien' => $bien]);
    }

    public function actualizarBien(UpdateBienRequest $request)
    {
        $bien = $this->obtenerBienAutorizado((int) $request->id);
        $idSala = $request->filled('idSala') ? (int) $request->idSala : null;
        $idGrupo = $request->filled('idGrupo') ? (int) $request->idGrupo : null;

        $idMarca = $request->filled('idMarca') ? (int) $request->idMarca : null;
        $idModelo = $request->filled('idModelo') ? (int) $request->idModelo : null;

        $this->asegurarAccesoSala($idSala);
        $this->asegurarGrupoDeSala($idGrupo, $idSala);
        $this->asegurarModeloDeMarca($idModelo, $idMarca);

        $bien->update([
            'idSala' => $idSala,
            'idGrupo' => $idGrupo,
            'idTipo' => $request->idTipo,
            'idEstado' => $request->idEstado,
            'idMarca' => $idMarca,
            'idModelo' => $idModelo,
            'cbi' => $request->cbi ?: null,
            'descripcion' => trim($request->descripcion),
            'serieMedida' => $request->serieMedida ?: null,
            'otrasEspecificaciones' => $request->otrasEspecificaciones ?: null,
        ]);

        return response()->json(['men' => 'Bien actualizado con éxito.']);
    }

    public function eliminarBien(Request $request)
    {
        $bien = $this->obtenerBienAutorizado((int) $request->id_bien);
        $nuevoEstado = !$bien->st_registro;
        $bien->update(['st_registro' => $nuevoEstado]);

        return response()->json(['men' => $nuevoEstado ? 'Bien activado con éxito.' : 'Bien desactivado con éxito.', 'activo' => $nuevoEstado]);
    }
}

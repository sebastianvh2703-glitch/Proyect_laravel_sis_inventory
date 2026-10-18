<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Http\Requests\Grupo\StoreGrupoRequest;
use App\Http\Requests\Grupo\UpdateGrupoRequest;
use App\Models\Grupo;
use App\Models\Sala;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class GrupoController extends Controller
{
    protected function usuarioAutorizado(): Usuario
    {
        $idUsuario = (int) session('idUsuario', 0);
        $usuario = $idUsuario > 0 ? Usuario::with('rol')->find($idUsuario) : null;

        if (!$usuario || !$usuario->st_registro || !$usuario->rol || !$usuario->rol->st_registro) {
            abort(403, 'La sesión no es válida.');
        }

        return $usuario;
    }

    protected function esAdministradorOCoordinador(Usuario $usuario): bool
    {
        $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);
        return in_array($rol, ['ADMINISTRADOR', 'COORDINADOR'], true);
    }

    protected function programasPermitidos(Usuario $usuario): array
    {
        if ($this->esAdministradorOCoordinador($usuario)) {
            return [];
        }

        return Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);
    }

    protected function validarAccesoSala(?int $idSala): void
    {
        $usuario = $this->usuarioAutorizado();

        if ($this->esAdministradorOCoordinador($usuario)) {
            return;
        }

        if ($idSala === null) {
            abort(403, 'No tienes permisos para gestionar grupos sin sala.');
        }

        $sala = Sala::query()->where('st_registro', true)->find($idSala);
        $programasPermitidos = $this->programasPermitidos($usuario);

        if (!$sala || !in_array((int) $sala->idProgramaEstudio, $programasPermitidos, true)) {
            abort(403, 'La sala seleccionada no corresponde a tus programas permitidos.');
        }
    }

    protected function validarAccesoGrupo(Grupo $grupo): void
    {
        $this->validarAccesoSala($grupo->idSala ? (int) $grupo->idSala : null);
    }

    public function listarGrupos(Request $request)
    {
        $usuario = $this->usuarioAutorizado();
        $query = Grupo::with('sala')->where('st_registro', true);
        $programasPermitidos = $this->programasPermitidos($usuario);

        if (!$this->esAdministradorOCoordinador($usuario)) {
            $query->whereHas('sala', function ($q) use ($programasPermitidos) {
                $q->where('st_registro', true)->whereIn('idProgramaEstudio', $programasPermitidos ?: [0]);
            });
        }

        $grupos = $query->orderBy('nombre')->get();
        return response()->json(['listar' => $grupos]);
    }

    public function guardarGrupo(StoreGrupoRequest $request)
    {
        $this->validarAccesoSala($request->idSala ? (int) $request->idSala : null);

        Grupo::create([
            'idSala' => $request->idSala ?: null,
            'nombre' => trim($request->nombre),
            'observacion' => trim($request->observacion ?? ''),
            'st_registro' => true,
        ]);

        return response()->json(['men' => 'Grupo registrado con éxito.']);
    }

    public function obtenerGrupoPorId(Request $request)
    {
        $grupo = Grupo::with([
            'sala',
            'bienes' => function ($query) {
                $query->where('st_registro', true)->orderBy('descripcion');
            },
            'bienes.estado',
            'bienes.tipo',
            'bienes.marca',
            'bienes.modelo',
        ])->where('grupos.st_registro', true)->findOrFail($request->id_grupo);

        $this->validarAccesoGrupo($grupo);

        return response()->json(['grupo' => $grupo]);
    }

    public function actualizarGrupo(UpdateGrupoRequest $request)
    {
        $grupo = Grupo::query()->where('st_registro', true)->findOrFail($request->id);
        $this->validarAccesoGrupo($grupo);
        $this->validarAccesoSala($request->idSala ? (int) $request->idSala : null);

        $grupo->update([
            'idSala' => $request->idSala ?: null,
            'nombre' => trim($request->nombre),
            'observacion' => trim($request->observacion ?? ''),
        ]);

        return response()->json(['men' => 'Grupo actualizado con éxito.']);
    }

    public function eliminarGrupo(Request $request)
    {
        try {
            $grupo = Grupo::query()->where('st_registro', true)->with('sala')->findOrFail($request->id_grupo);
            $this->validarAccesoGrupo($grupo);
            $grupo->update(['st_registro' => false]);
            return response()->json(['men' => 'Grupo desactivado con éxito.']);
        } catch (QueryException $e) {
            return response()->json(['men' => 'No se puede eliminar: tiene dependencias asociadas'], 409);
        }
    }
}

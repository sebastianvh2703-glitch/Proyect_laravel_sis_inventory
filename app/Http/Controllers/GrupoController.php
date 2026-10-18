<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Http\Requests\Grupo\StoreGrupoRequest;
use App\Http\Requests\Grupo\UpdateGrupoRequest;
use App\Models\Grupo;
use App\Models\Sala;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class GrupoController extends Controller
{
    protected function programasPermitidos(): array
    {
        $rol = Permisos::normalizarRol((string) session('nomRol', ''));
        if (in_array($rol, ['ADMINISTRADOR', 'COORDINADOR'], true)) {
            return [];
        }

        return array_values(array_map('intval', (array) session('programas', [])));
    }

    protected function validarAccesoSala(?int $idSala): void
    {
        $rol = Permisos::normalizarRol((string) session('nomRol', ''));
        $programasPermitidos = $this->programasPermitidos();

        if (in_array($rol, ['ADMINISTRADOR', 'COORDINADOR'], true)) {
            return;
        }

        if ($idSala === null) {
            abort(403, 'No tienes permisos para gestionar grupos en este programa.');
        }

        $sala = Sala::query()->where('idSala', $idSala)->first();
        if (!$sala || !in_array((int) $sala->idProgramaEstudio, $programasPermitidos, true)) {
            abort(403, 'La sala seleccionada no corresponde a tus programas permitidos.');
        }
    }

    public function listarGrupos(Request $request)
    {
        $query = Grupo::with('sala')->where('st_registro', true);
        $programasPermitidos = $this->programasPermitidos();
        $rol = Permisos::normalizarRol((string) session('nomRol', ''));

        if (!in_array($rol, ['ADMINISTRADOR', 'COORDINADOR'], true)) {
            $query->whereHas('sala', function ($q) use ($programasPermitidos) {
                $q->whereIn('idProgramaEstudio', $programasPermitidos ?: [0]);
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
        ])->findOrFail($request->id_grupo);

        $rol = Permisos::normalizarRol((string) session('nomRol', ''));
        if (!in_array($rol, ['ADMINISTRADOR', 'COORDINADOR'], true)) {
            $programasPermitidos = $this->programasPermitidos();
            if (!$grupo->sala || !in_array((int) $grupo->sala->idProgramaEstudio, $programasPermitidos, true)) {
                abort(403, 'No tienes permisos para ver este grupo.');
            }
        }

        return response()->json(['grupo' => $grupo]);
    }

    public function actualizarGrupo(UpdateGrupoRequest $request)
    {
        $this->validarAccesoSala($request->idSala ? (int) $request->idSala : null);

        $grupo = Grupo::findOrFail($request->id);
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
            $grupo = Grupo::with('sala')->findOrFail($request->id_grupo);
            $rol = Permisos::normalizarRol((string) session('nomRol', ''));
            if (!in_array($rol, ['ADMINISTRADOR', 'COORDINADOR'], true)) {
                $programasPermitidos = $this->programasPermitidos();
                if (!$grupo->sala || !in_array((int) $grupo->sala->idProgramaEstudio, $programasPermitidos, true)) {
                    abort(403, 'No tienes permisos para eliminar este grupo.');
                }
            }

            $grupo->update(['st_registro' => false]);
            return response()->json(['men' => 'Grupo desactivado con éxito.']);
        } catch (QueryException $e) {
            return response()->json(['men' => 'No se puede eliminar: tiene dependencias asociadas'], 409);
        }
    }
}

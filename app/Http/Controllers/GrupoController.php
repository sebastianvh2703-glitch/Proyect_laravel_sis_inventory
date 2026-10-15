<?php

namespace App\Http\Controllers;

use App\Http\Requests\Grupo\StoreGrupoRequest;
use App\Http\Requests\Grupo\UpdateGrupoRequest;
use App\Models\Grupo;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class GrupoController extends Controller
{
    public function listar_grupos(Request $request)
    {
        $grupos = Grupo::with('sala')->orderBy('nombre')->get();
        return response()->json(['listar' => $grupos]);
    }

    public function agregar_grupos(StoreGrupoRequest $request)
    {
        Grupo::create([
            'idSala' => $request->idSala ?: null,
            'nombre' => trim($request->nombre),
            'observacion' => trim($request->observacion ?? ''),
            'st_registro' => true,
        ]);

        return response()->json(['men' => 'Grupo registrado con éxito.']);
    }

    public function obtener_grupo_por_id(Request $request)
    {
        $grupo = Grupo::findOrFail($request->id_grupo);
        return response()->json(['grupo' => $grupo]);
    }

    public function editar_grupos(UpdateGrupoRequest $request)
    {
        $grupo = Grupo::findOrFail($request->id);
        $grupo->update([
            'idSala' => $request->idSala ?: null,
            'nombre' => trim($request->nombre),
            'observacion' => trim($request->observacion ?? ''),
        ]);

        return response()->json(['men' => 'Grupo actualizado con éxito.']);
    }

    public function eliminar_grupos(Request $request)
    {
        try {
            $grupo = Grupo::findOrFail($request->id_grupo);
            $grupo->update(['st_registro' => false]);
            return response()->json(['men' => 'Grupo desactivado con éxito.']);
        } catch (QueryException $e) {
            return response()->json(['men' => 'No se puede eliminar: tiene dependencias asociadas'], 409);
        }
    }
}

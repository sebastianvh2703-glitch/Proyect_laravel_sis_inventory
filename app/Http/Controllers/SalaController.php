<?php

namespace App\Http\Controllers;

use App\Http\Requests\Sala\StoreSalaRequest;
use App\Http\Requests\Sala\UpdateSalaRequest;
use App\Models\Sala;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class SalaController extends Controller
{
    public function listar_salas(Request $request)
    {
        $salas = Sala::with('programaEstudio')->orderBy('nombre')->get();
        return response()->json(['listar' => $salas]);
    }

    public function agregar_salas(StoreSalaRequest $request)
    {
        Sala::create([
            'idProgramaEstudio' => $request->idProgramaEstudio ?: null,
            'nombre' => trim($request->nombre),
            'ubicacion' => trim($request->ubicacion ?? ''),
            'observacion' => trim($request->observacion ?? ''),
            'st_registro' => true,
        ]);

        return response()->json(['men' => 'Sala registrada con éxito.']);
    }

    public function obtener_sala_por_id(Request $request)
    {
        $sala = Sala::findOrFail($request->id_sala);
        return response()->json(['sala' => $sala]);
    }

    public function editar_salas(UpdateSalaRequest $request)
    {
        $sala = Sala::findOrFail($request->id);
        $sala->update([
            'idProgramaEstudio' => $request->idProgramaEstudio ?: null,
            'nombre' => trim($request->nombre),
            'ubicacion' => trim($request->ubicacion ?? ''),
            'observacion' => trim($request->observacion ?? ''),
        ]);

        return response()->json(['men' => 'Sala actualizada con éxito.']);
    }

    public function eliminar_salas(Request $request)
    {
        try {
            $sala = Sala::findOrFail($request->id_sala);
            $sala->update(['st_registro' => false]);
            return response()->json(['men' => 'Sala desactivada con éxito.']);
        } catch (QueryException $e) {
            return response()->json(['men' => 'No se puede eliminar: tiene dependencias asociadas'], 409);
        }
    }
}

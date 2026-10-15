<?php

namespace App\Http\Controllers;

use App\Http\Requests\Bien\StoreBienRequest;
use App\Http\Requests\Bien\UpdateBienRequest;
use App\Models\Bien;
use Illuminate\Http\Request;

class BienController extends Controller
{
    public function listar_bienes(Request $request)
    {
        $bienes = Bien::with(['sala', 'grupo', 'tipo', 'estado', 'marca', 'modelo'])
            ->orderBy('descripcion')
            ->get();

        return response()->json(['listar' => $bienes]);
    }

    public function agregar_bienes(StoreBienRequest $request)
    {
        Bien::create([
            'idSala' => $request->idSala ?: null,
            'idGrupo' => $request->idGrupo ?: null,
            'idTipo' => $request->idTipo,
            'idEstado' => $request->idEstado,
            'idMarca' => $request->idMarca ?: null,
            'idModelo' => $request->idModelo ?: null,
            'cbi' => $request->cbi ?: null,
            'descripcion' => trim($request->descripcion),
            'serieMedida' => $request->serieMedida ?: null,
            'otrasEspecificaciones' => $request->otrasEspecificaciones ?: null,
            'st_registro' => true,
        ]);

        return response()->json(['men' => 'Bien registrado con éxito.']);
    }

    public function obtener_bien_por_id(Request $request)
    {
        $bien = Bien::findOrFail($request->id_bien);
        return response()->json(['bien' => $bien]);
    }

    public function editar_bienes(UpdateBienRequest $request)
    {
        $bien = Bien::findOrFail($request->id);
        $bien->update([
            'idSala' => $request->idSala ?: null,
            'idGrupo' => $request->idGrupo ?: null,
            'idTipo' => $request->idTipo,
            'idEstado' => $request->idEstado,
            'idMarca' => $request->idMarca ?: null,
            'idModelo' => $request->idModelo ?: null,
            'cbi' => $request->cbi ?: null,
            'descripcion' => trim($request->descripcion),
            'serieMedida' => $request->serieMedida ?: null,
            'otrasEspecificaciones' => $request->otrasEspecificaciones ?: null,
        ]);

        return response()->json(['men' => 'Bien actualizado con éxito.']);
    }

    public function eliminar_bienes(Request $request)
    {
        $bien = Bien::findOrFail($request->id_bien);
        $bien->update(['st_registro' => false]);

        return response()->json(['men' => 'Bien desactivado con éxito.']);
    }
}

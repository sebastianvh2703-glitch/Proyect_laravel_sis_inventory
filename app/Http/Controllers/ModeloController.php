<?php

namespace App\Http\Controllers;

use App\Http\Requests\Modelo\StoreModeloRequest;
use App\Http\Requests\Modelo\UpdateModeloRequest;
use App\Models\Modelo;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class ModeloController extends Controller
{
    public function listar_modelos(Request $request)
    {
        $modelos = Modelo::with('marca')->orderBy('nombre')->get();
        return response()->json(['listar' => $modelos]);
    }

    public function agregar_modelos(StoreModeloRequest $request)
    {
        Modelo::create([
            'idMarca' => $request->idMarca,
            'nombre' => trim($request->nombre),
            'st_registro' => true,
        ]);

        return response()->json(['men' => 'Modelo registrado con éxito.']);
    }

    public function obtener_modelo_por_id(Request $request)
    {
        $modelo = Modelo::findOrFail($request->id_modelo);
        return response()->json(['modelo' => $modelo]);
    }

    public function editar_modelos(UpdateModeloRequest $request)
    {
        $modelo = Modelo::findOrFail($request->id);
        $modelo->update([
            'idMarca' => $request->idMarca,
            'nombre' => trim($request->nombre),
        ]);

        return response()->json(['men' => 'Modelo actualizado con éxito.']);
    }

    public function eliminar_modelos(Request $request)
    {
        try {
            $modelo = Modelo::findOrFail($request->id_modelo);
            $modelo->update(['st_registro' => false]);
            return response()->json(['men' => 'Modelo desactivado con éxito.']);
        } catch (QueryException $e) {
            return response()->json(['men' => 'No se puede eliminar: tiene bienes asociados'], 409);
        }
    }
}

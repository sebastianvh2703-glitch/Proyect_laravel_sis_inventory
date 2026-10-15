<?php

namespace App\Http\Controllers;

use App\Http\Requests\Marca\StoreMarcaRequest;
use App\Http\Requests\Marca\UpdateMarcaRequest;
use App\Models\Marca;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class MarcaController extends Controller
{
    public function listar_marcas(Request $request)
    {
        $marcas = Marca::orderBy('nombre')->get();
        return response()->json(['listar' => $marcas]);
    }

    public function agregar_marcas(StoreMarcaRequest $request)
    {
        Marca::create(['nombre' => trim($request->nombre), 'st_registro' => true]);
        return response()->json(['men' => 'Marca registrada con éxito.']);
    }

    public function obtener_marca_por_id(Request $request)
    {
        $marca = Marca::findOrFail($request->id_marca);
        return response()->json(['marca' => $marca]);
    }

    public function editar_marcas(UpdateMarcaRequest $request)
    {
        $marca = Marca::findOrFail($request->id);
        $marca->update(['nombre' => trim($request->nombre)]);
        return response()->json(['men' => 'Marca actualizada con éxito.']);
    }

    public function eliminar_marcas(Request $request)
    {
        try {
            $marca = Marca::findOrFail($request->id_marca);
            $marca->update(['st_registro' => false]);
            return response()->json(['men' => 'Marca desactivada con éxito.']);
        } catch (QueryException $e) {
            return response()->json(['men' => 'No se puede eliminar: tiene bienes asociados'], 409);
        }
    }
}

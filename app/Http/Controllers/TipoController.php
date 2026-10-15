<?php

namespace App\Http\Controllers;

use App\Http\Requests\Tipo\StoreTipoRequest;
use App\Http\Requests\Tipo\UpdateTipoRequest;
use App\Models\Tipo;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class TipoController extends Controller
{
    public function listar_tipos(Request $request)
    {
        $tipos = Tipo::orderBy('nombre')->get();
        return response()->json(['listar' => $tipos]);
    }

    public function agregar_tipos(StoreTipoRequest $request)
    {
        Tipo::create(['nombre' => trim($request->nombre), 'st_registro' => true]);
        return response()->json(['men' => 'Tipo registrado con éxito.']);
    }

    public function obtener_tipo_por_id(Request $request)
    {
        $tipo = Tipo::findOrFail($request->id_tipo);
        return response()->json(['tipo' => $tipo]);
    }

    public function editar_tipos(UpdateTipoRequest $request)
    {
        $tipo = Tipo::findOrFail($request->id);
        $tipo->update(['nombre' => trim($request->nombre)]);
        return response()->json(['men' => 'Tipo actualizado con éxito.']);
    }

    public function eliminar_tipos(Request $request)
    {
        try {
            $tipo = Tipo::findOrFail($request->id_tipo);
            $tipo->update(['st_registro' => false]);
            return response()->json(['men' => 'Tipo desactivado con éxito.']);
        } catch (QueryException $e) {
            return response()->json(['men' => 'No se puede eliminar: tiene bienes asociados'], 409);
        }
    }
}

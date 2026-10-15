<?php

namespace App\Http\Controllers;

use App\Http\Requests\Estado\StoreEstadoRequest;
use App\Http\Requests\Estado\UpdateEstadoRequest;
use App\Models\Estado;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class EstadoController extends Controller
{
    public function listar_estados(Request $request)
    {
        $estados = Estado::orderBy('nombre')->get();
        return response()->json(['listar' => $estados]);
    }

    public function agregar_estados(StoreEstadoRequest $request)
    {
        Estado::create(['nombre' => trim($request->nombre), 'st_registro' => true]);
        return response()->json(['men' => 'Estado registrado con éxito.']);
    }

    public function obtener_estado_por_id(Request $request)
    {
        $estado = Estado::findOrFail($request->id_estado);
        return response()->json(['estado' => $estado]);
    }

    public function editar_estados(UpdateEstadoRequest $request)
    {
        $estado = Estado::findOrFail($request->id);
        $estado->update(['nombre' => trim($request->nombre)]);
        return response()->json(['men' => 'Estado actualizado con éxito.']);
    }

    public function eliminar_estados(Request $request)
    {
        try {
            $estado = Estado::findOrFail($request->id_estado);
            $estado->update(['st_registro' => false]);
            return response()->json(['men' => 'Estado desactivado con éxito.']);
        } catch (QueryException $e) {
            return response()->json(['men' => 'No se puede eliminar: tiene bienes asociados'], 409);
        }
    }
}

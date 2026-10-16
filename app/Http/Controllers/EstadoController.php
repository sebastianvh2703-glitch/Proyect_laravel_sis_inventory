<?php

namespace App\Http\Controllers;

use App\Http\Requests\Estado\StoreEstadoRequest;
use App\Http\Requests\Estado\UpdateEstadoRequest;
use App\Models\Estado;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class EstadoController extends Controller
{
    public function listarEstados(Request $request)
    {
        $estados = Estado::orderBy('nombre')->get();
        return response()->json(['listar' => $estados]);
    }

    public function guardarEstado(StoreEstadoRequest $request)
    {
        Estado::create(['nombre' => trim($request->nombre), 'st_registro' => true]);
        return response()->json(['men' => 'Estado registrado con éxito.']);
    }

    public function obtenerEstadoPorId(Request $request)
    {
        $id = $request->input('idEstado', $request->input('id_estado', $request->input('id')));
        $estado = Estado::findOrFail($id);
        return response()->json(['estado' => $estado]);
    }

    public function actualizarEstado(UpdateEstadoRequest $request)
    {
        $id = $request->input('idEstado', $request->input('id_estado', $request->input('id')));
        $estado = Estado::findOrFail($id);
        $estado->update(['nombre' => trim($request->nombre)]);
        return response()->json(['men' => 'Estado actualizado con éxito.']);
    }

    public function eliminarEstado(Request $request)
    {
        try {
            $id = $request->input('idEstado', $request->input('id_estado', $request->input('id')));
            $estado = Estado::findOrFail($id);
            $estado->update(['st_registro' => false]);
            return response()->json(['men' => 'Estado desactivado con éxito.']);
        } catch (QueryException $e) {
            return response()->json(['men' => 'No se puede eliminar: tiene bienes asociados'], 409);
        }
    }
}

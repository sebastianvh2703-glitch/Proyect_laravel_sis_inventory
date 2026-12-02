<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Http\Requests\Estado\StoreEstadoRequest;
use App\Http\Requests\Estado\UpdateEstadoRequest;
use App\Models\Estado;
use App\Services\ConteosCatalogo;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class EstadoController extends Controller
{
    public function listarEstados(Request $request)
    {
        $query = Estado::query()->orderBy('nombre');

        if ($request->boolean('selector')) {
            $query->where('st_registro', true);
        }

        $estados = $query->get();
        return response()->json(['listar' => $estados]);
    }

    public function guardarEstado(StoreEstadoRequest $request)
    {
        abort_unless(Permisos::puedeEditarCatalogo('estado'), 403, 'No tienes permiso para modificar este catálogo.');
        Estado::create(['nombre' => trim($request->nombre), 'st_registro' => true]);
        return response()->json(['men' => 'Estado registrado con éxito.']);
    }

    public function obtenerEstadoPorId(Request $request, ConteosCatalogo $conteos)
    {
        $id = $request->input('idEstado', $request->input('id_estado', $request->input('id')));
        $request->merge(['catalogo_id' => $id]);
        $request->validate(['catalogo_id' => ['required', 'integer', 'min:1']]);
        $estado = Estado::query()
            ->withCount(['bienes' => fn ($bienes) => $conteos->limitarBienesAlAmbito($bienes)])
            ->findOrFail((int) $request->input('catalogo_id'));
        return response()->json(['estado' => $estado]);
    }

    public function actualizarEstado(UpdateEstadoRequest $request)
    {
        abort_unless(Permisos::puedeEditarCatalogo('estado'), 403, 'No tienes permiso para modificar este catálogo.');
        $id = $request->input('idEstado', $request->input('id_estado', $request->input('id')));
        $estado = Estado::findOrFail($id);
        $estado->update(['nombre' => trim($request->nombre)]);
        return response()->json(['men' => 'Estado actualizado con éxito.']);
    }

    public function eliminarEstado(Request $request)
    {
        abort_unless(Permisos::puedeEditarCatalogo('estado'), 403, 'No tienes permiso para modificar este catálogo.');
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

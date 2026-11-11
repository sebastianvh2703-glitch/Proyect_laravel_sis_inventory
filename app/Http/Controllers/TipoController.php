<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Http\Requests\Tipo\StoreTipoRequest;
use App\Http\Requests\Tipo\UpdateTipoRequest;
use App\Models\Tipo;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class TipoController extends Controller
{
    public function listarTipos(Request $request)
    {
        $query = Tipo::query()->orderBy('nombre');

        if ($request->boolean('selector')) {
            $query->where('st_registro', true);
        }

        $tipos = $query->get();
        return response()->json(['listar' => $tipos]);
    }

    public function guardarTipo(StoreTipoRequest $request)
    {
        abort_unless(Permisos::puedeEditarCatalogo('tipo'), 403, 'No tienes permiso para modificar este catálogo.');
        Tipo::create(['nombre' => trim($request->nombre), 'st_registro' => true]);
        return response()->json(['men' => 'Tipo registrado con éxito.']);
    }

    public function obtenerTipoPorId(Request $request)
    {
        $id = $request->input('idTipo', $request->input('id_tipo', $request->input('id')));
        $tipo = Tipo::findOrFail($id);
        return response()->json(['tipo' => $tipo]);
    }

    public function actualizarTipo(UpdateTipoRequest $request)
    {
        abort_unless(Permisos::puedeEditarCatalogo('tipo'), 403, 'No tienes permiso para modificar este catálogo.');
        $id = $request->input('idTipo', $request->input('id_tipo', $request->input('id')));
        $tipo = Tipo::findOrFail($id);
        $tipo->update(['nombre' => trim($request->nombre)]);
        return response()->json(['men' => 'Tipo actualizado con éxito.']);
    }

    public function eliminarTipo(Request $request)
    {
        abort_unless(Permisos::puedeEditarCatalogo('tipo'), 403, 'No tienes permiso para modificar este catálogo.');
        try {
            $id = $request->input('idTipo', $request->input('id_tipo', $request->input('id')));
            $tipo = Tipo::findOrFail($id);
            $tipo->update(['st_registro' => false]);
            return response()->json(['men' => 'Tipo desactivado con éxito.']);
        } catch (QueryException $e) {
            return response()->json(['men' => 'No se puede eliminar: tiene bienes asociados'], 409);
        }
    }
}

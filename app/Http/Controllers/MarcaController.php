<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Http\Requests\Marca\StoreMarcaRequest;
use App\Http\Requests\Marca\UpdateMarcaRequest;
use App\Models\Marca;
use App\Services\ConteosCatalogo;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class MarcaController extends Controller
{
    public function listarMarcas(Request $request)
    {
        $query = Marca::query()->orderBy('nombre');

        if ($request->boolean('selector')) {
            $query->where('st_registro', true);
        }

        return response()->json(['listar' => $query->get()]);
    }

    public function guardarMarca(StoreMarcaRequest $request)
    {
        abort_unless(Permisos::puedeEditarCatalogo('marca'), 403, 'No tienes permiso para modificar este catálogo.');
        Marca::create(['nombre' => trim($request->nombre), 'st_registro' => true]);
        return response()->json(['men' => 'Marca registrada con éxito.']);
    }

    public function obtenerMarcaPorId(Request $request, ConteosCatalogo $conteos)
    {
        $id = $request->input('idMarca', $request->input('id_marca', $request->input('id')));
        $request->merge(['catalogo_id' => $id]);
        $request->validate(['catalogo_id' => ['required', 'integer', 'min:1']]);
        $marca = Marca::query()
            ->withCount(['bienes' => fn ($bienes) => $conteos->limitarBienesAlAmbito($bienes)])
            ->findOrFail((int) $request->input('catalogo_id'));
        return response()->json(['marca' => $marca]);
    }

    public function actualizarMarca(UpdateMarcaRequest $request)
    {
        abort_unless(Permisos::puedeEditarCatalogo('marca'), 403, 'No tienes permiso para modificar este catálogo.');
        $id = $request->input('idMarca', $request->input('id_marca', $request->input('id')));
        $marca = Marca::findOrFail($id);
        $marca->update(['nombre' => trim($request->nombre)]);
        return response()->json(['men' => 'Marca actualizada con éxito.']);
    }

    public function eliminarMarca(Request $request)
    {
        abort_unless(Permisos::puedeEditarCatalogo('marca'), 403, 'No tienes permiso para modificar este catálogo.');
        try {
            $id = $request->input('idMarca', $request->input('id_marca', $request->input('id')));
            $marca = Marca::findOrFail($id);
            $marca->update(['st_registro' => false]);
            return response()->json(['men' => 'Marca desactivada con éxito.']);
        } catch (QueryException $e) {
            return response()->json(['men' => 'No se puede eliminar: tiene bienes asociados'], 409);
        }
    }
}

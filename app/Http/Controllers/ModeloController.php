<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Http\Requests\Modelo\StoreModeloRequest;
use App\Http\Requests\Modelo\UpdateModeloRequest;
use App\Models\Modelo;
use App\Services\ConteosCatalogo;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class ModeloController extends Controller
{
    public function listarModelos(Request $request)
    {
        $query = Modelo::with('marca')->orderBy('nombre');

        if ($request->boolean('selector')) {
            $query->where('modelos.st_registro', true)
                ->whereHas('marca', function ($marcaQuery) {
                    $marcaQuery->where('st_registro', true);
                });

            if ($request->filled('id_marca')) {
                $query->where('idMarca', (int) $request->input('id_marca'));
            }
        }

        $modelos = $query->get();
        return response()->json(['listar' => $modelos]);
    }

    public function guardarModelo(StoreModeloRequest $request)
    {
        abort_unless(Permisos::puedeEditarCatalogo('modelo'), 403, 'No tienes permiso para modificar este catálogo.');
        Modelo::create([
            'idMarca' => $request->idMarca,
            'nombre' => trim($request->nombre),
            'st_registro' => true,
        ]);

        return response()->json(['men' => 'Modelo registrado con éxito.']);
    }

    public function obtenerModeloPorId(Request $request, ConteosCatalogo $conteos)
    {
        $id = $request->input('idModelo', $request->input('id_modelo', $request->input('id')));
        $request->merge(['catalogo_id' => $id]);
        $request->validate(['catalogo_id' => ['required', 'integer', 'min:1']]);
        $modelo = Modelo::with('marca:idMarca,nombre,st_registro')
            ->withCount(['bienes' => fn ($bienes) => $conteos->limitarBienesAlAmbito($bienes)])
            ->findOrFail((int) $request->input('catalogo_id'));
        return response()->json(['modelo' => $modelo]);
    }

    public function actualizarModelo(UpdateModeloRequest $request)
    {
        abort_unless(Permisos::puedeEditarCatalogo('modelo'), 403, 'No tienes permiso para modificar este catálogo.');
        $id = $request->input('idModelo', $request->input('id_modelo', $request->input('id')));
        $modelo = Modelo::findOrFail($id);
        $modelo->update([
            'idMarca' => $request->idMarca,
            'nombre' => trim($request->nombre),
        ]);

        return response()->json(['men' => 'Modelo actualizado con éxito.']);
    }

    public function eliminarModelo(Request $request)
    {
        abort_unless(Permisos::puedeEditarCatalogo('modelo'), 403, 'No tienes permiso para modificar este catálogo.');
        try {
            $id = $request->input('idModelo', $request->input('id_modelo', $request->input('id')));
            $modelo = Modelo::findOrFail($id);
            $modelo->update(['st_registro' => false]);
            return response()->json(['men' => 'Modelo desactivado con éxito.']);
        } catch (QueryException $e) {
            return response()->json(['men' => 'No se puede eliminar: tiene bienes asociados'], 409);
        }
    }
}

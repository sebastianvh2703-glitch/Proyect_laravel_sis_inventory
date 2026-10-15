<?php

namespace App\Http\Controllers;

use App\Http\Requests\Institucion\StoreInstitucionRequest;
use App\Http\Requests\Institucion\UpdateInstitucionRequest;
use App\Models\Institucion;
use Illuminate\Http\Request;

class InstitucionController extends Controller
{
    public function listar_instituciones(Request $request)
    {
        $instituciones = Institucion::orderBy('nombre')->get();
        return response()->json(['listar' => $instituciones]);
    }

    public function agregar_instituciones(StoreInstitucionRequest $request)
    {
        Institucion::create([
            'ruc' => trim($request->ruc),
            'nombre' => trim($request->nombre),
            'fundadoEn' => $request->fundadoEn ?: null,
            'direccion' => trim($request->direccion ?? ''),
            'sitioWeb' => trim($request->sitioWeb ?? ''),
            'telefono' => trim($request->telefono ?? ''),
            'email' => trim($request->email ?? ''),
            'director' => trim($request->director ?? ''),
            'mision' => trim($request->mision ?? ''),
            'vision' => trim($request->vision ?? ''),
            'st_registro' => true,
        ]);

        return response()->json(['men' => 'Institución registrada con éxito.']);
    }

    public function obtener_institucion_por_id(Request $request)
    {
        $institucion = Institucion::findOrFail($request->id_institucion);
        return response()->json(['institucion' => $institucion]);
    }

    public function editar_instituciones(UpdateInstitucionRequest $request)
    {
        $institucion = Institucion::findOrFail($request->id);
        $institucion->update([
            'ruc' => trim($request->ruc),
            'nombre' => trim($request->nombre),
            'fundadoEn' => $request->fundadoEn ?: null,
            'direccion' => trim($request->direccion ?? ''),
            'sitioWeb' => trim($request->sitioWeb ?? ''),
            'telefono' => trim($request->telefono ?? ''),
            'email' => trim($request->email ?? ''),
            'director' => trim($request->director ?? ''),
            'mision' => trim($request->mision ?? ''),
            'vision' => trim($request->vision ?? ''),
        ]);

        return response()->json(['men' => 'Institución actualizada con éxito.']);
    }

    public function eliminar_instituciones(Request $request)
    {
        $institucion = Institucion::findOrFail($request->id_institucion);
        $institucion->update(['st_registro' => false]);

        return response()->json(['men' => 'Institución desactivada con éxito.']);
    }
}

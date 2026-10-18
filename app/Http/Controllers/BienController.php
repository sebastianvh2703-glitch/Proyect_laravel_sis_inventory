<?php

namespace App\Http\Controllers;

use App\Http\Requests\Bien\StoreBienRequest;
use App\Http\Requests\Bien\UpdateBienRequest;
use App\Models\Bien;
use Illuminate\Http\Request;

class BienController extends Controller
{
    public function listarBienes(Request $request)
    {
        $bienes = Bien::with(['sala', 'grupo', 'tipo', 'estado', 'marca', 'modelo'])
            ->orderBy('descripcion')
            ->get();

        return response()->json(['listar' => $bienes]);
    }

    public function guardarBien(StoreBienRequest $request)
    {
        Bien::create([
            'idSala' => $request->idSala ?: null,
            'idGrupo' => $request->idGrupo ?: null,
            'idTipo' => $request->idTipo,
            'idEstado' => $request->idEstado,
            'idMarca' => $request->idMarca ?: null,
            'idModelo' => $request->idModelo ?: null,
            'cbi' => $request->cbi ?: null,
            'descripcion' => trim($request->descripcion),
            'serieMedida' => $request->serieMedida ?: null,
            'otrasEspecificaciones' => $request->otrasEspecificaciones ?: null,
            'st_registro' => true,
        ]);

        return response()->json(['men' => 'Bien registrado con éxito.']);
    }

    public function obtenerBienPorId(Request $request)
    {
        $bien = Bien::with(['sala', 'grupo', 'tipo', 'estado', 'marca', 'modelo'])->findOrFail($request->id_bien);
        return response()->json(['bien' => $bien]);
    }

    public function actualizarBien(UpdateBienRequest $request)
    {
        $bien = Bien::findOrFail($request->id);
        $bien->update([
            'idSala' => $request->idSala ?: null,
            'idGrupo' => $request->idGrupo ?: null,
            'idTipo' => $request->idTipo,
            'idEstado' => $request->idEstado,
            'idMarca' => $request->idMarca ?: null,
            'idModelo' => $request->idModelo ?: null,
            'cbi' => $request->cbi ?: null,
            'descripcion' => trim($request->descripcion),
            'serieMedida' => $request->serieMedida ?: null,
            'otrasEspecificaciones' => $request->otrasEspecificaciones ?: null,
        ]);

        return response()->json(['men' => 'Bien actualizado con éxito.']);
    }

    public function eliminarBien(Request $request)
    {
        $bien = Bien::findOrFail($request->id_bien);
        $bien->update(['st_registro' => false]);

        return response()->json(['men' => 'Bien desactivado con éxito.']);
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Requests\Sala\StoreSalaRequest;
use App\Http\Requests\Sala\UpdateSalaRequest;
use App\Models\Sala;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class SalaController extends Controller
{
    public function listarSalas(Request $request)
    {
        $query = Sala::with('programaEstudio')->orderBy('nombre');

        $idPrograma = $request->input('id_programa_estudio', $request->input('idProgramaEstudio'));
        $idsPermitidos = Usuario::idsProgramasPermitidosParaSesion();
        $rolActual = \App\Helpers\Permisos::normalizarRol((string) session('nomRol', ''));

        if (!in_array($rolActual, ['ADMINISTRADOR', 'COORDINADOR'], true)) {
            $query->whereIn('idProgramaEstudio', $idsPermitidos ?: [0]);
        }

        if ($idPrograma !== null && $idPrograma !== '') {
            $query->where('idProgramaEstudio', $idPrograma);
        }

        $salas = $query->get();
        return response()->json(['listar' => $salas]);
    }

    public function guardarSala(StoreSalaRequest $request)
    {
        Sala::create([
            'idProgramaEstudio' => $request->idProgramaEstudio ?: null,
            'nombre' => trim($request->nombre),
            'ubicacion' => trim($request->ubicacion ?? ''),
            'observacion' => trim($request->observacion ?? ''),
            'st_registro' => true,
        ]);

        return response()->json(['men' => 'Sala registrada con éxito.']);
    }

    public function obtenerSalaPorId(Request $request)
    {
        $sala = Sala::findOrFail($request->id_sala);
        return response()->json(['sala' => $sala]);
    }

    public function actualizarSala(UpdateSalaRequest $request)
    {
        $sala = Sala::findOrFail($request->id);
        $sala->update([
            'idProgramaEstudio' => $request->idProgramaEstudio ?: null,
            'nombre' => trim($request->nombre),
            'ubicacion' => trim($request->ubicacion ?? ''),
            'observacion' => trim($request->observacion ?? ''),
        ]);

        return response()->json(['men' => 'Sala actualizada con éxito.']);
    }

    public function eliminarSala(Request $request)
    {
        try {
            $sala = Sala::findOrFail($request->id_sala);
            $sala->update(['st_registro' => false]);
            return response()->json(['men' => 'Sala desactivada con éxito.']);
        } catch (QueryException $e) {
            return response()->json(['men' => 'No se puede eliminar: tiene dependencias asociadas'], 409);
        }
    }
}

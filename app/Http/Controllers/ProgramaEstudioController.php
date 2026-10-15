<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProgramaEstudio\StoreProgramaEstudioRequest;
use App\Http\Requests\ProgramaEstudio\UpdateProgramaEstudioRequest;
use App\Models\Programa_Estudio;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class ProgramaEstudioController extends Controller
{
    public function listar_programas_estudio(Request $request)
    {
        $programas = Programa_Estudio::with([
            'institucion',
            'coordinadorArea',
            'asistenteAreaT1',
            'asistenteAreaT2',
        ])->orderBy('nombre')->get();

        return response()->json(['listar' => $programas]);
    }

    public function agregar_programas_estudio(StoreProgramaEstudioRequest $request)
    {
        Programa_Estudio::create([
            'idInstitucion' => $request->idInstitucion,
            'nombre' => trim($request->nombre),
            'descripcion' => trim($request->descripcion ?? ''),
            'observacion' => trim($request->observacion ?? ''),
            'idCoordinadorArea' => $request->idCoordinadorArea,
            'idAsistenteAreaT1' => $request->idAsistenteAreaT1,
            'idAsistenteAreaT2' => $request->idAsistenteAreaT2,
            'st_registro' => true,
        ]);

        return response()->json(['men' => 'Programa de estudio registrado con éxito.']);
    }

    public function obtener_programa_estudio_por_id(Request $request)
    {
        $programa = Programa_Estudio::with([
            'institucion',
            'coordinadorArea',
            'asistenteAreaT1',
            'asistenteAreaT2',
        ])->findOrFail($request->id_programa_estudio);

        return response()->json(['programa' => $programa]);
    }

    public function editar_programas_estudio(UpdateProgramaEstudioRequest $request)
    {
        $programa = Programa_Estudio::findOrFail($request->id);
        $programa->update([
            'idInstitucion' => $request->idInstitucion,
            'nombre' => trim($request->nombre),
            'descripcion' => trim($request->descripcion ?? ''),
            'observacion' => trim($request->observacion ?? ''),
            'idCoordinadorArea' => $request->idCoordinadorArea,
            'idAsistenteAreaT1' => $request->idAsistenteAreaT1,
            'idAsistenteAreaT2' => $request->idAsistenteAreaT2,
        ]);

        return response()->json(['men' => 'Programa de estudio actualizado con éxito.']);
    }

    public function eliminar_programas_estudio(Request $request)
    {
        try {
            $programa = Programa_Estudio::findOrFail($request->id_programa_estudio);
            $programa->update(['st_registro' => false]);
            return response()->json(['men' => 'Programa de estudio desactivado con éxito.']);
        } catch (QueryException $e) {
            return response()->json(['men' => 'No se puede eliminar: tiene dependencias asociadas'], 409);
        }
    }
}

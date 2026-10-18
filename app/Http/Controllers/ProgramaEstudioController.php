<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProgramaEstudio\StoreProgramaEstudioRequest;
use App\Http\Requests\ProgramaEstudio\UpdateProgramaEstudioRequest;
use App\Models\Programa_Estudio;
use App\Models\Sala;
use App\Models\Bien;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class ProgramaEstudioController extends Controller
{
    public function listarProgramasEstudio(Request $request)
    {
        $programas = Usuario::queryProgramasPermitidos()->with([
            'institucion',
            'coordinadorArea',
            'asistenteAreaT1',
            'asistenteAreaT2',
        ])->get();

        return response()->json(['listar' => $programas]);
    }

    public function guardarProgramaEstudio(StoreProgramaEstudioRequest $request)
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

    public function obtenerProgramaEstudioPorId(Request $request)
    {
        $programa = Programa_Estudio::with([
            'institucion',
            'coordinadorArea',
            'asistenteAreaT1',
            'asistenteAreaT2',
        ])->findOrFail($request->id_programa_estudio);

        return response()->json(['programa' => $programa]);
    }

    public function actualizarProgramaEstudio(UpdateProgramaEstudioRequest $request)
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

    public function eliminarProgramaEstudio(Request $request)
    {
        $request->validate([
            'id_programa_estudio' => ['required', 'integer', 'exists:programa_estudios,idProgramaEstudio'],
        ]);

        $programa = Programa_Estudio::findOrFail($request->id_programa_estudio);

        if (!$programa->st_registro) {
            $programa->update(['st_registro' => true]);
            return response()->json(['men' => 'Programa de estudio reactivado con éxito.']);
        }

        $tieneSalasActivas = Sala::query()
            ->where('idProgramaEstudio', $programa->idProgramaEstudio)
            ->where('st_registro', true)
            ->exists();

        if ($tieneSalasActivas) {
            return response()->json([
                'men' => 'No se puede desactivar el programa porque tiene salas activas. Desactiva primero las salas que correspondan.',
            ], 409);
        }

        $tieneBienesActivos = Bien::query()
            ->where('st_registro', true)
            ->whereHas('sala', function ($query) use ($programa) {
                $query->where('idProgramaEstudio', $programa->idProgramaEstudio);
            })
            ->exists();

        if ($tieneBienesActivos) {
            return response()->json([
                'men' => 'No se puede desactivar el programa porque todavía tiene bienes activos asociados a sus salas. Traslada o da de baja esos bienes antes de continuar.',
            ], 409);
        }

        $programa->update(['st_registro' => false]);

        return response()->json(['men' => 'Programa de estudio desactivado con éxito.']);
    }
}

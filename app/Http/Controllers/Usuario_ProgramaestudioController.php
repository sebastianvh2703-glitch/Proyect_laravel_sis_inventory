<?php

namespace App\Http\Controllers;

use App\Models\Programa_Estudio;
use App\Models\Usuario;
use App\Models\Usuario_Programaestudio;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class Usuario_ProgramaestudioController extends Controller
{
    public function listarProgramasUsuario(Request $request)
    {
        $request->validate([
            'id_usuario' => ['required', 'integer', 'exists:usuarios,idUsuario'],
        ]);

        $usuario = Usuario::with('usuarioProgramaEstudios.programaEstudio')->findOrFail($request->id_usuario);
        $programas = Programa_Estudio::orderBy('nombre')->get();

        return response()->json([
            'usuario' => $usuario,
            'programas' => $programas,
        ]);
    }

    public function guardarProgramasUsuario(Request $request)
    {
        $request->validate([
            'id_usuario' => ['required', 'integer', 'exists:usuarios,idUsuario'],
            'programas' => ['present', 'array'],
            'programas.*.id_programa_estudio' => ['required', 'integer', 'exists:programa_estudios,idProgramaEstudio'],
            'programas.*.acceso' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($request) {
            $usuario = Usuario::findOrFail($request->id_usuario);
            $idsRecibidos = [];

            foreach ($request->programas as $programa) {
                $idPrograma = (int) $programa['id_programa_estudio'];
                $idsRecibidos[] = $idPrograma;

                $asignacion = Usuario_Programaestudio::withTrashed()->firstOrNew([
                    'idUsuario' => $usuario->idUsuario,
                    'idProgramaEstudio' => $idPrograma,
                ]);
                $asignacion->acceso = (bool) $programa['acceso'];

                if ($asignacion->exists && $asignacion->trashed()) {
                    $asignacion->restore();
                } else {
                    $asignacion->save();
                }
            }

            Usuario_Programaestudio::where('idUsuario', $usuario->idUsuario)
                ->when(
                    !empty($idsRecibidos),
                    fn ($query) => $query->whereNotIn('idProgramaEstudio', $idsRecibidos)
                )
                ->delete();
        });

        return response()->json(['men' => 'Programas actualizados con éxito.']);
    }
}

<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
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
        $this->asegurarPuedeGestionarUsuario($usuario);
        $idsProgramas = Usuario::idsProgramasPermitidosParaSesion((int) session('idUsuario'));
        $programas = Programa_Estudio::whereIn('idProgramaEstudio', $idsProgramas ?: [0])
            ->orderBy('nombre')
            ->get();

        return response()->json([
            'usuario' => $usuario,
            'programas' => $programas,
        ]);
    }

    public function guardarProgramasUsuario(Request $request)
    {
        $datos = $request->validate([
            'id_usuario' => ['required', 'integer', 'exists:usuarios,idUsuario'],
            'programas' => ['required', 'array', 'min:1'],
            'programas.*.id_programa_estudio' => [
                'required',
                'integer',
                'distinct',
                'exists:programa_estudios,idProgramaEstudio,st_registro,1',
                Rule::in(Usuario::idsProgramasPermitidosParaSesion((int) session('idUsuario'))),
            ],
            'programas.*.acceso' => ['required', 'boolean'],
        ], [
            'programas.*.id_programa_estudio.distinct' => 'No repitas el mismo programa en la lista.',
        ]);

        $hayProgramaActivo = collect($datos['programas'])->contains(function ($programa) {
            return filter_var($programa['acceso'], FILTER_VALIDATE_BOOLEAN);
        });

        if (!$hayProgramaActivo) {
            return response()->json([
                'message' => 'Cada usuario debe tener al menos un programa activo.',
                'errors' => ['programas' => ['Debe dejar al menos un programa con acceso.']],
            ], 422);
        }

        $usuarioDestino = Usuario::with('rol')->findOrFail($datos['id_usuario']);
        $this->asegurarPuedeGestionarUsuario($usuarioDestino);
        $idsProgramasGestionables = Usuario::idsProgramasPermitidosParaSesion((int) session('idUsuario'));

        DB::transaction(function () use ($datos, $usuarioDestino, $idsProgramasGestionables) {
            $usuario = Usuario::query()->lockForUpdate()->findOrFail($usuarioDestino->idUsuario);
            $idsRecibidos = [];

            foreach ($datos['programas'] as $programa) {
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
                ->whereIn('idProgramaEstudio', $idsProgramasGestionables ?: [0])
                ->whereNotIn('idProgramaEstudio', $idsRecibidos)
                ->delete();
        });

        return response()->json(['men' => 'Programas actualizados con éxito.']);
    }

    private function asegurarPuedeGestionarUsuario(Usuario $usuarioDestino): void
    {
        $usuarioActual = Usuario::with('rol')->find((int) session('idUsuario'));

        if (!$usuarioActual || !$usuarioActual->st_registro || !$usuarioActual->rol || !$usuarioActual->rol->st_registro) {
            abort(403, 'La sesión no es válida.');
        }

        $rolActual = Permisos::normalizarRol((string) $usuarioActual->rol->nombreRol);

        if ($rolActual === 'ADMINISTRADOR') {
            return;
        }

        $rolDestino = Permisos::normalizarRol((string) ($usuarioDestino->rol?->nombreRol ?? ''));

        if ($rolActual !== 'COORDINADOR' || !in_array($rolDestino, ['ASISTENTE', 'CONSULTA'], true)) {
            abort(403, 'No tienes permisos para gestionar este usuario.');
        }
    }
}

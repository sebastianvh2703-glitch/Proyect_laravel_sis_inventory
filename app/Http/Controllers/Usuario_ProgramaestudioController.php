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

        $usuario = Usuario::with('rol')->findOrFail($request->id_usuario);
        $this->asegurarPuedeGestionarUsuario($usuario);
        $usuarioActual = Usuario::with('rol')->find((int) session('idUsuario'));
        $esAdministrador = Permisos::normalizarRol((string) ($usuarioActual?->rol?->nombreRol ?? '')) === 'ADMINISTRADOR';
        $idsProgramas = $esAdministrador
            ? Programa_Estudio::query()->pluck('idProgramaEstudio')->map(fn ($id) => (int) $id)->all()
            : Usuario::idsProgramasPermitidosParaSesion((int) session('idUsuario'));
        $usuario->load(['usuarioProgramaEstudios' => function ($asignaciones) use ($idsProgramas) {
            $asignaciones->whereIn('idProgramaEstudio', $idsProgramas ?: [0])->with('programaEstudio');
        }]);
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

        if (!Permisos::puedeGestionarUsuario($usuarioActual, $usuarioDestino)) {
            abort(403, 'No tienes permisos para gestionar este usuario.');
        }
    }
}

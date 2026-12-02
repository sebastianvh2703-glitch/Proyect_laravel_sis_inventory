<?php

namespace App\Http\Controllers;

use App\Models\Dependencia;
use App\Models\Usuario;
use App\Services\AlcanceOrganizacional;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdministrarAlcanceBienesController extends Controller
{
    private const ACCIONES = [
        'entregar', 'trasladar', 'asignar_responsable', 'prestar', 'extender_prestamo',
        'devolver', 'reactivar', 'cambiar_estado_operativo', 'registrar_incidencia', 'corregir', 'inventariar',
    ];

    public function index(AlcanceOrganizacional $alcance)
    {
        abort_unless($alcance->esAdministrador($alcance->usuarioActual()), 403);
        return view('paginas.MalcanceBienes', ['acciones' => self::ACCIONES]);
    }

    public function usuarios(AlcanceOrganizacional $alcance)
    {
        abort_unless($alcance->esAdministrador($alcance->usuarioActual()), 403);
        $usuarios = Usuario::with(['rol', 'personal'])
            ->where('st_registro', true)->orderBy('nickname')->get()
            ->map(fn ($usuario) => [
                'idUsuario' => $usuario->idUsuario,
                'nickname' => $usuario->nickname,
                'rol' => $usuario->rol?->nombreRol,
                'personal' => trim(($usuario->personal?->nombre ?? '') . ' ' . ($usuario->personal?->apellido ?? '')),
            ]);
        return response()->json(['listar' => $usuarios]);
    }

    public function dependencias(AlcanceOrganizacional $alcance)
    {
        abort_unless($alcance->esAdministrador($alcance->usuarioActual()), 403);
        return response()->json(['listar' => Dependencia::query()->where('st_registro', true)->orderBy('nombre')->get(['idDependencia', 'nombre'])]);
    }

    public function obtener(Request $request, AlcanceOrganizacional $alcance)
    {
        abort_unless($alcance->esAdministrador($alcance->usuarioActual()), 403);
        $usuario = Usuario::query()->findOrFail((int) $request->input('idUsuario'));
        return response()->json([
            'dependencias' => $alcance->idsDependencias($usuario),
            'acciones' => DB::table('usuario_permisos_bienes')->where('idUsuario', $usuario->idUsuario)->where('permitido', true)->pluck('accion')->all(),
            'programas' => $alcance->idsProgramas($usuario),
        ]);
    }

    public function guardar(Request $request, AlcanceOrganizacional $alcance)
    {
        abort_unless($alcance->esAdministrador($alcance->usuarioActual()), 403);
        $datos = $request->validate([
            'idUsuario' => ['required', 'integer', 'exists:usuarios,idUsuario'],
            'dependencias' => ['nullable', 'array'],
            'dependencias.*' => ['integer', 'distinct', 'exists:dependencias,idDependencia'],
            'acciones' => ['nullable', 'array'],
            'acciones.*' => ['string', 'distinct', 'in:' . implode(',', self::ACCIONES)],
        ]);
        $usuario = Usuario::query()->findOrFail((int) $datos['idUsuario']);
        $idsDependencias = array_map('intval', $datos['dependencias'] ?? []);
        $acciones = array_values(array_unique($datos['acciones'] ?? []));
        $actor = (int) session('idUsuario');

        DB::transaction(function () use ($usuario, $idsDependencias, $acciones, $actor) {
            $existentes = DB::table('usuario_dependencias')->where('idUsuario', $usuario->idUsuario)->pluck('idDependencia')->map(fn ($id) => (int) $id)->all();
            foreach (array_unique(array_merge($existentes, $idsDependencias)) as $idDependencia) {
                DB::table('usuario_dependencias')->updateOrInsert(
                    ['idUsuario' => $usuario->idUsuario, 'idDependencia' => $idDependencia],
                    ['acceso' => in_array($idDependencia, $idsDependencias, true), 'idUsuarioCrea' => $actor, 'fechaCrea' => now()]
                );
            }

            foreach (self::ACCIONES as $accion) {
                DB::table('usuario_permisos_bienes')->updateOrInsert(
                    ['idUsuario' => $usuario->idUsuario, 'accion' => $accion],
                    ['permitido' => in_array($accion, $acciones, true), 'idUsuarioModifica' => $actor, 'fechaModifica' => now()]
                );
            }
        });

        return response()->json(['men' => 'Ámbitos y permisos operativos actualizados.']);
    }
}

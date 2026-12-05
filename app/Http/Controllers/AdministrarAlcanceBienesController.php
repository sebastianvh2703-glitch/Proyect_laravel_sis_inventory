<?php

namespace App\Http\Controllers;

use App\Models\Dependencia;
use App\Models\Programa_Estudio;
use App\Models\Usuario;
use App\Services\AlcanceOrganizacional;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdministrarAlcanceBienesController extends Controller
{
    public const ACCIONES = [
        'entregar', 'trasladar', 'asignar_responsable', 'prestar', 'extender_prestamo',
        'devolver', 'reactivar', 'cambiar_estado_operativo', 'registrar_incidencia', 'corregir', 'inventariar',
    ];

    public function index(AlcanceOrganizacional $alcance)
    {
        abort_unless($alcance->esAdministrador($alcance->usuarioActual()), 403);
        // La pantalla suelta se retiró: los permisos se asignan desde Usuarios.
        return redirect()->route('usuario.index');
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
                'cuentaHabilitada' => $usuario->cuentaHabilitada(),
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
        $usuario = Usuario::with(['rol', 'personal'])->findOrFail((int) $request->input('idUsuario'));
        $dependenciasActivas = DB::table('usuario_dependencias as ud')
            ->join('dependencias as d', 'd.idDependencia', '=', 'ud.idDependencia')
            ->where('ud.idUsuario', $usuario->idUsuario)
            ->where('ud.acceso', true)
            ->where('d.st_registro', true)
            ->whereNull('d.deleted_at')
            ->pluck('ud.idDependencia')
            ->map(fn ($id) => (int) $id)->all();
        $dependenciasHistoricas = DB::table('usuario_dependencias as ud')
            ->join('dependencias as d', 'd.idDependencia', '=', 'ud.idDependencia')
            ->where('ud.idUsuario', $usuario->idUsuario)
            ->where(function ($query) {
                $query->where('d.st_registro', false)->orWhereNotNull('d.deleted_at');
            })
            ->orderBy('d.nombre')
            ->get(['d.idDependencia', 'd.nombre', 'd.st_registro', 'd.deleted_at'])
            ->map(fn ($dependencia) => [
                'idDependencia' => (int) $dependencia->idDependencia,
                'nombre' => $dependencia->nombre,
                'estado' => $dependencia->deleted_at !== null ? 'Eliminada lógicamente' : 'Inactiva',
            ])->values();
        $idsProgramas = $alcance->idsProgramas($usuario);
        $idsProgramasAsignados = DB::table('usuario_programaestudios')
            ->where('idUsuario', $usuario->idUsuario)
            ->where('acceso', true)
            ->pluck('idProgramaEstudio')
            ->map(fn ($id) => (int) $id)->all();
        $programasDetalle = Programa_Estudio::withTrashed()
            ->whereIn('idProgramaEstudio', $idsProgramasAsignados ?: [0])
            ->orderBy('nombre')
            ->get(['idProgramaEstudio', 'nombre', 'st_registro', 'deleted_at'])
            ->map(fn ($programa) => [
                'idProgramaEstudio' => (int) $programa->idProgramaEstudio,
                'nombre' => $programa->nombre,
                'estado' => $programa->deleted_at !== null ? 'Eliminado lógicamente' : ($programa->st_registro ? 'Activo' : 'Inactivo'),
            ])->values();

        return response()->json([
            // Solo representa autorizaciones operativas vigentes y visibles.
            // Las relaciones históricas no se presentan como accesos activos.
            'dependencias' => $dependenciasActivas,
            'acciones' => DB::table('usuario_permisos_bienes')->where('idUsuario', $usuario->idUsuario)->where('permitido', true)->pluck('accion')->all(),
            'programas' => $idsProgramas,
            'programasAsignados' => $idsProgramasAsignados,
            'programasDetalle' => $programasDetalle,
            'dependenciasHistoricas' => $dependenciasHistoricas,
            'cuentaHabilitada' => $usuario->cuentaHabilitada(),
            'rol' => $usuario->rol?->nombreRol,
        ]);
    }

    public function guardar(Request $request, AlcanceOrganizacional $alcance)
    {
        abort_unless($alcance->esAdministrador($alcance->usuarioActual()), 403);
        $datos = $request->validate([
            'idUsuario' => ['required', 'integer', 'exists:usuarios,idUsuario'],
            'dependencias' => ['nullable', 'array'],
            'dependencias.*' => [
                'integer',
                'distinct',
                Rule::exists('dependencias', 'idDependencia')
                    ->where('st_registro', true)
                    ->whereNull('deleted_at'),
            ],
            'acciones' => ['nullable', 'array'],
            'acciones.*' => ['string', 'distinct', 'in:' . implode(',', self::ACCIONES)],
        ]);
        $idUsuario = (int) $datos['idUsuario'];
        $idsDependencias = array_values(array_unique(array_map('intval', $datos['dependencias'] ?? [])));
        $acciones = array_values(array_unique($datos['acciones'] ?? []));
        $this->aplicarAmbitos($idUsuario, $idsDependencias, $acciones, (int) session('idUsuario'), (string) $request->ip());

        return response()->json(['men' => 'Ámbitos y permisos operativos actualizados.']);
    }

    /** Guarda dependencias y operaciones. Quien la llame debe haber autorizado al actor. */
    public function aplicarAmbitos(int $idUsuario, array $idsDependencias, array $acciones, int $actor, string $terminal): void
    {
        DB::transaction(function () use ($idUsuario, $idsDependencias, $acciones, $actor, $terminal) {
            $usuario = Usuario::query()->lockForUpdate()->findOrFail($idUsuario);

            // Revalidar dentro de la transacción para que una dependencia
            // desactivada entre la validación HTTP y el guardado no reciba acceso.
            $idsSeleccionadosActivos = Dependencia::query()
                ->whereIn('idDependencia', $idsDependencias ?: [0])
                ->where('st_registro', true)
                ->pluck('idDependencia')
                ->map(fn ($id) => (int) $id)->all();
            if (count($idsSeleccionadosActivos) !== count($idsDependencias)) {
                throw ValidationException::withMessages([
                    'dependencias' => 'Solo se pueden autorizar dependencias activas.',
                ]);
            }

            $relaciones = DB::table('usuario_dependencias')
                ->where('idUsuario', $usuario->idUsuario)
                ->orderBy('idDependencia')
                ->lockForUpdate()
                ->get(['idDependencia', 'acceso']);
            $idsExistentes = $relaciones->map(fn ($relacion) => (int) $relacion->idDependencia)->all();
            $dependenciasRelacionadas = Dependencia::withTrashed()
                ->whereIn('idDependencia', array_values(array_unique(array_merge($idsExistentes, $idsDependencias))) ?: [0])
                ->orderBy('idDependencia')
                ->lockForUpdate()
                ->get(['idDependencia', 'st_registro', 'deleted_at'])
                ->keyBy(fn ($dependencia) => (int) $dependencia->idDependencia);

            foreach ($relaciones as $relacion) {
                $idDependencia = (int) $relacion->idDependencia;
                $dependencia = $dependenciasRelacionadas->get($idDependencia);
                $esActiva = $dependencia && $dependencia->st_registro && !$dependencia->trashed();
                $accesoNuevo = $esActiva && in_array($idDependencia, $idsDependencias, true);

                // Las relaciones históricas se conservan. Una dependencia
                // inactiva/eliminada queda explícitamente sin acceso operativo.
                if ((bool) $relacion->acceso !== $accesoNuevo) {
                    DB::table('usuario_dependencias')
                        ->where('idUsuario', $usuario->idUsuario)
                        ->where('idDependencia', $idDependencia)
                        ->update(['acceso' => $accesoNuevo]);
                }
            }

            foreach ($idsDependencias as $idDependencia) {
                if (in_array($idDependencia, $idsExistentes, true)) {
                    continue;
                }

                DB::table('usuario_dependencias')->insert([
                    'idUsuario' => $usuario->idUsuario,
                    'idDependencia' => $idDependencia,
                    'acceso' => true,
                    'idUsuarioCrea' => $actor,
                    'fechaCrea' => now(),
                    'pcTerminalCrea' => $terminal,
                ]);
            }

            foreach (self::ACCIONES as $accion) {
                DB::table('usuario_permisos_bienes')->updateOrInsert(
                    ['idUsuario' => $usuario->idUsuario, 'accion' => $accion],
                    ['permitido' => in_array($accion, $acciones, true), 'idUsuarioModifica' => $actor, 'fechaModifica' => now()]
                );
            }
        });
    }
}

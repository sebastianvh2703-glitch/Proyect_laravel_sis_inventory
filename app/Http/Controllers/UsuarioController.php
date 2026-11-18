<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Http\Requests\Usuario\StoreUsuarioRequest;
use App\Http\Requests\Usuario\UpdateUsuarioRequest;
use App\Models\Rol;
use App\Models\Usuario;
use App\Models\Usuario_Programaestudio;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UsuarioController extends Controller
{
    public function mostrarVistaAcceso()
    {
        return view('paginas.index');
    }

    public function iniciarSesion(Request $request)
    {
        $request->validate([
            'nickname' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $usuarioBase = DB::table('usuarios')
            ->join('roles', 'usuarios.idRol', 'roles.idRol')
            ->join('personales', 'usuarios.idPersonal', 'personales.idPersonal')
            ->where('usuarios.nickname', $request->nickname)
            ->select('usuarios.*', 'roles.nombreRol', 'roles.st_registro as rolActivo', 'personales.nombre as nombrePersonal', 'personales.st_registro as personalActivo')
            ->first();

        if ($usuarioBase && Hash::check($request->password, $usuarioBase->password)) {
            if (!$usuarioBase->st_registro) {
                return response()->json(['success' => 'Tu usuario está desactivado. Comunícate con el administrador del sistema para solicitar su activación.']);
            }
            if (!$usuarioBase->rolActivo || !$usuarioBase->personalActivo) {
                return response()->json(['success' => 'Tu usuario, rol o personal está inactivo. Comunícate con el administrador del sistema.']);
            }

            $usuario = $usuarioBase;
            $request->session()->regenerate();
            $programasPermitidos = Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);

            session([
                'usuario' => $usuario->nombrePersonal,
                'idRol' => $usuario->idRol,
                'rol' => $usuario->nombreRol,
                'nomRol' => $usuario->nombreRol,
                'nombreRol' => $usuario->nombreRol,
                'idUsuario' => $usuario->idUsuario,
                'id_usuario' => $usuario->idUsuario,
                'idPersonal' => $usuario->idPersonal,
                'programas' => $programasPermitidos,
                'programasPermitidos' => $programasPermitidos,
            ]);

            return response()->json(['success' => 'exito']);
        }

        return response()->json(['success' => 'Usuario no Encontrado']);
    }

    public function listarUsuarios(Request $request)
    {
        $usuarioActual = Usuario::with('rol')->find((int) session('idUsuario'));
        $rolActual = Permisos::normalizarRol((string) ($usuarioActual?->rol?->nombreRol ?? ''));
        $query = Usuario::with(['personal', 'rol']);

        if ($rolActual === 'COORDINADOR' && $usuarioActual->st_registro && $usuarioActual->rol?->st_registro) {
            $idsProgramas = Usuario::idsProgramasPermitidosParaSesion((int) $usuarioActual->idUsuario);
            $idsRolesAsignables = Rol::query()->where('st_registro', true)->get()
                ->filter(fn (Rol $rol) => in_array(Permisos::normalizarRol($rol->nombreRol), ['ASISTENTE', 'CONSULTA'], true))
                ->pluck('idRol')
                ->map(fn ($id) => (int) $id)
                ->all();

            $query->whereIn('idRol', $idsRolesAsignables ?: [0])
                ->whereHas('usuarioProgramaEstudios', function ($asignaciones) use ($idsProgramas) {
                    $asignaciones->where('acceso', true)->whereIn('idProgramaEstudio', $idsProgramas ?: [0]);
                });
        } elseif ($rolActual !== 'ADMINISTRADOR' || !$usuarioActual?->st_registro || !$usuarioActual?->rol?->st_registro) {
            abort(403, 'No tienes permisos para consultar usuarios.');
        }

        $usuarios = $query
            ->orderByRaw('CASE WHEN st_registro = 1 THEN 0 ELSE 1 END')
            ->orderBy('nickname')
            ->get();

        return response()->json(['listar' => $usuarios]);
    }

    public function guardarUsuario(StoreUsuarioRequest $request)
    {
        $permisosCatalogos = $request->validate([
            'permisosCatalogos' => ['sometimes', 'array'],
            'permisosCatalogos.*' => ['string', Rule::in(Permisos::catalogosDisponibles())],
        ])['permisosCatalogos'] ?? [];

        $usuario = DB::transaction(function () use ($request, $permisosCatalogos) {
            $usuario = Usuario::create([
                'nickname' => trim($request->nickname),
                'password' => Hash::make($request->password),
                'idPersonal' => $request->idPersonal,
                'idRol' => $request->idRol,
                'st_registro' => true,
            ]);

            $this->sincronizarProgramas($usuario, $request->input('programas', []));
            $this->sincronizarPermisosCatalogos($usuario, $permisosCatalogos);

            return $usuario;
        });

        return response()->json([
            'men' => 'Usuario registrado con éxito.',
            'usuario' => $usuario,
        ]);
    }

    public function obtenerUsuarioPorId(Request $request)
    {
        $usuarioActual = Usuario::with('rol')->find((int) session('idUsuario'));
        $usuario = Usuario::with('rol')->findOrFail($request->id_usuario);
        abort_unless(Permisos::puedeGestionarUsuario($usuarioActual, $usuario), 403, 'No tienes permisos para consultar este usuario.');

        $idsProgramas = Usuario::idsProgramasPermitidosParaSesion((int) $usuarioActual->idUsuario);
        $usuario->load(['usuarioProgramaEstudios' => function ($asignaciones) use ($idsProgramas) {
            $asignaciones->whereIn('idProgramaEstudio', $idsProgramas ?: [0])->with('programaEstudio');
        }]);

        $permisosGuardados = DB::table('usuario_catalogos')->where('idUsuario', $usuario->idUsuario)->where('puede_editar', true)->pluck('catalogo')->all();
        $tieneConfiguracion = DB::table('usuario_catalogos')->where('idUsuario', $usuario->idUsuario)->exists();
        $usuario->permisosCatalogos = $tieneConfiguracion ? $permisosGuardados : Permisos::catalogosDisponibles();

        return response()->json(['usuario' => $usuario]);
    }

    public function actualizarUsuario(UpdateUsuarioRequest $request)
    {
        $permisosCatalogos = $request->validate([
            'permisosCatalogos' => ['sometimes', 'array'],
            'permisosCatalogos.*' => ['string', Rule::in(Permisos::catalogosDisponibles())],
        ])['permisosCatalogos'] ?? [];

        DB::transaction(function () use ($request, $permisosCatalogos) {
            $usuario = Usuario::findOrFail($request->id);

            $data = [
                'nickname' => trim($request->nickname),
                'idPersonal' => $request->idPersonal,
                'idRol' => $request->idRol,
            ];

            if ($request->filled('password')) {
                $data['password'] = Hash::make($request->password);
            }

            $usuario->update($data);
            $this->sincronizarProgramas($usuario, $request->input('programas', []));
            $this->sincronizarPermisosCatalogos($usuario, $permisosCatalogos);
        });

        return response()->json(['men' => 'Usuario actualizado con éxito.']);
    }

    private function sincronizarPermisosCatalogos(Usuario $usuario, array $permisosSeleccionados): void
    {
        $seleccionados = array_values(array_unique($permisosSeleccionados));
        foreach (Permisos::catalogosDisponibles() as $catalogo) {
            $existe = DB::table('usuario_catalogos')->where('idUsuario', $usuario->idUsuario)->where('catalogo', $catalogo)->exists();
            $auditoria = $existe
                ? [
                    'idUsuarioModifica' => session('idUsuario'),
                    'fechaModifica' => now(),
                    'pcTerminalModifica' => request()->ip(),
                ]
                : [
                    'idUsuarioCrea' => session('idUsuario'),
                    'fechaCrea' => now(),
                    'pcTerminalCrea' => request()->ip(),
                ];

            DB::table('usuario_catalogos')->updateOrInsert(
                ['idUsuario' => $usuario->idUsuario, 'catalogo' => $catalogo],
                array_merge([
                    'puede_editar' => in_array($catalogo, $seleccionados, true),
                ], $auditoria)
            );
        }
    }

    private function sincronizarProgramas(Usuario $usuario, array $idsProgramas): void
    {
        $idsProgramas = array_values(array_unique(array_filter(
            array_map('intval', $idsProgramas),
            fn ($id) => $id > 0
        )));

        $asignacionesExistentes = Usuario_Programaestudio::withTrashed()
            ->where('idUsuario', $usuario->idUsuario)
            ->get()
            ->keyBy('idProgramaEstudio');
        $usuarioActual = Usuario::with('rol')->find((int) session('idUsuario'));
        $esAdministrador = Permisos::normalizarRol((string) ($usuarioActual?->rol?->nombreRol ?? '')) === 'ADMINISTRADOR';
        $idsProgramasGestionables = $esAdministrador
            ? []
            : Usuario::idsProgramasPermitidosParaSesion((int) ($usuarioActual?->idUsuario ?? 0));

        foreach ($asignacionesExistentes as $idPrograma => $asignacion) {
            if (!$esAdministrador && !in_array((int) $idPrograma, $idsProgramasGestionables, true)) {
                continue;
            }

            $asignacion->acceso = in_array((int) $idPrograma, $idsProgramas, true);

            // Mantener el registro de unión y expresar la deselección con acceso = 0.
            // Si existía como borrado lógico, restaurarlo para que el estado de acceso sea explícito.
            if ($asignacion->trashed()) {
                $asignacion->restore();
            }
            $asignacion->save();
        }

        foreach ($idsProgramas as $idPrograma) {
            if ($asignacionesExistentes->has($idPrograma)) {
                continue;
            }

            Usuario_Programaestudio::create([
                'idUsuario' => $usuario->idUsuario,
                'idProgramaEstudio' => $idPrograma,
                'acceso' => true,
            ]);
        }
    }

    public function eliminarUsuario(Request $request)
    {
        $request->validate([
            'id_usuario' => ['required', 'integer', 'exists:usuarios,idUsuario'],
        ]);

        $resultado = DB::transaction(function () use ($request) {
            $idsRolesAdministrador = Rol::query()
                ->get()
                ->filter(fn ($rol) => Permisos::normalizarRol($rol->nombreRol) === 'ADMINISTRADOR')
                ->pluck('idRol')
                ->map(fn ($id) => (int) $id)
                ->all();

            if ($idsRolesAdministrador !== []) {
                Rol::query()
                    ->whereIn('idRol', $idsRolesAdministrador)
                    ->orderBy('idRol')
                    ->lockForUpdate()
                    ->get();
            }

            $usuario = Usuario::with('rol')
                ->lockForUpdate()
                ->findOrFail((int) $request->id_usuario);
            $usuarioActual = Usuario::with('rol')->find((int) session('idUsuario'));

            if (!$usuarioActual || !$usuarioActual->st_registro || !$usuarioActual->rol || !$usuarioActual->rol->st_registro) {
                abort(403, 'La sesión no es válida.');
            }

            $rolActual = Permisos::normalizarRol($usuarioActual->rol->nombreRol);
            $rolObjetivo = Permisos::normalizarRol($usuario->rol?->nombreRol);
            abort_unless($rolActual === 'ADMINISTRADOR', 403, 'Solo el Administrador puede activar o desactivar cuentas.');

            $nuevoEstado = !$usuario->st_registro;

            if (!$nuevoEstado && $rolObjetivo === 'ADMINISTRADOR') {
                $administradoresActivos = Usuario::query()
                    ->whereIn('idRol', $idsRolesAdministrador)
                    ->where('st_registro', true)
                    ->count();

                if ($administradoresActivos <= 1) {
                    return ['puede_cambiar' => false];
                }
            }

            $usuario->update(['st_registro' => $nuevoEstado]);

            return [
                'puede_cambiar' => true,
                'activo' => $nuevoEstado,
            ];
        });

        if (!$resultado['puede_cambiar']) {
            return response()->json([
                'message' => 'No se puede desactivar el último Administrador activo.',
            ], 422);
        }

        return response()->json([
            'men' => $resultado['activo'] ? 'Usuario activado con éxito.' : 'Usuario desactivado con éxito.',
            'activo' => $resultado['activo'],
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Http\Requests\Usuario\StoreUsuarioRequest;
use App\Http\Requests\Usuario\UpdateUsuarioRequest;
use App\Http\Requests\Usuario\ActualizarPerfilContactoRequest;
use App\Models\Rol;
use App\Models\Usuario;
use App\Models\Usuario_Programaestudio;
use App\Services\ProteccionAdministrador;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UsuarioController extends Controller
{
    public function obtenerPerfilContacto()
    {
        $usuario = $this->usuarioPerfilHabilitado();

        return response()->json(['perfil' => [
            'email' => $usuario->personal->email,
            'telefono' => $usuario->personal->telefono,
        ]]);
    }

    public function actualizarPerfilContacto(ActualizarPerfilContactoRequest $request)
    {
        try {
            $perfil = DB::transaction(function () use ($request): array {
                $usuario = $this->usuarioPerfilHabilitado();
                $personal = $usuario->personal;
                $datos = $request->validated();

                if (array_key_exists('email', $datos)) {
                    $personal->email = $datos['email'];
                }

                if (array_key_exists('telefono', $datos)) {
                    $personal->telefono = $datos['telefono'];
                }

                $personal->save();

                return [
                    'email' => $personal->email,
                    'telefono' => $personal->telefono,
                ];
            });
        } catch (QueryException $exception) {
            if (!$this->esColisionUnicaEmail($exception)) {
                throw $exception;
            }

            return response()->json([
                'message' => 'Los datos proporcionados no son válidos.',
                'errors' => ['email' => ['Este correo electrónico ya está registrado.']],
            ], 422);
        }

        return response()->json([
            'men' => 'Datos de contacto actualizados.',
            'perfil' => $perfil,
        ]);
    }

    private function usuarioPerfilHabilitado(): Usuario
    {
        $usuario = Usuario::with(['personal', 'rol'])->find((int) session('idUsuario', 0));

        abort_unless(
            $usuario
                && $usuario->cuentaHabilitada()
                && $usuario->personal
                && !$usuario->personal->trashed(),
            403,
            'La cuenta no está habilitada para editar el perfil.'
        );

        return $usuario;
    }

    private function esColisionUnicaEmail(QueryException $exception): bool
    {
        $sql = $exception->getSql();
        if (!preg_match('/^\s*update\s+(?:"personales"|`personales`|\[personales\]|personales)\s+set\b/i', $sql)
            || !preg_match('/(?:\bset\s+|,\s*)(?:"email"|`email`|\[email\]|email)\s*=\s*\?/i', $sql)) {
            return false;
        }

        $info = $exception->errorInfo ?? [];
        $sqlState = (string) ($info[0] ?? '');
        $driverCode = (int) ($info[1] ?? 0);
        $driverMessage = (string) ($info[2] ?? '');
        $connection = DB::connection($exception->connectionName);

        return match ($connection->getDriverName()) {
            'sqlite' => $sqlState === '23000'
                && $driverCode === 19
                && preg_match('/^UNIQUE constraint failed:\s*(?:main\.)?personales\.email$/i', $driverMessage) === 1,
            'mysql', 'mariadb' => $sqlState === '23000'
                && $driverCode === 1062
                && preg_match('/for key\s+[\'"`](?:personales\.)?personales_email_unique[\'"`]/i', $driverMessage) === 1,
            'pgsql' => $sqlState === '23505'
                && preg_match('/duplicate key value violates unique constraint\s+[\'"`]personales_email_unique[\'"`]/i', $driverMessage) === 1,
            default => false,
        };
    }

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

        $usuario = Usuario::withTrashed()
            ->with([
                'rol' => fn ($query) => $query->withTrashed(),
                'personal' => fn ($query) => $query->withTrashed(),
            ])
            ->where('nickname', $request->nickname)
            ->first();

        if ($usuario && Hash::check($request->password, $usuario->password)) {
            if (!$usuario->st_registro || $usuario->trashed()) {
                return response()->json(['success' => 'Tu usuario está desactivado. Comunícate con el administrador del sistema para solicitar su activación.']);
            }
            if (!$usuario->cuentaHabilitada()) {
                return response()->json(['success' => 'Tu usuario, rol o personal está inactivo. Comunícate con el administrador del sistema.']);
            }

            $request->session()->regenerate();
            $programasPermitidos = Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);

            session([
                'usuario' => $usuario->personal->nombre,
                'idRol' => $usuario->idRol,
                'rol' => $usuario->rol->nombreRol,
                'nomRol' => $usuario->rol->nombreRol,
                'nombreRol' => $usuario->rol->nombreRol,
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
        $query = Usuario::query()
            ->select(['idUsuario', 'nickname', 'idPersonal', 'idRol', 'st_registro'])
            ->with([
                'personal:idPersonal,apellido,nombre',
                'rol:idRol,nombreRol',
            ]);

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
            ->get()
            ->map(fn (Usuario $usuario) => [
                'idUsuario' => $usuario->idUsuario,
                'nickname' => $usuario->nickname,
                'personal' => $usuario->personal?->only(['apellido', 'nombre']),
                'rol' => $usuario->rol?->only(['nombreRol']),
                'st_registro' => $usuario->st_registro,
            ]);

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
            'usuario' => $usuario->only(['idUsuario', 'nickname', 'st_registro']),
        ]);
    }

    public function obtenerUsuarioPorId(Request $request)
    {
        $usuarioActual = Usuario::with('rol')->find((int) session('idUsuario'));
        $usuario = Usuario::with('rol')->findOrFail($request->id_usuario);
        abort_unless(Permisos::puedeGestionarUsuario($usuarioActual, $usuario), 403, 'No tienes permisos para consultar este usuario.');

        $idsProgramas = Usuario::idsProgramasPermitidosParaSesion((int) $usuarioActual->idUsuario);
        $asignaciones = $usuario->usuarioProgramaEstudios()
            ->whereIn('idProgramaEstudio', $idsProgramas ?: [0])
            ->get(['idUsuarioProgramaEstudio', 'idUsuario', 'idProgramaEstudio', 'acceso'])
            ->map(fn (Usuario_Programaestudio $asignacion) => $asignacion->only(['idProgramaEstudio', 'acceso']))
            ->values();

        $permisosGuardados = DB::table('usuario_catalogos')->where('idUsuario', $usuario->idUsuario)->where('puede_editar', true)->pluck('catalogo')->all();
        $tieneConfiguracion = DB::table('usuario_catalogos')->where('idUsuario', $usuario->idUsuario)->exists();
        return response()->json(['usuario' => [
            'idUsuario' => $usuario->idUsuario,
            'nickname' => $usuario->nickname,
            'idPersonal' => $usuario->idPersonal,
            'idRol' => $usuario->idRol,
            'st_registro' => $usuario->st_registro,
            'rol' => $usuario->rol?->only(['idRol', 'nombreRol']),
            'usuario_programa_estudios' => $asignaciones,
            'permisosCatalogos' => $tieneConfiguracion ? $permisosGuardados : Permisos::catalogosDisponibles(),
        ]]);
    }

    public function actualizarUsuario(UpdateUsuarioRequest $request)
    {
        $permisosCatalogos = $request->validate([
            'permisosCatalogos' => ['sometimes', 'array'],
            'permisosCatalogos.*' => ['string', Rule::in(Permisos::catalogosDisponibles())],
        ])['permisosCatalogos'] ?? [];

        $puedeActualizar = DB::transaction(function () use ($request, $permisosCatalogos) {
            $proteccionAdministrador = app(ProteccionAdministrador::class);
            $administradoresFuncionales = $proteccionAdministrador->bloquearYObtenerAdministradoresFuncionales();
            $usuario = Usuario::query()->lockForUpdate()->findOrFail($request->id);
            $usuarioActual = Usuario::with('rol')->find((int) session('idUsuario'));
            abort_unless(
                Permisos::puedeGestionarUsuario($usuarioActual, $usuario),
                403,
                'No tienes permisos para actualizar este usuario.'
            );
            $rolSolicitado = Rol::findOrFail($request->idRol);

            $esAdministradorFuncional = $administradoresFuncionales->contains(
                fn (Usuario $administrador) => (int) $administrador->idUsuario === (int) $usuario->idUsuario
            );
            $dejaDeSerAdministrador = Permisos::normalizarRol($rolSolicitado->nombreRol) !== 'ADMINISTRADOR';

            if ($esAdministradorFuncional && $dejaDeSerAdministrador
                && $proteccionAdministrador->dejaSinAdministradorFuncional(
                    $administradoresFuncionales,
                    [(int) $usuario->idUsuario]
                )) {
                return false;
            }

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

            return true;
        });

        if (!$puedeActualizar) {
            return response()->json([
                'message' => ProteccionAdministrador::MENSAJE_SIN_ADMINISTRADOR_FUNCIONAL,
                'errors' => ['administrador' => [ProteccionAdministrador::MENSAJE_SIN_ADMINISTRADOR_FUNCIONAL]],
            ], 422);
        }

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
            $proteccionAdministrador = app(ProteccionAdministrador::class);
            $administradoresFuncionales = $proteccionAdministrador->bloquearYObtenerAdministradoresFuncionales();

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

            $esAdministradorFuncional = $administradoresFuncionales->contains(
                fn (Usuario $administrador) => (int) $administrador->idUsuario === (int) $usuario->idUsuario
            );

            if (!$nuevoEstado && $rolObjetivo === 'ADMINISTRADOR' && $esAdministradorFuncional) {
                if ($proteccionAdministrador->dejaSinAdministradorFuncional(
                    $administradoresFuncionales,
                    [(int) $usuario->idUsuario]
                )) {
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
                'message' => ProteccionAdministrador::MENSAJE_ULTIMO_ADMINISTRADOR_ACTIVO,
                'errors' => ['administrador' => [ProteccionAdministrador::MENSAJE_ULTIMO_ADMINISTRADOR_ACTIVO]],
            ], 422);
        }

        return response()->json([
            'men' => $resultado['activo'] ? 'Usuario activado con éxito.' : 'Usuario desactivado con éxito.',
            'activo' => $resultado['activo'],
        ]);
    }
}

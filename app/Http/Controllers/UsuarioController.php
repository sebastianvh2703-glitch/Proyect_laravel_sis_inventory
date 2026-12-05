<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Mail\CredencialesUsuario;
use App\Models\Programa_Estudio;
use App\Services\AlcanceOrganizacional;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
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

    public function mostrarCambioPassword()
    {
        return view('paginas.cambiarPassword', [
            'obligatorio' => (bool) Usuario::find((int) session('idUsuario'))?->debe_cambiar_password,
        ]);
    }

    public function cambiarPassword(Request $request)
    {
        $request->validate([
            'actual' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed', 'different:actual'],
        ], [
            'actual.required' => 'Escriba su contraseña actual.',
            'password.required' => 'Escriba la contraseña nueva.',
            'password.min' => 'La contraseña nueva debe tener al menos 8 caracteres.',
            'password.confirmed' => 'La confirmación no coincide.',
            'password.different' => 'La contraseña nueva debe ser distinta de la actual.',
        ]);

        $usuario = Usuario::findOrFail((int) session('idUsuario'));
        if (!Hash::check($request->actual, $usuario->password)) {
            return back()->withErrors(['actual' => 'La contraseña actual no es correcta.']);
        }

        $usuario->update(['password' => Hash::make($request->password), 'debe_cambiar_password' => false]);
        $request->session()->regenerate();

        return redirect('/home');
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
            ->get();

        $ids = $usuarios->pluck('idUsuario');
        $conAcceso = DB::table('usuario_programaestudios')->whereIn('idUsuario', $ids)->where('acceso', true)->pluck('idUsuario')
            ->merge(DB::table('usuario_dependencias')->whereIn('idUsuario', $ids)->where('acceso', true)->pluck('idUsuario'))
            ->map(fn ($id) => (int) $id)->flip();

        $usuarios = $usuarios
            ->map(fn (Usuario $usuario) => [
                'idUsuario' => $usuario->idUsuario,
                'nickname' => $usuario->nickname,
                'personal' => $usuario->personal?->only(['apellido', 'nombre']),
                'rol' => $usuario->rol?->only(['nombreRol']),
                'st_registro' => $usuario->st_registro,
                'sinAccesos' => Permisos::normalizarRol((string) $usuario->rol?->nombreRol) !== 'ADMINISTRADOR'
                    && !$conAcceso->has((int) $usuario->idUsuario),
            ]);

        return response()->json(['listar' => $usuarios]);
    }

    public function guardarUsuario(StoreUsuarioRequest $request)
    {
        $permisosCatalogos = $request->validate([
            'permisosCatalogos' => ['sometimes', 'array'],
            'permisosCatalogos.*' => ['string', Rule::in(Permisos::catalogosDisponibles())],
        ])['permisosCatalogos'] ?? null;
        $enviar = $request->boolean('enviarCredenciales');

        $usuario = DB::transaction(function () use ($request, $permisosCatalogos, $enviar) {
            $usuario = Usuario::create([
                'nickname' => trim($request->nickname),
                'password' => Hash::make($request->password),
                'idPersonal' => $request->idPersonal,
                'idRol' => $request->idRol,
                'st_registro' => true,
                'debe_cambiar_password' => $enviar,
            ]);

            $this->sincronizarProgramas($usuario, $request->input('programas', []));
            $this->sincronizarPermisosCatalogos($usuario, $permisosCatalogos ?? $this->catalogosIniciales((int) $request->idRol));

            return $usuario;
        });

        return response()->json([
            'men' => 'Usuario registrado con éxito.',
            'usuario' => $usuario->only(['idUsuario', 'nickname', 'st_registro']),
            // El envío ocurre después de guardar: un fallo de correo no deshace la cuenta.
            'correo' => $enviar ? $this->enviarCredenciales($usuario, (string) $request->password) : null,
        ]);
    }

    /** Mínimo privilegio: solo el Administrador nace con todos los catálogos. */
    private function catalogosIniciales(int $idRol): array
    {
        return Permisos::normalizarRol((string) Rol::find($idRol)?->nombreRol) === 'ADMINISTRADOR'
            ? Permisos::catalogosDisponibles()
            : [];
    }

    private function enviarCredenciales(Usuario $usuario, string $password): array
    {
        $personal = $usuario->personal()->first();
        $correo = (string) $personal?->email;

        if ($correo === '') {
            return ['estado' => 'sin_correo'];
        }

        // Con el transporte "log" la contraseña quedaría escrita en un archivo: no se envía.
        if (config('mail.default') === 'log') {
            return ['estado' => 'no_configurado', 'destino' => $correo];
        }

        try {
            Mail::to($correo)->send(new CredencialesUsuario(
                trim($personal->nombre . ' ' . $personal->apellido),
                $usuario->nickname,
                $password
            ));
        } catch (\Throwable $error) {
            Log::warning('No se pudo enviar el correo de credenciales.', ['idUsuario' => $usuario->idUsuario, 'tipo' => get_class($error)]);

            return ['estado' => 'fallido', 'destino' => $correo];
        }

        return ['estado' => 'enviado', 'destino' => $correo];
    }

    public function obtenerAccesos(Request $request, AlcanceOrganizacional $alcance)
    {
        $request->validate(['idUsuario' => ['required', 'integer', 'exists:usuarios,idUsuario']]);
        [$actor, $destino, $esAdmin] = $this->autorizarAccesos((int) $request->idUsuario);

        $disponibles = Usuario::idsProgramasPermitidosParaSesion((int) $actor->idUsuario);
        $programas = Programa_Estudio::query()
            ->where('st_registro', true)
            ->whereIn('idProgramaEstudio', $disponibles ?: [0])
            ->orderBy('nombre')
            ->get(['idProgramaEstudio', 'nombre']);
        $catalogos = DB::table('usuario_catalogos')->where('idUsuario', $destino->idUsuario)->get(['catalogo', 'puede_editar']);

        $respuesta = [
            'rol' => $destino->rol?->nombreRol,
            'puedeAvanzado' => $esAdmin,
            'cuentaHabilitada' => $destino->cuentaHabilitada(),
            'programas' => $programas,
            'programasAsignados' => $destino->usuarioProgramaEstudios()->where('acceso', true)
                ->whereIn('idProgramaEstudio', $programas->pluck('idProgramaEstudio')->all() ?: [0])
                ->pluck('idProgramaEstudio')->map(fn ($id) => (int) $id)->values(),
            // Sin configuración previa se conserva el acceso histórico a todos.
            'catalogos' => $catalogos->isEmpty()
                ? Permisos::catalogosDisponibles()
                : $catalogos->where('puede_editar', true)->pluck('catalogo')->values(),
            'dependenciasDisponibles' => [],
            'dependencias' => [],
            'dependenciasHistoricas' => [],
            'acciones' => [],
        ];

        if ($esAdmin) {
            $ambitos = app(AdministrarAlcanceBienesController::class);
            $actuales = $ambitos->obtener($request, $alcance)->getData(true);
            $respuesta['dependenciasDisponibles'] = $ambitos->dependencias($alcance)->getData(true)['listar'];
            foreach (['dependencias', 'dependenciasHistoricas', 'acciones'] as $clave) {
                $respuesta[$clave] = $actuales[$clave];
            }
        }

        return response()->json($respuesta);
    }

    public function guardarAccesos(Request $request)
    {
        $request->validate(['idUsuario' => ['required', 'integer', 'exists:usuarios,idUsuario']]);
        [$actor, $destino, $esAdmin] = $this->autorizarAccesos((int) $request->idUsuario);
        $rolDestino = Permisos::normalizarRol((string) $destino->rol?->nombreRol);
        abort_if($rolDestino === 'ADMINISTRADOR', 422, 'El Administrador ya tiene acceso completo.');
        abort_if(!$esAdmin && ($request->has('dependencias') || $request->has('acciones') || $request->has('catalogos')), 403,
            'Solo el Administrador puede asignar dependencias, catálogos y operaciones.');

        $datos = $request->validate([
            'programas' => ['present', 'array'],
            'programas.*' => ['integer', 'distinct', 'exists:programa_estudios,idProgramaEstudio,st_registro,1',
                Rule::in(Usuario::idsProgramasPermitidosParaSesion((int) $actor->idUsuario))],
            'catalogos' => ['sometimes', 'array'],
            'catalogos.*' => ['string', Rule::in(Permisos::catalogosDisponibles())],
            'dependencias' => ['sometimes', 'array'],
            'dependencias.*' => ['integer', 'distinct', Rule::exists('dependencias', 'idDependencia')->where('st_registro', true)->whereNull('deleted_at')],
            'acciones' => ['sometimes', 'array'],
            'acciones.*' => ['string', 'distinct', Rule::in(AdministrarAlcanceBienesController::ACCIONES)],
        ], [
            'programas.*.in' => 'No tiene permiso para asignar uno de los programas seleccionados.',
        ]);

        $programas = $datos['programas'];
        $dependencias = $datos['dependencias'] ?? [];
        if ($programas === [] && $dependencias === []) {
            throw ValidationException::withMessages([
                'programas' => $esAdmin
                    ? 'Asigne al menos un programa o una dependencia para que la cuenta pueda trabajar.'
                    : 'Asigne al menos un programa.',
            ]);
        }

        DB::transaction(function () use ($request, $destino, $esAdmin, $rolDestino, $programas, $datos, $dependencias) {
            $usuario = Usuario::query()->lockForUpdate()->findOrFail($destino->idUsuario);
            $this->sincronizarProgramas($usuario, $programas);

            if (!$esAdmin) return;

            // Los catálogos solo tienen efecto en el Coordinador; "rol" es exclusivo del Administrador.
            $this->sincronizarPermisosCatalogos($usuario, $rolDestino === 'COORDINADOR'
                ? array_values(array_diff($datos['catalogos'] ?? [], ['rol']))
                : []);
            app(AdministrarAlcanceBienesController::class)->aplicarAmbitos(
                (int) $usuario->idUsuario,
                array_map('intval', $dependencias),
                $rolDestino === 'CONSULTA' ? [] : ($datos['acciones'] ?? []),
                (int) session('idUsuario'),
                (string) $request->ip()
            );
        });

        return response()->json(['men' => 'Accesos actualizados con éxito.']);
    }

    private function autorizarAccesos(int $idDestino): array
    {
        $actor = Usuario::with('rol')->find((int) session('idUsuario'));
        $destino = Usuario::with(['rol', 'personal'])->findOrFail($idDestino);
        abort_unless(Permisos::puedeGestionarUsuario($actor, $destino), 403, 'No tienes permisos para gestionar este usuario.');

        return [$actor, $destino, Permisos::normalizarRol((string) $actor->rol->nombreRol) === 'ADMINISTRADOR'];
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
        ])['permisosCatalogos'] ?? null;
        $enviar = $request->boolean('enviarCredenciales');

        $puedeActualizar = DB::transaction(function () use ($request, $permisosCatalogos, $enviar) {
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
                $data['debe_cambiar_password'] = $enviar;
            }

            $cambiaRol = (int) $usuario->idRol !== (int) $request->idRol;
            $usuario->update($data);

            // Editar datos no toca los accesos, salvo que se envíen o cambie el rol.
            if ($request->has('programas')) {
                $this->sincronizarProgramas($usuario, $request->input('programas', []));
            }
            if ($permisosCatalogos !== null || $cambiaRol) {
                $this->sincronizarPermisosCatalogos($usuario, $permisosCatalogos ?? $this->catalogosIniciales((int) $request->idRol));
            }

            return true;
        });

        if (!$puedeActualizar) {
            return response()->json([
                'message' => ProteccionAdministrador::MENSAJE_SIN_ADMINISTRADOR_FUNCIONAL,
                'errors' => ['administrador' => [ProteccionAdministrador::MENSAJE_SIN_ADMINISTRADOR_FUNCIONAL]],
            ], 422);
        }

        return response()->json([
            'men' => 'Usuario actualizado con éxito.',
            'correo' => $enviar ? $this->enviarCredenciales(Usuario::findOrFail($request->id), (string) $request->password) : null,
        ]);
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

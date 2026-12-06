<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Mail\CredencialesUsuario;
use App\Models\Programa_Estudio;
use App\Models\Dependencia;
use App\Models\NotificacionEntrega;
use App\Models\SolicitudBien;
use App\Models\SolicitudClave;
use App\Services\GestionUsuarios;
use App\Services\NotificacionService;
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

        abort_unless(in_array($rolActual, ['ADMINISTRADOR', 'COORDINADOR'], true) && $usuarioActual->cuentaHabilitada(),
            403, 'No tienes permisos para consultar usuarios.');
        $gestion = app(GestionUsuarios::class);

        $usuarios = $query
            ->with(['personal', 'rol'])
            ->orderByRaw('CASE WHEN st_registro = 1 THEN 0 ELSE 1 END')
            ->orderBy('nickname')
            ->get()
            // El Coordinador ve su propia cuenta y a quienes alcanza.
            ->filter(fn (Usuario $usuario) => $rolActual === 'ADMINISTRADOR'
                || (int) $usuario->idUsuario === (int) $usuarioActual->idUsuario
                || $gestion->alcanza($usuarioActual, $usuario))
            ->values();

        $administradores = $usuarios->filter(fn (Usuario $u) => $gestion->rol($u) === 'ADMINISTRADOR' && $u->cuentaHabilitada());
        $pendientes = SolicitudClave::query()->where('estado', 'PENDIENTE')
            ->whereIn('idUsuario', $usuarios->pluck('idUsuario'))->pluck('idUsuario')->map(fn ($id) => (int) $id)->flip();

        $filas = $usuarios->map(function (Usuario $usuario) use ($gestion, $usuarioActual, $administradores, $pendientes) {
            $ambito = $gestion->ambito((int) $usuario->idUsuario);
            $permisos = $gestion->permisosDeFila($usuarioActual, $usuario,
                $administradores->count() === 1 && $administradores->first()->idUsuario === $usuario->idUsuario);

            return [
                'idUsuario' => $usuario->idUsuario,
                'nickname' => $usuario->nickname,
                'personal' => $usuario->personal?->only(['apellido', 'nombre']),
                'rol' => $usuario->rol?->only(['nombreRol']),
                'st_registro' => $usuario->st_registro,
                'sinAccesos' => $gestion->rol($usuario) !== 'ADMINISTRADOR'
                    && $ambito['programas'] === [] && $ambito['dependencias'] === [],
                // Activa en usuarios pero sin poder entrar porque su personal o rol no lo está.
                'bloqueo' => $usuario->st_registro && !$usuario->cuentaHabilitada() ? 'Personal o rol inactivo' : '',
                'pidioClave' => $permisos['motivoEditar'] === '' && $pendientes->has((int) $usuario->idUsuario),
                'permisos' => $permisos,
            ];
        });

        return response()->json(['listar' => $filas, 'cupo' => $gestion->cupo($usuarioActual)]);
    }

    public function guardarUsuario(StoreUsuarioRequest $request)
    {
        $permisosCatalogos = $request->validate([
            'permisosCatalogos' => ['sometimes', 'array'],
            'permisosCatalogos.*' => ['string', Rule::in(Permisos::catalogosDisponibles())],
        ])['permisosCatalogos'] ?? null;
        $enviar = $request->boolean('enviarCredenciales');

        $usuario = DB::transaction(function () use ($request, $permisosCatalogos, $enviar) {
            $gestion = app(GestionUsuarios::class);
            // Bloquear al creador evita superar el cupo con dos envíos simultáneos.
            $actor = Usuario::with('rol')->lockForUpdate()->find((int) session('idUsuario'));
            $cupo = $actor ? $gestion->cupo($actor) : null;
            if ($cupo && $cupo['restantes'] === 0) {
                throw ValidationException::withMessages([
                    'limite' => "Alcanzó su límite de {$cupo['limite']} cuentas este mes. Pida al Administrador que lo amplíe.",
                ]);
            }

            $usuario = Usuario::create([
                'nickname' => trim($request->nickname),
                'password' => Hash::make($request->password),
                'idPersonal' => $request->idPersonal,
                'idRol' => $request->idRol,
                'st_registro' => true,
                'debe_cambiar_password' => $enviar,
            ]);

            $this->sincronizarProgramas($usuario, $request->input('programas', []));
            if ($request->filled('dependencias')) {
                app(AdministrarAlcanceBienesController::class)->aplicarAmbitos((int) $usuario->idUsuario,
                    array_map('intval', $request->input('dependencias')), [], (int) session('idUsuario'), (string) $request->ip());
            }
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

    public function obtenerAccesos(Request $request, AlcanceOrganizacional $alcance, GestionUsuarios $gestion)
    {
        $request->validate(['idUsuario' => ['required', 'integer', 'exists:usuarios,idUsuario']]);
        [$actor, $destino, $esAdmin, $esPropio] = $this->autorizarAccesos((int) $request->idUsuario);

        $propio = $gestion->ambito((int) $actor->idUsuario);
        $suyo = $gestion->ambito((int) $destino->idUsuario);
        $compartida = !$esPropio && $gestion->esCompartida($actor, $destino);

        $programas = Programa_Estudio::query()->where('st_registro', true)
            ->when(!$esAdmin, fn ($q) => $q->whereIn('idProgramaEstudio', $propio['programas'] ?: [0]))
            ->orderBy('nombre')->get(['idProgramaEstudio', 'nombre']);
        $dependencias = Dependencia::query()->where('st_registro', true)
            ->when(!$esAdmin, fn ($q) => $q->whereIn('idDependencia', $propio['dependencias'] ?: [0]))
            ->orderBy('nombre')->get(['idDependencia', 'nombre']);
        $catalogos = DB::table('usuario_catalogos')->where('idUsuario', $destino->idUsuario)->get(['catalogo', 'puede_editar']);

        return response()->json([
            'rol' => $destino->rol?->nombreRol,
            'puedeAvanzado' => $esAdmin,
            'soloLectura' => $esPropio && !$esAdmin,
            'compartida' => $compartida,
            // Qué operaciones puede marcar quien mira.
            'operacionesDelegables' => $esAdmin
                ? AdministrarAlcanceBienesController::ACCIONES
                : ($compartida || $esPropio ? [] : $gestion->operaciones((int) $actor->idUsuario)),
            'cuentaHabilitada' => $destino->cuentaHabilitada(),
            'programas' => $programas,
            'programasAsignados' => array_values(array_intersect($suyo['programas'], $programas->pluck('idProgramaEstudio')->all())),
            'dependenciasDisponibles' => $dependencias,
            'dependencias' => array_values(array_intersect($suyo['dependencias'], $dependencias->pluck('idDependencia')->all())),
            'dependenciasHistoricas' => $esAdmin
                ? app(AdministrarAlcanceBienesController::class)->obtener($request, $alcance)->getData(true)['dependenciasHistoricas']
                : [],
            'acciones' => $gestion->operaciones((int) $destino->idUsuario),
            // Sin configuración previa se conserva el acceso histórico a todos.
            'catalogos' => $catalogos->isEmpty()
                ? Permisos::catalogosDisponibles()
                : $catalogos->where('puede_editar', true)->pluck('catalogo')->values(),
            'limite' => $esAdmin && $gestion->rol($destino) === 'COORDINADOR' ? $gestion->cupo($destino) : null,
        ]);
    }

    public function guardarAccesos(Request $request, GestionUsuarios $gestion)
    {
        $request->validate(['idUsuario' => ['required', 'integer', 'exists:usuarios,idUsuario']]);
        [$actor, $destino, $esAdmin, $esPropio] = $this->autorizarAccesos((int) $request->idUsuario);
        $rolDestino = $gestion->rol($destino);
        abort_if($rolDestino === 'ADMINISTRADOR', 422, 'El Administrador ya tiene acceso completo.');
        abort_if($esPropio && !$esAdmin, 403, 'Sus propios accesos los define el Administrador.');
        abort_if(!$esAdmin && ($request->has('catalogos') || $request->has('limiteAltas')), 403,
            'Solo el Administrador puede asignar catálogos y límites.');

        $propio = $gestion->ambito((int) $actor->idUsuario);
        $suyo = $gestion->ambito((int) $destino->idUsuario);
        $delegables = $esAdmin
            ? AdministrarAlcanceBienesController::ACCIONES
            : ($gestion->esCompartida($actor, $destino) ? [] : $gestion->operaciones((int) $actor->idUsuario));
        abort_if(!$esAdmin && $delegables === [] && $request->has('acciones') && $request->input('acciones') !== [], 403,
            'No puede cambiar las operaciones de esta cuenta.');

        $datos = $request->validate([
            'programas' => ['present', 'array'],
            'programas.*' => ['integer', 'distinct', 'exists:programa_estudios,idProgramaEstudio,st_registro,1',
                Rule::in(Usuario::idsProgramasPermitidosParaSesion((int) $actor->idUsuario))],
            'catalogos' => ['sometimes', 'array'],
            'catalogos.*' => ['string', Rule::in(Permisos::catalogosDisponibles())],
            'dependencias' => ['sometimes', 'array'],
            'dependencias.*' => array_merge(
                ['integer', 'distinct', Rule::exists('dependencias', 'idDependencia')->where('st_registro', true)->whereNull('deleted_at')],
                $esAdmin ? [] : [Rule::in($propio['dependencias'])]
            ),
            'acciones' => ['sometimes', 'array'],
            'acciones.*' => ['string', 'distinct', Rule::in($delegables)],
            'limiteAltas' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100'],
        ], [
            'programas.*.in' => 'No tiene permiso para asignar uno de los programas seleccionados.',
            'dependencias.*.in' => 'No tiene permiso para asignar una de las dependencias seleccionadas.',
            'acciones.*.in' => 'No puede conceder una operación que usted no tiene.',
        ]);

        $programas = array_map('intval', $datos['programas']);
        $dependencias = array_key_exists('dependencias', $datos)
            ? array_map('intval', $datos['dependencias'])
            : ($esAdmin ? [] : array_values(array_intersect($suyo['dependencias'], $propio['dependencias'])));
        if ($programas === [] && $dependencias === []) {
            throw ValidationException::withMessages([
                'programas' => 'Asigne al menos un programa o una dependencia para que la cuenta pueda trabajar.',
            ]);
        }

        $acciones = $datos['acciones'] ?? null;
        if (!$esAdmin) {
            // Lo que está fuera del alcance del Coordinador se conserva tal cual.
            $dependencias = array_merge($dependencias, Dependencia::query()->where('st_registro', true)
                ->whereIn('idDependencia', array_diff($suyo['dependencias'], $propio['dependencias']) ?: [0])
                ->pluck('idDependencia')->map(fn ($id) => (int) $id)->all());
            $actuales = $gestion->operaciones((int) $destino->idUsuario);
            $acciones = array_values(array_unique(array_merge(
                array_diff($actuales, $delegables),
                $acciones ?? array_intersect($actuales, $delegables)
            )));
        }

        DB::transaction(function () use ($request, $destino, $esAdmin, $rolDestino, $programas, $datos, $dependencias, $acciones) {
            $usuario = Usuario::query()->lockForUpdate()->findOrFail($destino->idUsuario);
            $this->sincronizarProgramas($usuario, $programas);
            app(AdministrarAlcanceBienesController::class)->aplicarAmbitos(
                (int) $usuario->idUsuario,
                array_values(array_unique($dependencias)),
                $rolDestino === 'CONSULTA' ? [] : array_values($acciones ?? []),
                (int) session('idUsuario'),
                (string) $request->ip()
            );

            if (!$esAdmin) return;

            // Los catálogos solo tienen efecto en el Coordinador; "rol" es exclusivo del Administrador.
            $this->sincronizarPermisosCatalogos($usuario, $rolDestino === 'COORDINADOR'
                ? array_values(array_diff($datos['catalogos'] ?? [], ['rol']))
                : []);
            if ($rolDestino === 'COORDINADOR' && array_key_exists('limiteAltas', $datos)) {
                $usuario->update(['limite_altas_mensual' => $datos['limiteAltas']]);
            }
        });

        return response()->json(['men' => 'Accesos actualizados con éxito.']);
    }

    /** Ámbitos que un Coordinador puede dar a una cuenta nueva, y su cupo. */
    public function ambitosPropios(GestionUsuarios $gestion)
    {
        $actor = Usuario::with('rol')->findOrFail((int) session('idUsuario'));
        $propio = $gestion->ambito((int) $actor->idUsuario);

        return response()->json([
            'programas' => Programa_Estudio::query()->where('st_registro', true)
                ->whereIn('idProgramaEstudio', $propio['programas'] ?: [0])->orderBy('nombre')->get(['idProgramaEstudio', 'nombre']),
            'dependencias' => Dependencia::query()->where('st_registro', true)
                ->whereIn('idDependencia', $propio['dependencias'] ?: [0])->orderBy('nombre')->get(['idDependencia', 'nombre']),
            'cupo' => $gestion->cupo($actor),
        ]);
    }

    /** Pedido público desde la pantalla de acceso. La respuesta nunca revela si la cuenta existe. */
    public function olvideContrasena(Request $request, GestionUsuarios $gestion, NotificacionService $notificaciones)
    {
        $datos = $request->validate(['nickname' => ['required', 'string', 'max:20']], [
            'nickname.required' => 'Escriba su usuario.',
        ]);
        $usuario = Usuario::with(['rol', 'personal'])->where('nickname', trim($datos['nickname']))->first();

        if ($usuario && $usuario->cuentaHabilitada()) {
            DB::transaction(function () use ($request, $usuario, $gestion, $notificaciones) {
                Usuario::query()->lockForUpdate()->find($usuario->idUsuario);
                if (SolicitudClave::where('idUsuario', $usuario->idUsuario)->where('estado', 'PENDIENTE')->exists()) return;

                $solicitud = SolicitudClave::create(['idUsuario' => $usuario->idUsuario, 'estado' => 'PENDIENTE', 'ip' => $request->ip()]);
                $notificaciones->publicar([
                    'tipo' => 'clave_solicitada',
                    'claveUnica' => 'clave.solicitada:' . $solicitud->idSolicitudClave . ':' . now()->format('YmdHis'),
                    'titulo' => 'Piden restablecer una contraseña',
                    'descripcion' => trim($usuario->personal->nombre . ' ' . $usuario->personal->apellido) . " ({$usuario->nickname}) no puede ingresar. Confirme su identidad antes de restablecerla.",
                    'tipoObjetivo' => 'usuario',
                    'idObjetivo' => (int) $usuario->idUsuario,
                ], $gestion->responsablesDe($usuario));
            });
        }

        return response()->json([
            'men' => 'Si el usuario existe y está activo, avisamos a su responsable. Él le entregará una contraseña temporal.',
        ]);
    }

    public function restablecerContrasena(Request $request, GestionUsuarios $gestion)
    {
        $datos = $request->validate([
            'idUsuario' => ['required', 'integer', 'exists:usuarios,idUsuario'],
            'descartar' => ['sometimes', 'boolean'],
            'password' => ['required_unless:descartar,1', 'nullable', 'string', 'min:8', 'max:255'],
            'enviarCredenciales' => ['sometimes', 'boolean'],
        ], ['password.min' => 'La contraseña temporal debe tener al menos 8 caracteres.']);
        $actor = Usuario::with('rol')->find((int) session('idUsuario'));
        $destino = Usuario::with(['rol', 'personal'])->findOrFail($datos['idUsuario']);
        abort_unless((int) $actor->idUsuario !== (int) $destino->idUsuario && $gestion->puedeEditar($actor, $destino), 403,
            'No puede restablecer la contraseña de esta cuenta.');
        abort_unless(SolicitudClave::where('idUsuario', $destino->idUsuario)->where('estado', 'PENDIENTE')->exists(), 409,
            'Este pedido ya fue atendido.');

        if ($request->boolean('descartar')) {
            $this->cerrarSolicitudesClave((int) $destino->idUsuario, 'DESCARTADA');

            return response()->json(['men' => 'Pedido descartado.', 'correo' => null]);
        }

        DB::transaction(function () use ($destino, $datos) {
            // Siempre es temporal: se exige cambiarla al ingresar.
            $destino->update(['password' => Hash::make($datos['password']), 'debe_cambiar_password' => true]);
            $this->cerrarSolicitudesClave((int) $destino->idUsuario, 'ATENDIDA');
        });

        return response()->json([
            'men' => 'Contraseña restablecida.',
            'correo' => $request->boolean('enviarCredenciales') ? $this->enviarCredenciales($destino, $datos['password']) : null,
        ]);
    }

    private function cerrarSolicitudesClave(int $idUsuario, string $estado): void
    {
        SolicitudClave::where('idUsuario', $idUsuario)->where('estado', 'PENDIENTE')
            ->update(['estado' => $estado, 'idAtendio' => session('idUsuario'), 'fechaAtencion' => now()]);
        // Los demás responsables dejan de verlo como pendiente.
        NotificacionEntrega::query()->whereNull('leidaEn')
            ->whereHas('evento', fn ($q) => $q->where('tipo', 'clave_solicitada')->where('idObjetivo', $idUsuario))
            ->update(['leidaEn' => now()]);
    }

    private function autorizarAccesos(int $idDestino): array
    {
        $actor = Usuario::with('rol')->find((int) session('idUsuario'));
        $destino = Usuario::with(['rol', 'personal'])->findOrFail($idDestino);
        $esPropio = $actor && (int) $actor->idUsuario === (int) $destino->idUsuario;
        // A sí mismo solo puede consultarse; guardar se rechaza aparte.
        abort_unless($esPropio || Permisos::puedeGestionarUsuario($actor, $destino), 403, 'No tienes permisos para gestionar este usuario.');

        return [$actor, $destino, Permisos::normalizarRol((string) $actor->rol->nombreRol) === 'ADMINISTRADOR', $esPropio];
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

            if ((int) $usuario->idUsuario === (int) session('idUsuario') && (int) $usuario->idRol !== (int) $request->idRol) {
                throw ValidationException::withMessages(['idRol' => 'No puede cambiar su propio rol. Pídalo a otro Administrador.']);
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
            if (isset($data['password']) && (int) $usuario->idUsuario !== (int) session('idUsuario')) {
                $this->cerrarSolicitudesClave((int) $usuario->idUsuario, 'ATENDIDA');
            }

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
            $gestion = app(GestionUsuarios::class);
            abort_unless($rolActual === 'ADMINISTRADOR' || $gestion->puedeCambiarEstado($usuarioActual, $usuario), 403,
                'No puede activar ni desactivar esta cuenta.');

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

            // Después de proteger al último administrador: nadie se desactiva a sí mismo.
            abort_if((int) $usuario->idUsuario === (int) $usuarioActual->idUsuario, 403, 'No puede desactivar su propia cuenta.');

            $usuario->update(['st_registro' => $nuevoEstado]);

            if (!$nuevoEstado) {
                // Sus pedidos pendientes ya no deben llegar a nadie.
                SolicitudBien::query()->where('idSolicitante', $usuario->idUsuario)->where('estado', 'PENDIENTE')
                    ->update(['estado' => 'CANCELADA', 'idResolutor' => $usuarioActual->idUsuario,
                        'respuesta' => 'Cuenta desactivada.', 'fechaResolucion' => now()]);
                $this->cerrarSolicitudesClave((int) $usuario->idUsuario, 'DESCARTADA');
            }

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

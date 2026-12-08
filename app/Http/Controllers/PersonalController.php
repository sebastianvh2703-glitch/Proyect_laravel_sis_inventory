<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Http\Requests\Personal\StorePersonalRequest;
use App\Http\Requests\Personal\UpdatePersonalRequest;
use App\Models\Programa_Estudio;
use App\Models\DocumentoPersonal;
use App\Models\Personal;
use App\Models\Rol;
use App\Models\TipoDocumento;
use App\Models\Usuario;
use App\Services\ProteccionAdministrador;
use App\Services\ConsultaIdentidadService;
use App\Services\AlcanceOrganizacional;
use App\Services\ReglasDocumentoPersonal;
use App\Services\ResultadoConsultaIdentidad;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use Throwable;

class PersonalController extends Controller
{
    /**
     * Consulta una sugerencia de identidad sin persistir datos de Personal.
     * Los resultados operativos sin sugerencia comparten exactamente la misma respuesta pública.
     */
    public function consultarIdentidad(Request $request, ConsultaIdentidadService $consultaIdentidad)
    {
        try {
            return $this->procesarConsultaIdentidad($request, $consultaIdentidad);
        } catch (ValidationException $exception) {
            if ($this->esDocumentoLocalDuplicado($exception)) {
                $datos = ReglasDocumentoPersonal::normalizar(
                    $request->input('idTipoDocumento'),
                    $request->input('numeroDocumento')
                );
                $ignorarId = is_scalar($request->input('idPersonal'))
                    && ctype_digit((string) $request->input('idPersonal'))
                    ? (int) $request->input('idPersonal')
                    : null;
                $coincidente = $this->buscarPersonalPorDocumento($datos['idTipoDocumento'], $datos['numeroDocumento'], $ignorarId);

                return $coincidente
                    ? $this->respuestaDocumentoExistente($coincidente, $request->attributes->get('consultaIdentidad.usuario'))
                    : $this->respuestaSinSugerencia();
            }

            return response()->json([
                'estado' => 'documento_invalido',
                'mensaje' => 'Revise el tipo y formato del documento.',
            ], 422);
        } catch (Throwable) {
            $correlacion = (string) Str::uuid();
            Log::error('Falló una consulta de identidad.', ['correlation_id' => $correlacion]);

            return response()->json([
                'estado' => 'error_interno',
                'mensaje' => 'No se pudo completar la consulta. Puede continuar con el ingreso manual.',
            ], 500);
        }
    }

    /** Comprueba localmente una identidad antes de habilitar una consulta externa. */
    public function comprobarDocumento(Request $request)
    {
        $usuario = $this->usuarioAutorizado(true);
        $datos = $this->validarDatosDocumentoConsulta(
            $request->input('idTipoDocumento'),
            $request->input('numeroDocumento')
        );
        $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);
        $idPersonal = null;

        if ($request->filled('idPersonal')) {
            abort_unless($rol === 'ADMINISTRADOR', 403);
            $identificador = $request->input('idPersonal');
            abort_unless(is_scalar($identificador) && ctype_digit((string) $identificador) && (int) $identificador > 0, 422);
            abort_unless(Personal::withTrashed()->whereKey((int) $identificador)->exists(), 404);
            $idPersonal = (int) $identificador;
        }

        $coincidente = $this->buscarPersonalPorDocumento(
            $datos['idTipoDocumento'],
            $datos['numeroDocumento'],
            $idPersonal
        );

        if ($coincidente !== null && $rol !== 'ADMINISTRADOR') {
            $personasEnAmbito = app(AlcanceOrganizacional::class)->idsPersonalesEnAmbito($usuario, [$coincidente]);
            if (!in_array($coincidente, $personasEnAmbito, true)) {
                $coincidente = null;
            }
        }

        return $coincidente
            ? $this->respuestaDocumentoExistente($coincidente, $usuario)
            : response()->json(['estado' => 'no_registrado']);
    }

    private function procesarConsultaIdentidad(Request $request, ConsultaIdentidadService $consultaIdentidad)
    {
        $usuario = $request->attributes->get('consultaIdentidad.usuario');
        $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);
        if ($rol !== 'ADMINISTRADOR') {
            return response()->json([
                'estado' => 'no_autorizado',
                'mensaje' => 'No tiene autorización para realizar esta operación.',
            ], 403);
        }
        $idUsuario = (int) $usuario->idUsuario;
        $idPersonalEdicion = null;

        if ($request->filled('idPersonal')) {
            if ($rol !== 'ADMINISTRADOR') {
                return response()->json([
                    'estado' => 'no_autorizado',
                    'mensaje' => 'No tiene autorizaciÃ³n para realizar esta operaciÃ³n.',
                ], 403);
            }

            $identificador = $request->input('idPersonal');
            if (!is_scalar($identificador) || !ctype_digit((string) $identificador) || (int) $identificador < 1) {
                return response()->json([
                    'estado' => 'documento_invalido',
                    'mensaje' => 'Revise el documento y el contexto del programa.',
                ], 422);
            }

            $personal = Personal::with('documentoIdentidad.tipoDocumento')->find((int) $identificador);
            $documento = $personal?->documentoIdentidad;
            $datosDocumento = ReglasDocumentoPersonal::normalizar(
                $request->input('idTipoDocumento'),
                $request->input('numeroDocumento')
            );

            if (!$personal
                || !$documento
                || $documento->tipoDocumento?->codigo !== 'DNI'
                || !is_scalar($datosDocumento['idTipoDocumento'])
                || !is_scalar($datosDocumento['numeroDocumento'])
                || (int) $documento->idTipoDocumento !== (int) $datosDocumento['idTipoDocumento']
                || (string) $documento->numeroDocumento !== (string) $datosDocumento['numeroDocumento']) {
                return response()->json([
                    'estado' => 'documento_invalido',
                    'mensaje' => 'Revise el documento y el contexto del programa.',
                ], 422);
            }

            $idPersonalEdicion = (int) $personal->idPersonal;
        }

        if ($rol === 'COORDINADOR') {
            $contexto = Validator::make($request->only('idProgramaEstudio'), [
                'idProgramaEstudio' => ['required', 'integer', 'min:1'],
            ]);

            if ($contexto->fails()) {
                return response()->json([
                    'estado' => 'contexto_invalido',
                    'mensaje' => 'Seleccione un programa autorizado para continuar.',
                ], 422);
            }

            $idPrograma = (int) $contexto->validated()['idProgramaEstudio'];
            $programasPermitidos = Usuario::idsProgramasOperativosParaSesion($idUsuario);
            $programaActivo = Programa_Estudio::query()
                ->where('st_registro', true)
                ->whereKey($idPrograma)
                ->exists();

            if (!$programaActivo || !in_array($idPrograma, $programasPermitidos, true)) {
                return response()->json([
                    'estado' => 'no_autorizado',
                    'mensaje' => 'No tiene autorización para realizar esta operación.',
                ], 403);
            }
        }

        $datosDocumentoConsulta = $this->validarDatosDocumentoConsulta(
            $request->input('idTipoDocumento'),
            $request->input('numeroDocumento')
        );
        $coincidente = $this->buscarPersonalPorDocumento(
            $datosDocumentoConsulta['idTipoDocumento'],
            $datosDocumentoConsulta['numeroDocumento'],
            $idPersonalEdicion
        );
        if ($coincidente) {
            return $this->respuestaDocumentoExistente($coincidente, $usuario);
        }

        $resultado = $consultaIdentidad->consultar(
            $request->input('idTipoDocumento'),
            $request->input('numeroDocumento'),
            $idPersonalEdicion,
            $request->boolean('forzar_actualizacion')
        );

        if ($resultado->estado !== ResultadoConsultaIdentidad::ENCONTRADO) {
            $respuesta = match ($resultado->estado) {
                ResultadoConsultaIdentidad::NO_ENCONTRADO => [
                    'estado' => 'documento_no_encontrado',
                    'mensaje' => 'No se encontraron datos para este documento. Puede completar la informaciÃ³n manualmente.',
                    'codigo' => 200,
                ],
                ResultadoConsultaIdentidad::RESPUESTA_INCOMPLETA => [
                    'estado' => 'respuesta_incompleta',
                    'mensaje' => 'El servicio devolviÃ³ datos incompletos. Puede continuar manualmente.',
                    'codigo' => 502,
                ],
                ResultadoConsultaIdentidad::NO_HABILITADO => [
                    'estado' => 'credenciales_no_configuradas',
                    'mensaje' => 'La consulta automÃ¡tica no estÃ¡ habilitada. Puede continuar manualmente.',
                    'codigo' => 503,
                ],
                ResultadoConsultaIdentidad::CREDENCIALES_RECHAZADAS => [
                    'estado' => 'credenciales_rechazadas',
                    'mensaje' => 'Decolecta rechazó la credencial. Verifique que siga vigente.',
                    'codigo' => 502,
                ],
                ResultadoConsultaIdentidad::ACCESO_DENEGADO => [
                    'estado' => 'acceso_denegado',
                    'mensaje' => 'La cuenta de Decolecta no tiene acceso autorizado a este servicio.',
                    'codigo' => 502,
                ],
                ResultadoConsultaIdentidad::SOLICITUD_RECHAZADA => [
                    'estado' => 'solicitud_rechazada',
                    'mensaje' => 'Decolecta no pudo procesar el documento. Revise el número y continúe manualmente.',
                    'codigo' => 422,
                ],
                ResultadoConsultaIdentidad::NO_COMPATIBLE => [
                    'estado' => 'consulta_no_disponible',
                    'mensaje' => 'Este tipo de documento no cuenta con consulta automÃ¡tica. Complete los datos manualmente.',
                    'codigo' => 200,
                ],
                ResultadoConsultaIdentidad::LIMITE_ALCANZADO => [
                    'estado' => 'limite_alcanzado',
                    'mensaje' => 'Se alcanzÃ³ el lÃ­mite interno de consultas. Puede continuar manualmente.',
                    'codigo' => 429,
                ],
                default => [
                    'estado' => 'servicio_no_disponible',
                    'mensaje' => 'El servicio no estÃ¡ disponible. Puede continuar manualmente.',
                    'codigo' => 503,
                ],
            };

            return response()->json([
                'estado' => $respuesta['estado'],
                'mensaje' => $respuesta['mensaje'],
                'consumo' => $consultaIdentidad->consumoMensual(),
            ], $respuesta['codigo']);
        }

        return response()->json([
            'estado' => 'sugerencia_disponible',
            'mensaje' => 'Hay una sugerencia disponible. Revísela antes de guardarla.',
            'sugerencia' => [
                'nombre' => $resultado->nombreSugerido,
                'apellido' => $resultado->apellidoSugerido,
            ],
            'consumo' => $consultaIdentidad->consumoMensual(),
        ]);
    }

    private function esDocumentoLocalDuplicado(ValidationException $exception): bool
    {
        $fallos = $exception->validator->failed();
        $mensajes = $exception->errors();

        return array_keys($fallos) === ['numeroDocumento']
            && array_keys($fallos['numeroDocumento'] ?? []) === ['Unique']
            && array_keys($mensajes) === ['numeroDocumento']
            && count($mensajes['numeroDocumento'] ?? []) === 1;
    }

    private function respuestaSinSugerencia()
    {
        return response()->json([
            'estado' => 'sin_sugerencia',
            'mensaje' => 'No hay una sugerencia disponible. Puede continuar con el ingreso manual.',
        ]);
    }

    private function validarDatosDocumentoConsulta(mixed $idTipoDocumento, mixed $numeroDocumento): array
    {
        $datos = ReglasDocumentoPersonal::normalizar($idTipoDocumento, $numeroDocumento);
        $validador = Validator::make($datos, [
            'idTipoDocumento' => [
                'required', 'integer',
                Rule::exists('tipos_documento', 'idTipoDocumento')->where(fn ($query) => $query
                    ->whereIn('codigo', ['DNI', 'CE', 'PASAPORTE'])
                    ->where('st_registro', true)),
            ],
            'numeroDocumento' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9.\\/-]{0,29}$/'],
        ]);
        $validador->after(fn ($validador) => ReglasDocumentoPersonal::validarFormatoDniParaDatos($validador, $datos));

        return $validador->validate();
    }

    private function buscarPersonalPorDocumento(mixed $idTipoDocumento, mixed $numeroDocumento, ?int $ignorarId): ?int
    {
        if (!is_scalar($idTipoDocumento) || !ctype_digit((string) $idTipoDocumento)
            || !is_scalar($numeroDocumento) || trim((string) $numeroDocumento) === '') {
            return null;
        }

        $idTipo = (int) $idTipoDocumento;
        $numero = (string) $numeroDocumento;
        $coincidente = DocumentoPersonal::query()
            ->where('idTipoDocumento', $idTipo)
            ->where('numeroDocumento', $numero)
            ->when($ignorarId, fn ($query) => $query->where('idPersonal', '<>', $ignorarId))
            ->value('idPersonal');

        if ($coincidente !== null) {
            return (int) $coincidente;
        }

        $esDni = TipoDocumento::query()->whereKey($idTipo)->where('codigo', 'DNI')->exists();
        if (!$esDni) {
            return null;
        }

        $legado = Personal::withTrashed()
            ->where('dni', $numero)
            ->when($ignorarId, fn ($query) => $query->where('idPersonal', '<>', $ignorarId))
            ->value('idPersonal');

        return $legado === null ? null : (int) $legado;
    }

    private function respuestaDocumentoExistente(int $idPersonal, ?Usuario $usuario)
    {
        $rol = Permisos::normalizarRol((string) ($usuario?->rol?->nombreRol ?? ''));
        $personal = $rol === 'ADMINISTRADOR'
            ? Personal::withTrashed()->find($idPersonal)
            : null;
        $disponible = $personal !== null && !$personal->trashed();

        return response()->json([
            'estado' => 'documento_existente',
            'mensaje' => $disponible
                ? 'Este documento ya está registrado. Abra el registro existente para sincronizarlo.'
                : 'Este documento ya está registrado. Solicite apoyo al Administrador para revisar el registro existente.',
            'registro' => $disponible ? [
                'idPersonal' => (int) $personal->idPersonal,
                'etiqueta' => trim($personal->apellido . ' ' . $personal->nombre),
            ] : null,
        ]);
    }

    public function index(ConsultaIdentidadService $consultaIdentidad)
    {
        $usuario = $this->usuarioAutorizado();
        $tiposDocumento = TipoDocumento::query()
            ->where('st_registro', true)
            ->whereIn('codigo', ['DNI', 'CE', 'PASAPORTE'])
            ->orderBy('idTipoDocumento')
            ->get(['idTipoDocumento', 'codigo', 'nombre']);

        $rol = Permisos::normalizarRol((string) ($usuario?->rol?->nombreRol ?? ''));
        $esCoordinador = $rol === 'COORDINADOR';
        $programasConsultaIdentidad = collect();
        $codigosConsultaIdentidad = $tiposDocumento
            ->pluck('codigo')
            ->filter(fn (string $codigo) => $consultaIdentidad->estaHabilitadoPara($codigo))
            ->values();
        $modosConsultaIdentidad = $codigosConsultaIdentidad
            ->mapWithKeys(fn (string $codigo) => [$codigo => $consultaIdentidad->esSimuladoPara($codigo)])
            ->all();
        $consultaIdentidadDisponible = $rol === 'ADMINISTRADOR' && $codigosConsultaIdentidad->isNotEmpty();
        $puedeCrearPersonal = in_array($rol, ['ADMINISTRADOR', 'COORDINADOR'], true);
        $puedeEditarIdentidad = $rol === 'ADMINISTRADOR';
        $puedeSincronizarIdentidad = $puedeEditarIdentidad
            && $consultaIdentidad->estaHabilitadoPara('DNI')
            && !$consultaIdentidad->esSimuladoPara('DNI');

        return view('paginas.Mpersonal', compact(
            'tiposDocumento',
            'esCoordinador',
            'programasConsultaIdentidad',
            'codigosConsultaIdentidad',
            'modosConsultaIdentidad',
            'consultaIdentidadDisponible',
            'puedeCrearPersonal',
            'puedeEditarIdentidad',
            'puedeSincronizarIdentidad'
        ));
    }

    private function usuarioAutorizado(bool $escritura = false): Usuario
    {
        $usuario = app(AlcanceOrganizacional::class)->usuarioActual();

        if (!$usuario || !$usuario->st_registro || !$usuario->rol || !$usuario->rol->st_registro) {
            abort(403, 'La sesión no es válida.');
        }

        $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);
        $rolesPermitidos = $escritura
            ? ['ADMINISTRADOR', 'COORDINADOR']
            : ['ADMINISTRADOR', 'COORDINADOR', 'ASISTENTE', 'CONSULTA'];
        if (!in_array($rol, $rolesPermitidos, true)) {
            abort(403, 'No tienes permisos para consultar personal.');
        }

        return $usuario;
    }

    public function listarPersonales(Request $request)
    {
        $usuario = $this->usuarioAutorizado();
        $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);
        $esAdministrador = $rol === 'ADMINISTRADOR';
        $puedeVerDatosSensibles = in_array($rol, ['ADMINISTRADOR', 'COORDINADOR'], true);
        $incluirDocumento = $request->boolean('incluir_documento') && $puedeVerDatosSensibles;
        $consulta = Personal::query()
            ->when($incluirDocumento, fn ($query) => $query->with([
                'documentoIdentidad:idDocumentoPersonal,idPersonal,idTipoDocumento,numeroDocumento',
                'documentoIdentidad.tipoDocumento:idTipoDocumento,codigo,nombre',
            ]))
            ->select($puedeVerDatosSensibles
                ? ['idPersonal', 'apellido', 'nombre', 'email', 'st_registro']
                : ['idPersonal', 'apellido', 'nombre', 'st_registro'])
            ->orderByRaw('CASE WHEN st_registro = 1 THEN 0 ELSE 1 END')
            ->orderBy('apellido')
            ->orderBy('nombre');
        app(AlcanceOrganizacional::class)->aplicarAmbitoPersonal($consulta, $usuario);

        if ($request->boolean('solo_activos')) {
            $consulta->where('st_registro', true);
        }

        if ($request->filled('tipo_responsable')) {
            $rolEsperado = match ($request->input('tipo_responsable')) {
                'coordinador' => 'COORDINADOR',
                'asistente' => 'ASISTENTE',
                default => [],
            };

            $idsRoles = $rolEsperado === [] ? [] : Rol::query()
                ->where('st_registro', true)
                ->get(['idRol', 'nombreRol'])
                ->filter(fn (Rol $rol) => Usuario::normalizarRol($rol->nombreRol) === $rolEsperado)
                ->pluck('idRol');

            $consulta->where('st_registro', true)
                ->whereHas('usuario', function ($query) use ($idsRoles) {
                    $query->where('st_registro', true)
                        ->whereIn('idRol', $idsRoles);
                });
        }

        $personales = $consulta->get();
        $personales = $personales->map(function (Personal $personal) use (
            $rol,
            $incluirDocumento,
            $puedeVerDatosSensibles,
            $esAdministrador
        ): array {
            $datos = $personal->only(['idPersonal', 'apellido', 'nombre', 'email', 'st_registro']);
            if (!$puedeVerDatosSensibles) {
                unset($datos['email']);
            }
            $datos['puede_editar'] = $esAdministrador;
            $datos['puede_desactivar'] = $esAdministrador;

            if ($incluirDocumento) {
                $documento = $personal->documentoIdentidad;
                $datos['documento'] = $documento ? [
                    'codigo' => $documento->tipoDocumento?->codigo,
                    'nombre' => $documento->tipoDocumento?->nombre,
                    'numero' => $rol === 'COORDINADOR'
                        ? $this->enmascararNumeroDocumento((string) $documento->numeroDocumento)
                        : $documento->numeroDocumento,
                ] : null;
            }

            return $datos;
        });

        return response()->json(['listar' => $personales]);
    }

    private function enmascararNumeroDocumento(string $numero): string
    {
        $longitud = mb_strlen($numero);

        if ($longitud <= 4) {
            return str_repeat('*', max(1, $longitud));
        }

        return str_repeat('*', $longitud - 4) . mb_substr($numero, -4);
    }

    public function guardarPersonal(StorePersonalRequest $request)
    {
        $this->usuarioAutorizado(true);
        $datos = $request->validated();
        DB::transaction(function () use ($datos): void {
            $personal = Personal::create([
                'apellido' => trim($datos['apellido']),
                'nombre' => trim($datos['nombre']),
                'email' => ($email = trim((string) ($datos['email'] ?? ''))) !== '' ? $email : null,
                'telefono' => ($telefono = trim((string) ($datos['telefono'] ?? ''))) !== '' ? $telefono : null,
                'direccion' => ($direccion = trim((string) ($datos['direccion'] ?? ''))) !== '' ? $direccion : null,
                'st_registro' => true,
            ]);

            $this->guardarDocumento($personal, $datos['idTipoDocumento'] ?? null, $datos['numeroDocumento'] ?? null);
        });

        return response()->json(['men' => 'Personal registrado con éxito.']);
    }

    public function obtenerPersonalPorId(Request $request)
    {
        $request->validate(['id_personal' => ['required', 'integer', 'min:1']]);
        $usuario = $this->usuarioAutorizado();
        $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);
        $puedeVerDatosSensibles = in_array($rol, ['ADMINISTRADOR', 'COORDINADOR'], true);
        $consulta = Personal::query();
        app(AlcanceOrganizacional::class)->aplicarAmbitoPersonal($consulta, $usuario);
        if ($puedeVerDatosSensibles) {
            $consulta->with('documentoIdentidad.tipoDocumento');
        }
        $personal = $consulta
            ->findOrFail($request->id_personal);

        $documento = $personal->documentoIdentidad;

        return response()->json(['personal' => [
            'idPersonal' => $personal->idPersonal,
            'apellido' => $personal->apellido,
            'nombre' => $personal->nombre,
            'email' => $puedeVerDatosSensibles ? $personal->email : null,
            'telefono' => $puedeVerDatosSensibles ? $personal->telefono : null,
            'direccion' => $puedeVerDatosSensibles ? $personal->direccion : null,
            'st_registro' => $personal->st_registro,
            'documento' => $puedeVerDatosSensibles && $documento ? [
                'idTipoDocumento' => $documento->idTipoDocumento,
                'codigo' => $documento->tipoDocumento?->codigo,
                'nombre' => $documento->tipoDocumento?->nombre,
                'numero' => $documento->numeroDocumento,
            ] : null,
        ]]);
    }

    public function actualizarPersonal(UpdatePersonalRequest $request)
    {
        $usuario = $this->usuarioAutorizado(true);
        if (Permisos::normalizarRol((string) $usuario->rol->nombreRol) !== 'ADMINISTRADOR') {
            abort(403, 'Solo AdministraciÃ³n puede editar registros de Personal.');
        }

        $personal = Personal::findOrFail($request->id);
        $datos = $request->validated();
        DB::transaction(function () use ($personal, $datos): void {
            $personal->update([
                'apellido' => trim($datos['apellido']),
                'nombre' => trim($datos['nombre']),
                'email' => ($email = trim((string) ($datos['email'] ?? ''))) !== '' ? $email : null,
                'telefono' => ($telefono = trim((string) ($datos['telefono'] ?? ''))) !== '' ? $telefono : null,
                'direccion' => ($direccion = trim((string) ($datos['direccion'] ?? ''))) !== '' ? $direccion : null,
            ]);

            $this->guardarDocumento($personal, $datos['idTipoDocumento'] ?? null, $datos['numeroDocumento'] ?? null, true);
        });

        return response()->json(['men' => 'Personal actualizado con éxito.']);
    }

    public function eliminarPersonal(Request $request)
    {
        $request->validate([
            'id_personal' => ['required', 'integer'],
        ]);

        $usuario = $this->usuarioAutorizado(true);
        if (Permisos::normalizarRol((string) $usuario->rol->nombreRol) !== 'ADMINISTRADOR') {
            abort(403, 'Solo AdministraciÃ³n puede cambiar el estado de registros de Personal.');
        }

        $resultado = DB::transaction(function () use ($request, $usuario) {
            $proteccionAdministrador = app(ProteccionAdministrador::class);
            $administradoresFuncionales = $proteccionAdministrador->bloquearYObtenerAdministradoresFuncionales();
            $personal = Personal::query()->lockForUpdate()->findOrFail($request->id_personal);
            $nuevoEstado = !$personal->st_registro;

            if (!$nuevoEstado) {
                $administradoresRetirados = $administradoresFuncionales
                    ->filter(fn (Usuario $administrador) => (int) $administrador->idPersonal === (int) $personal->idPersonal)
                    ->pluck('idUsuario')
                    ->map(fn ($id) => (int) $id)
                    ->all();

                if ($administradoresRetirados !== []
                    && $proteccionAdministrador->dejaSinAdministradorFuncional($administradoresFuncionales, $administradoresRetirados)) {
                    return ['puede_cambiar' => false, 'activo' => $personal->st_registro];
                }
            }

            $personal->update(['st_registro' => $nuevoEstado]);

            // Desactivar personal también bloquea su usuario vinculado.
            // Reactivar personal no reactiva automáticamente el usuario.
            if (!$nuevoEstado) {
                Usuario::where('idPersonal', $personal->idPersonal)
                    ->where('st_registro', true)
                    ->get()
                    ->each(fn (Usuario $usuario) => $usuario->update(['st_registro' => false]));
            }

            return ['puede_cambiar' => true, 'activo' => $nuevoEstado];
        });

        if (!$resultado['puede_cambiar']) {
            return response()->json([
                'message' => ProteccionAdministrador::MENSAJE_SIN_ADMINISTRADOR_FUNCIONAL,
                'activo' => $resultado['activo'],
            ], 422);
        }

        return response()->json([
            'men' => $resultado['activo'] ? 'Personal activado con éxito.' : 'Personal desactivado; su usuario vinculado también fue desactivado.',
            'activo' => $resultado['activo'],
        ]);
    }

    private function guardarDocumento(
        Personal $personal,
        ?string $idTipoDocumento,
        ?string $numeroDocumento,
        bool $esActualizacion = false
    ): void
    {
        if ($idTipoDocumento === null || $numeroDocumento === null) {
            $personal->documentoIdentidad()->delete();
            $numeroDniLegado = null;
        } else {
            DocumentoPersonal::updateOrCreate(
                ['idPersonal' => $personal->idPersonal],
                [
                    'idTipoDocumento' => (int) $idTipoDocumento,
                    'numeroDocumento' => $numeroDocumento,
                ]
            );

            $esDni = TipoDocumento::query()->whereKey((int) $idTipoDocumento)->value('codigo') === 'DNI';
            $numeroDniLegado = $esDni ? $numeroDocumento : null;
        }

        // dni se conserva solo como proyección temporal para código legado; la fuente de verdad es documentos_personal.
        $actualizacion = ['dni' => $numeroDniLegado];
        if ($esActualizacion) {
            $actualizacion += [
                'idUsuarioModifica' => session('idUsuario'),
                'fechaModifica' => now(),
                'pcTerminalModifica' => request()->ip() ?: '127.0.0.1',
            ];
        }
        DB::table('personales')->where('idPersonal', $personal->idPersonal)->update($actualizacion);
        $personal->setAttribute('dni', $numeroDniLegado);
        $personal->syncOriginalAttribute('dni');
    }
}

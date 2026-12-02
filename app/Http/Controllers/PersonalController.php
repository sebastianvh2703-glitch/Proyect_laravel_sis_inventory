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
use App\Services\ReglasDocumentoPersonal;
use App\Services\ResultadoConsultaIdentidad;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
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
                return $this->respuestaSinSugerencia();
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

    private function procesarConsultaIdentidad(Request $request, ConsultaIdentidadService $consultaIdentidad)
    {
        $usuario = $request->attributes->get('consultaIdentidad.usuario');
        $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);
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

        $resultado = $consultaIdentidad->consultar(
            $request->input('idTipoDocumento'),
            $request->input('numeroDocumento'),
            $idPersonalEdicion
        );

        if ($resultado->estado !== ResultadoConsultaIdentidad::ENCONTRADO) {
            return $this->respuestaSinSugerencia();
        }

        return response()->json([
            'estado' => 'sugerencia_disponible',
            'mensaje' => 'Hay una sugerencia disponible. Revísela antes de guardarla.',
            'sugerencia' => [
                'nombre' => $resultado->nombreSugerido,
                'apellido' => $resultado->apellidoSugerido,
            ],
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

    public function index(ConsultaIdentidadService $consultaIdentidad)
    {
        $tiposDocumento = TipoDocumento::query()
            ->where('st_registro', true)
            ->whereIn('codigo', ['DNI', 'CE', 'PASAPORTE'])
            ->orderBy('idTipoDocumento')
            ->get(['idTipoDocumento', 'codigo', 'nombre']);

        $usuario = Usuario::with('rol')->find((int) session('idUsuario'));
        $rol = Permisos::normalizarRol((string) ($usuario?->rol?->nombreRol ?? ''));
        $esCoordinador = $rol === 'COORDINADOR';
        $programasConsultaIdentidad = $esCoordinador
            ? Usuario::queryProgramasPermitidos(true)->get(['idProgramaEstudio', 'nombre'])
            : collect();
        $codigosConsultaIdentidad = $tiposDocumento
            ->pluck('codigo')
            ->filter(fn (string $codigo) => $consultaIdentidad->estaHabilitadoPara($codigo))
            ->values();
        $modosConsultaIdentidad = $codigosConsultaIdentidad
            ->mapWithKeys(fn (string $codigo) => [$codigo => $consultaIdentidad->esSimuladoPara($codigo)])
            ->all();
        $consultaIdentidadDisponible = $codigosConsultaIdentidad->isNotEmpty()
            && (!$esCoordinador || $programasConsultaIdentidad->isNotEmpty());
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

    private function usuarioAutorizado(): Usuario
    {
        $usuario = Usuario::with('rol')->find((int) session('idUsuario'));

        if (!$usuario || !$usuario->st_registro || !$usuario->rol || !$usuario->rol->st_registro) {
            abort(403, 'La sesión no es válida.');
        }

        $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);
        if (!in_array($rol, ['ADMINISTRADOR', 'COORDINADOR'], true)) {
            abort(403, 'No tienes permisos para gestionar personal.');
        }

        return $usuario;
    }

    /**
     * Obtiene todos los programas vinculados a cada Personal, incluyendo
     * asignaciones inactivas y referencias históricas.
     */
    private function programasVinculadosPorPersonal(): Collection
    {
        $relaciones = null;

        foreach ([
            ['programa_estudios', 'idCoordinadorArea'],
            ['programa_estudios', 'idAsistenteAreaT1'],
            ['programa_estudios', 'idAsistenteAreaT2'],
            ['inventarios', 'idCoordinadorArea'],
            ['inventarios', 'idAsistenteAreaT1'],
            ['inventarios', 'idAsistenteAreaT2'],
        ] as [$tabla, $columna]) {
            $consulta = DB::table($tabla)
                ->select("{$columna} as idPersonal", 'idProgramaEstudio')
                ->whereNotNull($columna);

            $relaciones = $relaciones ? $relaciones->unionAll($consulta) : $consulta;
        }

        $relaciones = $relaciones->unionAll(
            DB::table('usuarios')
                ->join('usuario_programaestudios', 'usuarios.idUsuario', '=', 'usuario_programaestudios.idUsuario')
                ->select('usuarios.idPersonal', 'usuario_programaestudios.idProgramaEstudio')
                ->whereNotNull('usuarios.idPersonal')
        );

        return $relaciones->get()
            ->groupBy('idPersonal')
            ->map(fn (Collection $filas) => $filas->pluck('idProgramaEstudio')->map(fn ($id) => (int) $id)->unique()->values()->all());
    }

    private function asegurarAccesoPersonal(Personal $personal, bool $editar, ?Usuario $usuario = null): void
    {
        $usuario = $usuario ?? $this->usuarioAutorizado();
        $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);

        if ($rol === 'ADMINISTRADOR') {
            return;
        }

        if ($editar) {
            abort(403, 'El Coordinador no puede editar ni cambiar el estado de registros de Personal.');
        }

        $programasVinculados = $this->programasVinculadosPorPersonal()->get($personal->idPersonal, []);
        if ($programasVinculados === []) {
            return;
        }

        $programasAutorizados = Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);
        if (array_intersect($programasVinculados, $programasAutorizados) === []) {
            abort(404);
        }

        if ($editar && array_diff($programasVinculados, $programasAutorizados) !== []) {
            abort(403, 'No puedes editar personal compartido con programas que no tienes autorizados.');
        }
    }

    public function listarPersonales(Request $request)
    {
        $usuario = $this->usuarioAutorizado();
        $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);
        $incluirDocumento = $request->boolean('incluir_documento');
        $consulta = Personal::query()
            ->when($incluirDocumento, fn ($query) => $query->with([
                'documentoIdentidad:idDocumentoPersonal,idPersonal,idTipoDocumento,numeroDocumento',
                'documentoIdentidad.tipoDocumento:idTipoDocumento,codigo,nombre',
            ]))
            ->select(['idPersonal', 'apellido', 'nombre', 'email', 'st_registro'])
            ->orderByRaw('CASE WHEN st_registro = 1 THEN 0 ELSE 1 END')
            ->orderBy('apellido')
            ->orderBy('nombre');

        $programasPorPersonal = $this->programasVinculadosPorPersonal();
        $programasAutorizados = $rol === 'ADMINISTRADOR'
            ? []
            : Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);
        $idsVisibles = null;
        if ($rol !== 'ADMINISTRADOR') {
            $idsVisibles = $programasPorPersonal
                ->filter(fn (array $ids) => $ids === [] || array_intersect($ids, $programasAutorizados) !== [])
                ->keys()
                ->merge(Personal::query()->whereNotIn('idPersonal', $programasPorPersonal->keys())->pluck('idPersonal'))
                ->unique()
                ->values();
            $consulta->whereIn('idPersonal', $idsVisibles->isEmpty() ? [0] : $idsVisibles);
        }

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
            $incluirDocumento
        ): array {
            $datos = $personal->only(['idPersonal', 'apellido', 'nombre', 'email', 'st_registro']);
            $puedeGestionar = $rol === 'ADMINISTRADOR';

            $datos['puede_editar'] = $puedeGestionar;
            $datos['puede_desactivar'] = $puedeGestionar;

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
        $this->usuarioAutorizado();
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
        $personal = Personal::with('documentoIdentidad.tipoDocumento')
            ->findOrFail($request->id_personal);
        $this->asegurarAccesoPersonal($personal, false);

        $documento = $personal->documentoIdentidad;

        return response()->json(['personal' => [
            'idPersonal' => $personal->idPersonal,
            'apellido' => $personal->apellido,
            'nombre' => $personal->nombre,
            'email' => $personal->email,
            'telefono' => $personal->telefono,
            'direccion' => $personal->direccion,
            'st_registro' => $personal->st_registro,
            'documento' => $documento ? [
                'idTipoDocumento' => $documento->idTipoDocumento,
                'codigo' => $documento->tipoDocumento?->codigo,
                'nombre' => $documento->tipoDocumento?->nombre,
                'numero' => $documento->numeroDocumento,
            ] : null,
        ]]);
    }

    public function actualizarPersonal(UpdatePersonalRequest $request)
    {
        $usuario = $this->usuarioAutorizado();
        if (Permisos::normalizarRol((string) $usuario->rol->nombreRol) !== 'ADMINISTRADOR') {
            abort(403, 'Solo AdministraciÃ³n puede editar registros de Personal.');
        }

        $personal = Personal::findOrFail($request->id);
        $this->asegurarAccesoPersonal($personal, true, $usuario);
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

        $usuario = $this->usuarioAutorizado();
        if (Permisos::normalizarRol((string) $usuario->rol->nombreRol) !== 'ADMINISTRADOR') {
            abort(403, 'Solo AdministraciÃ³n puede cambiar el estado de registros de Personal.');
        }

        $resultado = DB::transaction(function () use ($request, $usuario) {
            $proteccionAdministrador = app(ProteccionAdministrador::class);
            $administradoresFuncionales = $proteccionAdministrador->bloquearYObtenerAdministradoresFuncionales();
            $personal = Personal::query()->lockForUpdate()->findOrFail($request->id_personal);
            $this->asegurarAccesoPersonal($personal, true, $usuario);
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

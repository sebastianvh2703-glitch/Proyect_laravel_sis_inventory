<?php

namespace App\Http\Controllers;

use App\Http\Requests\Inventario\StoreInventarioRequest;
use App\Http\Requests\Inventario\UpdateInventarioRequest;
use App\Helpers\Permisos;
use App\Models\Usuario;
use App\Models\Detalle_Inventario;
use App\Models\Inventario;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Sala;
use App\Services\NotificacionService;
use App\Services\AlcanceOrganizacional;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class InventarioController extends Controller
{
    protected function usuarioAutorizado(): ?\App\Models\Usuario
    {
        $idUsuario = session('idUsuario');

        if (!$idUsuario) {
            return null;
        }

        $usuario = Usuario::with(['rol', 'personal'])->find((int) $idUsuario);

        return $usuario && $usuario->cuentaHabilitada() ? $usuario : null;
    }

    protected function idsProgramasPermitidos(): array
    {
        $usuario = $this->usuarioAutorizado();

        if (!$usuario) {
            return [];
        }

        $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);

        if ($rol === 'ADMINISTRADOR') {
            return Programa_Estudio::query()->pluck('idProgramaEstudio')->map(fn ($id) => (int) $id)->all();
        }

        return Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);
    }

    protected function aplicarRestriccionProgramas($query)
    {
        $usuario = $this->usuarioAutorizado();

        if (!$usuario) {
            return $query->whereIn('idProgramaEstudio', [0]);
        }

        $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);

        if ($rol !== 'ADMINISTRADOR') {
            $alcance = app(\App\Services\AlcanceOrganizacional::class);
            $query->whereHas('sala', function ($sala) use ($alcance, $usuario) {
                $alcance->aplicarAmbitoSalas($sala, $usuario);
            });
        }

        return $query;
    }

    private function protegerResponsablesInventario(Collection $inventarios, Usuario $usuario, AlcanceOrganizacional $alcance): void
    {
        if ($alcance->esAdministrador($usuario) || $inventarios->isEmpty()) {
            return;
        }

        $campos = [
            'idCoordinadorArea' => 'nombreCoordinadorArea',
            'idAsistenteAreaT1' => 'nombreAsistenteAreaT1',
            'idAsistenteAreaT2' => 'nombreAsistenteAreaT2',
        ];
        $ids = $inventarios->flatMap(fn (Inventario $inventario) => array_map(
            fn (string $campo) => $inventario->{$campo},
            array_keys($campos)
        ))->filter()->unique()->values()->all();
        $autorizados = array_flip($alcance->idsPersonalesEnAmbito($usuario, $ids));

        foreach ($inventarios as $inventario) {
            foreach ($campos as $campoId => $campoNombre) {
                $idPersonal = (int) ($inventario->{$campoId} ?? 0);
                if ($idPersonal <= 0 || !isset($autorizados[$idPersonal])) {
                    $inventario->setAttribute($campoId, null);
                    $inventario->setAttribute($campoNombre, null);
                }
            }
        }
    }


    protected function asegurarAccesoPrograma(int $idPrograma): void
    {
        $usuario = $this->usuarioAutorizado();

        if (!$usuario) {
            abort(403, 'La sesión no es válida.');
        }

        $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);

        if ($rol === 'ADMINISTRADOR') {
            return;
        }

        if (!in_array($idPrograma, $this->idsProgramasPermitidos(), true)) {
            abort(403, 'No tienes permisos para acceder a este programa.');
        }
    }

    protected function asegurarSalaDelPrograma(int $idSala, int $idPrograma): void
    {
        $programa = Programa_Estudio::query()
            ->where('st_registro', true)
            ->findOrFail($idPrograma);
        $sala = Sala::query()
            ->where('st_registro', true)
            ->findOrFail($idSala);

        if ((int) $sala->idProgramaEstudio !== (int) $programa->idProgramaEstudio) {
            abort(422, 'La sala seleccionada no pertenece al programa indicado.');
        }

        $this->asegurarAccesoPrograma($idPrograma);
    }

    private function autorizarSalaOrganizacional(Sala $sala, bool $operativa = true): void
    {
        $usuario = $this->usuarioAutorizado();
        abort_unless($usuario, 403, 'La sesión no es válida.');
        abort_unless(app(\App\Services\AlcanceOrganizacional::class)->estaEnAmbito($usuario, $sala, $operativa), 403, 'La sala no pertenece a un ámbito autorizado.');
    }

    private function autorizarOperacionInventario(Sala $sala): void
    {
        $alcance = app(\App\Services\AlcanceOrganizacional::class);
        $usuario = $alcance->usuarioActual();
        $alcance->autorizar($usuario, 'inventariar', $sala, true);
    }

    protected function validarResponsablesDelPrograma(
        Request $request,
        ?array $responsables = null,
        ?array $camposAValidar = null
    ): array
    {
        $idPrograma = (int) $request->idProgramaEstudio;
        Programa_Estudio::query()->where('st_registro', true)->findOrFail($idPrograma);

        $campos = [
            'idCoordinadorArea' => ['COORDINADOR DE AREA', 'COORDINADOR'],
            'idAsistenteAreaT1' => ['ASISTENTE DE SALA', 'ASISTENTE'],
            'idAsistenteAreaT2' => ['ASISTENTE DE SALA', 'ASISTENTE'],
        ];

        $responsables = $responsables ?? array_map(
            fn ($campo) => $request->input($campo),
            array_keys($campos)
        );
        $responsables = array_combine(array_keys($campos), array_values($responsables));
        $camposAValidar = $camposAValidar ?? array_keys($campos);

        if (!array_filter($responsables, fn ($idPersonal) => $idPersonal !== null && $idPersonal !== '')) {
            abort(422, 'Debe seleccionar al menos un responsable: coordinador, asistente T1 o asistente T2.');
        }

        if ($responsables['idAsistenteAreaT1'] !== null
            && $responsables['idAsistenteAreaT2'] !== null
            && (int) $responsables['idAsistenteAreaT1'] === (int) $responsables['idAsistenteAreaT2']) {
            abort(422, 'El asistente T1 y T2 deben ser personas distintas.');
        }

        $nombres = [];
        foreach ($campos as $campo => $rolesPermitidos) {
            $idPersonal = $responsables[$campo] ?? null;
            if ($idPersonal === null || $idPersonal === '') {
                $nombres[$campo] = null;
                continue;
            }

            if (!in_array($campo, $camposAValidar, true)) {
                continue;
            }

            $usuario = Usuario::query()
                ->with('personal')
                ->where('usuarios.idPersonal', (int) $idPersonal)
                ->where('usuarios.st_registro', true)
                ->whereHas('personal', fn ($q) => $q->where('st_registro', true))
                ->whereHas('rol', function ($q) use ($rolesPermitidos) {
                    $q->where('st_registro', true)->whereIn('nombreRol', $rolesPermitidos);
                })
                ->whereHas('usuarioProgramaEstudios', function ($q) use ($idPrograma) {
                    $q->where('idProgramaEstudio', $idPrograma)->where('acceso', true);
                })
                ->first();

            if (!$usuario || !$usuario->personal) {
                abort(422, 'El responsable seleccionado debe tener un usuario activo, el rol correspondiente y acceso al programa de estudio.');
            }

            $nombreCompleto = trim((string) $usuario->personal->nombre . ' ' . (string) $usuario->personal->apellido);
            $nombres[$campo] = $nombreCompleto !== '' ? $nombreCompleto : null;
        }

        return $nombres;
    }

    private function validarResponsablesDeDependencia(Request $request, Sala $sala, ?array $responsables = null, ?array $camposAValidar = null): array
    {
        $campos = [
            'idCoordinadorArea' => ['COORDINADOR DE AREA', 'COORDINADOR DE ÁREA', 'COORDINADOR'],
            'idAsistenteAreaT1' => ['ASISTENTE DE SALA', 'ASISTENTE'],
            'idAsistenteAreaT2' => ['ASISTENTE DE SALA', 'ASISTENTE'],
        ];
        $responsables = $responsables ?? array_map(fn ($campo) => $request->input($campo), array_keys($campos));
        $responsables = array_combine(array_keys($campos), array_values($responsables));
        $camposAValidar = $camposAValidar ?? array_keys($campos);
        abort_unless(array_filter($responsables, fn ($id) => $id !== null && $id !== ''), 422, 'Debe seleccionar al menos un responsable del inventario.');
        abort_if(!empty($responsables['idAsistenteAreaT1']) && (int) $responsables['idAsistenteAreaT1'] === (int) ($responsables['idAsistenteAreaT2'] ?? 0), 422, 'Los asistentes T1 y T2 deben ser personas distintas.');

        $actor = $this->usuarioAutorizado();
        $esAdmin = Permisos::normalizarRol((string) $actor?->rol?->nombreRol) === 'ADMINISTRADOR';
        $nombres = [];
        foreach ($campos as $campo => $roles) {
            $idPersonal = $responsables[$campo] ?? null;
            if (!$idPersonal) { $nombres[$campo] = null; continue; }
            if (!in_array($campo, $camposAValidar, true)) continue;
            $q = Usuario::query()->with('personal')->where('usuarios.idPersonal', (int) $idPersonal)
                ->where('usuarios.st_registro', true)
                ->whereHas('personal', fn ($p) => $p->where('st_registro', true))
                ->whereHas('rol', fn ($r) => $r->where('st_registro', true)->whereIn('nombreRol', $roles));
            if (!$esAdmin) $q->whereExists(function ($sub) use ($sala) {
                $sub->selectRaw('1')->from('usuario_dependencias as ud')
                    ->whereColumn('ud.idUsuario', 'usuarios.idUsuario')
                    ->where('ud.idDependencia', $sala->idDependencia)
                    ->where('ud.acceso', true);
            });
            $personal = $q->first()?->personal;
            abort_unless($personal, 422, 'El responsable debe tener una cuenta activa con el rol correspondiente y acceso a la dependencia.');
            $nombres[$campo] = trim($personal->nombre . ' ' . $personal->apellido);
        }
        return $nombres;
    }

    protected function asegurarAccesoInventario(Inventario $inventario): void
    {
        $sala = Sala::with(['programaEstudio', 'dependencia'])->findOrFail($inventario->idSala);
        $this->autorizarSalaOrganizacional($sala, false);
    }

    /**
     * An administrative reopening of a closed inventory in an inactive room
     * is allowed only when both the room and inventory retain the same,
     * exclusive, resolvable organizational assignment.
     */
    private function adscripcionInventarioVerificable(Inventario $inventario, Sala $sala): bool
    {
        $idPrograma = (int) ($sala->idProgramaEstudio ?? 0);
        $idDependencia = (int) ($sala->idDependencia ?? 0);

        if (($idPrograma > 0) === ($idDependencia > 0)) {
            return false;
        }

        if ((int) ($inventario->idProgramaEstudio ?? 0) !== $idPrograma
            || (int) ($inventario->idDependencia ?? 0) !== $idDependencia) {
            return false;
        }

        // Include soft-deleted organizational records for historical identity,
        // while still requiring that the referenced row can be resolved.
        return $idPrograma > 0
            ? Programa_Estudio::withTrashed()->whereKey($idPrograma)->exists()
            : \App\Models\Dependencia::withTrashed()->whereKey($idDependencia)->exists();
    }

    protected function asegurarInventarioNoAnulado(Inventario $inventario): void
    {
        if ($inventario->st_inventario === 'ANULADO') {
            abort(422, 'Un inventario anulado no puede modificarse.');
        }
    }

    protected function asegurarProgramaOperativo(Inventario $inventario): void
    {
        if (!$inventario->idProgramaEstudio) {
            $sala = Sala::with('dependencia')->findOrFail($inventario->idSala);
            abort_unless($sala->st_registro && $sala->dependencia?->st_registro, 422, 'No se permiten operaciones en una dependencia inactiva.');
            $this->autorizarSalaOrganizacional($sala, true);
            return;
        }
        if (!in_array((int) $inventario->idProgramaEstudio, Usuario::idsProgramasOperativosParaSesion((int) session('idUsuario')), true)) {
            abort(422, 'No se permiten operaciones en un inventario de un programa inactivo.');
        }
    }

    public function listarInventarios(Request $request)
    {
        $request->validate([
            'id_inventario' => ['nullable', 'integer', 'min:1'],
            'id_programa_estudio' => ['nullable', 'integer', Rule::exists('programa_estudios', 'idProgramaEstudio')],
            'id_dependencia' => ['nullable', 'integer', Rule::exists('dependencias', 'idDependencia')],
            'id_sala' => ['nullable', 'integer', Rule::exists('salas', 'idSala')],
            'estado' => ['nullable', Rule::in(['ABIERTO', 'CERRADO', 'ANULADO'])],
            'tipo' => ['nullable', Rule::in(['INTERNO', 'DRELM'])],
            'periodo' => ['nullable', 'regex:/^\d{4}(?:-(?:I|II))?$/i'],
            'serie' => ['nullable', 'string', 'max:10'],
            'numero' => ['nullable', 'string', 'max:8', 'regex:/^\d+$/'],
        ]);

        $query = Inventario::with([
            'programaEstudio',
            'sala',
            'dependencia',
        ]);

        if ($request->filled('id_inventario')) {
            $idContextual = (int) $request->input('id_inventario');
            $inventarioContextual = Inventario::query()->where('st_registro', true)->find($idContextual);
            $usuarioContextual = app(\App\Services\AlcanceOrganizacional::class)->usuarioActual();
            abort_unless(
                $inventarioContextual
                    && $inventarioContextual->sala
                    && app(\App\Services\AlcanceOrganizacional::class)->estaEnAmbito($usuarioContextual, $inventarioContextual->sala),
                404,
                'El registro ya no está disponible para tu ámbito.'
            );
            $query->where('idInventario', $idContextual);
        }

        $idPrograma = $request->input('id_programa_estudio');
        $idSala = $request->input('id_sala');

        if ($idPrograma !== null && $idPrograma !== '') {
            $idPrograma = (int) $idPrograma;
            $this->asegurarAccesoPrograma($idPrograma);
            $query->where('idProgramaEstudio', $idPrograma);
        }

        if ($idSala !== null && $idSala !== '') {
            $sala = Sala::with(['programaEstudio', 'dependencia'])->findOrFail((int) $idSala);
            $idProgramaSala = (int) ($sala->idProgramaEstudio ?? 0);

            if ($idPrograma !== null && $idPrograma !== '' && $idProgramaSala !== (int) $idPrograma) {
                abort(422, 'La sala seleccionada no pertenece al programa indicado.');
            }

            $this->autorizarSalaOrganizacional($sala, false);

            $query->where('idSala', (int) $idSala);
        }
        if ($request->filled('id_dependencia')) {
            $dependenciaId = (int) $request->input('id_dependencia');
            $dependencia = \App\Models\Dependencia::query()->findOrFail($dependenciaId);
            $usuario = $this->usuarioAutorizado();
            $esAdmin = Permisos::normalizarRol((string) $usuario?->rol?->nombreRol) === 'ADMINISTRADOR';
            abort_unless($esAdmin || in_array($dependenciaId, app(\App\Services\AlcanceOrganizacional::class)->idsDependencias($usuario), true), 404);
            $query->where('idDependencia', $dependenciaId);
        }

        if ($request->filled('estado')) {
            $query->where('st_inventario', $request->estado);
        }

        if ($request->filled('tipo')) {
            $query->where('inventarioDRELM', $request->input('tipo') === 'DRELM');
        }

        if ($request->filled('periodo')) {
            $periodo = strtoupper(trim((string) $request->input('periodo')));
            if (preg_match('/^\d{4}$/', $periodo)) {
                $query->where('serie', 'like', $periodo . '-%');
            } else {
                $query->where('serie', $periodo);
            }
        }

        if ($request->filled('serie')) {
            $query->where('serie', 'like', '%' . trim((string) $request->input('serie')) . '%');
        }

        if ($request->filled('numero')) {
            $query->where('numero', 'like', '%' . trim((string) $request->input('numero')) . '%');
        }

        $this->aplicarRestriccionProgramas($query);

        $inventarios = $query
            ->orderBy('fechaEntrega', 'desc')
            ->orderBy('idInventario', 'desc')
            ->get();

        $alcance = app(AlcanceOrganizacional::class);
        $this->protegerResponsablesInventario($inventarios, $alcance->usuarioActual(), $alcance);

        return response()->json(['listar' => $inventarios]);
    }

    public function guardarPreferenciaAnulados(Request $request)
    {
        $request->validate([
            'mostrar_anulados' => ['required', 'boolean'],
        ]);

        $mostrarAnulados = $request->boolean('mostrar_anulados');
        $request->session()->put('inventarios.mostrar_anulados', $mostrarAnulados);

        return response()->json(['mostrar_anulados' => $mostrarAnulados]);
    }

    protected function validarInventarioAbiertoPorSala(int $idSala, ?int $idInventario = null)
    {
        $query = Inventario::query()
            ->where('idSala', $idSala)
            ->where('st_inventario', 'ABIERTO')
            ->where('st_registro', true);

        if ($idInventario) {
            $query->where('idInventario', '!=', $idInventario);
        }

        // Use a current locking read so REPEATABLE-READ cannot validate an older snapshot.
        if ($query->lockForUpdate()->first()) {
            return response()->json([
                'message' => 'Ya existe un inventario abierto en esta sala.',
            ], 422);
        }

        return null;
    }

    /**
     * Serializes operations that can place an open inventory in a room.
     * The unlocked read discovers the room; after room locks are acquired,
     * the inventory is re-read with a current lock and the room is verified.
     */
    private function ejecutarConSalasInventarioBloqueadas(int $idInventario, array $idSalasDestino, \Closure $operacion)
    {
        for ($intento = 0; $intento < 3; $intento++) {
            $resultado = DB::transaction(function () use ($idInventario, $idSalasDestino, $operacion) {
                $inventarioInicial = Inventario::query()
                    ->where('st_registro', true)
                    ->select(['idInventario', 'idSala'])
                    ->findOrFail($idInventario);
                $idSalaEsperada = (int) $inventarioInicial->idSala;

                $idSalas = array_values(array_unique(array_merge(
                    [$idSalaEsperada],
                    array_map('intval', $idSalasDestino)
                )));
                sort($idSalas, SORT_NUMERIC);

                foreach ($idSalas as $idSala) {
                    Sala::withTrashed()
                        ->whereKey($idSala)
                        ->lockForUpdate()
                        ->firstOrFail();
                }

                $inventario = Inventario::query()
                    ->where('st_registro', true)
                    ->lockForUpdate()
                    ->findOrFail($idInventario);

                if ((int) $inventario->idSala !== $idSalaEsperada) {
                    return ['reintentar' => true];
                }

                return [
                    'reintentar' => false,
                    'resultado' => $operacion($inventario),
                ];
            }, 3);

            if (!$resultado['reintentar']) {
                return $resultado['resultado'];
            }
        }

        return response()->json([
            'message' => 'El inventario cambió de sala durante la operación. Intente nuevamente.',
        ], 409);
    }

    protected function copiarBienesDeSalaAlInventario(Inventario $inventario): void
    {
        $salaActual = Sala::with(['programaEstudio', 'dependencia'])->find($inventario->idSala);
        $bienes = \App\Models\Bien::query()
            ->with(['grupos', 'tipo', 'estado', 'marca', 'modelo', 'estadoOperativo', 'custodiaVigente.personal'])
            ->where('idSala', $inventario->idSala)
            ->where('st_registro', true)
            ->get();

        foreach ($bienes as $bien) {
            $detalle = Detalle_Inventario::firstOrCreate(
                [
                    'idInventario' => $inventario->idInventario,
                    'idBien' => $bien->idBien,
                ],
                [
                    'idGrupo' => $bien->grupos->count() === 1 ? $bien->grupos->first()->idGrupo : null,
                    'nombreGrupo' => $bien->grupos->count() === 1 ? $bien->grupos->first()->nombre : null,
                    'idTipo' => $bien->idTipo,
                    'nombreTipo' => $bien->tipo?->nombre,
                    'cbi' => $bien->cbi,
                    'codigoPatrimonial' => $bien->codigoPatrimonial,
                    'color' => $bien->color,
                    'nroDRELM' => null,
                    'descripcion' => $bien->descripcion,
                    'idMarca' => $bien->idMarca,
                    'nombreMarca' => $bien->marca?->nombre,
                    'idModelo' => $bien->idModelo,
                    'nombreModelo' => $bien->modelo?->nombre,
                    'serieMedida' => $bien->serieMedida,
                    'idEstado' => $bien->idEstado,
                    'nombreEstado' => $bien->estado?->nombre,
                    'otrasEspecificaciones' => $bien->otrasEspecificaciones,
                    'idSalaSnapshot' => $inventario->idSala,
                    'nombreSalaSnapshot' => $salaActual?->nombre,
                    'tipoUnidadSnapshot' => $salaActual?->idDependencia ? 'DEPENDENCIA' : ($salaActual?->idProgramaEstudio ? 'PROGRAMA' : null),
                    'nombreUnidadSnapshot' => $salaActual?->dependencia?->nombre ?? $salaActual?->programaEstudio?->nombre,
                    'idCustodioSnapshot' => $bien->custodiaVigente?->idPersonal,
                    'nombreCustodioSnapshot' => $bien->custodiaVigente?->personal
                        ? trim($bien->custodiaVigente->personal->nombre . ' ' . $bien->custodiaVigente->personal->apellido)
                        : null,
                    'idEstadoOperativoSnapshot' => $bien->idEstadoOperativo,
                    'nombreEstadoOperativoSnapshot' => $bien->estadoOperativo?->nombre,
                    'condicionFisicaSnapshot' => $bien->condicionFisicaActual ?: $bien->estado?->nombre,
                    'st_registro' => true,
                ]
            );
            if ($detalle->wasRecentlyCreated) {
                foreach ($bien->grupos as $grupo) {
                    $detalle->gruposSnapshot()->create([
                        'idGrupo' => $grupo->idGrupo,
                        'nombreGrupo' => $grupo->nombre,
                    ]);
                }
            }
        }
    }

    public function guardarInventario(StoreInventarioRequest $request)
    {
        $sala = Sala::with(['programaEstudio', 'dependencia'])->where('st_registro', true)->findOrFail((int) $request->idSala);
        if ($request->filled('idProgramaEstudio') && (int) $request->idProgramaEstudio !== (int) $sala->idProgramaEstudio) {
            abort(422, 'El programa no corresponde a la sala seleccionada.');
        }
        $this->autorizarSalaOrganizacional($sala, true);
        $this->autorizarOperacionInventario($sala);
        $request->merge(['idProgramaEstudio' => $sala->idProgramaEstudio]);
        if ($sala->idProgramaEstudio) {
            $nombresResponsables = $this->validarResponsablesDelPrograma($request);
        } else {
            $nombresResponsables = $this->validarResponsablesDeDependencia($request, $sala);
        }

        // Todo inventario nuevo inicia abierto; el cierre/anulación son acciones explícitas.
        try {
            $inventario = DB::transaction(function () use ($request, $nombresResponsables) {
                // Bloquear la sala y volver a comprobar dentro de la transacción evita dos inventarios abiertos simultáneos.
                Sala::query()->where('idSala', $request->idSala)->lockForUpdate()->firstOrFail();
                // Serializa las altas de inventario para evitar calcular el mismo correlativo a la vez.
                $programaBloqueo = Programa_Estudio::query()
                    ->orderBy('idProgramaEstudio')
                    ->lockForUpdate()
                    ->first();

                if (!$programaBloqueo) {
                    throw new \RuntimeException('No hay programas de estudio para generar el correlativo.');
                }

                $respuesta = $this->validarInventarioAbiertoPorSala((int) $request->idSala);
                if ($respuesta) {
                    return $respuesta;
                }

                $serieActual = $this->obtenerSerieActual();

                $ultimoInventario = Inventario::query()
                    ->where('serie', $serieActual)
                    ->orderByRaw('CAST(numero AS UNSIGNED) DESC')
                    ->lockForUpdate()
                    ->first();

                $siguienteNumero = $ultimoInventario && is_numeric($ultimoInventario->numero)
                    ? (int) $ultimoInventario->numero + 1
                    : 1;

                if ($siguienteNumero > 99999999) {
                    throw new \RuntimeException('Se agotó el correlativo de inventarios para la serie actual.');
                }

                $numeroActual = str_pad((string) $siguienteNumero, 8, '0', STR_PAD_LEFT);
                $salaInventario = Sala::with(['programaEstudio', 'dependencia'])->findOrFail((int) $request->idSala);

                $inventario = Inventario::create([
                    'idProgramaEstudio' => $request->idProgramaEstudio,
                    'idSala' => $request->idSala,
                    'idDependencia' => $salaInventario->idDependencia,
                    'tipoUnidadSnapshot' => $salaInventario->idDependencia ? 'DEPENDENCIA' : ($salaInventario->idProgramaEstudio ? 'PROGRAMA' : null),
                    'nombreUnidadSnapshot' => $salaInventario->dependencia?->nombre ?? $salaInventario->programaEstudio?->nombre,
                    'nombreSalaSnapshot' => $salaInventario->nombre,
                    'serie' => $serieActual,
                    'numero' => $numeroActual,
                    'inventarioDRELM' => (bool) $request->boolean('inventarioDRELM'),
                    'idCoordinadorArea' => $request->filled('idCoordinadorArea') ? (int) $request->idCoordinadorArea : null,
                    'idAsistenteAreaT1' => $request->filled('idAsistenteAreaT1') ? (int) $request->idAsistenteAreaT1 : null,
                    'idAsistenteAreaT2' => $request->filled('idAsistenteAreaT2') ? (int) $request->idAsistenteAreaT2 : null,
                    'nombreCoordinadorArea' => $nombresResponsables['idCoordinadorArea'],
                    'nombreAsistenteAreaT1' => $nombresResponsables['idAsistenteAreaT1'],
                    'nombreAsistenteAreaT2' => $nombresResponsables['idAsistenteAreaT2'],
                    'fechaEntrega' => $request->fechaEntrega ?: now()->toDateString(),
                    'observacion' => trim($request->observacion ?? ''),
                    'st_inventario' => 'ABIERTO',
                    'st_registro' => true,
                ]);

                $this->copiarBienesDeSalaAlInventario($inventario);

                return $inventario;
            }, 3);

            if ($inventario instanceof \Illuminate\Http\JsonResponse) {
                return $inventario;
            }

            return response()->json([
                'men' => 'Inventario registrado con éxito.',
                'inventario' => $inventario,
            ]);
        } catch (\Throwable $e) {
            $mensaje = 'No se pudo guardar el inventario.';
            $texto = $e->getMessage();

            if (str_contains($texto, 'Ya existe un inventario abierto')) {
                $mensaje = $texto;
            } elseif (str_contains(strtolower($texto), 'data too long') || str_contains(strtolower($texto), 'serie')) {
                $mensaje = 'La serie del inventario es inválida. Debe tener el formato YYYY-I o YYYY-II.';
            } elseif (str_contains(strtolower($texto), 'duplicate') || str_contains(strtolower($texto), 'unique')) {
                $mensaje = 'Ya existe este correlativo de inventario.';
            }

            Log::error('No se pudo guardar el inventario.', [
                'exception' => $e,
                'idUsuario' => session('idUsuario'),
            ]);

            return response()->json([
                'message' => $mensaje,
            ], 422);
        }
    }

    public function obtenerInventarioPorId(Request $request)
    {
        $id = $request->input('idInventario', $request->input('id_inventario', $request->input('id')));
        $query = Inventario::query()->where('st_registro', true)->with([
            'programaEstudio',
            'sala',
        ]);
        $this->aplicarRestriccionProgramas($query);
        $inventario = $query->findOrFail($id);

        $this->asegurarAccesoInventario($inventario);
        $alcance = app(AlcanceOrganizacional::class);
        $this->protegerResponsablesInventario(collect([$inventario]), $alcance->usuarioActual(), $alcance);

        return response()->json(['inventario' => $inventario]);
    }

    public function actualizarInventario(UpdateInventarioRequest $request)
    {
        $id = $request->input('idInventario', $request->input('id_inventario', $request->input('id')));
        return $this->ejecutarConSalasInventarioBloqueadas(
            (int) $id,
            [(int) $request->idSala],
            function (Inventario $inventario) use ($request) {
                $this->asegurarAccesoInventario($inventario);
                $this->asegurarInventarioNoAnulado($inventario);

                if ($inventario->st_inventario !== 'ABIERTO') {
                    return response()->json(['message' => 'Solo se pueden modificar inventarios abiertos.'], 422);
                }

                $this->asegurarProgramaOperativo($inventario);
                $salaActual = Sala::with(['programaEstudio', 'dependencia'])->findOrFail((int) $inventario->idSala);
                $this->autorizarOperacionInventario($salaActual);

                // Autorizar también el programa destino, no solo el inventario original.
                $salaDestino = Sala::with(['programaEstudio', 'dependencia'])->where('st_registro', true)->findOrFail((int) $request->idSala);
                if ($request->filled('idProgramaEstudio') && (int) $request->idProgramaEstudio !== (int) $salaDestino->idProgramaEstudio) {
                    abort(422, 'El programa no corresponde a la sala seleccionada.');
                }
                $this->autorizarSalaOrganizacional($salaDestino, true);
                $this->autorizarOperacionInventario($salaDestino);
                $request->merge(['idProgramaEstudio' => $salaDestino->idProgramaEstudio]);

                $cambiaPrograma = (int) $inventario->idProgramaEstudio !== (int) $request->idProgramaEstudio;
                $cambiaSala = (int) $inventario->idSala !== (int) $request->idSala;
                if (($cambiaPrograma || $cambiaSala) && $inventario->detalles()->withTrashed()->exists()) {
                    return response()->json([
                        'message' => 'No se puede cambiar el programa o la sala porque el inventario ya tiene detalles asociados.',
                    ], 422);
                }

                $camposResponsables = [
                    'idCoordinadorArea' => 'nombreCoordinadorArea',
                    'idAsistenteAreaT1' => 'nombreAsistenteAreaT1',
                    'idAsistenteAreaT2' => 'nombreAsistenteAreaT2',
                ];
                $responsablesActualizados = [];
                $camposResponsablesModificados = [];
                foreach ($camposResponsables as $campo => $campoNombre) {
                    $responsablesActualizados[$campo] = $request->exists($campo)
                        ? ($request->filled($campo) ? (int) $request->input($campo) : null)
                        : ($inventario->{$campo} !== null ? (int) $inventario->{$campo} : null);

                    $idActual = $inventario->{$campo} !== null ? (int) $inventario->{$campo} : null;
                    if ($responsablesActualizados[$campo] !== $idActual) {
                        $camposResponsablesModificados[] = $campo;
                    }
                }

                $nombresResponsables = $salaDestino->idProgramaEstudio
                    ? $this->validarResponsablesDelPrograma($request, $responsablesActualizados, $camposResponsablesModificados)
                    : $this->validarResponsablesDeDependencia($request, $salaDestino, $responsablesActualizados, $camposResponsablesModificados);

                $snapshotsResponsables = [];
                foreach ($camposResponsables as $campo => $campoNombre) {
                    $cambioResponsable = in_array($campo, $camposResponsablesModificados, true);
                    $snapshotsResponsables[$campoNombre] = $cambioResponsable
                        ? $nombresResponsables[$campo]
                        : $inventario->{$campoNombre};
                }

                $respuesta = $this->validarInventarioAbiertoPorSala((int) $request->idSala, $inventario->idInventario);
                if ($respuesta) {
                    return $respuesta;
                }

                $inventario->update([
                    'idProgramaEstudio' => $request->idProgramaEstudio,
                    'idSala' => $request->idSala,
                    'idDependencia' => $salaDestino->idDependencia,
                    'tipoUnidadSnapshot' => $salaDestino->idDependencia ? 'DEPENDENCIA' : ($salaDestino->idProgramaEstudio ? 'PROGRAMA' : null),
                    'nombreUnidadSnapshot' => $salaDestino->dependencia?->nombre ?? $salaDestino->programaEstudio?->nombre,
                    'nombreSalaSnapshot' => $salaDestino->nombre,
                    'serie' => $inventario->serie,
                    'numero' => $inventario->numero,
                    'inventarioDRELM' => (bool) $request->boolean('inventarioDRELM'),
                    'idCoordinadorArea' => $responsablesActualizados['idCoordinadorArea'],
                    'idAsistenteAreaT1' => $responsablesActualizados['idAsistenteAreaT1'],
                    'idAsistenteAreaT2' => $responsablesActualizados['idAsistenteAreaT2'],
                    'nombreCoordinadorArea' => $snapshotsResponsables['nombreCoordinadorArea'],
                    'nombreAsistenteAreaT1' => $snapshotsResponsables['nombreAsistenteAreaT1'],
                    'nombreAsistenteAreaT2' => $snapshotsResponsables['nombreAsistenteAreaT2'],
                    'fechaEntrega' => $request->fechaEntrega ?: ($inventario->fechaEntrega ?: now()->toDateString()),
                    'observacion' => trim($request->observacion ?? ''),
                    'st_inventario' => $inventario->st_inventario,
                ]);

                return response()->json(['men' => 'Inventario actualizado con éxito.']);
            }
        );
    }

    public function listarPersonalInventario(Request $request, AlcanceOrganizacional $alcance)
    {
        $actor = $alcance->usuarioActual();
        $idPrograma = $request->input('id_programa_estudio', $request->input('idProgramaEstudio'));
        $idSala = $request->input('id_sala', $request->input('idSala'));
        $sala = $idSala ? Sala::with(['programaEstudio', 'dependencia'])->where('st_registro', true)->findOrFail((int) $idSala) : null;
        if ($sala) {
            if ($idPrograma !== null && $idPrograma !== '' && (int) $idPrograma !== (int) $sala->idProgramaEstudio) abort(422, 'El programa no corresponde a la sala seleccionada.');
            $this->autorizarSalaOrganizacional($sala, true);
            $this->autorizarOperacionInventario($sala);
            $idPrograma = $sala->idProgramaEstudio;
        }
        $programaId = $idPrograma !== null && $idPrograma !== '' ? (int) $idPrograma : null;
        if (!$sala && $programaId !== null) {
            Programa_Estudio::query()->findOrFail($programaId);
            abort_unless(
                $alcance->esAdministrador($actor)
                    || in_array($programaId, $alcance->idsProgramas($actor), true),
                403,
                'El programa no pertenece a un ámbito autorizado.'
            );
        }
        $usuarios = Usuario::query()
            ->with(['personal:idPersonal,nombre,apellido', 'rol:idRol,nombreRol'])
            ->where('usuarios.st_registro', true)
            ->whereHas('personal', fn ($q) => $q->where('st_registro', true))
            ->whereHas('rol', fn ($q) => $q->where('st_registro', true))
            ->when($programaId, function ($query) use ($programaId) {
                $query->whereHas('usuarioProgramaEstudios', function ($q) use ($programaId) {
                    $q->where('idProgramaEstudio', $programaId)->where('acceso', true);
                });
            }, function ($query) use ($sala) {
                if (!$sala || !$sala->idDependencia) return $query->whereRaw('1 = 0');
                if (Permisos::normalizarRol((string) $this->usuarioAutorizado()?->rol?->nombreRol) !== 'ADMINISTRADOR') {
                    $query->whereExists(function ($sub) use ($sala) {
                        $sub->selectRaw('1')->from('usuario_dependencias as ud')->whereColumn('ud.idUsuario', 'usuarios.idUsuario')
                            ->where('ud.idDependencia', $sala->idDependencia)->where('ud.acceso', true);
                    });
                }
                return $query;
            })
            ->get(['usuarios.idUsuario', 'usuarios.idPersonal', 'usuarios.idRol'])
            ->filter(function ($usuario) {
                $rol = Permisos::normalizarRol((string) $usuario->rol?->nombreRol);
                return in_array($rol, ['COORDINADOR', 'ASISTENTE'], true);
            });

        $normalizar = fn ($valor) => mb_strtoupper(trim((string) $valor));
        $coordinadores = $usuarios->filter(fn ($u) => in_array($normalizar($u->rol?->nombreRol), ['COORDINADOR DE AREA', 'COORDINADOR DE ÁREA', 'COORDINADOR'], true))
            ->pluck('personal')->filter()->unique('idPersonal')->values();
        $asistentes = $usuarios->filter(fn ($u) => in_array($normalizar($u->rol?->nombreRol), ['ASISTENTE DE SALA', 'ASISTENTE'], true))
            ->pluck('personal')->filter()->unique('idPersonal')->values();
        $proyectarPersonal = fn ($personas) => $personas->map(fn (Personal $persona) => [
            'idPersonal' => (int) $persona->idPersonal,
            'nombre' => trim((string) $persona->nombre . ' ' . (string) $persona->apellido),
        ])->values();
        $coordinadores = $proyectarPersonal($coordinadores);
        $asistentes = $proyectarPersonal($asistentes);
        $todos = $coordinadores->concat($asistentes)->unique('idPersonal')->values();

        return response()->json([
            'listar' => $todos,
            'coordinadores' => $coordinadores,
            'asistentesT1' => $asistentes,
            'asistentesT2' => $asistentes,
        ]);
    }

    public function correlativoInventario(Request $request)
    {
        $request->validate([
            'idSala' => ['required', 'integer', 'exists:salas,idSala'],
            'idProgramaEstudio' => ['nullable', 'integer', 'exists:programa_estudios,idProgramaEstudio'],
        ]);
        $sala = Sala::with(['programaEstudio', 'dependencia'])->where('st_registro', true)->findOrFail((int) $request->idSala);
        if ($request->filled('idProgramaEstudio') && (int) $request->idProgramaEstudio !== (int) $sala->idProgramaEstudio) abort(422);
        $this->autorizarSalaOrganizacional($sala, true);
        $this->autorizarOperacionInventario($sala);

        $serieActual = $this->obtenerSerieActual();

        // La BD exige unicidad de serie + número en todo el sistema,
        // por eso el correlativo se calcula globalmente e incluye registros inactivos.
        $ultimoInventario = Inventario::query()
            ->where('serie', $serieActual)
            ->orderByRaw('CAST(numero AS UNSIGNED) DESC')
            ->first();

        $numero = '00000001';

        if ($ultimoInventario && !empty($ultimoInventario->numero)) {
            $numero = str_pad((string) ((int) $ultimoInventario->numero + 1), 8, '0', STR_PAD_LEFT);
        }

        return response()->json([
            'serie' => $serieActual,
            'numero' => $numero,
        ]);
    }

    private function obtenerSerieActual(): string
    {
        $periodo = (int) date('n') <= 6 ? 'I' : 'II';

        return sprintf('%s-%s', date('Y'), $periodo);
    }

    public function cambiarEstadoInventario(Request $request)
    {
        $request->validate([
            'id_inventario' => ['sometimes', 'integer', 'exists:inventarios,idInventario'],
            'idInventario' => ['sometimes', 'integer', 'exists:inventarios,idInventario'],
            'st_inventario' => ['required', 'string', Rule::in(['ABIERTO', 'CERRADO', 'ANULADO'])],
            'motivo_reapertura' => ['required_if:st_inventario,ABIERTO', 'nullable', 'string', 'min:10', 'max:1000'],
            'motivo_anulacion' => ['required_if:st_inventario,ANULADO', 'nullable', 'string', 'min:5', 'max:1000'],
        ]);

        $idInventario = $request->input('idInventario', $request->input('id_inventario', $request->input('id')));
        $idUsuarioActor = (int) session('idUsuario', 0);
        $operarEstado = function (Inventario $inventario) use ($request, $idUsuarioActor) {
            $this->asegurarInventarioNoAnulado($inventario);
            // Re-read the already-locked room as a current read: the first
            // inventory lookup may have established an older REPEATABLE READ snapshot.
            $sala = Sala::with(['programaEstudio', 'dependencia'])
                ->whereKey((int) $inventario->idSala)
                ->lockForUpdate()
                ->firstOrFail();

            $esReapertura = $inventario->st_inventario === 'CERRADO'
                && $request->st_inventario === 'ABIERTO';
            $usuario = $this->usuarioAutorizado();
            $esAdministrador = Permisos::normalizarRol((string) $usuario?->rol?->nombreRol) === 'ADMINISTRADOR';
            $esExcepcionAdministrativa = $esReapertura && !$sala->st_registro && $esAdministrador;

            if ($esExcepcionAdministrativa) {
                // Admin's institutional access plus the exact historical
                // relation check below is the sole bypass for an inactive room.
                abort_unless(
                    $this->adscripcionInventarioVerificable($inventario, $sala),
                    422,
                    'No se puede reabrir el inventario porque la adscripción organizacional de la sala no es verificable.'
                );
            } else {
                $this->asegurarAccesoInventario($inventario);
            }

            if (!$sala->st_registro) {
                if ($esReapertura) {
                    abort_unless($esAdministrador, 403, 'Solo un Administrador puede reabrir inventarios de salas inactivas.');
                } else {
                    // The exception applies only to reopening; all other state
                    // changes still require an operational room.
                    $this->autorizarOperacionInventario($sala);
                }
            } elseif (!$esAdministrador) {
                $this->asegurarProgramaOperativo($inventario);
                $this->autorizarOperacionInventario($sala);
            }

            $transicionesPermitidas = [
                'ABIERTO' => ['CERRADO', 'ANULADO'],
                'CERRADO' => ['ABIERTO', 'ANULADO'],
            ];

            if (!in_array($request->st_inventario, $transicionesPermitidas[$inventario->st_inventario] ?? [], true)) {
                return response()->json(['message' => 'La transición de estado solicitada no está permitida.'], 422);
            }

            if ($request->st_inventario === 'CERRADO' && Detalle_Inventario::where('idInventario', $inventario->idInventario)->where('st_registro', true)->count() === 0) {
                return response()->json([
                    'message' => 'No se puede cerrar un inventario sin bienes registrados.',
                ], 422);
            }

            if ($inventario->st_inventario === 'CERRADO' && $request->st_inventario === 'ABIERTO') {
                $usuario = $this->usuarioAutorizado();
                $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);

                if (!in_array($rol, ['ADMINISTRADOR', 'COORDINADOR'], true)) {
                    abort(403, 'Solo el administrador o coordinador puede reabrir un inventario cerrado.');
                }

                $motivo = trim((string) $request->input('motivo_reapertura', ''));
                if (mb_strlen($motivo) < 10) {
                    return response()->json(['message' => 'Indique un motivo de reapertura de al menos 10 caracteres.'], 422);
                }

                $respuesta = $this->validarInventarioAbiertoPorSala(
                    (int) $inventario->idSala,
                    $inventario->idInventario
                );
                if ($respuesta) {
                    return $respuesta;
                }

                DB::table('inventario_reaperturas')->insert([
                    'idInventario' => $inventario->idInventario,
                    'idUsuario' => session('idUsuario'),
                    'estadoAnterior' => $inventario->st_inventario,
                    'motivo' => $motivo,
                    'fechaReapertura' => now(),
                    'pcTerminal' => request()->ip(),
                ]);

                $inventario->update(['st_inventario' => 'ABIERTO']);
            } elseif ($request->st_inventario === 'ANULADO') {
                $motivoAnulacion = trim((string) $request->input('motivo_anulacion', ''));

                if (mb_strlen($motivoAnulacion) < 5) {
                    return response()->json(['message' => 'Indique un motivo de anulación de al menos 5 caracteres.'], 422);
                }

                $inventario->update([
                    'st_inventario' => 'ANULADO',
                    'motivo_anulacion' => $motivoAnulacion,
                    'fechaAnulacion' => now(),
                ]);
            } elseif ($request->st_inventario === 'CERRADO') {
                $inventario->update([
                    'st_inventario' => 'CERRADO',
                    'fechaCierre' => now(),
                ]);
                app(NotificacionService::class)->inventarioCerrado($inventario->fresh(), $idUsuarioActor);
            } else {
                $inventario->update(['st_inventario' => $request->st_inventario]);
            }

            return null;
        };

        if ($request->st_inventario === 'ABIERTO') {
            $error = $this->ejecutarConSalasInventarioBloqueadas((int) $idInventario, [], $operarEstado);
        } else {
            $error = DB::transaction(function () use ($idInventario, $operarEstado) {
                $inventario = Inventario::query()
                    ->where('st_registro', true)
                    ->lockForUpdate()
                    ->findOrFail($idInventario);

                return $operarEstado($inventario);
            }, 3);
        }

        if ($error !== null) {
            return $error;
        }

        $mensaje = match ($request->st_inventario) {
            'ABIERTO' => 'Inventario reabierto correctamente.',
            'CERRADO' => 'Inventario cerrado correctamente.',
            'ANULADO' => 'Inventario anulado correctamente.',
            default => 'Estado del inventario actualizado.'
        };

        return response()->json(['men' => $mensaje]);
    }

    public function moduloInventarios(Request $request)
    {
        $idContextual = $request->query('inventario');
        $disponible = true;
        $alcance = app(\App\Services\AlcanceOrganizacional::class);
        $usuario = $alcance->usuarioActual();
        $rol = Permisos::normalizarRol((string) $usuario->rol?->nombreRol);
        $puedeInventariar = $alcance->esAdministrador($usuario)
            || (in_array($rol, ['COORDINADOR', 'ASISTENTE'], true)
                && DB::table('usuario_permisos_bienes')
                    ->where('idUsuario', $usuario->idUsuario)
                    ->where('accion', 'inventariar')
                    ->where('permitido', true)
                    ->exists());

        if ($idContextual !== null) {
            $valido = filter_var($idContextual, FILTER_VALIDATE_INT) !== false && (int) $idContextual > 0;
            $inventario = $valido
                ? Inventario::query()->where('st_registro', true)->find((int) $idContextual)
                : null;
            $disponible = (bool) ($inventario && $inventario->sala
                && $alcance->estaEnAmbito($usuario, $inventario->sala));
            if (!$disponible) $idContextual = null;
        }

        return view('paginas.Minventario', [
            'idInventarioContextual' => $idContextual,
            'inventarioContextualDisponible' => $disponible,
            'puedeInventariar' => $puedeInventariar,
            'esAdministradorInventarios' => $alcance->esAdministrador($usuario),
        ]);
    }

    public function eliminarInventario(Request $request)
    {
        $idInventario = $request->input('idInventario', $request->input('id_inventario', $request->input('id')));
        $inventario = Inventario::query()->where('st_registro', true)->findOrFail($idInventario);
        $this->asegurarAccesoInventario($inventario);
        $this->asegurarInventarioNoAnulado($inventario);
        $sala = Sala::with(['programaEstudio', 'dependencia'])->findOrFail((int) $inventario->idSala);
        $this->asegurarProgramaOperativo($inventario);
        $this->autorizarOperacionInventario($sala);
        $inventario->update(['st_registro' => false]);

        return response()->json(['men' => 'Inventario desactivado con éxito.']);
    }
}

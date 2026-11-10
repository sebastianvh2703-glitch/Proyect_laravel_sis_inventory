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
use Illuminate\Http\Request;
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

        $usuario = Usuario::with('rol')->find((int) $idUsuario);

        return $usuario && $usuario->st_registro && $usuario->rol && $usuario->rol->st_registro
            ? $usuario
            : null;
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
            $ids = $this->idsProgramasPermitidos();
            $query->whereIn('idProgramaEstudio', $ids ?: [0]);
        }

        return $query;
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

    protected function validarResponsablesDelPrograma(Request $request): void
    {
        $idPrograma = (int) $request->idProgramaEstudio;
        $programa = Programa_Estudio::query()->where('st_registro', true)->findOrFail($idPrograma);

        $campos = [
            'idCoordinadorArea' => ['COORDINADOR DE AREA', 'COORDINADOR'],
            'idAsistenteAreaT1' => ['ASISTENTE DE SALA', 'ASISTENTE'],
            'idAsistenteAreaT2' => ['ASISTENTE DE SALA', 'ASISTENTE'],
        ];

        $hayResponsable = false;
        foreach ($campos as $campo => $rolesPermitidos) {
            $idPersonal = $request->input($campo);
            if ($idPersonal === null || $idPersonal === '') {
                continue;
            }

            $hayResponsable = true;
            $asignado = Usuario::query()
                ->where('usuarios.idPersonal', (int) $idPersonal)
                ->where('usuarios.st_registro', true)
                ->whereHas('personal', fn ($q) => $q->where('st_registro', true))
                ->whereHas('rol', function ($q) use ($rolesPermitidos) {
                    $q->where('st_registro', true)->whereIn('nombreRol', $rolesPermitidos);
                })
                ->whereHas('usuarioProgramaEstudios', function ($q) use ($idPrograma) {
                    $q->where('idProgramaEstudio', $idPrograma)->where('acceso', true);
                })
                ->exists();

            if (!$asignado) {
                abort(422, 'El responsable seleccionado debe tener un usuario activo, el rol correspondiente y acceso al programa de estudio.');
            }
        }

        if (!$hayResponsable) {
            abort(422, 'Debe seleccionar al menos un responsable: coordinador, asistente T1 o asistente T2.');
        }
    }

    protected function asegurarAccesoInventario(Inventario $inventario): void
    {
        $this->asegurarAccesoPrograma((int) $inventario->idProgramaEstudio);
    }

    public function listarInventarios(Request $request)
    {
        $query = Inventario::with([
            'programaEstudio',
            'sala',
            'coordinadorArea',
            'asistenteAreaT1',
            'asistenteAreaT2'
        ]);

        if ($request->filled('estado') && in_array($request->estado, ['ABIERTO', 'CERRADO', 'ANULADO'], true)) {
            $query->where('st_inventario', $request->estado);
        }

        $this->aplicarRestriccionProgramas($query);

        $inventarios = $query
            ->orderBy('fechaEntrega', 'desc')
            ->orderBy('idInventario', 'desc')
            ->get();

        return response()->json(['listar' => $inventarios]);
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

        if ($query->exists()) {
            return response()->json([
                'message' => 'Ya existe un inventario abierto en esta sala.',
            ], 422);
        }

        return null;
    }

    protected function copiarBienesDeSalaAlInventario(Inventario $inventario): void
    {
        $bienes = \App\Models\Bien::query()
            ->with(['grupo', 'tipo', 'estado', 'marca', 'modelo'])
            ->where('idSala', $inventario->idSala)
            ->where('st_registro', true)
            ->get();

        foreach ($bienes as $bien) {
            Detalle_Inventario::firstOrCreate(
                [
                    'idInventario' => $inventario->idInventario,
                    'idBien' => $bien->idBien,
                ],
                [
                    'idGrupo' => $bien->idGrupo,
                    'nombreGrupo' => $bien->grupo?->nombre,
                    'idTipo' => $bien->idTipo,
                    'nombreTipo' => $bien->tipo?->nombre,
                    'cbi' => $bien->cbi,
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
                    'st_registro' => true,
                ]
            );
        }
    }

    public function guardarInventario(StoreInventarioRequest $request)
    {
        $this->asegurarSalaDelPrograma((int) $request->idSala, (int) $request->idProgramaEstudio);
        $this->validarResponsablesDelPrograma($request);

        // Todo inventario nuevo inicia abierto; el cierre/anulación son acciones explícitas.
        try {
            $inventario = DB::transaction(function () use ($request) {
                // Bloquear la sala y volver a comprobar dentro de la transacción evita dos inventarios abiertos simultáneos.
                Sala::query()->where('idSala', $request->idSala)->lockForUpdate()->firstOrFail();
                $respuesta = $this->validarInventarioAbiertoPorSala((int) $request->idSala);
                if ($respuesta) {
                    return $respuesta;
                }

                // Serializa las altas de inventario para evitar calcular el mismo correlativo a la vez.
                $programaBloqueo = Programa_Estudio::query()
                    ->orderBy('idProgramaEstudio')
                    ->lockForUpdate()
                    ->first();

                if (!$programaBloqueo) {
                    throw new \RuntimeException('No hay programas de estudio para generar el correlativo.');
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

                $inventario = Inventario::create([
                    'idProgramaEstudio' => $request->idProgramaEstudio,
                    'idSala' => $request->idSala,
                    'serie' => $serieActual,
                    'numero' => $numeroActual,
                    'inventarioDRELM' => (bool) $request->boolean('inventarioDRELM'),
                    'idCoordinadorArea' => $request->idCoordinadorArea,
                    'idAsistenteAreaT1' => $request->idAsistenteAreaT1,
                    'idAsistenteAreaT2' => $request->idAsistenteAreaT2 ?: null,
                    'fechaEntrega' => $request->fechaEntrega ?: now()->toDateString(),
                    'observacion' => trim($request->observacion ?? ''),
                    'st_inventario' => 'ABIERTO',
                    'st_registro' => true,
                ]);

                $this->copiarBienesDeSalaAlInventario($inventario);

                return $inventario;
            });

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
        $inventario = Inventario::query()->where('st_registro', true)->with([
            'programaEstudio',
            'sala',
            'coordinadorArea',
            'asistenteAreaT1',
            'asistenteAreaT2'
        ])->findOrFail($id);

        $this->asegurarAccesoInventario($inventario);

        return response()->json(['inventario' => $inventario]);
    }

    public function actualizarInventario(UpdateInventarioRequest $request)
    {
        $id = $request->input('idInventario', $request->input('id_inventario', $request->input('id')));
        $inventario = Inventario::query()->where('st_registro', true)->findOrFail($id);
        $this->asegurarAccesoInventario($inventario);

        if ($inventario->st_inventario !== 'ABIERTO') {
            return response()->json(['message' => 'Solo se pueden modificar inventarios abiertos.'], 422);
        }

        if (!in_array((int) $inventario->idProgramaEstudio, Usuario::idsProgramasOperativosParaSesion((int) session('idUsuario')), true)) {
            abort(422, 'No se permiten operaciones en un inventario de un programa inactivo.');
        }

        // Autorizar también el programa destino, no solo el inventario original.
        $this->asegurarAccesoPrograma((int) $request->idProgramaEstudio);
        $this->asegurarSalaDelPrograma((int) $request->idSala, (int) $request->idProgramaEstudio);
        $this->validarResponsablesDelPrograma($request);

        if (($request->st_inventario ?? $inventario->st_inventario) === 'ABIERTO') {
            $respuesta = $this->validarInventarioAbiertoPorSala((int) $request->idSala, $inventario->idInventario);
            if ($respuesta) {
                return $respuesta;
            }
        }

        $inventario->update([
            'idProgramaEstudio' => $request->idProgramaEstudio,
            'idSala' => $request->idSala,
            'serie' => strtoupper(trim($request->serie)),
            'numero' => trim($request->numero),
            'inventarioDRELM' => (bool) $request->boolean('inventarioDRELM'),
            'idCoordinadorArea' => $request->idCoordinadorArea,
            'idAsistenteAreaT1' => $request->idAsistenteAreaT1,
            'idAsistenteAreaT2' => $request->idAsistenteAreaT2 ?: null,
            'fechaEntrega' => $request->fechaEntrega ?: ($inventario->fechaEntrega ?: now()->toDateString()),
            'observacion' => trim($request->observacion ?? ''),
            'st_inventario' => $inventario->st_inventario,
        ]);

        return response()->json(['men' => 'Inventario actualizado con éxito.']);
    }

    public function listarPersonalInventario(Request $request)
    {
        $idPrograma = $request->input('id_programa_estudio', $request->input('idProgramaEstudio'));
        $idSala = $request->input('id_sala', $request->input('idSala'));

        if (($idPrograma === null || $idPrograma === '') && $idSala !== null && $idSala !== '') {
            $sala = Sala::query()->where('st_registro', true)->find((int) $idSala);
            $idPrograma = $sala?->idProgramaEstudio;
        }

        $programaId = $idPrograma !== null && $idPrograma !== '' ? (int) $idPrograma : null;
        if ($programaId) {
            $this->asegurarAccesoPrograma($programaId);
            if (!in_array($programaId, Usuario::idsProgramasOperativosParaSesion((int) session('idUsuario')), true)) {
                abort(422, 'No se permiten operaciones en un programa inactivo.');
            }
        }

        $usuarios = Usuario::query()
            ->with(['personal', 'rol'])
            ->where('usuarios.st_registro', true)
            ->whereHas('personal', fn ($q) => $q->where('st_registro', true))
            ->whereHas('rol', fn ($q) => $q->where('st_registro', true))
            ->when($programaId, function ($query) use ($programaId) {
                $query->whereHas('usuarioProgramaEstudios', function ($q) use ($programaId) {
                    $q->where('idProgramaEstudio', $programaId)->where('acceso', true);
                });
            }, function ($query) {
                $query->whereRaw('1 = 0');
            })
            ->get();

        $normalizar = fn ($valor) => mb_strtoupper(trim((string) $valor));
        $coordinadores = $usuarios->filter(fn ($u) => in_array($normalizar($u->rol?->nombreRol), ['COORDINADOR DE AREA', 'COORDINADOR DE ÁREA', 'COORDINADOR'], true))
            ->pluck('personal')->filter()->unique('idPersonal')->values();
        $asistentes = $usuarios->filter(fn ($u) => in_array($normalizar($u->rol?->nombreRol), ['ASISTENTE DE SALA', 'ASISTENTE'], true))
            ->pluck('personal')->filter()->unique('idPersonal')->values();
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
            'idProgramaEstudio' => ['required', 'integer', 'exists:programa_estudios,idProgramaEstudio'],
            'idSala' => ['required', 'integer', 'exists:salas,idSala'],
        ]);

        $this->asegurarSalaDelPrograma((int) $request->idSala, (int) $request->idProgramaEstudio);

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
        $inventario = Inventario::query()->where('st_registro', true)->findOrFail($idInventario);
        $this->asegurarAccesoInventario($inventario);

        if ($inventario->st_inventario === 'ANULADO') {
            return response()->json(['message' => 'Un inventario anulado no puede cambiar de estado.'], 422);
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
            if (!in_array((int) $inventario->idProgramaEstudio, Usuario::idsProgramasOperativosParaSesion((int) session('idUsuario')), true)) {
                abort(422, 'No se puede reabrir un inventario de un programa inactivo.');
            }

            $usuario = $this->usuarioAutorizado();
            $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);

            if (!in_array($rol, ['ADMINISTRADOR', 'COORDINADOR'], true)) {
                abort(403, 'Solo el administrador o coordinador puede reabrir un inventario cerrado.');
            }

            $motivo = trim((string) $request->input('motivo_reapertura', ''));
            if (mb_strlen($motivo) < 10) {
                return response()->json(['message' => 'Indique un motivo de reapertura de al menos 10 caracteres.'], 422);
            }

            DB::transaction(function () use ($inventario, $motivo) {
                DB::table('inventario_reaperturas')->insert([
                    'idInventario' => $inventario->idInventario,
                    'idUsuario' => session('idUsuario'),
                    'estadoAnterior' => $inventario->st_inventario,
                    'motivo' => $motivo,
                    'fechaReapertura' => now(),
                    'pcTerminal' => request()->ip(),
                ]);

                $inventario->update(['st_inventario' => 'ABIERTO']);
            });
        } elseif ($request->st_inventario === 'ANULADO') {
            $motivoAnulacion = trim((string) $request->input('motivo_anulacion', ''));

            if (mb_strlen($motivoAnulacion) < 5) {
                return response()->json(['message' => 'Indique un motivo de anulación de al menos 5 caracteres.'], 422);
            }

            $inventario->update([
                'st_inventario' => 'ANULADO',
                'motivo_anulacion' => $motivoAnulacion,
            ]);
        } else {
            $inventario->update(['st_inventario' => $request->st_inventario]);
        }

        $mensaje = match ($request->st_inventario) {
            'ABIERTO' => 'Inventario reabierto correctamente.',
            'CERRADO' => 'Inventario cerrado correctamente.',
            'ANULADO' => 'Inventario anulado correctamente.',
            default => 'Estado del inventario actualizado.'
        };

        return response()->json(['men' => $mensaje]);
    }

    public function eliminarInventario(Request $request)
    {
        $idInventario = $request->input('idInventario', $request->input('id_inventario', $request->input('id')));
        $inventario = Inventario::query()->where('st_registro', true)->findOrFail($idInventario);
        $this->asegurarAccesoInventario($inventario);
        if (!in_array((int) $inventario->idProgramaEstudio, Usuario::idsProgramasOperativosParaSesion((int) session('idUsuario')), true)) {
            abort(422, 'No se permiten operaciones en un inventario de un programa inactivo.');
        }
        $inventario->update(['st_registro' => false]);

        return response()->json(['men' => 'Inventario desactivado con éxito.']);
    }
}

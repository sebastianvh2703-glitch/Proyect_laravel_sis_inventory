<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Models\Bien;
use App\Models\Estado;
use App\Models\Grupo;
use App\Models\Institucion;
use App\Models\Marca;
use App\Models\Modelo;
use App\Models\Programa_Estudio;
use App\Models\ReferenciaHistoricaBien;
use App\Models\Sala;
use App\Models\Tipo;
use App\Models\Usuario;
use App\Services\ImportadorBienesExcel;
use App\Services\NormalizadorImportacionBienes;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Throwable;

class ImportacionBienesController extends Controller
{
    private const PREVIEW_SESSION_KEY = 'importacion_bienes_preview';
    private const PREVIEW_TTL_MINUTES = 60;
    private const HOJAS_PILOTO_IMPORTABLES = [
        'lab 01 2026', 'Lab 02 2026', 'Lab 03 2026', 'OFICINA',
        'MODULO I', 'MODULO II', 'MODULO III',
    ];

    public function index()
    {
        $usuario = $this->usuarioAutorizado();
        $programas = Usuario::queryProgramasPermitidos(true)->orderBy('nombre')->get();
        $idsPrograma = $programas->pluck('idProgramaEstudio')->map(fn ($id) => (int) $id)->all();
        $salas = Sala::query()
            ->where('st_registro', true)
            ->whereNull('deleted_at')
            ->whereIn('idProgramaEstudio', $idsPrograma ?: [0])
            ->whereNull('idDependencia')
            ->orderBy('nombre')
            ->get(['idSala', 'idProgramaEstudio', 'nombre']);

        return view('paginas.MimportacionBienes', [
            'programas' => $programas,
            'salas' => $salas,
            'tipos' => Tipo::query()->where('st_registro', true)->whereNull('deleted_at')->orderBy('nombre')->get(['idTipo', 'nombre']),
            'estados' => Estado::query()->where('st_registro', true)->whereNull('deleted_at')->orderBy('nombre')->get(['idEstado', 'nombre']),
            'marcas' => Marca::query()->where('st_registro', true)->whereNull('deleted_at')->orderBy('nombre')->get(['idMarca', 'nombre']),
            'modelos' => Modelo::query()->where('st_registro', true)->whereNull('deleted_at')->orderBy('nombre')->get(['idModelo', 'idMarca', 'nombre']),
            'grupos' => Grupo::query()
                ->where('st_registro', true)
                ->whereNull('deleted_at')
                ->whereIn('idSala', $salas->pluck('idSala')->all() ?: [0])
                ->orderBy('nombre')
                ->get(['idGrupo', 'idSala', 'nombre']),
            'gruposParaRevision' => Grupo::withTrashed()
                ->whereIn('idSala', $salas->pluck('idSala')->all() ?: [0])
                ->orderBy('nombre')
                ->get(['idGrupo', 'idSala', 'nombre', 'st_registro', 'deleted_at']),
            'preview' => $this->cargarPreviewActual($usuario),
            'resultado' => session('importacion_bienes_resultado'),
            'puedeCrearCatalogos' => [
                'tipo' => Permisos::puedeEditarCatalogo('tipo', (int) $usuario->idUsuario),
                'marca' => Permisos::puedeEditarCatalogo('marca', (int) $usuario->idUsuario),
                'modelo' => Permisos::puedeEditarCatalogo('modelo', (int) $usuario->idUsuario),
            ],
            'urlCrearCatalogo' => route('importacion-bienes.catalogo.agregar'),
        ]);
    }

    public function crearCatalogo(Request $request)
    {
        $usuario = $this->usuarioAutorizado();
        $datos = $request->validate([
            'catalogo' => ['required', 'in:tipo,marca,modelo'],
            'nombre' => ['required', 'string', 'max:60'],
            'idMarca' => ['required_if:catalogo,modelo', 'nullable', 'integer', 'min:1'],
        ]);
        $catalogo = $datos['catalogo'];
        abort_unless(Permisos::puedeEditarCatalogo($catalogo, (int) $usuario->idUsuario), 403, 'No tienes permiso para modificar este catálogo.');

        $nombre = preg_replace('/\\s+/u', ' ', trim($datos['nombre']));
        if (!is_string($nombre) || $nombre === '') {
            throw ValidationException::withMessages(['nombre' => 'Ingrese un nombre válido para el catálogo.']);
        }

        $campoAusencia = $catalogo === 'marca' ? 'marca' : ($catalogo === 'modelo' ? 'modelo' : null);
        if ($campoAusencia !== null && $this->normalizadorImportacion()->normalizarAusencia($campoAusencia, $nombre) === null) {
            throw ValidationException::withMessages(['nombre' => 'El valor indicado representa ausencia y no se registra en el catálogo.']);
        }

        $idMarca = null;
        if ($catalogo === 'modelo') {
            $marca = Marca::query()->where('st_registro', true)->whereNull('deleted_at')->findOrFail((int) $datos['idMarca']);
            $idMarca = (int) $marca->idMarca;
        }

        $modelo = match ($catalogo) {
            'tipo' => Tipo::class,
            'marca' => Marca::class,
            'modelo' => Modelo::class,
        };
        $idCampo = match ($catalogo) {
            'tipo' => 'idTipo',
            'marca' => 'idMarca',
            'modelo' => 'idModelo',
        };

        try {
            $resultado = DB::transaction(function () use ($modelo, $catalogo, $nombre, $idMarca, $idCampo) {
                $normalizador = $this->normalizadorImportacion();
                $existentes = $modelo::withTrashed()->lockForUpdate()->get();
                if ($catalogo === 'modelo') {
                    $existentes = $existentes->where('idMarca', $idMarca);
                }
                $coincidencias = $existentes->filter(fn ($item) =>
                    $normalizador->normalizarTextoComparacion((string) $item->nombre, $catalogo === 'tipo' ? 'tipo' : $catalogo)
                    === $normalizador->normalizarTextoComparacion($nombre, $catalogo === 'tipo' ? 'tipo' : $catalogo)
                )->values();

                if ($coincidencias->count() > 1) {
                    return ['conflicto' => 'Hay más de una coincidencia normalizada; revise el catálogo antes de continuar.'];
                }
                if ($coincidencias->count() === 1) {
                    $existente = $coincidencias->first();
                    if (!$existente->st_registro || $existente->deleted_at !== null) {
                        return ['conflicto' => 'Existe una coincidencia inactiva o eliminada. No se reactivó automáticamente.'];
                    }

                    return ['item' => ['id' => (int) $existente->{$idCampo}, 'nombre' => $existente->nombre, 'idMarca' => $existente->idMarca ? (int) $existente->idMarca : null], 'creado' => false];
                }

                $sugerencia = $normalizador->sugerirCatalogo(
                    $nombre,
                    $existentes,
                    'nombre',
                    $catalogo === 'tipo' ? 'tipo' : $catalogo
                );
                if (in_array($sugerencia['estado'], ['aproximada', 'ambigua'], true)) {
                    return ['conflicto' => 'Existe una coincidencia aproximada o ambigua. Seleccione el registro correcto o revise el catálogo antes de crear otro.'];
                }

                $atributos = ['nombre' => $nombre, 'st_registro' => true];
                if ($catalogo === 'modelo') {
                    $atributos['idMarca'] = $idMarca;
                }
                $creado = $modelo::create($atributos);

                return ['item' => ['id' => (int) $creado->{$idCampo}, 'nombre' => $creado->nombre, 'idMarca' => $creado->idMarca ? (int) $creado->idMarca : null], 'creado' => true];
            });
        } catch (QueryException) {
            return response()->json(['message' => 'No se pudo agregar el elemento. Verifique si ya existe en el catálogo.'], 409);
        }

        if (isset($resultado['conflicto'])) {
            return response()->json(['message' => $resultado['conflicto']], 409);
        }

        return response()->json($resultado, $resultado['creado'] ? 201 : 200);
    }

    public function previsualizar(Request $request, ImportadorBienesExcel $importador)
    {
        $usuario = $this->usuarioAutorizado();
        $datos = $request->validate([
            'idProgramaEstudio' => ['required', 'integer'],
            'archivo' => ['required', 'file', 'mimes:xlsx', 'max:20480'],
        ]);

        $programa = $this->programaOperativoAutorizado((int) $datos['idProgramaEstudio'], $usuario);
        try {
            $paquete = $importador->leer($request->file('archivo')->getRealPath());
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['archivo' => $e->getMessage()]);
        }
        foreach ($paquete['resumenHojas'] as $nombreHoja => &$resumen) {
            $resumen['importable'] = in_array($nombreHoja, self::HOJAS_PILOTO_IMPORTABLES, true);
        }
        unset($resumen);
        $paquete['filas'] = array_values(array_filter(
            $paquete['filas'],
            fn (array $fila) => in_array($fila['hojaOrigen'], self::HOJAS_PILOTO_IMPORTABLES, true)
        ));
        $paquete['totalNumeradas'] = array_sum(array_map(
            fn (string $hoja) => (int) ($paquete['resumenHojas'][$hoja]['filasNumeradas'] ?? 0),
            self::HOJAS_PILOTO_IMPORTABLES
        ));
        $paquete['idProgramaEstudio'] = (int) $programa->idProgramaEstudio;
        $paquete['usuarioId'] = (int) $usuario->idUsuario;
        $this->agregarIndicadoresDuplicados($paquete['filas']);
        $this->agregarSugerenciasCatalogo($paquete['filas']);

        $token = Str::random(64);
        $ruta = "importacion-bienes/previews/{$token}.json";
        try {
            $json = json_encode($paquete, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('No se pudo preparar la vista previa del archivo.', previous: $e);
        }

        if (!Storage::disk('local')->put($ruta, $json)) {
            throw new RuntimeException('No se pudo guardar la vista previa temporal. No se importaron bienes.');
        }

        $anterior = session(self::PREVIEW_SESSION_KEY);
        session()->put(self::PREVIEW_SESSION_KEY, [
            'token' => $token,
            'usuarioId' => (int) $usuario->idUsuario,
            'creadoEn' => now()->timestamp,
        ]);
        $this->eliminarPreviewPropio($anterior, (int) $usuario->idUsuario);

        return redirect()->route('importacion-bienes.index')->with('success', 'Vista previa lista. Revise y resuelva todas las filas antes de importar.');
    }

    public function importar(Request $request)
    {
        $usuario = $this->usuarioAutorizado();
        $datos = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'filas_json' => ['required', 'string'],
            'resoluciones_json' => ['nullable', 'string'],
        ]);
        $preview = $this->obtenerPreviewAutorizado($datos['token'], $usuario);
        $programasPermitidos = Usuario::queryProgramasPermitidos(true)->get(['idProgramaEstudio', 'nombre'])->keyBy('idProgramaEstudio');
        $idsProgramasPermitidos = $programasPermitidos->keys()->map(fn ($id) => (int) $id)->all();
        $salasPermitidas = Sala::query()->where('st_registro', true)->whereNull('deleted_at')
            ->whereIn('idProgramaEstudio', $idsProgramasPermitidos ?: [0])->whereNull('idDependencia')
            ->get(['idSala', 'idProgramaEstudio', 'nombre'])->keyBy('idSala');
        $gruposPermitidos = Grupo::query()->where('st_registro', true)->whereNull('deleted_at')->whereIn('idSala', $salasPermitidas->keys()->all() ?: [0])->get(['idGrupo', 'idSala', 'nombre'])->keyBy('idGrupo');
        $tiposPermitidos = Tipo::query()->where('st_registro', true)->whereNull('deleted_at')->get(['idTipo', 'nombre'])->keyBy('idTipo');
        $estadosPermitidos = Estado::query()->where('st_registro', true)->whereNull('deleted_at')->get(['idEstado', 'nombre'])->keyBy('idEstado');
        $marcasPermitidas = Marca::query()->where('st_registro', true)->whereNull('deleted_at')->get(['idMarca', 'nombre'])->keyBy('idMarca');
        $modelosPermitidos = Modelo::query()->where('st_registro', true)->whereNull('deleted_at')->get(['idModelo', 'idMarca', 'nombre'])->keyBy('idModelo');

        try {
            $filasEnviadas = json_decode($datos['filas_json'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['filas_json' => 'La revisión de filas no tiene un formato válido.']);
        }

        if (!is_array($filasEnviadas)) {
            throw ValidationException::withMessages(['filas_json' => 'La revisión de filas no tiene un formato válido.']);
        }

        try {
            $resoluciones = json_decode($datos['resoluciones_json'] ?? '{}', true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['resoluciones_json' => 'Las resoluciones de bienes repetidos no tienen un formato válido.']);
        }
        if (!is_array($resoluciones)) {
            throw ValidationException::withMessages(['resoluciones_json' => 'Las resoluciones de bienes repetidos no tienen un formato válido.']);
        }

        $filasFuente = collect($preview['filas'])->keyBy('key');
        $clavesEsperadas = $filasFuente->keys()->sort()->values()->all();
        $clavesEnviadas = collect(array_keys($filasEnviadas))->map('strval')->sort()->values()->all();
        if ($clavesEsperadas !== $clavesEnviadas || count($filasEnviadas) !== count($filasFuente)) {
            throw ValidationException::withMessages(['filas_json' => 'La vista previa cambió o está incompleta. Genere una nueva vista previa.']);
        }

        $resolucionesPendientes = $this->complementarFilasCompartidas(
            $filasFuente, $filasEnviadas, $resoluciones, $salasPermitidas, $gruposPermitidos
        );
        $aptas = [];
        $gruposPendientes = [];
        $resultado = [
            'detectadas' => (int) ($preview['totalNumeradas'] ?? count($filasFuente)),
            'filasReconocidas' => count($filasFuente),
            'creados' => 0, 'duplicados' => 0, 'excluidos' => 0, 'errores' => 0,
            'observaciones' => 0,
            'gruposCreados' => 0, 'gruposReutilizados' => 0,
            'bienesAsignadosGrupo' => 0, 'bienesSinGrupo' => 0, 'gruposPendientesRevision' => 0,
            'noProcesables' => max(0, (int) ($preview['totalNumeradas'] ?? count($filasFuente)) - count($filasFuente)),
            'detalle' => [],
            'programa' => $programasPermitidos->count() === 1 ? $programasPermitidos->first()->nombre : 'programas autorizados',
        ];
        $trazabilidad = [];
        $marcarFila = function (string $clave, string $estado, string $motivo, ?int $idBien = null) use (&$trazabilidad): void {
            if (!isset($trazabilidad[$clave])) return;
            $trazabilidad[$clave]['estado'] = $estado;
            $trazabilidad[$clave]['motivo'] = $motivo;
            $trazabilidad[$clave]['idBien'] = $idBien;
        };
        foreach ($filasFuente as $clave => $fila) {
            $entrada = $filasEnviadas[$clave];
            $origen = "{$fila['hojaOrigen']} · fila {$fila['filaOrigen']}";
            $incluida = is_array($entrada) && filter_var($entrada['incluir'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $trazabilidad[$clave] = [
                'clave' => (string) $clave,
                'origen' => $origen,
                'hoja' => (string) $fila['hojaOrigen'],
                'bloque' => (int) ($fila['bloqueOrigen'] ?? 0),
                'fila' => (int) $fila['filaOrigen'],
                'incluir' => $incluida,
                'estado' => $incluida ? 'incluida' : 'excluida_por_usuario',
                'motivo' => $incluida ? 'Incluida para validación e importación.' : 'Excluida por el usuario antes de confirmar.',
                'idBien' => null,
            ];
            if (!is_array($entrada)) {
                $resultado['errores']++;
                $marcarFila((string) $clave, 'rechazada_por_validacion', 'La fila enviada tiene un formato inválido.');
                $resultado['detalle'][] = ['origen' => $origen, 'categoria' => 'error', 'motivo' => 'La fila enviada tiene un formato inválido.'];
                continue;
            }
            if (!filter_var($entrada['incluir'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $resultado['excluidos']++;
                continue;
            }

            if (isset($resolucionesPendientes[$clave])) {
                $resultado['observaciones']++;
                $marcarFila((string) $clave, 'pendiente_de_resolucion', 'Falta confirmar la sala o los grupos del bien compartido.');
                $resultado['detalle'][] = [
                    'origen' => $origen,
                    'categoria' => 'advertencia',
                    'motivo' => 'Este bien repetido queda pendiente de resolver su sala o sus grupos; no se importó.',
                ];
                continue;
            }

            // El contexto de grupo procede del archivo guardado en la vista previa,
            // nunca de un nombre enviado por el navegador.
            if (!empty($fila['grupoDetectado'])) {
                $entrada['idGrupo'] = null;
            }

            $entrada['idProgramaEstudio'] ??= (int) ($preview['idProgramaEstudio'] ?? 0);

            if ($fila['esRotuloGrupo'] ?? $fila['esRotuloMaquina'] ?? false) {
                $resultado['errores']++;
                $marcarFila((string) $clave, 'rechazada_por_validacion', 'El rótulo de grupo no representa un bien individual.');
                $resultado['detalle'][] = ['origen' => $origen, 'categoria' => 'error', 'motivo' => 'El rótulo de grupo no representa un bien individual.'];
                continue;
            }

            if (!empty($fila['conflictoBienExistente'])) {
                $resultado['errores']++;
                $marcarFila((string) $clave, 'rechazada_por_validacion', 'Los identificadores originales corresponden a bienes distintos.');
                $resultado['detalle'][] = [
                    'origen' => $origen,
                    'categoria' => 'revision',
                    'motivo' => 'Los identificadores originales corresponden a bienes distintos; no se importó ni modificó ningún registro.',
                ];
                continue;
            }
            if (!empty($fila['idBienExistente'])) {
                $resultado['duplicados']++;
                $coincidencias = [];
                if (!empty($fila['idBienExistenteCbi'])) $coincidencias[] = 'CBI';
                if (!empty($fila['idBienExistentePatrimonial'])) $coincidencias[] = 'código patrimonial';
                $resultado['detalle'][] = [
                    'origen' => $origen,
                    'categoria' => 'duplicado',
                    'motivo' => 'Ya registrado: el ' . implode(' y ', $coincidencias)
                        . " original corresponde al bien ID {$fila['idBienExistente']}; no se importó ni modificó.",
                ];
                $marcarFila((string) $clave, 'ya_registrada', 'El identificador original ya pertenece a un bien; no se modificó.', (int) $fila['idBienExistente']);
                continue;
            }

            if (!empty($fila['grupoDetectado']) && mb_strlen((string) $fila['grupoDetectado']) > 60) {
                $gruposPendientes[$this->claveGrupo((int) ($entrada['idSala'] ?? 0), (string) $fila['grupoDetectado'])] = true;
                $resultado['errores']++;
                $marcarFila((string) $clave, 'rechazada_por_validacion', 'El nombre del grupo detectado supera 60 caracteres.');
                $resultado['detalle'][] = ['origen' => $origen, 'categoria' => 'error', 'motivo' => 'El nombre del grupo detectado supera 60 caracteres.'];
                continue;
            }

            try {
                $valores = $this->normalizarValoresEnviados($entrada['valores'] ?? null, $fila);
            } catch (ValidationException $e) {
                if (!empty($fila['grupoDetectado'])) {
                    $gruposPendientes[$this->claveGrupo((int) ($entrada['idSala'] ?? 0), (string) $fila['grupoDetectado'])] = true;
                }
                $resultado['errores']++;
                $motivo = implode(' ', collect($e->errors())->flatten()->unique()->all());
                $marcarFila((string) $clave, 'rechazada_por_validacion', $motivo);
                $resultado['detalle'][] = ['origen' => $origen, 'categoria' => 'error', 'motivo' => $motivo];
                continue;
            }
            $ids = $this->validarRelacionesFila($entrada, $fila, $valores, $usuario, [
                'programas' => $programasPermitidos, 'salas' => $salasPermitidas, 'grupos' => $gruposPermitidos,
                'tipos' => $tiposPermitidos, 'estados' => $estadosPermitidos, 'marcas' => $marcasPermitidas,
                'modelos' => $modelosPermitidos,
            ]);
            if ($ids['errores'] !== []) {
                if (!empty($fila['grupoDetectado'])) {
                    $gruposPendientes[$this->claveGrupo((int) ($ids['idSala'] ?? 0), (string) $fila['grupoDetectado'])] = true;
                }
                $resultado['errores']++;
                $motivo = implode(' ', $ids['errores']);
                $marcarFila((string) $clave, 'rechazada_por_validacion', $motivo);
                $resultado['detalle'][] = ['origen' => $origen, 'categoria' => 'error', 'motivo' => $motivo];
                continue;
            }

            $avisos = $this->observacionesFila($fila);
            $confirmada = $entrada['confirmarObservaciones'] ?? false;
            if (!is_bool($confirmada)) {
                $resultado['errores']++;
                $marcarFila((string) $clave, 'rechazada_por_validacion', 'La confirmación de observaciones tiene un formato inválido.');
                $resultado['detalle'][] = ['origen' => $origen, 'categoria' => 'error', 'motivo' => 'La confirmación de observaciones tiene un formato inválido.'];
                continue;
            }
            if ($avisos !== [] && !$confirmada) {
                if (!empty($fila['grupoDetectado'])) {
                    $gruposPendientes[$this->claveGrupo((int) ($ids['idSala'] ?? 0), (string) $fila['grupoDetectado'])] = true;
                }
                $resultado['observaciones']++;
                $motivo = implode(' ', $avisos);
                $marcarFila((string) $clave, 'pendiente_de_confirmacion', $motivo);
                $resultado['detalle'][] = ['origen' => $origen, 'categoria' => 'observacion', 'motivo' => $motivo];
                continue;
            }

            $solicitudesGrupo = $entrada['_gruposResolucion'] ?? null;
            $solicitudesGrupo = is_array($solicitudesGrupo)
                ? $solicitudesGrupo
                : [[
                    'nombre' => !empty($fila['grupoDetectado']) ? (string) $fila['grupoDetectado'] : null,
                    'idGrupo' => $ids['idGrupo'],
                ]];
            $aptas[] = [
                'clave' => (string) $clave,
                'fila' => $fila,
                'valores' => $valores,
                'ids' => $ids,
                'grupoNombre' => isset($entrada['_gruposResolucion']) ? null : (!empty($fila['grupoDetectado']) ? (string) $fila['grupoDetectado'] : null),
                'gruposSolicitados' => $solicitudesGrupo,
            ];
        }

        [$aptas, $conflictosCompartidos] = $this->consolidarBienesCompartidos($aptas);
        foreach ($conflictosCompartidos as $conflicto) {
            if (($conflicto['categoria'] ?? null) === 'advertencia') {
                $resultado['observaciones']++;
                $marcarFila((string) ($conflicto['clave'] ?? ''), 'pendiente_de_resolucion', (string) $conflicto['motivo']);
            } else {
                $resultado['errores']++;
                $marcarFila((string) ($conflicto['clave'] ?? ''), 'rechazada_por_validacion', (string) $conflicto['motivo']);
            }
            $resultado['detalle'][] = $conflicto;
        }
        $duplicados = $this->duplicadosCbi($aptas);
        $filasParaInsertar = [];
        foreach ($aptas as $registro) {
            if (isset($duplicados[$registro['clave']])) {
                $resultado['duplicados']++;
                $esRegistrado = str_starts_with(mb_strtolower($duplicados[$registro['clave']]), 'ya registrado:');
                $filasOrigen = $registro['filasCompartidas'] ?? [$registro['fila']];
                foreach ($filasOrigen as $filaOrigen) {
                    $marcarFila((string) ($filaOrigen['key'] ?? $registro['clave']), $esRegistrado ? 'ya_registrada' : 'rechazada_por_validacion', $duplicados[$registro['clave']]);
                }
                $resultado['detalle'][] = [
                    'origen' => "{$registro['fila']['hojaOrigen']} · fila {$registro['fila']['filaOrigen']}",
                    'categoria' => 'duplicado', 'motivo' => $duplicados[$registro['clave']],
                ];
                continue;
            }
            $filasParaInsertar[] = $registro;
        }

        if ($filasParaInsertar === []) {
            $resultado['gruposPendientesRevision'] = count($gruposPendientes);
            $resultado['trazabilidad'] = array_values($trazabilidad);
            $resultado['conciliacionFilas'] = $this->resumirTrazabilidad($resultado['trazabilidad']);
            $resultado['mensaje'] = 'No hay filas aptas para importar. Revise el detalle; no se guardaron bienes.';

            return redirect()->route('importacion-bienes.index')->with('importacion_bienes_resultado', $resultado);
        }

        $marcaImportacion = $this->reclamarVistaPrevia($datos['token']);

        try {
            $resumenTransaccion = DB::transaction(function () use ($filasParaInsertar) {
                $resumen = [
                    'creados' => 0, 'duplicados' => 0, 'errores' => 0, 'detalle' => [],
                    'gruposCreados' => [], 'gruposReutilizados' => [], 'bienesAsignadosGrupo' => 0, 'asociacionesNuevas' => 0,
                    'bienesSinGrupo' => 0, 'gruposPendientes' => [], 'trazabilidad' => [],
                ];
                $idsProgramas = collect($filasParaInsertar)->pluck('ids.idProgramaEstudio')->unique()->values();
                $idsInstituciones = Programa_Estudio::query()
                    ->whereIn('idProgramaEstudio', $idsProgramas)
                    ->orderBy('idInstitucion')
                    ->pluck('idInstitucion')
                    ->unique()
                    ->values();
                foreach ($idsInstituciones as $idInstitucion) {
                    Institucion::query()->whereKey($idInstitucion)->lockForUpdate()->firstOrFail();
                }
                foreach ($filasParaInsertar as $registro) {
                    $fila = $registro['fila'];
                    $v = $registro['valores'];
                    $ids = $registro['ids'];
                    try {
                        $resultadoFila = DB::transaction(function () use ($fila, $v, $ids, $registro) {
                            $sala = Sala::query()->where('st_registro', true)->whereNull('deleted_at')
                                ->where('idProgramaEstudio', $ids['idProgramaEstudio'])->lockForUpdate()->findOrFail($ids['idSala']);
                            $cbiNormalizado = $this->normalizarCbiParaUnicidad($v['cbi']);
                            if ($cbiNormalizado !== null && Bien::withTrashed()
                                ->whereRaw('UPPER(TRIM(cbi)) = ?', [$cbiNormalizado])
                                ->lockForUpdate()->exists()) {
                                throw new CbiDuplicadoException('El CBI ya existe.');
                            }
                            $patrimonialNormalizado = $this->normalizarCodigoPatrimonial($v['codigoPatrimonial'] ?? null);
                            if ($patrimonialNormalizado !== null && Bien::withTrashed()
                                ->whereRaw('UPPER(TRIM(codigoPatrimonial)) = ?', [$patrimonialNormalizado])
                                ->lockForUpdate()->exists()) {
                                throw new CbiDuplicadoException('El código patrimonial ya existe.');
                            }

                            $grupo = null;
                            $grupoCreado = false;
                            if ($registro['grupoNombre'] !== null) {
                                [$grupo, $grupoCreado] = $this->obtenerOCrearGrupoImportacion((int) $sala->idSala, $registro['grupoNombre']);
                            } elseif ($ids['idGrupo'] !== null) {
                                $grupo = Grupo::query()->where('idSala', $sala->idSala)->where('st_registro', true)
                                    ->whereNull('deleted_at')->lockForUpdate()->find($ids['idGrupo']);
                                if (!$grupo) {
                                    throw new GrupoImportacionNoDisponibleException('El grupo elegido ya no está activo dentro de la sala.');
                                }
                            }

                            $grupos = $grupo ? [(int) $grupo->idGrupo => $grupo] : [];
                            $gruposCreados = ($grupo && $grupoCreado) ? [(int) $grupo->idGrupo => true] : [];
                            foreach (($registro['gruposSolicitados'] ?? []) as $solicitado) {
                                if (!empty($solicitado['nombre'])) {
                                    [$grupoAdicional, $creadoAdicional] = $this->obtenerOCrearGrupoImportacion((int) $sala->idSala, $solicitado['nombre']);
                                    if ($creadoAdicional) $gruposCreados[(int) $grupoAdicional->idGrupo] = true;
                                } elseif (!empty($solicitado['idGrupo'])) {
                                    $grupoAdicional = Grupo::query()->where('idSala', $sala->idSala)->where('st_registro', true)
                                        ->whereNull('deleted_at')->lockForUpdate()->find($solicitado['idGrupo']);
                                    if (!$grupoAdicional) throw new GrupoImportacionNoDisponibleException('El grupo elegido ya no estÃ¡ activo dentro de la sala.');
                                } else {
                                    continue;
                                }
                                $grupos[(int) $grupoAdicional->idGrupo] = $grupoAdicional;
                            }
                            $grupoIds = array_keys($grupos);

                            $bien = Bien::create([
                                'idSala' => $sala->idSala, 'idGrupo' => count($grupoIds) === 1 ? $grupoIds[0] : null, 'idTipo' => $ids['idTipo'],
                                'idEstado' => $ids['idEstado'], 'idMarca' => $ids['idMarca'], 'idModelo' => $ids['idModelo'],
                                'cbi' => $cbiNormalizado === null ? null : $v['cbi'],
                                'codigoPatrimonial' => $patrimonialNormalizado === null ? null : $v['codigoPatrimonial'],
                                'descripcion' => trim($v['descripcion']), 'serieMedida' => $v['serieMedida'] === '' ? null : $v['serieMedida'],
                                'color' => $v['color'] === '' ? null : $v['color'],
                                'otrasEspecificaciones' => $v['otrasEspecificaciones'] === '' ? null : $v['otrasEspecificaciones'],
                                'st_registro' => true,
                            ]);
                            $bien->grupos()->sync($grupoIds);
                            $fuentesReferencias = $registro['referenciasCompartidas'] ?? [[
                                'fila' => $fila, 'referencias' => $v['referencias'],
                            ]];
                            foreach ($fuentesReferencias as $fuente) {
                                foreach ($fuente['referencias'] as $anio => $valor) {
                                    if ($valor === null || $valor === '') continue;
                                    $valor = $this->normalizadorImportacion()->normalizarAusencia('referencia', (string) $valor);
                                    if ($valor === null) continue;
                                    ReferenciaHistoricaBien::create([
                                        'idBien' => $bien->idBien, 'anioReferencia' => (int) $anio,
                                        'valorOriginal' => (string) $valor,
                                        'hojaOrigen' => $fuente['fila']['hojaOrigen'],
                                        'filaOrigen' => (int) $fuente['fila']['filaOrigen'],
                                    ]);
                                }
                            }

                            return ['idBien' => (int) $bien->idBien, 'idGrupos' => $grupoIds, 'gruposCreados' => array_keys($gruposCreados)];
                        });
                    } catch (GrupoImportacionNoDisponibleException $e) {
                        $resumen['errores']++;
                        if ($registro['grupoNombre'] !== null) {
                            $resumen['gruposPendientes'][$this->claveGrupo((int) $ids['idSala'], $registro['grupoNombre'])] = true;
                        }
                        $resumen['detalle'][] = [
                            'origen' => "{$fila['hojaOrigen']} · fila {$fila['filaOrigen']}",
                            'categoria' => 'error', 'motivo' => $e->getMessage(),
                        ];
                        foreach ($registro['filasCompartidas'] ?? [$fila] as $filaOrigen) {
                            $resumen['trazabilidad'][(string) ($filaOrigen['key'] ?? $registro['clave'])] = [
                                'estado' => 'rechazada_por_validacion', 'motivo' => $e->getMessage(), 'idBien' => null,
                            ];
                        }
                        continue;
                    } catch (CbiDuplicadoException|QueryException $e) {
                        if ($e instanceof QueryException && !$this->esViolacionUnicaCbi($e)) {
                            throw $e;
                        }
                        $resumen['duplicados']++;
                        $resumen['detalle'][] = [
                            'origen' => "{$fila['hojaOrigen']} · fila {$fila['filaOrigen']}",
                            'categoria' => 'duplicado', 'motivo' => 'El CBI ya existe o fue registrado concurrentemente; revise el registro antes de reintentar.',
                        ];
                        foreach ($registro['filasCompartidas'] ?? [$fila] as $filaOrigen) {
                            $resumen['trazabilidad'][(string) ($filaOrigen['key'] ?? $registro['clave'])] = [
                                'estado' => 'ya_registrada', 'motivo' => 'El CBI ya existe o fue registrado concurrentemente; no se creó otro bien.', 'idBien' => null,
                            ];
                        }
                        continue;
                    }
                    $resumen['creados']++;
                    $filasOrigenResultado = $registro['filasCompartidas'] ?? [$fila];
                    foreach ($filasOrigenResultado as $indiceOrigen => $filaOrigen) {
                        $claveOrigen = (string) ($filaOrigen['key'] ?? $registro['clave']);
                        $esAparicionAdicional = count($filasOrigenResultado) > 1 && $indiceOrigen > 0;
                        $resumen['trazabilidad'][$claveOrigen] = [
                            'estado' => $esAparicionAdicional ? 'consolidada_con_otro_bien' : 'importada_correctamente',
                            'motivo' => $esAparicionAdicional
                                ? 'Esta aparición se consolidó con otra fila en el bien único importado.'
                                : (count($filasOrigenResultado) > 1 ? 'Fila principal de un conjunto consolidado en un único bien.' : 'Bien creado correctamente.'),
                            'idBien' => (int) $resultadoFila['idBien'],
                        ];
                    }
                    if (count($registro['filasCompartidas'] ?? []) > 1) {
                        $origenes = array_map(fn ($origen) =>
                            "{$origen['hojaOrigen']} fila {$origen['filaOrigen']}",
                            $registro['filasCompartidas']
                        );
                        $campos = $registro['camposComplementados'] ?? [];
                        $motivo = 'Las filas ' . implode(', ', $origenes)
                            . ' se consolidaron en un solo bien; se conservaron sus asociaciones de grupo y la trazabilidad de sus referencias.';
                        if (array_key_exists('otrasEspecificaciones', $registro['atributosResueltos'] ?? [])) {
                            $conservado = $registro['atributosResueltos']['otrasEspecificaciones'];
                            $motivo .= $conservado === ''
                                ? ' Se resolvieron las otras especificaciones dejando el dato vacío.'
                                : ' Se resolvieron las otras especificaciones; se conservó: ' . $conservado . '.';
                        }
                        if ($campos !== []) {
                            $motivo .= ' Se completaron datos ausentes: ' . implode(', ', $campos) . '.';
                        }
                        $resumen['detalle'][] = [
                            'origen' => implode(', ', $origenes),
                            'categoria' => 'informacion',
                            'motivo' => $motivo,
                        ];
                    }
                    if ($resultadoFila['idGrupos'] !== []) {
                        $resumen['bienesAsignadosGrupo']++;
                        $resumen['asociacionesNuevas'] += count($resultadoFila['idGrupos']);
                        foreach ($resultadoFila['idGrupos'] as $idGrupoResultado) {
                            if (in_array($idGrupoResultado, $resultadoFila['gruposCreados'], true)) {
                                $resumen['gruposCreados'][$idGrupoResultado] = true;
                            } elseif (!isset($resumen['gruposCreados'][$idGrupoResultado])) {
                                $resumen['gruposReutilizados'][$idGrupoResultado] = true;
                            }
                        }
                    } else {
                        $resumen['bienesSinGrupo']++;
                    }
                }
                return $resumen;
            }, 3);
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['importacion' => 'Falló una escritura y se revirtió toda la transacción. La vista quedó bloqueada para evitar duplicados; revise los registros antes de volver a cargar.']);
        }

        $resultado['creados'] = $resumenTransaccion['creados'];
        $resultado['duplicados'] += $resumenTransaccion['duplicados'];
        $resultado['errores'] += $resumenTransaccion['errores'];
        $resultado['detalle'] = array_merge($resultado['detalle'], $resumenTransaccion['detalle']);
        $resultado['gruposCreados'] = count($resumenTransaccion['gruposCreados']);
        $resultado['gruposReutilizados'] = count($resumenTransaccion['gruposReutilizados']);
        $resultado['bienesAsignadosGrupo'] = $resumenTransaccion['bienesAsignadosGrupo'];
        $resultado['asociacionesNuevas'] = $resumenTransaccion['asociacionesNuevas'];
        $resultado['bienesSinGrupo'] = $resumenTransaccion['bienesSinGrupo'];
        $resultado['gruposPendientesRevision'] = count(array_unique(array_merge(
            array_keys($gruposPendientes), array_keys($resumenTransaccion['gruposPendientes'])
        )));
        foreach ($resumenTransaccion['trazabilidad'] as $clave => $destino) {
            $marcarFila((string) $clave, $destino['estado'], $destino['motivo'], $destino['idBien']);
        }
        $resultado['trazabilidad'] = array_values($trazabilidad);
        $resultado['conciliacionFilas'] = $this->resumirTrazabilidad($resultado['trazabilidad']);
        $resultado['bienesUnicosIdentificados'] = count($filasParaInsertar);
        $resultado['aparicionesConsolidadas'] = array_sum(array_map(
            fn (array $registro) => max(0, count($registro['filasCompartidas'] ?? []) - 1),
            $filasParaInsertar
        ));

        $tokenPreview = session(self::PREVIEW_SESSION_KEY);
        $rutaPreview = $this->rutaPreview((string) ($tokenPreview['token'] ?? ''));
        if ($rutaPreview && Storage::disk('local')->delete($rutaPreview)) {
            Storage::disk('local')->delete($marcaImportacion);
        }
        session()->forget(self::PREVIEW_SESSION_KEY);

        $resultado['mensaje'] = $resultado['creados'] > 0
            ? 'Importación parcial completada. Las filas no aptas no se guardaron.'
            : 'No se crearon bienes; consulte el detalle de filas omitidas.';

        return redirect()->route('importacion-bienes.index')->with('importacion_bienes_resultado', $resultado);
    }

    public function cancelar()
    {
        $usuario = $this->usuarioAutorizado();
        $actual = session(self::PREVIEW_SESSION_KEY);
        $this->eliminarPreviewPropio($actual, (int) $usuario->idUsuario);
        session()->forget(self::PREVIEW_SESSION_KEY);

        return redirect()->route('importacion-bienes.index')->with('success', 'Vista previa cancelada. No se importaron bienes.');
    }

    public function exportar(Request $request)
    {
        $usuario = $this->usuarioAutorizado();
        $datos = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'filas_json' => ['required', 'string'],
            'exportar' => ['required', 'in:todo,seleccionadas,pendientes,errores'],
            'resoluciones_json' => ['nullable', 'string'],
        ]);
        $preview = $this->obtenerPreviewAutorizado($datos['token'], $usuario);
        try {
            $enviadas = json_decode($datos['filas_json'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['filas_json' => 'La revisión de filas no tiene un formato válido.']);
        }
        $fuente = collect($preview['filas'])->keyBy('key');
        $esperadas = $fuente->keys()->sort()->values()->all();
        $recibidas = is_array($enviadas) ? collect(array_keys($enviadas))->map('strval')->sort()->values()->all() : [];
        if (!is_array($enviadas) || $esperadas !== $recibidas || count($enviadas) !== count($fuente)) {
            throw ValidationException::withMessages(['filas_json' => 'La vista previa cambió o está incompleta. Vuelva a cargarla.']);
        }

        try {
            $resoluciones = json_decode($datos['resoluciones_json'] ?? '{}', true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['resoluciones_json' => 'Las resoluciones de bienes repetidos tienen un formato no válido.']);
        }
        if (!is_array($resoluciones)) {
            throw ValidationException::withMessages(['resoluciones_json' => 'Las resoluciones de bienes repetidos tienen un formato no válido.']);
        }
        $programasPermitidos = Usuario::queryProgramasPermitidos(true)->get(['idProgramaEstudio', 'nombre'])->keyBy('idProgramaEstudio');
        $idsProgramasPermitidos = $programasPermitidos->keys()->map(fn ($id) => (int) $id)->all();
        $salasPermitidas = Sala::query()->where('st_registro', true)->whereNull('deleted_at')
            ->whereIn('idProgramaEstudio', $idsProgramasPermitidos ?: [0])
            ->whereNull('idDependencia')
            ->get(['idSala', 'idProgramaEstudio', 'nombre'])->keyBy('idSala');
        $gruposPermitidos = Grupo::query()->where('st_registro', true)->whereNull('deleted_at')
            ->whereIn('idSala', $salasPermitidas->keys()->all() ?: [0])
            ->get(['idGrupo', 'idSala', 'nombre'])->keyBy('idGrupo');
        $resolucionesPendientes = $this->complementarFilasCompartidas($fuente, $enviadas, $resoluciones, $salasPermitidas, $gruposPermitidos);

        $revisadas = [];
        foreach ($fuente as $clave => $fila) {
            $entrada = $enviadas[$clave];
            if (!is_array($entrada) || !is_array($entrada['valores'] ?? null)) {
                throw ValidationException::withMessages(['filas_json' => 'Hay una fila con datos de exportación inválidos.']);
            }
            $entrada['idProgramaEstudio'] ??= (int) ($preview['idProgramaEstudio'] ?? 0);
            $errores = [];
            $valores = null;
            $ids = null;
            if (filter_var($entrada['incluir'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                if (isset($resolucionesPendientes[$clave])) {
                    $errores[] = 'Resolución pendiente de sala o grupos; el conjunto no se consolidó.';
                } elseif (!empty($fila['conflictoBienExistente'])) {
                    $errores[] = 'Los identificadores originales corresponden a bienes distintos.';
                } elseif (!empty($fila['idBienExistente'])) {
                    $errores[] = "Ya registrado: el identificador original corresponde al bien ID {$fila['idBienExistente']}; no se importará ni modificará.";
                } else {
                    try {
                        $valores = $this->normalizarValoresEnviados($entrada['valores'], $fila);
                        $ids = $this->validarRelacionesFila($entrada, $fila, $valores, $usuario, null, true);
                        $errores = array_merge($errores, $ids['errores']);
                    } catch (ValidationException $e) {
                        $errores = array_merge($errores, collect($e->errors())->flatten()->all());
                    }
                }
            }
            $revisadas[$clave] = compact('fila', 'entrada', 'valores', 'ids', 'errores');
        }

        $aptasExportacion = [];
        foreach ($revisadas as $clave => $registro) {
            if ($registro['valores'] && $registro['ids'] && $registro['errores'] === []
                && filter_var($registro['entrada']['incluir'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $solicitudesGrupo = $registro['entrada']['_gruposResolucion'] ?? null;
                $solicitudesGrupo = is_array($solicitudesGrupo)
                    ? $solicitudesGrupo
                    : [[
                        'nombre' => !empty($registro['fila']['grupoDetectado']) ? (string) $registro['fila']['grupoDetectado'] : null,
                        'idGrupo' => $registro['ids']['idGrupo'],
                    ]];
                $aptasExportacion[] = [
                    'clave' => (string) $clave,
                    'fila' => $registro['fila'],
                    'valores' => $registro['valores'],
                    'ids' => $registro['ids'],
                    'grupoNombre' => isset($registro['entrada']['_gruposResolucion']) ? null : (!empty($registro['fila']['grupoDetectado']) ? (string) $registro['fila']['grupoDetectado'] : null),
                    'gruposSolicitados' => $solicitudesGrupo,
                ];
            }
        }
        [$aptasExportacion, $conflictosExportacion] = $this->consolidarBienesCompartidos($aptasExportacion);
        $erroresExportacion = [];
        foreach ($conflictosExportacion as $conflicto) {
            $erroresExportacion[$conflicto['clave']] = $conflicto['motivo'];
        }
        $filasCompartidasExportacion = [];
        foreach ($aptasExportacion as $registroCompartido) {
            $filasOrigen = $registroCompartido['filasCompartidas'] ?? [$registroCompartido['fila']];
            $gruposCompartidos = array_values(array_unique(array_filter(array_map(
                fn ($grupo) => $grupo['nombre'] ?? null,
                $registroCompartido['gruposSolicitados'] ?? []
            ))));
            foreach ($filasOrigen as $indice => $filaCompartida) {
                $claveCompartida = (string) ($filaCompartida['key'] ?? '');
                if ($claveCompartida !== '' && count($filasOrigen) > 1) {
                    $rolFila = $indice === 0 ? 'fila principal' : 'asociación adicional';
                    $filasCompartidasExportacion[$claveCompartida] = 'Bien compartido (' . $rolFila . '); grupos: '
                        . ($gruposCompartidos === [] ? 'sin grupo' : implode(', ', $gruposCompartidos))
                        . '. Se creará una sola unidad física.';
                }
            }
        }
        $duplicadosExportacion = $this->duplicadosCbi($aptasExportacion);
        $duplicadosPorFilaExportacion = [];
        foreach ($aptasExportacion as $registroCompartido) {
            $motivoDuplicado = $duplicadosExportacion[$registroCompartido['clave']] ?? null;
            if ($motivoDuplicado) {
                foreach ($registroCompartido['filasCompartidas'] ?? [$registroCompartido['fila']] as $filaCompartida) {
                    $duplicadosPorFilaExportacion[(string) ($filaCompartida['key'] ?? '')] = $motivoDuplicado;
                }
            }
        }
        foreach ($revisadas as $clave => &$registro) {
            if ($registro['valores'] && $registro['ids'] && filter_var($registro['entrada']['incluir'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $duplicado = $duplicadosPorFilaExportacion[(string) $clave] ?? $erroresExportacion[(string) $clave] ?? null;
                if ($duplicado) {
                    $registro['errores'][] = "{$registro['fila']['hojaOrigen']} fila {$registro['fila']['filaOrigen']}: {$duplicado}";
                }
            }
        }
        unset($registro);

        // Estas colecciones son el límite de datos que se puede revelar en la exportación.
        $tiposPermitidos = Tipo::query()->where('st_registro', true)->whereNull('deleted_at')->get(['idTipo', 'nombre'])->keyBy('idTipo');
        $estadosPermitidos = Estado::query()->where('st_registro', true)->whereNull('deleted_at')->get(['idEstado', 'nombre'])->keyBy('idEstado');
        $marcasPermitidas = Marca::query()->where('st_registro', true)->whereNull('deleted_at')->get(['idMarca', 'nombre'])->keyBy('idMarca');
        $modelosPermitidos = Modelo::query()->where('st_registro', true)->whereNull('deleted_at')->get(['idModelo', 'nombre'])->keyBy('idModelo');

        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Revision importacion');
        $encabezados = [
            'Hoja origen', 'Fila origen', 'N.º Excel', 'Incluir', 'Programa destino', 'Sala destino', 'Grupo', 'Tipo',
            'Estado original Excel', 'Estado asignado', 'CBI original', 'CBI corregido', 'Código patrimonial',
            'Descripción', 'Marca original', 'Marca asignada', 'Modelo original', 'Modelo asignado', 'Serie/medida',
            'Color', 'Otras especificaciones', 'INV 2025', 'INV 2024', 'INV 2023', 'Resultado revisión', 'Motivos',
            'Codigo patrimonial original',
            'Bloque origen', 'Fila de encabezado',
        ];
        foreach ($encabezados as $col => $texto) {
            $hoja->setCellValueExplicit(Coordinate::stringFromColumnIndex($col + 1) . '1', $texto, DataType::TYPE_STRING);
        }
        $filaExcel = 2;
        foreach ($revisadas as $registro) {
            $fila = $registro['fila'];
            $entrada = $registro['entrada'];
            $v = $registro['valores'] ?? (is_array($entrada['valores'] ?? null) ? $entrada['valores'] : []);
            $ids = $registro['ids'] ?? [];
            $incluida = filter_var($entrada['incluir'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $motivos = $registro['errores'];
            if ($incluida && $motivos === [] && $fila['avisosFormato']) $motivos = $fila['avisosFormato'];
            $estado = !$incluida ? 'Excluida' : (!empty($fila['conflictoBienExistente'])
                ? 'Error'
                : (!empty($fila['idBienExistente']) ? 'Ya registrado' : ($motivos ? (count($registro['errores']) ? 'Error' : 'Observación') : 'Lista')));
            if (isset($filasCompartidasExportacion[(string) ($fila['key'] ?? '')])) {
                $motivos[] = $filasCompartidasExportacion[(string) $fila['key']];
            }
            $programa = $programasPermitidos->get($ids['idProgramaEstudio'] ?? $entrada['idProgramaEstudio'] ?? null);
            $sala = $salasPermitidas->get($ids['idSala'] ?? $entrada['idSala'] ?? null);
            $grupo = $gruposPermitidos->get($ids['idGrupo'] ?? $entrada['idGrupo'] ?? null);
            $tipo = $tiposPermitidos->get($ids['idTipo'] ?? $entrada['idTipo'] ?? null);
            $estadoBien = $estadosPermitidos->get($ids['idEstado'] ?? $entrada['idEstado'] ?? null);
            $marca = $marcasPermitidas->get($ids['idMarca'] ?? $entrada['idMarca'] ?? null);
            $modelo = $modelosPermitidos->get($ids['idModelo'] ?? $entrada['idModelo'] ?? null);
            $valoresFila = [
                $fila['hojaOrigen'], $fila['filaOrigen'], $fila['numeroExcel'], $incluida ? 'Sí' : 'No',
                $programa?->nombre, $sala?->nombre, $fila['grupoDetectado'] ?? $grupo?->nombre, $tipo?->nombre,
                $fila['original']['estadoExcel'], $estadoBien?->nombre,
                ($fila['original']['cbi'] ?? null) ?: 'S/N', ($v['cbi'] ?? null) ?: 'S/N', ($v['codigoPatrimonial'] ?? null) ?: 'S/N',
                $v['descripcion'] ?? null, ($fila['original']['marcaOriginalFuente'] ?? null) ?: 'S/M', $marca?->nombre ?: 'S/M',
                ($fila['original']['modeloOriginalFuente'] ?? null) ?: 'S/M', $modelo?->nombre ?: 'S/M', $v['serieMedida'] ?? null,
                $v['color'] ?? null, $v['otrasEspecificaciones'] ?? null,
                $v['referencias'][2025] ?? null, $v['referencias'][2024] ?? null, $v['referencias'][2023] ?? null,
                $estado, implode(' | ', array_unique($motivos)), $fila['original']['codigoPatrimonialFuente'] ?? null, (int) ($fila['bloqueOrigen'] ?? 0), (int) ($fila['filaEncabezadoOrigen'] ?? 0),
            ];
            if ($datos['exportar'] === 'seleccionadas' && !filter_var($entrada['seleccionada'] ?? false, FILTER_VALIDATE_BOOLEAN)) continue;
            if ($datos['exportar'] === 'pendientes' && (!$incluida || $estado === 'Lista')) continue;
            if ($datos['exportar'] === 'errores' && (!$incluida || $estado !== 'Error')) continue;
            foreach ($valoresFila as $col => $valor) {
                $coordinate = Coordinate::stringFromColumnIndex($col + 1) . $filaExcel;
                $texto = is_scalar($valor) || $valor === null
                    ? (string) ($valor ?? '')
                    : (json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '[dato no exportable]');
                $hoja->setCellValueExplicit($coordinate, $texto, DataType::TYPE_STRING);
            }
            $filaExcel++;
        }
        $hoja->freezePane('A2');
        $nombreArchivo = 'revision-importacion-bienes-' . now()->format('Ymd-His') . '.xlsx';

        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
            $libro->disconnectWorksheets();
        }, $nombreArchivo, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function usuarioAutorizado(): Usuario
    {
        $usuario = Usuario::with('rol')->find((int) session('idUsuario', 0));
        if (!$usuario || !$usuario->st_registro || !$usuario->rol?->st_registro) {
            abort(403, 'La sesión no es válida.');
        }

        $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);
        if (!in_array($rol, ['ADMINISTRADOR', 'COORDINADOR', 'ASISTENTE'], true)) {
            abort(403, 'No tienes permiso para importar bienes.');
        }

        return $usuario;
    }

    private function programaOperativoAutorizado(int $idPrograma, Usuario $usuario): Programa_Estudio
    {
        $programa = Programa_Estudio::query()
            ->where('st_registro', true)
            ->whereNull('deleted_at')
            ->findOrFail($idPrograma);

        if (Permisos::normalizarRol((string) $usuario->rol->nombreRol) !== 'ADMINISTRADOR'
            && !in_array($idPrograma, Usuario::idsProgramasOperativosParaSesion((int) $usuario->idUsuario), true)) {
            abort(403, 'El programa seleccionado no está autorizado para tu cuenta.');
        }

        return $programa;
    }

    private function agregarIndicadoresDuplicados(array &$filas): void
    {
        $conteos = [];
        $gruposIdentidad = [];
        foreach ($filas as $indice => $fila) {
            $cbi = $this->normalizarCbiParaUnicidad($fila['original']['cbi'] ?? '');
            if ($cbi !== null) {
                $conteos[$cbi] = ($conteos[$cbi] ?? 0) + 1;
                $gruposIdentidad['cbi:' . $cbi][] = $indice;
            }
            $patrimonial = $this->normalizarCodigoPatrimonial($fila['original']['codigoPatrimonial'] ?? '');
            if ($patrimonial !== null) $gruposIdentidad['pat:' . $patrimonial][] = $indice;
        }

        $cbis = array_keys($conteos);
        $existentes = $cbis === []
            ? []
            : Bien::withTrashed()->whereNotNull('cbi')->whereIn(DB::raw('UPPER(TRIM(cbi))'), $cbis)
                ->get(['idBien', 'cbi'])->groupBy(fn ($bien) => mb_strtoupper(trim((string) $bien->cbi)))
                ->map(fn ($coincidencias) => (int) $coincidencias->first()->idBien)->all();

        $patrimoniales = array_values(array_unique(array_filter(array_map(
            fn ($fila) => $this->normalizarCodigoPatrimonial($fila['original']['codigoPatrimonial'] ?? ''), $filas
        ))));
        $existentesPatrimoniales = $patrimoniales === [] ? [] : Bien::withTrashed()->whereNotNull('codigoPatrimonial')
            ->whereIn(DB::raw('UPPER(TRIM(codigoPatrimonial))'), $patrimoniales)
            ->get(['idBien', 'codigoPatrimonial'])
            ->groupBy(fn ($bien) => $this->normalizarCodigoPatrimonial($bien->codigoPatrimonial))
            ->map(fn ($coincidencias) => (int) $coincidencias->first()->idBien)->all();

        $miembrosIdentidad = [];
        foreach ($gruposIdentidad as $miembros) {
            if (count($miembros) > 1) foreach ($miembros as $indice) $miembrosIdentidad[$indice] = array_values(array_unique(array_merge($miembrosIdentidad[$indice] ?? [], $miembros)));
        }
        $normalizador = $this->normalizadorImportacion();
        foreach ($filas as $indice => &$fila) {
            $cbi = $this->normalizarCbiParaUnicidad($fila['original']['cbi'] ?? '');
            $patrimonial = $this->normalizarCodigoPatrimonial($fila['original']['codigoPatrimonial'] ?? '');
            $fila['repetidoCbiExcel'] = $cbi !== null && ($conteos[$cbi] ?? 0) > 1;
            $fila['coincideCbiBase'] = $cbi !== null && array_key_exists($cbi, $existentes);
            $fila['posibleDuplicadoCbi'] = $fila['repetidoCbiExcel'] || $fila['coincideCbiBase'];
            $fila['idBienExistenteCbi'] = $cbi === null ? null : ($existentes[$cbi] ?? null);
            $fila['idBienExistentePatrimonial'] = $patrimonial === null ? null : ($existentesPatrimoniales[$patrimonial] ?? null);
            $idsExistentes = array_values(array_unique(array_filter([$fila['idBienExistenteCbi'], $fila['idBienExistentePatrimonial']])));
            $fila['conflictoBienExistente'] = count($idsExistentes) > 1;
            $fila['idBienExistente'] = count($idsExistentes) === 1 ? $idsExistentes[0] : null;
            $fila['filasCompartidasExcel'] = array_map(fn ($pos) => $filas[$pos]['key'], $miembrosIdentidad[$indice] ?? []);

            $miembros = $miembrosIdentidad[$indice] ?? [];
            $cbisCompartidos = [];
            $patrimonialesCompartidos = [];
            $atributos = [];
            foreach ($miembros as $pos) {
                $original = $filas[$pos]['original'];
                $cbiMiembro = $this->normalizarCbiParaUnicidad($original['cbi'] ?? '');
                $patMiembro = $this->normalizarCodigoPatrimonial($original['codigoPatrimonial'] ?? '');
                if ($cbiMiembro !== null) $cbisCompartidos[$cbiMiembro] = true;
                if ($patMiembro !== null) $patrimonialesCompartidos[$patMiembro] = true;
                $atributos[] = [
                    'descripcion' => $original['descripcion'] ?? '',
                    'serieMedida' => $original['serieMedida'] ?? '',
                    'color' => $original['color'] ?? '',
                    'otrasEspecificaciones' => $original['otrasEspecificaciones'] ?? '',
                ];
            }
            $compartible = count($miembros) > 1
                && (count($cbisCompartidos) <= 1)
                && (count($patrimonialesCompartidos) <= 1)
                && ($cbisCompartidos !== [] || $patrimonialesCompartidos !== [])
                && $normalizador->atributosIdentidadCompatibles($atributos);
            $fila['compartidoExcelCompatible'] = $compartible;
            $fila['conflictoIdentidadExcel'] = count($fila['filasCompartidasExcel']) > 1 && !$compartible;
            $fila['identificadoresComplementables'] = count($miembros) > 1
                && count($cbisCompartidos) <= 1 && count($patrimonialesCompartidos) <= 1;
        }
        unset($fila);
    }

    private function agregarSugerenciasCatalogo(array &$filas): void
    {
        $normalizador = $this->normalizadorImportacion();
        $tipos = Tipo::query()->where('st_registro', true)->whereNull('deleted_at')->get(['idTipo', 'nombre']);
        $marcas = Marca::query()->where('st_registro', true)->whereNull('deleted_at')->get(['idMarca', 'nombre']);
        $modelos = Modelo::query()->where('st_registro', true)->whereNull('deleted_at')->get(['idModelo', 'idMarca', 'nombre']);

        foreach ($filas as &$fila) {
            $tipo = $normalizador->sugerirCatalogo((string) ($fila['original']['descripcion'] ?? ''), $tipos, 'nombre', 'tipo');
            $marcaTexto = (string) ($fila['original']['marcaOriginalFuente'] ?? '');
            $marca = $normalizador->sugerirCatalogo($marcaTexto, $marcas, 'nombre', 'marca');
            $modeloTexto = (string) ($fila['original']['modeloOriginalFuente'] ?? '');
            $modeloNormalizado = $normalizador->normalizarAusencia('modelo', $modeloTexto);
            $modelo = ['estado' => 'vacio', 'coincidencias' => [], 'candidato' => null];
            if ($modeloNormalizado !== null) {
                if (($marca['estado'] ?? null) === 'unica') {
                    $idMarca = (int) $marca['candidato']->idMarca;
                    $modelosMarca = $modelos->where('idMarca', $idMarca);
                    $modelo = $normalizador->sugerirCatalogo($modeloTexto, $modelosMarca, 'nombre', 'modelo');
                } else {
                    $modelo['estado'] = 'marca_pendiente';
                }
            }

            $fila['sugerenciasCatalogoInicial'] = [
                'tipo' => $this->serializarSugerenciaCatalogo($tipo, 'idTipo'),
                'marca' => $this->serializarSugerenciaCatalogo($marca, 'idMarca'),
                'modelo' => $this->serializarSugerenciaCatalogo($modelo, 'idModelo'),
            ];
        }
        unset($fila);
    }

    private function serializarSugerenciaCatalogo(array $sugerencia, string $campoId): array
    {
        $candidato = $sugerencia['candidato'] ?? null;

        return [
            'estado' => $sugerencia['estado'] ?? 'ninguna',
            'metodo' => $sugerencia['metodo'] ?? null,
            'id' => $candidato?->{$campoId} ? (int) $candidato->{$campoId} : null,
            'nombre' => $candidato?->nombre,
            'puntuacion' => $sugerencia['puntuacion'] ?? null,
        ];
    }

    private function normalizadorImportacion(): NormalizadorImportacionBienes
    {
        return app(NormalizadorImportacionBienes::class);
    }

    private function resumirTrazabilidad(array $filas): array
    {
        $conteos = array_fill_keys([
            'reconocidas', 'incluidas', 'excluidas', 'importadas', 'consolidadas',
            'pendientes', 'rechazadas', 'yaRegistradas',
        ], 0);

        foreach ($filas as $fila) {
            $conteos['reconocidas']++;
            if (!empty($fila['incluir'])) $conteos['incluidas']++;
            if (($fila['estado'] ?? null) === 'excluida_por_usuario') $conteos['excluidas']++;
            if (($fila['estado'] ?? null) === 'importada_correctamente') $conteos['importadas']++;
            if (($fila['estado'] ?? null) === 'consolidada_con_otro_bien') $conteos['consolidadas']++;
            if (in_array($fila['estado'] ?? null, ['pendiente_de_resolucion', 'pendiente_de_confirmacion'], true)) $conteos['pendientes']++;
            if (($fila['estado'] ?? null) === 'rechazada_por_validacion') $conteos['rechazadas']++;
            if (($fila['estado'] ?? null) === 'ya_registrada') $conteos['yaRegistradas']++;
        }

        return $conteos;
    }

    private function cargarPreviewActual(Usuario $usuario): ?array
    {
        $meta = session(self::PREVIEW_SESSION_KEY);
        if (!is_array($meta) || (int) ($meta['usuarioId'] ?? 0) !== (int) $usuario->idUsuario) {
            return null;
        }

        if (now()->timestamp - (int) ($meta['creadoEn'] ?? 0) > self::PREVIEW_TTL_MINUTES * 60) {
            $this->eliminarPreviewPropio($meta, (int) $usuario->idUsuario);
            session()->forget(self::PREVIEW_SESSION_KEY);

            return null;
        }

        $ruta = $this->rutaPreview((string) ($meta['token'] ?? ''));
        if (!$ruta || !Storage::disk('local')->exists($ruta)) {
            session()->forget(self::PREVIEW_SESSION_KEY);

            return null;
        }

        $paquete = json_decode(Storage::disk('local')->get($ruta), true);
        if (!is_array($paquete) || (int) ($paquete['usuarioId'] ?? 0) !== (int) $usuario->idUsuario) {
            return null;
        }

        $paquete['token'] = $meta['token'];

        return $paquete;
    }

    private function obtenerPreviewAutorizado(string $token, Usuario $usuario): array
    {
        $meta = session(self::PREVIEW_SESSION_KEY);
        if (!is_array($meta)
            || !hash_equals((string) ($meta['token'] ?? ''), $token)
            || (int) ($meta['usuarioId'] ?? 0) !== (int) $usuario->idUsuario
            || now()->timestamp - (int) ($meta['creadoEn'] ?? 0) > self::PREVIEW_TTL_MINUTES * 60) {
            throw ValidationException::withMessages(['importacion' => 'La vista previa no existe o venció. Vuelva a cargar el archivo.']);
        }

        $ruta = $this->rutaPreview($token);
        if (!$ruta || !Storage::disk('local')->exists($ruta)) {
            throw ValidationException::withMessages(['importacion' => 'No se encontró la vista previa temporal. Vuelva a cargar el archivo.']);
        }
        if (Storage::disk('local')->exists($this->rutaMarcaImportacion($token))) {
            throw ValidationException::withMessages(['importacion' => 'Esta vista previa ya fue utilizada o quedó bloqueada tras una interrupción. Cancélela y genere una nueva antes de reintentar.']);
        }

        try {
            $paquete = json_decode(Storage::disk('local')->get($ruta), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['importacion' => 'La vista previa está dañada. Vuelva a cargar el archivo.']);
        }

        if (!is_array($paquete) || (int) ($paquete['usuarioId'] ?? 0) !== (int) $usuario->idUsuario) {
            throw ValidationException::withMessages(['importacion' => 'La vista previa no pertenece a esta sesión.']);
        }

        return $paquete;
    }

    private function rutaPreview(string $token): ?string
    {
        return preg_match('/^[A-Za-z0-9]{64}$/', $token) === 1
            ? "importacion-bienes/previews/{$token}.json"
            : null;
    }

    private function rutaMarcaImportacion(string $token): string
    {
        return "importacion-bienes/previews/{$token}.json.importing";
    }

    private function reclamarVistaPrevia(string $token): string
    {
        $disk = Storage::disk('local');
        $rutaPreview = $this->rutaPreview($token);
        $rutaMarca = $this->rutaMarcaImportacion($token);
        if (!$rutaPreview || !$disk->exists($rutaPreview)) {
            throw ValidationException::withMessages(['importacion' => 'La vista previa ya no está disponible. Genere una nueva antes de importar.']);
        }

        $handle = @fopen($disk->path($rutaMarca), 'x');
        if ($handle === false) {
            throw ValidationException::withMessages(['importacion' => 'Esta vista previa ya está siendo importada o quedó bloqueada tras una interrupción. Cancélela y genere una nueva.']);
        }

        if (!fclose($handle)) {
            @unlink($disk->path($rutaMarca));
            throw ValidationException::withMessages(['importacion' => 'No se pudo reservar la vista previa. No se guardaron bienes.']);
        }

        return $rutaMarca;
    }

    private function eliminarPreviewPropio(mixed $meta, int $usuarioId): void
    {
        if (!is_array($meta) || (int) ($meta['usuarioId'] ?? 0) !== $usuarioId) {
            return;
        }

        $ruta = $this->rutaPreview((string) ($meta['token'] ?? ''));
        if ($ruta) {
            $disk = Storage::disk('local');
            if ($disk->delete($ruta) || !$disk->exists($ruta)) {
                $disk->delete($this->rutaMarcaImportacion((string) $meta['token']));
            }
        }
    }

    private function complementarFilasCompartidas(
        $filasFuente,
        array &$filasEnviadas,
        array $resoluciones = [],
        $salasPermitidas = null,
        $gruposPermitidos = null
    ): array
    {
        $pendientes = [];
        $clusters = [];
        foreach ($filasFuente as $clave => $fila) {
            if (!isset($filasEnviadas[$clave]) || !is_array($filasEnviadas[$clave])) continue;
            unset($filasEnviadas[$clave]['_gruposResolucion'], $filasEnviadas[$clave]['_resolucionPendiente']);
            $miembros = array_values(array_unique(array_map('strval', $fila['filasCompartidasExcel'] ?? [])));
            sort($miembros, SORT_STRING);
            if (count($miembros) < 2) continue;
            $clusters[implode('|', $miembros)] = $miembros;
        }

        $decisionesAplicables = [];
        foreach ($clusters as $id => $miembros) {
            $incluidos = array_values(array_filter($miembros, fn ($key) =>
                isset($filasEnviadas[$key]) && is_array($filasEnviadas[$key])
                && filter_var($filasEnviadas[$key]['incluir'] ?? false, FILTER_VALIDATE_BOOLEAN)
            ));
            if (count($incluidos) < 2) continue;
            $representante = $filasFuente->get($incluidos[0]);
            if (!is_array($representante) || !empty($representante['idBienExistente'])
                || !empty($representante['conflictoBienExistente'])
                || !$this->identidadEntradaCompatible($incluidos, $filasFuente, $filasEnviadas)) continue;

            $salas = [];
            foreach ($incluidos as $key) {
                $sala = $filasEnviadas[$key]['idSala'] ?? null;
                if (filter_var($sala, FILTER_VALIDATE_INT) !== false && (int) $sala > 0) $salas[(int) $sala] = true;
            }
            $decision = $resoluciones[$id] ?? null;
            $salaElegida = is_array($decision) && filter_var($decision['idSala'] ?? null, FILTER_VALIDATE_INT) !== false
                ? (int) $decision['idSala'] : (count($salas) === 1 ? (int) array_key_first($salas) : null);
            $gruposDisponibles = $this->opcionesGrupoResolucion($incluidos, $salaElegida, $filasFuente, $filasEnviadas, $gruposPermitidos);
            $opcionesEspecificaciones = $this->opcionesOtrasEspecificaciones($incluidos, $filasEnviadas);
            $requiereEspecificacion = count($opcionesEspecificaciones) > 1;
            $requiereDecision = count($salas) > 1 || (count($salas) === 1 && count($gruposDisponibles) > 1)
                || $requiereEspecificacion;
            if (!$requiereDecision && !is_array($decision)) continue;
            if (!is_array($decision)) {
                foreach ($incluidos as $key) $pendientes[$key] = true;
                continue;
            }

            $atributosElegidos = $decision['atributos'] ?? [];
            if (!is_array($atributosElegidos)
                || array_diff(array_keys($atributosElegidos), ['otrasEspecificaciones']) !== []) {
                throw ValidationException::withMessages(['resoluciones_json' => 'La selección de atributos secundarios no es válida.']);
            }
            if ($requiereEspecificacion && !array_key_exists('otrasEspecificaciones', $atributosElegidos)) {
                throw ValidationException::withMessages(['resoluciones_json' => 'Seleccione qué especificaciones conservar para el bien compartido.']);
            }
            if (array_key_exists('otrasEspecificaciones', $atributosElegidos)) {
                $valorEspecificacion = $atributosElegidos['otrasEspecificaciones'];
                if (!is_string($valorEspecificacion)
                    || ($valorEspecificacion !== '' && !in_array($valorEspecificacion, $opcionesEspecificaciones, true))) {
                    throw ValidationException::withMessages(['resoluciones_json' => 'Las especificaciones elegidas deben proceder de una aparición del conjunto.']);
                }
                foreach ($incluidos as $key) {
                    $filasEnviadas[$key]['valores']['otrasEspecificaciones'] = $valorEspecificacion;
                }
            }

            if ($salaElegida === null || !is_object($salasPermitidas) || !$salasPermitidas->has($salaElegida)
                || !isset($salas[(int) $salaElegida])) {
                throw ValidationException::withMessages(['resoluciones_json' => 'La sala resuelta no pertenece a las ubicaciones detectadas y autorizadas.']);
            }
            $sala = $salasPermitidas->get($salaElegida);
            $programaId = (int) $sala->idProgramaEstudio;
            $seleccionados = $decision['grupos'] ?? null;
            if (!is_array($seleccionados) || !array_is_list($seleccionados)) {
                throw ValidationException::withMessages(['resoluciones_json' => 'La selección de grupos de un bien repetido no es válida.']);
            }

            $opciones = $this->opcionesGrupoResolucion($incluidos, (int) $salaElegida, $filasFuente, $filasEnviadas, $gruposPermitidos);
            $clavesOpciones = [];
            foreach ($opciones as $opcion) $clavesOpciones[$opcion['clave']] = $opcion;
            $gruposSeleccionados = [];
            foreach ($seleccionados as $seleccion) {
                if (!is_array($seleccion) || !in_array($seleccion['tipo'] ?? null, ['nombre', 'id'], true)) {
                    throw ValidationException::withMessages(['resoluciones_json' => 'Una asociación de grupo seleccionada no es válida.']);
                }
                $claveGrupo = $seleccion['tipo'] === 'nombre'
                    ? 'nombre:' . mb_strtoupper(trim((string) ($seleccion['valor'] ?? '')))
                    : 'id:' . (int) ($seleccion['valor'] ?? 0);
                if (!isset($clavesOpciones[$claveGrupo])) {
                    throw ValidationException::withMessages(['resoluciones_json' => 'Se intentó asociar un grupo que no fue detectado para la sala elegida.']);
                }
                $gruposSeleccionados[$claveGrupo] = $clavesOpciones[$claveGrupo]['solicitud'];
            }
            if (count($gruposSeleccionados) !== count($seleccionados)) {
                throw ValidationException::withMessages(['resoluciones_json' => 'La selección de grupos contiene valores duplicados.']);
            }

            foreach ($incluidos as $key) {
                $filasEnviadas[$key]['idSala'] = (int) $salaElegida;
                $filasEnviadas[$key]['idProgramaEstudio'] = $programaId;
                $filasEnviadas[$key]['idGrupo'] = null;
                $filasEnviadas[$key]['_gruposResolucion'] = array_values($gruposSeleccionados);
            }
            $decisionesAplicables[$id] = true;
        }

        foreach (array_keys($resoluciones) as $id) {
            if (!isset($clusters[$id]) || !isset($decisionesAplicables[$id])) {
                throw ValidationException::withMessages(['resoluciones_json' => 'La resolución ya no corresponde a un conjunto incluido de esta vista previa. Genere o revise nuevamente la resolución.']);
            }
        }

        $normalizador = $this->normalizadorImportacion();
        $grupos = [];
        foreach ($filasFuente as $clave => $fila) {
            $miembros = $fila['filasCompartidasExcel'] ?? [];
            if (count($miembros) < 2) continue;
            sort($miembros);
            $grupos[implode('|', $miembros)] = $miembros;
        }

        foreach ($grupos as $miembros) {
            $clavesIncluidas = array_values(array_filter($miembros, fn ($clave) =>
                isset($filasEnviadas[$clave]) && is_array($filasEnviadas[$clave])
                && filter_var($filasEnviadas[$clave]['incluir'] ?? false, FILTER_VALIDATE_BOOLEAN)
            ));
            if (count($clavesIncluidas) < 2) continue;
            if (!$this->identidadEntradaCompatible($clavesIncluidas, $filasFuente, $filasEnviadas)) continue;

            $valoresPorCampo = [];
            foreach (['cbi', 'codigoPatrimonial', 'descripcion', 'serieMedida', 'color', 'otrasEspecificaciones'] as $campo) {
                foreach ($clavesIncluidas as $clave) {
                    $valor = $filasEnviadas[$clave]['valores'][$campo] ?? '';
                    if (!is_scalar($valor)) continue 2;
                    $normalizado = $campo === 'descripcion'
                        ? $normalizador->normalizarTextoComparacion((string) $valor, 'tipo')
                        : $normalizador->normalizarAusencia($campo, (string) $valor);
                    if ($normalizado !== null && $normalizado !== '') {
                        $valoresPorCampo[$campo][$normalizado] = (string) $valor;
                    }
                }
            }

            $idsPorCampo = [];
            foreach (['idProgramaEstudio', 'idSala', 'idTipo', 'idEstado', 'idMarca', 'idModelo'] as $campo) {
                foreach ($clavesIncluidas as $clave) {
                    $valor = $filasEnviadas[$clave][$campo] ?? null;
                    if (filter_var($valor, FILTER_VALIDATE_INT) !== false && (int) $valor > 0) {
                        $idsPorCampo[$campo][(int) $valor] = (int) $valor;
                    }
                }
            }

            $hayConflicto = false;
            foreach ($valoresPorCampo as $valores) {
                if (count($valores) > 1) $hayConflicto = true;
            }
            foreach ($idsPorCampo as $valores) {
                if (count($valores) > 1) $hayConflicto = true;
            }
            if ($hayConflicto) continue;

            foreach ($clavesIncluidas as $clave) {
                $filasEnviadas[$clave]['valores'] ??= [];
                foreach ($valoresPorCampo as $campo => $valores) {
                    if (count($valores) !== 1) continue;
                    $actual = $filasEnviadas[$clave]['valores'][$campo] ?? '';
                    $normalizado = $campo === 'descripcion'
                        ? $normalizador->normalizarTextoComparacion((string) $actual, 'tipo')
                        : $normalizador->normalizarAusencia($campo, (string) $actual);
                    if ($normalizado === null || $normalizado === '') {
                        $filasEnviadas[$clave]['valores'][$campo] = reset($valores);
                    }
                }
                foreach ($idsPorCampo as $campo => $valores) {
                    if (count($valores) !== 1 || !empty($filasEnviadas[$clave][$campo])) continue;
                    $filasEnviadas[$clave][$campo] = reset($valores);
                }
            }
        }

        return $pendientes;
    }

    private function identidadEntradaCompatible(array $claves, $filasFuente, array $filasEnviadas): bool
    {
        $cbis = [];
        $patrimoniales = [];
        $atributos = [];
        $catalogos = ['idTipo' => [], 'idEstado' => [], 'idMarca' => [], 'idModelo' => []];
        foreach ($claves as $clave) {
            $fila = $filasFuente->get($clave);
            $entrada = $filasEnviadas[$clave] ?? null;
            if (!is_array($fila) || !is_array($entrada) || !is_array($entrada['valores'] ?? null)) return false;
            $valores = $entrada['valores'];
            $cbi = $this->normalizarCbiParaUnicidad($valores['cbi'] ?? '');
            $patrimonial = $this->normalizarCodigoPatrimonial($valores['codigoPatrimonial'] ?? '');
            if ($cbi !== null) $cbis[$cbi] = true;
            if ($patrimonial !== null) $patrimoniales[$patrimonial] = true;
            foreach (array_keys($catalogos) as $campo) {
                $id = filter_var($entrada[$campo] ?? null, FILTER_VALIDATE_INT) !== false ? (int) $entrada[$campo] : 0;
                if ($id > 0) $catalogos[$campo][$id] = true;
            }
            $atributos[] = [
                'descripcion' => $valores['descripcion'] ?? '',
                'serieMedida' => $valores['serieMedida'] ?? '',
                'color' => $valores['color'] ?? '',
                'otrasEspecificaciones' => $valores['otrasEspecificaciones'] ?? '',
            ];
        }
        if (($cbis === [] && $patrimoniales === []) || count($cbis) > 1 || count($patrimoniales) > 1) return false;
        if (array_filter($catalogos, fn ($ids) => count($ids) > 1)) return false;

        return $this->normalizadorImportacion()->atributosIdentidadCompatibles($atributos, 'tipo');
    }

    private function opcionesOtrasEspecificaciones(array $miembros, array $filasEnviadas): array
    {
        $normalizador = $this->normalizadorImportacion();
        $valores = [];
        foreach ($miembros as $clave) {
            $valor = $filasEnviadas[$clave]['valores']['otrasEspecificaciones'] ?? '';
            if (!is_scalar($valor)) continue;
            $valor = (string) $valor;
            $normalizado = $normalizador->normalizarAusencia('otrasEspecificaciones', $valor);
            if ($normalizado !== null && trim($normalizado) !== '') {
                $valores[$normalizador->normalizarTextoComparacion($normalizado)] = $valor;
            }
        }

        return array_values($valores);
    }

    private function opcionesGrupoResolucion(array $miembros, ?int $idSala, $filasFuente, array $filasEnviadas, $gruposPermitidos): array
    {
        if (!$idSala) return [];
        $opciones = [];
        foreach ($miembros as $key) {
            if ((int) ($filasEnviadas[$key]['idSala'] ?? 0) !== $idSala) continue;
            $fila = $filasFuente->get($key);
            $nombre = trim((string) ($fila['grupoDetectado'] ?? ''));
            if ($nombre !== '') {
                $opciones['nombre:' . mb_strtoupper($nombre)] = [
                    'clave' => 'nombre:' . mb_strtoupper($nombre),
                    'tipo' => 'nombre', 'valor' => $nombre, 'nombre' => $nombre,
                    'solicitud' => ['nombre' => $nombre, 'idGrupo' => null],
                ];
            }
            $idGrupo = filter_var($filasEnviadas[$key]['idGrupo'] ?? null, FILTER_VALIDATE_INT) !== false
                ? (int) $filasEnviadas[$key]['idGrupo'] : 0;
            $grupo = $idGrupo > 0 && is_object($gruposPermitidos) ? $gruposPermitidos->get($idGrupo) : null;
            if ($grupo && (int) $grupo->idSala === $idSala) {
                $opciones['id:' . $idGrupo] = [
                    'clave' => 'id:' . $idGrupo,
                    'tipo' => 'id', 'valor' => $idGrupo, 'nombre' => (string) $grupo->nombre,
                    'solicitud' => ['nombre' => null, 'idGrupo' => $idGrupo],
                ];
            }
        }

        return array_values($opciones);
    }

    private function normalizarValoresEnviados(mixed $entrada, array $fila): array
    {
        if (!is_array($entrada)) {
            throw ValidationException::withMessages(['importacion' => "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: datos de corrección inválidos."]);
        }

        $campos = ['cbi', 'codigoPatrimonial', 'descripcion', 'serieMedida', 'color', 'otrasEspecificaciones'];
        $valores = [];
        $limites = [
            'cbi' => 20,
            'codigoPatrimonial' => 30,
            'descripcion' => 150,
            'serieMedida' => 100,
            'color' => 60,
            'otrasEspecificaciones' => 250,
        ];
        $errores = [];
        foreach ($campos as $campo) {
            $valor = $entrada[$campo] ?? '';
            if (!is_scalar($valor)) {
                $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: {$campo} debe ser texto.";
                continue;
            }
            $valor = (string) $valor;
            if ($campo !== 'descripcion') {
                $valor = $this->normalizadorImportacion()->normalizarAusencia($campo, $valor) ?? '';
            }
            $valores[$campo] = $valor;
            if (mb_strlen($valor) > $limites[$campo]) {
                $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: {$campo} supera {$limites[$campo]} caracteres.";
            }
        }

        $valores['referencias'] = [];
        $referencias = $entrada['referencias'] ?? [];
        if (!is_array($referencias)) {
            $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: las referencias históricas no tienen un formato válido.";
        } else {
            foreach ([2025, 2024, 2023] as $anio) {
                $valor = $referencias[$anio] ?? '';
                if (!is_scalar($valor)) {
                    $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: la referencia INV {$anio} debe ser texto.";
                    continue;
                }
                $valores['referencias'][$anio] = $this->normalizadorImportacion()->normalizarAusencia('referencia', (string) $valor) ?? '';
                if (mb_strlen($valores['referencias'][$anio]) > 255) {
                    $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: la referencia INV {$anio} supera 255 caracteres.";
                }
            }
        }

        if ($this->normalizarCbiParaUnicidad($fila['original']['cbi'] ?? '') !== null
            && $this->normalizarCbiParaUnicidad($valores['cbi'] ?? '') === null) {
            $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: el CBI original no puede perderse; corríjalo o excluya la fila.";
        }
        if (trim($valores['descripcion'] ?? '') === '') {
            $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: falta la descripción.";
        }
        if ($errores !== []) {
            throw ValidationException::withMessages(['importacion' => $errores]);
        }

        return $valores;
    }

    private function validarRelacionesFila(array $entrada, array $fila, array $valores, Usuario $usuario, ?array $catalogos = null, bool $abortarSiProgramaNoAutorizado = false): array
    {
        $errores = [];
        $cargarId = function (string $campo) use ($entrada, $fila, &$errores): ?int {
            $valor = $entrada[$campo] ?? null;
            if ($valor === null || $valor === '') {
                return null;
            }
            if (filter_var($valor, FILTER_VALIDATE_INT) === false || (int) $valor <= 0) {
                $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: la relación {$campo} no es válida.";

                return null;
            }

            return (int) $valor;
        };

        $idPrograma = $cargarId('idProgramaEstudio');
        $idSala = $cargarId('idSala');
        $idTipo = $cargarId('idTipo');
        $idEstado = $cargarId('idEstado');
        $idMarca = $cargarId('idMarca');
        $idModelo = $cargarId('idModelo');
        $idGrupo = $cargarId('idGrupo');
        if (!$idPrograma) {
            $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: seleccione un programa autorizado.";
        } elseif ($catalogos !== null) {
            if (!$catalogos['programas']->has($idPrograma)) {
                $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: el programa no existe o no está autorizado.";
            }
        } elseif ($abortarSiProgramaNoAutorizado) {
            $this->programaOperativoAutorizado($idPrograma, $usuario);
        } else {
            try {
                $this->programaOperativoAutorizado($idPrograma, $usuario);
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException) {
                $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: el programa no existe o no está autorizado.";
            }
        }
        if (!$idSala) {
            $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: seleccione una sala existente para esta hoja.";
        } else {
            $salaValida = $catalogos !== null
                ? $catalogos['salas']->has($idSala) && (int) $catalogos['salas']->get($idSala)->idProgramaEstudio === (int) $idPrograma
                : Sala::query()->where('idProgramaEstudio', $idPrograma)->where('st_registro', true)->whereNull('deleted_at')->whereKey($idSala)->exists();
            if (!$idPrograma || !$salaValida) {
                $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: la sala no está activa dentro del programa elegido.";
            }
        }
        if (!$idTipo || !($catalogos !== null ? $catalogos['tipos']->has($idTipo) : Tipo::query()->whereKey($idTipo)->where('st_registro', true)->whereNull('deleted_at')->exists())) {
            $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: seleccione un tipo existente y activo; el Excel no contiene este dato.";
        }
        if (!$idEstado || !($catalogos !== null ? $catalogos['estados']->has($idEstado) : Estado::query()->whereKey($idEstado)->where('st_registro', true)->whereNull('deleted_at')->exists())) {
            $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: asigne manualmente el código de estado Excel a un estado activo.";
        }

        $marcaOriginal = $this->normalizadorImportacion()->normalizarAusencia(
            'marca', (string) ($fila['original']['marcaOriginalFuente'] ?? $fila['original']['marcaOriginal'] ?? '')
        );
        $modeloOriginal = $this->normalizadorImportacion()->normalizarAusencia(
            'modelo', (string) ($fila['original']['modeloOriginalFuente'] ?? $fila['original']['modeloOriginal'] ?? '')
        );
        if ($marcaOriginal !== null && !$idMarca) {
            $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: la marca original requiere una relación revisada o excluir la fila.";
        }
        if ($modeloOriginal !== null && !$idModelo) {
            $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: el modelo original requiere una relación revisada o excluir la fila.";
        }
        if ($idMarca && !($catalogos !== null ? $catalogos['marcas']->has($idMarca) : Marca::query()->whereKey($idMarca)->where('st_registro', true)->whereNull('deleted_at')->exists())) {
            $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: la marca seleccionada no existe o está inactiva.";
        }
        $modeloValido = $catalogos !== null
            ? $catalogos['modelos']->has($idModelo) && (int) $catalogos['modelos']->get($idModelo)->idMarca === (int) $idMarca
            : ($idMarca && Modelo::query()->whereKey($idModelo)->where('idMarca', $idMarca)->where('st_registro', true)->whereNull('deleted_at')->exists());
        if ($idModelo && (!$idMarca || !$modeloValido)) {
            $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: el modelo debe estar activo y pertenecer a la marca elegida.";
        }
        $grupoValido = $catalogos !== null
            ? $catalogos['grupos']->has($idGrupo) && (int) $catalogos['grupos']->get($idGrupo)->idSala === (int) $idSala
            : ($idSala && Grupo::query()->whereKey($idGrupo)->where('idSala', $idSala)->where('st_registro', true)->whereNull('deleted_at')->exists());
        if ($idGrupo && (!$idSala || !$grupoValido)) {
            $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: el grupo debe estar activo y pertenecer a la sala elegida.";
        }

        return [
            'idProgramaEstudio' => $idPrograma,
            'idSala' => $idSala,
            'idTipo' => $idTipo,
            'idEstado' => $idEstado,
            'idMarca' => $idMarca,
            'idModelo' => $idModelo,
            'idGrupo' => $idGrupo,
            'errores' => $errores,
        ];
    }

    private function observacionesFila(array $fila): array
    {
        $avisos = array_values(array_filter($fila['avisosFormato'] ?? [], 'is_string'));
        $estadoOriginal = trim((string) ($fila['original']['estadoExcel'] ?? ''));
        if ($estadoOriginal === '') {
            $avisos[] = 'El estado original del Excel está vacío.';
        } elseif (!preg_match('/^\d+$/', $estadoOriginal)) {
            $avisos[] = 'El código de estado original no es numérico; requiere revisión.';
        }

        return array_values(array_unique($avisos));
    }

    private function consolidarBienesCompartidos(array $filas): array
    {
        // Solo se pueden consolidar filas que ya formaban un candidato en la
        // vista previa, calculado a partir del archivo original. No agrupamos
        // por identificadores editables enviados por el navegador: eso podría
        // fusionar bienes independientes mediante una manipulación del payload.
        $indicesPorConjunto = [];
        foreach ($filas as $indice => $registro) {
            $miembros = $registro['fila']['filasCompartidasExcel'] ?? [];
            if (!is_array($miembros) || count($miembros) < 2) continue;
            $miembros = array_values(array_unique(array_map('strval', $miembros)));
            sort($miembros, SORT_STRING);
            $indicesPorConjunto[implode('|', $miembros)][] = $indice;
        }

        $indicesPorFila = [];
        foreach ($indicesPorConjunto as $indices) {
            if (count($indices) < 2) continue;
            foreach ($indices as $indice) $indicesPorFila[$indice] = $indices;
        }

        $visitadas = [];
        $resultado = [];
        $conflictos = [];
        foreach (array_keys($filas) as $indice) {
            if (isset($visitadas[$indice])) continue;
            $cluster = $indicesPorFila[$indice] ?? [$indice];
            foreach ($cluster as $miembro) $visitadas[$miembro] = true;

            if (count($cluster) === 1) {
                $registro = $filas[$indice];
                $registro['gruposSolicitados'] ??= [[
                    'nombre' => $registro['grupoNombre'] ?? null,
                    'idGrupo' => $registro['ids']['idGrupo'] ?? null,
                ]];
                $resultado[] = $registro;
                continue;
            }

            $principal = $filas[$cluster[0]];
            $registrosCluster = array_map(fn ($miembro) => $filas[$miembro], $cluster);
            $cbisValidos = [];
            $patrimonialesValidos = [];
            $salasDestino = [];
            $idsCatalogo = ['idProgramaEstudio' => [], 'idTipo' => [], 'idEstado' => [], 'idMarca' => [], 'idModelo' => []];
            $atributos = [];
            foreach ($registrosCluster as $registro) {
                $cbi = $this->normalizarCbiParaUnicidad($registro['valores']['cbi'] ?? '');
                $patrimonial = $this->normalizarCodigoPatrimonial($registro['valores']['codigoPatrimonial'] ?? '');
                if ($cbi !== null) $cbisValidos[$cbi] = true;
                if ($patrimonial !== null) $patrimonialesValidos[$patrimonial] = true;
                $idSala = (int) ($registro['ids']['idSala'] ?? 0);
                if ($idSala > 0) $salasDestino[$idSala] = true;
                foreach (array_keys($idsCatalogo) as $campo) {
                    $id = (int) ($registro['ids'][$campo] ?? 0);
                    if ($id > 0) $idsCatalogo[$campo][$id] = true;
                }
                $atributos[] = $registro['valores'];
            }

            $motivoConflicto = null;
            $categoriaConflicto = 'revision';
            if (count($cbisValidos) > 1 || count($patrimonialesValidos) > 1) {
                $motivoConflicto = 'Los identificadores válidos se contradicen (CBI o código patrimonial). Corrija los datos antes de importar.';
            } elseif (count($salasDestino) > 1) {
                $motivoConflicto = 'El mismo bien tiene salas destino distintas. Seleccione la sala que conservará en todas las filas del bien y vuelva a importar.';
                $categoriaConflicto = 'advertencia';
            } elseif (array_filter($idsCatalogo, fn ($ids) => count($ids) > 1)) {
                $motivoConflicto = 'Las filas asignan tipos, estados, marcas o modelos distintos al mismo identificador. Revise las relaciones antes de importar.';
            } elseif (!$this->normalizadorImportacion()->atributosIdentidadCompatibles($atributos, 'tipo')) {
                $motivoConflicto = 'Las características físicas informadas son incompatibles para un único bien. Revise las filas antes de importar.';
            }

            $compatible = $motivoConflicto === null;

            if (!$compatible) {
                foreach ($cluster as $miembro) {
                    $registro = $filas[$miembro];
                    $conflictos[] = [
                        'clave' => $registro['clave'],
                        'origen' => "{$registro['fila']['hojaOrigen']} · fila {$registro['fila']['filaOrigen']}",
                        'categoria' => $categoriaConflicto,
                        'motivo' => $motivoConflicto,
                    ];
                }
                continue;
            }

            $asociaciones = [];
            $filasOrigen = [];
            $referenciasCompartidas = [];
            $camposComplementados = [];
            foreach ($cluster as $miembro) {
                $registro = $filas[$miembro];
                foreach ($registro['gruposSolicitados'] ?? [] as $asociacion) {
                    $clave = !empty($asociacion['nombre'])
                        ? 'nombre:' . mb_strtoupper(trim($asociacion['nombre']))
                        : 'id:' . (int) ($asociacion['idGrupo'] ?? 0);
                    if ($clave !== 'id:0') $asociaciones[$clave] = $asociacion;
                }
                $filasOrigen[] = $registro['fila'];
                $referenciasCompartidas[] = [
                    'fila' => $registro['fila'],
                    'referencias' => $registro['valores']['referencias'] ?? [],
                ];
            }
            foreach (['cbi', 'codigoPatrimonial', 'descripcion', 'serieMedida', 'color', 'otrasEspecificaciones'] as $campo) {
                if (trim((string) ($principal['valores'][$campo] ?? '')) !== '') continue;
                foreach ($registrosCluster as $registro) {
                    if (trim((string) ($registro['valores'][$campo] ?? '')) === '') continue;
                    $principal['valores'][$campo] = $registro['valores'][$campo];
                    $camposComplementados[] = $campo;
                    break;
                }
            }
            foreach (array_keys($idsCatalogo) as $campo) {
                if (!empty($principal['ids'][$campo]) || count($idsCatalogo[$campo]) !== 1) continue;
                $principal['ids'][$campo] = (int) array_key_first($idsCatalogo[$campo]);
                $camposComplementados[] = $campo;
            }
            $principal['gruposSolicitados'] = array_values($asociaciones);
            $principal['filasCompartidas'] = $filasOrigen;
            $principal['referenciasCompartidas'] = $referenciasCompartidas;
            $principal['camposComplementados'] = array_values(array_unique($camposComplementados));
            $especificacionesOriginales = [];
            $normalizador = $this->normalizadorImportacion();
            foreach ($registrosCluster as $registro) {
                $original = (string) ($registro['fila']['original']['otrasEspecificaciones'] ?? '');
                $normalizado = $normalizador->normalizarAusencia('otrasEspecificaciones', $original);
                if ($normalizado !== null && trim($normalizado) !== '') {
                    $especificacionesOriginales[$normalizador->normalizarTextoComparacion($normalizado)] = true;
                }
            }
            $principal['atributosResueltos'] = count($especificacionesOriginales) > 1
                ? ['otrasEspecificaciones' => (string) ($principal['valores']['otrasEspecificaciones'] ?? '')]
                : [];
            $resultado[] = $principal;
        }

        return [$resultado, $conflictos];
    }

    private function normalizarCodigoPatrimonial(mixed $valor): ?string
    {
        $codigo = $this->normalizadorImportacion()->normalizarAusencia('codigoPatrimonial', (string) ($valor ?? ''));

        return $codigo === null ? null : mb_strtoupper(trim($codigo));
    }

    private function duplicadosCbi(array $filas): array
    {
        $conteos = [];
        $conteosPatrimoniales = [];
        foreach ($filas as $registro) {
            $cbi = $this->normalizarCbiParaUnicidad($registro['valores']['cbi']);
            if ($cbi !== null) $conteos[$cbi] = ($conteos[$cbi] ?? 0) + 1;
            $patrimonial = $this->normalizarCodigoPatrimonial($registro['valores']['codigoPatrimonial'] ?? '');
            if ($patrimonial !== null) $conteosPatrimoniales[$patrimonial] = ($conteosPatrimoniales[$patrimonial] ?? 0) + 1;
        }

        $repetidos = array_keys(array_filter($conteos, fn ($cantidad) => $cantidad > 1));
        $todos = array_keys($conteos);
        $existentes = [];
        if ($todos !== []) {
            $coincidencias = Bien::withTrashed()->whereNotNull('cbi')
                ->whereIn(DB::raw('UPPER(TRIM(cbi))'), $todos)->get(['idBien', 'cbi']);
            foreach ($coincidencias as $bien) {
                $normalizado = $this->normalizarCbiParaUnicidad($bien->cbi);
                if ($normalizado !== null && in_array($normalizado, $todos, true)) {
                    $existentes[$normalizado] ??= (int) $bien->idBien;
                }
            }
        }

        $todosPatrimoniales = array_keys($conteosPatrimoniales);
        $existentesPatrimoniales = [];
        if ($todosPatrimoniales !== []) {
            $coincidenciasPatrimoniales = Bien::withTrashed()->whereNotNull('codigoPatrimonial')
                ->whereIn(DB::raw('UPPER(TRIM(codigoPatrimonial))'), $todosPatrimoniales)
                ->get(['idBien', 'codigoPatrimonial']);
            foreach ($coincidenciasPatrimoniales as $bienExistente) {
                $codigo = $this->normalizarCodigoPatrimonial($bienExistente->codigoPatrimonial);
                if ($codigo !== null) $existentesPatrimoniales[$codigo] ??= (int) $bienExistente->idBien;
            }
        }

        $resultado = [];
        foreach ($filas as $registro) {
            $cbi = $this->normalizarCbiParaUnicidad($registro['valores']['cbi']);
            $patrimonial = $this->normalizarCodigoPatrimonial($registro['valores']['codigoPatrimonial'] ?? '');
            $idsExistentes = array_values(array_unique(array_filter([
                $cbi !== null ? ($existentes[$cbi] ?? null) : null,
                $patrimonial !== null ? ($existentesPatrimoniales[$patrimonial] ?? null) : null,
            ])));
            if (count($idsExistentes) > 1) {
                $resultado[$registro['clave']] = 'Conflicto: CBI y codigo patrimonial corresponden a bienes distintos; requiere revision.';
                continue;
            }
            if ($idsExistentes !== []) {
                $resultado[$registro['clave']] = "Ya registrado: el identificador corresponde al bien ID {$idsExistentes[0]}. No se modifico ni agregaron grupos.";
                continue;
            }
            if ($patrimonial !== null && ($conteosPatrimoniales[$patrimonial] ?? 0) > 1) {
                $resultado[$registro['clave']] = 'El codigo patrimonial esta repetido en el archivo; requiere revision.';
                continue;
            }
            if ($cbi === null) continue;
            if (in_array($cbi, $repetidos, true)) {
                $resultado[$registro['clave']] = 'El CBI está repetido dentro del archivo; corrija o excluya esta fila.';
            } elseif (isset($existentes[$cbi])) {
                $resultado[$registro['clave']] = "El CBI ya pertenece al bien ID {$existentes[$cbi]}, incluso si está inactivo o eliminado.";
            }
        }

        return $resultado;
    }

    private function normalizarCbiParaUnicidad(mixed $valor): ?string
    {
        $cbi = $this->normalizadorImportacion()->normalizarAusencia('cbi', (string) ($valor ?? ''));

        return $cbi === null ? null : mb_strtoupper(trim($cbi));
    }

    private function obtenerOCrearGrupoImportacion(int $idSala, string $nombre): array
    {
        $nombre = trim($nombre);
        if ($nombre === '' || mb_strlen($nombre) > 60) {
            throw new GrupoImportacionNoDisponibleException('El grupo detectado no tiene un nombre válido para la sala.');
        }

        $coincidencias = Grupo::withTrashed()
            ->where('idSala', $idSala)
            ->where('nombre', $nombre)
            ->lockForUpdate()
            ->get();

        if ($coincidencias->count() > 1) {
            throw new GrupoImportacionNoDisponibleException('Hay más de un grupo coincidente en la sala; revise los grupos antes de importar.');
        }

        if ($coincidencias->isNotEmpty()) {
            $grupo = $coincidencias->first();
            if (!$grupo->st_registro || $grupo->trashed()) {
                throw new GrupoImportacionNoDisponibleException('Existe un grupo coincidente inactivo o eliminado en la sala; no se modificó.');
            }

            return [$grupo, false];
        }

        return [Grupo::create([
            'idSala' => $idSala,
            'nombre' => $nombre,
            'st_registro' => true,
        ]), true];
    }

    private function claveGrupo(int $idSala, string $nombre): string
    {
        return $idSala . "\0" . trim($nombre);
    }

    private function esViolacionUnicaCbi(QueryException $e): bool
    {
        $mensaje = strtolower($e->getMessage());
        return str_contains($mensaje, 'bienes_cbi_unique')
            || str_contains($mensaje, 'bienes.cbi')
            || str_contains($mensaje, 'unique constraint failed: bienes.cbi');
    }
}

class CbiDuplicadoException extends RuntimeException
{
}

class GrupoImportacionNoDisponibleException extends RuntimeException
{
}

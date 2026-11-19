<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Models\Bien;
use App\Models\Estado;
use App\Models\Grupo;
use App\Models\Marca;
use App\Models\Modelo;
use App\Models\Programa_Estudio;
use App\Models\ReferenciaHistoricaBien;
use App\Models\Sala;
use App\Models\Tipo;
use App\Models\Usuario;
use App\Services\ImportadorBienesExcel;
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
                $existentes = $modelo::withTrashed()->lockForUpdate()->get();
                if ($catalogo === 'modelo') {
                    $existentes = $existentes->where('idMarca', $idMarca);
                }
                $coincidencias = $existentes->filter(fn ($item) => $this->normalizarNombreCatalogo((string) $item->nombre) === $this->normalizarNombreCatalogo($nombre))->values();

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

    private function normalizarNombreCatalogo(string $nombre): string
    {
        return mb_strtolower(preg_replace('/\\s+/u', ' ', trim($nombre)) ?? trim($nombre));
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
        ]);
        $preview = $this->obtenerPreviewAutorizado($datos['token'], $usuario);
        $programasPermitidos = Usuario::queryProgramasPermitidos(true)->get(['idProgramaEstudio', 'nombre'])->keyBy('idProgramaEstudio');
        $idsProgramasPermitidos = $programasPermitidos->keys()->map(fn ($id) => (int) $id)->all();
        $salasPermitidas = Sala::query()->where('st_registro', true)->whereNull('deleted_at')->whereIn('idProgramaEstudio', $idsProgramasPermitidos ?: [0])->get(['idSala', 'idProgramaEstudio', 'nombre'])->keyBy('idSala');
        $gruposPermitidos = Grupo::query()->where('st_registro', true)->whereNull('deleted_at')->whereIn('idSala', $salasPermitidas->keys()->all() ?: [0])->get(['idGrupo', 'idSala', 'nombre'])->keyBy('idGrupo');
        $tiposPermitidos = Tipo::query()->where('st_registro', true)->whereNull('deleted_at')->get(['idTipo', 'nombre'])->keyBy('idTipo');
        $estadosPermitidos = Estado::query()->where('st_registro', true)->whereNull('deleted_at')->get(['idEstado', 'nombre'])->keyBy('idEstado');
        $marcasPermitidas = Marca::query()->where('st_registro', true)->whereNull('deleted_at')->get(['idMarca', 'nombre'])->keyBy('idMarca');
        $modelosPermitidos = Modelo::query()->where('st_registro', true)->whereNull('deleted_at')->get(['idModelo', 'nombre'])->keyBy('idModelo');

        try {
            $filasEnviadas = json_decode($datos['filas_json'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['filas_json' => 'La revisión de filas no tiene un formato válido.']);
        }

        if (!is_array($filasEnviadas)) {
            throw ValidationException::withMessages(['filas_json' => 'La revisión de filas no tiene un formato válido.']);
        }

        $filasFuente = collect($preview['filas'])->keyBy('key');
        $clavesEsperadas = $filasFuente->keys()->sort()->values()->all();
        $clavesEnviadas = collect(array_keys($filasEnviadas))->map('strval')->sort()->values()->all();
        if ($clavesEsperadas !== $clavesEnviadas || count($filasEnviadas) !== count($filasFuente)) {
            throw ValidationException::withMessages(['filas_json' => 'La vista previa cambió o está incompleta. Genere una nueva vista previa.']);
        }

        $seleccionadas = [];
        $errores = [];
        foreach ($filasFuente as $clave => $fila) {
            $entrada = $filasEnviadas[$clave];
            if (!is_array($entrada) || !filter_var($entrada['incluir'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }

            $entrada['idProgramaEstudio'] ??= (int) ($preview['idProgramaEstudio'] ?? 0);

            if ($fila['esRotuloMaquina']) {
                $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: el rótulo MAQUINA no es un bien; exclúyalo.";
                continue;
            }

            $valores = $this->normalizarValoresEnviados($entrada['valores'] ?? null, $fila);
            $ids = $this->validarRelacionesFila($entrada, $fila, $valores, $usuario);
            $errores = array_merge($errores, $ids['errores']);
            $seleccionadas[] = [
                'fila' => $fila,
                'valores' => $valores,
                'ids' => $ids,
            ];
        }

        $errores = array_merge($errores, $this->validarCbiUnicos($seleccionadas));
        if ($errores !== []) {
            throw ValidationException::withMessages(['importacion' => array_slice(array_values(array_unique($errores)), 0, 100)]);
        }
        if ($seleccionadas === []) {
            throw ValidationException::withMessages(['importacion' => 'No hay filas seleccionadas para importar.']);
        }

        $marcaImportacion = $this->reclamarVistaPrevia($datos['token']);

        try {
            $idsProgramasSeleccionados = array_values(array_unique(array_column(array_column($seleccionadas, 'ids'), 'idProgramaEstudio')));
            $programasSeleccionados = Programa_Estudio::query()
                ->where('st_registro', true)
                ->whereNull('deleted_at')
                ->whereIn('idProgramaEstudio', $idsProgramasSeleccionados)
                ->get()
                ->keyBy('idProgramaEstudio');

            DB::transaction(function () use ($seleccionadas, $programasSeleccionados, $usuario) {
                foreach ($seleccionadas as $registro) {
                    $fila = $registro['fila'];
                    $v = $registro['valores'];
                    $ids = $registro['ids'];
                    $programaFila = $programasSeleccionados->get($ids['idProgramaEstudio']);
                    if (!$programaFila) {
                        throw new QueryException('database', 'importacion_programa_inactivo', [], new RuntimeException('Programa no disponible'));
                    }
                    $sala = Sala::query()
                        ->where('st_registro', true)
                        ->whereNull('deleted_at')
                        ->where('idProgramaEstudio', $programaFila->idProgramaEstudio)
                        ->findOrFail($ids['idSala']);

                    $bien = Bien::create([
                        'idSala' => $sala->idSala,
                        'idGrupo' => $ids['idGrupo'],
                        'idTipo' => $ids['idTipo'],
                        'idEstado' => $ids['idEstado'],
                        'idMarca' => $ids['idMarca'],
                        'idModelo' => $ids['idModelo'],
                        'cbi' => $v['cbi'] === '' ? null : $v['cbi'],
                        'codigoPatrimonial' => $v['codigoPatrimonial'] === '' ? null : $v['codigoPatrimonial'],
                        'descripcion' => trim($v['descripcion']),
                        'serieMedida' => $v['serieMedida'] === '' ? null : $v['serieMedida'],
                        'color' => $v['color'] === '' ? null : $v['color'],
                        'otrasEspecificaciones' => $v['otrasEspecificaciones'] === '' ? null : $v['otrasEspecificaciones'],
                        'st_registro' => true,
                    ]);

                    foreach ($v['referencias'] as $anio => $valor) {
                        if ($valor === null || $valor === '') {
                            continue;
                        }

                        ReferenciaHistoricaBien::create([
                            'idBien' => $bien->idBien,
                            'anioReferencia' => (int) $anio,
                            'valorOriginal' => (string) $valor,
                            'hojaOrigen' => $fila['hojaOrigen'],
                            'filaOrigen' => (int) $fila['filaOrigen'],
                        ]);
                    }
                }
            }, 3);
        } catch (QueryException $e) {
            throw ValidationException::withMessages(['importacion' => 'No se pudo confirmar el resultado de la importación. Esta vista quedó bloqueada para evitar duplicados; verifique los bienes antes de generar otra vista previa.']);
        }

        $filasNoLeidas = max(0, (int) ($preview['totalNumeradas'] ?? count($filasFuente)) - count($filasFuente));
        $excluidas = count($filasFuente) - count($seleccionadas);
        $nombresProgramas = $programasSeleccionados->pluck('nombre')->unique()->values();
        $tokenPreview = session(self::PREVIEW_SESSION_KEY);
        $rutaPreview = $this->rutaPreview((string) ($tokenPreview['token'] ?? ''));
        if ($rutaPreview && Storage::disk('local')->delete($rutaPreview)) {
            Storage::disk('local')->delete($marcaImportacion);
        }
        session()->forget(self::PREVIEW_SESSION_KEY);

        return redirect()->route('importacion-bienes.index')->with('importacion_bienes_resultado', [
            'creados' => count($seleccionadas),
            'omitidos' => $excluidas,
            'errores' => $filasNoLeidas,
            'programa' => $nombresProgramas->count() === 1 ? $nombresProgramas->first() : 'varios programas',
        ]);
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
                try {
                    $valores = $this->normalizarValoresEnviados($entrada['valores'], $fila);
                    $ids = $this->validarRelacionesFila($entrada, $fila, $valores, $usuario);
                    $errores = array_merge($errores, $ids['errores']);
                } catch (ValidationException $e) {
                    $errores = array_merge($errores, collect($e->errors())->flatten()->all());
                }
            }
            $revisadas[$clave] = compact('fila', 'entrada', 'valores', 'ids', 'errores');
        }

        $conteoCbi = [];
        foreach ($revisadas as $registro) {
            if ($registro['valores'] && filter_var($registro['entrada']['incluir'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $cbi = mb_strtoupper(trim((string) $registro['valores']['cbi']));
                if ($cbi !== '') $conteoCbi[$cbi] = ($conteoCbi[$cbi] ?? 0) + 1;
            }
        }
        foreach ($revisadas as &$registro) {
            if ($registro['valores'] && $registro['ids'] && filter_var($registro['entrada']['incluir'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $unicos = $this->validarCbiUnicos([['fila' => $registro['fila'], 'valores' => $registro['valores']]]);
                $registro['errores'] = array_merge($registro['errores'], $unicos);
                $cbi = mb_strtoupper(trim((string) $registro['valores']['cbi']));
                if ($cbi !== '' && ($conteoCbi[$cbi] ?? 0) > 1) {
                    $registro['errores'][] = "{$registro['fila']['hojaOrigen']} fila {$registro['fila']['filaOrigen']}: CBI repetido entre las filas seleccionadas.";
                }
            }
        }
        unset($registro);

        // Estas colecciones son el límite de datos que se puede revelar en la exportación.
        $programasPermitidos = Usuario::queryProgramasPermitidos(true)
            ->get(['idProgramaEstudio', 'nombre'])
            ->keyBy('idProgramaEstudio');
        $idsProgramasPermitidos = $programasPermitidos->keys()->map(fn ($id) => (int) $id)->all();
        $salasPermitidas = Sala::query()
            ->where('st_registro', true)
            ->whereNull('deleted_at')
            ->whereIn('idProgramaEstudio', $idsProgramasPermitidos ?: [0])
            ->get(['idSala', 'idProgramaEstudio', 'nombre'])
            ->keyBy('idSala');
        $gruposPermitidos = Grupo::query()
            ->where('st_registro', true)
            ->whereNull('deleted_at')
            ->whereIn('idSala', $salasPermitidas->keys()->all() ?: [0])
            ->get(['idGrupo', 'idSala', 'nombre'])
            ->keyBy('idGrupo');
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
            if ($incluida && $motivos === [] && trim((string) ($v['cbi'] ?? '')) === '') $motivos[] = 'CBI vacío: requiere confirmación.';
            $estado = !$incluida ? 'Excluida' : ($motivos ? (count($registro['errores']) ? 'Error' : 'Observación') : 'Lista');
            $programa = $programasPermitidos->get($ids['idProgramaEstudio'] ?? $entrada['idProgramaEstudio'] ?? null);
            $sala = $salasPermitidas->get($ids['idSala'] ?? $entrada['idSala'] ?? null);
            $grupo = $gruposPermitidos->get($ids['idGrupo'] ?? $entrada['idGrupo'] ?? null);
            $tipo = $tiposPermitidos->get($ids['idTipo'] ?? $entrada['idTipo'] ?? null);
            $estadoBien = $estadosPermitidos->get($ids['idEstado'] ?? $entrada['idEstado'] ?? null);
            $marca = $marcasPermitidas->get($ids['idMarca'] ?? $entrada['idMarca'] ?? null);
            $modelo = $modelosPermitidos->get($ids['idModelo'] ?? $entrada['idModelo'] ?? null);
            $valoresFila = [
                $fila['hojaOrigen'], $fila['filaOrigen'], $fila['numeroExcel'], $incluida ? 'Sí' : 'No',
                $programa?->nombre, $sala?->nombre, $grupo?->nombre, $tipo?->nombre,
                $fila['original']['estadoExcel'], $estadoBien?->nombre,
                $fila['original']['cbi'], $v['cbi'] ?? null, $v['codigoPatrimonial'] ?? null,
                $v['descripcion'] ?? null, $fila['original']['marcaOriginal'], $marca?->nombre,
                $fila['original']['modeloOriginal'], $modelo?->nombre, $v['serieMedida'] ?? null,
                $v['color'] ?? null, $v['otrasEspecificaciones'] ?? null,
                $v['referencias'][2025] ?? null, $v['referencias'][2024] ?? null, $v['referencias'][2023] ?? null,
                $estado, implode(' | ', array_unique($motivos)),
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
        foreach ($filas as $fila) {
            $cbi = mb_strtoupper(trim((string) ($fila['original']['cbi'] ?? '')));
            if ($cbi !== '') {
                $conteos[$cbi] = ($conteos[$cbi] ?? 0) + 1;
            }
        }

        $cbis = array_keys($conteos);
        $existentes = $cbis === []
            ? []
            : Bien::withTrashed()->whereIn('cbi', $cbis)->pluck('idBien', 'cbi')->map(fn ($id) => (int) $id)->all();

        foreach ($filas as &$fila) {
            $cbi = mb_strtoupper(trim((string) ($fila['original']['cbi'] ?? '')));
            $fila['posibleDuplicadoCbi'] = $cbi !== '' && (($conteos[$cbi] ?? 0) > 1 || array_key_exists($cbi, $existentes));
            $fila['idBienExistenteCbi'] = $existentes[$cbi] ?? null;
        }
        unset($fila);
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
                $valores['referencias'][$anio] = (string) $valor;
                if (mb_strlen($valores['referencias'][$anio]) > 255) {
                    $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: la referencia INV {$anio} supera 255 caracteres.";
                }
            }
        }

        if (trim((string) ($fila['original']['cbi'] ?? '')) !== '' && trim($valores['cbi'] ?? '') === '') {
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

    private function validarRelacionesFila(array $entrada, array $fila, array $valores, Usuario $usuario): array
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
        } else {
            $this->programaOperativoAutorizado($idPrograma, $usuario);
        }
        if (!$idSala) {
            $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: seleccione una sala existente para esta hoja.";
        } else {
            if (!$idPrograma || !Sala::query()->where('idProgramaEstudio', $idPrograma)->where('st_registro', true)->whereNull('deleted_at')->whereKey($idSala)->exists()) {
                $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: la sala no está activa dentro del programa elegido.";
            }
        }
        if (!$idTipo || !Tipo::query()->whereKey($idTipo)->where('st_registro', true)->whereNull('deleted_at')->exists()) {
            $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: seleccione un tipo existente y activo; el Excel no contiene este dato.";
        }
        if (!$idEstado || !Estado::query()->whereKey($idEstado)->where('st_registro', true)->whereNull('deleted_at')->exists()) {
            $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: asigne manualmente el código de estado Excel a un estado activo.";
        }

        if (trim((string) ($fila['original']['marcaOriginal'] ?? '')) !== '' && !$idMarca) {
            $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: la marca original requiere una relación revisada o excluir la fila.";
        }
        if (trim((string) ($fila['original']['modeloOriginal'] ?? '')) !== '' && !$idModelo) {
            $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: el modelo original requiere una relación revisada o excluir la fila.";
        }
        if ($idMarca && !Marca::query()->whereKey($idMarca)->where('st_registro', true)->whereNull('deleted_at')->exists()) {
            $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: la marca seleccionada no existe o está inactiva.";
        }
        if ($idModelo && (!$idMarca || !Modelo::query()->whereKey($idModelo)->where('idMarca', $idMarca)->where('st_registro', true)->whereNull('deleted_at')->exists())) {
            $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: el modelo debe estar activo y pertenecer a la marca elegida.";
        }
        if ($idGrupo && (!$idSala || !Grupo::query()->whereKey($idGrupo)->where('idSala', $idSala)->where('st_registro', true)->whereNull('deleted_at')->exists())) {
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

    private function validarCbiUnicos(array $seleccionadas): array
    {
        $errores = [];
        $conteos = [];
        foreach ($seleccionadas as $registro) {
            $cbi = mb_strtoupper(trim((string) $registro['valores']['cbi']));
            if ($cbi !== '') {
                $conteos[$cbi] = ($conteos[$cbi] ?? 0) + 1;
            }
        }

        $cbis = array_keys($conteos);
        $existentes = $cbis === []
            ? []
            : Bien::withTrashed()->whereIn('cbi', $cbis)->pluck('cbi')->map(fn ($cbi) => mb_strtoupper(trim((string) $cbi)))->all();
        $existentes = array_fill_keys($existentes, true);

        foreach ($seleccionadas as $registro) {
            $fila = $registro['fila'];
            $cbi = mb_strtoupper(trim((string) $registro['valores']['cbi']));
            if ($cbi !== '' && (($conteos[$cbi] ?? 0) > 1 || isset($existentes[$cbi]))) {
                $errores[] = "{$fila['hojaOrigen']} fila {$fila['filaOrigen']}: el CBI está repetido en la vista previa o ya existe, incluso inactivo.";
            }
        }

        return $errores;
    }
}

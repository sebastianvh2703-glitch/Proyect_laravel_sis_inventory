<?php

namespace App\Services;

use Illuminate\Support\Str;
use App\Services\NormalizadorImportacionBienes;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use RuntimeException;

class ImportadorBienesExcel
{
    public function leer(string $ruta, array $hojasSeleccionadas = []): array
    {
        $seleccionadas = array_values(array_unique(array_filter(array_map(
            fn ($hoja) => trim((string) $hoja),
            $hojasSeleccionadas
        ))));

        $reader = IOFactory::createReaderForFile($ruta);
        if (!$reader instanceof \PhpOffice\PhpSpreadsheet\Reader\Xlsx) {
            throw new RuntimeException('El archivo debe ser un libro Excel .xlsx.');
        }
        $reader->setReadDataOnly(false);
        $libro = $reader->load($ruta);
        $filas = [];
        $normalizador = new NormalizadorImportacionBienes();
        $resumenHojas = [];

        try {
            foreach ($libro->getWorksheetIterator() as $hoja) {
                $nombreHoja = trim($hoja->getTitle());
                if ($seleccionadas !== [] && !in_array($nombreHoja, $seleccionadas, true)) {
                    continue;
                }

                $mapa = [];
                $bloqueValido = false;
                $bloqueActivo = null;
                $grupoActivo = null;
                $bloques = [];
                $numeroBloque = 0;
                $filasNumeradas = 0;
                $filasSinEncabezado = 0;
                $filasSinEncabezadoNumeros = [];
                $encabezadoDetectado = false;
                $ultimaFila = $hoja->getHighestDataRow();
                $ultimaColumna = Coordinate::columnIndexFromString($hoja->getHighestDataColumn());

                for ($numeroFila = 1; $numeroFila <= $ultimaFila; $numeroFila++) {
                    $celdas = [];
                    for ($columna = 1; $columna <= $ultimaColumna; $columna++) {
                        $direccion = Coordinate::stringFromColumnIndex($columna) . $numeroFila;
                        $celda = $hoja->getCell($direccion);
                        $celdas[] = [
                            'tipo' => $celda->getDataType(),
                            'valor' => $celda->getValue(),
                            'formateado' => $celda->getFormattedValue(),
                            'formato' => $celda->getStyle()->getNumberFormat()->getFormatCode(),
                        ];
                    }

                    $encabezados = array_map(fn (array $celda) => $this->normalizarEncabezado(
                        (string) $celda['formateado']
                    ), $celdas);

                    if ($this->esFilaEncabezado($encabezados)) {
                        $numeroBloque++;
                        [$mapaDetectado, $ambiguedades] = $this->mapearColumnas($encabezados);
                        $motivos = $ambiguedades;
                        if (!array_key_exists('numeroExcel', $mapaDetectado) || !array_key_exists('descripcion', $mapaDetectado)) {
                            $motivos[] = 'El encabezado no identifica de forma inequívoca el número de fila y la descripción.';
                        }
                        if (!array_key_exists('cbi', $mapaDetectado) && !array_key_exists('codigoPatrimonial', $mapaDetectado)) {
                            $motivos[] = 'El encabezado no contiene CBI ni código patrimonial reconocible.';
                        }
                        $bloques[] = [
                            'numero' => $numeroBloque,
                            'filaEncabezado' => $numeroFila,
                            'columnas' => array_keys($mapaDetectado),
                            'filasNumeradas' => 0,
                            'filasReconocidas' => 0,
                            'filasNoReconocidas' => 0,
                            'motivoNoReconocimiento' => $motivos === [] ? null : implode(' ', $motivos),
                        ];
                        $bloqueActivo = count($bloques) - 1;
                        // Un nuevo bloque inicia una tabla independiente; no hereda grupos previos.
                        $grupoActivo = null;
                        // Conservar el número de fila para contabilizar un bloque inválido,
                        // pero nunca reutilizar sus columnas de datos ni el mapa anterior.
                        $mapa = $mapaDetectado;
                        $bloqueValido = $motivos === [];
                        $encabezadoDetectado = true;
                        continue;
                    }

                    // Los rótulos de grupo son filas sin número Excel y con un único texto
                    // que coincide con la convención acreditada MAQUINA [NN].
                    if ($bloqueValido && ($grupoDetectado = $this->detectarRotuloGrupo($celdas)) !== null) {
                        $grupoActivo = $grupoDetectado;
                        continue;
                    }

                    $avisosNumero = [];
                    $columnaNumero = $mapa['numeroExcel'] ?? 0;
                    $numeroExcel = $this->textoCelda($celdas[$columnaNumero] ?? null, $avisosNumero);
                    if ($numeroExcel === null || !ctype_digit(trim($numeroExcel))) {
                        continue;
                    }

                    $filasNumeradas++;
                    if ($bloqueActivo !== null) {
                        $bloques[$bloqueActivo]['filasNumeradas']++;
                    }
                    if (!$bloqueValido) {
                        $filasSinEncabezado++;
                        $filasSinEncabezadoNumeros[] = $numeroFila;
                        if ($bloqueActivo !== null) {
                            $bloques[$bloqueActivo]['filasNoReconocidas']++;
                        }
                        continue;
                    }

                    $avisos = [];
                    $leerCampo = function (string $campo) use ($mapa, $celdas, &$avisos): ?string {
                        if (!array_key_exists($campo, $mapa)) {
                            return null;
                        }

                        return $this->textoCelda($celdas[$mapa[$campo]] ?? null, $avisos);
                    };

                    $referencias = [];
                    foreach ([2025, 2024, 2023] as $anio) {
                        $referencias[$anio] = $leerCampo('inv' . $anio);
                    }

                    $codigoPatrimonialFuente = $leerCampo('codigoPatrimonial');
                    $marcaFuente = $leerCampo('marca');
                    $modeloFuente = $leerCampo('modelo');
                    $valores = [
                        'cbi' => $leerCampo('cbi'),
                        'codigoPatrimonial' => $normalizador->normalizarAusencia('codigoPatrimonial', $codigoPatrimonialFuente),
                        'codigoPatrimonialFuente' => $codigoPatrimonialFuente,
                        'descripcion' => $leerCampo('descripcion'),
                        'marcaOriginal' => $normalizador->normalizarAusencia('marca', $marcaFuente),
                        'marcaOriginalFuente' => $marcaFuente,
                        'modeloOriginal' => $normalizador->normalizarAusencia('modelo', $modeloFuente),
                        'modeloOriginalFuente' => $modeloFuente,
                        'serieMedida' => $leerCampo('serieMedida'),
                        'estadoExcel' => $leerCampo('estado'),
                        'color' => $leerCampo('color'),
                        'otrasEspecificaciones' => $leerCampo('otrasEspecificaciones'),
                        'referencias' => $referencias,
                    ];

                    $esRotulo = $this->esRotuloGrupo($valores);
                    if ($esRotulo) {
                        // Compatibilidad con archivos donde el rótulo aparece en una fila numerada.
                        $grupoActivo = $this->normalizarNombreGrupo((string) $valores['descripcion']);
                    }
                    $filas[] = [
                        'key' => hash('sha256', $nombreHoja . "\0" . $numeroFila),
                        'hojaOrigen' => $nombreHoja,
                        'filaOrigen' => $numeroFila,
                        'bloqueOrigen' => $bloques[$bloqueActivo]['numero'],
                        'filaEncabezadoOrigen' => $bloques[$bloqueActivo]['filaEncabezado'],
                        'numeroExcel' => trim($numeroExcel),
                        'original' => $valores,
                        'esRotuloMaquina' => $esRotulo,
                        'esRotuloGrupo' => $esRotulo,
                        'grupoDetectado' => $grupoActivo,
                        'avisosFormato' => array_values(array_unique($avisos)),
                    ];
                    $bloques[$bloqueActivo]['filasReconocidas']++;
                }

                $filasReconocidas = count(array_filter($filas, fn ($fila) => $fila['hojaOrigen'] === $nombreHoja));
                $resumenHojas[$nombreHoja] = [
                    'filasNumeradas' => $filasNumeradas,
                    'filasLeidas' => $filasReconocidas,
                    'filasReconocidas' => $filasReconocidas,
                    'filasNoReconocidas' => $filasSinEncabezado,
                    'filasNoReconocidasNumeros' => $filasSinEncabezadoNumeros,
                    'filasSinEncabezado' => $filasSinEncabezado,
                    'encabezadoDetectado' => $encabezadoDetectado,
                    'bloques' => $bloques,
                    'motivoNoReconocimiento' => $filasSinEncabezado > 0
                        ? 'No se encontró un encabezado compatible antes de estas filas numeradas.'
                        : null,
                ];
            }
        } finally {
            $libro->disconnectWorksheets();
        }

        if ($seleccionadas !== []) {
            foreach ($seleccionadas as $hoja) {
                if (!array_key_exists($hoja, $resumenHojas)) {
                    throw new RuntimeException("No se encontró la hoja seleccionada: {$hoja}.");
                }
            }
        }

        return [
            'filas' => $filas,
            'resumenHojas' => $resumenHojas,
            'totalNumeradas' => array_sum(array_column($resumenHojas, 'filasNumeradas')),
        ];
    }

    private function esFilaEncabezado(array $celdas): bool
    {
        $tieneNumero = count(array_intersect(['n', 'no', 'nro', 'numero'], $celdas)) > 0;
        $tieneDescripcion = count(array_intersect(['descripciondelbien', 'descripcion'], $celdas)) > 0;

        // Reconocer también una cabecera incompleta para invalidar el bloque anterior.
        // La validación posterior exige CBI o código patrimonial antes de leer filas.
        return $tieneNumero && $tieneDescripcion;
    }

    private function mapearColumnas(array $encabezados): array
    {
        $coincidencias = [];
        foreach ($encabezados as $indice => $encabezado) {
            $campo = $this->campoDeEncabezado($encabezado);
            if ($campo !== null) {
                $coincidencias[$campo][] = $indice;
            }
        }

        $mapa = [];
        $ambiguedades = [];
        foreach ($coincidencias as $campo => $indices) {
            if (count($indices) > 1) {
                $ambiguedades[] = 'El encabezado contiene más de una columna para ' . $this->nombreCampo($campo) . '.';
                continue;
            }
            $mapa[$campo] = $indices[0];
        }

        return [$mapa, $ambiguedades];
    }

    private function campoDeEncabezado(string $encabezado): ?string
    {
        if (in_array($encabezado, ['n', 'no', 'nro', 'numero'], true)) return 'numeroExcel';
        if (in_array($encabezado, ['2025', 'inv2025'], true)) return 'inv2025';
        if (in_array($encabezado, ['2024', 'inv2024'], true)) return 'inv2024';
        if (in_array($encabezado, ['2023', 'inv2023'], true)) return 'inv2023';
        if ($encabezado === 'cbi') return 'cbi';
        if (in_array($encabezado, ['codpatr', 'codpat', 'codigopatr', 'codigopatri', 'codigopatrimonial'], true)
            || (str_starts_with($encabezado, 'cod') && str_contains($encabezado, 'patri'))) {
            return 'codigoPatrimonial';
        }
        if (in_array($encabezado, ['descripciondelbien', 'descripcion'], true)) return 'descripcion';
        if ($encabezado === 'marca') return 'marca';
        if ($encabezado === 'modelo') return 'modelo';
        if (in_array($encabezado, ['seriemedida', 'serie'], true)) return 'serieMedida';
        if (in_array($encabezado, ['estado', 'est'], true)) return 'estado';
        if (str_starts_with($encabezado, 'otrasespecificaciones')) return 'otrasEspecificaciones';
        if ($encabezado === 'color') return 'color';

        return null;
    }

    private function nombreCampo(string $campo): string
    {
        return [
            'numeroExcel' => 'el número de fila', 'codigoPatrimonial' => 'el código patrimonial',
            'descripcion' => 'la descripción', 'otrasEspecificaciones' => 'otras especificaciones',
            'serieMedida' => 'la serie/medida', 'inv2025' => 'INV 2025', 'inv2024' => 'INV 2024',
            'inv2023' => 'INV 2023', 'cbi' => 'CBI', 'marca' => 'la marca', 'modelo' => 'el modelo',
            'estado' => 'el estado', 'color' => 'el color',
        ][$campo] ?? $campo;
    }

    private function normalizarEncabezado(string $valor): string
    {
        $ascii = Str::ascii(mb_strtolower(trim($valor)));

        return preg_replace('/[^a-z0-9]+/', '', $ascii) ?? '';
    }

    private function textoCelda(?array $celda, array &$avisos): ?string
    {
        if (!$celda) {
            return null;
        }

        if ($celda['tipo'] === DataType::TYPE_FORMULA) {
            $avisos[] = 'La fila contiene una fórmula y requiere revisión manual.';

            return (string) $celda['formateado'];
        }

        $valor = $celda['valor'];
        if ($valor === null || $valor === '') {
            return null;
        }
        $formato = $celda['formato'];
        if (is_numeric($valor) && Date::isDateTimeFormatCode($formato)) {
            $avisos[] = 'Un valor numérico tiene formato de fecha; se conserva como número original.';

            return (string) $valor;
        }

        return (string) $celda['formateado'];
    }

    private function esRotuloGrupo(array $valores): bool
    {
        $descripcion = $this->normalizarNombreGrupo((string) ($valores['descripcion'] ?? ''));
        $sinIdentificadores = collect(['cbi', 'codigoPatrimonial', 'marcaOriginal', 'modeloOriginal', 'serieMedida'])
            ->every(fn ($campo) => trim((string) ($valores[$campo] ?? '')) === '');

        return $sinIdentificadores && $this->esNombreGrupoControlado($descripcion);
    }

    private function detectarRotuloGrupo(array $celdas): ?string
    {
        $textos = array_values(array_filter(array_map(
            fn (array $celda) => trim((string) ($celda['formateado'] ?? '')),
            $celdas
        ), fn (string $texto) => $texto !== ''));

        if (count($textos) !== 1) {
            return null;
        }

        $nombre = $this->normalizarNombreGrupo($textos[0]);

        return $this->esNombreGrupoControlado($nombre) ? $nombre : null;
    }

    private function normalizarNombreGrupo(string $nombre): string
    {
        $nombre = Str::ascii(mb_strtoupper(trim($nombre)));

        return preg_replace('/\s+/', ' ', $nombre) ?? $nombre;
    }

    private function esNombreGrupoControlado(string $nombre): bool
    {
        return preg_match('/^(?:MAQUINA(?:\s+PC)?(?:\s+\d{1,3})?|MODULO\s+COMP\.?|OTROS\s+EQUIPOS)$/', $nombre) === 1;
    }
}

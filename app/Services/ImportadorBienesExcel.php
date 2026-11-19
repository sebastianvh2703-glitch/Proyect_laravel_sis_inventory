<?php

namespace App\Services;

use Illuminate\Support\Str;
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
        $resumenHojas = [];

        try {
            foreach ($libro->getWorksheetIterator() as $hoja) {
                $nombreHoja = trim($hoja->getTitle());
                if ($seleccionadas !== [] && !in_array($nombreHoja, $seleccionadas, true)) {
                    continue;
                }

                $mapa = [];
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
                        $mapa = $this->mapearColumnas($encabezados);
                        $encabezadoDetectado = true;
                        continue;
                    }

                    $avisosNumero = [];
                    $numeroExcel = $this->textoCelda($celdas[0] ?? null, $avisosNumero);
                    if ($numeroExcel === null || !ctype_digit(trim($numeroExcel))) {
                        continue;
                    }

                    $filasNumeradas++;
                    if ($mapa === []) {
                        $filasSinEncabezado++;
                        $filasSinEncabezadoNumeros[] = $numeroFila;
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

                    $valores = [
                        'cbi' => $leerCampo('cbi'),
                        'codigoPatrimonial' => $leerCampo('codigoPatrimonial'),
                        'descripcion' => $leerCampo('descripcion'),
                        'marcaOriginal' => $leerCampo('marca'),
                        'modeloOriginal' => $leerCampo('modelo'),
                        'serieMedida' => $leerCampo('serieMedida'),
                        'estadoExcel' => $leerCampo('estado'),
                        'color' => $leerCampo('color'),
                        'otrasEspecificaciones' => $leerCampo('otrasEspecificaciones'),
                        'referencias' => $referencias,
                    ];

                    $esRotulo = $this->esRotuloMaquina($valores);
                    $filas[] = [
                        'key' => hash('sha256', $nombreHoja . "\0" . $numeroFila),
                        'hojaOrigen' => $nombreHoja,
                        'filaOrigen' => $numeroFila,
                        'numeroExcel' => trim($numeroExcel),
                        'original' => $valores,
                        'esRotuloMaquina' => $esRotulo,
                        'avisosFormato' => array_values(array_unique($avisos)),
                    ];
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
        $primera = $celdas[0] ?? '';

        return in_array($primera, ['n', 'no', 'nro', 'numero'], true)
            && in_array('cbi', $celdas, true)
            && in_array('descripciondelbien', $celdas, true);
    }

    private function mapearColumnas(array $encabezados): array
    {
        $mapa = [];
        foreach ($encabezados as $indice => $encabezado) {
            if (in_array($encabezado, ['2025', 'inv2025'], true)) {
                $mapa['inv2025'] = $indice;
            } elseif (in_array($encabezado, ['2024', 'inv2024'], true)) {
                $mapa['inv2024'] = $indice;
            } elseif (in_array($encabezado, ['2023', 'inv2023'], true)) {
                $mapa['inv2023'] = $indice;
            } elseif ($encabezado === 'cbi') {
                $mapa['cbi'] = $indice;
            } elseif (str_starts_with($encabezado, 'cod') && str_contains($encabezado, 'patri')) {
                $mapa['codigoPatrimonial'] = $indice;
            } elseif (in_array($encabezado, ['descripciondelbien', 'descripcion'], true)) {
                $mapa['descripcion'] = $indice;
            } elseif ($encabezado === 'marca') {
                $mapa['marca'] = $indice;
            } elseif ($encabezado === 'modelo') {
                $mapa['modelo'] = $indice;
            } elseif (in_array($encabezado, ['seriemedida', 'serie'], true)) {
                $mapa['serieMedida'] = $indice;
            } elseif (in_array($encabezado, ['estado', 'est'], true)) {
                $mapa['estado'] = $indice;
            } elseif (str_starts_with($encabezado, 'otrasespecificaciones')) {
                $mapa['otrasEspecificaciones'] = $indice;
            } elseif ($encabezado === 'color') {
                $mapa['color'] = $indice;
            }
        }

        return $mapa;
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

    private function esRotuloMaquina(array $valores): bool
    {
        $descripcion = Str::ascii(mb_strtolower(trim((string) ($valores['descripcion'] ?? ''))));
        $descripcion = preg_replace('/\s+/', ' ', $descripcion) ?? '';
        $sinIdentificadores = collect(['cbi', 'codigoPatrimonial', 'marcaOriginal', 'modeloOriginal', 'serieMedida'])
            ->every(fn ($campo) => trim((string) ($valores[$campo] ?? '')) === '');

        return $sinIdentificadores && preg_match('/^maquina(?:\s+\d+)?$/', $descripcion) === 1;
    }
}

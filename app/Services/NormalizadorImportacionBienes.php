<?php

namespace App\Services;

use Illuminate\Support\Str;

/** Reglas compartidas para valores ausentes y nombres observados en el Excel. */
class NormalizadorImportacionBienes
{
    private const AUSENCIAS = [
        // Para CBI, la convención confirmada es únicamente S/N; no inferir otras variantes.
        'cbi' => ['', 'S/N'],
        'codigoPatrimonial' => ['', 'S/N', 'SIN NUMERO', 'N/A', 'NO APLICA'],
        'marca' => ['', 'S/M', 'S/N', 'SIN MARCA', 'NO TIENE', 'N/A', 'NO APLICA', '-'],
        'modelo' => ['', 'S/M', 'S/N', 'SIN MODELO', 'NO TIENE', 'N/A', 'NO APLICA', '-'],
        'serieMedida' => ['', 'S/N', 'S/C', 'N/A', 'NO APLICA', '-'],
        'color' => ['', 'N/A', 'NO APLICA', '-'],
        'otrasEspecificaciones' => ['', 'N/A', 'NO APLICA'],
        // Las referencias históricas se conservan literalmente, incluso S/C.
        'referencia' => ['', 'N/A', 'NO APLICA'],
    ];

    public function normalizarAusencia(string $campo, ?string $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        $normalizado = $this->normalizarMarcadorAusencia($valor);
        $marcadores = array_map(fn ($marcador) => $this->normalizarMarcadorAusencia($marcador), self::AUSENCIAS[$campo] ?? ['']);

        return in_array($normalizado, $marcadores, true) ? null : $valor;
    }

    public function normalizarTextoComparacion(?string $valor, string $familia = 'general'): string
    {
        $texto = Str::ascii(mb_strtolower(trim((string) $valor)));
        $texto = preg_replace('/[^a-z0-9]+/u', ' ', $texto) ?? '';
        $texto = preg_replace('/\s+/u', ' ', trim($texto)) ?? '';

        if ($familia === 'tipo') {
            $alias = [
                'gabinete de metal' => 'gabinete metal',
            ];
            $texto = $alias[$texto] ?? $texto;
        }

        return $texto;
    }

    private function normalizarMarcadorAusencia(string $valor): string
    {
        $texto = Str::ascii(mb_strtoupper(trim($valor)));

        return preg_replace('/\s+/u', ' ', $texto) ?? '';
    }

    /**
     * Devuelve coincidencias exactas/normalizadas y candidatos aproximados.
     * La aproximación nunca se considera una selección automática.
     */
    public function sugerirCatalogo(string $nombre, iterable $items, string $campoNombre, string $familia): array
    {
        $normalizado = $this->normalizarTextoComparacion($nombre, $familia);
        if ($normalizado === '') {
            return ['estado' => 'vacio', 'coincidencias' => [], 'candidato' => null];
        }

        $normalizadas = [];
        foreach ($items as $item) {
            $valor = is_array($item) ? ($item[$campoNombre] ?? '') : ($item->{$campoNombre} ?? '');
            $clave = $this->normalizarTextoComparacion((string) $valor, $familia);
            if ($clave !== '') {
                $normalizadas[] = ['item' => $item, 'clave' => $clave];
            }
        }

        $coincidencias = array_values(array_map(
            fn ($registro) => $registro['item'],
            array_filter($normalizadas, fn ($registro) => $registro['clave'] === $normalizado)
        ));
        if ($coincidencias !== []) {
            return [
                'estado' => count($coincidencias) === 1 ? 'unica' : 'ambigua',
                'metodo' => 'normalizada',
                'coincidencias' => $coincidencias,
                'candidato' => count($coincidencias) === 1 ? $coincidencias[0] : null,
            ];
        }

        $puntuaciones = [];
        foreach ($normalizadas as $registro) {
            similar_text($normalizado, $registro['clave'], $porcentaje);
            $puntuaciones[] = ['item' => $registro['item'], 'score' => $porcentaje / 100];
        }
        usort($puntuaciones, fn ($a, $b) => $b['score'] <=> $a['score']);
        $primero = $puntuaciones[0] ?? null;
        $segundo = $puntuaciones[1]['score'] ?? 0.0;

        if ($primero && $primero['score'] >= 0.88 && ($primero['score'] - $segundo) >= 0.10) {
            return [
                'estado' => 'aproximada',
                'metodo' => 'similitud',
                'coincidencias' => [],
                'candidato' => $primero['item'],
                'puntuacion' => round($primero['score'], 3),
            ];
        }

        $candidatosCercanos = array_values(array_map(
            fn ($item) => $item['item'],
            array_filter($puntuaciones, fn ($item) => $item['score'] >= 0.70)
        ));

        return [
            'estado' => count($candidatosCercanos) > 1 ? 'ambigua' : 'ninguna',
            'metodo' => 'sin_coincidencia_exacta',
            'coincidencias' => $candidatosCercanos,
            'candidato' => count($candidatosCercanos) === 1 ? $candidatosCercanos[0] : null,
        ];
    }

    /** Evalúa atributos físicos disponibles; omite los campos administrativos y los ausentes. */
    public function atributosCompatibles(array $registros, string $familia = 'general'): bool
    {
        return $this->camposCompatibles($registros, ['descripcion', 'serieMedida', 'color', 'otrasEspecificaciones'], $familia);
    }

    /** Campos que sirven para descartar identidad física; otras especificaciones se resuelven como dato secundario. */
    public function atributosIdentidadCompatibles(array $registros, string $familia = 'general'): bool
    {
        return $this->camposCompatibles($registros, ['descripcion', 'serieMedida', 'color'], $familia);
    }

    private function camposCompatibles(array $registros, array $campos, string $familia): bool
    {
        foreach ($campos as $campo) {
            $valores = [];
            foreach ($registros as $registro) {
                $valor = $this->normalizarTextoComparacion(
                    (string) ($registro[$campo] ?? ''),
                    $campo === 'descripcion' ? 'tipo' : $familia
                );
                if ($valor !== '') {
                    $valores[$valor] = true;
                }
            }
            if (count($valores) > 1) {
                return false;
            }
        }

        return true;
    }
}

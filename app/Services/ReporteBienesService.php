<?php

namespace App\Services;

use App\Models\Estado;
use App\Models\Institucion;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Arma el modelo único de un reporte de bienes. La vista de impresión y el
 * archivo Excel leen exactamente este arreglo, así que ambos salidas coinciden.
 *
 * Reglas que vienen de los formatos de referencia (PDF y Excel del instituto):
 *  - Los grupos salen en orden natural (MAQUINA 02 antes que MAQUINA 10) y los
 *    bienes sin grupo van al final bajo "OTROS EQUIPOS".
 *  - Campo vacío no se deja en blanco: S/N (sin número o serie) o S/M (sin marca o modelo).
 *  - ESTADO muestra el número del catálogo y la leyenda explica cada número.
 *  - Las firmas dependen de la unidad (programa o dependencia) del inventario.
 */
class ReporteBienesService
{
    public const OTROS = 'OTROS EQUIPOS';

    /** Columnas comunes de todo reporte de bienes (clave, título, ancho relativo, alineación). */
    public const COLUMNAS_BASE = [
        ['n', 'Nº', 5, 'c'],
        ['codigoPatrimonial', 'COD. PATRIMONIAL', 14, 'c'],
        ['cbi', 'CBI', 12, 'c'],
        ['descripcion', 'DESCRIPCIÓN DEL BIEN', 26, 'c'],
        ['marca', 'MARCA', 12, 'c'],
        ['modelo', 'MODELO', 15, 'c'],
        ['serie', 'SERIE/MEDIDA', 20, 'c'],
        ['estado', 'ESTADO', 8, 'c'],
        ['otras', 'OTRAS ESPECIFICACIONES', 28, 'l'],
    ];

    public function nombreInstitucion(): string
    {
        $institucion = Institucion::predeterminadaDelUsuario((int) session('idUsuario', 0)) ?? Institucion::query()->first();
        $nombre = trim((string) ($institucion?->nombre ?? ''));
        if ($nombre === '') {
            return 'INSTITUCIÓN';
        }
        if (preg_match('/^instituto de educaci[oó]n superior tecnol[oó]gico p[uú]blico\s+(.+)$/iu', $nombre, $m)) {
            return 'I.E.S.T.P "' . mb_strtoupper(trim($m[1])) . '"';
        }

        return mb_strtoupper($nombre);
    }

    public static function rutaLogo(string $cual): ?string
    {
        $ruta = public_path('img/reportes/' . ($cual === 'drelm' ? 'logo-drelm.jpg' : 'logo-institucion.png'));

        return is_file($ruta) ? $ruta : null;
    }

    /** Leyenda "1= NUEVO, 2= BUENO, ..." tomada del catálogo vigente, ordenada por id. */
    public function leyendaEstados(): string
    {
        $estados = Estado::query()->where('st_registro', true)->orderBy('idEstado')->get(['idEstado', 'nombre']);

        return $estados->map(fn ($e) => $e->idEstado . '= ' . mb_strtoupper($e->nombre))->implode(',  ');
    }

    public function valor($valor, string $fallback): string
    {
        $texto = trim((string) ($valor ?? ''));

        return $texto === '' ? $fallback : $texto;
    }

    /** Número de estado visible; si el estado ya no existe en el catálogo se conserva el nombre. */
    private function textoEstado($detalle): string
    {
        return $detalle->idEstado ? (string) $detalle->idEstado : $this->valor($detalle->nombreEstado, 'S/E');
    }

    private function otras($detalle): string
    {
        $texto = trim((string) ($detalle->otrasEspecificaciones ?? ''));
        $color = trim((string) ($detalle->color ?? ''));
        if ($color !== '' && mb_stripos($texto, $color) === false) {
            $texto = trim($texto . ($texto !== '' ? ' · ' : '') . 'Color ' . $color);
        }

        return $texto;
    }

    private function nombrePersona(array $inventario, string $campoNombre, string $campoId): string
    {
        $nombre = trim((string) ($inventario[$campoNombre] ?? ''));
        if ($nombre !== '') {
            return $nombre;
        }

        return !empty($inventario[$campoId]) ? 'No registrado' : 'No asignado';
    }

    /**
     * Cargos y firmas según la unidad del inventario. Si la unidad es un programa
     * se usa "Área Académica de {programa}"; si es una dependencia, "Responsable de {dependencia}".
     */
    public function cargos(?string $tipoUnidad, ?string $unidad): array
    {
        $unidad = trim((string) $unidad);
        $sufijo = $unidad !== '' ? ' de ' . $unidad : '';
        if ($tipoUnidad === 'DEPENDENCIA') {
            return [
                'coordinador' => 'Responsable' . $sufijo,
                'asistente' => 'Asistente' . $sufijo,
            ];
        }

        return [
            'coordinador' => 'Coordinador del Área Académica' . $sufijo,
            'asistente' => 'Asistente del Área' . $sufijo,
        ];
    }

    public function firmas(array $nombres, array $cargos): array
    {
        $bloque = fn (string $nombre, string $cargo, string $turno = '') => [
            'nombre' => $nombre, 'cargo' => $cargo, 'turno' => $turno,
        ];

        return [
            $bloque($nombres['t2'] ?? '', $cargos['asistente'], 'Turno Nocturno'),
            $bloque($nombres['coordinador'] ?? '', $cargos['coordinador']),
            $bloque($nombres['t1'] ?? '', $cargos['asistente'], 'Turno Diurno'),
        ];
    }

    /** Clave de ordenamiento natural: "MAQUINA 2" antes que "MAQUINA 10". */
    public function compararGrupos(string $a, string $b): int
    {
        return strnatcasecmp($a, $b);
    }

    /**
     * Reparte los filas en secciones: grupos en orden natural y al final los que no tienen grupo.
     *
     * @param Collection $filas cada elemento: ['grupo' => ?string, ...fila]
     */
    public function seccionar(Collection $filas, string $tituloSinGrupo = self::OTROS): array
    {
        $porGrupo = $filas->groupBy(fn ($f) => $f['grupo'] ?: '');
        $nombres = $porGrupo->keys()->filter(fn ($k) => $k !== '')->sort(fn ($a, $b) => $this->compararGrupos((string) $a, (string) $b))->values();
        $secciones = [];
        $n = 0;
        foreach ($nombres as $nombre) {
            $secciones[] = ['titulo' => mb_strtoupper($nombre), 'filas' => $this->numerar($porGrupo[$nombre], $n)];
        }
        if ($porGrupo->has('')) {
            $secciones[] = ['titulo' => $nombres->isEmpty() ? 'BIENES' : $tituloSinGrupo, 'filas' => $this->numerar($porGrupo[''], $n)];
        }

        return $secciones;
    }

    private function numerar(Collection $filas, int &$n): array
    {
        return $filas->map(function ($fila) use (&$n) {
            $fila['n'] = ++$n;
            unset($fila['grupo']);

            return $fila;
        })->values()->all();
    }

    /** Modelo del inventario de una sala (snapshot guardado en el inventario). */
    public function deInventario(array $inventario, $detalles): array
    {
        $nombreSala = $inventario['nombreSalaSnapshot'] ?? $inventario['sala']['nombre'] ?? 'Sala no registrada';
        $unidad = $inventario['nombreUnidadSnapshot']
            ?? $inventario['programa_estudio']['nombre']
            ?? $inventario['programaEstudio']['nombre']
            ?? $inventario['dependencia']['nombre']
            ?? '';
        $tipoUnidad = $inventario['tipoUnidadSnapshot'] ?? (!empty($inventario['idDependencia']) ? 'DEPENDENCIA' : 'PROGRAMA');
        $cargos = $this->cargos($tipoUnidad, $unidad);

        $coordinador = $this->nombrePersona($inventario, 'nombreCoordinadorArea', 'idCoordinadorArea');
        $t1 = $this->nombrePersona($inventario, 'nombreAsistenteAreaT1', 'idAsistenteAreaT1');
        $t2 = $this->nombrePersona($inventario, 'nombreAsistenteAreaT2', 'idAsistenteAreaT2');
        $asignado = fn (string $nombre) => $nombre !== 'No asignado';
        $entrega = collect([$t1, $t2])->filter($asignado)->unique()->implode(' / ') ?: 'No asignado';
        $turnos = collect([$asignado($t1) ? 'T1' : null, $asignado($t2) ? 'T2' : null])->filter()->implode(' - ');
        $cargoEntrega = $cargos['asistente'] . ($turnos !== '' ? ' - ' . $turnos : '');

        $fecha = !empty($inventario['fechaEntrega']) ? Carbon::parse($inventario['fechaEntrega']) : now();
        $filas = collect($detalles)->map(function ($d) {
            return [
                'grupo' => trim((string) ($d->nombreGruposHistoricos ?? '')) ?: null,
                'codigoPatrimonial' => $this->valor($d->codigoPatrimonial, 'S/N'),
                'cbi' => $this->valor($d->cbi, 'S/N'),
                'descripcion' => $this->valor($d->descripcion, 'S/D'),
                'marca' => $this->valor($d->nombreMarca, 'S/M'),
                'modelo' => $this->valor($d->nombreModelo, 'S/M'),
                'serie' => $this->valor($d->serieMedida, 'S/N'),
                'estado' => $this->textoEstado($d),
                'otras' => $this->otras($d),
            ];
        });

        return $this->completar([
            'tipo' => 'inventario',
            'titulo' => 'INVENTARIO DE ' . mb_strtoupper($nombreSala),
            'cabecera' => [
                ['Docente responsable', $coordinador, 'Cargo', $cargos['coordinador']],
                ['Responsable de entrega', $entrega, 'Cargo', $cargoEntrega],
                ['Fecha de entrega', $fecha->format('j/n/Y'), 'Sala', $nombreSala],
            ],
            'columnas' => self::COLUMNAS_BASE,
            'secciones' => $this->seccionar($filas),
            'firmas' => $this->firmas(['coordinador' => $coordinador === 'No asignado' ? '' : $coordinador, 't1' => $asignado($t1) ? $t1 : '', 't2' => $asignado($t2) ? $t2 : ''], $cargos),
            'archivo' => 'Inventario_' . $this->slug($nombreSala) . '_' . $fecha->format('Ymd') . '_' . ($inventario['numero'] ?? '00000000'),
            'extra' => [
                ['Inventario', trim(($inventario['serie'] ?? '') . '-' . ($inventario['numero'] ?? ''), '-')],
                ['Estado del inventario', ucfirst(mb_strtolower((string) ($inventario['st_inventario'] ?? '')))],
                ['Unidad', $unidad ?: 'No asignada'],
                ['Fecha de cierre', !empty($inventario['fechaCierre']) ? Carbon::parse($inventario['fechaCierre'])->format('d/m/Y H:i') : 'No registrada'],
                ['Fecha de anulación', !empty($inventario['fechaAnulacion']) ? Carbon::parse($inventario['fechaAnulacion'])->format('d/m/Y H:i') : 'No registrada'],
            ],
            'observacion' => trim((string) ($inventario['observacion'] ?? '')),
        ]);
    }

    /** Agrega lo común: institución, leyendas y totales. */
    public function completar(array $modelo): array
    {
        $total = collect($modelo['secciones'])->sum(fn ($s) => count($s['filas']));
        $modelo += [
            'institucion' => $this->nombreInstitucion(),
            'leyenda' => [
                ['ESTADO', $this->leyendaEstados()],
                ['ABREVIATURAS', 'SIN MARCA O MODELO = S/M,  SIN NÚMERO O SERIE = S/N,  SIN DESCRIPCIÓN = S/D'],
            ],
            'total' => $total,
            'emitido' => now()->format('d/m/Y H:i'),
            'extra' => [],
            'observacion' => '',
        ];

        return $modelo;
    }

    public function slug(string $texto): string
    {
        return trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', \Illuminate\Support\Str::ascii($texto)), '_') ?: 'reporte';
    }
}

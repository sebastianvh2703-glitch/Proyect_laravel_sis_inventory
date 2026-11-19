<?php

namespace Database\Seeders;

use App\Models\Marca;
use App\Models\Modelo;
use App\Models\Tipo;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class CatalogosExcelSeeder extends Seeder
{
    // Valores distintos observados en DESCRIPCIÓN DEL BIEN, sin marcadores ni
    // valores que aparecen también en la columna MARCA. Se mantienen como nombres
    // de catálogo tal como se usan en las hojas, sin inferir códigos de estado.
    private const TIPOS = [
        'CASE', 'CASILLERO METAL', 'CPU', 'EQUIPO DE SONIDO', 'ESCRITORIO DE MADERA',
        'ESTABILIZADOR', 'EXTENSIÓN', 'EXTENSIÓN AMARILLA', 'EXTINTOR', 'GABINETE DE METAL',
        'GABINETE DE METAL DE 12 LOCKERS', 'GALLARDERTE', 'IMPRESORA', 'LAPTOP',
        'LUZ DE EMERGENCIA', 'MESA DE MADERA PARA DOCENTE',
        'MESA DE MADERA PARA DOCENTE CON 3 CAJONES', 'MESA PARA PROYECTOR / MESITA DE MADERA',
        'MESA PEQUEÑA BASE METÁLICA', 'MODULO COMP', 'MODULO DE MADERA', 'MONITOR',
        'MONITOR LED', 'MOUSE', 'MUEBLE DE CÓMPUTO', 'MUEBLE DE MADERA',
        'MUEBLE DE MADERA -LIBRERO', 'MUEBLE LIBRERO NEGRO', 'MUEBLE MELAMINA EN L',
        'PATCH PANEL', 'PIZARRA ACRÍLICA', 'PIZARRA ACRÍLICA BLANCA',
        'PIZARRA ACRÍLICA PARA PLUMÓN CON MARCO DE ALUMINIO', 'PIZARRA ELECTRÓNICA',
        'PROYECTOR MULTIMEDIA', 'SILLA APILABLE DE METAL TAPIZADA',
        'SILLA DE BASE METÁLICA BASE', 'SILLA FIJA DE MADERA', 'SILLA FIJA DE METAL',
        'SILLA GIRATORIA', 'SILLA GIRATORIA DE METAL', 'SILLA METÁLICA TAPIZADA',
        'SILLA TAPIZADA DE METAL PARA DOCENTE', 'SILLA TAPIZADA PARA DOCENTE',
        'SILLA TRIPLE BASE METÁLICA', 'SOPLADOR DE AIRE',
        'SOPORTE METÁLICO PARA PROYECTOR MULTIMEDIA', 'SWITCH', 'TECLADO',
        'TELEVISOR MONITOR', 'VENTILADOR ELÉCTRICO AÉREO',
        'CARPETA DE METAL UNIPERSONAL', 'CARPETA DE METAL UNIPERSONAL CON BRAZO DE MADERA',
        'ASPIRADOR -SOPLADOR', 'ESCRITORIO PARA DOCENTE DE MELAMINA',
    ];

    private const MARCAS = [
        'AOC', 'AVR', 'BLOWER', 'BTICINO', 'D-LINK', 'DEL SERVIDOR', 'DELL', 'DGS-1024D',
        'DIXON', 'EN-PCG1200II', 'ENERGIT', 'EPSON', 'FORTE PE', 'FORZA', 'FVR-1002',
        'GENIUS', 'HOCHI', 'HP', 'LENOVO', 'LOGITECH', 'MEDITERRANEO', 'MICROSOFT',
        'OMEGA', 'OPALUX', 'POWEREDGE R720', 'POWERMAR', 'PQS 6KG', 'SA-F124G2',
        'SB680-R2', 'SMARTBOARD', 'SOLIDO', 'SONY', 'STABY LINE', 'TOSHIBA', 'TP-LINK',
        'VALSPROTEXSG', 'VIEWSONIC', 'VYINTEK', '9101.220LED',
    ];

    // Cada pareja procede de al menos una fila que contiene ambos valores.
    private const MODELOS_POR_MARCA = [
        'HP' => ['HP PRODESK 600 G3 SFF', 'HP V244H', 'KU-1156', 'M-U0010-O', 'V214A', 'KBAR211', 'MOFYUO', 'KU-1469', 'HP V241P', 'KB212-B', 'HP N246V', 'SM-2022', 'Z240 SFF WORKSTATION', 'Z24I', 'KU-1460', 'LV2011', 'PROBOOK 450-G8'],
        'DELL' => ['MS116T1', 'OPTIPLEX 3070', 'KB-216T', 'E17S13'],
        'LENOVO' => ['E2054A / 60DF-AAR1-WW', 'LT1953 WIDE / 1453-HB1', 'E2054A', 'THINKVISION S24E-20'],
        'SONY' => ['GENEZI'],
        'TP-LINK' => ['TL-SG1024D'],
        'D-LINK' => ['DES-1026G'],
        'OPALUX' => ['9101.220LED'],
        'ENERGIT' => ['EN-PCG1200II', 'EN-PCG-1200II'],
        'FORZA' => ['EN-PCG1200II', 'FVR-1221B'],
        'OMEGA' => ['4A50B (PCG 1000)'],
        'MICROSOFT' => ['MODEL 1113', 'BASIC OPTICAL MOUSE V2.0'],
        'EN-PCG1200II' => ['ENPCG1200II0606220224', 'ENPCG1200II0606220298', 'ENPCG1200II0606220190', 'ENPCG1200II0606220239'],
        'FVR-1002' => ['11202363327'],
        'SOLIDO' => ['94103473'],
        'DEL SERVIDOR' => ['0.60 X0.74 X 1.19 ,0.5 DIV,02,1/2'],
        'POWEREDGE R720' => ['GT7DB-6DRMD-92M9Q-QXF6T'],
        'SA-F124G2' => ['11144900268'],
        'DGS-1024D' => ['RZG23I3000599'],
        'SB680-R2' => ['1.60CM X 1.20CM'],
        'VIEWSONIC' => ['VG2039M-LED'],
        'LOGITECH' => ['M90'],
        'BLOWER' => ['Q1F-3.5'],
        'POWERMAR' => ['PT2202', 'PT2203', 'PT2204', 'PT2205'],
        'EPSON' => ['H553A', 'H312A', 'L4160'],
        'VYINTEK' => ['K45 SMART VERSION'],
        'TOSHIBA' => ['SATELITE C655-S5547'],
        'AOC' => ['L24H828', 'L42H831'],
        'SMARTBOARD' => ['SB-680'],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (self::TIPOS as $nombre) {
                $this->asegurarCatalogo(Tipo::class, $nombre);
            }

            $marcas = [];
            foreach (self::MARCAS as $nombre) {
                $marcas[$this->normalizar($nombre)] = $this->asegurarCatalogo(Marca::class, $nombre);
            }

            foreach (self::MODELOS_POR_MARCA as $nombreMarca => $modelos) {
                $marca = $marcas[$this->normalizar($nombreMarca)] ?? $this->resolverCatalogo(Marca::class, $nombreMarca);
                foreach ($modelos as $nombreModelo) {
                    $this->asegurarModelo((int) $marca->idMarca, $nombreModelo);
                }
            }
        });

        $this->command?->info('CatalogosExcelSeeder: catálogos observados preparados; no se asignaron códigos del Excel a estados.');
    }

    private function asegurarCatalogo(string $modelo, string $nombre): object
    {
        $existente = $this->resolverCatalogo($modelo, $nombre, false);
        if ($existente) {
            return $existente;
        }

        return $modelo::create([
            'nombre' => $nombre,
            'st_registro' => true,
            'pcTerminalCrea' => 'SEEDER-EXCEL',
        ]);
    }

    private function resolverCatalogo(string $modelo, string $nombre, bool $estricto = true): ?object
    {
        $coincidencias = $modelo::withTrashed()->lockForUpdate()->get()
            ->filter(fn ($item) => $this->normalizar((string) $item->nombre) === $this->normalizar($nombre))
            ->values();

        if ($coincidencias->count() > 1) {
            throw new RuntimeException("Hay valores normalizados duplicados en {$modelo}; revise el catálogo antes de continuar.");
        }
        if ($coincidencias->isEmpty()) {
            return null;
        }

        $existente = $coincidencias->first();
        if ($existente->trashed() || !$existente->st_registro) {
            throw new RuntimeException("El valor {$nombre} existe inactivo o eliminado; no se reactivó.");
        }
        if ($estricto && $this->normalizar((string) $existente->nombre) !== $this->normalizar($nombre)) {
            throw new RuntimeException("El valor {$nombre} tiene una variante de nombre; se conserva el existente.");
        }

        return $existente;
    }

    private function asegurarModelo(int $idMarca, string $nombre): void
    {
        $coincidencias = Modelo::withTrashed()->where('idMarca', $idMarca)->lockForUpdate()->get()
            ->filter(fn (Modelo $modelo) => $this->normalizar($modelo->nombre) === $this->normalizar($nombre))
            ->values();

        if ($coincidencias->count() > 1) {
            throw new RuntimeException("Hay modelos duplicados normalizados para la marca ID {$idMarca}; se requiere revisión manual.");
        }
        if ($coincidencias->isNotEmpty()) {
            $modelo = $coincidencias->first();
            if ($modelo->trashed() || !$modelo->st_registro) {
                throw new RuntimeException("El modelo {$nombre} existe inactivo o eliminado; no se reactivó.");
            }

            return;
        }

        Modelo::create([
            'idMarca' => $idMarca,
            'nombre' => $nombre,
            'st_registro' => true,
            'pcTerminalCrea' => 'SEEDER-EXCEL',
        ]);
    }

    private function normalizar(string $nombre): string
    {
        $ascii = Str::ascii(mb_strtolower(trim($nombre)));

        return preg_replace('/\s+/', ' ', $ascii) ?? $ascii;
    }
}

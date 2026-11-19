<?php

namespace Database\Seeders;

use App\Models\Estado;
use App\Models\Institucion;
use App\Models\Programa_Estudio;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class InstitucionalSeeder extends Seeder
{
    private const NOMBRE_INSTITUCION = 'Instituto de Educación Superior Tecnológico Público Julio César Tello';
    private const NOMBRE_REGISTRADO = 'IST JULIO C TELLO';
    private const RUC = '20125969012';
    private const DIRECCION = 'Mz. A, Lote 1, Sector III, Grupo Residencial 2, Villa El Salvador, Lima';

    private const PROGRAMAS = [
        'Administración de Empresas',
        'Contabilidad',
        'Desarrollo de Sistemas de Información',
        'Asistencia Administrativa',
        'Electricidad Industrial',
        'Mecatrónica Automotriz',
        'Mecánica de Producción Industrial',
    ];

    private const ESTADOS = ['NUEVO', 'BUENO', 'REGULAR', 'MALO'];

    public function run(): void
    {
        DB::transaction(function (): void {
            $this->call(RolSeeder::class);
            $institucion = $this->asegurarInstitucion();

            foreach (self::ESTADOS as $nombre) {
                $this->asegurarEstado($nombre);
            }

            $this->call(CatalogosExcelSeeder::class);

            $this->transicionarProgramaDSI($institucion);

            foreach (self::PROGRAMAS as $nombre) {
                $this->asegurarPrograma($institucion, $nombre);
            }
        });

        $this->command?->info('InstitucionalSeeder: institución, programas y estados verificados sin reemplazar datos existentes.');
    }

    private function asegurarInstitucion(): Institucion
    {
        $porRuc = Institucion::withTrashed()->where('ruc', self::RUC)->lockForUpdate()->get();
        if ($porRuc->count() > 1) {
            throw new RuntimeException('Hay más de una institución con el RUC institucional; se requiere revisión manual.');
        }

        $institucion = $porRuc->first();
        if ($institucion) {
            if ($institucion->trashed() || !$institucion->st_registro) {
                throw new RuntimeException('La institución con el RUC indicado está inactiva o eliminada; no se reactivó.');
            }
            if (!in_array($institucion->nombre, [self::NOMBRE_INSTITUCION, self::NOMBRE_REGISTRADO], true)) {
                throw new RuntimeException('El RUC indicado ya está asociado a otro nombre institucional; no se sobrescribió.');
            }

            if ($institucion->nombre === self::NOMBRE_REGISTRADO) {
                $colision = Institucion::withTrashed()
                    ->where('nombre', self::NOMBRE_INSTITUCION)
                    ->where('idInstitucion', '!=', $institucion->idInstitucion)
                    ->exists();
                if ($colision) {
                    throw new RuntimeException('El nombre institucional completo ya pertenece a otro registro.');
                }
                $institucion->nombre = self::NOMBRE_INSTITUCION;
            }

            if (trim((string) $institucion->direccion) === '') {
                $institucion->direccion = self::DIRECCION;
            }
            if ($institucion->isDirty()) {
                $institucion->save();
            }

            return $institucion;
        }

        $coincidenciaNombre = Institucion::withTrashed()
            ->whereIn('nombre', [self::NOMBRE_INSTITUCION, self::NOMBRE_REGISTRADO])
            ->lockForUpdate()
            ->first();
        if ($coincidenciaNombre) {
            throw new RuntimeException('El nombre institucional ya está registrado con otro RUC; no se alteró.');
        }

        return Institucion::create([
            'ruc' => self::RUC,
            'nombre' => self::NOMBRE_INSTITUCION,
            'direccion' => self::DIRECCION,
            'st_registro' => true,
            'pcTerminalCrea' => 'SEEDER-INSTITUCIONAL',
        ]);
    }

    private function asegurarEstado(string $nombre): void
    {
        $coincidencias = Estado::withTrashed()->lockForUpdate()->get()
            ->filter(fn (Estado $estado) => $this->normalizar($estado->nombre) === $this->normalizar($nombre))
            ->values();

        if ($coincidencias->count() > 1) {
            throw new RuntimeException("Hay estados duplicados normalizados para {$nombre}; se requiere revisión manual.");
        }
        if ($coincidencias->count() === 1) {
            $estado = $coincidencias->first();
            if ($estado->nombre !== $nombre) {
                throw new RuntimeException("El estado {$nombre} tiene una variante de nombre existente; no se duplicó ni renombró.");
            }
            if ($estado->trashed() || !$estado->st_registro) {
                throw new RuntimeException("El estado {$nombre} existe inactivo o eliminado; no se reactivó.");
            }

            return;
        }

        Estado::create([
            'nombre' => $nombre,
            'st_registro' => true,
            'pcTerminalCrea' => 'SEEDER-INSTITUCIONAL',
        ]);
    }

    private function asegurarPrograma(Institucion $institucion, string $nombre): void
    {
        $normalizados = Programa_Estudio::withTrashed()->lockForUpdate()->get()
            ->filter(fn (Programa_Estudio $programa) => $this->normalizar($programa->nombre) === $this->normalizar($nombre))
            ->values();
        if ($normalizados->count() > 1) {
            throw new RuntimeException("Hay programas duplicados normalizados para {$nombre}; se requiere revisión manual.");
        }

        $programa = $normalizados->first();
        if ($programa) {
            if ($programa->nombre !== $nombre) {
                throw new RuntimeException("El programa {$nombre} tiene una variante de nombre existente; no se renombró ni duplicó.");
            }
            if ((int) $programa->idInstitucion !== (int) $institucion->idInstitucion) {
                throw new RuntimeException("El programa {$nombre} ya está asociado a otra institución; no se movió.");
            }
            if ($programa->trashed() || !$programa->st_registro) {
                throw new RuntimeException("El programa {$nombre} existe inactivo o eliminado; no se reactivó.");
            }

            return;
        }

        Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => $nombre,
            'st_registro' => true,
            'pcTerminalCrea' => 'SEEDER-INSTITUCIONAL',
        ]);
    }

    private function transicionarProgramaDSI(Institucion $institucion): void
    {
        $programas = Programa_Estudio::withTrashed()
            ->where('idInstitucion', $institucion->idInstitucion)
            ->lockForUpdate()
            ->get();

        $nombreAnterior = 'Computación e Informática';
        $nombreVigente = 'Desarrollo de Sistemas de Información';
        $anteriores = $programas->filter(fn (Programa_Estudio $item) =>
            $this->normalizar($item->nombre) === $this->normalizar($nombreAnterior)
        )->values();
        $vigentes = $programas->filter(fn (Programa_Estudio $item) =>
            $this->normalizar($item->nombre) === $this->normalizar($nombreVigente)
        )->values();

        if ($anteriores->count() > 1 || $vigentes->count() > 1) {
            throw new RuntimeException('Hay registros duplicados de Computación e Informática o DSI en la institución; se requiere revisión manual.');
        }
        if ($anteriores->isNotEmpty() && $vigentes->isNotEmpty()) {
            throw new RuntimeException('Existen Computación e Informática y DSI como registros separados. No se fusionaron ni modificaron.');
        }
        if ($anteriores->isEmpty()) {
            return;
        }

        $anterior = $anteriores->first();
        if ($anterior->nombre !== $nombreAnterior) {
            throw new RuntimeException('El nombre del programa anterior tiene una variante; no se renombró automáticamente.');
        }
        if ($anterior->trashed() || !$anterior->st_registro) {
            throw new RuntimeException('Computación e Informática está inactivo o eliminado; la transición requiere revisión manual.');
        }

        $colisiones = Programa_Estudio::withTrashed()
            ->where('idProgramaEstudio', '!=', $anterior->idProgramaEstudio)
            ->lockForUpdate()
            ->get()
            ->filter(fn (Programa_Estudio $item) =>
                $this->normalizar($item->nombre) === $this->normalizar($nombreVigente)
            );
        if ($colisiones->isNotEmpty()) {
            throw new RuntimeException('Ya existe otro registro con el nombre DSI, incluso fuera de esta institución; no se cambió ningún programa.');
        }

        // observacion es el campo textual existente para conservar la denominación anterior.
        $notaHistorica = 'Denominación anterior: ' . $nombreAnterior . '.';
        $observacion = trim((string) $anterior->observacion);
        if (!str_contains($this->normalizar($observacion), $this->normalizar($notaHistorica))) {
            $observacion = $observacion === '' ? $notaHistorica : $observacion . ' ' . $notaHistorica;
        }
        if (mb_strlen($observacion) > 250) {
            throw new RuntimeException('La observación del programa no permite conservar la denominación anterior dentro del límite actual; se requiere revisión manual.');
        }

        $anterior->nombre = $nombreVigente;
        $anterior->observacion = $observacion;
        $anterior->save();
    }

    private function normalizar(string $nombre): string
    {
        $ascii = Str::ascii(mb_strtolower(trim($nombre)));

        return preg_replace('/\s+/', ' ', $ascii) ?? $ascii;
    }
}

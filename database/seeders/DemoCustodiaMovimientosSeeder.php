<?php

namespace Database\Seeders;

use App\Models\Bien;
use App\Models\CustodiaBien;
use App\Models\Dependencia;
use App\Models\DevolucionPrestamoBien;
use App\Models\Detalle_Inventario;
use App\Models\Estado;
use App\Models\EstadoOperativoBien;
use App\Models\Institucion;
use App\Models\IncidenciaBien;
use App\Models\Inventario;
use App\Models\MovimientoBien;
use App\Models\MovimientoBienDetalle;
use App\Models\Personal;
use App\Models\PrestamoBien;
use App\Models\PrestamoBienDetalle;
use App\Models\Programa_Estudio;
use App\Models\Sala;
use App\Models\Tipo;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Synthetic fixtures for a disposable SQLite demonstration database only. */
class DemoCustodiaMovimientosSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local', 'testing') || DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException('DemoCustodiaMovimientosSeeder solo puede ejecutarse en entorno local/testing con SQLite.');
        }

        DB::transaction(function (): void {
            $institucion = Institucion::firstOrCreate(
                ['ruc' => 'DEMO0000001'],
                ['nombre' => '[DEMO] Institución sintética de custodia']
            );
            $programa = Programa_Estudio::firstOrCreate(
                ['idInstitucion' => $institucion->idInstitucion, 'nombre' => '[DEMO] Programa académico de custodia'],
                ['st_registro' => true]
            );
            $dependencia = Dependencia::firstOrCreate(
                ['nombre' => '[DEMO] Dependencia administrativa de custodia'],
                ['descripcion' => 'Registro sintético para revisión visual.', 'st_registro' => true]
            );
            $dependenciaAlterna = Dependencia::firstOrCreate(
                ['nombre' => '[DEMO] Dependencia alterna de custodia'],
                ['descripcion' => 'Registro sintético para movimientos.', 'st_registro' => true]
            );
            $salaAcademica = Sala::firstOrCreate(
                ['idProgramaEstudio' => $programa->idProgramaEstudio, 'idDependencia' => null, 'nombre' => '[DEMO] Sala académica'],
                ['st_registro' => true]
            );
            $salaAdministrativa = Sala::firstOrCreate(
                ['idProgramaEstudio' => null, 'idDependencia' => $dependencia->idDependencia, 'nombre' => '[DEMO] Sala administrativa'],
                ['st_registro' => true]
            );
            $salaDestino = Sala::firstOrCreate(
                ['idProgramaEstudio' => null, 'idDependencia' => $dependenciaAlterna->idDependencia, 'nombre' => '[DEMO] Sala destino'],
                ['st_registro' => true]
            );

            $tipo = Tipo::firstOrCreate(['nombre' => '[DEMO] Equipo de custodia']);
            $estadoFisico = Estado::firstOrCreate(['nombre' => 'BUENO']);
            $personaAnterior = Personal::firstOrCreate(
                ['nombre' => '[DEMO] Custodio anterior', 'apellido' => 'PERSONA SINTÉTICA'],
                ['st_registro' => true]
            );
            $personaActual = Personal::firstOrCreate(
                ['nombre' => '[DEMO] Custodio actual', 'apellido' => 'PERSONA SINTÉTICA'],
                ['st_registro' => true]
            );
            $estadoDisponible = EstadoOperativoBien::query()->where('codigo', 'DISPONIBLE')->firstOrFail();

            $bienConCustodia = $this->bien('DEMO-CUS-001', $salaAdministrativa, $tipo, $estadoFisico, $estadoDisponible, 'Custodia y cambio histórico');
            $bienSinCustodia = $this->bien('DEMO-CUS-002', $salaAdministrativa, $tipo, $estadoFisico, $estadoDisponible, 'Sin custodio vigente');
            $bienTrasladado = $this->bien('DEMO-CUS-003', $salaDestino, $tipo, $estadoFisico, $estadoDisponible, 'Traslado entre dependencias');
            $bienPrestamo = $this->bien('DEMO-CUS-004', $salaAdministrativa, $tipo, $estadoFisico, EstadoOperativoBien::where('codigo', 'PRESTAMO_EXTERNO')->firstOrFail(), 'Préstamo externo vencido');
            $bienDaniado = $this->bien('DEMO-CUS-005', $salaAdministrativa, $tipo, $estadoFisico, EstadoOperativoBien::where('codigo', 'EN_REVISION')->firstOrFail(), 'Devolución con daño');
            $bienMantenimiento = $this->bien('DEMO-CUS-006', $salaAdministrativa, $tipo, $estadoFisico, EstadoOperativoBien::where('codigo', 'EN_MANTENIMIENTO')->firstOrFail(), 'Mantenimiento');
            $bienInvestigacion = $this->bien('DEMO-CUS-007', $salaAdministrativa, $tipo, $estadoFisico, EstadoOperativoBien::where('codigo', 'EN_INVESTIGACION')->firstOrFail(), 'Investigación de pérdida');
            $bienAcademico = $this->bien('DEMO-CUS-008', $salaAcademica, $tipo, $estadoFisico, $estadoDisponible, 'Snapshot inventario académico');

            $this->custodia($bienConCustodia, $personaAnterior, null, now()->setDate(2026, 9, 1)->startOfDay());
            $custodiaActual = $this->custodia($bienConCustodia, $personaActual, true, now()->setDate(2026, 10, 1)->startOfDay());
            $this->evento('CAMBIO_RESPONSABLE', '11111111-1111-4111-8111-111111111111', $bienConCustodia, $salaAdministrativa, $salaAdministrativa, $personaAnterior, $personaActual);
            $this->evento('TRASLADO', '22222222-2222-4222-8222-222222222222', $bienTrasladado, $salaAdministrativa, $salaDestino);

            $prestamoVencido = PrestamoBien::firstOrCreate(
                ['observaciones' => '[DEMO] Préstamo externo vencido en seguimiento'],
                [
                    'tipoDestinatario' => 'EXTERNO', 'nombreDestinatarioExterno' => '[DEMO] Destinatario externo',
                    'entidadExterna' => '[DEMO] Entidad receptora', 'fechaPrestamo' => now()->subDays(10),
                    'fechaPrevistaRetorno' => now()->subDays(3)->toDateString(), 'estado' => 'VIGENTE',
                    'referenciaDocumental' => '[DEMO] PRÉSTAMO-01', 'fechaRegistro' => now()->subDays(10),
                ]
            );
            $detallePrestamo = PrestamoBienDetalle::firstOrCreate(
                ['idPrestamoBien' => $prestamoVencido->idPrestamoBien, 'idBien' => $bienPrestamo->idBien],
                ['idSalaOrigen' => $salaAdministrativa->idSala, 'nombreSalaOrigen' => $salaAdministrativa->nombre]
            );
            DB::table('prestamos_bien_vigentes')->insertOrIgnore([
                'idBien' => $bienPrestamo->idBien, 'idPrestamoBien' => $prestamoVencido->idPrestamoBien,
            ]);

            $prestamoDevuelto = PrestamoBien::firstOrCreate(
                ['observaciones' => '[DEMO] Préstamo con devolución dañada'],
                [
                    'tipoDestinatario' => 'EXTERNO', 'nombreDestinatarioExterno' => '[DEMO] Receptor de devolución',
                    'entidadExterna' => '[DEMO] Entidad receptora', 'fechaPrestamo' => now()->subDays(5),
                    'fechaPrevistaRetorno' => now()->subDay()->toDateString(), 'estado' => 'DEVUELTO',
                    'fechaRegistro' => now()->subDays(5),
                ]
            );
            $detalleDevuelto = PrestamoBienDetalle::firstOrCreate(
                ['idPrestamoBien' => $prestamoDevuelto->idPrestamoBien, 'idBien' => $bienDaniado->idBien],
                ['idSalaOrigen' => $salaAdministrativa->idSala, 'nombreSalaOrigen' => $salaAdministrativa->nombre]
            );
            DevolucionPrestamoBien::firstOrCreate(
                ['idPrestamoBienDetalle' => $detalleDevuelto->idPrestamoBienDetalle],
                [
                    'idSalaRetorno' => $salaAdministrativa->idSala, 'nombreSalaRetorno' => $salaAdministrativa->nombre,
                    'condicionFisica' => 'DAÑADO', 'danios' => '[DEMO] Daño sintético documentado.',
                    'requiereRevision' => true, 'fechaDevolucion' => now()->subDay(),
                ]
            );
            $bienDaniado->update(['condicionFisicaActual' => 'DAÑADO']);
            IncidenciaBien::firstOrCreate(
                ['idBien' => $bienInvestigacion->idBien, 'tipo' => 'PERDIDA', 'estado' => 'INVESTIGACION'],
                ['descripcion' => '[DEMO] Investigación sintética de pérdida.', 'fechaRegistro' => now(), 'created_at' => now()]
            );

            $inventario = Inventario::query()->where('observacion', '[DEMO] Inventario de sala académica')->first();
            if (!$inventario) {
                $serie = now()->format('Y') . '-II';
                $maximo = Inventario::query()->where('serie', $serie)->pluck('numero')->map(fn ($n) => (int) $n)->max() ?? 0;
                $inventario = Inventario::create([
                    'idProgramaEstudio' => $programa->idProgramaEstudio,
                    'idSala' => $salaAcademica->idSala,
                    'idDependencia' => null,
                    'serie' => $serie,
                    'numero' => str_pad((string) ($maximo + 1), 8, '0', STR_PAD_LEFT),
                    'idCoordinadorArea' => null, 'idAsistenteAreaT1' => null, 'idAsistenteAreaT2' => null,
                    'fechaEntrega' => now()->toDateString(),
                    'observacion' => '[DEMO] Inventario de sala académica',
                    'st_inventario' => 'ABIERTO', 'st_registro' => true,
                    'tipoUnidadSnapshot' => 'PROGRAMA', 'nombreUnidadSnapshot' => $programa->nombre,
                    'nombreSalaSnapshot' => $salaAcademica->nombre,
                    'pcTerminalCrea' => 'demo-synthetic',
                ]);
                $this->snapshotDetalle($inventario, $bienAcademico, $programa->nombre);
            }

            // Keep the current custody fixture discoverable without mutating pre-existing demo records.
            if (!$custodiaActual->exists) {
                throw new RuntimeException('No se pudo crear la custodia sintética esperada.');
            }
        });
    }

    private function bien(string $cbi, Sala $sala, Tipo $tipo, Estado $estado, EstadoOperativoBien $estadoOperativo, string $detalle): Bien
    {
        return Bien::firstOrCreate(
            ['cbi' => $cbi],
            [
                'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'idEstadoOperativo' => $estadoOperativo->idEstadoOperativo,
                'descripcion' => '[DEMO] ' . $detalle, 'st_registro' => true,
            ]
        );
    }

    private function custodia(Bien $bien, Personal $personal, ?bool $vigente, $inicio): CustodiaBien
    {
        $existente = CustodiaBien::query()->where('idBien', $bien->idBien)->where('idPersonal', $personal->idPersonal)->first();
        if ($existente) return $existente;
        return CustodiaBien::create([
            'idBien' => $bien->idBien, 'idPersonal' => $personal->idPersonal, 'vigente' => $vigente,
            'fechaInicio' => $inicio, 'fechaFin' => $vigente ? null : $inicio->copy()->addDays(14),
            'observaciones' => '[DEMO] Historial sintético de custodia.', 'fechaRegistro' => now(),
        ]);
    }

    private function evento(string $tipo, string $lote, Bien $bien, Sala $origen, Sala $destino, ?Personal $anterior = null, ?Personal $nuevo = null): void
    {
        $evento = MovimientoBien::firstOrCreate(
            ['lote' => $lote],
            ['tipo' => $tipo, 'fechaMovimiento' => now()->subDays(2), 'observaciones' => '[DEMO] Evento sintético.', 'fechaRegistro' => now()]
        );
        MovimientoBienDetalle::firstOrCreate(
            ['idMovimientoBien' => $evento->idMovimientoBien, 'idBien' => $bien->idBien],
            [
                'idSalaOrigen' => $origen->idSala, 'nombreSalaOrigen' => $origen->nombre,
                'idSalaDestino' => $destino->idSala, 'nombreSalaDestino' => $destino->nombre,
                'idPersonalAnterior' => $anterior?->idPersonal,
                'nombrePersonalAnterior' => $anterior ? trim($anterior->nombre . ' ' . $anterior->apellido) : null,
                'idPersonalNuevo' => $nuevo?->idPersonal,
                'nombrePersonalNuevo' => $nuevo ? trim($nuevo->nombre . ' ' . $nuevo->apellido) : null,
            ]
        );
    }

    private function snapshotDetalle(Inventario $inventario, Bien $bien, string $nombreUnidad): void
    {
        if (Detalle_Inventario::query()->where('idInventario', $inventario->idInventario)->where('idBien', $bien->idBien)->exists()) return;
        $bien->load(['tipo', 'estado', 'estadoOperativo', 'marca', 'modelo', 'custodiaVigente.personal']);
        Detalle_Inventario::create([
            'idInventario' => $inventario->idInventario, 'idBien' => $bien->idBien,
            'idTipo' => $bien->idTipo, 'nombreTipo' => $bien->tipo?->nombre,
            'cbi' => $bien->cbi, 'codigoPatrimonial' => $bien->codigoPatrimonial,
            'descripcion' => $bien->descripcion, 'idMarca' => $bien->idMarca, 'nombreMarca' => $bien->marca?->nombre,
            'idModelo' => $bien->idModelo, 'nombreModelo' => $bien->modelo?->nombre,
            'serieMedida' => $bien->serieMedida, 'idEstado' => $bien->idEstado, 'nombreEstado' => $bien->estado?->nombre,
            'idSalaSnapshot' => $bien->idSala, 'nombreSalaSnapshot' => $bien->sala?->nombre,
            'tipoUnidadSnapshot' => 'PROGRAMA', 'nombreUnidadSnapshot' => $nombreUnidad,
            'idCustodioSnapshot' => $bien->custodiaVigente?->idPersonal,
            'nombreCustodioSnapshot' => $bien->custodiaVigente?->personal
                ? trim($bien->custodiaVigente->personal->nombre . ' ' . $bien->custodiaVigente->personal->apellido) : null,
            'idEstadoOperativoSnapshot' => $bien->idEstadoOperativo,
            'nombreEstadoOperativoSnapshot' => $bien->estadoOperativo?->nombre,
            'condicionFisicaSnapshot' => $bien->condicionFisicaActual ?: $bien->estado?->nombre,
            'st_registro' => true,
        ]);
    }
}

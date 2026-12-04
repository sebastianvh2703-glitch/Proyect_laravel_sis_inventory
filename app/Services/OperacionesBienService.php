<?php

namespace App\Services;

use App\Models\Bien;
use App\Models\CustodiaBien;
use App\Models\EstadoOperativoBien;
use App\Models\MovimientoBien;
use App\Models\MovimientoBienDetalle;
use App\Models\Personal;
use App\Models\Sala;
use App\Models\Usuario;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OperacionesBienService
{
    public function estado(string $codigo): EstadoOperativoBien
    {
        return EstadoOperativoBien::query()->where('codigo', $codigo)->where('st_registro', true)->firstOrFail();
    }

    public function custodioActual(Bien $bien): ?CustodiaBien
    {
        return $bien->custodias()->where('vigente', true)->lockForUpdate()->first();
    }

    /** Bloquea las custodias vigentes del lote en el mismo orden estable de bienes. */
    public function bloquearCustodiasActuales(array $idsBienes): Collection
    {
        $idsBienes = array_values(array_unique(array_map('intval', $idsBienes)));
        sort($idsBienes, SORT_NUMERIC);
        if ($idsBienes === []) return collect();

        return CustodiaBien::query()->with('personal')
            ->whereIn('idBien', $idsBienes)
            ->where('vigente', true)
            ->orderBy('idBien')->orderBy('idCustodiaBien')
            ->lockForUpdate()->get()
            ->keyBy(fn (CustodiaBien $custodia) => (int) $custodia->idBien);
    }

    public function cambiarCustodio(
        Bien $bien,
        ?Personal $personal,
        Usuario $actor,
        ?string $observaciones = null,
        ?CustodiaBien $custodiaBloqueada = null,
        bool $custodiaYaBloqueada = false,
        ?EstadoOperativoBien $estadoCambio = null
    ): array
    {
        $actual = $custodiaYaBloqueada ? $custodiaBloqueada : $this->custodioActual($bien);
        $anterior = $actual?->personal;
        if ($actual) {
            $actual->update(['vigente' => null, 'fechaFin' => now(), 'idUsuarioFin' => $actor->idUsuario]);
        }

        $nuevo = null;
        if ($personal) {
            $nuevo = CustodiaBien::create([
                'idBien' => $bien->idBien,
                'idPersonal' => $personal->idPersonal,
                'vigente' => true,
                'fechaInicio' => now(),
                'fechaFin' => null,
                'idUsuarioInicio' => $actor->idUsuario,
                'observaciones' => $observaciones,
                'fechaRegistro' => now(),
            ]);
        }

        $bien->update(['idEstadoOperativo' => ($estadoCambio ?? $this->estado($personal ? 'ASIGNADO' : 'DISPONIBLE'))->idEstadoOperativo]);
        return [$anterior, $nuevo];
    }

    public function registrarEvento(string $tipo, Usuario $actor, array $bienes, array $detalles, ?string $observaciones = null, ?string $referencia = null, ?int $relacionado = null, ?string $motivo = null): MovimientoBien
    {
        $evento = MovimientoBien::create([
            'lote' => (string) \Illuminate\Support\Str::uuid(),
            'tipo' => $tipo,
            'fechaMovimiento' => now(),
            'idUsuario' => $actor->idUsuario,
            'nombreUsuario' => $actor->nickname,
            'observaciones' => $observaciones,
            'referenciaDocumental' => $referencia,
            'idMovimientoRelacionado' => $relacionado,
            'motivoCorreccion' => $motivo,
            'fechaRegistro' => now(),
        ]);

        if ($bienes === []) return $evento;

        $filasDetalle = [];
        $metadataPorBien = [];
        $idsBienesEvento = array_map(fn (Bien $bien) => (int) $bien->idBien, $bienes);

        // La API del servicio también acepta entradas generales. Conserva el
        // comportamiento previo si un llamador entrega el mismo bien más de una vez.
        if (count($idsBienesEvento) !== count(array_unique($idsBienesEvento))) {
            return $this->registrarDetallesIndividuales($evento, $bienes, $detalles);
        }

        foreach ($bienes as $indice => $bien) {
            $detalle = $detalles[$indice] ?? [];
            $origen = $detalle['origen'] ?? null;
            $destino = $detalle['destino'] ?? null;
            $anterior = $detalle['anterior'] ?? null;
            $nuevo = $detalle['nuevo'] ?? null;
            $tieneSnapshotGrupos = array_key_exists('gruposOrigen', $detalle) && array_key_exists('gruposDestino', $detalle);
            $idBien = (int) $bien->idBien;
            $metadataPorBien[$idBien] = ['detalle' => $detalle, 'snapshotCompleto' => $tieneSnapshotGrupos];
            $filasDetalle[] = [
                'idMovimientoBien' => $evento->idMovimientoBien,
                'idBien' => $idBien,
                'gruposSnapshotCompleto' => $tieneSnapshotGrupos,
                'idSalaOrigen' => $origen?->idSala,
                'nombreSalaOrigen' => $origen?->nombre,
                'idSalaDestino' => $destino?->idSala,
                'nombreSalaDestino' => $destino?->nombre,
                'idPersonalAnterior' => $anterior?->idPersonal,
                'nombrePersonalAnterior' => $anterior ? trim($anterior->nombre . ' ' . $anterior->apellido) : null,
                'idPersonalNuevo' => $nuevo?->idPersonal,
                'nombrePersonalNuevo' => $nuevo ? trim($nuevo->nombre . ' ' . $nuevo->apellido) : null,
            ];
        }

        DB::table('movimiento_bien_detalles')->insert($filasDetalle);
        $idsDetallePorBien = DB::table('movimiento_bien_detalles')
            ->where('idMovimientoBien', $evento->idMovimientoBien)
            ->whereIn('idBien', $idsBienesEvento)
            ->pluck('idMovimientoBienDetalle', 'idBien');

        if ($idsDetallePorBien->count() !== count($idsBienesEvento)) {
            throw new \RuntimeException('No se pudieron resolver todos los detalles del movimiento registrado.');
        }

        $snapshotsGrupos = [];
        foreach ($metadataPorBien as $idBien => $metadata) {
            if (!$metadata['snapshotCompleto']) continue;
            foreach (['origen' => $metadata['detalle']['gruposOrigen'], 'destino' => $metadata['detalle']['gruposDestino']] as $lado => $grupos) {
                foreach ($grupos as $grupo) {
                    $snapshotsGrupos[] = [
                        'idMovimientoBienDetalle' => (int) $idsDetallePorBien[$idBien],
                        'lado' => $lado,
                        'idGrupo' => $grupo->idGrupo,
                        'nombreGrupo' => $grupo->nombre,
                    ];
                }
            }
        }

        if ($snapshotsGrupos !== []) {
            DB::table('movimiento_bien_detalle_grupos')->insert($snapshotsGrupos);
        }

        return $evento;
    }

    private function registrarDetallesIndividuales(MovimientoBien $evento, array $bienes, array $detalles): MovimientoBien
    {
        $snapshotsGrupos = [];
        foreach ($bienes as $indice => $bien) {
            $detalle = $detalles[$indice] ?? [];
            $origen = $detalle['origen'] ?? null;
            $destino = $detalle['destino'] ?? null;
            $anterior = $detalle['anterior'] ?? null;
            $nuevo = $detalle['nuevo'] ?? null;
            $tieneSnapshotGrupos = array_key_exists('gruposOrigen', $detalle) && array_key_exists('gruposDestino', $detalle);
            $registroDetalle = MovimientoBienDetalle::create([
                'idMovimientoBien' => $evento->idMovimientoBien,
                'idBien' => $bien->idBien,
                'gruposSnapshotCompleto' => $tieneSnapshotGrupos,
                'idSalaOrigen' => $origen?->idSala,
                'nombreSalaOrigen' => $origen?->nombre,
                'idSalaDestino' => $destino?->idSala,
                'nombreSalaDestino' => $destino?->nombre,
                'idPersonalAnterior' => $anterior?->idPersonal,
                'nombrePersonalAnterior' => $anterior ? trim($anterior->nombre . ' ' . $anterior->apellido) : null,
                'idPersonalNuevo' => $nuevo?->idPersonal,
                'nombrePersonalNuevo' => $nuevo ? trim($nuevo->nombre . ' ' . $nuevo->apellido) : null,
            ]);
            if (!$tieneSnapshotGrupos) continue;
            foreach (['origen' => $detalle['gruposOrigen'], 'destino' => $detalle['gruposDestino']] as $lado => $grupos) {
                foreach ($grupos as $grupo) {
                    $snapshotsGrupos[] = [
                        'idMovimientoBienDetalle' => $registroDetalle->idMovimientoBienDetalle,
                        'lado' => $lado,
                        'idGrupo' => $grupo->idGrupo,
                        'nombreGrupo' => $grupo->nombre,
                    ];
                }
            }
        }
        if ($snapshotsGrupos !== []) DB::table('movimiento_bien_detalle_grupos')->insert($snapshotsGrupos);

        return $evento;
    }

    public function bloquearSiInventarioAbierto(?Sala $sala): void
    {
        if (!$sala) return;
        // A locking read observes commits made while this transaction waited
        // for the sala lock instead of reusing a REPEATABLE READ snapshot.
        if ($sala->inventarios()->where('st_registro', true)->where('st_inventario', 'ABIERTO')->lockForUpdate()->first()) {
            abort(409, 'No se puede cambiar la ubicación mientras exista un inventario abierto en la sala.');
        }
    }
}

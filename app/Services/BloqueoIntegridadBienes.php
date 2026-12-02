<?php

namespace App\Services;

use App\Models\Bien;
use App\Models\Grupo;
use App\Models\Sala;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Centraliza el orden de bloqueo de las escrituras que comparten ubicación y grupos:
 * salas (ID ascendente) -> bienes (ID ascendente) -> grupos (ID ascendente) -> pivot.
 */
class BloqueoIntegridadBienes
{
    public function mapaSalasDeBienes(array $idsBienes): array
    {
        $idsBienes = $this->idsOrdenados($idsBienes);
        $mapa = array_fill_keys($idsBienes, null);
        $filas = Bien::query()->whereIn('idBien', $idsBienes)->orderBy('idBien')->get(['idBien', 'idSala']);

        if ($filas->count() !== count($idsBienes)) {
            abort(404, 'Uno o más bienes ya no existen.');
        }

        foreach ($filas as $fila) {
            $mapa[(int) $fila->idBien] = $fila->idSala === null ? null : (int) $fila->idSala;
        }

        return $mapa;
    }

    /** Bloquea y devuelve las salas ordenadas; incluye soft-deleted para rechazarlas explícitamente. */
    public function bloquearSalas(array $idsSalas): Collection
    {
        $idsSalas = $this->idsOrdenados($idsSalas);
        if ($idsSalas === []) return collect();

        $salas = Sala::withTrashed()->with(['programaEstudio', 'dependencia'])
            ->whereIn('idSala', $idsSalas)->orderBy('idSala')->lockForUpdate()->get();

        if ($salas->count() !== count($idsSalas)) {
            abort(409, 'La sala cambió o dejó de existir durante la operación.');
        }

        return $salas->keyBy(fn (Sala $sala) => (int) $sala->idSala);
    }

    /** Bloquea y devuelve bienes en orden estable. */
    public function bloquearBienes(array $idsBienes, bool $soloActivos = true): Collection
    {
        $idsBienes = $this->idsOrdenados($idsBienes);
        if ($idsBienes === []) return collect();

        $consulta = ($soloActivos ? Bien::query() : Bien::withTrashed())
            ->whereIn('idBien', $idsBienes)->orderBy('idBien')->lockForUpdate();
        if ($soloActivos) $consulta->where('st_registro', true);
        $bienes = $consulta->get();

        if ($bienes->count() !== count($idsBienes)) {
            abort(409, 'Uno o más bienes cambiaron de estado durante la operación.');
        }

        return $bienes->keyBy(fn (Bien $bien) => (int) $bien->idBien);
    }

    /** Obtiene el estado de la pivot por bien, incluyendo bienes sin grupo. */
    public function idsGruposPorBien(array $idsBienes): array
    {
        $idsBienes = $this->idsOrdenados($idsBienes);
        $mapa = array_fill_keys($idsBienes, []);
        if ($idsBienes === []) return $mapa;

        foreach (DB::table('bien_grupo')->whereIn('idBien', $idsBienes)
            ->orderBy('idBien')->orderBy('idGrupo')->get(['idBien', 'idGrupo']) as $fila) {
            $mapa[(int) $fila->idBien][] = (int) $fila->idGrupo;
        }

        return $mapa;
    }

    /** Bloquea todos los grupos en orden estable, incluidos los históricos inactivos. */
    public function bloquearGrupos(array $idsGrupos): Collection
    {
        $idsGrupos = $this->idsOrdenados($idsGrupos);
        if ($idsGrupos === []) return collect();

        $grupos = Grupo::withTrashed()->whereIn('idGrupo', $idsGrupos)
            ->orderBy('idGrupo')->lockForUpdate()->get();

        if ($grupos->count() !== count($idsGrupos)) {
            abort(409, 'Una asociación de grupo cambió durante la operación.');
        }

        return $grupos->keyBy(fn (Grupo $grupo) => (int) $grupo->idGrupo);
    }

    /** Bloquea las filas pivot después de bloquear sus bienes y grupos. */
    public function bloquearAsociaciones(array $idsBienes): void
    {
        $idsBienes = $this->idsOrdenados($idsBienes);
        if ($idsBienes === []) return;

        DB::table('bien_grupo')->whereIn('idBien', $idsBienes)
            ->orderBy('idBien')->orderBy('idGrupo')->lockForUpdate()->get(['idBien', 'idGrupo']);
    }

    private function idsOrdenados(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn (int $id) => $id > 0)));
        sort($ids, SORT_NUMERIC);

        return $ids;
    }
}

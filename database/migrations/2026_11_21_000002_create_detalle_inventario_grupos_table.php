<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('detalle_inventario_grupos', function (Blueprint $table) {
            $table->id('idDetalleInventarioGrupo');
            $table->foreignId('idInventarioDetalle')
                ->constrained('detalle_inventarios', 'idInventarioDetalle')->cascadeOnDelete();
            $table->foreignId('idGrupo')->nullable()
                ->constrained('grupos', 'idGrupo')->nullOnDelete();
            $table->string('nombreGrupo', 60);
            $table->unique(['idInventarioDetalle', 'idGrupo'], 'detalle_grupo_snapshot_unique');
            $table->index(['idGrupo', 'idInventarioDetalle'], 'detalle_grupo_snapshot_lookup');
        });

        DB::table('detalle_inventarios')
            ->whereNotNull('idGrupo')
            ->whereNotNull('nombreGrupo')
            ->select(['idInventarioDetalle', 'idGrupo', 'nombreGrupo'])
            ->orderBy('idInventarioDetalle')
            ->chunk(500, function ($detalles): void {
                DB::table('detalle_inventario_grupos')->insertOrIgnore(
                    $detalles->map(fn ($detalle) => [
                        'idInventarioDetalle' => $detalle->idInventarioDetalle,
                        'idGrupo' => $detalle->idGrupo,
                        'nombreGrupo' => $detalle->nombreGrupo,
                    ])->all()
                );
            });
    }

    public function down(): void
    {
        $perderiaSnapshots = DB::table('detalle_inventario_grupos as dig')
            ->leftJoin('detalle_inventarios as di', 'di.idInventarioDetalle', '=', 'dig.idInventarioDetalle')
            ->where(function ($query) {
                $query->whereNull('di.idInventarioDetalle')
                    ->orWhereNull('di.idGrupo')
                    ->orWhereNull('di.nombreGrupo')
                    ->orWhereColumn('di.idGrupo', '<>', 'dig.idGrupo')
                    ->orWhereColumn('di.nombreGrupo', '<>', 'dig.nombreGrupo');
            })->exists();

        if ($perderiaSnapshots) {
            throw new RuntimeException('No se puede revertir detalle_inventario_grupos sin perder snapshots que difieren del snapshot histórico original.');
        }

        Schema::dropIfExists('detalle_inventario_grupos');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('movimiento_bien_detalles', function (Blueprint $table): void {
            $table->boolean('gruposSnapshotCompleto')->default(false)->after('idBien');
        });

        Schema::create('movimiento_bien_detalle_grupos', function (Blueprint $table): void {
            $table->id('idMovimientoBienDetalleGrupo');
            $table->foreignId('idMovimientoBienDetalle')
                ->constrained('movimiento_bien_detalles', 'idMovimientoBienDetalle')
                ->cascadeOnDelete();
            $table->string('lado', 12);
            $table->foreignId('idGrupo')->nullable()
                ->constrained('grupos', 'idGrupo')->nullOnDelete();
            $table->string('nombreGrupo', 120);
            $table->unique(['idMovimientoBienDetalle', 'lado', 'idGrupo'], 'mov_det_grupo_lado_unique');
            $table->index(['idGrupo', 'lado'], 'mov_det_grupo_lookup');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('movimiento_bien_detalle_grupos')
            && DB::table('movimiento_bien_detalle_grupos')->exists()) {
            throw new \RuntimeException('No se puede revertir la migración: se perderían snapshots históricos de grupos en movimientos.');
        }
        if (Schema::hasTable('movimiento_bien_detalles')
            && DB::table('movimiento_bien_detalles')->where('gruposSnapshotCompleto', true)->exists()) {
            throw new \RuntimeException('No se puede revertir la migración: se perdería el marcador de snapshots de grupos.');
        }

        Schema::dropIfExists('movimiento_bien_detalle_grupos');

        Schema::table('movimiento_bien_detalles', function (Blueprint $table): void {
            $table->dropColumn('gruposSnapshotCompleto');
        });
    }
};

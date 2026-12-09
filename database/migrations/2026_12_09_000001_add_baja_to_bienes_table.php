<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Una baja es un bien desactivado con motivo, fecha y trámite. El trámite
 * (PENDIENTE -> ENVIADO) lo mueve el reporte de bajas al enviarse a la DRELM.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bienes', function (Blueprint $table) {
            $table->timestamp('fechaBaja')->nullable();
            $table->string('motivoBaja', 20)->nullable();
            $table->string('detalleBaja', 250)->nullable();
            $table->string('tramiteBaja', 20)->nullable();
            $table->string('oficioBaja', 60)->nullable();
            $table->timestamp('fechaEnvioBaja')->nullable();
        });

        // Los bienes ya inactivos entran como bajas pendientes con motivo "Otro".
        \Illuminate\Support\Facades\DB::table('bienes')->where('st_registro', false)->whereNull('deleted_at')
            ->update(['fechaBaja' => \Illuminate\Support\Facades\DB::raw('COALESCE(fechaModifica, fechaCrea)'), 'motivoBaja' => 'OTRO', 'tramiteBaja' => 'PENDIENTE']);
    }

    public function down(): void
    {
        Schema::table('bienes', function (Blueprint $table) {
            $table->dropColumn(['fechaBaja', 'motivoBaja', 'detalleBaja', 'tramiteBaja', 'oficioBaja', 'fechaEnvioBaja']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referencias_historicas_bien', function (Blueprint $table) {
            $table->id('idReferenciaHistoricaBien');
            $table->foreignId('idBien')->constrained('bienes', 'idBien')->onDelete('restrict');
            $table->unsignedSmallInteger('anioReferencia');
            $table->text('valorOriginal');
            $table->string('hojaOrigen', 100)->nullable();
            $table->unsignedInteger('filaOrigen')->nullable();
            $table->softDeletes();
            $table->unsignedBigInteger('idUsuarioCrea')->nullable();
            $table->timestamp('fechaCrea')->useCurrent();
            $table->string('pcTerminalCrea', 45);
            $table->unsignedBigInteger('idUsuarioModifica')->nullable();
            $table->timestamp('fechaModifica')->nullable();
            $table->string('pcTerminalModifica', 45)->nullable();

            $table->index(['idBien', 'anioReferencia']);
        });
    }

    public function down(): void
    {
        if (DB::table('referencias_historicas_bien')->exists()) {
            throw new RuntimeException('No se puede revertir la migración: hay referencias históricas que se perderían.');
        }

        Schema::dropIfExists('referencias_historicas_bien');
    }
};

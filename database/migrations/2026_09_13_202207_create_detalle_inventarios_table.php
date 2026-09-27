<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('detalle_inventarios', function (Blueprint $table) {
            //id
            $table->id('idInventarioDetalle');
            //relaciones
            $table->foreignId('idInventario')->constrained('inventarios', 'idInventario')->onDelete('cascade');
            $table->foreignId('idBien')->constrained('bienes', 'idBien')->onDelete('restrict');
            //foto historica: ubicacion y clasificacion
            $table->foreignId('idGrupo')->nullable()->constrained('grupos', 'idGrupo')->onDelete('set null');
            $table->string('nombreGrupo', 60)->nullable();         
            $table->foreignId('idTipo')->constrained('tipos', 'idTipo')->onDelete('restrict');
            $table->string('nombreTipo', 60);
            //foto historica: identificacion del bien
            $table->string('cbi', 20)->nullable();
            $table->string('nroDRELM', 20)->nullable();
            $table->string('descripcion', 150);
            //foto historica: marca, modelo y serie
            $table->foreignId('idMarca')->nullable()->constrained('marcas', 'idMarca')->onDelete('set null');
            $table->string('nombreMarca', 60)->nullable();
            $table->foreignId('idModelo')->nullable()->constrained('modelos', 'idModelo')->onDelete('set null');
            $table->string('nombreModelo', 60)->nullable();
            $table->string('serieMedida', 100)->nullable();
            //foto historica: condicion fisica del activo
            $table->foreignId('idEstado')->constrained('estados', 'idEstado')->onDelete('restrict');
            $table->string('nombreEstado', 60); // "BUENO", "MALO", "REGULAR"
            $table->string('otrasEspecificaciones', 250)->nullable();
            //estado
            $table->boolean('st_registro')->default(true);
            $table->softDeletes();
            //auditoria creacion
            $table->unsignedBigInteger('idUsuarioCrea')->nullable();
            $table->timestamp('fechaCrea')->useCurrent();
            $table->string('pcTerminalCrea', 45);
            //auditoria modificacion
            $table->unsignedBigInteger('idUsuarioModifica')->nullable();
            $table->timestamp('fechaModifica')->nullable();
            $table->string('pcTerminalModifica', 45)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('detalle_inventarios');
    }
};

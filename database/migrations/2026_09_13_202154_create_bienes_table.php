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
        Schema::create('bienes', function (Blueprint $table) {
            //id
            $table->id('idBien');
            //relaciones de ubicacion
            $table->foreignId('idSala')->nullable()->constrained('salas', 'idSala')->onDelete('set null');
            $table->foreignId('idGrupo')->nullable()->constrained('grupos', 'idGrupo')->onDelete('set null');
            //relaciones de clasificacion
            $table->foreignId('idTipo')->constrained('tipos', 'idTipo')->onDelete('restrict');
            $table->foreignId('idEstado')->constrained('estados', 'idEstado')->onDelete('restrict');          
            //relaciones de marca/modelo
            $table->foreignId('idMarca')->nullable()->constrained('marcas', 'idMarca')->onDelete('set null');
            $table->foreignId('idModelo')->nullable()->constrained('modelos', 'idModelo')->onDelete('set null');
            //identificacion y detalles
            $table->string('cbi', 20)->unique()->nullable();
            $table->string('descripcion', 150); 
            $table->string('serieMedida', 100)->nullable();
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
        Schema::dropIfExists('bienes');
    }
};

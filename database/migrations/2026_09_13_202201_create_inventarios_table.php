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
        Schema::create('inventarios', function (Blueprint $table) {
            //id
            $table->id('idInventario');
            //relaciones
            $table->foreignId('idProgramaEstudio')->constrained('programa_estudios', 'idProgramaEstudio')->onDelete('restrict');
            $table->foreignId('idSala')->constrained('salas', 'idSala')->onDelete('restrict');
            //identificacion del documento correlativo
            $table->string('serie', 10); // "2026-I" o "2026-II"
            $table->string('numero', 8); // "00000001"
            $table->boolean('inventarioDRELM')->default(false);
            //responsables asignados
            $table->foreignId('idCoordinadorArea')->constrained('personales', 'idPersonal')->onDelete('restrict');
            $table->foreignId('idAsistenteAreaT1')->constrained('personales', 'idPersonal')->onDelete('restrict');
            $table->foreignId('idAsistenteAreaT2')->nullable()->constrained('personales', 'idPersonal')->onDelete('set null');
            //detalles del proceso
            $table->date('fechaEntrega')->nullable();
            $table->string('observacion', 500)->nullable();
            //estado
            $table->string('st_inventario', 20)->default('ABIERTO'); // ABIERTO, CERRADO, ANULADO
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
            //restriccion
            $table->unique(['serie', 'numero']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventarios');
    }
};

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
        Schema::create('grupos', function (Blueprint $table) {
            //id
            $table->id('idGrupo');
            //restricciones
            $table->foreignId('idSala')->nullable()->constrained('salas',  'idSala')->onDelete('set null');
            //obligatorio
            $table->string('nombre', 60);
            //opcional
            $table->string('observacion', 200)->nullable();
            //estado
            $table->boolean('st_registro')->default(true);
            $table->softDeletes();
            //auditoría Creación
            $table->unsignedBigInteger('idUsuarioCrea')->nullable();
            $table->timestamp('fechaCrea')->useCurrent();
            $table->string('pcTerminalCrea', 45);
            //auditoría Modificación
            $table->unsignedBigInteger('idUsuarioModifica')->nullable();
            $table->timestamp('fechaModifica')->nullable();
            $table->string('pcTerminalModifica', 45)->nullable();
            //restriccion
            $table->unique(['idSala', 'nombre']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('grupos');
    }
};

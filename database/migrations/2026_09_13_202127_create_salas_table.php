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
        Schema::create('salas', function (Blueprint $table) {
            //id
            $table->id('idSala');
            //relaciones
            $table->foreignId('idProgramaEstudio')->nullable()->constrained('programa_estudios', 'idProgramaEstudio')->onDelete('set null');
            //obligatorio
            $table->string('nombre', 60); 
            //opcionale
            $table->string('ubicacion', 150)->nullable(); 
            $table->string('observacion', 200)->nullable();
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
            //restriccion
            $table->unique(['idProgramaEstudio', 'nombre']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('salas');
    }
};

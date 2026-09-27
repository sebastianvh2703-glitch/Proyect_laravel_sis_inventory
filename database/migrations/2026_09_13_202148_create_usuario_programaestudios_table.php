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
        Schema::create('usuario_programaestudios', function (Blueprint $table) {
            //id
            $table->id('idUsuarioProgramaEstudio');
            //Relaciones
            $table->foreignId('idUsuario')->constrained('usuarios', 'idUsuario')->onDelete('cascade');
            $table->foreignId('idProgramaEstudio')->constrained('programa_estudios', 'idProgramaEstudio')->onDelete('cascade');
            $table->boolean('acceso')->default(true);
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
            $table->unique(['idUsuario', 'idProgramaEstudio']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('usuario_programaestudios');
    }
};

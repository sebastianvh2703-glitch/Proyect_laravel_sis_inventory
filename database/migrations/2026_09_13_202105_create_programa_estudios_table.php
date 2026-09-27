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
        Schema::create('programa_estudios', function (Blueprint $table) {
            //id
            $table->id('idProgramaEstudio');
            //Relación con Institucion
            $table->foreignId('idInstitucion')->constrained('instituciones', 'idInstitucion')->onDelete('restrict');
            //obligatorio
            $table->string('nombre', 150)->unique();
            //opcional
            $table->string('descripcion', 250)->nullable();
            $table->string('observacion', 250)->nullable();
            //Relaciones
            $table->foreignId('idCoordinadorArea')->nullable()->constrained('personales', 'idPersonal')->onDelete('set null');
            $table->foreignId('idAsistenteAreaT1')->nullable()->constrained('personales', 'idPersonal')->onDelete('set null');
            $table->foreignId('idAsistenteAreaT2')->nullable()->constrained('personales', 'idPersonal')->onDelete('set null');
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
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('programa_estudios');
    }
};

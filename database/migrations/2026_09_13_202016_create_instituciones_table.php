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
        Schema::create('instituciones', function (Blueprint $table) {
            //id
            $table->id('idInstitucion');
            //obligatorio
            $table->char('ruc', 11);
            $table->string('nombre', 150)->unique();
            //opcional
            $table->unsignedSmallInteger('fundadoEn')->nullable();
            $table->string('direccion', 150)->nullable();
            $table->string('sitioWeb', 150)->nullable();
            $table->string('telefono', 20)->nullable();
            $table->string('email', 100)->nullable();
            $table->string('director', 150)->nullable();
            $table->text('mision')->nullable();
            $table->text('vision')->nullable();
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
        Schema::dropIfExists('instituciones');
    }
};

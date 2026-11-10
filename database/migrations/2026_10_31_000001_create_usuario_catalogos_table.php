<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usuario_catalogos', function (Blueprint $table) {
            $table->id('idUsuarioCatalogo');
            $table->unsignedBigInteger('idUsuario');
            $table->string('catalogo', 30);
            $table->boolean('puede_editar')->default(false);
            $table->unsignedBigInteger('idUsuarioCrea')->nullable();
            $table->dateTime('fechaCrea')->nullable();
            $table->string('pcTerminalCrea', 45)->nullable();
            $table->unsignedBigInteger('idUsuarioModifica')->nullable();
            $table->dateTime('fechaModifica')->nullable();
            $table->string('pcTerminalModifica', 45)->nullable();

            $table->foreign('idUsuario')->references('idUsuario')->on('usuarios')->onDelete('cascade');
            $table->unique(['idUsuario', 'catalogo'], 'uq_usuario_catalogo');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usuario_catalogos');
    }
};

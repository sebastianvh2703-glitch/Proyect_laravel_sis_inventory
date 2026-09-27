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
        Schema::create('usuarios', function (Blueprint $table) {
            //id
            $table->id('idUsuario');
            //obligatorio
            $table->string('nickname', 20)->unique();
            $table->string('password', 255);
            //relaciones
            $table->foreignId('idPersonal')->unique()->constrained('personales', 'idPersonal')->onDelete('cascade');
            $table->foreignId('idRol')->constrained('roles', 'idRol')->onDelete('restrict');
            //estado
            $table->boolean('st_registro')->default(true);
            $table->softDeletes();
            //laravel auth
            $table->rememberToken();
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
        Schema::dropIfExists('usuarios');
    }
};

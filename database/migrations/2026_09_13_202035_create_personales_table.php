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
        Schema::create('personales', function (Blueprint $table) {
            //id
            $table->id('idPersonal');
            //obligatorio
            $table->string('apellido',60);
            $table->string('nombre',60);
            $table->char('dni',8)->unique();
            //opcional
            $table->string('email',100)->unique()->nullable();
            $table->string('telefono',20)->nullable();
            $table->string('direccion',100)->nullable();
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
        Schema::dropIfExists('personales');
    }
};

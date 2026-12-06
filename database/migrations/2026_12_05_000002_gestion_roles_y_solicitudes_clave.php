<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            // null = usar el límite general de config/inventra.php
            $table->unsignedSmallInteger('limite_altas_mensual')->nullable();
        });

        Schema::create('solicitudes_clave', function (Blueprint $table) {
            $table->id('idSolicitudClave');
            $table->unsignedBigInteger('idUsuario')->index();
            $table->string('estado', 12)->default('PENDIENTE')->index();
            $table->string('ip', 45)->nullable();
            $table->unsignedBigInteger('idAtendio')->nullable();
            $table->dateTime('fechaAtencion')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitudes_clave');
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropColumn('limite_altas_mensual');
        });
    }
};

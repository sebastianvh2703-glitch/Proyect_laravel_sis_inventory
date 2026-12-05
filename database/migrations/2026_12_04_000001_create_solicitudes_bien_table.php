<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('solicitudes_bien', function (Blueprint $table) {
            $table->id('idSolicitud');
            $table->string('tipo', 16);
            $table->unsignedBigInteger('idBien')->index();
            $table->unsignedBigInteger('idSalaOrigen');
            $table->unsignedBigInteger('idSalaDestino');
            $table->unsignedBigInteger('idSolicitante')->index();
            $table->date('fechaRetorno')->nullable();
            $table->string('motivo', 500);
            $table->string('estado', 16)->default('PENDIENTE')->index();
            $table->unsignedBigInteger('idResolutor')->nullable();
            $table->string('respuesta', 500)->nullable();
            $table->dateTime('fechaResolucion')->nullable();
            // Nombres al momento de solicitar, para que el historial no cambie.
            $table->string('bienSnapshot', 255);
            $table->string('salaOrigenSnapshot', 191);
            $table->string('salaDestinoSnapshot', 191);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitudes_bien');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notificacion_eventos', function (Blueprint $table) {
            $table->id('idNotificacionEvento');
            $table->string('tipo', 64);
            $table->string('claveUnica', 191)->unique();
            $table->string('titulo', 160);
            $table->text('descripcion');
            $table->string('tipoObjetivo', 32)->nullable();
            $table->unsignedBigInteger('idObjetivo')->nullable();
            $table->json('contexto')->nullable();
            $table->dateTime('fechaEvento');
            $table->timestamps();
            $table->index(['tipoObjetivo', 'idObjetivo'], 'notificacion_objetivo_idx');
        });

        Schema::create('notificacion_entregas', function (Blueprint $table) {
            $table->id('idNotificacionEntrega');
            $table->foreignId('idNotificacionEvento')
                ->constrained('notificacion_eventos', 'idNotificacionEvento')
                ->cascadeOnDelete();
            $table->foreignId('idUsuario')
                ->constrained('usuarios', 'idUsuario')
                ->cascadeOnDelete();
            $table->dateTime('leidaEn')->nullable();
            $table->dateTime('archivadaEn')->nullable();
            $table->timestamps();
            $table->unique(['idNotificacionEvento', 'idUsuario'], 'notificacion_entrega_destinatario_unique');
            $table->index(['idUsuario', 'leidaEn', 'idNotificacionEntrega'], 'notificacion_bandeja_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notificacion_entregas');
        Schema::dropIfExists('notificacion_eventos');
    }
};

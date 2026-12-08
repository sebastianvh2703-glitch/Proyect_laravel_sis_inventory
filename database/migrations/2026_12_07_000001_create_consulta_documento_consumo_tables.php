<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consumo_consultas_documento', function (Blueprint $table): void {
            $table->char('periodo', 7)->primary();
            $table->unsignedInteger('intentos_externos')->default(0);
            $table->timestamps();
        });

        Schema::create('consultas_documento_intentos', function (Blueprint $table): void {
            $table->id();
            $table->char('periodo', 7);
            $table->string('tipo_documento', 3);
            $table->string('origen', 12);
            $table->string('resultado', 32);
            $table->unsignedInteger('duracion_ms')->nullable();
            $table->uuid('correlacion')->unique();
            $table->timestamp('created_at');
            $table->index(['periodo', 'origen', 'tipo_documento'], 'consultas_doc_periodo_origen_tipo_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultas_documento_intentos');
        Schema::dropIfExists('consumo_consultas_documento');
    }
};

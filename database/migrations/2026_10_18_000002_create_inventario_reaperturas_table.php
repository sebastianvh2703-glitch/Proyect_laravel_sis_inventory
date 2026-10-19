<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventario_reaperturas', function (Blueprint $table) {
            $table->id('idInventarioReapertura');
            $table->foreignId('idInventario')
                ->constrained('inventarios', 'idInventario')
                ->onDelete('restrict');
            $table->unsignedBigInteger('idUsuario')->nullable();
            $table->string('estadoAnterior', 20)->default('CERRADO');
            $table->text('motivo');
            $table->timestamp('fechaReapertura')->useCurrent();
            $table->string('pcTerminal', 45)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventario_reaperturas');
    }
};

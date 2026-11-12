<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bienes', function (Blueprint $table) {
            $table->string('codigoPatrimonial', 30)->nullable();
            $table->string('color', 60)->nullable();
        });

        Schema::table('detalle_inventarios', function (Blueprint $table) {
            $table->string('codigoPatrimonial', 30)->nullable();
            $table->string('color', 60)->nullable();
        });
    }

    public function down(): void
    {
        $hayDatosBienes = DB::table('bienes')
            ->whereNotNull('codigoPatrimonial')
            ->orWhereNotNull('color')
            ->exists();

        $haySnapshots = DB::table('detalle_inventarios')
            ->whereNotNull('codigoPatrimonial')
            ->orWhereNotNull('color')
            ->exists();

        if ($hayDatosBienes || $haySnapshots) {
            throw new RuntimeException('No se puede revertir la migración: hay códigos patrimoniales o colores que se perderían.');
        }

        Schema::table('detalle_inventarios', function (Blueprint $table) {
            $table->dropColumn(['codigoPatrimonial', 'color']);
        });

        Schema::table('bienes', function (Blueprint $table) {
            $table->dropColumn(['codigoPatrimonial', 'color']);
        });
    }
};

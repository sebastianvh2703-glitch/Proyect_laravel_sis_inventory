<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventarios', function (Blueprint $table) {
            $table->dateTime('fechaCierre')->nullable();
            $table->dateTime('fechaAnulacion')->nullable();
        });
    }

    public function down(): void
    {
        $hayFechasRegistradas = DB::table('inventarios')
            ->whereNotNull('fechaCierre')
            ->orWhereNotNull('fechaAnulacion')
            ->exists();

        if ($hayFechasRegistradas) {
            throw new RuntimeException('No se puede revertir la migración: hay fechas de cierre o anulación que se perderían.');
        }

        Schema::table('inventarios', function (Blueprint $table) {
            $table->dropColumn(['fechaCierre', 'fechaAnulacion']);
        });
    }
};

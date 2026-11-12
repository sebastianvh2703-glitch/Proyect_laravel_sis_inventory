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
            $table->unsignedBigInteger('idCoordinadorArea')->nullable()->change();
            $table->unsignedBigInteger('idAsistenteAreaT1')->nullable()->change();
            $table->string('nombreCoordinadorArea')->nullable();
            $table->string('nombreAsistenteAreaT1')->nullable();
            $table->string('nombreAsistenteAreaT2')->nullable();
        });
    }

    public function down(): void
    {
        $haySnapshots = DB::table('inventarios')
            ->whereNotNull('nombreCoordinadorArea')
            ->orWhereNotNull('nombreAsistenteAreaT1')
            ->orWhereNotNull('nombreAsistenteAreaT2')
            ->exists();

        if ($haySnapshots) {
            throw new RuntimeException('No se puede revertir la migraciÃ³n: hay snapshots de responsables que se perderÃ­an.');
        }

        $hayResponsablesNulos = DB::table('inventarios')
            ->whereNull('idCoordinadorArea')
            ->orWhereNull('idAsistenteAreaT1')
            ->exists();

        if ($hayResponsablesNulos) {
            throw new RuntimeException('No se puede revertir la migración: hay inventarios sin coordinador o asistente T1.');
        }

        Schema::table('inventarios', function (Blueprint $table) {
            $table->dropColumn([
                'nombreCoordinadorArea',
                'nombreAsistenteAreaT1',
                'nombreAsistenteAreaT2',
            ]);
            $table->unsignedBigInteger('idCoordinadorArea')->nullable(false)->change();
            $table->unsignedBigInteger('idAsistenteAreaT1')->nullable(false)->change();
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Institución que cada usuario prefiere para programas nuevos y títulos de reportes. */
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->unsignedBigInteger('idInstitucionPredeterminada')->nullable()->after('idRol');
            $table->foreign('idInstitucionPredeterminada', 'usuarios_institucion_predeterminada_fk')
                ->references('idInstitucion')->on('instituciones')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropForeign('usuarios_institucion_predeterminada_fk');
            $table->dropColumn('idInstitucionPredeterminada');
        });
    }
};

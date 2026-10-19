<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    /**
     * Permite dejar vacío cada responsable individualmente.
     * La regla de que al menos uno esté asignado se valida en el servidor.
     */
    public function up(): void
    {
        Schema::table('inventarios', function (Blueprint $table) {
            $table->unsignedBigInteger('idCoordinadorArea')->nullable()->change();
            $table->unsignedBigInteger('idAsistenteAreaT1')->nullable()->change();
        });
    }

    /**
     * El rollback requiere que no existan inventarios sin coordinador o T1.
     * No ejecuta ni modifica datos por sí mismo; solo define el cambio inverso.
     */
    public function down(): void
    {
        Schema::table('inventarios', function (Blueprint $table) {
            $table->unsignedBigInteger('idCoordinadorArea')->nullable(false)->change();
            $table->unsignedBigInteger('idAsistenteAreaT1')->nullable(false)->change();
        });
    }
};

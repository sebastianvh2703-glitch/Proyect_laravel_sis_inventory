<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected array $tablas = [
        'instituciones',
        'roles',
        'personales',
        'estados',
        'marcas',
        'tipos',
        'programa_estudios',
        'usuarios',
        'modelos',
        'salas',
        'grupos',
        'usuario_programaestudios',
        'bienes',
        'inventarios',
        'detalle_inventarios',
    ];

    public function up(): void
    {
        foreach ($this->tablas as $tabla) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->foreign('idUsuarioCrea')
                    ->references('idUsuario')->on('usuarios')
                    ->onDelete('restrict');

                $table->foreign('idUsuarioModifica')
                    ->references('idUsuario')->on('usuarios')
                    ->onDelete('set null');
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tablas as $tabla) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->dropForeign(["idUsuarioCrea"]);
                $table->dropForeign(["idUsuarioModifica"]);
            });
        }
    }
};

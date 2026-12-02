<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bien_grupo', function (Blueprint $table) {
            $table->foreignId('idBien')->constrained('bienes', 'idBien')->cascadeOnDelete();
            $table->foreignId('idGrupo')->constrained('grupos', 'idGrupo')->cascadeOnDelete();
            $table->primary(['idBien', 'idGrupo']);
            $table->index(['idGrupo', 'idBien']);
        });

        DB::table('bienes')
            ->whereNotNull('idGrupo')
            ->select(['idBien', 'idGrupo'])
            ->orderBy('idBien')
            ->chunk(500, function ($bienes): void {
                DB::table('bien_grupo')->insertOrIgnore(
                    $bienes->map(fn ($bien) => [
                        'idBien' => $bien->idBien,
                        'idGrupo' => $bien->idGrupo,
                    ])->all()
                );
            });
    }

    public function down(): void
    {
        $relacionesNoRepresentables = DB::table('bien_grupo as bg')
            ->leftJoin('bienes as b', 'b.idBien', '=', 'bg.idBien')
            ->where(function ($query) {
                $query->whereNull('b.idBien')->orWhereNull('b.idGrupo')
                    ->orWhereColumn('b.idGrupo', '<>', 'bg.idGrupo');
            })->exists();

        if ($relacionesNoRepresentables) {
            throw new RuntimeException('No se puede revertir bien_grupo sin perder asociaciones no representables en bienes.idGrupo.');
        }

        Schema::dropIfExists('bien_grupo');
    }
};

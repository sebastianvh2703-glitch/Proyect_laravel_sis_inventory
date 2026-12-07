<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Misión y visión no se usan en ninguna pantalla ni reporte. */
    public function up(): void
    {
        Schema::table('instituciones', function (Blueprint $table) {
            if (Schema::hasColumn('instituciones', 'mision')) {
                $table->dropColumn('mision');
            }
            if (Schema::hasColumn('instituciones', 'vision')) {
                $table->dropColumn('vision');
            }
        });
    }

    public function down(): void
    {
        Schema::table('instituciones', function (Blueprint $table) {
            if (! Schema::hasColumn('instituciones', 'mision')) {
                $table->text('mision')->nullable()->after('director');
            }
            if (! Schema::hasColumn('instituciones', 'vision')) {
                $table->text('vision')->nullable()->after('mision');
            }
        });
    }
};

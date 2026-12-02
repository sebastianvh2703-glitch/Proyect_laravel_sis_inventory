<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TIPOS = [
        'DNI' => 'DNI',
        'CE' => 'Carné de Extranjería',
        'PASAPORTE' => 'Pasaporte',
    ];

    public function up(): void
    {
        $this->validarDatosLegados();
        $this->asegurarCatalogo();
        $this->asegurarTablaDocumentos();

        $idDni = (int) DB::table('tipos_documento')->where('codigo', 'DNI')->value('idTipoDocumento');

        foreach (DB::table('personales')->orderBy('idPersonal')->cursor() as $personal) {
            $existente = DB::table('documentos_personal')
                ->where('idPersonal', $personal->idPersonal)
                ->first();

            if ($personal->dni === null) {
                if (!$existente) {
                    throw new RuntimeException('La migración encontró un DNI legado vacío sin documento asociado; se detuvo para revisión manual.');
                }
                if ((int) $existente->idTipoDocumento === $idDni) {
                    throw new RuntimeException('La migración encontró un DNI normalizado que contradice el campo legado vacío; se detuvo para revisión manual.');
                }
                continue;
            }

            if ($existente) {
                if ((int) $existente->idTipoDocumento !== $idDni
                    || (string) $existente->numeroDocumento !== (string) $personal->dni) {
                    throw new RuntimeException('La migración de documentos encontró una relación legada contradictoria; no se modificaron más registros.');
                }

                continue;
            }

            DB::table('documentos_personal')->insert([
                'idPersonal' => $personal->idPersonal,
                'idTipoDocumento' => $idDni,
                'numeroDocumento' => (string) $personal->dni,
            ]);
        }

        $faltantes = DB::table('personales')
            ->whereNotNull('dni')
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('documentos_personal')
                    ->whereColumn('documentos_personal.idPersonal', 'personales.idPersonal');
            })
            ->count();

        if ($faltantes > 0) {
            throw new RuntimeException("La migración no pudo vincular {$faltantes} registros legados. No continúe con escrituras hasta revisar la migración.");
        }

        // Hacer opcional el campo legado solo después de confirmar el backfill completo.
        if (!$this->columnaDniEsNullable()) {
            Schema::table('personales', function (Blueprint $table): void {
                $table->char('dni', 8)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        $existeTablaDocumentos = Schema::hasTable('documentos_personal');
        $existeTablaTipos = Schema::hasTable('tipos_documento');

        if (!$existeTablaDocumentos) {
            if ($existeTablaTipos) {
                throw new RuntimeException('Reversión detenida: existe el catálogo sin la tabla documental. Revise el estado parcial manualmente.');
            }

            if (Schema::hasTable('personales') && $this->columnaDniEsNullable()) {
                if (DB::table('personales')->whereNull('dni')->exists()) {
                    throw new RuntimeException('No se puede restaurar el DNI obligatorio: hay personal sin DNI. No se alteró la tabla.');
                }

                Schema::table('personales', function (Blueprint $table): void {
                    $table->char('dni', 8)->nullable(false)->change();
                });
            }

            return;
        }

        if (!$existeTablaTipos) {
            throw new RuntimeException('Reversión detenida: falta el catálogo documental requerido. No se alteró la tabla Personal.');
        }

        $tiposNoDni = DB::table('documentos_personal')
            ->join('tipos_documento', 'documentos_personal.idTipoDocumento', '=', 'tipos_documento.idTipoDocumento')
            ->where('tipos_documento.codigo', '!=', 'DNI')
            ->count();
        $personasSinDni = DB::table('personales')->whereNull('dni')->count();
        $dniSinDocumento = DB::table('personales')
            ->whereNotNull('dni')
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('documentos_personal')
                    ->join('tipos_documento', 'documentos_personal.idTipoDocumento', '=', 'tipos_documento.idTipoDocumento')
                    ->whereColumn('documentos_personal.idPersonal', 'personales.idPersonal')
                    ->where('tipos_documento.codigo', 'DNI')
                    ->whereColumn('documentos_personal.numeroDocumento', 'personales.dni');
            })
            ->count();

        if ($tiposNoDni > 0 || $personasSinDni > 0 || $dniSinDocumento > 0) {
            throw new RuntimeException('No se puede revertir: existen documentos CE/Pasaporte, personas sin documento o datos legados divergentes. No se perdió información.');
        }

        Schema::dropIfExists('documentos_personal');
        Schema::dropIfExists('tipos_documento');

        if ($this->columnaDniEsNullable()) {
            Schema::table('personales', function (Blueprint $table): void {
                $table->char('dni', 8)->nullable(false)->change();
            });
        }
    }

    private function validarDatosLegados(): void
    {
        if (!Schema::hasTable('personales') || !Schema::hasColumn('personales', 'dni')) {
            throw new RuntimeException('No se encontró el esquema legado esperado de Personal; la migración fue detenida.');
        }

        $invalidos = 0;
        foreach (DB::table('personales')->orderBy('idPersonal')->cursor() as $personal) {
            if ($personal->dni !== null && !preg_match('/^[0-9]{8}$/D', (string) $personal->dni)) {
                $invalidos++;
            }
        }

        $duplicados = DB::query()->fromSub(
            DB::table('personales')->select('dni')->whereNotNull('dni')->groupBy('dni')->havingRaw('COUNT(*) > 1'),
            'dni_duplicados'
        )->count();

        if ($invalidos > 0 || $duplicados > 0) {
            throw new RuntimeException("Migración detenida: hay {$invalidos} DNI con formato histórico inválido y {$duplicados} valores duplicados. No se cambiaron datos ni restricciones; revise manualmente los registros afectados.");
        }
    }

    private function asegurarCatalogo(): void
    {
        if (!Schema::hasTable('tipos_documento')) {
            Schema::create('tipos_documento', function (Blueprint $table): void {
                $table->engine = 'InnoDB';
                $table->id('idTipoDocumento');
                $table->string('codigo', 20)->unique();
                $table->string('nombre', 60)->unique();
                $table->boolean('st_registro')->default(true);
            });
        }

        foreach (self::TIPOS as $codigo => $nombre) {
            $tipo = DB::table('tipos_documento')->where('codigo', $codigo)->first();
            if ($tipo) {
                if ($tipo->nombre !== $nombre || !(bool) $tipo->st_registro) {
                    throw new RuntimeException("El tipo documental {$codigo} existe con datos distintos o inactivo; revise el catálogo manualmente.");
                }
                continue;
            }

            if (DB::table('tipos_documento')->where('nombre', $nombre)->exists()) {
                throw new RuntimeException("El nombre del tipo documental {$nombre} ya está asociado a otro código.");
            }

            DB::table('tipos_documento')->insert([
                'codigo' => $codigo,
                'nombre' => $nombre,
                'st_registro' => true,
            ]);
        }
    }

    private function asegurarTablaDocumentos(): void
    {
        if (!Schema::hasTable('documentos_personal')) {
            Schema::create('documentos_personal', function (Blueprint $table): void {
                $table->engine = 'InnoDB';
                $table->id('idDocumentoPersonal');
                $table->foreignId('idPersonal')->unique()
                    ->constrained('personales', 'idPersonal')->cascadeOnDelete();
                $table->foreignId('idTipoDocumento')
                    ->constrained('tipos_documento', 'idTipoDocumento')->restrictOnDelete();
                $table->string('numeroDocumento', 30);
                $table->unique(['idTipoDocumento', 'numeroDocumento'], 'documento_personal_tipo_numero_unique');
            });
        }
    }

    private function columnaDniEsNullable(): bool
    {
        foreach (Schema::getColumns('personales') as $columna) {
            if ($columna['name'] === 'dni') {
                return $columna['nullable'];
            }
        }

        throw new RuntimeException('No se encontró la columna DNI legada.');
    }
};

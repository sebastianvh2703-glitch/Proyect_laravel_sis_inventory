<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dependencias', function (Blueprint $table) {
            $table->id('idDependencia');
            $table->string('nombre', 120)->unique();
            $table->string('descripcion', 250)->nullable();
            $table->boolean('st_registro')->default(true);
            $table->softDeletes();
            $table->unsignedBigInteger('idUsuarioCrea')->nullable();
            $table->timestamp('fechaCrea')->useCurrent();
            $table->string('pcTerminalCrea', 45)->nullable();
            $table->unsignedBigInteger('idUsuarioModifica')->nullable();
            $table->timestamp('fechaModifica')->nullable();
            $table->string('pcTerminalModifica', 45)->nullable();
        });

        Schema::table('salas', function (Blueprint $table) {
            $table->unsignedBigInteger('idProgramaEstudio')->nullable()->change();
            $table->foreignId('idDependencia')->nullable()
                ->after('idProgramaEstudio')
                ->constrained('dependencias', 'idDependencia')->restrictOnDelete();
            $table->unique(['idDependencia', 'nombre'], 'salas_dependencia_nombre_unique');
        });

        Schema::create('historial_adscripciones_sala', function (Blueprint $table) {
            $table->id('idAdscripcionSala');
            $table->foreignId('idSala')->constrained('salas', 'idSala')->restrictOnDelete();
            $table->foreignId('idProgramaEstudio')->nullable()->constrained('programa_estudios', 'idProgramaEstudio')->restrictOnDelete();
            $table->foreignId('idDependencia')->nullable()->constrained('dependencias', 'idDependencia')->restrictOnDelete();
            $table->string('tipoUnidad', 24);
            $table->string('nombreUnidad', 120);
            // Null significa que la fecha inicial exacta no estaba registrada.
            $table->dateTime('fechaInicio')->nullable();
            $table->dateTime('fechaFin')->nullable();
            $table->string('motivo', 250)->nullable();
            $table->unsignedBigInteger('idUsuarioRegistro')->nullable();
            $table->string('nombreUsuarioRegistro', 60)->nullable();
            $table->timestamp('fechaRegistro')->useCurrent();
            $table->index(['idSala', 'fechaRegistro']);
        });

        // Se conserva solo la adscripción académica comprobable. No se inventa
        // su fecha de inicio: la fecha queda nula hasta el siguiente cambio.
        DB::table('salas as s')
            ->join('programa_estudios as p', 'p.idProgramaEstudio', '=', 's.idProgramaEstudio')
            ->whereNull('s.idDependencia')
            ->select(['s.idSala', 's.idProgramaEstudio', 'p.nombre'])
            ->orderBy('s.idSala')
            ->chunk(500, function ($salas): void {
                DB::table('historial_adscripciones_sala')->insertOrIgnore(
                    $salas->map(fn ($sala) => [
                        'idSala' => $sala->idSala,
                        'idProgramaEstudio' => $sala->idProgramaEstudio,
                        'idDependencia' => null,
                        'tipoUnidad' => 'PROGRAMA',
                        'nombreUnidad' => $sala->nombre,
                        'fechaInicio' => null,
                        'fechaFin' => null,
                        'motivo' => 'Adscripción verificada antes de habilitar su historial.',
                        'idUsuarioRegistro' => null,
                        'nombreUsuarioRegistro' => 'Migración',
                        'fechaRegistro' => now(),
                    ])->all()
                );
            });

        Schema::create('estados_operativos_bien', function (Blueprint $table) {
            $table->id('idEstadoOperativo');
            $table->string('codigo', 32)->unique();
            $table->string('nombre', 60)->unique();
            $table->boolean('bloqueaAsignacion')->default(false);
            $table->boolean('st_registro')->default(true);
        });

        DB::table('estados_operativos_bien')->insert([
            ['codigo' => 'DISPONIBLE', 'nombre' => 'Disponible', 'bloqueaAsignacion' => false, 'st_registro' => true],
            ['codigo' => 'ASIGNADO', 'nombre' => 'Asignado', 'bloqueaAsignacion' => false, 'st_registro' => true],
            ['codigo' => 'PRESTAMO_EXTERNO', 'nombre' => 'En préstamo externo', 'bloqueaAsignacion' => true, 'st_registro' => true],
            ['codigo' => 'EN_REVISION', 'nombre' => 'En revisión', 'bloqueaAsignacion' => true, 'st_registro' => true],
            ['codigo' => 'EN_MANTENIMIENTO', 'nombre' => 'En mantenimiento', 'bloqueaAsignacion' => true, 'st_registro' => true],
            ['codigo' => 'EN_INVESTIGACION', 'nombre' => 'En investigación', 'bloqueaAsignacion' => true, 'st_registro' => true],
            ['codigo' => 'PERDIDA_CONFIRMADA', 'nombre' => 'Pérdida confirmada', 'bloqueaAsignacion' => true, 'st_registro' => true],
            ['codigo' => 'ROBO_CONFIRMADO', 'nombre' => 'Robo confirmado', 'bloqueaAsignacion' => true, 'st_registro' => true],
        ]);

        Schema::table('bienes', function (Blueprint $table) {
            $table->foreignId('idEstadoOperativo')->nullable()
                ->after('idEstado')
                ->constrained('estados_operativos_bien', 'idEstadoOperativo')->restrictOnDelete();
            $table->string('condicionFisicaActual', 20)->nullable()->after('idEstadoOperativo');
        });

        Schema::create('custodias_bien', function (Blueprint $table) {
            $table->id('idCustodiaBien');
            $table->foreignId('idBien')->constrained('bienes', 'idBien')->restrictOnDelete();
            $table->foreignId('idPersonal')->constrained('personales', 'idPersonal')->restrictOnDelete();
            // La clave única nullable admite un solo registro vigente y conserva
            // cualquier cantidad de asignaciones históricas en MariaDB y SQLite.
            $table->boolean('vigente')->nullable();
            $table->dateTime('fechaInicio');
            $table->dateTime('fechaFin')->nullable();
            $table->unsignedBigInteger('idUsuarioInicio')->nullable();
            $table->unsignedBigInteger('idUsuarioFin')->nullable();
            $table->string('observaciones', 500)->nullable();
            $table->timestamp('fechaRegistro')->useCurrent();
            $table->unique(['idBien', 'vigente'], 'custodia_bien_vigente_unique');
            $table->index(['idPersonal', 'vigente']);
        });

        Schema::create('movimientos_bien', function (Blueprint $table) {
            $table->id('idMovimientoBien');
            $table->uuid('lote')->nullable();
            $table->string('tipo', 32);
            $table->dateTime('fechaMovimiento');
            $table->unsignedBigInteger('idUsuario')->nullable();
            $table->string('nombreUsuario', 60)->nullable();
            $table->text('observaciones')->nullable();
            $table->string('referenciaDocumental', 120)->nullable();
            $table->foreignId('idMovimientoRelacionado')->nullable()->constrained('movimientos_bien', 'idMovimientoBien')->restrictOnDelete();
            $table->string('motivoCorreccion', 500)->nullable();
            $table->timestamp('fechaRegistro')->useCurrent();
            $table->index(['tipo', 'fechaMovimiento']);
            $table->index('lote');
        });

        Schema::create('movimiento_bien_detalles', function (Blueprint $table) {
            $table->id('idMovimientoBienDetalle');
            $table->foreignId('idMovimientoBien')->constrained('movimientos_bien', 'idMovimientoBien')->restrictOnDelete();
            $table->foreignId('idBien')->constrained('bienes', 'idBien')->restrictOnDelete();
            $table->foreignId('idSalaOrigen')->nullable()->constrained('salas', 'idSala')->restrictOnDelete();
            $table->string('nombreSalaOrigen', 60)->nullable();
            $table->foreignId('idSalaDestino')->nullable()->constrained('salas', 'idSala')->restrictOnDelete();
            $table->string('nombreSalaDestino', 60)->nullable();
            $table->unsignedBigInteger('idPersonalAnterior')->nullable();
            $table->string('nombrePersonalAnterior', 120)->nullable();
            $table->unsignedBigInteger('idPersonalNuevo')->nullable();
            $table->string('nombrePersonalNuevo', 120)->nullable();
            $table->unique(['idMovimientoBien', 'idBien'], 'movimiento_bien_detalle_unique');
            $table->index(['idBien', 'idMovimientoBien']);
        });

        Schema::create('prestamos_bien', function (Blueprint $table) {
            $table->id('idPrestamoBien');
            $table->string('tipoDestinatario', 16);
            $table->foreignId('idPersonalDestinatario')->nullable()->constrained('personales', 'idPersonal')->restrictOnDelete();
            $table->string('nombreDestinatarioExterno', 120)->nullable();
            $table->string('entidadExterna', 120)->nullable();
            $table->dateTime('fechaPrestamo');
            $table->date('fechaPrevistaRetorno');
            $table->string('estado', 32)->default('VIGENTE');
            $table->unsignedBigInteger('idUsuario')->nullable();
            $table->string('nombreUsuario', 60)->nullable();
            $table->string('observaciones', 1000)->nullable();
            $table->string('referenciaDocumental', 120)->nullable();
            $table->timestamp('fechaRegistro')->useCurrent();
            $table->index(['estado', 'fechaPrevistaRetorno']);
        });

        Schema::create('prestamo_bien_detalles', function (Blueprint $table) {
            $table->id('idPrestamoBienDetalle');
            $table->foreignId('idPrestamoBien')->constrained('prestamos_bien', 'idPrestamoBien')->restrictOnDelete();
            $table->foreignId('idBien')->constrained('bienes', 'idBien')->restrictOnDelete();
            $table->foreignId('idSalaOrigen')->nullable()->constrained('salas', 'idSala')->restrictOnDelete();
            $table->string('nombreSalaOrigen', 60)->nullable();
            $table->unique(['idPrestamoBien', 'idBien'], 'prestamo_bien_detalle_unique');
        });

        Schema::create('prestamos_bien_vigentes', function (Blueprint $table) {
            $table->foreignId('idBien')->primary()->constrained('bienes', 'idBien')->restrictOnDelete();
            $table->foreignId('idPrestamoBien')->constrained('prestamos_bien', 'idPrestamoBien')->restrictOnDelete();
        });

        Schema::create('extensiones_prestamo_bien', function (Blueprint $table) {
            $table->id('idExtensionPrestamoBien');
            $table->foreignId('idPrestamoBien')->constrained('prestamos_bien', 'idPrestamoBien')->restrictOnDelete();
            $table->date('fechaAnterior');
            $table->date('fechaNueva');
            $table->string('motivo', 500);
            $table->unsignedBigInteger('idUsuario')->nullable();
            $table->string('nombreUsuario', 60)->nullable();
            $table->dateTime('fechaRegistro');
        });

        Schema::create('devoluciones_prestamo_bien', function (Blueprint $table) {
            $table->id('idDevolucionPrestamoBien');
            $table->foreignId('idPrestamoBienDetalle')->unique()->constrained('prestamo_bien_detalles', 'idPrestamoBienDetalle')->restrictOnDelete();
            $table->foreignId('idSalaRetorno')->nullable()->constrained('salas', 'idSala')->restrictOnDelete();
            $table->string('nombreSalaRetorno', 60)->nullable();
            $table->string('condicionFisica', 20);
            $table->text('observaciones')->nullable();
            $table->text('danios')->nullable();
            $table->boolean('requiereRevision')->default(false);
            $table->unsignedBigInteger('idPersonalRecibe')->nullable();
            $table->string('nombrePersonalRecibe', 120)->nullable();
            $table->unsignedBigInteger('idUsuario')->nullable();
            $table->string('nombreUsuario', 60)->nullable();
            $table->dateTime('fechaDevolucion');
        });

        Schema::create('incidencias_bien', function (Blueprint $table) {
            $table->id('idIncidenciaBien');
            $table->foreignId('idBien')->constrained('bienes', 'idBien')->restrictOnDelete();
            $table->string('tipo', 12);
            $table->string('estado', 20)->default('INVESTIGACION');
            $table->text('descripcion');
            $table->text('resultadoInvestigacion')->nullable();
            $table->unsignedBigInteger('idUsuarioRegistro')->nullable();
            $table->string('nombreUsuarioRegistro', 60)->nullable();
            $table->dateTime('fechaRegistro');
            $table->unsignedBigInteger('idUsuarioConfirmacion')->nullable();
            $table->string('nombreUsuarioConfirmacion', 60)->nullable();
            $table->dateTime('fechaConfirmacion')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['tipo', 'estado']);
        });

        Schema::create('usuario_dependencias', function (Blueprint $table) {
            $table->id('idUsuarioDependencia');
            $table->foreignId('idUsuario')->constrained('usuarios', 'idUsuario')->cascadeOnDelete();
            $table->foreignId('idDependencia')->constrained('dependencias', 'idDependencia')->restrictOnDelete();
            $table->boolean('acceso')->default(true);
            $table->unsignedBigInteger('idUsuarioCrea')->nullable();
            $table->dateTime('fechaCrea')->nullable();
            $table->string('pcTerminalCrea', 45)->nullable();
            $table->unique(['idUsuario', 'idDependencia'], 'usuario_dependencia_unique');
        });

        Schema::create('usuario_permisos_bienes', function (Blueprint $table) {
            $table->id('idUsuarioPermisoBien');
            $table->foreignId('idUsuario')->constrained('usuarios', 'idUsuario')->cascadeOnDelete();
            $table->string('accion', 32);
            $table->boolean('permitido')->default(false);
            $table->unsignedBigInteger('idUsuarioModifica')->nullable();
            $table->dateTime('fechaModifica')->nullable();
            $table->string('pcTerminalModifica', 45)->nullable();
            $table->unique(['idUsuario', 'accion'], 'usuario_permiso_bien_unique');
        });

        Schema::table('inventarios', function (Blueprint $table) {
            $table->foreignId('idDependencia')->nullable()->after('idProgramaEstudio')
                ->constrained('dependencias', 'idDependencia')->restrictOnDelete();
            $table->string('tipoUnidadSnapshot', 24)->nullable();
            $table->string('nombreUnidadSnapshot', 120)->nullable();
            $table->string('nombreSalaSnapshot', 60)->nullable();
            $table->unsignedBigInteger('idCustodioSnapshot')->nullable();
            $table->string('nombreCustodioSnapshot', 120)->nullable();
            $table->string('nombreEstadoOperativoSnapshot', 60)->nullable();
            $table->unsignedBigInteger('idEstadoOperativoSnapshot')->nullable();
            $table->unsignedBigInteger('idProgramaEstudio')->nullable()->change();
        });

        Schema::table('detalle_inventarios', function (Blueprint $table) {
            $table->unsignedBigInteger('idSalaSnapshot')->nullable();
            $table->string('nombreSalaSnapshot', 60)->nullable();
            $table->string('tipoUnidadSnapshot', 24)->nullable();
            $table->string('nombreUnidadSnapshot', 120)->nullable();
            $table->unsignedBigInteger('idCustodioSnapshot')->nullable();
            $table->string('nombreCustodioSnapshot', 120)->nullable();
            $table->unsignedBigInteger('idEstadoOperativoSnapshot')->nullable();
            $table->string('nombreEstadoOperativoSnapshot', 60)->nullable();
            $table->string('condicionFisicaSnapshot', 20)->nullable();
        });
    }

    public function down(): void
    {
        foreach ([
            'incidencias_bien', 'devoluciones_prestamo_bien', 'extensiones_prestamo_bien',
            'prestamos_bien_vigentes', 'prestamo_bien_detalles', 'prestamos_bien',
            'movimiento_bien_detalles', 'movimientos_bien', 'custodias_bien',
            'usuario_permisos_bienes', 'usuario_dependencias', 'historial_adscripciones_sala',
        ] as $tabla) {
            if (Schema::hasTable($tabla) && DB::table($tabla)->exists()) {
                throw new RuntimeException('No se puede revertir la migración: hay historial institucional que se perdería en ' . $tabla . '.');
            }
        }

        if (Schema::hasTable('salas') && DB::table('salas')->whereNotNull('idDependencia')->exists()) {
            throw new RuntimeException('No se puede revertir la migración: hay salas adscritas a dependencias.');
        }
        if (Schema::hasTable('salas') && DB::table('salas')->whereNull('idProgramaEstudio')->exists()) {
            throw new RuntimeException('No se puede revertir la migración: hay salas sin programa que no podrían conservarse.');
        }
        if (Schema::hasTable('inventarios') && DB::table('inventarios')->whereNull('idProgramaEstudio')->exists()) {
            throw new RuntimeException('No se puede revertir la migración: hay inventarios administrativos sin programa.');
        }
        if (Schema::hasTable('bienes') && DB::table('bienes')->whereNotNull('idEstadoOperativo')->exists()) {
            throw new RuntimeException('No se puede revertir la migración: hay bienes con estado operativo registrado.');
        }
        if (Schema::hasTable('bienes') && DB::table('bienes')->whereNotNull('condicionFisicaActual')->exists()) {
            throw new RuntimeException('No se puede revertir la migración: hay condiciones físicas actuales que se perderían.');
        }
        if (Schema::hasTable('detalle_inventarios') && DB::table('detalle_inventarios')->where(function ($q) {
            $q->whereNotNull('idSalaSnapshot')->orWhereNotNull('nombreSalaSnapshot')
                ->orWhereNotNull('tipoUnidadSnapshot')->orWhereNotNull('nombreUnidadSnapshot')
                ->orWhereNotNull('idCustodioSnapshot')->orWhereNotNull('nombreCustodioSnapshot')
                ->orWhereNotNull('idEstadoOperativoSnapshot')->orWhereNotNull('nombreEstadoOperativoSnapshot')
                ->orWhereNotNull('condicionFisicaSnapshot');
        })->exists()) {
            throw new RuntimeException('No se puede revertir la migración: hay snapshots de inventario que se perderían.');
        }
        if (Schema::hasTable('inventarios') && DB::table('inventarios')->where(function ($q) {
            $q->whereNotNull('tipoUnidadSnapshot')->orWhereNotNull('nombreUnidadSnapshot')
                ->orWhereNotNull('nombreSalaSnapshot')
                ->orWhereNotNull('idCustodioSnapshot')->orWhereNotNull('nombreCustodioSnapshot')
                ->orWhereNotNull('idEstadoOperativoSnapshot')->orWhereNotNull('nombreEstadoOperativoSnapshot');
        })->exists()) {
            throw new RuntimeException('No se puede revertir la migración: hay snapshots de inventario que se perderían.');
        }

        Schema::table('detalle_inventarios', function (Blueprint $table) {
            $table->dropColumn([
                'idSalaSnapshot', 'nombreSalaSnapshot', 'tipoUnidadSnapshot', 'nombreUnidadSnapshot',
                'idCustodioSnapshot', 'nombreCustodioSnapshot', 'idEstadoOperativoSnapshot', 'nombreEstadoOperativoSnapshot',
                'condicionFisicaSnapshot',
            ]);
        });

        Schema::table('inventarios', function (Blueprint $table) {
            $table->dropForeign(['idDependencia']);
            $table->dropColumn([
                'idDependencia', 'tipoUnidadSnapshot', 'nombreUnidadSnapshot', 'idCustodioSnapshot',
                'nombreSalaSnapshot', 'nombreCustodioSnapshot', 'nombreEstadoOperativoSnapshot', 'idEstadoOperativoSnapshot',
            ]);
            $table->foreignId('idProgramaEstudio')->nullable(false)->change();
        });

        Schema::table('bienes', function (Blueprint $table) {
            $table->dropForeign(['idEstadoOperativo']);
            $table->dropColumn(['idEstadoOperativo', 'condicionFisicaActual']);
        });
        Schema::dropIfExists('estados_operativos_bien');

        Schema::table('salas', function (Blueprint $table) {
            $table->dropUnique('salas_dependencia_nombre_unique');
            $table->dropForeign(['idDependencia']);
            $table->dropColumn('idDependencia');
            $table->unsignedBigInteger('idProgramaEstudio')->nullable(false)->change();
        });
        Schema::dropIfExists('dependencias');
    }
};

<?php

namespace Tests\Feature;

use App\Models\Bien;
use App\Models\Dependencia;
use App\Models\Estado;
use App\Models\Institucion;
use App\Models\Inventario;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Rol;
use App\Models\Sala;
use App\Models\Tipo;
use App\Models\Usuario;
use App\Services\AlcanceOrganizacional;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class InventariarPermisoTest extends TestCase
{
    use RefreshDatabase;

    private Programa_Estudio $programa;
    private Dependencia $dependencia;
    private Sala $salaPrograma;
    private Sala $salaDependencia;

    protected function setUp(): void
    {
        parent::setUp();

        $institucion = Institucion::create([
            'ruc' => (string) random_int(10000000000, 99999999999),
            'nombre' => 'Institución de prueba inventariar ' . Str::random(6),
        ]);
        $this->programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa de prueba ' . Str::random(6),
            'st_registro' => true,
        ]);
        $this->dependencia = Dependencia::create([
            'nombre' => 'Dependencia de prueba ' . Str::random(6),
            'st_registro' => true,
        ]);
        $this->salaPrograma = Sala::create([
            'idProgramaEstudio' => $this->programa->idProgramaEstudio,
            'nombre' => 'Sala del programa',
            'ubicacion' => 'Piso de prueba',
            'st_registro' => true,
        ]);
        $this->salaDependencia = Sala::create([
            'idDependencia' => $this->dependencia->idDependencia,
            'nombre' => 'Sala de dependencia',
            'ubicacion' => 'Piso de prueba',
            'st_registro' => true,
        ]);
    }

    public function test_inventariar_exige_permiso_y_ambito_en_programas_y_dependencias_con_excepcion_admin(): void
    {
        $alcance = app(AlcanceOrganizacional::class);
        $coordinador = $this->crearUsuario('COORDINADOR DE AREA', [$this->programa->idProgramaEstudio]);
        $asistente = $this->crearUsuario('ASISTENTE DE SALA', [$this->programa->idProgramaEstudio]);
        $consulta = $this->crearUsuario('CONSULTA', [$this->programa->idProgramaEstudio]);
        $administrador = $this->crearUsuario('ADMINISTRADOR');

        $this->autorizarDependencia($asistente);
        $this->autorizarDependencia($consulta);
        $this->permitirInventariar($coordinador);
        $this->permitirInventariar($asistente);
        $this->permitirInventariar($consulta);

        $coordinador = $coordinador->fresh(['rol', 'personal']);
        $asistente = $asistente->fresh(['rol', 'personal']);
        $consulta = $consulta->fresh(['rol', 'personal']);
        $administrador = $administrador->fresh(['rol', 'personal']);

        $this->assertTrue($alcance->puede($coordinador, 'inventariar', $this->salaPrograma, true));
        $this->assertFalse($alcance->puede($coordinador, 'inventariar', $this->salaDependencia, true));
        $this->assertTrue($alcance->puede($asistente, 'inventariar', $this->salaDependencia, true));

        DB::table('usuario_dependencias')->insert([
            'idUsuario' => $coordinador->idUsuario,
            'idDependencia' => $this->dependencia->idDependencia,
            'acceso' => true,
        ]);
        $coordinador->unsetRelation('dependencias');
        $coordinador = $coordinador->fresh(['rol', 'personal']);
        $this->assertTrue($alcance->puede($coordinador, 'inventariar', $this->salaDependencia, true));

        $sinPermiso = $this->crearUsuario('ASISTENTE DE SALA', [$this->programa->idProgramaEstudio])->fresh(['rol', 'personal']);
        $this->assertFalse($alcance->puede($sinPermiso, 'inventariar', $this->salaPrograma, true));
        $sinPermisoDependencia = $this->crearUsuario('ASISTENTE DE SALA')->fresh(['rol', 'personal']);
        $this->autorizarDependencia($sinPermisoDependencia);
        $sinPermisoDependencia = $sinPermisoDependencia->fresh(['rol', 'personal']);
        $this->assertFalse($alcance->puede($sinPermisoDependencia, 'inventariar', $this->salaDependencia, true));
        $this->assertTrue($alcance->puede($asistente, 'inventariar', $this->salaPrograma, true));
        $this->assertFalse($alcance->puede($consulta, 'inventariar', $this->salaPrograma, true));

        $this->assertTrue($alcance->puede($administrador, 'inventariar', $this->salaPrograma, true));
        $this->assertTrue($alcance->puede($administrador, 'inventariar', $this->salaDependencia, true));
        $administrador->personal->update(['st_registro' => false]);
        $this->assertFalse($alcance->puede($administrador->fresh(['rol', 'personal']), 'inventariar', $this->salaPrograma, true));

        $salaAmbigua = Sala::create(['nombre' => 'Sin adscripción', 'ubicacion' => 'Prueba', 'st_registro' => true]);
        $this->assertFalse($alcance->puede($this->crearUsuario('ADMINISTRADOR')->fresh(['rol', 'personal']), 'inventariar', $salaAmbigua, true));
        $this->salaPrograma->update(['st_registro' => false]);
        $this->assertFalse($alcance->puede($asistente, 'inventariar', $this->salaPrograma->fresh(['programaEstudio', 'dependencia']), true));

        $this->assertSame('inventariar', DB::table('usuario_permisos_bienes')
            ->where('idUsuario', $asistente->idUsuario)->value('accion'));
    }

    public function test_detalle_de_inventario_exige_inventariar_en_sala_de_programa_y_asistente_autorizado_puede_operar(): void
    {
        $asistente = $this->crearUsuario('ASISTENTE DE SALA', [$this->programa->idProgramaEstudio]);
        $this->autorizarDependencia($asistente);
        $fixtures = [];

        foreach ([$this->salaPrograma, $this->salaDependencia] as $sala) {
            [$inventario, $bien] = $this->crearInventarioConBien($sala);
            $fixtures[] = [$inventario, $bien];

            $this->withAuthenticatedSession(['idUsuario' => $asistente->idUsuario])
                ->postJson('/detalleinventario/agregar', [
                    'idInventario' => $inventario->idInventario,
                    'idBien' => $bien->idBien,
                ])->assertForbidden();
            $this->assertDatabaseMissing('detalle_inventarios', [
                'idInventario' => $inventario->idInventario,
                'idBien' => $bien->idBien,
            ]);
        }

        $this->permitirInventariar($asistente);
        foreach ($fixtures as [$inventario, $bien]) {
            $this->withAuthenticatedSession(['idUsuario' => $asistente->idUsuario])
                ->postJson('/detalleinventario/agregar', [
                    'idInventario' => $inventario->idInventario,
                    'idBien' => $bien->idBien,
                ])->assertOk();
            $this->assertDatabaseHas('detalle_inventarios', [
                'idInventario' => $inventario->idInventario,
                'idBien' => $bien->idBien,
                'st_registro' => true,
            ]);
        }
    }

    public function test_creacion_de_inventario_exige_inventariar_para_salas_de_programa_y_dependencia(): void
    {
        $operadores = [];
        foreach ([$this->salaPrograma, $this->salaDependencia] as $sala) {
            $operador = $this->crearUsuario('COORDINADOR DE AREA', $sala->idProgramaEstudio ? [$this->programa->idProgramaEstudio] : []);
            if ($sala->idDependencia) {
                $this->autorizarDependencia($operador);
            }
            $operadores[] = [$operador, $sala];

            $this->withAuthenticatedSession(['idUsuario' => $operador->idUsuario])
                ->postJson('/inventario/agregar', $this->datosCreacion($sala, (int) $operador->idPersonal))
                ->assertForbidden();
        }

        foreach ($operadores as [$operador]) {
            $this->permitirInventariar($operador);
        }
        foreach ($operadores as [$operador, $sala]) {
            $this->withAuthenticatedSession(['idUsuario' => $operador->idUsuario])
                ->postJson('/inventario/agregar', $this->datosCreacion($sala, (int) $operador->idPersonal))
                ->assertOk();
            $this->assertDatabaseHas('inventarios', [
                'idSala' => $sala->idSala,
                'st_inventario' => 'ABIERTO',
                'st_registro' => true,
            ]);
        }
    }

    public function test_la_pantalla_conserva_consulta_historica_y_oculta_acciones_de_escritura_sin_permiso(): void
    {
        $usuario = $this->crearUsuario('COORDINADOR DE AREA', [$this->programa->idProgramaEstudio]);
        $inventario = Inventario::create([
            'idProgramaEstudio' => $this->programa->idProgramaEstudio,
            'idSala' => $this->salaPrograma->idSala,
            'serie' => '2026-II',
            'numero' => '00000001',
            'inventarioDRELM' => false,
            'idCoordinadorArea' => null,
            'idAsistenteAreaT1' => null,
            'fechaEntrega' => now()->toDateString(),
            'observacion' => 'Consulta de historial',
            'st_inventario' => 'CERRADO',
            'st_registro' => true,
        ]);

        $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario]);
        $this->get('/modulo/inventarios')
            ->assertOk()
            ->assertDontSee('data-bs-target="#agregarInventario"', false)
            ->assertSee('El permiso funcional «inventariar» es necesario');
        $this->getJson('/inventario/obtener?id_inventario=' . $inventario->idInventario)
            ->assertOk();
        $this->getJson('/detalleinventario/listar?id_inventario=' . $inventario->idInventario)
            ->assertOk();
        $this->getJson('/inventario/personal?id_sala=' . $this->salaPrograma->idSala)
            ->assertForbidden();
        $this->postJson('/inventario/correlativo', [
                'idSala' => $this->salaPrograma->idSala,
                'idProgramaEstudio' => $this->programa->idProgramaEstudio,
            ])->assertForbidden();
        $this->postJson('/inventario/estado', [
                'id_inventario' => $inventario->idInventario,
                'st_inventario' => 'ABIERTO',
                'motivo_reapertura' => 'Intento sin permiso funcional',
            ])->assertForbidden();
        $this->assertDatabaseHas('inventarios', ['idInventario' => $inventario->idInventario, 'st_inventario' => 'CERRADO', 'st_registro' => true]);

        $this->permitirInventariar($usuario);
        $this->get('/modulo/inventarios')
            ->assertOk()
            ->assertSee('data-bs-target="#agregarInventario"', false);
    }

    private function crearUsuario(string $rolNombre, array $programas = []): Usuario
    {
        $personal = Personal::create([
            'apellido' => 'Prueba',
            'nombre' => 'Inventariar ' . Str::random(5),
            'dni' => (string) random_int(10000000, 99999999),
            'st_registro' => true,
        ]);
        return $this->createUserForPersonal($personal, $rolNombre, $programas);
    }

    private function autorizarDependencia(Usuario $usuario): void
    {
        DB::table('usuario_dependencias')->insert([
            'idUsuario' => $usuario->idUsuario,
            'idDependencia' => $this->dependencia->idDependencia,
            'acceso' => true,
        ]);
    }

    private function permitirInventariar(Usuario $usuario): void
    {
        DB::table('usuario_permisos_bienes')->insert([
            'idUsuario' => $usuario->idUsuario,
            'accion' => 'inventariar',
            'permitido' => true,
        ]);
    }

    private function crearInventarioConBien(Sala $sala): array
    {
        $personal = Personal::create([
            'apellido' => 'Responsable',
            'nombre' => 'Prueba',
            'dni' => (string) random_int(10000000, 99999999),
            'st_registro' => true,
        ]);
        $inventario = Inventario::create([
            'idProgramaEstudio' => $sala->idProgramaEstudio,
            'idDependencia' => $sala->idDependencia,
            'idSala' => $sala->idSala,
            'serie' => '2026-II',
            'numero' => str_pad((string) random_int(2, 99999999), 8, '0', STR_PAD_LEFT),
            'inventarioDRELM' => false,
            'idCoordinadorArea' => $personal->idPersonal,
            'idAsistenteAreaT1' => null,
            'fechaEntrega' => now()->toDateString(),
            'observacion' => 'Fixture sintético de autorización',
            'st_inventario' => 'ABIERTO',
            'st_registro' => true,
        ]);
        $tipo = Tipo::create(['nombre' => 'Tipo ' . Str::random(5), 'st_registro' => true]);
        $estado = Estado::create(['nombre' => 'Estado ' . Str::random(5), 'st_registro' => true]);
        $bien = Bien::create([
            'idSala' => $sala->idSala,
            'idGrupo' => null,
            'idTipo' => $tipo->idTipo,
            'idEstado' => $estado->idEstado,
            'idMarca' => null,
            'idModelo' => null,
            'cbi' => 'PRUEBA-' . Str::upper(Str::random(10)),
            'descripcion' => 'Bien sintético para inventario',
            'serieMedida' => 'SERIE-' . Str::upper(Str::random(5)),
            'otrasEspecificaciones' => 'Prueba aislada',
            'st_registro' => true,
        ]);
        return [$inventario, $bien];
    }

    private function datosCreacion(Sala $sala, int $idPersonal): array
    {
        return [
            'idProgramaEstudio' => $sala->idProgramaEstudio,
            'idSala' => $sala->idSala,
            'serie' => now()->format('Y') . (now()->month <= 6 ? '-I' : '-II'),
            'idCoordinadorArea' => $idPersonal,
            'fechaEntrega' => now()->toDateString(),
            'observacion' => 'Prueba de autorización inventariar',
            'st_inventario' => 'ABIERTO',
        ];
    }
}

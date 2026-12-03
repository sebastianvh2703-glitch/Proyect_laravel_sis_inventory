<?php

namespace Tests\Feature;

use App\Models\Bien;
use App\Models\Dependencia;
use App\Models\Estado;
use App\Models\Grupo;
use App\Models\Institucion;
use App\Models\Inventario;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Sala;
use App\Models\Tipo;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AlcanceOrganizacionalGruposIndicadoresTest extends TestCase
{
    use RefreshDatabase;

    private Programa_Estudio $programa;
    private Programa_Estudio $programaAjeno;
    private Dependencia $dependencia;
    private Dependencia $dependenciaAjena;
    private Sala $salaPrograma;
    private Sala $salaProgramaAjeno;
    private Sala $salaDependencia;
    private Sala $salaDependenciaAjena;
    private Grupo $grupoPrograma;
    private Grupo $grupoProgramaAjeno;
    private Grupo $grupoDependencia;
    private Grupo $grupoDependenciaAjena;
    private Tipo $tipo;
    private Estado $estado;

    protected function setUp(): void
    {
        parent::setUp();

        $institucion = Institucion::create([
            'ruc' => (string) random_int(10000000000, 99999999999),
            'nombre' => 'Institución de ámbitos ' . Str::random(8),
        ]);
        $this->programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa autorizado ' . Str::random(8),
        ]);
        $this->programaAjeno = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa ajeno ' . Str::random(8),
        ]);
        $this->dependencia = Dependencia::create([
            'nombre' => 'Dependencia autorizada ' . Str::random(8),
            'st_registro' => true,
        ]);
        $this->dependenciaAjena = Dependencia::create([
            'nombre' => 'Dependencia ajena ' . Str::random(8),
            'st_registro' => true,
        ]);

        $this->salaPrograma = $this->crearSala($this->programa);
        $this->salaProgramaAjeno = $this->crearSala($this->programaAjeno);
        $this->salaDependencia = $this->crearSala(null, $this->dependencia);
        $this->salaDependenciaAjena = $this->crearSala(null, $this->dependenciaAjena);

        $this->grupoPrograma = $this->crearGrupo($this->salaPrograma);
        $this->grupoProgramaAjeno = $this->crearGrupo($this->salaProgramaAjeno);
        $this->grupoDependencia = $this->crearGrupo($this->salaDependencia);
        $this->grupoDependenciaAjena = $this->crearGrupo($this->salaDependenciaAjena);

        $this->tipo = Tipo::create(['nombre' => 'Tipo de alcance ' . Str::random(6), 'st_registro' => true]);
        $this->estado = Estado::create(['nombre' => 'Estado de alcance ' . Str::random(6), 'st_registro' => true]);
        $this->crearBien($this->salaPrograma, $this->grupoPrograma);
        $this->crearBien($this->salaProgramaAjeno, $this->grupoProgramaAjeno);
        $this->crearBien($this->salaDependencia, $this->grupoDependencia);
        $this->crearBien($this->salaDependenciaAjena, $this->grupoDependenciaAjena);
    }

    public function test_programa_autorizado_incluye_sus_grupos_y_rechaza_ids_de_otros_ambitos(): void
    {
        $usuario = $this->crearUsuario('Asistente de Sala', [$this->programa->idProgramaEstudio]);
        $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario]);

        $respuesta = $this->getJson('/grupo/listar')->assertOk()->assertJsonCount(1, 'listar');
        $this->assertSame($this->grupoPrograma->idGrupo, $respuesta->json('listar.0.idGrupo'));
        $this->getJson('/grupo/listar?id_sala=' . $this->salaDependenciaAjena->idSala)->assertForbidden();
        $this->getJson('/grupo/obtener?id_grupo=' . $this->grupoDependenciaAjena->idGrupo)->assertForbidden();
    }

    public function test_dependencia_autorizada_incluye_grupos_en_listado_y_selector_operativo(): void
    {
        $usuario = $this->crearUsuario('Asistente de Sala');
        $this->autorizarDependencia($usuario, $this->dependencia);
        $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario]);

        $this->getJson('/grupo/listar')->assertOk()->assertJsonCount(1, 'listar')
            ->assertJsonPath('listar.0.idGrupo', $this->grupoDependencia->idGrupo);
        $this->getJson('/grupo/listar?selector=1')->assertOk()->assertJsonCount(1, 'listar')
            ->assertJsonPath('listar.0.idGrupo', $this->grupoDependencia->idGrupo);
        $this->getJson('/grupo/listar?id_sala=' . $this->salaProgramaAjeno->idSala)->assertForbidden();
        $this->getJson('/grupo/listar?id_sala=' . $this->salaDependenciaAjena->idSala)->assertForbidden();
        $this->getJson('/grupo/obtener?id_grupo=' . $this->grupoProgramaAjeno->idGrupo)->assertForbidden();
        $this->getJson('/grupo/obtener?id_grupo=' . $this->grupoDependenciaAjena->idGrupo)->assertForbidden();

        $this->postJson('/grupo/agregar', [
            'idSala' => $this->salaDependencia->idSala,
            'nombre' => 'Grupo nuevo de dependencia autorizada',
        ])->assertOk();
        $this->assertDatabaseHas('grupos', [
            'idSala' => $this->salaDependencia->idSala,
            'nombre' => 'Grupo nuevo de dependencia autorizada',
        ]);
        $this->postJson('/grupo/agregar', [
            'idSala' => $this->salaDependenciaAjena->idSala,
            'nombre' => 'Grupo nuevo en dependencia ajena',
        ])->assertForbidden();
        $this->assertDatabaseMissing('grupos', ['nombre' => 'Grupo nuevo en dependencia ajena']);

        $this->postJson('/grupo/editar', [
            'id' => $this->grupoDependencia->idGrupo,
            'idSala' => $this->salaDependenciaAjena->idSala,
            'nombre' => 'Intento de mover a dependencia ajena',
        ])->assertForbidden();
        $this->assertDatabaseHas('grupos', [
            'idGrupo' => $this->grupoDependencia->idGrupo,
            'idSala' => $this->salaDependencia->idSala,
        ]);

        $grupoVacio = $this->crearGrupo($this->salaDependencia);
        $this->postJson('/grupo/eliminar', ['id_grupo' => $grupoVacio->idGrupo])->assertOk();
        $this->assertDatabaseHas('grupos', ['idGrupo' => $grupoVacio->idGrupo, 'st_registro' => false]);
    }

    public function test_usuario_con_ambos_ambitos_ve_solo_la_union_autorizada_y_consulta_sigue_siendo_solo_lectura(): void
    {
        $coordinador = $this->crearUsuario('Coordinador de Area', [$this->programa->idProgramaEstudio]);
        $this->autorizarDependencia($coordinador, $this->dependencia);
        $this->withAuthenticatedSession(['idUsuario' => $coordinador->idUsuario]);

        $respuesta = $this->getJson('/grupo/listar')->assertOk()->assertJsonCount(2, 'listar');
        $this->assertEqualsCanonicalizing(
            [$this->grupoPrograma->idGrupo, $this->grupoDependencia->idGrupo],
            array_column($respuesta->json('listar'), 'idGrupo')
        );

        $consulta = $this->crearUsuario('Consulta');
        $this->autorizarDependencia($consulta, $this->dependencia);
        $this->withAuthenticatedSession(['idUsuario' => $consulta->idUsuario]);
        $this->getJson('/grupo/listar')->assertOk()->assertJsonCount(1, 'listar')
            ->assertJsonPath('listar.0.idGrupo', $this->grupoDependencia->idGrupo);
        $this->postJson('/grupo/agregar', [
            'idSala' => $this->salaDependencia->idSala,
            'nombre' => 'Grupo no permitido para Consulta',
        ])->assertForbidden();
        $this->assertDatabaseMissing('grupos', ['nombre' => 'Grupo no permitido para Consulta']);
    }

    public function test_indicadores_incluyen_programa_y_dependencia_y_no_multiplican_bienes(): void
    {
        $bienConVariosGrupos = Bien::query()->where('idSala', $this->salaPrograma->idSala)->firstOrFail();
        $segundoGrupo = $this->crearGrupo($this->salaPrograma);
        $bienConVariosGrupos->grupos()->attach($segundoGrupo->idGrupo);

        $usuario = $this->crearUsuario('Coordinador de Area', [$this->programa->idProgramaEstudio]);
        $this->autorizarDependencia($usuario, $this->dependencia);
        $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario]);

        $home = $this->get('/home')->assertOk();
        $home->assertViewHas('totales', fn (array $totales): bool => $totales['bienes'] === 2);

        preg_match('/class="stat-pill".*?<strong>(.*?)<\/strong>/s', $home->getContent(), $coincidencia);
        $this->assertSame('2', $coincidencia[1] ?? null, 'El contador lateral debe sumar programa y dependencia una sola vez.');
    }

    public function test_dashboard_filtra_salas_e_inventarios_por_la_union_de_ambitos_sin_cambiar_sus_estados(): void
    {
        $salaDependenciaInactiva = $this->crearSala(null, $this->dependencia);
        $salaDependenciaInactiva->update(['st_registro' => false]);

        $this->crearInventario($this->salaPrograma, '2026-II', '00000101', 'ABIERTO', true);
        $this->crearInventario($salaDependenciaInactiva, '2026-II', '00000102', 'CERRADO', false);
        $this->crearInventario($this->salaDependencia, '2026-II', '00000103', 'ANULADO', true);
        $this->crearInventario($this->salaProgramaAjeno, '2026-II', '00000104', 'ABIERTO', true);

        $usuarioPrograma = $this->crearUsuario('Asistente de Sala', [$this->programa->idProgramaEstudio]);
        $this->assertDashboard($usuarioPrograma, [
            'salas' => 1, 'inventarios' => 1, 'abiertos' => 1, 'cerrados' => 0, 'anulados' => 0,
        ]);

        $usuarioDependencia = $this->crearUsuario('Asistente de Sala');
        $this->autorizarDependencia($usuarioDependencia, $this->dependencia);
        $this->assertDashboard($usuarioDependencia, [
            'salas' => 2, 'inventarios' => 2, 'abiertos' => 0, 'cerrados' => 1, 'anulados' => 1,
        ]);

        $usuarioAmbos = $this->crearUsuario('Coordinador de Area', [$this->programa->idProgramaEstudio]);
        $this->autorizarDependencia($usuarioAmbos, $this->dependencia);
        $this->assertDashboard($usuarioAmbos, [
            'salas' => 3, 'inventarios' => 3, 'abiertos' => 1, 'cerrados' => 1, 'anulados' => 1,
        ]);

        $usuarioSinAmbito = $this->crearUsuario('Asistente de Sala');
        $this->assertDashboard($usuarioSinAmbito, [
            'salas' => 0, 'inventarios' => 0, 'abiertos' => 0, 'cerrados' => 0, 'anulados' => 0,
        ]);
    }

    public function test_listados_indicadores_reportes_y_exportaciones_excluyen_adscripciones_ambiguas(): void
    {
        $salaAmbigua = Sala::create([
            'idProgramaEstudio' => $this->programa->idProgramaEstudio,
            'idDependencia' => $this->dependencia->idDependencia,
            'nombre' => 'Sala con doble adscripción ' . Str::random(8),
            'st_registro' => true,
        ]);
        $salaSinAdscripcion = $this->crearSala();
        $salaInactiva = $this->crearSala($this->programa);
        $salaInactiva->update(['st_registro' => false]);

        $grupoAmbiguo = $this->crearGrupo($salaAmbigua);
        $grupoSinAdscripcion = $this->crearGrupo($salaSinAdscripcion);
        $grupoInactivo = $this->crearGrupo($salaInactiva);
        $bienAmbiguo = $this->crearBien($salaAmbigua, $grupoAmbiguo);
        $bienSinAdscripcion = $this->crearBien($salaSinAdscripcion, $grupoSinAdscripcion);
        $bienInactivo = $this->crearBien($salaInactiva, $grupoInactivo);

        $inventarioPrograma = $this->crearInventario($this->salaPrograma, '2026-III', '00001001', 'ABIERTO', true);
        $inventarioDependencia = $this->crearInventario($this->salaDependencia, '2026-III', '00001002', 'CERRADO', true);
        $inventarioAmbiguo = $this->crearInventario($salaAmbigua, '2026-III', '00001003', 'ABIERTO', true);
        $inventarioSinAdscripcion = $this->crearInventario($salaSinAdscripcion, '2026-III', '00001004', 'ANULADO', true);
        $inventarioInactivo = $this->crearInventario($salaInactiva, '2026-III', '00001005', 'CERRADO', true);

        $bienProgramaId = (int) Bien::query()->where('idSala', $this->salaPrograma->idSala)->value('idBien');
        $bienDependenciaId = (int) Bien::query()->where('idSala', $this->salaDependencia->idSala)->value('idBien');
        $bienesAutorizados = [$bienProgramaId, $bienDependenciaId, (int) $bienInactivo->idBien];
        $inventariosAutorizados = [
            (int) $inventarioPrograma->idInventario,
            (int) $inventarioDependencia->idInventario,
            (int) $inventarioInactivo->idInventario,
        ];

        foreach (['Coordinador de Area', 'Asistente de Sala', 'Consulta'] as $rol) {
            $usuario = $this->crearUsuario($rol, [$this->programa->idProgramaEstudio]);
            $this->autorizarDependencia($usuario, $this->dependencia);
            $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario]);

            $respuestaBienes = $this->getJson('/bien/listar')->assertOk();
            $this->assertEqualsCanonicalizing($bienesAutorizados, array_column($respuestaBienes->json('listar'), 'idBien'));
            $respuestaBienesPrograma = $this->getJson('/bien/listar?idProgramaEstudio=' . $this->programa->idProgramaEstudio)->assertOk();
            $this->assertEqualsCanonicalizing(
                [$bienProgramaId, (int) $bienInactivo->idBien],
                array_column($respuestaBienesPrograma->json('listar'), 'idBien')
            );
            $this->getJson('/bien/listar?idSala=' . $salaAmbigua->idSala)->assertForbidden();

            $this->assertEqualsCanonicalizing(
                $inventariosAutorizados,
                array_column($this->getJson('/inventario/listar')->assertOk()->json('listar'), 'idInventario')
            );
            $this->assertEqualsCanonicalizing(
                $inventariosAutorizados,
                array_column($this->getJson('/reporte/inventarios')->assertOk()->json('listar'), 'idInventario')
            );
            $this->assertEqualsCanonicalizing(
                [(int) $inventarioPrograma->idInventario, (int) $inventarioInactivo->idInventario],
                array_column(
                    $this->getJson('/reporte/inventarios?id_programa_estudio=' . $this->programa->idProgramaEstudio)->assertOk()->json('listar'),
                    'idInventario'
                )
            );
            $this->assertEqualsCanonicalizing(
                [(int) $inventarioDependencia->idInventario],
                array_column(
                    $this->getJson('/reporte/inventarios?id_dependencia=' . $this->dependencia->idDependencia)->assertOk()->json('listar'),
                    'idInventario'
                )
            );
            $this->assertEqualsCanonicalizing(
                [$this->salaPrograma->idSala, $this->salaDependencia->idSala],
                array_column($this->getJson('/reporte/salas')->assertOk()->json('listar'), 'idSala')
            );
            $this->assertEqualsCanonicalizing(
                [$this->salaPrograma->idSala, $this->salaDependencia->idSala],
                array_column($this->getJson('/sala/listar')->assertOk()->json('listar'), 'idSala')
            );
            $opcionesMovimiento = $this->getJson('/movimientos-bienes/opciones')->assertOk();
            $this->assertNotContains((int) $salaAmbigua->idSala, array_map('intval', array_column($opcionesMovimiento->json('salas'), 'idSala')));
            $this->assertNotContains((int) $bienAmbiguo->idBien, array_map('intval', array_column($opcionesMovimiento->json('bienes'), 'idBien')));

            $this->getJson('/detalleinventario/listar?idInventario=' . $inventarioAmbiguo->idInventario)->assertNotFound();
            $this->getJson('/detalleinventario/listar?idInventario=' . $inventarioSinAdscripcion->idInventario)->assertNotFound();
            $this->getJson('/inventario/listar?id_inventario=' . $inventarioAmbiguo->idInventario)->assertNotFound();
            $this->getJson('/reporte/excel?id_inventario=' . $inventarioAmbiguo->idInventario)->assertNotFound();

            $respuestaTipo = $this->getJson('/tipo/obtener?idTipo=' . $this->tipo->idTipo)->assertOk();
            $this->assertSame(3, (int) $respuestaTipo->json('tipo.bienes_count'));

            $this->get('/home')->assertOk()->assertViewHas('totales', function (array $totales): bool {
                return $totales['bienes'] === 3
                    && $totales['inventarios'] === 3
                    && $totales['abiertos'] === 1
                    && $totales['cerrados'] === 2
                    && $totales['anulados'] === 0
                    && $totales['salas'] === 3;
            });
        }

        $administrador = $this->crearUsuario('Administrador');
        $this->withAuthenticatedSession(['idUsuario' => $administrador->idUsuario]);
        $this->assertCount(7, $this->getJson('/bien/listar')->assertOk()->json('listar'));
        $this->assertCount(5, $this->getJson('/inventario/listar')->assertOk()->json('listar'));
        $this->assertCount(5, $this->getJson('/reporte/inventarios')->assertOk()->json('listar'));
        $this->assertSame(7, (int) $this->getJson('/tipo/obtener?idTipo=' . $this->tipo->idTipo)->assertOk()->json('tipo.bienes_count'));
        $idsBienesAdministrador = array_column($this->getJson('/bien/listar')->assertOk()->json('listar'), 'idBien');
        $this->assertContains((int) $bienAmbiguo->idBien, array_map('intval', $idsBienesAdministrador));
        $this->assertDatabaseHas('inventarios', ['idInventario' => $inventarioSinAdscripcion->idInventario]);
        $this->assertDatabaseHas('bienes', ['idBien' => $bienSinAdscripcion->idBien]);
    }

    public function test_consultas_rechazan_adscripciones_cuyo_programa_o_dependencia_no_es_resoluble(): void
    {
        $programaNoVerificable = Programa_Estudio::create([
            'idInstitucion' => $this->programa->idInstitucion,
            'nombre' => 'Programa histórico ' . Str::random(8),
        ]);
        $dependenciaNoVerificable = Dependencia::create([
            'nombre' => 'Dependencia histórica ' . Str::random(8),
            'st_registro' => true,
        ]);
        $salaPrograma = $this->crearSala($programaNoVerificable);
        $salaDependencia = $this->crearSala(null, $dependenciaNoVerificable);
        $bienPrograma = $this->crearBien($salaPrograma, $this->crearGrupo($salaPrograma));
        $bienDependencia = $this->crearBien($salaDependencia, $this->crearGrupo($salaDependencia));
        $programaNoVerificable->delete();
        $dependenciaNoVerificable->delete();

        foreach (['Coordinador de Area', 'Asistente de Sala', 'Consulta'] as $rol) {
            $usuario = $this->crearUsuario($rol, [$programaNoVerificable->idProgramaEstudio]);
            $this->autorizarDependencia($usuario, $dependenciaNoVerificable);
            $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario]);

            $this->assertSame([], $this->getJson('/bien/listar')->assertOk()->json('listar'));
            $this->assertSame([], $this->getJson('/sala/listar')->assertOk()->json('listar'));
            $this->assertSame([], $this->getJson('/inventario/listar')->assertOk()->json('listar'));
            $this->assertSame([], $this->getJson('/reporte/inventarios')->assertOk()->json('listar'));
        }

        $this->assertDatabaseHas('bienes', ['idBien' => $bienPrograma->idBien]);
        $this->assertDatabaseHas('bienes', ['idBien' => $bienDependencia->idBien]);
    }

    public function test_cuenta_inhabilitada_no_puede_abrir_indicadores_del_dashboard(): void
    {
        $usuario = $this->crearUsuario('Asistente de Sala', [$this->programa->idProgramaEstudio]);
        $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario]);
        $usuario->personal()->update(['st_registro' => false]);

        $this->get('/home')->assertRedirect(route('acceso.index'));
    }

    public function test_usuario_inhabilitado_pierde_el_acceso_a_grupos_aunque_conserve_la_sesion(): void
    {
        $usuario = $this->crearUsuario('Asistente de Sala');
        $this->autorizarDependencia($usuario, $this->dependencia);
        $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario]);
        $usuario->personal()->update(['st_registro' => false]);

        $this->getJson('/grupo/listar')->assertRedirect(route('acceso.index'));
    }

    private function crearSala(?Programa_Estudio $programa = null, ?Dependencia $dependencia = null): Sala
    {
        return Sala::create([
            'idProgramaEstudio' => $programa?->idProgramaEstudio,
            'idDependencia' => $dependencia?->idDependencia,
            'nombre' => 'Sala de prueba ' . Str::random(8),
            'st_registro' => true,
        ]);
    }

    private function crearGrupo(Sala $sala): Grupo
    {
        return Grupo::create([
            'idSala' => $sala->idSala,
            'nombre' => 'Grupo de prueba ' . Str::random(8),
            'st_registro' => true,
        ]);
    }

    private function crearBien(Sala $sala, Grupo $grupo): Bien
    {
        $bien = Bien::create([
            'idSala' => $sala->idSala,
            'idTipo' => $this->tipo->idTipo,
            'idEstado' => $this->estado->idEstado,
            'cbi' => 'SCOPE-' . Str::upper(Str::random(10)),
            'descripcion' => 'Bien de alcance sintético',
            'st_registro' => true,
        ]);
        $bien->grupos()->attach($grupo->idGrupo);

        return $bien;
    }

    private function crearInventario(Sala $sala, string $serie, string $numero, string $estado, bool $activo): Inventario
    {
        $coordinador = Personal::create([
            'apellido' => 'Responsable',
            'nombre' => 'Coordinador',
            'dni' => (string) random_int(10000000, 99999999),
            'st_registro' => true,
        ]);
        $asistente = Personal::create([
            'apellido' => 'Responsable',
            'nombre' => 'Asistente',
            'dni' => (string) random_int(10000000, 99999999),
            'st_registro' => true,
        ]);

        return Inventario::create([
            'idProgramaEstudio' => $sala->idProgramaEstudio,
            'idDependencia' => $sala->idDependencia,
            'idSala' => $sala->idSala,
            'serie' => $serie,
            'numero' => $numero,
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'fechaEntrega' => now()->toDateString(),
            'st_inventario' => $estado,
            'st_registro' => $activo,
            'pcTerminalCrea' => 'PRUEBA',
        ]);
    }

    private function assertDashboard(Usuario $usuario, array $esperados): void
    {
        $respuesta = $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario])
            ->get('/home')->assertOk();

        $respuesta->assertViewHas('totales', function (array $totales) use ($esperados): bool {
            foreach ($esperados as $indicador => $esperado) {
                if ($totales[$indicador] !== $esperado) {
                    return false;
                }
            }

            return true;
        });
    }

    private function crearUsuario(string $rol, array $programas = []): Usuario
    {
        $personal = Personal::create([
            'apellido' => 'Pruebas',
            'nombre' => 'Ámbito',
            'dni' => (string) random_int(10000000, 99999999),
            'st_registro' => true,
        ]);

        return $this->createUserForPersonal($personal, $rol, $programas);
    }

    private function autorizarDependencia(Usuario $usuario, Dependencia $dependencia): void
    {
        \Illuminate\Support\Facades\DB::table('usuario_dependencias')->insert([
            'idUsuario' => $usuario->idUsuario,
            'idDependencia' => $dependencia->idDependencia,
            'acceso' => true,
        ]);
    }
}

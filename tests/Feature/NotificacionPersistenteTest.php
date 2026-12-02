<?php

namespace Tests\Feature;

use App\Models\Dependencia;
use App\Models\Bien;
use App\Models\Detalle_Inventario;
use App\Models\Estado;
use App\Models\Institucion;
use App\Models\Inventario;
use App\Models\NotificacionEntrega;
use App\Models\NotificacionEvento;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Rol;
use App\Models\Sala;
use App\Models\Usuario;
use App\Models\Usuario_Programaestudio;
use App\Models\Tipo;
use App\Services\NotificacionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificacionPersistenteTest extends TestCase
{
    use RefreshDatabase;

    public function test_entregas_son_independientes_y_un_usuario_no_puede_leer_la_entrega_ajena(): void
    {
        $usuarioA = $this->crearUsuario('ADMINISTRADOR');
        $usuarioB = $this->crearUsuario('COORDINADOR DE AREA');
        $evento = app(NotificacionService::class)->publicar($this->evento('prueba.aislamiento'), [
            $usuarioA->idUsuario,
            $usuarioB->idUsuario,
        ]);
        $entregaA = NotificacionEntrega::query()->where('idUsuario', $usuarioA->idUsuario)->firstOrFail();
        $entregaB = NotificacionEntrega::query()->where('idUsuario', $usuarioB->idUsuario)->firstOrFail();

        $this->withSession(['idUsuario' => $usuarioA->idUsuario])
            ->getJson(route('notificaciones.lista'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('no_leidas', 1)
            ->assertJsonCount(1, 'notificaciones')
            ->assertJsonPath('notificaciones.0.tipo', 'prueba');

        $this->withSession(['idUsuario' => $usuarioA->idUsuario])
            ->postJson(route('notificaciones.leer', $entregaB->idNotificacionEntrega))
            ->assertNotFound()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertNull($entregaB->fresh()->leidaEn);

        $this->withSession(['idUsuario' => $usuarioA->idUsuario])
            ->postJson(route('notificaciones.leer', $entregaA->idNotificacionEntrega))
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertNotNull($entregaA->fresh()->leidaEn);
        $this->assertNull($entregaB->fresh()->leidaEn);

        $this->withSession(['idUsuario' => $usuarioB->idUsuario])
            ->getJson(route('notificaciones.lista'))->assertJsonPath('no_leidas', 1);
        $this->withSession(['idUsuario' => $usuarioB->idUsuario])
            ->postJson(route('notificaciones.leer-todas'))->assertOk()->assertJsonPath('actualizadas', 1);
        $this->assertNotNull($entregaB->fresh()->leidaEn);
        $this->assertSame(2, $evento->entregas()->count());
    }

    public function test_publicacion_es_idempotente_y_respeta_la_transaccion_exterior(): void
    {
        $usuarioA = $this->crearUsuario('ADMINISTRADOR');
        $usuarioB = $this->crearUsuario('COORDINADOR DE AREA');
        $service = app(NotificacionService::class);
        $evento = $this->evento('prueba.deduplicacion');
        $primero = $service->publicar($evento, [$usuarioA->idUsuario]);
        $segundo = $service->publicar($evento, [$usuarioA->idUsuario, $usuarioB->idUsuario]);

        $this->assertSame($primero->idNotificacionEvento, $segundo->idNotificacionEvento);
        $this->assertSame(1, NotificacionEvento::where('claveUnica', 'prueba.deduplicacion')->count());
        $this->assertDatabaseCount('notificacion_entregas', 2);

        try {
            \DB::transaction(function () use ($service, $usuarioA) {
                $service->publicar($this->evento('prueba.rollback'), [$usuarioA->idUsuario]);
                throw new \RuntimeException('rollback-test');
            });
        } catch (\RuntimeException $e) {
            $this->assertSame('rollback-test', $e->getMessage());
        }
        $this->assertDatabaseMissing('notificacion_eventos', ['claveUnica' => 'prueba.rollback']);
    }

    public function test_publicacion_excluye_destinatarios_con_cuenta_inhabilitada(): void
    {
        $habilitado = $this->crearUsuario('ADMINISTRADOR');
        $inhabilitado = $this->crearUsuario('COORDINADOR DE AREA');
        $inhabilitado->update(['st_registro' => false]);

        $evento = app(NotificacionService::class)->publicar($this->evento('prueba.cuenta-inactiva'), [
            $habilitado->idUsuario,
            $inhabilitado->idUsuario,
        ]);

        $this->assertSame([$habilitado->idUsuario], $evento->entregas()->pluck('idUsuario')->map(fn ($id) => (int) $id)->all());
    }

    public function test_cierre_notifica_solo_actor_y_coordinadores_con_acceso_al_programa(): void
    {
        $actor = $this->crearUsuario('ADMINISTRADOR');
        $coordinadorPermitido = $this->crearUsuario('COORDINADOR DE AREA');
        $coordinadorAjeno = $this->crearUsuario('COORDINADOR DE AREA');
        $institucion = Institucion::create([
            'ruc' => (string) random_int(10000000000, 99999999999),
            'nombre' => 'Institución sintética ' . Str::random(8),
        ]);
        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa sintético ' . Str::random(8),
            'idCoordinadorArea' => $coordinadorPermitido->idPersonal,
            'st_registro' => true,
        ]);
        $programaAjeno = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa ajeno ' . Str::random(8),
            'idCoordinadorArea' => $coordinadorAjeno->idPersonal,
            'st_registro' => true,
        ]);
        $coordinadorPermitido->usuarioProgramaEstudios()->create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'acceso' => true,
        ]);
        $coordinadorAjeno->usuarioProgramaEstudios()->create([
            'idProgramaEstudio' => $programaAjeno->idProgramaEstudio,
            'acceso' => true,
        ]);
        $sala = Sala::create(['idProgramaEstudio' => $programa->idProgramaEstudio, 'nombre' => 'Sala sintética', 'st_registro' => true]);
        $inventario = Inventario::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idSala' => $sala->idSala,
            'serie' => '2099-I', 'numero' => (string) random_int(10000000, 99999999),
            'idCoordinadorArea' => $coordinadorPermitido->idPersonal,
            'idAsistenteAreaT1' => $actor->idPersonal,
            'st_inventario' => 'CERRADO', 'st_registro' => true,
            'fechaCierre' => now(),
        ]);

        $evento = app(NotificacionService::class)->inventarioCerrado($inventario, $actor->idUsuario);
        $destinatarios = $evento->entregas()->pluck('idUsuario')->map(fn ($id) => (int) $id)->all();
        $this->assertEqualsCanonicalizing([$actor->idUsuario, $coordinadorPermitido->idUsuario], $destinatarios);
        $this->assertNotContains($coordinadorAjeno->idUsuario, $destinatarios);
    }

    public function test_cierre_de_dependencia_usa_solo_el_acceso_vigente_de_esa_dependencia(): void
    {
        $actor = $this->crearUsuario('ADMINISTRADOR');
        $permitido = $this->crearUsuario('COORDINADOR DE AREA');
        $ajeno = $this->crearUsuario('COORDINADOR DE AREA');
        $dependencia = Dependencia::create(['nombre' => 'Dependencia sintética ' . Str::random(8), 'st_registro' => true]);
        $dependenciaAjena = Dependencia::create(['nombre' => 'Dependencia ajena ' . Str::random(8), 'st_registro' => true]);
        \DB::table('usuario_dependencias')->insert([
            ['idUsuario' => $permitido->idUsuario, 'idDependencia' => $dependencia->idDependencia, 'acceso' => true],
            ['idUsuario' => $ajeno->idUsuario, 'idDependencia' => $dependenciaAjena->idDependencia, 'acceso' => true],
        ]);
        $sala = Sala::create(['idDependencia' => $dependencia->idDependencia, 'nombre' => 'Sala dependencia sintética', 'st_registro' => true]);
        $inventario = Inventario::create([
            'idDependencia' => $dependencia->idDependencia,
            'idSala' => $sala->idSala,
            'serie' => '2099-II', 'numero' => (string) random_int(10000000, 99999999),
            'idCoordinadorArea' => $permitido->idPersonal,
            'idAsistenteAreaT1' => $actor->idPersonal,
            'st_inventario' => 'CERRADO', 'st_registro' => true,
            'fechaCierre' => now(),
        ]);

        $evento = app(NotificacionService::class)->inventarioCerrado($inventario, $actor->idUsuario);
        $destinatarios = $evento->entregas()->pluck('idUsuario')->map(fn ($id) => (int) $id)->all();
        $this->assertEqualsCanonicalizing([$actor->idUsuario, $permitido->idUsuario], $destinatarios);
        $this->assertNotContains($ajeno->idUsuario, $destinatarios);
    }

    public function test_cierre_real_publica_en_la_misma_operacion_y_un_cierre_rechazado_no_publica(): void
    {
        $actor = $this->crearUsuario('ADMINISTRADOR');
        [$inventario, $bien] = $this->crearInventarioConBien($actor, false);

        $this->withSession(['idUsuario' => $actor->idUsuario])
            ->postJson('/inventario/estado', ['id_inventario' => $inventario->idInventario, 'st_inventario' => 'CERRADO'])
            ->assertOk();
        $this->assertDatabaseHas('inventarios', ['idInventario' => $inventario->idInventario, 'st_inventario' => 'CERRADO']);
        $this->assertDatabaseHas('notificacion_eventos', ['tipo' => 'inventario_cerrado', 'idObjetivo' => $inventario->idInventario]);
        $this->assertSame(1, NotificacionEntrega::where('idUsuario', $actor->idUsuario)->count());

        $otroActor = $this->crearUsuario('ADMINISTRADOR');
        [$vacio] = $this->crearInventarioConBien($otroActor, true);
        $this->withSession(['idUsuario' => $otroActor->idUsuario])
            ->postJson('/inventario/estado', ['id_inventario' => $vacio->idInventario, 'st_inventario' => 'CERRADO'])
            ->assertUnprocessable();
        $this->assertDatabaseHas('inventarios', ['idInventario' => $vacio->idInventario, 'st_inventario' => 'ABIERTO']);
        $this->assertSame(1, NotificacionEvento::where('tipo', 'inventario_cerrado')->count());
    }

    public function test_navegacion_contextual_abre_el_inventario_exactamente_y_revalida_el_ambito(): void
    {
        $administrador = $this->crearUsuario('ADMINISTRADOR');
        [$inventario] = $this->crearInventarioConBien($administrador, false);

        $this->withSession(['idUsuario' => $administrador->idUsuario])
            ->get(route('inventario.index', ['inventario' => $inventario->idInventario]))
            ->assertOk()->assertSee('window.idInventarioContextual = "' . $inventario->idInventario . '";', false);
        $this->withSession(['idUsuario' => $administrador->idUsuario])
            ->getJson(route('inventario.lista', ['id_inventario' => $inventario->idInventario]))
            ->assertOk()->assertJsonCount(1, 'listar')->assertJsonPath('listar.0.idInventario', $inventario->idInventario);
        $this->withSession(['idUsuario' => $administrador->idUsuario])
            ->getJson(route('obtener.inventario', ['id_inventario' => $inventario->idInventario]))
            ->assertOk()->assertJsonPath('inventario.idInventario', $inventario->idInventario);
        $this->withSession(['idUsuario' => $administrador->idUsuario])
            ->getJson(route('detalleinventario.lista', ['id_inventario' => $inventario->idInventario]))
            ->assertOk()->assertJsonCount(1, 'listar');

        $evento = app(NotificacionService::class)->publicar([
            'tipo' => 'inventario_cerrado',
            'claveUnica' => 'prueba.contexto.inventario.' . Str::uuid(),
            'titulo' => '[PRUEBA] Inventario contextual',
            'descripcion' => 'Notificación sintética para probar navegación exacta.',
            'tipoObjetivo' => 'inventario',
            'idObjetivo' => $inventario->idInventario,
            'contexto' => ['correlativo' => $inventario->serie . '-' . $inventario->numero],
            'fechaEvento' => now(),
        ], [$administrador->idUsuario]);
        $entrega = NotificacionEntrega::query()
            ->where('idNotificacionEvento', $evento->idNotificacionEvento)
            ->where('idUsuario', $administrador->idUsuario)->firstOrFail();
        $urlContextual = route('inventario.index', ['inventario' => $inventario->idInventario]);
        $this->withSession(['idUsuario' => $administrador->idUsuario])
            ->getJson(route('notificaciones.lista'))
            ->assertOk()->assertJsonPath('notificaciones.0.url', $urlContextual);
        $this->withSession(['idUsuario' => $administrador->idUsuario])
            ->postJson(route('notificaciones.leer', $entrega->idNotificacionEntrega))
            ->assertOk()->assertJsonPath('url', $urlContextual)->assertJsonPath('contexto_disponible', true);

        $coordinadorAjeno = $this->crearUsuario('COORDINADOR DE AREA');
        $eventoAjeno = app(NotificacionService::class)->publicar([
            'tipo' => 'inventario_cerrado',
            'claveUnica' => 'prueba.contexto.inventario.ajeno.' . Str::uuid(),
            'titulo' => '[PRUEBA] Inventario contextual fuera de ámbito',
            'descripcion' => 'Aviso sintético de prueba.',
            'tipoObjetivo' => 'inventario',
            'idObjetivo' => $inventario->idInventario,
            'contexto' => ['correlativo' => $inventario->serie . '-' . $inventario->numero],
            'fechaEvento' => now(),
        ], [$coordinadorAjeno->idUsuario]);
        $entregaAjena = NotificacionEntrega::query()
            ->where('idNotificacionEvento', $eventoAjeno->idNotificacionEvento)
            ->where('idUsuario', $coordinadorAjeno->idUsuario)->firstOrFail();
        $this->withSession(['idUsuario' => $coordinadorAjeno->idUsuario])
            ->getJson(route('notificaciones.lista'))
            ->assertOk()
            ->assertJsonPath('notificaciones.0.titulo', 'Registro no disponible')
            ->assertJsonPath('notificaciones.0.descripcion', 'El registro ya no está disponible para tu ámbito.')
            ->assertJsonPath('notificaciones.0.contexto', null)
            ->assertJsonPath('notificaciones.0.url', null);
        $this->withSession(['idUsuario' => $coordinadorAjeno->idUsuario])
            ->postJson(route('notificaciones.leer', $entregaAjena->idNotificacionEntrega))
            ->assertOk()
            ->assertJsonPath('contexto_disponible', false)
            ->assertJsonPath('url', null);
        $this->assertNotNull($entregaAjena->fresh()->leidaEn);
        $this->withSession(['idUsuario' => $coordinadorAjeno->idUsuario])
            ->get(route('inventario.index', ['inventario' => $inventario->idInventario]))
            ->assertOk()->assertSee('El registro ya no está disponible para tu ámbito.');
        $this->withSession(['idUsuario' => $coordinadorAjeno->idUsuario])
            ->getJson(route('inventario.lista', ['id_inventario' => $inventario->idInventario]))
            ->assertNotFound();
        $this->withSession(['idUsuario' => $coordinadorAjeno->idUsuario])
            ->getJson(route('obtener.inventario', ['id_inventario' => $inventario->idInventario]))
            ->assertNotFound();
        $this->withSession(['idUsuario' => $coordinadorAjeno->idUsuario])
            ->getJson(route('detalleinventario.lista', ['id_inventario' => $inventario->idInventario]))
            ->assertNotFound();
    }

    private function crearUsuario(string $rolNombre): Usuario
    {
        $rol = Rol::firstOrCreate(['nombreRol' => $rolNombre], ['st_registro' => true]);
        $personal = Personal::create([
            'nombre' => 'Prueba', 'apellido' => 'Notificaciones',
            'dni' => (string) random_int(10000000, 99999999), 'st_registro' => true,
        ]);

        return Usuario::create([
            'nickname' => Str::lower(Str::random(18)), 'password' => Str::random(24),
            'idPersonal' => $personal->idPersonal, 'idRol' => $rol->idRol, 'st_registro' => true,
        ]);
    }

    private function evento(string $key): array
    {
        return [
            'tipo' => 'prueba', 'claveUnica' => $key,
            'titulo' => '[PRUEBA] Centro de notificaciones Inventra',
            'descripcion' => 'Aviso sintético para pruebas automatizadas.',
            'fechaEvento' => now(),
        ];
    }

    private function crearInventarioConBien(Usuario $actor, bool $sinDetalle): array
    {
        $institucion = Institucion::create([
            'ruc' => (string) random_int(10000000000, 99999999999),
            'nombre' => 'Institución cierre ' . Str::random(8),
        ]);
        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa cierre ' . Str::random(8),
            'st_registro' => true,
        ]);
        $sala = Sala::create(['idProgramaEstudio' => $programa->idProgramaEstudio, 'nombre' => 'Sala cierre ' . Str::random(6), 'st_registro' => true]);
        $inventario = Inventario::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idSala' => $sala->idSala,
            'serie' => '2098-I', 'numero' => (string) random_int(10000000, 99999999),
            'idCoordinadorArea' => $actor->idPersonal,
            'idAsistenteAreaT1' => $actor->idPersonal,
            'st_inventario' => 'ABIERTO', 'st_registro' => true,
        ]);
        if ($sinDetalle) return [$inventario, null];

        $tipo = Tipo::create(['nombre' => 'Tipo cierre ' . Str::random(6), 'st_registro' => true]);
        $estado = Estado::create(['nombre' => 'Estado cierre ' . Str::random(6), 'st_registro' => true]);
        $bien = Bien::create([
            'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
            'descripcion' => 'Bien sintético para notificación', 'st_registro' => true,
        ]);
        Detalle_Inventario::create([
            'idInventario' => $inventario->idInventario, 'idBien' => $bien->idBien,
            'idTipo' => $tipo->idTipo, 'nombreTipo' => $tipo->nombre,
            'descripcion' => $bien->descripcion, 'idEstado' => $estado->idEstado,
            'nombreEstado' => $estado->nombre, 'st_registro' => true,
        ]);

        return [$inventario, $bien];
    }
}

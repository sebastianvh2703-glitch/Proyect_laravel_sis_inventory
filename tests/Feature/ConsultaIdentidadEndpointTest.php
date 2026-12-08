<?php

namespace Tests\Feature;

use App\Http\Middleware\NoStorePrivateResponse;
use App\Http\Middleware\ProtegerConsultaIdentidad;
use App\Models\DocumentoPersonal;
use App\Models\Institucion;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\TipoDocumento;
use App\Models\Usuario;
use App\Services\ConsultaIdentidadService;
use App\Services\ResultadoConsultaIdentidad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Cache\RateLimiter as CacheRateLimiter;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use LogicException;
use Tests\Fakes\ProveedorIdentidadFalso;
use Tests\TestCase;

class ConsultaIdentidadEndpointTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // La suite usa SQLite :memory:. La tabla cache_locks permite probar el
        // mismo driver compartido usado en producción sin tocar datos persistentes.
        config(['cache.default' => 'database']);
        $this->app['cache']->purge('database');
        $this->app['cache']->setDefaultDriver('database');
        $this->app->forgetInstance('cache.store');
        $this->app->forgetInstance(CacheRateLimiter::class);
        Http::fake();
        Http::preventStrayRequests();
    }

    public function test_administrador_puede_consultar_sin_contexto_de_programa_y_no_se_persiste_la_sugerencia(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $this->usarProveedor('DNI', ResultadoConsultaIdentidad::encontrado('Ana María', 'Pérez López'));
        $antesPersonal = Personal::count();
        $antesDocumentos = DocumentoPersonal::count();

        $respuesta = $this->postJson(route('personal.consultar-identidad'), [
            'idTipoDocumento' => $this->tipo('DNI'),
            'numeroDocumento' => '12345678',
        ])->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('estado', 'sugerencia_disponible')
            ->assertJsonPath('sugerencia.nombre', 'Ana María')
            ->assertJsonPath('sugerencia.apellido', 'Pérez López');

        $this->assertSame(['estado', 'mensaje', 'sugerencia', 'consumo'], array_keys($respuesta->json()));
        $this->assertSame(['nombre', 'apellido'], array_keys($respuesta->json('sugerencia')));
        $this->assertStringNotContainsString('12345678', $respuesta->getContent());
        $this->assertSame($antesPersonal, Personal::count());
        $this->assertSame($antesDocumentos, DocumentoPersonal::count());
        Http::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_personal_acepta_sugerencia_de_dni_y_persiste_y_recupera_el_alta(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $tipoDni = $this->tipo('DNI');
        $proveedor = $this->usarProveedor('DNI', ResultadoConsultaIdentidad::encontrado('NOMBRE SINTETICO', 'APELLIDO SINTETICO'));

        $consulta = $this->postJson(route('personal.consultar-identidad'), [
            'idTipoDocumento' => $tipoDni,
            'numeroDocumento' => '12345678',
        ])->assertOk()
            ->assertJsonPath('estado', 'sugerencia_disponible')
            ->assertJsonPath('sugerencia.nombre', 'NOMBRE SINTETICO')
            ->assertJsonPath('sugerencia.apellido', 'APELLIDO SINTETICO');

        $this->assertDatabaseMissing('personales', ['nombre' => 'NOMBRE SINTETICO', 'apellido' => 'APELLIDO SINTETICO']);
        $this->postJson(route('personal.agregar'), [
            'nombre' => $consulta->json('sugerencia.nombre'),
            'apellido' => $consulta->json('sugerencia.apellido'),
            'idTipoDocumento' => $tipoDni,
            'numeroDocumento' => '12345678',
        ])->assertOk();

        $personal = Personal::query()->where('nombre', 'NOMBRE SINTETICO')->where('apellido', 'APELLIDO SINTETICO')->firstOrFail();
        $this->assertDatabaseHas('documentos_personal', [
            'idPersonal' => $personal->idPersonal,
            'idTipoDocumento' => $tipoDni,
            'numeroDocumento' => '12345678',
        ]);
        $this->getJson(route('obtener.personal', ['id_personal' => $personal->idPersonal]))
            ->assertOk()
            ->assertJsonPath('personal.nombre', 'NOMBRE SINTETICO')
            ->assertJsonPath('personal.apellido', 'APELLIDO SINTETICO')
            ->assertJsonPath('personal.documento.numero', '12345678');
        $this->assertSame(['12345678'], $proveedor->documentosConsultados);
        Http::assertNothingSent();
    }

    public function test_personal_consulta_dni_en_edicion_sin_sobrescribir_hasta_guardar_la_sugerencia_aceptada(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $tipoDni = $this->tipo('DNI');
        $this->postJson(route('personal.agregar'), [
            'nombre' => 'NOMBRE MANUAL',
            'apellido' => 'APELLIDO MANUAL',
            'idTipoDocumento' => $tipoDni,
            'numeroDocumento' => '12345678',
        ])->assertOk();
        $personal = Personal::query()->where('nombre', 'NOMBRE MANUAL')->where('apellido', 'APELLIDO MANUAL')->firstOrFail();
        $proveedor = $this->usarProveedor('DNI', ResultadoConsultaIdentidad::encontrado('NOMBRE SUGERIDO', 'APELLIDO SUGERIDO'));

        $consulta = $this->postJson(route('personal.consultar-identidad'), [
            'idPersonal' => $personal->idPersonal,
            'idTipoDocumento' => $tipoDni,
            'numeroDocumento' => '12345678',
        ])->assertOk()
            ->assertJsonPath('estado', 'sugerencia_disponible')
            ->assertJsonPath('sugerencia.nombre', 'NOMBRE SUGERIDO')
            ->assertJsonPath('sugerencia.apellido', 'APELLIDO SUGERIDO');

        $this->assertSame('NOMBRE MANUAL', $personal->fresh()->nombre);
        $this->assertSame('APELLIDO MANUAL', $personal->fresh()->apellido);
        $this->postJson(route('personal.editar'), [
            'id' => $personal->idPersonal,
            'nombre' => $consulta->json('sugerencia.nombre'),
            'apellido' => $consulta->json('sugerencia.apellido'),
            'idTipoDocumento' => $tipoDni,
            'numeroDocumento' => '12345678',
        ])->assertOk();

        $this->assertDatabaseHas('personales', [
            'idPersonal' => $personal->idPersonal,
            'nombre' => 'NOMBRE SUGERIDO',
            'apellido' => 'APELLIDO SUGERIDO',
        ]);
        $this->getJson(route('obtener.personal', ['id_personal' => $personal->idPersonal]))
            ->assertOk()
            ->assertJsonPath('personal.nombre', 'NOMBRE SUGERIDO')
            ->assertJsonPath('personal.apellido', 'APELLIDO SUGERIDO')
            ->assertJsonPath('personal.documento.numero', '12345678');
        $this->assertSame(['12345678'], $proveedor->documentosConsultados);
        Http::assertNothingSent();
    }

    public function test_coordinador_no_consulta_identidad_externa_sin_vinculo_verificable(): void
    {
        $permitido = $this->crearPrograma();
        $ajeno = $this->crearPrograma();
        $coordinador = $this->crearUsuario('Coordinador de Area', [$permitido->idProgramaEstudio]);
        $this->withAuthenticatedSession(['idUsuario' => $coordinador->idUsuario]);
        $proveedor = $this->usarProveedor('CE', ResultadoConsultaIdentidad::encontrado('Nombre', 'Sugerido'));
        $payload = ['idTipoDocumento' => $this->tipo('CE'), 'numeroDocumento' => 'CE-1234'];

        $this->postJson(route('personal.consultar-identidad'), $payload + [
            'idProgramaEstudio' => $permitido->idProgramaEstudio,
        ])->assertForbidden()->assertJsonPath('estado', 'no_autorizado');

        $this->postJson(route('personal.consultar-identidad'), $payload + [
            'idProgramaEstudio' => $ajeno->idProgramaEstudio,
        ])->assertForbidden()
            ->assertJsonPath('estado', 'no_autorizado')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->postJson(route('personal.consultar-identidad'), $payload)
            ->assertForbidden()
            ->assertJsonPath('estado', 'no_autorizado');

        $this->assertSame([], $proveedor->documentosConsultados);
    }

    public function test_asistente_y_consulta_no_pueden_usar_el_endpoint(): void
    {
        foreach (['Asistente de Sala', 'Consulta'] as $rol) {
            $usuario = $this->crearUsuario($rol, []);
            $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario]);
            $proveedor = $this->usarProveedor('DNI', ResultadoConsultaIdentidad::noEncontrado());

            $this->postJson(route('personal.consultar-identidad'), [
                'idTipoDocumento' => $this->tipo('DNI'),
                'numeroDocumento' => '12345678',
            ])->assertForbidden()
                ->assertJsonPath('estado', 'no_autorizado');

            $this->assertSame([], $proveedor->documentosConsultados);
        }
    }

    public function test_sesion_ausente_o_cuenta_inhabilitada_recibe_json_401(): void
    {
        $payload = ['idTipoDocumento' => $this->tipo('DNI'), 'numeroDocumento' => '12345678'];
        $this->postJson(route('personal.consultar-identidad'), $payload)
            ->assertUnauthorized()
            ->assertJsonPath('estado', 'sesion_no_habilitada')
            ->assertHeader('Cache-Control', 'no-store, private');

        foreach ([
            'usuario_inactivo',
            'usuario_eliminado',
            'personal_inactivo',
            'personal_eliminado',
            'rol_inactivo',
            'rol_eliminado',
        ] as $parteInactiva) {
            $usuario = $this->crearUsuario('Administrador', []);
            $this->withSession(['idUsuario' => $usuario->idUsuario]);

            match ($parteInactiva) {
                'usuario_inactivo' => $usuario->update(['st_registro' => false]),
                'usuario_eliminado' => $usuario->delete(),
                'personal_inactivo' => $usuario->personal()->update(['st_registro' => false]),
                'personal_eliminado' => $usuario->personal->delete(),
                'rol_inactivo' => $usuario->rol()->update(['st_registro' => false]),
                'rol_eliminado' => $usuario->rol->delete(),
            };

            $this->postJson(route('personal.consultar-identidad'), $payload)
                ->assertUnauthorized()
                ->assertJsonPath('estado', 'sesion_no_habilitada');
        }

        $usuarioConRolActualizado = $this->crearUsuario('Asistente de Sala', []);
        $this->withSession(['idUsuario' => $usuarioConRolActualizado->idUsuario, 'nomRol' => 'Administrador']);
        $this->postJson(route('personal.consultar-identidad'), $payload)
            ->assertForbidden()
            ->assertJsonPath('estado', 'no_autorizado');
    }

    public function test_documento_invalido_devuelve_error_generico_y_no_consulta(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $proveedor = $this->usarProveedor('DNI', ResultadoConsultaIdentidad::noEncontrado());

        $respuesta = $this->postJson(route('personal.consultar-identidad'), [
            'idTipoDocumento' => $this->tipo('DNI'),
            'numeroDocumento' => '1234',
        ])->assertUnprocessable()
            ->assertJsonPath('estado', 'documento_invalido')
            ->assertJsonPath('mensaje', 'Revise el tipo y formato del documento.')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertStringNotContainsString('1234', $respuesta->getContent());
        $this->assertSame([], $proveedor->documentosConsultados);
    }

    public function test_duplicados_activos_y_soft_deleted_se_identifican_sin_invocar_proveedor(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $tipo = $this->tipo('CE');
        $this->crearDocumento($tipo, 'CE-1001', false);
        $this->crearDocumento($tipo, 'CE-1002', true);
        $proveedor = $this->usarProveedor('CE', ResultadoConsultaIdentidad::noEncontrado());

        $respuestaActiva = $this->postJson(route('personal.consultar-identidad'), [
            'idTipoDocumento' => $tipo,
            'numeroDocumento' => 'CE-1001',
        ])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $respuestaEliminada = $this->postJson(route('personal.consultar-identidad'), [
            'idTipoDocumento' => $tipo,
            'numeroDocumento' => 'CE-1002',
        ])->assertOk();

        $this->assertSame('documento_existente', $respuestaActiva->json('estado'));
        $this->assertSame('documento_existente', $respuestaEliminada->json('estado'));
        $this->assertSame('Titular Sintético', $respuestaActiva->json('registro.etiqueta'));
        $this->assertNull($respuestaEliminada->json('registro'));
        $this->assertStringNotContainsString('CE-1001', $respuestaActiva->getContent());
        $this->assertStringNotContainsString('CE-1002', $respuestaEliminada->getContent());
        $this->assertSame([], $proveedor->documentosConsultados);

        $this->postJson('/personal/agregar', [
            'apellido' => 'Otra',
            'nombre' => 'Persona',
            'idTipoDocumento' => $tipo,
            'numeroDocumento' => 'CE-1001',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.numeroDocumento.0', 'Este documento ya está registrado, incluso si pertenece a un registro inactivo.');
    }

    public function test_preflight_local_personal_detecta_duplicados_y_excluye_el_registro_actual(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $tipo = $this->tipo('DNI');
        $actual = $this->crearDocumento($tipo, '12345678', false);
        $otro = $this->crearDocumento($tipo, '87654321', false);
        $proveedor = $this->usarProveedor('DNI', ResultadoConsultaIdentidad::encontrado('Nombres de prueba', 'Apellidos de prueba'));

        $this->postJson(route('personal.comprobar-documento'), [
            'idTipoDocumento' => $tipo,
            'numeroDocumento' => '12345678',
            'idPersonal' => $actual->idPersonal,
        ])->assertOk()->assertJsonPath('estado', 'no_registrado');

        $respuesta = $this->postJson(route('personal.comprobar-documento'), [
            'idTipoDocumento' => $tipo,
            'numeroDocumento' => '87654321',
            'idPersonal' => $actual->idPersonal,
        ])->assertOk()->assertJsonPath('estado', 'documento_existente')
            ->assertJsonPath('registro.idPersonal', $otro->idPersonal)
            ->assertJsonPath('registro.etiqueta', 'Titular Sintético');

        $this->assertStringNotContainsString('87654321', $respuesta->getContent());
        $this->postJson(route('personal.consultar-identidad'), [
            'idTipoDocumento' => $tipo,
            'numeroDocumento' => '87654321',
        ])->assertOk()->assertJsonPath('estado', 'documento_existente');
        $this->assertSame([], $proveedor->documentosConsultados);
        Http::assertNothingSent();
    }

    public function test_preflight_de_coordinador_no_revela_documentos_fuera_de_su_ambito(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $tipo = $this->tipo('DNI');
        $otro = $this->crearDocumento($tipo, '87654321', false);
        $coordinador = $this->crearUsuario('Coordinador de Area', []);
        $this->withAuthenticatedSession(['idUsuario' => $coordinador->idUsuario]);

        $this->postJson(route('personal.comprobar-documento'), [
            'idTipoDocumento' => $tipo,
            'numeroDocumento' => '87654321',
        ])->assertOk()->assertExactJson(['estado' => 'no_registrado']);

        $this->assertNotNull($otro->idPersonal);
        Http::assertNothingSent();
    }

    public function test_respuestas_operativas_indican_si_fue_no_encontrado_incompleto_o_no_disponible(): void
    {
        config(['services.decolecta.limite_por_minuto' => 10]);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $resultados = [
            ResultadoConsultaIdentidad::noEncontrado(),
            ResultadoConsultaIdentidad::respuestaIncompleta('Nombre', null),
            ResultadoConsultaIdentidad::noHabilitado(),
            ResultadoConsultaIdentidad::noCompatible(),
            ResultadoConsultaIdentidad::credencialesRechazadas(),
            ResultadoConsultaIdentidad::accesoDenegado(),
            ResultadoConsultaIdentidad::solicitudRechazada(),
            ResultadoConsultaIdentidad::indisponible(),
        ];
        $indiceResultado = 0;
        $proveedor = $this->usarProveedor('DNI', static function () use (&$indiceResultado, $resultados) {
            return $resultados[$indiceResultado++];
        });
        $respuestas = [];

        $esperados = [
            ['estado' => 'documento_no_encontrado', 'codigo' => 200],
            ['estado' => 'respuesta_incompleta', 'codigo' => 502],
            ['estado' => 'credenciales_no_configuradas', 'codigo' => 503],
            ['estado' => 'consulta_no_disponible', 'codigo' => 200],
            ['estado' => 'credenciales_rechazadas', 'codigo' => 502],
            ['estado' => 'acceso_denegado', 'codigo' => 502],
            ['estado' => 'solicitud_rechazada', 'codigo' => 422],
            ['estado' => 'servicio_no_disponible', 'codigo' => 503],
        ];

        foreach (['12345678', '12345679', '12345680', '12345681', '12345682', '12345683', '12345684', '12345685'] as $indicePeticion => $numero) {
            $respuesta = $this->postJson(route('personal.consultar-identidad'), [
                'idTipoDocumento' => $this->tipo('DNI'),
                'numeroDocumento' => $numero,
            ])->assertStatus($esperados[$indicePeticion]['codigo'])
                ->assertJsonPath('estado', $esperados[$indicePeticion]['estado']);
            $respuestas[] = $respuesta->json('estado');
        }

        $this->assertSame(array_column($esperados, 'estado'), $respuestas);
        $this->assertCount(8, $proveedor->documentosConsultados);
        Http::assertNothingSent();
    }

    public function test_rate_limit_es_por_usuario_e_ip_y_responde_429_con_retry_after_sin_consultar(): void
    {
        $usuario = $this->crearUsuario('Administrador', []);
        $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario]);
        $ip = (string) request()->ip();
        RateLimiter::clear('consulta-identidad:usuario:' . $usuario->idUsuario);
        RateLimiter::clear('consulta-identidad:ip:' . $ip);
        $proveedor = $this->usarProveedor('DNI', ResultadoConsultaIdentidad::noEncontrado());
        $payload = ['idTipoDocumento' => $this->tipo('DNI'), 'numeroDocumento' => '12345678'];

        for ($intento = 0; $intento < 5; $intento++) {
            $this->postJson(route('personal.consultar-identidad'), $payload)->assertOk();
        }

        $this->postJson(route('personal.consultar-identidad'), $payload)
            ->assertStatus(429)
            ->assertJsonPath('estado', 'limite_alcanzado')
            ->assertHeader('Retry-After')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(['12345678', '12345678', '12345678', '12345678', '12345678'], $proveedor->documentosConsultados);
    }

    public function test_el_limite_por_ip_se_comparte_entre_usuarios_autorizados(): void
    {
        $usuarioUno = $this->crearUsuario('Administrador', []);
        $this->withAuthenticatedSession(['idUsuario' => $usuarioUno->idUsuario]);
        $ip = (string) request()->ip();
        RateLimiter::clear('consulta-identidad:usuario:' . $usuarioUno->idUsuario);
        RateLimiter::clear('consulta-identidad:ip:' . $ip);
        $proveedor = $this->usarProveedor('DNI', ResultadoConsultaIdentidad::noEncontrado());
        $payload = ['idTipoDocumento' => $this->tipo('DNI'), 'numeroDocumento' => '12345678'];

        for ($intento = 0; $intento < 3; $intento++) {
            $this->postJson(route('personal.consultar-identidad'), $payload)->assertOk();
        }

        $usuarioDos = $this->crearUsuario('Administrador', []);
        $this->withAuthenticatedSession(['idUsuario' => $usuarioDos->idUsuario]);
        RateLimiter::clear('consulta-identidad:usuario:' . $usuarioDos->idUsuario);

        $this->postJson(route('personal.consultar-identidad'), $payload)->assertOk();
        $this->postJson(route('personal.consultar-identidad'), $payload)->assertOk();
        $this->postJson(route('personal.consultar-identidad'), $payload)->assertStatus(429)->assertHeader('Retry-After');

        $usuarioTres = $this->crearUsuario('Administrador', []);
        $this->withAuthenticatedSession(['idUsuario' => $usuarioTres->idUsuario]);
        RateLimiter::clear('consulta-identidad:usuario:' . $usuarioTres->idUsuario);
        $this->postJson(route('personal.consultar-identidad'), $payload)->assertStatus(429);
        $this->assertSame(0, RateLimiter::attempts('consulta-identidad:usuario:' . $usuarioTres->idUsuario));
        $this->assertCount(5, $proveedor->documentosConsultados);
    }

    public function test_el_limite_por_usuario_se_mantiene_al_cambiar_de_ip(): void
    {
        $usuario = $this->crearUsuario('Administrador', []);
        $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario]);
        RateLimiter::clear('consulta-identidad:usuario:' . $usuario->idUsuario);
        $ips = ['198.51.100.11', '198.51.100.12', '198.51.100.13', '198.51.100.14', '198.51.100.15', '198.51.100.16'];
        foreach (array_slice($ips, 0, 5) as $ip) {
            RateLimiter::clear('consulta-identidad:ip:' . $ip);
        }
        $proveedor = $this->usarProveedor('DNI', ResultadoConsultaIdentidad::noEncontrado());
        $payload = ['idTipoDocumento' => $this->tipo('DNI'), 'numeroDocumento' => '12345678'];

        foreach (array_slice($ips, 0, 5) as $ip) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->postJson(route('personal.consultar-identidad'), $payload)->assertOk();
        }

        RateLimiter::clear('consulta-identidad:ip:' . $ips[5]);
        $this->withServerVariables(['REMOTE_ADDR' => $ips[5]])
            ->postJson(route('personal.consultar-identidad'), $payload)
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        $this->assertCount(5, $proveedor->documentosConsultados);
    }

    public function test_limite_por_usuario_rechaza_sin_consumir_el_cupo_de_una_ip_nueva(): void
    {
        $usuario = $this->crearUsuario('Administrador', []);
        $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario]);
        RateLimiter::clear('consulta-identidad:usuario:' . $usuario->idUsuario);
        $ips = ['198.51.100.31', '198.51.100.32', '198.51.100.33', '198.51.100.34', '198.51.100.35', '198.51.100.36'];
        foreach ($ips as $ip) {
            RateLimiter::clear('consulta-identidad:ip:' . $ip);
        }
        $proveedor = $this->usarProveedor('DNI', ResultadoConsultaIdentidad::noEncontrado());
        $payload = ['idTipoDocumento' => $this->tipo('DNI'), 'numeroDocumento' => '12345678'];

        foreach (array_slice($ips, 0, 5) as $ip) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->postJson(route('personal.consultar-identidad'), $payload)->assertOk();
        }

        $this->withServerVariables(['REMOTE_ADDR' => $ips[5]])
            ->postJson(route('personal.consultar-identidad'), $payload)
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        $this->assertSame(5, RateLimiter::attempts('consulta-identidad:usuario:' . $usuario->idUsuario));
        $this->assertSame(0, RateLimiter::attempts('consulta-identidad:ip:' . $ips[5]));
        $this->assertCount(5, $proveedor->documentosConsultados);
    }

    public function test_el_limite_se_reinicia_tras_expirar_sesenta_segundos(): void
    {
        $usuario = $this->crearUsuario('Administrador', []);
        $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario]);
        $ip = '198.51.100.25';
        RateLimiter::clear('consulta-identidad:usuario:' . $usuario->idUsuario);
        RateLimiter::clear('consulta-identidad:ip:' . $ip);
        $proveedor = $this->usarProveedor('DNI', ResultadoConsultaIdentidad::noEncontrado());
        $payload = ['idTipoDocumento' => $this->tipo('DNI'), 'numeroDocumento' => '12345678'];

        for ($intento = 0; $intento < 5; $intento++) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->postJson(route('personal.consultar-identidad'), $payload)->assertOk();
        }

        $this->travel(61)->seconds();
        $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson(route('personal.consultar-identidad'), $payload)->assertOk();

        $this->assertCount(6, $proveedor->documentosConsultados);
    }

    public function test_rechaza_cerrado_si_el_driver_no_ofrece_lock_compartido(): void
    {
        $usuario = $this->crearUsuario('Administrador', []);
        $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario]);
        config(['cache.default' => 'array']);
        $this->app['cache']->purge('array');
        $this->app['cache']->setDefaultDriver('array');
        $this->app->forgetInstance('cache.store');
        $this->app->forgetInstance(CacheRateLimiter::class);
        $proveedor = $this->usarProveedor('DNI', ResultadoConsultaIdentidad::noEncontrado());

        $this->postJson(route('personal.consultar-identidad'), [
            'idTipoDocumento' => $this->tipo('DNI'),
            'numeroDocumento' => '12345678',
        ])->assertInternalServerError()
            ->assertJsonPath('estado', 'error_interno')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertSame([], $proveedor->documentosConsultados);
    }

    public function test_respuesta_de_token_csrf_invalido_es_privada_y_no_afecta_otras_rutas(): void
    {
        $manejador = app(\Illuminate\Contracts\Debug\ExceptionHandler::class);
        $solicitudEndpoint = \Illuminate\Http\Request::create('/personal/consultar-identidad', 'POST');
        $respuesta = $manejador->render($solicitudEndpoint, new \Illuminate\Session\TokenMismatchException());

        $this->assertSame(419, $respuesta->getStatusCode());
        $this->assertSame('no-store, private', $respuesta->headers->get('Cache-Control'));
        $this->assertSame('csrf_invalido', json_decode($respuesta->getContent(), true)['estado']);

        $solicitudOtraRuta = \Illuminate\Http\Request::create('/login-usuario', 'POST');
        $respuestaOtraRuta = $manejador->render($solicitudOtraRuta, new \Illuminate\Session\TokenMismatchException());
        $this->assertNotSame('no-store, private', $respuestaOtraRuta->headers->get('Cache-Control'));
    }

    public function test_post_sin_token_csrf_real_es_rechazado_y_con_token_valido_llega_al_endpoint(): void
    {
        $entornoAnterior = $this->app->environment();
        $usuario = $this->crearUsuario('Administrador', []);
        $proveedor = $this->usarProveedor('DNI', ResultadoConsultaIdentidad::noEncontrado());
        $payload = ['idTipoDocumento' => $this->tipo('DNI'), 'numeroDocumento' => '12345678'];

        try {
            // VerifyCsrfToken omite la comprobación cuando la aplicación está en
            // testing; local activa el middleware real dentro de esta prueba.
            $this->app->detectEnvironment(static fn () => 'local');
            $this->withSession(['idUsuario' => $usuario->idUsuario])
                ->postJson(route('personal.consultar-identidad'), $payload)
                ->assertStatus(419)
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertJsonPath('estado', 'csrf_invalido');

            $token = Str::random(40);
            $this->withSession(['idUsuario' => $usuario->idUsuario, '_token' => $token])
                ->withHeader('X-CSRF-TOKEN', $token)
                ->postJson(route('personal.consultar-identidad'), $payload)
                ->assertOk()
                ->assertHeader('Cache-Control', 'no-store, private');

            $this->assertSame(['12345678'], $proveedor->documentosConsultados);
        } finally {
            $this->app->detectEnvironment(static fn () => $entornoAnterior);
        }
    }

    public function test_error_inesperado_es_generico_y_solo_registra_correlacion_tecnica(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        Log::spy();
        $proveedor = $this->usarProveedor('DNI', static function () {
            throw new LogicException('DNI-SECRET-12345678 raw payload');
        });

        $respuesta = $this->postJson(route('personal.consultar-identidad'), [
            'idTipoDocumento' => $this->tipo('DNI'),
            'numeroDocumento' => '12345678',
        ])->assertInternalServerError()
            ->assertJsonPath('estado', 'error_interno')
            ->assertJsonPath('mensaje', 'No se pudo completar la consulta. Puede continuar con el ingreso manual.')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertStringNotContainsString('12345678', $respuesta->getContent());
        $this->assertStringNotContainsString('SECRET', $respuesta->getContent());
        $this->assertSame(['12345678'], $proveedor->documentosConsultados);
        Log::shouldHaveReceived('error')->once()->with(
            'Falló una consulta de identidad.',
            \Mockery::on(fn (array $contexto) => count($contexto) === 1
                && isset($contexto['correlation_id'])
                && Str::isUuid($contexto['correlation_id']))
        );
    }

    public function test_ruta_usa_grupo_web_csrf_y_cabeceras_privadas(): void
    {
        $ruta = app('router')->getRoutes()->getByName('personal.consultar-identidad');
        $middleware = $ruta->gatherMiddleware();

        $this->assertSame(['POST'], $ruta->methods());
        $this->assertContains('web', $middleware);
        $this->assertContains(NoStorePrivateResponse::class, $middleware);
        $this->assertContains(ProtegerConsultaIdentidad::class, $middleware);
    }

    private function tipo(string $codigo): int
    {
        return (int) TipoDocumento::query()->where('codigo', $codigo)->value('idTipoDocumento');
    }

    private function usarProveedor(string $codigo, mixed $respuesta): ProveedorIdentidadFalso
    {
        $proveedor = new ProveedorIdentidadFalso([$codigo], $respuesta instanceof \Closure
            ? $respuesta
            : static fn () => $respuesta);
        $this->app->instance(ConsultaIdentidadService::class, new ConsultaIdentidadService(
            [$codigo => $proveedor],
            [$codigo => true]
        ));

        return $proveedor;
    }

    private function crearUsuario(string $rol, array $programas): Usuario
    {
        $personal = Personal::create([
            'apellido' => 'Prueba',
            'nombre' => 'Usuario ' . Str::random(8),
            'st_registro' => true,
        ]);

        return $this->createUserForPersonal($personal, $rol, $programas);
    }

    private function crearPrograma(): Programa_Estudio
    {
        $institucion = Institucion::create([
            'ruc' => (string) random_int(10000000000, 99999999999),
            'nombre' => 'Institución de prueba ' . Str::random(8),
        ]);

        return Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa de prueba ' . Str::random(8),
            'st_registro' => true,
        ]);
    }

    private function crearDocumento(int $tipo, string $numero, bool $eliminado): Personal
    {
        $personal = Personal::create([
            'apellido' => 'Titular',
            'nombre' => 'Sintético',
            'st_registro' => true,
        ]);
        DocumentoPersonal::create([
            'idPersonal' => $personal->idPersonal,
            'idTipoDocumento' => $tipo,
            'numeroDocumento' => $numero,
        ]);
        if ($eliminado) {
            $personal->delete();
        }

        return $personal;
    }
}

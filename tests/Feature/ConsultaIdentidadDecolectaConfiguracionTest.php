<?php

namespace Tests\Feature;

use App\Models\DocumentoPersonal;
use App\Models\Institucion;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\TipoDocumento;
use App\Services\ConsultaIdentidadService;
use Illuminate\Cache\RateLimiter as CacheRateLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConsultaIdentidadDecolectaConfiguracionTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'token-de-prueba-no-utilizable';

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'database']);
        $this->app['cache']->purge('database');
        $this->app['cache']->setDefaultDriver('database');
        $this->app->forgetInstance('cache.store');
        $this->app->forgetInstance(CacheRateLimiter::class);
        Http::preventStrayRequests();
        config([
            'services.decolecta.dni.enabled' => false,
            'services.decolecta.dni.api_token' => null,
            'services.decolecta.dni.production_enabled' => false,
            'services.identidad_simulada.habilitada' => false,
        ]);
        $this->app->forgetInstance(ConsultaIdentidadService::class);
    }

    public function test_decolecta_requiere_habilitacion_explicita_y_token(): void
    {
        config([
            'services.decolecta.dni.enabled' => true,
            'services.decolecta.dni.api_token' => self::TOKEN,
        ]);
        $this->app->forgetInstance(ConsultaIdentidadService::class);
        $servicio = app(ConsultaIdentidadService::class);

        $this->assertTrue($servicio->estaHabilitadoPara('DNI'));
        $this->assertFalse($servicio->estaHabilitadoPara('CE'));
        $this->assertFalse($servicio->estaHabilitadoPara('PASAPORTE'));
        Http::assertNothingSent();
    }

    public function test_decolecta_ruc_requiere_flag_token_y_autorizacion_de_produccion(): void
    {
        config([
            'services.decolecta.ruc.enabled' => true,
            'services.decolecta.ruc.api_token' => self::TOKEN,
            'services.decolecta.ruc.production_enabled' => false,
        ]);
        $this->app->forgetInstance(ConsultaIdentidadService::class);
        $this->assertTrue(app(ConsultaIdentidadService::class)->estaHabilitadoPara('RUC'));

        config(['services.decolecta.ruc.enabled' => false]);
        $this->app->forgetInstance(ConsultaIdentidadService::class);
        $this->assertFalse(app(ConsultaIdentidadService::class)->estaHabilitadoPara('RUC'));

        $entornoAnterior = $this->app->environment();
        try {
            $this->app->detectEnvironment(static fn () => 'production');
            config(['services.decolecta.ruc.enabled' => true, 'services.decolecta.ruc.production_enabled' => false]);
            $this->app->forgetInstance(ConsultaIdentidadService::class);
            $this->assertFalse(app(ConsultaIdentidadService::class)->estaHabilitadoPara('RUC'));

            config(['services.decolecta.ruc.production_enabled' => true]);
            $this->app->forgetInstance(ConsultaIdentidadService::class);
            $this->assertTrue(app(ConsultaIdentidadService::class)->estaHabilitadoPara('RUC'));
        } finally {
            $this->app->detectEnvironment(static fn () => $entornoAnterior);
            $this->app->forgetInstance(ConsultaIdentidadService::class);
        }
        Http::assertNothingSent();
    }

    public function test_token_sin_habilitacion_y_habilitacion_sin_token_no_realizan_consultas(): void
    {
        config([
            'services.decolecta.dni.enabled' => false,
            'services.decolecta.dni.api_token' => self::TOKEN,
        ]);
        $this->app->forgetInstance(ConsultaIdentidadService::class);
        $this->assertFalse(app(ConsultaIdentidadService::class)->estaHabilitadoPara('DNI'));

        config([
            'services.decolecta.dni.enabled' => true,
            'services.decolecta.dni.api_token' => '',
        ]);
        $this->app->forgetInstance(ConsultaIdentidadService::class);
        $this->assertFalse(app(ConsultaIdentidadService::class)->estaHabilitadoPara('DNI'));
        Http::assertNothingSent();
    }

    public function test_decolecta_no_se_activa_en_production_solo_por_token_y_flag_general(): void
    {
        $entornoAnterior = $this->app->environment();
        try {
            $this->app->detectEnvironment(static fn () => 'production');
            config([
                'services.decolecta.dni.enabled' => true,
                'services.decolecta.dni.api_token' => self::TOKEN,
                'services.decolecta.dni.production_enabled' => false,
                'services.identidad_simulada.habilitada' => true,
            ]);
            $this->app->forgetInstance(ConsultaIdentidadService::class);
            $servicio = app(ConsultaIdentidadService::class);

            $this->assertFalse($servicio->estaHabilitadoPara('DNI'));
            $this->assertFalse($servicio->estaHabilitadoPara('CE'));
        } finally {
            $this->app->detectEnvironment(static fn () => $entornoAnterior);
            $this->app->forgetInstance(ConsultaIdentidadService::class);
        }
        Http::assertNothingSent();
    }

    public function test_decolecta_solicitado_sin_token_no_habilita_simulador_ni_otro_documento(): void
    {
        config([
            'services.decolecta.dni.enabled' => true,
            'services.decolecta.dni.api_token' => '',
            'services.identidad_simulada.habilitada' => true,
        ]);
        $this->app->forgetInstance(ConsultaIdentidadService::class);
        $servicio = app(ConsultaIdentidadService::class);

        $this->assertFalse($servicio->estaHabilitadoPara('DNI'));
        $this->assertFalse($servicio->estaHabilitadoPara('CE'));
        $this->assertFalse($servicio->estaHabilitadoPara('PASAPORTE'));
        Http::assertNothingSent();
    }

    public function test_interfaz_no_etiqueta_como_ficticia_una_consulta_decolecta(): void
    {
        config([
            'services.decolecta.dni.enabled' => true,
            'services.decolecta.dni.api_token' => self::TOKEN,
        ]);
        $this->app->forgetInstance(ConsultaIdentidadService::class);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $this->get(route('personal.index'))
            ->assertOk()
            ->assertSee('btnConsultarIdentidad', false)
            ->assertSee('btnSincronizarIdentidad', false)
            ->assertSee('window.puedeSincronizarIdentidad = true', false)
            ->assertSee('Identidad', false)
            ->assertSee('Contacto', false)
            ->assertSee('id="avisoSimulacionIdentidad" role="note" hidden', false)
            ->assertDontSee('Sugerencia ficticia (simulación local):')
            ->assertSee('window.modosConsultaIdentidad = {"DNI":false}', false);
        Http::assertNothingSent();
    }

    public function test_endpoint_usa_decolecta_solo_para_dni_y_no_persiste_ni_revela_datos(): void
    {
        config([
            'services.decolecta.dni.enabled' => true,
            'services.decolecta.dni.api_token' => self::TOKEN,
        ]);
        $this->app->forgetInstance(ConsultaIdentidadService::class);
        Http::fake(['https://api.decolecta.com/*' => Http::response([
            'first_name' => 'NOMBRE FICTICIO',
            'first_last_name' => 'APELLIDO UNO',
            'second_last_name' => 'APELLIDO DOS',
            'full_name' => 'APELLIDO UNO APELLIDO DOS NOMBRE FICTICIO',
            'document_number' => '12345678',
            'remote_secret_field' => 'no propagar',
        ], 200)]);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $personalAntes = Personal::count();
        $documentosAntes = DocumentoPersonal::count();

        $respuesta = $this->postJson(route('personal.consultar-identidad'), [
            'idTipoDocumento' => $this->tipo('DNI'),
            'numeroDocumento' => '12345678',
        ])->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('estado', 'sugerencia_disponible')
            ->assertJsonPath('sugerencia.nombre', 'NOMBRE FICTICIO')
            ->assertJsonPath('sugerencia.apellido', 'APELLIDO UNO APELLIDO DOS');

        $this->assertStringNotContainsString('12345678', $respuesta->getContent());
        $this->assertStringNotContainsString(self::TOKEN, $respuesta->getContent());
        $this->assertStringNotContainsString('remote_secret_field', $respuesta->getContent());
        $this->assertSame($personalAntes, Personal::count());
        $this->assertSame($documentosAntes, DocumentoPersonal::count());
        Http::assertSent(fn (HttpRequest $request) => $request->method() === 'GET'
            && $request->hasHeader('Authorization', 'Bearer ' . self::TOKEN));
        Http::assertSentCount(1);
    }

    public function test_administrador_sincroniza_el_dni_vigente_del_personal_sin_falso_duplicado(): void
    {
        config([
            'services.decolecta.dni.enabled' => true,
            'services.decolecta.dni.api_token' => self::TOKEN,
        ]);
        $this->app->forgetInstance(ConsultaIdentidadService::class);
        $personal = Personal::create([
            'apellido' => 'APELLIDO ORIGINAL',
            'nombre' => 'NOMBRE ORIGINAL',
            'dni' => '12345678',
            'email' => 'contacto-original@example.test',
            'telefono' => '5550001',
            'st_registro' => true,
        ]);
        Http::fake(['https://api.decolecta.com/*' => Http::response([
            'first_name' => 'NOMBRE SUGERIDO',
            'first_last_name' => 'APELLIDO SUGERIDO',
            'second_last_name' => 'APELLIDO MATERNO',
            'full_name' => 'APELLIDO SUGERIDO APELLIDO MATERNO NOMBRE SUGERIDO',
            'document_number' => '12345678',
        ], 200)]);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $documentosAntes = DocumentoPersonal::count();

        $respuesta = $this->postJson(route('personal.consultar-identidad'), [
            'idPersonal' => $personal->idPersonal,
            'idTipoDocumento' => $this->tipo('DNI'),
            'numeroDocumento' => '12345678',
        ])->assertOk()
            ->assertJsonPath('estado', 'sugerencia_disponible')
            ->assertJsonPath('sugerencia.nombre', 'NOMBRE SUGERIDO')
            ->assertJsonPath('sugerencia.apellido', 'APELLIDO SUGERIDO APELLIDO MATERNO');

        $this->assertStringNotContainsString('12345678', $respuesta->getContent());
        $this->assertDatabaseHas('personales', [
            'idPersonal' => $personal->idPersonal,
            'nombre' => 'NOMBRE ORIGINAL',
            'apellido' => 'APELLIDO ORIGINAL',
            'email' => 'contacto-original@example.test',
            'telefono' => '5550001',
        ]);
        $this->assertSame($documentosAntes, DocumentoPersonal::count());
        Http::assertSentCount(1);

        $this->postJson(route('personal.consultar-identidad'), [
            'idPersonal' => $personal->idPersonal,
            'idTipoDocumento' => $this->tipo('DNI'),
            'numeroDocumento' => '87654321',
        ])->assertStatus(422);
        Http::assertSentCount(1);
    }

    public function test_coordinador_no_puede_usar_identificador_de_personal_para_sincronizar_edicion(): void
    {
        config([
            'services.decolecta.dni.enabled' => true,
            'services.decolecta.dni.api_token' => self::TOKEN,
        ]);
        $this->app->forgetInstance(ConsultaIdentidadService::class);
        $institucion = Institucion::create([
            'ruc' => (string) random_int(10000000000, 99999999999),
            'nombre' => 'Institución de prueba',
        ]);
        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa de prueba ' . Str::random(5),
            'st_registro' => true,
        ]);
        $this->withAuthenticatedSession([
            'nomRol' => 'Coordinador de Area',
            'programas' => [$programa->idProgramaEstudio],
        ]);

        $this->postJson(route('personal.consultar-identidad'), [
            'idPersonal' => 999999,
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idTipoDocumento' => $this->tipo('DNI'),
            'numeroDocumento' => '12345678',
        ])->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_ce_y_pasaporte_con_decolecta_unicamente_no_hacen_llamada_al_proveedor(): void
    {
        config([
            'services.decolecta.dni.enabled' => true,
            'services.decolecta.dni.api_token' => self::TOKEN,
        ]);
        $this->app->forgetInstance(ConsultaIdentidadService::class);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        foreach ([['CE', 'CE-TEST-123'], ['PASAPORTE', 'P-TEST-123']] as [$codigo, $numero]) {
            $this->postJson(route('personal.consultar-identidad'), [
                'idTipoDocumento' => $this->tipo($codigo),
                'numeroDocumento' => $numero,
            ])->assertOk()->assertJsonPath('estado', 'consulta_no_disponible');
        }

        Http::assertNothingSent();
    }

    private function tipo(string $codigo): int
    {
        return (int) TipoDocumento::query()->where('codigo', $codigo)->value('idTipoDocumento');
    }
}

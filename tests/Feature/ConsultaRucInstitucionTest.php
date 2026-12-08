<?php

namespace Tests\Feature;

use App\Models\Institucion;
use App\Services\ConsultaIdentidadService;
use Illuminate\Cache\RateLimiter as CacheRateLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ConsultaRucInstitucionTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'token-ruc-ficticio-de-prueba';

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'database']);
        $this->app['cache']->purge('database');
        $this->app['cache']->setDefaultDriver('database');
        $this->app->forgetInstance('cache.store');
        $this->app->forgetInstance(CacheRateLimiter::class);
        Cache::store('database')->flush();
        Http::preventStrayRequests();
        config([
            'services.decolecta.dni.enabled' => false,
            'services.decolecta.dni.api_token' => self::TOKEN,
            'services.decolecta.ruc.enabled' => true,
            'services.decolecta.ruc.api_token' => self::TOKEN,
            'services.decolecta.ruc.production_enabled' => false,
            'services.decolecta.limite_mensual_interno' => 100,
            'services.decolecta.cache_segundos' => 3600,
        ]);
        $this->app->forgetInstance(ConsultaIdentidadService::class);
    }

    public function test_administrador_consulta_ruc_sin_persistir_y_cachea_solo_datos_exitosos(): void
    {
        Http::fakeSequence('https://api.decolecta.com/*')
            ->push($this->respuesta(), 200)
            ->push($this->respuesta('NOMBRE ACTUALIZADO'), 200);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $institucionesAntes = Institucion::count();

        $primera = $this->postJson(route('institucion.consultar-ruc'), ['ruc' => '20601030013'])
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('estado', 'encontrado')
            ->assertJsonPath('datos.nombre', 'ORGANIZACIÓN DE PRUEBA S.A.C.')
            ->assertJsonPath('datos.estado', 'ACTIVO')
            ->assertJsonPath('datos.condicion', 'HABIDO')
            ->assertJsonPath('datos.tipo', 'SOCIEDAD ANONIMA CERRADA')
            ->assertJsonPath('datos.actividadEconomica', 'ACTIVIDAD DE PRUEBA')
            ->assertJsonPath('datos.viaTipo', 'AV.')
            ->assertJsonPath('datos.numero', '123')
            ->assertJsonPath('datos.esAgenteRetencion', false)
            ->assertJsonPath('datos.localesAnexos.0.local', 'anexo de prueba')
            ->assertJsonPath('consumo.consultas_proveedor', 1);

        $segunda = $this->postJson(route('institucion.consultar-ruc'), ['ruc' => '20601030013'])
            ->assertOk()
            ->assertJsonPath('datos.nombre', 'ORGANIZACIÓN DE PRUEBA S.A.C.')
            ->assertJsonPath('consumo.consultas_proveedor', 1);

        $segunda->assertJsonPath('datos.actividadEconomica', 'ACTIVIDAD DE PRUEBA')
            ->assertJsonPath('datos.localesAnexos.0.local', 'anexo de prueba');

        $tercera = $this->postJson(route('institucion.consultar-ruc'), [
            'ruc' => '20601030013', 'forzar_actualizacion' => 1,
        ])->assertOk()->assertJsonPath('datos.nombre', 'NOMBRE ACTUALIZADO')
            ->assertJsonPath('consumo.consultas_proveedor', 2);

        foreach ([$primera, $segunda, $tercera] as $respuesta) {
            $this->assertStringNotContainsString('20601030013', $respuesta->getContent());
            $this->assertStringNotContainsString(self::TOKEN, $respuesta->getContent());
        }
        $this->assertSame($institucionesAntes, Institucion::count());
        $this->assertDatabaseCount('consultas_documento_intentos', 3);
        $this->assertDatabaseCount('consumo_consultas_documento', 1);
        $this->assertSame(2, (int) DB::table('consumo_consultas_documento')->value('intentos_externos'));
        $this->assertNotContains('numero_documento', Schema::getColumnListing('consultas_documento_intentos'));
        $this->assertNotContains('nombre', Schema::getColumnListing('consultas_documento_intentos'));
        $clavesCache = DB::table('cache')->pluck('key')->implode('|');
        $valoresCache = DB::table('cache')->pluck('value')->implode('|');
        $this->assertStringNotContainsString('20601030013', $clavesCache);
        $this->assertStringNotContainsString('ORGANIZACIÓN DE PRUEBA', $valoresCache);
        $this->assertStringNotContainsString($this->respuesta()['razon_social'], $valoresCache);
        Http::assertSentCount(2);
        Http::assertSent(fn (HttpRequest $request) => $request->hasHeader('Authorization', 'Bearer '.self::TOKEN));
    }

    public function test_formato_invalido_no_consulta_al_proveedor(): void
    {
        Http::fake();
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $this->postJson(route('institucion.consultar-ruc'), ['ruc' => '2060103001'])
            ->assertUnprocessable()
            ->assertJsonPath('estado', 'documento_invalido');

        Http::assertNothingSent();
        $this->assertDatabaseCount('consultas_documento_intentos', 0);
    }

    public function test_ruc_duplicado_se_detecta_localmente_y_no_consulta_al_proveedor(): void
    {
        Http::fake();
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $institucion = Institucion::create([
            'ruc' => '20999999999',
            'nombre' => 'Institución sintética para prueba de duplicado',
            'pcTerminalCrea' => '127.0.0.1',
            'st_registro' => true,
        ]);

        $respuesta = $this->postJson(route('institucion.comprobar-ruc'), [
            'ruc' => '20999999999',
        ])->assertOk()
            ->assertJsonPath('estado', 'registro_existente')
            ->assertJsonPath('registro.idInstitucion', $institucion->idInstitucion)
            ->assertJsonPath('registro.nombre', 'Institución sintética para prueba de duplicado');

        $this->assertStringNotContainsString('20999999999', $respuesta->getContent());

        $this->postJson(route('institucion.consultar-ruc'), [
            'ruc' => '20999999999',
        ])->assertOk()->assertJsonPath('estado', 'registro_existente');

        Http::assertNothingSent();
        $this->assertDatabaseCount('consultas_documento_intentos', 0);
        $this->assertSame(0, (int) DB::table('consumo_consultas_documento')->value('intentos_externos'));
    }

    public function test_edicion_de_institucion_excluye_su_propio_ruc_de_la_comprobacion_local(): void
    {
        Http::fake(['https://api.decolecta.com/*' => Http::response($this->respuesta(), 200)]);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $institucion = Institucion::create([
            'ruc' => '20601030013',
            'nombre' => 'Institución sintética para edición',
            'pcTerminalCrea' => '127.0.0.1',
            'st_registro' => true,
        ]);

        $this->postJson(route('institucion.comprobar-ruc'), [
            'ruc' => '20601030013',
            'idInstitucion' => $institucion->idInstitucion,
        ])->assertOk()->assertJsonPath('estado', 'no_registrado');

        $this->postJson(route('institucion.consultar-ruc'), [
            'ruc' => '20601030013',
            'idInstitucion' => $institucion->idInstitucion,
            'forzar_actualizacion' => 1,
        ])->assertOk()->assertJsonPath('estado', 'encontrado');

        Http::assertSentCount(1);
        $this->assertDatabaseCount('consultas_documento_intentos', 1);
    }

    public function test_consulta_ruc_permita_crear_actualizar_y_recuperar_la_institucion_aceptada(): void
    {
        Http::fakeSequence('https://api.decolecta.com/*')
            ->push($this->respuesta('ORGANIZACION NUEVA S.A.C.', 'DIRECCION NUEVA 123'), 200)
            ->push($this->respuesta('ORGANIZACION ACTUALIZADA S.A.C.', 'DIRECCION ACTUALIZADA 456'), 200);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $ruc = '20601030013';

        $consultaAlta = $this->postJson(route('institucion.consultar-ruc'), ['ruc' => $ruc])
            ->assertOk()
            ->assertJsonPath('estado', 'encontrado')
            ->assertJsonPath('datos.nombre', 'ORGANIZACION NUEVA S.A.C.')
            ->assertJsonPath('datos.direccion', 'DIRECCION NUEVA 123');

        $this->assertDatabaseMissing('instituciones', ['ruc' => $ruc]);
        $this->postJson(route('institucion.agregar'), [
            'ruc' => $ruc,
            'nombre' => $consultaAlta->json('datos.nombre'),
            'direccion' => $consultaAlta->json('datos.direccion'),
            'email' => 'institucion@ejemplo.test',
        ])->assertOk();

        $institucion = Institucion::query()->where('ruc', $ruc)->firstOrFail();
        $this->assertDatabaseHas('instituciones', [
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'ORGANIZACION NUEVA S.A.C.',
            'direccion' => 'DIRECCION NUEVA 123',
        ]);
        $this->getJson(route('obtener.institucion', ['id_institucion' => $institucion->idInstitucion]))
            ->assertOk()
            ->assertJsonPath('institucion.nombre', 'ORGANIZACION NUEVA S.A.C.')
            ->assertJsonPath('institucion.direccion', 'DIRECCION NUEVA 123');

        $consultaEdicion = $this->postJson(route('institucion.consultar-ruc'), [
            'ruc' => $ruc,
            'idInstitucion' => $institucion->idInstitucion,
            'forzar_actualizacion' => 1,
        ])->assertOk()
            ->assertJsonPath('estado', 'encontrado')
            ->assertJsonPath('datos.nombre', 'ORGANIZACION ACTUALIZADA S.A.C.')
            ->assertJsonPath('datos.direccion', 'DIRECCION ACTUALIZADA 456');

        $this->assertSame('ORGANIZACION NUEVA S.A.C.', $institucion->fresh()->nombre);
        $this->postJson(route('institucion.editar'), [
            'id' => $institucion->idInstitucion,
            'ruc' => $ruc,
            'nombre' => $consultaEdicion->json('datos.nombre'),
            'direccion' => $consultaEdicion->json('datos.direccion'),
            'email' => 'institucion@ejemplo.test',
        ])->assertOk();

        $this->assertDatabaseHas('instituciones', [
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'ORGANIZACION ACTUALIZADA S.A.C.',
            'direccion' => 'DIRECCION ACTUALIZADA 456',
        ]);
        $this->getJson(route('obtener.institucion', ['id_institucion' => $institucion->idInstitucion]))
            ->assertOk()
            ->assertJsonPath('institucion.nombre', 'ORGANIZACION ACTUALIZADA S.A.C.')
            ->assertJsonPath('institucion.direccion', 'DIRECCION ACTUALIZADA 456');
    }

    public function test_institucion_se_puede_crear_y_actualizar_manualmente_con_decolecta_desactivado(): void
    {
        Http::fake();
        config(['services.decolecta.ruc.enabled' => false]);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $this->postJson(route('institucion.agregar'), [
            'ruc' => '20999999997',
            'nombre' => 'INSTITUCION MANUAL SINTETICA',
            'direccion' => 'DIRECCION INGRESADA MANUALMENTE',
        ])->assertOk();

        $institucion = Institucion::query()->where('ruc', '20999999997')->firstOrFail();
        $this->postJson(route('institucion.editar'), [
            'id' => $institucion->idInstitucion,
            'ruc' => $institucion->ruc,
            'nombre' => 'INSTITUCION MANUAL ACTUALIZADA',
            'direccion' => 'DIRECCION ACTUALIZADA MANUALMENTE',
        ])->assertOk();

        $this->assertDatabaseHas('instituciones', [
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'INSTITUCION MANUAL ACTUALIZADA',
            'direccion' => 'DIRECCION ACTUALIZADA MANUALMENTE',
        ]);
        Http::assertNothingSent();
    }

    public function test_respuestas_http_del_proveedor_se_distinguen_sin_exponer_el_cuerpo(): void
    {
        Http::fakeSequence('https://api.decolecta.com/*')
            ->push(['detalle' => 'respuesta privada'], 401)
            ->push(['detalle' => 'respuesta privada'], 403)
            ->push(['detalle' => 'respuesta privada'], 400)
            ->push(['detalle' => 'respuesta privada'], 422);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $this->postJson(route('institucion.consultar-ruc'), ['ruc' => '20601030013'])
            ->assertStatus(502)
            ->assertJsonPath('estado', 'credenciales_rechazadas')
            ->assertJsonMissing(['detalle' => 'respuesta privada']);
        $this->postJson(route('institucion.consultar-ruc'), ['ruc' => '20601030014'])
            ->assertStatus(502)
            ->assertJsonPath('estado', 'acceso_denegado')
            ->assertJsonMissing(['detalle' => 'respuesta privada']);
        $this->postJson(route('institucion.consultar-ruc'), ['ruc' => '20601030015'])
            ->assertUnprocessable()
            ->assertJsonPath('estado', 'solicitud_rechazada')
            ->assertJsonMissing(['detalle' => 'respuesta privada']);
        $this->postJson(route('institucion.consultar-ruc'), ['ruc' => '20601030016'])
            ->assertUnprocessable()
            ->assertJsonPath('estado', 'solicitud_rechazada')
            ->assertJsonMissing(['detalle' => 'respuesta privada']);
    }

    public function test_sin_sesion_o_sin_rol_administrador_no_consulta(): void
    {
        Http::fake();
        $this->postJson(route('institucion.consultar-ruc'), ['ruc' => '20601030013'])->assertUnauthorized();

        $this->withAuthenticatedSession(['nomRol' => 'Consulta']);
        $this->postJson(route('institucion.consultar-ruc'), ['ruc' => '20601030013'])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_limite_mensual_interno_reserva_atomicamente_y_no_hace_siguiente_llamada(): void
    {
        config(['services.decolecta.limite_mensual_interno' => 1]);
        $this->app->forgetInstance(ConsultaIdentidadService::class);
        Http::fake(['https://api.decolecta.com/*' => Http::response($this->respuesta(), 200)]);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $this->postJson(route('institucion.consultar-ruc'), ['ruc' => '20601030013'])->assertOk();
        $this->postJson(route('institucion.consultar-ruc'), ['ruc' => '20601030014'])
            ->assertStatus(429)
            ->assertJsonPath('estado', 'limite_alcanzado');

        Http::assertSentCount(1);
        $this->assertSame(1, (int) DB::table('consumo_consultas_documento')->value('intentos_externos'));
    }

    private function respuesta(string $nombre = 'ORGANIZACIÓN DE PRUEBA S.A.C.', string $direccion = 'DIRECCIÓN DE PRUEBA'): array
    {
        return [
            'numero_documento' => '20601030013',
            'razon_social' => $nombre,
            'direccion' => $direccion,
            'estado' => 'ACTIVO',
            'condicion' => 'HABIDO',
            'via_tipo' => 'AV.',
            'via_nombre' => 'PRUEBA',
            'zona_codigo' => 'URB.',
            'zona_tipo' => 'CENTRO',
            'numero' => '123',
            'interior' => '4',
            'lote' => '5',
            'dpto' => '2',
            'manzana' => 'A',
            'kilometro' => '1',
            'departamento' => 'CUSCO',
            'provincia' => 'CUSCO',
            'distrito' => 'WANCHAQ',
            'tipo' => 'SOCIEDAD ANONIMA CERRADA',
            'actividad_economica' => 'ACTIVIDAD DE PRUEBA',
            'numero_trabajadores' => '45',
            'tipo_facturacion' => 'MANUAL/COMPUTARIZADO',
            'tipo_contabilidad' => 'MANUAL/COMPUTARIZADO',
            'comercio_exterior' => 'SIN ACTIVIDAD',
            'es_agente_retencion' => false,
            'es_buen_contribuyente' => true,
            'locales_anexos' => [['local' => 'anexo de prueba']],
        ];
    }
}

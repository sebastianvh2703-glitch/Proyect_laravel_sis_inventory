<?php

namespace Tests\Feature;

use App\Models\Institucion;
use App\Models\Programa_Estudio;
use App\Services\ConsultaIdentidadService;
use App\Services\ResultadoConsultaIdentidad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ConsultaIdentidadLocalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.decolecta.dni.enabled' => false,
            'services.decolecta.ruc.enabled' => false,
            'services.decolecta.dni.api_token' => '',
            'services.decolecta.ruc.api_token' => '',
        ]);
        Http::preventStrayRequests();
    }

    public function test_la_simulacion_esta_deshabilitada_por_defecto_y_no_hay_boton_enganyoso(): void
    {
        config(['services.identidad_simulada.habilitada' => false]);
        $this->app->forgetInstance(ConsultaIdentidadService::class);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $this->get(route('personal.index'))
            ->assertOk()
            ->assertDontSee('btnConsultarIdentidad')
            ->assertSee('id="numeroDocumentoPersonal"', false);

        $servicio = app(ConsultaIdentidadService::class);
        foreach (['DNI', 'CE', 'PASAPORTE'] as $codigo) {
            $this->assertFalse($servicio->estaHabilitadoPara($codigo));
        }
        Http::assertNothingSent();
    }

    public function test_simulacion_habilitada_en_testing_muestra_aviso_y_sugerencias_no_oficiales(): void
    {
        config(['services.identidad_simulada.habilitada' => true]);
        $this->app->forgetInstance(ConsultaIdentidadService::class);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $this->get(route('personal.index'))
            ->assertOk()
            ->assertSee('btnConsultarIdentidad', false)
            ->assertSee('Simulación local: las sugerencias son ficticias y no verifican identidades.')
            ->assertSee('Aplicar sugerencia');

        $servicio = app(ConsultaIdentidadService::class);
        foreach (['DNI', 'CE', 'PASAPORTE'] as $codigo) {
            $this->assertTrue($servicio->estaHabilitadoPara($codigo));
        }

        $escenarios = [
            'CE-DEMO-FOUND' => ResultadoConsultaIdentidad::ENCONTRADO,
            'CE-DEMO-NOTFOUND' => ResultadoConsultaIdentidad::NO_ENCONTRADO,
            'CE-DEMO-INCOMPLETE' => ResultadoConsultaIdentidad::RESPUESTA_INCOMPLETA,
            'CE-DEMO-UNAVAILABLE' => ResultadoConsultaIdentidad::INDISPONIBLE,
        ];
        foreach ($escenarios as $documentoFicticio => $estadoEsperado) {
            $this->assertSame($estadoEsperado, $servicio->consultar($this->tipo('CE'), $documentoFicticio)->estado);
        }
        Http::assertNothingSent();
    }

    public function test_coordinador_sin_programas_operativos_no_recibe_una_accion_de_consulta(): void
    {
        config(['services.identidad_simulada.habilitada' => true]);
        $this->app->forgetInstance(ConsultaIdentidadService::class);
        $this->withAuthenticatedSession(['nomRol' => 'Coordinador de Area']);

        $this->get(route('personal.index'))
            ->assertOk()
            ->assertDontSee('btnConsultarIdentidad');
        Http::assertNothingSent();
    }

    public function test_contexto_de_programa_inactivo_no_se_ofrece_al_coordinador(): void
    {
        config(['services.identidad_simulada.habilitada' => true]);
        $this->app->forgetInstance(ConsultaIdentidadService::class);
        $programaInactivo = $this->crearPrograma('Programa inactivo');
        $programaInactivo->update(['st_registro' => false]);
        $this->withAuthenticatedSession([
            'nomRol' => 'Coordinador de Area',
            'programas' => [$programaInactivo->idProgramaEstudio],
        ]);

        $this->get(route('personal.index'))
            ->assertOk()
            ->assertDontSee('btnConsultarIdentidad')
            ->assertDontSee('Programa inactivo');
        Http::assertNothingSent();
    }

    public function test_configuracion_activa_no_registra_el_simulador_en_production(): void
    {
        $entornoAnterior = $this->app->environment();
        try {
            config(['services.identidad_simulada.habilitada' => true]);
            $this->app->detectEnvironment(static fn () => 'production');
            $this->app->forgetInstance(ConsultaIdentidadService::class);

            $servicio = app(ConsultaIdentidadService::class);
            foreach (['DNI', 'CE', 'PASAPORTE'] as $codigo) {
                $this->assertFalse($servicio->estaHabilitadoPara($codigo));
            }
            $this->expectException(\LogicException::class);
            new \App\Services\ProveedorIdentidadSimuladoLocal();
        } finally {
            $this->app->detectEnvironment(static fn () => $entornoAnterior);
            $this->app->forgetInstance(ConsultaIdentidadService::class);
        }
        Http::assertNothingSent();
    }

    public function test_simulacion_puede_habilitarse_en_entorno_local_con_configuracion_explicita(): void
    {
        $entornoAnterior = $this->app->environment();
        try {
            $this->app->detectEnvironment(static fn () => 'local');
            config(['services.identidad_simulada.habilitada' => true]);
            $this->app->forgetInstance(ConsultaIdentidadService::class);

            $servicio = app(ConsultaIdentidadService::class);
            foreach (['DNI', 'CE', 'PASAPORTE'] as $codigo) {
                $this->assertTrue($servicio->estaHabilitadoPara($codigo));
            }
        } finally {
            $this->app->detectEnvironment(static fn () => $entornoAnterior);
            $this->app->forgetInstance(ConsultaIdentidadService::class);
        }
        Http::assertNothingSent();
    }

    public function test_coordinador_no_recibe_consulta_identidad_ni_selector_de_contexto_aunque_la_simulacion_este_habilitada(): void
    {
        config(['services.identidad_simulada.habilitada' => true]);
        $this->app->forgetInstance(ConsultaIdentidadService::class);
        $permitidoA = $this->crearPrograma('Programa autorizado A');
        $permitidoB = $this->crearPrograma('Programa autorizado B');
        $ajeno = $this->crearPrograma('Programa fuera de alcance');
        $this->withAuthenticatedSession([
            'nomRol' => 'Coordinador de Area',
            'programas' => [$permitidoA->idProgramaEstudio, $permitidoB->idProgramaEstudio],
        ]);

        $respuesta = $this->get(route('personal.index'))
            ->assertOk()
            ->assertDontSee('Programa para el contexto de consulta')
            ->assertDontSee('btnConsultarIdentidad')
            ->assertDontSee('Programa autorizado A')
            ->assertDontSee('Programa autorizado B')
            ->assertDontSee('Programa fuera de alcance');

        $this->assertStringContainsString('window.esCoordinadorPersonal = true', $respuesta->getContent());
        $this->assertStringContainsString('window.consultaIdentidadDisponible = false', $respuesta->getContent());
        $this->assertStringContainsString('window.programasConsultaIdentidad = []', $respuesta->getContent());
        Http::assertNothingSent();
    }

    private function tipo(string $codigo): int
    {
        return (int) \App\Models\TipoDocumento::query()->where('codigo', $codigo)->value('idTipoDocumento');
    }

    private function crearPrograma(string $nombre): Programa_Estudio
    {
        $institucion = Institucion::create([
            'ruc' => (string) random_int(10000000000, 99999999999),
            'nombre' => 'Institución de prueba ' . $nombre,
        ]);

        return Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => $nombre,
            'st_registro' => true,
        ]);
    }
}

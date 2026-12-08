<?php

namespace Tests\Feature;

use App\Services\ConsultaIdentidadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ConfigurarDecolectaCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_estado_informa_configuracion_sin_revelar_la_api_key(): void
    {
        $secretoFicticio = 'clave-ficticia-para-prueba-no-real';
        config([
            'services.decolecta.dni.api_token' => $secretoFicticio,
            'services.decolecta.dni.enabled' => false,
            'services.decolecta.ruc.api_token' => $secretoFicticio,
            'services.decolecta.ruc.enabled' => false,
        ]);
        $this->app->forgetInstance(ConsultaIdentidadService::class);

        $this->assertSame(0, Artisan::call('decolecta:configurar', ['--estado' => true]));

        $salida = Artisan::output();
        $this->assertStringContainsString('API Key: configurada (valor oculto)', $salida);
        $this->assertStringNotContainsString($secretoFicticio, $salida);
        $this->assertStringContainsString('El contador interno no equivale', $salida);
    }
}

<?php

namespace Tests\Unit;

use App\Services\ProveedorIdentidadDecolectaDni;
use App\Services\ResultadoConsultaIdentidad;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ProveedorIdentidadDecolectaDniTest extends TestCase
{
    private const TOKEN = 'token-de-prueba-no-utilizable';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_respuesta_completa_conserva_ambos_apellidos_y_solo_envia_token_en_bearer(): void
    {
        Http::fake(['https://api.decolecta.com/*' => Http::response([
            'first_name' => 'NOMBRE FICTICIO',
            'first_last_name' => 'APELLIDO UNO',
            'second_last_name' => 'APELLIDO DOS',
            'full_name' => 'APELLIDO UNO APELLIDO DOS NOMBRE FICTICIO',
            'document_number' => '12345678',
            'extra_private' => 'no debe propagarse',
        ], 200)]);

        $resultado = $this->proveedor()->consultar('12345678');

        $this->assertSame(ResultadoConsultaIdentidad::ENCONTRADO, $resultado->estado);
        $this->assertSame('NOMBRE FICTICIO', $resultado->nombreSugerido);
        $this->assertSame('APELLIDO UNO APELLIDO DOS', $resultado->apellidoSugerido);
        $this->assertSame(['estado' => 'encontrado', 'nombre' => 'NOMBRE FICTICIO', 'apellido' => 'APELLIDO UNO APELLIDO DOS'], $resultado->comoArray());
        Http::assertSent(function (HttpRequest $request): bool {
            $headers = $request->headers();
            $authorization = $headers['Authorization'] ?? [];
            unset($headers['Authorization']);

            return $request->method() === 'GET'
                && $request->url() === 'https://api.decolecta.com/v1/reniec/dni?numero=12345678'
                && $request->hasHeader('Accept', 'application/json')
                && $request->hasHeader('Content-Type', 'application/json')
                && $authorization === ['Bearer ' . self::TOKEN]
                && !str_contains($request->url(), self::TOKEN)
                && !str_contains(json_encode($headers), self::TOKEN)
                && $request->body() === '';
        });
        Http::assertSentCount(1);
    }

    public function test_acepta_segundo_apellido_vacio_y_exige_el_documento_consultado(): void
    {
        Http::fake(['https://api.decolecta.com/*' => Http::response([
            'first_name' => 'NOMBRE FICTICIO',
            'first_last_name' => 'APELLIDO UNO',
            'second_last_name' => '',
            'full_name' => 'APELLIDO UNO NOMBRE FICTICIO',
            'document_number' => '12345678',
        ], 200)]);

        $resultado = $this->proveedor()->consultar('12345678');

        $this->assertSame(ResultadoConsultaIdentidad::ENCONTRADO, $resultado->estado);
        $this->assertSame('APELLIDO UNO', $resultado->apellidoSugerido);
    }

    public function test_mapea_json_invalido_campos_ausentes_y_documento_distinto_como_incompletos(): void
    {
        $casos = [
            ['not-json', 200],
            [['first_name' => 'NOMBRE'], 200],
            [[
                'first_name' => 'NOMBRE',
                'first_last_name' => 'APELLIDO',
                'second_last_name' => 'APELLIDO DOS',
                'full_name' => 'APELLIDO APELLIDO DOS NOMBRE',
            ], 200],
            [[
                'first_name' => 'NOMBRE',
                'first_last_name' => 'APELLIDO',
                'second_last_name' => 'APELLIDO DOS',
                'full_name' => 'APELLIDO APELLIDO DOS NOMBRE',
                'document_number' => '87654321',
            ], 200],
            [[
                'first_name' => 'NOMBRE',
                'first_last_name' => 'APELLIDO',
                'full_name' => 'APELLIDO NOMBRE',
                'document_number' => '12345678',
            ], 200],
        ];

        foreach ($casos as [$body, $status]) {
            Http::fake(['https://api.decolecta.com/*' => Http::response($body, $status)]);
            $resultado = $this->proveedor()->consultar('12345678');
            $this->assertSame(ResultadoConsultaIdentidad::RESPUESTA_INCOMPLETA, $resultado->estado);
        }
    }

    public function test_rechaza_respuestas_vacias_o_mayores_al_limite_sin_procesar_json_excesivo(): void
    {
        Http::fake(fn () => Http::response('', 200));
        $this->assertSame(
            ResultadoConsultaIdentidad::RESPUESTA_INCOMPLETA,
            $this->proveedor()->consultar('12345678')->estado
        );

        Http::fake(fn () => Http::response(str_repeat('x', 65537), 200));
        $resultado = $this->proveedor()->consultar('12345678');

        $this->assertSame(ResultadoConsultaIdentidad::RESPUESTA_INCOMPLETA, $resultado->estado);
        $this->assertSame('respuesta_incompleta', $resultado->comoArray()['estado']);
        $this->assertNull($resultado->comoArray()['nombre']);
        $this->assertNull($resultado->comoArray()['apellido']);
    }

    public function test_mapea_estados_http_sin_propagar_el_cuerpo_remoto(): void
    {
        $casos = [
            404 => ResultadoConsultaIdentidad::NO_ENCONTRADO,
            401 => ResultadoConsultaIdentidad::CREDENCIALES_RECHAZADAS,
            403 => ResultadoConsultaIdentidad::ACCESO_DENEGADO,
            400 => ResultadoConsultaIdentidad::SOLICITUD_RECHAZADA,
            422 => ResultadoConsultaIdentidad::SOLICITUD_RECHAZADA,
            429 => ResultadoConsultaIdentidad::INDISPONIBLE,
            500 => ResultadoConsultaIdentidad::INDISPONIBLE,
        ];
        $secuencia = Http::fakeSequence('https://api.decolecta.com/*');
        foreach (array_keys($casos) as $status) {
            $secuencia->push(['private_remote_detail' => 'no exponer'], $status);
        }

        foreach ($casos as $estadoEsperado) {
            $resultado = $this->proveedor()->consultar('12345678');
            $this->assertSame($estadoEsperado, $resultado->estado);
            $this->assertStringNotContainsString('private_remote_detail', json_encode($resultado->comoArray()));
        }
        Http::assertSentCount(count($casos));
    }

    public function test_timeout_y_fallo_de_conexion_no_se_reintentan_ni_registran_datos(): void
    {
        Log::spy();
        foreach (['timeout', 'connection'] as $motivo) {
            $llamadas = 0;
            Http::fake(function () use (&$llamadas, $motivo) {
                $llamadas++;
                throw new ConnectionException('fallo simulado con detalle privado: ' . $motivo);
            });

            $resultado = $this->proveedor()->consultar('12345678');
            $this->assertSame(ResultadoConsultaIdentidad::INDISPONIBLE, $resultado->estado);
            $this->assertSame(1, $llamadas);
            $this->assertStringNotContainsString('12345678', json_encode($resultado->comoArray()));
        }
        Log::shouldNotHaveReceived('error');
        Log::shouldNotHaveReceived('warning');
    }

    public function test_dni_invalido_o_token_ausente_no_realiza_peticion(): void
    {
        $proveedor = $this->proveedor();
        $this->assertSame(ResultadoConsultaIdentidad::NO_COMPATIBLE, $proveedor->consultar('1234567')->estado);
        $this->assertSame(ResultadoConsultaIdentidad::NO_HABILITADO, $this->proveedor('')->consultar('12345678')->estado);
        Http::assertNothingSent();
    }

    public function test_solicitudes_repetidas_no_se_almacenan_en_cache(): void
    {
        Http::fake(fn () => Http::response([
            'first_name' => 'NOMBRE FICTICIO',
            'first_last_name' => 'APELLIDO FICTICIO',
        ], 200));
        $proveedor = $this->proveedor();

        $proveedor->consultar('12345678');
        $proveedor->consultar('12345678');

        Http::assertSentCount(2);
    }

    public function test_opciones_efectivas_de_transporte_son_las_aprobadas(): void
    {
        $metodo = new \ReflectionMethod(ProveedorIdentidadDecolectaDni::class, 'opcionesTransporte');
        $metodo->setAccessible(true);

        $this->assertSame([
            'connect_timeout' => 3,
            'timeout' => 8,
            'allow_redirects' => false,
            'verify' => true,
            'stream' => true,
        ], $metodo->invoke($this->proveedor()));
    }

    private function proveedor(string $token = self::TOKEN): ProveedorIdentidadDecolectaDni
    {
        return new ProveedorIdentidadDecolectaDni($token);
    }
}

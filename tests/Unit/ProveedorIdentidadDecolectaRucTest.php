<?php

namespace Tests\Unit;

use App\Services\ProveedorIdentidadDecolectaRuc;
use App\Services\ResultadoConsultaIdentidad;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProveedorIdentidadDecolectaRucTest extends TestCase
{
    private const TOKEN = 'token-ruc-ficticio-de-prueba';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_normaliza_respuesta_ruc_avanzada_y_envia_token_solo_como_bearer(): void
    {
        Http::fake(['https://api.decolecta.com/*' => Http::response([
            'numero_documento' => '20601030013',
            'razon_social' => 'ORGANIZACIÓN DE PRUEBA S.A.C.',
            'direccion' => 'AV. FICTICIA 123',
            'estado' => 'ACTIVO',
            'condicion' => 'HABIDO',
            'ubigeo' => '080101',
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
            'dato_privado' => 'no debe propagarse',
        ], 200)]);

        $resultado = $this->proveedor()->consultar('20601030013');

        $this->assertSame(ResultadoConsultaIdentidad::ENCONTRADO, $resultado->estado);
        $this->assertSame([
            'ruc' => '20601030013',
            'nombre' => 'ORGANIZACIÓN DE PRUEBA S.A.C.',
            'direccion' => 'AV. FICTICIA 123',
            'estado' => 'ACTIVO',
            'condicion' => 'HABIDO',
            'ubigeo' => '080101',
            'viaTipo' => 'AV.',
            'viaNombre' => 'PRUEBA',
            'zonaCodigo' => 'URB.',
            'zonaTipo' => 'CENTRO',
            'numero' => '123',
            'interior' => '4',
            'lote' => '5',
            'departamento' => 'CUSCO',
            'provincia' => 'CUSCO',
            'distrito' => 'WANCHAQ',
            'dpto' => '2',
            'manzana' => 'A',
            'kilometro' => '1',
            'tipo' => 'SOCIEDAD ANONIMA CERRADA',
            'actividadEconomica' => 'ACTIVIDAD DE PRUEBA',
            'numeroTrabajadores' => '45',
            'tipoFacturacion' => 'MANUAL/COMPUTARIZADO',
            'tipoContabilidad' => 'MANUAL/COMPUTARIZADO',
            'comercioExterior' => 'SIN ACTIVIDAD',
            'esAgenteRetencion' => false,
            'esBuenContribuyente' => true,
            'localesAnexos' => [['local' => 'anexo de prueba']],
        ], $resultado->datosNormalizados);
        Http::assertSent(function (HttpRequest $request): bool {
            $authorization = $request->headers()['Authorization'] ?? [];

            return $request->method() === 'GET'
                && $request->url() === 'https://api.decolecta.com/v1/sunat/ruc/full?numero=20601030013'
                && $request->hasHeader('Accept', 'application/json')
                && $request->hasHeader('Content-Type', 'application/json')
                && $authorization === ['Bearer '.self::TOKEN]
                && !str_contains($request->url(), self::TOKEN);
        });
        Http::assertSentCount(1);
    }

    public function test_respuesta_invalida_o_de_otro_ruc_no_se_acepta(): void
    {
        Http::fakeSequence('https://api.decolecta.com/*')
            ->push(['numero_documento' => '99999999999', 'razon_social' => 'OTRA'], 200)
            ->push(['numero_documento' => '20601030013'], 200);

        $this->assertSame(ResultadoConsultaIdentidad::RESPUESTA_INCOMPLETA, $this->proveedor()->consultar('20601030013')->estado);
        $this->assertSame(ResultadoConsultaIdentidad::RESPUESTA_INCOMPLETA, $this->proveedor()->consultar('20601030013')->estado);
    }

    public function test_rechaza_tipos_avanzados_invalidos_y_anexos_no_listados(): void
    {
        Http::fakeSequence('https://api.decolecta.com/*')
            ->push($this->respuestaAvanzada(['es_agente_retencion' => 'false']), 200)
            ->push($this->respuestaAvanzada(['locales_anexos' => ['entrada' => 'no es una lista']]), 200);

        $this->assertSame(ResultadoConsultaIdentidad::RESPUESTA_INCOMPLETA, $this->proveedor()->consultar('20601030013')->estado);
        $this->assertSame(ResultadoConsultaIdentidad::RESPUESTA_INCOMPLETA, $this->proveedor()->consultar('20601030013')->estado);
    }

    public function test_mapea_no_encontrado_credenciales_y_fallas_sin_exponer_respuestas(): void
    {
        $secuencia = Http::fakeSequence('https://api.decolecta.com/*');
        $secuencia->push(['detalle' => 'privado'], 404)
            ->push(['detalle' => 'privado'], 401)
            ->push(['detalle' => 'privado'], 403)
            ->push(['detalle' => 'privado'], 400)
            ->push(['detalle' => 'privado'], 422)
            ->push(['detalle' => 'privado'], 429)
            ->push(['detalle' => 'privado'], 503);

        foreach ([
            ResultadoConsultaIdentidad::NO_ENCONTRADO,
            ResultadoConsultaIdentidad::CREDENCIALES_RECHAZADAS,
            ResultadoConsultaIdentidad::ACCESO_DENEGADO,
            ResultadoConsultaIdentidad::SOLICITUD_RECHAZADA,
            ResultadoConsultaIdentidad::SOLICITUD_RECHAZADA,
            ResultadoConsultaIdentidad::INDISPONIBLE,
            ResultadoConsultaIdentidad::INDISPONIBLE,
        ] as $esperado) {
            $resultado = $this->proveedor()->consultar('20601030013');
            $this->assertSame($esperado, $resultado->estado);
            $this->assertStringNotContainsString('privado', json_encode($resultado->datosNormalizados));
        }
    }

    public function test_ruc_invalido_o_token_ausente_no_consulta(): void
    {
        $this->assertSame(ResultadoConsultaIdentidad::NO_COMPATIBLE, $this->proveedor()->consultar('2060103001')->estado);
        $this->assertSame(ResultadoConsultaIdentidad::NO_HABILITADO, $this->proveedor('')->consultar('20601030013')->estado);
        Http::assertNothingSent();
    }

    private function proveedor(string $token = self::TOKEN): ProveedorIdentidadDecolectaRuc
    {
        return new ProveedorIdentidadDecolectaRuc($token);
    }

    private function respuestaAvanzada(array $sobrescribir = []): array
    {
        return array_replace([
            'numero_documento' => '20601030013',
            'razon_social' => 'ORGANIZACION DE PRUEBA S.A.C.',
            'direccion' => 'AV. FICTICIA 123',
            'estado' => 'ACTIVO',
            'condicion' => 'HABIDO',
            'es_agente_retencion' => false,
            'es_buen_contribuyente' => false,
            'locales_anexos' => null,
        ], $sobrescribir);
    }
}

<?php

namespace Tests\Feature;

use App\Exceptions\ErrorTecnicoProveedorIdentidad;
use App\Exceptions\TiempoEsperaProveedorIdentidad;
use App\Models\DocumentoPersonal;
use App\Models\Personal;
use App\Models\TipoDocumento;
use App\Services\ConsultaIdentidadService;
use App\Services\ResultadoConsultaIdentidad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\Fakes\ProveedorIdentidadFalso;
use Tests\TestCase;

class ConsultaIdentidadServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Http::preventStrayRequests();
    }

    public function test_selecciona_el_proveedor_correspondiente_a_cada_tipo_documental(): void
    {
        $dni = $this->proveedor(['DNI'], ResultadoConsultaIdentidad::encontrado('Ana', 'Pérez'));
        $ce = $this->proveedor(['CE'], ResultadoConsultaIdentidad::noEncontrado());
        $pasaporte = $this->proveedor(['PASAPORTE'], ResultadoConsultaIdentidad::noEncontrado());
        $servicio = new ConsultaIdentidadService(
            ['DNI' => $dni, 'CE' => $ce, 'PASAPORTE' => $pasaporte],
            ['DNI' => true, 'CE' => true, 'PASAPORTE' => true]
        );

        $servicio->consultar($this->tipo('DNI'), '12345678');
        $servicio->consultar($this->tipo('CE'), ' ce-1234 ');
        $servicio->consultar($this->tipo('PASAPORTE'), 'p-123456');

        $this->assertSame(['12345678'], $dni->documentosConsultados);
        $this->assertSame(['CE-1234'], $ce->documentosConsultados);
        $this->assertSame(['P-123456'], $pasaporte->documentosConsultados);
        Http::assertNothingSent();
    }

    public function test_proveedor_no_registrado_o_deshabilitado_no_se_consulta(): void
    {
        $proveedor = $this->proveedor(['DNI'], ResultadoConsultaIdentidad::noEncontrado());

        $sinProveedor = new ConsultaIdentidadService();
        $deshabilitado = new ConsultaIdentidadService(['DNI' => $proveedor], ['DNI' => false]);

        $this->assertSame(ResultadoConsultaIdentidad::NO_HABILITADO, $sinProveedor->consultar($this->tipo('DNI'), '12345678')->estado);
        $this->assertSame(ResultadoConsultaIdentidad::NO_HABILITADO, $deshabilitado->consultar($this->tipo('DNI'), '12345678')->estado);
        $this->assertSame([], $proveedor->documentosConsultados);
    }

    public function test_tipo_no_compatible_con_el_proveedor_se_rechaza(): void
    {
        $proveedor = $this->proveedor(['DNI'], ResultadoConsultaIdentidad::noEncontrado());
        $servicio = new ConsultaIdentidadService(['CE' => $proveedor], ['CE' => true]);

        $resultado = $servicio->consultar($this->tipo('CE'), 'CE-1234');

        $this->assertSame(ResultadoConsultaIdentidad::NO_COMPATIBLE, $resultado->estado);
        $this->assertSame([], $proveedor->documentosConsultados);
    }

    public function test_normaliza_y_devuelve_solo_nombres_y_apellidos_sugeridos(): void
    {
        $proveedor = $this->proveedor(['DNI'], ResultadoConsultaIdentidad::encontrado('  Ana María ', ' Pérez López '));
        $servicio = new ConsultaIdentidadService(['DNI' => $proveedor], ['DNI' => true]);

        $resultado = $servicio->consultar($this->tipo('DNI'), '12345678');

        $this->assertSame([
            'estado' => 'encontrado',
            'nombre' => 'Ana María',
            'apellido' => 'Pérez López',
        ], $resultado->comoArray());
        $this->assertArrayNotHasKey('numeroDocumento', $resultado->comoArray());
        $this->assertArrayNotHasKey('credenciales', $resultado->comoArray());
        $this->assertArrayNotHasKey('respuestaOriginal', $resultado->comoArray());
    }

    public function test_no_encontrado_se_distingue_de_una_falla_tecnica(): void
    {
        $proveedor = $this->proveedor(['DNI'], ResultadoConsultaIdentidad::noEncontrado());
        $servicio = new ConsultaIdentidadService(['DNI' => $proveedor], ['DNI' => true]);

        $resultado = $servicio->consultar($this->tipo('DNI'), '12345678');

        $this->assertSame(ResultadoConsultaIdentidad::NO_ENCONTRADO, $resultado->estado);
        $this->assertNull($resultado->nombreSugerido);
        $this->assertNull($resultado->apellidoSugerido);
    }

    public function test_respuesta_incompleta_solo_conserva_campos_validos(): void
    {
        $proveedor = $this->proveedor(['DNI'], ResultadoConsultaIdentidad::encontrado('Ana', str_repeat('x', 61)));
        $servicio = new ConsultaIdentidadService(['DNI' => $proveedor], ['DNI' => true]);

        $resultado = $servicio->consultar($this->tipo('DNI'), '12345678');

        $this->assertSame(ResultadoConsultaIdentidad::RESPUESTA_INCOMPLETA, $resultado->estado);
        $this->assertSame('Ana', $resultado->nombreSugerido);
        $this->assertNull($resultado->apellidoSugerido);
    }

    public function test_excepciones_tecnicas_y_timeout_se_normalizan_como_indisponibles(): void
    {
        foreach ([new ErrorTecnicoProveedorIdentidad('detalle sensible'), new TiempoEsperaProveedorIdentidad('timeout')] as $error) {
            $proveedor = $this->proveedor(['DNI'], static function () use ($error) {
                throw $error;
            });
            $servicio = new ConsultaIdentidadService(['DNI' => $proveedor], ['DNI' => true]);

            $resultado = $servicio->consultar($this->tipo('DNI'), '12345678');

            $this->assertSame(ResultadoConsultaIdentidad::INDISPONIBLE, $resultado->estado);
            $this->assertCount(1, $proveedor->documentosConsultados);
            $this->assertStringNotContainsString('detalle sensible', json_encode($resultado->comoArray()));
        }
    }

    public function test_no_oculta_excepciones_de_programacion_del_proveedor(): void
    {
        $proveedor = $this->proveedor(['DNI'], static function () {
            throw new LogicException('error de implementación');
        });
        $servicio = new ConsultaIdentidadService(['DNI' => $proveedor], ['DNI' => true]);

        $this->expectException(LogicException::class);
        $servicio->consultar($this->tipo('DNI'), '12345678');
    }

    public function test_reutiliza_validaciones_documentales_y_no_consulta_si_falla(): void
    {
        $proveedor = $this->proveedor(['DNI'], ResultadoConsultaIdentidad::noEncontrado());
        $servicio = new ConsultaIdentidadService(['DNI' => $proveedor], ['DNI' => true]);

        try {
            $servicio->consultar($this->tipo('DNI'), '1234');
            $this->fail('El DNI inválido debía ser rechazado.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('numeroDocumento', $exception->errors());
        }

        $this->assertSame([], $proveedor->documentosConsultados);
    }

    public function test_personal_sin_documento_no_es_consultable(): void
    {
        $proveedor = $this->proveedor(['DNI'], ResultadoConsultaIdentidad::noEncontrado());
        $servicio = new ConsultaIdentidadService(['DNI' => $proveedor], ['DNI' => true]);

        try {
            $servicio->consultar(null, null);
            $this->fail('La consulta sin documento debía ser rechazada.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idTipoDocumento', $exception->errors());
            $this->assertArrayHasKey('numeroDocumento', $exception->errors());
        }

        $this->assertSame([], $proveedor->documentosConsultados);
    }

    public function test_documento_duplicado_se_rechaza_antes_de_consultar(): void
    {
        $personal = Personal::create(['apellido' => 'Prueba', 'nombre' => 'Sintética', 'st_registro' => true]);
        $idTipo = $this->tipo('CE');
        DocumentoPersonal::create([
            'idPersonal' => $personal->idPersonal,
            'idTipoDocumento' => $idTipo,
            'numeroDocumento' => 'CE-1234',
        ]);
        $proveedor = $this->proveedor(['CE'], ResultadoConsultaIdentidad::noEncontrado());
        $servicio = new ConsultaIdentidadService(['CE' => $proveedor], ['CE' => true]);

        try {
            $servicio->consultar($idTipo, 'ce-1234');
            $this->fail('El documento duplicado debía ser rechazado.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('numeroDocumento', $exception->errors());
        }

        $this->assertSame([], $proveedor->documentosConsultados);
    }

    public function test_consulta_no_persiste_personal_documento_o_resultado(): void
    {
        $conteoPersonal = Personal::count();
        $conteoDocumentos = DocumentoPersonal::count();
        $proveedor = $this->proveedor(['DNI'], ResultadoConsultaIdentidad::encontrado('Ana', 'Prueba'));
        $servicio = new ConsultaIdentidadService(['DNI' => $proveedor], ['DNI' => true]);

        $servicio->consultar($this->tipo('DNI'), '12345678');

        $this->assertSame($conteoPersonal, Personal::count());
        $this->assertSame($conteoDocumentos, DocumentoPersonal::count());
        $this->assertSame(1, count($proveedor->documentosConsultados));
        $this->assertStringNotContainsString('12345678', json_encode(
            $servicio->consultar($this->tipo('DNI'), '87654321')->comoArray(),
            JSON_THROW_ON_ERROR
        ));
        Http::assertNothingSent();
    }

    private function tipo(string $codigo): int
    {
        return (int) TipoDocumento::query()->where('codigo', $codigo)->value('idTipoDocumento');
    }

    private function proveedor(array $tipos, mixed $resultado): ProveedorIdentidadFalso
    {
        return new ProveedorIdentidadFalso($tipos, $resultado instanceof \Closure
            ? $resultado
            : static fn () => $resultado);
    }
}

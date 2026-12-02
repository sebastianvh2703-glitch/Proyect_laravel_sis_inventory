<?php

namespace Tests\Unit;

use App\Services\NormalizadorImportacionBienes;
use PHPUnit\Framework\TestCase;

class NormalizadorImportacionBienesTest extends TestCase
{
    private NormalizadorImportacionBienes $normalizador;

    protected function setUp(): void
    {
        parent::setUp();
        $this->normalizador = new NormalizadorImportacionBienes();
    }

    public function test_aplica_marcadores_de_ausencia_segun_el_campo_y_preserva_variantes_no_confirmadas_de_cbi(): void
    {
        $this->assertNull($this->normalizador->normalizarAusencia('cbi', ' S/N '));
        $this->assertNull($this->normalizador->normalizarAusencia('cbi', ''));
        foreach (['SN', 'S-N', 'SIN NUMERO', 'SIN NÚMERO', 'N/A'] as $valor) {
            $this->assertSame($valor, $this->normalizador->normalizarAusencia('cbi', $valor));
        }

        foreach (['S/M', 'S/N', 'NO TIENE', 'sin modelo', 'N/A', '-'] as $valor) {
            $this->assertNull($this->normalizador->normalizarAusencia('modelo', $valor));
        }
        $this->assertSame('DELL', $this->normalizador->normalizarAusencia('marca', 'DELL'));
        $this->assertSame('S/C', $this->normalizador->normalizarAusencia('referencia', 'S/C'));
    }

    public function test_normaliza_acento_puntuacion_y_solo_aplica_alias_de_tipo_explicitos(): void
    {
        $this->assertSame('maquina de computo', $this->normalizador->normalizarTextoComparacion(' MÁQUINA-de  CÓMPUTO '));
        $this->assertSame(
            $this->normalizador->normalizarTextoComparacion('GABINETE METAL', 'tipo'),
            $this->normalizador->normalizarTextoComparacion('Gabinete de metal', 'tipo')
        );
        $this->assertNotSame(
            $this->normalizador->normalizarTextoComparacion('GABINETE METAL', 'marca'),
            $this->normalizador->normalizarTextoComparacion('Gabinete de metal', 'marca')
        );
    }

    public function test_solo_sugiere_automaticamente_una_coincidencia_normalizada_unica(): void
    {
        $unica = $this->normalizador->sugerirCatalogo('mónitor-led', [
            ['idTipo' => 4, 'nombre' => 'Monitor LED'],
        ], 'nombre', 'tipo');
        $this->assertSame('unica', $unica['estado']);
        $this->assertSame(4, $unica['candidato']['idTipo']);

        $ambigua = $this->normalizador->sugerirCatalogo('MONITOR LED', [
            ['idTipo' => 4, 'nombre' => 'Monitor LED'],
            ['idTipo' => 5, 'nombre' => 'MONITOR-LED'],
        ], 'nombre', 'tipo');
        $this->assertSame('ambigua', $ambigua['estado']);
        $this->assertNull($ambigua['candidato']);

        $aproximada = $this->normalizador->sugerirCatalogo('MONITOR-LE', [
            ['idTipo' => 4, 'nombre' => 'Monitor LED'],
            ['idTipo' => 5, 'nombre' => 'Teclado'],
        ], 'nombre', 'tipo');
        $this->assertSame('aproximada', $aproximada['estado']);
        $this->assertNotNull($aproximada['candidato']);
    }

    public function test_compara_atributos_fisicos_presentes_sin_exigir_igualdad_de_campos_ausentes(): void
    {
        $this->assertTrue($this->normalizador->atributosCompatibles([
            ['descripcion' => 'Gabinete metal', 'serieMedida' => '', 'color' => null],
            ['descripcion' => 'Gabinete de metal', 'serieMedida' => 'S/N', 'color' => ''],
        ], 'tipo'));

        $this->assertFalse($this->normalizador->atributosCompatibles([
            ['descripcion' => 'Monitor', 'serieMedida' => 'SERIE-1'],
            ['descripcion' => 'Monitor', 'serieMedida' => 'SERIE-2'],
        ], 'tipo'));
    }

    public function test_separa_atributos_de_identidad_de_otras_especificaciones_secundarias(): void
    {
        $apariciones = [
            ['descripcion' => 'CASE', 'serieMedida' => 'SERIE-1', 'color' => 'Negro', 'otrasEspecificaciones' => '2 puertos USB'],
            ['descripcion' => 'case', 'serieMedida' => 'SERIE-1', 'color' => 'NEGRO', 'otrasEspecificaciones' => 'Conexión USB reforzada'],
        ];

        $this->assertTrue($this->normalizador->atributosIdentidadCompatibles($apariciones, 'tipo'));
        $this->assertFalse($this->normalizador->atributosCompatibles($apariciones, 'tipo'));
        $this->assertFalse($this->normalizador->atributosIdentidadCompatibles([
            ['descripcion' => 'CASE', 'serieMedida' => 'SERIE-1'],
            ['descripcion' => 'CASE', 'serieMedida' => 'SERIE-2'],
        ], 'tipo'));
    }
}

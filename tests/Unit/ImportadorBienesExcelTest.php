<?php

namespace Tests\Unit;

use App\Services\ImportadorBienesExcel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\TestCase;

class ImportadorBienesExcelTest extends TestCase
{
    public function test_lee_las_siete_hojas_con_ordenes_de_columnas_y_encabezados_repetidos(): void
    {
        $ruta = $this->crearLibroPiloto();
        try {
            $paquete = (new ImportadorBienesExcel())->leer($ruta);

            $this->assertCount(9, $paquete['filas']);
            $this->assertSame(9, $paquete['totalNumeradas']);
            $this->assertSame('00001234', $paquete['filas'][0]['original']['cbi']);
            $this->assertSame('S/N', $paquete['filas'][1]['original']['cbi']);
            $this->assertSame('000045', $paquete['filas'][0]['original']['referencias'][2025]);
            $this->assertSame('3', $paquete['filas'][0]['original']['estadoExcel']);
            $this->assertSame('AZUL', $paquete['filas'][6]['original']['color']);
            $this->assertTrue($paquete['filas'][7]['esRotuloMaquina']);
            $this->assertSame(2, $paquete['resumenHojas']['lab 01 2026']['filasNumeradas']);
            $this->assertSame(2, $paquete['resumenHojas']['lab 01 2026']['filasReconocidas']);
            $this->assertSame(0, $paquete['resumenHojas']['lab 01 2026']['filasNoReconocidas']);
            foreach (['lab 01 2026', 'Lab 02 2026', 'Lab 03 2026', 'OFICINA', 'MODULO I', 'MODULO II', 'MODULO III'] as $nombreHoja) {
                $this->assertSame($paquete['resumenHojas'][$nombreHoja]['filasNumeradas'], $paquete['resumenHojas'][$nombreHoja]['filasReconocidas']);
                $this->assertSame(0, $paquete['resumenHojas'][$nombreHoja]['filasNoReconocidas']);
            }
        } finally {
            @unlink($ruta);
        }
    }

    public function test_permite_seleccionar_hojas_existentes_sin_codificar_nombres_en_el_importador(): void
    {
        $ruta = $this->crearLibroPiloto();
        try {
            $paquete = (new ImportadorBienesExcel())->leer($ruta, ['MODULO I']);
            $this->assertSame(['MODULO I'], array_keys($paquete['resumenHojas']));

            $this->expectException(\RuntimeException::class);
            (new ImportadorBienesExcel())->leer($ruta, ['perros']);
        } finally {
            @unlink($ruta);
        }
    }

    public function test_conserva_ceros_de_un_valor_numerico_con_formato_de_codigo(): void
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('lab 01 2026');
        $encabezados = ['Nº', 'CBI', 'DESCRIPCIÓN DEL BIEN'];
        foreach ($encabezados as $indice => $valor) {
            $hoja->setCellValue(Coordinate::stringFromColumnIndex($indice + 1) . '1', $valor);
        }
        $hoja->setCellValue('A2', 1);
        $hoja->setCellValue('B2', 1234);
        $hoja->getStyle('B2')->getNumberFormat()->setFormatCode('00000000');
        $hoja->setCellValue('C2', 'Equipo con formato numérico');

        $base = tempnam(sys_get_temp_dir(), 'inventra-xlsx-codigo-');
        $ruta = $base . '.xlsx';
        @unlink($base);
        try {
            (new Xlsx($libro))->save($ruta);
            $paquete = (new ImportadorBienesExcel())->leer($ruta, ['lab 01 2026']);
            $this->assertSame('00001234', $paquete['filas'][0]['original']['cbi']);
        } finally {
            @unlink($ruta);
            $libro->disconnectWorksheets();
        }
    }

    public function test_detecta_una_hoja_nueva_sin_nombre_codificado(): void
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Programa futuro 2030');
        foreach (['Nº', 'CBI', 'DESCRIPCIÓN DEL BIEN'] as $indice => $valor) {
            $hoja->setCellValue(Coordinate::stringFromColumnIndex($indice + 1) . '1', $valor);
        }
        $hoja->setCellValueExplicit('A2', '1', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $hoja->setCellValueExplicit('B2', '00009999', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $hoja->setCellValue('C2', 'Equipo de futura hoja');
        $base = tempnam(sys_get_temp_dir(), 'inventra-hoja-dinamica-');
        $ruta = $base . '.xlsx';
        @unlink($base);
        try {
            (new Xlsx($libro))->save($ruta);
            $paquete = (new ImportadorBienesExcel())->leer($ruta);
            $this->assertSame(['Programa futuro 2030'], array_keys($paquete['resumenHojas']));
            $this->assertSame('00009999', $paquete['filas'][0]['original']['cbi']);
        } finally {
            @unlink($ruta);
            $libro->disconnectWorksheets();
        }
    }

    public function test_reporta_filas_numeradas_cuando_no_reconoce_el_encabezado(): void
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Hoja sin mapa');
        $hoja->setCellValueExplicit('A1', '1', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $hoja->setCellValue('B1', 'Dato auxiliar');
        $base = tempnam(sys_get_temp_dir(), 'inventra-fila-no-leida-');
        $ruta = $base . '.xlsx';
        @unlink($base);
        try {
            (new Xlsx($libro))->save($ruta);
            $paquete = (new ImportadorBienesExcel())->leer($ruta);
            $this->assertSame(1, $paquete['totalNumeradas']);
            $this->assertSame(0, count($paquete['filas']));
            $this->assertSame(1, $paquete['resumenHojas']['Hoja sin mapa']['filasSinEncabezado']);
            $this->assertSame([1], $paquete['resumenHojas']['Hoja sin mapa']['filasNoReconocidasNumeros']);
            $this->assertNotEmpty($paquete['resumenHojas']['Hoja sin mapa']['motivoNoReconocimiento']);
        } finally {
            @unlink($ruta);
            $libro->disconnectWorksheets();
        }
    }

    public function test_usa_un_mapa_independiente_para_bloques_con_cabeceras_y_columnas_distintas(): void
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Bloques diferentes');
        $primerEncabezado = ['NRO', 'INV 2025', 'INV 2024', 'INV 2023', 'COD. PATRI.', 'CBI', 'DESCRIPCION DEL BIEN', 'MARCA', 'MODELO', 'SERIE/MEDIDA', 'ESTADO', 'OTRAS ESPECIFICACIONES'];
        foreach ($primerEncabezado as $indice => $texto) {
            $hoja->setCellValue(Coordinate::stringFromColumnIndex($indice + 1) . '2', $texto);
        }
        $primeraFila = ['1', '0000123', 'S/C', '0009', '000045', '000077', 'CPU', 'S/M', ' s/m ', 'SERIE-1', '1', 'Equipo uno'];
        foreach ($primeraFila as $indice => $valor) {
            $hoja->setCellValueExplicit(Coordinate::stringFromColumnIndex($indice + 1) . '3', $valor, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        }

        $segundoEncabezado = ['INV 2025', 'INV 2024', 'NRO.', 'CODIGO PATRIMONIAL', 'DESCRIPCIÓN DEL BIEN', 'MARCA', 'MODELO', 'SERIE/MEDIDA', 'ESTADO', 'OTRAS ESPECIFICACIONES'];
        foreach ($segundoEncabezado as $indice => $texto) {
            $hoja->setCellValue(Coordinate::stringFromColumnIndex($indice + 3) . '7', $texto);
        }
        $segundaFila = ['0000222', 'S/C', '2', ' S/N ', 'SWITCH', 'S/M', 'S/M', 'SERIE-2', '2', 'Equipo dos'];
        foreach ($segundaFila as $indice => $valor) {
            $hoja->setCellValueExplicit(Coordinate::stringFromColumnIndex($indice + 3) . '8', $valor, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        }

        $base = tempnam(sys_get_temp_dir(), 'inventra-bloques-');
        $ruta = $base . '.xlsx';
        @unlink($base);
        try {
            (new Xlsx($libro))->save($ruta);
            $paquete = (new ImportadorBienesExcel())->leer($ruta);

            $this->assertCount(2, $paquete['filas'], json_encode($paquete['resumenHojas']['Bloques diferentes']));
            $primera = $paquete['filas'][0];
            $segunda = $paquete['filas'][1];
            $this->assertSame('000077', $primera['original']['cbi']);
            $this->assertSame('000045', $primera['original']['codigoPatrimonial']);
            $this->assertSame('S/M', $primera['original']['marcaOriginalFuente']);
            $this->assertNull($primera['original']['marcaOriginal']);
            $this->assertSame('0009', $primera['original']['referencias'][2023]);
            $this->assertSame('2', $segunda['numeroExcel']);
            $this->assertNull($segunda['original']['cbi']);
            $this->assertNull($segunda['original']['codigoPatrimonial']);
            $this->assertSame(' S/N ', $segunda['original']['codigoPatrimonialFuente']);
            $this->assertSame('SWITCH', $segunda['original']['descripcion']);
            $this->assertSame('S/M', $segunda['original']['marcaOriginalFuente']);
            $this->assertNull($segunda['original']['marcaOriginal']);
            $this->assertSame('SERIE-2', $segunda['original']['serieMedida']);
            $this->assertSame('2', $segunda['original']['estadoExcel']);
            $this->assertSame('Equipo dos', $segunda['original']['otrasEspecificaciones']);
            $this->assertSame(2, $segunda['bloqueOrigen']);
            $this->assertSame(7, $segunda['filaEncabezadoOrigen']);
            $this->assertSame(2, count($paquete['resumenHojas']['Bloques diferentes']['bloques']));
        } finally {
            @unlink($ruta);
            $libro->disconnectWorksheets();
        }
    }

    public function test_lee_codigo_patrimonial_de_cod_patr_en_las_filas_reales_del_bloque_dos(): void
    {
        $ruta = dirname(__DIR__, 2) . '/referencias/formatos/INVENTARIO 2025 II-COMPLETO2M.xlsx';
        if (!is_file($ruta)) {
            $this->markTestSkipped('El Excel piloto local no está disponible; la prueba de estructura sintética cubre el alias.');
        }

        $paquete = (new ImportadorBienesExcel())->leer($ruta, ['lab 01 2026']);
        $filas = array_column($paquete['filas'], null, 'filaOrigen');

        foreach ([196 => ['53874', '266590'], 197 => ['53879', '266584'], 198 => ['882225250396', '267782']] as $fila => [$patrimonial, $cbi]) {
            $this->assertSame(2, $filas[$fila]['bloqueOrigen']);
            $this->assertSame($patrimonial, $filas[$fila]['original']['codigoPatrimonialFuente']);
            $this->assertSame($patrimonial, $filas[$fila]['original']['codigoPatrimonial']);
            $this->assertSame($cbi, $filas[$fila]['original']['cbi']);
        }

        $filaSinIdentificadores = $filas[201];
        $this->assertSame('S/N', $filaSinIdentificadores['original']['codigoPatrimonialFuente']);
        $this->assertNull($filaSinIdentificadores['original']['codigoPatrimonial']);
        $this->assertSame('S/N', $filaSinIdentificadores['original']['cbi']);
    }

    public function test_bloque_con_columnas_ambiguas_se_invalida_y_no_reutiliza_el_mapa_anterior(): void
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Bloque ambiguo');
        $encabezados = ['NRO', 'CODIGO PATRIMONIAL', 'CBI', 'CBI', 'DESCRIPCION DEL BIEN'];
        foreach ($encabezados as $indice => $texto) {
            $hoja->setCellValue(Coordinate::stringFromColumnIndex($indice + 1) . '1', $texto);
        }
        foreach (['1', 'PAT-1', '00001', '00002', 'Descripción potencialmente mal asignada'] as $indice => $valor) {
            $hoja->setCellValueExplicit(Coordinate::stringFromColumnIndex($indice + 1) . '2', $valor, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        }
        $base = tempnam(sys_get_temp_dir(), 'inventra-ambiguo-');
        $ruta = $base . '.xlsx';
        @unlink($base);
        try {
            (new Xlsx($libro))->save($ruta);
            $paquete = (new ImportadorBienesExcel())->leer($ruta);
            $bloque = $paquete['resumenHojas']['Bloque ambiguo']['bloques'][0];
            $this->assertSame([], $paquete['filas']);
            $this->assertSame(1, $bloque['filasNoReconocidas']);
            $this->assertStringContainsString('CBI', $bloque['motivoNoReconocimiento']);
        } finally {
            @unlink($ruta);
            $libro->disconnectWorksheets();
        }
    }

    public function test_detecta_rotulos_maquina_como_grupos_y_reinicia_el_contexto_en_nuevos_bloques(): void
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Bloques con grupos');
        $encabezados = ['NRO', 'CBI', 'DESCRIPCION DEL BIEN'];
        foreach ($encabezados as $indice => $texto) {
            $hoja->setCellValue(Coordinate::stringFromColumnIndex($indice + 1) . '1', $texto);
        }
        $hoja->setCellValue('C2', 'MAQUINA 01');
        $hoja->setCellValueExplicit('A3', '1', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $hoja->setCellValueExplicit('B3', 'CBI-1', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $hoja->setCellValue('C3', 'CPU');
        $hoja->setCellValue('C4', 'MAQUINA 02');
        $hoja->setCellValueExplicit('A5', '2', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $hoja->setCellValueExplicit('B5', 'CBI-2', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $hoja->setCellValue('C5', 'Monitor');
        $hoja->setCellValue('C6', 'MAQUINA PC 01');
        $hoja->setCellValueExplicit('A7', '3', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $hoja->setCellValueExplicit('B7', 'CBI-3', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $hoja->setCellValue('C7', 'CPU torre');
        $hoja->setCellValue('C8', 'MODULO COMP.');
        $hoja->setCellValueExplicit('A9', '4', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $hoja->setCellValueExplicit('B9', 'CBI-4', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $hoja->setCellValue('C9', 'Módulo');
        $hoja->setCellValue('C10', 'OTROS EQUIPOS');
        $hoja->setCellValueExplicit('A11', '5', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $hoja->setCellValueExplicit('B11', 'CBI-5', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $hoja->setCellValue('C11', 'Equipo auxiliar');
        foreach ($encabezados as $indice => $texto) {
            $hoja->setCellValue(Coordinate::stringFromColumnIndex($indice + 1) . '13', $texto);
        }
        $hoja->setCellValueExplicit('A14', '6', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $hoja->setCellValueExplicit('B14', 'CBI-6', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $hoja->setCellValue('C14', 'Bien sin grupo');

        $base = tempnam(sys_get_temp_dir(), 'inventra-grupos-excel-');
        $ruta = $base . '.xlsx';
        @unlink($base);
        try {
            (new Xlsx($libro))->save($ruta);
            $paquete = (new ImportadorBienesExcel())->leer($ruta);

            $this->assertCount(6, $paquete['filas'], json_encode($paquete['resumenHojas']));
            $this->assertSame(['MAQUINA 01', 'MAQUINA 02', 'MAQUINA PC 01', 'MODULO COMP.', 'OTROS EQUIPOS', null], array_column($paquete['filas'], 'grupoDetectado'));
            $this->assertSame(['CPU', 'Monitor', 'CPU torre', 'Módulo', 'Equipo auxiliar', 'Bien sin grupo'], array_column(array_column($paquete['filas'], 'original'), 'descripcion'));
        } finally {
            @unlink($ruta);
            $libro->disconnectWorksheets();
        }
    }

    public function test_reporta_las_23_filas_no_reconocidas_separadas_por_hoja(): void
    {
        $libro = new Spreadsheet();
        foreach ([['Hoja3', 14], ['perros', 9]] as $indice => [$nombre, $cantidad]) {
            $hoja = $indice === 0 ? $libro->getActiveSheet() : $libro->createSheet();
            $hoja->setTitle($nombre);
            for ($fila = 1; $fila <= $cantidad; $fila++) {
                $hoja->setCellValueExplicit('A' . $fila, (string) $fila, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $hoja->setCellValue('B' . $fila, 'Dato auxiliar');
            }
        }
        $base = tempnam(sys_get_temp_dir(), 'inventra-23-no-reconocidas-');
        $ruta = $base . '.xlsx';
        @unlink($base);
        try {
            (new Xlsx($libro))->save($ruta);
            $paquete = (new ImportadorBienesExcel())->leer($ruta);
            $this->assertSame(23, $paquete['totalNumeradas']);
            $this->assertSame(14, $paquete['resumenHojas']['Hoja3']['filasNoReconocidas']);
            $this->assertSame(range(1, 14), $paquete['resumenHojas']['Hoja3']['filasNoReconocidasNumeros']);
            $this->assertSame(9, $paquete['resumenHojas']['perros']['filasNoReconocidas']);
            $this->assertSame(range(1, 9), $paquete['resumenHojas']['perros']['filasNoReconocidasNumeros']);
            $this->assertNotEmpty($paquete['resumenHojas']['Hoja3']['motivoNoReconocimiento']);
            $this->assertNotEmpty($paquete['resumenHojas']['perros']['motivoNoReconocimiento']);
            $this->assertSame([], $paquete['filas']);
        } finally {
            @unlink($ruta);
            $libro->disconnectWorksheets();
        }
    }

    private function crearLibroPiloto(): string
    {
        $libro = new Spreadsheet();
        $variantes = [
            ['Nº', 'INV 2025', 'INV 2024', 'INV 2023', 'COD. PATRI.', 'CBI', 'DESCRIPCIÓN DEL BIEN', 'MARCA', 'MODELO', 'SERIE/MEDIDA', 'ESTADO', 'OTRAS ESPECIFICACIONES'],
            ['Nº', '2025', '2024', '2023', 'CODIGO PATRIMONIAL', 'DESCRIPCIÓN DEL BIEN', 'CBI', 'MARCA', 'MODELO', 'SERIE/MEDIDA', 'ESTADO', 'COLOR'],
        ];

        $nombres = ['lab 01 2026', 'Lab 02 2026', 'Lab 03 2026', 'OFICINA', 'MODULO I', 'MODULO II', 'MODULO III'];
        foreach ($nombres as $indice => $nombre) {
            $hoja = $indice === 0 ? $libro->getActiveSheet() : $libro->createSheet();
            $hoja->setTitle($nombre);
            $encabezados = $variantes[$indice % 2];
            foreach ($encabezados as $columna => $valor) {
                $hoja->setCellValue(Coordinate::stringFromColumnIndex($columna + 1) . '1', $valor);
            }
            $filaNumero = $indice === 0 ? 2 : 2;
            $datos = $indice % 2 === 0
                ? ['1', '000045', 'S/C', '000009', 'PAT-01', '00001234', 'Equipo de prueba', 'Marca de prueba', 'Modelo de prueba', 'SN-01', '3', 'Detalle original']
                : ['1', '000045', 'S/C', '000009', 'PAT-01', 'Equipo de prueba', '00001234', 'Marca de prueba', 'Modelo de prueba', 'SN-01', '3', 'AZUL'];
            foreach ($datos as $columna => $valor) {
                $hoja->setCellValueExplicit(Coordinate::stringFromColumnIndex($columna + 1) . $filaNumero, $valor, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }

            if ($indice === 0) {
                foreach ($encabezados as $columna => $valor) {
                    $hoja->setCellValue(Coordinate::stringFromColumnIndex($columna + 1) . '3', $valor);
                }
                $segundaFila = ['2', 'S/N', '', '', '', 'S/N', 'Segundo equipo', '', '', '', '2', ''];
                foreach ($segundaFila as $columna => $valor) {
                    $hoja->setCellValueExplicit(Coordinate::stringFromColumnIndex($columna + 1) . '4', $valor, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                }
            }
        }

        $hoja = $libro->getSheetByName('MODULO II');
        $hoja->setCellValue('A3', '2');
        $hoja->setCellValue('F3', 'MAQUINA');
        $hoja->setCellValue('K3', '');

        $base = tempnam(sys_get_temp_dir(), 'inventra-xlsx-');
        $ruta = $base . '.xlsx';
        @unlink($base);
        (new Xlsx($libro))->save($ruta);
        $libro->disconnectWorksheets();

        return $ruta;
    }
}

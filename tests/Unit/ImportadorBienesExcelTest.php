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

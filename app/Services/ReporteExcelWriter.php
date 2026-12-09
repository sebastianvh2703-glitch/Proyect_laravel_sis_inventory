<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Dibuja el modelo de ReporteBienesService con el formato del Excel de referencia del instituto. */
class ReporteExcelWriter
{
    /** Colores de cabecera tomados del formato de referencia. */
    private const COLORES = [
        'n' => 'FFBFBFBF', 'codigoPatrimonial' => 'FFBFBFBF', 'cbi' => 'FFE36C09', 'descripcion' => 'FF9BBB59',
        'marca' => 'FFC5D9F1', 'modelo' => 'FFC5D9F1', 'serie' => 'FF4F81BD', 'estado' => 'FFBFBFBF',
        'otras' => 'FF948A54', 'detalle' => 'FF948A54', 'extra' => 'FFBFBFBF',
    ];
    private const BLANCO = ['cbi', 'serie', 'otras', 'detalle'];
    private const FUENTE = 'Times New Roman';

    public function libro(array $m): Spreadsheet
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $m['titulo']), 0, 31) ?: 'Reporte');
        $cols = $m['columnas'];
        $n = count($cols);
        $ultima = $this->col($n);

        foreach ($cols as $i => $c) {
            $hoja->getColumnDimension($this->col($i + 1))->setWidth($c[2] * 1.1);
        }
        $hoja->getParent()->getDefaultStyle()->getFont()->setName(self::FUENTE)->setSize(10);

        $fila = $this->encabezado($hoja, $m, $n);
        $fila = $this->bloqueInformacion($hoja, $m, $n, $fila);
        $filaCabecera = $fila;
        $fila = $this->tabla($hoja, $m, $n, $fila);
        $fila = $this->leyenda($hoja, $m, $n, $fila + 1);
        $this->firmas($hoja, $m, $n, $fila + 2);

        $hoja->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)->setFitToHeight(0);
        $hoja->setShowGridlines(false);
        $hoja->getPageSetup()->setFitToPage(true);
        $hoja->getPageSetup()->setHorizontalCentered(true);
        $hoja->getPageMargins()->setTop(0.4)->setBottom(0.5)->setLeft(0.3)->setRight(0.3);
        $hoja->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($filaCabecera, $filaCabecera);
        $hoja->getHeaderFooter()->setOddFooter('&L&8' . $m['institucion'] . '&C&8Emitido ' . $m['emitido'] . '&R&8Página &P de &N');
        $hoja->setPrintGridlines(false);
        $hoja->getPageSetup()->setPrintArea('A1:' . $ultima . $hoja->getHighestRow());
        $hoja->freezePane('A' . ($filaCabecera + 1));

        return $libro;
    }

    private function col(int $i): string
    {
        return \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i);
    }

    private function texto(Worksheet $h, string $celda, $valor): void
    {
        $h->setCellValueExplicit($celda, (string) $valor, DataType::TYPE_STRING);
    }

    private function logo(Worksheet $h, ?string $ruta, string $celda, int $alto, int $offsetX = 4, int $offsetY = 2): void
    {
        if (!$ruta) {
            return;
        }
        $d = new Drawing();
        $d->setPath($ruta)->setCoordinates($celda)->setHeight($alto)->setOffsetX($offsetX)->setOffsetY($offsetY)->setWorksheet($h);
    }

    private function encabezado(Worksheet $h, array $m, int $n): int
    {
        for ($r = 1; $r <= 5; $r++) {
            $h->getRowDimension($r)->setRowHeight(20);
        }
        // DRELM a la izquierda
        $h->mergeCells('A1:B5');
        $this->logo($h, ReporteBienesService::rutaLogo('drelm'), 'A1', 98);
        // Institución en el centro: logo + nombre dentro de un recuadro
        $inicioCentro = 3;
        $finCentro = max($inicioCentro + 2, intdiv($n, 2) + 1);
        $logoCol = $this->col($inicioCentro);
        $textoIni = $this->col($inicioCentro + 1);
        $textoFin = $this->col($finCentro);
        $this->logo($h, ReporteBienesService::rutaLogo('institucion'), $logoCol . '1', 92, 8, 4);
        $h->mergeCells($textoIni . '1:' . $textoFin . '5');
        $this->texto($h, $textoIni . '1', $m['institucion']);
        $h->getStyle($textoIni . '1')->applyFromArray(['font' => ['bold' => true, 'size' => 13], 'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrapText' => true]]);
        $h->getStyle($logoCol . '1:' . $textoFin . '5')->applyFromArray(['borders' => ['outline' => ['borderStyle' => Border::BORDER_MEDIUM]]]);
        // Título a la derecha
        $tIni = $this->col($finCentro + 2);
        $tFin = $this->col($n);
        $h->mergeCells($tIni . '1:' . $tFin . '5');
        $this->texto($h, $tIni . '1', $m['titulo']);
        $h->getStyle($tIni . '1:' . $tFin . '5')->applyFromArray([
            'font' => ['bold' => true, 'size' => 16],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrapText' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE7E6E6']],
            'borders' => ['outline' => ['borderStyle' => Border::BORDER_MEDIUM]],
        ]);

        return 7;
    }

    private function bloqueInformacion(Worksheet $h, array $m, int $n, int $fila): int
    {
        $mitad = intdiv($n, 2);
        foreach ($m['cabecera'] as [$etq1, $val1, $etq2, $val2]) {
            $h->getRowDimension($fila)->setRowHeight(18);
            $h->mergeCells('A' . $fila . ':' . $this->col(min(3, $mitad)) . $fila);
            $this->texto($h, 'A' . $fila, $etq1);
            $a = min(3, $mitad) + 1;
            $h->mergeCells($this->col($a) . $fila . ':' . $this->col($mitad + 1) . $fila);
            $this->texto($h, $this->col($a) . $fila, $val1);
            $h->mergeCells($this->col($mitad + 2) . $fila . ':' . $this->col($mitad + 2) . $fila);
            $this->texto($h, $this->col($mitad + 2) . $fila, $etq2);
            $h->mergeCells($this->col($mitad + 3) . $fila . ':' . $this->col($n) . $fila);
            $this->texto($h, $this->col($mitad + 3) . $fila, $val2);
            $h->getStyle('A' . $fila . ':' . $this->col($n) . $fila)->applyFromArray(['alignment' => ['vertical' => 'center']]);
            $h->getStyle('A' . $fila)->getFont()->setBold(true)->setSize(11);
            $h->getStyle($this->col($mitad + 2) . $fila)->getFont()->setBold(true)->setSize(11);
            $h->getStyle($this->col($mitad + 2) . $fila)->getAlignment()->setHorizontal('center');
            foreach ([[$this->col($a), $this->col($mitad + 1)], [$this->col($mitad + 3), $this->col($n)]] as [$i, $f]) {
                $h->getStyle($i . $fila . ':' . $f . $fila)->applyFromArray([
                    'borders' => ['outline' => ['borderStyle' => Border::BORDER_MEDIUM]],
                    'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrapText' => true],
                ]);
            }
            $fila += 2;
        }

        return $fila;
    }

    private function cabeceraTabla(Worksheet $h, array $cols, int $fila): void
    {
        $h->getRowDimension($fila)->setRowHeight(26);
        foreach ($cols as $i => $c) {
            $celda = $this->col($i + 1) . $fila;
            $this->texto($h, $celda, $c[1]);
            $color = self::COLORES[$c[0]] ?? self::COLORES['extra'];
            $h->getStyle($celda)->applyFromArray([
                'font' => ['bold' => true, 'name' => self::FUENTE, 'size' => 10, 'color' => ['argb' => in_array($c[0], self::BLANCO, true) ? 'FFFFFFFF' : 'FF000000']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $color]],
                'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrapText' => true],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            ]);
        }
    }

    private function tabla(Worksheet $h, array $m, int $n, int $fila): int
    {
        $cols = $m['columnas'];
        $this->cabeceraTabla($h, $cols, $fila);
        $fila++;
        $ultima = $this->col($n);
        foreach ($m['secciones'] as $s) {
            $h->mergeCells('A' . $fila . ':' . $ultima . $fila);
            $this->texto($h, 'A' . $fila, $s['titulo']);
            $h->getStyle('A' . $fila . ':' . $ultima . $fila)->applyFromArray([
                'font' => ['bold' => true, 'size' => 11],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFCD5B4']],
                'alignment' => ['horizontal' => 'center', 'vertical' => 'center'],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            ]);
            $h->getRowDimension($fila)->setRowHeight(18);
            $fila++;
            foreach ($s['filas'] as $f) {
                foreach ($cols as $i => $c) {
                    $celda = $this->col($i + 1) . $fila;
                    if ($c[0] === 'n') {
                        $h->setCellValue($celda, $f['n']);
                    } else {
                        $this->texto($h, $celda, $f[$c[0]] ?? '');
                    }
                    $h->getStyle($celda)->getAlignment()->setHorizontal($c[3] === 'l' ? 'left' : 'center');
                }
                $h->getStyle('A' . $fila . ':' . $ultima . $fila)->applyFromArray([
                    'alignment' => ['vertical' => 'center', 'wrapText' => true],
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
                ]);
                $fila++;
            }
        }
        if (!count($m['secciones'])) {
            $h->mergeCells('A' . $fila . ':' . $ultima . $fila);
            $this->texto($h, 'A' . $fila, 'No hay bienes que cumplan estas condiciones.');
            $h->getStyle('A' . $fila)->getAlignment()->setHorizontal('center');
            $fila++;
        }

        return $fila;
    }

    private function leyenda(Worksheet $h, array $m, int $n, int $fila): int
    {
        $ultima = $this->col($n);
        $this->texto($h, 'A' . $fila, 'TOTAL DE BIENES: ' . $m['total']);
        $h->mergeCells('A' . $fila . ':' . $ultima . $fila);
        $h->getStyle('A' . $fila)->getFont()->setBold(true);
        $fila++;
        foreach ($m['leyenda'] as [$etq, $txt]) {
            $h->setCellValueExplicit('A' . $fila, $etq . ': ' . $txt, DataType::TYPE_STRING);
            $h->mergeCells('A' . $fila . ':' . $ultima . $fila);
            $h->getStyle('A' . $fila)->getFont()->setSize(10);
            $fila++;
        }
        if (!empty($m['extra'])) {
            $this->texto($h, 'A' . $fila, collect($m['extra'])->map(fn ($e) => $e[0] . ': ' . $e[1])->implode('   ·   '));
            $h->mergeCells('A' . $fila . ':' . $ultima . $fila);
            $h->getStyle('A' . $fila)->getFont()->setSize(9)->getColor()->setARGB('FF555555');
            $fila++;
        }
        if (!empty($m['observacion'])) {
            $this->texto($h, 'A' . $fila, 'OBSERVACIÓN: ' . $m['observacion']);
            $h->mergeCells('A' . $fila . ':' . $ultima . $fila);
            $h->getStyle('A' . $fila)->getFont()->setItalic(true);
            $fila++;
        }

        return $fila;
    }

    private function firmas(Worksheet $h, array $m, int $n, int $fila): void
    {
        $tercio = max(2, intdiv($n, 3));
        $rangos = [[1, $tercio], [$tercio + 1, $n - $tercio], [$n - $tercio + 1, $n]];
        $h->getRowDimension($fila)->setRowHeight(36);
        foreach ($m['firmas'] as $i => $f) {
            [$a, $b] = $rangos[$i];
            $linea = [$this->col($a) . $fila . ':' . $this->col($b) . $fila, $this->col($a) . ($fila + 1) . ':' . $this->col($b) . ($fila + 1), $this->col($a) . ($fila + 2) . ':' . $this->col($b) . ($fila + 2), $this->col($a) . ($fila + 3) . ':' . $this->col($b) . ($fila + 3)];
            foreach ($linea as $rango) {
                $h->mergeCells($rango);
            }
            $this->texto($h, $this->col($a) . ($fila + 1), $f['nombre'] !== '' ? $f['nombre'] : '');
            $this->texto($h, $this->col($a) . ($fila + 2), $f['cargo']);
            $this->texto($h, $this->col($a) . ($fila + 3), $f['turno']);
            $h->getStyle($linea[0])->getBorders()->getBottom()->setBorderStyle(Border::BORDER_THIN);
            $h->getStyle($this->col($a) . ($fila + 1) . ':' . $this->col($b) . ($fila + 3))->applyFromArray([
                'alignment' => ['horizontal' => 'center', 'vertical' => 'top', 'wrapText' => true],
            ]);
            $h->getStyle($this->col($a) . ($fila + 1))->getFont()->setBold(true);
        }
        // Los bordes de la línea solo ocupan el tramo central de cada firma.
        $h->getRowDimension($fila + 2)->setRowHeight(28);
    }
}

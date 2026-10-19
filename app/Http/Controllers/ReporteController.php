<?php

namespace App\Http\Controllers;

use App\Models\Detalle_Inventario;
use App\Models\Institucion;
use App\Models\Inventario;
use App\Models\Programa_Estudio;
use App\Models\Sala;
use App\Models\Usuario;
use App\Models\Usuario_Programaestudio;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ReporteController extends Controller
{
    protected function usuarioAutorizado(): ?Usuario
    {
        $idUsuario = (int) session('idUsuario', 0);
        $usuario = $idUsuario > 0 ? Usuario::with('rol')->find($idUsuario) : null;

        if (!$usuario || !$usuario->st_registro || !$usuario->rol || !$usuario->rol->st_registro) {
            abort(403, 'La sesión no es válida.');
        }

        return $usuario;
    }

    protected function idsProgramasPermitidos(): array
    {
        $usuario = $this->usuarioAutorizado();
        $rol = \App\Helpers\Permisos::normalizarRol((string) $usuario->rol->nombreRol);

        if (!$usuario || in_array($rol, ['ADMINISTRADOR', 'COORDINADOR'], true)) {
            return [];
        }

        return Usuario_Programaestudio::query()
            ->where('idUsuario', $usuario->idUsuario)
            ->where('acceso', true)
            ->pluck('idProgramaEstudio')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    protected function queryProgramasPermitidos()
    {
        $usuario = $this->usuarioAutorizado();
        $rol = \App\Helpers\Permisos::normalizarRol((string) $usuario->rol->nombreRol);
        $query = Programa_Estudio::query()->orderBy('nombre');

        if ($usuario && !in_array($rol, ['ADMINISTRADOR', 'COORDINADOR'], true)) {
            $ids = $this->idsProgramasPermitidos();
            $query->whereIn('idProgramaEstudio', $ids ?: [0]);
        }

        return $query;
    }

    public function listarProgramas(Request $request)
    {
        return response()->json([
            'listar' => $this->queryProgramasPermitidos()->get(),
        ]);
    }

    public function listarSalas(Request $request)
    {
        $query = Sala::query()->orderBy('nombre');

        $idPrograma = $request->input('id_programa_estudio', $request->input('idProgramaEstudio'));
        $usuario = $this->usuarioAutorizado();
        $rol = \App\Helpers\Permisos::normalizarRol((string) $usuario->rol->nombreRol);

        if ($usuario && !in_array($rol, ['ADMINISTRADOR', 'COORDINADOR'], true)) {
            $idsPermitidos = $this->idsProgramasPermitidos();
            $query->whereIn('idProgramaEstudio', $idsPermitidos ?: [0]);
        }

        if ($idPrograma !== null && $idPrograma !== '') {
            $query->where('idProgramaEstudio', $idPrograma);
        }

        return response()->json([
            'listar' => $query->get(),
        ]);
    }

    public function listarInventarios(Request $request)
    {
        $query = Inventario::with([
            'programaEstudio',
            'sala',
            'coordinadorArea',
            'asistenteAreaT1',
            'asistenteAreaT2',
        ])->withCount(['detalles as bienes_count' => function ($detalleQuery) {
            $detalleQuery->where('st_registro', true);
        }])->where('st_registro', true)
            ->whereNotIn('st_inventario', ['ANULADO']);

        $idPrograma = $request->input('id_programa_estudio', $request->input('idProgramaEstudio'));
        $idSala = $request->input('id_sala', $request->input('idSala'));
        $idInventario = $request->input('id_inventario', $request->input('idInventario'));

        if ($idPrograma !== null && $idPrograma !== '') {
            $query->where('idProgramaEstudio', $idPrograma);
        }

        if ($idSala !== null && $idSala !== '') {
            $query->where('idSala', $idSala);
        }

        if ($idInventario !== null && $idInventario !== '') {
            $query->where('idInventario', $idInventario);
        }

        $usuario = $this->usuarioAutorizado();
        $rol = \App\Helpers\Permisos::normalizarRol((string) $usuario->rol->nombreRol);

        if ($usuario && !in_array($rol, ['ADMINISTRADOR', 'COORDINADOR'], true)) {
            $idsPermitidos = $this->idsProgramasPermitidos();
            $query->whereIn('idProgramaEstudio', $idsPermitidos ?: [0]);
        }

        $inventarios = $query->orderByDesc('idInventario')->get();

        return response()->json(['listar' => $inventarios]);
    }

    public function exportarExcel(Request $request)
    {
        $idSeleccionado = $request->input('id_inventario', $request->input('idInventario'));
        if ($idSeleccionado === null || $idSeleccionado === '') {
            return response()->json(['men' => 'Seleccione un inventario antes de exportar.'], 422);
        }

        $inventarios = $this->listarInventarios($request)->getData(true)['listar'] ?? [];

        if (($request->input('id_inventario', $request->input('idInventario'))) !== null && ($request->input('id_inventario', $request->input('idInventario'))) !== '') {
            $inventarios = array_values(array_filter($inventarios, function ($inventario) use ($request) {
                return (int) ($inventario['idInventario'] ?? 0) === (int) $request->input('id_inventario', $request->input('idInventario'));
            }));
        }

        if (empty($inventarios)) {
            return response()->json(['men' => 'No hay inventarios para exportar.'], 404);
        }

        $inventario = $inventarios[0];
        $idInventario = (int) ($inventario['idInventario'] ?? 0);
        $detalles = Detalle_Inventario::with(['grupo', 'tipo', 'marca', 'modelo', 'estado'])
            ->where('idInventario', $idInventario)
            ->where('st_registro', true)
            ->orderBy('idInventarioDetalle')
            ->get();

        $sheet = $this->generarLibroInventario($inventario, $detalles);

        $writer = new Xlsx($sheet);
        $tempFile = tempnam(sys_get_temp_dir(), 'inventario_');
        $writer->save($tempFile);
        $contenido = file_get_contents($tempFile);
        unlink($tempFile);

        return response($contenido, 200)
            ->header('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->header('Content-Disposition', 'attachment; filename="' . $this->nombreArchivoInventario($inventarios) . '"');
    }

    public function imprimirReporte(Request $request)
    {
        $idInventario = $request->input('id_inventario', $request->input('idInventario'));
        if ($idInventario === null || $idInventario === '') {
            return redirect()->back()->with('error', 'Seleccione un inventario antes de imprimir.');
        }

        $inventarios = $this->listarInventarios($request)->getData(true)['listar'] ?? [];

        if ($idInventario !== null && $idInventario !== '') {
            $inventarios = array_values(array_filter($inventarios, function ($inventario) use ($idInventario) {
                return (int) ($inventario['idInventario'] ?? 0) === (int) $idInventario;
            }));
        }

        $inventarioSeleccionado = $inventarios[0] ?? null;
        $detalles = collect();

        if ($inventarioSeleccionado) {
            $detalles = Detalle_Inventario::with(['grupo', 'tipo', 'marca', 'modelo', 'estado'])
                ->where('idInventario', $inventarioSeleccionado['idInventario'])
                ->where('st_registro', true)
                ->orderBy('idInventarioDetalle')
                ->get();
        }

        return view('reportes.imprimir', [
            'inventarios' => $inventarios,
            'inventarioSeleccionado' => $inventarioSeleccionado,
            'detalles' => $detalles,
        ]);
    }

    protected function generarLibroInventario(array $inventario, $detalles): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $widths = [
            'A' => 7.14,
            'B' => 4,
            'C' => 10.86,
            'D' => 9.14,
            'E' => 10.86,
            'F' => 10.43,
            'G' => 23,
            'H' => 17.14,
            'I' => 15,
            'J' => 24.57,
            'K' => 9,
            'L' => 32,
        ];

        foreach ($widths as $columna => $ancho) {
            $sheet->getColumnDimension($columna)->setWidth($ancho);
        }

        $institucion = Institucion::query()->first();
        $nombreInstitucion = $institucion?->nombre ?? 'INSTITUCIÓN';
        $nombreSala = $inventario['sala']['nombre'] ?? 'No asignada';
        $programa = $inventario['programa_estudio']['nombre'] ?? $inventario['programaEstudio']['nombre'] ?? 'No asignado';
        $coordinador = $this->nombreCompleto($inventario['coordinador_area'] ?? $inventario['coordinadorArea'] ?? null);
        $responsableEntrega = $this->nombreCompleto($inventario['asistente_area_t1'] ?? $inventario['asistenteAreaT1'] ?? null);
        $asistenteT2 = $this->nombreCompleto($inventario['asistente_area_t2'] ?? $inventario['asistenteAreaT2'] ?? null);
        $fechaEntrega = !empty($inventario['fechaEntrega'])
            ? \Carbon\Carbon::parse($inventario['fechaEntrega'])->format('Y-m-d')
            : now()->toDateString();

        $sheet->mergeCells('B2:E5');
        $sheet->mergeCells('G2:L5');
        $this->setTextoSeguro($sheet, 'B2', $nombreInstitucion);
        $this->setTextoSeguro($sheet, 'G2', 'INVENTARIO DE ' . strtoupper($nombreSala));
        $sheet->getStyle('B2:E5')->applyFromArray([
            'font' => ['bold' => true, 'size' => 12],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle('G2:L5')->applyFromArray([
            'font' => ['bold' => true, 'size' => 16],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $sheet->setCellValue('B8', 'Docente responsable');
        $sheet->setCellValue('D8', 'Cargo');
        $sheet->setCellValue('E8', 'Coordinador de área');
        $sheet->mergeCells('E8:H8');
        $this->setTextoSeguro($sheet, 'E8', $coordinador);
        $sheet->setCellValue('J8', 'Cargo');
        $sheet->mergeCells('J8:L8');
        $this->setTextoSeguro($sheet, 'J8', 'Responsable entrega');

        $sheet->setCellValue('B10', 'Responsable entrega');
        $sheet->setCellValue('D10', 'Cargo');
        $sheet->mergeCells('E10:H10');
        $this->setTextoSeguro($sheet, 'E10', $responsableEntrega);
        $sheet->setCellValue('J10', 'Fecha de entrega');
        $sheet->mergeCells('K10:L10');
        $this->setTextoSeguro($sheet, 'K10', $fechaEntrega);

        $sheet->setCellValue('B11', 'Asistente T2');
        $sheet->mergeCells('C11:H11');
        $this->setTextoSeguro($sheet, 'C11', $asistenteT2);

        $sheet->setCellValue('B12', 'Sala');
        $sheet->mergeCells('C12:D12');
        $this->setTextoSeguro($sheet, 'C12', $nombreSala);
        $sheet->setCellValue('F12', 'Programa');
        $sheet->mergeCells('G12:L12');
        $this->setTextoSeguro($sheet, 'G12', $programa);

        if (!empty($inventario['observacion'] ?? '')) {
            $sheet->mergeCells('B13:L13');
            $this->setTextoSeguro($sheet, 'B13', 'Observación: ' . $inventario['observacion']);
            $sheet->getStyle('B13:L13')->applyFromArray([
                'font' => ['italic' => true, 'size' => 9],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFF5F5F5']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
            ]);
        }

        $cabecera = ['N°', 'CBI', 'DESCRIPCIÓN', 'MARCA', 'MODELO', 'SERIE/MEDIDA', 'ESTADO', 'OTRAS ESPECIFICACIONES'];
        $filaCabecera = 14;
        foreach ($cabecera as $indice => $titulo) {
            $columna = chr(65 + $indice);
            $sheet->setCellValue($columna . $filaCabecera, $titulo);
            $sheet->getStyle($columna . $filaCabecera)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => Color::COLOR_BLACK]],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFC0C0C0']],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            ]);
        }

        $fila = $filaCabecera + 1;
        $agrupado = $detalles->groupBy(fn ($detalle) => $detalle->nombreGrupo ?: 'OTROS BIENES');

        foreach ($agrupado as $grupo => $items) {
            if ($grupo !== 'OTROS BIENES') {
                $sheet->mergeCells('G' . $fila . ':J' . $fila);
                $this->setTextoSeguro($sheet, 'G' . $fila, strtoupper($grupo));
                $sheet->getStyle('G' . $fila . ':J' . $fila)->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFBD4B4']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $fila++;
            }

            foreach ($items as $indice => $detalle) {
                $sheet->setCellValue('A' . $fila, $indice + 1);
                $this->setTextoSeguro($sheet, 'B' . $fila, $this->valorReporte($detalle->cbi, 'S/N'));
                $this->setTextoSeguro($sheet, 'C' . $fila, $this->valorReporte($detalle->descripcion, 'Sin descripción'));
                $this->setTextoSeguro($sheet, 'D' . $fila, $this->valorReporte($detalle->nombreMarca, 'S/M'));
                $this->setTextoSeguro($sheet, 'E' . $fila, $this->valorReporte($detalle->nombreModelo, 'S/M'));
                $this->setTextoSeguro($sheet, 'F' . $fila, $this->valorReporte($detalle->serieMedida, 'S/N'));
                $this->setTextoSeguro($sheet, 'G' . $fila, $this->valorReporte($detalle->nombreEstado, 'Sin estado'));
                $this->setTextoSeguro($sheet, 'H' . $fila, $this->valorReporte($detalle->otrasEspecificaciones, 'Sin especificaciones'));
                $sheet->getStyle('A' . $fila . ':H' . $fila)->applyFromArray([
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                ]);
                $fila++;
            }
        }

        if ($agrupado->has('OTROS BIENES')) {
            $sheet->mergeCells('G' . $fila . ':J' . $fila);
            $this->setTextoSeguro($sheet, 'G' . $fila, 'OTROS BIENES');
            $sheet->getStyle('G' . $fila . ':J' . $fila)->applyFromArray([
                'font' => ['bold' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFBD4B4']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            ]);
            $fila++;

            foreach ($agrupado['OTROS BIENES'] as $indice => $detalle) {
                $sheet->setCellValue('A' . $fila, $indice + 1);
                $this->setTextoSeguro($sheet, 'B' . $fila, $this->valorReporte($detalle->cbi, 'S/N'));
                $this->setTextoSeguro($sheet, 'C' . $fila, $this->valorReporte($detalle->descripcion, 'Sin descripción'));
                $this->setTextoSeguro($sheet, 'D' . $fila, $this->valorReporte($detalle->nombreMarca, 'S/M'));
                $this->setTextoSeguro($sheet, 'E' . $fila, $this->valorReporte($detalle->nombreModelo, 'S/M'));
                $this->setTextoSeguro($sheet, 'F' . $fila, $this->valorReporte($detalle->serieMedida, 'S/N'));
                $this->setTextoSeguro($sheet, 'G' . $fila, $this->valorReporte($detalle->nombreEstado, 'Sin estado'));
                $this->setTextoSeguro($sheet, 'H' . $fila, $this->valorReporte($detalle->otrasEspecificaciones, 'Sin especificaciones'));
                $sheet->getStyle('A' . $fila . ':H' . $fila)->applyFromArray([
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                ]);
                $fila++;
            }
        }

        $sheet->getStyle('A1:L' . $sheet->getHighestRow())->applyFromArray([
            'font' => ['name' => 'Arial', 'size' => 10],
        ]);

        return $spreadsheet;
    }

    /**
     * Fuerza el contenido a texto para impedir que valores del usuario se interpreten como fórmulas de Excel.
     */
    protected function setTextoSeguro(\\PhpOffice\\PhpSpreadsheet\\Worksheet\\Worksheet $sheet, string $celda, $valor): void
    {
        $sheet->setCellValueExplicit($celda, (string) $valor, DataType::TYPE_STRING);
    }

    protected function valorReporte($valor, string $fallback = 'Sin dato'): string
    {
        if ($valor === null || $valor === '') {
            return $fallback;
        }

        $valor = trim((string) $valor);

        return $valor === '' ? $fallback : $valor;
    }

    protected function nombreCompleto(?array $persona): string
    {
        if (!$persona) {
            return 'No asignado';
        }

        $nombre = trim((string) ($persona['nombre'] ?? ''));
        $apellido = trim((string) ($persona['apellido'] ?? ''));
        $valor = trim($nombre . ' ' . $apellido);

        return $valor === '' ? 'No asignado' : $valor;
    }

    protected function nombreArchivoInventario(array $inventarios): string
    {
        $inventario = $inventarios[0] ?? null;
        $sala = $inventario['sala']['nombre'] ?? 'inventario';
        $numero = $inventario['numero'] ?? '00000000';
        $fecha = !empty($inventario['fechaEntrega'])
            ? \Carbon\Carbon::parse($inventario['fechaEntrega'])->format('Y-m-d')
            : now()->toDateString();

        return sprintf('Inventario_%s_%s_%s.xlsx', preg_replace('/[^A-Za-z0-9]+/', '_', $sala), str_replace('-', '', $fecha), $numero);
    }
}

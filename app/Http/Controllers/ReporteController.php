<?php

namespace App\Http\Controllers;

use App\Models\Detalle_Inventario;
use App\Models\Dependencia;
use App\Models\Institucion;
use App\Models\Inventario;
use App\Models\Programa_Estudio;
use App\Models\Sala;
use App\Models\Usuario;
use App\Services\AlcanceOrganizacional;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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

        if ($rol === 'ADMINISTRADOR') {
            return [];
        }

        return Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);
    }

    protected function queryProgramasPermitidos()
    {
        $usuario = $this->usuarioAutorizado();
        $rol = \App\Helpers\Permisos::normalizarRol((string) $usuario->rol->nombreRol);
        $query = Programa_Estudio::query()->orderBy('nombre');

        if ($rol !== 'ADMINISTRADOR') {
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

    public function listarDependencias(Request $request)
    {
        $usuario = $this->usuarioAutorizado();
        $query = Dependencia::query()->where('st_registro', true)->orderBy('nombre');
        if (\App\Helpers\Permisos::normalizarRol((string) $usuario->rol->nombreRol) !== 'ADMINISTRADOR') {
            $query->whereIn('idDependencia', app(\App\Services\AlcanceOrganizacional::class)->idsDependencias($usuario) ?: [0]);
        }
        return response()->json(['listar' => $query->get(['idDependencia', 'nombre'])]);
    }

    public function listarSalas(Request $request)
    {
        $query = Sala::query()->with(['programaEstudio', 'dependencia'])->where('st_registro', true)->orderBy('nombre');

        $idPrograma = $request->input('id_programa_estudio', $request->input('idProgramaEstudio'));
        $idDependencia = $request->input('id_dependencia', $request->input('idDependencia'));
        $usuario = $this->usuarioAutorizado();
        $rol = \App\Helpers\Permisos::normalizarRol((string) $usuario->rol->nombreRol);
        $alcance = app(\App\Services\AlcanceOrganizacional::class);

        if ($idDependencia !== null && $idDependencia !== '') {
            $idDependencia = (int) $idDependencia;
            abort_unless($rol === 'ADMINISTRADOR' || in_array($idDependencia, $alcance->idsDependencias($usuario), true), 404);
            $query->where('idDependencia', $idDependencia)->whereNull('idProgramaEstudio')
                ->whereHas('dependencia', fn ($d) => $d->where('st_registro', true));
        } elseif ($idPrograma !== null && $idPrograma !== '') {
            $idPrograma = (int) $idPrograma;
            abort_unless($rol === 'ADMINISTRADOR' || in_array($idPrograma, $this->idsProgramasPermitidos(), true), 404);
            $query->where('idProgramaEstudio', $idPrograma)->whereNull('idDependencia')
                ->whereHas('programaEstudio', fn ($p) => $p->where('st_registro', true));
        } else {
            $query->where(function ($unidad) {
                $unidad->where(function ($academica) {
                    $academica->whereNotNull('idProgramaEstudio')->whereNull('idDependencia')
                        ->whereHas('programaEstudio', fn ($p) => $p->where('st_registro', true));
                })->orWhere(function ($administrativa) {
                    $administrativa->whereNotNull('idDependencia')->whereNull('idProgramaEstudio')
                        ->whereHas('dependencia', fn ($d) => $d->where('st_registro', true));
                });
            });
            if ($rol !== 'ADMINISTRADOR') {
                $query->where(function ($ambito) use ($alcance, $usuario) {
                    $ambito->whereIn('idProgramaEstudio', $alcance->idsProgramas($usuario) ?: [0])
                        ->orWhereIn('idDependencia', $alcance->idsDependencias($usuario) ?: [0]);
                });
            }
        }

        return response()->json([
            'listar' => $query->get(),
        ]);
    }

    public function listarInventarios(Request $request)
    {
        $request->validate([
            'id_programa_estudio' => ['nullable', 'integer', 'min:1', 'exists:programa_estudios,idProgramaEstudio'],
            'idProgramaEstudio' => ['nullable', 'integer', 'min:1', 'exists:programa_estudios,idProgramaEstudio'],
            'id_sala' => ['nullable', 'integer', 'min:1', 'exists:salas,idSala'],
            'idSala' => ['nullable', 'integer', 'min:1', 'exists:salas,idSala'],
            'id_dependencia' => ['nullable', 'integer', 'min:1', 'exists:dependencias,idDependencia'],
            'idDependencia' => ['nullable', 'integer', 'min:1', 'exists:dependencias,idDependencia'],
            'id_inventario' => ['nullable', 'integer', 'min:1', 'exists:inventarios,idInventario'],
            'idInventario' => ['nullable', 'integer', 'min:1', 'exists:inventarios,idInventario'],
        ]);

        $query = Inventario::with([
            'programaEstudio',
            'sala',
            'dependencia',
        ])->withCount(['detalles as bienes_count' => function ($detalleQuery) {
            $detalleQuery->where('st_registro', true);
        }])->where('st_registro', true);

        $idPrograma = $request->input('id_programa_estudio', $request->input('idProgramaEstudio'));
        $idSala = $request->input('id_sala', $request->input('idSala'));
        $idDependencia = $request->input('id_dependencia', $request->input('idDependencia'));
        $idInventario = $request->input('id_inventario', $request->input('idInventario'));

        if ($idPrograma !== null && $idPrograma !== '') {
            $query->where('idProgramaEstudio', $idPrograma);
        }

        if ($idSala !== null && $idSala !== '') {
            $query->where('idSala', $idSala);
            $sala = Sala::with(['programaEstudio', 'dependencia'])->findOrFail((int) $idSala);
            abort_unless(app(\App\Services\AlcanceOrganizacional::class)->estaEnAmbito($this->usuarioAutorizado(), $sala), 404);
        }

        if ($idDependencia !== null && $idDependencia !== '') {
            $query->where('idDependencia', (int) $idDependencia);
        }

        if ($idInventario !== null && $idInventario !== '') {
            $query->where('idInventario', $idInventario);
        }

        $usuario = $this->usuarioAutorizado();
        $rol = \App\Helpers\Permisos::normalizarRol((string) $usuario->rol->nombreRol);
        $alcance = app(AlcanceOrganizacional::class);

        if ($rol !== 'ADMINISTRADOR') {
            $query->whereHas('sala', function ($sala) use ($alcance, $usuario) {
                $alcance->aplicarAmbitoSalas($sala, $usuario);
            });
        }

        if ($idPrograma !== null && $idPrograma !== '' && $rol !== 'ADMINISTRADOR') {
            abort_unless(in_array((int) $idPrograma, $this->idsProgramasPermitidos(), true), 404);
        }
        if ($idDependencia !== null && $idDependencia !== '' && $rol !== 'ADMINISTRADOR') {
            abort_unless(in_array((int) $idDependencia, app(\App\Services\AlcanceOrganizacional::class)->idsDependencias($usuario), true), 404);
        }

        $inventarios = $query->orderByDesc('idInventario')->get();
        $this->protegerResponsablesSnapshot($inventarios, $usuario, $alcance);

        return response()->json(['listar' => $inventarios]);
    }

    /**
     * Keep report JSON, printed reports and spreadsheets aligned with the
     * Personal scope applied by the inventory endpoints. The stored snapshot
     * remains untouched; only the response model is redacted for non-admins.
     */
    private function protegerResponsablesSnapshot(
        Collection $inventarios,
        Usuario $usuario,
        AlcanceOrganizacional $alcance
    ): void {
        if ($alcance->esAdministrador($usuario) || $inventarios->isEmpty()) {
            return;
        }

        $campos = [
            'idCoordinadorArea' => 'nombreCoordinadorArea',
            'idAsistenteAreaT1' => 'nombreAsistenteAreaT1',
            'idAsistenteAreaT2' => 'nombreAsistenteAreaT2',
        ];
        $idsPersonales = $inventarios->flatMap(fn (Inventario $inventario) => array_map(
            fn (string $campo) => $inventario->{$campo},
            array_keys($campos)
        ))->filter()->unique()->values()->all();
        $personalesAutorizados = array_fill_keys(
            $alcance->idsPersonalesEnAmbito($usuario, $idsPersonales),
            true
        );

        foreach ($inventarios as $inventario) {
            foreach ($campos as $campoId => $campoNombre) {
                $idPersonal = (int) ($inventario->{$campoId} ?? 0);
                if ($idPersonal <= 0 || !isset($personalesAutorizados[$idPersonal])) {
                    $inventario->setAttribute($campoId, null);
                    $inventario->setAttribute($campoNombre, null);
                }
            }
        }
    }

    public function exportarExcel(Request $request)
    {
        $idSeleccionado = $request->input('id_inventario', $request->input('idInventario'));
        if ($idSeleccionado === null || $idSeleccionado === '') {
            return response()->json(['men' => 'Seleccione un inventario antes de exportar.'], 422);
        }

        $inventarios = $this->listarInventarios($request)->getData(true)['listar'] ?? [];
        $inventarios = array_values(array_filter($inventarios, function ($inventario) {
            return ($inventario['st_inventario'] ?? null) !== 'ANULADO';
        }));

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
        $detalles = Detalle_Inventario::with(['gruposSnapshot', 'grupo', 'tipo', 'marca', 'modelo', 'estado'])
            ->where('idInventario', $idInventario)
            ->where('st_registro', true)
            ->orderBy('idInventarioDetalle')
            ->get();

        $this->agregarNombresGruposHistoricos($detalles);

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
            $detalles = Detalle_Inventario::with(['gruposSnapshot', 'grupo', 'tipo', 'marca', 'modelo', 'estado'])
                ->where('idInventario', $inventarioSeleccionado['idInventario'])
                ->where('st_registro', true)
                ->orderBy('idInventarioDetalle')
                ->get();
            $this->agregarNombresGruposHistoricos($detalles);
        }

        return view('reportes.imprimir', [
            'inventarios' => $inventarios,
            'inventarioSeleccionado' => $inventarioSeleccionado,
            'detalles' => $detalles,
        ]);
    }

    private function agregarNombresGruposHistoricos($detalles): void
    {
        foreach ($detalles as $detalle) {
            $nombres = $detalle->gruposSnapshot->pluck('nombreGrupo')->filter()->unique()->values();
            if ($nombres->isEmpty() && $detalle->nombreGrupo) {
                $nombres->push($detalle->nombreGrupo);
            }
            $detalle->setAttribute('nombreGruposHistoricos', $nombres->implode(', '));
        }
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
        $widths['I'] = 16;
        $widths['J'] = 12;

        foreach ($widths as $columna => $ancho) {
            $sheet->getColumnDimension($columna)->setWidth($ancho);
        }

        $institucion = Institucion::predeterminadaDelUsuario((int) session('idUsuario', 0)) ?? Institucion::query()->first();
        $nombreInstitucion = $institucion?->nombre ?? 'INSTITUCIÓN';
        $nombreSala = $inventario['nombreSalaSnapshot'] ?? $inventario['sala']['nombre'] ?? 'No asignada';
        $programa = $inventario['nombreUnidadSnapshot']
            ?? $inventario['programa_estudio']['nombre']
            ?? $inventario['programaEstudio']['nombre']
            ?? $inventario['dependencia']['nombre']
            ?? 'No asignado';
        $coordinador = trim((string) ($inventario['nombreCoordinadorArea'] ?? ''))
            ?: (!empty($inventario['idCoordinadorArea']) ? 'No registrado' : 'No asignado');
        $responsableEntrega = trim((string) ($inventario['nombreAsistenteAreaT1'] ?? ''))
            ?: (!empty($inventario['idAsistenteAreaT1']) ? 'No registrado' : 'No asignado');
        $asistenteT2 = trim((string) ($inventario['nombreAsistenteAreaT2'] ?? ''))
            ?: (!empty($inventario['idAsistenteAreaT2']) ? 'No registrado' : 'No asignado');
        $fechaEntrega = !empty($inventario['fechaEntrega'])
            ? \Carbon\Carbon::parse($inventario['fechaEntrega'])->format('Y-m-d')
            : now()->toDateString();
        $fechaCierre = !empty($inventario['fechaCierre'])
            ? \Carbon\Carbon::parse($inventario['fechaCierre'])->format('d/m/Y H:i')
            : 'No registrada';
        $fechaAnulacion = !empty($inventario['fechaAnulacion'])
            ? \Carbon\Carbon::parse($inventario['fechaAnulacion'])->format('d/m/Y H:i')
            : 'No registrada';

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
        $sheet->setCellValue('F12', 'Unidad');
        $sheet->mergeCells('G12:L12');
        $this->setTextoSeguro($sheet, 'G12', $programa);

        $sheet->setCellValue('B13', 'Fecha de cierre');
        $sheet->mergeCells('C13:F13');
        $this->setTextoSeguro($sheet, 'C13', $fechaCierre);
        $sheet->setCellValue('G13', 'Fecha de anulación');
        $sheet->mergeCells('H13:L13');
        $this->setTextoSeguro($sheet, 'H13', $fechaAnulacion);

        if (!empty($inventario['observacion'] ?? '')) {
            $sheet->mergeCells('B14:L14');
            $this->setTextoSeguro($sheet, 'B14', 'Observación: ' . $inventario['observacion']);
            $sheet->getStyle('B14:L14')->applyFromArray([
                'font' => ['italic' => true, 'size' => 9],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFF5F5F5']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
            ]);
        }

        $cabecera = ['N°', 'CBI', 'DESCRIPCIÓN', 'MARCA', 'MODELO', 'SERIE/MEDIDA', 'ESTADO', 'OTRAS ESPECIFICACIONES', 'CÓDIGO PATRIMONIAL', 'COLOR'];
        $filaCabecera = 16;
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
        $agrupado = $detalles->groupBy(fn ($detalle) => $detalle->nombreGruposHistoricos ?: 'OTROS BIENES');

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
                $this->setTextoSeguro($sheet, 'G' . $fila, $this->valorReporte($detalle->condicionFisicaSnapshot ?: $detalle->nombreEstado, 'Sin estado'));
                $this->setTextoSeguro($sheet, 'H' . $fila, $this->valorReporte($detalle->otrasEspecificaciones, 'Sin especificaciones'));
                $this->setTextoSeguro($sheet, 'I' . $fila, $this->valorReporte($detalle->codigoPatrimonial, 'S/N'));
                $this->setTextoSeguro($sheet, 'J' . $fila, $this->valorReporte($detalle->color, ''));
                $sheet->getStyle('A' . $fila . ':J' . $fila)->applyFromArray([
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
                $this->setTextoSeguro($sheet, 'G' . $fila, $this->valorReporte($detalle->condicionFisicaSnapshot ?: $detalle->nombreEstado, 'Sin estado'));
                $this->setTextoSeguro($sheet, 'H' . $fila, $this->valorReporte($detalle->otrasEspecificaciones, 'Sin especificaciones'));
                $this->setTextoSeguro($sheet, 'I' . $fila, $this->valorReporte($detalle->codigoPatrimonial, 'S/N'));
                $this->setTextoSeguro($sheet, 'J' . $fila, $this->valorReporte($detalle->color, ''));
                $sheet->getStyle('A' . $fila . ':J' . $fila)->applyFromArray([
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
    protected function setTextoSeguro(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, string $celda, $valor): void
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

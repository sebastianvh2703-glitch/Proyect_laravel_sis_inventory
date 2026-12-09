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
use App\Services\ReporteBienesService;
use App\Services\ReporteExcelWriter;
use App\Services\ReporteTiposService;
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
        if ($this->esTipoEspecifico($request)) {
            return $this->descargarExcel($this->modeloEspecifico($request));
        }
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

        $modelo = app(ReporteBienesService::class)->deInventario($inventario, $detalles);

        return $this->descargarExcel($modelo);
    }

    protected function descargarExcel(array $modelo)
    {
        $writer = new Xlsx(app(ReporteExcelWriter::class)->libro($modelo));
        $tempFile = tempnam(sys_get_temp_dir(), 'reporte_');
        $writer->save($tempFile);
        $contenido = file_get_contents($tempFile);
        unlink($tempFile);

        return response($contenido, 200)
            ->header('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->header('Content-Disposition', 'attachment; filename="' . $modelo['archivo'] . '.xlsx"');
    }

    public function imprimirReporte(Request $request)
    {
        if ($this->esTipoEspecifico($request)) {
            return view('reportes.imprimir', ['m' => $this->modeloEspecifico($request)]);
        }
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

        abort_unless($inventarioSeleccionado, 404, 'No hay un inventario para imprimir.');

        return view('reportes.imprimir', [
            'm' => app(ReporteBienesService::class)->deInventario($inventarioSeleccionado, $detalles),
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

    private function esTipoEspecifico(Request $request): bool
    {
        $tipo = (string) $request->input('tipo', 'inventario');

        return $tipo !== '' && $tipo !== 'inventario';
    }

    private function filtrosEspecificos(Request $request): array
    {
        $d = $request->validate([
            'tipo' => ['required', 'string', 'in:' . implode(',', array_keys(ReporteTiposService::TIPOS))],
            'id_programa_estudio' => ['nullable', 'integer', 'min:1'],
            'id_dependencia' => ['nullable', 'integer', 'min:1'],
            'id_sala' => ['nullable', 'integer', 'min:1'],
            'id_personal' => ['nullable', 'integer', 'min:1'],
            'tramite' => ['nullable', 'in:PENDIENTE,ENVIADO,TODOS'],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
        ]);

        return [
            'idPrograma' => isset($d['id_programa_estudio']) ? (int) $d['id_programa_estudio'] : null,
            'idDependencia' => isset($d['id_dependencia']) ? (int) $d['id_dependencia'] : null,
            'idSala' => isset($d['id_sala']) ? (int) $d['id_sala'] : null,
            'idPersonal' => isset($d['id_personal']) ? (int) $d['id_personal'] : null,
            'tramite' => $d['tramite'] ?? 'PENDIENTE',
            'desde' => $d['desde'] ?? null,
            'hasta' => $d['hasta'] ?? null,
        ] + ['tipo' => $d['tipo']];
    }

    private function modeloEspecifico(Request $request): array
    {
        $f = $this->filtrosEspecificos($request);

        return app(ReporteTiposService::class)->modelo($f['tipo'], $this->usuarioAutorizado(), $f);
    }

    /** Vista previa: cuántos bienes entran y las primeras filas, antes de imprimir o exportar. */
    public function resumen(Request $request)
    {
        $m = $this->modeloEspecifico($request);
        $planas = collect($m['secciones'])->flatMap(fn ($s) => collect($s['filas'])->map(fn ($f) => $f + ['seccion' => $s['titulo']]))->take(8)->values();

        return response()->json([
            'total' => $m['total'],
            'criterio' => $m['cabecera'][1][3],
            'secciones' => collect($m['secciones'])->map(fn ($s) => ['titulo' => $s['titulo'], 'cantidad' => count($s['filas'])])->values(),
            'muestra' => $planas,
            'opciones' => $m['opciones'],
        ]);
    }

    /** Marca las bajas pendientes del filtro como enviadas a la DRELM con su número de oficio. */
    public function marcarBajasEnviadas(Request $request)
    {
        $request->validate(['oficio' => ['required', 'string', 'max:60']], ['oficio.required' => 'Escriba el número de oficio con el que se envía.']);
        $request->merge(['tipo' => 'bajas', 'tramite' => 'PENDIENTE']);
        $m = $this->modeloEspecifico($request);
        abort_if(empty($m['ids']), 422, 'No hay bajas pendientes en este filtro.');
        $afectados = 0;
        foreach (\App\Models\Bien::query()->whereIn('idBien', $m['ids'])->where('st_registro', false)->where('tramiteBaja', 'PENDIENTE')->get() as $bien) {
            $bien->update(['tramiteBaja' => 'ENVIADO', 'oficioBaja' => trim($request->input('oficio')), 'fechaEnvioBaja' => now()]);
            $afectados++;
        }

        return response()->json(['men' => $afectados . ' baja(s) marcada(s) como enviadas a la DRELM.', 'cantidad' => $afectados]);
    }
}

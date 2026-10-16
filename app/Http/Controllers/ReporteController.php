<?php

namespace App\Http\Controllers;

use App\Models\Inventario;
use App\Models\Programa_Estudio;
use App\Models\Sala;
use App\Models\Usuario;
use App\Models\Usuario_Programaestudio;
use Illuminate\Http\Request;

class ReporteController extends Controller
{
    protected function usuarioAutorizado(): ?Usuario
    {
        $idUsuario = session('idUsuario');

        if (!$idUsuario) {
            return null;
        }

        return Usuario::with('rol')->find($idUsuario);
    }

    protected function queryProgramasPermitidos()
    {
        $usuario = $this->usuarioAutorizado();
        $rol = mb_strtoupper((string) session('nomRol', ''));
        $query = Programa_Estudio::query()->orderBy('nombre');

        if ($usuario && $rol === 'ASISTENTE DE SALA') {
            $ids = Usuario_Programaestudio::query()
                ->where('idUsuario', $usuario->idUsuario)
                ->where('acceso', true)
                ->pluck('idProgramaEstudio');

            $query->whereIn('idProgramaEstudio', $ids);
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
        ])->where('st_registro', true);

        $idPrograma = $request->input('id_programa_estudio', $request->input('idProgramaEstudio'));
        $idSala = $request->input('id_sala', $request->input('idSala'));

        if ($idPrograma !== null && $idPrograma !== '') {
            $query->where('idProgramaEstudio', $idPrograma);
        }

        if ($idSala !== null && $idSala !== '') {
            $query->where('idSala', $idSala);
        }

        $usuario = $this->usuarioAutorizado();
        $rol = mb_strtoupper((string) session('nomRol', ''));

        if ($usuario && $rol === 'ASISTENTE DE SALA') {
            $idsPermitidos = Usuario_Programaestudio::query()
                ->where('idUsuario', $usuario->idUsuario)
                ->where('acceso', true)
                ->pluck('idProgramaEstudio');

            $query->whereIn('idProgramaEstudio', $idsPermitidos);
        }

        $inventarios = $query->orderByDesc('idInventario')->get();

        return response()->json(['listar' => $inventarios]);
    }

    public function exportarExcel(Request $request)
    {
        $inventarios = $this->listarInventarios($request)->getData(true)['listar'] ?? [];

        $csv = "Programa,Sala,Correlativo,Fecha de entrega,Estado,Coordinador,Asistente T1,Observación\n";

        foreach ($inventarios as $inventario) {
            $csv .= implode(',', [
                $this->escaparCsv($inventario['programaEstudio']['nombre'] ?? '—'),
                $this->escaparCsv($inventario['sala']['nombre'] ?? '—'),
                $this->escaparCsv(($inventario['serie'] ?? '') . '-' . ($inventario['numero'] ?? '')),
                $this->escaparCsv($inventario['fechaEntrega'] ?? '—'),
                $this->escaparCsv($inventario['st_inventario'] ?? '—'),
                $this->escaparCsv(trim(($inventario['coordinadorArea']['nombre'] ?? '') . ' ' . ($inventario['coordinadorArea']['apellido'] ?? ''))),
                $this->escaparCsv(trim(($inventario['asistenteAreaT1']['nombre'] ?? '') . ' ' . ($inventario['asistenteAreaT1']['apellido'] ?? ''))),
                $this->escaparCsv($inventario['observacion'] ?? ''),
            ]) . "\n";
        }

        return response($csv)
            ->header('Content-Type', 'application/vnd.ms-excel; charset=utf-8')
            ->header('Content-Disposition', 'attachment; filename="reporte-inventarios.xls"');
    }

    protected function escaparCsv($valor): string
    {
        $valor = (string) $valor;

        if (str_contains($valor, ',') || str_contains($valor, '"') || str_contains($valor, "\n")) {
            $valor = '"' . str_replace('"', '""', $valor) . '"';
        }

        return $valor;
    }
}

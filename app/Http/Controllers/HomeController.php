<?php

namespace App\Http\Controllers;

use App\Models\Bien;
use App\Models\Inventario;
use App\Models\Programa_Estudio;
use App\Models\Sala;
use App\Models\Usuario;
use App\Services\AlcanceOrganizacional;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function index(AlcanceOrganizacional $alcance)
    {
        $usuario = $alcance->usuarioActual();

        $esAdministrador = $alcance->esAdministrador($usuario);
        $idsProgramas = Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);

        $programas = Programa_Estudio::query();
        $salas = Sala::query();
        $bienes = Bien::query();
        $inventarios = Inventario::query();

        if (!$esAdministrador) {
            $idsProgramas = $idsProgramas ?: [0];
            $programas->whereIn('idProgramaEstudio', $idsProgramas);
            $alcance->aplicarAmbitoSalas($salas, $usuario);
            $bienes->whereHas('sala', function ($query) use ($alcance, $usuario) {
                $alcance->aplicarAmbitoSalas($query, $usuario);
            });
            $inventarios->whereHas('sala', function ($query) use ($alcance, $usuario) {
                $alcance->aplicarAmbitoSalas($query, $usuario);
            });
        }

        $totales = [
            'bienes' => (clone $bienes)->count(),
            'inventarios' => (clone $inventarios)->count(),
            'abiertos' => (clone $inventarios)->where('st_inventario', 'ABIERTO')->count(),
            'cerrados' => (clone $inventarios)->where('st_inventario', 'CERRADO')->count(),
            'anulados' => (clone $inventarios)->where('st_inventario', 'ANULADO')->count(),
            'programas' => $programas->count(),
            'salas' => $salas->count(),
        ];

        $inventariosRecientes = (clone $inventarios)->with([
            'programaEstudio',
            'sala'
        ])
            ->orderByDesc('fechaEntrega')
            ->orderByDesc('idInventario')
            ->limit(5)
            ->get();

        return view('paginas.home', compact('totales', 'inventariosRecientes'));
    }

    public function salirSistema(Request $request)
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('acceso.index');
    }
}

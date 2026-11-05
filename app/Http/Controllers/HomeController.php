<?php

namespace App\Http\Controllers;

use App\Models\Bien;
use App\Models\Inventario;
use App\Models\Programa_Estudio;
use App\Models\Sala;
use App\Models\Usuario;
use App\Helpers\Permisos;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function index()
    {
        $usuario = Usuario::with('rol')->find((int) session('idUsuario'));

        if (!$usuario || !$usuario->st_registro || !$usuario->rol || !$usuario->rol->st_registro) {
            abort(403, 'La sesión no es válida.');
        }

        $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);
        $esAdministrador = $rol === 'ADMINISTRADOR';
        $idsProgramas = Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);

        $programas = Programa_Estudio::query();
        $salas = Sala::query();
        $bienes = Bien::query();
        $inventarios = Inventario::query();

        if (!$esAdministrador) {
            $idsProgramas = $idsProgramas ?: [0];
            $programas->whereIn('idProgramaEstudio', $idsProgramas);
            $salas->whereIn('idProgramaEstudio', $idsProgramas);
            $bienes->whereHas('sala', function ($query) use ($idsProgramas) {
                $query->whereIn('idProgramaEstudio', $idsProgramas);
            });
            $inventarios->whereIn('idProgramaEstudio', $idsProgramas);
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

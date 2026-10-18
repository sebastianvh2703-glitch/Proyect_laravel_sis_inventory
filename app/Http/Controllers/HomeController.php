<?php

namespace App\Http\Controllers;

use App\Models\Bien;
use App\Models\Inventario;
use App\Models\Programa_Estudio;
use App\Models\Sala;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function index()
    {
        $totales = [
            'bienes' => Bien::count(),
            'inventarios' => Inventario::count(),
            'abiertos' => Inventario::where('st_inventario', 'ABIERTO')->count(),
            'cerrados' => Inventario::where('st_inventario', 'CERRADO')->count(),
            'anulados' => Inventario::where('st_inventario', 'ANULADO')->count(),
            'programas' => Programa_Estudio::count(),
            'salas' => Sala::count(),
        ];

        $inventariosRecientes = Inventario::with([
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

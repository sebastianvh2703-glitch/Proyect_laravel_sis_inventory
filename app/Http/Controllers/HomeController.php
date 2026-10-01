<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function index()
    {
        return view('paginas.home');
    }
    public function salir_sistema(Request $request)
    {
        $request->session()->flush();
        return redirect()->route('acceso.index');
    }
}

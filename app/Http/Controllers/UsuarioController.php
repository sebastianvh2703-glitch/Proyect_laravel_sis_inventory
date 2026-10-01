<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UsuarioController extends Controller
{
    public function index()
    {
        return view('paginas.index');
    }
    public function login_usurio(Request $request)
    {
        $usuario = DB::table('usuarios')
            ->join('roles', 'usuarios.idRol', 'roles.idRol')
            ->join('personales', 'usuarios.idPersonal', 'personales.idPersonal')
            ->where('usuarios.nickname', $request->nickname)
            ->select('*')->first();

        if ($usuario && Hash::check($request->password, $usuario->password)) {
            session(['usuario' => $usuario->nombre]);
            session(['idRol' => $usuario->idRol]);
            session(['nomRol' => $usuario->nombreRol]);
            return response()->json(['success' => 'exito']);
        } else return response()->json(['success' => 'Usuario no Encontrado']);
    }
}

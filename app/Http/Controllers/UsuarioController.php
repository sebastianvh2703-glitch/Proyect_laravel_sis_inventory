<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
            ->where('usuarios.password', md5($request->password))->select('*')->first();

        if ($usuario) {
            session(['usuario' => $usuario->nombre]);
            session(['idRol' => $usuario->idRol]);
            session(['nomRol' => $usuario->nombreRol]);
            return response()->json(['success' => 'OK']);
        } else return response()->json(['success' => 'Usuario no Encontrado']);
    }
}

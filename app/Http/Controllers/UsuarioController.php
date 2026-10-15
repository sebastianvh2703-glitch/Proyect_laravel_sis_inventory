<?php

namespace App\Http\Controllers;

use App\Http\Requests\Usuario\StoreUsuarioRequest;
use App\Http\Requests\Usuario\UpdateUsuarioRequest;
use App\Models\Usuario;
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
            session(['idUsuario' => $usuario->idUsuario]);
            session(['idPersonal' => $usuario->idPersonal]);
            return response()->json(['success' => 'exito']);
        } else {
            return response()->json(['success' => 'Usuario no Encontrado']);
        }
    }

    public function listar_usuarios(Request $request)
    {
        $usuarios = Usuario::with(['personal', 'rol'])
            ->orderBy('nickname')
            ->get();

        return response()->json(['listar' => $usuarios]);
    }

    public function agregar_usuarios(StoreUsuarioRequest $request)
    {
        $usuario = Usuario::create([
            'nickname' => trim($request->nickname),
            'password' => Hash::make($request->password),
            'idPersonal' => $request->idPersonal,
            'idRol' => $request->idRol,
            'st_registro' => true,
        ]);

        return response()->json([
            'men' => 'Usuario registrado con éxito.',
            'usuario' => $usuario,
        ]);
    }

    public function obtener_usuario_por_id(Request $request)
    {
        $usuario = Usuario::with(['usuarioProgramaEstudios.programaEstudio'])->findOrFail($request->id_usuario);
        return response()->json(['usuario' => $usuario]);
    }

    public function editar_usuarios(UpdateUsuarioRequest $request)
    {
        $usuario = Usuario::findOrFail($request->id);

        $data = [
            'nickname' => trim($request->nickname),
            'idPersonal' => $request->idPersonal,
            'idRol' => $request->idRol,
        ];

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $usuario->update($data);

        return response()->json(['men' => 'Usuario actualizado con éxito.']);
    }

    public function eliminar_usuarios(Request $request)
    {
        $usuario = Usuario::findOrFail($request->id_usuario);
        $usuario->update(['st_registro' => false]);

        return response()->json(['men' => 'Usuario desactivado con éxito.']);
    }
}

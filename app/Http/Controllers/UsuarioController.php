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
    public function mostrarVistaAcceso()
    {
        return view('paginas.index');
    }

    public function iniciarSesion(Request $request)
    {
        $usuario = DB::table('usuarios')
            ->join('roles', 'usuarios.idRol', 'roles.idRol')
            ->join('personales', 'usuarios.idPersonal', 'personales.idPersonal')
            ->where('usuarios.nickname', $request->nickname)
            ->where('usuarios.st_registro', true)
            ->select('*')->first();

        if ($usuario && Hash::check($request->password, $usuario->password)) {
            session()->regenerate();
            $programasPermitidos = \App\Models\Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);

            session([
                'usuario' => $usuario->nombre,
                'idRol' => $usuario->idRol,
                'rol' => $usuario->nombreRol,
                'nomRol' => $usuario->nombreRol,
                'nombreRol' => $usuario->nombreRol,
                'idUsuario' => $usuario->idUsuario,
                'id_usuario' => $usuario->idUsuario,
                'idPersonal' => $usuario->idPersonal,
                'programas' => $programasPermitidos,
                'programasPermitidos' => $programasPermitidos,
            ]);

            return response()->json(['success' => 'exito']);
        } else {
            return response()->json(['success' => 'Usuario no Encontrado']);
        }
    }

    public function listarUsuarios(Request $request)
    {
        $usuarios = Usuario::with(['personal', 'rol'])
            ->orderBy('nickname')
            ->get();

        return response()->json(['listar' => $usuarios]);
    }

    public function guardarUsuario(StoreUsuarioRequest $request)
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

    public function obtenerUsuarioPorId(Request $request)
    {
        $usuario = Usuario::with(['usuarioProgramaEstudios.programaEstudio'])->findOrFail($request->id_usuario);
        return response()->json(['usuario' => $usuario]);
    }

    public function actualizarUsuario(UpdateUsuarioRequest $request)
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

    public function eliminarUsuario(Request $request)
    {
        $usuario = Usuario::findOrFail($request->id_usuario);
        $usuario->update(['st_registro' => false]);

        return response()->json(['men' => 'Usuario desactivado con éxito.']);
    }
}

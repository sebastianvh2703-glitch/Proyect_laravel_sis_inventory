<?php

namespace App\Http\Controllers;

use App\Http\Requests\Rol\StoreRolRequest;
use App\Http\Requests\Rol\UpdateRolRequest;
use App\Models\Rol;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class RolController extends Controller
{
    public function listar_roles(Request $request)
    {
        $roles = Rol::orderBy('nombreRol')->get();
        return response()->json(['listar' => $roles]);
    }

    public function agregar_roles(StoreRolRequest $request)
    {
        Rol::create([
            'nombreRol' => trim($request->nombreRol),
            'descripcion' => trim($request->descripcion ?? ''),
            'st_registro' => true,
        ]);

        return response()->json(['men' => 'Rol registrado con éxito.']);
    }

    public function obtener_rol_por_id(Request $request)
    {
        $rol = Rol::findOrFail($request->id_rol);
        return response()->json(['rol' => $rol]);
    }

    public function editar_roles(UpdateRolRequest $request)
    {
        $rol = Rol::findOrFail($request->id);
        $rol->update([
            'nombreRol' => trim($request->nombreRol),
            'descripcion' => trim($request->descripcion ?? ''),
        ]);

        return response()->json(['men' => 'Rol actualizado con éxito.']);
    }

    public function eliminar_roles(Request $request)
    {
        try {
            $rol = Rol::findOrFail($request->id_rol);
            $rol->update(['st_registro' => false]);
            return response()->json(['men' => 'Rol desactivado con éxito.']);
        } catch (QueryException $e) {
            return response()->json(['men' => 'No se puede eliminar: tiene usuarios asociados'], 409);
        }
    }
}
